<?php

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/api/_test_route/http404', fn () => abort(404));
    Route::get('/api/_test_route/http405', fn () => abort(405));
    Route::get('/api/_test_route/validation', function () {
        request()->validate(['name' => ['required']]);
    });
    Route::get('/api/_test_route/domain', function () {
        throw \App\Exceptions\DomainException::of('teapot', 'im a teapot', 418, ['brew' => 'hot']);
    });
    Route::get('/api/_test_route/boom', function () {
        throw new \RuntimeException('explode');
    });
});

it('renders an HTTP abort with the error envelope', function () {
    $res = $this->getJson('/api/_test_route/http404');
    $res->assertStatus(404)
        ->assertJsonStructure(['error', 'message', 'details'])
        ->assertJsonPath('error', 'not_found');
});

it('maps validation failures to the envelope', function () {
    $res = $this->getJson('/api/_test_route/validation');
    $res->assertStatus(422)
        ->assertJsonPath('error', 'validation_failed')
        ->assertJsonStructure(['details' => ['errors']]);
});

it('surfaces a DomainException with its stable code and details', function () {
    $res = $this->getJson('/api/_test_route/domain');
    $res->assertStatus(418)
        ->assertJsonPath('error', 'teapot')
        ->assertJsonPath('details.brew', 'hot');
});

it('returns a generic server_error envelope for unclassified exceptions', function () {
    $res = $this->getJson('/api/_test_route/boom');
    $res->assertStatus(500)
        ->assertJsonPath('error', 'server_error');
});
