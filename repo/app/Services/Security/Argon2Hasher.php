<?php

namespace App\Services\Security;

/**
 * Wraps PHP's password_hash/password_verify with Argon2id and the project's
 * tuned cost parameters. We pin the algo to Argon2id (plan §0: "Argon2id for
 * password and security-question hashing") and never fall back to bcrypt.
 */
class Argon2Hasher
{
    public function __construct(private readonly array $config)
    {
    }

    public function hash(string $plain): string
    {
        return password_hash($plain, PASSWORD_ARGON2ID, [
            'memory_cost' => (int) $this->config['memory'],
            'time_cost'   => (int) $this->config['time'],
            'threads'     => (int) $this->config['threads'],
        ]);
    }

    public function verify(string $plain, string $hash): bool
    {
        $info = password_get_info($hash);
        if (($info['algo'] ?? null) !== PASSWORD_ARGON2ID) {
            return false;
        }
        return password_verify($plain, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, [
            'memory_cost' => (int) $this->config['memory'],
            'time_cost'   => (int) $this->config['time'],
            'threads'     => (int) $this->config['threads'],
        ]);
    }
}
