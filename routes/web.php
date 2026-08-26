<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\ConsentController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\OgImageController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SuspensionController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TopicSubscriptionController;
use App\Http\Controllers\VoteController;
use App\Models\GoneSlug;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Auskunft ueber einen Beitrag, den es endgueltig nicht mehr gibt.
 *
 * Greift, wenn die Modellbindung nichts findet - weder einen Beitrag noch
 * einen frueheren Slug. Steht die Adresse in gone_slugs, ist die richtige
 * Antwort 410 und nicht 404: "gab es, ist endgueltig weg" statt "gibt es
 * hier nicht". Nur das erste nimmt Suchmaschinen die Seite zuegig aus dem
 * Index, statt sie monatelang weiter anzufragen.
 */
$verschwunden = function (Request $request, string $parameter, string $spalte) {
    abort_if(
        GoneSlug::query()->where($spalte, $request->route($parameter))->exists(),
        410,
    );

    abort(404);
};

/*
 * ACHTUNG, Reihenfolge: Beitraege liegen direkt hinter der Domain (/{slug}).
 * Die Catch-all-Route dafuer steht deshalb ganz am Ende dieser Datei, und
 * jede Systemroute muss davor stehen. Die zugehoerige Sperrliste der
 * reservierten Slugs steht in config/seo.php - sie ist kein Detail, sondern
 * die einzige Stelle, die verhindert, dass ein Beitragstitel eine Systemseite
 * verdeckt.
 */

Route::get('/', [PostController::class, 'index'])->name('posts.index');

Route::get('/themen', [TopicController::class, 'index'])->name('topics.index');

/*
 * Das Archiv: Beitraege mit feststehendem Stand.
 *
 * "archiv" stand schon in der Sperrliste in config/seo.php, bevor es die
 * Route gab. Indexierbar und nicht in der robots.txt-Sperrliste: das sind
 * fertige Ergebnisse, keine Zustandsseite.
 */
Route::get('/archiv', [PostController::class, 'archive'])->name('archive');
Route::get('/thema/{topic}', [TopicController::class, 'show'])->name('topics.show');

Route::get('/profil/{user}', [ProfileController::class, 'show'])->name('profiles.show');

/*
 * Einstellungen, die ohne Konto gelten.
 *
 * Derzeit genau eine: der Widerspruch gegen die Reichweitenmessung. Offen
 * fuer alle und nicht hinter der Anmeldung - wer widersprechen will, soll
 * dafuer kein Konto anlegen muessen. Aus der Sitemap heraus und auf
 * noindex: eine Einstellungsseite ist kein Inhalt (F6).
 */
Route::get('/einstellungen', [SettingsController::class, 'show'])->name('settings.show');
Route::post('/einstellungen', [SettingsController::class, 'update'])->name('settings.update');

/*
 * Der Abmeldeweg aus der taeglichen Zusammenfassung.
 *
 * Signiert und ohne Anmeldung: der Link steht in einer Mail, und wer sie
 * abbestellen will, hat sein Passwort in dem Moment nicht zur Hand. Die
 * Signatur haengt am Konto - mehr als dessen eigene Abos laesst sich damit
 * nicht beenden.
 *
 * GET und nicht POST, weil ein Mailprogramm nichts anderes anbietet. Die
 * Signatur ersetzt hier den CSRF-Schutz: ohne gueltigen Schluessel kommt
 * der Aufruf nicht durch, und raten laesst er sich nicht.
 */
