<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Models\BulkRequest;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriberNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_notifications_for_subscriber(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'key-1',
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Hello',
        ]);

        Notification::query()->create([
            'bulk_request_id' => $bulkRequest->id,
            'subscriber_id' => 'user-1',
            'channel' => 'sms',
            'message' => 'Hello',
            'priority' => 'transactional',
            'status' => NotificationStatus::Queued,
        ]);

        Notification::query()->create([
            'bulk_request_id' => $bulkRequest->id,
            'subscriber_id' => 'user-2',
            'channel' => 'sms',
            'message' => 'Hello',
            'priority' => 'transactional',
            'status' => NotificationStatus::Queued,
        ]);

        $response = $this->getJson('/api/v1/subscribers/user-1/notifications');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subscriber_id', null)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure([
                'data' => [['id', 'channel', 'message', 'priority', 'status', 'created_at']],
                'meta' => ['current_page', 'total'],
            ]);
    }

    public function test_filters_notifications_by_status(): void
    {
        foreach (['key-2a', 'key-2b'] as $key) {
            $bulkRequest = BulkRequest::query()->create([
                'idempotency_key' => $key,
                'channel' => 'email',
                'priority' => 'marketing',
                'message' => 'Promo',
            ]);

            Notification::query()->create([
                'bulk_request_id' => $bulkRequest->id,
                'subscriber_id' => 'user-1',
                'channel' => 'email',
                'message' => 'Promo',
                'priority' => 'marketing',
                'status' => $key === 'key-2a' ? NotificationStatus::Queued : NotificationStatus::Delivered,
                'delivered_at' => $key === 'key-2b' ? now() : null,
            ]);
        }

        $response = $this->getJson('/api/v1/subscribers/user-1/notifications?status=delivered');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'delivered');
    }

    public function test_returns_empty_list_for_unknown_subscriber(): void
    {
        $response = $this->getJson('/api/v1/subscribers/unknown/notifications');

        $response->assertOk()
            ->assertJson(['data' => [], 'meta' => ['current_page' => 1, 'total' => 0]]);
    }

    public function test_rejects_invalid_status_filter(): void
    {
        $response = $this->getJson('/api/v1/subscribers/user-1/notifications?status=foo');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }
}
