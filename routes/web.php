<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MovieController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\ReviewController;

Route::middleware('auth')->group(function () {
    // Rotas comuns
    Route::get('/', [MovieController::class, 'index'])->name('movies.index');
    Route::get('/movies/{movie}', [MovieController::class, 'show'])->name('movies.show');
    Route::get('/my-rentals', [RentalController::class, 'index'])->name('rentals.index');
    Route::post('/movies/{movie}/rent', [RentalController::class, 'store'])->name('rentals.store');
    Route::post('/rentals/{rental}/cancel', [RentalController::class, 'cancel'])->name('rentals.cancel')->can('own', 'rental');
    Route::post('/rentals/{rental}/review', [ReviewController::class, 'store'])->name('reviews.store')->can('own', 'rental');

});
