<?php

return [
    'A' => [
        'summary' => 'Uraikan apa yang dipertanyakan DJP dan bukti yang menjawab setiap poin.',
        'when' => 'Mulai di sini saat menerima surat dari Direktorat Jenderal Pajak (DJP). Satu poin mewakili satu pertanyaan yang perlu dijawab.',
        'steps' => [
            'Salin pertanyaan dari surat. Catat jenis dan nilai yang dipersoalkan agar tim tahu angka mana yang sedang dibahas.',
            'Tulis fakta yang terlihat dari dokumen dan tautkan buktinya. Pisahkan dugaan sementara dari fakta, lalu catat apa yang masih perlu dikonfirmasi ke klien.',
        ],
        'result' => 'Tim bisa melihat dasar penjelasan dan kekurangan bukti per poin. T-1 dapat menarik poin ini untuk menyusun tanggapan, X-1 dapat mengaitkannya ke risiko, dan R-1 merangkum hasilnya.',
        'example' => 'DJP menanyakan selisih penjualan Desember. Rekening koran menunjukkan tanggal pembayaran, tetapi tim masih memerlukan berita acara untuk memastikan kapan barang diserahkan.',
    ],
    'B' => [
        'summary' => 'Daftarkan dokumen bukti dan tunjukkan poin kasus yang didukung oleh masing-masing dokumen.',
        'when' => 'Gunakan saat berkas sudah tersedia dan tim perlu tahu dokumen mana yang mendukung suatu penjelasan.',
        'steps' => [
            'Pilih dokumen yang sudah diterima atau unggah berkas. Beri nama yang mudah dikenali, cantumkan asalnya, dan isi jumlah halaman jika diketahui.',
            'Pilih satu atau beberapa poin yang didukung. Tuliskan hal spesifik yang terlihat di dokumen, misalnya tanggal pembayaran atau jumlah yang ditransfer.',
        ],
        'result' => 'Setiap bukti punya indeks seperti B-1. Tim bisa membuka berkas dari poin terkait di A-1 dan melihat poin mana yang masih kekurangan bukti.',
        'example' => 'Satu rekening koran mendukung dua poin. Daftarkan sekali sebagai B-2, lalu tautkan ke kedua poin agar tim merujuk berkas yang sama.',
    ],
    'C' => [
        'summary' => 'Cocokkan data transaksi pajak dari arsip laporan klien dengan angka yang dilaporkan di SPT.',
        'when' => 'Gunakan untuk memeriksa satu masa pajak atau mencari bulan yang angkanya perlu ditelusuri. SPT adalah surat pemberitahuan pajak yang menjadi pembanding.',
        'steps' => [
            'Pilih kelompok data, misalnya faktur keluaran, faktur masukan, PPh 21, atau bukti potong. Gunakan “Ambil dari laporan” untuk mengambil data dari arsip Tax Report klien.',
            'Untuk rekap bulanan, lengkapi angka pembanding dari SPT. Buka “Pengujian silang” untuk melihat selisih serta nomor bukti potong diterima yang ganda atau identitas yang belum lengkap.',
        ],
        'result' => 'Tim tahu masa dan jenis transaksi yang perlu diperiksa. Dasar pengenaan pajak (DPP) dari SPT pada bagian faktur keluaran dapat diambil sebagai pembanding di E-1.',
        'example' => 'Arsip mencatat PPh dipotong Rp3 juta, sementara SPT mencatat Rp2 juta. Selisih Rp1 juta menjadi titik awal untuk memeriksa bukti potong bulan itu.',
    ],
    'D' => [
        'summary' => 'Pantau dokumen yang diminta dari klien, yang sudah diterima, dan yang masih perlu ditagih.',
        'when' => 'Gunakan sejak permintaan data pertama, terutama bila beberapa dokumen dikirim bertahap atau sudah diminta lewat bagian lain di aplikasi.',
        'steps' => [
            'Tambahkan dokumen satu per satu, muat paket permintaan, atau tautkan permintaan klien dan checklist proyek yang sudah ada. Tetapkan tenggat yang relevan.',
            'Catat status penerimaan dan bagian yang masih kurang. Buka lampiran pada baris permintaan untuk memeriksa isi kiriman.',
        ],
        'result' => 'Tim dapat melihat kemajuan, dokumen wajib yang belum lengkap, dan apa yang perlu disebutkan saat mengingatkan klien.',
        'example' => 'Tim meminta rekening koran seluruh bank. BCA sudah lengkap, tetapi Mandiri Januari–Juni belum masuk. Tandai “Sebagian” dan tulis periode yang masih ditunggu.',
    ],
    'E' => [
        'summary' => 'Bandingkan omzet di buku besar dengan angka pembanding PPN untuk menjelaskan selisih tiap bulan.',
        'when' => 'Gunakan ketika omzet menurut pembukuan berbeda dari dasar pengenaan pajak (DPP) pada faktur keluaran atau SPT Masa PPN.',
        'steps' => [
            'Isi omzet dari buku besar. Untuk pembanding, gunakan DPP faktur keluaran dari Tax Report atau ambil DPP menurut SPT dari C-1 pada tahun yang sama.',
            'Rinci nilai selisih per penyebab, misalnya uang muka, retur, atau penjualan yang kurang dilaporkan. Satu bulan boleh memiliki beberapa penyebab.',
        ],
        'result' => 'Terlihat berapa selisih yang sudah dijelaskan dan berapa yang masih harus ditelusuri. Bagian yang ditandai kurang lapor masuk ke angka potensi koreksi.',
        'example' => 'Omzet buku Desember Rp1,90 miliar dan DPP Rp4,04 miliar. Selisih buku dikurangi DPP adalah −Rp2,14 miliar. Telusuri apakah uang muka menjelaskan seluruh selisih itu.',
    ],
    'K' => [
        'summary' => 'Cocokkan setiap pos laporan keuangan dengan angka pada SPT dan jelaskan perbedaannya.',
        'when' => 'Gunakan ketika menelaah angka tahunan seperti pendapatan, penyusutan, atau biaya jamuan.',
        'steps' => [
            'Tambahkan satu pos per baris. Isi nilainya menurut laporan keuangan dan menurut SPT untuk periode yang sama.',
            'Jelaskan selisihnya. Gunakan beda waktu bila pengakuannya jatuh pada periode berbeda, atau beda tetap bila perlakuannya memang berbeda secara permanen.',
        ],
        'result' => 'Tim dapat menelusuri selisih per pos dan total menurut penyebab. Nilai pendapatan menurut laporan keuangan juga dapat dipilih sebagai pembanding di U-1.',
        'example' => 'Beban penyusutan di laporan keuangan Rp310 juta dan di SPT Rp280 juta. Telusuri selisih Rp30 juta lewat jadwal penyusutan sebelum menentukan penyebabnya.',
    ],
    'L' => [
        'summary' => 'Kelola pekerjaan penyusunan laporan keuangan, mulai dari kelengkapan bukti sampai pengecekan saldo.',
        'when' => 'Gunakan ketika tim sedang menyusun laporan keuangan dan perlu mengetahui langkah yang sudah tuntas serta saldo yang belum cocok.',
        'steps' => [
            'Pilih standar akuntansi yang digunakan. Di program kerja, catat penanggung jawab, status, dan tanggal penyelesaian tiap langkah.',
            'Nilai kelengkapan dokumen. Untuk pos seperti kas, bank, atau piutang, bandingkan saldo buku dengan sumber luar dan jelaskan selisihnya.',
        ],
        'result' => 'Tim dapat melihat progres penyusunan, bukti yang masih kurang, dan saldo yang perlu dibereskan sebelum laporan difinalkan.',
        'example' => 'Saldo bank di buku Rp100 juta, sedangkan rekening koran Rp102 juta. Catat selisih Rp2 juta dan telusuri transaksi yang belum dibukukan.',
    ],
    'P' => [
        'summary' => 'Uji apakah jumlah barang yang dilaporkan terjual sesuai dengan pergerakan persediaan.',
        'when' => 'Gunakan untuk memeriksa penjualan dari sisi jumlah fisik barang. Siapkan kartu stok, catatan pembelian atau produksi, dan rekap penjualan.',
        'steps' => [
            'Buat satu baris untuk tiap barang. Gunakan satuan yang sama dalam baris itu, misalnya sak, batang, atau kilogram.',
            'Isi stok awal, pembelian atau produksi, stok akhir, dan jumlah yang dilaporkan terjual. Lembar menghitung stok awal ditambah barang masuk, lalu dikurangi stok akhir.',
        ],
        'result' => 'Selisih menunjukkan jumlah unit yang perlu ditelusuri, misalnya melalui catatan barang rusak, pemakaian sendiri, atau dokumen penjualan.',
        'example' => 'Stok awal 100 sak, pembelian 60 sak, dan stok akhir 40 sak. Perhitungan menunjukkan 120 sak keluar. Jika penjualan tercatat 115 sak, telusuri 5 sak sisanya.',
    ],
    'R' => [
        'summary' => 'Satukan pokok kasus, sikap tim, dan potensi risiko untuk membantu pimpinan mengambil keputusan.',
        'when' => 'Buka saat pimpinan ingin memahami posisi kasus secara keseluruhan sebelum menentukan langkah berikutnya.',
        'steps' => [
            'Periksa lembar sumber untuk proyek dan tahun pajak yang sama. A-1 menyediakan poin dan kelengkapan penjelasan, T-1 menyediakan sikap dan nilai yang diakui, X-1 menyediakan potensi risiko.',
            'Baca hasil per poin, lalu tulis catatan pimpinan dan keputusan. Jika angka sumber perlu diperbaiki, lakukan perbaikannya pada lembar asal.',
        ],
        'result' => 'Pimpinan mendapat ringkasan nilai yang dipersoalkan, bagian yang diakui, dan total potensi risiko. Saat R-1 diajukan untuk review, sistem menyimpan salinan ringkasan revisi itu.',
        'example' => 'Dari dua poin DJP, satu masih menunggu bukti. Pimpinan bisa mencatat keputusan untuk meminta bukti tersebut sebelum menyetujui tanggapan akhir.',
    ],
    'S' => [
        'summary' => 'Perkirakan pokok kurang bayar dan bunga untuk beberapa skenario pajak.',
        'when' => 'Gunakan untuk membandingkan dampak keuangan dari asumsi yang berbeda, misalnya dua tanggal pembayaran untuk pokok kurang bayar yang sama.',
        'steps' => [
            'Buat skenario dan pilih dasar perhitungan. Isi pokok kurang bayar, masa pajak, serta tanggal yang diminta untuk skenario itu.',
            'Pilih tarif bulanan dari katalog atau masukkan asumsi manual. Periksa jumlah bulan, bunga, dan total untuk masing-masing skenario.',
        ],
        'result' => 'Tim memperoleh estimasi per skenario. Baca setiap baris sebagai satu kemungkinan tersendiri saat membandingkan pilihan.',
        'example' => 'Dengan asumsi pokok Rp10 juta, tarif 0,5% per bulan, dan durasi 2 bulan, bunganya Rp100 ribu. Total simulasi menjadi Rp10,1 juta.',
    ],
    'T' => [
        'summary' => 'Susun jawaban kepada DJP, termasuk sikap tim dan nilai yang diakui untuk tiap poin.',
        'when' => 'Gunakan setelah pertanyaan DJP dicatat di A-1 dan tim siap merumuskan jawaban berdasarkan hasil analisis.',
        'steps' => [
            'Tarik poin dari A-1. Untuk setiap poin, tentukan sikap tim, misalnya menolak, menerima sebagian, atau masih menelaah.',
            'Isi nilai yang diakui jika menerima sebagian. Tulis alasan, dasar hukum, dan rujukan bukti untuk jawaban ke DJP. Simpan pertimbangan khusus tim di catatan internal.',
        ],
        'result' => 'Tim memiliki rancangan tanggapan per poin beserta total nilai yang diakui dan dibantah. R-1 dapat membacanya untuk ringkasan pimpinan.',
        'example' => 'DJP mempersoalkan dasar pemotongan Rp212 juta. Jika tim mengakui Rp48 juta, T-1 menunjukkan Rp164 juta dibantah. Jelaskan dasar pembagian itu dalam jawaban.',
    ],
    'U' => [
        'summary' => 'Telusuri uang masuk ke rekening dan hitung bagian yang mengindikasikan omzet.',
        'when' => 'Gunakan ketika tim ingin menguji kewajaran pendapatan menggunakan mutasi rekening klien.',
        'steps' => [
            'Catat total uang masuk per rekening. Identifikasi dan jelaskan bagian yang berasal dari sumber lain, misalnya pinjaman atau transfer antar rekening sendiri.',
            'Periksa hasil pengurangan per rekening. Jika K-1 sudah memuat pendapatan, pilih pos yang sesuai untuk membandingkannya dengan total indikasi omzet.',
        ],
        'result' => 'Tim bisa melihat rekening yang menyumbang indikasi omzet dan selisih terhadap pendapatan pembanding jika tersedia.',
        'example' => 'Dari Rp500 juta yang masuk ke BCA, Rp80 juta adalah transfer dari rekening klien sendiri. Indikasi omzet dari rekening BCA menjadi Rp420 juta.',
    ],
    'X' => [
        'summary' => 'Nilai potensi dampak keuangan tiap isu dan tentukan tindakan yang disarankan.',
        'when' => 'Gunakan saat tim perlu memutuskan isu mana yang akan dipertahankan, dinegosiasikan, dibetulkan, atau dibawa ke pimpinan.',
        'steps' => [
            'Pilih poin dari A-1 atau buat isu tersendiri. Perkirakan potensi pokok pajak dan sanksinya. Isi nol bila salah satunya memang nihil.',
            'Nilai peluang posisi klien dapat dipertahankan, lalu pilih rekomendasi. Lembar menjumlahkan pokok dan sanksi untuk risiko yang kedua angkanya sudah terisi.',
        ],
        'result' => 'Tim mendapat estimasi potensi beban per isu dan totalnya. Peluang bertahan membantu memilih langkah penanganan, sedangkan R-1 dapat menampilkan total potensi beban dari X-1.',
        'example' => 'Satu isu memiliki potensi pokok Rp30 juta dan sanksi Rp7 juta. Eksposurnya Rp37 juta. Tim tetap bisa memilih untuk mempertahankan posisi jika buktinya kuat.',
    ],
];
