<?php

declare(strict_types=1);

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Einladungslinks fuer den Kaltstart.
 *
 * Der Link ersetzt keinen Schritt der Registrierung und oeffnet keine
 * Abkuerzung - er ist eine Adresse, die man einer realen Person schicken
 * kann. Die Tests halten genau das fest.
 *
 * @param  array<string, mixed>  $ueberschreiben
 */
function einladung(array $ueberschreiben = []): Invitation
{
    return Invitation::create(array_merge([
        'code' => Invitation::newCode(),
        'expires_at' => Carbon::now()->addDays(14),
    ], $ueberschreiben));
}

/**
 * @param  array<string, string>  $ueberschreiben
 * @return array<string, string>
 */
function anmeldedaten(array $ueberschreiben = []): array
{
    return array_merge([
        'pseudonym' => 'nordwand',
        'email' => 'nordwand@example.org',
        'password' => 'wortwolke-mit-luft',
        'password_confirmation' => 'wortwolke-mit-luft',
        'age_confirmed' => '1',
        'terms_accepted' => '1',
    ], $ueberschreiben);
}

it('fuehrt einen gueltigen link auf das normale formular und loest ihn beim anlegen ein', function (): void {
    Event::fake([Registered::class]);

    $einladung = einladung();

    $this->get(route('invitation', ['code' => $einladung->code]))
        ->assertRedirect(route('register'));

    $this->get(route('register'))
        ->assertOk()
        ->assertSee(__('klatxt.invitation.welcome'));

    $this->post(route('register'), anmeldedaten())
        ->assertRedirect(route('verification.notice'));

    $einladung->refresh();
    $konto = User::firstWhere('pseudonym', 'nordwand');

    expect($einladung->used_at)->not->toBeNull()
        ->and($einladung->used_by)->toBe($konto->id);
});

it('nennt einen abgelaufenen link und laesst den normalen weg offen', function (): void {
    Event::fake([Registered::class]);

    $einladung = einladung(['expires_at' => Carbon::now()->subDay()]);

    $this->get(route('invitation', ['code' => $einladung->code]))
        ->assertRedirect(route('register'))
        ->assertSessionHas('status', __('klatxt.invitation.invalid'));

    // Kein stiller Abbruch, aber auch keine Sperre: die Registrierung ist
    // ohnehin offen, der Link ist nur der Anlass.
    $this->post(route('register'), anmeldedaten())
        ->assertRedirect(route('verification.notice'));

    expect($einladung->refresh()->used_at)->toBeNull();
});

it('gilt kein zweites mal', function (): void {
    Event::fake([Registered::class]);

    $ersteRunde = User::factory()->create();
    $einladung = einladung();
    $einladung->redeem($ersteRunde);

    $this->get(route('invitation', ['code' => $einladung->code]))
        ->assertRedirect(route('register'))
        ->assertSessionHas('status', __('klatxt.invitation.invalid'));

    expect($einladung->refresh()->used_by)->toBe($ersteRunde->id);
});

it('legt die interne notiz verschluesselt ab', function (): void {
    $einladung = einladung(['label' => 'per mail an die redaktion']);

    $roh = DB::table('invitations')->where('id', $einladung->id)->value('label');

    expect($roh)->not->toContain('redaktion')
        ->and($einladung->fresh()->label)->toBe('per mail an die redaktion');
});

it('erzeugt links ueber das kommando', function (): void {
    $this->artisan('klatxt:einladung', ['--anzahl' => 2, '--tage' => 3])
        ->assertSuccessful();

    expect(Invitation::count())->toBe(2)
        ->and(Invitation::query()->usable()->count())->toBe(2);
});

it('weist eine unsinnige laufzeit ab, statt sie stillschweigend zu drehen', function (): void {
    $this->artisan('klatxt:einladung', ['--tage' => 0])
        ->assertFailed();

    expect(Invitation::count())->toBe(0);
});
