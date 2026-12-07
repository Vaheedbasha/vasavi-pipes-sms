@php
    $rule = fn (bool $ok, string $label) => '<span class="inline-flex items-center gap-1 '.($ok ? 'text-success' : 'text-muted').'">'
        .'<span aria-hidden="true">'.($ok ? '&#10003;' : '&#9675;').'</span>'.e($label).'<span class="sr-only">'.($ok ? ' (met)' : ' (not met yet)').'</span></span>';
@endphp

<div>
    @unless ($forced)
        <x-sms.page-header title="Change password" description="Choose a new password for your account." />
    @endunless

    <div @class(['max-w-md' => ! $forced, 'rounded-lg border border-line bg-surface p-5' => ! $forced])>
        @if ($forced)
            <h1 class="text-lg font-semibold tracking-tight">Set your own password</h1>
            <p class="mt-0.5 text-sm text-muted">You signed in with a temporary password. Choose a new one to continue.</p>
        @endif

        <form wire:submit="save" class="@if($forced) mt-4 @endif space-y-4" novalidate>
            @unless ($forced)
                <x-password wire:model="current_password" label="Current password" autocomplete="current-password" />
            @endunless

            <div>
                <x-password wire:model.live.debounce.300ms="password" label="New password" autocomplete="new-password" />
                <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-xs" aria-live="polite">
                    {!! $rule($checks['length'], '12 or more characters') !!}
                    {!! $rule($checks['letters'], 'Letters') !!}
                    {!! $rule($checks['numbers'], 'A number') !!}
                </div>
            </div>

            <x-password wire:model="password_confirmation" label="Confirm new password" autocomplete="new-password" />

            <x-button type="submit" :text="$forced ? 'Save and continue' : 'Save password'" class="w-full sm:w-auto" loading="save" />
        </form>

        @if ($forced)
            <form method="POST" action="{{ route('sms.logout') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" class="text-xs text-muted underline-offset-2 hover:text-ink hover:underline">Sign out</button>
            </form>
        @endif
    </div>
</div>
