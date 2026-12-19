<?php

namespace App\Jobs;

use App\Models\Project;
use App\Support\Mosaic;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;
use ZipArchive;

/**
 * Photo mosaics: turn uploaded files (images and/or zips of images, waiting in incoming/{project}/) into the
 * project's photo set, then match photos to tiles and render. Runs on the queue worker, so a big zip never
 * holds up a web request. Afterwards the photos are discarded: only the finished mosaic is kept, and a new
 * upload builds a new mosaic from the new set.
 */
class BuildPhotoMosaic implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3500;

    public int $tries = 1;

    /** Most image entries read from one zip. */
    public const ZIP_MAX_ENTRIES = 5000;

    public function __construct(public int $projectId, public ?int $userId = null) {}

    public function handle(): void
    {
        @ini_set('memory_limit', '1024M');
        $project = Project::findOrFail($this->projectId);
        $disk = Mosaic::disk();
        $dir = "incoming/{$project->id}";
        $added = 0;
        $skipped = 0;

        foreach ($disk->files($dir) as $file) {
            if (str_ends_with(strtolower($file), '.zip')) {
                $zip = new ZipArchive;
                if ($zip->open($disk->path($file), ZipArchive::RDONLY) !== true) {
                    $skipped++;
                } else {
                    $seen = 0;
                    for ($i = 0; $i < $zip->numFiles && $seen < self::ZIP_MAX_ENTRIES; $i++) {
                        $st = $zip->statIndex($i);
                        if (! $st || ! self::looksLikeImage($st['name'])) {
                            continue;
                        }
                        $seen++;
                        if ($st['size'] > Mosaic::PHOTO_MAX_BYTES) {
                            $skipped++;
                        } else {
                            // length cap: a lying size field in the zip cannot make us read more than this
                            $bytes = $zip->getFromIndex($i, Mosaic::PHOTO_MAX_BYTES + 1);
                            Mosaic::storePhoto($bytes ?: '', $project, $st['name'], $this->userId) ? $added++ : $skipped++;
                        }
                        $this->progress($project);
                    }
                    $zip->close();
                }
            } else {
                Mosaic::storePhoto((string) $disk->get($file), $project, basename($file), $this->userId) ? $added++ : $skipped++;
                $this->progress($project);
            }
            $disk->delete($file);
        }
        $disk->deleteDirectory($dir);

        $project->forceFill(['processing_note' => 'Matching photos to tiles…'])->save();
        Mosaic::matchPhotos($project);
        Mosaic::render($project);
        $total = $project->photos()->count();
        // Dan, Dec 19: photo mosaics keep only the result (mosaic, full size, tile sheet), not the photo set.
        Mosaic::discardPhotos($project);
        $project->forceFill([
            'processing_total' => 0, 'processing_done' => 0,
            'processing_note' => $added || $skipped
                ? "Built from {$added} ".($added === 1 ? 'photo' : 'photos').($skipped ? ", skipped {$skipped} that weren’t readable images" : '').'. The photos were not kept.'
                : 'No readable photos were uploaded.',
            'photo_count' => $total,
        ])->save();
    }

    public function failed(?Throwable $e): void
    {
        Project::whereKey($this->projectId)->update([
            'processing_total' => 0, 'processing_done' => 0,
            'processing_note' => 'Building stopped with an error. Try Rebuild, or upload the photos again.',
        ]);
    }

    public static function looksLikeImage(string $name): bool
    {
        $base = basename($name);

        return ! str_starts_with($name, '__MACOSX/') && ! str_starts_with($base, '.')
            && preg_match('/\.(jpe?g|png|webp)$/i', $base) === 1;
    }

    private function progress(Project $project): void
    {
        $project->increment('processing_done');
    }
}
