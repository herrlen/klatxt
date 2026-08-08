<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Folgen und Entfolgen.
 *
 * Bis zum 8. August 2026 war das ausgeschlossen (A3). Die Regel ist
 * geaendert, und zwar eng: folgen und entfolgen, mehr nicht. Keine
 * Benachrichtigung, kein personalisierter Feed, keine sichtbare
 * Followerzahl, keine Sortierung und keine Empfehlung, die darauf
 * zugreift.
 *
 * Der Grund fuer das urspruengliche Verbot ist damit nicht widerlegt,
 * sondern der Grund fuer die Grenzen: eine sichtbare Followerzahl ist ein
 * Punktestand, ein Folgen-Feed ist eine Beliebtheitssortierung. Beides
 * stellt Reichweite ueber Strittigkeit.
 *
 * Deshalb bewusst kein Zaehler auf users und kein denormalisiertes Feld:
 * was nicht gezaehlt wird, kann auch nicht versehentlich angezeigt werden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follows', function (Blueprint $table) {
            $table->id();

            /*
             * Zweck: wer folgt. Beide Spalten zusammen sind ein
             * personenbezogener Datensatz - sie sagen, wer sich fuer wen
             * interessiert, und das ist eine Aussage ueber beide.
             *
             * Loeschfrist: mit der Loeschung eines der beiden Konten. Die
             * Zeile verschwindet dann vollstaendig (cascadeOnDelete) und
             * wird nicht anonymisiert weitergefuehrt: eine Folge-Beziehung
             * ohne die beteiligten Konten hat keinen Zweck mehr.
             */
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('followed_id')->constrained('users')->cascadeOnDelete();

            $table->timestamps();

            // Eine Beziehung je Richtung und Paar. Der Index traegt zwei
            // Aufgaben: er verhindert das doppelte Folgen in der Datenbank
            // und beantwortet "folge ich dieser Person?" ohne Suchlauf.
            $table->unique(['follower_id', 'followed_id']);

            // Fuer die Gegenrichtung - gebraucht wird sie beim Loeschen
            // eines Kontos, nicht in der Oberflaeche.
            $table->index('followed_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follows');
    }
};
