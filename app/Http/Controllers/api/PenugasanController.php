<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PenugasanController extends Controller
{
    /**
     * Menampilkan rekap penugasan per petugas & sampel belum ditugaskan pada triwulan tertentu.
     */
    public function index(Request $request): JsonResponse
    {
        $triwulananId = $request->input('triwulanan_id');

        $petugasQuery = DB::table('users')
            ->where('users.role', 'petugas')
            ->leftJoin('sampel', function ($join) use ($triwulananId) {
                $join->on('users.id', '=', 'sampel.petugas_id');
                if ($triwulananId) {
                    $join->where('sampel.triwulanan_id', '=', (int) $triwulananId);
                }
            })
            ->select(
                'users.id',
                'users.name',
                'users.username',
                'users.no_hp',
                'users.is_active',
                DB::raw('COUNT(sampel.id) as jumlah_ditugaskan'),
                DB::raw("SUM(CASE WHEN sampel.status_pencacahan = 'sudah_update_fasih' THEN 1 ELSE 0 END) as jumlah_selesai")
            )
            ->groupBy('users.id', 'users.name', 'users.username', 'users.no_hp', 'users.is_active')
            ->orderBy('users.name')
            ->get();

        $unassignedQuery = DB::table('sampel')->whereNull('petugas_id');
        if ($triwulananId) {
            $unassignedQuery->where('triwulanan_id', (int) $triwulananId);
        }
        $jumlahBelumDitugaskan = $unassignedQuery->count();

        return response()->json([
            'success' => true,
            'message' => 'Data ringkasan penugasan berhasil diambil',
            'data'    => [
                'jumlah_belum_ditugaskan' => $jumlahBelumDitugaskan,
                'daftar_petugas'          => $petugasQuery,
            ],
        ]);
    }

    /**
     * Menugaskan atau mengubah petugas penanggung jawab pada 1 sampel.
     */
    public function assign(Request $request, int $sampelId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'petugas_id' => 'nullable|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $sampel = DB::table('sampel')->where('id', $sampelId)->first();
        if (!$sampel) {
            return response()->json([
                'success' => false,
                'message' => 'Data sampel tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $newPetugasId = $request->petugas_id !== null ? (int) $request->petugas_id : null;
        $newPetugas = null;

        if ($newPetugasId !== null) {
            $newPetugas = DB::table('users')
                ->where('id', $newPetugasId)
                ->where('role', 'petugas')
                ->first();

            if (!$newPetugas) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengguna yang dipilih bukan akun petugas',
                    'errors'  => [
                        'petugas_id' => ['Target penugasan harus ber-role petugas.'],
                    ],
                ], 422);
            }

            if (!$newPetugas->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun petugas tidak aktif',
                    'errors'  => [
                        'petugas_id' => ['Tidak dapat menugaskan sampel ke petugas nonaktif.'],
                    ],
                ], 422);
            }
        }

        if ((int) $sampel->petugas_id === (int) $newPetugasId) {
            return response()->json([
                'success' => true,
                'message' => 'Tidak ada perubahan penugasan petugas',
                'data'    => $sampel,
            ]);
        }

        $oldPetugas = $sampel->petugas_id
            ? DB::table('users')->where('id', $sampel->petugas_id)->first()
            : null;

        $adminId = (int) $request->user()->id;
        $now = now();

        DB::beginTransaction();

        try {
            DB::table('sampel')
                ->where('id', $sampelId)
                ->update([
                    'petugas_id' => $newPetugasId,
                    'updated_at' => $now,
                ]);

            // Alihkan penerima notifikasi WA yang masih pending ke petugas baru (jika ada)
            if ($newPetugasId !== null) {
                DB::table('notifikasi')
                    ->where('sampel_id', $sampelId)
                    ->where('status', 'pending')
                    ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
                    ->update([
                        'user_id'    => $newPetugasId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('notifikasi')
                    ->where('sampel_id', $sampelId)
                    ->where('status', 'pending')
                    ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
                    ->update([
                        'status'           => 'cancelled',
                        'response_gateway' => 'Dibatalkan karena penugasan petugas dilepas admin',
                        'updated_at'       => $now,
                    ]);
            }

            $namaLama = $oldPetugas ? $oldPetugas->name : 'Belum ditugaskan';
            $namaBaru = $newPetugas ? $newPetugas->name : 'Dilepas (Belum ditugaskan)';

            DB::table('aktivitas_sampel')->insert([
                'sampel_id'  => $sampelId,
                'user_id'    => $adminId,
                'aktivitas'  => 'ubah_penugasan',
                'keterangan' => "Penugasan diubah dari [{$namaLama}] ke [{$namaBaru}]",
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::commit();

            $updatedSampel = DB::table('sampel')->where('id', $sampelId)->first();

            return response()->json([
                'success' => true,
                'message' => 'Penugasan sampel berhasil diperbarui',
                'data'    => $updatedSampel,
            ]);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui penugasan sampel',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }

    /**
     * Menugaskan banyak sampel sekaligus ke satu petugas (Bulk Assign).
     */
    public function assignBulk(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'petugas_id'   => 'required|integer|exists:users,id',
            'sampel_ids'   => 'required|array|min:1',
            'sampel_ids.*' => 'required|integer|exists:sampel,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $petugasId = (int) $request->petugas_id;
        $petugas = DB::table('users')
            ->where('id', $petugasId)
            ->where('role', 'petugas')
            ->first();

        if (!$petugas || !$petugas->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Petugas tidak valid atau dalam status nonaktif',
                'errors'  => [
                    'petugas_id' => ['Petugas harus aktif dan ber-role petugas.'],
                ],
            ], 422);
        }

        $sampelIds = array_values(array_unique(array_map('intval', $request->sampel_ids)));
        $adminId = (int) $request->user()->id;
        $now = now();

        DB::beginTransaction();

        try {
            $sampelList = DB::table('sampel')
                ->whereIn('id', $sampelIds)
                ->select('id', 'petugas_id')
                ->get();

            DB::table('sampel')
                ->whereIn('id', $sampelIds)
                ->update([
                    'petugas_id' => $petugasId,
                    'updated_at' => $now,
                ]);

            DB::table('notifikasi')
                ->whereIn('sampel_id', $sampelIds)
                ->where('status', 'pending')
                ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
                ->update([
                    'user_id'    => $petugasId,
                    'updated_at' => $now,
                ]);

            $logRows = [];
            foreach ($sampelList as $item) {
                $logRows[] = [
                    'sampel_id'  => $item->id,
                    'user_id'    => $adminId,
                    'aktivitas'  => 'ubah_penugasan',
                    'keterangan' => "Sampel ditugaskan secara massal ke [{$petugas->name}]",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($logRows)) {
                DB::table('aktivitas_sampel')->insert($logRows);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($sampelList) . " sampel berhasil ditugaskan ke {$petugas->name}",
                'data'    => [
                    'petugas_id'      => $petugasId,
                    'nama_petugas'    => $petugas->name,
                    'jumlah_diupdate' => count($sampelList),
                ],
            ]);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal melakukan penugasan massal',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }
}