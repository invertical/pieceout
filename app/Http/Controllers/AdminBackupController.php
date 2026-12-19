<?php

namespace App\Http\Controllers;

use App\Jobs\RunBackup;
use App\Support\BackupCatalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminBackupController extends Controller
{
    public function index(BackupCatalogue $catalogue)
    {
        return view('admin.backups', [
            'backups' => $catalogue->all(),
            'writable' => $catalogue->writable(),
            'directory' => $catalogue->directory(),
            'status' => Cache::get('backup.status'),
        ]);
    }

    public function store(Request $request, BackupCatalogue $catalogue)
    {
        $kind = $request->validate(['kind' => ['required', 'in:database,images']])['kind'];
        if (! $catalogue->writable()) {
            return back()->withErrors(['backup' => 'The backups folder '.$catalogue->directory().' is missing or not writable.']);
        }
        if (Cache::get('backup.status')['running'] ?? false) {
            return back()->withErrors(['backup' => 'A backup is already running.']);
        }
        RunBackup::status($kind === 'database' ? 'Backing up the database…' : 'Backing up the images…', true);
        RunBackup::dispatch($kind);

        return redirect()->route('admin.backups');
    }

    public function download(BackupCatalogue $catalogue, string $filename)
    {
        $backup = $catalogue->find($filename);
        abort_unless($backup, 404);

        return response()->download($backup['path'], $backup['name'], [
            'Content-Type' => str_ends_with($backup['name'], '.zip') ? 'application/zip' : 'application/gzip',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(BackupCatalogue $catalogue, string $filename)
    {
        return $catalogue->delete($filename)
            ? back()->with('status', "Deleted $filename.")
            : back()->withErrors(['backup' => 'That backup is not there any more.']);
    }
}
