<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Support\Mosaic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Loads the export made by pieceout-export.py (data.json plus images) into an EMPTY database.
 * Accounts arrive without passwords: people use "Forgot password". Then every mosaic is rendered.
 */
class ImportPieceout extends Command
{
    protected $signature = 'pieceout:import {dir : folder holding data.json, projects/ and tiles/} {--no-render}';

    protected $description = 'Import the old pieceout.com data into an empty database';

    public function handle(): int
    {
        $dir = rtrim($this->argument('dir'), '/');
        $data = json_decode(file_get_contents("$dir/data.json"), true, flags: JSON_THROW_ON_ERROR);
        if (DB::table('users')->exists() || DB::table('projects')->exists()) {
            $this->error('The database is not empty. Stopping.');

            return self::FAILURE;
        }
        $disk = Mosaic::disk();

        DB::transaction(function () use ($data) {
            foreach (array_chunk($data['users'], 200) as $chunk) {
                DB::table('users')->insert(array_map(fn ($u) => [
                    'id' => $u['id'], 'username' => $u['username'], 'name' => $u['name'], 'email' => $u['email'],
                    'password' => null, 'is_admin' => $u['is_admin'],
                    'website_url' => $u['website_url'], 'instagram' => $u['instagram'], 'facebook_url' => $u['facebook_url'],
                    'flickr' => $u['flickr'], 'lpwa_url' => $u['lpwa_url'], 'bio' => $u['bio'],
                    'created_at' => $u['created_at'], 'updated_at' => now(),
                ], $chunk));
            }
            foreach ($data['projects'] as $p) {
                DB::table('projects')->insert([
                    'id' => $p['id'], 'slug' => $p['slug'], 'title' => $p['title'], 'description' => $p['description'],
                    'columns' => $p['columns'], 'rows' => $p['rows'], 'tile_length' => $p['tile_length'],
                    'is_listed' => $p['is_listed'], 'participants_choose' => $p['participants_choose'],
                    'color_adjust' => $p['color_adjust'],
                    'join_password' => $p['join_password_plain'] ? Hash::make($p['join_password_plain']) : null,
                    'max_tiles_per_person' => $p['max_tiles_per_person'],
                    'max_open_tiles_per_person' => $p['max_open_tiles_per_person'],
                    'source_path' => $p['source_path'], 'created_by' => $p['created_by'],
                    'created_at' => $p['created_at'], 'updated_at' => now(),
                ]);
            }
            foreach (array_chunk($data['tiles'], 500) as $chunk) {
                DB::table('tiles')->insert(array_map(fn ($t) => [
                    'id' => $t['id'], 'project_id' => $t['project_id'], 'col' => $t['col'], 'row' => $t['row'],
                    'image_path' => $t['image_path'], 'added_by' => $t['added_by'], 'added_at' => $t['added_at'],
                    'created_at' => $t['created_at'], 'updated_at' => now(),
                ], $chunk));
            }
        });

        $copied = 0;
        foreach (['projects', 'tiles'] as $sub) {
            $base = "$dir/$sub";
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $rel = $sub.'/'.substr($file->getPathname(), strlen($base) + 1);
                $disk->put($rel, file_get_contents($file->getPathname()));
                $copied++;
            }
        }
        $this->info(sprintf('Imported %d accounts, %d projects, %d tiles; copied %d images.',
            count($data['users']), count($data['projects']), count($data['tiles']), $copied));

        foreach (\App\Models\Tile::whereNotNull('image_path')->pluck('image_path') as $path) {
            Mosaic::thumb($path, 160);  // so the first visitors don't wait for thumbnails
        }

        if (! $this->option('no-render')) {
            foreach (Project::orderBy('id')->get() as $project) {
                Mosaic::render($project);
                $this->line("rendered {$project->slug}: {$project->render_tile_count} tiles");
            }
        }

        return self::SUCCESS;
    }
}
