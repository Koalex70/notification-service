<?php

namespace Tests\Feature;

use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\ProviderTemporaryFailureException;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use App\Providers\Notification\ProviderResult;
use App\Services\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class NotificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private function processPendingNotifications(): void
    {
        Notification::query()
            ->where('status', NotificationStatus::Queued)
            ->each(function (Notification $notification): void {
                (new SendNotificationJob(
                    $notification->id,
                    $notification->priority,
                ))->handle(app(NotificationSender::class));
            });
    }

    public function test_happy_path_bulk_send_delivers_and_status_is_visible(): void
    {
        $subscriberId = 'flow-user-happy';

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Your code is 5678',
            'subscriber_ids' => [$subscriberId],
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertStatus(202);

        $this->processPendingNotifications();

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => $subscriberId,
            'status' => NotificationStatus::Delivered->value,
        ]);

        $this->getJson("/api/v1/subscribers/{$subscriberId}/notifications")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonPath('data.0.message', 'Your code is 5678');
    }

    public function test_idempotent_bulk_request_does_not_duplicate_notifications(): void
    {
        $key = (string) Str::uuid();

        $first = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Weekly digest',
            'subscriber_ids' => ['flow-user-idem'],
        ], ['Idempotency-Key' => $key]);

        $second = $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Different body',
            'subscriber_ids' => ['flow-user-idem', 'flow-user-extra'],
        ], ['Idempotency-Key' => $key]);

        $first->assertStatus(202);
        $second->assertStatus(202)
            ->assertJson([
                'bulk_request_id' => $first->json('bulk_request_id'),
                'notifications_queued' => 1,
            ]);

        $this->assertDatabaseCount('notifications', 1);

        $this->processPendingNotifications();

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'flow-user-idem',
            'message' => 'Weekly digest',
            'status' => NotificationStatus::Delivered->value,
        ]);
    }

    public function test_marketing_and_transactional_priorities_are_persisted_through_delivery(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'OTP',
            'subscriber_ids' => ['flow-priority-tx'],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(202);

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Sale',
            'subscriber_ids' => ['flow-priority-mkt'],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(202);

        Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job) => $job->priority === 10);
        Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job) => $job->priority === 1);

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'flow-priority-tx',
            'priority' => NotificationPriority::Transactional->value,
        ]);

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'flow-priority-mkt',
            'priority' => NotificationPriority::Marketing->value,
        ]);
    }

    public function test_permanent_provider_failure_marks_notification_dropped(): void
    {
        $subscriberId = 'flow-fail-perm-user';

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Alert',
            'subscriber_ids' => [$subscriberId],
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertStatus(202);

        $this->processPendingNotifications();

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => $subscriberId,
            'status' => NotificationStatus::Dropped->value,
        ]);

        $this->getJson("/api/v1/subscribers/{$subscriberId}/notifications?status=dropped")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'dropped');
    }

    public function test_temporary_failure_can_be_retried_to_delivery(): void
    {
        Queue::fake();

        $subscriberId = 'flow-retry-user';

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Retry me',
            'subscriber_ids' => [$subscriberId],
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertStatus(202);

        $notification = Notification::query()->where('subscriber_id', $subscriberId)->firstOrFail();

        $sender = Mockery::mock(NotificationSender::class);
        $sender->shouldReceive('send')
            ->twice()
            ->andReturn(
                ProviderResult::temporaryFailure('Gateway timeout'),
                ProviderResult::success('sms-flow-retry'),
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

        $this->getJson("/api/v1/subscribers/{$subscriberId}/notifications")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonPath('data.0.id', $notification->id);
    }

    public function test_subscriber_list_reflects_mixed_notification_statuses(): void
    {
        Queue::fake();

        $subscriberId = 'flow-mixed-user';

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'sms',
            'priority' => 'transactional',
            'message' => 'Will deliver',
            'subscriber_ids' => [$subscriberId],
        ], ['Idempotency-Key' => (string) Str::uuid()]);

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'email',
            'priority' => 'marketing',
            'message' => 'Will drop',
            'subscriber_ids' => [$subscriberId],
        ], ['Idempotency-Key' => (string) Str::uuid()]);

        $notifications = Notification::query()
            ->where('subscriber_id', $subscriberId)
            ->orderBy('created_at')
            ->get();

        (new SendNotificationJob($notifications[0]->id, NotificationPriority::Transactional))
            ->handle(app(NotificationSender::class));

        $sender = Mockery::mock(NotificationSender::class);
        $sender->shouldReceive('send')
            ->once()
            ->andReturn(ProviderResult::permanentFailure('Mailbox unavailable'));

        (new SendNotificationJob($notifications[1]->id, NotificationPriority::Marketing))
            ->handle($sender);

        $statuses = collect(
            $this->getJson("/api/v1/subscribers/{$subscriberId}/notifications")
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->json('data')
        )
            ->pluck('status')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['delivered', 'dropped'], $statuses);
    }
}
