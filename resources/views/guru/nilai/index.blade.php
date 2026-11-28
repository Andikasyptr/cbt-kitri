@extends('layouts.app')
@section('title', 'Nilai: ' . $ujian->judul)
@section('content')

<div class="flex flex-wrap items-center gap-3 mb-4 text-sm">
    <a href="{{ route('guru.ujian.show', $ujian) }}" class="text-blue-600 hover:underline">&larr; Kembali ke ujian</a>
    <form action="{{ route('guru.nilai.hitung.semua', $ujian) }}" method="POST" class="ml-auto"
          onsubmit="return confirm('Hitung ulang nilai semua siswa yang sudah selesai dari jawaban tersimpan?')">
        @csrf
        <button class="btn-ghost">Hitung ulang semua</button>
    </form>
    <a href="{{ route('guru.nilai.export', $ujian) }}" class="bg-green-600 hover:bg-green-700 text-white rounded-lg px-4 py-2">⬇ Export Excel</a>
</div>

@if ($bermasalah > 0)
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        <b>{{ $bermasalah }} hasil perlu dicek.</b> Baris bertanda ⚠ berarti siswa sudah selesai tetapi tidak ada jawaban tersimpan,
        atau nilai tersimpan tidak sama dengan hitungan dari jawaban. Klik <b>Review</b> untuk melihat rinciannya.
    </div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    @foreach ([['Sudah Selesai', $stat['selesai']], ['Rata-rata', $stat['rata']], ['Tertinggi', $stat['tertinggi']], ['Terendah', $stat['terendah']]] as [$label, $angka])
        <div class="bg-white rounded-xl shadow p-4">
            <div class="text-xs text-slate-500">{{ $label }}</div>
            <div class="text-2xl font-bold">{{ $angka }}</div>
        </div>
    @endforeach
</div>

{{-- Reset massal --}}
<div class="card mb-4 p-4">
    <div class="mb-2 text-sm font-semibold text-slate-900">Reset massal</div>
    <form id="form-reset" action="{{ route('guru.nilai.reset.massal', $ujian) }}" method="POST"
          class="flex flex-col gap-2 sm:flex-row sm:items-center">
        @csrf
        <select name="mode" id="mode-reset" class="px-3 py-2 sm:w-64">
            <option value="belum_selesai">Hanya yang belum selesai</option>
            <option value="pilihan">Siswa yang dicentang</option>
            <option value="semua">SEMUA siswa (hapus semua nilai)</option>
        </select>
        <button class="btn-danger">Reset</button>
        <span class="text-xs text-slate-500">Nilai dihapus permanen, siswa bisa mengerjakan ulang.</span>
    </form>
</div>

<div class="bg-white rounded-xl shadow overflow-x-auto mb-6">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left">
            <tr>
                <th class="p-3 w-10"><input type="checkbox" id="cek-semua" title="Pilih semua"></th>
                <th class="p-3">No</th><th class="p-3">Nama</th><th class="p-3">NIS</th><th class="p-3">Kelas</th>
                <th class="p-3">Status</th><th class="p-3">Terjawab</th><th class="p-3">Benar</th><th class="p-3">Nilai</th>
                <th class="p-3">Pelanggaran</th><th class="p-3"></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($hasils as $i => $h)
            <tr class="border-t {{ ($h->kosong || $h->tak_sinkron) ? 'bg-amber-50/60' : '' }}">
                <td class="p-3"><input type="checkbox" class="cek-baris" value="{{ $h->id }}"></td>
                <td class="p-3">{{ $i + 1 }}</td>
                <td class="p-3">{{ $h->siswa->name }}</td>
                <td class="p-3">{{ $h->siswa->nomor_induk ?? '-' }}</td>
                <td class="p-3">{{ $h->siswa->kelas?->nama_lengkap ?? '-' }}</td>
                <td class="p-3">
                    @if ($h->selesai_at)
                        <span class="text-green-700">Selesai {{ $h->selesai_at->format('H:i') }}</span>
                    @else
                        <span class="text-yellow-700">Mengerjakan</span>
                    @endif
                </td>
                <td class="p-3 whitespace-nowrap">
                    {{ $h->terjawab }} / {{ $totalSoal }}
                    @if ($h->kosong)
                        <span title="Selesai tetapi tidak ada jawaban tersimpan" class="text-amber-600">⚠</span>
                    @endif
                </td>
                <td class="p-3 whitespace-nowrap">
                    {{ $h->benar }} / {{ $totalSoal }}
                    @if ($h->tak_sinkron)
                        <span title="Nilai tersimpan {{ $h->benar }}, hitungan dari jawaban {{ $h->benar_real }}" class="text-red-600">⚠ {{ $h->benar_real }}</span>
                    @endif
                </td>
                <td class="p-3 font-bold">{{ $h->nilai ?? '-' }}</td>
                <td class="p-3 {{ $h->pelanggaran > 0 ? 'text-red-600 font-semibold' : '' }}">{{ $h->pelanggaran }}</td>
                <td class="p-3 text-right whitespace-nowrap">
                    <a href="{{ route('guru.nilai.review', $h) }}" class="text-blue-600 hover:underline mr-3">Review</a>
                    <form action="{{ route('guru.nilai.reset', $h) }}" method="POST" class="inline"
                          onsubmit="return confirm('Reset hasil siswa ini? Nilai dihapus dan siswa bisa mengerjakan ulang.')">
                        @csrf @method('DELETE')
                        <button class="text-red-600 hover:underline">Reset</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="11" class="p-6 text-center text-slate-400">Belum ada siswa yang mengerjakan.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@if ($belum->count())
    <div class="bg-white rounded-xl shadow p-5">
        <h2 class="font-semibold mb-2">Belum Mengerjakan ({{ $belum->count() }})</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-1 text-sm text-slate-600">
            @foreach ($belum as $s)
                <div>{{ $s->name }} <span class="text-slate-400">({{ $s->kelas?->nama_lengkap }})</span></div>
            @endforeach
        </div>
    </div>
@endif

@push('scripts')
<script>
    const cekSemua = document.getElementById('cek-semua');
    const barisCek = () => [...document.querySelectorAll('.cek-baris')];
    if (cekSemua) cekSemua.addEventListener('change', () => barisCek().forEach(c => c.checked = cekSemua.checked));

    document.getElementById('form-reset').addEventListener('submit', function (e) {
        const mode = document.getElementById('mode-reset').value;
        this.querySelectorAll('input[name="ids[]"]').forEach(i => i.remove());

        if (mode === 'pilihan') {
            const ids = barisCek().filter(c => c.checked).map(c => c.value);
            if (!ids.length) { e.preventDefault(); alert('Centang minimal satu siswa.'); return; }
            ids.forEach(v => {
                const i = document.createElement('input');
                i.type = 'hidden'; i.name = 'ids[]'; i.value = v;
                this.appendChild(i);
            });
        }

        const label = {
            belum_selesai: 'semua hasil yang BELUM SELESAI',
            pilihan: 'hasil siswa yang dicentang',
            semua: 'SEMUA hasil dan nilai ujian ini',
        }[mode];
        if (prompt(`Anda akan mereset ${label}.\nKetik RESET untuk melanjutkan:`) !== 'RESET') {
            e.preventDefault();
        }
    });
</script>
@endpush
@endsection