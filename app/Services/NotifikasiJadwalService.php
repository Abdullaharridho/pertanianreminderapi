<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class NotifikasiJadwalService
{
    /**
     * Membatalkan notifikasi WA yang masih pending dan menjadwalkan ulang H-7, H-3, H-1, H-0.
     */
    public function jadwalkanUlangPanen(object $sampel, string $tanggalPanenBaru, int $penerimaUserId): int
    {
        $now = now();

        // 1. Batalkan seluruh jadwal pengingat panen yang masih pending pada sampel ini
        DB::table('notifikasi')
            ->where('sampel_id', $sampel->id)
            ->where('status', 'pending')
            ->whereIn('jenis_notifikasi', ['h7', 'h3', 'h1', 'h0'])
            ->update([
                'status'           => 'cancelled',
                'response_gateway' => 'Dibatalkan otomatis karena tanggal perkiraan panen diperbarui',
                'updated_at'       => $now,
            ]);

        // Ambil konfigurasi jam kirim dari tabel pengaturan (default 07:30:00)
        $jamKirim = DB::table('pengaturan')
            ->where('key', 'jam_kirim_wa')
            ->value('value') ?: '07:30:00';

        $tanggalPanen = Carbon::parse($tanggalPanenBaru)->startOfDay();
        $tanggalFormatted = $tanggalPanen->translatedFormat('d F Y');

        $daftarOffset = [
            'h7' => 7,
            'h3' => 3,
            'h1' => 1,
            'h0' => 0,
        ];

        $rowsToInsert = [];

        foreach ($daftarOffset as $jenis => $hariSebelum) {
            $waktuKirim = $tanggalPanen->copy()
                ->subDays($hariSebelum)
                ->setTimeFromTimeString($jamKirim);

            // Jika hari panen adalah hari ini (h0) namun jam 07:30 sudah lewat, tetap kirim segera
            if ($jenis === 'h0' && $tanggalPanen->isSameDay($now) && $waktuKirim->lt($now)) {
                $waktuKirim = $now->copy();
            }

            // Lewati jadwal yang waktunya sudah terlewat di masa lalu
            if ($waktuKirim->lt($now)) {
                continue;
            }

            $rowsToInsert[] = [
                'sampel_id'        => $sampel->id,
                'user_id'          => $penerimaUserId,
                'jenis_notifikasi' => $jenis,
                'pesan'            => $this->susunPesan($jenis, $sampel, $tanggalFormatted),
                'jadwal_kirim'     => $waktuKirim->format('Y-m-d H:i:s'),
                'terkirim_at'      => null,
                'status'           => 'pending',
                'response_gateway' => null,
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
        }

        if (!empty($rowsToInsert)) {
            DB::table('notifikasi')->insert($rowsToInsert);
        }

        return count($rowsToInsert);
    }

    private function susunPesan(string $jenis, object $sampel, string $tanggalFormatted): string
    {
        $identitas = "{$sampel->kode_identitas} - {$sampel->nama_kkpengelola} ({$sampel->tanaman})";
        $lokasi = $sampel->alamat ? "Alamat: {$sampel->alamat}" : '';

        return match ($jenis) {
            'h7' => "[PENGINGAT UBINAN SR-3 | H-7]\nPerkiraan panen untuk sampel {$identitas} jatuh dalam 7 hari lagi ({$tanggalFormatted}). {$lokasi}\nMohon mulai berkoordinasi dengan responden/pengelola.",
            'h3' => "[PENGINGAT UBINAN SR-3 | H-3]\nPerkiraan panen untuk sampel {$identitas} jatuh dalam 3 hari lagi ({$tanggalFormatted}). {$lokasi}\nSiapkan peralatan ubinan dan pastikan jadwal panen tidak bergeser.",
            'h1' => "[PENGINGAT UBINAN SR-3 | H-1]\nBesok ({$tanggalFormatted}) adalah perkiraan panen sampel {$identitas}. {$lokasi}\nJika jadwal panen berubah, segera perbarui tanggal di aplikasi Ubinan SR-3.",
            'h0' => "[PENGINGAT UBINAN SR-3 | HARI H PANEN]\nHari ini ({$tanggalFormatted}) adalah jadwal perkiraan panen sampel {$identitas}. {$lokasi}\nSegera lakukan ubinan di lapangan, input hasil di FASIH, lalu tekan tombol Konfirmasi Selesai di aplikasi Ubinan SR-3.",
            default => "Pengingat sampel Ubinan SR-3 ({$identitas}) pada {$tanggalFormatted}.",
        };
    }
}