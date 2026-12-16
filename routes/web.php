<?php

use App\Http\Controllers\ImportController;
use App\Http\Controllers\NetworkController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

Route::post('/clean-database', function () {
    Schema::disableForeignKeyConstraints();
    DB::table('model_measurements')->truncate();
    DB::table('model_objects')->truncate();
    DB::table('import_files')->truncate();
    Schema::enableForeignKeyConstraints();
    return back()->with('status', 'Tables emptied!');
})->name('database.clean');


Route::get('/', function () {
    return view('dashboard');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Upload van Enertrans/TERMIS CSV-bestanden (in stukjes, zie ImportController)
    Route::get('/Upload', [ImportController::class, 'index'])->name('upload');
    Route::post('/imports', [ImportController::class, 'start'])->name('imports.start');
    Route::post('/imports/reset', [ImportController::class, 'reset'])->name('imports.reset');
    Route::post('/imports/{import}/chunk', [ImportController::class, 'chunk'])->name('imports.chunk');
    Route::post('/imports/{import}/process', [ImportController::class, 'process'])->name('imports.process');

    // Netwerkdata voor de kaart
    Route::get('/network', [NetworkController::class, 'index'])->name('network.index');
    Route::get('/network/objects/{object}', [NetworkController::class, 'show'])->name('network.show');
});

require __DIR__.'/auth.php';
