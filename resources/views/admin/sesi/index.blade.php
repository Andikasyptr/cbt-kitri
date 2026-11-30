@extends('layouts.app')
@section('title', 'Sesi Ujian')
@section('content')
@php
    $label = ['1' => 'Sesi 1', '2' => 'Sesi 2', 'semua' => 'Semua sesi', 'tutup' => 'Ditutup'][$aktif] ?? $aktif;
    $warnaAktif = ['1' => 'bg-blue-600', '2' => 'bg-violet-600', 'semua' => 'bg-green-600', 'tutup' => 'bg-red-600'][$aktif] ?? 'bg-slate-600';
@endphp

{{-- Sesi aktif --}}
<div class="card mb-6 p-5">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h2 class="text-lg font-bold text-slate-900">Sesi yang sedang dibuka</h2>
        <span class="rounded-full px-3 py-1 text-sm font-semibold text-white {{ $warnaAktif }}">{{ $label }}</span>
        <span class="text-sm text-slate-500">Siswa sedang mengerjakan: <b class="text-slate-800">{{ $sedang }}</b></span>
    </div>

    <form action="{{ route('admin.sesi.aktif') }}" method="POST" class="space-y-4">
        @csrf
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['1', 'Sesi 1', $ringkas['1'] . ' siswa', 'Hanya siswa sesi 1 yang bisa masuk'],
                ['2', 'Sesi 2', $ringkas['2'] . ' siswa', 'Hanya siswa sesi 2 yang bisa masuk'],
                ['semua', 'Semua sesi', 'Tanpa pembatasan', 'Semua siswa bisa masuk'],
                ['tutup', 'Tutup semua', 'Darurat', 'Tidak ada siswa yang bisa masuk'],
            ] as [$v, $judul, $sub, $ket])
                <label class="cursor-pointer rounded-xl border p-4 transition hover:bg-slate-50 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 has-[:checked]:ring-2 has-[:checked]:ring-blue-600/20">
                    <div class="flex items-center gap-2">
                        <input type="radio" name="sesi_aktif" value="{{ $v }}" @checked($aktif === $v) class="h-4 w-4">
                        <span class="font-semibold text-slate-900">{{ $judul }}</span>
                    </div>
                    <div class="mt-1 text-sm text-slate-700">{{ $sub }}</div>
                    <div class="text-xs text-slate-500">{{ $ket }}</div>
                </label>
            @endforeach
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <button class="btn-primary" onclick="return confirm('Ganti sesi aktif? Siswa di luar sesi akan langsung dikeluarkan.')">Terapkan</button>
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="paksa" value="1"> Paksa, walau ada siswa yang sedang mengerjakan
            </label>
        </div>
    </form>

    @if ($ringkas['kosong'] > 0)
        <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
            <b>{{ $ringkas['kosong'] }} siswa belum dikelompokkan.</b> Mereka tidak bisa masuk selama Sesi 1 atau Sesi 2 aktif.
        </p>
    @endif
</div>

{{-- Pengelompokan per kelas --}}
<div class="card mb-6">
    <div class="flex flex-col gap-2 border-b border-slate-100 p-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-semibold text-slate-900">Pengelompokan per kelas</h2>
            <p class="text-xs text-slate-500">"Bagi dua" mengurutkan siswa berdasarkan nama: separuh pertama ke sesi 1, separuh kedua ke sesi 2.</p>
        </div>
        <form action="{{ route('admin.sesi.atur') }}" method="POST"
              onsubmit="return confirm('Bagi dua SEMUA kelas? Pengelompokan sebelumnya akan diganti.')">
            @csrf
            <input type="hidden" name="mode" value="bagi">
            <input type="hidden" name="kelas_id" value="semua">
            <button class="btn-ghost">Bagi dua semua kelas</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Siswa</th>
                    <th class="px-4 py-3">Sesi 1</th><th class="px-4 py-3">Sesi 2</th><th class="px-4 py-3">Belum</th>
                    <th class="px-4 py-3">Atur</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($kelasList as $k)
                @php $belum = $k->siswa_count - $k->sesi1_count - $k->sesi2_count; @endphp
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $k->nama_lengkap }}</td>
                    <td class="px-4 py-3">{{ $k->siswa_count }}</td>
                    <td class="px-4 py-3 text-blue-700">{{ $k->sesi1_count }}</td>
                    <td class="px-4 py-3 text-violet-700">{{ $k->sesi2_count }}</td>
                    <td class="px-4 py-3 {{ $belum > 0 ? 'text-amber-600 font-semibold' : 'text-slate-400' }}">{{ $belum }}</td>
                    <td class="px-4 py-3">
                        <form action="{{ route('admin.sesi.atur') }}" method="POST" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="kelas_id" value="{{ $k->id }}">
                            <select name="sesi" class="px-2 py-1.5">
                                <option value="1">Semua ke sesi 1</option>
                                <option value="2">Semua ke sesi 2</option>
                                <option value="0">Kosongkan sesi</option>
                            </select>
                            <button name="mode" value="kelas" class="btn-ghost px-3 py-1.5">Terapkan</button>
                            <button name="mode" value="bagi" class="btn bg-slate-800 px-3 py-1.5 text-white hover:bg-slate-900">Bagi dua</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada kelas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Import Excel --}}
