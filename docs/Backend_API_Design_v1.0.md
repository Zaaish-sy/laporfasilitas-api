# LAPORFASILITAS
## Backend API Design & REST API Contract

**Dokumen:** API Design v1.0 – Draft  
**Tanggal:** 13 November 2026  
**Produk:** AI-Assisted Community Facility Reporting Platform  
**Backend yang direncanakan:** Laravel 13.x + PostgreSQL  
**Client:** Android Kotlin + Jetpack Compose; Web Admin Dashboard  
**Wilayah pilot:** Samarinda, Kalimantan Timur  
**Status:** Rancangan; belum menjadi spesifikasi produksi yang disahkan.

> Dokumen ini melanjutkan PRD, System Analysis, ERD, dan starter PostgreSQL LaporFasilitas. Rekomendasi baru ditandai sebagai rekomendasi. LaporFasilitas tetap merupakan aplikasi independen berbasis komunitas, bukan aplikasi resmi pemerintah dan tidak menjamin bahwa laporan akan diperbaiki oleh instansi tertentu.

---

# 1. Tujuan dan batas API

Backend API menjadi penghubung antara aplikasi Android, web admin, PostgreSQL, object storage, dan AI Service.

Tanggung jawab backend:

1. Autentikasi dan otorisasi pengguna.
2. Validasi data laporan dan lampiran.
3. Pengelolaan kategori, laporan, konfirmasi, pengajuan tindak lanjut, dan bukti.
4. Menentukan perubahan status berdasarkan business rules.
5. Memanggil AI Service melalui job/queue, bukan dari aplikasi Android secara langsung.
6. Menyediakan data publik yang aman untuk daftar, peta, dan detail laporan.
7. Mengirim notifikasi dan menyimpan audit trail.

Backend adalah satu-satunya komponen yang boleh menulis perubahan status bisnis ke PostgreSQL. Android tidak boleh mengirim nilai `moderation_status`, `publication_status`, atau `resolution_status` sebagai instruksi bebas.

## 1.1 Prinsip desain

- API versioning menggunakan prefix `/api/v1`.
- Format request/response menggunakan JSON, kecuali upload file.
- Semua endpoint memakai HTTPS pada staging/production.
- Android menggunakan Bearer token melalui Laravel Sanctum.
- Web admin memakai Laravel session atau Sanctum SPA cookie sesuai deployment.
- Validasi dilakukan server-side menggunakan Form Request.
- Otorisasi menggunakan Policy/Gate dan pemeriksaan kepemilikan resource; role token saja tidak cukup.
- List endpoint memakai pagination dan batas `per_page`.
- Operasi create yang mungkin diulang karena koneksi tidak stabil harus mendukung idempotency.
- Media storage key tidak ditampilkan ke client.

# 2. Rekomendasi versi dan paket

**Rekomendasi saat ini:** Laravel 13.x, dengan syarat lingkungan menjalankan PHP 8.3 atau lebih baru. Dokumentasi Laravel menyatakan Laravel 13 memerlukan PHP >= 8.3. Jika komputer atau hosting belum memenuhi persyaratan itu, periksa versi PHP sebelum membuat project; jangan memaksakan Laravel 13 pada runtime yang tidak didukung.

Paket/fitur yang direncanakan:

| Komponen | Kegunaan | Status |
|---|---|---|
| Laravel 13.x | Backend REST API dan web dashboard | Rekomendasi |
| Laravel Sanctum | Bearer token Android; opsi cookie auth untuk SPA admin | Rekomendasi |
| Laravel Queue | Proses analisis AI dan notifikasi secara asynchronous | Rekomendasi |
| PostgreSQL | Database utama | Sudah menjadi rancangan |
| PostGIS | Query lokasi/radius yang efisien | Opsional untuk tahap awal |
| Object Storage | Menyimpan file gambar | Penyedia belum diputuskan |

Perintah awal setelah PHP dan Composer memenuhi syarat:

```bash
composer create-project laravel/laravel laporfasilitas-api
cd laporfasilitas-api
php artisan install:api
```

Perintah `install:api` digunakan Laravel untuk menyiapkan API authentication melalui Sanctum. Android menerima personal access token sebagai Bearer token. Sanctum menyediakan token abilities, tetapi Policy/Gate aplikasi tetap harus memeriksa apakah pengguna berhak mengakses record tertentu.

> Catatan: versi framework harus dikunci di `composer.json` dan diuji pada komputer developer serta server. Jangan menggunakan kata “terbaru” sebagai versi dependency di production tanpa mengunci versi.

# 3. Konvensi API

## 3.1 Base URL

Development:

```text
http://localhost:8000/api/v1
```

Staging/production (contoh domain, belum ditentukan):

```text
https://api.example-domain.id/api/v1
```

## 3.2 Header

Request JSON:

```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer <access_token>
```

Untuk upload file:

```http
Accept: application/json
Authorization: Bearer <access_token>
Content-Type: multipart/form-data
```

Untuk operasi idempotent create:

```http
Idempotency-Key: <random-unique-key>
```

`Authorization` tidak diperlukan untuk endpoint publik. `Content-Type` multipart dibuat otomatis oleh HTTP client agar boundary tidak hilang.

## 3.3 Format response sukses

Single resource:

```json
{
  "data": {
    "id": "6dcf5e80-90b5-4e9f-9a7d-d09e7ea6ca2a",
    "title": "Jalan berlubang di sekitar taman",
    "resolution_status": "awaiting_action"
  },
  "meta": {
    "request_id": "req_example_001"
  }
}
```

Paginated collection:

```json
{
  "data": [],
  "links": {
    "first": "https://api.example-domain.id/api/v1/reports?page=1",
    "last": "https://api.example-domain.id/api/v1/reports?page=4",
    "prev": null,
    "next": "https://api.example-domain.id/api/v1/reports?page=2"
  },
  "meta": {
    "current_page": 1,
    "last_page": 4,
    "per_page": 20,
    "total": 73,
    "request_id": "req_example_002"
  }
}
```

