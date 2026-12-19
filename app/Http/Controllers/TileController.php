<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tile;
use App\Support\Mosaic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class TileController extends Controller
{
    public function mine(Request $request)
    {
        $user = $request->user();
        $open = $user->assignedTiles()->whereNull('added_at')->with('project')->orderBy('assigned_at')->get()->groupBy('project_id');
        $done = $user->addedTiles()->whereNotNull('added_at')->with('project')->orderByDesc('added_at')->limit(48)->get();

        return view('tiles.mine', ['open' => $open, 'done' => $done, 'doneTotal' => $user->addedTiles()->whereNotNull('added_at')->count()]);
    }

    public function unlock(Request $request, Project $project)
    {
        $request->validate(['join_password' => ['required', 'string', 'max:100']]);
        if (! $project->join_password || ! Hash::check($request->input('join_password'), $project->join_password)) {
            return back()->withErrors(['join_password' => 'That project password isn’t right.']);
        }
        $request->session()->put("unlocked.{$project->id}", true);

        return back()->with('status', 'Unlocked. Grab a tile!');
    }

    public function random(Request $request, Project $project)
    {
        $this->checkCanTake($request, $project);
        $tile = DB::transaction(function () use ($request, $project) {
            $tile = $project->tiles()->whereNull('assigned_to')->whereNull('added_at')->inRandomOrder()->lockForUpdate()->first();
            $tile?->forceFill(['assigned_to' => $request->user()->id, 'assigned_at' => now()])->save();

            return $tile;
        });
        if (! $tile) {
            return back()->withErrors(['tiles' => 'Every tile in this project is taken right now.']);
        }

        return redirect()->route('tiles.mine')->with('status', "You got {$tile->label()} of “{$project->title}”.");
    }

    public function claim(Request $request, Project $project, Tile $tile)
    {
        abort_unless($project->participants_choose, 403);
        $this->checkCanTake($request, $project);
        $updated = Tile::whereKey($tile->id)->whereNull('assigned_to')->whereNull('added_at')
            ->update(['assigned_to' => $request->user()->id, 'assigned_at' => now()]);
        if (! $updated) {
            return back()->withErrors(['tiles' => 'Someone else just took that tile. Pick another one.']);
        }

        return redirect()->route('tiles.mine')->with('status', "{$tile->label()} of “{$project->title}” is yours.");
    }

    public function upload(Request $request, Tile $tile)
    {
        abort_if($tile->project->isPhoto(), 404);
        abort_unless($tile->isOpenFor($request->user()), 403);
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:25600', 'dimensions:min_width=300,min_height=300'],
        ], ['image.dimensions' => 'Please upload at least 300 × 300 pixels (1000 or more looks best).']);

        try {
            $path = Mosaic::storeTileUpload($request->file('image'), $tile);
        } catch (RuntimeException $e) {
            return back()->withErrors(['image' => $e->getMessage()]);
        }
        $tile->forceFill(['image_path' => $path, 'added_by' => $request->user()->id, 'added_at' => now()])->save();
        Mosaic::disk()->delete('thumbs/sm/'.$path);
        Mosaic::disk()->delete('thumbs/md/'.$path);

        $project = $tile->project;
        dispatch(fn () => Mosaic::render($project))->afterResponse();

        return redirect()->route('tiles.mine')->with('status', 'Uploaded — thank you! Your piece appears in the mosaic within a minute.');
    }

    public function release(Request $request, Tile $tile)
    {
        abort_unless($tile->isOpenFor($request->user()), 403);
        $tile->forceFill(['assigned_to' => null, 'assigned_at' => null])->save();

        return back()->with('status', "Released {$tile->label()}.");
    }

    private function checkCanTake(Request $request, Project $project): void
    {
        abort_if($project->isPhoto(), 404);
        $user = $request->user();
        abort_unless($project->isVisibleTo($user), 404);
        if ($project->needsPassword() && ! $request->session()->get("unlocked.{$project->id}") && ! $user->is_admin) {
            abort(redirect()->route('projects.show', $project)->withErrors(['join_password' => 'This project needs its password first.']));
        }
        $open = $project->tiles()->where('assigned_to', $user->id)->whereNull('added_at')->count();
        $total = $project->tiles()->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere('added_by', $user->id))->count();
        if ($open >= $project->max_open_tiles_per_person) {
            abort(back()->withErrors(['tiles' => "You have $open open tiles here. Finish or release one first."]));
        }
        if ($total >= $project->max_tiles_per_person) {
            abort(back()->withErrors(['tiles' => "You’ve reached this project’s limit of {$project->max_tiles_per_person} tiles. Thank you!"]));
        }
    }
}
