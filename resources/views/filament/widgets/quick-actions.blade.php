<x-filament-widgets::widget>
    <x-filament::section heading="Quick actions" compact>
        <div class="flex flex-wrap gap-2">
            @foreach ($this->getActions() as $action)
                <x-filament::button tag="a" :href="$action['url']" size="sm" color="gray" outlined>
                    {{ $action['label'] }}
                </x-filament::button>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
