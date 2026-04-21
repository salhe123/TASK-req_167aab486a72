<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryRequest extends Model
{
    use HasUuids, BelongsToTenant;

    public const DRAFT = 'DRAFT';
    public const SUBMITTED = 'SUBMITTED';
    public const ASSIGNED = 'ASSIGNED';
    public const IN_PROGRESS = 'IN_PROGRESS';
    public const COMPLETED = 'COMPLETED';
    public const CANCELED = 'CANCELED';

    protected $table = 'delivery_requests';

    protected $fillable = [
        'tenant_id', 'attorney_user_id', 'service_tier',
        'pickup_location_id', 'dropoff_location_id',
        'state', 'canceled_reason', 'assigned_courier_id',
        'sla_due_at', 'notes',
    ];

    protected $casts = [
        'sla_due_at' => 'datetime',
    ];

    public function stops(): HasMany
    {
        return $this->hasMany(RouteStop::class)->orderBy('sequence');
    }

    public function attorney(): BelongsTo { return $this->belongsTo(User::class, 'attorney_user_id'); }
    public function courier(): BelongsTo { return $this->belongsTo(User::class, 'assigned_courier_id'); }
    public function pickup(): BelongsTo { return $this->belongsTo(Location::class, 'pickup_location_id'); }
    public function dropoff(): BelongsTo { return $this->belongsTo(Location::class, 'dropoff_location_id'); }
}
