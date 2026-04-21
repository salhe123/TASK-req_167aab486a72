<?php

use App\Models\TrainingQuestion;
use Illuminate\Http\UploadedFile;
use Tests\Support\LexSeed;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeXlsx(int $valid, int $invalid): string
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(['external_id', 'prompt_html', 'answer_html', 'topic', 'difficulty', 'tags'], null, 'A1');

    $row = 2;
    for ($v = 0; $v < $valid; $v++, $row++) {
        $sheet->fromArray(["ext{$row}", "<p>q{$row}</p>", "<p>a{$row}</p>", 'Contracts', 'EASY', 'civil|procedure'], null, "A{$row}");
    }
    for ($b = 0; $b < $invalid; $b++, $row++) {
        $sheet->fromArray(["ext{$row}", '<script>bad</script>', '<p>a</p>', 'x', 'NOPE', 'civil'], null, "A{$row}");
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
    (new XlsxWriter($spreadsheet))->save($path);
    return $path;
}

it('imports a valid XLSX file and promotes only valid rows', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $path = makeXlsx(5, 2);

    $res = $this->call(
        'POST', '/api/questions/imports', [], [], [
            'file' => new UploadedFile($path, 'batch.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ], ['HTTP_ACCEPT' => 'application/json']
    );
    $res->assertOk();
    $lines = array_values(array_filter(explode("\n", $res->streamedContent())));
    $summary = json_decode(end($lines), true);

    expect($summary['totalRows'])->toBe(7)
        ->and($summary['validRows'])->toBe(5);

    $batch = $summary['importBatchId'];
    $this->postJson("/api/questions/imports/{$batch}:confirm")->assertOk()
        ->assertJsonPath('promoted', 5);

    expect(TrainingQuestion::count())->toBe(5);
    @unlink($path);
});

it('exports questions as XLSX when format=xlsx is requested', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');

    TrainingQuestion::create([
        'id'         => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'  => $tenant->id,
        'status'     => TrainingQuestion::PUBLISHED,
        'topic'      => 'Contracts',
        'difficulty' => 'EASY',
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $res = $this->get('/api/questions/exports?format=xlsx');
    $res->assertOk();

    expect($res->headers->get('Content-Type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('returns 403 when a non-Ops user attempts XLSX import', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($attorney, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($attorney);

    $path = makeXlsx(1, 0);
    $res = $this->call(
        'POST', '/api/questions/imports', [], [], [
            'file' => new UploadedFile($path, 'batch.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ], ['HTTP_ACCEPT' => 'application/json']
    );
    $res->assertStatus(403);
    @unlink($path);
});
