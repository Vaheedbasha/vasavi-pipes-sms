<div>
    <h1 class="text-lg font-semibold tracking-tight">Choose a new password</h1>
    <p class="mt-0.5 text-sm text-muted">12 or more characters, with letters and a number.</p>

    @if ($error)
        <div role="alert" class="mt-4 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/5 px-3 py-2 text-sm text-danger">
            <x-icon name="exclamation-circle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $error }} <a href="{{ route('sms.forgot-password') }}" class="underline">New link</a></span>
        </div>
    @endif

    <form wire:submit="save" class="mt-4 space-y-4" novalidate>
        <x-password wire:model="password" label="New password" autocomplete="new-password" />
        <x-password wire:model="password_confirmation" label="Confirm new password" autocomplete="new-password" />
        <x-button type="submit" text="Save password" class="w-full" loading="save" />
    </form>

    <p class="mt-4 text-center text-xs"><a href="{{ route('sms.login') }}" class="text-muted underline-offset-2 hover:text-ink hover:underline">Back to sign in</a></p>
</div>
