<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\PostService;
use Database\Seeders\TopicSeeder;

/**
 * Die Selbstauskunft, wie ein Beitrag entstanden ist.
 *
 * Eine Angabe der schreibenden Person, kein Befund der Plattform. Der
 * Unterschied ist der ganze Punkt: der KI-Faktencheck wurde am 9. August
 * 2026 aus dem Projekt genommen, weil er Inhalte maschinell bewertet
 * haette. Hier bewertet niemand etwas - jemand sagt selbst etwas ueber den
 * eigenen Text, und klatxt gibt es unveraendert weiter.
 *
 * Der Grund fuer das Feld ist Art. 50 Abs. 4 KI-VO. Die Pflicht trifft die
 * schreibende Person; klatxt stellt nur das Feld bereit.
 */
beforeEach(function (): void {
    $this->seed(TopicSeeder::class);

    $this->autor = User::factory()->create(['pseudonym' => 'seitenblick']);
    $this->politik = Topic::firstWhere('name', 'Politik');
});

/**
 * @param  array<string, mixed>  $ueberschreiben
 * @return array<string, mixed>
 */
function entstehungsformular(array $ueberschreiben = []): array
{
    return array_merge([
        'absicht' => 'veroeffentlichen',
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        'topic_id' => Topic::firstWhere('name', 'Politik')->id,
    ], $ueberschreiben);
}

/*
 * Web
 */

it('bietet die angabe im schreibformular an, ohne eine vorzubelegen', function (): void {
    $html = $this->actingAs($this->autor)->get(route('posts.create'))->assertOk()->getContent();

    expect($html)->toContain('name="digital_source_type"')
        ->toContain(__('klatxt.post.source.option.ai_generated'))
        ->toContain(__('klatxt.post.source.none'));

    // Keine der drei Angaben ist vorausgewaehlt. Ein vorbelegtes
    // "selbst geschrieben" waere eine Behauptung, die niemand aufgestellt
    // hat - dieselbe Sorte erfundene Angabe wie ein aufgefuellter Zaehler.
    expect($html)->not->toContain('selected');
});

it('nimmt die angabe entgegen und zeigt sie am beitrag', function (): void {
    $this->actingAs($this->autor)
        ->post(route('posts.store'), entstehungsformular(['digital_source_type' => 'ai_generated']))
        ->assertRedirect();

    $post = Post::sole();

    expect($post->digital_source_type)->toBe('ai_generated');

    $this->get($post->canonicalUrl())
        ->assertOk()
        ->assertSee(__('klatxt.post.source.notice.ai_generated'));
});

it('schreibt ohne angabe nichts an den beitrag', function (): void {
    $this->actingAs($this->autor)
        ->post(route('posts.store'), entstehungsformular())
        ->assertRedirect();

    $post = Post::sole();

    // Null heisst "nicht gesagt" und nicht "selbst geschrieben".
    expect($post->digital_source_type)->toBeNull();

    $html = $this->get($post->canonicalUrl())->assertOk()->getContent();

    foreach (['human', 'ai_assisted', 'ai_generated'] as $wert) {
        expect($html)->not->toContain(__('klatxt.post.source.notice.'.$wert));
    }
});

it('weist einen wert ab, der nicht in der liste steht', function (): void {
    $this->actingAs($this->autor)
        ->post(route('posts.store'), entstehungsformular(['digital_source_type' => 'handgeschnitzt']))
        ->assertSessionHasErrors('digital_source_type');

    expect(Post::count())->toBe(0);
});

it('zaehlt die richtigstellung der angabe als bearbeitung', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        $this->politik,
    );

    expect($post->edited_at)->toBeNull();

    $this->actingAs($this->autor)->put(route('posts.update', $post), entstehungsformular([
        'title' => $post->title,
        'body' => $post->body,
        'digital_source_type' => 'ai_assisted',
    ]))->assertRedirect();

    // Kein Wort hat sich geaendert, die Auskunft schon. Wer sie
    // richtigstellt, bearbeitet den Beitrag.
    expect($post->fresh()->edited_at)->not->toBeNull();
});

/*
 * API
 */

it('nennt die angabe im vertrag, auch wenn nichts gesagt wurde', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        $this->politik,
    );

    $daten = $this->getJson('/api/v1/posts/'.$post->slug)->assertOk()->json('data');

    // Das Feld steht ausdruecklich mit null da und fehlt nicht: ein Client
    // soll "nicht gesagt" lesen koennen, ohne es zu erraten.
    expect($daten)->toHaveKey('digital_source_type')
        ->and($daten['digital_source_type'])->toBeNull();
});

it('laesst einen beitrag ueber die api mit angabe anlegen', function (): void {
    $token = $this->postJson('/api/v1/auth/login', [
        'email' => $this->autor->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->json('data.token');

    $antwort = $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        'topic' => $this->politik->slug,
        'digital_source_type' => 'ai_assisted',
    ])->assertStatus(201);

    expect($antwort->json('data.digital_source_type'))->toBe('ai_assisted')
        ->and(Post::sole()->digital_source_type)->toBe('ai_assisted');
});

it('laesst die angabe bei einem patch stehen, der sie nicht nennt', function (): void {
    $post = app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        $this->politik,
        'ai_generated',
    );

    $token = $this->postJson('/api/v1/auth/login', [
        'email' => $this->autor->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->json('data.token');

    // Ohne das Feld: eine Titelkorrektur nimmt die Auskunft nicht still
    // zurueck.
    $this->withToken($token)->patchJson('/api/v1/posts/'.$post->slug, [
        'title' => 'Anwohnerparken zu subventionieren bleibt Umverteilung nach oben',
        'body' => $post->body,
        'topic' => $this->politik->slug,
    ])->assertOk();

    expect($post->fresh()->digital_source_type)->toBe('ai_generated');

    // Mit dem Feld auf null: ausdruecklich zurueckgenommen.
    $this->withToken($token)->patchJson('/api/v1/posts/'.$post->slug, [
        'title' => 'Anwohnerparken zu subventionieren bleibt Umverteilung nach oben',
        'body' => $post->body,
        'topic' => $this->politik->slug,
        'digital_source_type' => null,
    ])->assertOk();

    expect($post->fresh()->digital_source_type)->toBeNull();
});

it('weist ueber die api denselben unbekannten wert ab wie im web', function (): void {
    $token = $this->postJson('/api/v1/auth/login', [
        'email' => $this->autor->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->json('data.token');

    $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        'body' => str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        'topic' => $this->politik->slug,
        'digital_source_type' => 'handgeschnitzt',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

/*
 * Auskunft
 */

it('nennt die eigene angabe im datenexport', function (): void {
    app(PostService::class)->createPublished(
        $this->autor,
        'Anwohnerparken zu subventionieren ist Umverteilung nach oben',
        str_repeat('Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, zahlt weniger als ein Kellerabteil. ', 3),
        $this->politik,
        'human',
    );

    $daten = $this->actingAs($this->autor)->get(route('account.export'))->assertOk()->json();

    expect($daten['beitraege'][0]['entstehung'])->toBe('human');
});
