<?php

namespace App\Services;

use Illuminate\Contracts\Cache\Repository;

class IdempotencyService
{
    private const RESPONSE_TTL_SECONDS = 86400;

    private const LOCK_TTL_SECONDS = 60;

    public function __construct(
        private readonly Repository $store,
    ) {}

    public function getCachedResponse(string $idempotencyKey): ?array
    {
        return $this->store->get($this->responseKey($idempotencyKey));
    }

    public function cacheResponse(string $idempotencyKey, array $body, int $status): void
    {
        $this->store->put(
            $this->responseKey($idempotencyKey),
            ['body' => $body, 'status' => $status],
            self::RESPONSE_TTL_SECONDS,
        );
    }

    public function acquireLock(string $idempotencyKey): bool
    {
        return $this->store->add($this->lockKey($idempotencyKey), true, self::LOCK_TTL_SECONDS);
    }

    public function releaseLock(string $idempotencyKey): void
    {
        $this->store->forget($this->lockKey($idempotencyKey));
    }

    private function responseKey(string $idempotencyKey): string
    {
        return "idempotency:response:{$idempotencyKey}";
    }

    private function lockKey(string $idempotencyKey): string
    {
        return "idempotency:lock:{$idempotencyKey}";
    }
}