## 3.4 Format error

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim belum sesuai.",
    "details": {
      "title": ["Judul wajib diisi."]
    },
    "request_id": "req_example_003"
  }
}
```

Kode HTTP yang digunakan:

| HTTP | Penggunaan |
|---:|---|
| 200 | Request berhasil |
| 201 | Resource berhasil dibuat |
| 202 | Request diterima untuk diproses asynchronous |
| 204 | Berhasil tanpa response body |
| 400 | Request tidak dapat diproses secara umum |
| 401 | Belum login/token tidak valid |
| 403 | Login valid tetapi tidak memiliki hak akses |
| 404 | Resource tidak ditemukan atau tidak boleh diungkap keberadaannya |
| 409 | Konflik status, idempotency, atau versi data |
| 422 | Validasi input gagal |
| 429 | Terkena rate limit |
| 500 | Kesalahan server yang tidak terduga |
| 503 | Layanan dependency sementara tidak tersedia |

# 4. Daftar endpoint

Legenda akses:
- **Public:** dapat dipanggil tanpa login.
- **User:** pengguna yang login.
- **Volunteer:** akun dengan role volunteer dan izin yang sesuai.
- **Admin:** administrator platform.
- **System/Internal:** hanya backend atau service terpercaya; bukan endpoint Android publik.

## 4.1 Authentication dan profil

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| POST | `/auth/register` | Public | Registrasi akun |
| POST | `/auth/login` | Public | Login dan menerbitkan token |
| POST | `/auth/logout` | User | Mencabut token aktif |
| GET | `/me` | User | Profil akun sendiri |
| PATCH | `/me` | User | Memperbarui profil sendiri |
| POST | `/auth/forgot-password` | Public | Meminta reset password; bila diaktifkan |
| POST | `/auth/reset-password` | Public | Menyelesaikan reset password; bila diaktifkan |

## 4.2 Kategori

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/categories` | Public | Daftar kategori aktif dan dukungan AI |

## 4.3 Media dan laporan

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| POST | `/media` | User | Upload foto ke object storage melalui backend |
| GET | `/media/{media}` | Sesuai resource policy | Mendapatkan URL akses media yang sah |
| GET | `/reports` | Public | Daftar laporan yang dipublikasikan |
| GET | `/reports/nearby` | Public | Laporan di sekitar titik koordinat |
| POST | `/reports` | User | Membuat laporan dan mengaitkan foto yang sudah diupload |
| GET | `/reports/{report}` | Public/Owner/Admin sesuai visibility | Detail laporan |
| GET | `/reports/{report}/status-history` | Public/Owner/Admin sesuai visibility | Timeline yang aman untuk ditampilkan |
| GET | `/me/reports` | User | Riwayat laporan milik sendiri |
| POST | `/me/reports/{report}/resubmissions` | Owner | Mengirim perbaikan setelah `needs_revision` |
| GET | `/reports/{report}/ai-analysis` | Owner/Admin; ringkasan terbatas untuk User | Status analisis foto |

**Urutan route:** definisikan `/reports/nearby` sebelum `/reports/{report}` agar path `nearby` tidak dianggap sebagai ID laporan.

## 4.4 Konfirmasi komunitas

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| PUT | `/reports/{report}/my-confirmation` | User | Membuat atau memperbarui konfirmasi milik sendiri |
| DELETE | `/reports/{report}/my-confirmation` | User | Menghapus konfirmasi sendiri |

Penggunaan `PUT` adalah rekomendasi agar operasi “konfirmasi saya” bersifat idempotent dan cocok dengan unique constraint `(report_id, user_id)` pada database.

## 4.5 Tindak lanjut dan bukti

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| POST | `/reports/{report}/action-claims` | User | Menyatakan bersedia melakukan tindak lanjut |
| GET | `/me/action-claims` | User | Melihat pengajuan tindak lanjut sendiri |
| POST | `/action-claims/{claim}/withdraw` | Pemilik claim | Menarik pengajuan yang masih boleh ditarik |
| POST | `/reports/{report}/evidences` | Contributor yang berhak | Mengirim bukti tindakan |
| GET | `/reports/{report}/evidences` | Owner/Admin; bukti publik yang disetujui dapat ditampilkan terbatas | Melihat bukti sesuai visibility policy |

## 4.6 Volunteer, admin, dan moderasi

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/admin/reports/review-queue` | Volunteer/Admin | Antrean laporan yang perlu diperiksa |
| POST | `/admin/reports/{report}/moderation` | Volunteer/Admin sesuai policy | Menyimpan hasil review/moderasi |
| GET | `/admin/action-claims` | Volunteer/Admin | Antrean pengajuan tindakan |
| POST | `/admin/action-claims/{claim}/decision` | Admin; volunteer jika diberi izin | Menerima/menolak claim |
| GET | `/admin/evidences` | Volunteer/Admin | Antrean bukti penyelesaian |
| POST | `/admin/evidences/{evidence}/review` | Admin; volunteer jika diberi izin | Menyetujui/menolak/meminta bukti tambahan |
| POST | `/admin/reports/{report}/reopen` | Admin | Membuka kembali laporan yang selesai setelah review |
| POST | `/admin/reports/{report}/publication` | Admin | Hide, publish kembali, atau archive sesuai transisi |
| GET | `/admin/users` | Admin | Daftar pengguna |
| PATCH | `/admin/users/{user}/roles` | Admin | Mengatur role |
| GET | `/admin/statistics` | Admin | Statistik operasional |
| GET | `/admin/audit-logs` | Admin | Audit aktivitas penting |

> **Keputusan akses MVP yang direkomendasikan:** volunteer dapat memeriksa dan memberi rekomendasi. Admin memegang keputusan final untuk approve/reject laporan, menyetujui bukti penyelesaian, perubahan status final, dan pengelolaan role. Bila kelak volunteer diberi hak final tertentu, gunakan permission granular dan audit trail, bukan sekadar memeriksa nama role.

## 4.7 Notifikasi dan perangkat

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/me/notifications` | User | Daftar notifikasi sendiri |
| PATCH | `/me/notifications/{notification}/read` | Owner | Menandai notifikasi dibaca |
| POST | `/me/devices` | User | Mendaftarkan FCM token |
| DELETE | `/me/devices/{device}` | Owner | Melepas perangkat/token |

