<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## MySQL

The application uses MySQL by default. For local development, set the database values in `.env`, then start MySQL and phpMyAdmin with Docker Compose:

```sh
docker compose up -d mysql phpmyadmin
php artisan migrate
```

Set `DB_HOST=127.0.0.1`, `DB_PORT` to the published MySQL port, and configure `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `DB_ROOT_PASSWORD`. `MYSQL_FORWARD_PORT` and `PHPMYADMIN_FORWARD_PORT` control the local ports; open phpMyAdmin at `http://127.0.0.1:<PHPMYADMIN_FORWARD_PORT>`. MySQL data is persisted in the Compose `mysql_data` volume.

On shared hosting, use the database host, name, username, password, and port supplied by the hosting provider instead of the local Docker values. Back up the database before importing or running production migrations.

## Route optimization (TSP + OSRM)

Admin dapat membuka planner rute untuk memilih pengantaran aktif dan melihat pratinjau urutan, jarak, durasi, serta geometri jalan sebelum menetapkan rute ke kurir. Kurir yang telah menyelesaikan seluruh tugas dan rutenya berstatus selesai dapat menerima rute tambahan pada tanggal yang sama jika tersedia. Planner menggunakan OSRM Table untuk membuat matriks jarak jalan, lalu menghitung siklus dari depo, mengunjungi semua titik pengantaran, dan kembali ke depo. Semua jumlah pesanan memakai Nearest Neighbor untuk menyusun rute awal, lalu 2-opt memperbaiki urutan hingga tidak ada perbaikan lokal atau mencapai 20 putaran. Pendekatan heuristik ini skalabel tetapi tidak menjamin solusi global paling pendek. Urutan terpilih dikirim ke OSRM Route untuk geometri dan estimasi durasi. Durasi tidak memperhitungkan lalu lintas langsung.

Configure these values in `.env`:

```dotenv
OSRM_BASE_URL=http://localhost:5000
ROUTE_DEPOT_LATITUDE=-7.3414987
ROUTE_DEPOT_LONGITUDE=112.7677984
```

Jalankan server OSRM dengan profil `driving` di URL yang dikonfigurasi. Koordinat alamat pelanggan dikirim ke server OSRM, jadi gunakan endpoint tepercaya yang Anda kelola. Peta planner menggunakan tile OpenStreetMap di browser.

### Titik alamat otomatis

Di `/addresses`, pengguna dapat memakai lokasi perangkat atau memilih/menggeser marker pada peta. Koordinat mengisi otomatis setelah pengguna menekan tombol lokasi; pemilihan titik juga meminta reverse geocoding agar alamat lengkap (dan label bila tersedia serta masih kosong) terisi. Di checkout, pengguna menekan **Gunakan lokasi saya** untuk meminta lokasi perangkat, atau memilih titik manual pada peta. Alamat hasil geocoding hanya-baca di checkout; pengguna wajib mengisi label lokasi, nomor rumah, dan nama penerima. Nomor rumah dan penerima disimpan bersama alamat serta snapshot pesanan.

Reverse geocoding menggunakan layanan publik Nominatim. Konfigurasikan `NOMINATIM_BASE_URL`, `NOMINATIM_USER_AGENT` yang deskriptif, dan secara opsional `NOMINATIM_EMAIL`. Koordinat yang dipilih dikirim ke Nominatim; gunakan layanan sesuai kebijakan penggunaan Nominatim. Jika geocoding gagal atau alamat tidak ditemukan, pengguna dapat mengisi alamat secara manual. Akses lokasi browser memerlukan izin pengguna dan secure context (HTTPS atau `localhost`).

### Master wilayah layanan

Admin mengelola kode, kecamatan layanan, dan status wilayah dari menu **Master Wilayah**. Form menyediakan checkbox multi-pilih untuk seluruh 31 kecamatan Surabaya dan 18 kecamatan Kabupaten Sidoarjo. Nama dan label pendukung dibuat otomatis; alias yang sudah ada tetap digunakan internal untuk pencocokan alamat. Nama kecamatan aktif tidak boleh sama dengan kecamatan atau alias wilayah aktif lainnya agar deteksi alamat tidak ambigu. Daftar hanya menampilkan wilayah aktif secara default; admin dapat menampilkan wilayah nonaktif untuk mengaktifkannya kembali. Menonaktifkan wilayah tidak menghapus data atau riwayat. Wilayah yang memiliki kurir atau pesanan belum selesai tidak dapat dinonaktifkan. Wilayah nonaktif tidak digunakan untuk alamat atau penugasan baru, dan checkout dengan alamat tersimpan di wilayah tersebut akan meminta pelanggan memperbarui alamat atau menghubungi admin. Slot kurir tetap dikelola melalui menu **Kurir**.

