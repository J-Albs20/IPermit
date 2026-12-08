<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ScimsClient;
use Illuminate\Http\Request;

/** GET /api/scims/juridicals?q=...  The "Select Juridical" search of the New Sanitary Permit form. */
class ScimsController extends Controller
{
    public function __construct(private ScimsClient $scims)
    {
    }

    public function juridicals(Request $request)
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];

        // SCIMS not switched on: the form lets staff type the business details by hand.
        if (! $this->scims->enabled()) {
            return response()->json(['enabled' => false, 'results' => []]);
        }

        try {
            return response()->json(['enabled' => true, 'results' => $this->scims->juridicals($q)]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['enabled' => true, 'results' => [], 'message' => 'SCIMS could not be reached right now.'], 502);
        }
    }

    /** GET /api/scims/individuals?q=...  The "Select individual" search of the Health Certificate form. */
    public function individuals(Request $request)
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];

        if (! $this->scims->enabled()) {
            return response()->json(['enabled' => false, 'results' => []]);
        }

        try {
            $results = array_map(function (array $p) {
                $age = $p['birthdate'] !== '' ? \Illuminate\Support\Carbon::parse($p['birthdate'])->age : null;

                return [
                    'entity_no' => $p['vamos_id'],
                    'full_name' => trim(implode(' ', array_filter([
                        $p['first_name'],
                        $p['middle_name'] !== '' ? mb_strtoupper(mb_substr($p['middle_name'], 0, 1)).'.' : '',
                        $p['last_name'],
                        $p['suffix'],
                    ]))),
                    'sex' => $p['gender'] ?: null,
                    'age' => $age,
                    'nationality' => $p['nationality'] ?: null,
                    'occupation' => $p['occupation'] ?: null,
                    'address' => $p['address'],
                    'barangay' => $p['barangay'],
                ];
            }, $this->scims->individuals($q));

            return response()->json(['enabled' => true, 'results' => $results]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['enabled' => true, 'results' => [], 'message' => 'SCIMS could not be reached right now.'], 502);
        }
    }
}
