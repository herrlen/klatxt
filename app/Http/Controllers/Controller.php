<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * Laravel 12 haengt AuthorizesRequests nicht mehr von sich aus an den
 * Basiscontroller. Ohne das Trait laeuft $this->authorize() ins Leere -
 * und zwar still, weil die Methode schlicht nicht existiert.
 */
abstract class Controller
{
    use AuthorizesRequests;
}