# 5. Detail kontrak request dan response

## 5.1 Register

`POST /api/v1/auth/register`

Request:

```json
{
  "name": "Budi Santoso",
  "email": "budi@example.com",
  "password": "Use-A-Strong-Password-Here",
  "password_confirmation": "Use-A-Strong-Password-Here"
}
```

Validasi minimum:

- `name`: required, string, max 120.
- `email`: required, email, max 255, case-insensitive unique.
- `password`: required, confirmed, minimum panjang dan aturan kompleksitas ditentukan konfigurasi security.

Response `201 Created` (contoh):

```json
{
  "data": {
    "user": {
      "id": "6dcf5e80-90b5-4e9f-9a7d-d09e7ea6ca2a",
      "name": "Budi Santoso",
      "email": "budi@example.com",
      "roles": ["user"]
    },
    "token": "<plain-text-token-returned-once>",
    "token_type": "Bearer"
  }
}
```

Password tidak pernah dikembalikan. Token hanya ditampilkan saat dibuat dan disimpan secara aman di Android.

## 5.2 Login

`POST /api/v1/auth/login`

Request:

```json
{
  "email": "budi@example.com",
  "password": "Use-A-Strong-Password-Here",
  "device_name": "Android phone"
}
```

Response `200 OK` mengikuti struktur register. Jika kredensial salah, gunakan pesan umum agar API tidak membocorkan apakah email terdaftar.

## 5.3 Upload media

`POST /api/v1/media` – multipart form-data.

Field:

| Field | Type | Aturan |
|---|---|---|
| `file` | File | Wajib, gambar yang didukung, ukuran maksimum awal 4 MB (rekomendasi) |

Validasi server memeriksa isi/MIME file, ukuran, dan dimensi; jangan hanya mempercayai ekstensi dari nama file. Gunakan nama object yang dibuat server. File disimpan ke object storage, lalu metadata dibuat pada tabel `media_files`.

Response `201 Created`:

```json
{
  "data": {
    "media_file_id": "ab5af890-1a3e-4e4b-8d2d-fc5ee826d41f",
    "mime_type": "image/jpeg",
    "file_size": 2841200,
    "preview_url": "https://api.example-domain.id/api/v1/media/ab5af890-1a3e-4e4b-8d2d-fc5ee826d41f"
  }
}
```

`storage_key` tidak diberikan kepada client. Response URL di atas adalah contoh; implementasi dapat mengembalikan URL sementara atau endpoint proxy yang memeriksa izin.

**Rekomendasi MVP:** upload melalui `POST /media` terlebih dahulu. Signed direct upload ke object storage dapat ditambahkan setelah kebutuhan skala dan provider storage diputuskan.

## 5.4 Create report

`POST /api/v1/reports`

Header wajib:

```http
Idempotency-Key: 4d0b5d8e-5d27-4d5e-8e2f-123456789abc
```

Request:

```json
{
  "category_id": "<category-uuid>",
  "title": "Jalan berlubang di dekat taman",
  "description": "Terdapat lubang pada permukaan jalan yang dapat membahayakan pengguna jalan.",
  "location": {
    "latitude": -0.5022000,
    "longitude": 117.1537000,
    "address": "Samarinda, Kalimantan Timur"
  },
  "images": [
    {
      "media_file_id": "<media-uuid-1>",
      "display_order": 0,
      "is_primary": true
    },
    {
      "media_file_id": "<media-uuid-2>",
      "display_order": 1,
      "is_primary": false
    }
  ]
}
```

Aturan validasi:

- `category_id`: UUID dan kategori aktif.
- `title`: wajib, maksimal 140 karakter.
- `description`: wajib, maksimal 3000 karakter.
- `location.latitude`: -90 sampai 90.
- `location.longitude`: -180 sampai 180.
- `images`: wajib, 1–5 item (batas 5 adalah rekomendasi awal).
- Setiap `media_file_id` harus valid, diunggah oleh user yang login, belum dihapus, dan belum terhubung ke report lain.
- `display_order` harus unik per laporan.
- Tepat satu foto menjadi primary.

Response `202 Accepted`:

```json
{
  "data": {
    "id": "<report-uuid>",
    "title": "Jalan berlubang di dekat taman",
    "moderation_status": "pending_review",
    "publication_status": "unpublished",
    "resolution_status": "not_started",
    "ai_processing_status": "queued",
    "created_at": "2026-11-13T12:30:00Z"
  },
  "meta": {
    "request_id": "req_example_004"
  }
}
```

**Catatan desain:** backend membuat `reports` dan `report_images` dalam satu transaksi agar deferred constraint minimal satu foto terpenuhi saat commit. Setelah transaksi berhasil, backend mengantrekan job analisis. Rekomendasi MVP adalah menjalankan analisis pertama pada foto primary; foto lainnya tetap tersedia untuk moderator. Keputusan menganalisis semua foto dapat diambil setelah biaya dan kebutuhan model diuji.

## 5.5 Daftar laporan publik

`GET /api/v1/reports`

Query parameter:

