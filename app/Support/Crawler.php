<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Erkennt Crawler - und prueft, ob sie sind, was sie behaupten.
 *
 * Ein User-Agent ist eine frei waehlbare Zeichenkette. "Googlebot" steht in
 * einem Header, weil jemand ihn hineingeschrieben hat, nicht weil Google
 * anfragt. Solange daran nur haengt, ob ein Aufruf gezaehlt wird, ist das
 * egal. Sobald daran ein Zugestaendnis haengt - hoehere Rate-Limits, Zugriff
 * auf etwas, das andere nicht sehen -, ist es eine offene Tuer.
 *
 * Geprueft wird deshalb so, wie Google und Microsoft es selbst vorschreiben:
 * rueckwaerts aufloesen, den Hostnamen gegen die erlaubten Endungen halten,
 * und ihn dann wieder vorwaerts aufloesen. Erst wenn dabei dieselbe Adresse
 * herauskommt, ist es der Crawler. Nur rueckwaerts genuegt nicht - ein
 * PTR-Eintrag steht unter der Kontrolle dessen, dem die Adresse gehoert.
 *
 * Bewusst kein Herunterladen veroeffentlichter IP-Listen: das waere ein
 * wiederkehrender ausgehender Aufruf an mehrere Dritte, der einen Eintrag in
 * docs/drittdienste.md braeuchte, plus ein Zwischenspeicher, der veralten
 * kann. DNS beantwortet dieselbe Frage, ohne dass jemand eine Liste pflegt.
 */
final class Crawler
{
    /** Wie lange ein Pruefergebnis je Adresse gilt. */
    private const CACHE_TAGE = 7;

    /**
     * Der Name, den der User-Agent behauptet - oder null.
     *
     * Sagt noch nichts darueber, ob es stimmt. Dafuer ist verify() da.
     */
    public static function claimed(string $userAgent): ?string
    {
        if ($userAgent === '') {
            return null;
        }

        foreach ((array) config('seo.crawlers') as $name => $angaben) {
            foreach ((array) ($angaben['agents'] ?? []) as $fragment) {
                if (stripos($userAgent, (string) $fragment) !== false) {
                    return (string) $name;
                }
            }
        }

        return null;
    }

    /**
     * Ist die Adresse wirklich der Crawler, der sie zu sein behauptet?
     *
     * Zwischengespeichert je Adresse und Name: eine DNS-Abfrage im
     * Anfrageweg waere zweimal Netzwerk, und ein Crawler kommt mit
     * derselben Adresse tausendfach.
     */
    public static function verify(string $ip, string $name): bool
    {
        if ($ip === '') {
            return false;
        }

        $endungen = (array) (config("seo.crawlers.{$name}.hosts") ?? []);

        if ($endungen === []) {
            return false;
        }

        return Cache::remember(
            'crawler:'.$name.':'.$ip,
            now()->addDays(self::CACHE_TAGE),
            fn (): bool => self::pruefen($ip, $endungen),
        );
    }

    /**
     * @param  list<mixed>  $endungen
     */
    private static function pruefen(string $ip, array $endungen): bool
    {
        $host = gethostbyaddr($ip);

        // gethostbyaddr gibt die Eingabe zurueck, wenn nichts aufloest.
        if ($host === false || $host === $ip) {
            return false;
        }

        $host = rtrim(strtolower($host), '.');
        $passt = false;

        foreach ($endungen as $endung) {
            $endung = strtolower((string) $endung);

            if ($host === $endung || str_ends_with($host, '.'.$endung)) {
                $passt = true;

                break;
            }
        }

        if (! $passt) {
            return false;
        }

        // Der Rueckweg. Ohne ihn genuegt ein selbst gesetzter PTR-Eintrag,
        // um sich als Googlebot auszugeben.
        return in_array($ip, self::vorwaerts($host), true);
    }

    /**
     * @return list<string>
     */
    private static function vorwaerts(string $host): array
    {
        $adressen = array_merge(
            gethostbynamel($host) ?: [],
            array_map(
                fn (array $eintrag): string => (string) ($eintrag['ipv6'] ?? ''),
                dns_get_record($host, DNS_AAAA) ?: [],
            ),
        );

        return array_values(array_filter($adressen));
    }
}
