<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BackupArchive extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'backup_archives';
    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'path', 'manifest_hash', 'bytes', 'created_at'];

    protected $casts = ['created_at' => 'datetime', 'bytes' => 'integer'];
}
