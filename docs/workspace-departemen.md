# Workspace proyek departemen

## Mengelola workspace

Admin dan super-admin dapat membuka **Administration → Atur Workspace** di `/workspaces`. Pilih **Buat workspace**, tentukan departemen yang sudah terdaftar, lalu isi nama yang akan tampil di bawah logo. Setiap departemen dapat memiliki satu workspace. Untuk membuat departemen baru, gunakan menu **Departemen**.

Foto profil workspace dapat diunggah saat membuat atau mengedit workspace (JPG, PNG, atau WebP hingga 2 MB). Pemilih di sidebar menampilkan foto dan jumlah anggota terdaftar. Workspace yang belum memiliki foto menggunakan inisial namanya.

Pilih anggota berdasarkan nama atau email. Satu staf dapat bergabung di beberapa workspace meskipun departemen kepegawaiannya berbeda. Melalui **Edit**, admin dapat mengganti nama, mengelola anggota, dan memilih menu yang disembunyikan. Penghapusan workspace mengakhiri akses melalui workspace tersebut dan mempertahankan data departemen beserta proyeknya.

## Berpindah dan mengakses proyek

Klik logo **Project Management** atau nama workspace di bagian atas sidebar, lalu pilih workspace tujuan. Pilihan terakhir disimpan per akun. Jika pilihan tersebut sudah dihapus atau aksesnya telah dicabut, aplikasi memilih workspace departemen kepegawaian bila tersedia, kemudian workspace pertama yang masih dapat diakses.

- Staf dan admin mengakses proyek pada departemen workspace aktif sesuai izin peran. Super-admin dapat memilih semua workspace dan tetap melihat satu departemen pada satu waktu.
- Contohnya, anggota Tax Audit dan Tax Compliance melihat proyek audit saat memilih Tax Audit. Beralih ke Tax Compliance mengganti daftar proyek dan menu yang tersedia.
- Proyek baru mengikuti departemen workspace aktif. Proyek tanpa departemen atau tanpa workspace perlu dipetakan agar dapat diakses.
- Menu yang disembunyikan juga dibatasi saat pengguna membuka alamat modul secara langsung. Menampilkan sebuah menu tetap memerlukan izin peran untuk membukanya. Staf yang kehilangan keanggotaan terakhirnya perlu ditambahkan kembali untuk mengakses modul workspace.
- Daftar proyek, pencarian, detail, kertas kerja, ekspor, agenda terkait proyek, dan aktivitas proyek mengikuti cakupan proyek pengguna. Akun portal klien memakai aturan akses portal tersendiri.

## Rilis dan pemeriksaan

Migrasi mengisi workspace awal untuk Tax Audit, Tax Compliance, dan departemen yang sudah memiliki staf internal atau proyek. Migrasi menyalin anggota berdasarkan departemen asal serta memakai nama workspace dan pengaturan menu pajak yang sudah ada. Tambahkan keanggotaan kedua dan seterusnya melalui **Atur Workspace**.

Setelah kode tersedia di server, jalankan dengan akun aplikasi.

```sh
php artisan migrate --force
php artisan optimize:clear
php artisan queue:restart
php artisan workspace:audit --details
```

Audit menampilkan anggota dan proyek per workspace, proyek yang perlu dipetakan, staf tanpa workspace, serta anggota tim proyek yang belum mendapat akses workspace terkait. Gunakan `php artisan workspace:audit --user=42 --details` untuk memeriksa cakupan departemen akun tertentu sebelum filter izin baca per proyek.
