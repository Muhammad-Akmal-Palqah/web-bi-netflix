<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BI Dashboard — Analisis Sentimen & Kualitas Layanan Netflix ID</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-slate-100 text-slate-800 font-sans">

    <!-- Header Eksekutif -->
    <header class="bg-zinc-950 text-white border-b-4 border-red-600 px-6 py-4 shadow">
        <div class="max-w-7xl mx-auto flex flex-col md:flex-row md:items-center md:justify-between gap-2">
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-wide text-red-500">
                    NETFLIX INDONESIA — EXECUTIVE BI & ROLAP DASHBOARD
                </h1>
                <p class="text-xs text-zinc-400">
                    Sumber: Google Play Store (ID) | Live Database: <span class="text-emerald-400 font-mono">dw_netflix_bi</span> (Star Schema MySQL)
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('dashboard.export', request()->query()) }}"
                   class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-4 py-2 rounded shadow transition">
                    Export CSV Versi (OLAP)
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 md:px-6 py-6 space-y-6">

        <!-- Panel Filter Multidimensi (Slicing & Dicing) -->
        <form method="GET" action="{{ route('dashboard') }}" class="bg-white p-4 rounded-xl shadow-sm border border-slate-200">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tahun</label>
                    <select name="tahun" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">Semua (2019–2026)</option>
                        @foreach($listTahun as $t)
                            <option value="{{ $t }}" {{ request('tahun') == $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kuartal</label>
                    <select name="kuartal" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">Semua (Q1–Q4)</option>
                        @foreach(['Q1', 'Q2', 'Q3', 'Q4'] as $q)
                            <option value="{{ $q }}" {{ request('kuartal') == $q ? 'selected' : '' }}>{{ $q }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Sentimen</label>
                    <select name="sentimen" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">Semua Kategori</option>
                        @foreach(['Negatif', 'Netral', 'Positif'] as $s)
                            <option value="{{ $s }}" {{ request('sentimen') == $s ? 'selected' : '' }}>{{ $s }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Status Versi</label>
                    <select name="status_versi" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">Semua Status</option>
                        <option value="Tercatat" {{ request('status_versi') == 'Tercatat' ? 'selected' : '' }}>Tercatat (Rilis Valid)</option>
                        <option value="Tidak Diketahui" {{ request('status_versi') == 'Tidak Diketahui' ? 'selected' : '' }}>Tidak Diketahui (Imputasi)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Hierarki Waktu</label>
                    <select name="level_waktu" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="tahun" {{ $levelWaktu == 'tahun' ? 'selected' : '' }}>Roll-Up: Tahunan</option>
                        <option value="kuartal" {{ $levelWaktu == 'kuartal' ? 'selected' : '' }}>Drill-Down: Kuartal</option>
                        <option value="bulan" {{ $levelWaktu == 'bulan' ? 'selected' : '' }}>Drill-Down: Bulanan (Pilih Tahun)</option>
                    </select>
                </div>

                <div class="flex gap-2">
                    <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white text-sm font-semibold py-2 px-4 rounded-lg transition">
                        Terapkan
                    </button>
                    <a href="{{ route('dashboard') }}" class="bg-slate-200 hover:bg-slate-300 text-slate-700 text-sm font-semibold py-2 px-3 rounded-lg transition">
                        Reset
                    </a>
                </div>
            </div>
        </form>

        <!-- 5 Kartu KPI Utama -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white p-4 rounded-xl shadow-sm border-l-4 border-slate-800">
                <p class="text-xs font-semibold text-slate-500 uppercase">Total Ulasan Bersih</p>
                <p class="text-2xl font-bold mt-1">{{ number_format($kpi->total_ulasan, 0, ',', '.') }}</p>
                <p class="text-xs text-slate-400 mt-1">SUM Skor: {{ number_format($kpi->total_skor, 0, ',', '.') }}</p>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border-l-4 border-amber-500">
                <p class="text-xs font-semibold text-slate-500 uppercase">Rata-Rata Rating</p>
                <p class="text-2xl font-bold mt-1">{{ number_format($kpi->avg_rating, 2, ',', '.') }} <span class="text-sm font-normal text-slate-400">/ 5,00</span></p>
                <p class="text-xs {{ $kpi->avg_rating >= 3.5 ? 'text-emerald-600' : 'text-red-600' }} mt-1">
                    Target: &ge; 3,50 ({{ $kpi->avg_rating >= 3.5 ? 'Tercapai' : 'Di Bawah Target' }})
                </p>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border-l-4 border-red-600">
                <p class="text-xs font-semibold text-slate-500 uppercase">Sentimen Negatif</p>
                <p class="text-2xl font-bold text-red-600 mt-1">{{ number_format($pctNegatif, 2, ',', '.') }}%</p>
                <p class="text-xs text-slate-400 mt-1">{{ number_format($kpi->ulasan_negatif, 0, ',', '.') }} ulasan (Skor 1–2)</p>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border-l-4 border-emerald-600">
                <p class="text-xs font-semibold text-slate-500 uppercase">Sentimen Positif</p>
                <p class="text-2xl font-bold text-emerald-600 mt-1">{{ number_format($pctPositif, 2, ',', '.') }}%</p>
                <p class="text-xs text-slate-400 mt-1">{{ number_format($kpi->ulasan_positif, 0, ',', '.') }} ulasan (Skor 4–5)</p>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border-l-4 border-indigo-600">
                <p class="text-xs font-semibold text-slate-500 uppercase">Total Dukungan (ThumbsUp)</p>
                <p class="text-2xl font-bold text-indigo-600 mt-1">{{ number_format($kpi->total_dukungan, 0, ',', '.') }}</p>
                <p class="text-xs text-slate-400 mt-1">Bobot Persetujuan Pengguna</p>
            </div>
        </div>

        <!-- Baris Grafik: Tren Waktu & Distribusi Sentimen -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200 lg:col-span-2">
                <h2 class="text-sm font-bold text-slate-700 mb-3">
                    Tren Volume Ulasan & Rata-Rata Rating (Level: {{ ucfirst($levelWaktu) }})
                </h2>
                <canvas id="trendChart" height="120"></canvas>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                <h2 class="text-sm font-bold text-slate-700 mb-3">Distribusi Kategori Sentimen</h2>
                <canvas id="sentimentChart" height="220"></canvas>
            </div>
        </div>

        <!-- Baris Pengembangan UAS: Topik Keluhan & Top Ulasan Didukung -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                <h2 class="text-sm font-bold text-slate-700 mb-3">Klasifikasi Akar Masalah (Text Mining Ulasan Negatif)</h2>
                <canvas id="topicChart" height="170"></canvas>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                <h2 class="text-sm font-bold text-slate-700 mb-3">Top 5 Keluhan dengan Dukungan Terbanyak (ThumbsUp)</h2>
                <div class="space-y-3">
                    @forelse($topUlasan as $u)
                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 text-xs">
                            <div class="flex justify-between font-semibold text-slate-600 mb-1">
                                <span>{{ $u->tanggal }} | Versi: {{ $u->versi_lengkap }}</span>
                                <span class="text-red-600">{{ number_format($u->jumlah_dukungan) }} ThumbsUp (Skor {{ $u->skor_rating }})</span>
                            </div>
                            <p class="text-slate-700 italic">"{{ \Illuminate\Support\Str::limit($u->content_clean, 150) }}"</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">Tidak ada data ulasan negatif pada filter ini.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Tabel Detail Performa Versi Aplikasi -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center">
                <h2 class="text-sm font-bold text-slate-700">Top 15 Performa Versi Aplikasi (Drill-Down Versi)</h2>
                <span class="text-xs text-slate-400">Gunakan tombol Export CSV di kanan atas untuk mengunduh seluruh 523 versi</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="bg-zinc-900 text-white text-xs uppercase">
                        <tr>
                            <th class="py-3 px-4">Versi Mayor</th>
                            <th class="py-3 px-4">Versi Lengkap</th>
                            <th class="py-3 px-4">Status Versi</th>
                            <th class="py-3 px-4 text-right">Total Ulasan</th>
                            <th class="py-3 px-4 text-right">Rata-Rata Rating</th>
                            <th class="py-3 px-4 text-right">Negatif (%)</th>
                            <th class="py-3 px-4 text-right">Total Dukungan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 text-xs">
                        @foreach($performaVersi as $v)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2.5 px-4 font-semibold">{{ $v->versi_mayor }}</td>
                                <td class="py-2.5 px-4 font-mono">{{ $v->versi_lengkap }}</td>
                                <td class="py-2.5 px-4">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] {{ $v->status_versi == 'Tercatat' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700' }}">
                                        {{ $v->status_versi }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-4 text-right font-semibold">{{ number_format($v->total_ulasan) }}</td>
                                <td class="py-2.5 px-4 text-right">{{ number_format($v->avg_rating, 2) }}</td>
                                <td class="py-2.5 px-4 text-right text-red-600 font-semibold">{{ number_format($v->pct_negatif, 2) }}%</td>
                                <td class="py-2.5 px-4 text-right text-indigo-600 font-semibold">{{ number_format($v->total_dukungan) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <script>
        // 1. Combo Chart Tren Waktu
        const trenLabels = @json($trenData->pluck('label'));
        const trenVolume = @json($trenData->pluck('volume'));
        const trenRating = @json($trenData->pluck('rating'));

        new Chart(document.getElementById('trendChart'), {
            type: 'bar',
            data: {
                labels: trenLabels,
                datasets: [
                    {
                        label: 'Rata-Rata Rating (1-5)',
                        data: trenRating,
                        type: 'line',
                        borderColor: '#dc2626',
                        backgroundColor: '#dc2626',
                        borderWidth: 2,
                        yAxisID: 'y1',
                        tension: 0.3
                    },
                    {
                        label: 'Jumlah Ulasan',
                        data: trenVolume,
                        backgroundColor: '#cbd5e1',
                        yAxisID: 'y'
                    }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    y: { beginAtZero: true, position: 'left', title: { display: true, text: 'Volume Ulasan' } },
                    y1: { min: 1, max: 5, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Rating' } }
                }
            }
        });

        // 2. Horizontal Bar Sentimen
        new Chart(document.getElementById('sentimentChart'), {
            type: 'bar',
            data: {
                labels: ['Negatif (1-2)', 'Positif (4-5)', 'Netral (3)'],
                datasets: [{
                    label: 'Jumlah Ulasan',
                    data: [{{ $kpi->ulasan_negatif }}, {{ $kpi->ulasan_positif }}, {{ $kpi->ulasan_netral }}],
                    backgroundColor: ['#dc2626', '#16a34a', '#64748b']
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } }
            }
        });

        // 3. Bar Chart Topik Keluhan
        const topikLabels = @json($topikKeluhan->pluck('topik'));
        const topikCounts = @json($topikKeluhan->pluck('total_keluhan'));

        new Chart(document.getElementById('topicChart'), {
            type: 'bar',
            data: {
                labels: topikLabels,
                datasets: [{
                    label: 'Jumlah Keluhan Negatif',
                    data: topikCounts,
                    backgroundColor: '#ef4444'
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } }
            }
        });
    </script>
</body>
</html>