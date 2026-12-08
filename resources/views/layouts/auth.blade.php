<x-sms.document :title="$title ?? null">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-8">
        <main class="w-full max-w-sm">
            {{-- Inside <main> so the control sits in a landmark; it is positioned against the page corner. --}}
            <div class="absolute right-4 top-4">
                <x-theme-switch simple only-icons />
            </div>
            <section class="rounded-xl border border-line bg-surface p-6 shadow-sm sm:p-7">
                <div class="mb-5 flex items-center gap-3">
                    <div class="flex size-9 items-center justify-center rounded-lg bg-navy text-xs font-semibold text-white">VP</div>
                    <div class="leading-tight">
                        <div class="text-sm font-semibold">Vasavi Pipes</div>
                        <div class="text-xs text-muted">Stores Management System</div>
                    </div>
                </div>

                {{ $slot }}
            </section>

            <p class="mt-3 text-center text-xs text-muted">Private system for Vasavi Pipes staff</p>
        </main>
    </div>
</x-sms.document>
