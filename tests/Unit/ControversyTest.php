<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Controversy;
use PHPUnit\Framework\TestCase;

class ControversyTest extends TestCase
{
    public function test_ohne_stimmen_ist_nichts_umstritten(): void
    {
        $this->assertSame(0.0, Controversy::score(0, 0));
    }

    public function test_einhelligkeit_ist_nie_umstritten(): void
    {
        // Auch hundert Stimmen in eine Richtung erzeugen keine Reibung.
        $this->assertSame(0.0, Controversy::score(100, 0));
        $this->assertSame(0.0, Controversy::score(0, 100));
    }

    public function test_geteilte_meinung_schlaegt_einhellige_mehrheit(): void
    {
        $gespalten = Controversy::score(50, 50);
        $einhellig = Controversy::score(100, 0);

        $this->assertGreaterThan($einhellig, $gespalten);
    }

    public function test_mehr_beteiligung_bei_gleicher_spaltung_wiegt_schwerer(): void
    {
        $this->assertGreaterThan(
            Controversy::score(5, 5),
            Controversy::score(50, 50)
        );
    }

    public function test_ausgeglichenheit_wiegt_schwerer_als_schieflage(): void
    {
        // Gleiche Gesamtmenge, unterschiedliche Balance.
        $this->assertGreaterThan(
            Controversy::score(90, 10),
            Controversy::score(50, 50)
        );
    }
}
