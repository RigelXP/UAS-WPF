@extends('errors.layout')

@section('title', 'Unggahan terlalu besar')

@section('content')
    <div class="code">413 · UKURAN UNGGAHAN</div>
    <h1>PDF belum berhasil diunggah</h1>
    <p>Server lokal menolak data unggahan sebelum sampai ke aplikasi. Tutup server yang sedang berjalan, lalu jalankan ulang <strong>start-demo.bat</strong> agar batas unggahan 25 MB diterapkan. Jika memakai Artisan, ikuti perintah server di README.</p>
    <p>Setelah server menyala kembali, coba unggah PDF sekali lagi.</p>
@endsection
