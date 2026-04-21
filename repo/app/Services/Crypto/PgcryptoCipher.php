<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\DB;

/**
 * Encrypt/decrypt helpers that execute inside PostgreSQL via pgcrypto.
 *
 * We encode the ciphertext as a hex string (`encode(..., 'hex')`) so
 * downstream Eloquent writes can bind it as a plain TEXT parameter. Sending
 * raw BYTEA bytes as a parameter often trips Postgres' UTF-8 validation on
 * the wire. Decrypt decodes the hex back to bytea before pgp_sym_decrypt.
 *
 * BYTEA values returned by pdo_pgsql can come back as PHP stream resources
 * (bytea_output = escape), so the helpers below tolerate either.
 */
class PgcryptoCipher
{
    public function __construct(private readonly KekProvider $kek) {}

    public function encrypt(string $plaintext): string
    {
        $kek = $this->kek->get();
        $row = DB::selectOne(
            "SELECT encode(pgp_sym_encrypt(?::text, ?::text), 'hex') AS cipher",
            [$plaintext, $kek],
        );
        $cipher = $row->cipher;
        if (is_resource($cipher)) {
            $cipher = stream_get_contents($cipher);
        }
        return (string) $cipher;
    }

    public function decrypt(mixed $cipher): string
    {
        if (is_resource($cipher)) {
            $cipher = stream_get_contents($cipher);
        }
        $cipher = (string) $cipher;
        if ($cipher === '') {
            return '';
        }

        $kek = $this->kek->get();

        // Hex ciphertexts are pure ASCII [0-9a-f]. If the value already looks
        // like bytea (contains non-hex bytes), decrypt it directly — lets us
        // keep reading legacy rows written before the hex switch.
        $isHex = (bool) preg_match('/^[0-9a-f]+$/i', $cipher);

        if ($isHex) {
            $row = DB::selectOne(
                "SELECT pgp_sym_decrypt(decode(?, 'hex')::bytea, ?::text) AS plain",
                [$cipher, $kek],
            );
        } else {
            $row = DB::selectOne(
                'SELECT pgp_sym_decrypt(?::bytea, ?::text) AS plain',
                [$cipher, $kek],
            );
        }
        return (string) $row->plain;
    }
}
