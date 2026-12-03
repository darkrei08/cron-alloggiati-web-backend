<?php

declare(strict_types=1);

use App\Http\Controllers\ApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(static function (): void {
    Route::get('/health', [ApiController::class, 'health']);
    Route::get('/structures', [ApiController::class, 'structures']);
    Route::post('/jobs', [ApiController::class, 'createJob']);
    Route::get('/jobs/{jobId}', [ApiController::class, 'getJob']);
    Route::get('/archive', [ApiController::class, 'archive']);
    Route::get('/search', [ApiController::class, 'search']);
});
