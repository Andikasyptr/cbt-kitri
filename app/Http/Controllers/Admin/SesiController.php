<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{HasilUjian, Kelas, Pengaturan, User};
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SesiController extends Controller
{
    // Hasil ujian siswa yang masih berjalan (belum selesai dan waktunya belum habis)
    private function sedangMengerjakan()
    {
        return HasilUjian::whereNull('selesai_at')->with(['ujian', 'siswa'])->get()
            ->filter(fn ($h) => $h->siswa && $h->sisaDetik() > 0);
    }

    public function index(Request $request)
    {
        $aktif = Pengaturan::ambil('sesi_aktif', 'semua');

        $perHalaman = in_array((int) $request->per_page, [25, 50, 100, 250, 500])
            ? (int) $request->per_page
            : 25;

        $siswa = User::siswa()->with('kelas.jurusan')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%$s%")
                ->orWhere('nomor_induk', 'like', "%$s%")))
            ->when($request->kelas_id, fn ($q, $k) => $q->where('kelas_id', $k))
            ->when($request->sesi === 'kosong', fn ($q) => $q->whereNull('sesi'))
            ->when(in_array($request->sesi, ['1', '2']), fn ($q) => $q->where('sesi', $request->sesi))
            ->orderBy('name')
            ->paginate($perHalaman)
            ->withQueryString();

        return view('admin.sesi.index', [
            'aktif'     => $aktif,
            'ringkas'   => [
                '1'      => User::siswa()->where('sesi', 1)->count(),
                '2'      => User::siswa()->where('sesi', 2)->count(),
                'kosong' => User::siswa()->whereNull('sesi')->count(),
            ],
            'sedang'    => $this->sedangMengerjakan()->count(),
            'kelasList' => Kelas::with('jurusan')
                ->withCount([
                    'siswa',
                    'siswa as sesi1_count' => fn ($q) => $q->where('sesi', 1),
                    'siswa as sesi2_count' => fn ($q) => $q->where('sesi', 2),
                ])
                ->orderBy('tingkat')->orderBy('jurusan_id')->orderBy('kode')->get(),
            'siswa'     => $siswa,
        ]);
    }

    // Set sesi yang sedang dibuka
    public function aktif(Request $request)
    {
        $data = $request->validate(['sesi_aktif' => 'required|in:1,2,semua,tutup']);
        $baru = $data['sesi_aktif'];

        $terputus = $this->sedangMengerjakan()->filter(fn ($h) =>
            $baru === 'tutup' || ($baru !== 'semua' && (string) $h->siswa->sesi !== $baru)
        )->count();

        if ($terputus > 0 && ! $request->boolean('paksa')) {
            return back()->withErrors(['sesi' => "$terputus siswa sedang mengerjakan ujian dan akan terputus jika sesi diganti. Centang \"Paksa\" bila tetap ingin berpindah."]);
        }

        Pengaturan::simpan('sesi_aktif', $baru);

        $label = ['1' => 'Sesi 1', '2' => 'Sesi 2', 'semua' => 'Semua sesi (tanpa pembatasan)', 'tutup' => 'Semua ditutup'][$baru];

        return back()->with('success', "Sesi aktif sekarang: $label.");
    }

    // Kelompokkan siswa: per kelas, bagi dua otomatis, atau yang dicentang
    public function atur(Request $request)
    {
        $data = $request->validate([
            'mode'     => 'required|in:kelas,bagi,pilihan',
            'sesi'     => 'nullable|in:0,1,2',
            'kelas_id' => 'nullable|string',
            'ids'      => 'nullable|array',
            'ids.*'    => 'integer',
        ]);

        $sesi = ((int) ($data['sesi'] ?? 0)) ?: null; // 0 = kosongkan

        if ($data['mode'] === 'pilihan') {
            if (empty($data['ids'])) {
                return back()->withErrors(['sesi' => 'Centang minimal satu siswa.']);
            }
            $n = User::siswa()->whereIn('id', $data['ids'])->update(['sesi' => $sesi]);

            return back()->with('success', "$n siswa dipindah ke " . ($sesi ? "sesi $sesi" : 'tanpa sesi') . '.');
        }

        if (empty($data['kelas_id'])) {
            return back()->withErrors(['sesi' => 'Pilih kelas terlebih dahulu.']);
        }

        if ($data['mode'] === 'kelas') {
            if ($data['kelas_id'] === 'semua') {
                return back()->withErrors(['sesi' => 'Untuk "Semua kelas" gunakan tombol Bagi dua.']);
            }
            $n = User::siswa()->where('kelas_id', (int) $data['kelas_id'])->update(['sesi' => $sesi]);

            return back()->with('success', "$n siswa dipindah ke " . ($sesi ? "sesi $sesi" : 'tanpa sesi') . '.');
        }

        // Bagi dua: separuh pertama (urut nama) ke sesi 1, separuh kedua ke sesi 2
        $kelasIds = $data['kelas_id'] === 'semua' ? Kelas::pluck('id') : collect([(int) $data['kelas_id']]);
        $total = 0;

        foreach ($kelasIds as $kid) {
            $ids = User::siswa()->where('kelas_id', $kid)->orderBy('name')->pluck('id');
            $separuh = (int) ceil($ids->count() / 2);

            User::siswa()->whereIn('id', $ids->take($separuh))->update(['sesi' => 1]);
            User::siswa()->whereIn('id', $ids->slice($separuh))->update(['sesi' => 2]);
            $total += $ids->count();
        }

        return back()->with('success', "$total siswa dibagi dua ke sesi 1 dan sesi 2.");
    }

    // Import dari Excel: kolom A = NIS, kolom B = sesi (1, 2, atau kosong), baris 1 = header
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:5120']);

        $rows = IOFactory::load($request->file('file')->getRealPath())
            ->getSheet(0)->toArray(null, true, true, false);
        array_shift($rows);

        $kelompok = ['1' => [], '2' => [], '0' => []];
        $salah = [];

        foreach ($rows as $i => $r) {
            $nis = trim((string) ($r[0] ?? ''));
            $s = trim((string) ($r[1] ?? ''));
            if ($nis === '') {
                continue;
            }
            if (! in_array($s, ['1', '2', '', '0'], true)) {
                $salah[] = 'Baris ' . ($i + 2) . ": sesi \"$s\" tidak valid";
                continue;
            }
            $kelompok[$s === '' ? '0' : $s][] = $nis;
        }

        $n = 0;
        $semuaNis = collect($kelompok)->flatten();
        foreach ($kelompok as $s => $daftar) {
            if ($daftar) {
                $n += User::siswa()->whereIn('nomor_induk', $daftar)->update(['sesi' => ((int) $s) ?: null]);
            }
        }

        $ketemu = User::siswa()->whereIn('nomor_induk', $semuaNis)->pluck('nomor_induk');
        $tidakAda = $semuaNis->diff($ketemu)->values();

        $res = back()->with('success', "$n siswa diperbarui sesinya.");
        $err = $salah;
        if ($tidakAda->isNotEmpty()) {
            $err[] = 'NIS tidak ditemukan (' . $tidakAda->count() . '): ' . $tidakAda->take(15)->implode(', ') . ($tidakAda->count() > 15 ? ', ...' : '');
        }
        if ($err) {
            $res->withErrors(['sesi' => implode(' | ', array_slice($err, 0, 10))]);
        }

        return $res;
    }
}