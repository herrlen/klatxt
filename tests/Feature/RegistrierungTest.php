<?php

declare(strict_types=1);

use App\Models\Consent;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use App\Notifications\VerifyEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * @return array<string, string>
 */
function gueltigeAnmeldedaten(array $ueberschreiben = []): array
{
    return array_merge([
        'pseudonym' => 'seitenblick',
        'email' => 'seitenblick@example.org',
        'password' => 'wortwolke-mit-luft',
        'password_confirmation' => 'wortwolke-mit-luft',
        'age_confirmed' => '1',
        'terms_accepted' => '1',
    ], $ueberschreiben);
}

it('legt ein konto mit pseudonym an und fragt nichts weiter ab', function (): void {
    Event::fake([Registered::class]);

    $this->post(route('register'), gueltigeAnmeldedaten())
        ->assertRedirect(route('verification.notice'));

    $user = User::firstWhere('pseudonym', 'seitenblick');

    expect($user)->not->toBeNull()
        ->and($user->email)->toBe('seitenblick@example.org')
        ->and($this->isAuthenticated())->toBeTrue();

    // Es gibt keine Spalten fuer Klarname, Geburtsdatum oder Bild - und
    // dieser Test ist die Stelle, an der auffaellt, wenn jemand welche
    // hinzufuegt.
    expect(array_keys($user->getAttributes()))
        ->not->toContain('name', 'first_name', 'last_name', 'birthdate', 'avatar');
});

it('haelt die zustimmung samt fassung und gehashter ip fest', function (): void {
    Event::fake([Registered::class]);

    $this->post(route('register'), gueltigeAnmeldedaten());

    $consents = User::firstWhere('pseudonym', 'seitenblick')->consents;

    expect($consents)->toHaveCount(3)
        ->and($consents->pluck('document_type')->sort()->values()->all())
        ->toBe([Consent::TYPE_AGE, Consent::TYPE_PRIVACY, Consent::TYPE_TERMS]);

    $terms = $consents->firstWhere('document_type', Consent::TYPE_TERMS);

    expect($terms->document_version)->toBe(config('klatxt.legal.terms.version'))
        ->and($terms->accepted_at)->not->toBeNull();
});

it('speichert die ip niemals im klartext', function (): void {
    Event::fake([Registered::class]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
        ->post(route('register'), gueltigeAnmeldedaten());

    $hashes = User::firstWhere('pseudonym', 'seitenblick')
        ->consents()->pluck('ip_hash');

    expect($hashes)->each->not->toBe('203.0.113.42');

    // Und auch kein ungepfefferter SHA-256, der sich in Minuten
    // durchprobieren liesse.
    expect($hashes)->each->not->toBe(hash('sha256', '203.0.113.42'));
    expect($hashes->first())->toHaveLength(64);
});

it('verschickt die bestaetigungsmail und laesst bis dahin nicht schreiben', function (): void {
    Notification::fake();

    $this->post(route('register'), gueltigeAnmeldedaten());

    $user = User::firstWhere('pseudonym', 'seitenblick');

    expect($user->hasVerifiedEmail())->toBeFalse();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('hasht das passwort mit argon2id', function (): void {
    Event::fake([Registered::class]);

    $this->post(route('register'), gueltigeAnmeldedaten());

    $hash = User::firstWhere('pseudonym', 'seitenblick')->password;

    expect($hash)->toStartWith('$argon2id$')
        ->and(Hash::check('wortwolke-mit-luft', $hash))->toBeTrue();
});

it('weist pseudonyme zurueck, die nicht in eine url passen', function (string $pseudonym): void {
    $this->post(route('register'), gueltigeAnmeldedaten(['pseudonym' => $pseudonym]))
        ->assertSessionHasErrors('pseudonym');

    expect(User::count())->toBe(0);
})->with([
    'punkt wie ein klarname' => 'max.mustermann',
    'leerzeichen' => 'seiten blick',
    'zu kurz' => 'ab',
    'beginnt mit trennzeichen' => '_seitenblick',
    'endet mit trennzeichen' => 'seitenblick-',
    'umlaut' => 'seitenblick-fuer-alle-mit-ae-ä',
]);

it('vergibt ein pseudonym nur einmal, unabhaengig von der schreibweise', function (): void {
    Event::fake([Registered::class]);

    User::factory()->create(['pseudonym' => 'seitenblick']);

    $this->post(route('register'), gueltigeAnmeldedaten(['pseudonym' => 'SeitenBlick']))
        ->assertSessionHasErrors('pseudonym');
});

it('besteht auf altersbestaetigung und zustimmung', function (string $feld): void {
    $this->post(route('register'), gueltigeAnmeldedaten([$feld => null]))
        ->assertSessionHasErrors($feld);

    expect(User::count())->toBe(0);
})->with(['age_confirmed', 'terms_accepted']);

it('legt kein konto an, wenn der einwilligungsnachweis scheitert', function (): void {
    Event::fake([Registered::class]);

    // Ohne Pepper bricht IpHash ab. Das Konto darf dann nicht halb
    // angelegt zurueckbleiben - Konto und Nachweis haengen in derselben
    // Transaktion.
    config()->set('klatxt.privacy.ip_pepper', null);

    $this->post(route('register'), gueltigeAnmeldedaten())
        ->assertServerError();

    expect(User::count())->toBe(0)
        ->and(Consent::count())->toBe(0);
});

it('laesst hoechstens drei registrierungen pro stunde und ip zu', function (): void {
    Event::fake([Registered::class]);

    foreach (range(1, 3) as $i) {
        $this->post(route('register'), gueltigeAnmeldedaten([
            'pseudonym' => "konto_{$i}",
            'email' => "konto{$i}@example.org",
        ]))->assertRedirect();

        auth()->logout();
    }

    $this->post(route('register'), gueltigeAnmeldedaten([
        'pseudonym' => 'konto_4',
        'email' => 'konto4@example.org',
    ]))->assertStatus(429);

    expect(User::count())->toBe(3);
});

it('ueberlebt einen ausgefallenen mailserver', function (): void {
    // Der Produktionsfall: der Mailserver nimmt nichts an. Das Konto ist
    // in diesem Moment bereits angelegt - wer jetzt eine Fehlerseite
    // sieht, haelt sich fuer nicht registriert und versucht es wieder.
    Queue::fake();

    $this->app['config']->set('queue.default', 'database');

    Mail::shouldReceive('mailer')->andThrow(new RuntimeException('SMTP tot'));

    $this->post(route('register'), gueltigeAnmeldedaten())
        ->assertRedirect(route('verification.notice'));

    expect(User::firstWhere('pseudonym', 'seitenblick'))->not->toBeNull()
        ->and(Consent::count())->toBe(3);

    // Die Mail ist nicht verloren, sie wartet.
    Queue::assertPushed(SendQueuedNotifications::class);
});

it('verschickt beide mails ueber die warteschlange', function (): void {
    // Wenn eine dieser Klassen den Weg ueber die Queue verliert, faellt es
    // erst in Produktion auf - und zwar als Fehlerseite.
    expect(new VerifyEmail)->toBeInstanceOf(ShouldQueue::class)
        ->and(new PasswordResetLink('token'))->toBeInstanceOf(ShouldQueue::class);
});
