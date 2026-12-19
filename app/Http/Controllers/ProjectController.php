<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::query()
            ->visibleTo($request->user())
            ->withCount(['tiles as done_count' => fn ($q) => $q->whereNotNull('added_at')])
            ->orderByDesc('created_at')
            ->get();
        [$finished, $open] = $projects->partition(fn ($p) => $p->isComplete());

        return view('home', ['open' => $open, 'finished' => $finished]);
    }

    public function mine(Request $request)
    {
        $user = $request->user();
        $projects = Project::query()
            ->when(! $user->is_admin, fn ($q) => $q->where('created_by', $user->id))
            ->withCount(['tiles as done_count' => fn ($q) => $q->whereNotNull('added_at')])
            ->orderByDesc('created_at')
            ->get();

        return view('projects.mine', ['projects' => $projects, 'all' => $user->is_admin]);
    }

    public function show(Request $request, Project $project)
    {
        $this->ensureVisible($request, $project);
        $project->loadCount(['tiles as done_count' => fn ($q) => $q->whereNotNull('added_at')]);
        $user = $request->user();
        $mine = $user ? $project->tiles()->where('assigned_to', $user->id)->whereNull('added_at')->orderBy('row')->orderBy('col')->get() : collect();
        $grid = $project->tiles()->select('id', 'col', 'row', 'assigned_to', 'added_at', 'added_by', 'image_path')
            ->orderBy('row')->orderBy('col')->get();

        return view('projects.show', [
            'project' => $project,
            'contributors' => $project->contributors(),
            'mine' => $mine,
            'grid' => $grid,
            'unlocked' => ! $project->needsPassword() || $request->session()->get("unlocked.{$project->id}") || $user?->is_admin,
            'myDone' => $user ? $project->tiles()->where('added_by', $user->id)->whereNotNull('added_at')->count() : 0,
        ]);
    }

    public function tiles(Request $request, Project $project)
    {
        $this->ensureVisible($request, $project);
        $tiles = $project->tiles()->whereNotNull('added_at')->whereNotNull('image_path')
            ->with('contributor:id,username,name')->orderByDesc('added_at')->paginate(60);

        return view('projects.tiles', ['project' => $project, 'tiles' => $tiles]);
    }

    private function ensureVisible(Request $request, Project $project): void
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
    }
}
