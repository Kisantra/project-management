# Rancangan kertas kerja Kisantra

Usulan untuk panel staf **Detail Proyek → Kertas Kerja**. Staf memilih lembar sesuai SOP dan mengisi analisisnya. Reviewer dapat membuka sebuah angka di ringkasan, melihat tanggapan per poin, lalu membuka dokumen yang mendasarinya. Halaman proyek saat ini sudah menyediakan konteks klien, SOP, tim, checklist, dan hasil proyek. [Detail proyek](../../resources/views/filament/pages/projects/show.blade.php) · [Model proyek](../../app/Models/Project.php)

## Ruang lingkup proyek

Prototipe di `~/Downloads/Kisantra Workspace (Copy)` memuat `data.js`, `data5.js`, lalu `data6.js`. Setelah ketiganya dimuat, ada **13 jenis kertas kerja, 10 template penugasan, dan 8 lembar bawaan SP2DK**. Ketiga folder dan kedua ZIP di Downloads berisi 18 berkas aplikasi yang identik. Prototipe menyimpan perubahan di browser. Nama tabel seperti `working_papers` dan `case_issues` di bawah merupakan usulan untuk aplikasi Laravel.

| Template prototipe | Lembar bawaan | Jumlah |
|---|---|---:|
| SP2DK | A, D, E, T, R, X, B, C | 8 |
| Pemeriksaan Lengkap | D, E, E, U, P, A, T, S, X, B, K, C | 12 |
| Pemeriksaan Terfokus | D, E, A, S, X, B, K, C | 8 |
| Pemeriksaan Spesifik | A, T, S, X, B, K, C | 7 |
| Keberatan | A, T, S, X, B | 5 |
| Banding | A, T, S, X, B | 5 |
| SPT Tahunan PPh Badan | D, E, R, K, C, L | 6 |
| Kepatuhan Bulanan | D, E, K, C, L | 5 |
| Penyusunan Laporan Keuangan | D, R, K, L, C | 5 |
| Tax Diagnostic | E, U, P, A, S, X | 6 |

Tabel memakai **U** untuk Uji Arus Kas & Bank. Di prototipe, Arus Kas dan Coretax sama-sama memakai C. Usulan penomoran per proyek memakai C-1 untuk Coretax, U-1 untuk Arus Kas, serta E-1 dan E-2 bila ada dua objek ekualisasi. Satu register bukti memakai indeks **B** dan setiap lampirannya mendapat nomor tetap seperti **B-1**.

## Contoh pengisian mulai dari B

Contoh fiktif **proyek #21 · PT Contoh Niaga · SP2DK · Tahun Pajak 2023**. Di **A-1, Lembar Penjelasan Kasus**, staf mencatat dua poin dari surat DJP. Poin 1 mempersoalkan selisih peredaran Desember senilai Rp2.140.000.000. Poin 2 mempersoalkan objek PPh 23 senilai Rp212.000.000. Masing-masing mendapat ID tetap, fakta, asumsi, dan kebutuhan data. Di contoh ini, kedua nilai tersebut merupakan nilai objek yang dibandingkan. Pokok pajak dan sanksi memiliki kolom tersendiri.

### B · Daftar Bukti & Indeks Lampiran

Staf memilih **Tambahkan bukti**, memilih berkas yang sudah diterima atau mengunggah bukti internal, lalu menautkannya ke satu atau beberapa poin. Reviewer bisa menyaring menurut poin dan membuka berkas dari baris yang sama.

| Indeks | Dokumen yang dibuka | Poin | Halaman | Sumber | Apa yang ditunjukkan dokumen |
|---|---|---|---:|---|---|
| B-1 | Bill of Lading BL-0912 s.d. BL-0920 | 1 | 9 | Klien | Sembilan kargo dimuat pada 27–28 Desember 2023 |
| B-2 | Rekening koran BCA, Desember 2023 | 1 | 12 | Klien, dari permintaan D-1 | Uang muka masuk pada 29 Desember 2023 |
| B-3 | Rekap invoice reimbursement 2023 | 2 | 4 | Kantor | Rincian transaksi yang diajukan sebagai penggantian biaya |
| B-4 | Lampiran data SP2DK | 1 dan 2 | 2 | DJP | Angka pembanding yang ditanyakan DJP pada kedua poin |

**Hasil di layar** adalah 4 bukti, 27 halaman, dan 2 dari 2 poin memiliki lampiran. B-4 dihitung sekali meskipun mendukung dua poin. Pada poin 1, tanggal muat dan pembayaran sudah terdokumentasi. Tanggal serah terima masih menunggu berita acara. Reviewer perlu melihat kebutuhan itu di samping lampiran agar dapat menilai dasar tanggapannya.

