<?php

declare(strict_types=1);

namespace App\Enum;

enum ServiceStatus: string
{
    case Healthy = 'healthy';
    case Degraded = 'degraded';
    case Maintenance = 'maintenance';
    case Suspended = 'suspended';
}
