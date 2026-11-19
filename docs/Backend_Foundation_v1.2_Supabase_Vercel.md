# LaporFasilitas — Backend Foundation v1.2

**Arsitektur:** Laravel 13 + PostgreSQL Supabase + Supabase Storage + Docker/FrankenPHP on Vercel Container Runtime.

**Status dokumen:** revisi infrastruktur dari PRD/System Analysis/Database/API Design v1.0. Bukan perubahan domain model.

## 1. Keputusan yang dipertahankan

- API tetap `/api/v1`.
- Laravel tetap menjadi backend dan satu-satunya penulis data bisnis.
- PostgreSQL schema tetap `laporfasilitas`.
- Tabel, UUID, foreign key, dan endpoint tetap mengikuti schema/API v1.0.
- `moderation_status`, `publication_status`, dan `resolution_status` tetap terpisah.
- `ai_analyses.report_image_id` tetap mengarah ke foto laporan yang dianalisis.
- Status history dan audit log harus ditulis pada transaksi bisnis yang sama.
- Android tidak mengakses database atau Storage menggunakan secret admin.
- AI hanya memberi analisis; AI dan Android tidak mengubah status final.
- LaporFasilitas tetap aplikasi independen; tidak mengasumsikan integrasi resmi pemerintah.

## 2. Perubahan v1.2

| Area | v1.0/v1.1 | v1.2 |
|---|---|---|
| PostgreSQL | Lokal/penyedia belum ditentukan | Supabase PostgreSQL |
| Object storage | Provider belum final | Supabase Storage, private bucket |
| Runtime | PHP hosting belum final | Docker image + FrankenPHP di Vercel Container Runtime |
| Filesystem | Local disk | S3-compatible Supabase disk |
| AI queue | Job dispatch diasumsikan tersedia | Dispatch default OFF sampai worker benar-benar tersedia |
| Local uploads | `storage/app` | Tidak digunakan untuk data persisten |

## 3. Arsitektur deployment

```text
Android (Kotlin / Jetpack Compose)
        | HTTPS + Sanctum Bearer token
        v
Vercel Container Runtime (Docker + FrankenPHP + Laravel)
        |-- Supabase PostgreSQL (schema laporfasilitas)
        |-- Supabase Storage (private bucket)
        |-- Future: Python CV inference endpoint / worker
```

Vercel menjalankan container sebagai HTTP Function dan container harus listen pada `PORT` (default 80). Container bersifat stateless/scale-to-zero. Jangan menyimpan upload, cache penting, session penting, atau data antrean hanya di filesystem container.

## 4. Buat Supabase project

1. Buat project baru di Supabase Dashboard.
2. Catat database password dan region.
3. Buka **Connect** lalu pilih **Session pooler** untuk koneksi Laravel awal. Salin host, port, database, username, dan password dari dashboard; jangan menebak format username.
4. Buka Storage dan buat bucket bernama `laporfasilitas-private`.
5. Set bucket menjadi **Private**.
6. Batasi MIME ke `image/jpeg`, `image/png`, `image/webp` (sesuaikan validator yang dipakai).
7. Set batas file sesuai kontrak API (8 MB awal) dan uji dengan file nyata.
8. Buat S3 access key dari pengaturan Supabase Storage S3. Simpan key/secret hanya di environment Laravel.

### Mengapa Session Pooler?

Untuk Laravel/PDO yang menggunakan transaksi, session pooler menghindari sebagian batasan transaction pooling seperti hilangnya session state. Gunakan koneksi pooler yang ditampilkan Dashboard. Jika kelak pindah ke transaction pooler, uji ulang prepared statements, transaction-local settings, migrations, dan row locks.

## 5. Environment Laravel

1. Salin `.env.supabase-vercel.example` menjadi `.env` lokal.
2. Isi nilai dari Supabase Dashboard.
3. Tambahkan `search_path` ke koneksi `pgsql` di `config/database.php`:

```php
'search_path' => env('DB_SEARCH_PATH', 'laporfasilitas,public'),
'sslmode' => env('DB_SSLMODE', 'require'),
```

Jangan mengganti seluruh konfigurasi koneksi bawaan Laravel. Tambahkan dua opsi tersebut ke array koneksi `pgsql` yang sudah ada.

4. Tambahkan isi `config/filesystems.php.supabase-disk.snippet` ke array `disks` di `config/filesystems.php`.
5. Pasang adapter S3 Flysystem:

```bash
composer require league/flysystem-aws-s3-v3:^3.0
```

6. Pastikan `config/laporfasilitas.php` menggunakan `LAPORFASILITAS_MEDIA_DISK=supabase`.

## 6. Database dan migration

**Penting:** schema SQL v1.1 adalah baseline PostgreSQL yang berisi PostgreSQL-specific DDL, function, trigger, dan constraint. Jangan membuat ulang tabel dengan migration Laravel standar yang berbeda nama/kolomnya.

