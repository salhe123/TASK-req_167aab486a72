<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Domain-level failure. Every throw is surfaced through the error envelope
 * with a stable `code` string; callers (tests, clients) assert on `error`,
 * not on message text.
 *
 * The internal property is named `$errorCode` — not `$code` — because PHP 8.4
 * no longer lets a subclass redeclare the parent `Exception::$code` as
 * `readonly`.
 */
class DomainException extends RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $status = 400,
        private readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function code(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function details(): array
    {
        return $this->details;
    }

    public static function of(string $code, string $message, int $status = 400, array $details = []): self
    {
        return new self($code, $message, $status, $details);
    }
}
