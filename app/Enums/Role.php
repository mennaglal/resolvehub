<?php

namespace App\Enums;

enum Role: string
{
    case Customer = 'customer';
    case SupportAgent = 'support_agent';
    case Admin = 'admin';
}
