<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotifikasiController extends Controller
{
    /**
     * Menampilkan daftar riwayat & antrean notifikasi WhatsApp.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min((int) $request->input('per_page', 20), 100);

        $query = DB::table('notifikasi')
            ->join('sampel', 'notifikasi.sampel_id', '=', 'sampel.id')
            ->join('users as penerima', 'notifikasi.user_id', '=', 'penerima.id')
            ->select(
                'notifikasi.id',
                'notifikasi.sampel_id',
                'sampel.kode_identitas',
                'sampel.nama_kkpengelola',
                'sampel.tanaman',
                'notifikasi.user_id',
                'penerima.name as penerima_nama',
                'penerima.no_hp as penerima_no_hp',
                'penerima.role as penerima_role',
                'notifikasi.jenis_notifikasi',
                'notifikasi.pesan',
                'notifikasi.jadwal_kirim',
                'notifikasi.terkirim_at',
                'notifikasi.status',
                'notifikasi.response_gateway',
                'notifikasi.created_at'
            );

        // Pembatasan akses berdasarkan role
        if ($user->role === 'petugas') {
            $query->where('notifikasi.user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('notifikasi.user_id', (int) $request->user_id);
        }

        if ($request->filled('triwulanan_id')) {
            $query->where('sampel.triwulanan_id', (int) $request->triwulanan_id);
        }

        if ($request->filled('sampel_id')) {
            $query->where('notifikasi.sampel_id', (int) $request->sampel_id);
        }

        if ($request->filled('status')) {
            $query->where('notifikasi.status', $request->status);
        }

        if ($request->filled('jenis_notifikasi')) {
            $query->where('notifikasi.jenis_notifikasi', $request->jenis_notifikasi);
        }

        $data = $query
            ->orderByDesc('notifikasi.jadwal_kirim')
            ->orderByDesc('notifikasi.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi berhasil diambil',
            'data'    => $data,
        ]);
    }

    /**
     * Menampilkan ringkasan jumlah notifikasi per status (pending, sent, failed, cancelled).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = DB::table('notifikasi')
            ->join('sampel', 'notifikasi.sampel_id', '=', 'sampel.id');

        if ($user->role === 'petugas') {
            $query->where('notifikasi.user_id', $user->id);
        }

        if ($request->filled('triwulanan_id')) {
            $query->where('sampel.triwulanan_id', (int) $request->triwulanan_id);
        }

        $ringkasan = $query
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN notifikasi.status = 'pending' THEN 1 ELSE 0 END) as pending"),
                DB::raw("SUM(CASE WHEN notifikasi.status = 'sent' THEN 1 ELSE 0 END) as sent"),
                DB::raw("SUM(CASE WHEN notifikasi.status = 'failed' THEN 1 ELSE 0 END) as failed"),
                DB::raw("SUM(CASE WHEN notifikasi.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            )
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan status notifikasi berhasil diambil',
            'data'    => $ringkasan,
        ]);
    }
}