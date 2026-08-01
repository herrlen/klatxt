<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * IP-Adressen verlassen diese Klasse nie im Klartext.
 *
 * Ein blosser SHA-256 ueber eine IPv4-Adresse ist keine Anonymisierung: der
 * gesamte Adressraum umfasst 2^32 Werte und laesst sich auf handelsueblicher
 * Hardware in Minuten durchprobieren. Erst ein geheimer, anwendungsweiter
 * Pepper macht aus dem Hash ein Pseudonym - und zwar nur so lange, wie der
 * Pepper geheim bleibt. Deshalb steht er in der .env und nicht im Repo.
 *
 * Bewusst kein Salt pro Datensatz: wir wollen gleiche IPs wiedererkennen
 * koennen (Missbrauchserkennung), ohne die IP selbst zu kennen.
 */
final class IpHash
{
    public static function of(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        return hash_hmac('sha256', $ip, self::pepper());
    }

    private static function pepper(): string
    {
        $pepper = config('klatxt.privacy.ip_pepper');

        if (! is_string($pepper) || $pepper === '') {
            // Lieber lautstark scheitern als still ungepfefferte Hashes
            // schreiben, die sich zurueckrechnen lassen.
            throw new RuntimeException(
                'KLATXT_IP_PEPPER ist nicht gesetzt. Ohne Pepper waeren die '
                .'IP-Hashes in Minuten zurueckrechenbar. Erzeugen mit: '
                .'php artisan klatxt:pepper'
            );
        }

        return $pepper;
    }
}
