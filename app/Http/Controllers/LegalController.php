<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Die Rechtstexte.
 *
 * Vier statische Seiten ohne Zustand: Impressum, Datenschutzerklaerung,
 * Nutzungsbedingungen, Kontakt. Sie tragen keine Geschaeftslogik, deshalb
 * steht hier auch keine - die Zahlen und Fristen, die in den Texten
 * vorkommen, kommen aus config/klatxt.php und nicht aus dem Blade. Eine
 * Aufbewahrungsfrist, die in einem Rechtstext anders steht als im Code,
 * waere kein Textfehler, sondern eine falsche Zusicherung.
 *
 * Alle vier sind indexierbar. Das ist bei Rechtstexten nicht selbstverstaendlich
 * - viele Seiten setzen sie auf noindex, weil sie "keinen Inhalt" haben.
 * Bei klatxt tragen sie zusaetzlich eine Aufgabe aus Teil F: der Name ist ein
 * kleingeschriebenes Kunstwort dicht an einem gebraeuchlichen deutschen Wort,
 * und Impressum und Kontakt sind die Stellen, an denen eine Suchmaschine die
 * Marke einer realen Organisation zuordnen kann.
 */
class LegalController extends Controller
{
    public function impressum(): View
    {
        return view('legal.impressum', [
            'betreiber' => config('klatxt.legal.operator'),
        ]);
    }

    public function datenschutz(): View
    {
        return view('legal.datenschutz', [
            'betreiber' => config('klatxt.legal.operator'),
            'ipTage' => (int) config('klatxt.privacy.ip_retention_days'),
            'fassung' => (string) config('klatxt.legal.privacy.version'),
        ]);
    }

    public function nutzungsbedingungen(): View
    {
        return view('legal.nutzungsbedingungen', [
            'mindestalter' => (int) config('klatxt.account.min_age'),
            'grenzen' => config('klatxt.lengths'),
            'fassung' => (string) config('klatxt.legal.terms.version'),
        ]);
    }

    /**
     * Die Community-Richtlinien.
     *
     * Sie tragen die Fassung der Nutzungsbedingungen und keine eigene: es
     * sind dieselben Regeln in kurz, und zwei Fassungsnummern fuer einen
     * Regelsatz wuerden nur auseinanderlaufen.
     */
    public function richtlinien(): View
    {
        return view('legal.richtlinien', [
            'fassung' => (string) config('klatxt.legal.terms.version'),
        ]);
    }

    public function kontakt(): View
    {
        return view('legal.kontakt', [
            'betreiber' => config('klatxt.legal.operator'),
        ]);
    }
}
