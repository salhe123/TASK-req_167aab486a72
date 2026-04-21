<?php

use App\Services\Delivery\PhotoService;
use Illuminate\Http\UploadedFile;
use Tests\Support\LexSeed;

/**
 * Verifies the on-disk layout the plan specifies: `photo_storage/{tenantId}/{sha256}`.
 * Also asserts the file contents match the declared sha256 so the
 * integrity claim is load-bearing, not assumed.
 */
it('writes the photo to a tenant-scoped subdirectory named by sha256', function () {
    $tenant = LexSeed::tenant();

    $src = tempnam(sys_get_temp_dir(), 'px') . '.jpg';
    $bytes = "JPEGLEXROUTEPIXELS";
    file_put_contents($src, $bytes);
    $expectedSha = hash('sha256', $bytes);

    $file = new UploadedFile($src, 'evidence.jpg', 'image/jpeg', null, true);
    $photo = app(PhotoService::class)->store($file);

    $expectedDir = rtrim((string) config('lexroute.storage.photos'), '/') . '/' . $tenant->id;
    $expectedPath = $expectedDir . '/' . $expectedSha;

    expect($photo->path)->toBe($expectedPath);
    expect(is_dir($expectedDir))->toBeTrue();
    expect(is_file($expectedPath))->toBeTrue();
    expect(hash_file('sha256', $expectedPath))->toBe($expectedSha);
    expect((int) $photo->bytes)->toBe(strlen($bytes));
    expect($photo->sha256)->toBe($expectedSha);

    @unlink($expectedPath);
});

it('writes different tenants into separate subdirectories (no cross-tenant path collisions)', function () {
    $t1 = LexSeed::tenant();
    $src1 = tempnam(sys_get_temp_dir(), 'px1') . '.jpg';
    file_put_contents($src1, 'same-bytes');
    $p1 = app(PhotoService::class)->store(new UploadedFile($src1, 'a.jpg', 'image/jpeg', null, true));

    $t2 = LexSeed::tenant();
    $src2 = tempnam(sys_get_temp_dir(), 'px2') . '.jpg';
    file_put_contents($src2, 'same-bytes');
    $p2 = app(PhotoService::class)->store(new UploadedFile($src2, 'a.jpg', 'image/jpeg', null, true));

    expect($p1->tenant_id)->toBe($t1->id)
        ->and($p2->tenant_id)->toBe($t2->id)
        ->and(dirname($p1->path))->not->toBe(dirname($p2->path));

    @unlink($p1->path); @unlink($p2->path);
});
