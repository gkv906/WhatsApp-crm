<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\File;

// Installer Route
Route::get('/install', function () {
    if (file_exists(storage_path('installed.lock'))) {
        return redirect('/login'); 
    }
    return view('installer');
});

// React Frontend Catch-All Route
Route::get('/{any?}', function () {
    // If the system is NOT installed, force redirect to /install
    if (!file_exists(storage_path('installed.lock'))) {
        return redirect('/install');
    }

    $path = public_path('index.html');
    if (File::exists($path)) {
        return File::get($path);
    }
    
    return response('Frontend build not found. Please run npm run build.', 404);
})->where('any', '.*');
