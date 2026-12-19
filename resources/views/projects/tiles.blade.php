<x-layouts.app :title="$project->title.' tiles'" wide>
    <a href="{{ route('projects.show', $project) }}" class="link text-sm">← {{ $project->title }}</a>
    <h1 class="mt-2 mb-6 text-3xl font-extrabold tracking-tight">The light paintings</h1>
    @if ($tiles->isEmpty())
        <p class="text-black/60">No tiles yet.</p>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($tiles as $t)
                <figure class="group">
                    <a href="{{ route('media.tile', [$t, 'lg']) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl bg-stage">
                        <img src="{{ route('media.tile', [$t, 'md']) }}?v={{ $t->added_at?->timestamp }}" alt="" loading="lazy" class="aspect-square w-full object-cover transition duration-300 group-hover:scale-105">
                    </a>
                    <figcaption class="mt-1.5 truncate text-xs text-black/60">
                        @if ($t->contributor)
                            <a href="{{ route('people.show', $t->contributor) }}" class="font-semibold text-ink hover:text-amber-deep">{{ $t->contributor->username }}</a>
                        @else
                            <span>Anonymous</span>
                        @endif
                        · {{ $t->label() }}
                    </figcaption>
                    @can('admin')
                        <form method="POST" action="{{ route('admin.tiles.remove', $t) }}" onsubmit="return confirm('Remove this image from the mosaic? This cannot be undone.')">
                            @csrf @method('DELETE')
                            <button class="text-xs text-red-700 hover:underline">Remove</button>
                        </form>
                    @endcan
                </figure>
            @endforeach
        </div>
        <div class="mt-8">{{ $tiles->links() }}</div>
    @endif
</x-layouts.app>
