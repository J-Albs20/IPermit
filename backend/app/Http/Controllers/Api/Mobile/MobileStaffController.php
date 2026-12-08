<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Personnel;

/** The sanitation aides an inspector can list as part of the team ("inspected by"). */
class MobileStaffController extends Controller
{
    public function index()
    {
        $aides = Personnel::active()->where('role', 'aide')->orderBy('full_name')->get();

        return response()->json(['data' => $aides->map(fn ($s) => [
            'id' => $s->id,
            'entity_no' => $s->entity_no,
            'name' => $s->full_name,
            'position' => $s->position,
            'employment' => null,
            'title' => null,
            'is_head' => (bool) $s->is_head,
            'is_physician' => false,
        ])->values()]);
    }
}
