<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TriwulananSeeder extends Seeder
{
    /**
     * Seed periode triwulanan survei ubinan.
     */
    public function run(): void
    {
        $now = now();
        $tahun = 2026;

        $periods = [
            [
                'nama_triwulan' => 'Triwulan I',
                'tahun'         => $tahun,
                'keterangan'    => 'Periode Januari - Maret 2026',
                'status'        => 'nonaktif',
            ],
            [
                'nama_triwulan' => 'Triwulan II',
                'tahun'         => $tahun,
                'keterangan'    => 'Periode April - Juni 2026',
                'status'        => 'nonaktif',
            ],
            [
                'nama_triwulan' => 'Triwulan III',
                'tahun'         => $tahun,
                'keterangan'    => 'Periode Juli - September 2026',
                'status'        => 'nonaktif',
            ],
            [
                'nama_triwulan' => 'Triwulan IV',
                'tahun'         => $tahun,
                'keterangan'    => 'Periode Oktober - Desember 2026 (Aktif)',
                'status'        => 'aktif',
            ],
        ];

        foreach ($periods as $period) {
            DB::table('triwulanan')->updateOrInsert(
                [
                    'nama_triwulan' => $period['nama_triwulan'],
                    'tahun'         => $period['tahun'],
                ],
                [
                    'keterangan' => $period['keterangan'],
                    'status'     => $period['status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
