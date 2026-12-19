@props(['title' => null, 'wide' => false])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · Piece Out' : 'Piece Out · Collaborative light painting mosaics' }}</title>
    <meta name="description" content="Piece Out: make a light painting of one small piece, and together we build a mosaic.">
    <link rel="icon" href="/images/pieceout-logo-600.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex flex-col">
<header class="sticky top-0 z-30 border-b border-black/5 bg-white/90 backdrop-blur">
    <div class="mx-auto flex max-w-6xl items-center gap-2 px-3 py-3 sm:gap-4 sm:px-6">
        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <a href="{{ route('home') }}" aria-label="Piece Out home">
                <img src="/images/pieceout-logo-600.png" alt="Piece Out" class="h-7 w-auto sm:h-11" width="600" height="188">
            </a>
            <span class="text-[11px] leading-tight font-medium text-black/55 sm:text-sm">by
                <a href="https://www.lightpainters.com" class="font-semibold text-charcoal hover:text-amber-deep hover:underline">LightPainters.com</a></span>
        </div>
        <nav class="ml-auto flex items-center gap-0.5 text-sm font-semibold whitespace-nowrap sm:gap-2">
            <a href="{{ route('home') }}" class="hidden rounded-full px-3 py-2 hover:bg-black/5 sm:inline">Projects</a>
            <a href="{{ route('about') }}" class="hidden rounded-full px-3 py-2 hover:bg-black/5 sm:inline">About</a>
            @auth
                <a href="{{ route('tiles.mine') }}" class="rounded-full px-3 py-2 hover:bg-black/5">My tiles</a>
                <details class="relative">
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full py-1 pr-3 pl-1 hover:bg-black/5">
                        <span class="grid size-8 place-items-center rounded-full bg-charcoal text-xs text-white">{{ strtoupper(mb_substr(auth()->user()->username, 0, 1)) }}</span>
                        <span class="hidden sm:inline">{{ auth()->user()->username }}</span>
                    </summary>
                    <div class="card absolute right-0 mt-2 w-52 p-1.5 text-sm font-medium">
                        <a href="{{ route('people.show', auth()->user()) }}" class="block rounded-lg px-3 py-2 hover:bg-black/5">My profile</a>
                        <a href="{{ route('projects.mine') }}" class="block rounded-lg px-3 py-2 hover:bg-black/5">My projects</a>
                        <a href="{{ route('account.edit') }}" class="block rounded-lg px-3 py-2 hover:bg-black/5">Account settings</a>
                        @can('admin')
                            <a href="{{ route('admin.projects.create') }}" class="block rounded-lg px-3 py-2 hover:bg-black/5">New project</a>
                            <a href="{{ route('admin.backups') }}" class="block rounded-lg px-3 py-2 hover:bg-black/5">Backups</a>
                        @endcan
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="w-full rounded-lg px-3 py-2 text-left hover:bg-black/5">Sign out</button>
                        </form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" class="rounded-full px-2 py-2 hover:bg-black/5 sm:px-3">Sign in</a>
                <a href="{{ route('register') }}" class="btn-primary !px-4 !py-2">Join</a>
            @endauth
        </nav>
    </div>
</header>

<main class="flex-1">
    <div class="mx-auto {{ $wide ? 'max-w-7xl' : 'max-w-6xl' }} px-4 py-8 sm:px-6 sm:py-10">
        @if (session('status'))
            <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-brand/40 bg-amber-brand/10 px-4 py-3 text-sm font-medium">
                <span class="diamond mt-1.5 shrink-0"></span><span>{{ session('status') }}</span>
            </div>
        @endif
        @if ($errors->has('tiles') || $errors->has('join_password'))
            <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                {{ $errors->first('tiles') ?: $errors->first('join_password') }}
            </div>
        @endif
        {{ $slot }}
    </div>
</main>

<footer class="border-t border-black/5 bg-white">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-6 text-sm text-black/60 sm:px-6">
        <span class="flex items-center gap-2"><span class="diamond"></span> Piece Out · collaborative light painting mosaics</span>
        <a href="{{ route('about') }}" class="hover:text-ink">About</a>
        <span class="sm:ml-auto">Logo by Reagan Nguyen</span>
    </div>
</footer>
</body>
</html>
