<?php

namespace App\Providers\Notification;

interface SmsProviderInterface
{
    public function send(string $subscriberId, string $message): ProviderResult;
}
