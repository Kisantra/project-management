# Pencarian dan notifikasi di panel

Watchpost 6 dan 36 mencatat dua kegagalan saat Livewire memproses perubahan dari peramban. Pada versi `d9f1cad`, kedua kasus menghasilkan HTTP 500. Pengujian memakai data contoh dan bentuk masukan yang sesuai dengan pesan galat. Halaman asal dan tindakan pengguna pada kejadian produksi belum diketahui.

| Fitur | Penyebab | Perilaku setelah perbaikan |
|---|---|---|
| Pencarian global | Livewire mencoba mengisi properti teks `search` dengan array. | Kolom bawaan dan dialog pencarian menerima teks, teks kosong, atau `null`. Perubahan bertingkat dan nilai bertipe lain mendapat HTTP 422. |
| Notifikasi Filament | Saat menyusun ulang koleksi, Filament menerima angka sebagai salah satu notifikasi. | Peramban tidak bisa langsung mengganti koleksi atau anggotanya. Pengiriman, penerimaan siaran, dan penutupan notifikasi tetap melalui peristiwa dan metode Filament. |

## Mengapa pemeriksaan dilakukan di awal

Livewire menyusun ulang koleksi sebelum memanggil hook `updating`. Pada tahap itu Filament sudah bisa gagal. [PanelUpdates](../app/Support/Ui/PanelUpdates.php) memeriksa perubahan untuk komponen terkait saat menerima permintaan, sebelum menjalankan tindakan pertama. Jika satu perubahan tidak valid, seluruh permintaan mendapat HTTP 422. Notifikasi yang masih menunggu di sesi tetap tersedia.

Pemeriksaan ini mempertahankan isi snapshot asli. Livewire tetap memeriksa integritas snapshot dan middleware tetap memeriksa akses ruang kerja. Komponen lain boleh memakai nama properti yang sama.

## Verifikasi

Jalankan `vendor/bin/phpunit tests/Feature/Ui/PanelUpdatesTest.php` pada basis data uji yang sudah dimigrasikan. Sepuluh pengujian mencakup kedua kasus, perubahan bertingkat, beberapa komponen dalam satu permintaan, properti bernama sama pada komponen lain, pencarian klien, dan penutupan notifikasi.

Pada pengujian lokal di Orca, pencarian “Lentera” menampilkan dua klien contoh yang bisa dibuka.

![Hasil pencarian dua klien contoh](screenshots/watchpost-pencarian.png)

Setelah membuka salah satu hasil, mengubah alamat email contoh, dan memilih **Simpan perubahan**, panel menampilkan **Profil klien tersimpan**.

![Notifikasi setelah profil klien tersimpan](screenshots/watchpost-notifikasi.png)

Setelah rilis, periksa pencarian dan notifikasi pada akun uji. Pantau Watchpost 6 dan 36 serta respons HTTP 422 saat alur biasa dijalankan. Bila permintaan sah mendapat 422, catat halaman dan tindakannya tanpa menyertakan isi formulir atau snapshot.