### Rute dari depo

Pada detail pengantaran aktif, kurir dapat menekan **Tampilkan rute dari depo**. Aplikasi memakai koordinat depo (`ROUTE_DEPOT_LATITUDE` dan `ROUTE_DEPOT_LONGITUDE`) sebagai titik awal, lalu meminta OSRM Route menghitung jalan menuju koordinat alamat tujuan. Peta menampilkan depo, tujuan, garis rute, jarak, dan estimasi waktu. Fitur ini tidak memerlukan izin lokasi kurir.

### Kapasitas kendaraan dan wilayah kurir

Setiap produk memiliki `poin_muatan` yang dikalikan dengan jumlah item untuk menghitung total muatan kendaraan. Nilai bawaan adalah 1.00 poin; galon dan dus 1.5L memakai 1.00 poin, sedangkan dus botol 330ml/600ml dan gelas memakai 0.50 poin. Master Kendaraan menggunakan armada Elf (5 unit, kapasitas 200 poin), Ban Double/Truk Double (2 unit, kapasitas 400 poin), Gran Max (1 unit, kapasitas 150 poin), dan L300/Pikap (1 unit, kapasitas 150 poin). Status kapasitas adalah hijau di bawah 90%, kuning dari 90% sampai 100%, dan merah di atas 100%. Setiap kurir ditetapkan ke satu jenis kendaraan melalui profil kurir; jumlah penetapan dibatasi sesuai armada dan kendaraan itu dipakai saat validasi rute. Kurir dengan jenis lama harus ditetapkan ulang sebelum dapat menerima rute. Target sopir adalah 9 orang. Catatan truk tronton pabrik (4–5 truk per hari, sekitar 1.000 poin per truk) hanya menjadi estimasi informasi, tidak otomatis membuat transaksi barang masuk.

### Konfirmasi dan penugasan pesanan

Pesanan COD dikonfirmasi otomatis saat checkout dan dicatat lunas saat kurir menyelesaikan pengantaran. Pembayaran transfer manual ke rekening bank atau e-wallet tetap menunggu sampai admin menyetujui bukti pembayaran, lalu statusnya berubah otomatis menjadi dikonfirmasi. Tujuan pembayaran dikonfigurasi melalui `PAYMENT_BANK_NAME`, `PAYMENT_BANK_ACCOUNT_NAME`, dan `PAYMENT_BANK_ACCOUNT_NUMBER` di `.env`; pembayaran ini tidak terhubung ke API bank atau e-wallet. Admin tidak lagi menetapkan kurir dari halaman detail pesanan; penetapan kurir dilakukan saat menyusun dan menetapkan rute di menu Optimasi Rute. Status pengantaran diperbarui oleh kurir saat tugas dimulai dan diselesaikan.

### Minimum pemesanan dan harga galon

Produk dalam kategori Air Galon dan seluruh produk dengan satuan dus memiliki minimum pemesanan 50 unit per SKU. Untuk galon, jumlah 50–99 memakai harga eceran produk, sedangkan jumlah 100 atau lebih mendapat harga grosir sebesar 90% dari harga eceran. Tier dihitung terpisah untuk setiap SKU; diskon pembelian pertama tidak diterapkan pada baris yang sudah mendapat harga grosir. Harga tier yang berlaku disimpan pada item pesanan agar faktur dan riwayat tetap konsisten.

### Libur pengiriman

Admin dapat mengaktifkan atau membuka kembali pengiriman melalui tombol **Status pengiriman** di dashboard. Saat libur aktif, pelanggan melihat pemberitahuan dan tidak dapat menambah atau mengubah isi keranjang maupun membuat pesanan baru. Stok inventori tidak diubah, dan pesanan yang sudah dibuat tetap berjalan. Jalankan `php artisan migrate` untuk membuat penyimpanan status libur sebelum menggunakan fitur ini.

### Tarif ongkos kirim

Ongkos kirim dihitung dari jarak jalan pulang-pergi depo menggunakan OSRM, dibulatkan ke atas per kilometer. Jenis kendaraan mengikuti kendaraan terkecil yang kapasitasnya cukup untuk seluruh item pesanan. Tarif awal: sepeda motor Rp500/km, Tosa Rp1.000/km, pick up Rp1.000/km, truck Rp2.000/km, dan Ban Double/Truk Double Rp2.000/km, dengan ongkos minimum Rp5.000. Tarif dapat diubah melalui `DELIVERY_MINIMUM_FEE`, `DELIVERY_RATE_MOTOR_PER_KM`, `DELIVERY_RATE_TOSA_PER_KM`, `DELIVERY_RATE_PICKUP_PER_KM`, `DELIVERY_RATE_TRUCK_PER_KM`, dan `DELIVERY_RATE_BAN_DOUBLE_PER_KM` di `.env`. Checkout membutuhkan koordinat alamat dan OSRM yang dapat menghitung rute; jika tidak tersedia, pesanan tidak dapat dibuat. Alamat baru yang digunakan saat checkout otomatis disimpan ke akun pelanggan agar dapat dipilih kembali pada pesanan berikutnya.

