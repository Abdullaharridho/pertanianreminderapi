<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TriwulananController extends Controller
{
    /**
     * Menampilkan daftar periode triwulanan (Admin & Petugas).
     */
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('triwulanan')
            ->select('id', 'nama_triwulan', 'tahun', 'keterangan', 'status', 'created_at', 'updated_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('tahun')) {
            $query->where('tahun', $request->tahun);
        }

        $data = $query
            ->orderByDesc('tahun')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar triwulanan berhasil diambil',
            'data'    => $data,
        ]);
    }

    /**
     * Menampilkan detail satu periode triwulanan (Admin & Petugas).
     */
    public function show(int $id): JsonResponse
    {
        $triwulan = DB::table('triwulanan')->where('id', $id)->first();

        if (!$triwulan) {
            return response()->json([
                'success' => false,
                'message' => 'Data triwulanan tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail triwulanan berhasil diambil',
            'data'    => $triwulan,
        ]);
    }

    /**
     * Menambah periode triwulanan baru (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $input = $request->all();
        $nama = $input['nama_triwulan'] ?? $input['nama_subround'] ?? $input['subround'] ?? null;
        if ($nama !== null) {
            $input['nama_triwulan'] = $nama;
        }

        $validator = Validator::make($input, [
            'nama_triwulan' => 'required|string|max:20',
            'tahun'         => 'required|integer|digits:4|min:2020|max:2100',
            'keterangan'    => 'nullable|string',
            'status'        => 'nullable|in:aktif,nonaktif',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $namaTriwulan = trim($input['nama_triwulan']);
        $tahun = (int) $request->tahun;

        // Cek keunikan kombinasi nama_triwulan & tahun
        $exists = DB::table('triwulanan')
            ->where('nama_triwulan', $namaTriwulan)
            ->where('tahun', $tahun)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Periode triwulan dan tahun tersebut sudah terdaftar',
                'errors'  => [
                    'nama_triwulan' => ['Kombinasi nama triwulan dan tahun sudah ada.'],
                ],
            ], 422);
        }

        $now = now();
        $id = DB::table('triwulanan')->insertGetId([
            'nama_triwulan' => $namaTriwulan,
            'tahun'         => $tahun,
            'keterangan'    => $request->keterangan,
            'status'        => $request->input('status', 'aktif'),
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $created = DB::table('triwulanan')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Periode triwulanan berhasil ditambahkan',
            'data'    => $created,
        ], 201);
    }

    /**
     * Mengubah data periode triwulanan (Admin).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $triwulan = DB::table('triwulanan')->where('id', $id)->first();

        if (!$triwulan) {
            return response()->json([
                'success' => false,
                'message' => 'Data triwulanan tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $input = $request->all();
        $nama = $input['nama_triwulan'] ?? $input['nama_subround'] ?? $input['subround'] ?? null;
        if ($nama !== null) {
            $input['nama_triwulan'] = $nama;
        }

        $validator = Validator::make($input, [
            'nama_triwulan' => 'required|string|max:20',
            'tahun'         => 'required|integer|digits:4|min:2020|max:2100',
            'keterangan'    => 'nullable|string',
            'status'        => 'required|in:aktif,nonaktif',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $namaTriwulan = trim($input['nama_triwulan']);
        $tahun = (int) $request->tahun;

        $duplicate = DB::table('triwulanan')
            ->where('nama_triwulan', $namaTriwulan)
            ->where('tahun', $tahun)
            ->where('id', '!=', $id)
            ->exists();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'message' => 'Periode triwulan dan tahun tersebut sudah digunakan',
                'errors'  => [
                    'nama_triwulan' => ['Kombinasi nama triwulan dan tahun sudah ada.'],
                ],
            ], 422);
        }

        DB::table('triwulanan')
            ->where('id', $id)
            ->update([
                'nama_triwulan' => $namaTriwulan,
                'tahun'         => $tahun,
                'keterangan'    => $request->keterangan,
                'status'        => $request->status,
                'updated_at'    => now(),
            ]);

        $updated = DB::table('triwulanan')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Periode triwulanan berhasil diperbarui',
            'data'    => $updated,
        ]);
    }

    /**
     * Mengubah status periode triwulanan (aktif / nonaktif) (Admin).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $triwulan = DB::table('triwulanan')->where('id', $id)->first();

        if (!$triwulan) {
            return response()->json([
                'success' => false,
                'message' => 'Data triwulanan tidak ditemukan',
                'errors'  => [],
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:aktif,nonaktif',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::table('triwulanan')
            ->where('id', $id)
            ->update([
                'status'     => $request->status,
                'updated_at' => now(),
            ]);

        $updated = DB::table('triwulanan')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Status triwulanan berhasil diperbarui',
            'data'    => $updated,
        ]);
    }
}