<x-layouts.app :title="$project->exists ? 'Edit '.$project->title : 'New project'">
    <div class="mx-auto max-w-2xl">
        @if ($project->exists)<a href="{{ route('projects.show', $project) }}" class="link text-sm">← {{ $project->title }}</a>@endif
        <h1 class="mt-2 mb-6 text-3xl font-extrabold tracking-tight">{{ $project->exists ? 'Edit project' : 'New mosaic project' }}</h1>

        <form method="POST" enctype="multipart/form-data" class="card space-y-5 p-6"
              action="{{ $project->exists ? route('admin.projects.update', $project) : route('admin.projects.store') }}">
            @csrf @if ($project->exists) @method('PUT') @endif

            <div><label class="field-label" for="title">Title</label>
                <input id="title" name="title" value="{{ old('title', $project->title) }}" class="field" required maxlength="120">
                @error('title')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>

            <div><label class="field-label" for="description">Description and instructions</label>
                <textarea id="description" name="description" rows="6" class="field">{{ old('description', $project->description) }}</textarea></div>

            <div><label class="field-label" for="source">Source image {{ $project->exists ? '(leave empty to keep it)' : '' }}</label>
                <input id="source" type="file" name="source" accept="image/jpeg,image/png,image/webp" {{ $project->exists ? '' : 'required' }} class="text-sm">
                @error('source')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>

            <div class="grid gap-4 sm:grid-cols-3">
                @if ($project->exists)
                    <div class="sm:col-span-2"><span class="field-label">Grid</span><p class="py-2.5 text-sm">{{ $project->columns }} columns × {{ $project->rows }} rows (fixed)</p></div>
                @else
                    <div><label class="field-label" for="columns">Columns</label>
                        <input id="columns" type="number" name="columns" value="{{ old('columns', $project->columns) }}" class="field" min="2" max="60" required></div>
                    <div><label class="field-label" for="rows">Rows</label>
                        <input id="rows" type="number" name="rows" value="{{ old('rows', $project->rows) }}" class="field" min="2" max="60" required></div>
                @endif
                <div><label class="field-label" for="tile_length">Tile size (px)</label>
                    <input id="tile_length" type="number" name="tile_length" value="{{ old('tile_length', $project->tile_length) }}" class="field" min="100" max="1200" required></div>
                <div><label class="field-label" for="max_tiles_per_person">Tiles per person</label>
                    <input id="max_tiles_per_person" type="number" name="max_tiles_per_person" value="{{ old('max_tiles_per_person', $project->max_tiles_per_person) }}" class="field" min="1" required></div>
                <div><label class="field-label" for="max_open_tiles_per_person">Open at once</label>
                    <input id="max_open_tiles_per_person" type="number" name="max_open_tiles_per_person" value="{{ old('max_open_tiles_per_person', $project->max_open_tiles_per_person) }}" class="field" min="1" required></div>
            </div>

            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="is_listed" value="1" class="accent-amber-deep" @checked(old('is_listed', $project->is_listed))> Listed (visible to everyone)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="participants_choose" value="1" class="accent-amber-deep" @checked(old('participants_choose', $project->participants_choose))> People may pick their tile (otherwise random only)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="color_adjust" value="1" class="accent-amber-deep" @checked(old('color_adjust', $project->color_adjust))> Tint tiles toward the source colours</label>
            </div>

            <div><label class="field-label" for="join_password">Project password {{ $project->needsPassword() ? '(set — type a new one to change it)' : '(optional: makes it invite-only)' }}</label>
                <input id="join_password" type="text" name="join_password" class="field" autocomplete="off" maxlength="100">
                @if ($project->needsPassword())
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_join_password" value="1" class="accent-amber-deep"> Remove the password</label>
                @endif</div>

            <button class="btn-primary">{{ $project->exists ? 'Save' : 'Create project' }}</button>
        </form>
    </div>
</x-layouts.app>
