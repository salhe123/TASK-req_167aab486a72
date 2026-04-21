<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only. The DB has a trigger that rejects UPDATE and DELETE on this table
 * (plan §0 invariant 3). Application code MUST NOT call save() on an existing row.
 */
class AuditLog extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'audit_logs';
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'actor_user_id',
        'action',
        'resource_type',
        'resource_id',
        'content_hash',
        'payload',
        'created_at',
    ];

    protected $casts = [
        'payload'    => 'array',
        'created_at' => 'datetime',
    ];
}
