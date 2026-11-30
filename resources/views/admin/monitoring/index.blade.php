@extends('layouts.app')
@section('title', 'Monitoring Sesi')
@section('content')
@php
    $labelAktif = ['1' => 'Sesi 1', '2' => 'Sesi 2', 'semua' => 'Semua sesi', 'tutup' => 'Ditutup'][$aktif] ?? $aktif;
    $badge = [
        'mengerjakan' => ['Mengerjakan', 'bg-amber-100 text-amber-700'],
        'belum'       => ['Belum mengerjakan', 'bg-red-100 text-red-700'],
        'selesai'     => ['Selesai', 'bg-green-100 text-green-700'],
        'tanpa'       => ['Tanpa ujian hari ini', 'bg-slate-100 text-slate-600'],
    ];
@endphp

<div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
    <span class="text-slate-500">Sesi yang sedang dibuka:</span>
    <span class="rounded-full bg-slate-800 px-3 py-1 font-semibold text-white">{{ $labelAktif }}</span>
    <a href="{{ route('admin.sesi.index') }}" class="text-blue-600 hover:underline">Ganti sesi &rarr;</a>
    <span class="ml-auto text-xs text-slate-400">Diperbarui {{ now()->format('H:i:s') }} &middot; otomatis tiap 30 detik</span>
</div>

{{-- Ringkasan --}}
<div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach ([
        ['mengerjakan', 'Sedang mengerjakan', 'text-amber-600'],
        ['belum', 'Belum mengerjakan', 'text-red-600'],
        ['selesai', 'Selesai', 'text-green-600'],
        ['tanpa', 'Tanpa ujian hari ini', 'text-slate-500'],
    ] as [$k, $lb, $wr])
        <a href="{{ request()->fullUrlWithQuery(['status' => $k]) }}" class="card p-4 transition hover:ring-2 hover:ring-blue-300">
            <div class="text-xs text-slate-500">{{ $lb }}</div>
            <div class="text-3xl font-bold {{ $wr }}">{{ $hitung[$k] }}</div>
        </a>
    @endforeach
</div>

@if ($hitung['mengerjakan'] === 0 && $hitung['belum'] === 0 && $siswa->isNotEmpty())
    <div class="mb-5 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800">
        Sesi {{ $sesi }} bersih: tidak ada siswa yang sedang atau belum mengerjakan. Aman untuk pindah sesi.
    </div>
@endif

{{-- Filter --}}
<form method="GET" class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:p-4">
    <select name="sesi" class="px-3 py-2 sm:w-32" onchange="this.form.submit()">
        <option value="1" @selected($sesi === '1')>Sesi 1</option>
        <option value="2" @selected($sesi === '2')>Sesi 2</option>
    </select>
    <select name="ujian_id" class="px-3 py-2 sm:w-64" onchange="this.form.submit()">
        <option value="">Semua ujian hari ini</option>
        @foreach ($ujianHariIni as $u)
            <option value="{{ $u->id }}" @selected(request('ujian_id') == $u->id)>{{ $u->judul }}</option>
        @endforeach
    </select>
    <select name="kelas_id" class="px-3 py-2 sm:w-48" onchange="this.form.submit()">
        <option value="">Semua kelas</option>
        @foreach ($kelasList as $k)
            <option value="{{ $k->id }}" @selected(request('kelas_id') == $k->id)>{{ $k->nama_lengkap }}</option>
        @endforeach
    </select>
    <select name="status" class="px-3 py-2 sm:w-52" onchange="this.form.submit()">
        <option value="">Semua status</option>
        @foreach ($badge as $k => [$lb])
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lb }}</option>
        @endforeach
    </select>
    <input name="q" value="{{ request('q') }}" placeholder="Cari nama / NIS" class="flex-1 px-3 py-2">
    <button class="btn bg-slate-800 text-white hover:bg-slate-900">Cari</button>
</form>

