<?php

use App\Models\SecurityQuestion;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('authenticated user can set 3 security questions', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($user);
    $this->postJson('/api/auth/security-questions', [
        'questions' => [
            ['question_text' => 'Favorite teacher?', 'answer' => 'mrsmith'],
            ['question_text' => 'Childhood street?', 'answer' => 'maple-ave'],
            ['question_text' => 'First pet?',        'answer' => 'buddy'],
        ],
    ])->assertOk()->assertJsonPath('count', 3);

    expect(SecurityQuestion::query()->where('user_id', $user->id)->count())->toBe(3);
    // Answer hashes must not equal the plain answers.
    $rows = SecurityQuestion::query()->where('user_id', $user->id)->get();
    foreach ($rows as $r) {
        expect($r->answer_hash)->not->toBe('mrsmith')
            ->and($r->answer_hash)->not->toBe('maple-ave')
            ->and($r->answer_hash)->not->toBe('buddy');
    }
});

it('setting questions replaces any existing set', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($user);
    $this->postJson('/api/auth/security-questions', [
        'questions' => [
            ['question_text' => 'Q1', 'answer' => 'aaa'],
            ['question_text' => 'Q2', 'answer' => 'bbb'],
            ['question_text' => 'Q3', 'answer' => 'ccc'],
        ],
    ])->assertOk();

    $this->postJson('/api/auth/security-questions', [
        'questions' => [
            ['question_text' => 'Q1-new', 'answer' => 'aaa-new'],
            ['question_text' => 'Q2-new', 'answer' => 'bbb-new'],
            ['question_text' => 'Q3-new', 'answer' => 'ccc-new'],
        ],
    ])->assertOk();

    $rows = SecurityQuestion::query()->where('user_id', $user->id)->get();
    expect($rows)->toHaveCount(3);
    expect($rows->pluck('question_text')->all())->toContain('Q1-new', 'Q2-new', 'Q3-new');
});

it('list endpoint returns prompts only (no answer hashes)', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($user);
    $this->postJson('/api/auth/security-questions', [
        'questions' => [
            ['question_text' => 'Q1', 'answer' => 'aaa'],
            ['question_text' => 'Q2', 'answer' => 'bbb'],
            ['question_text' => 'Q3', 'answer' => 'ccc'],
        ],
    ])->assertOk();

    $res = $this->getJson('/api/auth/security-questions')->assertOk()->json();
    expect($res['questions'])->toHaveCount(3);
    foreach ($res['questions'] as $q) {
        expect($q)->toHaveKeys(['id', 'question_text'])
            ->and(array_key_exists('answer_hash', $q))->toBeFalse();
    }
});

it('validates that exactly 3 questions are provided', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($user);
    $this->postJson('/api/auth/security-questions', [
        'questions' => [
            ['question_text' => 'Q1', 'answer' => 'aaa'],
        ],
    ])->assertStatus(422);
});
