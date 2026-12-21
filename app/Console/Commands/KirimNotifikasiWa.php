<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class KirimNotifikasiWa extends Command
{
    protected $signature = 'notifikasi:kirim-wa {--force : Kirim semua antrean pending meskipun jadwal_kirim belum jatuh tempo}';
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

        // 2. Ambil antrean notifikasi pending (yang jatuh tempo, atau semua jika --force)
        $query = DB::table('notifikasi')
            ->join('users', 'notifikasi.user_id', '=', 'users.id')
            ->where('notifikasi.status', 'pending');

        if (!$this->option('force')) {
            $query->where('notifikasi.jadwal_kirim', '<=', now());
        }

        $antrean = $query->select(
                'notifikasi.id',
                'notifikasi.jenis_notifikasi',
                'notifikasi.pesan',
                'notifikasi.jadwal_kirim',
                'users.name as penerima_nama',
                'users.no_hp'
            )
            ->orderBy('notifikasi.jadwal_kirim')
            ->limit(50)
            ->get();

        if ($antrean->isEmpty()) {
            $nextPending = DB::table('notifikasi')
                ->join('users', 'notifikasi.user_id', '=', 'users.id')
                ->where('notifikasi.status', 'pending')
                ->orderBy('notifikasi.jadwal_kirim')
                ->select('notifikasi.jenis_notifikasi', 'notifikasi.jadwal_kirim', 'users.name as penerima_nama', 'users.no_hp')
                ->first();

            if ($nextPending) {
                $this->info("Belum ada yang jatuh tempo saat ini. Antrean terdekat: ({$nextPending->jenis_notifikasi}) ke {$nextPending->penerima_nama} ({$nextPending->no_hp}) pada {$nextPending->jadwal_kirim}.");
                $this->line('Untuk tes kirim sekarang tanpa menunggu jadwal, jalankan: php artisan notifikasi:kirim-wa --force');
            } else {
                $this->info('Tidak ada antrean notifikasi pending sama sekali.');
            }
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
                $this->warn("[- GAGAL] #{$item->id} ({$item->jenis_notifikasi}) -> {$item->penerima_nama}: Nomor HP kosong");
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

                if ($sukses) {
                    $this->info("[OK TERKIRIM] #{$item->id} ({$item->jenis_notifikasi}) -> {$item->penerima_nama} ({$item->no_hp})");
                } else {
                    $this->error("[GAGAL] #{$item->id} ({$item->jenis_notifikasi}) -> {$item->penerima_nama} ({$item->no_hp}) | HTTP {$response->status()}");
                }
            } catch (Throwable $e) {
                DB::table('notifikasi')
                    ->where('id', $item->id)
                    ->update([
                        'status'           => 'failed',
                        'response_gateway' => mb_substr($e->getMessage(), 0, 1000),
                        'updated_at'       => now(),
                    ]);
                $this->error("[ERROR] #{$item->id} ({$item->jenis_notifikasi}) -> {$item->penerima_nama} ({$item->no_hp}): {$e->getMessage()}");
            }
        }

        $this->info("Selesai memproses {$antrean->count()} antrean notifikasi.");
        return self::SUCCESS;
    }
}