# Kisantra AI untuk kertas kerja

## Impor SP2DK dari PDF

1. Di **Detail Proyek → Kertas Kerja**, pilih **Impor SP2DK**. Gunakan satu surat untuk satu tahun pajak beserta lampirannya. Batas unggahan 10 MB, 20 halaman dan 25 poin. PDF harus dapat dibuka tanpa kata sandi.
2. Cek nama wajib pajak dan kelengkapan halaman. Unggahan awal hanya membuat draf pada server aplikasi. **Analisis dengan OpenAI** mengirim seluruh PDF termasuk gambar, identitas dan nominal ke OpenAI. Pastikan Anda berwenang membagikan dokumen. Nama berkas diganti menjadi `surat.pdf`.
3. Bandingkan nomor, tanggal, tahun pajak dan ringkasan dengan dokumen. Gunakan pemilih bagian untuk membuka tiap poin. Tombol halaman pertanyaan dan lampiran menampilkan halaman fisik PDF. Di ponsel, gunakan **Lihat PDF** dan **Lihat isian**.
4. Periksa setiap kutipan, jenis nilai, angka, tabel dan usulan analisis. Koreksi teks dan hapus baris yang keliru. Kosongkan nominal jika surat tidak mencantumkannya. Angka nol tetap disimpan sebagai nol. Pilih **Tambah poin yang terlewat** di ringkasan jika diperlukan.
5. Tinjau lembar tujuan, centang pernyataan pemeriksaan, lalu pilih **Simpan ke kertas kerja**. Menutup modal mempertahankan draf selama halaman proyek masih terbuka dan draf belum kedaluwarsa. **Buang draf** menghapus PDF sementara dan hasil ekstraksi. Permintaan yang sudah terkirim tidak dapat ditarik kembali.

![Tinjauan SP2DK dengan data simulasi](../screenshots/kisantra-ai-sp2dk.png)

| Lembar | Hasil setelah konfirmasi |
| --- | --- |
| A-1 | Ringkasan surat, poin, kutipan dan halaman sumber, rincian tabel, fakta, dugaan penyebab, risiko, langkah uji dan dokumen yang dibutuhkan. |
| B | PDF asli sebagai satu bukti yang tertaut ke semua poin baru. |
| T-1 | Opsional, aktif sejak awal. Status **Dalam kajian** dan catatan internal berisi langkah pemeriksaan. |
| X-1 | Opsional, aktif sejak awal. Poin risiko tanpa penetapan eksposur, probabilitas, atau rekomendasi. |
| D-1 | Opsional, perlu dipilih secara eksplisit. Nama dokumen yang sama digabung dalam satu grup. Daftar ini bisa dilihat klien di portal. |

Poin baru ditambahkan setelah poin lama. Tahun pajak lembar draf A-1, B, T-1 atau X-1 yang masih kosong dapat mengikuti surat. Periksa tahun grup D-1 yang sudah ada. Impor dibatalkan jika lembar tujuan terkunci, sudah berisi data tahun lain, atau berubah selama peninjauan. PDF atau nomor surat yang pernah diimpor pada proyek yang sama tidak dapat diimpor ulang.

Gunakan [PDF simulasi dua halaman](contoh-sp2dk.pdf) untuk menguji [petunjuk ekstraksi](../../resources/ai/working-papers/sp2dk.md). Hasil yang diharapkan adalah dua poin tahun pajak 2023, selisih DPP Rp150.000.000 dari tabel hasil pindai dan poin PPh 23 tanpa nominal. Pemeriksaan otomatis hanya memvalidasi format dan rentang nomor halaman. Tetap cocokkan seluruh isi hasil dengan dokumen asli.

## Pemeriksaan bukti di B

1. Buka **Kertas Kerja → B · Daftar bukti** yang masih dapat diedit. Pastikan A-1 untuk tahun pajak yang sama sudah memiliki poin. Gunakan **Tambah bukti** untuk mengunggah berkas atau memilih dokumen yang sudah diterima.
2. Klik **Analisis bukti**, pilih satu poin DJP dan centang hingga lima berkas. Dokumen yang belum tertaut juga bisa dipilih. **Periksa pilihan** memeriksa lampiran di server aplikasi.
3. Periksa data yang ditampilkan. **Analisis dengan OpenAI** mengirim pertanyaan, judul, nomor poin, tahun pajak, jenis nilai, nominal, kode dan asal bukti, PDF lengkap serta isi tabel terpilih. Data ini dapat memuat identitas klien. Pastikan pengiriman diizinkan. Nama asli berkas diganti kode indeks. Menutup panel tidak membatalkan permintaan yang sudah dikirim.
4. Klik rujukan di samping temuan atau pilih rujukan dari daftar **Periksa sumber**. Di ponsel gunakan tab **Sumber**. Untuk PDF, halaman yang dirujuk langsung tampil bersama kutipan AI. Untuk tabel, periksa nilai sel pada baris asli.
5. Centang hanya nominal yang ingin diperhitungkan satu kali. Aplikasi menggunakan aritmetika desimal untuk menjumlahkan pilihan dan menguranginya dari nominal DJP. Jika nilai DJP kosong, aplikasi hanya menampilkan pemeriksaan isi. Berkas asal DJP dipakai sebagai pembanding. Sisa selisih merupakan simulasi dan tidak mengubah nilai DJP, sikap T-1 atau eksposur X-1.
6. Klik **Siapkan catatan**. Edit tambahan untuk setiap berkas, batalkan pilihan yang tidak diperlukan, lalu konfirmasi dan klik **Simpan catatan ke B**. Catatan ditambahkan setelah keterangan lama dan bukti terpilih ditautkan ke poin. Aplikasi membatalkan penyimpanan jika ada konflik versi atau perubahan berkas.

