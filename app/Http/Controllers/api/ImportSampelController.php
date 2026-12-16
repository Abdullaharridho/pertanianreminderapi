<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class ImportSampelController extends Controller
{
    /**
     * Menampilkan riwayat proses import Excel (Admin).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 15);

        $batches = DB::table('import_batches')
            ->join('users', 'import_batches.diimport_oleh', '=', 'users.id')
            ->select(
                'import_batches.id',
                'import_batches.nama_file',
                'import_batches.total_data',
                'import_batches.berhasil',
                'import_batches.gagal',
                'import_batches.keterangan',
                'import_batches.created_at',
                'users.name as diimport_oleh_nama',
                'users.username as diimport_oleh_username'
            )
            ->orderByDesc('import_batches.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Riwayat import berhasil diambil',
            'data'    => $batches,
        ]);
    }

    /**
     * Mengimpor file Excel sheet SAMPEL berdasarkan periode triwulanan_id (Admin).
     */
    public function import(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'triwulanan_id' => 'required|integer|exists:triwulanan,id',
            'file'          => 'required|file|mimes:xlsx,xls|max:10240',
            'keterangan'    => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $triwulananId = (int) $request->triwulanan_id;
        $triwulan = DB::table('triwulanan')->where('id', $triwulananId)->first();

        if ($triwulan->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Periode triwulanan tidak aktif. Pilih triwulan yang berstatus aktif.',
                'errors'  => [
                    'triwulanan_id' => ['Periode triwulanan tidak aktif.'],
                ],
            ], 422);
        }

        $file = $request->file('file');
        $namaFile = $file->getClientOriginalName();

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'File Excel tidak dapat dibaca: ' . $e->getMessage(),
                'errors'  => [],
            ], 422);
        }

        $sheet = $spreadsheet->getSheetByName('SAMPEL');
        if (!$sheet) {
            return response()->json([
                'success' => false,
                'message' => 'Sheet "SAMPEL" tidak ditemukan di dalam file Excel.',
                'errors'  => [
                    'file' => ['Sheet wajib bernama SAMPEL.'],
                ],
            ], 422);
        }

        $rows = $sheet->toArray(null, true, true, false);
        if (count($rows) < 2) {
            return response()->json([
                'success' => false,
                'message' => 'Sheet SAMPEL kosong atau hanya berisi header.',
                'errors'  => [],
            ], 422);
        }

        // Normalisasi header baris pertama (lowercase & trim)
        $rawHeaders = array_shift($rows);
        $headerMap = [];
        foreach ($rawHeaders as $index => $colName) {
            if ($colName !== null) {
                $normalized = strtolower(trim((string) $colName));
                $headerMap[$normalized] = $index;
            }
        }

        // Validasi kolom wajib sesuai struktur Excel SR-3
        $requiredColumns = [
            'kode_identitas',
            'nama_kkpengelola',
            'alamat',
            'segsls',
            'bulan',
            'tanaman',
            'status',
            'nks',
            'status2',
            'mode',
            'ssegsls',
            'hasil_pencacahan',
            'petugas_saat_ini',
        ];

        $missingColumns = array_diff($requiredColumns, array_keys($headerMap));
        if (!empty($missingColumns)) {
            return response()->json([
                'success' => false,
                'message' => 'Format kolom header Excel tidak sesuai.',
                'errors'  => [
                    'missing_columns' => array_values($missingColumns),
                ],
            ], 422);
        }

        $adminId = (int) $request->user()->id;
        $now = now();

        $totalData = 0;
        $berhasil = 0;
        $gagal = 0;
        $petugasBaruDibuat = 0;
        $detailError = [];

        // Cache petugas yang sudah ada di memory agar tidak query berulang
        $existingUsers = DB::table('users')
            ->select('id', 'username', 'no_hp')
            ->get()
            ->keyBy('username')
            ->toArray();

        // Cache kode_identitas yang sudah ada di triwulan ini
        $existingKodeSet = DB::table('sampel')
            ->where('triwulanan_id', $triwulananId)
            ->pluck('kode_identitas')
            ->flip()
            ->toArray();

        DB::beginTransaction();

        try {
            // Buat batch awal agar mendapatkan import_batch_id
            $batchId = DB::table('import_batches')->insertGetId([
                'diimport_oleh' => $adminId,
                'nama_file'     => $namaFile,
                'total_data'    => 0,
                'berhasil'      => 0,
                'gagal'         => 0,
                'keterangan'    => $request->keterangan,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            foreach ($rows as $rowIdx => $row) {
                $excelRowNumber = $rowIdx + 2; // Baris asli di Excel (header = 1)

                $kodeIdentitas = $this->cleanString($row[$headerMap['kode_identitas']] ?? null);

                // Lewati baris yang benar-benar kosong di bagian bawah sheet
                if ($kodeIdentitas === null) {
                    continue;
                }

                $totalData++;

                // 1. Cek duplikasi kode_identitas pada periode triwulan yang sama
                if (isset($existingKodeSet[$kodeIdentitas])) {
                    $gagal++;
                    $detailError[] = "Baris {$excelRowNumber}: kode_identitas '{$kodeIdentitas}' sudah ada pada periode ini (dilewati).";
                    continue;
                }

                // 2. Proses akun petugas dari kolom petugas_saat_ini & no_hp (opsional)
                $rawPetugas = $this->cleanString($row[$headerMap['petugas_saat_ini']] ?? null);
                $rawNoHp = isset($headerMap['no_hp'])
                    ? $this->normalizePhone($row[$headerMap['no_hp']] ?? null)
                    : null;

                $petugasId = null;

                if ($rawPetugas !== null && $rawPetugas !== '-') {
                    $username = strtolower(preg_replace('/\s+/', '', $rawPetugas));

                    if (isset($existingUsers[$username])) {
                        $petugasId = (int) $existingUsers[$username]->id;

                        // Jika user lama belum punya no_hp dan di Excel sekarang ada, perbarui
                        if (empty($existingUsers[$username]->no_hp) && $rawNoHp !== null) {
                            DB::table('users')
                                ->where('id', $petugasId)
                                ->update([
                                    'no_hp'      => $rawNoHp,
                                    'updated_at' => $now,
                                ]);
                            $existingUsers[$username]->no_hp = $rawNoHp;
                        }
                    } else {
                        // Buat akun petugas baru: username huruf kecil, password = username + 3574
                        $newUserId = DB::table('users')->insertGetId([
                            'name'                 => strtoupper($rawPetugas),
                            'username'             => $username,
                            'password'             => Hash::make($username . '3574'),
                            'no_hp'                => $rawNoHp,
                            'role'                 => 'petugas',
                            'is_active'            => true,
                            'must_change_password' => false,
                            'created_at'           => $now,
                            'updated_at'           => $now,
                        ]);

                        $existingUsers[$username] = (object) [
                            'id'       => $newUserId,
                            'username' => $username,
                            'no_hp'    => $rawNoHp,
                        ];

                        $petugasId = $newUserId;
                        $petugasBaruDibuat++;
                    }
                }

                // 3. Parsing tanggal perkiraan panen jika kolomnya ada & valid tanggal
                $perkiraanPanen = null;
                if (isset($headerMap['perkiraan panen'])) {
                    $perkiraanPanen = $this->parseExcelDate($row[$headerMap['perkiraan panen']] ?? null);
                }

                // 4. Simpan ke tabel sampel
                $sampelId = DB::table('sampel')->insertGetId([
                    'triwulanan_id'     => $triwulananId,
                    'petugas_id'        => $petugasId,
                    'import_batch_id'   => $batchId,
                    'kode_identitas'    => $kodeIdentitas,
                    'nama_kkpengelola'  => $this->cleanString($row[$headerMap['nama_kkpengelola']] ?? null),
                    'alamat'            => $this->cleanString($row[$headerMap['alamat']] ?? null),
                    'segsls'            => $this->cleanString($row[$headerMap['segsls']] ?? null),
                    'bulan'             => $this->cleanString($row[$headerMap['bulan']] ?? null),
                    'tanaman'           => $this->cleanString($row[$headerMap['tanaman']] ?? null),
                    'status_sampel'     => $this->cleanString($row[$headerMap['status']] ?? null),
                    'nks'               => $this->cleanString($row[$headerMap['nks']] ?? null),
                    'status2'           => $this->cleanString($row[$headerMap['status2']] ?? null),
                    'mode'              => $this->cleanString($row[$headerMap['mode']] ?? null),
                    'ssegsls'           => $this->cleanString($row[$headerMap['ssegsls']] ?? null),
                    'hasil_pencacahan'  => $this->cleanString($row[$headerMap['hasil_pencacahan']] ?? null),
                    'perkiraan_panen'   => $perkiraanPanen,
                    'status_pencacahan' => 'belum_update_fasih',
                    'selesai_at'        => null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);

                // Catat aktivitas import awal (kolom: keterangan)
                DB::table('aktivitas_sampel')->insert([
                    'sampel_id'  => $sampelId,
                    'user_id'    => $adminId,
                    'aktivitas'  => 'import_sampel',
                    'keterangan' => $petugasId
                        ? "Sampel diimpor dan ditugaskan ke {$rawPetugas}"
                        : 'Sampel diimpor tanpa penugasan petugas',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $existingKodeSet[$kodeIdentitas] = true;
                $berhasil++;
            }

            // Susun ringkasan keterangan batch
            $ringkasan = trim(
                ($request->keterangan ? $request->keterangan . ' | ' : '') .
                "Periode: {$triwulan->nama_triwulan} {$triwulan->tahun}, Akun petugas baru: {$petugasBaruDibuat}"
            );

            if (!empty($detailError)) {
                $ringkasan .= ' | Catatan: ' . implode('; ', array_slice($detailError, 0, 10));
            }

            DB::table('import_batches')
                ->where('id', $batchId)
                ->update([
                    'total_data' => $totalData,
                    'berhasil'   => $berhasil,
                    'gagal'      => $gagal,
                    'keterangan' => $ringkasan,
                    'updated_at' => now(),
                ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Proses import sampel selesai',
                'data'    => [
                    'import_batch_id'     => $batchId,
                    'triwulanan'          => "{$triwulan->nama_triwulan} {$triwulan->tahun}",
                    'nama_file'           => $namaFile,
                    'total_data'          => $totalData,
                    'berhasil'            => $berhasil,
                    'gagal'               => $gagal,
                    'petugas_baru_dibuat' => $petugasBaruDibuat,
                    'detail_error'        => $detailError,
                ],
            ], 201);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memproses import Excel',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizePhone(mixed $value): ?string
    {
        $str = $this->cleanString($value);
        if ($str === null || $str === '-') {
            return null;
        }
        // Hapus spasi, tanda hubung, tanda plus
        $digits = preg_replace('/[^0-9]/', '', $str);
        if ($digits === '') {
            return null;
        }
        // Konversi awalan 08... menjadi 628... agar siap untuk gateway WhatsApp
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }

    private function parseExcelDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }
        $str = trim((string) $value);
        if ($str === '' || $str === '-') {
            return null;
        }
        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}