<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Die Seite, auf der steht, warum gerade nichts geht.
 *
 * Sie nennt Grund und Dauer im Wortlaut. Eine Sperre, deren Begruendung
 * nur in einer Mail steht, ist fuer jemanden, der die Mail nicht mehr hat,
 * dasselbe wie keine Begruendung.
 */
class SuspensionController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $konto = $request->user();

        // Wer nicht gesperrt ist, hat hier nichts zu lesen.
        if (! $konto->isSuspended()) {
            return redirect()->route('posts.index');
        }

        return view('account.suspended', [
            'grund' => $konto->suspension_reason,
            'bis' => $konto->suspendedUntil(),
        ]);
    }
}
