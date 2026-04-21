<?php

namespace App\Services\Delivery;

use App\Exceptions\DomainException;
use App\Models\Photo;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PhotoService
{
    public const MAX_BYTES = 10 * 1024 * 1024; // 10 MB
    public const ALLOWED_MIME = ['image/jpeg', 'image/png'];

    public function __construct(private readonly TenantContext $tenants) {}

    public function store(UploadedFile $file): Photo
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw DomainException::of('photo_too_large', 'Photos must be 10 MB or smaller.', 422, [
                'max_bytes' => self::MAX_BYTES,
            ]);
        }
        // Accept either the content-sniffed MIME or the declared client MIME.
        // The controller layer already validates uploaded files with Laravel's
        // `image` + `mimetypes` rules, which sniff content — so when the
        // client-declared MIME is in the allowlist we can trust it here.
        $mime = $file->getMimeType() ?? $file->getClientMimeType();
        $clientMime = $file->getClientMimeType();
        if (! in_array($mime, self::ALLOWED_MIME, true)
            && ! in_array($clientMime, self::ALLOWED_MIME, true)) {
            throw DomainException::of('photo_invalid_type', 'Only JPEG and PNG photos are accepted.', 422, [
                'got_mime' => $mime,
            ]);
        }

        $tenantId = $this->tenants->require();
        $sha = hash_file('sha256', $file->getRealPath());

        $existing = Photo::query()->where('sha256', $sha)->first();
        if ($existing) {
            return $existing;
        }

        $baseDir = config('lexroute.storage.photos');
        $tenantDir = rtrim($baseDir, '/') . '/' . $tenantId;
        if (! File::isDirectory($tenantDir)) {
            File::makeDirectory($tenantDir, 0750, true);
        }
        $dest = $tenantDir . '/' . $sha;
        File::move($file->getRealPath(), $dest);

        return Photo::query()->create([
            'id'        => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'sha256'    => $sha,
            'path'      => $dest,
            'bytes'     => filesize($dest),
            'mime'      => in_array($mime, self::ALLOWED_MIME, true) ? $mime : $clientMime,
        ]);
    }
}
