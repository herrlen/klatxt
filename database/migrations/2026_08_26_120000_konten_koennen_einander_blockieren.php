<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blockieren (A3, seit dem 26. August 2026).
 *
 * Apples Guideline 1.2 verlangt fuer Apps mit nutzergenerierten Inhalten
 * eine Moeglichkeit, missbraeuchliche Nutzer zu blockieren. Ohne sie gibt
 * es keine iOS-App.
 *
 * Die Tabelle ist bewusst so schmal wie die von "follows": zwei Konten und
 * ein Zeitpunkt. Kein Grund, keine Notiz, keine Kategorie - was hier
 * gespeichert wuerde, waere eine Aussage ueber eine Person, die diese
 * Person nie zu sehen bekommt und nie richtigstellen kann (A11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocks', function (Blueprint $table) {
            $table->id();

            /*
             * Personenbezug: die Zeile verbindet zwei Konten.
             *
             * Zweck: Beitraege und Antworten des blockierten Kontos werden
             * dem blockierenden nicht mehr angezeigt, und das blockierte
             * Konto kann nicht mehr auf dessen Beitraege antworten.
             *
             * Loeschfrist: mit dem Konto - in beide Richtungen. Faellt
             * eines der beiden weg, ist die Beziehung gegenstandslos
             * (cascadeOnDelete).
             */
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();

            $table->timestamps();

            /*
             * Eine Beziehung je Richtung und Paar. Der Index traegt zwei
             * Aufgaben: er verhindert das doppelte Blockieren in der
             * Datenbank und beantwortet "habe ich dieses Konto blockiert?"
             * ohne Suchlauf.
             *
             * Bewusst gerichtet: A blockiert B heisst nicht, dass B auch A
             * blockiert hat. Die Wirkung ist einseitig, und das ist der
             * Unterschied zwischen Blockieren und einem gegenseitigen
             * Kontaktabbruch.
             */
            $table->unique(['blocker_id', 'blocked_id']);

            /*
             * Fuer die Gegenrichtung. Gebraucht wird sie an genau zwei
             * Stellen: beim Loeschen eines Kontos und bei der Pruefung, ob
             * jemand auf einen Beitrag antworten darf - dort ist die Frage
             * "hat der Beitragsautor mich blockiert?".
             */
            $table->index('blocked_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
    }
};
