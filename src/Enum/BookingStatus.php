<?php

namespace App\Enum;

enum BookingStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case WAIT_FOR_PAY = 'wait_for_pay';
    case CANCELLED = 'cancelled';
    case BLOCKED = 'blocked';
}