![Pemeriksaan bukti simulasi dan rujukan transaksi](../screenshots/kisantra-ai-bukti.png)

Gunakan **+** dan **−** untuk mengubah ukuran halaman. Tekan angka persentase untuk kembali ke lebar panel. **Buka PDF** membuka dokumen asli pada halaman terkait di tab baru. Pada PDF hasil pindai, bandingkan angka langsung dengan gambar halaman. Pratinjau dibuat di server aplikasi tanpa mengirim ulang berkas ke OpenAI.

![Halaman 2 dari B-1 dan kutipan angka pada surat simulasi](../screenshots/kisantra-ai-bukti-sumber.png)

Untuk latihan, gunakan [surat simulasi](contoh-sp2dk.pdf) dan [berita acara simulasi](contoh-bukti-sp2dk.pdf). Pada proyek latihan pemeriksaan bukti, daftar retur juga memuat Rp35.000.000. Jika staf memilih nilai INV-118 sebesar Rp100.000.000 dan retur sebesar Rp35.000.000 dari selisih Rp150.000.000, aplikasi menampilkan sisa Rp15.000.000. Kedua transaksi masih perlu dikonfirmasi pada dokumen pembanding.

### Cakupan pemeriksaan

- Gabungan maksimal 10 MB dan 20 halaman PDF. Tabel harus berformat XLSX atau CSV UTF-8 dengan pemisah koma atau titik koma. Untuk XLSX, aplikasi membaca nilai sel pada lembar terlihat, termasuk baris dan kolom tersembunyi. Gambar di lembar tidak dianalisis dan rumus tidak dijalankan. Pastikan hasil rumus di Excel sudah diperbarui sebelum mengunggah.
- Maksimal 1.000 baris berisi data per berkas tabel dalam 10.000 baris pertama tiap lembar, sampai kolom AZ, dan maksimal 120.000 byte data tabel terstruktur untuk satu pemeriksaan. Gunakan potongan transaksi relevan jika melebihi batas.
- [Panduan analisis bukti](../../resources/ai/working-papers/evidence.md) meminta hingga 16 temuan prioritas. Aplikasi memeriksa apakah setiap rujukan menunjuk halaman atau baris yang tersedia dan semua dokumen terwakili. Untuk PDF dengan lapisan teks, aplikasi mencocokkan kutipan dan mengecek apakah nominal ada di halaman. Pada hasil pindai tanpa teks, staf harus memeriksa kutipan dan nominal secara visual. Kemunculan angka belum membuktikan relevansi atau kebenaran transaksi.
- Hasil sementara disimpan terenkripsi di cache selama 20 menit. Akses kerja diperiksa ulang sebelum pemrosesan dan penyimpanan. Gunakan kembali panel di lembar yang sama tanpa memuat ulang halaman. Catatan yang sudah dikonfirmasi mengikuti aturan penyimpanan lembar B.

## Rekonsiliasi cerdas di E-1 dan K-1

Pada lembar yang dapat diedit, pilih **Rekonsiliasi cerdas**. Siapkan dua kelompok berkas dengan tahun pajak, satuan, dan dasar nilai yang sebanding. Pisahkan baris subtotal dan total dari transaksi agar nilainya tidak dijumlahkan dua kali.

| Lembar | Sumber A | Sumber B | Hasil yang ditambahkan |
| --- | --- | --- | --- |
| E-1 | Buku besar atau rekap penjualan | DPP pembanding, misalnya daftar faktur keluaran | Nilai tiap sumber pada masa pencatatannya sendiri |
| K-1 | Laporan keuangan | SPT Tahunan | Nilai per nama pos. Huruf besar dan spasi berlebih diabaikan |

1. Unggah XLSX atau CSV UTF-8 dengan pemisah koma atau titik koma. Pilih **Periksa kolom**. Tiap sisi menerima hingga empat berkas, maksimal 10 MB per berkas. Batas gabungan adalah 20 MB, 16 tabel dan 10.000 baris termasuk judul. Gunakan kolom A sampai AZ. Lembar Excel tersembunyi dilewati. Simpan hasil rumus sebagai nilai jika hasilnya belum tersimpan di Excel.
2. Periksa baris judul dan contoh isi setiap tabel. Matikan **Gunakan tabel** untuk ringkasan yang tidak perlu dihitung. Pastikan nilai utama dan pengurang sudah benar, misalnya kredit dikurangi debit. Pada E-1 pilih tanggal atau masa dan nomor transaksi atau lawan transaksi. Pada K-1 pilih nama pos dan nilai.
3. **Petakan dengan AI** bersifat opsional. OpenAI menerima kode lembar, sisi dan judul kolom dari seluruh tabel yang digunakan. Periksa dahulu bahwa baris judul tidak berisi identitas atau isi transaksi. Koreksi pilihan yang keliru sebelum memilih **Cocokkan data**.
4. Cari nomor, pihak atau pos. Buka baris untuk melihat berkas, nama tabel, nomor baris dan nilai aslinya. E-1 mencocokkan nomor dengan mengabaikan kapitalisasi, spasi, titik, garis miring, dan tanda hubung. Tanpa nomor, kesamaan tanggal lengkap, pihak, dan nominal hanya menghasilkan kandidat untuk diperiksa. Bila satu nomor muncul beberapa kali, cek apakah itu duplikat atau rincian transaksi yang sah. Gabungkan rincian yang sah di sumber sebelum mengimpor kembali.
5. **Analisis selisih** mengirim ringkasan pola, jumlah, contoh masa dan arah selisih ke OpenAI. Nama pihak, nomor dokumen, nama berkas dan nominal transaksi tidak disertakan. Periksa dugaan dan langkah uji dari AI terhadap dokumen asli. Perhitungan dan pencocokan dilakukan di server aplikasi.
6. Kecualikan hanya baris yang sudah diperiksa. Baris tidak valid dan indikasi duplikat menghalangi penyimpanan. **Unduh CSV** menyimpan rincian semua hasil termasuk baris yang dikecualikan. Unduh sebelum menyimpan jika perlu menelusuri setiap baris sumber di kemudian hari.
7. Pilih **Tinjau E-1** atau **Tinjau K-1**. Selisih sumber adalah total A dikurangi total B setelah pengecualian. Selisih yang masuk ke lembar hanya dihitung dari baris baru dengan kedua nilai tersedia. Angka yang tidak ditemukan tetap kosong. Masa atau pos yang sudah ada dilewati seluruhnya. Konfirmasikan hasil sebelum menyimpan. Penyebab dan klasifikasi selisih tetap ditentukan staf.

