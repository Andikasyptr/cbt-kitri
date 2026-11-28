@extends('layouts.app')
@section('title', 'Review: ' . $hasil->siswa->name)
@section('content')

<a href="{{ route('guru.nilai.index', $ujian) }}" class="mb-4 inline-block text-sm text-blue-600 hover:underline">&larr; Kembali ke daftar nilai</a>

<div class="card mb-4 p-5">
    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="text-lg font-bold text-slate-900">{{ $hasil->siswa->name }}</div>
            <div class="text-sm text-slate-500">
                {{ $hasil->siswa->nomor_induk ?: '-' }} &middot; {{ $hasil->siswa->kelas?->nama_lengkap ?? '-' }}
                &middot; {{ $ujian->judul }}
            </div>
            <div class="mt-1 text-xs text-slate-500">
                Mulai {{ $hasil->mulai_at?->format('d/m/Y H:i') }}
                &middot; {{ $hasil->selesai_at ? 'Selesai ' . $hasil->selesai_at->format('d/m/Y H:i') : 'Belum selesai' }}
                &middot; Pelanggaran: {{ $hasil->pelanggaran }}
            </div>
        </div>
        @if ($hasil->selesai_at)
            <form action="{{ route('guru.nilai.hitung', $hasil) }}" method="POST">
                @csrf
                <button class="btn-ghost">Hitung ulang nilai</button>
            </form>
        @endif
    </div>
</div>

@if ($selisih)
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
        <b>Nilai tersimpan tidak cocok dengan jawaban.</b>
        Tersimpan: {{ $hasil->benar }} benar (nilai {{ $hasil->nilai }}), hasil hitung dari jawaban: {{ $hitung['benar'] }} benar (nilai {{ $hitung['nilai'] }}).
        Klik <b>Hitung ulang nilai</b> untuk memperbaikinya.
    </div>
@endif

@if ($hasil->selesai_at && $ringkas['kosong'] === $hitung['total'])
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        Tidak ada satu pun jawaban tersimpan untuk siswa ini. Kemungkinan jawaban gagal masuk (koneksi putus atau akun diblokir saat ujian).
        Jika perlu, gunakan <b>Reset</b> agar siswa dapat mengulang.
    </div>
@endif

<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
    @foreach ([
        ['Total soal', $hitung['total'], 'text-slate-900'],
        ['Benar', $ringkas['benar'], 'text-green-600'],
        ['Salah', $ringkas['salah'], 'text-red-600'],
        ['Tidak dijawab', $ringkas['kosong'], 'text-amber-600'],
        ['Nilai (hitung ulang)', $hitung['nilai'], 'text-blue-600'],
    ] as [$lb, $ang, $wr])
        <div class="card p-4">
            <div class="text-xs text-slate-500">{{ $lb }}</div>
            <div class="text-2xl font-bold {{ $wr }}">{{ $ang }}</div>
        </div>
    @endforeach
</div>

<p class="mb-3 text-xs text-slate-500">Soal ditampilkan sesuai urutan di bank ujian, bukan urutan acak yang dilihat siswa.</p>

<div class="space-y-3">
    @foreach ($rows as $i => $r)
        @php
            $s = $r['soal'];
            $warna = ['benar' => 'bg-green-100 text-green-700', 'salah' => 'bg-red-100 text-red-700', 'kosong' => 'bg-amber-100 text-amber-700'][$r['status']];
            $teks = ['benar' => 'Benar', 'salah' => 'Salah', 'kosong' => 'Tidak dijawab'][$r['status']];
        @endphp
        <div class="card p-4 sm:p-5">
            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-blue-700">Soal {{ $i + 1 }}</span>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $warna }}">{{ $teks }}</span>
            </div>
            <p class="whitespace-pre-line text-slate-900">{{ $s->pertanyaan }}</p>

            @if ($s->gambar_exists)
                <img src="{{ route('soal.gambar', $s) }}?v={{ $s->updated_at->timestamp }}" class="mt-3 max-h-56 rounded-lg border" alt="Gambar soal" loading="lazy">
            @endif

            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach ($s->opsi as $huruf => $isi)
                    @php
                        $kunci = $huruf === $s->kunci;
                        $dipilih = $huruf === $r['jawaban'];
                        $kelas = $kunci ? 'border-green-300 bg-green-50' : ($dipilih ? 'border-red-300 bg-red-50' : 'border-slate-200');
                    @endphp
                    <div class="flex gap-2 rounded-lg border px-3 py-2 text-sm {{ $kelas }}">
                        <span class="font-bold {{ $kunci ? 'text-green-700' : ($dipilih ? 'text-red-700' : '') }}">{{ $huruf }}.</span>
                        <span class="whitespace-pre-line">{{ $isi }}</span>
                        <span class="ml-auto shrink-0 text-xs font-semibold">
                            @if ($dipilih) <span class="{{ $kunci ? 'text-green-700' : 'text-red-700' }}">Jawaban siswa</span> @endif
                            @if ($kunci && ! $dipilih) <span class="text-green-700">Kunci</span> @endif
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@endsection