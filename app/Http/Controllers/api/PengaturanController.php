<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PengaturanController extends Controller
{
    /**
     * Daftar key pengaturan bawaan beserta nilai default-nya.
     */
    private const DEFAULT_SETTINGS = [
        'jam_kirim_wa'     => '07:30:00',
        'wa_aktif'         => '1',
      
    ];

    /**
     * Menampilkan seluruh konfigurasi pengaturan sistem.
     */
    public function index(): JsonResponse
    {
        $rows = DB::table('pengaturan')
            ->select('id', 'key', 'value', 'updated_at')
            ->get()
            ->keyBy('key');

        $result = [];
        foreach (self::DEFAULT_SETTINGS as $key => $defaultVal) {
            $result[$key] = isset($rows[$key]) ? $rows[$key]->value : $defaultVal;
        }

        // Sertakan juga key tambahan lain jika sudah tersimpan di DB
        foreach ($rows as $key => $row) {
            if (!array_key_exists($key, $result)) {
                $result[$key] = $row->value;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan sistem berhasil diambil',
            'data'    => [
                'settings' => $result,
                'items'    => $rows->values(),
            ],
        ]);
    }

    /**
     * Menyimpan atau memperbarui pengaturan sistem secara batch (Admin).
     */
    public function update(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'settings'              => 'required|array|min:1',
            'settings.jam_kirim_wa' => 'sometimes|required|date_format:H:i:s',
            'settings.wa_aktif'     => 'sometimes|required|in:0,1,true,false',
        ], [
            'settings.jam_kirim_wa.date_format' => 'Format jam_kirim_wa harus HH:MM:SS (contoh: 07:30:00).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi pengaturan gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $now = now();

        DB::beginTransaction();

        try {
            foreach ($request->settings as $key => $value) {
                $cleanKey = trim((string) $key);
                if ($cleanKey === '') {
                    continue;
                }

                if ($cleanKey === 'wa_aktif') {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
                }

                $exists = DB::table('pengaturan')->where('key', $cleanKey)->exists();

                if ($exists) {
                    DB::table('pengaturan')
                        ->where('key', $cleanKey)
                        ->update([
                            'value'      => $value !== null ? (string) $value : null,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('pengaturan')->insert([
                        'key'        => $cleanKey,
                        'value'      => $value !== null ? (string) $value : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            DB::commit();

            return $this->index();
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pengaturan sistem',
                'errors'  => [
                    'exception' => [$e->getMessage()],
                ],
            ], 500);
        }
    }
}