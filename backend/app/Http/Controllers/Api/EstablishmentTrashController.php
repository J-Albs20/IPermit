<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;

class EstablishmentTrashController extends Controller
{
    public function index()
    {
        return response()->json(Establishment::onlyTrashed()->orderByDesc('deleted_at')->get());
    }

    public function destroy(Establishment $establishment)
    {
        $establishment->delete(); // soft delete: only sets deleted_at

        return response()->json(['message' => 'Moved to Deleted items.']);
    }

    public function restore(int $id)
    {
        Establishment::onlyTrashed()->findOrFail($id)->restore();

        return response()->json(['message' => 'Restored.']);
    }
}
