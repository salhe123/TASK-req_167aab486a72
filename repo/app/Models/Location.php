<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'locations';

    protected $fillable = [
        'tenant_id',
        'label',
        'address_masked',
        'address_full_encrypted',
        'lat_reduced',
        'lng_reduced',
        'lat_full_encrypted',
        'lng_full_encrypted',
        'is_allowlisted',
        'is_blocklisted',
    ];

    protected $casts = [
        'lat_reduced'    => 'float',
        'lng_reduced'    => 'float',
        'is_allowlisted' => 'boolean',
        'is_blocklisted' => 'boolean',
    ];
}