1. Gunakan Supabase project kosong untuk bootstrap pertama.
2. Dari komputer lokal, jalankan migration setelah konfigurasi koneksi benar:

```bash
php artisan config:clear
php artisan migrate --force
php artisan db:seed --force
```

3. Verifikasi schema:

```sql
SELECT table_schema, table_name
FROM information_schema.tables
WHERE table_schema = 'laporfasilitas'
ORDER BY table_name;
```

4. Verifikasi foreign key, trigger, dan index pada database Supabase.
5. Migration produksi dijalankan sebagai langkah terpisah sebelum deployment aplikasi. Jangan menjalankan `migrate` setiap container boot atau setiap request.

### Laravel framework tables

Jika starter menggunakan cache dan database queue Laravel, buat tabel pendukung yang dibutuhkan oleh versi Laravel yang terkunci:

```bash
php artisan make:cache-table
php artisan make:queue-table
php artisan migrate
```

Periksa apakah migration `jobs`, `job_batches`, `failed_jobs`, dan `cache` sudah ada sebelum membuatnya agar tidak duplikat. Pada tahap Vercel Hobby, database queue tidak akan diproses tanpa worker. Jangan menganggap `QUEUE_CONNECTION=database` otomatis menjalankan job.

## 7. Supabase Storage disk

Gunakan disk S3-compatible `supabase` pada snippet. Key object dibuat backend, misalnya:

```text
reports/{user_uuid}/{random_uuid}.jpg
```

Aturan:
- Bucket private.
- `storage_key` hanya disimpan di `media_files`, tidak dikembalikan ke Android.
- Upload dan akses dilakukan lewat Laravel setelah policy memeriksa pemilik/visibilitas laporan.
- Jangan expose S3 access key, secret key, Supabase service-role key, atau database password di APK.
- Jangan menggunakan `publicUrl()` untuk bucket private.
- Gunakan endpoint backend yang memeriksa akses lalu stream file, atau signed URL berumur pendek setelah memastikan policy.
- Jika insert metadata DB gagal setelah object berhasil diupload, hapus object sebagai kompensasi; lakukan logging bila penghapusan kompensasi gagal.

## 8. Docker + FrankenPHP

File disediakan:
- `Dockerfile.vercel`
- `deployment/vercel/Caddyfile`
- `.dockerignore`

Build dan smoke test lokal:

```bash
docker build -f Dockerfile.vercel -t laporfasilitas-api:v1.2 .
docker run --rm -p 8080:80 --env-file .env laporfasilitas-api:v1.2
```

Uji:

```bash
curl -i http://localhost:8080/up
curl -i http://localhost:8080/api/v1/categories
```

Jika route health `/up` tidak tersedia pada bootstrap project, tambahkan health route Laravel yang hanya mengembalikan status aplikasi tanpa membocorkan konfigurasi atau secret.

## 9. Deploy ke Vercel

