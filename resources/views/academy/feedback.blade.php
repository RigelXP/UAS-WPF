@extends('academy.layout')
@section('title', 'Feedback student')
@section('robots', 'noindex,nofollow')
@section('content')
<main>
    <section class="academy-hero">
        <div class="wrap">
            <span class="welcome-chip">RUANG STUDENT · SUARA ANDA</span>
            <h1>Kirim feedback.</h1>
            <p>Sampaikan ide, kendala, atau masukan. Balasan admin akan muncul di notifikasi dashboard dan halaman ini.</p>
        </div>
    </section>
    <div class="wrap dash-layout">
        <aside class="side-nav">
            <a href="{{ route('dashboard') }}">◈ &nbsp; Ruang belajar</a>
            <a href="{{ route('courses') }}">▤ &nbsp; Katalog kursus</a>
            <a class="active" href="{{ route('feedback') }}">✉ &nbsp; Feedback</a>
        </aside>
        <div class="dash-main">
            <section class="auth-card feedback-form-card" style="width:100%;margin-bottom:32px">
                <span class="eyebrow">KOTAK SURAT AULA</span>
                <h2 style="font-size:26px;margin:8px 0">Apa yang ingin kamu sampaikan?</h2>
                <form method="post" action="{{ route('feedback.submit') }}">
                    @csrf
                    <div class="field">
                        <label for="subject">Topik feedback</label>
                        <input class="form-control" id="subject" name="subject" maxlength="120" required value="{{ old('subject') }}" placeholder="Contoh: Saran untuk materi Biologi">
                    </div>
                    <div class="field">
                        <label for="message">Ceritakan lebih lanjut</label>
                        <textarea class="form-control" id="message" name="message" rows="5" maxlength="2000" required placeholder="Tulis ide, pengalaman, atau kendala yang kamu temui…">{{ old('message') }}</textarea>
                        <small class="muted">10–2.000 karakter. Admin akan membalas melalui notifikasi.</small>
                    </div>
                    <button class="button" type="submit">Kirim feedback →</button>
                </form>
            </section>
            <div class="section-head"><div><span class="eyebrow">RIWAYAT PESAN</span><h2>Feedback dan balasan</h2></div></div>
            @forelse($feedback as $item)
                <article class="feedback-card">
                    <div class="feedback-card-head">
                        <div><span class="eyebrow">{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d M Y · H:i') }}</span><h3>{{ $item->subject }}</h3></div>
                        <span class="recommended-chip">{{ $item->status === 'replied' ? 'SUDAH DIBALAS' : 'MENUNGGU BALASAN' }}</span>
                    </div>
                    <p class="feedback-message">{{ $item->message }}</p>
                    @if($item->admin_reply)
                        <div class="feedback-reply"><span class="eyebrow">BALASAN ADMIN · {{ \Illuminate\Support\Carbon::parse($item->replied_at)->format('d M Y · H:i') }}</span><p>{{ $item->admin_reply }}</p></div>
                    @endif
                </article>
            @empty
                <div class="empty" style="padding:22px">Belum ada feedback. Pesan yang kamu kirim akan tersimpan di sini bersama balasan admin.</div>
            @endforelse
        </div>
    </div>
</main>
@endsection
