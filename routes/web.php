<?php

use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\SessionTokenController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\WorkshopController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    // Mở ứng dụng luôn yêu cầu đăng nhập lại, kể cả khi phiên cũ còn hiệu lực.
    if (Auth::check()) {
        app(LoginController::class)->forceLogout($request);
    }

    return redirect()->route('login');
});

Route::get('/login', [LoginController::class, 'show'])->name('login');

Route::middleware('guest')->group(function () {
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

    Route::get('/quen-mat-khau', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/quen-mat-khau', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/dat-lai-mat-khau/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/dat-lai-mat-khau', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/doi-mat-khau', [ChangePasswordController::class, 'show'])->name('password.change');
    Route::post('/doi-mat-khau', [ChangePasswordController::class, 'update'])->name('password.change.update');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'password.changed', 'web.api-token'])->group(function () {
    // Cấp lại token API cho phiên web đang hoạt động (dùng khi token cũ hết hạn).
    Route::post('/phien/api-token', SessionTokenController::class)->name('session.token');

    Route::get('/dashboard', [PageController::class, 'dashboard'])->name('dashboard');
    Route::prefix('xuong')->controller(WorkshopController::class)->group(function () {
        Route::get('/board', 'board')->name('workshop.board');
        Route::get('/catalog', 'catalog');
        Route::get('/file/{line}/{type}', 'file')->whereIn('type', ['image','drawing']);
        Route::post('/stock', 'stock');
        Route::post('/estimate', 'estimate');
        Route::post('/orders', 'store');
        Route::post('/lines/{line}/{action}', 'process')->whereIn('action', ['edit','approve','issue','supplement','pass','qc','return']);
        Route::post('/orders/{order}/{action}', 'finish')->whereIn('action', ['price','slip','deliver']);
    });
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
    Route::get('/kinh-doanh-noi-bo', [PageController::class, 'internal'])->name('internal');
    Route::get('/tiep-nhan', [PageController::class, 'intake'])->name('intake');
    Route::get('/dieu-do', [PageController::class, 'aps'])->name('aps');
    Route::get('/quan-tri', [PageController::class, 'admin'])->name('admin');
    Route::get('/tro-ly-ai', [PageController::class, 'ai'])->name('ai');
    Route::post('/tro-ly-ai/hoi', [AiController::class, 'ask'])->name('ai.ask');
    Route::post('/tro-ly-ai/de-xuat-bom', [AiController::class, 'bom'])->name('ai.bom');
    Route::post('/tro-ly-ai/de-xuat/{id}/{decision}', [AiController::class, 'review'])
        ->whereIn('decision', ['duyet', 'tu-choi'])->name('ai.review');
    Route::get('/modules/{module}/{resource?}', [PageController::class, 'module'])->name('module');
});
