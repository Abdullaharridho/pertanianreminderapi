<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NotifikasiJadwalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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

    /**
     * Menambah satu kegiatan/sampel secara manual (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nama_petugas'    => 'required|string|max:100',
            'divisi'          => 'nullable|string|max:255',
            'judul_kegiatan'  => 'required|string|max:255',
            'triwulanan_id'   => 'nullable|integer|exists:triwulanan,id',
            'kode_identitas'  => 'nullable|string|max:50',
            'perkiraan_panen' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $now = now();
        $triwulananId = $request->input('triwulanan_id');
        if (!$triwulananId) {
            $activeTriwulan = DB::table('triwulanan')
                ->where('status', 'aktif')
                ->orderByDesc('id')
                ->first();

            if (!$activeTriwulan) {
                $quarterNum = (int) ceil($now->month / 3);
                $roman = match ($quarterNum) {
                    1 => 'I',
                    2 => 'II',
                    3 => 'III',
                    default => 'IV',
                };
                $triwulananId = DB::table('triwulanan')->insertGetId([
                    'nama_triwulan' => "Triwulan {$roman}",
                    'tahun'         => (int) $now->year,
                    'keterangan'    => 'Dibuat otomatis saat input sampel',
                    'status'        => 'aktif',
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            } else {
                $triwulananId = $activeTriwulan->id;
            }
        }

        $namaPetugas = trim($request->nama_petugas);
        $petugas = DB::table('users')
            ->whereRaw('LOWER(name) = ?', [strtolower($namaPetugas)])
            ->first();

        if (!$petugas) {
            $baseUsername = Str::slug($namaPetugas, '') ?: 'petugas';
            $username = $baseUsername;
            $suffix = 1;
            while (DB::table('users')->where('username', $username)->exists()) {
                $username = $baseUsername . $suffix++;
            }

            $petugasId = DB::table('users')->insertGetId([
                'name'                 => strtoupper($namaPetugas),
                'username'             => $username,
                'email'                => $username . '@bps3574.local',
                'role'                 => 'petugas',
                'password'             => Hash::make($username . '3574'),
                'is_active'            => true,
                'must_change_password' => false,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        } else {
            $petugasId = $petugas->id;
        }

        $kodeIdentitas = $request->input('kode_identitas') ?: ('MAN-' . $now->format('YmdHis') . '-' . rand(100, 999));

        $id = DB::table('sampel')->insertGetId([
            'triwulanan_id'     => $triwulananId,
            'petugas_id'        => $petugasId,
            'kode_identitas'    => $kodeIdentitas,
            'nama_kkpengelola'  => $request->judul_kegiatan,
            'alamat'            => $request->input('divisi', 'Umum'),
            'tanaman'           => $request->judul_kegiatan,
            'status_sampel'     => 'UTAMA',
            'perkiraan_panen'   => $request->input('perkiraan_panen'),
            'status_pencacahan' => 'belum_update_fasih',
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        $created = DB::table('sampel')
            ->leftJoin('users as petugas', 'sampel.petugas_id', '=', 'petugas.id')
            ->select('sampel.*', 'petugas.name as nama_petugas')
            ->where('sampel.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Kegiatan berhasil disimpan ke tabel sampel',
            'data'    => $created,
        ], 201);
    }

    /**
     * Memperbarui tanggal perkiraan panen & menjadwalkan ulang notifikasi WA (H-7, H-3, H-1, H-0).
     */
    public function updatePerkiraanPanen(
        Request $request,
        int $id,
        NotifikasiJadwalService $jadwalService
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'perkiraan_panen' => 'required|date',
            'alasan'          => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Format tanggal perkiraan panen harus YYYY-MM-DD',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $sampel = DB::table('sampel')->where('id', $id)->first();
        if (!$sampel) {
            return response()->json(['success' => false, 'message' => 'Sampel tidak ditemukan'], 404);
        }
        if ($user->role === 'petugas' && (int) $sampel->petugas_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak'], 403);
        }
        if ($sampel->status_pencacahan === 'sudah_update_fasih') {
            return response()->json(['success' => false, 'message' => 'Sampel sudah selesai dan terkunci'], 422);
        }

        $now = now();
        $tanggalBaru = $request->perkiraan_panen;

        DB::table('sampel')->where('id', $id)->update([
            'perkiraan_panen' => $tanggalBaru,
            'updated_at'      => $now,
        ]);

        DB::table('riwayat_perkiraan_panen')->insert([
            'sampel_id'          => $id,
            'diubah_oleh'        => $user->id,
            'tanggal_sebelumnya' => $sampel->perkiraan_panen,
            'tanggal_baru'       => $tanggalBaru,
            'alasan_perubahan'   => $request->input('alasan'),
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);

        $penerimaId = (int) ($sampel->petugas_id ?: $user->id);
        $jumlahJadwal = $jadwalService->jadwalkanUlangPanen($sampel, $tanggalBaru, $penerimaId);

        DB::table('aktivitas_sampel')->insert([
            'sampel_id'  => $id,
            'user_id'    => $user->id,
            'aktivitas'  => 'update_perkiraan_panen',
            'keterangan' => "Perkiraan panen diatur ke {$tanggalBaru} ({$jumlahJadwal} jadwal WA aktif)",
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Perkiraan panen disimpan ({$jumlahJadwal} jadwal WA H-7/H-3/H-1/Hari H aktif)",
        ]);
    }
}