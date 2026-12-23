<?php

namespace App\Policies;

class SupplierPolicy extends ApprovalMasterPolicy
{
    protected function module(): string
    {
        return 'suppliers';
    }
}
