<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class KirimNotifikasiWa extends Command
{
    protected $signature = 'notifikasi:kirim-wa';
    protected $description = 'Mengirim antrean notifikasi WhatsApp yang sudah jatuh tempo';

    public function handle(): int
    {
        // 1. Cek sakelar wa_aktif di tabel pengaturan (default aktif = 1)
        $waAktif = DB::table('pengaturan')
            ->where('key', 'wa_aktif')
            ->value('value');

        if ($waAktif !== null && !filter_var($waAktif, FILTER_VALIDATE_BOOLEAN)) {
            $this->info('Pengiriman WhatsApp sedang dinonaktifkan di pengaturan.');
            return self::SUCCESS;
        }

        $gatewayUrl = config('services.whatsapp.url');
        $gatewayToken = config('services.whatsapp.token');

        if (empty($gatewayUrl) || empty($gatewayToken)) {
            $this->error('WA_GATEWAY_URL atau WA_GATEWAY_TOKEN belum diatur di .env');
            return self::FAILURE;
        }

        // 2. Ambil antrean notifikasi pending yang jadwal_kirim <= sekarang
        $antrean = DB::table('notifikasi')
            ->join('users', 'notifikasi.user_id', '=', 'users.id')
            ->where('notifikasi.status', 'pending')
            ->where('notifikasi.jadwal_kirim', '<=', now())
            ->select(
                'notifikasi.id',
                'notifikasi.pesan',
                'users.name as penerima_nama',
                'users.no_hp'
            )
            ->orderBy('notifikasi.jadwal_kirim')
            ->limit(50)
            ->get();

        if ($antrean->isEmpty()) {
            $this->info('Tidak ada notifikasi jatuh tempo.');
            return self::SUCCESS;
        }

        foreach ($antrean as $item) {
            if (empty($item->no_hp)) {
                DB::table('notifikasi')
                    ->where('id', $item->id)
                    ->update([
                        'status'           => 'failed',
                        'response_gateway' => "Nomor HP penerima ({$item->penerima_nama}) belum diisi.",
                        'updated_at'       => now(),
                    ]);
                continue;
            }

            try {
                // Contoh format Fonnte (sesuaikan key payload jika pakai provider WA lain)
                $response = Http::timeout(15)
                    ->withHeaders([
                        'Authorization' => $gatewayToken,
                    ])
                    ->post($gatewayUrl, [
                        'target'  => $item->no_hp,
                        'message' => $item->pesan,
                    ]);

                $sukses = $response->successful();

                DB::table('notifikasi')
                    ->where('id', $item->id)
                    ->update([
                        'status'           => $sukses ? 'sent' : 'failed',
                        'terkirim_at'      => $sukses ? now() : null,
                        'response_gateway' => mb_substr($response->body(), 0, 1000),
                        'updated_at'       => now(),
                    ]);
            } catch (Throwable $e) {
                DB::table('notifikasi')
                    ->where('id', $item->id)
                    ->update([
                        'status'           => 'failed',
                        'response_gateway' => mb_substr($e->getMessage(), 0, 1000),
                        'updated_at'       => now(),
                    ]);
            }
        }

        $this->info("Selesai memproses {$antrean->count()} antrean notifikasi.");
        return self::SUCCESS;
    }
}