<?php

namespace App\View\Components\TallStackUi\Colors;

use Illuminate\View\Component;

/**
 * Vasavi overrides for the TallStackUI confirmation dialog.
 * Cancel is a calm neutral (never red: red is reserved for destructive confirms) and the
 * "question" confirm uses the solid Primary Blue (shade 700 keeps white text readable in both themes).
 */
class DialogColors
{
    public function cancelColors(Component $component): ?string
    {
        return 'secondary';
    }

    public function confirmColors(Component $component): array
    {
        return [
            'success' => null,
            'error' => null,
            'info' => null,
            'warning' => null,
            'question' => 'bg-primary-700 hover:bg-primary-800 focus:ring-primary-500 focus:ring-offset-primary-100 dark:ring-offset-primary-900',
        ];
    }

    public function iconColors(Component $component): array
    {
        return [
            'background' => ['success' => null, 'error' => null, 'info' => null, 'warning' => null, 'question' => null],
            'icon' => ['success' => null, 'error' => null, 'info' => null, 'warning' => null, 'question' => null],
        ];
    }

    public function backgroundColors(Component $component): array
    {
        return ['success' => null, 'error' => null, 'info' => null, 'warning' => null, 'question' => null];
    }

    public function colorfulColors(Component $component): array
    {
        return [
            'cancel' => null,
            'confirm' => ['base' => null, 'success' => null, 'error' => null, 'info' => null, 'warning' => null, 'question' => null],
        ];
    }
}
