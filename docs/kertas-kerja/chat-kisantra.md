# Kisantra AI

Buka **Kisantra AI** di sidebar staf atau **Tanya Kisantra AI** di detail proyek. Panel proyek memilih lembar aktif saat dibuka dari Kertas Kerja. Jika sedang meninjau revisi lama, periksa kembali sumber karena chat menggunakan revisi aktif. Klik ikon perluas untuk memperbesar panel. Setelah jawaban pertama, ikon buka halaman membawa percakapan yang sama ke halaman penuh.

## Mulai bertanya

Di halaman awal, biarkan **Otomatis** aktif dan langsung tulis pertanyaan. Anda tidak perlu memilih proyek. Jika beberapa proyek cocok untuk satu analisis, jawab pertanyaan lanjutan di chat dengan kode sumber seperti **S2** atau nama proyek.

![Halaman awal dengan riwayat tertutup dan kolom pertanyaan. Data simulasi.](../screenshots/kisantra-ai-chat.png)

| Pertanyaan | Cara aplikasi mencari data |
| --- | --- |
| “Ada berapa project sekarang?” | Menghitung proyek yang bisa Anda analisis dan merekapnya per status. |
| “Berapa proyek yang masih aktif?” | Menghitung proyek yang belum selesai atau ditutup, termasuk yang belum dimulai. |
| “Proyek mana yang tenggatnya paling dekat?” | Mengurutkan proyek berdasarkan tenggat. |
| “Departemen mana yang paling aktif?” | Merekap proyek yang terlihat di departemen workspace aktif, termasuk jumlah yang sedang dikerjakan dan yang lewat tenggat. Perbandingan antardepartemen memerlukan data dari masing-masing workspace. |
| “Coba jelasin yang S1.” | Membuka rincian sumber S1 dari jawaban terakhir, termasuk progres tahap, tugas dan persyaratan dokumen proyek bila tersedia. |
| “Berapa eksposur X-1 di proyek SP2DK Kesiapan kasus?” | Mencari proyek dan membaca angka dari lembar X-1. |
| “Cek bukti yang kurang.” | Jika beberapa proyek cocok, chat menampilkan tautan kandidat. Balas misalnya “S2, periksa bukti yang belum lengkap.” |
| “Ringkas jawaban tadi.” | Memakai riwayat terbaru tanpa mengambil ulang isi lembar. |

Daftar menampilkan maksimal 12 proyek per pencarian. Hitungan menggunakan seluruh hasil yang sesuai. Persempit pencarian dengan nama, status, tahun pajak, kode lembar, atau tenggat. Aplikasi menampilkan nama proyek sebagai tautan di jawaban dan menyertakannya saat disalin. Jika beberapa proyek memiliki nama yang sama, nama klien membantu membedakannya.

Selisih tenggat mengikuti tanggal pertanyaan dalam WITA. Tanggal sebelum hari ini dihitung sebagai lewat tenggat untuk proyek yang masih terbuka. Hari ini dihitung terpisah. Tujuh hari ke depan mencakup besok sampai tujuh hari setelah hari ini. Tenggat proyek bisa berbeda dari batas resmi pelaporan atau pembayaran. Saat membuka riwayat, pilih **Tanya ulang** untuk mendapatkan perhitungan terbaru.

## Membaca berkas proyek

Contoh pertanyaan untuk satu proyek adalah **“Jelaskan progres Lapor SPT Tahunan 2024. Cocokkan dokumen dengan daftar tugas, tunjukkan selisihnya, dan sarankan langkah berikutnya.”**

