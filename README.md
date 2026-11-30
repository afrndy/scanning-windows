# Windows Health Scanner

Aplikasi web intranet untuk mengecek kesehatan PC Windows di kantor. User klik **Scan Now**, menjalankan launcher yang terunduh, lalu skrip PowerShell read-only (`WinScan.ps1`) mengirim data ke server. Server mengelompokkan hasilnya menjadi **problems**, **warnings**, dan **recommendations**. Tim IT melihat semua PC di panel `/admin`.

Stack: PHP 8.3, Laravel 13, MySQL 8, tema Velzon (Bootstrap 5).

## Daftar isi

1. [Kebutuhan](#kebutuhan)
2. [Instalasi dengan Docker Compose](#instalasi-dengan-docker-compose)
3. [Instalasi tanpa Docker](#instalasi-tanpa-docker)
4. [Aset tema Velzon](#aset-tema-velzon)
5. [Menandatangani WinScan.ps1](#menandatangani-winscanps1)
6. [Distribusi sertifikat ke PC klien](#distribusi-sertifikat-ke-pc-klien)
7. [Konfigurasi](#konfigurasi)
8. [Cara pakai](#cara-pakai)
9. [Endpoint API](#endpoint-api)
10. [Troubleshooting](#troubleshooting)

## Kebutuhan

**Server**

- Docker Engine + Docker Compose v2, **atau**
- PHP 8.3 (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`), Composer 2, MySQL 8, dan web server (Nginx, Apache, atau IIS)
- Paket tema Velzon (lisensi sendiri, tidak disertakan di repo)

**PC klien**

- Windows 10/11 dengan Windows PowerShell 5.1 (bawaan Windows)
- Bisa mengakses server lewat jaringan LAN
- Sertifikat code signing internal terpasang (lihat [Distribusi sertifikat](#distribusi-sertifikat-ke-pc-klien))

## Instalasi dengan Docker Compose

Stack berisi empat container: `web` (Nginx), `app` (PHP-FPM), `scheduler` (menghapus sesi scan kedaluwarsa), dan `db` (MySQL 8.4).

Butuh Docker Compose 2.24 atau lebih baru.

```bash
git clone https://github.com/afrndy/scanning-windows.git
cd scanning-windows
# salin aset Velzon ke public/assets (lihat "Aset tema Velzon")
docker compose up -d --build
docker compose logs app | grep -A1 "Admin awal"
```

Selesai. Saat start pertama, container `app` otomatis:

- membuat `APP_KEY` bila kosong, lalu menyimpannya di volume `storage` (tetap sama walau container dibuat ulang);
- menjalankan migrasi database;
- membuat akun admin pertama bila belum ada user. Password acak dicetak **satu kali** di log (perintah `logs` di atas).

Buka `http://IP-SERVER/` (scan) dan `http://IP-SERVER/admin` (login dengan email dan password dari log).

File `.env` **opsional**. Tanpa `.env`, semua memakai nilai default (production, debug mati, port 80, password database default). Untuk server sungguhan, sebaiknya buat `.env` dan ganti password:

```bash
cp .env.example .env
```

```dotenv
APP_PORT=80
DB_PASSWORD=ganti-password-kuat
DB_ROOT_PASSWORD=ganti-password-root-kuat
ADMIN_EMAIL=it@kantor.local
ADMIN_PASSWORD=             # kosong = dibuat acak, lihat log
SCANNER_EXECUTION_POLICY=AllSigned
```

Password database hanya terpakai saat volume `mysql` pertama kali dibuat. Kalau mau ganti setelah itu, ganti juga di MySQL, atau hapus volume (`docker compose down -v`; semua data hilang).

Admin tambahan: `docker compose exec app php artisan admin:create email@kantor.local`.

Catatan:

- Folder `resources/scripts` di-mount read-only. Setelah `WinScan.ps1` ditandatangani ulang, perubahan langsung terpakai tanpa build ulang.
- Aset di `public/` masuk ke image saat build. Setelah mengubah aset, jalankan `docker compose up -d --build`.
- Container hanya melayani HTTP. Untuk HTTPS, pasang reverse proxy di depannya.

## Instalasi tanpa Docker

```powershell
git clone https://github.com/afrndy/scanning-windows.git
cd scanning-windows
composer install --no-dev --optimize-autoloader
copy .env.example .env
php artisan key:generate
```

Isi `DB_*`, `APP_URL`, dan `SCANNER_*` di `.env`, lalu buat database dan tabel:

```sql
CREATE DATABASE winscan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'winscan'@'%' IDENTIFIED BY 'ganti-password-kuat';
GRANT ALL PRIVILEGES ON winscan.* TO 'winscan'@'%';
```

```powershell
php artisan migrate --force
php artisan admin:create it@kantor.local
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Arahkan document root web server ke folder `public/`. Contoh konfigurasi Nginx ada di [docker/nginx/default.conf](docker/nginx/default.conf).

Jadwalkan scheduler Laravel setiap menit:

- Linux (cron): `* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1`
- Windows (Task Scheduler): jalankan `php artisan schedule:run` di folder aplikasi setiap 1 menit

### Mode uji cepat (lokal)

Untuk mencoba di satu PC tanpa MySQL dan tanpa tanda tangan skrip:

```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Ubah `.env`:

```dotenv
APP_ENV=local
APP_DEBUG=true
DB_CONNECTION=sqlite
SCANNER_EXECUTION_POLICY=Bypass
```

Hapus atau beri komentar baris `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, lalu:

```powershell
php artisan migrate
php artisan admin:create admin@test.local
php artisan serve --host=0.0.0.0 --port=8000
```

Buka `http://127.0.0.1:8000` (scan) dan `http://127.0.0.1:8000/admin` (admin). Agar PC lain di LAN bisa ikut mencoba, buka port 8000 di Windows Firewall dan isi `SCANNER_PUBLIC_URL=http://IP-PC-INI:8000`.

`php artisan serve` hanya untuk uji, bukan produksi.

## Aset tema Velzon

Repo ini hanya berisi Blade view yang memakai struktur dan class Velzon. File CSS/JS Velzon tidak disertakan karena berlisensi.

Salin folder `assets` dari paket Velzon (versi HTML, layout Default) ke `public/assets`, sehingga file berikut ada:

```
public/assets/css/bootstrap.min.css
public/assets/css/icons.min.css
public/assets/css/app.min.css
public/assets/css/custom.min.css
public/assets/js/layout.js
public/assets/js/app.js
public/assets/js/plugins.js
public/assets/libs/bootstrap/js/bootstrap.bundle.min.js
public/assets/libs/simplebar/simplebar.min.js
public/assets/libs/node-waves/waves.min.js
public/assets/libs/feather-icons/feather.min.js
public/assets/libs/apexcharts/apexcharts.min.js
public/assets/images/favicon.ico
```

Tanpa aset ini aplikasi tetap berjalan, tetapi tampil tanpa gaya dan chart tidak muncul.

Folder `assets` yang benar adalah yang letaknya bersebelahan dengan `dashboard-analytics.html` di paket HTML Velzon. Contoh dari PC Windows ke server Linux:

```powershell
scp -r "C:\path\Velzon\HTML\Default\assets" user@IP-SERVER:/path/scanning-windows/public/
```

Docker: folder ini di-mount langsung ke container `web`. Cukup jalankan `docker compose up -d` sekali (agar mount aktif), lalu refresh browser dengan Ctrl+F5. Folder `public/assets` diabaikan git, jadi tidak ikut ter-commit.

## Menandatangani WinScan.ps1

Dengan `SCANNER_EXECUTION_POLICY=AllSigned`, PC klien hanya mau menjalankan `WinScan.ps1` yang ditandatangani sertifikat tepercaya. Jalankan sekali di PC admin:

```powershell
$cert = New-SelfSignedCertificate -Type CodeSigningCert `
    -Subject "CN=IT Internal Code Signing" `
    -CertStoreLocation Cert:\CurrentUser\My `
    -KeyAlgorithm RSA -KeyLength 3072 -HashAlgorithm SHA256 `
    -NotAfter (Get-Date).AddYears(3)

# Sertifikat publik untuk dibagikan ke PC klien
Export-Certificate -Cert $cert -FilePath .\WinScan-CodeSigning.cer

# Cadangan private key (simpan di tempat aman, jangan commit)
$pfxPassword = Read-Host -AsSecureString "Password PFX"
Export-PfxCertificate -Cert $cert -FilePath .\WinScan-CodeSigning.pfx -Password $pfxPassword
```

Tandatangani skrip:

```powershell
$cert = Get-ChildItem Cert:\CurrentUser\My -CodeSigningCert |
    Where-Object Subject -eq "CN=IT Internal Code Signing" | Select-Object -First 1

Set-AuthenticodeSignature -FilePath .\resources\scripts\WinScan.ps1 -Certificate $cert -HashAlgorithm SHA256
Get-AuthenticodeSignature .\resources\scripts\WinScan.ps1   # Status harus: Valid
```

Penting:

- **Tandatangani ulang setiap kali `WinScan.ps1` diubah.**
- Jangan ubah akhir baris (line ending) file ini setelah ditandatangani. `.gitattributes` sudah menandai file ini `-text` agar git tidak mengubahnya.
- Tanpa timestamp server, tanda tangan tidak berlaku lagi setelah sertifikat kedaluwarsa. Buat sertifikat baru dan tandatangani ulang sebelum tanggal `NotAfter`.
- Jangan commit file `.pfx` atau `.cer`.

## Distribusi sertifikat ke PC klien

Sertifikat `WinScan-CodeSigning.cer` harus ada di dua store pada setiap PC klien:

- **Trusted Root Certification Authorities**
- **Trusted Publishers**

Lewat Group Policy (disarankan):

1. Buka **Group Policy Management**, buat atau edit GPO untuk OU komputer kantor.
2. `Computer Configuration > Policies > Windows Settings > Security Settings > Public Key Policies`.
3. Klik kanan **Trusted Root Certification Authorities** > **Import** > pilih `.cer`.
4. Klik kanan **Trusted Publishers** > **Import** > pilih `.cer` yang sama.
5. Di klien jalankan `gpupdate /force`, atau tunggu siklus GPO berikutnya.

Manual per PC (PowerShell sebagai Administrator):

```powershell
Import-Certificate -FilePath .\WinScan-CodeSigning.cer -CertStoreLocation Cert:\LocalMachine\Root
Import-Certificate -FilePath .\WinScan-CodeSigning.cer -CertStoreLocation Cert:\LocalMachine\TrustedPublisher
```

Disarankan juga memasukkan alamat server ke zona **Local intranet** (GPO: `Site to Zone Assignment List`), agar file launcher `.cmd` hasil unduhan tidak diblokir SmartScreen.

## Konfigurasi

Variabel `.env` khusus aplikasi ini:

| Variabel | Default | Keterangan |
|---|---|---|
| `SCANNER_PUBLIC_URL` | kosong | URL server yang dipakai di dalam launcher. Kosong = alamat yang dibuka user di browser. Isi bila server diakses lewat beberapa nama. |
| `SCANNER_SESSION_TTL` | `30` | Menit sebelum sesi scan kedaluwarsa. |
| `SCANNER_EXECUTION_POLICY` | `AllSigned` | `AllSigned` untuk produksi. `Bypass` hanya untuk uji dengan skrip belum ditandatangani. |
| `APP_TIMEZONE` | `UTC` | Contoh: `Asia/Jakarta`. |
| `APP_PORT` | `80` | Port host untuk container `web` (Docker). |
| `DB_ROOT_PASSWORD` | kosong | Password root MySQL (Docker). |

Batas angka rule engine (CPU, RAM, sisa disk, uptime, jumlah hang berulang, dan lain-lain), daftar service yang diabaikan, dan daftar service penting ada di [config/scanner.php](config/scanner.php). Setelah mengubahnya di server produksi, jalankan `php artisan config:cache`.

## Cara pakai

**User**

1. Buka halaman utama, klik **Scan Now**. File `WinScan-xxxxxxxx.cmd` terunduh.
2. Buka file tersebut dari folder Downloads. Jendela konsol menampilkan progres 0-100%.
3. Biarkan browser terbuka. Hasil diagnosis muncul otomatis setelah upload selesai.

Skrip hanya membaca data dan tidak mengubah apa pun di PC: info OS, IP, CPU, RAM, disk logis dan fisik, proses teratas, aplikasi hang, service Automatic yang berhenti, serta error/critical Event Log 72 jam terakhir.

**Admin**

- Buka `/admin` dan login. Akun dibuat dengan `php artisan admin:create email@kantor.local`.
- Dashboard menampilkan ringkasan status, tren scan 14 hari, dan daftar PC beserta problems, warnings, recommendations.
- Klik baris PC untuk melihat detail metrik, hung apps, top processes, service berhenti, recent errors, disk, dan riwayat scan.

## Endpoint API

| Method | Path | Akses | Fungsi |
|---|---|---|---|
| `POST` | `/api/session` | publik (LAN) | Membuat `session_id` baru |
| `GET` | `/api/script/{session_id}` | publik (LAN) | Mengunduh launcher `.cmd` untuk sesi |
| `GET` | `/downloads/WinScan.ps1` | publik (LAN) | Skrip yang sudah ditandatangani |
| `POST` | `/api/upload` | `session_id` valid | Menerima payload JSON dari skrip |
| `GET` | `/api/status/{session_id}` | publik (LAN) | Status sesi dan hasil diagnosis |
| `GET` | `/api/admin/scans` | login admin | Daftar PC + scan terbaru |
| `GET` | `/api/admin/scans/{hostname}/history` | login admin | Riwayat scan satu PC |

## Troubleshooting

| Gejala | Penyebab dan solusi |
|---|---|
| Konsol: *"is not digitally signed"* atau *"not trusted"* | Skrip belum ditandatangani, atau sertifikat belum ada di Trusted Root dan Trusted Publishers PC klien. |
| Konsol: *"HashMismatch"* | `WinScan.ps1` berubah setelah ditandatangani. Tandatangani ulang. |
| Upload gagal: *"Sesi scan sudah dipakai atau kedaluwarsa"* | Launcher lama dijalankan lagi, atau lebih dari `SCANNER_SESSION_TTL` menit. Klik Scan Now lagi. |
| Upload gagal dari PC lain, tapi lancar di server | Launcher berisi `127.0.0.1`/`localhost`. Isi `SCANNER_PUBLIC_URL` dengan alamat LAN server. |
| Upload gagal lewat HTTPS | CA sertifikat HTTPS internal belum dipercaya di PC klien. |
| Halaman tampil tanpa gaya | Aset Velzon belum disalin ke `public/assets`. |
| Perubahan `.env` tidak terpakai | Tanpa Docker: `php artisan config:clear`. Docker: `docker compose up -d --force-recreate app scheduler` (config di-cache saat container start). |
| `MissingAppKeyException` / *"No application encryption key has been specified"* | Docker: `git pull`, lalu `docker compose up -d --build` (key dibuat otomatis). Tanpa Docker: `php artisan key:generate`, lalu `php artisan config:cache`. |
| Lupa password admin awal | `docker compose exec app php artisan admin:create email-baru@kantor.local`. |

## Menjalankan test

```powershell
composer install
php artisan test
```

Test memakai SQLite in-memory dan tidak menyentuh database produksi.
