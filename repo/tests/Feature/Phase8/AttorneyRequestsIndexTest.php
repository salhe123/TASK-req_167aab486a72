<?php

use App\Livewire\Attorney\RequestsIndex;
use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;
use Livewire\Livewire;

it('renders the attorney requests index and filters by state', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');

    $req = LexSeed::deliveryRequest($tenant, $attorney, LexSeed::user($tenant, 'Password!2345'), DeliveryRequest::SUBMITTED);

    $this->actingAs($attorney);
    Livewire::test(RequestsIndex::class)
        ->set('stateFilter', 'SUBMITTED')
        ->assertSee($req->id);
});

it('attorney sees only own requests, not other attorneys requests', function () {
    $tenant = LexSeed::tenant();

    $attorneyA = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyA, 'Attorney');
    $attorneyB = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyB, 'Attorney');
    $courier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');

    $reqA = LexSeed::deliveryRequest($tenant, $attorneyA, $courier, DeliveryRequest::SUBMITTED);
    $reqB = LexSeed::deliveryRequest($tenant, $attorneyB, $courier, DeliveryRequest::SUBMITTED);

    $this->actingAs($attorneyA);
    Livewire::test(RequestsIndex::class)
        ->assertSee($reqA->id)
        ->assertDontSee($reqB->id);
});

it('ops sees all tenant requests regardless of owner', function () {
    $tenant = LexSeed::tenant();

    $attorneyA = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyA, 'Attorney');
    $attorneyB = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyB, 'Attorney');
    $ops = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $courier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');

    $reqA = LexSeed::deliveryRequest($tenant, $attorneyA, $courier, DeliveryRequest::SUBMITTED);
    $reqB = LexSeed::deliveryRequest($tenant, $attorneyB, $courier, DeliveryRequest::SUBMITTED);

    $this->actingAs($ops);
    Livewire::test(RequestsIndex::class)
        ->assertSee($reqA->id)
        ->assertSee($reqB->id);
});
