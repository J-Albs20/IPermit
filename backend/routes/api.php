<?php

use App\Http\Controllers\Api\Admin\AccountController;
use App\Http\Controllers\Api\Admin\AuditController;
use App\Http\Controllers\Api\Admin\ScimsTestController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\Admin\ActivityController;
use App\Http\Controllers\Api\Admin\AdminOverviewController;
use App\Http\Controllers\Api\Admin\DocumentFormatController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EstablishmentController;
use App\Http\Controllers\Api\HealthCardController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\PermitController;
use App\Http\Controllers\Api\PersonnelController;
use App\Http\Controllers\Api\PrintController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SanitaryOrderController;
use App\Http\Controllers\Api\Mobile\MobileAuthController;
use App\Http\Controllers\Api\Mobile\MobileEstablishmentController;
use App\Http\Controllers\Api\Mobile\MobileInspectionController;
use App\Http\Controllers\Api\Mobile\MobileStaffController;
use App\Http\Controllers\Api\ScimsController;
use Illuminate\Support\Facades\Route;

// --- Auth (Sanctum SPA session-based) ---
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// --- Inspector mobile app (token auth). Inspector accounts only; they can reach nothing else. ---
Route::post('/mobile/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'role:inspector'])->group(function () {
    Route::get('/user', [MobileAuthController::class, 'user']);
    Route::post('/mobile/logout', [MobileAuthController::class, 'logout']);

    Route::prefix('inspector')->group(function () {
        Route::get('/establishments', [MobileEstablishmentController::class, 'index']);
        Route::get('/inspections', [MobileInspectionController::class, 'index']);
        Route::post('/inspections', [MobileInspectionController::class, 'claim']);
        Route::get('/inspections/{id}', [MobileInspectionController::class, 'show'])->where('id', 'IS-[0-9]{4}-[0-9]{6}');
        Route::post('/inspections/{id}/pin', [MobileInspectionController::class, 'pin'])->where('id', 'IS-[0-9]{4}-[0-9]{6}');
        Route::post('/inspections/{id}/establishment-photo', [MobileInspectionController::class, 'establishmentPhoto'])->where('id', 'IS-[0-9]{4}-[0-9]{6}');
        Route::post('/inspections/{id}/submit', [MobileInspectionController::class, 'submit'])->where('id', 'IS-[0-9]{4}-[0-9]{6}');
        Route::get('/staff', [MobileStaffController::class, 'index']);
    });
});

