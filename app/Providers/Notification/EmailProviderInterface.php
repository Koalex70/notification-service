<?php

namespace App\Providers\Notification;

interface EmailProviderInterface
{
    public function send(string $subscriberId, string $message): ProviderResult;
}
