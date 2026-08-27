<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlockController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\ConsentController;
use App\Http\Controllers\Api\V1\FollowController;
use App\Http\Controllers\Api\V1\LegalController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\TopicController;
use App\Http\Controllers\Api\V1\TopicSubscriptionController;
use App\Http\Controllers\Api\V1\VoteController;
use Illuminate\Support\Facades\Route;

/*
 * Der API-Vertrag, Fassung 1 (A9).
 *
 * Die Version steht im Pfad und nicht in einem Header: eine URL laesst sich
 * aufrufen, protokollieren und in einer Fehlermeldung zeigen. Breaking
 * Changes bekommen eine v2 daneben; diese Datei wird dann nicht umgebaut.
 *
 * Das Praefix /api steht nicht hier, sondern in bootstrap/app.php - dort,
 * wo Laravel es fuer alle Gruppen setzt. Hier steht nur, was danach kommt.
 *
 * "api" liegt in der Sperrliste reservierter Slugs (config/seo.php), kann
 * also von keinem Beitragstitel verdeckt werden. Die Catch-all-Route in
 * routes/web.php bleibt davon unberuehrt: sie sieht /api/* nie, weil diese
 * Datei zuerst registriert wird.
 */

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    /*
     * Anmeldung.
     *
     * Die Grenzen sind dieselben wie im Web und stammen aus denselben
     * Limitern (AppServiceProvider): eine zweite Zahl fuer denselben Vorgang
     * waere eine zweite Wahrheit darueber, wie oft jemand ein Passwort raten
     * darf.
     */
    /*
     * Ohne "guest"-Middleware, anders als im Web.
     *
     * Dort ist sie richtig: ein angemeldeter Mensch, der /anmelden
     * aufruft, hat sich verlaufen und wird zurueckgeschickt. Hier waere
     * dasselbe ein Redirect als Antwort auf einen JSON-Aufruf - und der
     * Vertrag kennt keine 302.
     *
     * Ein Login mit noch gueltigem Token ist ausserdem ein normaler
     * Vorgang: er gibt ein zweites aus (neues Geraet) oder ersetzt ein
     * ablaufendes. Beides abzulehnen brauchte einen Grund, und es gibt
     * keinen.
     */
    Route::post('auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('auth.register');

    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    /*
     * Passwort vergessen.
     *
     * Ohne Token erreichbar - wer sein Passwort vergessen hat, hat auch
     * keins. Dieselben Grenzen wie im Web: der Versand haengt an
     * "throttle:mail", das Neusetzen an "throttle:login".
     */
    Route::post('auth/password/forgot', [PasswordController::class, 'forgot'])
        ->middleware('throttle:mail')
        ->name('auth.password.forgot');

    Route::post('auth/password/reset', [PasswordController::class, 'reset'])
        ->middleware('throttle:login')
        ->name('auth.password.reset');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

        /*
         * Die Bestaetigungsmail erneut anfordern. Ohne diesen Weg bliebe
         * "email_unverified" eine Sackgasse.
         */
        Route::post('auth/email/resend', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:mail')
            ->name('auth.email.resend');

        /*
         * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
         *
         * Ausserhalb der Schreib-Gruppe, sonst fuehrte der Weg auf sich
         * selbst: wer nicht zugestimmt hat, kaeme nicht an den Endpunkt,
         * mit dem er zustimmt.
         */
        Route::get('consent', [ConsentController::class, 'show'])->name('consent.show');
        Route::post('consent', [ConsentController::class, 'store'])->name('consent.store');
    });

    /*
     * Lesen. Ohne Konto erreichbar - klatxt ist oeffentlich, und eine API,
     * die zum Lesen ein Token verlangt, waere strenger als die Website.
     *
     * Ein angemeldetes Konto wird trotzdem beruecksichtigt, wenn eines da
     * ist: "auth:sanctum" steht hier bewusst nicht, aber der Controller
     * fragt $request->user() ab, um die eigene Stimme mitzuliefern.
     */
    Route::middleware('throttle:api-lesen')->group(function (): void {
        Route::get('posts', [PostController::class, 'index'])->name('posts.index');
        Route::get('posts/{post}', [PostController::class, 'show'])->name('posts.show');
        Route::get('posts/{post}/comments', [CommentController::class, 'index'])->name('posts.comments');

        Route::get('topics', [TopicController::class, 'index'])->name('topics.index');
        Route::get('topics/{topic}/posts', [TopicController::class, 'posts'])->name('topics.posts');

        Route::get('profiles/{user:pseudonym}', [ProfileController::class, 'show'])->name('profiles.show');

        /*
         * Das Archiv: Beitraege mit feststehendem Stand. Eigene Adresse und
         * kein Filter auf /posts, weil es eine andere Sortierung ist - nach
         * dem eingefrorenen Umstritten-Wert.
         */
        Route::get('archive', [PostController::class, 'archive'])->name('archive');

        /*
         * Pflichtangaben nach § 5 DDG und die Adressen der Rechtstexte.
         * Ohne Token: sie muessen erreichbar sein, bevor jemand ein Konto
         * hat - sonst kann er den Bedingungen nicht zustimmen, die er
         * akzeptieren soll.
         */
        Route::get('legal', LegalController::class)->name('legal');
    });

    /*
     * Die Suche. Eigene Grenze, wie im Web: ein Volltextlauf ueber alle
     * Beitraege und Antworten ist die teuerste Anfrage, die diese Seite auf
     * ein GET hin ausfuehrt.
     */
    Route::get('search', SearchController::class)
        ->middleware('throttle:suche')
        ->name('search');

    /*
     * Schreiben.
     *
     * Dieselbe Staffelung wie im Web: angemeldet, Adresse bestaetigt, nicht
     * gesperrt. Wer eine dieser Huerden nicht nimmt, bekommt einen eigenen
     * Fehlercode und keinen Redirect - eine App kann auf "email_unverified"
     * reagieren, auf eine Weiterleitung ins HTML nicht.
     */
    Route::middleware(['auth:sanctum', 'verified.api', 'nicht-gesperrt'])->group(function (): void {
        Route::post('posts', [PostController::class, 'store'])
            ->middleware('throttle:beitrag')
            ->name('posts.store');

        Route::patch('posts/{post}', [PostController::class, 'update'])
            ->middleware('throttle:beitrag')
            ->name('posts.update');

        Route::post('posts/{post}/comments', [CommentController::class, 'store'])
            ->middleware('throttle:kommentar')
            ->name('comments.store');

        /*
         * Die Stimme am Beitrag haengt an seinem Slug - wie die Antwort
         * eine Zeile darueber.
         *
         * Ueber POST /votes ist ein Beitrag fuer einen Client nicht
         * erreichbar: das verlangt "votable_id" als Zahl, und PostResource
         * liefert bewusst keine id. Wer nur die API kennt, hat den
         * Schluessel nie. Am Kommentar geht es weiterhin ueber /votes, dort
         * steht die id in der Antwort.
         */
        Route::post('posts/{post}/votes', [VoteController::class, 'storeForPost'])
            ->middleware('throttle:stimme')
            ->name('posts.votes.store');

        Route::post('votes', [VoteController::class, 'store'])
            ->middleware('throttle:stimme')
            ->name('votes.store');

        Route::delete('votes/{vote}', [VoteController::class, 'destroy'])
            ->middleware('throttle:stimme')
            ->name('votes.destroy');

        /*
         * Entwuerfe werden ueber ihre id angesprochen: sie haben keinen
         * Slug, waeren ueber eine Slug-Route also gar nicht adressierbar.
         *
         * {post:id} ausgeschrieben, weil Post::getRouteKeyName() sonst den
         * Slug nimmt und die Bindung bei jedem Entwurf ins Leere laeuft.
         */
        Route::patch('drafts/{post:id}', [PostController::class, 'updateDraft'])
            ->middleware('throttle:beitrag')
            ->name('drafts.update');

        /*
         * Loeschen oder Zurueckziehen. Welcher der beiden Faelle eintritt,
         * entscheidet sich am Vorhandensein von Antworten - und steht in
         * der Antwort, damit der Client es vorher sagen kann.
         */
        Route::delete('posts/{post}', [PostController::class, 'destroy'])
            ->name('posts.destroy');

        /*
         * Folgen und Entfolgen (A3). Hinter denselben Huerden wie jede
         * andere Handlung: wer nicht schreiben darf, folgt auch nicht.
         */
        Route::post('profiles/{user:pseudonym}/follow', [FollowController::class, 'store'])
            ->middleware('throttle:stimme')
            ->name('follows.store');

        Route::delete('profiles/{user:pseudonym}/follow', [FollowController::class, 'destroy'])
            ->middleware('throttle:stimme')
            ->name('follows.destroy');

        /*
         * Blockieren (A3, Apple Guideline 1.2). Nur setzen und aufheben -
         * es gibt keine Liste, keine Zahl und keinen Weg herauszufinden,
         * wer einen selbst blockiert hat.
         */
        Route::post('profiles/{user:pseudonym}/block', [BlockController::class, 'store'])
            ->middleware('throttle:stimme')
            ->name('blocks.store');

        Route::delete('profiles/{user:pseudonym}/block', [BlockController::class, 'destroy'])
            ->middleware('throttle:stimme')
            ->name('blocks.destroy');
    });

    /*
     * Melden nach Art. 16 DSA (A11).
     *
     * Ohne Konto moeglich - wie im Web. Das Meldeverfahren steht jedem
     * offen, auch jemandem, der hier nichts geschrieben hat und kein Konto
     * anlegen will. Die Grenze haengt deshalb an der IP.
     */
    Route::post('reports', [ReportController::class, 'store'])
        ->middleware('throttle:meldung')
        ->name('reports.store');

    /*
     * Betroffenenrechte. Ohne "verified" und ohne "nicht-gesperrt": wer
     * seine Daten haben oder sein Konto loeschen will, darf daran nicht
     * scheitern, weil er eine Mail nicht bestaetigt hat oder gesperrt ist.
     */
    Route::middleware('auth:sanctum')->group(function (): void {
        /*
         * Die eigenen Listen - Beitraege, Kommentare, erhaltene Antworten,
         * Bewertetes und Entwuerfe. Entwuerfe stehen sonst nirgends: sie
         * haben keinen Slug und tauchen in keiner oeffentlichen Liste auf.
         */
        Route::get('account', [AccountController::class, 'index'])->name('account.index');

        /*
         * Themen im Abo. Ausserhalb der Schreib-Gruppe, weil ein Abo keine
         * Veroeffentlichung ist - und weil das Beenden auch einem
         * gesperrten Konto offenstehen muss.
         */
        Route::get('account/topics', [TopicSubscriptionController::class, 'show'])
            ->name('account.topics.show');
        Route::put('account/topics', [TopicSubscriptionController::class, 'update'])
            ->name('account.topics.update');

        Route::get('account/export', [AccountController::class, 'export'])
            ->middleware('throttle:api-export')
            ->name('account.export');

        Route::delete('account', [AccountController::class, 'destroy'])
            ->middleware('throttle:login')
            ->name('account.destroy');
    });
});
