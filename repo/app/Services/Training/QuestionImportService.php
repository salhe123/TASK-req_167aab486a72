<?php

namespace App\Services\Training;

use App\Exceptions\DomainException;
use App\Models\TrainingQuestion;
use App\Models\TrainingQuestionImport;
use App\Models\TrainingQuestionStaging;
use App\Models\TrainingQuestionVersion;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Csv\Reader;
use PhpOffice\PhpSpreadsheet\IOFactory;

class QuestionImportService
{
    private const ALLOWED_DIFFICULTY = ['EASY', 'MEDIUM', 'HARD'];

    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Streams the CSV row-by-row, validates each, and writes valid rows to
     * the staging table. Returns a summary the caller turns into the final
     * NDJSON summary line.
     *
     * @return array{import: TrainingQuestionImport, errorLines: array<int, array>}
     */
    public function importCsv(User $actor, UploadedFile $file): array
    {
        $import = TrainingQuestionImport::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $this->tenants->require(),
            'actor_user_id' => $actor->id,
            'source_filename' => $file->getClientOriginalName() ?? 'upload.csv',
            'status' => TrainingQuestionImport::PENDING,
        ]);

        $reader = Reader::createFromPath($file->getRealPath(), 'r');
        $reader->setHeaderOffset(0);

        $rowNo = 0;
        $valid = 0;
        $total = 0;
        $errors = [];
        $seenExternalIds = [];

        foreach ($reader->getRecords() as $record) {
            $rowNo++;
            $total++;
            $rowErrors = [];

            $externalId = trim((string) ($record['external_id'] ?? ''));
            $prompt = (string) ($record['prompt_html'] ?? '');
            $answer = (string) ($record['answer_html'] ?? '');
            $topic = trim((string) ($record['topic'] ?? ''));
            $difficulty = strtoupper(trim((string) ($record['difficulty'] ?? '')));
            $tagsRaw = trim((string) ($record['tags'] ?? ''));
            $tags = $tagsRaw === '' ? [] : array_filter(array_map('trim', explode('|', $tagsRaw)), 'strlen');

            if ($externalId === '') $rowErrors[] = 'external_id_required';
            elseif (isset($seenExternalIds[$externalId])) $rowErrors[] = 'external_id_duplicate';
            else $seenExternalIds[$externalId] = true;

            try { $prompt = $this->sanitizer->sanitize($prompt); }
            catch (DomainException $e) { $rowErrors[] = 'prompt_html:' . $e->code(); }

            try { $answer = $this->sanitizer->sanitize($answer); }
            catch (DomainException $e) { $rowErrors[] = 'answer_html:' . $e->code(); }

            if (! in_array($difficulty, self::ALLOWED_DIFFICULTY, true)) {
                $rowErrors[] = 'difficulty_invalid';
            }
            if (count($tags) > 50) {
                $rowErrors[] = 'tags_too_many';
            }

            $staging = TrainingQuestionStaging::query()->create([
                'id' => (string) Str::uuid(),
                'tenant_id' => $import->tenant_id,
                'import_batch_id' => $import->id,
                'row_no' => $rowNo,
                'payload' => [
                    'external_id' => $externalId,
                    'prompt_html' => $prompt,
                    'answer_html' => $answer,
                    'topic' => $topic,
                    'difficulty' => $difficulty,
                    'tags' => array_values($tags),
                ],
                'errors' => empty($rowErrors) ? null : $rowErrors,
            ]);

            if (empty($rowErrors)) $valid++;
            else $errors[] = ['rowNo' => $rowNo, 'valid' => false, 'errors' => $rowErrors];
        }

        $import->total_rows = $total;
        $import->valid_rows = $valid;
        $import->save();

        return ['import' => $import, 'errorLines' => $errors];
    }

    /**
     * Parse an XLSX/XLS file and stage its rows exactly like importCsv().
     * Expected columns: external_id, prompt_html, answer_html, topic, difficulty, tags
     *
     * @return array{import: TrainingQuestionImport, errorLines: array<int, array>}
     */
    public function importXlsx(User $actor, UploadedFile $file): array
    {
        $import = TrainingQuestionImport::query()->create([
            'id'              => (string) Str::uuid(),
            'tenant_id'       => $this->tenants->require(),
            'actor_user_id'   => $actor->id,
            'source_filename' => $file->getClientOriginalName() ?? 'upload.xlsx',
            'status'          => TrainingQuestionImport::PENDING,
        ]);

        $spreadsheet = IOFactory::load($file->getRealPath());
        $worksheet   = $spreadsheet->getActiveSheet();
        $rows        = $worksheet->toArray(null, true, true, false);

        // First row is headers; map to column indices.
        $headers = array_map('strtolower', array_map('trim', (array) array_shift($rows)));
        $colMap  = array_flip($headers);

        $rowNo        = 0;
        $valid        = 0;
        $total        = 0;
        $errors       = [];
        $seenExtIds   = [];

        foreach ($rows as $row) {
            $rowNo++;
            $total++;
            $rowErrors = [];

            $get = fn (string $col) => isset($colMap[$col]) ? (string) ($row[$colMap[$col]] ?? '') : '';

            $externalId = trim($get('external_id'));
            $prompt     = $get('prompt_html');
            $answer     = $get('answer_html');
            $topic      = trim($get('topic'));
            $difficulty = strtoupper(trim($get('difficulty')));
            $tagsRaw    = trim($get('tags'));
            $tags       = $tagsRaw === '' ? [] : array_filter(array_map('trim', explode('|', $tagsRaw)), 'strlen');

            if ($externalId === '') $rowErrors[] = 'external_id_required';
            elseif (isset($seenExtIds[$externalId])) $rowErrors[] = 'external_id_duplicate';
            else $seenExtIds[$externalId] = true;

            try { $prompt = $this->sanitizer->sanitize($prompt); }
            catch (DomainException $e) { $rowErrors[] = 'prompt_html:' . $e->code(); }

            try { $answer = $this->sanitizer->sanitize($answer); }
            catch (DomainException $e) { $rowErrors[] = 'answer_html:' . $e->code(); }

            if (! in_array($difficulty, self::ALLOWED_DIFFICULTY, true)) {
                $rowErrors[] = 'difficulty_invalid';
            }
            if (count($tags) > 50) {
                $rowErrors[] = 'tags_too_many';
            }

            TrainingQuestionStaging::query()->create([
                'id'              => (string) Str::uuid(),
                'tenant_id'       => $import->tenant_id,
                'import_batch_id' => $import->id,
                'row_no'          => $rowNo,
                'payload'         => [
                    'external_id' => $externalId,
                    'prompt_html' => $prompt,
                    'answer_html' => $answer,
                    'topic'       => $topic,
                    'difficulty'  => $difficulty,
                    'tags'        => array_values((array) $tags),
                ],
                'errors' => empty($rowErrors) ? null : $rowErrors,
            ]);

            if (empty($rowErrors)) $valid++;
            else $errors[] = ['rowNo' => $rowNo, 'valid' => false, 'errors' => $rowErrors];
        }

        $import->total_rows = $total;
        $import->valid_rows  = $valid;
        $import->save();

        return ['import' => $import, 'errorLines' => $errors];
    }

    public function confirm(TrainingQuestionImport $import): int
    {
        if ($import->status !== TrainingQuestionImport::PENDING) {
            throw DomainException::of('invalid_state', 'Import is not pending.', 409, ['status' => $import->status]);
        }

        return DB::transaction(function () use ($import) {
            $promoted = 0;
            $rows = TrainingQuestionStaging::query()
                ->where('import_batch_id', $import->id)
                ->whereNull('errors')
                ->get();

            foreach ($rows as $row) {
                $q = TrainingQuestion::query()->create([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $import->tenant_id,
                    'status' => TrainingQuestion::DRAFT,
                ]);
                $v = TrainingQuestionVersion::query()->create([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $import->tenant_id,
                    'question_id' => $q->id,
                    'version_no' => 1,
                    'prompt_html' => $row->payload['prompt_html'],
                    'answer_html' => $row->payload['answer_html'],
                    'topic' => $row->payload['topic'] ?: null,
                    'difficulty' => $row->payload['difficulty'],
                    'tags' => $row->payload['tags'] ?? [],
                    'created_at' => now(),
                ]);
                $q->current_version_id = $v->id;
                $q->save();
                $promoted++;
            }

            $import->status = TrainingQuestionImport::CONFIRMED;
            $import->save();
            return $promoted;
        });
    }

    public function discard(TrainingQuestionImport $import): void
    {
        if ($import->status !== TrainingQuestionImport::PENDING) {
            throw DomainException::of('invalid_state', 'Import is not pending.', 409, ['status' => $import->status]);
        }
        DB::transaction(function () use ($import) {
            TrainingQuestionStaging::query()->where('import_batch_id', $import->id)->delete();
            $import->status = TrainingQuestionImport::DISCARDED;
            $import->save();
        });
    }
}
