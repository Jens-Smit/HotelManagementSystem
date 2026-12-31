<?php

namespace App\Enum;

enum PaymentType: string
{
    case DEPOSIT = 'deposit';
    case FINAL = 'final';
}
