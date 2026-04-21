<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OpsReviewQueue extends Model
{
    use HasUuids, BelongsToTenant;

    public const OPEN = 'OPEN';
    public const IN_REVIEW = 'IN_REVIEW';
    public const DISMISSED = 'DISMISSED';
    public const ACTIONED = 'ACTIONED';

    protected $table = 'ops_review_queue';

    protected $fillable = [
        'tenant_id', 'rule_code', 'courier_id', 'submitter_id', 'evidence_ref',
        'status', 'resolution_note', 'allow_block_change_id', 'claimed_by_user_id',
    ];

    protected $casts = [
        'evidence_ref' => 'array',
    ];
}
