<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingQuestionVersion extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'training_question_versions';
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'question_id', 'version_no', 'prompt_html', 'answer_html',
        'topic', 'difficulty', 'tags', 'created_at',
    ];

    protected $casts = [
        'tags'       => 'array',
        'created_at' => 'datetime',
        'version_no' => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(TrainingQuestion::class, 'question_id');
    }
}