Draf disimpan terenkripsi di cache selama 30 menit sejak pemrosesan. Perubahan versi lembar membatalkan draf. Pemetaan manual dan perhitungan tetap bisa digunakan jika permintaan AI gagal. Lembar menyimpan angka, sumber dan catatan ringkas. Unggahan rekonsiliasi tidak didaftarkan sebagai bukti di B.

Di lingkungan lokal, pilih **Coba data simulasi** pada E-1 lalu **Cocokkan data**. Buka INV-122 dan bandingkan baris 6 dengan 7 di Buku besar.csv. Kecualikan baris 7 untuk melihat selisih turun dari Rp27.000.000 ke Rp15.000.000. Di K-1, selisih seluruh sumber Rp45.500.000 mencakup dua pos satu sisi. Tiga pos dengan kedua nilai menghasilkan selisih Rp30.000.000. Menyimpan simulasi akan mengisi lembar proyek yang sedang terbuka.

![Saran pemeriksaan rekonsiliasi E-1 dengan data simulasi](../screenshots/kisantra-ai-rekonsiliasi.png)

## Menyusun tanggapan di T-1

1. Buka T-1 yang masih bisa diedit. Jika daftar tanggapan kosong, tarik poin dari A-1 untuk tahun pajak yang sama. Di **Tanggapan per poin**, klik **Susun tanggapan dengan AI**. Argumentasi boleh kosong.
2. Pilih satu poin DJP. Periksa fakta, asumsi, kebutuhan data, sikap kantor, dan argumentasi sebelumnya. Centang keterangan bukti B yang relevan. Bukti harus sudah tertaut ke poin dan memiliki keterangan. Simpan hasil pemeriksaan bukti di B dahulu bila perlu.
3. Isi nominal per bukti hanya jika nilai tersebut sudah dipadankan ke poin DJP. Hitung satu transaksi sekali walau didukung beberapa bukti. Biarkan nominal kosong jika bukti hanya memberi konteks atau merupakan surat pertanyaan. Staf perlu memeriksa kecocokan jenis nilai, transaksi, dan periode.
4. Pilih masa E-1 dan pos K-1 yang berkaitan. Selisih dan klasifikasi dari lembar ini membantu menjelaskan persoalan. Aplikasi hanya mengurangi nilai DJP dengan nominal bukti yang dikonfirmasi staf. Sisa yang belum dipadankan tidak menentukan nilai diakui atau potensi pajak. Jika nominal bukti belum diisi, sisa tidak dihitung.
5. Klik **Periksa sumber**. Tinjau data yang akan dibagikan, buka setiap rujukan dan pastikan pengiriman diizinkan. Pada ponsel gunakan tab **Sumber**. Setelah konfirmasi, klik **Susun dengan AI**.
6. Periksa dan edit argumentasi untuk DJP. Klik kode sumber di tiap bagian untuk membaca catatan pendukung. **Salin redaksi** menyalin teks argumentasi terbaru saja. Tinjau pula analisis, kekurangan bukti, dan catatan internal. Bila dipilih, ketiganya dapat diedit dan ditambahkan ke akhir catatan internal yang sudah ada.
7. Konfirmasikan pemeriksaan dan pilih **Simpan ke T-1**. Penggantian argumentasi lama memerlukan konfirmasi tersendiri. Sikap, nilai yang diakui, dasar hukum dan poin lain tetap utuh. Aplikasi tidak mengirim tanggapan ke DJP.

![Draf tanggapan T-1 dan rujukan dari data simulasi](../screenshots/kisantra-ai-draf-tanggapan.png)

### Sumber dan batasan

