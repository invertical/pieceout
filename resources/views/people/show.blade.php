<x-layouts.app :title="$person->username">
    <div class="flex flex-wrap items-start gap-6">
        <span class="grid size-20 shrink-0 rotate-45 place-items-center rounded-2xl bg-charcoal text-2xl font-bold text-white">
            <span class="-rotate-45">{{ strtoupper(mb_substr($person->username, 0, 1)) }}</span>
        </span>
        <div class="min-w-0 flex-1">
            <h1 class="text-3xl font-extrabold tracking-tight">{{ $person->username }}</h1>
            @if ($person->name)<p class="text-black/60">{{ $person->name }}</p>@endif
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                @if ($person->website_url && preg_match('~^https?://~i', $person->website_url))
                    <a href="{{ $person->website_url }}" rel="nofollow noopener" target="_blank" class="rounded-full border border-black/10 bg-white px-3 py-1 hover:border-amber-brand">Website</a>
                @endif
                @if ($ig = $person->instagramHandle())
                    <a href="https://www.instagram.com/{{ rawurlencode($ig) }}/" rel="nofollow noopener" target="_blank" class="rounded-full border border-black/10 bg-white px-3 py-1 hover:border-amber-brand">&#64;{{ $ig }}</a>
                @endif
                @if ($person->facebook_url && preg_match('~^https?://~i', $person->facebook_url))
                    <a href="{{ $person->facebook_url }}" rel="nofollow noopener" target="_blank" class="rounded-full border border-black/10 bg-white px-3 py-1 hover:border-amber-brand">Facebook</a>
                @endif
                @if ($person->flickr)
                    <a href="https://www.flickr.com/photos/{{ rawurlencode(trim($person->flickr, '@/ ')) }}/" rel="nofollow noopener" target="_blank" class="rounded-full border border-black/10 bg-white px-3 py-1 hover:border-amber-brand">Flickr</a>
                @endif
            </div>
            @if ($person->bio)<p class="mt-4 max-w-2xl whitespace-pre-line text-black/75">{{ $person->bio }}</p>@endif
        </div>
    </div>

    <h2 class="mt-10 mb-4 text-xl font-extrabold">{{ $tiles->total() }} {{ Str::plural('tile', $tiles->total()) }}</h2>
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-8">
        @foreach ($tiles as $t)
            <a href="{{ route('projects.show', $t->project) }}" title="{{ $t->project->title }}" class="overflow-hidden rounded-lg bg-stage">
                <img src="{{ route('media.tile', [$t, 'sm']) }}?v={{ $t->added_at?->timestamp }}" alt="" loading="lazy" class="aspect-square w-full object-cover">
            </a>
        @endforeach
    </div>
    <div class="mt-6">{{ $tiles->links() }}</div>
</x-layouts.app>
