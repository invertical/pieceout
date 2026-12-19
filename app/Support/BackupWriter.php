<?php

namespace App\Support;

use Illuminate\Support\Number;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Writes on-demand backups. Runs on the queue worker (the web PHP pool may not start programs):
 *  - database: mysqldump -> gzip, written as .part then renamed, so a half-written file is never listed
 *  - images:   storage/app/private as a zip (JPEGs stored, not recompressed), without the rebuildable
 *              thumbs/ and pieces/ caches and incoming/ uploads
 */
class BackupWriter
{
    private const SKIP = ['thumbs', 'pieces', 'incoming'];

    public function database(string $dir): string
    {
        $c = config('database.connections.'.config('database.default'));
        if (($c['driver'] ?? '') !== 'mysql') {
            throw new RuntimeException('Database backups need MySQL.');
        }
        $file = $dir.'/pieceout-db-'.now()->format('Y-m-d-His').'.sql.gz';
        $socket = (string) ($c['unix_socket'] ?? '');
        $connect = $socket !== '' && file_exists($socket) ? ['--socket='.$socket] : ['--host='.$c['host'], '--port='.$c['port']];
        $process = new Process(array_merge(['mysqldump'], $connect, [
            '--user='.$c['username'], '--no-tablespaces', '--single-transaction', '--skip-comments',
            '--skip-routines', '--skip-triggers', '--set-gtid-purged=OFF', '--add-drop-table', $c['database'],
        ]), timeout: 900);
        $process->setEnv(['MYSQL_PWD' => (string) $c['password']]);
        $gz = gzopen($file.'.part', 'wb6');
        $errors = '';
        try {
            $process->run(function ($type, $buf) use ($gz, &$errors, $process) {
                if ($type === Process::OUT) {
                    gzwrite($gz, $buf);
                    $process->clearOutput();
                } else {
                    $errors .= $buf;
                }
            });
        } finally {
            gzclose($gz);
        }
        if (! $process->isSuccessful()) {
            @unlink($file.'.part');
            throw new RuntimeException(trim($errors) ?: 'mysqldump failed.');
        }
        rename($file.'.part', $file);
        chmod($file, 0600);

        return $file;
    }

    /** @return array{path: string, files: int, bytes: int} */
    public function images(string $dir): array
    {
        $root = rtrim(Mosaic::disk()->path(''), '/');
        $final = $dir.'/pieceout-images-'.now()->format('Y-m-d-His').'.zip';
        $tmp = $final.'.part';
        foreach (glob($dir.'/*.zip.part') ?: [] as $orphan) {
            @unlink($orphan);
        }
        $files = 0;
        $bytes = 0;
        foreach ($this->walk($root) as $abs => $entry) {
            $files++;
            $bytes += (int) @filesize($abs);
        }
        if ($files === 0) {
            throw new RuntimeException('There are no images to back up.');
        }
        $free = @disk_free_space($dir);
        if ($free !== false && $free < $bytes * 1.1) {
            throw new RuntimeException('Not enough disk space: the archive needs about '.Number::fileSize($bytes).', '.Number::fileSize($free).' free.');
        }
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not start the archive.');
        }
        try {
            $added = 0;
            foreach ($this->walk($root) as $abs => $entry) {
                if (! $zip->addFile($abs, $entry)) {
                    throw new RuntimeException("Could not add $entry.");
                }
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                $added++;
            }
            $zip->addFromString('MANIFEST.txt', "Piece Out images\nTaken: ".now()->toDayDateTimeString()
                ."\nFiles: $added\nRestore: unzip into storage/app/private of the pieceout app.\n"
                ."The database backup records which image belongs to which tile; keep the two together.\n");
            if (! $zip->close()) {   // close() is where the files are actually copied
                throw new RuntimeException('The archive would not close: '.$zip->getStatusString());
            }
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($tmp);
            throw $e;
        }
        rename($tmp, $final);
        chmod($final, 0600);

        return ['path' => $final, 'files' => $added, 'bytes' => (int) filesize($final)];
    }

    /** @return \Generator<string, string> absolute path => path inside the zip */
    private function walk(string $root): \Generator
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            fn (\SplFileInfo $f) => ! $f->isLink() && ! (dirname($f->getPathname()) === $root && in_array($f->getFilename(), self::SKIP, true))
        ));
        foreach ($it as $f) {
            if ($f->isFile() && $f->isReadable() && ! str_starts_with($f->getFilename(), '.')) {
                yield $f->getPathname() => str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            }
        }
    }
}
