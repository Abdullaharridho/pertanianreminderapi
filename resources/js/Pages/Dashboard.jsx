import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const fmt = (n) => new Intl.NumberFormat('id-ID').format(n);

function StatCard({ label, value, hint, border, valueClass = '' }) {
    return (
        <div className={`bg-white rounded-xl p-4 shadow-sm border-l-4 ${border}`}>
            <div className="text-xs uppercase tracking-wide text-gray-500">{label}</div>
            <div className={`text-2xl font-bold mt-0.5 ${valueClass}`}>{value}</div>
            {hint && <div className="text-xs text-gray-500 mt-0.5">{hint}</div>}
        </div>
    );
}

function Bar({ percent, small = false }) {
    return (
        <div className={`w-full bg-gray-200 rounded-full overflow-hidden ${small ? 'h-2.5' : 'h-4'}`}>
            <div
                className="h-full bg-gradient-to-r from-green-500 to-green-700"
                style={{ width: `${percent}%` }}
            />
        </div>
    );
}

function KurvaChart({ dates, series, label, mode = 'kurva' }) {
    const [hoverIdx, setHoverIdx] = useState(null);
    const wrapRef = useRef(null);
    const [size, setSize] = useState({ w: 800, h: 260 });

    useEffect(() => {
        const el = wrapRef.current;
        if (!el) return;
        const update = () => {
            const rect = el.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0) {
                setSize({ w: Math.round(rect.width), h: Math.round(rect.height) });
            }
        };
        update();
        const ro = new ResizeObserver(update);
        ro.observe(el);
        return () => ro.disconnect();
    }, []);

    if (!dates || dates.length === 0) {
        return (
            <div className="flex-1 flex items-center justify-center text-gray-400 text-sm border border-dashed border-gray-200 rounded-xl">
                Belum ada sampel yang diselesaikan pada periode ini.
            </div>
        );
    }

    const data = series?.data ?? [];
    const total = Math.max(series?.total ?? 0, data[data.length - 1] ?? 0, 1);
    const W = size.w;
    const H = size.h;
    const pad = { top: 20, right: 24, bottom: 34, left: 48 };
    const cw = W - pad.left - pad.right;
    const ch = H - pad.top - pad.bottom;

    const slotW = cw / Math.max(dates.length, 1);
    const getX = (i) =>
        mode === 'batang'
            ? pad.left + i * slotW + slotW / 2
            : dates.length === 1
              ? pad.left + cw / 2
              : pad.left + (i / (dates.length - 1)) * cw;
    const getY = (v) => pad.top + ch - (v / total) * ch;

    const points = data.map((v, i) => ({ x: getX(i), y: getY(v), v, date: dates[i] }));

    // Smooth cubic bezier path
    const buildLinePath = (pts) => {
        if (pts.length === 1) return `M ${pts[0].x} ${pts[0].y}`;
        let d = `M ${pts[0].x} ${pts[0].y}`;
        for (let i = 0; i < pts.length - 1; i++) {
            const p0 = pts[i];
            const p1 = pts[i + 1];
            const cx = (p0.x + p1.x) / 2;
            d += ` C ${cx} ${p0.y}, ${cx} ${p1.y}, ${p1.x} ${p1.y}`;
        }
        return d;
    };

    const linePath = buildLinePath(points);
    const areaPath =
        points.length === 1
            ? `${linePath} L ${points[0].x} ${pad.top + ch} Z`
            : `${linePath} L ${points[points.length - 1].x} ${pad.top + ch} L ${points[0].x} ${pad.top + ch} Z`;

    const isPercent = mode === 'kurva';
    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((r) => ({
        label: isPercent ? `${Math.round(r * 100)}%` : fmt(Math.round(total * r)),
        y: pad.top + ch - r * ch,
    }));

    const xStep = dates.length <= 12 ? 1 : Math.max(1, Math.ceil(dates.length / 6));
    const fmtDate = (d) =>
        d.length === 7
            ? new Date(d + '-01T00:00:00').toLocaleDateString('id-ID', { month: 'short', year: 'numeric' })
            : new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });

    const active = hoverIdx !== null ? points[hoverIdx] : points[points.length - 1];

    return (
        <div className="flex-1 min-h-0 flex flex-col">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-2 text-xs text-gray-500 shrink-0">
                <span>{label}</span>
                {active && (
                    <span className="font-medium text-gray-700 bg-green-50 border border-green-200 px-2.5 py-1 rounded-lg">
                        {fmtDate(active.date)}:{' '}
                        {isPercent ? (
                            <>
                                <strong className="text-green-700">{Math.round((active.v / total) * 100)}%</strong> ({fmt(active.v)} / {fmt(series?.total ?? 0)})
                            </>
                        ) : (
                            <>
                                <strong className="text-green-700">{fmt(active.v)}</strong> / {fmt(series?.total ?? 0)} ({Math.round((active.v / total) * 100)}%)
                            </>
                        )}
                    </span>
                )}
            </div>
            <div ref={wrapRef} className="flex-1 min-h-0 w-full">
                <svg viewBox={`0 0 ${W} ${H}`} className="w-full h-full" onMouseLeave={() => setHoverIdx(null)}>
                    <defs>
                        <linearGradient id="kurvaGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="#16a34a" stopOpacity="0.35" />
                            <stop offset="100%" stopColor="#16a34a" stopOpacity="0.02" />
                        </linearGradient>
                    </defs>

                    {/* Grid horizontal */}
                    {yTicks.map((t, i) => (
                        <g key={i}>
                            <line
                                x1={pad.left}
                                y1={t.y}
                                x2={W - pad.right}
                                y2={t.y}
                                stroke={i === yTicks.length - 1 ? '#86efac' : '#e5e7eb'}
                                strokeDasharray={i === yTicks.length - 1 ? '6 4' : '3 3'}
                            />
                            <text x={pad.left - 8} y={t.y + 4} textAnchor="end" fontSize="11" fill="#6b7280">
                                {t.label}
                            </text>
                        </g>
                    ))}

                    {/* Label sumbu X */}
                    {points.map((pt, i) => {
                        if (i % xStep !== 0 && i !== points.length - 1) return null;
                        return (
                            <text key={i} x={pt.x} y={H - 8} textAnchor="middle" fontSize="11" fill="#6b7280">
                                {fmtDate(pt.date)}
                            </text>
                        );
                    })}

                    {/* Area & kurva atau Grafik Batang (kotak) */}
                    {mode === 'batang' ? (
                        points.map((pt, i) => {
                            const barW = Math.min(48, Math.max(10, slotW * 0.55));
                            const barX = pt.x - barW / 2;
                            const barH = Math.max(0, pad.top + ch - pt.y);
                            const isHover = hoverIdx === i;
                            return (
                                <g key={i} onMouseEnter={() => setHoverIdx(i)} className="cursor-pointer">
                                    <rect x={barX} y={pad.top} width={barW} height={ch} fill="transparent" />
                                    <rect
                                        x={barX}
                                        y={pt.y}
                                        width={barW}
                                        height={barH}
                                        rx={4}
                                        fill={isHover ? '#15803d' : '#22c55e'}
                                        opacity={hoverIdx !== null && !isHover ? 0.65 : 0.92}
                                    />
                                </g>
                            );
                        })
                    ) : (
                        <>
                            {points.length > 1 && <path d={areaPath} fill="url(#kurvaGrad)" />}
                            <path d={linePath} fill="none" stroke="#15803d" strokeWidth="3" strokeLinecap="round" />

                            {/* Titik data & area hover */}
                            {points.map((pt, i) => {
                                const isHover = hoverIdx === i;
                                return (
                                    <g key={i} onMouseEnter={() => setHoverIdx(i)} className="cursor-pointer">
                                        <rect
                                            x={pt.x - (cw / Math.max(points.length, 1)) / 2}
                                            y={pad.top}
                                            width={cw / Math.max(points.length, 1)}
                                            height={ch}
                                            fill="transparent"
                                        />
                                        {(isHover || points.length <= 15 || i === points.length - 1) && (
                                            <circle
                                                cx={pt.x}
                                                cy={pt.y}
                                                r={isHover ? 6 : 4}
                                                fill={isHover ? '#15803d' : '#fff'}
                                                stroke="#15803d"
                                                strokeWidth="2.5"
                                            />
                                        )}
                                    </g>
                                );
                            })}
                        </>
                    )}
                </svg>
            </div>
        </div>
    );
}

