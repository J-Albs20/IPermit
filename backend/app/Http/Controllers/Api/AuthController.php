<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Log in an admin/CHO staff user.
     * Uses Sanctum's SPA cookie-based auth (session-based, not token-based).
     * Make sure the frontend calls GET /sanctum/csrf-cookie BEFORE this.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            \App\Support\Audit::record(['actor' => $credentials['email'], 'action' => 'login_failed', 'summary' => 'Failed sign-in for '.$credentials['email'].' (website)']);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ((Auth::user()->is_active ?? true) === false) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => ['This account is disabled. Ask the administrator.'],
            ]);
        }

        // Inspector accounts are for the mobile app only.
        if (Auth::user()->role === 'inspector') {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => ['Inspector accounts sign in on the mobile app, not here.'],
            ]);
        }

        $request->session()->regenerate();
        \App\Support\Audit::event('login', Auth::user(), 'Signed in (website)', null, Auth::user());

        return response()->json([
            'user' => Auth::user(),
        ]);
    }

    /**
     * Return the currently authenticated user.
     * Used by the frontend on app load to check if a session is still valid.
     */
    public function me(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    /**
     * Log out the current user and invalidate the session.
     */
    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out']);
    }
}