// --- Office web app (admin and staff only: an inspector's token is refused everywhere below) ---
Route::middleware(['auth:sanctum', 'role:admin,staff'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/account/password', [PasswordController::class, 'update']);

    Route::get('meta', MetaController::class);
    Route::get('dashboard', DashboardController::class);
    Route::get('reports/logbook', [ReportController::class, 'logbook']);
    Route::get('reports/summary', [ReportController::class, 'summary']);

    // "Select Juridical" (SCIMS)
    Route::get('scims/juridicals', [ScimsController::class, 'juridicals'])->middleware('throttle:60,1');

    Route::get('scims/individuals', [ScimsController::class, 'individuals'])->middleware('throttle:60,1');

    // Health certificates (with or without an establishment)
    Route::get('health-cards', [HealthCardController::class, 'index']);
    Route::post('health-cards', [HealthCardController::class, 'store']);
    Route::get('health-cards/{health_card}', [HealthCardController::class, 'show']);
    Route::put('health-cards/{health_card}', [HealthCardController::class, 'update']);
    Route::post('establishments/{establishment}/employees/{employee}/health-card', [HealthCardController::class, 'issueForEmployee']);

    // Sanitary permits & establishments
    Route::get('establishments', [EstablishmentController::class, 'index']);
    Route::get('establishments/{establishment}', [EstablishmentController::class, 'show']);
    Route::patch('establishments/{establishment}', [EstablishmentController::class, 'update']);
    Route::post('establishments/{establishment}/logo', [EstablishmentController::class, 'logo']);
    Route::post('establishments/{establishment}/employees', [EstablishmentController::class, 'storeEmployee']);
    Route::put('establishments/{establishment}/employees/{employee}', [EstablishmentController::class, 'updateEmployee']);
    Route::delete('establishments/{establishment}/employees/{employee}', [EstablishmentController::class, 'destroyEmployee']);
    Route::post('establishments/{establishment}/employees-sync', [EstablishmentController::class, 'syncEmployees'])->middleware('throttle:20,1');

    Route::post('permits', [PermitController::class, 'store']);
    Route::put('permits/{permit}', [PermitController::class, 'update']);

    // Printing (single or batch)
    Route::post('print/permits', [PrintController::class, 'permits']);
    Route::post('print/health-cards', [PrintController::class, 'healthCards']);

    // Inspections and sanitary orders
    Route::post('inspections/schedule', [InspectionController::class, 'schedule']);
    Route::put('inspections/{inspection}/schedule', [InspectionController::class, 'reschedule']);
    Route::delete('inspections/{inspection}/schedule', [InspectionController::class, 'cancelSchedule']);
    Route::apiResource('inspections', InspectionController::class)->except(['destroy']);
    Route::apiResource('sanitary-orders', SanitaryOrderController::class)->except(['destroy']);

    // Staff roster used by the dropdowns
    Route::get('personnel', [PersonnelController::class, 'index']);

    // Admin only: deleting records and managing the roster
    Route::middleware('role:admin')->group(function () {
        Route::delete('permits/{permit}', [PermitController::class, 'destroy']);
        Route::delete('health-cards/{health_card}', [HealthCardController::class, 'destroy']);
        Route::delete('inspections/{inspection}', [InspectionController::class, 'destroy']);
        Route::delete('sanitary-orders/{sanitary_order}', [SanitaryOrderController::class, 'destroy']);
        Route::post('personnel', [PersonnelController::class, 'store']);
        Route::put('personnel/{personnel}', [PersonnelController::class, 'update']);
        Route::delete('personnel/{personnel}', [PersonnelController::class, 'destroy']);

        // Administration: the dashboard numbers and every account (office and inspector)
        Route::get('admin/overview', AdminOverviewController::class);
        Route::get('admin/accounts', [AccountController::class, 'index']);
        Route::post('admin/accounts', [AccountController::class, 'store']);
        Route::put('admin/accounts/{user}', [AccountController::class, 'update']);
        Route::delete('admin/accounts/{user}', [AccountController::class, 'destroy']);

        // Try one SCIMS lookup and show where it stops working
        Route::get('admin/scims/test', ScimsTestController::class);

        // Who did what (created, changed, deleted, signed in)
        Route::get('admin/audit', [AuditController::class, 'index']);

        // Which account added which documents, and when
        Route::get('admin/activity', [ActivityController::class, 'index']);
        Route::get('admin/activity/{user}', [ActivityController::class, 'show']);

        // The wording and options of the printed documents
        Route::put('admin/document-formats/{key}', [DocumentFormatController::class, 'update']);
        Route::delete('admin/document-formats/{key}', [DocumentFormatController::class, 'destroy']);
    });
});

// Inspector's photo of the establishment
Route::middleware(['auth:sanctum', 'role:inspector'])->post(
    'inspector/inspections/{id}/establishment-photo',
    [\App\Http\Controllers\Api\Mobile\EstablishmentPhotoController::class, 'store']
)->where('id', 'IS-[0-9]{4}-[0-9]{6}');

// Soft delete for establishments (admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('deleted-establishments', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'index']);
    Route::post('deleted-establishments/{id}/restore', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'restore']);
    Route::delete('establishments/{establishment}', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'destroy']);
});

Route::get('media/{path}', function (string $path) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless($disk->exists($path), 404);

    return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
})->where('path', '(logos|inspections)/.+\.(jpg|jpeg|png|webp)');

// Permanent delete (admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->delete('deleted-establishments/{id}', [\App\Http\Controllers\Api\EstablishmentPurgeController::class, 'destroy']);
