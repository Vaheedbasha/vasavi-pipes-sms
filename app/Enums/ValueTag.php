<?php

namespace App\Enums;

/** The Value Tag of an item (High, Medium or Low), chosen by the user when the item is entered. Stored in items.value_tag. */
enum ValueTag: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }

    /** The words shown when the tag icon is hovered. */
    public function tooltip(): string
    {
        return $this->label().' value';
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
