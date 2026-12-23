<?php

namespace App\Policies;

class OpeningStockPolicy extends StockVoucherPolicy
{
    protected function module(): string
    {
        return 'opening';
    }
}
