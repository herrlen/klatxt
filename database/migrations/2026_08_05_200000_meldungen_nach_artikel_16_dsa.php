<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meldungen rechtswidriger Inhalte nach Art. 16 DSA.
 *
 * Das Verfahren gilt fuer jeden Hostingdiensteanbieter, auch fuer eine
 * Plattform mit einer einzigen betreibenden Person. Die aufwendigeren
 * Pflichten aus Kapitel III Abschnitt 3 - internes Beschwerdemanagement,
 * aussergerichtliche Streitbeilegung, Transparenzberichte - sind nach
 * Art. 19 DSA fuer Kleinunternehmen ausgenommen. Melden und begruendet
 * entscheiden muss die Plattform trotzdem.
 *
 * Eine Meldung ist ohne Konto moeglich: wer einen rechtswidrigen Inhalt
 * findet, soll ihn melden koennen, ohne sich vorher zu registrieren.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();

            /*
             * Die Vorgangsnummer steht in der Eingangsbestaetigung und in
             * jeder weiteren Mitteilung. Bewusst nicht die id: die verraet,
             * wie viele Meldungen es insgesamt gibt, und sie steht in einer
             * Mail, die auch bei fremden Leuten landen kann.
             */
            $table->string('reference', 20)->unique();

            // Der gemeldete Inhalt: Beitrag oder Kommentar.
            $table->morphs('reportable');

            /*
             * Zweck: Rueckfragen zur Meldung und Zustellung der begruendeten
             * Entscheidung nach Art. 17 DSA.
             * Nullable, weil eine Meldung ohne Konto moeglich ist.
             * Loeschfrist: wird bei Kontoloeschung auf null gesetzt, die
             * Meldung selbst bleibt als Nachweis bestehen.
             */
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();

            /*
             * Zweck: Zustellung der Eingangsbestaetigung und der begruendeten
             * Entscheidung an Meldende ohne Konto. Freiwillige Angabe.
             * Verschluesselt abgelegt (Cast 'encrypted'), nie im Klartext in
             * der Datenbank - eine Meldung nennt regelmaessig, wer sich
             * ueber wen beschwert.
             * Loeschfrist: 6 Monate nach der Entscheidung; danach bleibt der
             * Vorgang ohne Adresse bestehen.
             * TODO(entscheidung): Frist gehoert ins Loeschkonzept in Sprint 5
             * und muss dort mit der Datenschutzerklaerung zusammenpassen.
             */
            $table->text('reporter_email')->nullable();

            /*
             * Die Kategorien aus Art. 16 Abs. 2: ausreichend praezise, damit
             * die Meldung bearbeitbar ist, aber kein Formular, das Leute
             * abschreckt. 'other' bleibt, weil eine Liste nie vollstaendig
             * ist und eine erzwungene Falschzuordnung schlechter ist als ein
             * Freitext.
             */
            $table->enum('category', [
                'illegal_content',
                'hate_speech',
                'harassment',
                'copyright',
                'personal_data',
                'other',
            ]);

            /*
             * Zweck: die Begruendung der Meldung, Pflichtangabe nach
             * Art. 16 Abs. 2 lit. a. Kann personenbezogene Angaben
             * enthalten, weil Meldende beschreiben, was ihnen widerfahren
             * ist.
             * Loeschfrist: mit dem Vorgang, siehe oben.
             */
            $table->text('reason');

            $table->enum('status', ['open', 'in_review', 'upheld', 'rejected'])
                ->default('open');

            /*
             * Zweck: die begruendete Entscheidung nach Art. 17 DSA. Geht im
             * Wortlaut an meldende und betroffene Person.
             * Loeschfrist: mit dem Vorgang.
             */
            $table->text('decision_reason')->nullable();

            $table->timestamp('decided_at')->nullable();

            /*
             * Zweck: wer entschieden hat - ohne das ist das Protokoll
             * wertlos.
             * Loeschfrist: bei Kontoloeschung auf null; die Entscheidung
             * bleibt, das Protokoll haelt die Person weiterhin fest.
             */
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Die Warteschlange: offene Meldungen, aelteste zuerst.
            $table->index(['status', 'created_at']);

            // Mehrfachmeldungen desselben Inhalts zusammen anzeigen.
            $table->index(['reportable_type', 'reportable_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
