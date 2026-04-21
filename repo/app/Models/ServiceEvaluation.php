<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceEvaluation extends Model
{
    use HasUuids, BelongsToTenant;

    protected $table = 'service_evaluations';
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'delivery_request_id',
        'submitted_by_user_id',
        'timeliness',
        'professionalism',
        'handling',
        'communication',
        'overall_score',
        'comment_encrypted',
        'created_at',
    ];

    protected $casts = [
        'created_at'      => 'datetime',
        'overall_score'   => 'float',
        'timeliness'      => 'integer',
        'professionalism' => 'integer',
        'handling'        => 'integer',
        'communication'   => 'integer',
    ];

    public function deliveryRequest(): BelongsTo { return $this->belongsTo(DeliveryRequest::class); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by_user_id'); }

    public function dimensions(): array
    {
        return [$this->timeliness, $this->professionalism, $this->handling, $this->communication];
    }
}
