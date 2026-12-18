# Windows Health Scanner

Aplikasi web intranet untuk mengecek kesehatan PC Windows di kantor. User klik **Scan Now**, menjalankan launcher yang terunduh, lalu skrip PowerShell read-only (`WinScan.ps1`) mengirim data ke server. Server mengelompokkan hasilnya menjadi **problems**, **warnings**, dan **recommendations**. Tim IT melihat semua PC di panel `/admin`.

Stack: PHP 8.3, Laravel 13, MySQL 8, Bootstrap 5.3, Remix Icon, ApexCharts. Semua file CSS/JS sudah ada di repo (`public/vendor`), tidak butuh internet atau CDN.

## Daftar isi

1. [Kebutuhan](#kebutuhan)
2. [Instalasi dengan Docker Compose](#instalasi-dengan-docker-compose)
3. [Instalasi tanpa Docker](#instalasi-tanpa-docker)
4. [Menandatangani WinScan.ps1](#menandatangani-winscanps1)
5. [Distribusi sertifikat ke PC klien](#distribusi-sertifikat-ke-pc-klien)
6. [Konfigurasi](#konfigurasi)
7. [Cara pakai](#cara-pakai)
8. [Instalasi aplikasi](#instalasi-aplikasi)
9. [Endpoint API](#endpoint-api)
10. [Troubleshooting](#troubleshooting)

## Kebutuhan

**Server**

- Docker Engine + Docker Compose v2, **atau**
- PHP 8.3 (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`), Composer 2, MySQL 8, dan web server (Nginx, Apache, atau IIS)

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
docker compose up -d --build
docker compose logs app | grep -A1 "Admin awal"
```

Selesai. Saat start pertama, container `app` otomatis:

- membuat `APP_KEY` bila kosong, lalu menyimpannya di volume `storage` (tetap sama walau container dibuat ulang);
- menjalankan migrasi database;
- membuat akun admin pertama bila belum ada user. Password acak dicetak **satu kali** di log (perintah `logs` di atas).

Buka `http://IP-SERVER/` (scan) dan `http://IP-SERVER/admin` (login dengan username `admin` dan password dari log).

File `.env` **opsional**. Tanpa `.env`, semua memakai nilai default (production, debug mati, port 80, password database default). Untuk server sungguhan, sebaiknya buat `.env` dan ganti password:

```bash
cp .env.example .env
```

```dotenv
APP_PORT=80
DB_PASSWORD=ganti-password-kuat
DB_ROOT_PASSWORD=ganti-password-root-kuat
ADMIN_USERNAME=admin
ADMIN_PASSWORD=             # kosong = dibuat acak, lihat log
SCANNER_EXECUTION_POLICY=AllSigned
```

Password database hanya terpakai saat volume `mysql` pertama kali dibuat. Kalau mau ganti setelah itu, ganti juga di MySQL, atau hapus volume (`docker compose down -v`; semua data hilang).

Admin tambahan: `docker compose exec app php artisan admin:create namauser`. Ganti password: `docker compose exec app php artisan admin:password namauser`.

Catatan:

- Folder `resources/scripts` di-mount read-only. Setelah `WinScan.ps1` ditandatangani ulang, perubahan langsung terpakai tanpa build ulang.
- Aset di `public/` masuk ke image saat build. Setelah mengubah aset, jalankan `docker compose up -d --build`.
- Secara default container hanya melayani HTTP. HTTPS bisa dinyalakan, lihat bawah.

### HTTPS (opsional)

HTTPS berguna bila firewall jaringan memblokir upload installer `.exe`/`.msi` lewat HTTP: isi file tidak bisa dibaca firewall bila lewat HTTPS.

1. Siapkan sertifikat untuk nama server, misalnya `winscan.kantor.id`, yang mengarah ke IP server lewat DNS internal. Sertifikat wildcard tidak berlaku untuk alamat IP.
2. Simpan sertifikat (lengkap dengan intermediate/chain) dan private key di folder proyek:

   ```bash
   mkdir -p docker/nginx/certs
   # docker/nginx/certs/server.crt  sertifikat + chain
   # docker/nginx/certs/server.key  private key
   chmod 600 docker/nginx/certs/server.key
   ```

   Folder ini masuk `.gitignore` dan `.dockerignore`, jadi tidak ikut ke git atau image.
3. Tambahkan ke `.env`, agar setiap `docker compose` otomatis memakai file HTTPS:

   ```bash
   echo "COMPOSE_FILE=docker-compose.yml:docker-compose.ssl.yml" >> .env
   ```

   Tanpa baris ini, `docker compose up -d --build` biasa membuat ulang container `web` tanpa HTTPS, dan port HTTPS hilang. Bisa juga selalu menulis `-f docker-compose.yml -f docker-compose.ssl.yml`.
4. Bila port 443 sudah dipakai aplikasi lain (error *"port is already allocated"*), pakai port lain:

   ```bash
   echo "APP_SSL_PORT=8443" >> .env
   ```

5. Jalankan, lalu cek kolom PORTS berisi `0.0.0.0:8443->443` (atau `443->443`):

   ```bash
   docker compose up -d --build
   docker compose ps web
   docker compose logs web --tail 20
   ```

6. Buka `https://winscan.kantor.id:8443/` (tanpa `:8443` bila memakai port 443). Membuka lewat alamat IP tetap jalan, tapi browser menandai "Not Secure" karena nama di sertifikat tidak cocok.

Port HTTP (`APP_PORT`) tetap jalan. PC klien harus memercayai sertifikatnya. Sertifikat dari CA publik sudah dipercaya Windows; sertifikat buatan sendiri harus dipasang dulu di Trusted Root PC klien, atau launcher gagal mengunduh.

### Memperbarui server

Di folder proyek pada server:

```bash
git pull
docker compose up -d --build
```

Bila `COMPOSE_FILE` sudah diisi di `.env`, HTTPS ikut jalan. Setelah itu tekan Ctrl+F5 di browser agar CSS/JS baru terpakai. Jangan ubah file repo langsung di server; `git pull` akan menolak bila ada perubahan lokal (lihat [Troubleshooting](#troubleshooting)).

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
php artisan admin:create admin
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
php artisan admin:create admin
php artisan serve --host=0.0.0.0 --port=8000
```

Buka `http://127.0.0.1:8000` (scan) dan `http://127.0.0.1:8000/admin` (admin). Agar PC lain di LAN bisa ikut mencoba, buka port 8000 di Windows Firewall dan isi `SCANNER_PUBLIC_URL=http://IP-PC-INI:8000`.

`php artisan serve` hanya untuk uji, bukan produksi.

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
| `APP_SSL_PORT` | `443` | Port host HTTPS, hanya bila memakai `docker-compose.ssl.yml`. |
| `DB_ROOT_PASSWORD` | kosong | Password root MySQL (Docker). |
| `INSTALLER_MAX_UPLOAD_MB` | `4096` | Ukuran maksimal file installer. Docker sudah diatur sampai 4 GB; tanpa Docker, naikkan juga `upload_max_filesize`, `post_max_size` di PHP dan batas body di web server. |
| `INSTALLER_LINK_TTL` | `24` | Jam berlakunya link unduhan di dalam launcher instalasi. |

Batas angka rule engine (CPU, RAM, sisa disk, uptime, jumlah hang berulang, dan lain-lain), daftar service yang diabaikan, dan daftar service penting ada di [config/scanner.php](config/scanner.php). Setelah mengubahnya di server produksi, jalankan `php artisan config:cache`.

## Cara pakai

**User**

1. Buka halaman utama, klik **Scan Now**. File `WinScan-xxxxxxxx.cmd` terunduh.
2. Buka file tersebut dari folder Downloads. Jendela konsol menampilkan progres 0-100%.
3. Biarkan browser terbuka. Hasil diagnosis muncul otomatis setelah upload selesai.

Klik **Batal Scan** untuk berhenti menunggu dan mulai dari awal. Tombol ini hanya menghentikan halaman web; jendela konsol yang sudah berjalan tetap lanjut sampai ditutup.

Skrip hanya membaca data dan tidak mengubah apa pun di PC: info OS, IP, CPU, RAM, disk logis dan fisik, proses teratas, aplikasi hang, service Automatic yang berhenti, serta Event Log.

Event Log yang dibaca:

- Semua log yang aktif di Event Viewer (System, Application, dan seluruh *Applications and Services Logs*), level Critical, Error, dan Warning, 7 hari terakhir.
- Jumlah event dihitung per log (maksimal 2.000 per log; lebih dari itu ditandai "terpotong"). Detail yang dikirim ke server: 1.000 event terpenting, Critical/Error didahulukan.
- Log **Security** hanya terbaca bila launcher dijalankan dengan klik kanan > **Run as administrator**. Tanpa itu, log tersebut tercatat sebagai "dilewati" di halaman detail PC.
- Level Information tidak dibaca karena jumlahnya sangat besar dan umumnya normal.

**Admin**

- Buka `/admin` dan login dengan username dan password. Akun dibuat dengan `php artisan admin:create namauser`; ganti password dengan `php artisan admin:password namauser`.
- Dashboard menampilkan ringkasan status, tren scan 14 hari, dan daftar PC beserta problems, warnings, recommendations.
- Klik baris PC untuk melihat detail metrik, hung apps, top processes, service berhenti, recent errors, disk, dan riwayat scan.

## Instalasi aplikasi

Menu **Instalasi Aplikasi** di `/admin` menyimpan installer di server (`storage/app/private/installers`), lalu memasang aplikasi di PC klien tanpa jendela (silent).

**Menambah installer**

1. Buka `/admin/installers`, klik **Tambah Installer**.
2. Unggah file `.msi`, `.exe`, atau `.zip`, lalu isi argumen silent.
3. Nyalakan **Tampilkan di halaman user** bila semua orang boleh memasang sendiri. Bila mati, hanya admin yang login yang bisa mengunduh.

Daftar installer di admin menampilkan sekitar 5 baris; sisanya di-scroll. Tombol **Install Semua** hanya ada di halaman user.

Bila upload macet di beberapa ratus KB, firewall jaringan kemungkinan memblokir file `.exe`/`.msi` lewat HTTP. Upload lewat [HTTPS](#https-opsional).

| Aplikasi | File | Argumen silent |
|---|---|---|
| Google Chrome | Chrome Enterprise `.msi` | kosong (default `/qn /norestart`) |
| Zoom | `ZoomInstallerFull.msi` | kosong |
| Cortex XDR | `.msi` dari tenant Cortex kantor | kosong |
| UltraViewer | `.exe` | `/VERYSILENT /SUPPRESSMSGBOXES /NORESTART` |
| 7-Zip | `.exe` | `/S` |
| Microsoft Office | `.zip` berisi `setup.exe` (Office Deployment Tool), `configuration.xml`, dan folder `Office` hasil `setup.exe /download` | File yang dijalankan: `setup.exe`, argumen: `/configure configuration.xml` |

Untuk `.zip`, isi **File yang dijalankan** dengan path di dalam zip, misalnya `setup.exe` atau `Office\setup.exe`. Launcher pindah ke folder file itu sebelum menjalankannya, jadi `configuration.xml` cukup ditulis tanpa path.

**Yang terjadi di PC klien**

1. User mencentang aplikasi lalu klik **Install Semua**, atau klik **Install ini saja** pada satu aplikasi. File `.cmd` terunduh.
2. Launcher meminta hak administrator (UAC) satu kali, lalu memasang aplikasi satu per satu. Bila satu gagal, aplikasi berikutnya tetap dipasang, dan ringkasan berhasil/gagal tampil di akhir.
3. Installer diunduh lewat link bertanda tangan yang berlaku `INSTALLER_LINK_TTL` jam, lalu dicek SHA-256-nya.
4. Instalasi berjalan silent. Kode keluar `0` berarti sukses, `3010`/`1641` berarti sukses tapi PC perlu restart. Kode lain ditampilkan di jendela.
5. Folder sementara di `%TEMP%` dihapus.

Argumen silent tidak boleh berisi `& | < > ^ % !`, karena ditulis ke dalam file batch.

Argumen `/qn /norestart` hanya untuk `.msi`. Installer `.exe` tanpa argumen akan tampil dengan jendela biasa; cari argumen silent di dokumentasi vendor, atau pakai versi `.msi` bila tersedia.

## Endpoint API

| Method | Path | Akses | Fungsi |
|---|---|---|---|
| `POST` | `/api/session` | publik (LAN) | Membuat `session_id` baru |
| `GET` | `/api/script/{session_id}` | publik (LAN) | Mengunduh launcher `.cmd` untuk sesi |
| `GET` | `/downloads/WinScan.ps1` | publik (LAN) | Skrip yang sudah ditandatangani |
| `POST` | `/api/upload` | `session_id` valid | Menerima payload JSON dari skrip |
| `GET` | `/api/status/{session_id}` | publik (LAN) | Status sesi dan hasil diagnosis |
| `GET` | `/install/{slug}` | publik bila installer ditandai tampil, selain itu login admin | Launcher `.cmd` instalasi |
| `GET` | `/install/{slug}/file` | link bertanda tangan | File installer |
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
| Upload installer di admin macet di beberapa ratus KB | Firewall/IPS jaringan memblokir upload `.exe`/`.msi` lewat HTTP. Upload lewat [HTTPS](#https-opsional), atau minta pengecualian untuk alamat server ke admin jaringan. |
| HTTPS: *"port is already allocated"* | Port 443 sudah dipakai di server. Isi `APP_SSL_PORT=8443` di `.env`. |
| HTTPS: *"Unable to connect"* setelah `docker compose up` | Container `web` dibuat ulang tanpa `docker-compose.ssl.yml`. Isi `COMPOSE_FILE=docker-compose.yml:docker-compose.ssl.yml` di `.env`, lalu `docker compose up -d`. |
| `git pull`: *"local changes would be overwritten"* / *"untracked working tree files"* | File di server diubah atau dibuat manual. Bila isinya sama dengan repo: `git checkout -- <file>` untuk file yang diubah, hapus file untracked yang disebut, lalu `git pull` lagi. |
| Halaman tampil tanpa gaya | Browser gagal memuat `/vendor/bootstrap/bootstrap.min.css`. Docker: build ulang image `web` (`docker compose up -d --build`), lalu Ctrl+F5. |
| Perubahan `.env` tidak terpakai | Tanpa Docker: `php artisan config:clear`. Docker: `docker compose up -d --force-recreate app scheduler` (config di-cache saat container start). |
| `MissingAppKeyException` / *"No application encryption key has been specified"* | Docker: `git pull`, lalu `docker compose up -d --build` (key dibuat otomatis). Tanpa Docker: `php artisan key:generate`, lalu `php artisan config:cache`. |
| Lupa password admin | `docker compose exec app php artisan admin:password namauser`. Lupa username: `docker compose exec app php artisan tinker --execute="echo App\Models\User::pluck('username');"` |

## Menjalankan test

```powershell
composer install
php artisan test
```

Test memakai SQLite in-memory dan tidak menyentuh database produksi.
