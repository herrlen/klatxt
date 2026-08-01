<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Pest-Tests binden dieselbe TestCase-Basis wie die bestehenden
 * PHPUnit-Klassen - beide laufen im selben Durchlauf nebeneinander.
 */

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');
