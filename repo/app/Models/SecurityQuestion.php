<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SecurityQuestion extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'security_questions';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'question_text',
        'answer_hash',
    ];

    protected $hidden = ['answer_hash'];
}
