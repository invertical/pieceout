<x-layouts.app :title="$project->exists ? 'Edit '.$project->title : 'New project'">
    <div class="mx-auto max-w-2xl">
        @if ($project->exists)<a href="{{ route('projects.show', $project) }}" class="link text-sm">← {{ $project->title }}</a>@endif
        <h1 class="mt-2 mb-6 text-3xl font-extrabold tracking-tight">{{ $project->exists ? 'Edit project' : 'New mosaic project' }}</h1>
        @php $isPhoto = old('type', $project->type) === 'photo'; @endphp

        <form method="POST" enctype="multipart/form-data" class="card space-y-5 p-6"
              action="{{ $project->exists ? route('admin.projects.update', $project) : route('admin.projects.store') }}">
            @csrf @if ($project->exists) @method('PUT') @endif

            @if ($project->exists)
                <p class="eyebrow">{{ $project->isPhoto() ? 'Photo mosaic' : 'Paint-a-tile mosaic' }}</p>
            @else
                <fieldset><legend class="field-label">Kind of mosaic</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="card flex cursor-pointer gap-3 p-4 has-checked:ring-2 has-checked:ring-amber-brand">
                            <input type="radio" name="type" value="paint" class="mt-1 accent-amber-deep" @checked(! $isPhoto) onchange="pieceoutType()">
                            <span><b>Paint a tile</b><br><span class="text-sm text-black/60">People download a piece of the reference, recreate it in light and upload their photo.</span></span>
                        </label>
                        <label class="card flex cursor-pointer gap-3 p-4 has-checked:ring-2 has-checked:ring-amber-brand">
                            <input type="radio" name="type" value="photo" class="mt-1 accent-amber-deep" @checked($isPhoto) onchange="pieceoutType()">
                            <span><b>Photo mosaic</b><br><span class="text-sm text-black/60">You upload a set of photos; each tile gets the photo whose colour best matches that spot.</span></span>
                        </label>
                    </div>
                </fieldset>
            @endif

            <div><label class="field-label" for="title">Title</label>
                <input id="title" name="title" value="{{ old('title', $project->title) }}" class="field" required maxlength="120">
                @error('title')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>

            <div><label class="field-label" for="description">Description and instructions</label>
                <textarea id="description" name="description" rows="6" class="field">{{ old('description', $project->description) }}</textarea></div>

            <div><label class="field-label" for="source">Reference photo {{ $project->exists ? '(leave empty to keep it)' : '' }}</label>
                <input id="source" type="file" name="source" accept="image/jpeg,image/png,image/webp" {{ $project->exists ? '' : 'required' }} class="text-sm">
                @error('source')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>

            <div data-photo-only class="{{ $isPhoto ? '' : 'hidden' }}">
                <label class="field-label" for="photos">Photos to build it from {{ $project->exists ? '(adds to the '.$project->photos()->count().' already in it)' : '' }}</label>
                <input id="photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,.zip,application/zip" class="text-sm">
                <p class="mt-1.5 text-sm text-black/55">Pick images, a .zip of images, or both (up to 500 MB per file). More photos and more variety in colour make a better mosaic; photos are reused when there are fewer than tiles.</p>
                @error('photos')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                @error('photos.*')<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>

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
                <div data-paint-only class="{{ $isPhoto ? 'hidden' : '' }}"><label class="field-label" for="max_tiles_per_person">Tiles per person</label>
                    <input id="max_tiles_per_person" type="number" name="max_tiles_per_person" value="{{ old('max_tiles_per_person', $project->max_tiles_per_person) }}" class="field" min="1" required></div>
                <div data-paint-only class="{{ $isPhoto ? 'hidden' : '' }}"><label class="field-label" for="max_open_tiles_per_person">Open at once</label>
                    <input id="max_open_tiles_per_person" type="number" name="max_open_tiles_per_person" value="{{ old('max_open_tiles_per_person', $project->max_open_tiles_per_person) }}" class="field" min="1" required></div>
            </div>

            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="is_listed" value="1" class="accent-amber-deep" @checked(old('is_listed', $project->is_listed))> Listed (visible to everyone)</label>
                <label data-paint-only class="flex items-center gap-2 {{ $isPhoto ? 'hidden' : '' }}"><input type="checkbox" name="participants_choose" value="1" class="accent-amber-deep" @checked(old('participants_choose', $project->participants_choose))> People may pick their tile (otherwise random only)</label>
                <label data-paint-only class="flex items-center gap-2 {{ $isPhoto ? 'hidden' : '' }}"><input type="checkbox" name="color_adjust" value="1" class="accent-amber-deep" @checked(old('color_adjust', $project->color_adjust))> Tint tiles toward the source colours</label>
            </div>

            <div><label class="field-label" for="join_password">Project password {{ $project->needsPassword() ? '(set — type a new one to change it)' : '(optional: makes it invite-only)' }}</label>
                <input id="join_password" type="text" name="join_password" class="field" autocomplete="off" maxlength="100">
                @if ($project->needsPassword())
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_join_password" value="1" class="accent-amber-deep"> Remove the password</label>
                @endif</div>

            <button class="btn-primary">{{ $project->exists ? 'Save' : 'Create project' }}</button>
        </form>

        @if ($project->exists && $project->isPhoto() && $project->photos()->exists())
            <form method="POST" action="{{ route('admin.projects.photos.remove', $project) }}" class="mt-6 text-right"
                  onsubmit="return confirm('Remove all {{ $project->photos()->count() }} photos from this mosaic? This cannot be undone.')">
                @csrf @method('DELETE')
                <button class="text-sm font-semibold text-red-700 hover:underline">Remove all photos…</button>
            </form>
        @endif
        <script>
            function pieceoutType() {
                const photo = document.querySelector('input[name=type]:checked')?.value === 'photo';
                document.querySelectorAll('[data-photo-only]').forEach(e => e.classList.toggle('hidden', !photo));
                document.querySelectorAll('[data-paint-only]').forEach(e => e.classList.toggle('hidden', photo));
            }
        </script>
    </div>
</x-layouts.app>