**Hubungan dengan repo.** B-2 dapat merujuk langsung ke `ClientDocument` milik klien proyek. Berkas yang sudah diserahkan melalui checklist SOP dapat dirujuk lewat `SubmittedDocument` milik proyek tersebut. Bukti buatan kantor seperti B-3 disimpan sebagai lampiran internal. Usulan `case_evidence` menyimpan indeks, metadata dan rujukan berkas. `case_evidence_issue` menyimpan pasangan bukti dan poin. [Dokumen klien](../../app/Models/ClientDocument.php) · [Dokumen yang diserahkan pada tahap proyek](../../app/Models/SubmittedDocument.php)

### C-1 · Pengolahan Data Coretax

Sediakan lima kelompok data sesuai prototipe, yaitu faktur keluaran, faktur masukan, PPh 21, bukti potong diterbitkan, dan bukti potong diterima. Untuk setiap kelompok, tampilkan klien, masa, asal angka dan berkas pembanding. Gunakan laporan pajak bulanan proyek untuk mengisi sisi transaksi. Kolom **menurut SPT** diisi dari SPT yang dilaporkan. Bukti penerimaan dapat menjadi rujukan pelaporan, sedangkan nominal pembanding memerlukan isi SPT atau rekapnya. [Relasi laporan pajak](../../app/Models/TaxReport.php) · [Unggahan SPT/BPE](../../app/Livewire/TaxReport/SptUpload.php)

| Pengujian Desember | Arsip transaksi | Menurut SPT | Hasil |
|---|---:|---:|---|
| DPP faktur keluaran | Rp4.040.000.000 | Rp4.040.000.000 | Cocok |
| PPh 23 dipotong | Rp3.000.000 | Rp2.000.000 | Telusuri Rp1.000.000 |

Gunakan perhitungan aplikasi untuk PPN yang diperhitungkan dan faktur pengganti. Beri label tersendiri pada jumlah seluruh faktur sumber. Tampilkan **Belum diuji** selama salah satu sumber pembanding kosong. Untuk uji nomor bupot ganda, model `Bupot` masih memerlukan nomor dari berkas atau isian staf. [Perhitungan PPN](../../app/Services/TaxReport/PpnBreakdown.php) · [Model bukti potong](../../app/Models/Bupot.php)

### D-1 · Checklist Permintaan Data

Staf memilih paket permintaan, menetapkan tenggat klien dan tenggat KPP, lalu memeriksa cakupan yang diterima. Pada contoh, surat SP2DK dan SPT Tahunan sudah diterima, rekening koran baru sebagian, kontrak tertulis dinyatakan tidak tersedia, dan berita acara serah terima masih ditunggu. Hasilnya **2 dari 5 permintaan lengkap**. BCA sudah bisa dipakai di B-2 sambil menunggu rekening Mandiri.

Grup permintaan di repo saat ini terikat ke klien. Usulannya, tautkan grup ke lembar D proyek. Pertahankan status review untuk tiap berkas dan catat kelengkapan permintaan gabungan secara tersendiri. Saat ini satu dokumen berstatus `valid` dapat membuat permintaan menjadi `fulfilled`. Dalam contoh, reviewer juga perlu mencatat bank dan masa yang masih kurang. Portal klien dapat menampilkan kekurangan itu untuk permintaan terkait. Keputusan membebaskan permintaan (`waived`) memiliki arti tersendiri. Untuk surat permintaan dan pengingat, simpan nomor serta rujukan ke register surat di aplikasi client-management. [Grup permintaan](../../app/Models/ClientRequirementGroup.php) · [Pemenuhan oleh dokumen](../../app/Models/ClientDocument.php) · [Tampilan portal](../../app/Livewire/Client/Panel/DocumentTab.php) · [Register surat kantor](../../CLAUDE.md)

### E-1 · Ekualisasi PPN vs Peredaran Usaha

| Masa | Peredaran menurut buku | DPP menurut SPT Masa PPN | Buku dikurangi SPT | Rincian staf |
|---|---:|---:|---:|---|
| November | Rp2.010.000.000 | Rp1.985.000.000 | Rp25.000.000 | Retur Rp15.000.000 dan potensi kurang lapor Rp10.000.000 |
| Desember | Rp1.900.000.000 | Rp4.040.000.000 | −Rp2.140.000.000 | Dugaan beda waktu terkait uang muka, lihat B-1 dan B-2 |

