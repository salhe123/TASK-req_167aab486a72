<?php

use App\Support\SecretFile;

it('reads a secret file and trims trailing newlines', function () {
    $path = tempnam(sys_get_temp_dir(), 'sec');
    file_put_contents($path, "topsecret\n\r\n");
    expect(SecretFile::resolve($path))->toBe('topsecret');
    @unlink($path);
});

it('falls back to the provided default when the path is missing', function () {
    expect(SecretFile::resolve('/no/such/file', 'fallback'))->toBe('fallback');
    expect(SecretFile::resolve(null, 'fallback'))->toBe('fallback');
});
