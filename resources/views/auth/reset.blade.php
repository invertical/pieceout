<x-layouts.app title="Choose a password">
    <x-auth-card title="Choose a password">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">@csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label class="field-label" for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="field" autocomplete="email" required>
                @error('email')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="password">New password</label>
                <input id="password" type="password" name="password" class="field" autocomplete="new-password" required minlength="10" autofocus>
                <p class="mt-1 text-xs text-black/50">At least 10 characters.</p>
                @error('password')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="password_confirmation">New password again</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="field" autocomplete="new-password" required>
            </div>
            <button class="btn-primary w-full">Save password and sign in</button>
        </form>
    </x-auth-card>
</x-layouts.app>
