@extends('academy.layout')

@section('title', 'Katalog kursus')
@section('description', 'Cari dan jelajahi semua materi akademik SD sampai SMA serta pilihan keterampilan Non-akademik.')

@section('content')
<main>
    <section class="academy-hero">
        <div class="wrap hero-copy-block">
            <span class="welcome-chip">PERPUSTAKAAN · {{ $learnerType === 'NON-AKADEMIK' ? 'NON-AKADEMIK' : 'JALUR '.$learnerType }}</span>
            <h1>Katalog <em>pembelajaran.</em></h1>
            <p>Jelajahi materi terbit, lihat stage dan video pengantar, lalu lanjutkan belajar lewat bundle atau pilihan kursus.</p>
            <div class="hero-buttons">
                <a class="button" href="{{ route('dashboard') }}">Ruang belajar →</a>
                <a class="button button-outline" href="{{ route('home') }}">Kembali ke beranda</a>
            </div>
        </div>
    </section>

    <section class="wrap section" style="padding-top:38px">
        <form method="get" action="{{ route('courses') }}" class="catalog-filters" role="search">
            <div class="field" style="margin:0;flex:2;min-width:220px">
                <label for="catalog-search">Cari materi</label>
                <input id="catalog-search" class="form-control" type="search" name="q" value="{{ $query }}" placeholder="Nama materi, kategori, atau topik">
            </div>
            <div class="field" style="margin:0;flex:1;min-width:180px">
                <label for="catalog-type">Jenis materi</label>
                <select class="form-select" id="catalog-type" name="type">
                    <option value="all" @selected($typeFilter === 'all')>Semua jenis</option>
                    <option value="academic" @selected($typeFilter === 'academic')>Akademik</option>
                    @if($learnerType === 'NON-AKADEMIK')
                        <option value="independent" @selected($typeFilter === 'independent')>Non-akademik</option>
                    @endif
                </select>
            </div>
            @if($learnerType === 'NON-AKADEMIK')
                <div class="field" style="margin:0;flex:1;min-width:150px">
                    <label for="catalog-grade">Jenjang akademik</label>
                    <select class="form-select" id="catalog-grade" name="grade">
                        <option value="all" @selected($gradeFilter === 'all')>Semua jenjang</option>
                        @foreach(['SD', 'SMP', 'SMA'] as $grade)
                            <option value="{{ $grade }}" @selected($gradeFilter === $grade)>{{ $grade }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button class="button" type="submit">Terapkan filter</button>
            @if($query || $typeFilter !== 'all' || $gradeFilter !== 'all')
                <a class="button button-outline" href="{{ route('courses') }}">Reset</a>
            @endif
        </form>

        @if($learnerType !== 'NON-AKADEMIK')
            <section class="bundle-card catalog-bundle">
                <div>
                    <span class="eyebrow">BUNDLE AKADEMIK · {{ $learnerType }}</span>
                    <h2 class="serif" style="margin:7px 0">Satu paket untuk seluruh jenjang.</h2>
                    <p class="muted" style="margin:0">Stage pengantar gratis. Bundle membuka stage lanjutan untuk seluruh materi {{ $learnerType }}.</p>
                </div>
                <div style="text-align:right">
                    <div class="bundle-price">Rp{{ number_format(['SD' => 299000, 'SMP' => 399000, 'SMA' => 499000][$learnerType], 0, ',', '.') }}</div>
                    @if($bundleOwned)
                        <span class="recommended-chip">SUDAH DIMILIKI</span>
                    @else
                        <form method="post" action="{{ route('checkout') }}">
                            @csrf
                            <input type="hidden" name="kind" value="school">
                            <input type="hidden" name="grade" value="{{ $learnerType }}">
                            <button class="button" type="submit">Beli bundle {{ $learnerType }} →</button>
                        </form>
                    @endif
                </div>
            </section>
        @endif

        <div class="section-head catalog-heading">
            <div>
                <span class="eyebrow">{{ count($courses) }} materi ditemukan</span>
                <h2>{{ $query ? 'Hasil pencarian' : 'Semua materi' }}</h2>
            </div>
            <p>Stage pertama gratis untuk dicoba. Materi terkunci akan terbuka setelah akses pembelian tersedia.</p>
        </div>

        @if($learnerType === 'NON-AKADEMIK')
            <form method="post" action="{{ route('checkout') }}">
                @csrf
                <input type="hidden" name="kind" value="independent">
        @endif

        @if($courses)
            <div class="shelf-grid">
                @foreach($courses as $course)
                    @php($owned = in_array($course['id'], $ownedIds, true))
                    <article class="shelf-card catalog-card">
                        <span class="eyebrow">{{ $course['type'] === 'academic' ? 'AKADEMIK · '.$course['grade'] : 'NON-AKADEMIK · '.$course['category'] }}</span>
                        <h3>{{ $course['symbol'] }} &nbsp;{{ $course['title'] }}</h3>
                        <p>{{ $course['description'] }}</p>
                        <div class="stage-mini">{{ $course['lessons'] }} stage · Stage 1 gratis · {{ $owned ? 'akses lanjutan terbuka' : 'stage lanjutan terkunci' }}</div>
                        <div class="catalog-card-actions">
                            @if($course['type'] === 'independent')
                                <strong class="price">Rp{{ number_format($course['price'], 0, ',', '.') }}</strong>
                                <label class="select-course">
                                    <input type="checkbox" name="courses[]" value="{{ $course['id'] }}" @disabled($owned)>
                                    {{ $owned ? 'Dimiliki' : 'Pilih untuk checkout' }}
                                </label>
                            @else
                                <span class="recommended-chip">Bundle {{ $course['grade'] }}</span>
                                @if($learnerType === 'NON-AKADEMIK')
                                    <span class="muted" style="font-size:10px">Bisa ditambahkan sebagai bonus gratis</span>
                                @endif
                            @endif
                        </div>
                        <a class="button button-outline small-button" href="{{ route('course.show', $course['id']) }}">Lihat stage & video →</a>
                    </article>
                @endforeach
            </div>
        @else
            <div class="empty" style="padding:28px;margin-top:12px">Belum ada materi yang cocok dengan pencarian atau filter ini. Coba kata kunci atau filter lain.</div>
        @endif

        @if($learnerType === 'NON-AKADEMIK')
                <div class="independent-picker">
                    <label for="academic_course"><strong>Bonus akademik opsional:</strong> pilih satu kursus untuk ditambahkan gratis ke checkout.</label>
                    <select class="academic-addon" id="academic_course" name="academic_course">
                        <option value="">Tanpa bonus akademik</option>
                        @foreach($academicOptions as $academic)
                            <option value="{{ $academic['id'] }}" @disabled(in_array($academic['id'], $ownedIds, true))>{{ $academic['title'] }} · {{ $academic['grade'] }}{{ in_array($academic['id'], $ownedIds, true) ? ' · sudah dimiliki' : '' }}</option>
                        @endforeach
                    </select>
                    <p class="checkout-note">Pilih 1–5 materi Non-akademik. Kursus akademik bonus tidak dihitung dalam batas pilihan tersebut.</p>
                    <button class="button" type="submit">Lanjut ke checkout →</button>
                </div>
            </form>
        @endif
    </section>
</main>
@endsection
