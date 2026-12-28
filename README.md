# FlipPlay - Laravel 12 API dan Frontend

Project API FlipPlay yang dikembangkan menggunakan Laravel 12. API memakai JWT
untuk autentikasi, role `user`, `creator`, dan `admin` untuk otorisasi, serta
Creator Studio untuk mengelola media.

## Teknologi

- Laravel 12
- PHP 8.2 atau lebih baru
- SQLite
- REST API
- Postman

## Fitur Aplikasi

- Katalog media publik dengan pencarian judul dan filter berdasarkan tipe.
- Pengunjung dapat mendaftar atau masuk. Akun baru otomatis mendapat role
  `user`; sesi login menggunakan JWT.
- User dapat menambah media ke koleksi pribadi dan menghapusnya kembali.
- Creator dan admin dapat mengelola media melalui Creator Studio serta melihat
  koleksi pengguna melalui panel admin. Endpoint API terlindungi juga
  menyediakan operasi pengelolaan akun.
- Navigasi header dan footer menyediakan tautan Jelajahi dan Tentang. Tautan
  Creator Studio hanya ditampilkan untuk creator dan admin. Pada layar kecil,
  navigasi header tersedia melalui tombol hamburger.
- Formulir Hubungi Kami tersedia untuk semua pengunjung dan meminta nama, email,
  serta pesan. Formulir ini hanya memvalidasi isian di browser; pesan belum
  dikirim atau disimpan karena belum terhubung ke backend.

## Cara Menjalankan

1. Masuk ke folder project:

```bash
cd demo-modul4
```

2. Install dependency:

```bash
composer install
```

3. Siapkan environment:

```bash
cp .env.example .env
php artisan key:generate
```

Saat menggunakan `php artisan serve`, atur `APP_URL=http://127.0.0.1:8000`
di `.env` agar URL file publik memakai host dan port server yang sama.

4. Jalankan migrasi dan seeder:

```bash
php artisan migrate:fresh --seed
```

5. Jalankan server:

```bash
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000`.

### Menjalankan Frontend

Halaman statis `index.html`, aset, dan konfigurasi Vite berada di folder
`frontend`. `VITE_API_BASE_URL` mengatur alamat dasar API dan dapat dikosongkan
jika frontend disajikan dari Laravel pada origin yang sama. Saat frontend
dijalankan di Vite pada port 5173, atur nilainya ke
`http://127.0.0.1:8000`. Daftar origin frontend yang diizinkan CORS diatur oleh
`CORS_ALLOWED_ORIGINS` pada `.env`.

Install dependency lalu build aset:

```bash
npm --prefix frontend install
npm --prefix frontend run build
```

Untuk menjalankan frontend development terpisah dari Laravel:

```bash
npm --prefix frontend run dev -- --host 127.0.0.1
```

Frontend menyediakan pendaftaran dan login melalui API. Akun baru mendapat role
`user`; menu Creator Studio hanya tersedia untuk creator dan admin. Token JWT
disimpan selama tab browser aktif, dikirim pada request terlindungi, lalu
dihapus saat logout atau ketika API menolak token dengan status `401`.

6. Agar gambar dapat diakses melalui URL publik, buat symbolic link storage:

```bash
php artisan storage:link
```

Import koleksi [Postman FlipPlay API](./postman/FlipPlay%20API.postman_collection.json)
dan jalankan request sesuai urutan dalam folder. Koleksi membuat akun user dan
data media sendiri; request upload meminta file gambar dipilih di Postman. Untuk
request upload tidak valid, pilih file teks agar pengujian tipe file gagal.

## Autentikasi dan Role

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| POST | `/api/auth/register` | Publik; admin untuk role `creator` | Registrasi akun |
| POST | `/api/auth/login` | Publik | Login dan memperoleh JWT |
| POST | `/api/auth/logout` | JWT | Logout dan mencabut JWT |
| GET | `/api/auth/me` | JWT | Melihat profil akun aktif |

Register menerima `name`, `email`, `password`, dan `role` (`user` atau `creator`).
Role default adalah `user`; role `creator` hanya dapat didaftarkan dengan token
admin. `password_confirmation` opsional, tetapi jika dikirim harus sama dengan
`password`. Kirim token pada route terlindungi dengan header
`Authorization: Bearer <token>`.
JWT berlaku selama 3.600 detik secara default; nilainya dapat diatur melalui
`JWT_TTL`. Token yang sudah logout tidak dapat digunakan kembali.

Seeder membuat akun demo Admin, Creator, dan User. Token admin dapat mengakses Creator
Studio dan hanya admin yang dapat membuat akun ber-role `creator`. Jalankan
`php artisan db:seed` untuk menambahkan atau memperbarui akun berikut:

```text
Admin:   admin@example.com / flipplay123
Creator: creator@example.com / flipplay123
User:    user@example.com / flipplay123
```

## Creator Studio dan Upload Gambar

