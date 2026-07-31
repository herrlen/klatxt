<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ThreadPath;
use PHPUnit\Framework\TestCase;

class ThreadPathTest extends TestCase
{
    public function test_position_wird_im_geforderten_format_angezeigt(): void
    {
        $this->assertSame('1.1.2.1', ThreadPath::toPosition('0001.0001.0002.0001'));
    }

    public function test_pfade_sortieren_numerisch_nicht_alphabetisch(): void
    {
        // Der eigentliche Grund fuer die Nullfuellung: als reine Anzeigeform
        // stuende "1.10" vor "1.9".
        $paths = [
            ThreadPath::append('0001', 10),
            ThreadPath::append('0001', 9),
            ThreadPath::append('0001', 2),
        ];

        sort($paths);

        $positions = array_map(ThreadPath::toPosition(...), $paths);

        $this->assertSame(['1.2', '1.9', '1.10'], $positions);
    }

    public function test_tiefe_entspricht_der_anzahl_der_segmente(): void
    {
        $this->assertSame(1, ThreadPath::depth('0001'));
        $this->assertSame(4, ThreadPath::depth('0001.0001.0002.0001'));
    }

    public function test_erstes_segment_ohne_elternteil(): void
    {
        $this->assertSame('0003', ThreadPath::append(null, 3));
        $this->assertSame('0003', ThreadPath::append('', 3));
    }
}
