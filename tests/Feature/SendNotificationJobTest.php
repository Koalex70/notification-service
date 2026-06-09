<?php

namespace Tests\Feature;

use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\ProviderTemporaryFailureException;
use App\Jobs\SendNotificationJob;
use App\Models\BulkRequest;
use App\Models\Notification;
use App\Services\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_skips_already_delivered_notification(): void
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
            'status' => NotificationStatus::Delivered,
            'sent_at' => now(),
            'delivered_at' => now(),
            'provider_ref' => 'sms-existing',
        ]);

        (new SendNotificationJob($notification->id, NotificationPriority::Transactional))
            ->handle(app(NotificationSender::class));

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::Delivered->value,
            'provider_ref' => 'sms-existing',
        ]);
    }

    public function test_job_uses_rabbitmq_connection_and_notifications_queue(): void
    {
        $job = new SendNotificationJob('notification-id', NotificationPriority::Transactional);

        $this->assertSame('rabbitmq', $job->connection);
        $this->assertSame('notifications', $job->queue);
        $this->assertSame(10, $job->priority);
    }

    public function test_job_sets_lower_priority_for_marketing(): void
    {
        $job = new SendNotificationJob('notification-id', NotificationPriority::Marketing);

        $this->assertSame(1, $job->priority);
    }

    public function test_job_delivers_notification_via_mock_provider(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-2',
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
            'status' => NotificationStatus::Queued,
        ]);

        (new SendNotificationJob($notification->id, NotificationPriority::Transactional))
            ->handle(app(NotificationSender::class));

        $notification->refresh();

        $this->assertSame(NotificationStatus::Delivered, $notification->status);
        $this->assertNotNull($notification->sent_at);
        $this->assertNotNull($notification->delivered_at);
        $this->assertStringStartsWith('sms-', $notification->provider_ref);
    }

    public function test_job_marks_notification_as_dropped_on_permanent_failure(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-3',
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Promo',
        ]);

        $notification = Notification::query()->create([
            'bulk_request_id' => $bulkRequest->id,
            'subscriber_id' => 'fail-perm-user',
            'channel' => 'email',
            'message' => 'Promo',
            'priority' => 'marketing',
            'status' => NotificationStatus::Queued,
        ]);

        (new SendNotificationJob($notification->id, NotificationPriority::Marketing))
            ->handle(app(NotificationSender::class));

        $notification->refresh();

        $this->assertSame(NotificationStatus::Dropped, $notification->status);
        $this->assertSame('Invalid email address', $notification->error_message);
    }

    public function test_job_throws_on_temporary_provider_failure(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-4',
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Test',
        ]);

        $notification = Notification::query()->create([
            'bulk_request_id' => $bulkRequest->id,
            'subscriber_id' => 'fail-temp-user',
            'channel' => 'sms',
            'message' => 'Test',
            'priority' => 'transactional',
            'status' => NotificationStatus::Queued,
        ]);

        $this->expectException(ProviderTemporaryFailureException::class);

        (new SendNotificationJob($notification->id, NotificationPriority::Transactional))
            ->handle(app(NotificationSender::class));
    }

    public function test_backoff_returns_jittered_delays(): void
    {
        $backoff = (new SendNotificationJob('notification-id', NotificationPriority::Transactional))->backoff();

        $this->assertCount(3, $backoff);
        $this->assertGreaterThanOrEqual(4, $backoff[0]);
        $this->assertLessThanOrEqual(6, $backoff[0]);
        $this->assertGreaterThanOrEqual(25, $backoff[1]);
        $this->assertLessThanOrEqual(35, $backoff[1]);
        $this->assertGreaterThanOrEqual(50, $backoff[2]);
        $this->assertLessThanOrEqual(70, $backoff[2]);
    }
}
