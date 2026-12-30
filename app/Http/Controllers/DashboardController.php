<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private function baseQuery(Request $request)
    {
        $query = DB::table('fact_ulasan_netflix as f')
            ->join('dim_waktu as w', 'f.waktu_key', '=', 'w.waktu_key')
            ->join('dim_sentimen as s', 'f.sentimen_key', '=', 's.sentimen_key')
            ->join('dim_versi_aplikasi as v', 'f.versi_key', '=', 'v.versi_key');

        // Operasi OLAP: Slicing & Dicing
        if ($request->filled('tahun')) {
            $query->where('w.tahun', $request->tahun);
        }
        if ($request->filled('kuartal')) {
            $query->where('w.kuartal', $request->kuartal);
        }
        if ($request->filled('sentimen')) {
            $query->where('s.kategori_sentimen', $request->sentimen);
        }
        if ($request->filled('status_versi')) {
            $query->where('v.status_versi', $request->status_versi);
        }
        if ($request->filled('versi_mayor')) {
            $query->where('v.versi_mayor', $request->versi_mayor);
        }

        return $query;
    }

    public function index(Request $request)
    {
        // 1. Opsi Dropdown Filter
        $listTahun = DB::table('dim_waktu')->select('tahun')->distinct()->orderBy('tahun', 'desc')->pluck('tahun');
        $listVersiMayor = DB::table('dim_versi_aplikasi')->select('versi_mayor')->distinct()->orderBy('versi_mayor')->pluck('versi_mayor');

        // 2. Kartu KPI Utama (Rasio Non-Aditif dihitung ulang dari pembilang & penyebut)
        $kpi = $this->baseQuery($request)->selectRaw("
            COALESCE(SUM(f.jumlah_ulasan), 0) as total_ulasan,
            COALESCE(SUM(f.skor_rating), 0) as total_skor,
            ROUND(COALESCE(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 0), 2) as avg_rating,
            COALESCE(SUM(f.jumlah_dukungan), 0) as total_dukungan,
            COALESCE(SUM(CASE WHEN s.kategori_sentimen = 'Negatif' THEN f.jumlah_ulasan ELSE 0 END), 0) as ulasan_negatif,
            COALESCE(SUM(CASE WHEN s.kategori_sentimen = 'Positif' THEN f.jumlah_ulasan ELSE 0 END), 0) as ulasan_positif,
            COALESCE(SUM(CASE WHEN s.kategori_sentimen = 'Netral' THEN f.jumlah_ulasan ELSE 0 END), 0) as ulasan_netral
        ")->first();

        $pctNegatif = $kpi->total_ulasan > 0 ? round(($kpi->ulasan_negatif / $kpi->total_ulasan) * 100, 2) : 0;
        $pctPositif = $kpi->total_ulasan > 0 ? round(($kpi->ulasan_positif / $kpi->total_ulasan) * 100, 2) : 0;
        $pctNetral  = $kpi->total_ulasan > 0 ? round(($kpi->ulasan_netral / $kpi->total_ulasan) * 100, 2) : 0;

        // 3. Operasi OLAP: Drill-Down & Roll-Up Waktu (Tahun -> Kuartal -> Bulan)
        $levelWaktu = $request->get('level_waktu', 'tahun');
        $trenQuery = $this->baseQuery($request);

        if ($levelWaktu === 'bulan' && $request->filled('tahun')) {
            $trenData = $trenQuery->selectRaw("
                w.bulan as urutan,
                w.nama_bulan as label,
                SUM(f.jumlah_ulasan) as volume,
                ROUND(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 2) as rating
            ")->groupBy('w.bulan', 'w.nama_bulan')->orderBy('w.bulan')->get();
        } elseif ($levelWaktu === 'kuartal') {
            $trenData = $trenQuery->selectRaw("
                CONCAT(w.tahun, '-', w.kuartal) as label,
                SUM(f.jumlah_ulasan) as volume,
                ROUND(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 2) as rating
            ")->groupBy('w.tahun', 'w.kuartal')->orderBy('w.tahun')->orderBy('w.kuartal')->get();
        } else {
            $trenData = $trenQuery->selectRaw("
                CAST(w.tahun AS CHAR) as label,
                SUM(f.jumlah_ulasan) as volume,
                ROUND(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 2) as rating
            ")->groupBy('w.tahun')->orderBy('w.tahun')->get();
        }

        // 4. Pengembangan UAS: Klasifikasi Tema Keluhan dari content_clean & Bobot Dukungan
        $topikKeluhan = $this->baseQuery($request)
            ->where('s.kategori_sentimen', 'Negatif')
            ->selectRaw("
                CASE
                    WHEN f.content_clean REGEXP 'bayar|pembayaran|langganan|mahal|tagihan|potong|saldo|dana|gopay|shopeepay|pulsa' THEN 'Pembayaran & Tagihan'
                    WHEN f.content_clean REGEXP 'login|masuk|akun|password|sandi|kode|verifikasi|otp' THEN 'Login, Akun & OTP'
                    WHEN f.content_clean REGEXP 'subtitle|sub|terjemahan|dubbing|dub|film|tidak ada|kurang' THEN 'Subtitle, Dubbing & Konten'
                    WHEN f.content_clean REGEXP 'putar|buffering|loading|download|unduh|layar hitam|black screen|lemot' THEN 'Pemutaran & Download'
                    WHEN f.content_clean REGEXP 'error|eror|bug|crash|keluar sendiri|force close|gagal' THEN 'Bug, Error & Force Close'
                    ELSE 'Keluhan Umum Lainnya'
                END as topik,
                SUM(f.jumlah_ulasan) as total_keluhan,
                SUM(f.jumlah_dukungan) as total_dukungan
            ")
            ->groupBy('topik')
            ->orderByDesc('total_keluhan')
            ->get();

        // 5. Tabel Performa Versi Aplikasi (Top 15 berdasarkan volume/keluhan)
        $performaVersi = $this->baseQuery($request)
            ->selectRaw("
                v.versi_mayor,
                v.versi_lengkap,
                v.status_versi,
                SUM(f.jumlah_ulasan) as total_ulasan,
                ROUND(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 2) as avg_rating,
                ROUND((SUM(CASE WHEN s.kategori_sentimen = 'Negatif' THEN f.jumlah_ulasan ELSE 0 END) / NULLIF(SUM(f.jumlah_ulasan), 0)) * 100, 2) as pct_negatif,
                SUM(f.jumlah_dukungan) as total_dukungan
            ")
            ->groupBy('v.versi_key', 'v.versi_mayor', 'v.versi_lengkap', 'v.status_versi')
            ->orderByDesc('total_ulasan')
            ->limit(15)
            ->get();

        // 6. Top 5 Keluhan dengan Dukungan Pengguna Tertinggi (Voice of Customer)
        $topUlasan = $this->baseQuery($request)
            ->where('s.kategori_sentimen', 'Negatif')
            ->select('w.tanggal', 'v.versi_lengkap', 'f.skor_rating', 'f.jumlah_dukungan', 'f.content_clean')
            ->orderByDesc('f.jumlah_dukungan')
            ->limit(5)
            ->get();

        return view('dashboard', compact(
            'listTahun', 'listVersiMayor', 'kpi',
            'pctNegatif', 'pctPositif', 'pctNetral',
            'levelWaktu', 'trenData', 'topikKeluhan',
            'performaVersi', 'topUlasan'
        ));
    }

    // Operasi OLAP: Exporting ke CSV sesuai filter aktif
    public function exportCsv(Request $request)
    {
        $rows = $this->baseQuery($request)
            ->selectRaw("
                v.versi_mayor,
                v.versi_lengkap,
                v.status_versi,
                SUM(f.jumlah_ulasan) as total_ulasan,
                ROUND(SUM(f.skor_rating) / NULLIF(SUM(f.jumlah_ulasan), 0), 2) as avg_rating,
                ROUND((SUM(CASE WHEN s.kategori_sentimen = 'Negatif' THEN f.jumlah_ulasan ELSE 0 END) / NULLIF(SUM(f.jumlah_ulasan), 0)) * 100, 2) as pct_negatif,
                SUM(f.jumlah_dukungan) as total_dukungan
            ")
            ->groupBy('v.versi_key', 'v.versi_mayor', 'v.versi_lengkap', 'v.status_versi')
            ->orderByDesc('total_ulasan')
            ->get();

        $filename = 'export_performa_versi_netflix_' . date('Ymd_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Versi Mayor', 'Versi Lengkap', 'Status Versi', 'Total Ulasan', 'Rata-Rata Rating', 'Persentase Negatif (%)', 'Total Dukungan (ThumbsUp)']);
            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->versi_mayor,
                    $row->versi_lengkap,
                    $row->status_versi,
                    $row->total_ulasan,
                    $row->avg_rating,
                    $row->pct_negatif,
                    $row->total_dukungan,
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}