<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingQuestion extends Model
{
    use HasUuids, BelongsToTenant;

    public const DRAFT = 'DRAFT';
    public const PUBLISHED = 'PUBLISHED';
    public const OFFLINE = 'OFFLINE';

    protected $table = 'training_questions';
    protected $fillable = ['tenant_id', 'status', 'current_version_id'];

    public function versions(): HasMany
    {
        return $this->hasMany(TrainingQuestionVersion::class, 'question_id')->orderBy('version_no');
    }
}