1. Saat satu proyek teridentifikasi, pertanyaan tentang progres atau dokumen dapat membuka **Berkas proyek**. Anda juga bisa mengeklik **Berkas** di samping kolom pertanyaan dan memilih proyek sendiri. Pencarian awal mencocokkan nama berkas dan sumbernya. Aplikasi memeriksa isi berkas terpilih di server saat Anda meninjau pilihan.
2. Pilih hingga lima berkas dari bukti B, permintaan data D-1, unggahan daftar tugas, atau hasil proyek. Untuk revisi terkunci, sumber B dan D-1 memakai salinan arsip yang tersedia. Unggahan tugas dapat diperiksa meski proyek belum memiliki kertas kerja.
3. Klik **Tinjau pilihan**. Jika memilih berkas sebelum menulis pertanyaan, klik **Lampirkan berkas**, ketik pertanyaan, lalu tekan kirim. Periksa nama berkas, jumlah halaman atau baris dan data proyek yang akan disertakan.
4. Centang persetujuan dan klik **Setujui & kirim** hanya jika Anda berwenang membagikan isi berkas ke OpenAI. Persetujuan diperlukan untuk setiap pertanyaan, termasuk saat **Tinjau dulu** mati. Pilih **Lanjut tanpa berkas** untuk memakai data proyek saja.
5. Periksa temuan dengan mengeklik rujukan. PDF dibuka pada halaman yang dikutip jika penampil mendukungnya. Untuk tabel, unduh berkas dan periksa nama lembar serta nomor baris. **Lampiran** menandai berkas yang disertakan tanpa kutipan spesifik. Aplikasi memeriksa ulang hak akses dan isi berkas saat tautan dibuka.

Batas gabungan per pertanyaan adalah 10 MB dan 20 halaman PDF termasuk gambar. Gunakan PDF tanpa kata sandi, JPG atau PNG hingga 25 megapiksel, XLSX atau CSV. Tabel dibatasi hingga 1.000 baris per berkas dan 120.000 byte data hasil ekstraksi secara keseluruhan.

PDF dan gambar dikirim utuh. Untuk CSV dan XLSX, aplikasi mengirim nilai tabel dari lembar yang terlihat. Baris dan kolom tersembunyi pada lembar tersebut dapat ikut terkirim. Isi berkas dapat memuat identitas klien dan data keuangan yang tidak disamarkan. Periksa terlebih dahulu.

## Riwayat percakapan

Riwayat tertutup saat halaman dibuka. Klik **Riwayat** di atas chat untuk menampilkan daftar percakapan di sebelah kiri. Klik ikon panel di samping **Percakapan** untuk menyembunyikannya kembali. Di layar kecil dan di panel proyek, klik ikon jam untuk membuka riwayat dari samping.

Gunakan **Baru** untuk memulai chat. Di **Aktif**, percakapan yang disematkan muncul paling atas. Pilih **Disematkan** untuk melihat percakapan tersebut saja, atau **Arsip** untuk menemukan dan memulihkan chat yang diarsipkan. Pencarian berdasarkan judul, proyek, atau klien tetap berlaku saat berpindah tab.

Arahkan kursor ke percakapan atau gunakan tombol Tab untuk menampilkan menu tiga titik. Di layar sentuh, tombol ini selalu terlihat. Dari menu ini Anda bisa mengganti judul, menyematkan, mengarsipkan, atau menghapus chat. Menutup riwayat tanpa berpindah chat mempertahankan draf dan posisi baca.

<img src="../screenshots/kisantra-ai-chat-history.png" width="340" alt="Riwayat di layar ponsel dengan data simulasi">

## Menanyakan cara memakai aplikasi

Coba ketik **“input faktur ke aplikasi ini”**. Untuk staf yang dapat membuka **Laporan Pajak**, Kisantra AI menjelaskan cara memilih periode dan klien, membuka **PPN → Faktur**, lalu memilih **Faktur baru** untuk PDF atau gambar, **Input manual**, atau **Impor JSON**. Di **Faktur baru**, pilih satu faktur per berkas lalu klik **Proses dengan ChatGPT**. Seluruh isi berkas akan dikirim ke OpenAI. Jika tombol input nonaktif, periksa kontrak PPN klien. Pengguna memeriksa dan menyimpan data di modul tersebut.

