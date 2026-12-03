@extends('academy.layout')
@section('title', 'Buat akun')
@section('description', 'Buat akun Aula Nocturna dan temukan jalur belajar yang sesuai dengan jenjang serta minat Anda.')
@section('robots', 'noindex,nofollow')
@section('content')
<main class="auth-shell"><section class="auth-card"><span class="eyebrow">Mulai dengan rasa ingin tahu</span><h1>Buat ruang belajar Anda.</h1><p>Daftar sekali, lalu kami bantu menemukan bidang yang cocok untuk Anda.</p>
<form method="post" action="{{ route('register.submit') }}">@csrf<div class="field"><label for="name">Nama lengkap</label><input class="form-control" id="name" name="name" value="{{ old('name') }}" autocomplete="name" required></div><div class="field"><label for="email">Email</label><input class="form-control" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></div><div class="field"><label for="password">Password · minimal 8 karakter</label><input class="form-control" id="password" type="password" name="password" autocomplete="new-password" required></div><div class="field"><label for="password_confirmation">Ulangi password</label><input class="form-control" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div><button class="button btn btn-warning" type="submit">Buat akun & lanjut survei <span>→</span></button></form>
<div class="auth-switch">Sudah punya akun? <a class="text-link" href="{{ route('login') }}">Masuk</a></div></section></main>
@endsection
