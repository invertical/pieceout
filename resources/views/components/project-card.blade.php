@props(['project'])
<a href="{{ route('projects.show', $project) }}" class="group card flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lg">
    <div class="relative grid aspect-[4/3] place-items-center overflow-hidden bg-stage">
        @if ($project->render_web_path)
            <img src="{{ route('media.render', $project) }}?v={{ $project->rendered_at?->timestamp }}" alt=""
                 class="max-h-full max-w-full object-contain transition duration-500 group-hover:scale-[1.03]" loading="lazy">
        @endif
        @unless ($project->is_listed)
            <span class="absolute top-3 left-3 rounded-full bg-white/90 px-2.5 py-1 text-xs font-bold">Hidden</span>
        @endunless
        @if ($project->isPhoto())
            <span class="absolute bottom-3 left-3 rounded-full bg-black/70 px-2.5 py-1 text-xs font-bold text-white">Photo mosaic</span>
        @endif
        @if ($project->needsPassword())
            <span class="absolute top-3 right-3 rounded-full bg-white/90 px-2.5 py-1 text-xs font-bold">Invite only</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-3 p-5">
        <h3 class="text-lg leading-snug font-bold group-hover:text-amber-deep">{{ $project->title }}</h3>
        <div class="mt-auto">
            <div class="mb-1.5 flex justify-between text-xs font-semibold text-black/60">
                <span>{{ number_format($project->doneCount()) }} of {{ number_format($project->totalTiles()) }} tiles</span>
                <span>{{ $project->percentDone() }}%</span>
            </div>
            <div class="progress"><span style="width: {{ $project->percentDone() }}%"></span></div>
        </div>
    </div>
</a>
