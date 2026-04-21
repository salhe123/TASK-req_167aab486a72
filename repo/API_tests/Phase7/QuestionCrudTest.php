<?php

use App\Models\TrainingQuestion;
use App\Models\TrainingQuestionVersion;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('creates, updates (appending a version), publishes, and takes a question offline', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $store = $this->postJson('/api/questions', [
        'prompt_html' => '<p>What is discovery?</p>',
        'answer_html' => '<p>It is pretrial info exchange.</p>',
        'difficulty'  => 'EASY',
        'tags'        => ['civil', 'procedure'],
    ])->assertStatus(201)->json();

    expect($store['status'])->toBe(TrainingQuestion::DRAFT);
    $qid = $store['id'];

    $update = $this->putJson("/api/questions/{$qid}", [
        'prompt_html' => '<p>What is <strong>discovery</strong>?</p>',
        'answer_html' => '<p>Revised answer.</p>',
        'difficulty'  => 'MEDIUM',
        'tags'        => ['civil'],
    ])->assertOk()->json();
    expect($update['version_no'])->toBe(2);

    // The old version is still there and unchanged.
    expect(TrainingQuestionVersion::where('question_id', $qid)->count())->toBe(2);

    $this->postJson("/api/questions/{$qid}:publish")->assertOk()
        ->assertJsonPath('status', TrainingQuestion::PUBLISHED);
    $this->postJson("/api/questions/{$qid}:offline")->assertOk()
        ->assertJsonPath('status', TrainingQuestion::OFFLINE);
});

it('rejects questions containing disallowed HTML', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $this->postJson('/api/questions', [
        'prompt_html' => '<script>alert(1)</script>',
        'answer_html' => '<p>x</p>',
        'difficulty'  => 'EASY',
    ])->assertStatus(422)->assertJsonPath('error', 'disallowed_tag');
});

it('exports questions as CSV with the documented columns and rows', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $created = $this->postJson('/api/questions', [
        'prompt_html' => '<p>Q1</p>', 'answer_html' => '<p>A1</p>',
        'difficulty' => 'MEDIUM', 'topic' => 'Discovery', 'tags' => ['civil', 'procedure'],
    ])->assertStatus(201)->json();

    $res = $this->get('/api/questions/exports?format=csv');
    $res->assertOk();

    // Parse the CSV structure rather than string-matching.
    $lines = array_values(array_filter(explode("\n", $res->streamedContent())));
    $header = str_getcsv($lines[0]);
    expect($header)->toBe(['question_id', 'version_no', 'topic', 'difficulty', 'tags', 'prompt_html', 'answer_html']);

    $row = str_getcsv($lines[1]);
    $byColumn = array_combine($header, $row);
    expect($byColumn['question_id'])->toBe($created['id'])
        ->and($byColumn['version_no'])->toBe('1')
        ->and($byColumn['topic'])->toBe('Discovery')
        ->and($byColumn['difficulty'])->toBe('MEDIUM')
        ->and($byColumn['tags'])->toBe('civil|procedure')
        ->and($byColumn['prompt_html'])->toContain('Q1');
});

it('rejects an unknown export format', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->getJson('/api/questions/exports?format=yaml')->assertStatus(400);
});
