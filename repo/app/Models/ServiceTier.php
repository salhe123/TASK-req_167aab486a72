<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ServiceTier extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'service_tiers';

    protected $fillable = ['tenant_id', 'code', 'sla_minutes', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'sla_minutes' => 'integer',
    ];
}
