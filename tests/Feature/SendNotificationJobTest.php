<?php

namespace Tests\Feature;

use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\ProviderTemporaryFailureException;
use App\Jobs\SendNotificationJob;
use App\Models\BulkRequest;
use App\Models\Notification;
use App\Providers\Notification\ProviderResult;
use App\Services\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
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

        $notification->refresh();

        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertSame('SMS gateway temporarily unavailable', $notification->error_message);
    }

    public function test_job_retries_and_delivers_after_temporary_failure(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-5',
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

        $sender = Mockery::mock(NotificationSender::class);
        $sender->shouldReceive('send')
            ->twice()
            ->andReturn(
                ProviderResult::temporaryFailure('Gateway timeout'),
                ProviderResult::success('sms-retry-ok'),
            );

        $job = new SendNotificationJob($notification->id, NotificationPriority::Transactional);

        try {
            $job->handle($sender);
        } catch (ProviderTemporaryFailureException) {
        }

        $job->handle($sender);

        $notification->refresh();

        $this->assertSame(NotificationStatus::Delivered, $notification->status);
        $this->assertSame(2, $notification->attempts);
        $this->assertSame('sms-retry-ok', $notification->provider_ref);
        $this->assertNotNull($notification->delivered_at);
    }

    public function test_failed_marks_notification_as_dropped_after_retries(): void
    {
        $bulkRequest = BulkRequest::query()->create([
            'idempotency_key' => 'job-key-6',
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
            'status' => NotificationStatus::Sent,
            'sent_at' => now(),
            'attempts' => 3,
            'error_message' => 'Gateway timeout',
        ]);

        $job = new SendNotificationJob($notification->id, NotificationPriority::Transactional);
        $job->failed(new ProviderTemporaryFailureException('Gateway timeout'));

        $notification->refresh();

        $this->assertSame(NotificationStatus::Dropped, $notification->status);
        $this->assertSame('Gateway timeout', $notification->error_message);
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