| Parameter | Contoh | Keterangan |
|---|---|---|
| `category_id` | UUID | Filter kategori |
| `resolution_status` | `awaiting_action` | Filter status tindak lanjut |
| `q` | `jalan berlubang` | Pencarian teks sederhana |
| `lat` | `-0.5022` | Latitude pusat radius; pasangan dengan lng |
| `lng` | `117.1537` | Longitude pusat radius |
| `radius_m` | `3000` | Radius meter; perlu query spasial atau perhitungan jarak |
| `sort` | `latest` | `latest` atau `oldest` |
| `page` | `1` | Halaman |
| `per_page` | `20` | Default 20, maksimum 50 |

Endpoint publik hanya menampilkan report dengan `publication_status = published`, tidak terhapus, dan memenuhi kebijakan visibilitas. Detail pribadi pelapor tidak disertakan.

## 5.6 Detail laporan

`GET /api/v1/reports/{report}`

Contoh response ringkas:

```json
{
  "data": {
    "id": "<report-uuid>",
    "category": {
      "id": "<category-uuid>",
      "name": "Jalan berlubang"
    },
    "title": "Jalan berlubang di dekat taman",
    "description": "Terdapat lubang pada permukaan jalan.",
    "location": {
      "latitude": -0.5022,
      "longitude": 117.1537,
      "address": "Samarinda, Kalimantan Timur"
    },
    "images": [
      {
        "id": "<report-image-uuid>",
        "url": "<authorized-image-url>",
        "is_primary": true
      }
    ],
    "resolution_status": "awaiting_action",
    "confirmation_summary": {
      "also_seen": 4,
      "still_damaged": 2,
      "appears_repaired": 0
    },
    "created_at": "2026-11-13T12:30:00Z",
    "updated_at": "2026-11-13T12:30:00Z"
  }
}
```

`moderation_status` dan hasil review internal hanya ditambahkan jika caller adalah owner atau moderator/admin yang berwenang. Jangan mengirim email, nomor telepon, `storage_key`, catatan internal moderator, atau raw JSON model AI pada response publik.

## 5.7 Status history

`GET /api/v1/reports/{report}/status-history`

Untuk publik, response hanya menampilkan event yang aman dan relevan, terutama publikasi dan resolution. Riwayat moderasi internal dapat ditampilkan ke pelapor dan moderator sesuai policy, tetapi tidak otomatis dibuka kepada semua orang.

## 5.8 Konfirmasi komunitas

`PUT /api/v1/reports/{report}/my-confirmation`

Request:

```json
{
  "confirmation_type": "still_damaged",
  "note": "Kerusakan masih terlihat saat saya melewati lokasi ini."
}
```

Nilai `confirmation_type`:
- `also_seen`
- `still_damaged`
- `appears_repaired`

Endpoint melakukan upsert berdasarkan unique key `(report_id, user_id)`. Pengguna hanya dapat mengubah/menghapus konfirmasi miliknya sendiri. Konfirmasi bukan perintah untuk mengubah status report.

## 5.9 Action claim

`POST /api/v1/reports/{report}/action-claims`

Request:

```json
{
  "action_description": "Saya bersedia membantu membersihkan area drainase bersama warga sekitar."
}
```

Response `201 Created`:

```json
{
  "data": {
    "id": "<claim-uuid>",
    "report_id": "<report-uuid>",
    "claim_status": "requested",
    "requested_at": "2026-11-13T13:00:00Z"
  }
}
```

Backend memeriksa agar tidak ada claim `requested` atau `accepted` lain untuk laporan yang sama, sesuai partial unique index. Pengajuan tidak otomatis mengubah laporan menjadi `in_progress`; perubahan itu dilakukan setelah claim diterima oleh pihak berwenang.

## 5.10 Keputusan action claim

`POST /api/v1/admin/action-claims/{claim}/decision`

Request:

```json
{
  "decision": "accepted",
  "review_note": "Pengajuan tindak lanjut diterima."
}
```

Keputusan yang diperbolehkan: `accepted` atau `rejected`. Jika accepted, backend memperbarui claim dan report ke `resolution_status = in_progress` dalam satu transaksi. Jika rejected, laporan tetap `awaiting_action`. Aksi ini dicatat pada audit log.

## 5.11 Bukti penyelesaian

`POST /api/v1/reports/{report}/evidences`

Request:

```json
{
  "action_claim_id": "<accepted-claim-uuid>",
  "action_description": "Saluran dibersihkan dan sampah yang menyumbat telah diangkat.",
  "images": [
    {
      "media_file_id": "<after-image-media-uuid>",
      "image_type": "after",
      "display_order": 0
    }
  ]
}
```

Validasi:
- Report harus berada pada `in_progress`.
- Claim harus milik report itu dan berstatus `accepted`.
- Minimal satu foto `after` wajib ada.
- File harus diunggah oleh kontributor atau memiliki relasi yang memang diizinkan.
- Pengirim evidence tidak boleh menyetujui evidence miliknya sendiri.

Pembuatan `resolution_evidences`, `evidence_images`, dan perubahan report menjadi `awaiting_confirmation` dilakukan dalam satu transaksi.

## 5.12 Review bukti

`POST /api/v1/admin/evidences/{evidence}/review`

Request:

```json
{
  "decision": "approved",
  "review_note": "Foto setelah tindakan menunjukkan kondisi yang dilaporkan telah ditangani."
}
```

`decision`:
- `approved`
- `rejected`
- `needs_more_info`

Dampak:

| Decision | Evidence | Report resolution |
|---|---|---|
| approved | approved | resolved |
| rejected | rejected | in_progress |
| needs_more_info | needs_more_info | awaiting_confirmation |

`approved` hanya boleh dilakukan reviewer selain submitter. Perubahan evidence, perubahan claim menjadi `completed`, dan perubahan report menjadi `resolved` harus satu transaksi. Database schema sudah memiliki constraint terkait bukti, tetapi aplikasi tetap perlu menguji transisi dan seluruh edge case pada PostgreSQL staging.

## 5.13 Moderasi laporan

`POST /api/v1/admin/reports/{report}/moderation`