Pelanggan memilih wilayah pada alamat pengantaran. Cakupan layanan dibagi ke WIL-1 (Surabaya tengah/selatan), WIL-2 (Surabaya timur/utara), WIL-3 (Surabaya barat), dan WIL-4 (Kabupaten Sidoarjo); daftar kecamatan setiap wilayah dikelola melalui checkbox di **Master Wilayah**. Rute untuk setiap wilayah dihitung menggunakan OSRM dari koordinat depo, tanpa batas jarak maksimum yang ditentukan aplikasi. Alamat lama yang belum memiliki wilayah akan dicocokkan ulang saat migrasi jika nama kecamatannya dikenali; alamat yang masih belum terpetakan perlu diperbarui sebelum pesanannya dapat ditugaskan atau dimasukkan ke rute.

### Batas waktu pembayaran transfer

Pesanan transfer harus dibayar dalam 24 jam sejak dibuat secara default. Atur `PAYMENT_BANK_TRANSFER_DEADLINE_HOURS` di `.env` untuk mengubah durasi. Jika tenggat habis tanpa bukti pembayaran, pesanan dibatalkan dan stok yang ditahan saat checkout dikembalikan. Bukti yang dikirim sebelum tenggat tetap mempertahankan stok selama admin melakukan verifikasi; jika bukti ditolak setelah tenggat, pesanan akan kedaluwarsa.

Jalankan `php artisan schedule:work` selama pengembangan agar pemeriksaan kedaluwarsa berjalan setiap menit. Di server, pastikan Laravel Scheduler dipanggil setiap menit. Pemeriksaan juga dapat dijalankan manual dengan `php artisan orders:expire-unpaid-bank-transfers`.

### Notifikasi status dan jadwal pengiriman

Pelanggan melihat notifikasi dalam aplikasi melalui menu **Notifikasi**. Notifikasi dibuat ketika rute baru dijadwalkan, status pengantaran berubah, atau admin mengubah tanggal rute yang belum dimulai. Pelanggan dapat membuka pesanan dari notifikasi dan menandainya telah dibaca.

### Satuan dan dimensi produk

Admin mengelola pilihan satuan melalui menu **Master Satuan**. Satuan produk yang sudah ada dan satuan bawaan tetap tersedia setelah migrasi; satuan nonaktif tidak dapat dipakai untuk produk baru, tetapi tidak mengubah produk lama. Formulir produk menyimpan panjang, lebar, dan tinggi dalam cm serta berat dalam gram. Dimensi boleh dikosongkan; jika salah satu ukuran dimasukkan, ketiga ukuran harus dilengkapi. Data ukuran saat ini hanya dicatat dan belum memengaruhi ongkos kirim atau perhitungan kapasitas kendaraan.

### Nomor telepon akun

Pendaftaran pelanggan mewajibkan nomor HP Indonesia dengan format lokal 10–13 digit yang diawali `08`, misalnya `081234567890`. Akun pelanggan lama yang belum mempunyai nomor telepon mendapat nomor dummy acak berawalan `080`; pelanggan dapat menggantinya dengan nomor HP aktif melalui halaman profil.

### Pencatatan barang masuk

Admin mengelola pemasok melalui menu **Pemasok**, lalu mencatat penerimaan persediaan dari menu **Barang Masuk** dengan memilih pemasok, memasukkan nomor invoice atau surat jalan dari pemasok, dan jumlah untuk satu atau beberapa produk. Stok bertambah dan rincian dokumen tersimpan bersama dalam satu transaksi; nomor dokumen harus unik. Pemasok yang dinonaktifkan tetap tampil pada dokumen lama tetapi tidak bisa dipilih untuk penerimaan baru. Dokumen lama yang dibuat sebelum fitur pemasok tersedia akan ditandai belum memiliki data pemasok. Nomor dokumen dan pemasok dicatat pada Kartu Stok untuk referensi retur. Stok awal diisi saat produk dibuat, sedangkan penambahan stok manual berikutnya dilakukan melalui pencatatan barang masuk. Riwayat penerimaan mencegah produk yang tercatat dihapus.