- Aplikasi menggunakan lembar aktif atau revisi yang ditampilkan dari proyek dan tahun pajak yang sama. Pilih hingga 24 sumber tambahan. Keterangan B dan catatan rekonsiliasi adalah teks yang tersimpan. Fitur ini tidak membaca ulang berkas asli.
- OpenAI menerima data A-1, sikap kantor, argumentasi yang sudah tersimpan, tahun, nilai DJP dan nilai diakui jika tersedia, sumber pilihan, serta hasil perhitungan. Kolom catatan internal dan dasar hukum T-1 tidak disertakan. Periksa juga informasi sensitif yang mungkin masih ada dalam teks bebas.
- Aplikasi memeriksa kode rujukan dan mengganti penanda angka dengan hasil perhitungan server. Peninjau tetap harus memeriksa kecocokan klaim dengan bukti dan kesesuaian penempatan setiap angka. [Panduan draf](../../resources/ai/working-papers/response_draft.md) digunakan bersama panduan Finance.
- Draf AI disimpan terenkripsi di cache selama 20 menit. Perubahan versi sumber membatalkan draf. Ubah sumber untuk mengulang pemilihan. Permintaan yang sudah terkirim tidak dapat ditarik kembali. Batas penyusunan adalah empat permintaan per menit per pengguna.

## Analisis risiko dan simulasi di X-1

Gunakan **X-1 → Analisis risiko** pada draf atau lembar yang dikembalikan. Satu analisis membahas satu poin A-1 dari proyek dan tahun pajak yang sama. Risiko mandiri tetap dapat dicatat lewat **Tambah risiko**.

1. Pilih poin dan periksa pertanyaan DJP serta posisi kantor di T-1 bila ada. Bila angkanya berubah, konfirmasikan kembali tanggapan di T-1. Keterangan B yang tertaut ke poin dipilih pada awalnya. Hapus pilihan yang tidak relevan. Pilih permintaan terbuka di D-1, masa E-1 atau pos K-1 bila berkaitan.
2. Isi nominal B hanya untuk transaksi yang sudah dipadankan oleh tim, satu kali per transaksi. Surat DJP dan keterangan tanpa lampiran tidak mengurangi selisih. Misalnya, dari DPP Rp150 juta, bagian Rp100 juta dan Rp35 juta menyisakan Rp15 juta untuk ditelusuri. Sisa ini tidak otomatis menjadi pokok pajak.
3. Klik **Periksa sumber**. Pratinjau menampilkan teks dan angka yang akan dikirim ke OpenAI. Periksa data sensitif dalam catatan bebas sebelum memberi konfirmasi. Dokumen asli, catatan internal T-1, angka simulasi S-1, dan risiko lama X-1 tetap di aplikasi.
4. Klik **Analisis dengan AI**. Periksa alasan, celah bukti, dan langkah berikutnya. Klik kode rujukan untuk melihat kutipan dalam konteks. Aplikasi mencocokkan kutipan dengan catatan sumber. Periksa berkas asli lewat tautan di B untuk memeriksa akurasi catatan. Tingkat risiko dan peluang bertahan merupakan usulan kualitatif.
5. Buka **Simulasi & tinjau**. Bandingkan skenario optimistis, moderat, dan pesimistis. Pilih perhitungan S-1 yang cocok atau isi sendiri pokok dan sanksi yang sudah diperiksa. Kosongkan kedua kolom bila belum diketahui. Masukkan nol hanya bila sudah dipastikan. Aplikasi menjumlahkan pokok dan sanksi tanpa meminta model menentukan tarif atau nominal.
6. Tinjau peluang dan rekomendasi. Pilih satu skenario untuk mengisi X-1 atau pertahankan nominal yang ada. Untuk poin dengan risiko lama, pilih baris dan konfirmasikan pembaruan. Periksa kembali lalu klik **Simpan ke X-1**. R-1 yang terhubung dan masih dapat disunting menjumlahkan risiko dengan kedua nominal terisi. Skenario alternatif tidak dijumlahkan.

**Catatan penilaian** menyimpan usulan AI, kutipan dan semua simulasi lengkap pada saat ditinjau. Tabel X-1 menampilkan keputusan terkini tim. Mengganti tautan poin atau menghapus baris juga menghapus catatan pada draf tersebut. Revisi yang sudah diajukan tetap memiliki salinan sendiri. Bila sumber berubah atau hasil sementara melewati 20 menit, muat ulang dan tinjau kembali sebelum menyimpan.

![Contoh penilaian X-1 dengan angka simulasi dan kutipan sumber](../screenshots/kisantra-ai-risiko.png)

## Pemeriksaan kesiapan kasus di R-1

Buka **R-1 → Cek kesiapan kasus** pada draf yang dapat diedit. Pemeriksaan awal berjalan di server aplikasi dan tidak memanggil OpenAI. Mulai dari filter **Prioritas**, buka setiap poin, lalu periksa temuan tingkat kasus di bagian bawah tampilan **Semua**.

| Lembar | Pemeriksaan aplikasi |
| --- | --- |
| A-1 | Pertanyaan, fakta, jenis nilai, asumsi, dan kebutuhan data yang masih tercatat. |
| B | Tautan ke poin, keberadaan referensi berkas dan keterangan bukti pendukung. Dokumen dari DJP ditandai terpisah jika hanya itu yang tertaut. |
| T-1 | Ketersediaan baris dan argumentasi, sikap dalam kajian, serta konsistensi nilai DJP, jenis nilai dan posisi kantor. |
| X-1 | Keterkaitan risiko jika lembar terhubung dan kelengkapan nominal pokok serta sanksi. Nilai nol dibedakan dari angka yang belum diisi. |
| E-1 dan K-1 | Masa atau pos dengan nilai satu sisi atau selisih yang belum terurai. Ditampilkan di tingkat kasus tanpa mengaitkannya otomatis ke poin tertentu. |

Aplikasi mengikuti pilihan sumber R-1 untuk penjelasan, tanggapan dan risiko. Lembar pelengkap diambil dari proyek dan tahun pajak yang sama. Lembar yang terkunci memakai revisi yang ditampilkan. Daftar **Lembar sumber** juga menunjukkan sumber yang tidak terhubung. Pemeriksaan tautan tidak memastikan isi berkas benar atau dapat dibuka.

