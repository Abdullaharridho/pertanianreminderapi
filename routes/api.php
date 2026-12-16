<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\ImportSampelController;
use App\Http\Controllers\Api\TriwulananController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes (Tanpa Token)
|--------------------------------------------------------------------------
*/
Route::post('/login', [AuthController::class, 'login']);

/*
|--------------------------------------------------------------------------
| Protected Routes (Wajib Token Sanctum)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    // Autentikasi & Profil Pengguna (Admin & Petugas)
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/change-password', [AuthController::class, 'changePassword']);

    // Triwulanan - Lihat Daftar & Detail (Admin & Petugas)
    Route::get('/triwulanan', [TriwulananController::class, 'index']);
    Route::get('/triwulanan/{id}', [TriwulananController::class, 'show']);

    /*
    |----------------------------------------------------------------------
    | Khusus Admin (Middleware Role: admin)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:admin')->group(function () {

        // Kelola Triwulanan
        Route::post('/triwulanan', [TriwulananController::class, 'store']);
        Route::put('/triwulanan/{id}', [TriwulananController::class, 'update']);
        Route::patch('/triwulanan/{id}/status', [TriwulananController::class, 'updateStatus']);

        // Import Excel Sampel & Riwayat Batch
        Route::get('/import-batches', [ImportSampelController::class, 'index']);
        Route::post('/sampel/import', [ImportSampelController::class, 'import']);
    });
});