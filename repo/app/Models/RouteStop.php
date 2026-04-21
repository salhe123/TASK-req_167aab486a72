<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RouteStop extends Model
{
    use HasUuids, BelongsToTenant;

    public const PICKUP = 'PICKUP';
    public const DROP = 'DROP';

    protected $table = 'route_stops';

    protected $fillable = [
        'tenant_id', 'delivery_request_id', 'sequence', 'location_id', 'stop_type', 'mile_estimate',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'mile_estimate' => 'float',
    ];

    public function deliveryRequest(): BelongsTo { return $this->belongsTo(DeliveryRequest::class); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function checkins(): HasMany { return $this->hasMany(Checkin::class, 'stop_id'); }
}
