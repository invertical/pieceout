<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tile;
use App\Support\Mosaic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminProjectController extends Controller
{
    public function create()
    {
        return view('admin.project-form', ['project' => new Project([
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
            Mosaic::render($project);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project saved.');
    }

    public function render(Project $project)
    {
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

    private function validated(Request $request, bool $creating): array
    {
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
        ]);
        foreach (['is_listed', 'participants_choose', 'color_adjust'] as $flag) {
            $data[$flag] = $request->boolean($flag);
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
