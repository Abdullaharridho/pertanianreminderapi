<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AktivitasController extends Controller
{
    /**
     * Menampilkan jejak log aktivitas sampel (Admin: semua, Petugas: sampel miliknya).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min((int) $request->input('per_page', 25), 100);

        $query = DB::table('aktivitas_sampel as akt')
            ->join('sampel', 'akt.sampel_id', '=', 'sampel.id')
            ->join('triwulanan', 'sampel.triwulanan_id', '=', 'triwulanan.id')
            ->leftJoin('users as pelaku', 'akt.user_id', '=', 'pelaku.id')
            ->select(
                'akt.id',
                'akt.sampel_id',
                'sampel.kode_identitas',
                'sampel.nama_kkpengelola',
                'sampel.tanaman',
                'triwulanan.nama_triwulan',
                'triwulanan.tahun',
                'akt.user_id',
                'pelaku.name as pelaku_nama',
                'pelaku.role as pelaku_role',
                'akt.aktivitas',
                'akt.keterangan',
                'akt.created_at'
            );

        // Pembatasan akses berdasarkan role
        if ($user->role === 'petugas') {
            $query->where('sampel.petugas_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('akt.user_id', (int) $request->user_id);
        }

        if ($request->filled('triwulanan_id')) {
            $query->where('sampel.triwulanan_id', (int) $request->triwulanan_id);
        }

        if ($request->filled('sampel_id')) {
            $query->where('akt.sampel_id', (int) $request->sampel_id);
        }

        if ($request->filled('aktivitas')) {
            $query->where('akt.aktivitas', $request->aktivitas);
        }

        $data = $query
            ->orderByDesc('akt.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Riwayat aktivitas sampel berhasil diambil',
            'data'    => $data,
        ]);
    }
}