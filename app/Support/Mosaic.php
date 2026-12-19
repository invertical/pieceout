<?php

namespace App\Support;

use App\Models\Photo;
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
 *   photos/{project}/{photo}.jpg     photo mosaics: one photo of the set, square, PHOTO_EDGE px
 *   projects/{id}-sheet.jpg          every finished tile, untinted, SHEET_CELL px each: the page's tile grid
 *                                    is drawn from this one image instead of hundreds of thumbnail requests
 */
class Mosaic
{
    public const MAX_RENDER_EDGE = 7200;

    public const WEB_EDGE = 2400;

    public const TILE_MAX_EDGE = 1600;

    public const PIECE_SIZE = 600;

    public const PHOTO_EDGE = 400;

    public const SHEET_CELL = 96;

    /** Largest single image accepted (also per file inside a zip). */
    public const PHOTO_MAX_BYTES = 40 * 1024 * 1024;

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
        if (in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'])) {
            $img = self::upright($img, $file->getRealPath());
        }
        $img = self::fit($img, self::TILE_MAX_EDGE);
        $path = "tiles/{$tile->project_id}/{$tile->id}.jpg";
        self::saveJpeg($img, $path, 88);

        return $path;
    }

    /** Turn a phone photo the right way up, from its EXIF orientation. */
    public static function upright(GdImage $img, string $jpegFile): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($jpegFile);

        return match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
    }

    /**
     * Add one photo to a photo mosaic's set from raw bytes (an upload or a zip entry).
     * Re-encoded as a centre-cropped square; nothing of the original file is kept. Null if not an image.
     */
    public static function storePhoto(string $bytes, Project $project, ?string $name, ?int $userId): ?Photo
    {
        if ($bytes === '' || strlen($bytes) > self::PHOTO_MAX_BYTES) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        if (str_starts_with($bytes, "\xFF\xD8")) {
            $tmp = tempnam(sys_get_temp_dir(), 'pho');
            file_put_contents($tmp, $bytes);
            $img = self::upright($img, $tmp);
            @unlink($tmp);
        }
        $side = min(imagesx($img), imagesy($img));
        if ($side < 50) {
            return null;
        }
        $sq = imagecreatetruecolor(self::PHOTO_EDGE, self::PHOTO_EDGE);
        imagecopyresampled($sq, $img, 0, 0, intdiv(imagesx($img) - $side, 2), intdiv(imagesy($img) - $side, 2),
            self::PHOTO_EDGE, self::PHOTO_EDGE, $side, $side);
        imagedestroy($img);
        $one = imagecreatetruecolor(1, 1);
        imagecopyresampled($one, $sq, 0, 0, 0, 0, 1, 1, self::PHOTO_EDGE, self::PHOTO_EDGE);
        $c = imagecolorat($one, 0, 0);
        $photo = $project->photos()->create([
            'path' => '', 'r' => ($c >> 16) & 0xFF, 'g' => ($c >> 8) & 0xFF, 'b' => $c & 0xFF,
            'original_name' => $name ? mb_substr(basename($name), 0, 200) : null, 'added_by' => $userId,
        ]);
        $path = "photos/{$project->id}/{$photo->id}.jpg";
        self::saveJpeg($sq, $path, 88);
        $photo->forceFill(['path' => $path])->save();

        return $photo;
    }

    /**
     * Photo mosaics: give every tile the photo whose average colour is closest to the source under it.
     * Reuse is allowed (there may be fewer photos than tiles) but discouraged, and a photo is never placed
     * right next to itself, so the set spreads across the picture. Returns how many tiles got a photo.
     */
    public static function matchPhotos(Project $project): int
    {
        $photos = $project->photos()->get(['id', 'path', 'r', 'g', 'b'])->all();
        $tiles = $project->tiles()->get(['id', 'col', 'row']);
        if (! $photos || ! $project->source_path) {
            $project->tiles()->update(['image_path' => null, 'photo_id' => null, 'added_at' => null, 'added_by' => null]);

            return 0;
        }
        $src = self::load($project->source_path);
        $small = imagecreatetruecolor($project->columns, $project->rows);
        imagecopyresampled($small, $src, 0, 0, 0, 0, $project->columns, $project->rows, imagesx($src), imagesy($src));
        imagedestroy($src);

        $n = count($photos);
        $uses = array_fill(0, $n, 0);
        $fairShare = max(1, $tiles->count() / $n);
        $placed = [];                 // "col,row" => photo index
        $order = $tiles->shuffle(crc32($project->slug));
        $now = now();
        $updates = [];
        foreach ($order as $tile) {
            [$r, $g, $b] = self::cellColor($small, $tile);
            $near = [];
            foreach ([[-1, 0], [1, 0], [0, -1], [0, 1], [-1, -1], [1, 1], [-1, 1], [1, -1]] as [$dx, $dy]) {
                $k = ($tile->col + $dx).','.($tile->row + $dy);
                if (isset($placed[$k])) {
                    $near[$placed[$k]] = true;
                }
            }
            $best = null;
            $bestScore = INF;
            foreach ($photos as $i => $p) {
                if ($n > 9 && isset($near[$i])) {
                    continue;
                }
                $rm = ($r + $p->r) / 2;
                $dist = (2 + $rm / 256) * ($r - $p->r) ** 2 + 4 * ($g - $p->g) ** 2 + (2 + (255 - $rm) / 256) * ($b - $p->b) ** 2;
                $score = $dist * (1 + 0.5 * ($uses[$i] / $fairShare) ** 2);
                if ($score < $bestScore) {
                    $bestScore = $score;
                    $best = $i;
                }
            }
            $best ??= array_rand($photos);
            $uses[$best]++;
            $placed[$tile->col.','.$tile->row] = $best;
            $updates[$best][] = $tile->id;
        }
        imagedestroy($small);
        foreach ($updates as $i => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                Tile::whereIn('id', $chunk)->update([
                    'image_path' => $photos[$i]->path, 'photo_id' => $photos[$i]->id,
                    'added_at' => $now, 'added_by' => $project->created_by,
                ]);
            }
        }

        return $tiles->count();
    }

    /** Photo mosaics keep only the result: drop the photo set (files and rows); tiles stay marked as filled. */
    public static function discardPhotos(Project $project): void
    {
        $project->tiles()->update(['image_path' => null, 'photo_id' => null]);
        $project->photos()->delete();
        foreach (["photos/{$project->id}", "thumbs/160/photos/{$project->id}", "thumbs/480/photos/{$project->id}"] as $dir) {
            self::disk()->deleteDirectory($dir);
        }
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
        // A finished photo mosaic no longer has its photos: keep the result it was built with.
        if ($project->isPhoto() && $project->render_path && ! $project->tiles()->whereNotNull('image_path')->exists()) {
            return;
        }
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
            if ($project->color_adjust || $project->isPhoto()) {
                $small = imagecreatetruecolor($project->columns, $project->rows);
                imagecopyresampled($small, $src, 0, 0, 0, 0, $project->columns, $project->rows, imagesx($src), imagesy($src));
            }
            imagedestroy($src);
        }

        $count = 0;
        $cell = self::SHEET_CELL;
        $sheet = imagecreatetruecolor($cell * $project->columns, $cell * $project->rows);
        imagefill($sheet, 0, 0, imagecolorallocate($sheet, 39, 39, 43));
        $loaded = [];   // photo mosaics reuse the same photo many times: decode each once
        $tiles = $project->tiles()->whereNotNull('added_at')->whereNotNull('image_path')->orderBy('row')->orderBy('col')->get();
        foreach ($tiles as $tile) {
            try {
                $img = $loaded[$tile->image_path] ?? self::load($tile->image_path);
            } catch (RuntimeException) {
                continue;
            }
            $side = min(imagesx($img), imagesy($img));
            $x = intdiv(imagesx($img) - $side, 2);
            $y = intdiv(imagesy($img) - $side, 2);
            imagecopyresampled($canvas, $img, $tile->col * $len, $tile->row * $len, $x, $y, $len, $len, $side, $side);
            imagecopyresampled($sheet, $img, $tile->col * $cell, $tile->row * $cell, $x, $y, $cell, $cell, $side, $side);
            if ($project->isPhoto() && count($loaded) < 400) {
                $loaded[$tile->image_path] = $img;
            } elseif (! isset($loaded[$tile->image_path])) {
                imagedestroy($img);
            }
            if ($small) {
                [$r, $g, $b] = self::cellColor($small, $tile);
                $tint = imagecreatetruecolor($len, $len);
                imagefill($tint, 0, 0, imagecolorallocate($tint, $r, $g, $b));
                imagecopymerge($canvas, $tint, $tile->col * $len, $tile->row * $len, 0, 0, $len, $len, $project->isPhoto() ? 45 : 35);
                imagedestroy($tint);
            }
            $count++;
        }

        self::saveJpeg($sheet, "projects/{$project->id}-sheet.jpg", 82);
        imagedestroy($sheet);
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
