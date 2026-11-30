<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\{HasilUjian, Ujian, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class NilaiController extends Controller
{
    public function index(Ujian $ujian)
    {
        $this->pastikanMilikGuru($ujian->guru_id);
        $ujian->load(['mapel', 'kelas.jurusan']);

        // Tutup & hitung nilai siswa yang waktunya sudah habis tapi belum mengumpulkan
        $ujian->hasils()->whereNull('selesai_at')->with('ujian')->get()
            ->each(function ($h) {
                if ($h->sisaDetik() <= 0) {
                    $h->selesaikan();
                }
            });

        $kunci = $ujian->soals()->pluck('kunci', 'id');

        $hasils = $ujian->hasils()->with(['siswa.kelas.jurusan', 'jawabans:id,hasil_ujian_id,soal_id,jawaban'])->get()
            ->sortBy(fn ($h) => $h->siswa->name)->values();

        // Audit tiap hasil: berapa soal terjawab, dan apakah nilai tersimpan cocok dengan jawaban
        $bermasalah = 0;
        foreach ($hasils as $h) {
            $sah = $h->jawabans->filter(fn ($j) => $j->jawaban && isset($kunci[$j->soal_id]));
            $benarReal = $sah->filter(fn ($j) => $kunci[$j->soal_id] === $j->jawaban)->count();

            $h->terjawab = $sah->count();
            $h->benar_real = $benarReal;
            $h->kosong = $h->selesai_at && $h->terjawab === 0;
            $h->tak_sinkron = $h->selesai_at && (int) $h->benar !== $benarReal;

            if ($h->kosong || $h->tak_sinkron) {
                $bermasalah++;
            }
        }

        $selesai = $hasils->whereNotNull('selesai_at');
        $stat = [
            'selesai'   => $selesai->count(),
            'rata'      => $selesai->count() ? round($selesai->avg('nilai'), 2) : 0,
            'tertinggi' => $selesai->max('nilai') ?? 0,
            'terendah'  => $selesai->min('nilai') ?? 0,
        ];

        $belum = User::siswa()
            ->whereIn('kelas_id', $ujian->kelas->pluck('id'))
            ->whereNotIn('id', $hasils->pluck('user_id'))
            ->with('kelas.jurusan')->orderBy('name')->get();

        $totalSoal = $kunci->count();

        return view('guru.nilai.index', compact('ujian', 'hasils', 'stat', 'belum', 'bermasalah', 'totalSoal'));
    }

    // Rincian jawaban satu siswa, soal demi soal
    public function review(HasilUjian $hasil)
    {
        $hasil->load(['ujian.mapel', 'siswa.kelas.jurusan']);
        $this->pastikanMilikGuru($hasil->ujian->guru_id);

        $soals = $hasil->ujian->soals()->withExists('gambar')->orderBy('id')->get();
        $jawab = $hasil->jawabans()->pluck('jawaban', 'soal_id');

        $benar = $salah = $kosong = 0;
        $rows = $soals->map(function ($s) use ($jawab, &$benar, &$salah, &$kosong) {
            $j = $jawab[$s->id] ?? null;

            if (! $j) {
                $status = 'kosong';
                $kosong++;
            } elseif ($j === $s->kunci) {
                $status = 'benar';
                $benar++;
            } else {
                $status = 'salah';
                $salah++;
            }

            return ['soal' => $s, 'jawaban' => $j, 'status' => $status];
        });

        $hitung = $hasil->hitungSkor();

        return view('guru.nilai.review', [
            'hasil'   => $hasil,
            'ujian'   => $hasil->ujian,
            'rows'    => $rows,
            'ringkas' => compact('benar', 'salah', 'kosong'),
            'hitung'  => $hitung,
            'selisih' => $hasil->selesai_at && ((int) $hasil->benar !== $hitung['benar']),
        ]);
    }

    // Hitung ulang nilai satu siswa dari jawaban yang tersimpan
    public function hitungUlang(HasilUjian $hasil)
    {
        $hasil->load('ujian');
        $this->pastikanMilikGuru($hasil->ujian->guru_id);

        $lama = $hasil->nilai;
        $hasil->hitungUlang();

        return back()->with('success', "Nilai dihitung ulang: {$lama} menjadi {$hasil->nilai}.");
    }

    // Hitung ulang semua hasil yang sudah selesai pada satu ujian
    public function hitungUlangSemua(Ujian $ujian)
    {
        $this->pastikanMilikGuru($ujian->guru_id);

        $berubah = 0;
        $ujian->hasils()->whereNotNull('selesai_at')->with('ujian')->get()
            ->each(function ($h) use (&$berubah) {
                $lama = $h->benar;
                $h->hitungUlang();
                if ((int) $lama !== (int) $h->benar) {
                    $berubah++;
                }
            });

        return back()->with('success', "Hitung ulang selesai. $berubah nilai berubah.");
    }

    public function export(Ujian $ujian)
    {
        $this->pastikanMilikGuru($ujian->guru_id);

        $hasils = $ujian->hasils()->with('siswa.kelas.jurusan')->get()
            ->sortBy(fn ($h) => $h->siswa->name)->values();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Nilai');
        $sheet->fromArray(['No', 'Nama', 'NIS', 'Kelas', 'Mulai', 'Selesai', 'Benar', 'Nilai', 'Pelanggaran'], null, 'A1');
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);

        foreach ($hasils as $i => $h) {
            $r = $i + 2;
            $sheet->setCellValue("A$r", $i + 1);
            $sheet->setCellValue("B$r", $h->siswa->name);
            $sheet->setCellValueExplicit("C$r", (string) $h->siswa->nomor_induk, DataType::TYPE_STRING);
            $sheet->setCellValue("D$r", $h->siswa->kelas?->nama_lengkap ?? '-');
            $sheet->setCellValue("E$r", $h->mulai_at?->format('d/m/Y H:i'));
            $sheet->setCellValue("F$r", $h->selesai_at?->format('d/m/Y H:i') ?? 'Belum selesai');
            $sheet->setCellValue("G$r", $h->benar);
            $sheet->setCellValue("H$r", $h->nilai);
            $sheet->setCellValue("I$r", $h->pelanggaran);
        }
        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'nilai-' . Str::slug($ujian->judul) . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function reset(HasilUjian $hasil)
    {
        $hasil->load('ujian');
        $this->pastikanMilikGuru($hasil->ujian->guru_id);

        Log::info('Reset nilai siswa', [
            'oleh'  => auth()->id(),
            'role'  => auth()->user()->role,
            'hasil' => $hasil->id,
            'ujian' => $hasil->ujian_id,
        ]);

        $hasil->delete();

        return back()->with('success', 'Hasil siswa direset. Siswa dapat mengerjakan ulang.');
    }

    public function resetMassal(Request $request, Ujian $ujian)
    {
        $this->pastikanMilikGuru($ujian->guru_id);

        $data = $request->validate([
            'mode'  => 'required|in:semua,belum_selesai,pilihan',
            'ids'   => 'nullable|array',
            'ids.*' => 'integer',
        ]);

        $query = $ujian->hasils();

        if ($data['mode'] === 'belum_selesai') {
            $query->whereNull('selesai_at');
        } elseif ($data['mode'] === 'pilihan') {
            if (empty($data['ids'])) {
                return back()->withErrors(['reset' => 'Centang minimal satu siswa terlebih dahulu.']);
            }
            $query->whereIn('id', $data['ids']);
        }

        $n = $query->count();

        Log::info('Reset massal nilai', [
            'oleh'  => auth()->id(),
            'role'  => auth()->user()->role,
            'ujian' => $ujian->id,
            'mode'  => $data['mode'],
            'jumlah' => $n,
        ]);

        $query->delete();

        return back()->with('success', "$n hasil direset. Siswa tersebut dapat mengerjakan ulang.");
    }

    // Admin boleh mengakses semua ujian, guru hanya miliknya sendiri
    protected function pastikanMilikGuru($guruId): void
    {
        $user = auth()->user();

        abort_unless(
            $user->role === 'admin' || (int) $guruId === (int) $user->id,
            403
        );
    }
}