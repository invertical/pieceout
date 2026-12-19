<?php

namespace App\Http\Controllers;

use App\Jobs\BuildPhotoMosaic;
use App\Models\Project;
use App\Models\Tile;
use App\Support\Mosaic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use ZipArchive;

class AdminProjectController extends Controller
{
    public function create()
    {
        return view('admin.project-form', ['project' => new Project([
            'type' => request('type') === 'photo' ? 'photo' : 'paint',
            'columns' => 20, 'rows' => 15, 'tile_length' => 400, 'is_listed' => false, 'participants_choose' => true,
            'max_tiles_per_person' => 20, 'max_open_tiles_per_person' => 5,
        ])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, creating: true);
        $project = DB::transaction(function () use ($data, $request) {
            $project = new Project($data);
            $project->slug = $this->uniqueSlug($data['title']);
            $project->type = $request->input('type') === 'photo' ? 'photo' : 'paint';
            $project->created_by = $request->user()->id;
            $project->join_password = ($data['join_password'] ?? null) ?: null;
            $project->save();
            $now = now();
            $rows = [];
            for ($r = 0; $r < $project->rows; $r++) {
                for ($c = 0; $c < $project->columns; $c++) {
                    $rows[] = ['project_id' => $project->id, 'row' => $r, 'col' => $c, 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                Tile::insert($chunk);
            }

            return $project;
        });
        $project->forceFill(['source_path' => Mosaic::storeSource($request->file('source'), $project)])->save();
        Mosaic::render($project);
        if ($project->isPhoto()) {
            $this->queuePhotos($request, $project);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project created. It stays hidden until you tick “Listed”.');
    }

    public function edit(Project $project)
    {
        return view('admin.project-form', ['project' => $project]);
    }

    public function update(Request $request, Project $project)
    {
        $data = $this->validated($request, creating: false);
        $project->fill($data);
        if ($request->boolean('remove_join_password')) {
            $project->join_password = null;
        } elseif (! empty($data['join_password'])) {
            $project->join_password = $data['join_password'];
        }
        $project->save();
        if ($request->hasFile('source')) {
            $project->forceFill(['source_path' => Mosaic::storeSource($request->file('source'), $project)])->save();
            $project->isPhoto() ? null : Mosaic::render($project);
        }
        if ($project->isPhoto() && ($request->hasFile('photos') || $request->hasFile('source'))) {
            $this->queuePhotos($request, $project);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project saved.');
    }

    public function render(Request $request, Project $project)
    {
        if ($project->isPhoto()) {
            $this->queuePhotos($request, $project);

            return back()->with('status', 'Rebuilding the photo mosaic…');
        }
        Mosaic::render($project);

        return back()->with('status', "Mosaic rebuilt with {$project->render_tile_count} tiles.");
    }

    public function removeTileImage(Tile $tile)
    {
        if ($tile->image_path) {
            Mosaic::disk()->delete([$tile->image_path, 'thumbs/sm/'.$tile->image_path, 'thumbs/md/'.$tile->image_path]);
        }
        $tile->forceFill(['image_path' => null, 'added_at' => null, 'added_by' => null, 'assigned_to' => null, 'assigned_at' => null])->save();

        return back()->with('status', "Removed the image from {$tile->label()}. Rebuild the mosaic to update it.");
    }

    public function removePhotos(Request $request, Project $project)
    {
        abort_unless($project->isPhoto(), 404);
        $project->tiles()->update(['image_path' => null, 'photo_id' => null, 'added_at' => null, 'added_by' => null]);
        $project->photos()->delete();
        Mosaic::disk()->deleteDirectory("photos/{$project->id}");
        Mosaic::disk()->deleteDirectory("thumbs/160/photos/{$project->id}");
        Mosaic::disk()->deleteDirectory("thumbs/480/photos/{$project->id}");
        Mosaic::render($project);

        return back()->with('status', 'All photos removed. Upload a new set to rebuild the mosaic.');
    }

    /** Park the uploaded photos/zips and hand them to the queue worker (big zips take minutes). */
    private function queuePhotos(Request $request, Project $project): void
    {
        $total = 0;
        foreach ($request->file('photos', []) as $file) {
            $ext = strtolower($file->getClientOriginalExtension()) === 'zip' ? 'zip' : 'img';
            $stored = $file->storeAs("incoming/{$project->id}", Str::random(20).'.'.$ext, 'local');
            if ($ext === 'zip') {
                $zip = new ZipArchive;
                if ($zip->open(Mosaic::disk()->path($stored), ZipArchive::RDONLY) === true) {
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $total += BuildPhotoMosaic::looksLikeImage((string) $zip->getNameIndex($i)) ? 1 : 0;
                    }
                    $zip->close();
                }
            } else {
                $total++;
            }
        }
        $project->forceFill([
            'processing_total' => max(1, min($total, BuildPhotoMosaic::ZIP_MAX_ENTRIES * 10)), 'processing_done' => 0,
            'processing_note' => $total ? "Adding {$total} photos…" : 'Rebuilding…',
        ])->save();
        BuildPhotoMosaic::dispatch($project->id, $request->user()->id);
    }

    private function validated(Request $request, bool $creating): array
    {
        $photo = $creating ? $request->input('type') === 'photo' : $request->route('project')?->isPhoto();
        if ($photo) {
            $request->mergeIfMissing(['max_tiles_per_person' => 1, 'max_open_tiles_per_person' => 1]);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'columns' => $creating ? ['required', 'integer', 'min:2', 'max:60'] : ['prohibited'],
            'rows' => $creating ? ['required', 'integer', 'min:2', 'max:60'] : ['prohibited'],
            'tile_length' => ['required', 'integer', 'min:100', 'max:1200'],
            'max_tiles_per_person' => ['required', 'integer', 'min:1', 'max:3600'],
            'max_open_tiles_per_person' => ['required', 'integer', 'min:1', 'max:200'],
            'join_password' => ['nullable', 'string', 'min:4', 'max:100'],
            'source' => [$creating ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:40960'],
            'type' => ['nullable', 'in:paint,photo'],
            'photos' => [$creating && $photo ? 'required' : 'nullable', 'array', 'max:2000'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,zip', 'max:512000'],
        ], ['photos.required' => 'Add the photos to build the mosaic from: images, a zip of images, or both.']);
        unset($data['photos'], $data['type']);
        foreach (['is_listed', 'participants_choose', 'color_adjust'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        if ($photo) {
            $data['participants_choose'] = false;
            $data['color_adjust'] = true;
        }
        unset($data['source']);

        return $data;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'project';
        $slug = $base;
        for ($i = 2; Project::where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
