<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tile;
use App\Support\Mosaic;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    private const SIZES = ['sm' => 160, 'md' => 480];

    public function render(Request $request, Project $project)
    {
        $this->visible($request, $project);
        abort_unless($project->render_web_path, 404);

        return $this->send($project->render_web_path);
    }

    public function renderFull(Request $request, Project $project)
    {
        $this->visible($request, $project);
        abort_unless($project->render_path, 404);

        return $this->send($project->render_path, download: "pieceout-{$project->slug}.jpg");
    }

    public function source(Request $request, Project $project)
    {
        $this->visible($request, $project);
        abort_unless($project->source_path, 404);

        return $this->send(Mosaic::thumb($project->source_path, 800));
    }

    /** All finished tiles of a project in one image (the page's tile grid). */
    public function sheet(Request $request, Project $project)
    {
        $this->visible($request, $project);

        return $this->send("projects/{$project->id}-sheet.jpg", cache: 'public, max-age=2592000, immutable');
    }

    public function tile(Request $request, Tile $tile, string $size)
    {
        $this->visible($request, $tile->project);
        abort_unless($tile->image_path && $tile->added_at, 404);
        $path = $size === 'lg' ? $tile->image_path : Mosaic::thumb($tile->image_path, self::SIZES[$size]);

        // URLs carry ?v=<added time>, so a tile image never changes at the same address: cache it for a month.
        return $this->send($path, cache: 'public, max-age=2592000, immutable');
    }

    /** The reference piece is for the person holding the tile (and admins). */
    public function piece(Request $request, Tile $tile)
    {
        $user = $request->user();
        abort_unless($tile->assigned_to === $user->id || $tile->added_by === $user->id || $user->is_admin, 403);
        abort_unless($tile->project->source_path, 404);

        return $this->send(Mosaic::piece($tile), download: $request->boolean('download')
            ? "pieceout-{$tile->project->slug}-r".($tile->row + 1).'-c'.($tile->col + 1).'.jpg' : null, private: true);
    }

    private function visible(Request $request, Project $project): void
    {
        abort_unless($project->isVisibleTo($request->user()), 404);
    }

    private function send(string $path, ?string $download = null, bool $private = false, ?string $cache = null)
    {
        $disk = Mosaic::disk();
        abort_unless($disk->exists($path), 404);
        $headers = [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => $cache ?? (($private ? 'private' : 'public').', max-age=3600'),
            'X-Content-Type-Options' => 'nosniff',
        ];

        return $download
            ? response()->download($disk->path($path), $download, $headers)
            : response()->file($disk->path($path), $headers);
    }
}