`GET /api/media` dan `GET /api/media/{id}` tetap publik. Semua operasi tulis
(`POST`, `PUT`, `PATCH`, `DELETE`) hanya bisa dilakukan oleh role `creator` atau
`admin`. Creator Studio pada frontend menyediakan tambah, edit, hapus, serta
upload poster untuk akun creator dan admin.
Endpoint lain di Creator Studio, termasuk pengelolaan user, juga memerlukan
role tersebut. User biasa mendapat respons `403`.

Registrasi dari frontend membuat akun role `user`. Akun creator dapat memakai
akun demo di atas atau dibuat oleh admin melalui Postman. Untuk membuatnya,
login sebagai admin lalu kirim `POST /api/auth/register` (atau `POST /api/users`)
dengan header `Accept: application/json`, `Content-Type: application/json`, dan
`Authorization: Bearer <access_token>`. Tambahkan `"role": "creator"` pada body.
Pembuatan creator tidak tersedia pada register tanpa token admin; token creator
biasa ditolak dengan respons `403`.

Untuk membuat atau mengubah media dengan gambar, kirim `multipart/form-data`.
Field `image` opsional; format yang diterima JPG, JPEG, PNG, atau WEBP dengan
ukuran maksimum 2 MB. File disimpan di `storage/app/public/media`; respons media
menyertakan `image_url` yang dapat diakses publik setelah `storage:link` dibuat.

Contoh body media tetap dapat dikirim sebagai JSON tanpa gambar. Untuk upload,
sertakan field media (`title`, `description`, `genre`, `episodes`, `release_year`,
dan `type`) bersama file `image` di form-data.

## Endpoint Media

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/api/media` | Publik | Menampilkan semua media |
| GET | `/api/media?search=Haik` | Publik | Mencari media berdasarkan judul |
| GET | `/api/media/{id}` | Publik | Menampilkan detail media |
| POST | `/api/media` | Creator/Admin | Menambahkan media |
| PATCH / PUT | `/api/media/{id}` | Creator/Admin | Mengubah media |
| DELETE | `/api/media/{id}` | Creator/Admin | Menghapus media |

Endpoint media publik tidak menampilkan daftar user yang menyimpan media.
Koleksi hanya dapat dilihat oleh pemiliknya sendiri atau creator melalui endpoint
koleksi yang memerlukan JWT.

Contoh body untuk menambahkan media:

```json
{
  "title": "Naruto",
  "description": "Perjalanan ninja untuk menjadi Hokage.",
  "genre": "Action, Adventure",
  "episodes": 220,
  "release_year": 2002,
  "type": "Anime"
}
```

## Endpoint User

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/api/users` | Creator/Admin | Menampilkan semua user |
| GET | `/api/users?search=Ivan` | Creator/Admin | Mencari user |
| GET | `/api/users/{id}` | Creator/Admin | Menampilkan detail user |
| POST | `/api/users` | Creator/Admin | Menambahkan user |
| PATCH / PUT | `/api/users/{id}` | Creator/Admin | Mengubah user |
| DELETE | `/api/users/{id}` | Creator/Admin | Menghapus user |

Pembuatan user melalui endpoint admin memerlukan password minimum 8 karakter.
Role opsional menerima `user` atau `creator` (default `user`). Respons
`POST /api/users` juga memberikan `access_token` untuk user yang baru dibuat.

Setiap item pada `GET /api/users` dan `GET /api/users/{id}` menyertakan field
`collections`, yaitu daftar media yang ditambahkan user tersebut ke koleksi.

Contoh body user:

```json
{
  "name": "Budi",
  "email": "budi@example.com",
  "password": "rahasia123",
  "role": "creator"
}
```

## Endpoint Koleksi dan Favorit

Kedua pola endpoint berikut mengakses koleksi yang sama. `favorites` merupakan
alias dari `collections`.

| Method | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/api/users/{user_id}/collections` atau `/api/users/{user_id}/favorites` | JWT; pemilik atau Creator/Admin | Menampilkan koleksi media |
| POST | `/api/users/{user_id}/collections/{media_id}` atau `/api/users/{user_id}/favorites/{media_id}` | JWT; pemilik atau Creator/Admin | Menambahkan media ke koleksi |
| DELETE | `/api/users/{user_id}/collections/{media_id}` atau `/api/users/{user_id}/favorites/{media_id}` | JWT; pemilik atau Creator/Admin | Menghapus media dari koleksi |

Endpoint koleksi memerlukan JWT. User hanya dapat mengakses koleksinya sendiri;
Creator dan admin dapat mengakses koleksi semua user.

Contoh:

```text
GET http://127.0.0.1:8000/api/users/1/collections
POST http://127.0.0.1:8000/api/users/1/collections/1
DELETE http://127.0.0.1:8000/api/users/1/collections/1
```

## Lisensi

Project ini menggunakan lisensi MIT.