Request contoh:

```json
{
  "decision": "approve",
  "notes": "Foto, kategori, dan lokasi memenuhi ketentuan."
}
```

Nilai decision yang sesuai dengan kolom database:
- `recommend_approve`
- `recommend_reject`
- `request_revision`
- `approve`
- `reject`
- `flag_duplicate`
- `hide`

Matriks tindakan yang direkomendasikan:

| Role | Decision | Perubahan status |
|---|---|---|
| Volunteer | recommend_approve | Tidak mengubah status final; menyimpan rekomendasi |
| Volunteer | recommend_reject | Tidak mengubah status final; menyimpan rekomendasi |
| Admin | approve | moderation=approved, publication=published, resolution=awaiting_action |
| Admin | reject | moderation=rejected, publication tetap unpublished |
| Admin | request_revision | moderation=needs_revision, publication tetap unpublished |
| Admin | hide | publication=hidden; moderasi tetap approved |
| Admin | flag_duplicate | Mencatat duplikasi dan relasi ke laporan utama; tindakan visibility ditetapkan eksplisit |

Untuk volunteer, `request_revision` dapat diubah menjadi rekomendasi jika belum ada permission khusus. Admin melakukan perubahan status final. Jika laporan dikembalikan untuk revisi, pemilik mengirim perubahan melalui endpoint resubmission; backend mengubah moderation status `needs_revision` ke `pending_review` dan membuat review record baru.

## 5.14 Reopen report

`POST /api/v1/admin/reports/{report}/reopen`

Request:

```json
{
  "reason": "Ada konfirmasi baru bahwa kerusakan yang sama masih terjadi."
}
```

Syarat:
- Report saat ini `resolved`.
- Ada review manusia atas sinyal konfirmasi baru.
- Admin memiliki kewenangan.

Backend mencatat transisi `resolved -> reopened`, lalu mengembalikan laporan ke `awaiting_action` dalam transaksi/alur yang sama jika laporan siap menerima kontributor baru. Dua perubahan tersebut menghasilkan dua event riwayat status. Jika belum siap menerima tindak lanjut, biarkan status `reopened` dan jangan terima action claim sampai status dikembalikan ke `awaiting_action`.

# 6. Validasi Form Request

Contoh `StoreReportRequest` yang selaras dengan kolom SQL:

```php
<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'required', 'uuid',
                Rule::exists('laporfasilitas.categories', 'id')
                    ->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string', 'max:3000'],
            'location.latitude' => ['required', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required', 'numeric', 'between:-180,180'],
            'location.address' => ['nullable', 'string', 'max:1000'],
            'images' => ['required', 'array', 'min:1', 'max:5'],
            'images.*.media_file_id' => ['required', 'uuid', 'distinct'],
            'images.*.display_order' => ['required', 'integer', 'min:0', 'max:4'],
            'images.*.is_primary' => ['required', 'boolean'],
        ];
    }
}
```

Validasi `exists` belum cukup: service juga harus memastikan media tersebut diunggah oleh user yang sedang login dan belum terhubung ke laporan lain. Tepat satu item images harus `is_primary=true`; validasi lintas elemen dapat dilakukan di `after()` Form Request atau application service.

# 7. Upload validation

Contoh aturan upload dengan Laravel:

```php
use Illuminate\Validation\Rules\File;

return [
    'file' => [
        'required',
        File::image()
            ->types(['jpg', 'jpeg', 'png', 'webp'])
            ->max('4mb'),
    ],
];
```

Batas 4 MB dan format yang diizinkan adalah rekomendasi MVP, bukan batas yang sudah disepakati. Uji ukuran, resolusi, orientasi, kompresi, dan kebutuhan foto AI sebelum menetapkan angka produksi. Jangan menggunakan nama file dari client sebagai nama object storage; buat nama unik di server.

# 8. Routing Laravel – kerangka awal

Contoh berikut adalah struktur routes, belum memuat seluruh controller/policy yang harus dibuat.

```php
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ConfirmationController;
use App\Http\Controllers\Api\V1\ActionClaimController;
use App\Http\Controllers\Api\V1\EvidenceController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\Admin\EvidenceReviewController;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth');

    Route::get('/categories', [CategoryController::class, 'index']);

    // Put fixed paths before /reports/{report}.
    Route::get('/reports/nearby', [ReportController::class, 'nearby']);
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{report}', [ReportController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/me', [AuthController::class, 'updateProfile']);

        Route::post('/media', [MediaController::class, 'store'])
            ->middleware('throttle:uploads');
        Route::get('/media/{media}', [MediaController::class, 'show']);

        Route::post('/reports', [ReportController::class, 'store'])
            ->middleware('throttle:report-create');
        Route::get('/me/reports', [ReportController::class, 'myReports']);
        Route::post('/me/reports/{report}/resubmissions', [ReportController::class, 'resubmit']);
        Route::get('/reports/{report}/ai-analysis', [ReportController::class, 'aiAnalysis']);
        Route::get('/reports/{report}/status-history', [ReportController::class, 'statusHistory']);

        Route::put('/reports/{report}/my-confirmation', [ConfirmationController::class, 'upsert']);
        Route::delete('/reports/{report}/my-confirmation', [ConfirmationController::class, 'destroy']);

        Route::post('/reports/{report}/action-claims', [ActionClaimController::class, 'store']);
        Route::get('/me/action-claims', [ActionClaimController::class, 'mine']);
        Route::post('/action-claims/{claim}/withdraw', [ActionClaimController::class, 'withdraw']);
        Route::post('/reports/{report}/evidences', [EvidenceController::class, 'store']);
    });

    Route::prefix('admin')->middleware(['auth:sanctum'])->group(function () {
        // Controllers MUST call Policy/Gate authorization for every action.
        Route::get('/reports/review-queue', [ModerationController::class, 'queue']);
        Route::post('/reports/{report}/moderation', [ModerationController::class, 'store']);
        Route::post('/action-claims/{claim}/decision', [ActionClaimController::class, 'decide']);
        Route::post('/evidences/{evidence}/review', [EvidenceReviewController::class, 'store']);
        Route::post('/reports/{report}/reopen', [ModerationController::class, 'reopen']);
    });
});
```

