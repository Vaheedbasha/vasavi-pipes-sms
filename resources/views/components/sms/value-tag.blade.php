{{-- The High / Medium / Low value tag of an item. `badge` shows icon and words; `icon` is the tag icon alone and its words appear on hover. --}}
@props(['tag' => null, 'icon' => false])
@php $t = $tag instanceof \App\Enums\ValueTag ? $tag : (is_string($tag) ? \App\Enums\ValueTag::tryFrom($tag) : null); @endphp
@if ($t)
    @if ($icon)
        <span title="{{ $t->tooltip() }}" {{ $attributes->class(['inline-flex shrink-0 cursor-help', $t->iconClass()]) }}>
            <x-icon name="tag" class="size-5" /><span class="sr-only">{{ $t->tooltip() }}</span>
        </span>
    @else
        <x-badge :text="$t->label()" icon="tag" :color="$t->color()" light sm {{ $attributes }} />
    @endif
@else
    <span class="text-muted" title="No value tag chosen yet">—</span>
@endif
