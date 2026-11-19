# LaporFasilitas Backend Implementation Review v1.1

Tanggal: 15 November 2026  
Status: implementation overlay; runtime validation still required.

## Ringkasan perubahan

v1.1 melanjutkan starter backend v1.0 dan menutup beberapa gap implementasi tanpa mengubah tiga status utama maupun relasi AI.

### Endpoint yang ditambahkan

| Method | Endpoint | Akses |
|---|---|---|
| GET | `/api/v1/reports/nearby?lat=-0.5022&lng=117.1537&radius_m=3000` | Public; hanya laporan published |
| GET | `/api/v1/reports/{report}/status-history` | Public-safe; owner/volunteer/admin melihat event internal |
| GET | `/api/v1/reports/{report}/ai-analysis` | Owner/admin |

### Konsistensi dan keamanan

1. Migration `2026_11_15_000004_enforce_single_report_attachment_per_media.php` menambahkan unique index pada `report_images.media_file_id`. Ini mencegah satu media file terhubung ke lebih dari satu report meskipun ada dua request bersamaan.
2. `CreateReportService` memeriksa agar media tidak sudah digunakan pada report atau evidence.
3. Idempotency middleware menghapus key ketika respons berstatus 5xx sehingga kegagalan server sementara dapat dicoba ulang dengan key yang sama.
4. Endpoint media publik tidak lagi menganggap gambar dari report soft-deleted sebagai gambar publik.
5. Public status history tidak menampilkan event moderation, alasan internal, atau identitas reviewer.
6. Pemilik report dapat melihat ringkasan AI untuk foto yang terkait. Payload mentah model dan pesan error internal hanya tersedia bagi admin.

## Nearby query

Implementasi v1.1 memakai bounding box untuk memperkecil kandidat, lalu Haversine di PostgreSQL untuk jarak akhir. Ini tidak memerlukan ekstensi PostGIS.

Parameter:

- `lat`: wajib, -85 sampai 85.
- `lng`: wajib, -180 sampai 180.
- `radius_m`: 100 sampai 50.000, default 3.000.
- `per_page`: 1 sampai 50, default 20.

Batas ±85° merupakan batas praktis untuk pilot Samarinda dan mencegah pendekatan bounding box longitude mendekati singularitas kutub. Untuk dataset besar, ganti implementasi dengan PostGIS geography + GiST index dan ukur `EXPLAIN ANALYZE`.

## Status dan AI tetap terpisah

- `moderation_status`: `pending_review`, `needs_revision`, `approved`, `rejected`.
- `publication_status`: `unpublished`, `published`, `hidden`, `archived`.
- `resolution_status`: `not_started`, `awaiting_action`, `in_progress`, `awaiting_confirmation`, `resolved`, `reopened`.
- `ai_analyses.report_image_id` tetap foreign key ke `report_images.id`.
- AI hanya menulis hasil analisis. AI tidak mengubah status report.
- Perubahan status final tetap dilakukan backend melalui service dalam transaksi; trigger PostgreSQL menulis `report_status_histories`.

## Cara menerapkan

Salin overlay v1.1 ke project Laravel 13 yang sudah dibuat sesuai README. Jangan menjalankan SQL schema manual jika migration pertama sudah digunakan.

```bash
php artisan migrate --seed
php artisan route:list --path=api/v1
php artisan test --testsuite=Feature
```

Migration v1.1 akan gagal dengan pesan yang jelas jika database yang sudah berisi data mempunyai `media_file_id` ganda pada `report_images`. Periksa dan rapikan data tersebut terlebih dahulu; jangan menghapus index guard hanya untuk melewati error.

## Batas validasi saat dokumen dibuat

Pemeriksaan yang dapat dilakukan pada lingkungan persiapan:

- PHP syntax lint untuk semua file PHP starter.
- Pemeriksaan struktur ZIP.
- Review statis endpoint, relasi model, SQL query, dan migration.

Belum dapat dilakukan di lingkungan persiapan:

- `composer install` / dependency resolution.
- Laravel application boot dan `artisan route:list`.
- Eksekusi migration pada PostgreSQL.
- Feature/integration tests terhadap trigger, JSONB, dan deferred constraints.

Alasannya: Composer, `psql`, dan ekstensi PHP `pdo_pgsql` tidak tersedia pada runtime persiapan. Jalankan pengujian pada komputer developer dengan PHP 8.3+, Composer 2.x, PostgreSQL, dan `pdo_pgsql`.

## Belum termasuk

- Moderation controller dan endpoint final approval.
- Action claim, community confirmation, evidence submission/review.
- Notifikasi, FCM device registration, audit log browser.
- Python inference service production dan kontrak autentikasi final.
- Email verification, password reset, serta web admin session flow.

Tidak ada integrasi resmi pemerintah yang diasumsikan.
