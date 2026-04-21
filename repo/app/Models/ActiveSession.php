<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActiveSession extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'active_sessions';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'device_fingerprint',
        'token_id',
        'issued_at',
        'last_seen_at',
        'revoked_at',
    ];

    protected $casts = [
        'issued_at'   => 'datetime',
        'last_seen_at'=> 'datetime',
        'revoked_at'  => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('revoked_at');
    }
}
