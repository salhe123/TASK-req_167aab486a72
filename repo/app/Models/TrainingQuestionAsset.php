<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingQuestionAsset extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'training_question_assets';

    protected $fillable = ['tenant_id', 'question_id', 'uuid', 'path', 'mime', 'bytes'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(TrainingQuestion::class, 'question_id');
    }
}