Jangan menganggap prefix `admin` otomatis aman. Semua route di grup tersebut tetap harus menjalankan policy yang memeriksa role, permission, dan resource context.

# 9. Contoh Service untuk membuat laporan

Contoh berikut menunjukkan struktur transaksi dan dispatch job. Nama model/method perlu disesuaikan dengan implementasi Eloquent yang dibuat dari schema PostgreSQL.

```php
<?php

namespace App\Services\Reports;

use App\Jobs\AnalyzeReportImage;
use App\Models\Report;
use App\Models\ReportImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReportService
{
    public function handle(array $data, string $userId): Report
    {
        $images = collect($data['images']);

        if ($images->count() < 1 || $images->where('is_primary', true)->count() !== 1) {
            throw ValidationException::withMessages([
                'images' => 'Laporan harus memiliki minimal satu foto dan tepat satu foto utama.',
            ]);
        }

        $report = DB::transaction(function () use ($data, $userId, $images) {
            // Pass actor context to the PostgreSQL status-history trigger.
            DB::select(
                "select set_config('laporfasilitas.actor_id', ?, true)",
                [$userId]
            );
            DB::select(
                "select set_config('laporfasilitas.change_reason', ?, true)",
                ['Report submitted by owner']
            );

            // In production, verify every media file is owned by this user
            // and is not already attached to another report.
            $mediaIds = $images->pluck('media_file_id')->all();

            $ownedMediaCount = DB::table('laporfasilitas.media_files')
                ->whereIn('id', $mediaIds)
                ->where('uploaded_by', $userId)
                ->count();

            if ($ownedMediaCount !== count(array_unique($mediaIds))) {
                throw ValidationException::withMessages([
                    'images' => 'Satu atau lebih foto tidak valid atau bukan milik akun ini.',
                ]);
            }

            $report = Report::create([
                'user_id' => $userId,
                'category_id' => $data['category_id'],
                'title' => $data['title'],
                'description' => $data['description'],
                'latitude' => $data['location']['latitude'],
                'longitude' => $data['location']['longitude'],
                'address' => $data['location']['address'] ?? null,
                'moderation_status' => 'pending_review',
                'publication_status' => 'unpublished',
                'resolution_status' => 'not_started',
            ]);

            foreach ($images as $image) {
                ReportImage::create([
                    'report_id' => $report->id,
                    'media_file_id' => $image['media_file_id'],
                    'display_order' => $image['display_order'],
                    'is_primary' => $image['is_primary'],
                ]);
            }

            return $report->load('images');
        });

        // Queue only after the DB transaction has committed.
        $primaryImage = $report->images->firstWhere('is_primary', true);
        AnalyzeReportImage::dispatch($primaryImage->id)->afterCommit();

        return $report;
    }
}
```

Penting:
- Tambahkan idempotency handling sebelum menjalankan service.
- Model Eloquent harus memakai koneksi/search_path PostgreSQL schema `laporfasilitas` yang tepat.
- Trigger PostgreSQL membutuhkan context actor/reason saat perubahan status. Buat helper transaction/service khusus yang menjalankan `set_config` menggunakan parameter binding sebelum update status.
- Jangan menerima status akhir dari body request user.
- Gunakan `afterCommit()` agar worker tidak membaca row sebelum transaksi selesai.

# 10. AI integration contract

AI Service bukan endpoint publik Android. Backend memasukkan job ke queue dengan `report_image_id`.

Alur:

1. Backend membuat `ai_analyses` dengan `processing_status = queued`.
2. Queue worker mengambil row analisis dan foto terkait.
3. Worker mengirim image bytes atau signed read URL ke AI Service yang diamankan.
4. AI Service mengembalikan predicted class, confidence, image quality, model version, dan hasil terstruktur.
5. Backend memvalidasi schema response AI.
6. Backend menyimpan hasil pada `ai_analyses`.
7. Backend menentukan antrean review normal/manual berdasarkan kebijakan yang sudah diuji.
8. Backend mengirim notifikasi status analisis kepada pemilik.

Contoh response internal AI Service:

```json
{
  "request_id": "ai-job-example-001",
  "predicted_class": "pothole",
  "confidence_score": 0.91,
  "image_quality": "good",
  "model_version": "lf-cv-0.1.0",
  "result_details": {
    "top_predictions": [
      { "class": "pothole", "score": 0.91 },
      { "class": "road_crack", "score": 0.06 }
    ]
  }
}
```

Nilai 0.91 hanya contoh kontrak, bukan hasil uji model. Jangan mengartikan confidence sebagai peluang bahwa laporan benar. AI tidak dapat membuktikan lokasi, waktu pengambilan foto, kepemilikan fasilitas, atau bahwa fasilitas sudah diperbaiki.

Rekomendasi operasional:
- Gunakan job queue untuk analisis, jangan tahan request create report selama inferensi.
- Gunakan retry/backoff untuk gangguan sementara.
- Simpan model version untuk audit dan evaluasi.
- Jangan mengaktifkan `ai_supported` kategori sebelum validasi dataset dan metrik model.
- Pastikan hasil AI tidak otomatis memublikasikan atau menolak laporan.

# 11. Idempotency dan konflik data

Schema starter saat ini belum memiliki tabel idempotency. Untuk benar-benar mendukung `Idempotency-Key`, tambahkan migration/table khusus.

Contoh SQL konseptual untuk schema PostgreSQL `laporfasilitas`:

