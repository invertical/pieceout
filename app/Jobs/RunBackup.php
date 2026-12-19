<?php

namespace App\Jobs;

use App\Support\BackupCatalogue;
use App\Support\BackupWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Throwable;

/** An on-demand backup from the admin Backups page, run on the queue worker. */
class RunBackup implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3500;

    public int $tries = 1;

    public function __construct(public string $kind) {}

    public function handle(BackupWriter $writer, BackupCatalogue $catalogue): void
    {
        $dir = $catalogue->directory();
        if ($this->kind === BackupCatalogue::DATABASE) {
            $file = $writer->database($dir);
            $msg = 'Database backed up: '.basename($file).' ('.Number::fileSize(filesize($file)).').';
        } else {
            $w = $writer->images($dir);
            $msg = 'Images backed up: '.basename($w['path']).' ('.number_format($w['files']).' files, '.Number::fileSize($w['bytes']).').';
        }
        $pruned = $catalogue->prune($this->kind);
        self::status($msg.($pruned ? " Removed $pruned older." : ''), false);
    }

    public function failed(?Throwable $e): void
    {
        self::status('Backup failed: '.($e?->getMessage() ?: 'unknown error'), false, true);
    }

    public static function status(string $text, bool $running, bool $failed = false): void
    {
        Cache::put('backup.status', ['text' => $text, 'running' => $running, 'failed' => $failed, 'at' => now()->timestamp], now()->addDay());
    }
}
