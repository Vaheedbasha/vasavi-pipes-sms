<x-filament-panels::page>
    @foreach ($this->getGroups() as $heading => $reports)
        <x-filament::section :heading="$heading">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($reports as $report)
                    <a href="{{ $report['url'] }}"
                       class="block rounded-lg border border-gray-200 p-4 transition hover:border-primary-500 hover:bg-gray-50 dark:border-white/10 dark:hover:border-primary-400 dark:hover:bg-white/5">
                        <div class="font-medium text-gray-950 dark:text-white">{{ $report['title'] }}</div>
                        <div class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $report['description'] }}</div>
                    </a>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
