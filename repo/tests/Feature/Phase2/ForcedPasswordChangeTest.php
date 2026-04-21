<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AuthService;

it('marks must_change_password after recovery', function () {
    /** @var AuthService $auth */
    $auth = app(AuthService::class);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->withPassword('OriginalPassword12')->create(['username' => 'dan']);

    // Seed 2 security questions so 2-of-N can match.
    $hasher = app(\App\Services\Security\Argon2Hasher::class);
    foreach ([['What is your pet?', 'fluffy'], ['What is your town?', 'sf'], ['What is your car?', 'pinto']] as [$q, $a]) {
        \App\Models\SecurityQuestion::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'question_text' => $q,
            'answer_hash' => $hasher->hash($a),
        ]);
    }

    $temp = $auth->recoveryVerify($user, iterator_to_array(
        collect(\App\Models\SecurityQuestion::where('user_id', $user->id)->get())
            ->mapWithKeys(fn ($q) => [$q->id => match ($q->question_text) {
                'What is your pet?' => 'fluffy',
                'What is your town?' => 'sf',
                default => 'pinto',
            }])
    ));

    $user->refresh();
    expect($user->must_change_password)->toBeTrue()
        ->and($temp)->toBeString()
        ->and(strlen($temp))->toBe(16);
});
