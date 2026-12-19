<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminBackupController;
use App\Http\Controllers\AdminProjectController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'index'])->name('home');
Route::view('/about', 'about')->name('about');
Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
Route::get('/projects/{project}/tiles', [ProjectController::class, 'tiles'])->name('projects.tiles');
Route::get('/people/{user}', [ProfileController::class, 'show'])->name('people.show');

// Images (all files live outside the web folder)
Route::get('/media/projects/{project}/mosaic.jpg', [MediaController::class, 'render'])->name('media.render');
Route::get('/media/projects/{project}/tiles.jpg', [MediaController::class, 'sheet'])->name('media.sheet');
Route::get('/media/projects/{project}/mosaic-full.jpg', [MediaController::class, 'renderFull'])->name('media.render.full');
Route::get('/media/projects/{project}/source.jpg', [MediaController::class, 'source'])->name('media.source');
Route::get('/media/tiles/{tile}/{size}.jpg', [MediaController::class, 'tile'])->whereIn('size', ['sm', 'md', 'lg'])->name('media.tile');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:8,1');
    Route::get('/join', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/join', [AuthController::class, 'register'])->middleware('throttle:4,10');
    Route::get('/forgot-password', [PasswordController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:4,10')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:8,10')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');

    Route::get('/my-tiles', [TileController::class, 'mine'])->name('tiles.mine');
    Route::get('/my-projects', [ProjectController::class, 'mine'])->name('projects.mine');
    Route::post('/projects/{project}/unlock', [TileController::class, 'unlock'])->middleware('throttle:10,1')->name('projects.unlock');
    Route::post('/projects/{project}/tiles/random', [TileController::class, 'random'])->name('tiles.random');
    Route::post('/projects/{project}/tiles/{tile}/claim', [TileController::class, 'claim'])->scopeBindings()->name('tiles.claim');
    Route::get('/tiles/{tile}/piece.jpg', [MediaController::class, 'piece'])->name('media.piece');
    Route::post('/tiles/{tile}/upload', [TileController::class, 'upload'])->middleware('throttle:30,1')->name('tiles.upload');
    Route::post('/tiles/{tile}/release', [TileController::class, 'release'])->name('tiles.release');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/projects/new', [AdminProjectController::class, 'create'])->name('projects.create');
        Route::post('/projects', [AdminProjectController::class, 'store'])->name('projects.store');
        Route::get('/projects/{project}/edit', [AdminProjectController::class, 'edit'])->name('projects.edit');
        Route::put('/projects/{project}', [AdminProjectController::class, 'update'])->name('projects.update');
        Route::post('/projects/{project}/render', [AdminProjectController::class, 'render'])->name('projects.render');
        Route::get('/backups', [AdminBackupController::class, 'index'])->name('backups');
        Route::post('/backups', [AdminBackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{filename}', [AdminBackupController::class, 'download'])->where('filename', '[A-Za-z0-9._-]+')->name('backups.download');
        Route::delete('/backups/{filename}', [AdminBackupController::class, 'destroy'])->where('filename', '[A-Za-z0-9._-]+')->name('backups.destroy');
        Route::delete('/tiles/{tile}/image', [AdminProjectController::class, 'removeTileImage'])->name('tiles.remove');
    });
});
