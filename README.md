# LaporFasilitas API

Backend untuk aplikasi pelaporan kerusakan fasilitas umum LaporFasilitas: REST API untuk aplikasi Android dan dashboard web untuk moderasi laporan.

Klien Android ada di repo [`laporfasilitas-android`](https://github.com/Zaaish-sy/laporfasilitas-android).

## Teknologi

- Laravel 13 (`laravel/framework ^13.17`), PHP 8.3 atau lebih baru (image produksi memakai PHP 8.4)
- Laravel Sanctum untuk token API (aplikasi Android) dan sesi cookie untuk dashboard web
- PostgreSQL (Supabase) dengan skema `laporfasilitas`, trigger riwayat status, dan audit log
- Supabase Storage untuk foto laporan
- Dijalankan sebagai container (FrankenPHP) di Vercel, lihat `Dockerfile.vercel`

## API

Dasar: `/api/v1`. Format galat: `{"error": {"code", "message"}}`, dengan `request_id` pada sebagian galat.

| Metode | Path | Keterangan |
| --- | --- | --- |
| POST | `/auth/register`, `/auth/login` | Daftar dan masuk (batas 6 percobaan per menit per email dan IP) |
| POST | `/auth/logout` | Keluar, menghapus token |
| GET, PATCH | `/me` | Profil sendiri |
| GET | `/categories` | Daftar kategori |
| GET | `/reports`, `/reports/nearby` | Laporan terbit; `nearby` menurut posisi dan radius |
| GET | `/reports/{id}`, `/reports/{id}/status-history` | Detail dan riwayat status |
| GET | `/reports/{id}/ai-analysis` | Hasil analisis AI (perlu login) |
| POST | `/media` | Unggah foto (batas 20 per jam) |
| POST | `/reports` | Buat laporan; wajib `Idempotency-Key` (batas 5 per jam) |
| GET | `/me/reports` | Laporan milik sendiri |
| POST | `/me/reports/{id}/resubmissions` | Ajukan ulang laporan yang diminta revisi; wajib `Idempotency-Key` |
| GET | `/admin/reports/review-queue` | Antrean review (admin dan volunteer) |
| POST | `/admin/reports/{id}/moderation` | Keputusan moderasi dengan `expected_version` |

Kontrak lengkap (isian, kode galat, aturan versi) ada di dokumen API Contract proyek. Keputusan moderasi memakai `expected_version`: versi usang menghasilkan `409 VERSION_CONFLICT`, dan keputusan yang tidak cocok dengan status menghasilkan `409 INVALID_STATUS_TRANSITION`.

## Peran

`user`, `volunteer`, `admin` (dibuat oleh `RoleSeeder`). Admin dapat menyetujui, menolak, meminta revisi, dan menyembunyikan laporan; volunteer hanya memberi rekomendasi. Semua keputusan ditulis bersama riwayat status, review, dan audit dalam satu transaksi. Riwayat status dan `audit_logs` bersifat append-only (dijaga trigger).

Memberi peran pada pengguna yang sudah terdaftar, misalnya lewat `php artisan tinker`:

```php
App\Models\User::where('email', 'alamat@example.com')->first()->assignRole('admin');
```

## Dashboard moderasi

Tersedia di `/admin` untuk admin dan volunteer: antrean review, laporan terbit, detail dengan foto dan riwayat keputusan, serta formulir keputusan. Login memakai sesi cookie terenkripsi dengan CSRF; login dibatasi 6 percobaan per menit. Di produksi atur:

```
SESSION_DRIVER=cookie
SESSION_SECURE_COOKIE=true
```

Pada lingkungan tanpa tabel sesi, driver `array` tidak cukup karena login tidak bertahan antarpermintaan.

## Menjalankan di lokal

Prasyarat: PHP 8.3+ dengan `pdo_pgsql`, Composer, dan PostgreSQL. Skema memakai fitur khusus PostgreSQL (skema bernama, trigger), sehingga SQLite tidak dapat dipakai untuk tes fitur.

```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* di .env dengan PostgreSQL milik sendiri
php artisan migrate --seed
php artisan serve
```

Urutan ini belum diuji pada lingkungan baru; jalur yang teruji adalah CI dan deploy produksi.

Variabel yang dipakai produksi tercantum di `.env.supabase-vercel.example` (nama saja; isi rahasia jangan dimasukkan ke repo): `APP_*`, `DB_*`, `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `LAPORFASILITAS_MEDIA_DISK`, `SUPABASE_STORAGE_BUCKET`, `AI_DISPATCH_ENABLED`, dan `COMPUTER_VISION_*`.

Analisis AI dinonaktifkan secara bawaan (`AI_DISPATCH_ENABLED=false`); laporan baru menunggu tinjauan manual.

## Tes

Tes fitur butuh PostgreSQL. CI GitHub Actions (`.github/workflows/tests.yml`) menjalankannya pada setiap pull request di atas PostgreSQL 17 sekali pakai, ditambah satu job yang membangun image produksi dan memeriksa bahwa container menjawab. Untuk menjalankan secara lokal, arahkan variabel `DB_*` ke basis data uji (jangan basis data produksi), lalu:

```bash
php artisan test
```

Per 10 Desember 2026 suite berisi 84 tes dan semuanya lulus di CI.

## Dokumentasi

Folder `docs/` memuat dokumen desain awal (Backend API Design v1.0, Backend Foundation v1.2, Implementation Review v1.1). Dokumen itu **sudah ketinggalan** dibanding versi terbaru PRD (v2.1), API Contract (v1.1), Checklist (v1.3), dan Foundation Guide (v1.3), yang dikelola terpisah dari repo ini.

## Keterbatasan yang diketahui

- Endpoint bukti penyelesaian, klaim, konfirmasi komunitas, dan pembukaan kembali laporan belum dibangun.
- Dashboard hanya mencakup moderasi (tanpa statistik, manajemen pengguna dan kategori, atau tampilan audit log).
- Tidak ada keputusan untuk membatalkan penyembunyian laporan.
- Analisis AI belum aktif.
