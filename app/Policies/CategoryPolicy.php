<?php

namespace App\Policies;

class CategoryPolicy extends ApprovalMasterPolicy
{
    protected function module(): string
    {
        return 'categories';
    }
}
