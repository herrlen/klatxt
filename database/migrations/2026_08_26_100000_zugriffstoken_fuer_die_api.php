<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zugriffstoken fuer die API (A9).
 *
 * Sanctum liefert eine eigene Migration mit. Sie wird hier bewusst nicht
 * veroeffentlicht, sondern nachgebaut: die mitgelieferte Fassung traegt das
 * Datum 2019 und liefe damit vor "create_users_table" - und sie hat keinen
 * der Kommentare, die in diesem Repo an jeder Spalte mit Personenbezug
 * stehen muessen.
 *
 * Die Spaltennamen und -typen sind unveraendert, sonst findet Sanctum sie
 * nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();

            /*
             * Personenbezug: das Token gehoert genau einem Konto und ist
             * damit ein Identifikator fuer eine natuerliche Person.
             *
             * Zweck: Anmeldung einer App ohne Sitzungscookie.
             *
             * Loeschfrist: mit dem Konto. Die Zeile faellt beim Loeschen des
             * Kontos, und der Weg dorthin steht in DeleteUserAccount - dort
             * werden die Token vor dem Loeschen ausdruecklich widerrufen,
             * statt sich auf die Fremdschluesselregel zu verlassen.
             *
             * Kein constrained(): tokenable ist polymorph, eine
             * Fremdschluesselbeziehung ist darauf nicht moeglich.
             */
            $table->morphs('tokenable');

            /*
             * Der Name, den der Client vergibt - bei uns die
             * Geraetebezeichnung ("iPhone von ..."), die im Login-Aufruf
             * steht. Sie kann personenbezogen sein, weil Geraetenamen oft
             * den Vornamen enthalten. Zweck: die eigene Token-Liste
             * unterscheidbar machen. Loeschfrist: mit dem Token.
             */
            $table->text('name');

            // Der Hash des Tokens, nie das Token selbst. Sanctum zeigt den
            // Klartext genau einmal - in der Antwort auf den Login.
            $table->string('token', 64)->unique();

            $table->text('abilities')->nullable();

            /*
             * Wann das Token zuletzt benutzt wurde. Zweck: abgelaufene und
             * vergessene Token erkennen. Loeschfrist: mit dem Token.
             *
             * Das ist bewusst das Einzige, was hier ueber Nutzung
             * festgehalten wird - kein Zugriffsprotokoll, keine IP, kein
             * Geraetefingerabdruck (A11).
             */
            $table->timestamp('last_used_at')->nullable();

            $table->timestamp('expires_at')->nullable()->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
