@extends('academy.layout')
@section('title', 'Masuk ke ruang belajar')
@section('description', 'Masuk ke Aula Nocturna untuk melanjutkan kursus akademik SD hingga SMA dan keterampilan Non-akademik.')
@section('content')
<main class="auth-shell"><section class="auth-card"><span class="eyebrow">Selamat datang kembali</span><h1>Masuk ke ruang belajar.</h1><p>Lanjutkan perjalanan Anda bersama Aula Nocturna.</p>
<form method="post" action="{{ route('login.submit') }}">@csrf<div class="field"><label for="email">Email</label><input class="form-control" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></div><div class="field"><label for="password">Password</label><input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required></div><button class="button btn btn-warning" type="submit">Masuk <span>→</span></button></form>
<div class="demo-credentials"><strong>Akun demo tersedia</strong><br>Student: pelajar@aula.id &nbsp;·&nbsp; Password: belajar123<br>Admin: admin@aula.id &nbsp;·&nbsp; Password: admin123</div><div class="auth-switch">Belum punya akun? <a class="text-link" href="{{ route('register') }}">Daftar gratis</a></div></section></main>
@endsection
