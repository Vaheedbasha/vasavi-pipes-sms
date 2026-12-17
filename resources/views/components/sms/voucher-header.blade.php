@props(['voucher', 'noun', 'back' => null, 'backLabel' => 'Back'])

{{-- Title row of a voucher detail page: code, status, reversal note and the page's actions. --}}
<header class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" wire:navigate class="mb-1 inline-flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline"><x-icon name="arrow-left" class="size-3.5" /> {{ $backLabel }}</a>
        @endif
        <h1 class="flex flex-wrap items-center gap-2 text-xl font-semibold tracking-tight text-ink">{{ $noun }} {{ $voucher->code }} <x-sms.status-badge :status="$voucher->status" /></h1>
        @if ($voucher->status === \App\Enums\VoucherStatus::Reversed)
            <p class="mt-1 text-sm text-danger">Reversed on {{ $voucher->reversed_at?->format('d M Y H:i') }}: {{ $voucher->reversal_reason }}</p>
        @endif
    </div>
    <div class="flex max-w-full flex-wrap items-center gap-2">{{ $slot }}</div>
</header>