{{-- Aksi selesaikan --}}
<div class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:items-center">
    <form id="form-selesai" action="{{ route('admin.monitoring.selesaikan') }}" method="POST" class="flex items-center gap-3">
        @csrf
        <input type="hidden" name="mode" value="pilihan">
        <span class="text-sm font-medium text-slate-700">Dicentang: <b id="jml" class="text-blue-600">0</b></span>
        <button class="btn bg-slate-800 text-white hover:bg-slate-900">Selesaikan yang dicentang</button>
    </form>

    <form action="{{ route('admin.monitoring.selesaikan') }}" method="POST" class="sm:ml-auto"
          onsubmit="return confirm('Selesaikan SEMUA siswa Sesi {{ $sesi }} yang masih mengerjakan ({{ $hitung['mengerjakan'] }} siswa)? Soal yang kosong dihitung salah.')">
        @csrf
        <input type="hidden" name="mode" value="semua">
        <input type="hidden" name="sesi" value="{{ $sesi }}">
        <button class="btn-danger" @disabled($hitung['mengerjakan'] === 0)>Selesaikan semua Sesi {{ $sesi }} yang mengerjakan</button>
    </form>
</div>

{{-- Tabel --}}
<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
                <th class="w-10 px-4 py-3"><input type="checkbox" id="cek-semua" title="Pilih semua yang sedang mengerjakan"></th>
                <th class="px-4 py-3">Siswa</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Progres</th><th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($siswa as $s)
            <tr class="{{ $s->status === 'mengerjakan' ? 'bg-amber-50/40' : '' }}">
                <td class="px-4 py-3">
                    @if ($s->status === 'mengerjakan')
                        <input type="checkbox" class="cek-baris" name="ids[]" value="{{ $s->id }}" form="form-selesai">
                    @endif
                </td>
                <td class="px-4 py-3">
                    <div class="font-medium text-slate-900">{{ $s->name }}</div>
                    <div class="text-xs text-slate-500">{{ $s->nomor_induk ?: '-' }}</div>
                </td>
                <td class="px-4 py-3">{{ $s->kelas?->nama_lengkap ?? '-' }}</td>
                <td class="px-4 py-3">
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge[$s->status][1] }}">{{ $badge[$s->status][0] }}</span>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">
                    @forelse ($s->berjalan as $h)
                        <div>
                            {{ $h->ujian->judul }}: terjawab <b>{{ $h->jawabans_count }}/{{ $totalSoal[$h->ujian_id] ?? '?' }}</b>
                            &middot; mulai {{ $h->mulai_at?->format('H:i') }}
                            &middot; sisa {{ gmdate('H:i:s', $h->sisaDetik()) }}
                            @if ($h->pelanggaran) &middot; <span class="text-red-600">pelanggaran {{ $h->pelanggaran }}</span> @endif
                        </div>
                    @empty
                        @if ($s->total_ujian) {{ $s->ujian_selesai }}/{{ $s->total_ujian }} ujian selesai @else - @endif
                    @endforelse
                </td>
                <td class="px-4 py-3 text-right">
                    @if ($s->status === 'mengerjakan')
                        <form action="{{ route('admin.monitoring.selesaikan') }}" method="POST"
                              onsubmit="return confirm('Selesaikan ujian {{ e($s->name) }}? Soal yang kosong dihitung salah.')">
                            @csrf
                            <input type="hidden" name="mode" value="pilihan">
                            <input type="hidden" name="ids[]" value="{{ $s->id }}">
                            <button class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">Selesaikan</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400">Tidak ada siswa pada filter ini.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@push('scripts')
<script>
    const cekSemua = document.getElementById('cek-semua');
    const baris = () => [...document.querySelectorAll('.cek-baris')];
    const hitung = () => {
        const n = baris().filter(c => c.checked).length;
        document.getElementById('jml').textContent = n;
        cekSemua.checked = baris().length > 0 && n === baris().length;
        cekSemua.indeterminate = n > 0 && n < baris().length;
    };
    cekSemua.addEventListener('change', () => { baris().forEach(c => c.checked = cekSemua.checked); hitung(); });
    baris().forEach(c => c.addEventListener('change', hitung));

    document.getElementById('form-selesai').addEventListener('submit', e => {
        const n = baris().filter(c => c.checked).length;
        if (!n) { e.preventDefault(); alert('Centang minimal satu siswa.'); return; }
        if (!confirm('Selesaikan ujian ' + n + ' siswa? Soal yang kosong dihitung salah.')) e.preventDefault();
    });

    // Muat ulang otomatis tiap 30 detik, kecuali sedang ada yang dicentang
    setInterval(() => { if (!baris().some(c => c.checked)) location.reload(); }, 30000);
</script>
@endpush
@endsection