# Watchpost 5 · Aplikasi tetap berjalan saat kredensial siaran belum lengkap

**Dampak.** Saat koneksi aktif memakai Reverb atau Pusher tanpa kunci aplikasi, Laravel gagal memuat rute kanal. Pengguna bahkan tidak bisa masuk. Perintah Artisan untuk memperbaiki konfigurasi ikut gagal.

## Penyebab dan perbaikan

Saat mendaftarkan kanal privat pertama di `routes/channels.php`, Laravel langsung membuat klien Pusher. Reverb juga menggunakan klien ini. Jika kunci bernilai `null`, konstruktor berhenti dengan `TypeError`. Pada `main` di `d9f1cad`, permintaan lokal ke `/login` menghasilkan HTTP 500 dan `php artisan --version` keluar dengan kode 1.

[BroadcastServiceProvider](../../app/Providers/BroadcastServiceProvider.php) memeriksa `key`, `secret`, dan `app_id` sebelum memuat kanal. Perilakunya bergantung pada bagian yang belum siap.

| Kondisi | Layanan siaran | Panel staf dan klien |
|---|---|---|
| Kredensial server kosong atau tidak ada | [UnconfiguredBroadcaster](../../app/Broadcasting/UnconfiguredBroadcaster.php) menolak otorisasi kanal privat dengan HTTP 403. Setiap siaran yang dilewati menghasilkan peringatan berisi nama koneksi dan kolom yang kurang. | Login berfungsi. Pesan tersimpan. Tombol **Perbarui pesan** memuat balasan tanpa menghapus draf. |
| Hanya kunci publik Echo yang kosong | Server tetap dapat mengirim siaran. | Filament tidak memulai Echo. Tombol **Perbarui pesan** tetap tersedia. |
| Konfigurasi lengkap | Laravel tetap memakai koneksi dan aturan akses kanal semula. | Chat dan notifikasi kembali diterima langsung setelah halaman dimuat ulang. |

Pesan dan notifikasi yang disimpan di basis data tetap bisa dibaca. **Siaran yang dilewati tidak diputar ulang.** Kegagalan jaringan pada koneksi yang kredensialnya lengkap tetap diteruskan oleh Laravel. Perubahan ini tidak mengubah konfigurasi proksi.

## Pemeriksaan lokal

Gunakan basis data pengujian yang sudah dimigrasi dan dependensi dari kedua berkas lock. Jalankan `vendor/bin/phpunit tests/Feature/Access/BroadcastingTest.php`. Sebelas pengujian lulus dengan 27 asersi.

1. Di lingkungan lokal, pilih `BROADCAST_DRIVER=reverb` dan kosongkan `REVERB_APP_KEY`. Jalankan `php artisan config:cache` lalu `php artisan --version`. Keduanya berhasil dan `/login` merespons HTTP 200.
2. Masuk sebagai staf, buka **Live Chat**, lalu kirim pesan. Masukkan balasan dari akun kedua. Tekan **Perbarui pesan** dan pastikan balasan muncul. Ulangi di **Portal Klien** sambil menyimpan draf di kotak pesan.
3. Pulihkan kredensial. Bangun ulang cache konfigurasi, mulai ulang worker yang membaca konfigurasi lama, lalu muat ulang halaman. Uji kanal privat pengguna dan percakapan. Pesan serta notifikasi baru diterima tanpa menekan tombol.

Semua gambar diambil di Orca dengan akun dan data contoh.

| Live Chat staf saat siaran tidak tersedia | Chat di Portal Klien |
|---|---|
| [![Riwayat dan tombol perbarui di panel staf](chat.png)](chat.png) | [![Percakapan yang sama di Portal Klien](portal.png)](portal.png) |

### Setelah Reverb aktif kembali

[![Balasan baru dan notifikasi Lampiran diterima masuk langsung](live.png)](live.png)

## Pemeriksaan setelah rilis

Cari peringatan `Broadcast skipped due to incomplete configuration.` di log aplikasi. Periksa `REVERB_APP_KEY`, `REVERB_APP_SECRET`, dan `REVERB_APP_ID` atau padanannya dengan awalan `PUSHER_`. Untuk browser, periksa `VITE_REVERB_APP_KEY` serta host, skema, dan port publik. Simpan rahasia aplikasi hanya di server. Setelah koreksi, perbarui cache konfigurasi dan mulai ulang proses terkait. Pastikan pengguna yang berbeda tidak bisa berlangganan kanal privat satu sama lain.
