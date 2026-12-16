<?php

namespace App\Models;

enum TenantMode: string
{
    case SingleOwner = 'single_owner';
    case Personal = 'personal';
}