### Menelaah isi dengan AI

1. Klik **Tinjau dengan AI**, pilih satu sampai 25 poin, lalu buka judul tiap poin untuk melihat teks yang akan dibagikan. Teks meliputi pertanyaan dan catatan penjelasan, keterangan bukti pendukung, sikap dan argumentasi. Nama berkas, berkas asli, kolom angka terstruktur, catatan internal T-1, keputusan pimpinan dan rincian X-1, E-1 serta K-1 tetap di aplikasi. Teks bebas bisa memuat data sensitif.
2. Konfirmasikan izin berbagi lalu pilih **Analisis dengan AI**. AI menelusuri pernyataan yang tidak sejalan, dukungan yang belum cukup, dan bagian pertanyaan yang terlewat. Aplikasi memeriksa keberadaan setiap kutipan pada sumber poin terpilih. Perbedaan antarsumber harus menyertakan setidaknya dua sumber berbeda.
3. Gunakan filter **Saran AI** untuk menelaah kutipan dan langkah uji. **Salin tindak lanjut** menyalin daftar internal sesuai filter. Gunakan **Semua** untuk menyertakan temuan tingkat kasus. Di ponsel, buka tab **Lembar sumber** untuk tautan perbaikan.
4. Setelah memperbarui data, pilih **Periksa ulang data**. Hasil AI disimpan terenkripsi di cache selama 20 menit dan dibatalkan jika sumber berubah. Batas pemanggilan AI adalah empat kali per menit per pengguna.

Label **Tanpa temuan** hanya berlaku untuk pemeriksaan dan sumber yang tersedia. Tinjauan ini tidak memberi persetujuan, mengubah kertas kerja, mengirim pesan kepada klien atau menghalangi pengajuan ke reviewer.

![Contoh tinjauan dengan kutipan dari data simulasi](../screenshots/kisantra-ai-kesiapan.png)

## Permintaan data klien di D-1

1. Buka **D-1 → Analisis kebutuhan data** pada lembar yang dapat disunting. Dari **Cek kesiapan kasus** di R-1, gunakan **Buka permintaan data D-1** bila lembar tahun yang sama tersedia. Pastikan grup permintaan aktif dan tahun pajaknya sesuai.
2. Pilih 1–25 poin A-1. Buka rincian poin, rekonsiliasi dan status dokumen untuk memeriksa teks yang akan dibagikan. Di ponsel, gunakan tab **Status dokumen**. Setelah memeriksa kewenangan berbagi, centang persetujuan dan pilih **Analisis dengan AI**.
3. Tinjau usulan berdasarkan prioritas. Centang dokumen yang relevan lalu periksa periode dan redaksinya. Untuk permintaan baru Anda juga bisa menyunting nama, prioritas internal dan kewajiban klien. Pilihan awal adalah opsional.
4. Pilih **Tinjau pilihan**. Bandingkan daftar untuk klien dengan draf **WhatsApp** atau **Email**. Di ponsel, buka **Draf pesan**. WhatsApp merangkum nama dan periode, sedangkan email memuat rincian. Keduanya dibuat di aplikasi dari pilihan Anda dan bisa disunting serta disalin. Perubahan pesan tidak mengubah data portal. Kembali ke pilihan akan menyusun ulang pesan. Kirim sendiri melalui saluran yang Anda gunakan.
5. Jika ada usulan baru, periksa kembali daftar, centang persetujuan dan pilih **Tambahkan ke portal**. Setiap baris baru mengikuti tenggat grup, jika ada. Prioritas, nomor poin dan alasan tersimpan di **Tinjauan tim** dalam detail D-1. Pengingat hanya dimuat dalam draf pesan. Tidak ada pesan yang dikirim otomatis.

![Usulan permintaan dan status penerimaan pada proyek simulasi](../screenshots/kisantra-ai-permintaan.png)

| Kondisi dokumen | Tindakan |
| --- | --- |
| Belum diminta | Bisa dipilih sebagai permintaan baru. |
| Diminta, sebagian, ditolak atau kedaluwarsa | Ingatkan klien tentang bagian yang masih kurang. Contohnya, jika kontrak Januari–Juni sudah diterima, cukup minta Juli–Desember. |
| Diterima, dikecualikan, tidak tersedia, disetujui tanpa berkas atau menunggu pemeriksaan | Dilewati. Periksa unggahan yang masuk sebelum membuat pengingat. |
| Ada beberapa kecocokan, nama berulang, atau nama cocok dengan bukti B | Periksa manual di D-1 dan B. |

### Sumber dan batasan D-1

- OpenAI menerima tahun pajak, teks poin terpilih dari A-1, keterangan bukti pendukung B, argumentasi T-1, temuan terkait dari R-1 dan ringkasan masa atau pos yang masih terbuka di E-1 dan K-1. Tindak lanjut hasil AI R-1 tersedia selama 20 menit untuk pengguna yang sama selama sumber masih cocok.
- Semua nama, keterangan untuk klien, status dan jumlah berkas di D-1 ikut diperiksa, termasuk permintaan dan checklist tertaut. Nama berkas asli, isi berkas dan kolom catatan internal D-1 dan T-1 tetap di aplikasi. Penyaringan otomatis tidak menjamin semua data sensitif pada teks bebas tersamarkan.
- AI mempertimbangkan konteks, istilah dan periode. Aplikasi kemudian membandingkan rujukan dan nama yang dinormalisasi, termasuk padanan BAST dan GL. Periksa sendiri dokumen yang berbeda nama atau belum ditautkan. Batas setiap analisis adalah 64.000 byte masukan dan 18 usulan. Setiap pengguna bisa menganalisis empat kali per menit.
- Hasil sementara disimpan terenkripsi dalam cache selama 20 menit. Jika ada perubahan pada sumber atau unggahan baru saat meninjau, muat ulang sumber dan periksa ulang usulan sebelum menyimpan.

