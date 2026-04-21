<?php

use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('ops can upload a training asset image', function () {
    Storage::fake('local');

    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');

    Sanctum::actingAs($ops);
    $file = UploadedFile::fake()->image('asset.jpg', 100, 100);

    $this->postJson('/api/training/assets', ['image' => $file])
        ->assertStatus(201)
        ->assertJsonStructure(['uuid', 'url']);
});

it('attorney cannot upload a training asset (403)', function () {
    Storage::fake('local');

    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');

    Sanctum::actingAs($attorney);
    $file = UploadedFile::fake()->image('asset.jpg', 100, 100);

    $this->postJson('/api/training/assets', ['image' => $file])
        ->assertStatus(403);
});

it('unauthenticated upload returns 401', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->image('asset.jpg', 100, 100);

    $this->postJson('/api/training/assets', ['image' => $file])
        ->assertStatus(401);
});

it('ops can retrieve a training asset by uuid', function () {
    Storage::fake('local');

    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');

    Sanctum::actingAs($ops);
    $file = UploadedFile::fake()->image('asset.jpg', 100, 100);

    $response = $this->postJson('/api/training/assets', ['image' => $file])
        ->assertStatus(201);

    $uuid = $response->json('uuid');
    $this->getJson("/api/training/assets/{$uuid}")
        ->assertStatus(200);
});

it('attorney cannot access training asset show endpoint (403)', function () {
    Storage::fake('local');

    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');

    Sanctum::actingAs($ops);
    $file = UploadedFile::fake()->image('asset.jpg', 100, 100);
    $uuid = $this->postJson('/api/training/assets', ['image' => $file])->json('uuid');

    Sanctum::actingAs($attorney);
    $this->getJson("/api/training/assets/{$uuid}")->assertStatus(403);
});
