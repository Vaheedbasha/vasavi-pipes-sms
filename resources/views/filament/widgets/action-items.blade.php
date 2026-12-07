<x-filament-widgets::widget>
    <div class="grid gap-4 lg:grid-cols-2">
        @if ($admin)
            <x-filament::section heading="Waiting for your approval" compact>
                <ul class="divide-y divide-gray-100 text-sm dark:divide-white/5">
                    @foreach ($queues as $queue)
                        <li class="py-2">
                            <div class="flex items-center justify-between">
                                <a href="{{ $queue['url'] }}" class="font-medium hover:underline">{{ $queue['label'] }}</a>
                                <x-filament::badge :color="$queue['count'] ? 'warning' : 'gray'">{{ $queue['count'] }}</x-filament::badge>
                            </div>
                            @if ($queue['records']->isNotEmpty())
                                <ul class="mt-1 space-y-0.5 pl-3">
                                    @foreach ($queue['records'] as $rec)
                                        <li>
                                            <a href="{{ $rec['url'] }}" class="text-primary-600 hover:underline dark:text-primary-400">
                                                {{ $rec['code'] }}@if ($rec['name']) – {{ $rec['name'] }}@endif
                                            </a>
                                            @if ($rec['by'])<span class="text-xs text-gray-500 dark:text-gray-400">· by {{ $rec['by'] }}</span>@endif
                                        </li>
                                    @endforeach
                                    @if ($queue['count'] > $queue['records']->count())
                                        <li><a href="{{ $queue['url'] }}" class="text-xs text-gray-500 hover:underline dark:text-gray-400">View all {{ $queue['count'] }}</a></li>
                                    @endif
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @else
            <x-filament::section heading="My submissions needing attention" compact>
                @forelse ($submissions as $s)
                    <div class="flex items-start justify-between gap-3 border-b border-gray-100 py-2 text-sm last:border-0 dark:border-white/5">
                        <div>
                            <div class="font-medium">{{ $s['name'] }} <span class="text-gray-500 dark:text-gray-400">· {{ $s['type'] }}</span></div>
                            @if ($s['reason'])
                                <div class="text-xs text-danger-600 dark:text-danger-400">Rejected: {{ $s['reason'] }}</div>
                            @endif
                        </div>
                        <x-filament::badge :color="$s['reason'] ? 'danger' : 'warning'">{{ $s['status'] }}</x-filament::badge>
                    </div>
                @empty
                    <p class="py-4 text-sm text-gray-500 dark:text-gray-400">Nothing pending. Your submitted masters are all decided.</p>
                @endforelse
            </x-filament::section>
        @endif

        <x-filament::section :heading="$admin ? 'Draft transactions' : 'My draft transactions'" compact>
            @forelse ($drafts as $d)
                <div class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-white/5">
                    <a href="{{ $d['url'] }}" class="hover:underline">
                        <span class="font-medium">{{ $d['code'] }}</span>
                        <span class="text-gray-500 dark:text-gray-400">· {{ $d['type'] }}</span>
                    </a>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $d['date'] }}</span>
                </div>
            @empty
                <p class="py-4 text-sm text-gray-500 dark:text-gray-400">No drafts. Everything entered has been posted or submitted.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
