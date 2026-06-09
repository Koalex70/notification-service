<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Jobs\SendNotificationJob;
use App\Models\BulkRequest;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_skips_already_processed_notification(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-1',
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Test',
        ]);

        $notification = Notification::query()->create([
            'bulk_request_id' => $bulkRequest->id,
            'subscriber_id' => 'user-1',
            'channel' => 'sms',
            'message' => 'Test',
            'priority' => 'transactional',
            'status' => NotificationStatus::Sent,
            'sent_at' => now(),
        ]);

        $job = new SendNotificationJob($notification->id);
        $job->handle();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_job_uses_rabbitmq_connection_and_notifications_queue(): void
    {
        $job = new SendNotificationJob('notification-id');

        $this->assertSame('rabbitmq', $job->connection);
        $this->assertSame('notifications', $job->queue);
    }

    public function test_backoff_returns_jittered_delays(): void
    {
        $backoff = (new SendNotificationJob('notification-id'))->backoff();

        $this->assertCount(3, $backoff);
        $this->assertGreaterThanOrEqual(4, $backoff[0]);
        $this->assertLessThanOrEqual(6, $backoff[0]);
        $this->assertGreaterThanOrEqual(25, $backoff[1]);
        $this->assertLessThanOrEqual(35, $backoff[1]);
        $this->assertGreaterThanOrEqual(50, $backoff[2]);
        $this->assertLessThanOrEqual(70, $backoff[2]);
    }
}
