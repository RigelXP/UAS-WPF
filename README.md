# UAS-WPF · Aula Nocturna

Platform belajar Laravel 12 dengan jalur akademik SD–SMA dan kursus Non-akademik. Tampilan menggunakan Blade, PHP, HTML, Bootstrap, dan CSS tema punk rock.

## Menjalankan aplikasi

Di Windows/XAMPP, jalankan `start-demo.bat`. Skrip ini memuat ekstensi SQLite, menerapkan migrasi database, lalu menjalankan server lokal di `http://127.0.0.1:8000`. Biarkan jendela terminal terbuka selama aplikasi digunakan.

Jika menjalankan Artisan secara manual, pastikan ekstensi `sqlite3` dan `pdo_sqlite` aktif pada PHP, jalankan `php artisan migrate --force`, lalu jalankan server dengan `php -d upload_max_filesize=25M -d post_max_size=32M artisan serve`. Batas ini diperlukan agar unggahan PDF hingga 25 MB tidak ditolak PHP sebelum mencapai aplikasi.

## Alur utama

- Student mendaftar atau login, lalu memilih SD, SMP, SMA, atau Non-akademik.
- Pilihan akademik menuju pembayaran bundle jenjang. Pilihan Non-akademik menuju katalog `/courses`, tempat student memilih materi dan melanjutkan ke checkout.
- Stage pertama materi bisa dilihat gratis. Akses pembelian membuka materi lanjutan yang tersedia.
- Dashboard student menampilkan kursus, progress, dan notifikasi materi baru yang sesuai dengan jalurnya.
- Student dapat mengirim feedback dari menu Feedback. Feedback masuk ke dashboard admin; balasan admin muncul sebagai notifikasi pada dashboard dan riwayat feedback student.
- Dashboard admin `/admin` menampilkan jumlah akun terdaftar, paket terjual, pendapatan tercatat, dan notifikasi pendaftaran serta pembelian.
- Admin dapat menyimpan materi sebagai draf atau memublikasikannya. Cukup isi Stage 1 untuk contoh; stage tambahan bersifat opsional. Materi terbit tampil di katalog dan notifikasinya muncul pada dashboard student yang sesuai.

## Akun demo

- Student: `pelajar@aula.id` / `belajar123`
- Admin: `admin@aula.id` / `admin123`

## Alur demo presentasi

1. Jalankan `start-demo.bat`, lalu buka `http://127.0.0.1:8000`.
2. Masuk sebagai student demo dan pilih jalur belajar pada survei.
3. Tunjukkan katalog, stage gratis, dan stage lanjutan yang terkunci. Untuk simulasi pembelian, lanjutkan checkout; transaksi demo tidak memproses uang sungguhan.
4. Keluar lalu masuk sebagai admin. Buat materi dengan satu stage dan satu PDF, simpan sebagai draf, lalu edit dan pilih **Selesai · publikasikan materi**.
5. Kembali ke student demo untuk melihat notifikasi materi baru dan membuka materi dari katalog.

Gunakan akun demo yang sama selama presentasi agar perubahan jalur, transaksi, dan notifikasi tersimpan di database lokal.

Akun yang mendaftar, pembelian demo, dan notifikasi disimpan di SQLite (`database/database.sqlite`). Materi buatan admin disimpan di `storage/app/private/materials.json`, sedangkan PDF unggahan berada di `storage/app/private/course-pdfs/`. Statistik dimulai dari 0 dan dihitung dari transaksi tersimpan; akun demo tidak dihitung sebagai pendaftar.

Pembayaran masih berupa simulasi lokal dan tidak memproses uang sungguhan atau terhubung ke payment gateway.
