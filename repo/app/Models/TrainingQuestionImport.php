<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TrainingQuestionImport extends Model
{
    use HasUuids, BelongsToTenant;

    public const PENDING = 'PENDING';
    public const CONFIRMED = 'CONFIRMED';
    public const DISCARDED = 'DISCARDED';

    protected $table = 'training_question_imports';
    protected $fillable = [
        'tenant_id', 'actor_user_id', 'source_filename',
        'total_rows', 'valid_rows', 'status',
    ];
}
