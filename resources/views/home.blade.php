<x-layouts.app>
    @php $hero = $finished->first() ?? $open->first(); @endphp
    <section class="grid items-center gap-8 lg:grid-cols-[1.05fr_1fr] lg:gap-12">
        <div>
            <p class="eyebrow mb-3">Collaborative light painting mosaics</p>
            <h1 class="text-4xl leading-[1.08] font-extrabold tracking-tight sm:text-5xl">
                You paint one piece.<br><span class="text-amber-deep">Together</span> we make the picture.
            </h1>
            <p class="mt-5 max-w-xl text-lg text-black/70">
                Each mosaic is cut into tiles. Grab one, recreate it with light, and upload your photo.
                Don’t worry about getting it exact — take a shot at it and have fun.
            </p>
            <div class="mt-7 flex flex-wrap gap-3">
                @if ($open->isNotEmpty())
                    <a href="#open" class="btn-primary">Find a project</a>
                @endif
                @guest
                    <a href="{{ route('register') }}" class="btn-ghost">Create an account</a>
                @endguest
            </div>
            <ol class="mt-9 grid gap-4 text-sm sm:grid-cols-3">
                @foreach (['Grab a tile' => 'Pick one or get a random piece of the source image.', 'Paint it with light' => 'Recreate the colours and shapes in a long exposure.', 'Upload it' => 'Your photo joins the mosaic, credited to you.'] as $step => $text)
                    <li class="flex gap-3">
                        <span class="grid size-7 shrink-0 rotate-45 place-items-center rounded-md bg-charcoal text-xs font-bold text-white"><span class="-rotate-45">{{ $loop->iteration }}</span></span>
                        <span><strong class="block">{{ $step }}</strong><span class="text-black/60">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
        </div>
        @if ($hero && $hero->render_web_path)
            <a href="{{ route('projects.show', $hero) }}" class="stage block">
                <img src="{{ route('media.render', $hero) }}?v={{ $hero->rendered_at?->timestamp }}" alt="{{ $hero->title }}" class="w-full rounded-xl">
                <div class="flex items-center justify-between px-2 pt-3 pb-1 text-sm text-white/80">
                    <span class="font-semibold text-white">{{ $hero->title }}</span>
                    <span>{{ number_format($hero->doneCount()) }} tiles</span>
                </div>
            </a>
        @endif
    </section>

    @if ($open->isNotEmpty())
        <section id="open" class="mt-16 scroll-mt-24">
            <div class="mb-5 flex items-end justify-between gap-4">
                <h2 class="text-2xl font-extrabold tracking-tight">Open projects</h2>
                <span class="text-sm text-black/50">{{ $open->count() }} {{ Str::plural('project', $open->count()) }}</span>
            </div>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($open as $project)
                    <x-project-card :project="$project" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($finished->isNotEmpty())
        <section class="mt-16">
            <h2 class="mb-5 text-2xl font-extrabold tracking-tight">Finished mosaics</h2>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($finished as $project)
                    <x-project-card :project="$project" />
                @endforeach
            </div>
        </section>
    @endif

    @can('admin')
        <div class="mt-12"><a href="{{ route('admin.projects.create') }}" class="btn-dark">+ New project</a></div>
    @endcan
</x-layouts.app>
