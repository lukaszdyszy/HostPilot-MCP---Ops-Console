<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case Viewer = 'viewer';
    case SupportAgent = 'support_agent';
    case Admin = 'admin';
}
