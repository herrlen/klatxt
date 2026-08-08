<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Das Bewertungsfenster ist zu.
 *
 * Eine Ausnahme und kein stiller No-Op: wer die Seite seit gestern offen
 * hat und auf den Pfeil tippt, muss erfahren, dass die Stimme nicht mehr
 * zaehlt. Ein Aufruf, der so tut als haette er gewirkt, ist der Fehlerpfad
 * aus E2, den es nicht geben darf.
 */
class VotingClosed extends RuntimeException
{
    /**
     * Der stabile Fehlercode aus A9. Clients werten diesen aus, nie den
     * deutschen Text - der darf sich aendern.
     */
    public const CODE = 'voting_closed';

    public function __construct()
    {
        parent::__construct('Das Bewertungsfenster ist geschlossen.');
    }
}
