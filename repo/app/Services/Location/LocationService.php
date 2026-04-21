<?php

namespace App\Services\Location;

use App\Models\Location;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Crypto\PgcryptoCipher;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LocationService
{
    public function __construct(
        private readonly CoordinateMasker $masker,
        private readonly PgcryptoCipher $cipher,
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function create(User $actor, array $input): Location
    {
        $addressFull = (string) $input['addressFull'];
        // Coordinates are optional per prompt — address-only entry is allowed.
        $hasCoords = isset($input['latFull'], $input['lngFull'])
            && $input['latFull'] !== null && $input['lngFull'] !== null;
        $latFull = $hasCoords ? (float) $input['latFull'] : null;
        $lngFull = $hasCoords ? (float) $input['lngFull'] : null;

        return DB::transaction(function () use ($actor, $addressFull, $latFull, $lngFull, $hasCoords, $input) {
            $loc = new Location();
            $loc->id = (string) Str::uuid();
            $loc->tenant_id = $this->tenants->require();
            $loc->label = (string) $input['label'];
            $loc->address_masked = $this->masker->maskAddress($addressFull);
            $loc->lat_reduced = $hasCoords ? $this->masker->reducePrecision($latFull) : null;
            $loc->lng_reduced = $hasCoords ? $this->masker->reducePrecision($lngFull) : null;
            $loc->is_allowlisted = (bool) ($input['isAllowlisted'] ?? false);
            $loc->is_blocklisted = (bool) ($input['isBlocklisted'] ?? false);

            // Encrypt full-precision fields via pgcrypto; empty marker when coords are not provided.
            $loc->address_full_encrypted = $this->cipher->encrypt($addressFull);
            $loc->lat_full_encrypted = $this->cipher->encrypt($hasCoords ? (string) $latFull : '');
            $loc->lng_full_encrypted = $this->cipher->encrypt($hasCoords ? (string) $lngFull : '');
            $loc->save();

            $this->audit->record('LOCATION_CREATED', 'location', $loc->id, [
                'label' => $loc->label,
                'has_coords' => $hasCoords,
            ], actorUserId: $actor->id);

            return $loc;
        });
    }

    public function readFull(User $actor, Location $loc): array
    {
        $addressFull = $this->cipher->decrypt($loc->address_full_encrypted);
        $latPlain = $this->cipher->decrypt($loc->lat_full_encrypted);
        $lngPlain = $this->cipher->decrypt($loc->lng_full_encrypted);

        // Address-only locations store empty ciphertext for coords — preserve
        // null rather than coercing empty-string to 0.0.
        $latFull = $latPlain === '' || $latPlain === null ? null : (float) $latPlain;
        $lngFull = $lngPlain === '' || $lngPlain === null ? null : (float) $lngPlain;

        $this->audit->record('SENSITIVE_LOCATION_ACCESS', 'location', $loc->id, [
            'label' => $loc->label,
        ], actorUserId: $actor->id);

        return [
            'address' => $addressFull,
            'lat' => $latFull,
            'lng' => $lngFull,
        ];
    }
}
