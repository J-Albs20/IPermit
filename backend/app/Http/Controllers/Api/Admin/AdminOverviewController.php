<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\SanitaryOrder;
use App\Models\User;

/** Administrator only: the numbers on the admin dashboard. */
class AdminOverviewController extends Controller
{
    public function __invoke()
    {
        $today = today()->toDateString();

        $users = User::query()->get(['id', 'role', 'is_active', 'personnel_id']);
        $people = Personnel::active()->withCount('account')->get(['id', 'role']);

        return response()->json([
            'accounts' => [
                'total' => $users->count(),
                'active' => $users->where('is_active', true)->count(),
                'disabled' => $users->where('is_active', false)->count(),
                'by_role' => [
                    'admin' => $users->where('role', 'admin')->count(),
                    'staff' => $users->where('role', 'staff')->count(),
                    'inspector' => $users->where('role', 'inspector')->count(),
                ],
            ],
            'personnel' => [
                'total' => $people->count(),
                'inspectors' => $people->where('role', 'inspector')->count(),
                'aides' => $people->where('role', 'aide')->count(),
                'physicians' => $people->where('role', 'physician')->count(),
                // inspectors in the list who cannot sign in to the mobile app yet
                'inspectors_without_account' => $people->where('role', 'inspector')->where('account_count', 0)->count(),
            ],
            'documents' => [
                'permits' => ['total' => Permit::count(), 'expired' => Permit::where('date_expiration', '<', $today)->count()],
                'health_cards' => ['total' => HealthCard::count(), 'expired' => HealthCard::where('date_expiration', '<', $today)->count()],
                'inspections' => [
                    'total' => Inspection::count(),
                    'scheduled' => Inspection::where('status', Inspection::PENDING)->count(),
                    'done' => Inspection::where('status', Inspection::COMPLETED)->count(),
                ],
                'sanitary_orders' => ['total' => SanitaryOrder::count()],
            ],
        ]);
    }
}
