<?php

use Tests\Support\LexSeed;

it('unauthenticated GET /requests redirects to login', function () {
    $this->get('/requests')->assertRedirect(route('login'));
});

it('unauthenticated GET /dispatch redirects to login', function () {
    $this->get('/dispatch')->assertRedirect(route('login'));
});

it('unauthenticated GET /admin/users redirects to login', function () {
    $this->get('/admin/users')->assertRedirect(route('login'));
});

it('unauthenticated GET /admin/audit redirects to login', function () {
    $this->get('/admin/audit')->assertRedirect(route('login'));
});

it('courier cannot access /dispatch (wrong role → 403)', function () {
    $tenant  = LexSeed::tenant();
    $courier = LexSeed::user($tenant);
    LexSeed::give($courier, 'Courier');
    $this->actingAs($courier);

    $this->get('/dispatch')->assertStatus(403);
});

it('attorney cannot access /admin/users (wrong role → 403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    LexSeed::give($attorney, 'Attorney');
    $this->actingAs($attorney);

    $this->get('/admin/users')->assertStatus(403);
});

it('attorney cannot access /admin/audit (wrong role → 403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    LexSeed::give($attorney, 'Attorney');
    $this->actingAs($attorney);

    $this->get('/admin/audit')->assertStatus(403);
});

it('Operations user can access /dispatch', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $this->actingAs($ops);

    $this->get('/dispatch')->assertOk();
});

it('Administrator can access /admin/users', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant);
    LexSeed::give($admin, 'Administrator');
    $this->actingAs($admin);

    $this->get('/admin/users')->assertOk();
});
