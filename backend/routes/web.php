<?php

use Illuminate\Support\Facades\Route;

/*
| The backend is API-only; the React app is served separately.
| The root URL just points developers to the API.
*/
Route::get('/', fn () => response()->json([
    'success' => true,
    'message' => config('app.name').' backend. The REST API is served under /api/v1.',
    'data' => [
        'api' => url('/api/v1'),
        'health' => url('/api/v1/health'),
    ],
]));
