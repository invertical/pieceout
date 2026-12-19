<x-layouts.app :title="$project->title" wide>
    @php
        $user = auth()->user();
        $canTake = $user && $unlocked && ! $project->isComplete() && ! $project->isPhoto();
    @endphp

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        {{-- The mosaic --}}
        <div>
            <div class="stage">
                @if ($project->render_web_path)
                    <img src="{{ route('media.render', $project) }}?v={{ $project->rendered_at?->timestamp }}" alt="{{ $project->title }} mosaic" class="w-full rounded-xl">
                @else
                    <div class="grid aspect-square place-items-center text-white/60">No image yet</div>
                @endif
                <div class="flex flex-wrap items-center gap-x-5 gap-y-1 px-2 pt-3 pb-1 text-xs text-white/60">
                    <span>{{ $project->columns }} × {{ $project->rows }} tiles</span>
                    @if ($project->rendered_at)<span>Updated {{ $project->rendered_at->diffForHumans() }}</span>@endif
                    @if ($project->render_path)
                        <a href="{{ route('media.render.full', $project) }}" class="ml-auto font-semibold text-amber-brand hover:underline">Download full size</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Details and actions --}}
        <aside class="flex flex-col gap-5">
            <div>
                @unless ($project->is_listed)<p class="eyebrow mb-2">Hidden project</p>@endunless
                <h1 class="text-3xl leading-tight font-extrabold tracking-tight">{{ $project->title }}</h1>
                <div class="mt-4">
                    <div class="mb-1.5 flex justify-between text-sm font-semibold">
                        <span>{{ number_format($project->doneCount()) }} of {{ number_format($project->totalTiles()) }} tiles done</span>
                        <span class="text-amber-deep">{{ $project->percentDone() }}%</span>
                    </div>
                    <div class="progress"><span style="width: {{ $project->percentDone() }}%"></span></div>
                </div>
            </div>

            <div class="card p-5">
                @if ($project->isProcessing())
                    <meta http-equiv="refresh" content="5">
                    <p class="mb-2 font-bold">Building the photo mosaic…</p>
                    <p class="mb-3 text-sm text-black/60">{{ $project->processing_note }} {{ number_format($project->processing_done) }} of {{ number_format($project->processing_total) }} done. This page refreshes itself.</p>
                    <div class="progress"><span style="width: {{ min(100, intdiv(100 * $project->processing_done, max(1, $project->processing_total))) }}%"></span></div>
                @elseif ($project->isPhoto())
                    <p class="flex items-center gap-2 font-bold"><span class="diamond"></span> Photo mosaic</p>
                    <p class="mt-2 text-sm text-black/65">Built from {{ number_format($project->photo_count) }} photos. Each tile is the photo whose colour best matches that spot of the reference, tinted toward it.</p>
                    @if ($project->processing_note)
                        @can('admin')<p class="mt-2 text-xs text-black/50">{{ $project->processing_note }}</p>@endcan
                    @endif
                @elseif ($project->isComplete())
                    <p class="flex items-center gap-2 font-bold"><span class="diamond"></span> This mosaic is finished. Thank you, everyone!</p>
                @elseif (! $user)
                    <p class="mb-4 text-black/70">Sign in to grab a tile and add your piece of light.</p>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('login') }}" class="btn-primary">Sign in</a>
                        <a href="{{ route('register') }}" class="btn-ghost">Create an account</a>
                    </div>
                @elseif (! $unlocked)
                    <p class="mb-3 font-semibold">This project is invite-only.</p>
                    <form method="POST" action="{{ route('projects.unlock', $project) }}" class="flex gap-2">@csrf
                        <input type="password" name="join_password" class="field" placeholder="Project password" required>
                        <button class="btn-dark shrink-0">Unlock</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('tiles.random', $project) }}">@csrf
                        <button class="btn-primary w-full">Get a random tile</button>
                    </form>
                    @if ($project->participants_choose)
                        <p class="mt-3 text-center text-sm text-black/60">…or pick an empty square in the grid below.</p>
                    @endif
                    @if ($mine->isNotEmpty())
                        <a href="{{ route('tiles.mine') }}" class="btn-ghost mt-3 w-full">You have {{ $mine->count() }} open {{ Str::plural('tile', $mine->count()) }} here →</a>
                    @endif
                    <p class="mt-3 text-xs text-black/50">Up to {{ $project->max_open_tiles_per_person }} open at once · {{ $project->max_tiles_per_person }} per person in total. You’ve finished {{ $myDone }}.</p>
                @endif
            </div>

            @if ($project->description)
                <div class="prose-sm text-[15px] leading-relaxed whitespace-pre-line text-black/75">{{ $project->description }}</div>
            @endif

            @if ($contributors->isNotEmpty())
                <div>
                    <h2 class="mb-3 text-sm font-bold tracking-wide text-black/60 uppercase">{{ $contributors->count() }} light painters</h2>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($contributors->take(40) as $c)
                            <a href="{{ route('people.show', $c) }}" class="rounded-full border border-black/10 bg-white px-3 py-1 text-sm hover:border-amber-brand">
                                {{ $c->username }} <span class="text-black/40">{{ $c->tile_count }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @can('admin')
                <div class="flex flex-wrap gap-2 border-t border-black/10 pt-5">
                    <a href="{{ route('admin.projects.edit', $project) }}" class="btn-ghost">Edit project</a>
                    @unless ($project->isPhoto())
                    <form method="POST" action="{{ route('admin.projects.render', $project) }}">@csrf
                        <button class="btn-dark">Rebuild mosaic</button>
                    </form>
                    @endunless
                </div>
            @endcan
        </aside>
    </div>

    {{-- Tile grid --}}
    <section class="mt-12">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-extrabold tracking-tight">Every tile</h2>
            <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-black/60">
                @unless ($project->isPhoto())
                <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-[#27272b]"></span> Open</span>
                <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm" style="background: repeating-linear-gradient(45deg,#2c2c31 0 2px,#202024 2px 4px)"></span> Being painted</span>
                <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-amber-brand"></span> Yours</span>
                @endunless
                @unless ($project->isPhoto())<a href="{{ route('projects.tiles', $project) }}" class="link">Browse the photos →</a>@endunless
            </div>
        </div>
        @php
            $sheet = route('media.sheet', $project).'?v='.$project->rendered_at?->timestamp;
            $bx = fn ($c) => $project->columns > 1 ? round(100 * $c / ($project->columns - 1), 4) : 0;
            $by = fn ($r) => $project->rows > 1 ? round(100 * $r / ($project->rows - 1), 4) : 0;
        @endphp
        <div class="tile-grid" style="grid-template-columns: repeat({{ $project->columns }}, minmax(0, 1fr)); max-width: {{ min(100, $project->columns * 7) }}rem; --sheet: url('{{ $sheet }}'); --sheet-size: {{ $project->columns * 100 }}% {{ $project->rows * 100 }}%;">
            @foreach ($grid as $t)
                @php $isMine = $user && $t->assigned_to === $user->id && ! $t->added_at; @endphp
                @if ($t->added_at && ! $t->image_path)
                    <span class="t-done" style="background-position: {{ $bx($t->col) }}% {{ $by($t->row) }}%"></span>
                @elseif ($t->added_at && $t->image_path)
                    <a href="{{ route('media.tile', [$t, 'lg']) }}" class="t-done" title="{{ $t->label() }}" target="_blank" rel="noopener"
                       style="background-position: {{ $bx($t->col) }}% {{ $by($t->row) }}%"></a>
                @elseif ($t->assigned_to)
                    <span class="t-taken {{ $isMine ? 't-mine' : '' }}" title="{{ $isMine ? 'Your tile' : 'Being painted' }}"></span>
                @elseif ($canTake && $project->participants_choose)
                    <form method="POST" action="{{ route('tiles.claim', [$project, $t]) }}" class="contents">@csrf
                        <button class="t-open" title="Take {{ $t->label() }}" aria-label="Take {{ $t->label() }}"></button>
                    </form>
                @else
                    <span class="t-open"></span>
                @endif
            @endforeach
        </div>
    </section>
</x-layouts.app>
