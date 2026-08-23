<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Themen abonnieren, einmal taeglich eine Zusammenfassung.
 *
 * Der Unterschied zum Folgen von Personen (A3) ist der Grund, warum es das
 * hier geben darf: ein Thema gehoert niemandem. Jeder Beitrag darin loest
 * dieselbe Mail aus, unabhaengig von Autor, Reichweite und Stimmenlage -
 * es gibt nichts zu gewichten, also auch nichts falsch zu gewichten. Eine
 * Mail auf Beitraege gefolgter Personen waere das Gegenteil und bleibt
 * ausgeschlossen, solange A3 steht.
 *
 * Bewusst kein Zaehler je Thema: eine sichtbare Abonnentenzahl waere ein
 * Punktestand, und der naechste Schritt waere, danach zu sortieren.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_subscriptions', function (Blueprint $table) {
            $table->id();

            /*
             * Zweck: wer welches Thema abonniert hat. Personenbezogen -
             * die Zeile sagt, wofuer sich ein Konto interessiert, und in
             * Summe ergibt das ein Profil.
             *
             * Zugleich der Einwilligungsnachweis nach Art. 7 Abs. 1 DSGVO:
             * created_at ist der Zeitpunkt, zu dem das Haekchen gesetzt
             * wurde. Deshalb steht hier eine eigene Zeile je Thema und
             * kein Feld mit einer Liste - eine Liste haette einen
             * Zeitstempel fuer alles.
             *
             * Loeschfrist: mit der Loeschung des Kontos oder des Themas,
             * sofort und vollstaendig (cascadeOnDelete). Ein Abo ohne
             * Konto hat keinen Zweck, und ein Abo auf ein Thema, das es
             * nicht mehr gibt, erst recht nicht.
             */
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();

            $table->timestamps();

            // Ein Abo je Konto und Thema. Der Index verhindert das doppelte
            // Abonnieren in der Datenbank und beantwortet "abonniert?" ohne
            // Suchlauf.
            $table->unique(['user_id', 'topic_id']);

            // Fuer die Gegenrichtung: wer bekommt die Zusammenfassung zu
            // diesem Thema.
            $table->index('topic_id');
        });

        Schema::table('users', function (Blueprint $table) {
            /*
             * Zweck: ab wann die naechste Zusammenfassung zaehlt. Ohne den
             * Wert muesste der Versand "die letzten 24 Stunden" annehmen -
             * und bei einem ausgefallenen Lauf faellt genau ein Tag
             * lautlos aus.
             *
             * Personenbezogen, weil es sagt, wann dieses Konto zuletzt
             * eine Mail bekommen hat. Loeschfrist: mit dem Konto.
             */
            $table->timestamp('digest_sent_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('digest_sent_at');
        });

        Schema::dropIfExists('topic_subscriptions');
    }
};
