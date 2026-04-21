<?php

namespace App\Exceptions;

use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Wraps every error response to the project-wide envelope:
 *   { "error": "<code>", "message": "<human>", "details": { ... } }
 *
 * Never leaks stack traces. Cross-tenant resource misses surface as 404 not_found.
 */
class ErrorEnvelopeRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return self::renderApi($e);
        });
    }

    public static function renderApi(Throwable $e)
    {
        [$status, $code, $message, $details] = self::classify($e);

        return response()->json([
            'error'   => $code,
            'message' => $message,
            'details' => $details,
        ], $status);
    }

    private static function classify(Throwable $e): array
    {
        if ($e instanceof DomainException) {
            return [$e->status(), $e->code(), $e->getMessage(), $e->details()];
        }

        if ($e instanceof ValidationException) {
            return [422, 'validation_failed', 'The submitted data is invalid.', [
                'errors' => $e->errors(),
            ]];
        }

        if ($e instanceof AuthenticationException) {
            return [401, 'unauthenticated', 'Authentication is required.', []];
        }

        if ($e instanceof AuthorizationException) {
            return [403, 'forbidden', 'You do not have access to this resource.', []];
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            return [$status, self::codeForStatus($status), $e->getMessage() ?: self::messageForStatus($status), []];
        }

        return [500, 'server_error', 'An unexpected error occurred.', []];
    }

    private static function codeForStatus(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            422 => 'validation_failed',
            423 => 'locked',
            429 => 'too_many_requests',
            default => 'server_error',
        };
    }

    private static function messageForStatus(int $status): string
    {
        return match ($status) {
            400 => 'The request was malformed.',
            401 => 'Authentication is required.',
            403 => 'You do not have access to this resource.',
            404 => 'Resource not found.',
            405 => 'Method not allowed.',
            409 => 'The request conflicts with the current state.',
            422 => 'The submitted data is invalid.',
            423 => 'The resource is locked.',
            429 => 'Too many requests.',
            default => 'An unexpected error occurred.',
        };
    }
}
