<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ResourceController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('api.token')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{report}', [ReportController::class, 'show']);

    Route::get('/resources/{resource}/meta', [ResourceController::class, 'meta']);
    Route::get('/resources/{resource}/options/{field}', [ResourceController::class, 'options']);
    Route::get('/resources/{resource}/export', [ResourceController::class, 'export']);
    Route::get('/resources/{resource}', [ResourceController::class, 'index']);
    Route::get('/resources/{resource}/{id}', [ResourceController::class, 'show'])->whereNumber('id');
    Route::post('/resources/{resource}', [ResourceController::class, 'store']);
    Route::match(['put', 'patch'], '/resources/{resource}/{id}', [ResourceController::class, 'update'])->whereNumber('id');
    Route::delete('/resources/{resource}/{id}', [ResourceController::class, 'destroy'])->whereNumber('id');
});
