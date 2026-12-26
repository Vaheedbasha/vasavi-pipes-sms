@php
    use App\Services\ItemPhoto;

    $qty = fn ($v) => number_format((float) $v, 2);
    $link = 'font-mono text-xs text-primary-600 hover:underline';
@endphp

<div>
    @unless ($embedded)
    <x-sms.page-header title="Item Details" description="Pick an item to see its stock, every receipt and issue, and how it is used."
        :back="$record ? route('sms.stock.item-details') : null" back-label="All items">
        <x-slot:actions>
            @if (! $record)
                @can('create', \App\Models\Item::class)
                    <x-button text="Add new item" icon="plus" wire:click="open('item-form')" />
                @endcan
            @endif
        </x-slot:actions>
    </x-sms.page-header>
    @endunless

    {{-- Category and Supplier only help to find an item; once one is open its card already shows both. --}}
    <div @class(['mb-4 grid gap-3', 'sm:grid-cols-3' => ! $record, 'sm:max-w-xl' => $record, 'hidden' => $embedded])>
        @unless ($record)
            <x-select.native wire:model.live="category" label="Category">
                <option value="">All categories</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </x-select.native>
        @endunless
        <div wire:key="item-picker-{{ $category }}-{{ $supplier }}">
            <x-select.styled wire:model.live="item" label="Item" searchable :options="$itemOptions" select="label:label|value:value" placeholder="Search by name or code" />
        </div>
        @unless ($record)
            <x-select.styled wire:model.live="supplier" label="Supplier" searchable :options="$supplierOptions" select="label:label|value:value" placeholder="All suppliers" />
        @endunless
    </div>

    @if (! $record)
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <x-toggle wire:model.live="low" label="Equal to or below minimum stock" />
            <x-sms.export-menu />
        </div>

        <x-sms.panel flush :title="$list->total().' '.\Illuminate\Support\Str::plural('item', $list->total())">
            <div class="sms-scroll overflow-x-auto">
                <style>@media (max-width: 639px) { .item-list-table td:nth-child(1)::before { content: "Sl no" } .item-list-table td:nth-child(2)::before { content: "Item name" } .item-list-table td:nth-child(3)::before { content: "Item code" } .item-list-table td:nth-child(4)::before { content: "Category" } @if ($admin).item-list-table td.col-price::before { content: "Price per item" } .item-list-table td.col-value::before { content: "Value" } @endif.item-list-table td.col-uom::before { content: "UOM" } .item-list-table td.col-qty::before { content: "Qty" } .item-list-table td.col-min::before { content: "Min stock" } .item-list-table td.col-tag::before { content: "Value Tag" } }</style>
                <table class="sms-stack sms-card-table item-list-table w-full text-sm sm:min-w-[48rem]">
                    <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Sl no</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Item name</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Item code</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Category</th>
                            @if ($admin)<th scope="col" class="px-3 py-2 text-right font-medium">Price per item</th>@endif
                            <th scope="col" class="px-3 py-2 text-left font-medium">UOM</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Qty</th>
                            @if ($admin)<th scope="col" class="px-3 py-2 text-right font-medium">Value</th>@endif
                            <th scope="col" class="px-3 py-2 text-right font-medium">Min stock</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Value Tag</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line text-ink">
                        @forelse ($list as $row)
                            @php $isLow = (float) ($row->balance?->quantity ?? 0) <= (float) $row->min_stock && (float) $row->min_stock > 0; @endphp
                            <x-sms.row wire:key="row-{{ $row->id }}">
                                <td class="px-3 py-2.5 text-muted">{{ $list->firstItem() + $loop->index }}</td>
                                <td class="px-3 py-2.5 font-medium">
                                    <a href="{{ route('sms.stock.item-details', array_filter(['category' => $category, 'item' => $row->id])) }}" wire:navigate data-row-open class="hover:underline">{{ $row->name }}</a>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs">{{ $row->code }}</td>
                                <td class="px-3 py-2.5">{{ $row->category?->name }}</td>
                                @if ($admin)<td class="col-price whitespace-nowrap px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) ($row->balance?->wac ?? 0), 2) }}</td>@endif
                                <td class="col-uom px-3 py-2.5">{{ $row->uom?->name }}</td>
                                <td class="col-qty px-3 py-2.5 text-right tabular-nums">
                                    @if ($isLow)
                                        <x-badge :text="$qty($row->balance?->quantity ?? 0)" color="red" light sm />
                                    @else
                                        {{ $qty($row->balance?->quantity ?? 0) }}
                                    @endif
                                </td>
                                @if ($admin)<td class="col-value whitespace-nowrap px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) ($row->balance?->stock_value ?? 0), 2) }}</td>@endif
                                <td class="col-min px-3 py-2.5 text-right tabular-nums text-muted">{{ $qty($row->min_stock) }}</td>
                                <td class="col-tag whitespace-nowrap px-3 py-2.5"><x-sms.value-tag :tag="$row->value_tag" /></td>
                            </x-sms.row>
                        @empty
                            <tr><td colspan="10" class="px-4 py-10 text-center text-sm text-muted">No items match these choices.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($list->hasPages())
                <div class="border-t border-line px-4 py-3">{{ $list->links() }}</div>
            @endif
        </x-sms.panel>
    @else
        @php
            $stock = (float) ($record->balance?->quantity ?? 0);
            $min = (float) $record->min_stock;
            $low = $min > 0 && $stock <= $min;
            $photoUrl = ItemPhoto::url($record);
        @endphp

        <x-sms.panel class="mb-4">
            <div class="flex flex-col gap-4 sm:flex-row">
                @if ($photoUrl)
                    <a href="{{ $photoUrl }}" target="_blank" rel="noopener" class="shrink-0 self-start">
                        <img src="{{ $photoUrl }}" alt="Photo of {{ $record->name }}" class="size-28 rounded-lg border border-line object-cover">
                    </a>
                @else
                    <div class="flex size-28 shrink-0 flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-line bg-surface-2 text-xs text-muted">
                        <x-icon name="photo" class="size-7" /> No photo
                    </div>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="flex items-center gap-1.5 text-lg font-semibold leading-tight text-ink">{{ $record->name }} <x-sms.value-tag :tag="$record->value_tag" icon /></h2>
                            <p class="mt-0.5 font-mono text-xs text-muted">{{ $record->code }}</p>
                        </div>
                        <div @class(['flex flex-wrap items-center gap-2', 'hidden' => $embedded])>
                            @if ($record->newQuery()->selectable()->whereKey($record->id)->exists())
                                @can('create', \App\Models\InwardTransaction::class)
                                    <x-button text="Inward" icon="arrow-down-tray" wire:click="open('inward-form')" />
                                @endcan
                                @can('create', \App\Models\OutwardVoucher::class)
                                    <x-button text="Outward" icon="arrow-up-tray" color="secondary" outline wire:click="open('outward-form')" />
                                @endcan
                            @endif
                            @can('update', $record)
                                <button type="button" wire:click="open('item-form', {{ $record->id }})" title="Edit item details" aria-label="Edit item details"
                                   class="flex size-9 items-center justify-center rounded-md border border-line bg-surface text-muted hover:bg-surface-2 hover:text-primary-600"><x-icon name="pencil-square" class="size-5" /></button>
                            @endcan
                        </div>
                    </div>

                    <dl @class(['mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-sm', 'lg:grid-cols-5' => $admin, 'lg:grid-cols-4' => ! $admin])>
                        <div><dt class="text-xs text-muted">Category</dt><dd class="mt-1 text-ink">{{ $record->category?->name }}</dd></div>
                        <div><dt class="text-xs text-muted">UOM</dt><dd class="mt-1 text-ink">{{ $record->uom?->name }}</dd></div>
                        <div>
                            <dt class="text-xs text-muted">In stock</dt>
                            <dd class="mt-0.5">
                                <span @class(['inline-flex items-center gap-x-1.5 rounded-md border px-2 py-0.5 font-semibold tabular-nums', 'border-danger/40 bg-danger/10 text-danger' => $low, 'border-success/40 bg-success/10 text-success' => ! $low])>
                                    <x-icon :name="$low ? 'exclamation-triangle' : 'check-circle'" class="size-4" />
                                    {{ $qty($stock) }} {{ $record->uom?->name }}
                                </span>
                                <span @class(['mt-0.5 block text-xs font-medium', 'text-danger' => $low, 'text-success' => ! $low])>{{ $low ? ($stock < $min ? 'Below minimum' : 'At minimum') : ($min > 0 ? 'Above minimum' : 'No minimum set') }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">Min stock</dt>
                            <dd class="mt-0.5"><span class="inline-flex rounded-md border border-line bg-surface-2 px-2 py-0.5 font-semibold tabular-nums text-ink">{{ $qty($min) }} {{ $record->uom?->name }}</span></dd>
                        </div>
                        @if ($admin)
                            <div>
                                <dt class="text-xs text-muted">Current stock value</dt>
                                <dd class="mt-1 font-semibold tabular-nums text-ink">₹{{ number_format((float) ($record->balance?->stock_value ?? 0), 2) }}</dd>
                            </div>
                        @endif
                    </dl>

                    <p class="mt-2 text-sm">
                        <span class="text-xs text-muted">Description:</span>
                        <span class="whitespace-pre-line break-words text-ink">{{ $record->description ?: 'No description added.' }}</span>
                    </p>
                </div>
            </div>

            <details class="group mt-3 border-t border-line pt-2" wire:key="suppliers-of-{{ $record->id }}">
                <summary class="flex list-none items-center justify-between gap-2 rounded-md py-1 text-sm font-medium text-ink [&::-webkit-details-marker]:hidden">
                    <span>Suppliers of this item <span class="text-muted">({{ $suppliers->count() }})</span></span>
                    <x-icon name="chevron-down" class="size-4 text-muted transition-transform group-open:rotate-180" />
                </summary>
                @if ($suppliers->isEmpty())
                    <p class="py-2 text-xs text-muted">This item has not been received from a supplier yet.</p>
                @else
                    <ul class="sms-scroll max-h-48 divide-y divide-line overflow-y-auto">
                        @foreach ($suppliers as $s)
                            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-0.5 py-1.5 text-sm">
                                <a href="{{ route('sms.masters.suppliers.show', $s->id) }}" wire:click.prevent="open('supplier', {{ $s->id }})" class="text-primary-600 hover:underline">{{ $s->name }}</a>
                                <span class="text-xs tabular-nums text-muted">{{ $qty($s->quantity) }} {{ $record->uom?->name }} in {{ $s->receipts }} {{ \Illuminate\Support\Str::plural('receipt', $s->receipts) }} · last {{ \Carbon\Carbon::parse($s->last_date)->format('d M Y') }}@if ($admin) · avg. rate ₹{{ number_format((float) $s->rate, 2) }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </details>
        </x-sms.panel>

        <div class="mb-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex flex-wrap rounded-md border border-line bg-surface p-0.5 text-xs" role="group" aria-label="Date range">
                    @foreach (['all' => 'All data', 'fy' => 'This financial year', 'last' => 'Last financial year', 'custom' => 'Custom'] as $value => $label)
                        <button type="button" wire:click="setRange('{{ $value }}')" aria-pressed="{{ $mode === $value ? 'true' : 'false' }}"
                            @class(['rounded px-2.5 py-1.5 font-medium', 'bg-primary-700 text-white' => $mode === $value, 'text-muted hover:text-ink' => $mode !== $value])>{{ $label }}</button>
                    @endforeach
                </div>
                @if ($mode !== 'all')
                    <x-button sm text="Reset" icon="arrow-path" color="secondary" outline wire:click="setRange('all')" title="Show all data" />
                @endif
            </div>
            @if ($mode === 'custom')
                <div class="mt-3 grid grid-cols-2 gap-3 sm:max-w-md" wire:key="custom-range">
                    <x-input type="date" label="From" wire:model.live.debounce.500ms="from" />
                    <x-input type="date" label="To" wire:model.live.debounce.500ms="to" />
                </div>
            @endif
        </div>

        <x-sms.panel flush class="mb-4" title="Receipts and issues" :description="\Carbon\Carbon::parse($rangeFrom)->format('d M Y').' to '.\Carbon\Carbon::parse($rangeTo)->format('d M Y')">
            <div class="sms-scroll overflow-x-auto">
                <style>@media (max-width: 639px) { .sms-card-table td:nth-child(1)::before { content: "Sl no" } .sms-card-table td:nth-child(2)::before { content: "Date" } .sms-card-table td:nth-child(3)::before { content: "Opening stock" } .sms-card-table td:nth-child(4)::before { content: "Receipts" } .sms-card-table td:nth-child(5)::before { content: "Issues" } .sms-card-table td:nth-child(6)::before { content: "Closing stock" } }</style>
                <table class="sms-stack sms-card-table w-full text-sm sm:min-w-[40rem]">
                    <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Sl no</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Date</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Opening stock</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Receipts</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Issues</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Closing stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line text-ink">
                        @forelse ($rows as $r)
                            <tr wire:key="card-{{ $r['no'] }}">
                                <td class="px-3 py-2.5 text-muted">{{ $r['no'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5">{{ $r['date']?->format('d M Y') }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ $qty($r['opening']) }}</td>
                                @foreach (['in' => ['+', 'text-success'], 'out' => ['−', 'text-warning']] as $side => [$sign, $tone])
                                    <td class="px-3 py-2.5 text-right tabular-nums">
                                        @if ($r[$side] > 0)
                                            <span class="font-medium {{ $tone }}">{{ $sign }}{{ $qty($r[$side]) }}</span>
                                            <span class="block whitespace-nowrap">
                                                @if ($r['kind'])
                                                    <a href="{{ $r['url'] }}" wire:click.prevent="open('{{ $r['kind'] }}-show', {{ $r['sourceId'] }})" class="{{ $link }}">{{ $r['code'] ?? 'Open' }}</a>
                                                @elseif ($r['url'])
                                                    <a href="{{ $r['url'] }}" wire:navigate class="{{ $link }}">{{ $r['code'] ?? 'Open' }}</a>
                                                @endif
                                                @if ($r['type'] === \App\Enums\MovementType::Reversal)
                                                    <span class="text-xs text-muted">reversal</span>
                                                @elseif ($r['type'] === \App\Enums\MovementType::OpeningStock)
                                                    <span class="text-xs text-muted">opening entry</span>
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-3 py-2.5 text-right font-medium tabular-nums">{{ $qty($r['closing']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-10 text-center text-muted">No receipts or issues in this date range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($pages > 1)
                <div class="flex items-center justify-between gap-2 border-t border-line px-4 py-3 text-xs text-muted">
                    <span>{{ $totalRows }} rows · page {{ $page }} of {{ $pages }}</span>
                    <span class="flex gap-2">
                        <x-button sm color="secondary" outline text="Previous" :disabled="$page <= 1" wire:click="setPage({{ $page - 1 }})" />
                        <x-button sm color="secondary" outline text="Next" :disabled="$page >= $pages" wire:click="setPage({{ $page + 1 }})" />
                    </span>
                </div>
            @endif
        </x-sms.panel>

        @php
            $charts = array_filter([
                ['prop' => 'consumptionBy', 'title' => 'Consumption over time', 'description' => 'Quantity issued, in '.$record->uom?->name, 'type' => 'bar', 'format' => 'number', 'stacked' => false,
                    'labels' => $consumption['labels'], 'datasets' => [['label' => 'Quantity issued', 'data' => $consumption['data'], 'color' => 1]]],
                ['prop' => 'departmentBy', 'title' => 'Departments over time', 'description' => 'Quantity issued to each department, in '.$record->uom?->name, 'type' => 'bar', 'format' => 'number', 'stacked' => true,
                    'labels' => $department['labels'], 'datasets' => $department['datasets']],
                $admin ? ['prop' => 'priceBy', 'title' => 'Purchase rate over time', 'description' => 'Average rate paid per '.$record->uom?->name.'. Visible to Admins only.', 'type' => 'line', 'format' => 'currency', 'stacked' => false,
                    'labels' => $price['labels'], 'datasets' => [['label' => 'Purchase rate', 'data' => $price['data'], 'color' => 2]]] : null,
            ]);
        @endphp
        <div class="space-y-4">
            @foreach ($charts as $chart)
                <x-sms.panel wire:key="panel-{{ $chart['prop'] }}" :title="$chart['title']" :description="$chart['description']">
                    <x-slot:actions>
                        <div class="inline-flex rounded-md border border-line p-0.5 text-xs" role="group" aria-label="{{ $chart['title'] }} by">
                            @foreach (['month' => 'Month', 'year' => 'Year'] as $value => $label)
                                @php $on = $this->{$chart['prop']} === $value; @endphp
                                <button type="button" wire:click="$set('{{ $chart['prop'] }}', '{{ $value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    @class(['rounded px-2.5 py-1 font-medium', 'bg-primary-700 text-white' => $on, 'text-muted hover:text-ink' => ! $on])>{{ $label }}</button>
                            @endforeach
                        </div>
                    </x-slot:actions>
                    <x-sms.chart :type="$chart['type']" :labels="$chart['labels']" :datasets="$chart['datasets']" :format="$chart['format']" :stacked="$chart['stacked']"
                        height="" style="height:280px" :summary="$chart['title'].' for '.$record->name" />
                </x-sms.panel>
            @endforeach
        </div>
    @endif
    @unless ($embedded)
    <x-modal wire="showModal" :title="$modalTitle" :size="$modalSize" :persistent="str_ends_with($modal, '-form')" scrollable>
        @if ($showModal && $modal !== '')
            <div wire:key="modal-{{ $nonce }}">
                @if (count($trail) || $modalFull)
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span>
                            @if (count($trail))
                                <button type="button" wire:click="backModal" class="inline-flex items-center gap-1 font-medium text-primary-600 hover:underline"><x-icon name="arrow-left" class="size-3.5" /> Back</button>
                            @endif
                        </span>
                        @if ($modalFull)
                            <a href="{{ $modalFull }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-600 hover:underline">Open full page <x-icon name="arrow-top-right-on-square" class="size-3.5" /></a>
                        @endif
                    </div>
                @endif

                @switch($modal)
                    @case('item-form')
                        <livewire:masters.item-form :id="$modalId" :key="'item-form-'.$nonce" />
                        @break
                    @case('inward-form')
                        <livewire:stock.inward-form :id="$modalId" :embedded="true" :item="$modalId ? null : ((int) $item ?: null)" :key="'inward-form-'.$nonce" />
                        @break
                    @case('outward-form')
                        <livewire:stock.outward-form :id="$modalId" :embedded="true" :item="$modalId ? null : ((int) $item ?: null)" :key="'outward-form-'.$nonce" />
                        @break
                    @case('inward-show')
                        <livewire:stock.inward-show :id="$modalId" :embedded="true" :key="'inward-show-'.$nonce" />
                        @break
                    @case('outward-show')
                        <livewire:stock.outward-show :id="$modalId" :embedded="true" :key="'outward-show-'.$nonce" />
                        @break
                    @case('supplier')
                        <livewire:masters.supplier-show :id="$modalId" :embedded="true" :key="'supplier-'.$nonce" />
                        @break
                @endswitch
            </div>
        @endif
    </x-modal>
    @endunless
</div>
