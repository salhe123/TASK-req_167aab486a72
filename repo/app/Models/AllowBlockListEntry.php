<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AllowBlockListEntry extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'allow_block_list_entries';

    protected $fillable = [
        'tenant_id', 'target_type', 'target_id', 'mode', 'reason', 'created_by',
    ];
}
