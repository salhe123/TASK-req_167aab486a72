<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\OpsReviewQueue;
use App\Services\Audit\AuditService;
use Illuminate\Http\Request;

class OpsReviewController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request)
    {
        $this->requireOps($request->user());
        $q = OpsReviewQueue::query();
        foreach (['rule_code', 'status', 'courier_id'] as $filter) {
            if ($val = $request->query($filter)) {
                $q->where($filter, $val);
            }
        }
        if ($from = $request->query('from')) { $q->where('created_at', '>=', $from); }
        if ($to   = $request->query('to'))   { $q->where('created_at', '<=', $to); }
        return response()->json(['data' => $q->orderByDesc('created_at')->limit(200)->get()]);
    }

    public function claim(Request $request, string $id)
    {
        $this->requireOps($request->user());
        $row = $this->find($id);
        if ($row->status !== OpsReviewQueue::OPEN) {
            throw DomainException::of('invalid_state', 'Queue row is not open.', 409);
        }
        $row->status = OpsReviewQueue::IN_REVIEW;
        $row->claimed_by_user_id = $request->user()->id;
        $row->save();
        $this->audit->record('OPS_REVIEW_CLAIMED', 'ops_review_queue', $row->id, [], actorUserId: $request->user()->id);
        return response()->json(['ok' => true, 'status' => $row->status]);
    }

    public function dismiss(Request $request, string $id)
    {
        $this->requireOps($request->user());
        $row = $this->find($id);
        $data = $request->validate(['resolutionNote' => ['required', 'string', 'max:2000']]);
        $row->status = OpsReviewQueue::DISMISSED;
        $row->resolution_note = $data['resolutionNote'];
        $row->save();
        $this->audit->record('OPS_REVIEW_DISMISSED', 'ops_review_queue', $row->id, ['note' => $data['resolutionNote']], actorUserId: $request->user()->id);
        return response()->json(['ok' => true]);
    }

    public function action(Request $request, string $id)
    {
        $this->requireOps($request->user());
        $row = $this->find($id);
        $data = $request->validate([
            'resolutionNote' => ['required', 'string', 'max:2000'],
            'allowBlockChange' => ['nullable', 'array'],
            'allowBlockChange.target_type' => ['required_with:allowBlockChange', 'in:COURIER,LOCATION'],
            'allowBlockChange.target_id'   => ['required_with:allowBlockChange', 'uuid'],
            'allowBlockChange.mode'        => ['required_with:allowBlockChange', 'in:ALLOW,BLOCK'],
        ]);
        $row->status = OpsReviewQueue::ACTIONED;
        $row->resolution_note = $data['resolutionNote'];

        if (! empty($data['allowBlockChange'])) {
            $entry = \App\Models\AllowBlockListEntry::query()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'tenant_id' => $row->tenant_id,
                'target_type' => $data['allowBlockChange']['target_type'],
                'target_id'   => $data['allowBlockChange']['target_id'],
                'mode'        => $data['allowBlockChange']['mode'],
                'reason'      => 'Ops queue action ' . $row->id,
                'created_by'  => $request->user()->id,
            ]);
            $row->allow_block_change_id = $entry->id;
        }
        $row->save();
        $this->audit->record('OPS_REVIEW_ACTIONED', 'ops_review_queue', $row->id, [
            'note' => $data['resolutionNote'],
            'allow_block_change_id' => $row->allow_block_change_id,
        ], actorUserId: $request->user()->id);

        return response()->json(['ok' => true, 'allow_block_change_id' => $row->allow_block_change_id]);
    }

    private function find(string $id): OpsReviewQueue
    {
        $row = OpsReviewQueue::query()->find($id);
        if (! $row) {
            throw DomainException::of('not_found', 'Queue row not found.', 404);
        }
        return $row;
    }

    private function requireOps($user): void
    {
        $this->requireAnyRole($user, ['Administrator', 'Operations']);
    }
}
