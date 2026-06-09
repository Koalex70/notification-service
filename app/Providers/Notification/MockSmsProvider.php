<?php

namespace App\Providers\Notification;

use Illuminate\Support\Str;

class MockSmsProvider implements SmsProviderInterface
{
    public function send(string $subscriberId, string $message): ProviderResult
    {
        if (str_contains($subscriberId, 'fail-temp')) {
            return ProviderResult::temporaryFailure('SMS gateway temporarily unavailable');
        }

        if (str_contains($subscriberId, 'fail-perm')) {
            return ProviderResult::permanentFailure('Invalid phone number');
        }

        return ProviderResult::success('sms-'.Str::uuid());
    }
}
