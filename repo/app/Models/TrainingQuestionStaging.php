<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TrainingQuestionStaging extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'training_question_staging';
    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'import_batch_id', 'row_no', 'payload', 'errors', 'created_at'];

    protected $casts = [
        'payload'    => 'array',
        'errors'     => 'array',
        'created_at' => 'datetime',
        'row_no'     => 'integer',
    ];
}
