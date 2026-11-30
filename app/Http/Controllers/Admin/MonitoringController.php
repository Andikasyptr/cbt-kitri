<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{HasilUjian, Kelas, Pengaturan, Ujian, User};
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function index(Request $request)
    {
        $aktif = Pengaturan::ambil('sesi_aktif', 'semua');
        $sesi = in_array($request->sesi, ['1', '2'], true)
            ? $request->sesi
            : (in_array($aktif, ['1', '2'], true) ? $aktif : '1');

        // Ujian yang jadwalnya mencakup hari ini
        $ujianHariIni = Ujian::where('aktif', true)
            ->where('waktu_mulai', '<=', now()->endOfDay())
            ->where('waktu_selesai', '>=', now()->startOfDay())
            ->withCount('soals')
            ->with('kelas:id')
            ->orderBy('waktu_mulai')
            ->get();

        $ujianTerpilih = $request->ujian_id ? $ujianHariIni->firstWhere('id', (int) $request->ujian_id) : null;
        $ujianRelevan = $ujianTerpilih ? collect([$ujianTerpilih]) : $ujianHariIni;

        // kelas_id => [id ujian]
        $ujianPerKelas = [];
        foreach ($ujianRelevan as $u) {
            foreach ($u->kelas as $k) {
                $ujianPerKelas[$k->id][] = $u->id;
            }
        }
        $totalSoal = $ujianRelevan->pluck('soals_count', 'id');

        $siswa = User::siswa()->where('sesi', $sesi)->with('kelas.jurusan')
            ->when($request->kelas_id, fn ($q, $k) => $q->where('kelas_id', $k))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%$s%")->orWhere('nomor_induk', 'like', "%$s%")))
            ->orderBy('name')->get();

        $hasilPerSiswa = HasilUjian::whereIn('user_id', $siswa->pluck('id'))
            ->whereIn('ujian_id', $ujianRelevan->pluck('id'))
            ->with('ujian')->withCount('jawabans')
            ->get()->groupBy('user_id');

        $hitung = ['mengerjakan' => 0, 'belum' => 0, 'selesai' => 0, 'tanpa' => 0];

        foreach ($siswa as $s) {
            $ids = $ujianPerKelas[$s->kelas_id] ?? [];
            $hasils = ($hasilPerSiswa[$s->id] ?? collect())->filter(fn ($h) => in_array($h->ujian_id, $ids));
            $berjalan = $hasils->whereNull('selesai_at');

            if (empty($ids)) {
                $status = 'tanpa';
            } elseif ($berjalan->isNotEmpty()) {
                $status = 'mengerjakan';
            } elseif ($hasils->whereNotNull('selesai_at')->count() < count($ids)) {
                $status = 'belum';
            } else {
                $status = 'selesai';
            }

            $s->status = $status;
            $s->berjalan = $berjalan->values();
            $s->total_ujian = count($ids);
            $s->ujian_selesai = $hasils->whereNotNull('selesai_at')->count();
            $hitung[$status]++;
        }

        if (in_array($request->status, ['mengerjakan', 'belum', 'selesai', 'tanpa'], true)) {
            $siswa = $siswa->where('status', $request->status)->values();
        }

        return view('admin.monitoring.index', [
            'sesi'         => $sesi,
            'aktif'        => $aktif,
            'siswa'        => $siswa,
            'hitung'       => $hitung,
            'ujianHariIni' => $ujianHariIni,
            'totalSoal'    => $totalSoal,
            'kelasList'    => Kelas::with('jurusan')->orderBy('tingkat')->orderBy('jurusan_id')->orderBy('kode')->get(),
        ]);
    }

    // Selesaikan (kumpulkan paksa) ujian siswa yang masih berjalan
    public function selesaikan(Request $request)
    {
        $data = $request->validate([
            'mode'  => 'required|in:pilihan,semua',
            'sesi'  => 'nullable|in:1,2',
            'ids'   => 'nullable|array',
            'ids.*' => 'integer',
        ]);

        $query = HasilUjian::whereNull('selesai_at')->with('ujian');

        if ($data['mode'] === 'pilihan') {
            if (empty($data['ids'])) {
                return back()->withErrors(['monitoring' => 'Centang minimal satu siswa.']);
            }
            $query->whereIn('user_id', User::siswa()->whereIn('id', $data['ids'])->select('id'));
        } else {
            if (empty($data['sesi'])) {
                return back()->withErrors(['monitoring' => 'Sesi tidak valid.']);
            }
            $query->whereIn('user_id', User::siswa()->where('sesi', $data['sesi'])->select('id'));
        }

        $n = 0;
        foreach ($query->get() as $h) {
            $h->selesaikan();
            $n++;
        }

        return back()->with('success', "$n ujian siswa diselesaikan dan nilainya dihitung dari jawaban yang tersimpan.");
    }
}