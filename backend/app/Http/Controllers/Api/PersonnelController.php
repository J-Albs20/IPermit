<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PersonnelController extends Controller
{
    public function index(Request $request)
    {
        $rows = Personnel::query()->with('account:id,personnel_id,email')
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->query('role')))
            ->when($request->boolean('active_only', true), fn ($q) => $q->active())
            ->orderByDesc('is_head')->orderBy('full_name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request)
    {
        return response()->json(Personnel::create($this->validated($request)), 201);
    }

    public function update(Request $request, Personnel $personnel)
    {
        $personnel->update($this->validated($request));

        return response()->json($personnel);
    }

    public function destroy(Personnel $personnel)
    {
        // Used on permits, inspections and orders: hide instead of breaking those records (foreign keys null out otherwise).
        $personnel->update(['active' => false]);

        return response()->json(['message' => 'Removed from the lists.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'entity_no' => ['nullable', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in(Personnel::ROLES)],
            'is_head' => ['boolean'],
            'active' => ['boolean'],
        ]);
    }
}
