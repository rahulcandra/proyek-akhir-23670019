# Golden Candra Hotel — Proyek Akhir REST API

**Rahul Candra Kirana · NIM 23670019** · Objek UTS: Kamar Hotel (`/kamar`) · Resource kedua: Reservasi (`/reservasi`)

Aplikasi reservasi hotel: PHP + MySQL/MariaDB + PDO, JWT, client web, dokumentasi OpenAPI, koleksi Postman.

## Cara menjalankan

### A. Laragon (utama)
1. Salin folder ini ke `C:\laragon\www\proyek-akhir-23670019`.
2. Buka phpMyAdmin / HeidiSQL, jalankan `database/database.sql` (membuat database `db_hotel` beserta akun uji).
3. Salin `.env.example` menjadi `.env`, lalu isi `JWT_SECRET` dengan teks acak minimal 32 karakter. Isi `DB_USER`/`DB_PASS` bila bukan bawaan Laragon.
4. Aktifkan ekstensi `curl` dan `pdo_mysql` (bawaan Laragon sudah aktif). Restart Laragon.
5. Buka:
   - Client: `http://proyek-akhir-23670019.test/`
   - Swagger UI: `http://proyek-akhir-23670019.test/docs/`
   - API: `http://proyek-akhir-23670019.test/` + endpoint (mis. `/kamar`)

### B. Server bawaan PHP (tanpa Apache)
```
cp .env.example .env     # isi JWT_SECRET
php -S localhost:8080 router.php
```
Buka `http://localhost:8080/`.

### C. Docker (bonus)
Salin `.env.example` menjadi `.env` dan isi `JWT_SECRET` (minimal 32 karakter), lalu jalankan:
```
cp .env.example .env
docker compose up -d --build
```
Buka `http://localhost:8080/`. Database terisi otomatis dari `database/database.sql`. Cek dengan `docker compose ps`.

## Akun uji

| Role | Username | Password |
|---|---|---|
| admin | `admin` | `admin12345` |
| resepsionis | `resepsionis` | `resepsionis123` |
| tamu | `tamu` | `tamu12345` |
| tamu | `tamu2` | `tamu12345` |

Akun baru lewat `/auth/register` selalu berrole **tamu**.

## Matriks akses

| Endpoint | admin | resepsionis | tamu |
|---|:-:|:-:|:-:|
| `POST /auth/register`, `POST /auth/login` | ✔ | ✔ | ✔ (tanpa token) |
| `GET /auth/me` | ✔ | ✔ | ✔ |
| `GET /users` | ✔ | 403 | 403 |
| `PATCH /users/{id}/role` | ✔ | 403 | 403 |
| `GET /kamar`, `GET /kamar/{id}` | ✔ | ✔ | ✔ |
| `POST /kamar`, `PUT /kamar/{id}` | ✔ | ✔ | 403 |
| `DELETE /kamar/{id}` | ✔ | 403 | 403 |
| `GET /reservasi` | semua | semua | hanya miliknya |
| `POST /reservasi` | ✔ (boleh untuk tamu lain via `user_id`) | ✔ (idem) | ✔ (untuk diri sendiri) |
| `GET/PUT /reservasi/{id}` | ✔ | ✔ | hanya miliknya, 403 bila bukan |
| `PATCH /reservasi/{id}/status` | semua status | semua status | hanya `dibatalkan` miliknya |
| `DELETE /reservasi/{id}` | ✔ | 403 | 403 |
| `GET /reservasi/{id}/kurs`, `/libur` | ✔ | ✔ | hanya miliknya |
| `GET /libur` | ✔ | ✔ | ✔ |
| `GET /logs` | ✔ | 403 | 403 |

**Kepemilikan data:** tamu hanya melihat/mengubah reservasi miliknya. Role dibaca ulang dari database pada setiap request, jadi perubahan role oleh admin langsung berlaku.

## Fitur dan aturan penting
- **Daftar/login:** validasi lengkap, `password_hash()`, 409 untuk username/email kembar, JWT berisi `sub, username, role, iat, exp` (maks. 1 jam, diatur `JWT_TTL`), rate limit 5 login gagal / 5 menit / IP (429 + `Retry-After`), pesan gagal login seragam.
- **Rahasia di `.env`:** `JWT_SECRET`, `DB_*`, URL API luar. Tidak ada rahasia di kode.
- **Resource:** `GET` daftar mendukung `?page=&limit=&q=&sort=` (sort memakai daftar putih). Reservasi menghitung total harga di server, mencegah tanggal bentrok (transaksi + `FOR UPDATE`), memeriksa kapasitas, dan menolak kamar perawatan.
- **Alur status reservasi:** menunggu → dikonfirmasi → checkin → selesai; dibatalkan hanya dari menunggu/dikonfirmasi.
- **Log:** tabel `log_api` (waktu, jenis, method, path, status, IP, username, durasi ms, pesan). Body, password, dan token tidak pernah disimpan. Panggilan ke API luar tercatat dengan jenis `keluar`.
- **Dokumentasi:** `docs/openapi.yaml` (OpenAPI 3.0.3, 20 operasi), Swagger UI di `/docs/` (file lokal, tanpa CDN). Koleksi Postman `postman/golden-candra-hotel.postman_collection.json`: 37 request, 56 test, variabel `baseUrl`/token, chaining login → token. Ubah `baseUrl`, lalu jalankan Collection Runner (database baru; jalankan sekali per reset database).

## API pihak ketiga
Dipanggil dari server dengan cURL, timeout 5 detik, hasil disaring, dicatat di log, dan disimpan di tabel `cache_api`. Jika layanan gagal: pakai cache lama (`asal_data: cache-cadangan`), bila belum ada cache → 503 dengan pesan rapi. Tidak memakai API key.

| API | Dipakai untuk | Endpoint di app | Cache | Sumber/syarat |
|---|---|---|---|---|
| ExchangeRate-API Open Access (`open.er-api.com/v6/latest/USD`) | Total reservasi dalam mata uang asing | `GET /reservasi/{id}/kurs?mata_uang=USD` | 12 jam | Wajib atribusi: tautan ke [exchangerate-api.com](https://www.exchangerate-api.com) tampil di respons client. Data tidak boleh didistribusikan ulang. |
| Nager.Date | Hari libur nasional selama menginap | `GET /reservasi/{id}/libur`, `GET /libur?tahun=` | 7 hari | [nagerholidays.com](https://nagerholidays.com) |

**Catatan perubahan:** lembar tugas menyebut `date.nager.at/api/v3/...`. Versi v3 itu dinyatakan berakhir pada **31 Januari 2027**, sehingga saya memakai v4 (`nagerholidays.com/api/v4/Holidays/ID/{tahun}`, urutan negara lalu tahun). Bila alamat berubah lagi, cukup ubah `LIBUR_URL` di `.env`.

## Struktur
```
server/    API PHP (index.php, routes/, fungsi.php, jwt.php, pihak_ketiga.php)
client/    client web (token di sessionStorage)
database/  database.sql
docs/      openapi.yaml + Swagger UI
postman/   koleksi Postman
```

## Pernyataan penggunaan AI

Saya memakai AI (Claude) untuk memeriksa proyek terhadap ketentuan tugas.
