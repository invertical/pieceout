<x-layouts.app title="My projects">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow mb-2">{{ $all ? 'Admin view: every project' : 'Projects you started' }}</p>
            <h1 class="text-3xl font-extrabold tracking-tight">My projects</h1>
            <p class="mt-2 text-black/60">Hidden projects show here too; only you{{ $all ? ' and other admins' : ' and admins' }} can see them.</p>
        </div>
        @can('admin')
            <a href="{{ route('admin.projects.create') }}" class="btn-primary">New project</a>
        @endcan
    </div>
    @if ($projects->isEmpty())
        <div class="card p-8 text-black/60">You haven't started a project yet.</div>
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($projects as $project)
                <x-project-card :project="$project" />
            @endforeach
        </div>
    @endif
</x-layouts.app>
