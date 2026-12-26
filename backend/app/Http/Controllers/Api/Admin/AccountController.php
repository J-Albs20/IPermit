<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Administrator only: the office accounts (admin, staff) and the inspector accounts of the mobile app. */
class AccountController extends Controller
{
    public function index(Request $request)
    {
        $rows = User::query()->with('personnel:id,full_name,position')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->query('q')).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->query('role')))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $this->payload($u));

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        // the password the administrator types is temporary: the person chooses their own at the first sign-in (inspectors use the mobile app)
        $data['must_change_password'] = $data['role'] !== 'inspector';
        $user = User::create($data);

        return response()->json($this->payload($user->load('personnel:id,full_name,position')), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        if ($user->id === $request->user()->id && (($data['role'] ?? $user->role) !== 'admin' || ($data['is_active'] ?? true) === false)) {
            return response()->json(['message' => 'You cannot remove your own administrator access or disable your own account.'], 422);
        }
        if ($this->wouldLeaveNoAdmin($user, $data)) {
            return response()->json(['message' => 'There must be at least one active administrator.'], 422);
        }

        if (array_key_exists('password', $data) && $user->id !== $request->user()->id && ($data['role'] ?? $user->role) !== 'inspector') {
            $data['must_change_password'] = true;
        }

        $leaving = array_key_exists('password', $data) || ($data['is_active'] ?? true) === false || ($data['role'] ?? $user->role) !== $user->role;
        $user->update($data);
        if ($leaving) {
            $this->signOutEverywhere($user);
        }

        return response()->json($this->payload($user->fresh()->load('personnel:id,full_name,position')));
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }
        if ($this->wouldLeaveNoAdmin($user, ['is_active' => false])) {
            return response()->json(['message' => 'There must be at least one active administrator.'], 422);
        }

        try {
            $this->signOutEverywhere($user);
            $user->delete();
        } catch (QueryException) {
            return response()->json(['message' => 'This account is linked to records. Disable it instead.'], 409);
        }

        return response()->json(['message' => 'Account deleted.']);
    }

    private function validated(Request $request, ?User $user): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'personnel_id' => ['nullable', 'integer', 'exists:personnel,id'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
        ]);

        // An inspector signs in on the mobile app as one of the inspectors in the personnel list.
        if ($data['role'] === 'inspector' && empty($data['personnel_id'])) {
            abort(response()->json(['message' => 'Choose which inspector in the personnel list this account belongs to.', 'errors' => ['personnel_id' => ['Choose the inspector this account belongs to.']]], 422));
        }
        if ($data['role'] !== 'inspector') {
            $data['personnel_id'] = $data['personnel_id'] ?? null;
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }

    /** True when this change would leave the system without an active administrator. */
    private function wouldLeaveNoAdmin(User $user, array $data): bool
    {
        $staysAdmin = ($data['role'] ?? $user->role) === 'admin' && ($data['is_active'] ?? $user->is_active) !== false;
        if ($user->role !== 'admin' || $staysAdmin) {
            return false;
        }

        return ! User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->exists();
    }

    /** Ends every open session and mobile token of the account. */
    private function signOutEverywhere(User $user): void
    {
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function payload(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'is_active' => (bool) $u->is_active,
            'entity_no' => $u->entity_no,
            'personnel_id' => $u->personnel_id,
            'personnel' => $u->personnel ? ['id' => $u->personnel->id, 'full_name' => $u->personnel->full_name, 'position' => $u->personnel->position] : null,
            'created_at' => $u->created_at?->toDateString(),
        ];
    }
}
