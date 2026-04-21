<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\TrainingQuestion;
use App\Models\TrainingQuestionImport;
use App\Models\TrainingQuestionStaging;
use App\Models\TrainingQuestionVersion;
use App\Services\Training\HtmlSanitizer;
use App\Services\Training\QuestionImportService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly QuestionImportService $imports,
        private readonly TenantContext $tenants,
    ) {}

    public function store(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());
        $data     = $this->validateQuestion($request);
        $tenantId = $this->tenants->require();

        $q = TrainingQuestion::query()->create([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'status' => TrainingQuestion::DRAFT,
        ]);

        $v = TrainingQuestionVersion::query()->create([
            'id'          => (string) Str::uuid(),
            'tenant_id'   => $tenantId,
            'question_id' => $q->id,
            'version_no'  => 1,
            'prompt_html' => $this->sanitizer->sanitize($data['prompt_html']),
            'answer_html' => $this->sanitizer->sanitize($data['answer_html']),
            'topic'       => $data['topic'] ?? null,
            'difficulty'  => $data['difficulty'],
            'tags'        => $data['tags'] ?? [],
            'created_at'  => now(),
        ]);

        $q->current_version_id = $v->id;
        $q->save();

        return response()->json(['id' => $q->id, 'version_id' => $v->id, 'status' => $q->status], 201);
    }

    public function update(Request $request, string $id)
    {
        $this->requireOpsOrAdmin($request->user());
        $data = $this->validateQuestion($request);
        $q    = TrainingQuestion::query()->findOrFail($id);

        $prevVersion = (int) TrainingQuestionVersion::query()->where('question_id', $q->id)->max('version_no');

        $v = TrainingQuestionVersion::query()->create([
            'id'          => (string) Str::uuid(),
            'tenant_id'   => $q->tenant_id,
            'question_id' => $q->id,
            'version_no'  => $prevVersion + 1,
            'prompt_html' => $this->sanitizer->sanitize($data['prompt_html']),
            'answer_html' => $this->sanitizer->sanitize($data['answer_html']),
            'topic'       => $data['topic'] ?? null,
            'difficulty'  => $data['difficulty'],
            'tags'        => $data['tags'] ?? [],
            'created_at'  => now(),
        ]);

        $q->current_version_id = $v->id;
        $q->save();

        return response()->json(['id' => $q->id, 'version_id' => $v->id, 'version_no' => $v->version_no]);
    }

    public function publish(Request $request, string $id)
    {
        $this->requireOpsOrAdmin($request->user());
        $q = TrainingQuestion::query()->findOrFail($id);
        $q->status = TrainingQuestion::PUBLISHED;
        $q->save();
        return response()->json(['id' => $q->id, 'status' => $q->status]);
    }

    public function offline(Request $request, string $id)
    {
        $this->requireOpsOrAdmin($request->user());
        $q = TrainingQuestion::query()->findOrFail($id);
        $q->status = TrainingQuestion::OFFLINE;
        $q->save();
        return response()->json(['id' => $q->id, 'status' => $q->status]);
    }

    public function importUpload(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls'],
        ]);

        $file      = $request->file('file');
        $mime      = $file->getMimeType();
        $extension = strtolower($file->getClientOriginalExtension());

        $isXlsx = in_array($extension, ['xlsx', 'xls'], true)
            || in_array($mime, ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'], true);

        $result = $isXlsx
            ? $this->imports->importXlsx($request->user(), $file)
            : $this->imports->importCsv($request->user(), $file);

        return new StreamedResponse(function () use ($result) {
            foreach ($result['errorLines'] as $line) {
                echo json_encode($line, JSON_UNESCAPED_SLASHES) . "\n";
            }
            echo json_encode([
                'importBatchId' => $result['import']->id,
                'totalRows'     => (int) $result['import']->total_rows,
                'validRows'     => (int) $result['import']->valid_rows,
            ], JSON_UNESCAPED_SLASHES) . "\n";
        }, 200, ['Content-Type' => 'application/x-ndjson']);
    }

    public function importConfirm(Request $request, string $batchId)
    {
        $this->requireOpsOrAdmin($request->user());
        $import = TrainingQuestionImport::query()->findOrFail($batchId);
        $n      = $this->imports->confirm($import);
        return response()->json(['promoted' => $n, 'status' => $import->fresh()->status]);
    }

    public function importDiscard(Request $request, string $batchId)
    {
        $this->requireOpsOrAdmin($request->user());
        $import = TrainingQuestionImport::query()->findOrFail($batchId);
        $this->imports->discard($import);
        return response()->json(['ok' => true, 'status' => $import->fresh()->status]);
    }

    public function export(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());

        $format = $request->query('format', 'csv');
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            throw DomainException::of('bad_request', 'format must be csv or xlsx.', 400);
        }
        $tenantId = $this->tenants->require();

        if ($format === 'xlsx') {
            return $this->exportXlsx($tenantId);
        }

        return new StreamedResponse(function () use ($tenantId) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['question_id', 'version_no', 'topic', 'difficulty', 'tags', 'prompt_html', 'answer_html']);
            TrainingQuestionVersion::query()
                ->whereHas('question', fn ($q) => $q->where('tenant_id', $tenantId))
                ->orderBy('question_id')->orderBy('version_no')
                ->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->question_id, $r->version_no, $r->topic, $r->difficulty,
                            implode('|', $r->tags ?? []), $r->prompt_html, $r->answer_html,
                        ]);
                    }
                });
            fclose($out);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="questions.csv"',
        ]);
    }

    private function exportXlsx(string $tenantId): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $headers     = ['question_id', 'version_no', 'topic', 'difficulty', 'tags', 'prompt_html', 'answer_html'];
        $sheet->fromArray([$headers], null, 'A1');

        $rowIndex = 2;
        TrainingQuestionVersion::query()
            ->whereHas('question', fn ($q) => $q->where('tenant_id', $tenantId))
            ->orderBy('question_id')->orderBy('version_no')
            ->chunk(500, function ($rows) use ($sheet, &$rowIndex) {
                foreach ($rows as $r) {
                    $sheet->fromArray([[
                        $r->question_id, $r->version_no, $r->topic, $r->difficulty,
                        implode('|', $r->tags ?? []), $r->prompt_html, $r->answer_html,
                    ]], null, "A{$rowIndex}");
                    $rowIndex++;
                }
            });

        return new StreamedResponse(function () use ($spreadsheet) {
            $writer = new XlsxWriter($spreadsheet);
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="questions.xlsx"',
        ]);
    }

    private function requireOpsOrAdmin($user): void
    {
        // Delegates to the centralized base helper.
        $this->requireAnyRole($user, ['Operations', 'Administrator']);
    }

    private function validateQuestion(Request $request): array
    {
        return $request->validate([
            'prompt_html' => ['required', 'string'],
            'answer_html' => ['required', 'string'],
            'topic'       => ['nullable', 'string', 'max:190'],
            'difficulty'  => ['required', 'in:EASY,MEDIUM,HARD'],
            'tags'        => ['nullable', 'array'],
            'tags.*'      => ['string', 'max:50'],
        ]);
    }
}
