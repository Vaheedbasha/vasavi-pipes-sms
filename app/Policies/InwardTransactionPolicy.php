<?php

namespace App\Policies;

class InwardTransactionPolicy extends StockVoucherPolicy
{
    protected function module(): string
    {
        return 'inward';
    }
}
