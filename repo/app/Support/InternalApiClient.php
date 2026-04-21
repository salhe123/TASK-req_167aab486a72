<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thin client that lets Livewire components invoke the REST API surface in-process,
 * preserving the decoupled UI ↔ API contract required by the prompt.
 *
 * Behaviour:
 *   - Builds a full HTTP Request (method/path/payload) and dispatches it through
 *     the same route + middleware stack as an external client.
 *   - Primes Sanctum with the currently-authenticated Livewire user so
 *     `auth:sanctum` passes without an external token.
 *   - Returns a normalized ['status' => int, 'body' => array|string] payload so
 *     callers can branch on status without parsing JsonResponse manually.
 */
class InternalApiClient
{
    public function post(string $path, array $payload = [], array $files = []): array
    {
        return $this->dispatch('POST', $path, $payload, $files);
    }

    public function get(string $path, array $query = []): array
    {
        return $this->dispatch('GET', $path, $query);
    }

    public function put(string $path, array $payload = []): array
    {
        return $this->dispatch('PUT', $path, $payload);
    }

    public function delete(string $path, array $payload = []): array
    {
        return $this->dispatch('DELETE', $path, $payload);
    }

    private function dispatch(string $method, string $path, array $payload = [], array $files = []): array
    {
        $user = Auth::user();
        if (! $user instanceof Authenticatable) {
            return ['status' => 401, 'body' => ['error' => 'unauthenticated'], 'ok' => false];
        }

        // Mirror what Laravel's `postJson` helper does: send the payload as a
        // JSON body with matching Content-Type, so $request->input() reads
        // the keys back from the JSON stream. Passing the payload as
        // form-encoded $parameters to Request::create() worked for
        // top-level strings but dropped nulls and silently tripped `uuid`
        // rules when the Livewire caller sent a UUID alongside a null.
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $request = Request::create($path, $method, [], [], $files, [
                'HTTP_ACCEPT'   => 'application/json',
                'CONTENT_TYPE'  => 'application/json',
            ], json_encode($payload));
        } else {
            $request = Request::create($path, $method, $payload, [], $files, [
                'HTTP_ACCEPT' => 'application/json',
            ]);
        }
        $request->setUserResolver(fn () => $user);

        // Prime the sanctum guard so `auth:sanctum` accepts this in-process
        // call. actingAs() is a Sanctum helper that works outside tests too.
        Sanctum::actingAs($user);

        // Route::dispatch bypasses the HTTP kernel's exception handler, so
        // controller-thrown exceptions propagate synchronously. Catch them
        // here and render through the same ErrorEnvelopeRenderer so callers
        // always see a uniform {status, body, ok} response shape.
        try {
            /** @var Response $response */
            $response = Route::dispatch($request);
        } catch (\App\Exceptions\DomainException $e) {
            return [
                'status' => $e->status(),
                'body'   => [
                    'error'   => $e->code(),
                    'message' => $e->getMessage(),
                ] + $e->details(),
                'ok'     => false,
            ];
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Illuminate\Support\Facades\Log::debug('InternalApiClient validation_failed', [
                'path'    => $path,
                'payload' => $payload,
                'errors'  => $e->errors(),
            ]);
            return [
                'status' => 422,
                'body'   => [
                    'error'   => 'validation_failed',
                    'message' => 'The given data was invalid.',
                    'errors'  => $e->errors(),
                ],
                'ok'     => false,
            ];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return [
                'status' => $e->getStatusCode(),
                'body'   => [
                    'error'   => 'http_exception',
                    'message' => $e->getMessage() ?: 'HTTP error.',
                ],
                'ok'     => false,
            ];
        }

        $body    = (string) $response->getContent();
        $decoded = json_decode($body, true);

        return [
            'status' => $response->getStatusCode(),
            'body'   => $decoded ?? $body,
            'ok'     => $response->isSuccessful(),
        ];
    }
}
