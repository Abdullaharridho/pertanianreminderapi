<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RiwayatPanenController extends Controller
{
    /**
     * Menampilkan daftar riwayat perubahan tanggal perkiraan panen (Admin: semua, Petugas: miliknya).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min((int) $request->input('per_page', 20), 100);

        $query = DB::table('riwayat_perkiraan_panen as rpp')
            ->join('sampel', 'rpp.sampel_id', '=', 'sampel.id')
            ->join('triwulanan', 'sampel.triwulanan_id', '=', 'triwulanan.id')
            ->join('users as pengubah', 'rpp.diubah_oleh', '=', 'pengubah.id')
            ->select(
                'rpp.id',
                'rpp.sampel_id',
                'sampel.kode_identitas',
                'sampel.nama_kkpengelola',
                'sampel.tanaman',
                'triwulanan.nama_triwulan',
                'triwulanan.tahun',
                'rpp.tanggal_sebelumnya',
                'rpp.tanggal_baru',
                'rpp.alasan_perubahan',
                'rpp.created_at',
                'pengubah.id as diubah_oleh_id',
                'pengubah.name as diubah_oleh_nama',
                'pengubah.role as diubah_oleh_role'
            );

        if ($user->role === 'petugas') {
            $query->where('sampel.petugas_id', $user->id);
        } elseif ($request->filled('petugas_id')) {
            $query->where('sampel.petugas_id', (int) $request->petugas_id);
        }

        if ($request->filled('triwulanan_id')) {
            $query->where('sampel.triwulanan_id', (int) $request->triwulanan_id);
        }

        if ($request->filled('sampel_id')) {
            $query->where('rpp.sampel_id', (int) $request->sampel_id);
        }

        $data = $query
            ->orderByDesc('rpp.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Riwayat perkiraan panen berhasil diambil',
            'data'    => $data,
        ]);
    }

    /**
     * Menampilkan riwayat perubahan tanggal perkiraan panen pada 1 sampel tertentu.
     */
    public function bySampel(Request $request, int $sampelId): JsonResponse
    {
        $user = $request->user();

        $sampel = DB::table('sampel')
            ->where('id', $sampelId)
            ->select('id', 'petugas_id', 'kode_identitas', 'nama_kkpengelola', 'perkiraan_panen')
            ->first();

        if (!$sampel) {
            return response()->json([
                'success' => false,
                'message' => 'Data sampel tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        if ($user->role === 'petugas' && (int) $sampel->petugas_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Sampel ini bukan penugasan Anda.',
                'errors'  => [],
            ], 403);
        }

        $riwayat = DB::table('riwayat_perkiraan_panen as rpp')
            ->join('users as pengubah', 'rpp.diubah_oleh', '=', 'pengubah.id')
            ->where('rpp.sampel_id', $sampelId)
            ->select(
                'rpp.id',
                'rpp.tanggal_sebelumnya',
                'rpp.tanggal_baru',
                'rpp.alasan_perubahan',
                'rpp.created_at',
                'pengubah.name as diubah_oleh_nama',
                'pengubah.role as diubah_oleh_role'
            )
            ->orderByDesc('rpp.id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Riwayat perkiraan panen sampel berhasil diambil',
            'data'    => [
                'sampel'  => $sampel,
                'riwayat' => $riwayat,
            ],
        ]);
    }
}