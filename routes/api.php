<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\AktivitasController;
use App\Http\Controllers\Api\ImportSampelController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PengaturanController;
use App\Http\Controllers\Api\PenugasanController;
use App\Http\Controllers\Api\PenyelesaianController;
use App\Http\Controllers\Api\PerkiraanPanenController;
use App\Http\Controllers\Api\PetugasController;
use App\Http\Controllers\Api\RiwayatPanenController;
use App\Http\Controllers\Api\SampelController;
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

    // Sampel - Daftar & Detail (Admin: semua, Petugas: miliknya sendiri)
    Route::get('/sampel', [SampelController::class, 'index']);
    Route::get('/sampel/{id}', [SampelController::class, 'show']);

    // Perkiraan Panen & Riwayat Panen - Lihat (Admin & Petugas)
    Route::get('/sampel/{sampelId}/perkiraan-panen', [PerkiraanPanenController::class, 'show']);
    Route::get('/riwayat-panen', [RiwayatPanenController::class, 'index']);
    Route::get('/sampel/{sampelId}/riwayat-panen', [RiwayatPanenController::class, 'bySampel']);

    // Notifikasi & Jejak Aktivitas (Admin: semua, Petugas: miliknya sendiri)
    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::get('/notifikasi/summary', [NotifikasiController::class, 'summary']);
    Route::get('/aktivitas', [AktivitasController::class, 'index']);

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

        // Kelola Akun Petugas
        Route::get('/petugas', [PetugasController::class, 'index']);
        Route::post('/petugas', [PetugasController::class, 'store']);
        Route::get('/petugas/{id}', [PetugasController::class, 'show']);
        Route::put('/petugas/{id}', [PetugasController::class, 'update']);
        Route::patch('/petugas/{id}/status', [PetugasController::class, 'updateStatus']);
        Route::post('/petugas/{id}/reset-password', [PetugasController::class, 'resetPassword']);

        // Kelola Penugasan Sampel
        Route::get('/penugasan', [PenugasanController::class, 'index']);
        Route::patch('/sampel/{id}/penugasan', [PenugasanController::class, 'assign']);
        Route::post('/penugasan/bulk', [PenugasanController::class, 'assignBulk']);

        // Kelola Pengaturan Sistem
        Route::get('/pengaturan', [PengaturanController::class, 'index']);
        Route::put('/pengaturan', [PengaturanController::class, 'update']);
    });

    /*
    |----------------------------------------------------------------------
    | Khusus Petugas (Middleware Role: petugas)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:petugas')->group(function () {

        // Isi / Ubah Tanggal Perkiraan Panen
        Route::put('/sampel/{sampelId}/perkiraan-panen', [PerkiraanPanenController::class, 'update']);

        // Konfirmasi Selesai Update FASIH
        Route::post('/sampel/{sampelId}/selesai', [PenyelesaianController::class, 'store']);
    });
});