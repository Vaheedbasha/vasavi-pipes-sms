<?php

namespace App\Policies;

class OutwardVoucherPolicy extends StockVoucherPolicy
{
    protected function module(): string
    {
        return 'outward';
    }
}
