<?php

declare(strict_types=1);

namespace App\Enum;

enum AccessScope: string
{
    case ReadOnly = 'read_only';
    case Operations = 'operations';
    case FullAdmin = 'full_admin';
}
