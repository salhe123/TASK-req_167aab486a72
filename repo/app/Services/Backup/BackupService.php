<?php

namespace App\Services\Backup;

use App\Models\BackupArchive;
use App\Services\Audit\AuditService;
use App\Services\Crypto\KekProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Nightly dumps + two-phase restore (plan §9.3–9.4). We prefer driving
 * pg_dump via a shell invocation over a PHP-native dumper so the archive
 * format matches pg_restore's expectations exactly.
 *
 * Encryption is symmetric (openssl_encrypt AES-256-CBC) with the KEK as the
 * key. The manifest hash covers the ciphertext, not the plaintext, so we
 * can verify archive integrity without ever decrypting.
 */
class BackupService
{
    public function __construct(
        private readonly KekProvider $kek,
        private readonly AuditService $audit,
    ) {}

    /**
     * Tenant-scoped list of tables whose rows are exported when `$tenantId` is
     * supplied to {@see dump()}. Order matters on restore: parent tables before
     * children so FK references resolve.
     */
    private const TENANT_SCOPED_TABLES = [
        'tenants',
        'roles',
        'users',
        'user_roles',
        'locations',
        'service_tiers',
        'delivery_requests',
        'route_stops',
        'checkins',
        'photos',
        'trajectory_points',
        'service_evaluations',
        'allow_block_list_entries',
        'training_questions',
        'training_question_versions',
        'training_question_assets',
        'training_question_imports',
        'training_question_staging',
        'ops_review_queue',
        'permission_grants',
        'active_sessions',
        'audit_logs',
    ];

