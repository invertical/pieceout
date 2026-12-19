<x-layouts.app title="Account settings">
    <div class="mx-auto max-w-2xl space-y-8">
        <h1 class="text-3xl font-extrabold tracking-tight">Account settings</h1>

        <form method="POST" action="{{ route('account.update') }}" class="card space-y-4 p-6">@csrf @method('PUT')
            <h2 class="text-lg font-bold">Profile <span class="text-sm font-normal text-black/50">· username {{ $user->username }}</span></h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="field-label" for="name">Name</label>
                    <input id="name" name="name" value="{{ old('name', $user->name) }}" class="field" maxlength="100"></div>
                <div><label class="field-label" for="email">Email <span class="font-normal text-black/40">(private)</span></label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="field" required>
                    @error('email')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="website_url">Website</label>
                    <input id="website_url" name="website_url" value="{{ old('website_url', $user->website_url) }}" class="field" placeholder="https://">
                    @error('website_url')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="instagram">Instagram</label>
                    <input id="instagram" name="instagram" value="{{ old('instagram', $user->instagram) }}" class="field" placeholder="@handle"></div>
                <div><label class="field-label" for="facebook_url">Facebook</label>
                    <input id="facebook_url" name="facebook_url" value="{{ old('facebook_url', $user->facebook_url) }}" class="field" placeholder="https://facebook.com/…">
                    @error('facebook_url')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="flickr">Flickr</label>
                    <input id="flickr" name="flickr" value="{{ old('flickr', $user->flickr) }}" class="field" placeholder="username"></div>
            </div>
            <div><label class="field-label" for="bio">About you</label>
                <textarea id="bio" name="bio" rows="4" class="field" maxlength="2000">{{ old('bio', $user->bio) }}</textarea></div>
            <button class="btn-primary">Save profile</button>
        </form>

        <form method="POST" action="{{ route('account.password') }}" class="card space-y-4 p-6">@csrf @method('PUT')
            <h2 class="text-lg font-bold">Password</h2>
            @if ($user->password)
                <div><label class="field-label" for="current_password">Current password</label>
                    <input id="current_password" type="password" name="current_password" class="field" autocomplete="current-password" required>
                    @error('current_password')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="field-label" for="password">New password</label>
                    <input id="password" type="password" name="password" class="field" autocomplete="new-password" required minlength="10">
                    @error('password')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="password_confirmation">New password again</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="field" autocomplete="new-password" required></div>
            </div>
            <button class="btn-dark">Change password</button>
        </form>
    </div>
</x-layouts.app>