1. Push source ke repository Git.
2. Import repository ke Vercel.
3. Pilih Container framework/preset bila auto-detection tidak memilih container. `Dockerfile.vercel` dideteksi secara khusus.
4. Tambahkan environment variables Production dan Preview secara terpisah. Minimal: `APP_KEY`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_*`, `DB_SEARCH_PATH`, `DB_SSLMODE`, `LAPORFASILITAS_MEDIA_DISK`, `SUPABASE_S3_*`, `SUPABASE_STORAGE_BUCKET`.
5. Jangan masukkan `.env` ke Git. Periksa `.dockerignore` dan secret scanning.
6. Deploy preview terlebih dahulu.
7. Jalankan migration dari mesin developer/CI yang punya akses ke Supabase, bukan saat container startup.
8. Uji `/up`, register/login/logout, categories, upload media, create report, dan read report.
9. Setelah preview lulus, promote/deploy production.

Perintah CLI umum:

```bash
npm i -g vercel
vercel login
vercel link
vercel env add APP_KEY production
vercel deploy
vercel deploy --prod
```

Untuk environment variables, masukkan setiap value melalui prompt CLI atau dashboard; jangan menyimpan secrets di file `vercel.json`.

## 10. Queue dan AI — batasan yang wajib dipahami

Vercel Container Runtime melayani HTTP request dan dapat scale to zero. Itu bukan worker Laravel permanen. Maka:

- `QUEUE_CONNECTION=database` hanya menyimpan job; bukan menjalankannya.
- Jangan menjalankan `queue:work` di proses utama HTTP container.
- Jangan dispatch AI job jika tidak ada worker yang aktif.
- `AI_DISPATCH_ENABLED=false` menjadi default v1.2. Baris `ai_analyses` tetap dibuat dengan `processing_status=queued` agar alur data dapat dikembangkan, tetapi jangan tampilkan seolah-olah analisis sudah berjalan.
- Saat AI benar-benar diintegrasikan, pilih worker terpisah yang dapat menerima job/HTTP event secara durable, atau inference service eksternal dengan callback terautentikasi. Worker harus meng-update hanya `ai_analyses` yang merujuk `report_image_id`, bukan kolom status report.
- Untuk demo tugas, manual review tetap berfungsi meskipun AI dinonaktifkan.

## 11. Security checklist

- [ ] `APP_DEBUG=false` pada Vercel.
- [ ] `APP_KEY` unik dan konsisten untuk deployment.
- [ ] DB password dan S3 secret hanya di environment backend.
- [ ] Supabase Storage bucket private.
- [ ] Tidak ada Supabase service-role key di Android.
- [ ] Sanctum token hanya diberikan setelah register/login dan dicabut saat logout.
- [ ] Rate limit login/register/upload.
- [ ] File divalidasi berdasarkan MIME/content dan ukuran.
- [ ] Policy memeriksa pemilik media/laporan.
- [ ] Public API tidak mengungkap `storage_key`, email, nomor telepon, catatan moderator, atau raw AI payload.
- [ ] Status hanya berubah melalui service backend + transaction + history + audit.
- [ ] AI dispatch tetap OFF sampai worker tersedia.

## 12. Checklist test awal

### Supabase
- [ ] Laravel dapat membuka koneksi SSL ke Supabase.
- [ ] `current_schema()`/`search_path` mengarah ke `laporfasilitas`.
- [ ] Semua tabel dan constraint baseline tersedia.
- [ ] Role dan kategori ter-seed tanpa duplikasi.
- [ ] Trigger status history bekerja pada transaksi commit/rollback.

### Storage
- [ ] Upload JPG/PNG/WebP berhasil.
- [ ] File non-image ditolak.
- [ ] File di atas batas ditolak.
- [ ] Bucket private tidak dapat diakses anonim.
- [ ] Pemilik dapat mengakses media sesuai policy.
- [ ] User lain tidak dapat mengakses media privat.
- [ ] Jika metadata gagal dibuat, object upload dikompensasi/dihapus.

### API dan domain
- [ ] Register otomatis mendapat role `user`, bukan admin.
- [ ] Login token valid; password salah memberi pesan generik.
- [ ] Logout mencabut token aktif.
- [ ] Client mengirim status final pada register/report create/update tetapi backend mengabaikan/menolak field tersebut.
- [ ] Laporan dibuat dengan status awal server-side.
- [ ] AI analysis selalu punya `report_image_id`.
- [ ] AI tidak dapat mengubah status report.
- [ ] Status update + history + audit log rollback bersama jika salah satu gagal.
- [ ] Idempotency mencegah laporan ganda.

### Vercel
- [ ] Image berhasil dibangun dari Dockerfile.
- [ ] Container listen pada `$PORT`.
- [ ] `/up` merespons sehat.
- [ ] Cold start dapat diterima.
- [ ] Request tidak menulis file persisten ke local filesystem.
- [ ] Logs tidak memuat password, token, atau signed URL.
- [ ] Preview dan production memakai environment yang berbeda.
- [ ] Uji upload file pada batas ukuran melalui Vercel, karena request/body limit dapat berbeda dari lokal.

## 13. Asumsi baru yang ditandai

1. **A1 — Supabase schema:** schema tetap `laporfasilitas`; Laravel connection search path ditetapkan `laporfasilitas,public`.
2. **A2 — Supabase Storage:** bucket `laporfasilitas-private` dibuat private; nama bucket ini baru dan dapat diubah melalui environment.
3. **A3 — Storage protocol:** Laravel memakai S3-compatible endpoint Supabase melalui Flysystem S3 adapter.
4. **A4 — Database connection:** Session Pooler dipilih sebagai default awal; nilai host/user wajib disalin dari Dashboard.
5. **A5 — Vercel runtime:** memakai Dockerfile container + FrankenPHP yang bind ke `$PORT`; perlu build/deploy smoke test aktual.
6. **A6 — Queue/AI:** tidak ada worker permanen yang diasumsikan tersedia di Vercel Hobby; AI dispatch default nonaktif.
7. **A7 — Framework tables:** cache/queue migrations Laravel hanya ditambahkan jika memang dipakai dan belum ada di repo.
8. **A8 — Migrations:** baseline SQL PostgreSQL tetap menjadi sumber schema; tidak dibuat ulang dengan migration yang mengubah nama/kolom.

## 14. Sumber resmi

- Vercel Docker/container functions: https://vercel.com/kb/guide/docker
- Vercel Dockerfile changelog: https://vercel.com/changelog/bring-your-dockerfile-to-vercel-functions
- Vercel limits: https://vercel.com/docs/limits
- Supabase Laravel quickstart: https://supabase.com/docs/guides/getting-started/quickstarts/laravel
- Supabase PostgreSQL connections: https://supabase.com/docs/guides/database/connecting-to-postgres
- Supabase Storage: https://supabase.com/docs/guides/storage
- FrankenPHP Laravel: https://github.com/php/frankenphp/blob/main/docs/laravel.md
- Laravel deployment: https://laravel.com/docs/13.x/deployment
