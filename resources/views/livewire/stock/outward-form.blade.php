<div>
    @unless ($embedded)
        <x-sms.page-header :title="$voucherId ? 'Edit outward draft' : 'New outward'"
            :back="$voucherId ? route('sms.stock.outward.show', $voucherId) : route('sms.stock.outward')"
            :back-label="$voucherId ? 'Back to draft' : 'Outward'"
            description="Saving creates a draft only. Stock changes when you post it from the next screen, and posting needs at least one attachment." />
    @endunless

    <form wire:submit="save" class="space-y-5" x-data="{{ $embedded ? '{}' : "smsGuard(['lines'])" }}">
        <x-sms.panel title="Issue details">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select.native wire:model.live="department_id" label="Department *">
                    <option value="">Choose a department</option>
                    @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->code }} – {{ $d->name }}</option> @endforeach
                    @if ($voucherId && $department_id !== '' && ! $departments->contains('id', (int) $department_id))
                        <option value="{{ $department_id }}">(current department, inactive)</option>
                    @endif
                </x-select.native>
                <x-input wire:model="transaction_date" type="date" label="Issue date *" hint="May be backdated. The actual entry time is recorded automatically." />
                <x-input wire:model="requested_by" label="Requested by *" hint="Type the name of the person who asked for the material." autocomplete="off" />
                <x-textarea wire:model="notes" label="Notes" rows="2" />
            </div>
        </x-sms.panel>

        <x-sms.panel title="Items">
            <div class="space-y-3">
                @foreach ($lines as $i => $line)
                    <div wire:key="line-{{ $i }}" class="grid gap-3 rounded-md border border-line p-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto] sm:items-start">
                        <div>
                            <x-select.styled wire:model.live="lines.{{ $i }}.item_id" label="Item *" searchable :options="$itemOptions" select="label:label|value:value" placeholder="Choose an item" />
                            @if (($line['item_id'] ?? '') !== '' && isset($uoms[$line['item_id']]))
                                <p class="mt-1 text-xs text-muted">Unit: {{ $uoms[$line['item_id']] }} · Available: <span class="font-medium tabular-nums text-ink">{{ number_format((float) ($available[(int) $line['item_id']] ?? 0), 2) }}</span></p>
                            @endif
                        </div>
                        <x-input wire:model.blur="lines.{{ $i }}.quantity" type="number" step="0.01" min="0" label="Quantity *" />
                        <x-select.native wire:model="lines.{{ $i }}.machine_id" label="Machine (optional)">
                            <option value="">{{ $department_id === '' ? 'Choose a department first' : 'No machine' }}</option>
                            @foreach ($machines as $m) <option value="{{ $m->id }}">{{ $m->code }} – {{ $m->name }}</option> @endforeach
                        </x-select.native>
                        <div class="sm:pt-6">
                            <x-button icon="trash" color="red" outline sm wire:click="removeLine({{ $i }})" title="Remove this line" :disabled="count($lines) === 1" />
                        </div>
                    </div>
                @endforeach
                @error('lines') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="mt-3"><x-button text="Add item" icon="plus" color="secondary" outline sm wire:click="addLine" /></div>
        </x-sms.panel>

        <x-sms.panel title="Voucher attachment" description="Mandatory to post. PDF up to 5 MB, or a JPG/PNG photo up to 10 MB (photos are shrunk and saved as a small PDF). Up to 5 files.">
            @if ($attachments->isNotEmpty())
                <ul class="mb-3 divide-y divide-line rounded-md border border-line text-sm">
                    @foreach ($attachments as $a)
                        <li wire:key="att-{{ $a->id }}" class="flex items-center justify-between gap-2 px-3 py-2">
                            <a href="{{ route('outward-attachments.show', $a) }}" target="_blank" rel="noopener" class="min-w-0 truncate text-primary-600 hover:underline">{{ $a->original_name }}</a>
                            <span class="flex shrink-0 items-center gap-3 text-xs text-muted">{{ $a->sizeLabel() }}
                                <button type="button" wire:click="removeAttachment({{ $a->id }})" class="text-danger hover:underline">Remove</button></span>
                        </li>
                    @endforeach
                </ul>
            @endif

            {{-- A file that is too big or the wrong type is refused on selection with a visible message, never silently dropped
                 (a failed upload used to leave the draft saved without the evidence the user thought was attached). --}}
            <div x-data="{
                    error: null,
                    pdfBytes: {{ \App\Models\OutwardAttachment::MAX_KB * 1024 }},
                    imageBytes: {{ \App\Models\OutwardAttachment::MAX_IMAGE_KB * 1024 }},
                    pick(e) {
                        if (e.target.type !== 'file') return;
                        for (const f of e.target.files) {
                            if (!/\.(pdf|jpe?g|png)$/i.test(f.name)) { return this.refuse(e, '“' + f.name + '” is not allowed. Only PDF, JPG or PNG files can be attached.'); }
                            const isPdf = /\.pdf$/i.test(f.name);
                            const limit = isPdf ? this.pdfBytes : this.imageBytes;
                            if (f.size > limit) { return this.refuse(e, '“' + f.name + '” is larger than ' + (limit / 1048576) + ' MB and was not attached.'); }
                        }
                        this.error = null;
                    },
                    refuse(e, message) { e.stopPropagation(); e.target.value = ''; this.error = message; },
                 }"
                 x-on:change.capture="pick($event)"
                 x-on:livewire-upload-start="error = null"
                 x-on:livewire-upload-error="error = 'The file could not be uploaded (it may be too large for the server). It was not attached. Try a smaller file (PDF up to {{ \App\Models\OutwardAttachment::MAX_KB / 1024 }} MB, picture up to {{ \App\Models\OutwardAttachment::MAX_IMAGE_KB / 1024 }} MB).'">
                <input type="file" wire:model="newFiles" multiple accept=".pdf,.jpg,.jpeg,.png" aria-label="Attach files"
                       class="block w-full rounded-md border border-line bg-canvas text-sm text-ink file:mr-3 file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm file:font-medium">
                <p x-show="error" x-text="error" x-cloak role="alert" class="mt-1 text-sm text-danger"></p>
            </div>
            <div wire:loading wire:target="newFiles" class="mt-1 text-xs text-muted">Uploading…</div>
            @error('newFiles') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            @error('newFiles.*') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror

            @if (count($newFiles))
                <ul class="mt-3 divide-y divide-line rounded-md border border-line text-sm">
                    @foreach ($newFiles as $n => $file)
                        <li wire:key="new-{{ $n }}" class="flex items-center justify-between gap-2 px-3 py-2">
                            <span class="min-w-0 truncate">{{ $file->getClientOriginalName() }}</span>
                            <button type="button" wire:click="removeNewFile({{ $n }})" class="shrink-0 text-xs text-danger hover:underline">Remove</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-sms.panel>

        <div class="flex flex-wrap justify-end gap-2">
            @if ($embedded)
                @if ($voucherId)
                    <x-button text="Cancel" color="secondary" outline wire:click="$dispatch('modal-open', { modal: 'outward-show', id: {{ $voucherId }} })" />
                @else
                    <x-button text="Cancel" color="secondary" outline wire:click="$dispatch('modal-close')" />
                @endif
            @else
                <x-button text="Cancel" color="secondary" outline :href="$voucherId ? route('sms.stock.outward.show', $voucherId) : route('sms.stock.outward')" wire:navigate />
            @endif
            <x-button text="Save draft" type="submit" icon="check" loading="save" />
        </div>
    </form>
</div>