Route::get('/abo-beenden/{user}', [TopicSubscriptionController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('subscriptions.unsubscribe');

/*
 * Rechtstexte.
 *
 * Alle vier Slugs standen schon in der Sperrliste in config/seo.php, lange
 * bevor es die Routen gab - genau dafuer ist die Liste da: ein Beitrag mit
 * dem Titel "Impressum" haette sonst die Seite verdeckt, die ihn erst
 * zulaessig macht.
 *
 * Indexierbar und in der Sitemap. Bei einem Markennamen, der phonetisch nah
 * an einem gebraeuchlichen Wort liegt, sind Impressum und Kontakt die
 * Stellen, an denen sich die Marke einer realen Organisation zuordnen
 * laesst (F7).
 */
Route::get('/impressum', [LegalController::class, 'impressum'])->name('legal.impressum');
Route::get('/datenschutz', [LegalController::class, 'datenschutz'])->name('legal.datenschutz');
Route::get('/nutzungsbedingungen', [LegalController::class, 'nutzungsbedingungen'])
    ->name('legal.terms');
Route::get('/richtlinien', [LegalController::class, 'richtlinien'])->name('legal.guidelines');
Route::get('/kontakt', [LegalController::class, 'kontakt'])->name('legal.kontakt');

/*
 * Meldeverfahren nach Art. 16 DSA.
 *
 * Ohne Anmeldung erreichbar: melden zu koennen, haengt nicht daran, ob die
 * meldende Person hier ein Konto hat. Ein Meldeverfahren hinter einer
 * Anmeldung ist keins.
 *
 * Am 8. August 2026 war dieser Weg entfernt worden - Meldungen liefen
 * seither ueber die Kontaktadresse. Er kommt zurueck, weil die API einen
 * Meldeendpunkt hat und Web und App dasselbe koennen muessen: eine
 * Funktion, die es nur in der App gibt, ist genau die zweite Wahrheit, die
 * A9 ausschliesst. Die Kontaktadresse bleibt daneben bestehen - sie steht
 * in den Rechtstexten und nimmt Meldungen von Leuten entgegen, die kein
 * Formular benutzen wollen.
 *
 * "melden" und "meldung" stehen in der Sperrliste in config/seo.php.
 */
Route::get('/melden/{art}/{id}', [ReportController::class, 'create'])
    ->name('reports.create');
Route::post('/melden/{art}/{id}', [ReportController::class, 'store'])
    ->middleware('throttle:meldung')
    ->name('reports.store');

/*
 * Suche. Steht - wie jede Systemroute - vor der Catch-all-Route am Dateiende,
 * und "suche" ist entsprechend in der Sperrliste in config/seo.php.
 *
 * Zwei Grenzen gleichzeitig, am Konto und an der IP (A9): ein Volltextlauf
 * ueber alle Beitraege ist die teuerste Anfrage, die diese Seite auf ein GET
 * hin ausfuehrt.
 */
Route::get('/suche', SearchController::class)
    ->middleware('throttle:suche')
    ->name('search');

/*
 * Moderation. Hinter dem Gate "moderate", das nur ueber
 * "php artisan klatxt:moderator" geoeffnet wird.
 *
 * "moderation" steht in der Sperrliste in config/seo.php, und /moderation
 * ist in der robots.txt gesperrt: die Warteschlange zeigt gemeldete Texte
 * im Wortlaut, und die haben in keinem Index etwas zu suchen.
 */
Route::middleware(['auth', 'can:moderate'])->prefix('moderation')->group(function (): void {
    Route::get('/', [ModerationController::class, 'index'])->name('moderation.index');
    Route::get('/{report}', [ModerationController::class, 'show'])->name('moderation.show');
    Route::post('/{report}', [ModerationController::class, 'decide'])->name('moderation.decide');
    Route::post('/{report}/notiz', [ModerationController::class, 'note'])->name('moderation.note');
    Route::post('/{report}/sperren', [ModerationController::class, 'suspend'])->name('moderation.suspend');
});

/*
 * Die Erklaerung zur eigenen Sperre. Ausserhalb der Sperr-Middleware, sonst
 * fuehrte sie auf sich selbst.
 *
 * "gesperrt" steht in der Sperrliste in config/seo.php.
 */
Route::get('/gesperrt', SuspensionController::class)
    ->middleware('auth')
    ->name('suspended');

/*
 * Erneute Zustimmung nach einer Aenderung der Rechtstexte.
 *
 * Ausserhalb der verified-Gruppe: wer seine Adresse noch nicht bestaetigt
 * hat, muss trotzdem zustimmen koennen - und die Sperre der Middleware
 * greift ohnehin frueher.
 *
 * "zustimmung" steht in der Sperrliste in config/seo.php.
 */
Route::middleware('auth')->group(function (): void {
    Route::get('/zustimmung', [ConsentController::class, 'show'])->name('consent.show');
    Route::post('/zustimmung', [ConsentController::class, 'store'])->name('consent.store');
});

/*
 * Helle oder dunkle Darstellung. Ein Formular, kein Skript: der Schalter
 * funktioniert ohne JavaScript, und der Server kennt die Wahl, bevor die
 * erste Zeile HTML das Haus verlaesst - deshalb blitzt nie die falsche
 * Darstellung auf.
 */
Route::post('/darstellung', ThemeController::class)->name('theme');

/*
 * Auffindbarkeit. Beide Dateien werden erzeugt, nicht gepflegt: eine statische
 * robots.txt in public/ driftet vom Routing weg, sobald jemand eine Route
 * umbenennt, und niemand bemerkt es.
 */
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap-{teil}.xml', [SitemapController::class, 'part'])
    ->where('teil', '[a-z0-9-]+')
    ->name('sitemap.part');

/*
 * Die alte Beitragsadresse /beitrag/{id}.
 *
 * Sie bleibt dauerhaft als 301 bestehen. Bei einer Plattform ohne klickbare
 * Links ist eine kopierte URL das einzige Verbreitungsmittel, das es gibt -
 * eine davon ins Leere laufen zu lassen, kostet mehr als diese vier Zeilen.
 */
Route::get('/beitrag/{post:id}', [PostController::class, 'legacy'])
    ->missing(fn (Request $request) => $verschwunden($request, 'post', 'post_id'))
    ->name('posts.legacy');

/*
 * Anmeldung und Registrierung.
 *
 * Die Rate-Limits haengen an der IP und sind in AppServiceProvider
 * definiert. Sie greifen bewusst nicht schon am GET des Formulars, sondern
 * erst am POST - ein Limit auf das Anzeigen eines Formulars trifft nur
 * Leute, die sich vertippt haben.
 */
Route::middleware('guest')->group(function (): void {
    /*
     * Einladungslink. Legt den Code in die Sitzung und leitet auf das
     * normale Registrierungsformular weiter - er ueberspringt keinen
     * Schritt, er markiert nur, dass jemand eingeladen wurde.
     *
     * "einladung" steht in der Sperrliste in config/seo.php, sonst koennte
     * ein Beitragstitel diese Route verdecken.
     */
    Route::get('/einladung/{code}', InvitationController::class)
        ->where('code', '[a-z0-9]{32}')
        ->middleware('throttle:login')
        ->name('invitation');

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
Route::middleware(['auth', 'verified', 'nicht-gesperrt'])->group(function (): void {
    /*
     * Folgen und Entfolgen (A3, seit dem 8. August 2026).
     *
     * Hinter "verified" und "nicht-gesperrt" wie jede andere Handlung: wer
     * nicht schreiben darf, folgt auch nicht. Es gibt bewusst keine Route,
     * die Abos oder Follower auflistet - beides schliesst A3 aus.
     */
    Route::post('/profil/{user}/folgen', [FollowController::class, 'store'])
        ->middleware('throttle:stimme')
        ->name('follows.store');
    Route::delete('/profil/{user}/folgen', [FollowController::class, 'destroy'])
        ->middleware('throttle:stimme')
        ->name('follows.destroy');

    /*
     * Blockieren und Blockade aufheben (A3, seit dem 26. August 2026).
     *
     * Hinter denselben Huerden wie das Folgen. Es gibt bewusst keine Route,
     * die Blockaden auflistet: der Zustand steht am Profil, an dem er gilt,
     * und sonst nirgends.
     */
    Route::post('/profil/{user}/blockieren', [BlockController::class, 'store'])
        ->middleware('throttle:stimme')
        ->name('blocks.store');
    Route::delete('/profil/{user}/blockieren', [BlockController::class, 'destroy'])
        ->middleware('throttle:stimme')
        ->name('blocks.destroy');

    Route::get('/schreiben', [PostController::class, 'create'])->name('posts.create');
    Route::post('/schreiben', [PostController::class, 'store'])
        ->middleware('throttle:beitrag')
        ->name('posts.store');

    /*
     * Bearbeiten - Entwurf wie veroeffentlichter Beitrag.
     *
     * Der Pfad heisst seit dem 3. August 2026 "bearbeiten" und nicht mehr
     * "entwurf": unter dieser Adresse liegt jetzt auch die Korrektur eines
     * laengst veroeffentlichten Beitrags, und eine URL, die etwas anderes
     * behauptet als die Seite zeigt, ist eine falsche Angabe. Beide Woerter
     * stehen in der Sperrliste in config/seo.php.
     *
     * Gebunden wird ueber {post:id} und nicht ueber den Slug: ein Entwurf
     * hat keinen, waere ueber eine Slug-Route also gar nicht adressierbar.
     */
    Route::get('/bearbeiten/{post:id}', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('/bearbeiten/{post:id}', [PostController::class, 'update'])
        ->middleware('throttle:beitrag')
        ->name('posts.update');
    Route::delete('/bearbeiten/{post:id}', [PostController::class, 'destroy'])->name('posts.destroy');

    /*
     * Antworten auf den Beitrag und auf einen Kommentar teilen sich
     * Controller und Formular. Der optionale Elternparameter entscheidet,
     * ob die Antwort auf Ebene 1 landet oder tiefer.
     *
     * Diese Routen und die Bewertung darunter binden ueber {post:id}, nicht
     * ueber den Slug. Sie sind Handlungen, keine Dokumente: ein Entwurf hat
     * keinen Slug, waere ueber eine Slug-Route also gar nicht adressierbar -
     * und die Pruefung "auf einen Entwurf wird nicht geantwortet" liefe ins
     * Leere, statt sichtbar abzulehnen.
     */
    Route::get('/beitrag/{post:id}/antwort/{parent?}', [CommentController::class, 'create'])
        ->name('comments.create');
    Route::post('/beitrag/{post:id}/antwort/{parent?}', [CommentController::class, 'store'])
        ->middleware('throttle:kommentar')
        ->name('comments.store');

    /*
     * Bewerten ohne zu antworten. Ein eigenes Limit, weil ein Klick
     * billiger ist als ein geschriebener Satz und sich entsprechend
     * leichter automatisieren laesst.
     */
    Route::post('/beitrag/{post:id}/stimme', [VoteController::class, 'post'])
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
    Route::post('/einstellungen/themen', [TopicSubscriptionController::class, 'update'])
        ->name('subscriptions.update');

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

/*
 * Der Beitrag. Muss die letzte Route dieser Datei bleiben.
 *
 * Die Einschraenkung auf [a-z0-9-] ist die zweite Sicherung neben der
 * Sperrliste: sie haelt Pfade mit Punkt (/sitemap.xml, /favicon.ico) und
 * Grossbuchstaben von dieser Route fern, statt sie in einem 404 aus der
 * Modellbindung enden zu lassen.
 */
/*
 * Die IndexNow-Schluesseldatei.
 *
 * Der Eigentumsnachweis: der Dienst holt sie ab und akzeptiert Meldungen zu
 * dieser Domain nur, wenn der Inhalt zum gemeldeten Schluessel passt. Sie
 * wird erzeugt und nicht gepflegt - eine Datei in public/ driftet vom
 * Konfigurationswert weg, sobald jemand den Schluessel wechselt.
 *
 * Mindestens acht Zeichen laut Spezifikation, was zugleich /robots.txt aus
 * dieser Route heraushaelt. hash_equals statt "==": der Vergleich soll nicht
 * darueber Auskunft geben, wie viele Zeichen gestimmt haben.
 */
Route::get('/{schluessel}.txt', function (string $schluessel) {
    $hinterlegt = (string) config('seo.indexnow.key');

    abort_if($hinterlegt === '' || ! hash_equals($hinterlegt, $schluessel), 404);

    return response($hinterlegt, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->where('schluessel', '[a-zA-Z0-9-]{8,128}')->name('indexnow.key');

/*
 * Die Balkengrafik fuer geteilte Vorschauen.
 *
 * Vor der Catch-all-Route, weil sie sonst "{slug}/og.png" nie sieht - und
 * unterhalb des Beitrags-Slugs statt unter einem eigenen Praefix, damit kein
 * weiteres Wort in die Sperrliste der reservierten Slugs muss.
 */
Route::get('/{post}/og.png', [OgImageController::class, 'show'])
    ->where('post', '[a-z0-9-]+')
    ->name('posts.og');

/*
 * Weitere Kommentarseiten. Selbst-kanonisch, /seite/1 leitet auf den
 * Beitrag. Vor der Catch-all-Route, sonst sieht sie den Unterpfad nie.
 */
Route::get('/{post}/seite/{seite}', [PostController::class, 'show'])
    ->where('post', '[a-z0-9-]+')
    ->where('seite', '[0-9]+')
    ->missing(fn (Request $request) => $verschwunden($request, 'post', 'slug'))
    ->name('posts.page');

Route::get('/{post}', [PostController::class, 'show'])
    ->where('post', '[a-z0-9-]+')
    ->missing(fn (Request $request) => $verschwunden($request, 'post', 'slug'))
    ->name('posts.show');
