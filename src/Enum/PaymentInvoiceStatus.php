<?php

namespace App\Enum;

enum PaymentInvoiceStatus: string
{
    case OPEN = 'open';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
}
