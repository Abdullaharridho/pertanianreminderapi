<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const SELESAI = 'sudah_update_fasih';

    public function index(Request $request): Response
    {
        $triwulanList = DB::table('triwulanan')
            ->orderByDesc('tahun')
            ->orderByDesc('id')
            ->get();

        // Default: subround aktif terbaru; 'all' = semua subround.
        $pilihan = $request->query('subround') ?? $request->query('triwulan');
        if ($pilihan === null) {
            $pilihan = optional($triwulanList->firstWhere('status', 'aktif'))->id ?? 'all';
        }
        $triwulanId = $pilihan === 'all' ? null : (int) $pilihan;

        $sampel = fn () => DB::table('sampel')
            ->when($triwulanId, fn ($q) => $q->where('triwulanan_id', $triwulanId));

        $totalSampel = (clone $sampel())->count();
        $selesai = (clone $sampel())->where('status_pencacahan', self::SELESAI)->count();
        $belum = $totalSampel - $selesai;
        $persen = $totalSampel > 0 ? round($selesai / $totalSampel * 100, 1) : 0;

        $totalPetugas = User::where('role', 'petugas')->count();
        $petugasAktif = User::where('role', 'petugas')->where('is_active', true)->count();

        $today = now()->toDateString();
        $next7 = now()->addDays(7)->toDateString();

        $urgensiPanen = [
            'segera' => (clone $sampel())
                ->where('status_pencacahan', '!=', self::SELESAI)
                ->whereBetween('perkiraan_panen', [$today, $next7])
                ->count(),
            'terlambat' => (clone $sampel())
                ->where('status_pencacahan', '!=', self::SELESAI)
                ->whereNotNull('perkiraan_panen')
                ->where('perkiraan_panen', '<', $today)
                ->count(),
        ];

        $waRow = DB::table('notifikasi')
            ->join('sampel', 'notifikasi.sampel_id', '=', 'sampel.id')
            ->when($triwulanId, fn ($q) => $q->where('sampel.triwulanan_id', $triwulanId))
            ->selectRaw("
                SUM(CASE WHEN notifikasi.status = 'sent' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN notifikasi.status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN notifikasi.status = 'failed' THEN 1 ELSE 0 END) as failed
            ")
            ->first();

        $waStats = [
            'sent' => (int) ($waRow->sent ?? 0),
            'pending' => (int) ($waRow->pending ?? 0),
            'failed' => (int) ($waRow->failed ?? 0),
        ];

        $perPetugas = DB::table('users')
            ->leftJoin('sampel', function ($join) use ($triwulanId) {
                $join->on('sampel.petugas_id', '=', 'users.id');
                if ($triwulanId) {
                    $join->where('sampel.triwulanan_id', '=', $triwulanId);
                }
            })
            ->where('users.role', 'petugas')
            ->groupBy('users.id', 'users.name', 'users.username', 'users.is_active')
            ->select(
                'users.id',
                'users.name',
                'users.username',
                'users.is_active',
                DB::raw('COUNT(sampel.id) as total'),
                DB::raw("SUM(CASE WHEN sampel.status_pencacahan = '".self::SELESAI."' THEN 1 ELSE 0 END) as selesai")
            )
            ->orderBy('users.name')
            ->get()
            ->map(function ($row) {
                $row->selesai = (int) $row->selesai;
                $row->belum = $row->total - $row->selesai;
                $row->persen = $row->total > 0 ? round($row->selesai / $row->total * 100, 1) : 0;

                return $row;
            });

        $kurva = $this->buildKurva($triwulanId, $totalSampel, $perPetugas);

        return Inertia::render('Dashboard', [
            'kurva' => $kurva,
            'triwulanList' => $triwulanList,
            'pilihan' => (string) $pilihan,
            'totalSampel' => $totalSampel,
            'selesai' => $selesai,
            'belum' => $belum,
            'persen' => $persen,
            'totalPetugas' => $totalPetugas,
            'petugasAktif' => $petugasAktif,
            'perPetugas' => $perPetugas->values(),
            'urgensiPanen' => $urgensiPanen,
            'waStats' => $waStats,
        ]);
    }

    /**
     * Data grafik penyelesaian kumulatif per bulan (total & per petugas).
     */
    private function buildKurva(?int $triwulanId, int $totalSampel, $perPetugas): array
    {
        $rows = DB::table('sampel')
            ->where('status_pencacahan', self::SELESAI)
            ->whereNotNull('selesai_at')
            ->whereNotNull('petugas_id')
            ->when($triwulanId, fn ($q) => $q->where('triwulanan_id', $triwulanId))
            ->selectRaw("DATE_FORMAT(selesai_at, '%Y-%m') as bln, petugas_id, COUNT(*) as n")
            ->groupByRaw("DATE_FORMAT(selesai_at, '%Y-%m'), petugas_id")
            ->get();

        $petugas = $perPetugas->mapWithKeys(fn ($p) => [$p->id => $p->total]);

        if ($rows->isEmpty()) {
            return ['dates' => [], 'semua' => ['total' => $totalSampel, 'data' => []], 'petugas' => []];
        }

        $start = Carbon::parse($rows->min('bln').'-01')->startOfMonth();
        $end = Carbon::parse($rows->max('bln').'-01')->startOfMonth();
        if (now()->startOfMonth()->gt($end) && now()->startOfMonth()->diffInMonths($start) <= 12) {
            $end = now()->startOfMonth();
        }

        $perBulan = [];
        foreach ($rows as $r) {
            $perBulan[$r->bln][$r->petugas_id] = (int) $r->n;
        }

        $dates = [];
        $cumAll = 0;
        $cumP = [];
        $dataAll = [];
        $dataP = [];

        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $key = $m->format('Y-m');
            $dates[] = $key;
            foreach ($petugas as $pid => $_) {
                $cumP[$pid] = ($cumP[$pid] ?? 0) + ($perBulan[$key][$pid] ?? 0);
                $dataP[$pid][] = $cumP[$pid];
            }
            $cumAll += array_sum($perBulan[$key] ?? []);
            $dataAll[] = $cumAll;
        }

        $series = [];
        foreach ($petugas as $pid => $total) {
            $series[$pid] = ['total' => (int) $total, 'data' => $dataP[$pid] ?? []];
        }

        return [
            'dates' => $dates,
            'semua' => ['total' => $totalSampel, 'data' => $dataAll],
            'petugas' => $series,
        ];
    }

    /**
     * Daftar tugas (sampel) milik seorang petugas, untuk popup dashboard.
     */
    public function sampelPetugas(Request $request, User $user): JsonResponse
    {
        abort_unless($user->role === 'petugas', 404);

        $triwulan = $request->query('subround') ?? $request->query('triwulan');
        $triwulanId = ($triwulan !== null && $triwulan !== 'all') ? (int) $triwulan : null;

        $sampel = DB::table('sampel')
            ->where('petugas_id', $user->id)
            ->when($triwulanId, fn ($q) => $q->where('triwulanan_id', $triwulanId))
            ->orderByRaw("CASE WHEN status_pencacahan = ? THEN 1 ELSE 0 END", [self::SELESAI])
            ->orderBy('perkiraan_panen')
            ->orderBy('kode_identitas')
            ->limit(500)
            ->get([
                'id',
                'kode_identitas',
                'nama_kkpengelola',
                'alamat',
                'bulan',
                'tanaman',
                'perkiraan_panen',
                'status_pencacahan',
                'selesai_at',
            ])
            ->map(function ($row) {
                $row->selesai = $row->status_pencacahan === self::SELESAI;

                return $row;
            });

        $totalTugas = DB::table('sampel')
            ->where('petugas_id', $user->id)
            ->when($triwulanId, fn ($q) => $q->where('triwulanan_id', $triwulanId))
            ->count();

        $harian = DB::table('sampel')
            ->where('petugas_id', $user->id)
            ->where('status_pencacahan', self::SELESAI)
            ->whereNotNull('selesai_at')
            ->when($triwulanId, fn ($q) => $q->where('triwulanan_id', $triwulanId))
            ->selectRaw('DATE(selesai_at) as tgl, COUNT(*) as n')
            ->groupByRaw('DATE(selesai_at)')
            ->orderBy('tgl')
            ->get();

        $dates = [];
        $data = [];
        if ($harian->isNotEmpty()) {
            $start = Carbon::parse($harian->first()->tgl)->startOfDay();
            $end = Carbon::parse($harian->last()->tgl)->startOfDay();
            $perHari = $harian->pluck('n', 'tgl');
            $cum = 0;

            if ($end->diffInDays($start) <= 180) {
                for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                    $key = $d->toDateString();
                    $cum += (int) ($perHari[$key] ?? 0);
                    $dates[] = $key;
                    $data[] = $cum;
                }
            } else {
                foreach ($harian as $row) {
                    $cum += (int) $row->n;
                    $dates[] = $row->tgl;
                    $data[] = $cum;
                }
            }
        }

        return response()->json([
            'petugas' => $user->only('id', 'name', 'username'),
            'sampel' => $sampel,
            'kurva' => [
                'dates' => $dates,
                'total' => $totalTugas,
                'data' => $data,
            ],
        ]);
    }
}
