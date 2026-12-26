<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Token login for the inspector app. Only accounts with the "inspector" role, linked to a personnel record. */
class MobileAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            \App\Support\Audit::record(['actor' => $data['email'], 'action' => 'login_failed', 'summary' => 'Failed sign-in for '.$data['email'].' (mobile app)']);
            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }
        if (($user->is_active ?? true) === false) {
            return response()->json(['message' => 'This account is disabled. Ask the office.'], 403);
        }
        if ($user->role !== 'inspector') {
            return response()->json(['message' => 'This app is for inspectors only.'], 403);
        }
        if (! $user->personnel_id) {
            return response()->json(['message' => 'This account is not linked to an inspector in the personnel list. Ask the office to link it.'], 403);
        }

        \App\Support\Audit::event('login', $user, 'Signed in (mobile app, '.$data['device_name'].')', null, $user);

        return response()->json([
            'token' => $user->createToken($data['device_name'], ['inspector'])->plainTextToken,
            'user' => $this->payload($user),
        ]);
    }

    public function user(Request $request)
    {
        return response()->json($this->payload($request->user()));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }

    private function payload(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role];
    }
}
