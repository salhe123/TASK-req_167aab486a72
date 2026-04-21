<?php

use App\Exceptions\DomainException;
use App\Services\Delivery\PhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Support\LexSeed;

it('stores a valid JPEG and dedupes by sha256 on a second upload', function () {
    $tenant = LexSeed::tenant();
    /** @var PhotoService $svc */
    $svc = app(PhotoService::class);

    $tmp1 = UploadedFile::fake()->image('a.jpg', 10, 10)->move(sys_get_temp_dir(), 'a.jpg');
    $tmp2 = sys_get_temp_dir() . '/b.jpg';
    // Copy so sha256 collides AND PhotoService's MIME sniff still sees a real image.
    copy($tmp1->getRealPath(), $tmp2);

    $uploaded1 = new UploadedFile($tmp1->getRealPath(), 'a.jpg', 'image/jpeg', null, true);
    $uploaded2 = new UploadedFile($tmp2, 'b.jpg', 'image/jpeg', null, true);

    $photo1 = $svc->store($uploaded1);
    $photo2 = $svc->store($uploaded2);
    expect($photo1->id)->toBe($photo2->id);
});

it('rejects oversized photos', function () {
    LexSeed::tenant();
    $svc = app(PhotoService::class);

    $path = tempnam(sys_get_temp_dir(), 'big') . '.jpg';
    file_put_contents($path, str_repeat('x', (int) (PhotoService::MAX_BYTES + 1024)));
    $file = new UploadedFile($path, 'big.jpg', 'image/jpeg', null, true);
    try { $svc->store($file); test()->fail('Expected photo_too_large'); }
    catch (DomainException $e) { expect($e->code())->toBe('photo_too_large'); }
    @unlink($path);
});

it('rejects disallowed mime types', function () {
    LexSeed::tenant();
    $svc = app(PhotoService::class);
    $path = tempnam(sys_get_temp_dir(), 'txt') . '.txt';
    file_put_contents($path, 'hello');
    $file = new UploadedFile($path, 'x.txt', 'text/plain', null, true);
    try { $svc->store($file); test()->fail('Expected photo_invalid_type'); }
    catch (DomainException $e) { expect($e->code())->toBe('photo_invalid_type'); }
    @unlink($path);
});
