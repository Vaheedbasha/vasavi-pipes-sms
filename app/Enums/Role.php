<?php

namespace App\Enums;

/**
 * Exactly two application roles exist in V1 (docs/04_AUTHORIZATION_AND_APPROVALS.md).
 */
enum Role: string
{
    case Admin = 'admin';
    case StoresOperator = 'stores_operator';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::StoresOperator => 'Stores Operator',
        };
    }

    /** @return array<string, string> value => label, for select inputs */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
