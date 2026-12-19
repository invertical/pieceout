<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * The on-demand backups folder (ported from everythingismadeup): what is in it, what may be downloaded,
 * and what retention may delete. Only files this app wrote (exact name patterns) are ever pruned.
 */
class BackupCatalogue
{
    public const DATABASE = 'database';

    public const IMAGES = 'images';

    /** How many of each kind to keep after a new one is written. */
    public const KEEP = 2;

    public function directory(): string
    {
        return rtrim(Storage::disk('backups')->path(''), '/');
    }

    public function kind(string $filename): ?string
    {
        return match (true) {
            (bool) preg_match('/^pieceout-db-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz$/', $filename) => self::DATABASE,
            (bool) preg_match('/^pieceout-images-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $filename) => self::IMAGES,
            default => null,
        };
    }

    /** @return Collection<int, array{name: string, path: string, kind: ?string, bytes: int, at: Carbon}> */
    public function all(): Collection
    {
        $dir = $this->directory();
        if (! is_dir($dir)) {
            return collect();
        }

        // Skip . and .. BEFORE is_file(): ".." is outside open_basedir and would be a 500.
        return collect(scandir($dir) ?: [])
            ->reject(fn ($n) => $n === '.' || $n === '..' || ! is_file("$dir/$n"))
            ->filter(fn ($n) => $this->kind($n) !== null)
            ->map(fn ($n) => $this->describe("$dir/$n"))
            ->sortByDesc('at')->values();
    }

    /** A filename from a URL, resolved to a backup that may be served, or null. */
    public function find(string $filename): ?array
    {
        if ($filename === '' || $filename !== basename($filename) || $this->kind($filename) === null) {
            return null;
        }
        $real = realpath($this->directory().'/'.$filename);
        $dir = realpath($this->directory());
        if ($real === false || $dir === false || dirname($real) !== $dir || ! is_file($real) || is_link($this->directory().'/'.$filename)) {
            return null;
        }

        return $this->describe($real);
    }

    public function prune(string $kind): int
    {
        $doomed = $this->all()->where('kind', $kind)->slice(self::KEEP);
        $doomed->each(fn ($b) => @unlink($b['path']));

        return $doomed->count();
    }

    public function delete(string $filename): bool
    {
        $b = $this->find($filename);

        return $b ? @unlink($b['path']) : false;
    }

    public function writable(): bool
    {
        return is_dir($this->directory()) && is_writable($this->directory());
    }

    private function describe(string $path): array
    {
        return [
            'name' => basename($path), 'path' => $path, 'kind' => $this->kind(basename($path)),
            'bytes' => (int) filesize($path), 'at' => Carbon::createFromTimestamp(filemtime($path)),
        ];
    }
}
