<?php

namespace App\Policies;

class ItemPolicy extends ApprovalMasterPolicy
{
    protected function module(): string
    {
        return 'items';
    }
}
