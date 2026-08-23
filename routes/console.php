<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Geplante Auftraege.
 *
 * Der mittwald-Cronjob ruft minuetlich bin/scheduler.sh auf, das
 * `schedule:run` startet. Bis zum 10. August 2026 stand hier nichts: der
 * Scheduler lief seit dem 31. Juli jede Minute erfolgreich und tat nichts.
 * Wer hier etwas ergaenzt, braucht am Cronjob nichts zu aendern.
 */

/*
 * Die zugesagte Loeschfrist fuer IP-Hashes. Nachts, weil die Frist auf Tage
 * lautet und nicht auf Stunden; withoutOverlapping, weil ein zweiter Lauf
 * ueber dieselben Zeilen nichts gewinnt.
 *
 * onFailure statt stillem Scheitern: eine Frist, die einmal nicht ausgefuehrt
 * wurde, muss auffallen. Sonst steht in der Datenschutzerklaerung wieder eine
 * Zusage, die niemand einloest.
 */
Schedule::command('klatxt:ip-hashes-leeren')
    ->dailyAt('03:20')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Geplantes Leeren der IP-Hashes ist fehlgeschlagen.');
    });

/*
 * Der Fehlerbericht.
 *
 * Nicht sofort beim Fehler, sondern als Zusammenfassung: eine Mail direkt aus
 * dem Log-Handler haengt am Ablauf der Anfrage, kann im Fehlerfall selbst
 * fehlschlagen und kommt bei einer Schleife hundertfach. Ein Bericht fasst
 * zusammen, was passiert ist, und kommt einmal.
 *
 * Eine Viertelstunde ist die Abwaegung zwischen "faellt am selben Tag auf" und
 * "wird zum Rauschen". Ist nichts passiert, kommt nichts - eine Mail, die
 * auch dann kommt, wenn alles in Ordnung ist, wird nach zwei Wochen
 * weggefiltert und mit ihr die eine, auf die es ankommt.
 *
 * Kein onSuccess und kein Protokolleintrag im Normalfall: der Auftrag laeuft
 * 96-mal am Tag und soll das Log nicht selbst fuellen, das er beobachtet.
 */
Schedule::command('klatxt:fehlerbericht')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Der geplante Fehlerbericht ist fehlgeschlagen.');
    });

/*
 * Die Erreichbarkeitssonde.
 *
 * Alle fuenf Minuten und damit dreimal so oft wie der Fehlerbericht: ein
 * Ausfall soll nicht erst beim naechsten Bericht auffallen, sondern schon
 * darin stehen, wenn er hinausgeht.
 *
 * Kein eigener Alarmweg. Der Befehl schreibt bei einem Fehlschlag einen
 * Log::error, und genau den traegt der Fehlerbericht hinaus. Ein zweiter Weg
 * waere ein zweiter, der ausfallen kann.
 */
Schedule::command('klatxt:erreichbarkeit')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Die geplante Erreichbarkeitspruefung ist fehlgeschlagen.');
    });

/*
 * Der Crawler-Audit aus F9, quartalsweise.
 *
 * Ein Termin im Kalender waere die halbe Sache: er sagt, wann jemand
 * nachsehen soll, aber nicht worin - und ein Termin, den man verschieben
 * kann, wird verschoben. Der Bericht kommt stattdessen von selbst.
 *
 * Am ersten Tag des Quartals, morgens. Der Zeitraum von 92 Tagen deckt das
 * abgelaufene Quartal ab und passt zur Aufbewahrung des Bot-Logs (90 Tage,
 * config/logging.php) - laenger zu fragen, als das Log reicht, ergaebe eine
 * Luecke, die wie ein Rueckgang aussaehe.
 */
Schedule::command('klatxt:crawler-bericht --tage=92 --mail')
    ->quarterly()
    ->at('07:00')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Der geplante Crawler-Bericht ist fehlgeschlagen.');
    });

/*
 * Die taegliche Zusammenfassung der abonnierten Themen.
 *
 * Morgens um sieben und nicht stuendlich: die Mail ist eine Zusammenfassung
 * und keine Benachrichtigung. Wer sie oefter schickt, baut die Sofortmail
 * nach, die aus gutem Grund nicht gebaut wurde.
 *
 * withoutOverlapping, weil der Versand mit der Zahl der Konten waechst und
 * ein zweiter Lauf im ersten dieselben Beitraege noch einmal fassen wuerde -
 * digest_sent_at steht erst, wenn eine Mail draussen ist.
 */
Schedule::command('klatxt:themen-digest')
    ->dailyAt('07:00')
    /*
     * Ausdruecklich deutsche Zeit: die Anwendung laeuft auf UTC (siehe
     * config/app.php), und ohne diese Zeile ginge die Mail im Sommer um
     * neun und im Winter um acht hinaus. Bei einer Zusammenfassung, die
     * jemand zum Kaffee liest, ist das der Unterschied zwischen "morgens"
     * und "irgendwann".
     *
     * Die Zeitumstellung ist unkritisch: laeuft der Befehl an einem Tag
     * zweimal, findet der zweite Lauf nichts mehr - digest_sent_at steht
     * dann bereits.
     */
    ->timezone('Europe/Berlin')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Die geplante Themen-Zusammenfassung ist fehlgeschlagen.');
    });
