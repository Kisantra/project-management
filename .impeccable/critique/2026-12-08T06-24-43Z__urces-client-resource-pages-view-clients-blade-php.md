---
target: Detail klien internal sebelum redesain
total_score: 22
p0_count: 1
p1_count: 3
timestamp: 2026-12-08T06-24-43Z
slug: urces-client-resource-pages-view-clients-blade-php
---
# Penilaian halaman detail klien

Dua penilai memeriksa versi sebelum redesain secara independen. Penilai pertama mengamati hierarki visual dan alur kerja staf. Penilai kedua menguji dengan keyboard, memeriksa struktur halaman, menjalankan detektor Impeccable, dan mengukur kontras. Pemeriksaan menggunakan dua klien sintetis, satu badan dan satu pribadi.

## Temuan utama

Pada layar desktop 1440 × 900, judul bagian pajak baru muncul sekitar 1.117 piksel dari atas halaman. Pada ponsel 390 × 844, bagian itu mulai sekitar 1.469 piksel. Di kedua ukuran, staf harus melewati nama klien kedua, tombol edit kedua, grafik donat, dan empat indikator sebelum dapat memeriksa NPWP. Ciri khas Kisantra sudah terlihat di navigasi aplikasi. Panel profil lama memberi bobot visual terbesar pada kelengkapan data.

| Prioritas | Pengalaman sebelum perubahan | Perubahan yang diterapkan |
| --- | --- | --- |
| P0 | Pengguna keyboard tidak dapat membuka kartu proyek atau memilih berkas kontrak. | Judul proyek menjadi tautan. Input berkas dapat menerima fokus dan membuka pemilih berkas. Detail komunikasi memakai tombol. |
| P1 | NPWP dan kontak memerlukan banyak guliran. | Satu header untuk identitas dan tindakan. Data pajak dan kontak mengawali profil. |
| P1 | Profil yang masih memiliki data kosong sudah bisa bertuliskan “Lengkap” mulai 80%. | Ringkasan menampilkan jumlah terisi, penyebut yang sesuai untuk klien, dan persentase. Membuka rincian menampilkan data yang masih kurang per bagian. |
| P1 | Kontras 16 elemen pada tab Identitas sekitar 3,1 banding 1. Beberapa tulisan jingga lebih rendah lagi. | Label memakai warna teks sekunder tema Kisantra. Grafik berwarna dan tulisan di atas bidang jingga diganti dengan ringkasan teks dan indikator tunggal. |
| P2 | Di ponsel hanya empat tab terlihat utuh. Pilihan tab tidak diumumkan ke pembaca layar. Tautan dengan nama tab tak dikenal membuka panel kosong. | Menu Bagian klien menampilkan sembilan pilihan. Pemilihan tab memiliki status semantik, mendukung keyboard dan riwayat browser, serta kembali ke Identitas jika tab tidak dikenal. |

## Skor heuristik sebelum redesain

| Aspek | Skor dari 4 | Dasar penilaian |
| --- | ---: | --- |
| Status sistem | 2 | Label kelengkapan dapat bertentangan dengan daftar kekurangan. |
| Kesesuaian dengan pekerjaan staf | 3 | NPWP dan PKP mudah dikenali. Sebagian istilah navigasi bercampur bahasa. |
| Kendali pengguna | 3 | Ada jalur kembali ke daftar dan tautan ke bagian tertentu. |
| Konsistensi | 2 | Dua tombol edit serta warna dan pola kartu yang berbeda. |
| Pencegahan kesalahan | 2 | Label lengkap terlalu dini berpotensi membuat staf melewatkan data kosong. |
| Kemudahan mengenali informasi | 3 | Label bidang dan nama data yang kosong membantu pencarian. |
| Efisiensi | 2 | Nilai pajak dan kontak tertutup oleh ringkasan yang panjang. |
| Kesederhanaan visual | 1 | Nama, aksi edit, indikator, dan bingkai kartu berulang. |
| Pemulihan kesalahan | 2 | Tombol salin dapat menampilkan centang sebelum clipboard berhasil. |
| Bantuan kontekstual | 2 | Ada rincian yang perlu diisi, tetapi beberapa nama berbeda dari label bidang. |
| **Total awal** | **22/40** | Penilaian ini mengukur kedua profil contoh sebelum perubahan. |

## Pemeriksaan desain

Pemindaian kode menemukan 26 tanda untuk ditinjau pada template halaman, sembilan tab, dan tiga komponen bersama. Rinciannya adalah 14 ukuran teks, 11 penggunaan warna, dan satu garis aksen pada catatan komunikasi. Pemeriksaan browser menemukan masalah kontras yang luput dari pemindaian kode. Saran otomatis untuk menambah keluarga font dikesampingkan karena Manrope memang dipakai di seluruh aplikasi.

Seorang staf pajak perlu menemukan NPWP dan menghubungi klien. Pengguna keyboard juga perlu bisa berpindah bagian, mencapai data yang dituju, serta membuka pemilih berkas. Pengujian ulang mencakup ketiga alur tersebut. Pengelompokan legal, pajak, dan penanggung jawab tetap digunakan, begitu pula perhitungan yang mengecualikan isian yang tidak relevan bagi klien pribadi.

## Hasil implementasi

Pada profil uji yang sama, bagian pajak kini mulai sekitar 298 piksel dari atas halaman di desktop dan 299 piksel di ponsel. Kontak utama terlihat di sampingnya di desktop dan mulai sekitar 602 piksel di ponsel. Pengujian browser mencakup sembilan tab, penggantian klien, tombol Kembali, muat ulang, tab tidak dikenal, mode terang dan gelap, salin NPWP, serta buka dan tutup detail komunikasi. Penilaian heuristik kedua setelah redesain belum dilakukan.
