<?php

namespace Tests\Unit;

use App\Providers\Notification\MockEmailProvider;
use App\Providers\Notification\MockSmsProvider;
use App\Providers\Notification\ProviderResultStatus;
use PHPUnit\Framework\TestCase;

class MockProvidersTest extends TestCase
{
    public function test_sms_provider_delivers_for_normal_subscriber(): void
    {
        $result = (new MockSmsProvider)->send('user-1', 'Hello');

        $this->assertSame(ProviderResultStatus::Success, $result->status);
        $this->assertStringStartsWith('sms-', $result->providerRef);
    }

    public function test_sms_provider_returns_temporary_failure(): void
    {
        $result = (new MockSmsProvider)->send('fail-temp-user', 'Hello');

        $this->assertSame(ProviderResultStatus::TemporaryFailure, $result->status);
    }

    public function test_sms_provider_returns_permanent_failure(): void
    {
        $result = (new MockSmsProvider)->send('fail-perm-user', 'Hello');

        $this->assertSame(ProviderResultStatus::PermanentFailure, $result->status);
    }

    public function test_email_provider_delivers_for_normal_subscriber(): void
    {
        $result = (new MockEmailProvider)->send('user-1', 'Hello');

        $this->assertSame(ProviderResultStatus::Success, $result->status);
        $this->assertStringStartsWith('email-', $result->providerRef);
    }
}
