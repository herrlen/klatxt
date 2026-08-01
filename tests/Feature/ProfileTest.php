<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
use Database\Seeders\TopicSeeder;

beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->user = User::factory()->create(['pseudonym' => 'hallenbad']);

    $this->post = app(PostService::class)->createPublished(
        $this->user,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil kostet. ', 3),
        Topic::firstWhere('name', 'Stadt'),
    );
});

it('zeigt ein fremdes profil mit mengen statt kennzahlen', function (): void {
    $besucher = User::factory()->create();

    $antwort = $this->actingAs($besucher)->get(route('profiles.show', $this->user));

    $antwort->assertOk()
        ->assertSee('hallenbad')
        ->assertSee('beitraege')
        ->assertSee('Stadt');

    // Was klatxt bewusst nicht kennt, darf auch nicht durchrutschen.
    foreach (['karma', 'punkte', 'rangliste', 'folgen'] as $verboten) {
        $antwort->assertDontSee($verboten, false);
    }
});

it('fuehrt profile ueber das pseudonym, nicht ueber die id', function (): void {
    expect(route('profiles.show', $this->user))->toContain('/profil/hallenbad')
        ->and(route('profiles.show', $this->user))->not->toContain('/profil/'.$this->user->id);
});

it('zeigt auf einem fremden profil keine entwuerfe', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Ein unfertiger Gedanke ueber Bauleitplanung',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertDontSee('unfertiger Gedanke')
        ->assertDontSee('entwuerfe');
});

it('schickt vom eigenen profil auf die kontoansicht', function (): void {
    $this->actingAs($this->user)
        ->get(route('profiles.show', $this->user))
        ->assertRedirect(route('account.show'));
});

it('zeigt die kommentare eines kontos mit ihrer position', function (): void {
    app(CommentService::class)->create($this->post, $this->user, 'Sehe ich anders.');

    $this->get(route('profiles.show', ['user' => $this->user, 'reiter' => 'kommentare']))
        ->assertOk()
        ->assertSee('Sehe ich anders.')
        ->assertSee('1');
});

it('haelt den widerspruchsschnitt hinter seinem schalter', function (): void {
    $andere = User::factory()->create();
    app(VoteService::class)->cast($andere, $this->post, Vote::AGREE);

    $this->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertDontSee('widerspruchsschnitt');

    // Eingeschaltet ist es eine Kennzahl an einer Person - deshalb steht
    // die Entscheidung darueber aus und der Schalter auf aus.
    config()->set('klatxt.features.profile_dissent_average', true);

    $this->get(route('profiles.show', $this->user))
        ->assertOk()
        ->assertSee('widerspruchsschnitt');
});

/*
 * Eigenes Konto
 */

it('zeigt im eigenen konto beitraege, entwuerfe und einstellungen', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Ein unfertiger Gedanke ueber Bauleitplanung',
        'body' => str_repeat('a', 88),
    ]);

    $this->actingAs($this->user)->get(route('account.show'))
        ->assertOk()
        ->assertSee('Anwohnerparken');

    $entwuerfe = $this->actingAs($this->user)
        ->get(route('account.show', ['reiter' => 'entwuerfe']));

    $entwuerfe->assertOk()
        ->assertSee('unfertiger Gedanke')
        // Ein Entwurf sagt, was ihm noch fehlt.
        ->assertSee('88 von mindestens 200 zeichen');

    $this->actingAs($this->user)->get(route('account.show', ['reiter' => 'konto']))
        ->assertOk()
        ->assertSee('alle daten exportieren')
        ->assertSee('konto loeschen');
});

it('nennt bei einem entwurf, ob nur noch das thema fehlt', function (): void {
    Post::factory()->draft()->create([
        'user_id' => $this->user->id,
        'title' => 'Lang genug fuer die Veroeffentlichung',
        'body' => str_repeat('a', 250),
    ]);

    $this->actingAs($this->user)
        ->get(route('account.show', ['reiter' => 'entwuerfe']))
        ->assertOk()
        ->assertSee('es fehlt noch das thema.');
});

it('laesst gaeste nicht in fremde konten', function (): void {
    $this->get(route('account.show'))->assertRedirect(route('login'));
});
