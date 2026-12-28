# Pencarian, formulir, dan notifikasi di panel

Pada 28 Desember 2026, enam kelompok galat Watchpost dapat diuji ulang di Project Management. Versi dasar `d9f1cad` adalah ujung `main` saat pengujian. Watchpost masih membuka kelompok 6, 35, dan 36. Meskipun kelompok 7, 30, dan 31 sudah berstatus selesai, ketiga pengecualian itu masih dapat terjadi di versi dasar dan setelah menerapkan [PR 27](https://github.com/Kisantra/project-management/pull/27) bersama [PR 29](https://github.com/Kisantra/project-management/pull/29).

Semua jejak mengarah ke rute pembaruan Livewire yang dipakai banyak halaman. Permintaan asli dan tangkapan layar produksi tidak tersedia. Contoh profil klien di bawah dipilih untuk menguji alur kerja staf. Halaman asal kejadian produksi belum diketahui.

## Hasil uji sebelum dan sesudah perbaikan

| Watchpost | Kondisi yang diuji | Hasil awal | Hasil perbaikan |
|---|---|---|---|
| 6 | Kolom pencarian global menerima array | HTTP 500 saat mengisi properti teks | HTTP 422. Teks, teks kosong, dan `null` tetap diterima. |
| 7 | Daftar tindakan infolist berubah tanpa nama infolist | HTTP 500 saat Filament menyiapkan formulir | HTTP 422 untuk perubahan langsung pada daftar tindakan, nama komponen, atau nama infolist. Isian formulir tetap dapat disunting dan disimpan. |
| 30 | Dialog pencarian menerima perintah unggah | HTTP 500 karena dialog tidak memiliki fitur unggah | HTTP 422 sebelum tindakan pertama dijalankan. Unggahan pada tab Dokumen tetap berfungsi. |
| 31 | Livewire menolak snapshot yang kehilangan satu nilai | HTTP 500 | HTTP 419 pada rute pembaruan. Livewire menawarkan untuk memuat ulang halaman. Tindakan tidak diulang secara otomatis. |
| 35 | Salinan lokal templat notifikasi berisi blok Blade yang belum ditutup | Render gagal dengan `unexpected end of file` | Notifikasi memakai templat dari versi paket yang terpasang. Templat lain tidak berubah. |
| 36 | Peramban mengganti koleksi notifikasi dengan daftar berisi angka | HTTP 500 saat Filament menyusun ulang koleksi | HTTP 422 untuk perubahan langsung. Pengiriman melalui sesi, peristiwa, dan Reverb tetap berfungsi. |

Untuk kelompok 35, berkas dari server tidak ada di Git. Pengujian membuat salinan yang sengaja tidak lengkap pada disk sementara. Periksa penyesuaian lokal di `resources/views/vendor/filament-notifications/notification.blade.php` sebelum rilis karena aplikasi akan mengabaikan salinan itu.

## Cara kerja

[PanelUpdates](../app/Support/Ui/PanelUpdates.php) memeriksa pencarian dan notifikasi sebelum Livewire memproses kumpulan komponen. Dengan begitu, permintaan unggah yang salah tujuan tidak menghabiskan notifikasi yang masih menunggu di sesi. Pemeriksaan ini diperlukan lebih awal karena Filament membentuk koleksi sebelum hook pembaruan properti dipanggil.

Untuk infolist, pemeriksaan berjalan setelah Livewire mengenali komponen sebagai halaman Filament. Filament mengatur nama tindakan, komponen, dan infolist secara bersamaan. Pengguna tetap dapat mengubah `mountedInfolistActionsData` melalui formulir.

[Penanganan pengecualian](../app/Exceptions/Handler.php) mempertahankan pemeriksaan integritas Livewire. Hanya `CorruptComponentPayloadException` di rute pembaruan Livewire yang mendapat HTTP 419. Pengecualian yang sama pada rute lain tetap dilaporkan. Pengguna dapat kehilangan isian yang belum disimpan jika memilih memuat ulang halaman.

## Bukti dari Orca

Semua data contoh, berkas CSV, dan koneksi Reverb berada di lingkungan lokal.

| Pencarian dua klien | Profil setelah alamat email diubah |
|---|---|
| [![Hasil pencarian Senja](screenshots/watchpost-pencarian.png)](screenshots/watchpost-pencarian.png) | [![Konfirmasi profil tersimpan](screenshots/watchpost-notifikasi.png)](screenshots/watchpost-notifikasi.png) |

| Notifikasi langsung pada tab Dokumen | Unggahan CSV pada kolom berkas |
|---|---|
| [![Notifikasi masuk melalui Reverb](screenshots/watchpost-siaran.png)](screenshots/watchpost-siaran.png) | [![Unggahan selesai](screenshots/watchpost-unggahan.png)](screenshots/watchpost-unggahan.png) |

Setelah notifikasi ditutup, berkas disimpan satu kali. Tab Dokumen menampilkan satu dokumen valid setelah halaman dimuat ulang. Isi berkas di disk sama persis dengan CSV yang dipilih.

## Pengujian ulang

Gunakan basis data MySQL khusus pengujian yang sudah dimigrasikan. Jalankan dari akar proyek.

```sh
vendor/bin/phpunit --filter 'PanelUpdatesTest|PanelStateTest|FilamentNotificationTest'
vendor/bin/phpunit
npm run build
```

Seluruh 20 pengujian khusus lulus dengan 31 asersi. Suite lengkap lulus dengan 528 pengujian dan 4.849 asersi. Build Vite juga berhasil. Setelah rilis, periksa pencarian, penyimpanan profil, notifikasi, dan unggahan dengan akun uji. Pantau HTTP 419 dan 422 pada penggunaan normal serta kemunculan ulang galat 500. Catat halaman dan tindakan yang mendahului galat tanpa menyalin isian pengguna atau snapshot.
