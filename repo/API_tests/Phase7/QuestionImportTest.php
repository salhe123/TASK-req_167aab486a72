<?php

use App\Models\TrainingQuestion;
use App\Models\TrainingQuestionImport;
use App\Models\TrainingQuestionStaging;
use Illuminate\Http\UploadedFile;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeCsv(int $valid, int $invalid): string {
    $rows = [["external_id,prompt_html,answer_html,topic,difficulty,tags"]];
    $i = 0;
    for ($v = 0; $v < $valid; $v++) {
        $i++;
        $rows[] = ["ext{$i},\"<p>q{$i}</p>\",\"<p>a{$i}</p>\",Contracts,EASY,civil|procedure"];
    }
    for ($b = 0; $b < $invalid; $b++) {
        $i++;
        // Invalid difficulty + disallowed tag in prompt.
        $rows[] = ["ext{$i},\"<script>x</script>\",\"<p>a</p>\",x,NOPE,civil"];
    }
    return implode("\n", array_map(fn ($r) => $r[0], $rows)) . "\n";
}

it('imports a 100-row CSV (97 valid / 3 invalid), confirms, and promotes exactly 97 questions', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $csv = makeCsv(97, 3);
    $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
    file_put_contents($path, $csv);

    $res = $this->call(
        'POST', '/api/questions/imports', [], [], [
            'file' => new UploadedFile($path, 'batch.csv', 'text/csv', null, true),
        ], ['HTTP_ACCEPT' => 'application/json']
    );
    $res->assertOk();
    $body = $res->streamedContent();
    $lines = array_values(array_filter(explode("\n", $body)));
    $summary = json_decode(end($lines), true);
    expect($summary['totalRows'])->toBe(100)
        ->and($summary['validRows'])->toBe(97);

    $batch = $summary['importBatchId'];
    expect(TrainingQuestionStaging::where('import_batch_id', $batch)->count())->toBe(100);

    $this->postJson("/api/questions/imports/{$batch}:confirm")->assertOk()
        ->assertJsonPath('promoted', 97)
        ->assertJsonPath('status', TrainingQuestionImport::CONFIRMED);

    expect(TrainingQuestion::count())->toBe(97);

    @unlink($path);
});

it('discards an import and leaves zero promoted questions', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
    file_put_contents($path, makeCsv(10, 0));

    $res = $this->call(
        'POST', '/api/questions/imports', [], [], [
            'file' => new UploadedFile($path, 'batch.csv', 'text/csv', null, true),
        ], ['HTTP_ACCEPT' => 'application/json']
    );
    $res->assertOk();
    $lines = array_values(array_filter(explode("\n", $res->streamedContent())));
    $summary = json_decode(end($lines), true);
    $batch = $summary['importBatchId'];

    $this->postJson("/api/questions/imports/{$batch}:discard")->assertOk()
        ->assertJsonPath('status', TrainingQuestionImport::DISCARDED);
    expect(TrainingQuestion::count())->toBe(0);
    expect(TrainingQuestionStaging::where('import_batch_id', $batch)->count())->toBe(0);

    @unlink($path);
});

it('refuses to confirm an already-confirmed batch', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
    file_put_contents($path, makeCsv(1, 0));
    $res = $this->call(
        'POST', '/api/questions/imports', [], [], [
            'file' => new UploadedFile($path, 'batch.csv', 'text/csv', null, true),
        ], ['HTTP_ACCEPT' => 'application/json']
    );
    $lines = array_values(array_filter(explode("\n", $res->streamedContent())));
    $batch = json_decode(end($lines), true)['importBatchId'];
    $this->postJson("/api/questions/imports/{$batch}:confirm")->assertOk();
    $this->postJson("/api/questions/imports/{$batch}:confirm")->assertStatus(409);
    @unlink($path);
});
