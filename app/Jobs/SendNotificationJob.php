<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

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
    ) {
        $this->onConnection('rabbitmq');
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null || $notification->status !== NotificationStatus::Queued) {
            return;
        }

    }
}
