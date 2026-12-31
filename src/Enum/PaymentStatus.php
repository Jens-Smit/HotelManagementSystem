<?php

namespace App\Enum;

enum PaymentStatus: string
{
    case NONE = 'none';
    case WAIT_FOR_PAY = 'wait_for_pay';
    case DEPOSIT_PAID = 'deposit_paid';
    case FULLY_PAID = 'fully_paid';
}
