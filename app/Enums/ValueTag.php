<?php

namespace App\Enums;

/** How valuable an item is to the factory, chosen by the user when the item is entered (no money amount is implied). */
enum ValueTag: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'High value',
            self::Medium => 'Medium value',
            self::Low => 'Low value',
        };
    }

    /** TallStackUI badge colour. */
    public function color(): string
    {
        return match ($this) {
            self::High => 'red',
            self::Medium => 'green',
            self::Low => 'blue',
        };
    }

    /** Text colour for the icon on its own. */
    public function iconClass(): string
    {
        return match ($this) {
            self::High => 'text-red-600 dark:text-red-400',
            self::Medium => 'text-green-600 dark:text-green-400',
            self::Low => 'text-blue-600 dark:text-blue-400',
        };
    }
}
