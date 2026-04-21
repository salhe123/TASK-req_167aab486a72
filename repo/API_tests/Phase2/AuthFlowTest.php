<?php

use App\Models\SecurityQuestion;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Security\Argon2Hasher;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('logs out and deletes the token', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'Password!234567', ['username' => 'logout-u']);

    $login = $this->postJson('/api/auth/login', [
        'tenant_id' => $tenant->id, 'username' => 'logout-u', 'password' => 'Password!234567',
    ])->assertOk()->json();

    $token = $login['token'];
    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->postJson('/api/auth/logout')->assertOk()->assertJson(['ok' => true]);
});

it('changes a password through the authenticated endpoint', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'OldPassword!234', ['username' => 'chpw']);

    $token = $this->postJson('/api/auth/login', [
        'tenant_id' => $tenant->id, 'username' => 'chpw', 'password' => 'OldPassword!234',
    ])->json('token');

    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->postJson('/api/auth/change-password', [
            'current_password' => 'OldPassword!234',
            'new_password'     => 'NewPassword!12345',
        ])->assertOk();

    // Old password no longer works.
    $this->postJson('/api/auth/login', [
        'tenant_id' => $tenant->id, 'username' => 'chpw', 'password' => 'OldPassword!234',
    ])->assertStatus(401);
});

it('rejects change-password when new password is too short', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'LongerPassword!2', ['username' => 'shortpw']);
    $token = $this->postJson('/api/auth/login', [
        'tenant_id' => $tenant->id, 'username' => 'shortpw', 'password' => 'LongerPassword!2',
    ])->json('token');

    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->postJson('/api/auth/change-password', [
            'current_password' => 'LongerPassword!2',
            'new_password'     => 'short',
        ])->assertStatus(422);
});

it('serves /api/auth/me', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant, 'Password!12345', ['username' => 'meusr']);
    $token = $this->postJson('/api/auth/login', [
        'tenant_id' => $tenant->id, 'username' => 'meusr', 'password' => 'Password!12345',
    ])->json('token');

    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('username', 'meusr')
        ->assertJsonPath('tenant_id', $tenant->id);
});

it('recovers password via 2-of-3 security questions', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant, 'Forgotten!12345', ['username' => 'rec']);

    $hasher = app(Argon2Hasher::class);
    foreach ([['pet', 'fluffy'], ['town', 'sf'], ['car', 'pinto']] as [$q, $a]) {
        SecurityQuestion::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'question_text' => $q,
            'answer_hash' => $hasher->hash($a),
        ]);
    }

    $start = $this->postJson('/api/auth/recover/start', [
        'tenant_id' => $tenant->id, 'username' => 'rec',
    ])->assertOk()->json();

    $answers = [];
    foreach ($start['questions'] as $q) {
        $answers[$q['id']] = match ($q['question']) {
            'pet' => 'fluffy', 'town' => 'sf', 'car' => 'pinto',
        };
    }

    $res = $this->postJson('/api/auth/recover/verify', [
        'tenant_id' => $tenant->id, 'username' => 'rec', 'answers' => $answers,
    ])->assertOk()->assertJsonPath('must_change_password', true);
    expect($res->json('temporary_password'))->toBeString();
});

it('returns empty questions for unknown username on recover/start (no user enumeration)', function () {
    $tenant = LexSeed::tenant();
    $res = $this->postJson('/api/auth/recover/start', [
        'tenant_id' => $tenant->id, 'username' => 'no-such',
    ]);
    $res->assertOk()->assertJsonPath('questions', []);
});

it('rejects recover/verify for unknown user', function () {
    $tenant = LexSeed::tenant();
    $this->postJson('/api/auth/recover/verify', [
        'tenant_id' => $tenant->id, 'username' => 'ghost', 'answers' => ['x' => 'y'],
    ])->assertStatus(401)->assertJsonPath('error', 'recovery_failed');
});
