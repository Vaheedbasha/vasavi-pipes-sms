<div>
    <h1 class="text-lg font-semibold tracking-tight">Forgot password</h1>

    @if ($sent)
        <p role="status" class="mt-2 text-sm">If that email has an account, we have sent it a reset link. It works for {{ config('auth.passwords.users.expire') }} minutes.</p>
        <p class="mt-2 text-sm text-muted">Nothing arrived? Check spam, or ask an Admin to reset your password.</p>
    @else
        <p class="mt-0.5 text-sm text-muted">Enter your email and we will send you a reset link.</p>

        @if ($error)
            <div role="alert" class="mt-4 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/5 px-3 py-2 text-sm text-danger">
                <x-icon name="exclamation-circle" class="mt-0.5 size-4 shrink-0" />
                <span>{{ $error }}</span>
            </div>
        @endif

        <form wire:submit="send" class="mt-4 space-y-4" novalidate>
            <x-input wire:model="email" type="email" label="Email" placeholder="name@company.com" autocomplete="username" autofocus />
            <x-button type="submit" text="Send reset link" class="w-full" loading="send" />
        </form>
    @endif

    <p class="mt-4 text-center text-xs"><a href="{{ route('sms.login') }}" class="text-muted underline-offset-2 hover:text-ink hover:underline">Back to sign in</a></p>
</div>
