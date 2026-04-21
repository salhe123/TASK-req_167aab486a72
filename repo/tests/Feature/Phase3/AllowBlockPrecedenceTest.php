<?php

use App\Models\AllowBlockListEntry;
use App\Services\Rbac\AllowBlockService;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

it('ALLOW entry overrides a concurrent BLOCK entry for the same target', function () {
    $tenant  = LexSeed::tenant();
    $creator = LexSeed::user($tenant, 'Password!2345');
    $loc     = LexSeed::location($tenant);

    AllowBlockListEntry::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'target_type' => 'LOCATION', 'target_id' => $loc->id,
        'mode' => 'BLOCK', 'reason' => 'historical', 'created_by' => $creator->id,
    ]);
    AllowBlockListEntry::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'target_type' => 'LOCATION', 'target_id' => $loc->id,
        'mode' => 'ALLOW', 'reason' => 'override', 'created_by' => $creator->id,
    ]);

    // The ALLOW row must override the BLOCK — no exception.
    app(AllowBlockService::class)->assertNotBlocked('LOCATION', $loc->id);
    expect(true)->toBeTrue();
});

it('plain BLOCK without ALLOW still throws', function () {
    $tenant  = LexSeed::tenant();
    $creator = LexSeed::user($tenant, 'Password!2345');
    $loc     = LexSeed::location($tenant);

    AllowBlockListEntry::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'target_type' => 'LOCATION', 'target_id' => $loc->id,
        'mode' => 'BLOCK', 'reason' => 'block', 'created_by' => $creator->id,
    ]);

    expect(fn () => app(AllowBlockService::class)->assertNotBlocked('LOCATION', $loc->id))
        ->toThrow(\App\Exceptions\DomainException::class);
});
