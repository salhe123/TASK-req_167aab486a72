<?php

use App\Models\DeliveryRequest;
use App\Services\Backup\BackupService;
use Tests\Support\LexSeed;

/**
 * Tenant-scoped dumps must contain ONLY the target tenant's rows. Raw archive
 * content cannot leak rows from other tenants even if decrypted.
 */
it('tenant-scoped dump contains only the target tenant data', function () {
    // Tenant A — the backup subject.
    $tA       = LexSeed::tenant(['name' => 'TenantA_Marker']);
    $atA      = LexSeed::user($tA, 'Password!2345');
    $coA      = LexSeed::user($tA, 'Password!2345');
    LexSeed::give($atA, 'Attorney');
    LexSeed::give($coA, 'Courier');
    LexSeed::serviceTier($tA, 'STANDARD', 240);
    $reqA = LexSeed::deliveryRequest($tA, $atA, $coA, DeliveryRequest::SUBMITTED);

    // Tenant B — must NOT leak.
    $tB  = LexSeed::tenant(['name' => 'TenantB_LeakCanary']);
    $atB = LexSeed::user($tB, 'Password!2345');
    $coB = LexSeed::user($tB, 'Password!2345');
    LexSeed::give($atB, 'Attorney');
    LexSeed::give($coB, 'Courier');
    LexSeed::serviceTier($tB, 'STANDARD', 240);
    $reqB = LexSeed::deliveryRequest($tB, $atB, $coB, DeliveryRequest::SUBMITTED);

    // Dump tenant A only.
    $svc     = app(BackupService::class);
    $archive = $svc->dump($tA->id);

    expect($archive->tenant_id)->toBe($tA->id);

    // Decrypt the archive back to SQL (via the service's private helper so
    // the LEXR1 header + KEK match) and inspect the content.
    $plainPath = sys_get_temp_dir() . '/lex_scope_' . bin2hex(random_bytes(4)) . '.sql';
    $ref = new \ReflectionMethod($svc, 'decrypt');
    $ref->setAccessible(true);
    $ref->invoke($svc, $archive->path, $plainPath);

    $sql = (string) file_get_contents($plainPath);

    // Target tenant IDs must appear; canary tenant's must not.
    expect($sql)->toContain($tA->id)
        ->and($sql)->toContain($reqA->id)
        ->and($sql)->toContain($atA->id)
        ->and($sql)->not->toContain($tB->id)
        ->and($sql)->not->toContain($reqB->id)
        ->and($sql)->not->toContain($atB->id)
        ->and($sql)->not->toContain('TenantB_LeakCanary');

    @unlink($archive->path);
    @unlink($plainPath);
});
