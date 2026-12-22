<?php

declare(strict_types=1);

namespace App\Enum;

enum ServiceType: string
{
    case WebHosting = 'web_hosting';
    case WooCommerce = 'woocommerce';
    case CustomApp = 'custom_app';
}
