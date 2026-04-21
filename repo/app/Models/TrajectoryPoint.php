<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TrajectoryPoint extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'id',
        'tenant_id',
        'delivery_request_id',
        'courier_user_id',
        'captured_at',
        'lat_reduced',
        'lng_reduced',
        'lat_full_encrypted',
        'lng_full_encrypted',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
        'lat_reduced' => 'float',
        'lng_reduced' => 'float',
    ];
}
