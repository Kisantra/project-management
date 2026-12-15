# Peluang AI di Kisantra Project Management

**Rekomendasi awal** — Perbaiki validasi faktur yang sudah menggunakan AI. Untuk fitur baru, uji **Periksa tanggapan** di kertas kerja SP2DK. Staf bisa melihat bagian mana dari tanggapan yang sudah didukung bukti, mana yang masih berupa asumsi, dan data apa yang masih perlu diminta.

Analisis ini mengacu pada kode di `000d298`, termasuk panel staf dan klien, migrasi, layanan, antarmuka, integrasi, contoh data, serta tes. Prioritas di bawah mengasumsikan tujuan utama tim adalah mengurangi waktu input dan pemeriksaan ulang. Frekuensi pemakaian, akurasi model pada dokumen asli, dan biaya produksi belum diukur.

## Pilihan berdasarkan pekerjaan tim

| Tim dan lokasi | Tindakan yang diusulkan | Hasil yang bisa diperiksa staf | Upaya relatif |
|---|---|---|---|
| Tax Audit · Tanggapan T-1 | **Periksa tanggapan** | Klaim yang perlu dikonfirmasi, rujukan poin A-1 dan bukti B, serta pertanyaan untuk klien | Sedang |
| Tim proyek · Permintaan data D-1 | **Buat draf pengingat** | Pesan singkat dari permintaan yang dipilih staf, termasuk bagian yang masih kurang dan tenggat klien | Kecil |
| Tax Compliance · Faktur PPN | **Tinjau hasil ekstraksi** | Angka dokumen berdampingan dengan hitungan aplikasi, sorotan tanggal, identitas, dan duplikat | Sedang |
| Tax Compliance · SPT dan Bupot | **Baca berkas** | Usulan isian bukti lapor atau bukti potong dan penanda bila klien atau masa berbeda | Sedang |
| Tax Audit · Penjelasan kasus A-1 | **Baca surat SP2DK** | Draf per pertanyaan DJP, jenis nilai, nominal, halaman sumber, dan saran paket D-1 | Sedang–besar |
| Reviewer dan direktur · R-1 | **Ringkas perubahan sejak revisi sebelumnya** | Perubahan sikap, nilai, asumsi terbuka, dan pertanyaan yang perlu keputusan pimpinan | Sedang |
| Akuntansi · C-1, E-1, K-1, L-1 | **Jelaskan selisih** | Daftar masa atau pos terbuka, rincian yang sudah dicatat dan sumber pembanding yang belum tersedia | Sedang |
| Tim klien · Komunikasi dan Tugas Harian | **Ambil tindak lanjut** | Draf tugas dari kesepakatan, lengkap dengan kutipan asal, PIC dan tanggal bila disebut | Kecil–sedang |
| Operasional · Klien Masuk | **Bandingkan dengan kontrak** | Perbedaan lingkup jasa antara lampiran dan data serah terima, beserta saran SOP untuk dikonfirmasi | Sedang |
| Staf · Dashboard dan Tax Chat | **Tanya data yang bisa saya lihat** | Jawaban yang menunjuk langsung ke laporan atau proyek yang diizinkan | Sedang–besar |
| Klien · Portal | **Jelaskan permintaan ini** | Penjelasan sederhana untuk satu permintaan dan tautan unggah perusahaan yang sedang dipilih | Sedang |

Upaya kecil memakai data terstruktur di satu layar. Upaya sedang membutuhkan pencocokan sumber atau pembacaan berkas. Upaya besar melibatkan banyak format atau batas akses. Jika volume dokumen bulanan jauh lebih besar daripada kasus SP2DK, dahulukan SPT dan Bupot sesudah perbaikan faktur.

## Uji coba yang disarankan untuk Tax Audit

### Satu tombol di T-1

Staf membuka satu poin pada [formulir tanggapan](../app/Livewire/Projects/Components/ResponsePaperForms.php), lalu memilih **Periksa tanggapan**. Aplikasi menampilkan hasil di samping argumen. Pada uji coba pertama, hasil hanya bisa dibaca. Staf tetap mengubah teks melalui formulir yang sudah ada.