Panduan memakai daftar menu yang diperiksa sesuai akses workspace, petunjuk Laporan Pajak dan kertas kerja, serta nama lembar yang terdaftar di aplikasi. Petunjuk rinci belum mencakup semua modul. Chat tidak melihat layar pengguna atau membaca daftar faktur aktual. Untuk permintaan navigasi sederhana seperti contoh di atas, aplikasi melewati pencarian proyek. Riwayat percakapan terbaru tetap dapat disertakan untuk memahami pertanyaan lanjutan.

## Cara kerja pencarian baca saja

Dalam mode **Otomatis**, OpenAI memilih operasi dan filter melalui [function calling](https://developers.openai.com/api/docs/guides/function-calling/). Laravel memvalidasi pilihan, memeriksa kembali workspace dan izin pengguna, lalu membuat kueri dari daftar operasi yang tersedia. Model tidak menerima koneksi database atau alat untuk menjalankan SQL bebas. Pencarian menggunakan parameter terikat dan transaksi MySQL `READ ONLY` saat membuka transaksi baru. Penyimpanan riwayat chat berjalan terpisah.

Untuk menghitung proyek, server mengirim rekap angka ke model. Untuk pencarian beberapa proyek, server mengirim ringkasan terbatas. Permintaan rincian satu lembar hanya dibaca setelah proyek yang dimaksud jelas. Pertanyaan umum bisa dijawab tanpa data proyek. Salah tafsir tetap mungkin terjadi, terutama bila pertanyaannya singkat.

## Atur sumber bila perlu

- **Tanpa data proyek** memakai pertanyaan, riwayat percakapan ini, dan panduan aplikasi. Pilih ini jika tidak ingin aplikasi mengambil data proyek meski namanya disebut.
- **Semua proyek saya** atau **Klien** menggunakan ringkasan proyek yang boleh Anda analisis. Ringkasan dapat memuat status, tenggat, daftar lembar dan total eksposur X-1.
- **Proyek** memilih lembar menurut topik. Pertanyaan tentang bukti dapat memakai A-1, B dan T-1 bersama. Penjelasan proyek dapat menyertakan prioritas, peran Anda dalam tim, progres tahap, judul tugas terbuka, nama persyaratan dokumen yang tertunda dan data terpilih dari lembar yang ditampilkan. Persentase progres dihitung dari tahap yang selesai. Jika belum ada tahap, persentasenya belum diketahui.
- **Kertas kerja** membatasi sumber pada satu lembar aktif. Untuk memeriksa angka risiko, coba pilih X-1 dan tanyakan “Poin mana yang pokok atau sanksinya belum lengkap? Bedakan nilai kosong dengan nol.”

Dalam mode Otomatis, pertanyaan berikutnya dapat mencari proyek lain di workspace yang sama. Untuk beralih mode atau mengganti batas sumber manual, klik tombol sumber dan pilih yang baru. Aplikasi membuka chat terpisah dengan draf yang sedang Anda ketik. Riwayat lama tetap tersimpan terpisah.

## Periksa jawaban

Chat menampilkan judul, daftar, tabel, kutipan, dan penekanan Markdown pada jawaban baru maupun riwayat lama. Geser tabel ke samping untuk melihat kolom lain di layar sempit. Kode sumber di dalam teks bisa diklik jika aplikasi memiliki rujukan yang cocok. HTML, gambar, dan tautan buatan model tidak diaktifkan.

![Contoh tampilan jawaban dengan judul, daftar, tabel dan rujukan. Data simulasi.](../screenshots/kisantra-ai-chat-markdown.png)

1. Pada sumber manual, **Sumber** membuka pratinjau untuk pertanyaan yang sedang diketik. Aktifkan **Tinjau dulu** jika Anda ingin memeriksa sumber setiap kali data proyek disertakan. Dalam mode Otomatis, pertanyaan dikirim dulu untuk menentukan pencarian. Hasil pencariannya menunggu persetujuan Anda. Setelah meninjau, pilih **Setujui & kirim**. Bila sumber berubah, pengiriman dibatalkan agar Anda dapat meninjau ulang. Sakelar ini mati secara bawaan. Browser hanya menyimpan preferensi sakelar per akun dan workspace.
2. Klik nama proyek dalam jawaban untuk membuka proyek. Buka daftar sumber di bawah jawaban untuk memeriksa kode, tautan lembar, dan selisih tenggat saat jawaban dibuat. Tautan membuka data aktif saat diklik. Kode sumber bisa Anda sebut dalam balasan. Periksa kecocokan fakta dan angka sebelum mengambil keputusan.
3. Gunakan **Tanya ulang** untuk memuat pertanyaan sebelumnya ke kolom masukan dan menyuntingnya. Tombol **Salin** menyalin teks jawaban beserta format Markdown aslinya.

<img src="../screenshots/kisantra-ai-chat-sumber.png" width="320" alt="Pratinjau sumber X-1 di ponsel">

## Cakupan dan privasi

- Setiap percakapan dimiliki satu pengguna di satu workspace. Riwayat portofolio disembunyikan bila akses ke salah satu proyek sumber hilang. Izin proyek diperiksa kembali saat memuat chat dan mengirim pertanyaan.
- Nama klien yang dipilih dan beberapa pola identitas disamarkan secara otomatis. Periksa teks bebas karena penyamaran ini terbatas. Hindari memasukkan identitas pribadi, rahasia akses, atau data yang tidak boleh dibagikan.
- Mode Otomatis biasanya memakai dua permintaan ke OpenAI. Untuk menentukan pencarian, aplikasi mengirim pertanyaan, hingga dua pertanyaan sebelumnya, dan kode sumber sebelumnya. Untuk menyusun jawaban, aplikasi mengirim pertanyaan, hingga delapan pasang tanya jawab terakhir dan data sumber yang dipilih untuk pertanyaan itu. Server menyusun ulang masukan dari riwayat lokal dengan `store: false` pada Responses API. Lampiran hanya dikirim untuk pertanyaan yang disetujui. Jawaban sebelumnya dapat memuat informasi dari berkas tersebut.
- Nama berkas pada tautan diambil dari aplikasi. Lokasi penyimpanan dan catatan internal T-1 tidak disertakan dalam sumber yang dikirim ke model. Keterangan bukti B berasal dari catatan staf. Ringkasan C-1, L-1, P-1 dan U-1 tidak memuat seluruh transaksi.
- Chat bersifat baca saja. Untuk memakai berkas baru, unggah dahulu melalui modul proyek. Pencarian peraturan secara langsung dan pembaruan kertas kerja lewat chat belum tersedia.
- Judul, pertanyaan, jawaban dan rujukan disimpan terenkripsi oleh aplikasi. Riwayat tidak memuat salinan lengkap sumber. Jawaban yang terputus tidak disimpan sebagai jawaban selesai.

## Menjalankan fitur

Halaman tetap memakai URL `/tax-chat` dan konfigurasi [OpenAI kertas kerja](kisantra-ai.md#konfigurasi-server). Fitur membutuhkan workspace aktif, menu `tax-chat` yang terlihat, dan izin lama `tax-chat.*` dengan pola URL yang sesuai, atau peran super-admin. Untuk konteks proyek berlaku izin baca dan penulisan kertas kerja serta status klien aktif.

Jalankan migrasi, publikasikan aset Filament dan bangun tema saat memasang versi baru. Pastikan server meneruskan respons bertahap tanpa buffering pada `POST /tax-chat/stream`. Chat menggunakan [streaming Responses API](https://developers.openai.com/api/docs/guides/streaming-responses/) dan menyimpan pasangan tanya jawab setelah menerima konfirmasi selesai.

```sh
php artisan migrate
php artisan filament:assets
npm run build
vendor/bin/phpunit --filter TaxChatTest
node --test tests/JavaScript/tax-chat.test.js
```
