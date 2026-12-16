<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class PetugasController extends Controller
{
    /**
     * Menampilkan daftar seluruh petugas beserta ringkasan jumlah sampel.
     */
    public function index(Request $request): JsonResponse
    {
        $triwulananId = $request->input('triwulanan_id');

        $query = DB::table('users')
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
                'users.must_change_password',
                'users.created_at',
                DB::raw('COUNT(sampel.id) as total_sampel'),
                DB::raw("SUM(CASE WHEN sampel.status_pencacahan = 'sudah_update_fasih' THEN 1 ELSE 0 END) as sampel_selesai"),
                DB::raw("SUM(CASE WHEN sampel.status_pencacahan = 'belum_update_fasih' THEN 1 ELSE 0 END) as sampel_belum_selesai")
            )
            ->groupBy(
                'users.id',
                'users.name',
                'users.username',
                'users.no_hp',
                'users.is_active',
                'users.must_change_password',
                'users.created_at'
            );

        if ($request->filled('search')) {
            $search = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', $search)
                  ->orWhere('users.username', 'like', $search)
                  ->orWhere('users.no_hp', 'like', $search);
            });
        }

        if ($request->filled('is_active')) {
            $query->where('users.is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        $petugas = $query->orderBy('users.name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar petugas berhasil diambil',
            'data'    => $petugas,
        ]);
    }

    /**
     * Menampilkan detail satu petugas.
     */
    public function show(int $id): JsonResponse
    {
        $petugas = DB::table('users')
            ->where('id', $id)
            ->where('role', 'petugas')
            ->select(
                'id',
                'name',
                'username',
                'no_hp',
                'role',
                'is_active',
                'must_change_password',
                'created_at',
                'updated_at'
            )
            ->first();

        if (!$petugas) {
            return response()->json([
                'success' => false,
                'message' => 'Data petugas tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $ringkasanSampel = DB::table('sampel')
            ->where('petugas_id', $id)
            ->select(
                DB::raw('COUNT(*) as total_sampel'),
                DB::raw("SUM(CASE WHEN status_pencacahan = 'sudah_update_fasih' THEN 1 ELSE 0 END) as selesai"),
                DB::raw("SUM(CASE WHEN status_pencacahan = 'belum_update_fasih' THEN 1 ELSE 0 END) as belum_selesai")
            )
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Detail petugas berhasil diambil',
            'data'    => [
                'petugas'          => $petugas,
                'ringkasan_sampel' => $ringkasanSampel,
            ],
        ]);
    }

    /**
     * Menambah akun petugas baru secara manual oleh Admin.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'  => 'required|string|max:255',
            'no_hp' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nama = strtoupper(trim($request->name));
        $username = strtolower(preg_replace('/\s+/', '', $nama));

        $exists = DB::table('users')->where('username', $username)->exists();
        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Username petugas sudah terdaftar',
                'errors'  => [
                    'name' => ["Akun dengan username '{$username}' sudah ada."],
                ],
            ], 422);
        }

        $now = now();
        $id = DB::table('users')->insertGetId([
            'name'                 => $nama,
            'username'             => $username,
            'password'             => Hash::make($username . '3574'),
            'no_hp'                => $this->normalizePhone($request->no_hp),
            'role'                 => 'petugas',
            'is_active'            => true,
            'must_change_password' => false,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        $created = DB::table('users')
            ->where('id', $id)
            ->select('id', 'name', 'username', 'no_hp', 'role', 'is_active', 'must_change_password', 'created_at')
            ->first();

        return response()->json([
            'success' => true,
            'message' => "Akun petugas berhasil dibuat (password awal: {$username}3574)",
            'data'    => $created,
        ], 201);
    }

    /**
     * Mengubah data petugas (nama dan nomor HP WhatsApp).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $petugas = DB::table('users')
            ->where('id', $id)
            ->where('role', 'petugas')
            ->first();

        if (!$petugas) {
            return response()->json([
                'success' => false,
                'message' => 'Data petugas tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'  => 'required|string|max:255',
            'no_hp' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::table('users')
            ->where('id', $id)
            ->update([
                'name'       => strtoupper(trim($request->name)),
                'no_hp'      => $this->normalizePhone($request->no_hp),
                'updated_at' => now(),
            ]);

        $updated = DB::table('users')
            ->where('id', $id)
            ->select('id', 'name', 'username', 'no_hp', 'role', 'is_active', 'must_change_password', 'updated_at')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Data petugas berhasil diperbarui',
            'data'    => $updated,
        ]);
    }

    /**
     * Mengaktifkan atau menonaktifkan akun petugas.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $petugas = DB::table('users')
            ->where('id', $id)
            ->where('role', 'petugas')
            ->first();

        if (!$petugas) {
            return response()->json([
                'success' => false,
                'message' => 'Data petugas tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'is_active' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $isActive = (bool) $request->is_active;

        DB::table('users')
            ->where('id', $id)
            ->update([
                'is_active'  => $isActive,
                'updated_at' => now(),
            ]);

        // Jika dinonaktifkan, cabut seluruh token Sanctum aktif milik petugas tersebut
        if (!$isActive) {
            DB::table('personal_access_tokens')
                ->where('tokenable_id', $id)
                ->delete();
        }

        return response()->json([
            'success' => true,
            'message' => $isActive ? 'Akun petugas diaktifkan' : 'Akun petugas dinonaktifkan',
            'data'    => [
                'id'        => $id,
                'username'  => $petugas->username,
                'is_active' => $isActive,
            ],
        ]);
    }

    /**
     * Mereset password petugas kembali ke format default (<username>3574).
     */
    public function resetPassword(int $id): JsonResponse
    {
        $petugas = DB::table('users')
            ->where('id', $id)
            ->where('role', 'petugas')
            ->first();

        if (!$petugas) {
            return response()->json([
                'success' => false,
                'message' => 'Data petugas tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $defaultPassword = $petugas->username . '3574';

        DB::table('users')
            ->where('id', $id)
            ->update([
                'password'             => Hash::make($defaultPassword),
                'must_change_password' => false,
                'updated_at'           => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => "Password petugas berhasil direset ke '{$defaultPassword}'",
            'data'    => [
                'id'       => $id,
                'username' => $petugas->username,
            ],
        ]);
    }

    private function normalizePhone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', trim($value));
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }
}