**Contoh dari [data simulasi PT Contoh Niaga](../database/seeders/ExplanationPaperDemoSeeder.php#L108)** · Poin 1, selisih peredaran Desember 2023

> **Sudah didukung** — B-1 mencatat pemuatan sembilan kargo pada 27–28 Desember. B-2 mencatat penerimaan uang muka pada 29 Desember.
>
> **Perlu dikonfirmasi** — A-1 mencantumkan serah terima Januari sebagai asumsi. Kedua bukti tersebut belum memastikan tanggal serah terima.
>
> **Langkah berikutnya** — Periksa permintaan berita acara di D-1. Jika masih terbuka, minta tanggal penerimaan barang beserta berita acaranya.

Contoh ini memperlihatkan manfaat pemeriksaan lintas lembar. Sebuah poin dapat memiliki dua lampiran dan tetap menyisakan pertanyaan penting. Ini contoh keluaran yang diharapkan, belum merupakan hasil pengujian model.

### Pembagian pekerjaan aplikasi, AI, dan reviewer

1. **Laravel memilih sumber.** Cari [poin T-1](../app/Services/Projects/ResponsePaper.php) dan [penjelasan A-1](../app/Services/Projects/ExplanationPaper.php) dengan `case_issue_id` yang sama, dalam proyek dan tahun pajak yang sesuai. Gunakan [revisi yang sedang ditampilkan](../app/Models/WorkingPaper.php) atau isi draf yang benar. Jika versi sumber lama tidak dapat dipastikan, beri tahu staf dan jangan mencampur riwayat dengan draf terkini.
2. **AI membandingkan teks.** Berikan pertanyaan DJP, fakta, asumsi, data yang masih dibutuhkan, argumen, dan deskripsi bukti yang terkait. Minta hasil per klaim dengan rujukan ke ID sumber yang disediakan. Tahap awal cukup memakai kolom [analisis](../app/Models/WorkingPaperIssueExplanation.php) dan [deskripsi bukti](../app/Services/Projects/EvidenceIndex.php). Beri label bahwa pemeriksaan hanya mencakup catatan staf. Membaca isi berkas dan menunjuk halaman adalah pengembangan berikutnya.
3. **Aplikasi memeriksa rujukan.** Tolak ID bukti asing. Tautan ke permintaan [D-1](../app/Services/Projects/DataRequestPaper.php) perlu dikonfirmasi jika hanya cocok secara teks. Satu berkas bisa mendukung beberapa poin. Kolom `pages` pada bukti menyatakan jumlah halaman, sehingga rujukan ke halaman tertentu perlu dicatat terpisah.
4. **Reviewer memutuskan.** AI tidak menetapkan sikap kantor, nilai yang diakui, dasar hukum, sanksi, atau persetujuan. Validasi nominal tetap di [ResponsePaper](../app/Services/Projects/ResponsePaper.php#L54). Jika kelak tersedia aksi menerapkan draf, pakai [jalur penyimpanan yang ada](../app/Livewire/Projects/Components/ProjectWorkingPaper.php#L298) dan periksa versi semua sumber agar hasil lama tidak menimpa koreksi baru.

### Dua pengembangan yang memakai sumber sama

- **Draf pengingat D-1.** [Formulir permintaan](../app/Livewire/Projects/Components/DataRequestPaperForms.php#L170) memisahkan keterangan untuk klien dan catatan internal. Kirim hanya nama dokumen, keterangan untuk klien, status dan tenggat klien dari baris yang dipilih. Jika permintaan sebagian tidak menjelaskan sisanya, tanyakan ke staf. [Daftar tindak lanjut](../app/Services/Projects/ClientDocumentFollowUp.php) mencakup satu klien dan dapat meliputi proyek lain, jadi batasi lagi untuk pesan khusus proyek. Bandingkan waktu menyusun pesan dengan templat sederhana.
- **Draf A-1 dari surat.** Salin pertanyaan apa adanya, pertahankan nomor poin dan halaman, lalu pisahkan jenis nilai sesuai [CaseIssue](../app/Models/CaseIssue.php). Cocokkan dengan [13 paket berisi 95 entri permintaan](../database/data/working-paper-request-packages.json). Staf memilih paket dan mengoreksi usulan sebelum daftar permintaan muncul di portal. Hindari mengubah nominal peredaran menjadi pokok pajak.

## Perbaikan pada AI yang sudah ada

### Faktur PPN

[Faktur baru](../app/Livewire/TaxReport/Ppn/InvoiceTable.php#L395) mengekstrak hingga 10 berkas secara berurutan melalui [Gemini dengan OpenAI sebagai cadangan](../app/Services/InvoiceAIService.php#L35). Staf meninjau dan memilih faktur yang disimpan. Jalur [Impor JSON](../app/Services/InvoiceJsonImportService.php) menerima hingga 300 baris, mencocokkan berkas, dan memeriksa masa, duplikasi, lawan transaksi, serta kecocokan angka. Saat ini alur JSON menyediakan [instruksi untuk menyalin data ke layanan AI di luar aplikasi](../resources/views/livewire/tax-report/ppn/bulk-invoice-json-import.blade.php#L56).

**Hasil uji lokal dengan data buatan** pada [fungsi jalur AI](../app/Services/InvoiceAIService.php#L631) dan [fungsi impor JSON](../app/Services/InvoiceJsonImportService.php#L346). Pengujian memanggil fungsi pembaca nilai secara terpisah, tanpa mengunggah file, memanggil model, atau menyimpan transaksi.

| Masukan | Jalur AI langsung | Jalur JSON |
|---|---|---|
| Tanggal kosong | Tanggal hari ini | Kosong, ditolak saat validasi |
| `2026-02-30` | `2026-03-02` | Kosong, ditolak saat validasi |
| `1.000.000,00` | 100.000.000 | 1.000.000 |
| `1000000` | 1.000.000 | 1.000.000 |

Prompt meminta angka bulat tanpa pemisah. Contoh nominal menunjukkan dampak jika jawaban model menyimpang dari format itu. Temuan ini tidak menunjukkan seberapa sering kesalahan terjadi di produksi.

**Urutan perbaikan**

1. Ubah hasil kedua jalur ke format bersama sebelum nilai dibersihkan. Ambil aturan validasi dari impor JSON dan gunakan kembali sebelum simpan. Jangan mengisi tanggal yang tidak terbaca secara otomatis.
2. Gunakan NPWP penjual dan pembeli untuk memeriksa posisi klien bila tersedia. [Jalur langsung](../app/Services/InvoiceAIService.php#L395) mengandalkan kemiripan nama pembeli. Bila identitas ambigu, minta staf memilih.
3. Tampilkan PPN terbaca dan [PPN hasil hitung aplikasi](../app/Livewire/TaxReport/Ppn/BulkInvoiceAIImport.php#L185) secara terpisah agar perbedaan terlihat. Pertahankan aturan revisi dan pengecualian faktur di [PpnBreakdown](../app/Services/TaxReport/PpnBreakdown.php).
4. Jalankan pemrosesan per berkas lewat antrean dengan penanda unik untuk mencegah simpan ganda. Tampilkan kegagalan per berkas, sediakan input manual, dan batasi penyedia yang boleh menerima dokumen. Hapus [pencatatan hasil ekstraksi mentah](../app/Services/InvoiceAIService.php#L380) dari log rutin.

### Tax Chat

[Halaman Tax Chat](../app/Filament/Pages/TaxChat.php#L27) disembunyikan dari menu dan memeriksa izin `tax-chat.*`. [TaxBotAgent](../app/Neuron/TaxBotAgent.php#L93) memakai koneksi MySQL aplikasi dan mengecualikan alat tulis. Pada definisi alat itu tidak terlihat pembatasan per klien, proyek, atau workspace.

Sebelum memperluas akses, ganti kueri bebas dengan beberapa fungsi baca khusus. Contohnya, pertanyaan “Apa yang perlu saya kejar minggu ini?” mengambil tenggat dari [TaxDeadlineService](../app/Services/TaxDeadlineService.php), proyek dari [HomeDashboard](../app/Services/Dashboard/HomeDashboard.php#L61), dan izin dari [Dashboard](../app/Filament/Pages/Dashboard.php). AI menyusun jawaban dari hasil yang sudah difilter. Bangun tautan dan angka akhir di server. Jika data tidak tersedia, tampilkan keterbatasan tersebut.

## Peta integrasi berikutnya

| Lokasi kode | Nilai tambah dan batas penerapan |
|---|---|
| [Unggah SPT](../app/Livewire/TaxReport/SptUpload.php#L127) · [Bukti potong](../app/Filament/Resources/TaxReportResource/RelationManagers/BupotsRelationManager.php#L107) | Ambil tanggal, nomor bukti, masa dan identitas sesuai jenis dokumen. Bupot dapat mengusulkan faktur terkait di laporan yang sama. Saat ini aksi simpan SPT menandai lapor dan bayar serta memicu notifikasi klien. Tampilkan pratinjau sebelum aksi itu dan pisahkan konfirmasi bayar dari pembacaan bukti lapor. |
| [Coretax](../app/Services/Projects/CoretaxReportImport.php) · [Ekualisasi](../app/Services/Projects/EqualizationPaper.php) · [Rekonsiliasi](../app/Services/Projects/ReconciliationPaper.php) · [Laporan keuangan](../app/Services/Projects/FinancialStatementsPaper.php) | Aplikasi sudah menyalin angka transaksi dan menghitung selisih. AI dapat memetakan kolom dari sumber yang formatnya berbeda serta menjelaskan rincian terbuka. Bedakan nilai kosong dari nol. Tandai dugaan penyebab sebagai pertanyaan sampai ada bukti. |
| [Ringkasan R-1](../app/Services/Projects/ExecutiveSummaryPaper.php) · [Risiko X-1](../app/Services/Projects/RiskPaper.php) | R-1 sudah menghimpun A-1, T-1, dan X-1. Bandingkan dua revisi yang jelas, tampilkan perubahan material dan sumbernya, lalu usulkan narasi untuk catatan pimpinan. Keputusan tetap diisi pimpinan. |
| [Komunikasi](../app/Livewire/Client/Management/KomunikasiTab.php) · [Percakapan](../app/Services/ChatService.php#L162) · [Kalender](../app/Services/CalendarService.php) | Gunakan hanya catatan rapat atau percakapan yang dipilih dan bisa diakses. Cocokkan usulan dengan tugas yang sudah dibuat oleh [alur proyek](../app/Services/Projects/ProjectCreator.php#L82) dan [aktivitas](../app/Models/UserActivity.php#L140). Staf menyetujui penugasan dan undangan. |
| [Klien Masuk](../app/Filament/Resources/ClientIntakeResource/Pages/ProsesClientIntake.php) · [Pencocokan klien](../app/Services/ClientManagement/ClientIntakeService.php#L176) | Pencocokan NPWP atau email dan saran kontrak sudah tersedia. Gunakan AI untuk membaca klausul layanan dari lampiran yang dipilih dan menunjukkan perbedaan dengan data serah terima. Tautkan kembali ke halaman sumber. |
| [Portal klien](../app/Support/ClientPortal/ClientContext.php) · [Dokumen](../app/Livewire/Client/Panel/DocumentTab.php) | Gunakan hanya informasi yang sudah dapat dilihat oleh perusahaan terpilih. Pisahkan riwayat antarperusahaan. Jangan menyertakan catatan staf, kredensial, atau analisis risiko internal. |

## Cara menilai hasil

- **Uji tanpa data produksi dulu.** Pakai [proyek contoh SP2DK](../database/seeders/Sp2dkProjectDemoSeeder.php) dan variasi dengan bukti hilang, dua tahun pajak, atau revisi baru. Tambahkan kasus tanggal tidak valid, jumlah berformat Indonesia, duplikat, dan NPWP yang tidak cocok pada [tes impor faktur](../tests/Unit/InvoiceJsonImportServiceTest.php).
- **Bandingkan alur lama dan baru** pada kasus yang setara. Catat median menit per poin sampai selesai ditinjau, persentase temuan yang dianggap berguna oleh reviewer, klaim tanpa dukungan yang terlewat, koreksi per kolom faktur, dan biaya per dokumen yang diterima.
- **Uji batas akses dan perubahan data.** Ulangi dengan perpindahan workspace, perubahan hak akses saat proses berjalan, pergantian perusahaan portal, serta revisi yang baru disimpan staf lain. Rujuk [tes proyek](../tests/Feature/Projects/ProjectWorkingPaperTest.php), [tes departemen](../tests/Feature/Access/DepartmentProjectAccessTest.php), dan [tes portal](../tests/Feature/ClientPortal/ClientPortalAccessTest.php).
- **Syarat perluasan uji coba.** Waktu pemeriksaan berkurang tanpa menaikkan kesalahan material. Hentikan perluasan jika ada data lintas klien, rujukan fiktif, perubahan status, atau pesan terkirim tanpa konfirmasi. Catat ID sumber, versi, model dan keputusan staf tanpa menyalin dokumen penuh ke log.
