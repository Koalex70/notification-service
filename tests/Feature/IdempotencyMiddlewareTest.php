<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationJob;
use App\Services\IdempotencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store('array')->flush();
    }

    public function test_returns_cached_response_for_duplicate_idempotency_key(): void
    {
        Queue::fake();

        $key = (string) Str::uuid();

        $first = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Code 1234',
            'subscriber_ids' => ['user-1'],
        ], ['Idempotency-Key' => $key]);

        $second = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'marketing',
            'message' => 'Different body',
            'subscriber_ids' => ['user-1', 'user-2'],
        ], ['Idempotency-Key' => $key]);

        $first->assertStatus(202);
        $second->assertStatus(202)
            ->assertJson($first->json());

        Queue::assertPushed(SendNotificationJob::class, 1);
    }

    public function test_idempotency_service_stores_and_reads_cached_payload(): void
    {
        $service = app(IdempotencyService::class);

        $service->cacheResponse('test-key', ['bulk_request_id' => 'uuid', 'notifications_queued' => 1], 202);

        $cached = $service->getCachedResponse('test-key');

        $this->assertSame([
            'body' => ['bulk_request_id' => 'uuid', 'notifications_queued' => 1],
            'status' => 202,
        ], $cached);
    }
}
