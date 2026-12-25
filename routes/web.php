<?php

use Illuminate\Support\Facades\Route;

// This application is a JSON API; the endpoints live under /api (routes/api.php).
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'message' => 'Product and Category Management API. The endpoints are served under /api.',
]));