Staf memasukkan atau mengimpor angka buku. Sisi SPT mengambil angka pelaporan yang sudah dirujuk di C-1. Satu masa bisa memiliki beberapa penyebab. Tampilkan sisa yang perlu ditelusuri sebagai selisih masa dikurangi jumlah rinciannya. Untuk Desember, nilai sudah teralokasi ke dugaan penyebab, sementara bukti tanggal serah terima masih ditunggu di D-1.

### K-1 · Rekonsiliasi SPT vs Laporan Keuangan

Staf membandingkan pos yang sama pada LK dan SPT. Contoh beban penyusutan Rp310.000.000 menurut LK dan Rp280.000.000 menurut SPT menghasilkan Rp30.000.000 yang diklasifikasikan staf sebagai beda waktu. Untuk beban jamuan Rp45.000.000 dan nilai fiskal Rp0, klasifikasi contoh adalah beda tetap Rp45.000.000. Setiap klasifikasi memiliki penjelasan dan rujukan sumber.

### L-1 · Penyusunan Laporan Keuangan

Penyusun mencatat dasar penyusunan, status 13 langkah kerja, kelengkapan bukti, dan rekonsiliasi saldo. Contoh pos Bank memuat saldo buku Rp1.250.000.000 dan saldo rekening koran Rp1.262.500.000. Selisih **−Rp12.500.000** memerlukan penelusuran bunga dan biaya bank. Prototipe dapat menguji neraca dari jurnal. Untuk repo ini, rancangan awal memakai saldo yang dimasukkan atau diimpor staf. Uji otomatis atas jurnal menunggu sumber buku besar yang terhubung.

### P-1 · Uji Arus Barang

| Barang | Awal | Pembelian | Akhir | Seharusnya terjual | Dilaporkan | Selisih |
|---|---:|---:|---:|---:|---:|---:|
| Semen (sak) | 12.000 | 140.000 | 9.500 | 142.500 | 141.000 | 1.500 |
| Besi beton (batang) | 3.000 | 25.000 | 2.800 | 25.200 | 25.200 | 0 |

Hitung awal + pembelian/produksi − akhir, lalu bandingkan dengan kuantitas dilaporkan. Rekap mengikuti satuan barang.

### R-1 · Ringkasan Eksekutif Kasus

| Poin | Nilai objek menurut DJP | Kebutuhan data di A-1 | Sikap draf dari T-1 | Nilai objek diakui |
|---|---:|---|---|---:|
| 1 · Peredaran Desember | Rp2.140.000.000 | Berita acara serah terima | Tolak | Rp0 |
| 2 · Ekualisasi PPh 23 | Rp212.000.000 | Invoice pendukung rekap reimbursement | Terima sebagian | Rp48.000.000 |

Pimpinan mengisi catatan dan keputusan. Angka, kebutuhan data, dan sikap ditarik dari lembar sumber yang dipilih. Eksposur dari X-1 pada contoh adalah **Rp334.353.600**. Jika X belum diisi, tampilkan **Belum dihitung**. Di prototipe, `kk.js` memilih lembar pertama dan mencocokkan tanggapan lewat judul atau urutan. Usulan ini memakai ID poin, ID lembar, dan revisi sumber agar rujukan bertahan ketika judul berubah.

### S-1 · Simulasi Sanksi

Untuk skenario bagian poin 2 yang diakui, contoh memakai pokok Rp960.000, tarif simulasi 1% per bulan, dan 24 bulan. Bunga simulasi Rp230.400 dan total skenario **Rp1.190.400**. Simpan dasar perhitungan, rujukan tarif, tanggal acuan, dan asumsi tanggal bayar agar reviewer bisa memeriksa periode yang dipakai. Skenario seluruh koreksi dan skenario bagian diakui ditampilkan sebagai pilihan terpisah.

### T-1 · Kertas Kerja Tanggapan

| Poin dari A-1 | Sikap usulan | Nilai objek diakui | Nilai objek dibantah | Bahan argumentasi |
|---|---|---:|---:|---|
| 1 · Peredaran Desember | Tolak | Rp0 | Rp2.140.000.000 | B-1 untuk tanggal muat, B-2 untuk uang muka. Minta konfirmasi serah terima sebelum surat difinalkan. |
| 2 · Ekualisasi PPh 23 | Terima sebagian | Rp48.000.000 | Rp164.000.000 | Telusuri bagian yang dibantah ke rekap B-3 dan invoice asal. |
| **Total** | | **Rp48.000.000** | **Rp2.304.000.000** | **Nilai objek menurut DJP Rp2.352.000.000** |