## Pemeriksaan unggahan di D-1

1. Di **D-1 → Dokumen**, klik **Periksa unggahan** di bawah nama permintaan yang sudah memiliki berkas. Angka **belum ditinjau** menghitung lampiran yang tidak tercantum pada pemeriksaan terakhir, berdasarkan ID berkas. Unggahan klien tidak memicu pengiriman otomatis ke OpenAI.
2. Pilih sampai lima berkas untuk satu permintaan. Pilih hingga 25 poin A-1 dari tahun yang sama atau kosongkan pilihan poin untuk memeriksa kelengkapan saja. **Periksa pilihan** memeriksa format, ukuran dan duplikasi berkas di server aplikasi.
3. Buka rincian poin dan periksa berkas asli. Di ponsel, gunakan tab **Permintaan** untuk melihat nama dan keterangan dokumen. Setelah memastikan izin berbagi, centang persetujuan dan klik **Analisis dengan AI**.
4. Bandingkan jenis dokumen, periode dan kekurangan dengan permintaan. **Lihat rujukan** menampilkan kutipan halaman PDF, hasil baca gambar atau nilai dari baris asli tabel. Periksa apakah setiap rujukan mendukung kesimpulan. Di ponsel, gunakan tab **Temuan** dan **Rujukan**.
5. Pilih **Tinjau keputusan**. Status awal tetap seperti sebelumnya. Bila perlu, ubah status penerimaan dan periksa tanggal yang diisi dari unggahan terakhir dalam pilihan. Edit catatan tim. Centang hanya berkas yang ingin dicatat di B lalu periksa tambahan catatan dan poin yang perlu ditautkan. Jika ada draf tindak lanjut, tinjau dan salin pesan WhatsApp atau email untuk dikirim sendiri.
6. Centang persetujuan dan pilih **Simpan pemeriksaan**. Buka detail permintaan untuk membaca catatan tim terakhir. Pemeriksaan berikutnya akan mengganti catatan pemeriksaan pada baris tersebut. Catatan internal lama pada formulir permintaan tetap utuh.

![Pemeriksaan kontrak simulasi dengan kutipan halaman dan periode yang belum tercakup](../screenshots/kisantra-ai-unggahan.png)

Contoh latihan menggunakan kontrak jasa untuk Juli–Desember 2023. Jika kontrak yang diunggah mencakup Juli–September, periksa apakah ada addendum. Bila cakupannya masih kurang, pilih **Sebagian diterima** dan tinjau draf untuk periode Oktober–Desember.

### Keputusan dan batasan

