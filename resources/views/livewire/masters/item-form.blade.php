<form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
    @include('livewire.masters._item-fields')

    <div class="flex flex-wrap justify-end gap-2 sm:col-span-2">
        <x-button text="Cancel" color="secondary" outline wire:click="$dispatch('modal-close')" />
        <x-button text="Save" type="submit" icon="check" loading="save" />
    </div>
</form>
