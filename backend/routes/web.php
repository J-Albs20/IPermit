<?php

use Illuminate\Support\Facades\Route;

// Locally the UI is the separate React app in /frontend and this app only serves the API (routes/api.php).
// In the deployed image the built React app is copied to public/spa.html, and this app serves it for every page.
if (file_exists(public_path('spa.html'))) {
    Route::get('/{any?}', fn () => response()->file(public_path('spa.html'), ['Cache-Control' => 'no-cache']))
        ->where('any', '^(?!api/|sanctum/|storage/|up$).*$');
} else {
    Route::get('/', fn () => response()->json(['app' => config('app.name'), 'status' => 'ok']));
}
