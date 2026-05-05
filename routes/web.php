<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\AboutController;
use App\Events\TypingEvent;
use App\Events\StopTypingEvent;
use App\Livewire\Chat;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Auth::routes();

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/about', AboutController::class)->name('about');
Route::get('/chat', Chat::class)->name('chat')->middleware('auth');

Route::post('/typing', function (\Illuminate\Http\Request $request) {
    broadcast(new TypingEvent($request->username));
    return response()->json(['status' => 'success']);
});

Route::post('/stop-typing', function (\Illuminate\Http\Request $request) {
    broadcast(new StopTypingEvent($request->username));
    return response()->json(['status' => 'success']);
});
