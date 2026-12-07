@echo off
cd /d "%~dp0"
if exist "C:\xampp\php\php.exe" (
    set "PHP_BIN=C:\xampp\php\php.exe"
) else (
    where php >nul 2>&1
    if errorlevel 1 (
        echo PHP tidak ditemukan. Instal PHP atau XAMPP terlebih dahulu.
        pause
        exit /b 1
    )
    set "PHP_BIN=php"
)
"%PHP_BIN%" -d extension=sqlite3 -d extension=pdo_sqlite artisan migrate --force
if errorlevel 1 (
    echo Migrasi database gagal. Pastikan ekstensi SQLite PHP aktif.
    pause
    exit /b 1
)
pushd public
"%PHP_BIN%" -d extension=sqlite3 -d extension=pdo_sqlite -d upload_max_filesize=25M -d post_max_size=32M -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
popd
