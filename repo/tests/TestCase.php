<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Blade views use `@vite(...)` which reads public/build/manifest.json.
        // We don't run `npm run build` before pest, so disable Vite in tests —
        // the rendered HTML is inspected by Dusk, not by Vitest assertions.
        $this->withoutVite();
    }
}
