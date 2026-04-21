<?php

namespace App\Providers;

use App\Support\TenantContext;
use App\Services\Crypto\KekProvider;
use App\Services\Crypto\PgcryptoCipher;
use App\Services\Security\Argon2Hasher;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Sanctum v4+ no longer registers default migrations automatically
        // (they must be published with `vendor:publish --tag=sanctum-migrations`),
        // so there is nothing to "ignore" here. Our custom
        // `2026_04_20_000012_create_personal_access_tokens_table.php` runs
        // in place of the Sanctum-published default.

        $this->app->singleton(TenantContext::class);
        $this->app->singleton(KekProvider::class);
        $this->app->singleton(PgcryptoCipher::class);

        $this->app->singleton(Argon2Hasher::class, function () {
            return new Argon2Hasher(config('lexroute.argon'));
        });
    }

    public function boot(): void
    {
        //
    }
}