- Status penerimaan di portal hanya dapat diubah untuk permintaan milik D-1. Persetujuan berkas di portal tetap terpisah. Permintaan dari modul lain mengikuti status di sumbernya. Hasil **Tidak sesuai permintaan** atau **Perlu konfirmasi** mempertahankan status saat ini.
- **Diterima lengkap** hanya tersedia untuk hasil lengkap yang mencakup semua lampiran tanpa rujukan visual yang belum terverifikasi atau berkas ditolak dan kedaluwarsa. Untuk hasil baca visual, periksa berkas asli dan gunakan formulir ubah permintaan bila perlu.
- Bila B dapat disunting untuk tahun yang sama, staf dapat mencatat bukti dengan merujuk berkas asli. Berkas yang sudah terdaftar menggunakan indeks yang sama. Aplikasi menambahkan catatan dan tautan tanpa menghapus yang lama. Bila B terkunci atau belum ada, pemeriksaan D-1 tetap bisa disimpan.
- OpenAI menerima tahun pajak, nama dan keterangan permintaan, judul dan pertanyaan terpilih, PDF atau gambar lengkap serta isi tabel yang dipilih. Nama berkas diganti kode. Identitas dan nominal di dalam berkas tetap dapat terbaca. Catatan tim, keputusan dan draf pesan yang disunting tidak dikirim. Tinjau isi pesan sebelum menyalinnya.
- Maksimal 10 MB dan 20 halaman PDF serta gambar secara gabungan. Setiap JPG atau PNG dihitung satu halaman dan dibatasi 25 megapiksel. XLSX dan CSV mengikuti [batas pembacaan tabel di B](#cakupan-pemeriksaan). DOC, DOCX dan XLS belum didukung.
- Hasil disimpan terenkripsi di cache selama 20 menit. Batas empat pemeriksaan per pengguna per menit. Jika lampiran atau sumber berubah selama pemeriksaan, muat ulang sumber dan ulangi analisis.

## Analisis lembar yang sudah diisi

1. Buka **Detail Proyek → Kertas Kerja** dan simpan perubahan pada lembar.
2. Di **A-1**, pilih poin yang ingin dianalisis. Di **T-1**, simpan dulu argumentasi. Di **R-1**, pastikan lembar sumber untuk tahun pajak itu sudah benar.
3. Buka **Kisantra AI**. Untuk T-1, pilih tanggapan di dalam panel. Buka setiap baris **Data yang akan dikirim**. Periksa kembali informasi sensitif dalam catatan bebas.
4. Klik tombol analisis jika data boleh dikirim ke OpenAI. Membuka panel saja tidak memanggil API.
5. Baca inti temuan di bagian atas hasil. Klik kode sumber seperti **B-1** di samping judul bagian untuk melihat catatan yang mendasarinya. Pada layar kecil, gunakan tab **Hasil analisis** dan **Sumber** untuk berpindah.
6. Gunakan **A+** untuk memperbesar teks atau ikon **Layar penuh** untuk memperluas jendela di komputer. Kedua kontrol ini tidak mengirim permintaan baru.
7. Di T-1, **Salin redaksi** hanya menyalin draf untuk DJP. **Salin hasil** menyertakan seluruh analisis, rujukan, dan saran untuk tim. Periksa draf sebelum digunakan. **Analisis ulang** membuat permintaan API baru.

![Panel T-1 dengan contoh data simulasi](../screenshots/kisantra-ai-tanggapan.png)

## Data dan batasan panel analisis A-1, T-1 dan R-1

| Lembar | Data yang dipakai | Hasil |
| --- | --- | --- |
| A-1 | Poin terpilih, pertanyaan DJP, jenis dan nilai yang dipersoalkan, fakta, asumsi, kebutuhan data, simpulan sementara, dan keterangan bukti terkait | Fakta tercatat, hal yang perlu dikonfirmasi, dan langkah berikutnya |
| T-1 | Data A-1 aktif untuk poin, proyek, dan tahun yang sama, ditambah argumentasi tersimpan, sikap tim, serta nominal yang diakui | Dukungan bukti, celah argumentasi, dan saran perbaikan |
| R-1 | Judul per poin, jenis nilai, kelengkapan, sikap tim, jumlah risiko dan cakupan penilaian | Pokok kasus, perhatian pimpinan, dan tindak lanjut. Nominal di bagian **Angka dari R-1** ditampilkan langsung oleh aplikasi. |

Kode lembar dan tahun pajak ikut dikirim. Aplikasi menyamarkan nama klien yang cocok dengan data master serta pola tertentu untuk email, nomor identitas dan telepon. Nama lain, nominal, atau informasi sensitif di teks bebas masih bisa terbaca. Periksa pratinjau dan ikuti kebijakan penggunaan data klien sebelum mengirim.

Panel tidak mengunggah isi dokumen, nama berkas, atau kolom catatan internal T-1. Rujukan bukti hanya menunjuk keterangan yang ditulis staf. Validasi kode sumber memastikan kode tersebut tersedia. Reviewer tetap perlu memeriksa apakah bukti mendukung setiap klaim. AI tidak mengubah lembar, menentukan jumlah pajak, atau menyetujui revisi.

## Pedoman analisis

[Panduan Finance](../../resources/ai/working-papers/finance.md) mengadaptasi dua skill dari koleksi Finance publik milik Anthropic. [Reconciliation](https://github.com/anthropics/knowledge-work-plugins/blob/main/finance/skills/reconciliation/SKILL.md) menjadi acuan untuk mencocokkan rincian transaksi, membedakan periode pencatatan, dan menelusuri selisih. [Audit support](https://github.com/anthropics/knowledge-work-plugins/blob/main/finance/skills/audit-support/SKILL.md) menjadi acuan untuk menguji apakah bukti mendukung klaim tertentu dan menjelaskan pengaruh bukti yang belum tersedia. Aplikasi memuat adaptasi lokal berbahasa Indonesia. Data pengguna hanya diteruskan ke OpenAI untuk permintaan analisis.

| Petunjuk per lembar | Rujukan yang diperiksa aplikasi |
| --- | --- |
| [A-1](../../resources/ai/working-papers/A-1.md) | Bagian fakta harus merujuk ke A-1. |
| [T-1](../../resources/ai/working-papers/T-1.md) | Bagian dukungan bukti harus merujuk ke T-1 dan A-1. Saran memisahkan contoh redaksi untuk DJP dari langkah pemeriksaan internal. |
| [R-1](../../resources/ai/working-papers/R-1.md) | Bagian pokok kasus harus merujuk ke poin yang tersedia. Bagian perhatian pimpinan harus merujuk ke R-1 untuk cakupan risiko. |
| [D-1](../../resources/ai/working-papers/data_requests.md) | Usulan harus merujuk ke poin terpilih. Status dokumen dan kecocokan nama diperiksa lagi sebelum permintaan ditambahkan. |
| [Unggahan D-1](../../resources/ai/working-papers/incoming.md) | Setiap berkas harus memiliki rujukan. Aplikasi memeriksa kode poin, halaman, kutipan pada PDF berteks, dan baris tabel. |

Perubahan model atau petunjuk analisis membatalkan pratinjau lama. Buka ulang panel sebelum membuat analisis baru. Nama model terlihat di samping tahun pajak. Setelah analisis selesai, nama yang ditampilkan berasal dari respons OpenAI.

## Konfigurasi server

Pemeriksaan bukti memakai konfigurasi OpenAI dan antrean yang sama dengan impor SP2DK. Aplikasi memakai `pdftotext` atau PDF.js untuk mencocokkan petikan PDF. Jika teks tidak terbaca, periksa halaman secara manual. Batas analisis bukti adalah empat permintaan per pengguna per menit. Gunakan `retry_after` di atas 80 detik dan pastikan worker bisa membaca disk `local` dan `public` milik aplikasi.

Fitur nonaktif secara default. Siapkan nilai berikut di pengelola rahasia server atau `.env` lokal. Isi variabel kunci dengan nilai rahasia khusus kertas kerja. Jangan simpan kunci dalam Git, variabel Vite, atau berkas yang dapat diakses publik.

```dotenv
OPENAI_WORKING_PAPERS_ENABLED=true
OPENAI_WORKING_PAPERS_API_KEY=
OPENAI_WORKING_PAPERS_MODEL=gpt-6.2-sol
```

- Model bawaan [GPT-6.2 Sol](https://developers.openai.com/api/docs/models/gpt-6.2-sol) menggunakan Responses API dan keluaran JSON terstruktur. Panel analisis memakai tingkat penalaran `medium` dan maksimum 4.096 token keluaran. Impor [PDF](https://developers.openai.com/api/docs/guides/pdf-files/) memakai `low` dan maksimum 16.000 token keluaran. Kunci kertas kerja terpisah dari konfigurasi pembaca faktur.
- Jalankan `php artisan migrate` untuk tabel `sp2dk_imports` dan `npm run build` untuk tampilan. Perbarui cache konfigurasi jika digunakan dan jalankan `php artisan queue:restart` setelah mengubah konfigurasi worker.
- Pembaca PDF mengutamakan Poppler (`pdfinfo`, `pdftoppm`, `pdftotext`) di PATH proses PHP atau direktori `SP2DK_POPPLER_BIN`. Jika program tidak ditemukan, aplikasi menjalankan PDF.js secara lokal melalui Node.js. Gunakan Node.js 22.13+ dan `npm ci` termasuk dependensi opsional untuk kanvas. Pertahankan `node_modules` di server. Bila PHP atau worker tidak menemukan Node.js, atur `SP2DK_NODE_BINARY` ke lokasi absolut program `node`. Jika font sistem gagal dimuat, periksa `FONTCONFIG_FILE`.
- Sesuaikan batas permintaan web dan PHP agar unggahan 10 MB dapat diterima, misalnya `upload_max_filesize=12M` dan `post_max_size=15M`.
- Pastikan web dan worker mengakses disk privat `local` yang sama. Draf PDF disimpan di disk tersebut, hasil ekstraksi dienkripsi di database. Draf kedaluwarsa 30 menit setelah unggahan. Aktifkan scheduler Laravel agar `sp2dk-cleanup` menghapus draf kedaluwarsa setiap jam. Saat staf menyimpan impor, PDF menjadi bukti permanen, hasil ekstraksi sementara dihapus dan sidik PDF serta nomor surat dipertahankan untuk mencegah duplikasi.
- Impor dibatasi hingga empat permintaan analisis per pengguna per menit. Worker menunggu respons hingga 65 detik. Gunakan `retry_after` lebih dari 78 detik. Jika proses belum selesai setelah tiga menit, panel menawarkan percobaan baru.
- Fitur mengikuti `QUEUE_CONNECTION`. Untuk antrean asinkron, jalankan `php artisan queue:work` pada koneksi dan antrean bawaan aplikasi. Pastikan web dan worker menggunakan konfigurasi OpenAI, `APP_KEY`, basis data, dan penyimpanan cache yang sama. Gunakan cache persisten yang dapat diakses keduanya. Mode `sync` menjalankan permintaan di proses web.
- Akses mengikuti hak baca proyek, workspace aktif, dan izin penulisan kertas kerja. Panel tidak muncul pada arsip revisi, proyek selesai, atau klien nonaktif. Worker memeriksa akses dan kecocokan data dengan pratinjau sebelum memanggil API.
- Panel analisis lembar dibatasi hingga enam permintaan per pengguna per menit. Batas waktu tunggu antrean dua menit. Jika sumber berubah, muat ulang pratinjau. Hasil disimpan terenkripsi dalam cache aplikasi selama sepuluh menit dan dapat dibuka ulang pada panel yang sama selama sumber masih cocok.
- Permintaan ke OpenAI menggunakan `store: false`. Masa simpan cache aplikasi terpisah dari kebijakan pemrosesan data penyedia. Log fitur memuat ID, sidik data sumber, versi, model, dan pemakaian token atau kode kesalahan. Hindari pencatatan isi HTTP oleh alat pemantau.
- Untuk menonaktifkan fitur, ubah `OPENAI_WORKING_PAPERS_ENABLED=false`, perbarui cache konfigurasi bila digunakan, dan mulai ulang worker.

## Verifikasi

Gunakan basis data pengujian yang sudah dimigrasi. Tes ini menyimulasikan respons API dan tidak memerlukan kunci asli.

```bash
vendor/bin/phpunit --filter WorkingPaperAssistantTest
vendor/bin/phpunit --filter Sp2dkWorkingPaperTest
vendor/bin/phpunit --filter EvidenceWorkingPaperTest
vendor/bin/phpunit --filter ReconciliationAssistantWorkingPaperTest
vendor/bin/phpunit --filter ResponseDraftWorkingPaperTest
vendor/bin/phpunit --filter RiskReviewWorkingPaperTest
vendor/bin/phpunit --filter CaseReadinessWorkingPaperTest
vendor/bin/phpunit --filter DataRequestAssistantWorkingPaperTest
vendor/bin/phpunit --filter IncomingReviewWorkingPaperTest
```

Untuk menguji integrasi langsung, gunakan proyek simulasi. Contoh kasus berupa bukti muat tanggal 27 Desember dan tanggapan yang mengklaim serah terima pada Januari. Periksa apakah panel T-1 menyoroti perlunya bukti tanggal serah terima dan apakah tombol rujukan membuka catatan yang tepat.
