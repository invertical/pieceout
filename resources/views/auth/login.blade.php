<x-layouts.app title="Sign in">
    <x-auth-card title="Sign in" lead="Welcome back. Use your username or email.">
        @if (session('needs_reset'))
            <div class="mb-5 rounded-xl border border-amber-brand/50 bg-amber-brand/10 p-4 text-sm">
                <p class="font-semibold">Piece Out has moved to a new, more secure site.</p>
                <p class="mt-1">Old passwords don’t carry over. Set a new one by email — it takes a minute.</p>
                <a href="{{ route('password.request') }}" class="btn-primary mt-3">Set my password</a>
            </div>
        @endif
        <form method="POST" action="{{ route('login') }}" class="space-y-4">@csrf
            <div>
                <label class="field-label" for="login">Username or email</label>
                <input id="login" name="login" value="{{ old('login') }}" class="field" autocomplete="username" required autofocus>
                @error('login')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <div class="flex justify-between"><label class="field-label" for="password">Password</label>
                    <a href="{{ route('password.request') }}" class="link text-sm">Forgot?</a></div>
                <input id="password" type="password" name="password" class="field" autocomplete="current-password" required>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" class="accent-amber-deep"> Keep me signed in</label>
            <button class="btn-primary w-full">Sign in</button>
        </form>
        <p class="mt-6 text-center text-sm text-black/60">New here? <a href="{{ route('register') }}" class="link">Create an account</a></p>
    </x-auth-card>
</x-layouts.app>
