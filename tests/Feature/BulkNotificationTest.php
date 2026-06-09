<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Jobs\SendNotificationJob;
use App\Models\BulkRequest;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class BulkNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_notification_creates_queued_records(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Your code is 1234',
            'subscriber_ids' => ['user-1', 'user-2'],
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['bulk_request_id', 'notifications_queued'])
            ->assertJson(['notifications_queued' => 2]);

        $this->assertDatabaseCount('bulk_requests', 1);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'user-1',
            'status' => NotificationStatus::Queued->value,
        ]);

        Queue::assertPushed(SendNotificationJob::class, 2);
        Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job) => $job->priority === 10);
    }

    public function test_bulk_notification_dispatches_marketing_jobs_with_low_priority(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Sale',
            'subscriber_ids' => ['user-1'],
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertStatus(202);

        Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job) => $job->priority === 1);
    }

    public function test_bulk_notification_requires_idempotency_key(): void
    {
        $response = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'marketing',
            'message' => 'Hello',
            'subscriber_ids' => ['user-1'],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['idempotency_key']);
    }

    public function test_duplicate_idempotency_key_returns_existing_bulk_request(): void
    {
        Queue::fake();

        $key = (string) Str::uuid();

        $first = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Newsletter',
            'subscriber_ids' => ['user-1'],
        ], ['Idempotency-Key' => $key]);

        $second = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Newsletter',
            'subscriber_ids' => ['user-1', 'user-2'],
        ], ['Idempotency-Key' => $key]);

        $first->assertStatus(202);
        $second->assertStatus(202)
            ->assertJson([
                'bulk_request_id' => $first->json('bulk_request_id'),
                'notifications_queued' => 1,
            ]);

        $this->assertEquals(1, BulkRequest::count());
        $this->assertEquals(1, Notification::count());
        Queue::assertPushed(SendNotificationJob::class, 1);
    }
}
