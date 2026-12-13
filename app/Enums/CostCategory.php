<?php

namespace App\Enums;

/**
 * What a cost in the public ledger paid for. SMS is not a case: each SMS records its own
 * cost in sms_messages, and the ledger adds that in, so it is never entered twice.
 */
enum CostCategory: string
{
    case Storage = 'storage';
    case Server = 'server';
    case Domain = 'domain';
    case PaymentFees = 'payment_fees';
    case Other = 'other';
}
