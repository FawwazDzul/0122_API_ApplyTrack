# ApplyTrack — REST API Backend (PAM 2026)

> **Backend REST API Laravel 12 + MySQL + JWT untuk Aplikasi Mobile Android ApplyTrack (Manajemen dan Pelacakan Lamaran Magang Mahasiswa)**

---

## Identitas Mahasiswa & Repositori

| Data Mahasiswa | Keterangan |
| :--- | :--- |
| **Nama Lengkap** | Muhammad Fawwaz Naufal Dzulfikar |
| **NIM** | 20240140122 |
| **Program Studi** | Teknologi Informasi, Universitas Muhammadiyah Yogyakarta |
| **Mata Kuliah** | Pengembangan Aplikasi Mobile (PAM) 2026 |
| **Acuan Tunggal** | `SRS_ApplyTrack_PAM2026_v1.1` (11 Tabel MySQL 3NF · 5 Modul CRUDS · JWT Access/Refresh) |
| **API Repository** | [0122_API_ApplyTrack](https://github.com/FawwazDzul/0122_API_ApplyTrack) |
| **Mobile Repository** | [0122_ApplyTrack](https://github.com/FawwazDzul/0122_ApplyTrack) |
| **Target Selesai** | 29 Desember 2026 |

---

## Arsitektur & Konfigurasi

* **Framework:** Laravel 12 (`application/json` & `multipart/form-data` untuk PDF `<= 10 MB`).
* **Database:** MySQL (`applytrack_db` — kompatibel penuh dengan MySQL **XAMPP** maupun **Laragon**).
* **Autentikasi:** `php-open-source-saver/jwt-auth` dengan **Access Token (30 menit)**, **Refresh Token (7 hari, rotasi single-use)**, dan **Logout** dengan pencabutan (*blacklist*) kedua token.
* **Otorisasi:** 2 peran (`STUDENT` & `RECRUITER`) dengan middleware `jwt.access` & `role` serta validasi kepemilikan data (HTTP `403 Forbidden`).
* **Private File Storage:** Berkas PDF CV/Portofolio disimpan pada `storage/app/private` tanpa URL publik dan dilindungi *immutable snapshot* (`is_archived`).

---

## Cara Menjalankan Lokal (XAMPP / Laragon)

1. Jalankan layanan **MySQL** di **XAMPP Control Panel** (atau Laragon), lalu buat database bernama `applytrack_db`.
2. Salin konfigurasi lingkungan:
   ```bash
   cp .env.example .env
   ```
3. Pasang dependensi dan buat kunci aplikasi & JWT:
   ```bash
   composer install
   php artisan key:generate
   php artisan jwt:secret
   ```
4. Jalankan migrasi, *seeder* demo, dan server lokal:
   ```bash
   php artisan migrate --seed
   php artisan serve --host=127.0.0.1 --port=8000
   ```
   *(Android Emulator mengakses endpoint melalui `http://10.0.2.2:8000/api/`. Akun demo hasil seeder: `student@applytrack.test`, `student2@applytrack.test`, `recruiter@applytrack.test`, `recruiter2@applytrack.test` — kata sandi `password123`.)*

---

## Progress Mingguan (Weekly Progress — Pertemuan 9 s.d. 16)

Berikut adalah linimasa pengembangan repositori **API ApplyTrack** (`0122_API_ApplyTrack`) berdasarkan riwayat *git commit* riil:

### Pertemuan 12–13 (15 Des 2026) — Inisialisasi Laravel, MySQL, Auth JWT, 11 Tabel & CRUDS #1
- **Inisialisasi Proyek Laravel 12** ( `021ec32`, `b21b25a` ): *Scaffolding* kerangka proyek Laravel 12, konfigurasi PHPUnit, dan dokumentasi `README.md`.
- **Konfigurasi MySQL, JWT Guard & Skema `users` SRS** ( `1751158` ): Penyiapan `.env.example` MySQL (`applytrack_db`), pemasangan `php-open-source-saver/jwt-auth` (`JWT_TTL=30`, `JWT_REFRESH_TTL=10080`), *guard* `api`, migrasi tabel `users` (`password_hash`, `role ENUM`, `phone`, `bio`), `User` (`JWTSubject`), dan `UserFactory`.
- **Endpoint Auth JWT, Middleware & Pengujian** ( `64dfc43` ): Implementasi `/api/register` (khusus `STUDENT`, tolak manipulasi peran), `/api/login`, `/api/refresh` (rotasi *refresh token*), `/api/logout` (pencabutan *access* & *refresh token*), middleware `jwt.access` & `role`, serta 5 *feature test* `AuthApiTest`.
- **Skema Lengkap 11 Tabel MySQL, Model Eloquent & Seeder Demo** ( `287ed4a`, `0a837fd`, `61e5823` ): Migrasi seluruh 10 tabel sisa SRS v1.1 (`companies`, `skills`, `student_skills`, `vacancies`, `vacancy_skills`, `documents`, `applications`, `interviews`, `application_reviews`, `application_status_histories`), seluruh relasi Eloquent, dan `DatabaseSeeder` demo (2 Recruiter/Perusahaan, 2 Student, 15 katalog skill, 5 lowongan).
- **Profil Student, Profil Perusahaan (403) & CRUDS #1 Skill Student** ( `cd09ef6`, `e5cadb8` ): Implementasi `/api/me`, `/api/companies` (`1 Recruiter = 1 Company` + HTTP `403`), `/api/skills`, dan CRUDS `/api/me/skills` beserta `ProfileCompanySkillApiTest` (total 11 *tests*, 92 *assertions* lulus).

### Pertemuan 14 (15 Des 2026) — CRUDS #2 Lowongan + Non-AI Skill Matching & CRUDS #3 Dokumen PDF Privat
- **Non-AI Skill Matching & CRUDS #2 Lowongan** ( `9e29758`, `b689b32`, `6b0088f` ): Implementasi `SkillMatchingService` (pencocokan deterministik `skill_id` + *fallback* `FR-MATCH-03` untuk lowongan tanpa syarat skill) serta `VacancyController` (CRUDS `/api/vacancies`, validasi *deadline* non-lampau untuk `OPEN`, proteksi HTTP `403`, dan arsip `CLOSED` non-hapus bila sudah ada histori lamaran).
- **CRUDS #3 Dokumen PDF Privat & Immutable Snapshot** ( `c02acf4`, `1fec0ca`, `5cbbb8a` ): Implementasi `DocumentController` (`/api/documents`, `/download`, validasi `application/pdf` + `%PDF-` maksimal 10 MB, *private storage*, *immutable snapshot* `is_archived`, otorisasi unduh lintas peran) serta `VacancyDocumentApiTest` (total 14 *tests*, 163 *assertions* lulus).

### Pertemuan 15–16 (16 Des – 29 Des 2026) — CRUDS #4 Lamaran, Feedback, CRUDS #5 Wawancara & Dasbor *(Planned)*
- [ ] **CRUDS #4** Lamaran & Draft (`/api/applications`, `/submit`, `/withdraw`, `/status`, `/histories`), Feedback (`/review`), **CRUDS #5** Jadwal Wawancara (`/api/interviews`), dan Dasbor (`/api/dashboard`).

---

## Endpoint Aktif Saat Ini

| Metode | Endpoint | Autentikasi | Keterangan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/health` | Publik | Cek status server REST API |
| `POST` | `/api/register` | Publik | Registrasi akun `STUDENT` (menolak manipulasi `role`) |
| `POST` | `/api/login` | Publik | Login `STUDENT`/`RECRUITER` → `access_token` (30m) + `refresh_token` (7h) |
| `POST` | `/api/refresh` | `refresh_token` | Rotasi *refresh token* & terbitkan *access token* baru |
| `POST` | `/api/logout` | `Bearer access_token` | Cabut (*blacklist*) *access token* dan *refresh token* |
| `GET / PUT` | `/api/me` | `Bearer` (`PUT`: `STUDENT`) | Lihat & perbarui profil pribadi Student |
| `GET / PUT` | `/api/companies` | `Bearer` (`RECRUITER`) | Lihat & ubah 1 perusahaan milik Recruiter (lintas perusahaan → `403`) |
| `GET` | `/api/skills` | `Bearer` (Shared) | Cari katalog master `skills` berdasarkan nama/kategori |
| `GET / POST / PUT / DELETE` | `/api/me/skills` | `Bearer` (`STUDENT`) | **CRUDS #1** Skill Student (`BEGINNER`/`INTERMEDIATE`/`ADVANCED`) |
| `GET / POST / PUT / DELETE` | `/api/vacancies` | `Bearer` (Tulis: `RECRUITER`) | **CRUDS #2** Lowongan, pencarian/filter, arsip `CLOSED`, & *Non-AI Skill Matching* |
| `GET / POST / PUT / DELETE` | `/api/documents` | `Bearer` (`STUDENT`) | **CRUDS #3** Dokumen PDF (`<= 10 MB`), *private storage*, & *immutable snapshot* |
| `GET` | `/api/documents/{id}/download` | `Bearer` (Pemilik / Recruiter terkait) | Streaming unduh berkas PDF privat terotorisasi |

---
*ApplyTrack API dikembangkan untuk Proyek Akhir Mata Kuliah Pengembangan Aplikasi Mobile (PAM) 2026 — Teknologi Informasi UMY.*
