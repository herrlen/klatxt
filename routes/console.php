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