Menu **Kartu Stok** menampilkan saldo awal saat fitur diaktifkan dan seluruh perubahan berikutnya dari stok awal produk, barang masuk, checkout, pembatalan, barang rusak/retur, serta stock opname. Menu **Stock Opname** mencatat hitungan fisik untuk produk yang dipilih; produk yang dikosongkan dilewati, sedangkan angka 0 adalah hitungan sah. Selisih memperbarui stok dan masuk ke kartu stok bersama catatan opname dalam satu transaksi. Migrasi kartu stok membuat saldo pembuka berdasarkan stok saat ini; riwayat transaksi sebelum migrasi tidak direkonstruksi.

Menu **Barang Rusak/Retur** mencatat unit yang tidak lagi layak jual sebagai barang rusak atau retur ke pemasok aktif. Jumlah memakai satuan penjualan produk, mengurangi stok dan tercatat pada Kartu Stok; pengurangan tidak dicatat sebagai penjualan dan tidak mengubah pendapatan. Retur menyimpan relasi pemasok pada pergerakan stok.

### Faktur dan rekonsiliasi pembayaran

Setiap pesanan memiliki nomor faktur stabil dari tahun pesanan dan ID pesanan; faktur dapat dibuka terpisah dari detail pesanan oleh pemilik pesanan atau admin dan dicetak/disimpan sebagai PDF melalui dialog browser. Rekonsiliasi admin merangkum pembayaran lunas, tagihan terbuka, serta refund COD/transfer berdasarkan tanggal pesanan dan status terkini. Rekap memakai data internal aplikasi; pencocokan transfer dengan mutasi bank atau e-wallet tetap dilakukan manual.

### Split pengiriman berdasarkan kapasitas

Admin dapat memecah pesanan aktif yang muatannya melebihi kapasitas kendaraan aktif menjadi beberapa bagian dari detail pesanan. Jumlah setiap produk dialokasikan ke bagian dengan batas kapasitas yang dipilih, sementara item pesanan, stok, pembayaran, dan satu faktur utama tetap tidak berubah. Setiap bagian masuk sebagai pengantaran terpisah ke optimasi rute dan kapasitas dihitung dari item bagian itu, bukan seluruh pesanan. Pelacakan pelanggan dan portal kurir menampilkan bagian masing-masing; status pesanan dan pembayaran COD baru selesai setelah seluruh bagian terkirim. Split hanya tersedia sebelum pengantaran dijadwalkan atau dimulai.

Pesanan baru juga dapat dibagi otomatis saat checkout jika muatannya melebihi kapasitas armada terbesar. Ongkir dihitung untuk setiap bagian dan dijumlahkan menjadi satu biaya pada pesanan utama. Pelanggan tetap mendapatkan satu pesanan, satu faktur, dan satu pembayaran, sedangkan admin dan kurir melihat beberapa bagian pengiriman yang dapat dijadwalkan secara terpisah.

Pada daftar rute yang sudah ditetapkan, tombol **Tambah pesanan ke rute** dikunci saat muatan rute sudah mencapai atau melampaui kapasitas kendaraan kurir. Sisa kapasitas ditampilkan agar admin mengetahui apakah rute masih dapat menerima pesanan tambahan.

## Menyiapkan data demo

Seeder katalog produk dapat dijalankan secara terpisah dan tidak menimpa produk yang sudah ada:

```sh
php artisan db:seed --class=ProductCatalogSeeder
```

Unggahan foto produk disimpan pada disk publik. Jalankan `php artisan storage:link` sekali setelah setup agar foto yang diunggah dapat ditampilkan melalui `/storage`. Untuk memakai gambar yang ditemukan di browser, unduh/simpan gambar ke perangkat terlebih dahulu lalu pilih file JPEG, PNG, atau WebP (maks. 2 MB) pada formulir produk.

`DemoCourierRouteSeeder` membuat pelanggan, alamat, pesanan, pengantaran, dan rute OSRM demo. Jalankan setelah tersedia akun kurir dengan email `kurir.demo.20261003@example.test`, produk aktif `galon-aqua-19-liter`, serta OSRM yang dapat diakses aplikasi:

```sh
php artisan db:seed --class=DemoCourierRouteSeeder
```

Seeder aman dijalankan ulang saat rute demo sudah dibuat. Seeder akan berhenti dengan pesan kesalahan jika akun kurir belum tersedia, data pesanan demo telah berubah, OSRM tidak dapat menghitung rute, atau kurir sudah memiliki rute pada hari ini. Data akun dan rute demo hanya untuk pengembangan; jangan gunakan kredensial atau data demo pada deployment produksi.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
