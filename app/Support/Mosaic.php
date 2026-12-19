<?php

namespace App\Support;

use App\Models\Project;
use App\Models\Tile;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Image work for mosaics, with GD. Files live on the private "local" disk:
 *   projects/{id}-source.jpg         the source image
 *   projects/{id}-render.jpg         full-size mosaic (capped at MAX_RENDER_EDGE)
 *   projects/{id}-render-web.jpg     web size (max 2400 px)
 *   tiles/{project}/{tile}.jpg       uploaded tile art (re-encoded, no metadata)
 *   pieces/{project}/{tile}.jpg      cached reference piece of the source for one tile
 */
class Mosaic
{
    public const MAX_RENDER_EDGE = 7200;

    public const WEB_EDGE = 2400;

    public const TILE_MAX_EDGE = 1600;

    public const PIECE_SIZE = 600;

    public static function disk()
    {
        return Storage::disk('local');
    }

    public static function load(string $path): GdImage
    {
        $data = self::disk()->get($path);
        $img = $data === null ? false : @imagecreatefromstring($data);
        if (! $img) {
            throw new RuntimeException("Cannot read image $path");
        }

        return $img;
    }

    public static function saveJpeg(GdImage $img, string $path, int $quality = 86): void
    {
        imageinterlace($img, true);
        ob_start();
        imagejpeg($img, null, $quality);
        self::disk()->put($path, ob_get_clean());
    }

    /** Re-encode an upload (fixes phone rotation, drops metadata, caps size). Returns the stored path. */
    public static function storeTileUpload(UploadedFile $file, Tile $tile): string
    {
        $img = @imagecreatefromstring(file_get_contents($file->getRealPath()));
        if (! $img) {
            throw new RuntimeException('That file is not an image we can read.');
        }
        if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'])) {
            $exif = @exif_read_data($file->getRealPath());
            $img = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => $img,
            };
        }
        $img = self::fit($img, self::TILE_MAX_EDGE);
        $path = "tiles/{$tile->project_id}/{$tile->id}.jpg";
        self::saveJpeg($img, $path, 88);

        return $path;
    }

    public static function storeSource(UploadedFile $file, Project $project): string
    {
        $img = @imagecreatefromstring(file_get_contents($file->getRealPath()));
        if (! $img) {
            throw new RuntimeException('That file is not an image we can read.');
        }
        $path = "projects/{$project->id}-source.jpg";
        self::saveJpeg(self::fit($img, 4800), $path, 90);
        self::disk()->deleteDirectory("pieces/{$project->id}");

        return $path;
    }

    /** The part of the source image one tile covers, square, for participants to recreate. */
    public static function piece(Tile $tile): string
    {
        $path = "pieces/{$tile->project_id}/{$tile->id}.jpg";
        if (self::disk()->exists($path)) {
            return $path;
        }
        $project = $tile->project;
        $src = self::load($project->source_path);
        $cw = imagesx($src) / $project->columns;
        $ch = imagesy($src) / $project->rows;
        $out = imagecreatetruecolor(self::PIECE_SIZE, self::PIECE_SIZE);
        imagecopyresampled($out, $src, 0, 0, (int) round($tile->col * $cw), (int) round($tile->row * $ch),
            self::PIECE_SIZE, self::PIECE_SIZE, (int) round($cw), (int) round($ch));
        self::saveJpeg($out, $path, 90);

        return $path;
    }

    /** Average colour of the source under one tile, as [r, g, b]. */
    public static function cellColor(GdImage $small, Tile $tile): array
    {
        $c = imagecolorat($small, $tile->col, $tile->row);

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
    }

    /**
     * Build the mosaic: finished tiles (centre-cropped square) over a faded copy of the source,
     * so an unfinished mosaic still shows the picture it is becoming.
     */
    public static function render(Project $project): void
    {
        @ini_set('memory_limit', '1024M');
        $len = min($project->tile_length, intdiv(self::MAX_RENDER_EDGE, max($project->columns, $project->rows)));
        $w = $len * $project->columns;
        $h = $len * $project->rows;
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 12, 12, 14));

        $small = null;
        if ($project->source_path && self::disk()->exists($project->source_path)) {
            $src = self::load($project->source_path);
            $faded = imagecreatetruecolor($w, $h);
            imagecopyresampled($faded, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
            imagefilter($faded, IMG_FILTER_GRAYSCALE);
            imagecopymerge($canvas, $faded, 0, 0, 0, 0, $w, $h, 28);
            imagedestroy($faded);
            if ($project->color_adjust) {
                $small = imagecreatetruecolor($project->columns, $project->rows);
                imagecopyresampled($small, $src, 0, 0, 0, 0, $project->columns, $project->rows, imagesx($src), imagesy($src));
            }
            imagedestroy($src);
        }

        $count = 0;
        $tiles = $project->tiles()->whereNotNull('added_at')->whereNotNull('image_path')->orderBy('row')->orderBy('col')->get();
        foreach ($tiles as $tile) {
            try {
                $img = self::load($tile->image_path);
            } catch (RuntimeException) {
                continue;
            }
            $side = min(imagesx($img), imagesy($img));
            $x = intdiv(imagesx($img) - $side, 2);
            $y = intdiv(imagesy($img) - $side, 2);
            imagecopyresampled($canvas, $img, $tile->col * $len, $tile->row * $len, $x, $y, $len, $len, $side, $side);
            imagedestroy($img);
            if ($small) {
                [$r, $g, $b] = self::cellColor($small, $tile);
                $tint = imagecreatetruecolor($len, $len);
                imagefill($tint, 0, 0, imagecolorallocate($tint, $r, $g, $b));
                imagecopymerge($canvas, $tint, $tile->col * $len, $tile->row * $len, 0, 0, $len, $len, 35);
                imagedestroy($tint);
            }
            $count++;
        }

        self::saveJpeg($canvas, "projects/{$project->id}-render.jpg", 88);
        self::saveJpeg(self::fit($canvas, self::WEB_EDGE), "projects/{$project->id}-render-web.jpg", 84);
        imagedestroy($canvas);

        $project->forceFill([
            'render_path' => "projects/{$project->id}-render.jpg",
            'render_web_path' => "projects/{$project->id}-render-web.jpg",
            'rendered_at' => now(),
            'render_tile_count' => $count,
        ])->save();
    }

    /** Small square thumbnail of any stored image, cached under thumbs/. */
    public static function thumb(string $path, int $size): string
    {
        $thumb = 'thumbs/'.$size.'/'.$path;
        $disk = self::disk();
        if ($disk->exists($thumb) && $disk->lastModified($thumb) >= $disk->lastModified($path)) {
            return $thumb;
        }
        $img = self::load($path);
        $side = min(imagesx($img), imagesy($img));
        $out = imagecreatetruecolor($size, $size);
        imagecopyresampled($out, $img, 0, 0, intdiv(imagesx($img) - $side, 2), intdiv(imagesy($img) - $side, 2), $size, $size, $side, $side);
        self::saveJpeg($out, $thumb, 82);

        return $thumb;
    }

    public static function fit(GdImage $img, int $max): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if (max($w, $h) <= $max) {
            if (! imageistruecolor($img)) {
                imagepalettetotruecolor($img);
            }

            return $img;
        }
        $scale = $max / max($w, $h);
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);

        return $out;
    }
}
