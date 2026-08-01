<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PostController::class, 'index'])->name('posts.index');
Route::get('/beitrag/{post}', [PostController::class, 'show'])->name('posts.show');
Route::get('/profil/{user}', [ProfileController::class, 'show'])->name('profiles.show');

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

/*
 * Schreiben setzt eine bestaetigte Adresse voraus - das ist der Zweck des
 * Double-Opt-in. Lesen, Bewerten und das eigene Konto verwalten geht auch
 * ohne: dort schuetzt die Bestaetigung niemanden.
 */
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/schreiben', [PostController::class, 'create'])->name('posts.create');
    Route::post('/schreiben', [PostController::class, 'store'])
        ->middleware('throttle:beitrag')
        ->name('posts.store');

    Route::get('/entwurf/{post}', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('/entwurf/{post}', [PostController::class, 'update'])
        ->middleware('throttle:beitrag')
        ->name('posts.update');
    Route::delete('/entwurf/{post}', [PostController::class, 'destroy'])->name('posts.destroy');

    /*
     * Antworten auf den Beitrag und auf einen Kommentar teilen sich
     * Controller und Formular. Der optionale Elternparameter entscheidet,
     * ob die Antwort auf Ebene 1 landet oder tiefer.
     */
    Route::get('/beitrag/{post}/antwort/{parent?}', [CommentController::class, 'create'])
        ->name('comments.create');
    Route::post('/beitrag/{post}/antwort/{parent?}', [CommentController::class, 'store'])
        ->middleware('throttle:kommentar')
        ->name('comments.store');

    /*
     * Bewerten ohne zu antworten. Ein eigenes Limit, weil ein Klick
     * billiger ist als ein geschriebener Satz und sich entsprechend
     * leichter automatisieren laesst.
     */
    Route::post('/beitrag/{post}/stimme', [VoteController::class, 'post'])
        ->middleware('throttle:stimme')
        ->name('votes.post');
    Route::post('/kommentar/{comment}/stimme', [VoteController::class, 'comment'])
        ->middleware('throttle:stimme')
        ->name('votes.comment');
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
