<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NotifikasiJadwalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PerkiraanPanenController extends Controller
{
    public function __construct(
        private readonly NotifikasiJadwalService $notifikasiService
    ) {}

    /**
     * Menampilkan informasi perkiraan panen & jadwal notifikasi pada satu sampel.
     */
    public function show(Request $request, int $sampelId): JsonResponse
    {
        $user = $request->user();

        $sampel = DB::table('sampel')
            ->where('id', $sampelId)
            ->select(
                'id',
                'triwulanan_id',
                'petugas_id',
                'kode_identitas',
                'nama_kkpengelola',
                'tanaman',
                'perkiraan_panen',
                'status_pencacahan',
                'selesai_at'
            )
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

        $jadwalNotifikasi = DB::table('notifikasi')
            ->where('sampel_id', $sampelId)
            ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
            ->select('id', 'jenis_notifikasi', 'jadwal_kirim', 'terkirim_at', 'status')
            ->orderBy('jadwal_kirim')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data perkiraan panen berhasil diambil',
            'data'    => [
                'sampel'            => $sampel,
                'jadwal_notifikasi' => $jadwalNotifikasi,
            ],
        ]);
    }

    /**
     * Menyimpan atau memperbarui tanggal perkiraan panen (Petugas pemilik sampel).
     */
    public function update(Request $request, int $sampelId): JsonResponse
    {
        $user = $request->user();

        $sampel = DB::table('sampel')->where('id', $sampelId)->first();
        if (!$sampel) {
            return response()->json([
                'success' => false,
                'message' => 'Data sampel tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        // Validasi kepemilikan sampel (anti-IDOR)
        if ((int) $sampel->petugas_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda hanya dapat mengubah sampel milik Anda sendiri.',
                'errors'  => [],
            ], 403);
        }

        // Sampel yang sudah selesai dikonfirmasi FASIH tidak boleh diubah lagi
        if ($sampel->status_pencacahan === 'sudah_update_fasih') {
            return response()->json([
                'success' => false,
                'message' => 'Sampel sudah dikonfirmasi selesai di FASIH dan tidak dapat diubah lagi.',
                'errors'  => [
                    'status_pencacahan' => ['Sampel sudah terkunci.'],
                ],
            ], 422);
        }

        // Alasan perubahan wajib diisi jika sebelumnya sudah pernah mengisi tanggal
        $isPerubahan = $sampel->perkiraan_panen !== null;

        $validator = Validator::make($request->all(), [
            'perkiraan_panen'  => 'required|date_format:Y-m-d',
            'alasan_perubahan' => $isPerubahan ? 'required|string|max:500' : 'nullable|string|max:500',
        ], [
            'perkiraan_panen.required'    => 'Tanggal perkiraan panen wajib diisi.',
            'perkiraan_panen.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'alasan_perubahan.required'   => 'Alasan perubahan wajib diisi karena tanggal panen diubah.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $tanggalBaru = $request->perkiraan_panen;
        $tanggalSebelumnya = $sampel->perkiraan_panen;

        if ($tanggalSebelumnya === $tanggalBaru) {
            return response()->json([
                'success' => true,
                'message' => 'Tanggal perkiraan panen sama dengan data sebelumnya',
                'data'    => $sampel,
            ]);
        }

        $now = now();

        DB::beginTransaction();

        try {
            // 1. Update tanggal perkiraan_panen pada tabel sampel
            DB::table('sampel')
                ->where('id', $sampelId)
                ->update([
                    'perkiraan_panen' => $tanggalBaru,
                    'updated_at'      => $now,
                ]);

            // 2. Simpan histori ke riwayat_perkiraan_panen
            DB::table('riwayat_perkiraan_panen')->insert([
                'sampel_id'          => $sampelId,
                'tanggal_sebelumnya' => $tanggalSebelumnya,
                'tanggal_baru'       => $tanggalBaru,
                'diubah_oleh'        => $user->id,
                'alasan_perubahan'   => $request->alasan_perubahan,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);

            // 3. Jadwalkan ulang notifikasi WhatsApp (H-7, H-3, H-1, H-0)
            $jumlahJadwal = $this->notifikasiService->jadwalkanUlangPanen(
                $sampel,
                $tanggalBaru,
                (int) $user->id
            );

            // 4. Catat ke tabel aktivitas_sampel
            $keteranganAktivitas = $tanggalSebelumnya
                ? "Mengubah perkiraan panen dari {$tanggalSebelumnya} menjadi {$tanggalBaru}" .
                  ($request->alasan_perubahan ? " (Alasan: {$request->alasan_perubahan})" : '')
                : "Mengisi perkiraan panen perdana pada tanggal {$tanggalBaru}";

            DB::table('aktivitas_sampel')->insert([
                'sampel_id'  => $sampelId,
                'user_id'    => $user->id,
                'aktivitas'  => $tanggalSebelumnya ? 'ubah_perkiraan_panen' : 'isi_perkiraan_panen',
                'keterangan' => $keteranganAktivitas,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::commit();

            $updatedSampel = DB::table('sampel')->where('id', $sampelId)->first();

            return response()->json([
                'success' => true,
                'message' => 'Tanggal perkiraan panen berhasil disimpan',
                'data'    => [
                    'sampel'                 => $updatedSampel,
                    'notifikasi_dijadwalkan' => $jumlahJadwal,
                ],
            ]);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan perkiraan panen',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }
}