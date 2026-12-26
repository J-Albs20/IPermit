<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** The signed-in office user (administrator or staff) changes their own password. */
class PasswordController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers(), 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        $user->tokens()->delete();
        Audit::event('password_changed', $user, 'Changed their own password');

        return response()->json(['user' => $user->fresh()]);
    }
}
