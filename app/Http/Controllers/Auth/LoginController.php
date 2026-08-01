<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            // Der Fehler haengt am E-Mail-Feld, nennt aber nicht, welcher
            // Teil falsch war - siehe lang/de/auth.php.
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // Gegen Session Fixation: die Sitzungs-ID, die ein Angreifer dem
        // Opfer vor dem Login untergeschoben haben koennte, gilt danach
        // nicht mehr.
        $request->session()->regenerate();

        return redirect()->intended(route('posts.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('posts.index');
    }
}
