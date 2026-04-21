<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Photo extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'photos';

    protected $fillable = ['tenant_id', 'sha256', 'path', 'bytes', 'mime'];
}