    public function dump(?string $tenantId = null): BackupArchive
    {
        $dir = (string) config('lexroute.storage.backups');
        if (! File::isDirectory($dir)) File::makeDirectory($dir, 0750, true);

        $ts = now()->format('Ymd_His');
        $rawPath = "{$dir}/{$ts}.dump";
        $encPath = "{$dir}/{$ts}.dump.enc";

        if ($tenantId) {
            // Tenant-scoped dump: filtered SQL export with strict tenant
            // predicates. Raw archive content cannot contain other tenants'
            // rows, so decrypted ciphertext is safe from cross-tenant leakage.
            $this->dumpTenantScoped($tenantId, $rawPath);
        } else {
            // Legacy / system-level full dump (still useful for DR of the
            // whole cluster). Tenant-scoped callers should always pass tenantId.
            $host = config('database.connections.pgsql.host');
            $port = config('database.connections.pgsql.port');
            $user = config('database.connections.pgsql.username');
            $db   = config('database.connections.pgsql.database');
            $pass = config('database.connections.pgsql.password');

            $cmd = sprintf('pg_dump -Fc -h %s -p %s -U %s -d %s -f %s',
                escapeshellarg($host), escapeshellarg($port), escapeshellarg($user), escapeshellarg($db), escapeshellarg($rawPath),
            );
            $this->shell($cmd, ['PGPASSWORD' => $pass]);
        }

        $this->encrypt($rawPath, $encPath);
        @unlink($rawPath);

        $hash = hash_file('sha256', $encPath);
        $bytes = filesize($encPath);

        $archive = BackupArchive::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'path' => $encPath,
            'manifest_hash' => $hash,
            'bytes' => $bytes,
            'created_at' => now(),
        ]);

        $this->audit->record('BACKUP_CREATED', 'backup_archive', $archive->id, [
            'bytes' => $bytes,
            'manifest_hash' => $hash,
            'scope' => $tenantId ? 'tenant' : 'system',
        ], tenantIdOverride: $tenantId ?? $this->firstTenantOrSystem());

        $this->pruneOlderThan(30);

        return $archive;
    }

    /**
     * Build a filtered SQL dump: each tenant-scoped table is exported with a
     * `WHERE tenant_id = :tid` predicate, emitted as parameterised INSERTs.
     * `user_roles` is filtered via JOIN on users.tenant_id. Global tables are
     * omitted — restore is expected to run against a schema that already has
     * them (permissions, migrations).
     */
    private function dumpTenantScoped(string $tenantId, string $outputPath): void
    {
        $out = fopen($outputPath, 'w');
        if ($out === false) {
            throw new \RuntimeException("Cannot open dump file: {$outputPath}");
        }

        $conn = DB::connection();
        // Capture the caller's tenant context so we can restore it after the
        // dump — the SELECTs below must run under the target tenant, but the
        // outer request flow may expect the original binding afterwards.
        $priorTenant = (string) ($conn->selectOne("SELECT current_setting('app.tenant_id', true) AS v")->v ?? '');

        try {
            fwrite($out, "-- LexRoute tenant-scoped dump\n");
            fwrite($out, "-- tenant_id: {$tenantId}\n");
            fwrite($out, "-- generated_at: " . now()->toIso8601String() . "\n");
            fwrite($out, "BEGIN;\n");

            // Ensure the RLS tenant context matches — defence-in-depth so even
            // if a tenant-scoped table were added below without WHERE, RLS filters.
            $conn->statement("SELECT set_config('app.tenant_id', ?, false)", [$tenantId]);

            foreach (self::TENANT_SCOPED_TABLES as $table) {
                $rows = $this->selectForTenant($conn, $table, $tenantId);
                if (empty($rows)) continue;

                fwrite($out, "-- table: {$table} (" . count($rows) . " rows)\n");
                foreach ($rows as $row) {
                    $cols   = array_keys($row);
                    $values = array_map(fn ($v) => $this->sqlLiteral($v), array_values($row));
                    fwrite($out, 'INSERT INTO "' . $table . '" ("' . implode('","', $cols) . '") VALUES (' . implode(',', $values) . ");\n");
                }
            }

            fwrite($out, "COMMIT;\n");
        } finally {
            fclose($out);
            $conn->statement("SELECT set_config('app.tenant_id', ?, false)", [$priorTenant]);
        }
    }

    /**
     * Fetch tenant-scoped rows. Tables without a `tenant_id` column (e.g.
     * `user_roles`) are filtered via an appropriate JOIN.
     */
    private function selectForTenant(\Illuminate\Database\Connection $conn, string $table, string $tenantId): array
    {
        if ($table === 'tenants') {
            $rows = $conn->select('SELECT * FROM tenants WHERE id = ?', [$tenantId]);
        } elseif ($table === 'user_roles') {
            $rows = $conn->select(
                'SELECT ru.* FROM user_roles ru JOIN users u ON u.id = ru.user_id WHERE u.tenant_id = ?',
                [$tenantId],
            );
        } else {
            // All other tenant-scoped tables have a tenant_id column.
            $rows = $conn->select('SELECT * FROM "' . $table . '" WHERE tenant_id = ?', [$tenantId]);
        }
        return array_map(fn ($r) => (array) $r, $rows);
    }

    /**
     * Format a PHP value as a SQL literal suitable for Postgres INSERT.
     * Handles null/bool/number/string/json/bytea.
     */
    private function sqlLiteral(mixed $value): string
    {
        if ($value === null) return 'NULL';
        if (is_bool($value)) return $value ? 'TRUE' : 'FALSE';
        if (is_int($value) || is_float($value)) return (string) $value;
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if (! is_string($value)) {
            $value = json_encode($value, JSON_UNESCAPED_SLASHES);
        }
        // Single-quote-escape for Postgres string literal.
        return "'" . str_replace("'", "''", $value) . "'";
    }

    /**
     * Stage a restore into a scratch location. We do NOT overwrite the live
     * DB here — the commit step is responsible for the atomic swap.
     *
     * Verifies the archive's `manifest_hash` against the current ciphertext
     * before decrypting to catch tampered or corrupted archives early.
     */
    public function stage(BackupArchive $archive): string
    {
        $this->verifyManifest($archive);

        $stagedDump = $archive->path . '.staging';
        $this->decrypt($archive->path, $stagedDump);

        // Attribute the audit row to the archive's own tenant — not a global
        // "first-tenant" fallback — so audit lookups by tenant are honest.
        $this->audit->record('BACKUP_STAGED', 'backup_archive', $archive->id, [],
            tenantIdOverride: $archive->tenant_id ?? $this->firstTenantOrSystem());
        return $stagedDump;
    }

    /**
     * Commit the restore: verify the staged dump file exists, then execute
     * pg_restore to apply it to the configured database.  When the
     * LEXROUTE_BACKUP_SKIP_RESTORE env var is set (used in tests / CI) the
     * pg_restore step is skipped and `restore_executed` is false in the
     * returned metadata.
     *
     * @return array{restore_executed: bool, staged: string}
     */
    public function commit(BackupArchive $archive, string $stagedDump): array
    {
        // Constrain the staged path to the expected backup directory for this
        // archive — admins can't commit from arbitrary filesystem locations.
        $this->assertStagedPathAllowed($archive, $stagedDump);

        if (! is_file($stagedDump)) {
            throw new \RuntimeException("Staged dump missing: {$stagedDump}");
        }

        // Verify archive integrity before running pg_restore. Prevents a
        // tampered/corrupted ciphertext from being applied.
        $this->verifyManifest($archive);

        $executed = false;

        if (! env('LEXROUTE_BACKUP_SKIP_RESTORE')) {
            $host = config('database.connections.pgsql.host');
            $port = config('database.connections.pgsql.port');
            $user = config('database.connections.pgsql.username');
            $db   = config('database.connections.pgsql.database');
            $pass = config('database.connections.pgsql.password');

            // Tenant-scoped archives are SQL scripts (psql); system archives
            // are pg_dump custom format (pg_restore). Dispatch by archive scope.
            if ($archive->tenant_id) {
                $cmd = sprintf(
                    'psql -v ON_ERROR_STOP=1 -h %s -p %s -U %s -d %s -f %s',
                    escapeshellarg($host), escapeshellarg($port),
                    escapeshellarg($user), escapeshellarg($db),
                    escapeshellarg($stagedDump),
                );
            } else {
                $cmd = sprintf(
                    'pg_restore --no-owner --no-privileges -h %s -p %s -U %s -d %s %s',
                    escapeshellarg($host), escapeshellarg($port),
                    escapeshellarg($user), escapeshellarg($db),
                    escapeshellarg($stagedDump),
                );
            }
            $this->shell($cmd, ['PGPASSWORD' => $pass]);
            $executed = true;
        }

        $this->audit->record('BACKUP_RESTORE', 'backup_archive', $archive->id, [
            'staged'           => $stagedDump,
            'restore_executed' => $executed,
        ], tenantIdOverride: $archive->tenant_id ?? $this->firstTenantOrSystem());

        return ['restore_executed' => $executed, 'staged' => $stagedDump];
    }

    private function encrypt(string $src, string $dst): void
    {
        $plain = (string) file_get_contents($src);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', hash('sha256', $this->kek->get(), true), OPENSSL_RAW_DATA, $iv);
        file_put_contents($dst, 'LEXR1' . $iv . $cipher);
    }

    private function decrypt(string $src, string $dst): void
    {
        $blob = (string) file_get_contents($src);
        if (substr($blob, 0, 5) !== 'LEXR1') {
            throw new \RuntimeException('Unrecognized archive header.');
        }
        $iv = substr($blob, 5, 16);
        $cipher = substr($blob, 21);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', hash('sha256', $this->kek->get(), true), OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            throw new \RuntimeException('Archive decryption failed; wrong KEK or corrupt file.');
        }
        file_put_contents($dst, $plain);
    }

    private function shell(string $cmd, array $env = []): string
    {
        $desc = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $desc, $pipes, null, $env ?: null);
        if (! is_resource($proc)) {
            throw new \RuntimeException('Failed to spawn process');
        }
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            throw new \RuntimeException("Command failed ({$code}): {$stderr}");
        }
        return (string) $stdout;
    }

    private function pruneOlderThan(int $days): void
    {
        $cutoff = now()->subDays($days);
        $stale = BackupArchive::query()->where('created_at', '<', $cutoff)->get();
        foreach ($stale as $a) {
            @unlink($a->path);
            $a->delete();
        }
    }

    private function firstTenantOrSystem(): string
    {
        $id = \App\Models\Tenant::query()->value('id');
        return $id ?: '00000000-0000-0000-0000-000000000000';
    }

    /**
     * Recompute SHA-256 over the stored ciphertext and compare against the
     * manifest_hash captured at dump time. Throws on mismatch or missing file.
     */
    private function verifyManifest(BackupArchive $archive): void
    {
        if (! is_file($archive->path)) {
            throw new \RuntimeException("Archive file missing: {$archive->path}");
        }
        $current = hash_file('sha256', $archive->path);
        if (! hash_equals((string) $archive->manifest_hash, (string) $current)) {
            throw new \RuntimeException(
                "Archive manifest hash mismatch for {$archive->id}: expected {$archive->manifest_hash}, got {$current}"
            );
        }
    }

    /**
     * Restrict the staged-dump path to the archive's own directory so an admin
     * cannot restore from arbitrary filesystem locations.
     */
    private function assertStagedPathAllowed(BackupArchive $archive, string $stagedDump): void
    {
        $archiveDir = rtrim(dirname($archive->path), DIRECTORY_SEPARATOR);
        $stagedDir  = rtrim(dirname($stagedDump), DIRECTORY_SEPARATOR);

        // Resolve symlinks where possible so callers can't route around the check.
        $archiveReal = realpath($archiveDir) ?: $archiveDir;
        $stagedReal  = realpath($stagedDir)  ?: $stagedDir;

        if ($stagedReal !== $archiveReal) {
            throw new \RuntimeException(
                "Refusing restore: staged_path must reside in the backup archive directory ({$archiveDir})."
            );
        }
    }
}
