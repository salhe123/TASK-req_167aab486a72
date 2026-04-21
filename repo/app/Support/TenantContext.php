<?php

namespace App\Support;

/**
 * Request-scoped holder for the active tenant. Set once by TenancyMiddleware,
 * read by models (via BelongsToTenant scope) and by any code that needs to
 * know "who are we acting as right now".
 */
class TenantContext
{
    private ?string $tenantId = null;

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function set(?string $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    public function require(): string
    {
        if (! $this->tenantId) {
            throw new \LogicException('TenantContext is not set; this code path requires an authenticated tenancy.');
        }
        return $this->tenantId;
    }
}
