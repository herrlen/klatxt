<?php

declare(strict_types=1);

namespace App\Session;

use App\Support\IpHash;
use Illuminate\Session\DatabaseSessionHandler;

/**
 * Sitzungen ohne Klartext-IP und ohne User-Agent.
 *
 * Laravels DatabaseSessionHandler schreibt zu jeder Sitzung die IP-Adresse
 * und den vollstaendigen User-Agent in die Tabelle. Das Framework liest
 * beides nie wieder - es ist reiner Datenbestand, der im Ernstfall
 * offengelegt werden muss. Wir ersetzen es durch einen gepfefferten Hash:
 * damit bleibt erkennbar, ob eine Sitzung ihre Herkunft wechselt, ohne dass
 * die Herkunft selbst gespeichert waere.
 */
class PseudonymousSessionHandler extends DatabaseSessionHandler
{
    protected function addRequestInformation(&$payload)
    {
        if ($this->container->bound('request')) {
            $payload['ip_hash'] = IpHash::of($this->ipAddress());
        }

        return $this;
    }
}
