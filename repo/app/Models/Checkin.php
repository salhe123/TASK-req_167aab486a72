<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Checkin extends Model
{
    use HasUuids, BelongsToTenant;

    public const ARRIVED = 'ARRIVED';
    public const PICKED_UP = 'PICKED_UP';
    public const DELIVERED = 'DELIVERED';

    protected $table = 'checkins';

    protected $fillable = [
        'tenant_id', 'stop_id', 'type', 'server_received_at', 'observed_at',
        'photo_id', 'idempotency_key', 'late_arrival',
    ];

    protected $casts = [
        'server_received_at' => 'datetime',
        'observed_at'        => 'datetime',
        'late_arrival'       => 'boolean',
    ];

    public function stop(): BelongsTo { return $this->belongsTo(RouteStop::class, 'stop_id'); }
    public function photo(): BelongsTo { return $this->belongsTo(Photo::class); }
}
