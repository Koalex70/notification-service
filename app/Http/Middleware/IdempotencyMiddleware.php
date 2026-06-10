<?php

namespace App\Http\Middleware;

use App\Services\IdempotencyService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function __construct(
        private readonly IdempotencyService $idempotencyService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $idempotencyKey = $request->header('Idempotency-Key');

        if ($idempotencyKey === null || $idempotencyKey === '') {
            return $next($request);
        }

        if ($cached = $this->idempotencyService->getCachedResponse($idempotencyKey)) {
            return $this->replayCachedResponse($cached['body']);
        }

        if (! $this->idempotencyService->acquireLock($idempotencyKey)) {
            if ($cached = $this->idempotencyService->getCachedResponse($idempotencyKey)) {
                return $this->replayCachedResponse($cached['body']);
            }

            return response()->json([
                'message' => 'A request with this idempotency key is already being processed.',
            ], 409);
        }

        try {
            $response = $next($request);

            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                $this->idempotencyService->cacheResponse(
                    $idempotencyKey,
                    $response->getData(true),
                    $response->getStatusCode(),
                );
            }

            return $response;
        } finally {
            $this->idempotencyService->releaseLock($idempotencyKey);
        }
    }

    private function replayCachedResponse(array $body): JsonResponse
    {
        return response()->json($body, 200);
    }
}
