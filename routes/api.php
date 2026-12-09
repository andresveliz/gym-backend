<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| All API endpoints are versioned. Routes under /api/v1 live in
| routes/v1.php and are mounted here with the "v1" prefix.
*/

Route::prefix('v1')->group(function () {
    require base_path('routes/v1.php');
});
