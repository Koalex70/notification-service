<?php

namespace App\Providers\Notification;

use Illuminate\Support\Str;

class MockEmailProvider implements EmailProviderInterface
{
    public function send(string $subscriberId, string $message): ProviderResult
    {
        if (str_contains($subscriberId, 'fail-temp')) {
            return ProviderResult::temporaryFailure('Email gateway temporarily unavailable');
        }

        if (str_contains($subscriberId, 'fail-perm')) {
            return ProviderResult::permanentFailure('Invalid email address');
        }

        return ProviderResult::success('email-'.Str::uuid());
    }
}
