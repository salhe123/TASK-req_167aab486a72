<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds a tenant_id global scope and an automatic tenant_id on create.
 * RLS enforces the same isolation at the DB layer — both must be in place
 * per plan §0 invariant 1.
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            /** @var TenantContext $ctx */
            $ctx = app(TenantContext::class);
            if ($tenantId = $ctx->id()) {
                $query->where($query->getModel()->getTable().'.tenant_id', $tenantId);
            }
        });

        static::creating(function ($model) {
            if (empty($model->tenant_id)) {
                $ctx = app(TenantContext::class);
                if ($tenantId = $ctx->id()) {
                    $model->tenant_id = $tenantId;
                }
            }
        });
    }
}
