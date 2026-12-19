<?php

declare(strict_types=1);

namespace App\Enum;

enum AuditDecision: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case PendingApproval = 'pending_approval';
    case ValidationFailed = 'validation_failed';
}
