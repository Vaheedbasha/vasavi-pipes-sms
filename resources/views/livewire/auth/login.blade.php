<div>
    <h1 class="text-lg font-semibold tracking-tight">Sign in</h1>
    <p class="mt-0.5 text-sm text-muted">Sign in with your work email.</p>

    @if ($error)
        <div role="alert" class="mt-4 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/5 px-3 py-2 text-sm text-danger">
            <x-icon name="exclamation-circle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $error }}</span>
        </div>
    @endif

    <form wire:submit="authenticate" class="mt-4 space-y-4" novalidate>
        <x-input wire:model="email" type="email" label="Email" placeholder="name@company.com" autocomplete="username" autofocus />
        <x-password wire:model="password" label="Password" autocomplete="current-password" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <x-checkbox wire:model="remember" label="Keep me signed in" />
            <a href="{{ route('sms.forgot-password') }}" class="text-xs text-muted underline-offset-2 hover:text-ink hover:underline">Forgot password?</a>
        </div>

        <x-button type="submit" text="Sign in" class="w-full" loading="authenticate" />
    </form>
</div>
