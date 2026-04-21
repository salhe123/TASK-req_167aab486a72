<?php

it('GET /health returns 200', function () {
    $this->getJson('/health')->assertOk()->assertJson(['ok' => true]);
});

it('GET /health/ready returns 200 when KEK is present', function () {
    $this->getJson('/health/ready')->assertOk()->assertJson(['ok' => true]);
});