function TugasList({ detail }) {
    const [bulanFilter, setBulanFilter] = useState('all');

    useEffect(() => {
        setBulanFilter('all');
    }, [detail.sampel]);

    if (detail.loading) return <p className="py-8 text-center text-gray-500">Memuat tugas...</p>;
    if (detail.error) return <p className="py-8 text-center text-red-600">{detail.error}</p>;
    if (detail.sampel.length === 0) return <p className="py-8 text-center text-gray-500">Petugas ini belum punya tugas.</p>;

    const bulanList = [...new Set(detail.sampel.map((s) => s.bulan).filter(Boolean))];
    const rows = bulanFilter === 'all' ? detail.sampel : detail.sampel.filter((s) => s.bulan === bulanFilter);

    const tgl = (d) => (d ? new Date(d).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-');

    return (
        <div className="flex flex-col min-h-0 flex-1">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-2 shrink-0">
                <span className="text-xs text-gray-500">
                    Menampilkan {rows.length} dari {detail.sampel.length} tugas
                </span>
                <select
                    value={bulanFilter}
                    onChange={(e) => setBulanFilter(e.target.value)}
                    className="text-xs border border-gray-300 rounded-lg px-2.5 py-1.5 bg-white"
                >
                    <option value="all">Semua bulan</option>
                    {bulanList.map((b) => (
                        <option key={b} value={b}>
                            {b}
                        </option>
                    ))}
                </select>
            </div>
            <div className="flex-1 min-h-0 overflow-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="sticky top-0 bg-white text-left text-xs uppercase text-gray-500 border-b">
                            <th className="py-2">Kode</th>
                            <th className="py-2">Nama / Alamat</th>
                            <th className="py-2">Bulan</th>
                            <th className="py-2">Tanaman</th>
                            <th className="py-2">Perkiraan Panen</th>
                            <th className="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((s) => (
                            <tr key={s.id} className="border-b last:border-0 align-top">
                                <td className="py-2.5 pr-2 font-mono text-xs">{s.kode_identitas}</td>
                                <td className="py-2.5 pr-2">
                                    <div>{s.nama_kkpengelola || '-'}</div>
                                    {s.alamat && <div className="text-xs text-gray-500">{s.alamat}</div>}
                                </td>
                                <td className="py-2.5 pr-2 whitespace-nowrap">{s.bulan || '-'}</td>
                                <td className="py-2.5 pr-2">{s.tanaman || '-'}</td>
                                <td className="py-2.5 pr-2 whitespace-nowrap">{tgl(s.perkiraan_panen)}</td>
                                <td className="py-2.5">
                                    {s.selesai ? (
                                        <span className="text-[11px] px-2 py-0.5 rounded-full bg-green-100 text-green-800">Selesai</span>
                                    ) : (
                                        <span className="text-[11px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Belum</span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function Dashboard({
    triwulanList,
    pilihan,
    totalSampel,
    selesai,
    belum,
    persen,
    totalPetugas,
    petugasAktif,
    perPetugas,
    kurva,
    urgensiPanen,
    waStats,
}) {
    const { auth } = usePage().props;
    const [showPetugas, setShowPetugas] = useState(false);
    const [kurvaFilter, setKurvaFilter] = useState('semua');
    const [selected, setSelected] = useState(null); // petugas yang dilihat tugasnya
    const [detail, setDetail] = useState({ loading: false, error: null, sampel: [], kurva: null });
    const [presentasi, setPresentasi] = useState(false);
    const [live, setLive] = useState(false);

    useEffect(() => {
        const onFsChange = () => setPresentasi(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onFsChange);
        return () => document.removeEventListener('fullscreenchange', onFsChange);
    }, []);

    useEffect(() => {
        if (!live) return;
        const id = setInterval(() => {
            router.reload({
                only: ['totalSampel', 'selesai', 'belum', 'persen', 'totalPetugas', 'petugasAktif', 'perPetugas', 'kurva', 'urgensiPanen', 'waStats'],
                preserveState: true,
                preserveScroll: true,
            });
        }, 15000);
        return () => clearInterval(id);
    }, [live]);

    const togglePresentasi = async () => {
        try {
            if (!document.fullscreenElement) {
                await document.documentElement.requestFullscreen();
            } else {
                await document.exitFullscreen();
            }
        } catch {
            setPresentasi((v) => !v);
        }
    };

    const tutupPopup = () => {
        setShowPetugas(false);
        setSelected(null);
    };

    const lihatTugas = async (p) => {
        setSelected(p);
        setDetail({ loading: true, error: null, sampel: [], kurva: null });
        try {
            const res = await fetch(`/dashboard/petugas/${p.id}/sampel?subround=${encodeURIComponent(pilihan)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('Gagal memuat tugas petugas.');
            const json = await res.json();
            setDetail({ loading: false, error: null, sampel: json.sampel, kurva: json.kurva });
        } catch (err) {
            setDetail({ loading: false, error: err.message, sampel: [], kurva: null });
        }
    };

    useEffect(() => {
        if (!showPetugas) return;
        const onKey = (e) => e.key === 'Escape' && tutupPopup();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [showPetugas]);

    const gantiPeriode = (e) => {
        router.get('/dashboard', { subround: e.target.value }, { preserveState: true, preserveScroll: true });
    };

    const formatSubround = (nama) =>
        String(nama ?? '')
            .replace(/triwulanan|triwulan/gi, 'Subround')
            .replace(/\bTW\b/gi, 'Subround');

    return (
        <>
            <Head title="Dashboard" />
            <div className="h-screen flex flex-col overflow-hidden bg-gray-100 text-gray-900">
                {!presentasi && (
                    <header
                        className="relative shrink-0 h-28 text-white px-6 py-3 flex items-start justify-between bg-cover"
                        style={{ backgroundImage: "url('/images/sawah.png')", backgroundPosition: 'center 62%' }}
                    >
                        <div className="absolute inset-0 bg-gradient-to-b from-green-950/80 via-green-950/30 to-transparent" />
                        <strong className="relative text-lg drop-shadow">Pertanian Reminder — Admin</strong>
                        <div className="relative flex items-center gap-4 text-sm drop-shadow">
                            <span>{auth.user?.name}</span>
                            <button
                                onClick={() => router.post('/logout')}
                                className="bg-white text-green-900 font-semibold px-4 py-1.5 rounded-lg shadow"
                            >
                                Logout
                            </button>
                        </div>
                    </header>
                )}

                <main className="flex-1 min-h-0 w-full max-w-6xl mx-auto p-4 flex flex-col gap-3">
                    <div className="shrink-0 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-3">
                            <h2 className="text-xl font-bold">Dashboard Monitoring</h2>
                            <button
                                onClick={() => setLive((v) => !v)}
                                title="Auto-refresh data setiap 15 detik"
                                className={`inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full border ${
                                    live
                                        ? 'bg-green-50 border-green-500 text-green-700'
                                        : 'bg-white border-gray-300 text-gray-600 hover:bg-gray-50'
                                }`}
                            >
                                <span className={`w-2 h-2 rounded-full ${live ? 'bg-green-500 animate-pulse' : 'bg-gray-400'}`} />
                                {live ? 'Live 15d' : 'Live: Off'}
                            </button>
                        </div>
                        <div className="flex items-center gap-2">
                            <select
                                value={String(pilihan)}
                                onChange={gantiPeriode}
                                className="text-sm border border-gray-300 rounded-lg px-3 py-1.5 bg-white"
                            >
                                <option value="all">Semua subround</option>
                                {triwulanList.map((t) => (
                                    <option key={t.id} value={String(t.id)}>
                                        {formatSubround(t.nama_triwulan)} {t.tahun}
                                        {t.status === 'aktif' ? ' (aktif)' : ''}
                                    </option>
                                ))}
                            </select>
                            <button
                                onClick={togglePresentasi}
                                className="text-sm font-semibold px-3 py-1.5 rounded-lg border border-green-700 text-green-800 bg-white hover:bg-green-50"
                            >
                                {presentasi ? 'Keluar Fullscreen' : 'Fullscreen'}
                            </button>
                        </div>
                    </div>

                    <div className="shrink-0 grid gap-3 grid-cols-[repeat(auto-fit,minmax(160px,1fr))]">
                        <StatCard label="Total Petugas" value={fmt(totalPetugas)} hint={`${petugasAktif} aktif`} border="border-blue-600" />
                        <StatCard label="Total Sampel" value={fmt(totalSampel)} border="border-gray-500" />
                        <StatCard label="Sudah Diselesaikan" value={fmt(selesai)} border="border-green-600" valueClass="text-green-700" />
                        <StatCard label="Belum Diselesaikan" value={fmt(belum)} border="border-red-600" valueClass="text-red-700" />
                        <StatCard label="Tingkat Penyelesaian" value={`${persen}%`} border="border-amber-600" valueClass="text-amber-700" />
                    </div>

                    <div className="shrink-0 grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div className="bg-white rounded-xl px-4 py-2.5 shadow-sm flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span className="font-semibold text-gray-700">Urgensi Panen</span>
                            <div className="flex items-center gap-3 text-xs">
                                <span className="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">
                                    H-7 Panen: {fmt(urgensiPanen?.segera ?? 0)}
                                </span>
                                <span className="px-2.5 py-1 rounded-full bg-red-100 text-red-800 font-semibold">
                                    Lewat Jadwal: {fmt(urgensiPanen?.terlambat ?? 0)}
                                </span>
                            </div>
                        </div>
                        <div className="bg-white rounded-xl px-4 py-2.5 shadow-sm flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span className="font-semibold text-gray-700">Reminder WhatsApp</span>
                            <div className="flex items-center gap-3 text-xs">
                                <span className="px-2.5 py-1 rounded-full bg-green-100 text-green-800 font-semibold">
                                    Terkirim: {fmt(waStats?.sent ?? 0)}
                                </span>
                                <span className="px-2.5 py-1 rounded-full bg-gray-100 text-gray-700 font-semibold">
                                    Pending: {fmt(waStats?.pending ?? 0)}
                                </span>
                                <span className="px-2.5 py-1 rounded-full bg-red-100 text-red-800 font-semibold">
                                    Gagal: {fmt(waStats?.failed ?? 0)}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-3">
                        <section className="lg:col-span-8 min-h-0 flex flex-col bg-white rounded-xl px-5 py-4 shadow-sm">
                            <div className="shrink-0 flex flex-wrap items-center justify-between gap-3 mb-2">
                                <div>
                                    <h3 className="font-semibold">Grafik Penyelesaian</h3>
                                    <p className="text-xs text-gray-500">
                                        Akumulasi sampel selesai per bulan ({fmt(selesai)} dari {fmt(totalSampel)} sampel)
                                    </p>
                                </div>
                                <select
                                    value={kurvaFilter}
                                    onChange={(e) => setKurvaFilter(e.target.value)}
                                    className="text-sm border border-gray-300 rounded-lg px-2.5 py-1.5 bg-white"
                                >
                                    <option value="semua">Semua Petugas</option>
                                    {perPetugas.map((p) => (
                                        <option key={p.id} value={String(p.id)}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <KurvaChart
                                mode="batang"
                                dates={kurva?.dates ?? []}
                                series={kurvaFilter === 'semua' ? kurva?.semua : kurva?.petugas?.[kurvaFilter]}
                                label={
                                    kurvaFilter === 'semua'
                                        ? 'Total seluruh petugas'
                                        : `Petugas: ${perPetugas.find((p) => String(p.id) === kurvaFilter)?.name ?? ''}`
                                }
                            />
                        </section>

                        <section className="lg:col-span-4 min-h-0 flex flex-col bg-white rounded-xl p-4 shadow-sm">
                            <div className="shrink-0 flex items-center justify-between gap-2 mb-3">
                                <h3 className="font-semibold">Daftar Petugas</h3>
                                <button
                                    onClick={() => setShowPetugas(true)}
                                    className="text-xs font-semibold text-green-700 hover:underline"
                                >
                                    Tabel Detail &rarr;
                                </button>
                            </div>
                            <div className="flex-1 min-h-0 overflow-auto space-y-2.5 pr-1">
                                {perPetugas.length === 0 && (
                                    <p className="text-center text-sm text-gray-500 py-6">Belum ada petugas.</p>
                                )}
                                {perPetugas.map((p) => (
                                    <button
                                        key={p.id}
                                        type="button"
                                        onClick={() => {
                                            setShowPetugas(true);
                                            lihatTugas(p);
                                        }}
                                        className="w-full text-left p-2.5 rounded-lg border border-gray-100 hover:border-green-300 hover:bg-green-50/40 transition"
                                    >
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="font-medium truncate pr-2">
                                                {p.name}
                                                {!p.is_active && (
                                                    <span className="ml-2 text-[11px] px-2 py-0.5 rounded-full bg-red-100 text-red-800">nonaktif</span>
                                                )}
                                            </span>
                                            <span className="text-xs font-semibold text-green-700 shrink-0">
                                                {p.selesai}/{p.total} selesai
                                            </span>
                                        </div>
                                    </button>
                                ))}
                            </div>
                        </section>
                    </div>
                </main>

                {showPetugas && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
                        onClick={tutupPopup}
                    >
                        <div
                            role="dialog"
                            aria-modal="true"
                            className="w-full max-w-5xl h-[88vh] flex flex-col bg-white rounded-2xl shadow-2xl p-5"
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="flex items-center justify-between mb-3 shrink-0">
                                {selected ? (
                                    <div className="flex items-center gap-3">
                                        <button
                                            onClick={() => setSelected(null)}
                                            className="text-sm text-green-700 hover:underline"
                                        >
                                            &larr; Kembali
                                        </button>
                                        <h3 className="font-semibold text-lg">
                                            Tugas {selected.name} <small className="text-gray-500">({selected.username})</small>
                                        </h3>
                                    </div>
                                ) : (
                                    <h3 className="font-semibold text-lg">Progres per Petugas</h3>
                                )}
                                <button
                                    onClick={tutupPopup}
                                    aria-label="Tutup"
                                    className="text-gray-500 hover:text-gray-800 text-2xl leading-none px-2"
                                >
                                    &times;
                                </button>
                            </div>
                            <div className="flex-1 min-h-0 overflow-auto flex flex-col">
                            {selected ? (
                                <>
                                    <div className="h-72 shrink-0 mb-4 flex flex-col bg-gray-50/70 border border-gray-100 rounded-xl p-4">
                                        <KurvaChart
                                            mode="kurva"
                                            dates={detail.kurva?.dates ?? []}
                                            series={detail.kurva}
                                            label={`Kurva penyelesaian ${selected.name}`}
                                        />
                                    </div>
                                    <div className="flex-1 min-h-0 overflow-auto">
                                        <TugasList detail={detail} />
                                    </div>
                                </>
                            ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="sticky top-0 bg-white text-left text-xs uppercase text-gray-500 border-b">
                                        <th className="py-2">Petugas</th>
                                        <th className="py-2 text-right">Total</th>
                                        <th className="py-2 text-right">Selesai</th>
                                        <th className="py-2 text-right">Belum</th>
                                        <th className="py-2 pl-4 min-w-36">Tingkat Penyelesaian</th>
                                        <th className="py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {perPetugas.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="py-6 text-center text-gray-500">Belum ada petugas.</td>
                                        </tr>
                                    )}
                                    {perPetugas.map((p) => (
                                        <tr key={p.username} className="border-b last:border-0">
                                            <td className="py-2.5">
                                                {p.name} <small className="text-gray-500">({p.username})</small>
                                                {!p.is_active && (
                                                    <span className="ml-2 text-[11px] px-2 py-0.5 rounded-full bg-red-100 text-red-800">nonaktif</span>
                                                )}
                                            </td>
                                            <td className="py-2.5 text-right">{p.total}</td>
                                            <td className="py-2.5 text-right">{p.selesai}</td>
                                            <td className="py-2.5 text-right">{p.belum}</td>
                                            <td className="py-2.5 pl-4">
                                                <Bar percent={p.persen} small />
                                                <small>{p.persen}%</small>
                                            </td>
                                            <td className="py-2.5 pl-3 text-right">
                                                <button
                                                    onClick={() => lihatTugas(p)}
                                                    className="text-xs font-semibold text-green-700 border border-green-700 hover:bg-green-50 rounded-lg px-3 py-1 whitespace-nowrap"
                                                >
                                                    Lihat tugas
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            )}
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
