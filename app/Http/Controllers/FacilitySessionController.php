<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class FacilitySessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return to_route('facilities.index');
        }

        return view('auth.facility-login');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->user() !== null) {
            return to_route('facilities.index');
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (! Auth::attempt($credentials)) {
            return to_route('login')
                ->withErrors(['email' => __('auth.failed')])
                ->withInput(['email' => $credentials['email']]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('facilities.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('facilities.index')->with('status', 'Signed out.');
    }
}
