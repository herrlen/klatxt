<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * JSON-LD fuer alles, was nicht am Beitragstext haengt.
 *
 * Die Aufteilung ist Absicht und folgt Googles Empfehlung fuer Foren-Markup:
 *
 * - Thread und Kommentare werden als **Microdata direkt im Markup**
 *   ausgezeichnet (siehe posts/show.blade.php). Ein Beitrag darf 5.000 Zeichen
 *   haben, ein Kommentar 2.000. Als JSON-LD dupliziert waeren das bei einem
 *   normalen Thread schnell 40 KB zusaetzlich - das allein reisst das
 *   60-KB-Budget fuer das HTML-Dokument.
 *
 * - Alles, was keinen Volltext dupliziert - Organisation, Website,
 *   Navigationspfad, Profil, Themenliste - steht hier als JSON-LD.
 *
 * Was hier bewusst NICHT vorkommt:
 *
 * - `Review` und `AggregateRating`. Ein Widerspruchsbalken bei 62/38 ist keine
 *   Bewertung einer Sache, sondern eine Auszaehlung von Zustimmung und
 *   Widerspruch zu einer Meinung. Es gibt kein bewertetes Objekt und keine
 *   Skala. Die Auszeichnung waere inhaltlich falsch, riskierte eine manuelle
 *   Massnahme wegen Spam-Markup - und wuerde, wenn sie ausgespielt wuerde,
 *   Sterne unter eine Meinungsaeusserung setzen. Was der Balken maschinenlesbar
 *   machen soll, leisten die InteractionCounter.
 *
 * - `Article` / `BlogPosting` zusaetzlich zum Forum-Typ.
 *   DiscussionForumPosting ist bereits ein Untertyp von Article; die doppelte
 *   Auszeichnung bringt nichts und gilt als ungueltiger Anwendungsfall.
 *
 * - `agentInteractionStatistic` am Autor. Google empfiehlt dort einen
 *   Beitragszaehler pro Person; klatxt zeigt bewusst keine Leistungszahlen pro
 *   Konto. Da strukturierte Daten dem sichtbaren Inhalt entsprechen muessen,
 *   wird das Feld weggelassen statt erfunden.
 */
final class Schema
{
    /**
     * Die Marke als Entitaet.
     *
     * "klatxt" ist ein kleingeschriebenes Kunstwort, das phonetisch nah an
     * einem gebraeuchlichen deutschen Wort liegt. Ohne konsistente
     * Entitaetssignale ordnen Suchsysteme Aussagen der falschen Sache zu -
     * bei diesem Namen ein realer Risikofaktor, kein Schoenheitsfehler.
     * Deshalb steht dieser Block auf jeder Seite, nicht nur auf der Startseite.
     *
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        return array_filter([
            '@type' => 'Organization',
            '@id' => url('/').'#organization',
            'name' => (string) config('seo.organization.name', 'klatxt'),
            'url' => url('/'),
            'description' => (string) config('seo.organization.description'),
            'sameAs' => array_values((array) config('seo.organization.same_as', [])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => url('/').'#website',
            'url' => url('/'),
            'name' => (string) config('seo.organization.name', 'klatxt'),
            'inLanguage' => 'de-DE',
            'publisher' => ['@id' => url('/').'#organization'],
        ];
    }

    /**
     * Navigationspfad.
     *
     * @param  list<array{name: string, url: string}>  $stationen
     * @return array<string, mixed>
     */
    public static function breadcrumb(array $stationen): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                static fn (int $position, array $station): array => [
                    '@type' => 'ListItem',
                    'position' => $position + 1,
                    'name' => $station['name'],
                    'item' => $station['url'],
                ],
                array_keys($stationen),
                $stationen,
            ),
        ];
    }

    /**
     * Eine Betreiberseite: Impressum, Datenschutz, Nutzungsbedingungen,
     * Kontakt.
     *
     * WebPage und ausdruecklich nicht DiscussionForumPosting. Die
     * Unterscheidung ist keine Feinheit: Google nennt einen vom
     * Websitebetreiber verfassten Text als ungueltigen Anwendungsfall fuer
     * Forum-Markup (F5.1). Was hier steht, hat niemand gepostet.
     *
     * @return array<string, mixed>
     */
    public static function webPage(string $titel, string $beschreibung): array
    {
        return [
            '@type' => 'WebPage',
            'name' => $titel,
            'description' => $beschreibung,
            'url' => Seo::canonical(),
            'inLanguage' => 'de-DE',
            'isPartOf' => ['@id' => url('/').'#website'],
            'publisher' => ['@id' => url('/').'#organization'],
        ];
    }

    /**
     * Themenseite als Sammlung.
     *
     * @param  Collection<int, Post>|iterable<Post>  $posts
     * @return array<string, mixed>
     */
    public static function collectionPage(Topic $topic, iterable $posts): array
    {
        $eintraege = [];
        $position = 0;

        foreach ($posts as $post) {
            $eintraege[] = [
                '@type' => 'ListItem',
                'position' => ++$position,
                'url' => $post->canonicalUrl(),
                'name' => $post->title,
            ];
        }

        return [
            '@type' => 'CollectionPage',
            '@id' => route('topics.show', $topic).'#page',
            'url' => route('topics.show', $topic),
            'name' => $topic->name.' — klatxt',
            'inLanguage' => 'de-DE',
            'isPartOf' => ['@id' => url('/').'#website'],
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $position,
                'itemListElement' => $eintraege,
            ],
        ];
    }

    /**
     * Profilseite.
     *
     * Enthaelt Name, Adresse und Beitrittszeitpunkt - mehr gibt es hier nicht
     * zu sagen. Kein Bild (es gibt keins), keine Kennzahl pro Person (es gibt
     * keine), keine Beschreibung (niemand hinterlegt eine).
     *
     * @return array<string, mixed>
     */
    public static function profilePage(User $user): array
    {
        return [
            '@type' => 'ProfilePage',
            '@id' => route('profiles.show', $user).'#page',
            'url' => route('profiles.show', $user),
            'inLanguage' => 'de-DE',
            'isPartOf' => ['@id' => url('/').'#website'],
            'mainEntity' => array_filter([
                '@type' => 'Person',
                '@id' => route('profiles.show', $user).'#person',
                'name' => $user->pseudonym,
                'url' => route('profiles.show', $user),
                'dateCreated' => $user->created_at?->toAtomString(),
            ]),
        ];
    }

    /**
     * Bindet die Knoten zu einem Graphen und gibt ihn als JSON aus.
     *
     * JSON_UNESCAPED_SLASHES und JSON_UNESCAPED_UNICODE, weil escapte
     * Schraegstriche und ä-Folgen das Dokument aufblaehen, ohne dass ein
     * Parser davon etwas haette.
     *
     * JSON_HEX_TAG und JSON_HEX_AMP dagegen sind Pflicht: der Graph enthaelt
     * Nutzertext (Beitragstitel) und steht roh in einem Skriptblock. Ohne
     * sie beendet ein Titel mit "</script>" den Block, und alles dahinter
     * ist Markup - die CSP stoppt dann zwar Skripte, aber kein
     * <meta http-equiv="refresh"> und kein nachgebautes Formular. Mit den
     * Flags stehen < > & als <, >, & im Dokument; jeder
     * JSON-Parser liest denselben Wert.
     *
     * @param  list<array<string, mixed>>  $knoten
     */
    public static function graph(array $knoten): string
    {
        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter($knoten)),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
