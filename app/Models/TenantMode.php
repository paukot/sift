<?php

namespace App\Models;

enum TenantMode: string
{
    case SingleAdmin = 'single_admin';
    case Personal = 'personal';
}
