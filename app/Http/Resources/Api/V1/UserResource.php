<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Das eigene Konto - und nur das eigene.
 *
 * Fuer fremde Konten gibt es ProfileResource. Der Unterschied ist nicht
 * kosmetisch: hier steht die E-Mail-Adresse, dort nie.
 *
 * Was hier bewusst NICHT steht (A3, A11): kein Avatar, kein Punktestand,
 * keine Followerzahl, keine Rolle. "moderator_since" ist ein internes
 * Recht und in der Oberflaeche nirgends sichtbar - es gehoert auch nicht
 * in eine API-Antwort.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pseudonym' => $this->pseudonym,
            'email' => $this->email,

            /*
             * Zwei Zustaende, die der Client kennen muss, um seine
             * Oberflaeche richtig zu bauen: ohne bestaetigte Adresse ist
             * das Schreiben zu, bei einer Sperre alles ausser Lesen und den
             * eigenen Daten.
             *
             * Der Client erfaehrt das hier und nicht erst durch einen
             * fehlgeschlagenen Aufruf.
             */
            'email_verified' => $this->hasVerifiedEmail(),

            /*
             * Die Sperre samt Grund und Ende.
             *
             * Der Grund steht hier, weil die App ihn sonst nirgends
             * herbekaeme: im Web fuehrt die Sperre auf /gesperrt, und diese
             * Seite kann eine App nicht anzeigen. Ein Fehlercode ohne
             * Begruendung ist von Willkuer nicht zu unterscheiden.
             *
             * "suspended_until" ist null bei einer unbefristeten Sperre -
             * das ist der Unterschied zwischen "in drei Tagen wieder" und
             * "auf Weiteres".
             */
            'suspended' => $this->isSuspended(),
            'suspension' => $this->when($this->isSuspended(), fn (): array => [
                'reason' => $this->suspension_reason,
                'until' => $this->suspendedUntil()?->toAtomString(),
            ]),

            'registered_at' => $this->created_at?->toAtomString(),
        ];
    }
}
