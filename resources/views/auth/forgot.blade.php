<x-layouts.app title="Set your password">
    <x-auth-card title="Set your password" lead="Enter the email on your account and we’ll send you a link. Had an account on the old Piece Out? Start here too.">
        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">@csrf
            <div>
                <label class="field-label" for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="field" autocomplete="email" required autofocus>
                @error('email')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary w-full">Email me a link</button>
        </form>
        <p class="mt-6 text-center text-sm text-black/60"><a href="{{ route('login') }}" class="link">Back to sign in</a></p>
    </x-auth-card>
</x-layouts.app>