<div class="card mb-6 p-5">
    <h2 class="mb-1 font-semibold text-slate-900">Import dari Excel</h2>
    <p class="mb-3 text-xs text-slate-500">Kolom A berisi NIS, kolom B berisi sesi (1 atau 2; kosong untuk menghapus sesi). Baris pertama adalah header.</p>
    <form action="{{ route('admin.sesi.import') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        @csrf
        <input type="file" name="file" accept=".xlsx,.xls" required
               class="block w-full rounded-lg border border-slate-300 p-2 text-sm sm:max-w-md file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:font-medium file:text-blue-700">
        <button class="btn-success">Proses file</button>
    </form>
</div>

{{-- Daftar siswa --}}
<form method="GET" class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:p-4">
    <input name="q" value="{{ request('q') }}" placeholder="Cari nama atau NIS" class="flex-1 px-3 py-2">
    <select name="kelas_id" class="px-3 py-2 sm:w-52">
        <option value="">Semua kelas</option>
        @foreach ($kelasList as $k)
            <option value="{{ $k->id }}" @selected(request('kelas_id') == $k->id)>{{ $k->nama_lengkap }}</option>
        @endforeach
    </select>
    <select name="sesi" class="px-3 py-2 sm:w-40">
        <option value="">Semua sesi</option>
        <option value="1" @selected(request('sesi') === '1')>Sesi 1</option>
        <option value="2" @selected(request('sesi') === '2')>Sesi 2</option>
        <option value="kosong" @selected(request('sesi') === 'kosong')>Belum ada sesi</option>
    </select>
    <select name="per_page" class="px-3 py-2 sm:w-32" title="Jumlah siswa per halaman" onchange="this.form.submit()">
        @foreach ([25, 50, 100, 250, 500] as $n)
            <option value="{{ $n }}" @selected((int) request('per_page', 25) === $n)>{{ $n }} / hal</option>
        @endforeach
    </select>
    <button class="btn bg-slate-800 text-white hover:bg-slate-900">Cari</button>
</form>

<form id="form-pilih" action="{{ route('admin.sesi.atur') }}" method="POST"
      class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:items-center">
    @csrf
    <input type="hidden" name="mode" value="pilihan">
    <span class="text-sm font-medium text-slate-700">Siswa yang dicentang: <b id="jml" class="text-blue-600">0</b></span>
    <select name="sesi" class="px-3 py-2 sm:w-48">
        <option value="1">Pindah ke sesi 1</option>
        <option value="2">Pindah ke sesi 2</option>
        <option value="0">Kosongkan sesi</option>
    </select>
    <button class="btn bg-slate-800 text-white hover:bg-slate-900">Terapkan</button>
</form>

<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
                <th class="w-10 px-4 py-3"><input type="checkbox" id="cek-semua" title="Pilih semua di halaman ini"></th>
                <th class="px-4 py-3">Siswa</th><th class="px-4 py-3">NIS</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Sesi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($siswa as $u)
            <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3"><input type="checkbox" class="cek-baris" name="ids[]" value="{{ $u->id }}" form="form-pilih"></td>
                <td class="px-4 py-3 font-medium text-slate-900">{{ $u->name }}</td>
                <td class="px-4 py-3 text-slate-600">{{ $u->nomor_induk ?: '-' }}</td>
                <td class="px-4 py-3">{{ $u->kelas?->nama_lengkap ?? '-' }}</td>
                <td class="px-4 py-3">
                    @if ($u->sesi === 1)
                        <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-700">Sesi 1</span>
                    @elseif ($u->sesi === 2)
                        <span class="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-semibold text-violet-700">Sesi 2</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-700">Belum</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">Tidak ada siswa.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
    <p class="text-xs text-slate-500">
        Menampilkan {{ number_format($siswa->firstItem() ?? 0) }}&ndash;{{ number_format($siswa->lastItem() ?? 0) }}
        dari {{ number_format($siswa->total()) }} siswa
    </p>
    <div>{{ $siswa->links() }}</div>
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
    document.getElementById('form-pilih').addEventListener('submit', e => {
        if (!baris().some(c => c.checked)) { e.preventDefault(); alert('Centang minimal satu siswa.'); }
    });
</script>
@endpush
@endsection