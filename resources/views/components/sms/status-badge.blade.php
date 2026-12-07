@props(['status'])

@php
    // One place that defines how every workflow status looks. Always text + icon, never colour alone.
    $map = [
        'draft' => ['Draft', 'gray', 'pencil-square'],
        'pending_approval' => ['Pending approval', 'amber', 'clock'],
        'submitted' => ['Submitted', 'amber', 'clock'],
        'approved' => ['Approved', 'green', 'check-circle'],
        'rejected' => ['Rejected', 'red', 'x-circle'],
        'posted' => ['Posted', 'primary', 'check-badge'],
        'reversed' => ['Reversed', 'orange', 'arrow-uturn-left'],
        'active' => ['Active', 'green', 'check-circle'],
        'disabled' => ['Disabled', 'gray', 'no-symbol'],
        'opening_stock' => ['Opening Stock', 'primary', 'flag'],
        'inward' => ['Inward', 'green', 'arrow-down-tray'],
        'outward' => ['Outward', 'amber', 'arrow-up-tray'],
        'reversal' => ['Reversal', 'red', 'arrow-uturn-left'],
        'department_return' => ['Department Return', 'gray', 'arrow-uturn-left'],
        'supplier_return' => ['Supplier Return', 'gray', 'arrow-uturn-left'],
        'adjustment' => ['Stock Adjustment', 'gray', 'adjustments-horizontal'],
        'low_stock' => ['Low stock', 'red', 'exclamation-triangle'],
    ];
    $key = $status instanceof \BackedEnum ? $status->value : (string) $status;
    [$label, $color, $icon] = $map[$key] ?? [ucfirst(str_replace('_', ' ', $key)), 'gray', 'minus-circle'];
@endphp

<x-badge :text="$label" :color="$color" :icon="$icon" light sm {{ $attributes }} />
