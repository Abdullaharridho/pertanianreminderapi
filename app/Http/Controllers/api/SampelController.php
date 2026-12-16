<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SampelController extends Controller
{
    /**
     * Menampilkan daftar sampel sesuai hak akses pengguna (Admin: semua, Petugas: miliknya saja).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min((int) $request->input('per_page', 20), 100);

        $query = DB::table('sampel')
            ->join('triwulanan', 'sampel.triwulanan_id', '=', 'triwulanan.id')
            ->leftJoin('users as petugas', 'sampel.petugas_id', '=', 'petugas.id')
            ->select(
                'sampel.id',
                'sampel.triwulanan_id',
                'triwulanan.nama_triwulan',
                'triwulanan.tahun',
                'sampel.petugas_id',
                'petugas.name as nama_petugas',
                'petugas.username as username_petugas',
                'petugas.no_hp as no_hp_petugas',
                'sampel.kode_identitas',
                'sampel.nama_kkpengelola',
                'sampel.alamat',
                'sampel.segsls',
                'sampel.ssegsls',
                'sampel.bulan',
                'sampel.tanaman',
                'sampel.status_sampel',
                'sampel.nks',
                'sampel.status2',
                'sampel.mode',
                'sampel.hasil_pencacahan',
                'sampel.perkiraan_panen',
                'sampel.status_pencacahan',
                'sampel.selesai_at',
                'sampel.updated_at'
            );

        // Pembatasan akses wajib di backend
        if ($user->role === 'petugas') {
            $query->where('sampel.petugas_id', $user->id);
        } else {
            // Filter khusus Admin berdasarkan petugas
            if ($request->filled('petugas_id')) {
                if ($request->petugas_id === 'unassigned' || $request->petugas_id === 'null') {
                    $query->whereNull('sampel.petugas_id');
                } else {
                    $query->where('sampel.petugas_id', (int) $request->petugas_id);
                }
            } elseif ($request->boolean('unassigned')) {
                $query->whereNull('sampel.petugas_id');
            }
        }

        // Filter umum (Admin & Petugas)
        if ($request->filled('triwulanan_id')) {
            $query->where('sampel.triwulanan_id', (int) $request->triwulanan_id);
        }

        if ($request->filled('status_pencacahan')) {
            $query->where('sampel.status_pencacahan', $request->status_pencacahan);
        }

        if ($request->filled('tanaman')) {
            $query->where('sampel.tanaman', $request->tanaman);
        }

        if ($request->filled('bulan')) {
            $query->where('sampel.bulan', $request->bulan);
        }

        if ($request->filled('status_sampel')) {
            $query->where('sampel.status_sampel', $request->status_sampel);
        }

        if ($request->filled('belum_isi_panen') && $request->boolean('belum_isi_panen')) {
            $query->whereNull('sampel.perkiraan_panen');
        }

        if ($request->filled('search')) {
            $search = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('sampel.kode_identitas', 'like', $search)
                  ->orWhere('sampel.nama_kkpengelola', 'like', $search)
                  ->orWhere('sampel.alamat', 'like', $search)
                  ->orWhere('sampel.nks', 'like', $search);
            });
        }

        $data = $query
            ->orderByRaw('CASE WHEN sampel.perkiraan_panen IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sampel.perkiraan_panen')
            ->orderBy('sampel.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar sampel berhasil diambil',
            'data'    => $data,
        ]);
    }

    /**
     * Menampilkan detail satu sampel beserta riwayat panen dan log aktivitasnya.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $sampel = DB::table('sampel')
            ->join('triwulanan', 'sampel.triwulanan_id', '=', 'triwulanan.id')
            ->leftJoin('users as petugas', 'sampel.petugas_id', '=', 'petugas.id')
            ->leftJoin('import_batches', 'sampel.import_batch_id', '=', 'import_batches.id')
            ->where('sampel.id', $id)
            ->select(
                'sampel.*',
                'triwulanan.nama_triwulan',
                'triwulanan.tahun',
                'petugas.name as nama_petugas',
                'petugas.username as username_petugas',
                'petugas.no_hp as no_hp_petugas',
                'import_batches.nama_file as sumber_file_import'
            )
            ->first();

        if (!$sampel) {
            return response()->json([
                'success' => false,
                'message' => 'Data sampel tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        // Cegah IDOR: Petugas dilarang melihat sampel milik petugas lain
        if ($user->role === 'petugas' && (int) $sampel->petugas_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Sampel ini bukan penugasan Anda.',
                'errors'  => [],
            ], 403);
        }

        $riwayatPanen = DB::table('riwayat_perkiraan_panen')
            ->join('users', 'riwayat_perkiraan_panen.diubah_oleh', '=', 'users.id')
            ->where('riwayat_perkiraan_panen.sampel_id', $id)
            ->select(
                'riwayat_perkiraan_panen.id',
                'riwayat_perkiraan_panen.tanggal_sebelumnya',
                'riwayat_perkiraan_panen.tanggal_baru',
                'riwayat_perkiraan_panen.alasan_perubahan',
                'riwayat_perkiraan_panen.created_at',
                'users.name as diubah_oleh_nama',
                'users.role as diubah_oleh_role'
            )
            ->orderByDesc('riwayat_perkiraan_panen.id')
            ->get();

        $aktivitas = DB::table('aktivitas_sampel')
            ->leftJoin('users', 'aktivitas_sampel.user_id', '=', 'users.id')
            ->where('aktivitas_sampel.sampel_id', $id)
            ->select(
                'aktivitas_sampel.id',
                'aktivitas_sampel.aktivitas',
                'aktivitas_sampel.keterangan',
                'aktivitas_sampel.created_at',
                'users.name as pelaku_nama',
                'users.role as pelaku_role'
            )
            ->orderByDesc('aktivitas_sampel.id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail sampel berhasil diambil',
            'data'    => [
                'sampel'        => $sampel,
                'riwayat_panen' => $riwayatPanen,
                'aktivitas'     => $aktivitas,
            ],
        ]);
    }
}