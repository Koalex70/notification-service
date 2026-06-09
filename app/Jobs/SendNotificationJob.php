<?php

namespace App\Jobs;

use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\ProviderTemporaryFailureException;
use App\Models\Notification;
use App\Providers\Notification\ProviderResultStatus;
use App\Services\NotificationSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $priority;

    public function backoff(): array
    {
        return [
            random_int(4, 6),
            random_int(25, 35),
            random_int(50, 70),
        ];
    }

    public function __construct(
        public string $notificationId,
        NotificationPriority $notificationPriority,
    ) {
        $this->priority = $notificationPriority->queuePriority();
        $this->onConnection('rabbitmq');
        $this->onQueue('notifications');
    }

    public function handle(NotificationSender $sender): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        if (in_array($notification->status, [NotificationStatus::Delivered, NotificationStatus::Dropped], true)) {
            return;
        }

        if ($notification->status === NotificationStatus::Queued) {
            $notification->update([
                'status' => NotificationStatus::Sent,
                'sent_at' => now(),
            ]);
        }

        $notification->increment('attempts');

        $result = $sender->send($notification->fresh());

        match ($result->status) {
            ProviderResultStatus::Success => $notification->update([
                'status' => NotificationStatus::Delivered,
                'provider_ref' => $result->providerRef,
                'delivered_at' => now(),
                'error_message' => null,
            ]),
            ProviderResultStatus::PermanentFailure => $notification->update([
                'status' => NotificationStatus::Dropped,
                'error_message' => $result->errorMessage,
            ]),
            ProviderResultStatus::TemporaryFailure => null,
        };

        if ($result->status === ProviderResultStatus::TemporaryFailure) {
            $notification->update([
                'error_message' => $result->errorMessage,
            ]);

            throw new ProviderTemporaryFailureException(
                $result->errorMessage ?? 'Provider temporarily unavailable',
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        if (in_array($notification->status, [NotificationStatus::Delivered, NotificationStatus::Dropped], true)) {
            return;
        }

        $notification->update([
            'status' => NotificationStatus::Dropped,
            'error_message' => $exception?->getMessage() ?? 'Delivery failed after maximum retries',
        ]);
    }
}
