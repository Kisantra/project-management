# Watchpost 8 · Pratinjau berkas proyek

**Dampak.** Staf membuka persyaratan dokumen dari notifikasi untuk memeriksa berkas yang diunggah. Bila nilai pratinjau berupa array, panel gagal dirender saat menentukan jenis berkas. Karena modal dipasang di banyak halaman staf, kesalahan bisa terjadi sebelum pengguna membuka pratinjau.

## Penyebab

Di `main` pada `d9f1cad`, `viewDocument()` menerima model `SubmittedDocument`, tetapi properti publik `previewingDocument` tidak memiliki tipe. Pembaruan Livewire bisa mengisi properti itu dengan array. Saat `render()` memanggil `getFileType()`, pembacaan `file_path` menghasilkan pesan `Attempt to read property "file_path" on array`. Kode pada baris 641 di versi lama kini berada di baris 684 pada basis perubahan ini.

[GlobalDocumentModal](../../app/Livewire/Projects/Modals/GlobalDocumentModal.php) sekarang menyimpan model `SubmittedDocument` atau `null`. Hook `updatingPreviewingDocument()` menolak pembaruan langsung dan pembaruan subproperti dengan HTTP 422 sebelum Livewire menulis nilai tersebut. Aksi pemilihan berkas tetap memeriksa akses proyek dan kepemilikan berkas pada persyaratan yang dipilih. Menutup pratinjau mengosongkan model dan URL.

## Pengujian

Jalankan `vendor/bin/phpunit tests/Feature/Access/DocumentPreviewTest.php` pada basis data pengujian yang sudah dimigrasi. Keempat pengujian lulus dengan 11 asersi.

| Skenario | Hasil |
|---|---|
| Mengisi pratinjau dengan array | HTTP 422. Kesalahan pembacaan `file_path` tidak muncul lagi. |
| Menulis langsung ke `previewingDocument.file_path` saat pratinjau kosong | HTTP 422 sebelum Livewire mencoba memperbarui nilai kosong. |
| Staf dengan akses proyek terbatas membuka PDF, beralih ke PNG, kembali, lalu menutup pratinjau | Jenis berkas, identitas dokumen, dan status modal sesuai pada setiap permintaan. |
| Berkas milik persyaratan lain | Akses tetap ditolak dengan HTTP 404. |

## Pemeriksaan di browser

Semua gambar diambil di Orca dengan akun dan berkas contoh. Buka **Notifikasi → Lihat dokumen**, lalu klik ikon mata pada bagian **Document History**. Tombol berikutnya membuka berkas kedua. Tombol sebelumnya kembali ke berkas pertama. Menutup pratinjau menampilkan daftar berkas lagi.

| Notifikasi staf | Riwayat dua berkas |
|---|---|
| [![Notifikasi untuk membuka dokumen](notification.png)](notification.png) | [![Berkas pada persyaratan yang sama](documents.png)](documents.png) |

| Berkas pertama | Berkas kedua |
|---|---|
| [![Ringkasan penjualan](preview.png)](preview.png) | [![Rincian penjualan per cabang](next.png)](next.png) |

Tidak ada migrasi atau perubahan hak akses. Setelah rilis, periksa alur yang sama pada panel staf dan pantau apakah ada HTTP 422 saat memilih berkas melalui tombol yang tersedia.
