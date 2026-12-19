<x-layouts.app title="Backups">
    <div class="mx-auto max-w-3xl">
        @if ($status['running'] ?? false)<meta http-equiv="refresh" content="4">@endif
        <p class="eyebrow mb-2">Admin</p>
        <h1 class="text-3xl font-extrabold tracking-tight">Backups</h1>
        <p class="mt-2 text-black/60">Make a copy you can download, on demand. A nightly backup also goes to Amazon S3 automatically.
            The database records which image belongs to which tile, the images archive holds the pictures: keep the two together.</p>

        @if (! $writable)
            <div class="card mt-6 border-red-200 p-4 text-sm text-red-800">The backups folder <code>{{ $directory }}</code> is missing or not writable, so backups cannot be made.</div>
        @endif
        @error('backup')<div class="card mt-6 p-4 text-sm text-red-800">{{ $message }}</div>@enderror
        @if ($status)
            <div class="card mt-6 p-4 text-sm {{ $status['failed'] ? 'text-red-800' : '' }}">
                @if ($status['running'])<b>Working…</b> @endif{{ $status['text'] }}
                @if ($status['running'])<span class="text-black/50"> This page refreshes itself.</span>@endif
            </div>
        @endif

        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            <form method="POST" action="{{ route('admin.backups.store') }}" class="card p-5">@csrf
                <input type="hidden" name="kind" value="database">
                <h2 class="font-bold">Database</h2>
                <p class="mt-1 mb-4 text-sm text-black/60">Accounts, projects and tiles. A few seconds.</p>
                <button class="btn-primary w-full" @disabled(! $writable || ($status['running'] ?? false))>Back up database now</button>
            </form>
            <form method="POST" action="{{ route('admin.backups.store') }}" class="card p-5">@csrf
                <input type="hidden" name="kind" value="images">
                <h2 class="font-bold">Images</h2>
                <p class="mt-1 mb-4 text-sm text-black/60">Every uploaded tile, source photo and mosaic. A minute or two.</p>
                <button class="btn-dark w-full" @disabled(! $writable || ($status['running'] ?? false))>Back up images now</button>
            </form>
        </div>

        <h2 class="mt-10 mb-3 text-xl font-extrabold tracking-tight">On the server</h2>
        <p class="mb-3 text-sm text-black/55">The newest {{ \App\Support\BackupCatalogue::KEEP }} of each kind are kept; older ones are removed after a new one is made.</p>
        @if ($backups->isEmpty())
            <div class="card p-6 text-black/60">No backups yet.</div>
        @else
            <div class="card divide-y divide-black/5">
                @foreach ($backups as $b)
                    <div class="flex flex-wrap items-center gap-3 p-4 text-sm">
                        <span class="rounded-full bg-black/5 px-2.5 py-1 text-xs font-bold">{{ $b['kind'] === 'database' ? 'Database' : 'Images' }}</span>
                        <span class="min-w-0 flex-1 truncate font-mono text-xs">{{ $b['name'] }}</span>
                        <span class="text-black/55">{{ \Illuminate\Support\Number::fileSize($b['bytes']) }} · {{ $b['at']->diffForHumans() }}</span>
                        <a href="{{ route('admin.backups.download', $b['name']) }}" class="font-semibold text-amber-deep hover:underline">Download</a>
                        <form method="POST" action="{{ route('admin.backups.destroy', $b['name']) }}" onsubmit="return confirm('Delete {{ $b['name'] }}? This cannot be undone.')">
                            @csrf @method('DELETE')
                            <button class="font-semibold text-red-700 hover:underline">Delete</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