```sql
CREATE TABLE laporfasilitas.idempotency_keys (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id uuid NOT NULL REFERENCES laporfasilitas.users(id) ON DELETE CASCADE,
    idempotency_key varchar(128) NOT NULL,
    request_hash char(64) NOT NULL,
    response_status smallint,
    response_body jsonb,
    created_at timestamptz NOT NULL DEFAULT now(),
    expires_at timestamptz NOT NULL,
    UNIQUE (user_id, idempotency_key),
    CHECK (expires_at > created_at)
);
CREATE INDEX idempotency_keys_expires_idx
    ON laporfasilitas.idempotency_keys (expires_at);
```

Aturan:
- Satu key berlaku untuk satu user dan satu request body yang identik.
- Jika key yang sama dipakai dengan request hash berbeda, balas `409 IDEMPOTENCY_KEY_REUSED`.
- Jika request sebelumnya sukses, kembalikan response sukses yang sama, jangan membuat report baru.
- Retensi key ditentukan operasional, misalnya 24 jam (rekomendasi, belum keputusan final).
- Cleanup expired keys dilakukan secara terjadwal.

Gunakan `version` pada tabel reports untuk optimistic locking ketika dua admin melakukan perubahan hampir bersamaan. Client/admin perlu mengirim `If-Match` atau `expected_version`; jika tidak cocok, kembalikan `409 VERSION_CONFLICT`.

# 12. Keamanan dan otorisasi

## 12.1 Auth Android

- Gunakan Sanctum Bearer token.
- Token disimpan di secure storage Android, bukan SharedPreferences biasa tanpa enkripsi.
- Logout mencabut token saat ini.
- Terapkan expiry/revocation sesuai kebijakan.
- Berikan ability minimal jika diperlukan, tetapi tetap jalankan Policy.

## 12.2 Admin web

Jika dashboard dibuat sebagai Laravel web app dalam deployment Laravel yang sama, gunakan session auth web. Jika admin dashboard adalah SPA terpisah, Sanctum SPA cookie authentication dapat digunakan bila domain, CORS, dan CSRF disiapkan dengan benar. Jangan memakai token personal access untuk first-party SPA jika pola cookie/session Sanctum yang sesuai tersedia.

## 12.3 Ownership dan policy

Contoh authorization yang wajib:
- User hanya dapat melihat detail privat laporan miliknya.
- User hanya dapat mengubah konfirmasi miliknya.
- User hanya dapat withdraw claim miliknya sendiri.
- Contributor hanya dapat mengirim evidence pada laporan/claim yang memang boleh dia tindak lanjuti.
- Reviewer tidak boleh menyetujui evidence yang dia kirim sendiri.
- Volunteer hanya mendapatkan fungsi yang diizinkan.
- Admin tidak boleh melewati business rules atau database constraints.

## 12.4 Rate limit awal (rekomendasi untuk diuji)

| Endpoint group | Batas awal yang diusulkan |
|---|---:|
| Login/register | 5–10 request/menit per IP/email bucket |
| Create report | 5 laporan/jam per user |
| Upload media | 20 upload/jam per user |
| Confirmation | 30 perubahan/jam per user |
| Read list/detail | 60 request/menit per user/IP |

Angka ini bukan standar wajib dan harus disesuaikan melalui load test serta analisis penyalahgunaan. Endpoint upload juga harus membatasi ukuran file, dimensi, jumlah foto per laporan, dan total quota.

# 13. Struktur folder Laravel yang direkomendasikan

```text
app/
├── Http/
│   ├── Controllers/Api/V1/
│   │   ├── AuthController.php
│   │   ├── CategoryController.php
│   │   ├── MediaController.php
│   │   ├── ReportController.php
│   │   ├── ConfirmationController.php
│   │   ├── ActionClaimController.php
│   │   ├── EvidenceController.php
│   │   └── Admin/
│   │       ├── ModerationController.php
│   │       └── EvidenceReviewController.php
│   ├── Requests/
│   │   └── Reports/StoreReportRequest.php
│   └── Resources/
│       ├── ReportResource.php
│       ├── CategoryResource.php
│       └── StatusHistoryResource.php
├── Jobs/
│   ├── AnalyzeReportImage.php
│   └── SendReportNotification.php
├── Models/
├── Policies/
│   ├── ReportPolicy.php
│   ├── ActionClaimPolicy.php
│   └── ResolutionEvidencePolicy.php
├── Services/
│   ├── Reports/CreateReportService.php
│   ├── Reports/ChangeReportStatusService.php
│   ├── Media/StoreMediaService.php
│   └── AI/ComputerVisionClient.php
└── Enums/
    ├── ModerationStatus.php
    ├── PublicationStatus.php
    └── ResolutionStatus.php
```

Controller menangani HTTP, Form Request menangani validasi, Policy menangani otorisasi, Service menangani business transaction, Job menangani pekerjaan asynchronous, dan Resource mengatur output JSON. Hindari meletakkan seluruh business logic di controller.

# 14. Pengujian API

