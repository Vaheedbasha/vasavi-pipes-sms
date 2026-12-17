@props(['id'])

{{-- An item's name as a link to its Item Details. Where the page has a pop-up host the details open in a pop-up (with
     "Open full page" and Back); everywhere else, and for ctrl/cmd-click, it goes to the Item Details page. --}}
<a href="{{ route('sms.stock.item-details', ['item' => $id]) }}"
   x-data
   x-on:click="if ($event.ctrlKey || $event.metaKey || $event.shiftKey) return; $event.preventDefault(); document.querySelector('[data-record-popup]') ? Livewire.dispatch('modal-open', { modal: 'item', id: {{ (int) $id }}, push: true }) : Livewire.navigate($el.href)"
   {{ $attributes->class(['text-primary-600 hover:underline']) }}>{{ $slot }}</a>
