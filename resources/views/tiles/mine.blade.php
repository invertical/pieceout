<x-layouts.app title="My tiles">
    <h1 class="text-3xl font-extrabold tracking-tight">My tiles</h1>
    <p class="mt-2 text-black/60">Download your reference piece, paint it with light, then upload your photo.</p>

    @forelse ($open as $projectId => $tiles)
        @php $project = $tiles->first()->project; @endphp
        <section class="mt-8">
            <h2 class="mb-4 flex items-center gap-2 text-lg font-bold"><span class="diamond"></span>
                <a href="{{ route('projects.show', $project) }}" class="hover:text-amber-deep">{{ $project->title }}</a>
            </h2>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($tiles as $tile)
                    <div class="card overflow-hidden">
                        <a href="{{ route('media.piece', $tile) }}" target="_blank" rel="noopener" class="block bg-stage">
                            <img src="{{ route('media.piece', $tile) }}" alt="Reference for {{ $tile->label() }}" class="aspect-square w-full object-cover">
                        </a>
                        <div class="space-y-3 p-4">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-semibold">{{ ucfirst($tile->label()) }}</span>
                                <a href="{{ route('media.piece', $tile) }}?download=1" class="link">Download</a>
                            </div>
                            <form method="POST" action="{{ route('tiles.upload', $tile) }}" enctype="multipart/form-data" class="space-y-2">@csrf
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required
                                       class="block w-full text-sm file:mr-3 file:rounded-full file:border-0 file:bg-charcoal file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-ink">
                                <button class="btn-primary w-full">Upload my light painting</button>
                            </form>
                            @error('image')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                            <form method="POST" action="{{ route('tiles.release', $tile) }}" onsubmit="return confirm('Give this tile back so someone else can paint it?')">@csrf
                                <button class="text-xs font-medium text-black/50 hover:text-red-700">Give this tile back</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <div class="card mt-8 p-8 text-center">
            <p class="text-lg font-semibold">No open tiles right now.</p>
            <a href="{{ route('home') }}#open" class="btn-primary mt-4">Find a project</a>
        </div>
    @endforelse

    @if ($done->isNotEmpty())
        <section class="mt-14">
            <h2 class="mb-4 text-xl font-extrabold">Finished · {{ $doneTotal }}</h2>
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-8">
                @foreach ($done as $t)
                    <a href="{{ route('projects.show', $t->project) }}" title="{{ $t->project->title }}, {{ $t->label() }}" class="overflow-hidden rounded-lg bg-stage">
                        <img src="{{ route('media.tile', [$t, 'sm']) }}?v={{ $t->added_at?->timestamp }}" alt="" loading="lazy" class="aspect-square w-full object-cover">
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>
