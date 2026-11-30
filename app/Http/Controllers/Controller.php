<?php

namespace App\Http\Controllers;

abstract class Controller
{
    // Admin boleh mengakses semua ujian, guru hanya miliknya sendiri
    protected function pastikanMilikGuru($guruId): void
    {
        abort_unless(
            auth()->user()->role === 'admin' || (int) $guruId === (int) auth()->id(),
            403,
            'Ini bukan ujian Anda.'
        );
    }
}