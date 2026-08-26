<?php

declare(strict_types=1);

use App\Actions\ExportUserData;
use App\Actions\SubscribeToTopic;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\TopicDigest;
use App\Services\TopicDigestService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Themen abonnieren und die taegliche Zusammenfassung.
 *
 * Der Unterschied zum Folgen von Personen ist der Grund, warum es diese
 * Mail geben darf: ein Thema gehoert niemandem, und jeder Beitrag darin
 * loest dieselbe Zusammenfassung aus. Die Tests, die das absichern, sind
 * hier die wichtigeren - dass ein Haekchen speichert, faellt beim ersten
 * Klick auf.
 */
beforeEach(function (): void {
    $this->konto = User::factory()->create(['email_verified_at' => now()]);
    $this->klima = Topic::firstWhere('name', 'Klima') ?? Topic::factory()->create(['name' => 'Klima']);
    $this->bildung = Topic::firstWhere('name', 'Bildung') ?? Topic::factory()->create(['name' => 'Bildung']);
});

it('speichert die auswahl und zeigt sie wieder an', function (): void {
    $this->actingAs($this->konto)
        ->post(route('subscriptions.update'), ['themen' => [$this->klima->id]])
        ->assertRedirect(route('settings.show'))
        ->assertSessionHas('status');

    expect(app(SubscribeToTopic::class)->subscribedTopicIds($this->konto))
        ->toBe([$this->klima->id]);

    $this->actingAs($this->konto)
        ->get(route('settings.show'))
        ->assertOk()
        ->assertSee('name="themen[]"', false);
});

it('laesst den einwilligungszeitpunkt stehen, wenn nichts sich aendert', function (): void {
    /*
     * Der created_at eines Abos ist der Nachweis nach Art. 7 Abs. 1 DSGVO.
     * Ein Speichern, das alles loescht und neu schreibt, waere zwei Zeilen
     * kuerzer und machte den Nachweis wertlos: er sagte dann nur noch,
     * wann jemand zuletzt das Formular abgeschickt hat.
     */
    $abos = app(SubscribeToTopic::class);

    $this->travelTo(now()->subDays(10));
    $abos->subscribe($this->konto, $this->klima);
    $this->travelBack();

    $vorher = DB::table('topic_subscriptions')
        ->where('user_id', $this->konto->id)->value('created_at');

    // Dasselbe Thema noch einmal, dazu ein zweites.
    $abos->sync($this->konto, [$this->klima->id, $this->bildung->id]);

    $nachher = DB::table('topic_subscriptions')
        ->where('user_id', $this->konto->id)
        ->where('topic_id', $this->klima->id)
        ->value('created_at');

    expect($nachher)->toBe($vorher);
});

it('nimmt nur neue beitraege aus abonnierten themen', function (): void {
    Notification::fake();

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    // Nach dem Abo, nicht in derselben Sekunde: der Zeitraum beginnt beim
    // Haekchen, und was gleichzeitig entsteht, faellt heraus.
    $this->travelTo(now()->addMinutes(5));

    $gewollt = Post::factory()->create(['topic_id' => $this->klima->id, 'title' => 'Im abonnierten Thema']);
    Post::factory()->create(['topic_id' => $this->bildung->id, 'title' => 'Im fremden Thema']);

    app(TopicDigestService::class)->send();

    Notification::assertSentTo($this->konto, TopicDigest::class, function (TopicDigest $mail) use ($gewollt): bool {
        $inhalt = $mail->toMail($this->konto)->render()->toHtml();

        return str_contains($inhalt, $gewollt->title)
            && ! str_contains($inhalt, 'Im fremden Thema');
    });
});

it('schickt keine mail, wenn nichts dazugekommen ist', function (): void {
    Notification::fake();

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    app(TopicDigestService::class)->send();

    Notification::assertNothingSent();

    // Und der Zeitstempel bleibt leer: wuerde er trotzdem gesetzt, fielen
    // Beitraege aus dem Zeitraum bis jetzt aus der naechsten Mail.
    expect($this->konto->fresh()->digest_sent_at)->toBeNull();
});

it('holt keine beitraege nach, die es vor dem abo schon gab', function (): void {
    Notification::fake();

    $alt = Post::factory()->create([
        'topic_id' => $this->klima->id,
        'title' => 'Stand hier schon vor dem Abo',
        'published_at' => now()->subDays(5),
    ]);

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $neu = Post::factory()->create([
        'topic_id' => $this->klima->id,
        'title' => 'Kam danach dazu',
        'published_at' => now()->addMinute(),
    ]);

    app(TopicDigestService::class)->send();

    Notification::assertSentTo($this->konto, TopicDigest::class, function (TopicDigest $mail) use ($alt, $neu): bool {
        $inhalt = $mail->toMail($this->konto)->render()->toHtml();

        return str_contains($inhalt, $neu->title) && ! str_contains($inhalt, $alt->title);
    });
});

it('laesst zurueckgezogene und entfernte beitraege aus der mail', function (): void {
    Notification::fake();

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    Post::factory()->create([
        'topic_id' => $this->klima->id,
        'title' => 'Wieder eingesammelt',
        'withdrawn_at' => now(),
    ]);
    Post::factory()->create([
        'topic_id' => $this->klima->id,
        'title' => 'Von der Moderation genommen',
        'removed_at' => now(),
    ]);

    app(TopicDigestService::class)->send();

    Notification::assertNothingSent();
});

