<?php

namespace App\Providers\Notification;

enum ProviderResultStatus: string
{
    case Success = 'success';
    case TemporaryFailure = 'temporary_failure';
    case PermanentFailure = 'permanent_failure';
}
