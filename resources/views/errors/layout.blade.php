<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#121216">
    <title>@yield('title', 'Terjadi kendala') | Aula Nocturna</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body{min-height:100vh;margin:0;background:radial-gradient(circle at 15% 8%,#f0443e1c,transparent 28%),radial-gradient(#d5f23c10 1px,transparent 1px),#121216;background-size:auto,14px 14px;color:#f1eee4;display:grid;place-items:center;font-family:'Space Grotesk',Arial,sans-serif}.error-card{width:min(620px,calc(100% - 32px));padding:clamp(28px,6vw,58px);text-align:center;border:2px solid #f0443e;background:#1d1d23;box-shadow:7px 7px 0 #d5f23c}.sigil{color:#d5f23c;font-size:36px}.code{font-family:'Space Grotesk',sans-serif;color:#d5f23c;font-size:12px;letter-spacing:3px}.error-card h1{font-family:'Oswald','Arial Narrow',sans-serif;font-size:clamp(30px,6vw,48px);text-transform:uppercase;margin:12px 0}.error-card p{font:14px/1.8 'Space Grotesk',sans-serif;color:#b9b4bd}.btn-warning{--bs-btn-bg:#f0443e;--bs-btn-border-color:#f0443e;--bs-btn-color:#fff;--bs-btn-hover-bg:#d93432;--bs-btn-hover-border-color:#d93432;--bs-btn-hover-color:#fff;border-radius:3px;padding:11px 18px;text-transform:uppercase;box-shadow:4px 4px 0 #d5f23c}.btn-outline-light{border-radius:3px;text-transform:uppercase}
    </style>
</head>
<body><main class="error-card"><div class="sigil" aria-hidden="true">✦</div>@yield('content')<div class="d-flex justify-content-center flex-wrap gap-2 mt-4"><a class="btn btn-warning" href="{{ route('login') }}">Kembali ke halaman masuk</a><a class="btn btn-outline-light" href="javascript:history.back()">Kembali</a></div></main></body>
</html>
