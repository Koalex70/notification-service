<?php

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Models\Notification;
use App\Providers\Notification\EmailProviderInterface;
use App\Providers\Notification\ProviderResult;
use App\Providers\Notification\SmsProviderInterface;

class NotificationSender
{
    public function __construct(
        private readonly SmsProviderInterface $smsProvider,
        private readonly EmailProviderInterface $emailProvider,
    ) {}

    public function send(Notification $notification): ProviderResult
    {
        return match ($notification->channel) {
            NotificationChannel::Sms => $this->smsProvider->send(
                $notification->subscriber_id,
                $notification->message,
            ),
            NotificationChannel::Email => $this->emailProvider->send(
                $notification->subscriber_id,
                $notification->message,
            ),
        };
    }
}
