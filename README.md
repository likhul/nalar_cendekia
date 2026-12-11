# Nalar Cendekia CRM

Sistem Informasi Customer Relationship Management (CRM) berbasis web untuk mendukung pengelolaan dan operasional **Bimbingan Belajar Nalar Cendekia**.

## 🛠️ Teknologi
- PHP Native
- MySQL
- Apache
- HTML, CSS, JavaScript

## 🚀 Instalasi

1. Clone repository:
   ```bash
   git clone https://github.com/USERNAME/nalar-cendekia-crm.git
   ```

2. Letakkan folder proyek di `htdocs` (XAMPP).

3. Buat database:
   ```sql
   CREATE DATABASE nalar_cendekia_crm
   CHARACTER SET utf8mb4
   COLLATE utf8mb4_unicode_ci;
   ```

4. Impor `database/migration_v2.sql` ke database tersebut, atau jalankan:
   ```bash
   php database/migrate.php
   ```

5. Sesuaikan konfigurasi di `config/database.php`:
   ```php
   define('BASE_URL', '/nalar-cendekia-crm');
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'nalar_cendekia_crm');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```

6. Aktifkan Apache dan MySQL, lalu akses:
   ```text
   http://localhost/nalar-cendekia-crm/
   ```

   **Catatan:** Tabel tambahan seperti notifikasi, kuis, dan sertifikat dibuat otomatis saat modul terkait pertama kali diakses (*self-healing*).

## 🔑 Akun Uji Coba

Tersedia tiga aktor untuk pengujian aplikasi:

| Aktor | Username / ID | Password |
|---|---|---|
| Administrator | `admin` | `admin123` |
| Tentor | `TTR-001` | Sesuai akun tentor |
| Siswa | `NC-2026-0011` | Sesuai akun siswa |

**Halaman Login:**
- Admin: `/auth/login.php` (Tab Admin)
- Tentor: `/tentor/login.php`
- Siswa: `/siswa/login.php`

## ⚠️ Keamanan
- Ganti password default Administrator setelah login.
- Pastikan `APP_DEBUG` bernilai `false` pada lingkungan produksi.
- Jangan unggah kredensial database atau informasi sensitif ke repository publik.

## 📄 Lisensi

Dikembangkan untuk kebutuhan manajemen dan operasional **Bimbingan Belajar Nalar Cendekia**, serta dapat disesuaikan dan dikembangkan sesuai kebutuhan lembaga pendidikan.

---

*Supporting Better Education Management Through Technology.*