## 14.1 Test cases wajib

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| API-01 | Register dengan email valid | 201 dan user dibuat |
| API-02 | Register email yang sudah ada | 422 |
| API-03 | Login password salah | 401 dengan pesan umum |
| API-04 | Request protected tanpa token | 401 |
| API-05 | User membuat report dengan satu foto miliknya | 202, report dan report_image tersimpan |
| API-06 | User memakai media milik user lain | 403/422 sesuai policy |
| API-07 | Report tanpa foto | 422; transaksi tidak membuat report yatim |
| API-08 | Create report dengan Idempotency-Key sama | Response sama, tidak ada duplikasi |
| API-09 | Public list meminta report unpublished | Tidak tampil |
| API-10 | User membuka report privat milik user lain | 404/403 sesuai kebijakan anti-enumeration |
| API-11 | User mencoba endpoint admin | 403 |
| API-12 | AI timeout | Report tetap ada, AI job retry/manual review |
| API-13 | AI confidence rendah | Masuk review manual |
| API-14 | Volunteer memberi rekomendasi approve | moderation review tersimpan, belum publish |
| API-15 | Admin approve report | Moderation approved, publication published, resolution awaiting_action |
| API-16 | Duplicate confirmation user/report | Upsert, bukan row ganda |
| API-17 | User mengajukan action claim kedua saat claim aktif ada | 409 |
| API-18 | Claim diterima | Claim accepted dan report in_progress |
| API-19 | Evidence tanpa foto after | 422 dan tidak ada perubahan status |
| API-20 | Submitter menyetujui evidence sendiri | 403/422 dan transaksi rollback |
| API-21 | Evidence valid disetujui admin | Evidence approved dan report resolved |
| API-22 | Reopen tanpa alasan | 422 |
| API-23 | Reopen oleh user biasa | 403 |
| API-24 | Update report dengan version lama | 409 VERSION_CONFLICT |
| API-25 | Upload file bukan gambar | 422 |
| API-26 | Request melebihi rate limit | 429 |

## 14.2 Pengujian otomatis

Gunakan Feature Tests Laravel untuk HTTP flow, unit test untuk service/business rules, dan integration test khusus PostgreSQL untuk trigger/constraint. SQLite in-memory tidak selalu mereplikasi behavior PostgreSQL, partial indexes, JSONB, deferred constraint triggers, dan PostGIS. Oleh karena itu, schema status final perlu diuji pada PostgreSQL sungguhan di environment testing.

# 15. Keputusan yang sudah ada dan masih terbuka

## 15.1 Sudah disepakati dalam arah produk

- LaporFasilitas adalah aplikasi independen untuk masyarakat umum.
- Pilot diarahkan ke Samarinda.
- Bukan aplikasi resmi pemerintah dan tidak mengasumsikan integrasi dinas.
- Masyarakat membuat laporan berisi foto, kategori, deskripsi, dan lokasi.
- AI Computer Vision membantu pemeriksaan awal foto.
- AI tidak menjadi pengambil keputusan final.
- Ada admin dan volunteer dengan hak akses berbeda.
- Ada peta laporan publik, konfirmasi komunitas, riwayat status, dan bukti penyelesaian.
- Laporan tidak otomatis dianggap selesai hanya karena sudah lama.
- Room dipakai untuk draft/cache/offline support; PostgreSQL menjadi sumber data bersama pada rancangan production.

## 15.2 Rekomendasi teknis pada dokumen ini

- API prefix `/api/v1`.
- Laravel 13.x + Sanctum bila PHP >= 8.3.
- Android memakai Bearer token; dashboard memakai session atau Sanctum SPA cookie.
- Upload media melalui backend untuk MVP.
- Maksimal 5 gambar per laporan dan 4 MB per gambar sebagai nilai awal yang harus diuji.
- Foto primary saja dianalisis terlebih dahulu pada MVP.
- Volunteer memberi rekomendasi; admin memegang keputusan final pada tahap awal.
- Menambah tabel `idempotency_keys`.
- Menggunakan Laravel Queue untuk AI dan notifikasi.
- Menggunakan JSON response envelope dan pagination yang konsisten.

## 15.3 Belum ditentukan

1. Domain/API hosting dan object storage provider.
2. Lingkungan PHP aktual di komputer developer.
3. Provider email/OTP dan aturan verifikasi email.
4. Batas ukuran/jumlah foto final.
5. Strategi signed URL/private media.
6. Model AI, dataset, class map, dan confidence threshold.
7. Hak volunteer final/region scope.
8. Retensi media dan lokasi publik.
9. Pilihan PostGIS sejak MVP atau setelah MVP.
10. Bentuk autentikasi dashboard bila dipisahkan sebagai SPA.

# 16. Urutan implementasi

1. Pastikan PHP, Composer, dan PostgreSQL tersedia.
2. Buat project Laravel dan pasang Sanctum.
3. Putuskan apakah schema PostgreSQL starter akan diubah menjadi Laravel migrations atau dijalankan sebagai SQL baseline. Jangan jalankan dua sistem pembuatan schema yang membuat tabel ganda.
4. Buat model Eloquent dan mapping schema `laporfasilitas`.
5. Buat auth endpoints dan policy dasar.
6. Buat category/media endpoints.
7. Buat create report transaction + idempotency.
8. Buat report read/list/nearby endpoints.
9. Buat moderation, action claim, evidence, dan status services.
10. Tambahkan queue AI dan notification.
11. Buat feature tests di PostgreSQL testing database.
12. Hubungkan Android Retrofit/OkHttp/Repository dengan kontrak API yang disepakati.

# 17. Referensi dokumentasi resmi

Dokumentasi berikut menjadi rujukan implementasi Laravel yang berubah mengikuti versi framework. Gunakan dokumentasi versi yang sama dengan dependency project.

- [Laravel 13 Release Notes](https://laravel.com/framework/docs/13.x/releases) – versi dan kebijakan dukungan.
- [Laravel 13 Deployment / Server Requirements](https://laravel.com/framework/docs/13.x/deployment) – persyaratan PHP dan server.
- [Laravel Sanctum](https://laravel.com/framework/docs/sanctum) – mobile API tokens dan SPA authentication.
- [Laravel Validation](https://laravel.com/framework/docs/validation/latest) – Form Request, validasi input dan file.
- [Laravel API Resources](https://laravel.com/framework/docs/13.x/eloquent-resources) – transformasi JSON dan pagination.
- [Laravel Routing](https://laravel.com/framework/docs/13.x/routing) – route model binding dan middleware.
- [Laravel Rate Limiting](https://laravel.com/framework/docs/rate-limiting) – pembatasan request.
- [Laravel Queues](https://laravel.com/framework/docs/13.x/queues) – job async dan dispatch after commit.

---

**Akhir dokumen – LaporFasilitas Backend API Design v1.0 Draft.**
