<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

    Route::get('/quen-mat-khau', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/quen-mat-khau', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/dat-lai-mat-khau/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/dat-lai-mat-khau', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::middleware(['auth', 'web.api-token'])->group(function () {
    Route::get('/dashboard', [PageController::class, 'dashboard'])->name('dashboard');
    Route::get('/bao-cao', [PageController::class, 'reports'])->name('reports');
    Route::get('/ky-thuat', [PageController::class, 'pdm'])->name('pdm');
    Route::get('/kho', [PageController::class, 'warehouse'])->name('warehouse');
    Route::get('/hoach-dinh', [PageController::class, 'mrp'])->name('mrp');
    Route::get('/ke-hoach', [PageController::class, 'planning'])->name('planning');
    Route::get('/nhan-su', [PageController::class, 'hr'])->name('hr');
    Route::get('/don-hang', [PageController::class, 'orders'])->name('orders');
    Route::get('/chat-luong', [PageController::class, 'quality'])->name('quality');
    Route::get('/tai-chinh', [PageController::class, 'finance'])->name('finance');
    Route::get('/dinh-gia', [PageController::class, 'pricing'])->name('pricing');
    Route::get('/bao-hanh', [PageController::class, 'warranty'])->name('warranty');
    Route::get('/danh-gia', [PageController::class, 'evaluation'])->name('evaluation');
    Route::get('/phan-tich', [PageController::class, 'analytics'])->name('analytics');
    Route::get('/quan-tri', [PageController::class, 'admin'])->name('admin');
    Route::get('/modules/{module}/{resource?}', [PageController::class, 'module'])->name('module');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});
