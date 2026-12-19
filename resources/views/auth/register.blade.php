<x-layouts.app title="Join">
    <x-auth-card title="Join Piece Out" lead="Make an account to grab tiles and get credit for your light paintings.">
        <form method="POST" action="{{ route('register') }}" class="space-y-4">@csrf
            <div class="hidden" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
            <div>
                <label class="field-label" for="username">Username</label>
                <input id="username" name="username" value="{{ old('username') }}" class="field" autocomplete="username" required maxlength="30">
                <p class="mt-1 text-xs text-black/50">Shown with your tiles. Letters, numbers, dots, dashes or underscores.</p>
                @error('username')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="name">Name <span class="font-normal text-black/40">(optional)</span></label>
                <input id="name" name="name" value="{{ old('name') }}" class="field" autocomplete="name" maxlength="100">
            </div>
            <div>
                <label class="field-label" for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="field" autocomplete="email" required>
                <p class="mt-1 text-xs text-black/50">Only used for password resets. Never shown.</p>
                @error('email')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="password">Password</label>
                <input id="password" type="password" name="password" class="field" autocomplete="new-password" required minlength="10">
                <p class="mt-1 text-xs text-black/50">At least 10 characters.</p>
                @error('password')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="password_confirmation">Password again</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="field" autocomplete="new-password" required>
            </div>
            <button class="btn-primary w-full">Create account</button>
        </form>
        <p class="mt-6 text-center text-sm text-black/60">Had an account on the old site? <a href="{{ route('password.request') }}" class="link">Set a new password</a> instead.</p>
    </x-auth-card>
</x-layouts.app>
