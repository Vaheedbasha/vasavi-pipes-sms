{{-- A table row that opens its record when clicked anywhere. The row's main cell holds the real link or button marked
     `data-row-open`, so keyboard and screen-reader users have the same one-step way in; links and buttons inside the row
     (quick actions, other links) keep doing their own job. --}}
<tr {{ $attributes->class(['cursor-pointer hover:bg-surface-2/60']) }}
    x-data
    x-on:click="if (! $event.target.closest('a, button, input, select, textarea, label, summary')) $el.querySelector('[data-row-open]')?.click()">
    {{ $slot }}
</tr>
