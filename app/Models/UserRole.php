<?php

namespace App\Models;

/**
 * What an account may do (ADR 0012). The owner also operates the sources and
 * the global settings; a member has their own search over the shared data.
 */
enum UserRole: string
{
    case Owner = 'owner';
    case Member = 'member';
}
