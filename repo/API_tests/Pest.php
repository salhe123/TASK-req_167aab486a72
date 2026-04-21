<?php

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(TestCase::class)->in(__DIR__);
uses(RefreshDatabase::class)->in(__DIR__);
