@extends('academy.layout')
@section('title', 'Tentukan jalur belajar')
@section('robots', 'noindex,nofollow')
@section('content')
<main class="auth-shell"><section class="auth-card" style="width:min(760px,100%)"><span class="eyebrow">Pilih jalur · 01</span><h1>Materi apa yang ingin kamu jelajahi?</h1><p>Pilih jalur yang paling sesuai. Jalur akademik akan langsung menuju bundle jenjang; Non-akademik akan membuka katalog materi pilihan.</p>
@if($errors->any())<div class="course-errors" role="alert">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('survey.submit') }}">@csrf<div class="field"><label>Pilih satu jalur belajar</label><div class="survey-grid">@foreach([
    ['SD','Fondasi belajar sekolah dasar dan rasa ingin tahu sejak awal.'],
    ['SMP','Perkuat konsep dan temukan hubungan antar pelajaran.'],
    ['SMA','Pendalaman materi sekolah menengah atas sampai siap melangkah lebih jauh.'],
    ['NON-AKADEMIK','Pilih keterampilan hidup: kebugaran, barber, kreator, wirausaha, dan lainnya.'],
] as [$value,$description])<label class="choice" style="display:flex;align-items:flex-start;gap:12px;padding:18px"><input type="radio" name="learner_type" value="{{ $value }}" required @checked(old('learner_type', $saved['learner_type'] ?? '') === $value)><span><strong>{{ $value === 'NON-AKADEMIK' ? 'Non-akademik' : $value }}</strong><span class="muted" style="display:block;margin-top:5px">{{ $description }}</span></span></label>@endforeach</div></div><button class="button" type="submit">Lanjutkan <span>→</span></button></form></section></main>
@endsection