Tombol **Tarik poin dari A-1** menambahkan poin yang belum memiliki tanggapan di lembar ini. Staf mengisi sikap, dasar hukum, argumentasi untuk surat, dan catatan internal. Poin yang baru ditarik berstatus **Dalam kajian**. Nilai diakui dapat dibiarkan kosong selama dikaji agar angka nol tetap bermakna keputusan.

### U-1 · Uji Arus Kas & Bank

Mutasi masuk BCA Rp18,6 miliar dikurangi pinjaman pemegang saham Rp700 juta menghasilkan indikasi omzet Rp17,9 miliar. Mandiri menyumbang Rp5,3 miliar. Seluruh Rp820 juta yang masuk ke BRI pada contoh merupakan transfer antar-rekening sendiri. Total indikasi omzet **Rp23,2 miliar**. Terhadap pendapatan Rp23,4 miliar di K-1, masih ada Rp200 juta untuk ditelusuri.

### X-1 · Peta Risiko & Eksposur

| Isu | Potensi pokok | Potensi sanksi | Eksposur |
|---|---:|---:|---:|
| Poin 1 · Peredaran Desember | Rp235.400.000 | Rp56.496.000 | Rp291.896.000 |
| Poin 2 · Ekualisasi PPh 23 | Rp4.240.000 | Rp1.017.600 | Rp5.257.600 |
| Temuan internal · Sewa pihak berelasi | Rp30.000.000 | Rp7.200.000 | Rp37.200.000 |
| **Total** | **Rp269.640.000** | **Rp64.713.600** | **Rp334.353.600** |

Reviewer mengisi peluang bertahan dan rekomendasi per isu. Temuan sewa ikut dalam eksposur dan diberi label **temuan internal**. Jumlah poin dari surat DJP di R-1 tetap dua.

## Penyimpanan dan persetujuan

| Bagian | Rancangan untuk Laravel |
|---|---|
| Identitas lembar | `working_papers` terikat ke proyek, jenis, indeks, periode pajak, penyusun, dan tahap SOP bila relevan. Tahun pajak dipilih eksplisit karena proyek yang dikerjakan pada 2026 dapat membahas 2023. |
| Poin, bukti, dan jawaban | `case_issues` menyimpan nomor, judul, jenis nilai, dan nominal DJP per proyek. Lembar A dan T menyimpan analisis dan jawaban per pasangan lembar–poin. B menggunakan register bukti bersama. |
| Sumber dan angka | C menyimpan asal dan tanggal pengambilan data per arus. E, K, dan rekonsiliasi L memakai baris perbandingan. P menyimpan kuantitas dan satuan. S dan X menyimpan komponen per skenario atau isu. Hitung selisih dan total saat menyajikan draf. |
| Review dan riwayat | Tiap lembar memiliki tujuan, prosedur, sumber, kesimpulan, dan jalur persetujuan per jenis. Saat **Diajukan**, simpan salinan isi, angka turunan, dan versi berkas yang dirujuk. Reviewer menyetujui salinan tersebut atau mengembalikannya dengan alasan. Catat pelaku dan waktu. Perubahan sesudah persetujuan membuka revisi baru. |
| Akses | Panel staf memuat analisis, catatan internal, dan persetujuan. Portal klien menampilkan permintaan dokumen dan hasil yang secara eksplisit dibagikan. Hak membuka bukti mengikuti lingkup klien dan proyek. |

## Keputusan untuk uji coba

Mulai dengan delapan lembar SP2DK. Uji satu perjalanan reviewer dari **R-1 → T-1 poin 1 → B-2**. Reviewer harus dapat membuka rekening koran yang diterima melalui D-1 dan mengetahui bahwa berita acara serah terima masih ditunggu. Jika T-1 kemudian direvisi, cetakan R-1 revisi 1 mengambil angka dari salinan yang telah disetujui. Staf dapat memilih T-1 terbaru sebagai sumber saat membuka R-1 revisi 2.

Dua template lain memerlukan penyesuaian sebelum dipakai. Pada SPT Tahunan dan Penyusunan LK, R bawaan kehilangan sumber A dan T. Usulannya, lepaskan R dari pilihan bawaan keduanya. Khusus Penyusunan LK, tahap **Catatan atas LK** di `data.js` masih mewajibkan analisis akun material yang disetujui. Pindahkan analisis dan rujukan persetujuannya ke L. Pada Pemeriksaan Lengkap, tahap **Pengujian & Pendampingan** menyebut seluruh ekualisasi, sementara `cekOk` di `core.js` menerima satu lembar yang lolos. Tautkan syarat ke E-1 dan E-2 yang dipilih proyek agar reviewer dapat melihat persis lembar mana yang masih menunggu.
