<div align="center">

<!-- PLACEHOLDER GAMBAR: logo / banner Kisantra (mis. docs/screenshots/banner.png).
     Konteks: logo aplikasi + tagline, lebar ~800px, latar terang & gelap kalau bisa. -->
<img src="docs/screenshots/banner.png" alt="Kisantra — Project & Tax Management" width="640" />

# Kisantra — Project & Tax Management

**Portal admin & klien untuk konsultan pajak dan manajemen proyek di Indonesia.**
Mengelola klien, proyek, tugas harian, SOP, dan pelaporan pajak (PPh, PPN, PPh Unifikasi/Bupot, Faktur Pajak) dalam satu tempat.

<br />

![Laravel](https://img.shields.io/badge/Laravel-10.x-FF2D20?logo=laravel&logoColor=white)
![Filament](https://img.shields.io/badge/Filament-3.3-FDBA74?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-3.x-FB70A9?logo=livewire&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind-3.4-38BDF8?logo=tailwindcss&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Status](https://img.shields.io/badge/status-internal%20%C2%B7%20aktif-22C55E)

</div>

---

## Daftar Isi

- [Tentang Proyek](#tentang-proyek)
- [Cuplikan Layar](#cuplikan-layar)
- [Fitur Utama](#fitur-utama)
- [Teknologi](#teknologi)
- [Arsitektur Singkat](#arsitektur-singkat)
- [Memulai](#memulai)
- [Menjalankan Aplikasi](#menjalankan-aplikasi)
- [Struktur Proyek](#struktur-proyek)
- [Deployment](#deployment)
- [Lisensi](#lisensi)

---

## Tentang Proyek

**Kisantra** (`APP_NAME=Kisantra-ProjectManagement`) adalah aplikasi web internal untuk konsultan **pajak & manajemen proyek** di Indonesia. Aplikasi ini menyatukan pekerjaan sehari-hari tim konsultan — dari mengelola klien dan proyek, menugaskan pekerjaan harian, menyusun SOP, sampai memantau kepatuhan pelaporan pajak per masa — sekaligus memberi klien portal mandiri untuk melihat progres dan berkomunikasi.

Aplikasi bersifat **dwibahasa**: antarmuka dan pesan aktivitas memakai **Bahasa Indonesia**, sedangkan identifier kode memakai **Bahasa Inggris**.

Domain pajak yang didukung mencakup:

- **PPh** — Pajak Penghasilan (mis. PPh 21)
- **PPN** — Pajak Pertambahan Nilai
- **PPh Unifikasi / Bupot** — bukti potong / withholding
- **Faktur Pajak / Invoice** — Faktur Keluaran & Masukan
- **SPT Masa** — status lapor & bayar per masa pajak

> Catatan: nama direktori repositori adalah `project-management`; nama aplikasi sesungguhnya **Kisantra**. Tidak ada kaitan dengan domain pertambangan.

---

## Cuplikan Layar

> Gambar di bawah adalah **placeholder**. Ganti berkas di `docs/screenshots/` dengan tangkapan layar sungguhan.

<!-- PLACEHOLDER: docs/screenshots/dashboard-pajak.png
     Konteks: halaman "Dashboard Laporan Pajak" (/dashboard-tax-report) — tulang punggung tenggat,
     daftar triase klien, kelengkapan periode, dan widget "Klien terbesar". -->
### Dashboard Laporan Pajak
![Dashboard Laporan Pajak](docs/screenshots/dashboard-pajak.png)

<!-- PLACEHOLDER: docs/screenshots/tugas-harian-board.png
     Konteks: "Tugas Harian" tampilan Board (kanban) — kolom To Do / In Progress / Done. -->
### Tugas Harian — Papan (Kanban)
![Tugas Harian - Board](docs/screenshots/tugas-harian-board.png)

<!-- PLACEHOLDER: docs/screenshots/tugas-harian-list-modal.png
     Konteks: "Tugas Harian" tampilan List (dikelompokkan per status) + modal detail tugas
     (status, prioritas, assignee, subtask dengan drag-and-drop, komentar & aktivitas). -->
### Tugas Harian — Daftar & Detail Tugas
![Tugas Harian - List & Modal](docs/screenshots/tugas-harian-list-modal.png)

### Manajemen Klien — Daftar Klien
![Daftar Klien](docs/screenshots/daftar-klien.png)

<!-- PLACEHOLDER: docs/screenshots/portal-klien.png
     Konteks: panel klien (/klien) — tampilan self-service untuk klien. -->
### Portal Klien
![Portal Klien](docs/screenshots/portal-klien.png)

### Kisantra AI

[Chat dengan Kisantra AI](docs/kertas-kerja/chat-kisantra.md) dari sidebar atau panel detail proyek. Mode **Otomatis** mencari data proyek dan kertas kerja secara baca saja. Jika ada beberapa kandidat, balas dengan kode sumber di chat. Aktifkan **Tinjau dulu** untuk memeriksa hasil pencarian sebelum dikirim ke AI.

![Halaman percakapan Kisantra AI](docs/screenshots/kisantra-ai-chat.png)

---

## Fitur Utama

### 📁 Manajemen Proyek
- CRUD **Klien**, **Proyek**, **Langkah Proyek (Project Step)**, dan **Tugas**.
- Alur dokumen: **Required Document** → **Submitted Document** dengan rantai persetujuan.
- Status proyek otomatis menyinkronkan tugas harian terkait.
- Dashboard proyek & halaman detail proyek.

### 🧾 Manajemen Pajak
- **Laporan Pajak (TaxReport)** bulanan per klien beserta anak-anaknya: Faktur/Invoice, PPh 21, PPh Unifikasi/Bupot, kompensasi, dan ringkasan perhitungan.
- **Dashboard Laporan Pajak** — tenggat lapor/bayar per masa, triase klien yang belum lapor, kelengkapan periode, dan peringkat klien menurut peredaran bruto.
- Unggah **SPT** yang otomatis mengubah status *lapor* & *bayar*.
- Penanda "tidak ada aktivitas" untuk jenis pajak kondisional (PPh Unifikasi/Badan).

### 🗓️ Tugas Harian
- Tampilan **Papan (Kanban)** dan **Daftar** yang dapat difilter (status, prioritas, penanggung jawab, proyek).
- **Subtask** dengan **drag-and-drop** untuk mengatur urutan.
- Modal detail: status, prioritas, tenggat, assignee, subtask, komentar, dan log aktivitas.

### 📚 SOP
- **SOP**, **SOP Step/Task**, **SOP Required Document**, dan **SOP Legal Document** sebagai templat prosedur kerja.

### 👥 Portal Klien
- Panel terpisah di `/klien` untuk klien melihat progres proyek & dokumen secara mandiri.

### 💬 Kolaborasi Real‑time
- **Chat** internal & komunikasi klien yang disiarkan lewat **Laravel Reverb** (WebSocket).

### 🤖 AI
- **Kisantra AI** untuk percakapan berbasis data proyek dan analisis kertas kerja dengan OpenAI, serta pemrosesan invoice berbantuan AI.

### 🔎 Audit & Keamanan
- Dua sistem log aktivitas berjalan berdampingan: **Spatie Activitylog** dan **UserActivity** kustom (via trait `Trackable`).
- Kontrol akses berbasis peran & permission (Filament Access Management).

---

## Teknologi

| Lapisan | Teknologi |
| --- | --- |
| Bahasa | PHP **8.1+** |
| Framework | **Laravel 10** |
| Panel Admin/Klien | **Filament 3.3** + **Livewire 3** |
| Basis Data | **MySQL** |
| Real‑time / WebSocket | **Laravel Reverb** (protokol Pusher) |
| Front‑end | **Tailwind CSS 3.4** + **Vite 5**, `laravel-echo`, `pusher-js` |
| Penyimpanan Berkas | **Google Drive** (`yaza/laravel-google-drive-storage`) |
| Ekspor/Impor | **Maatwebsite/Excel** |
| PDF | **barryvdh/laravel-dompdf** |
| Audit | **Spatie Activitylog**, Spatie Permission |
| AI | **Gemini** (`google-gemini-php/laravel`), **OpenAI**, **NeuronAI** |
| Antrean | Database queue (`QUEUE_CONNECTION=database`) |

---

## Arsitektur Singkat

Aplikasi memiliki **dua panel Filament**:

| Panel | Path | Pengguna | Entry point |
| --- | --- | --- | --- |
| **Admin** | `/` | Staf internal (Kisantra) | `AdminPanelProvider` |
| **Klien** | `/klien` | Klien (self-service) | `ClientPanelProvider` |

Perutean panel ditegakkan oleh `RedirectToProperPanelMiddleware` — pengguna dengan peran `client` diarahkan ke `/klien`, selebihnya ke `/`.

- **Real‑time** menggunakan Reverb (`BROADCAST_DRIVER=reverb`); event mengimplementasikan `ShouldBroadcast`.
- **Penyimpanan cloud** memakai Google Drive; unggahan berjalan asinkron melalui job pada antrean `database`.
- **AI** dipakai untuk asisten pajak dan layanan pemrosesan invoice.

> Dokumentasi tata letak folder yang lebih rinci ada di [`FOLDER_STRUCTURE.md`](FOLDER_STRUCTURE.md), dan panduan kerja untuk kontributor di [`CLAUDE.md`](CLAUDE.md).

---

## Memulai

### Prasyarat

- PHP **8.1+** (produksi berjalan di 8.3), dengan ekstensi umum Laravel (`mbstring`, `zip`, `gd`, `intl`, `bcmath`, dll.)
- **Composer 2**
- **Node.js 18+** (produksi memakai Node 22) & **npm**
- **MySQL 8**
- (Opsional, untuk fitur real‑time) server **Reverb**

### Instalasi

```bash
# 1. Klon repositori
git clone https://github.com/Kisantra/project-management.git
cd project-management

# 2. Dependensi PHP & front-end
composer install
npm install

# 3. Siapkan berkas environment
cp .env.example .env        # jika belum ada .env.example, salin dari templat internal
php artisan key:generate
```

Kemudian isi `.env` sesuai lingkungan Anda (nilai bersifat rahasia — **jangan commit `.env`**):

- **Database** — `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- **Broadcasting / Reverb** — `BROADCAST_DRIVER=reverb`, `REVERB_APP_*`
- **Google Drive** — kredensial `yaza/laravel-google-drive-storage` (`FILESYSTEM_CLOUD=google`)
- **AI** — kunci **Gemini** / **OpenAI**
- **Queue** — `QUEUE_CONNECTION=database`
- **Client Management (serah terima klien)** — `CLIENT_MANAGEMENT_URL` (base URL aplikasi Client Management), `CLIENT_MANAGEMENT_TOKEN` (nilainya sama dengan `PROJECT_MANAGEMENT_TOKEN` di Client Management), opsional `CLIENT_MANAGEMENT_TIMEOUT` (detik, bawaan 10). Token kosong = endpoint `/api/v1/intake/*` menolak semua permintaan.

```bash
# 4. Migrasi basis data
php artisan migrate

# 5. Build aset (produksi) — atau gunakan mode dev di bawah
npm run build
```

### Kisantra AI untuk kertas kerja

Di X-1, [analisis risiko dan bandingkan tiga skenario eksposur](docs/kertas-kerja/kisantra-ai.md#analisis-risiko-dan-simulasi-di-x-1). Tinjau kutipan sumber, pilih nominal yang sudah diverifikasi tim, lalu simpan keputusan untuk ringkasan R-1.

Di R-1, [cek kesiapan kasus](docs/kertas-kerja/kisantra-ai.md#pemeriksaan-kesiapan-kasus-di-r-1) untuk menemukan kekurangan bukti, ketidaksesuaian angka dan klaim yang perlu dikonfirmasi sebelum peninjauan.

Di D-1, [susun permintaan data klien](docs/kertas-kerja/kisantra-ai.md#permintaan-data-klien-di-d-1) dari poin SP2DK, bukti dan status penerimaan. Staf bisa meninjau permintaan baru sebelum menambahkannya ke portal serta menyalin draf WhatsApp atau email untuk menindaklanjuti dokumen yang belum lengkap.

Setelah klien mengirim berkas, [periksa unggahan di D-1](docs/kertas-kerja/kisantra-ai.md#pemeriksaan-unggahan-di-d-1). Bandingkan dokumen dengan permintaan, tinjau halaman atau baris sumber, lalu putuskan status penerimaan dan tautan bukti ke poin SP2DK.

Staf dapat mengimpor PDF SP2DK, memeriksa bukti di B, [merekonsiliasi XLSX dan CSV di E-1 dan K-1](docs/kertas-kerja/kisantra-ai.md#rekonsiliasi-cerdas-di-e-1-dan-k-1), menganalisis A-1, [menyusun tanggapan per poin](docs/kertas-kerja/kisantra-ai.md#menyusun-tanggapan-di-t-1), memeriksa argumentasi T-1, dan merangkum R-1. Fitur OpenAI perlu diaktifkan per lingkungan. Lihat [panduan konfigurasi, pratinjau, dan batasan data](docs/kertas-kerja/kisantra-ai.md).

### Notifikasi perangkat untuk review kertas kerja

Staf dapat mengaktifkan Web Push dari menu akun **Notifikasi perangkat ini**. Pada iPhone atau iPad dengan iOS/iPadOS 16.4 ke atas, buka Kisantra dari ikon Layar Utama sebelum memberi izin. Gunakan HTTPS untuk server dan localhost untuk pengembangan.

```bash
php artisan webpush:keys
php artisan queue:work database
```

Skrip deploy menjalankan migrasi dan menyiapkan kunci secara otomatis. Gunakan worker yang sudah berjalan jika ia memproses koneksi dan antrean yang dipakai pengiriman. Web Push mengikuti koneksi antrean aplikasi dan memakai `database` ketika koneksi aplikasi adalah `sync`. Pengaturan `WEBPUSH_QUEUE_CONNECTION` dapat memilih koneksi lain. Gunakan process manager untuk menjaga worker server tetap berjalan.

Kunci disimpan di `storage/app/private/webpush-vapid.json`. Pertahankan file ini antar-deploy, sertakan dalam cadangan rahasia, dan pastikan PHP serta worker dapat membacanya. Untuk beberapa server, gunakan pasangan kunci yang sama dan atur `WEBPUSH_KEY_FILE` ke lokasinya. `WEBPUSH_SUBJECT` dapat diisi alamat kontak, misalnya `mailto:admin@kisantra.com`.

Setelah deploy, buka ulang Kisantra di HP dan aktifkan **Notifikasi perangkat ini** untuk akun staf yang ingin diuji. Di direktori aplikasi pada server, jalankan perintah berikut dengan email akun tersebut.

```bash
php artisan webpush:test 'nama@perusahaan.id'
```

Perintah ini mengirim langsung ke semua perangkat terdaftar milik akun tersebut dan menampilkan jumlah pesan yang diterima layanan push. Periksa notifikasi di HP untuk memastikan pesan tampil. Mengetuk pesan uji membuka dashboard. Notifikasi review tetap menggunakan worker antrean.

---

## Menjalankan Aplikasi

Cara termudah — jalankan semuanya sekaligus (server + antrean + log + Vite):

```bash
composer dev
```

Atau jalankan tiap layanan secara terpisah:

```bash
php artisan serve                    # HTTP server
php artisan queue:listen --tries=1   # pekerja antrean (upload Google Drive, dll.)
php artisan pail                     # tail log langsung
npm run dev                          # Vite (HMR)
php artisan reverb:start             # server WebSocket (untuk chat & notifikasi)
```

Pengujian:

```bash
./vendor/bin/phpunit
```

---

## Struktur Proyek

```
app/
├── Filament/            # Resource, page, widget (panel admin + klien)
│   ├── Resources/       # CRUD: Client, Project, TaxReport, Sop, ...
│   ├── Pages/           # Dashboard, DashboardTaxReport, DailyTask, TaxChat, ...
│   └── Client/Pages/    # Halaman panel klien
├── Livewire/            # Komponen Livewire di dalam view Filament
│   ├── Client/Panel/    # Tab panel klien (/klien)
│   ├── Client/Management/# Tab admin di halaman detail klien
│   ├── DailyTask/ TaxReport/ Dashboard/ ...
├── Models/              # Model Eloquent (Client, Project, TaxReport, DailyTask, ...)
├── Services/            # Logika bisnis (TaxDeadlineService, ChatService, ...)
├── Observers/ Jobs/ Events/
├── Neuron/              # Agen AI (TaxBotAgent)
├── Http/Middleware/     # Termasuk RedirectToProperPanelMiddleware
├── Providers/Filament/  # AdminPanelProvider + ClientPanelProvider
└── Traits/Trackable.php # Helper log aktivitas (user_activities)
database/migrations/     # Skema kumulatif (append-only)
resources/views/         # View Filament & Livewire (Blade)
routes/                  # web.php (Filament), api.php (REST v1), channels.php
```

Detail lengkap pemetaan Livewire ↔ Blade dan konvensi ada di [`FOLDER_STRUCTURE.md`](FOLDER_STRUCTURE.md).

---

## Deployment

Deploy ke produksi berjalan **otomatis** lewat **GitHub Actions** setiap `push` ke `main`:

1. **Gerbang verifikasi** — reproduksi build bersih di runner (composer install + `package:discover` + `npm ci` + `npm run build`) agar lock yang rusak gagal di CI, bukan di server.
2. **Deploy** — hanya bila gerbang hijau: SSH ke server, `git pull`, pasang dependensi, build aset, segarkan cache, dan restart antrean (lihat [`deploy.sh`](deploy.sh)).

Migrasi basis data **dijalankan manual** di server (`php artisan migrate --force`) agar perubahan skema selalu ditinjau.

> **Walkthrough lengkap** (transfer repo ke organization + setup pipeline dari nol, bisa dipakai ulang untuk repo lain): [`docs/PANDUAN-DEPLOY.md`](docs/PANDUAN-DEPLOY.md).

---

## Lisensi

Proyek **internal & proprietary** milik **Kisantra**. Hak cipta dilindungi. Tidak untuk didistribusikan ulang tanpa izin.

<div align="center">
<sub>Dibuat untuk tim Kisantra · Laravel · Filament · Livewire</sub>
</div>
