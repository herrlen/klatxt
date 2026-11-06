<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->user = User::factory()->create([
        'pseudonym' => 'seitenblick',
        'email' => 'seitenblick@example.org',
        'password' => Hash::make('wortwolke-mit-luft'),
    ]);
});

it('meldet mit richtigen daten an', function (): void {
    $this->post(route('login'), [
        'email' => 'seitenblick@example.org',
        'password' => 'wortwolke-mit-luft',
    ])->assertRedirect(route('posts.index'));

    $this->assertAuthenticatedAs($this->user);
});

it('nimmt die adresse unabhaengig von der schreibweise an', function (): void {
    $this->post(route('login'), [
        'email' => '  SeitenBlick@Example.ORG ',
        'password' => 'wortwolke-mit-luft',
    ])->assertRedirect(route('posts.index'));

    $this->assertAuthenticatedAs($this->user);
});

it('verraet nicht, ob es die adresse gibt', function (): void {
    $unbekannt = $this->post(route('login'), [
        'email' => 'gibtesnicht@example.org',
        'password' => 'wortwolke-mit-luft',
    ]);

    $falschesPasswort = $this->post(route('login'), [
        'email' => 'seitenblick@example.org',
        'password' => 'falsch-aber-lang-genug',
    ]);

    // Beide Wege muessen dieselbe Meldung liefern - sonst ist das
    // Login-Formular ein Werkzeug, um Adressen abzufragen.
    expect(session()->get('errors')->get('email'))->toBe(['adresse oder passwort stimmen nicht.']);

    $unbekannt->assertSessionHasErrors('email');
    $falschesPasswort->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('erneuert die sitzungs-id beim anmelden', function (): void {
    $this->get(route('login'));
    $vorher = session()->getId();

    $this->post(route('login'), [
        'email' => 'seitenblick@example.org',
        'password' => 'wortwolke-mit-luft',
    ]);

    // Gegen Session Fixation: eine untergeschobene Sitzungs-ID darf den
    // Login nicht ueberleben.
    expect(session()->getId())->not->toBe($vorher);
});

it('laesst hoechstens fuenf anmeldeversuche pro minute und ip zu', function (): void {
    foreach (range(1, 5) as $i) {
        $this->post(route('login'), [
            'email' => 'seitenblick@example.org',
            'password' => 'falsch-aber-lang-genug',
        ])->assertRedirect();
    }

    $this->post(route('login'), [
        'email' => 'seitenblick@example.org',
        'password' => 'wortwolke-mit-luft',
    ])->assertStatus(429);

    // Auch das richtige Passwort kommt nicht mehr durch - genau darum
    // haengt das Limit an der IP und nicht am Konto.
    $this->assertGuest();
});

it('meldet ab und macht die sitzung ungueltig', function (): void {
    $this->actingAs($this->user);

    $this->post(route('logout'))->assertRedirect(route('posts.index'));

    $this->assertGuest();
});

it('bestaetigt die adresse nur ueber einen signierten link', function (): void {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url)->assertRedirect(route('posts.index'));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});

it('bestaetigt nichts, wenn die signatur fehlt oder nicht passt', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))
        ->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('laesst eine bestaetigte adresse nicht mit fremder id bestaetigen', function (): void {
    $user = User::factory()->unverified()->create();
    $fremd = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $fremd->id,
        'hash' => sha1($fremd->email),
    ]);

    $this->actingAs($user)->get($url)->assertForbidden();

    expect($fremd->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('schickt einen reset-link, ohne zu verraten ob es das konto gibt', function (): void {
    Notification::fake();

    $mitKonto = $this->post(route('password.email'), ['email' => 'seitenblick@example.org']);
    $ohneKonto = $this->post(route('password.email'), ['email' => 'gibtesnicht@example.org']);

    $mitKonto->assertSessionHas('status', __('passwords.sent'));
    $ohneKonto->assertSessionHas('status', __('passwords.sent'));

    Notification::assertSentTo($this->user, PasswordResetLink::class);
});

it('setzt das passwort ueber den reset-link neu', function (): void {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'seitenblick@example.org']);

    $token = null;

    Notification::assertSentTo($this->user, PasswordResetLink::class,
        function ($notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'seitenblick@example.org',
        'password' => 'ganz-neues-passwort',
        'password_confirmation' => 'ganz-neues-passwort',
    ])->assertRedirect(route('login'));

    expect(Hash::check('ganz-neues-passwort', $this->user->fresh()->password))->toBeTrue();
});

it('weist einen manipulierten reset-token ab', function (): void {
    $this->post(route('password.update'), [
        'token' => 'ausgedacht',
        'email' => 'seitenblick@example.org',
        'password' => 'ganz-neues-passwort',
        'password_confirmation' => 'ganz-neues-passwort',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('wortwolke-mit-luft', $this->user->fresh()->password))->toBeTrue();
});

it('beendet beim zuruecksetzen ueber das web auch app-token und fremde sitzungen', function (): void {
    // Web und App koennen dasselbe: ein Reset ueber die Website darf kein
    // App-Token stehen lassen, und keine laufende Web-Sitzung auf einem
    // fremden Geraet.
    config(['session.driver' => 'database']);

    $this->user->createToken('altes-geraet');
    DB::table('sessions')->insert([
        'id' => 'sitzung-auf-fremdem-geraet',
        'user_id' => $this->user->id,
        'ip_hash' => null,
        'payload' => '',
        'last_activity' => time(),
    ]);

    $this->post(route('password.update'), [
        'token' => Password::createToken($this->user),
        'email' => 'seitenblick@example.org',
        'password' => 'ganz-neues-passwort',
        'password_confirmation' => 'ganz-neues-passwort',
    ])->assertRedirect(route('login'));

    expect($this->user->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);
});
