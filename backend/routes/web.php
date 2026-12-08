<?php

use Illuminate\Support\Facades\Route;

// The UI is the separate React app in /frontend; this app only serves the API (routes/api.php).
Route::get('/', fn () => response()->json(['app' => config('app.name'), 'status' => 'ok']));
