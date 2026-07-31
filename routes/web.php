<?php

declare(strict_types=1);

use App\Http\Controllers\ThreadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ThreadController::class, 'index'])->name('threads.index');
Route::get('/thema/{thread}', [ThreadController::class, 'show'])->name('threads.show');
