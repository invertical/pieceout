<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Support\Mosaic;
use Illuminate\Console\Command;

class RenderAll extends Command
{
    protected $signature = 'pieceout:render-all';

    protected $description = 'Re-render every project (mosaic, web copy and tile sheet)';

    public function handle(): int
    {
        foreach (Project::orderBy('id')->get() as $project) {
            Mosaic::render($project);
            $this->line("rendered {$project->slug}: {$project->render_tile_count} tiles");
        }

        return self::SUCCESS;
    }
}
