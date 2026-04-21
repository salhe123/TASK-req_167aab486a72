<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\TrainingQuestionAsset;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TrainingAssetController extends Controller
{
    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    private const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function upload(Request $request)
    {
        $user = $request->user();
        $this->requireAnyRole($user, ['Operations', 'Administrator']);

        $request->validate([
            'image'       => 'required|file|mimes:jpg,jpeg,png,gif,webp|max:' . (self::MAX_BYTES / 1024),
            'question_id' => 'nullable|uuid',
        ]);

        $file     = $request->file('image');
        $assetUuid = (string) Str::uuid();
        $path     = $file->storeAs(
            'training-assets/' . $this->tenants->require(),
            $assetUuid . '.' . $file->extension(),
            'local'
        );

        $asset = TrainingQuestionAsset::query()->create([
            'tenant_id'   => $this->tenants->require(),
            'question_id' => $request->input('question_id'),
            'uuid'        => $assetUuid,
            'path'        => $path,
            'mime'        => $file->getMimeType(),
            'bytes'       => $file->getSize(),
        ]);

        $this->audit->record('TRAINING_ASSET_UPLOADED', 'training_question_asset', $asset->id, [
            'bytes' => $asset->bytes,
            'mime'  => $asset->mime,
        ], actorUserId: $user->id);

        return response()->json([
            'assetId' => $asset->id,
            'uuid'    => $asset->uuid,
            'url'     => '/api/training/assets/' . $asset->uuid,
            'bytes'   => $asset->bytes,
            'mime'    => $asset->mime,
        ], 201);
    }

    public function show(Request $request, string $assetUuid)
    {
        $user = $request->user();
        $this->requireAnyRole($user, ['Operations', 'Administrator']);

        $asset = TrainingQuestionAsset::query()->where('uuid', $assetUuid)->firstOrFail();
        // Use the Storage facade so the 'local' disk can be swapped with
        // Storage::fake('local') in tests. `storage_path()` would bypass the
        // fake and point at the real filesystem path.
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        if (! $disk->exists($asset->path)) {
            throw DomainException::of('not_found', 'Asset not found.', 404);
        }
        return response($disk->get($asset->path), 200, [
            'Content-Type' => $asset->mime,
        ]);
    }
}
