<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PostController::class, 'index'])->name('posts.index');
Route::get('/beitrag/{post}', [PostController::class, 'show'])->name('posts.show');

/*
 * Anmeldung und Registrierung.
 *
 * Die Rate-Limits haengen an der IP und sind in AppServiceProvider
 * definiert. Sie greifen bewusst nicht schon am GET des Formulars, sondern
 * erst am POST - ein Limit auf das Anzeigen eines Formulars trifft nur
 * Leute, die sich vertippt haben.
 */
Route::middleware('guest')->group(function (): void {
    Route::get('/registrieren', [RegisterController::class, 'create'])->name('register');
    Route::post('/registrieren', [RegisterController::class, 'store'])
        ->middleware('throttle:register');

    Route::get('/anmelden', [LoginController::class, 'create'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'store'])
        ->middleware('throttle:login');

    Route::get('/passwort-vergessen', [PasswordResetController::class, 'request'])
        ->name('password.request');
    Route::post('/passwort-vergessen', [PasswordResetController::class, 'email'])
        ->middleware('throttle:mail')
        ->name('password.email');

    Route::get('/passwort-neu/{token}', [PasswordResetController::class, 'edit'])
        ->name('password.reset');
    Route::post('/passwort-neu', [PasswordResetController::class, 'update'])
        ->middleware('throttle:login')
        ->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');

    /*
     * Double-Opt-in. Die Bestaetigungsroute traegt "signed", weil der Link
     * aus der Mail seine Gueltigkeit selbst mitbringt - ohne Signatur
     * liesse sich eine fremde Adresse durch Raten der ID bestaetigen.
     */
    Route::get('/adresse-bestaetigen', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::get('/adresse-bestaetigen/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/adresse-bestaetigen', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:mail')
        ->name('verification.send');

    /*
     * Betroffenenrechte. Sie stehen hier und nicht in einem spaeteren
     * Sprint, weil sie nachtraeglich einzubauen teurer ist, als sie
     * mitzubauen - und weil ein Konto, das man nicht loeschen kann, ab dem
     * ersten Tag ein Problem ist.
     */
    Route::get('/konto', [AccountController::class, 'show'])->name('account.show');
    Route::get('/konto/datenexport', [AccountController::class, 'export'])
        ->middleware('throttle:6,60')
        ->name('account.export');
    Route::get('/konto/loeschen', [AccountController::class, 'confirmDeletion'])
        ->name('account.delete');
    Route::delete('/konto', [AccountController::class, 'destroy'])
        ->middleware('throttle:login')
        ->name('account.destroy');
});
