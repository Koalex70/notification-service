<?php

namespace App\Providers\Notification;

readonly class ProviderResult
{
    private function __construct(
        public ProviderResultStatus $status,
        public ?string $providerRef = null,
        public ?string $errorMessage = null,
    ) {}

    public static function success(string $providerRef): self
    {
        return new self(ProviderResultStatus::Success, $providerRef);
    }

    public static function temporaryFailure(string $errorMessage): self
    {
        return new self(ProviderResultStatus::TemporaryFailure, errorMessage: $errorMessage);
    }

    public static function permanentFailure(string $errorMessage): self
    {
        return new self(ProviderResultStatus::PermanentFailure, errorMessage: $errorMessage);
    }
}