it('schweigt fuer gesperrte konten und unbestaetigte adressen', function (): void {
    Notification::fake();

    $gesperrt = User::factory()->create([
        'email_verified_at' => now(),
        'suspended_at' => now(),
        'suspended_until' => now()->addWeek(),
    ]);
    $unbestaetigt = User::factory()->create(['email_verified_at' => null]);

    foreach ([$gesperrt, $unbestaetigt] as $konto) {
        app(SubscribeToTopic::class)->subscribe($konto, $this->klima);
    }

    $this->travelTo(now()->addMinutes(5));

    Post::factory()->create(['topic_id' => $this->klima->id]);

    app(TopicDigestService::class)->send();

    Notification::assertNotSentTo($gesperrt, TopicDigest::class);
    Notification::assertNotSentTo($unbestaetigt, TopicDigest::class);
});

it('schweigt vollstaendig, wenn der schalter aus ist', function (): void {
    Notification::fake();
    config(['klatxt.notifications.new_in_subscribed_topic' => false]);

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $this->travelTo(now()->addMinutes(5));

    Post::factory()->create(['topic_id' => $this->klima->id]);

    expect(app(TopicDigestService::class)->send())->toBe(0);

    Notification::assertNothingSent();

    // Das Abo bleibt bestehen - abgeschaltet ist der Versand, nicht die
    // Auswahl.
    expect(app(SubscribeToTopic::class)->subscribedTopicIds($this->konto))->toHaveCount(1);
});

it('nennt, was die grenze abschneidet', function (): void {
    Notification::fake();
    config(['klatxt.digest.max_posts_per_topic' => 2]);

    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $this->travelTo(now()->addMinutes(5));

    Post::factory()->count(5)->create(['topic_id' => $this->klima->id]);

    app(TopicDigestService::class)->send();

    Notification::assertSentTo($this->konto, TopicDigest::class, function (TopicDigest $mail): bool {
        // Eine stille Kappung liest sich wie Vollstaendigkeit.
        return str_contains($mail->toMail($this->konto)->render()->toHtml(), 'und 3 weitere');
    });
});

it('beendet ueber den link aus der mail alle abos, ohne anmeldung', function (): void {
    $abos = app(SubscribeToTopic::class);
    $abos->subscribe($this->konto, $this->klima);
    $abos->subscribe($this->konto, $this->bildung);

    $link = URL::signedRoute('subscriptions.unsubscribe', ['user' => $this->konto->pseudonym]);

    $this->get($link)->assertRedirect(route('settings.show'));

    expect($abos->subscribedTopicIds($this->konto))->toBeEmpty();

    // Das Konto bleibt, nur die Mails hoeren auf.
    expect($this->konto->fresh())->not->toBeNull();
});

it('weist einen abmeldelink ohne gueltige signatur ab', function (): void {
    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $this->get(route('subscriptions.unsubscribe', ['user' => $this->konto->pseudonym]))
        ->assertForbidden();

    expect(app(SubscribeToTopic::class)->subscribedTopicIds($this->konto))->toHaveCount(1);
});

it('nimmt die abos mit der kontoloeschung mit', function (): void {
    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $this->konto->delete();

    expect(DB::table('topic_subscriptions')->count())->toBe(0);
});

it('nennt die abonnierten themen im datenexport', function (): void {
    // Art. 15 DSGVO: die Auskunft muss sagen, seit wann dieses Konto eine
    // Mail bekommt - der Zeitstempel ist zugleich der
    // Einwilligungsnachweis nach Art. 7 Abs. 1.
    app(SubscribeToTopic::class)->subscribe($this->konto, $this->klima);

    $export = app(ExportUserData::class)($this->konto);

    expect($export)->toHaveKey('abonnierte_themen')
        ->and($export['abonnierte_themen'])->toHaveCount(1)
        ->and($export['abonnierte_themen'][0]['thema'])->toBe('Klima')
        ->and($export['abonnierte_themen'][0])->toHaveKey('abonniert_am');
});

it('bricht an der versandgrenze ab und bedient die wartenden zuerst', function (): void {
    /*
     * mittwald laesst 400 Mails in 24 Stunden je Postfach zu, und aus
     * demselben Kontingent gehen Passwort- und Bestaetigungsmails. Der
     * Digest darf es nicht leerraeumen - und wenn er an die Grenze
     * kommt, darf es nicht immer dieselben treffen.
     */
    Notification::fake();
    $log = Log::spy();
    config(['klatxt.digest.max_mails_per_run' => 1]);

    $wartend = User::factory()->create([
        'email_verified_at' => now(),
        'digest_sent_at' => now()->subDays(3),
    ]);
    $frisch = User::factory()->create([
        'email_verified_at' => now(),
        'digest_sent_at' => now()->subMinutes(5),
    ]);

    foreach ([$frisch, $wartend] as $konto) {
        app(SubscribeToTopic::class)->subscribe($konto, $this->klima);
    }

    $this->travelTo(now()->addMinutes(10));
    Post::factory()->create(['topic_id' => $this->klima->id]);

    expect(app(TopicDigestService::class)->send())->toBe(1);

    // Das Konto, das am laengsten gewartet hat, bekommt die eine Mail.
    Notification::assertSentTo($wartend, TopicDigest::class);
    Notification::assertNotSentTo($frisch, TopicDigest::class);

    // Und der Abbruch steht im Log, statt still zu passieren.
    $log->shouldHaveReceived('warning')
        ->withArgs(fn (string $text): bool => str_contains($text, 'Versandgrenze'));
});
