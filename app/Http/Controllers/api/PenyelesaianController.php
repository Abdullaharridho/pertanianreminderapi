<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PenyelesaianController extends Controller
{
    /**
     * Konfirmasi penyelesaian update FASIH oleh Petugas pemilik sampel.
     */
    public function store(Request $request, int $sampelId): JsonResponse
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
                'message' => 'Akses ditolak. Sampel ini bukan penugasan Anda.',
                'errors'  => [],
            ], 403);
        }

        // Cegah konfirmasi ganda
        if ($sampel->status_pencacahan === 'sudah_update_fasih') {
            return response()->json([
                'success' => false,
                'message' => 'Sampel ini sudah dikonfirmasi selesai sebelumnya.',
                'errors'  => [
                    'status_pencacahan' => ['Sampel sudah berstatus sudah_update_fasih.'],
                ],
            ], 422);
        }

        // Wajib sudah mengisi perkiraan_panen sebelum konfirmasi selesai
        if ($sampel->perkiraan_panen === null) {
            return response()->json([
                'success' => false,
                'message' => 'Isi tanggal perkiraan panen terlebih dahulu sebelum mengonfirmasi selesai.',
                'errors'  => [
                    'perkiraan_panen' => ['Tanggal perkiraan panen masih kosong.'],
                ],
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'hasil_pencacahan' => 'nullable|string|max:50',
            'catatan'          => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $now = now();
        $catatan = $request->filled('catatan') ? trim($request->catatan) : null;
        $hasilPencacahan = $request->filled('hasil_pencacahan')
            ? trim($request->hasil_pencacahan)
            : ($catatan !== null ? mb_substr($catatan, 0, 50) : null);

        DB::beginTransaction();

        try {
            // 1. Update status sampel, hasil pencacahan & kunci dengan selesai_at
            $updateData = [
                'status_pencacahan' => 'sudah_update_fasih',
                'selesai_at'        => $now,
                'updated_at'        => $now,
            ];
            if ($hasilPencacahan !== null) {
                $updateData['hasil_pencacahan'] = $hasilPencacahan;
            }
            DB::table('sampel')
                ->where('id', $sampelId)
                ->update($updateData);

            // 2. Batalkan sisa notifikasi pengingat panen yang masih pending
            $dibatalkan = DB::table('notifikasi')
                ->where('sampel_id', $sampelId)
                ->where('status', 'pending')
                ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
                ->update([
                    'status'           => 'cancelled',
                    'response_gateway' => 'Dibatalkan otomatis karena sampel telah dikonfirmasi selesai update FASIH',
                    'updated_at'       => $now,
                ]);

            // 3. Buat notifikasi selesai untuk seluruh Admin yang aktif
            $adminList = DB::table('users')
                ->where('role', 'admin')
                ->where('is_active', true)
                ->select('id')
                ->get();

            $pesanAdmin = "[LAPORAN SELESAI UBINAN SR-3]\n"
                . "Petugas {$user->name} telah menyelesaikan pencacahan & update FASIH untuk sampel:\n"
                . "• Kode: {$sampel->kode_identitas}\n"
                . "• Pengelola: {$sampel->nama_kkpengelola} ({$sampel->tanaman})\n"
                . "• Waktu Konfirmasi: {$now->format('d-m-Y H:i')} WIB"
                . ($catatan ? "\n• Catatan: {$catatan}" : '');

            $notifRows = [];
            foreach ($adminList as $admin) {
                $notifRows[] = [
                    'sampel_id'        => $sampelId,
                    'user_id'          => $admin->id,
                    'jenis_notifikasi' => 'selesai',
                    'pesan'            => $pesanAdmin,
                    'jadwal_kirim'     => $now->format('Y-m-d H:i:s'),
                    'terkirim_at'      => null,
                    'status'           => 'pending',
                    'response_gateway' => null,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];
            }

            if (!empty($notifRows)) {
                DB::table('notifikasi')->insert($notifRows);
            }

            // 4. Catat jejak aktivitas penyelesaian
            DB::table('aktivitas_sampel')->insert([
                'sampel_id'  => $sampelId,
                'user_id'    => $user->id,
                'aktivitas'  => 'konfirmasi_selesai',
                'keterangan' => 'Petugas mengonfirmasi sudah update FASIH'
                    . ($catatan ? " (Catatan: {$catatan})" : ''),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::commit();

            $updatedSampel = DB::table('sampel')->where('id', $sampelId)->first();

            return response()->json([
                'success' => true,
                'message' => 'Sampel berhasil dikonfirmasi selesai update FASIH',
                'data'    => [
                    'sampel'                => $updatedSampel,
                    'pengingat_dibatalkan'  => $dibatalkan,
                    'notifikasi_admin_baru' => count($notifRows),
                ],
            ]);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan konfirmasi penyelesaian sampel',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }
}