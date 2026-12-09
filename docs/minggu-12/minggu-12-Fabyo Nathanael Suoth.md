# 12.3 Read → Break → Fix → Build

Nama: Fabyo Nathanael Suoth  
NIM: 10241027

## READ

### 1. Konfigurasi Nginx dan Document Root

Konfigurasi Nginx dapat ditemukan pada file `nginx.conf`. Bagian yang menentukan document root adalah:

```nginx
root /var/www/html/public;
```

Folder `public` menjadi document root karena hanya folder tersebut yang boleh diakses langsung melalui browser. Folder utama proyek Laravel tidak boleh dijadikan document root agar file internal aplikasi tidak mudah diakses dari luar.

Nginx juga memiliki aturan untuk membatasi akses ke file tersembunyi:

```nginx
location ~ /\.(?!well-known).* {
    return 404;
}
```

Aturan tersebut membantu mencegah pengunjung membuka file seperti `.env`.

### 2. Perbandingan php artisan about Server dan Lokal

Perintah `php artisan about` digunakan untuk melihat informasi konfigurasi Laravel. Terdapat beberapa perbedaan antara lingkungan lokal dan production.

| Konfigurasi | Lokal | Production |
|---|---|---|
| Environment | local | production |
| Debug | true | false |
| Database | SQLite | MySQL 8.4.13 |
| Web server | PHP Artisan Serve | Nginx |
| PHP | PHP lokal | PHP 8.4 |
| Konfigurasi | Pengaturan lokal | Railway Variables |
| Asset | Vite development/build | Vite production build |

Pada production, `APP_DEBUG=false` digunakan untuk mencegah informasi teknis aplikasi muncul ketika terjadi kesalahan. Database production juga menggunakan MySQL Railway, sedangkan lingkungan lokal menggunakan SQLite.

### 3. Status Supervisor dan Jumlah Worker

Supervisor digunakan untuk mengelola proses yang berjalan di server, termasuk worker Laravel Queue.

Pada Dockerfile, aplikasi menjalankan PHP-FPM dan Nginx melalui perintah:

```dockerfile
php-fpm -D; exec nginx -g 'daemon off;'
```

Supervisor tidak dijalankan pada container aplikasi utama sehingga jumlah worker Supervisor pada container tersebut adalah 0.

Untuk memproses pekerjaan dalam antrean, Laravel membutuhkan worker yang dijalankan secara terpisah, misalnya menggunakan:

```bash
php artisan queue:work
```

### 4. Pemeriksaan Laravel Log

Log Laravel tersimpan pada:

```text
storage/logs/laravel.log
```

Pengaturan log dapat diperiksa melalui `config/logging.php`:

```php
'default' => env('LOG_CHANNEL', 'stack'),
```

Channel `stack` secara default menggunakan channel `single`. File log berisi catatan aktivitas aplikasi, peringatan, dan kesalahan yang terjadi selama aplikasi berjalan.

Entri terbaru dapat diperiksa untuk mengetahui masalah seperti kegagalan database, session, atau proses aplikasi. Sementara itu, log Nginx diarahkan ke standard output dan standard error agar dapat dilihat melalui Railway service logs.

### 5. Pemeriksaan HTTPS Menggunakan curl

Pemeriksaan dilakukan menggunakan tiga perintah berikut:

1. Memeriksa respons halaman utama:

```bash
curl -I https://kampuslms-kelompok-03-production.up.railway.app
```

Respons HTTP 200 menunjukkan bahwa halaman utama berhasil memberikan respons.

2. Memeriksa akses melalui HTTP:

```bash
curl -I http://kampuslms-kelompok-03-production.up.railway.app
```

Akses HTTP sebaiknya diarahkan ke HTTPS agar komunikasi antara browser dan server menggunakan koneksi terenkripsi.

3. Memeriksa endpoint health check:

```bash
curl -I https://kampuslms-kelompok-03-production.up.railway.app/up
```

Respons HTTP 200 menunjukkan bahwa endpoint health check Laravel dapat diakses.

### 6. Pengujian Aplikasi Melalui HP

Pengujian dilakukan dengan membuka aplikasi melalui browser HP menggunakan alamat production:

https://kampuslms-kelompok-03-production.up.railway.app

Beberapa bagian yang diperiksa adalah login, dashboard, daftar mata kuliah, halaman tugas, dan fitur notifikasi.

Tampilan responsif seharusnya menyesuaikan ukuran layar HP. Bagian tabel dan daftar yang memiliki banyak kolom perlu diperhatikan karena berpotensi terpotong atau sulit dibaca pada layar kecil.

## BREAK

### 1. Mengubah APP_DEBUG Menjadi true dan Memicu Error

Percobaan dilakukan dengan mengaktifkan `APP_DEBUG=true`, kemudian membuat error pada halaman yang menerima form.

Ketika debug aktif, Laravel dapat menampilkan informasi teknis seperti stack trace, lokasi file, baris kode, isi form, cookie session, dan query SQL. Informasi tersebut dapat dimanfaatkan pihak lain untuk memahami struktur aplikasi.

Karena itu, pengaturan debug harus tetap `false` pada production agar informasi internal tidak ditampilkan kepada pengunjung.

### 2. Mengubah Document Root Nginx ke Akar Proyek

Percobaan dilakukan dengan mengarahkan document root ke `/var/www/html`, kemudian menghapus sementara aturan perlindungan file tersembunyi.

Jika konfigurasi tersebut diterapkan, file internal seperti `.env`, `composer.json`, dan `storage/logs/laravel.log` berpotensi diakses melalui browser. File tersebut dapat mengandung informasi konfigurasi, struktur aplikasi, dan rahasia penting.

Aturan pemblokiran file tersembunyi merupakan perlindungan tambahan, tetapi tidak menggantikan pengaturan document root yang benar. Document root tetap harus diarahkan ke folder `public`.

### 3. Menjalankan config:cache Ketika env() Digunakan di Controller

Percobaan ini bertujuan melihat perubahan hasil pemanggilan `env()` setelah konfigurasi Laravel disimpan dalam cache.

Setelah menjalankan:

```bash
php artisan config:cache
```

Pemanggilan `env()` dari controller dapat menghasilkan nilai `null` karena Laravel menggunakan konfigurasi yang sudah dikompilasi.

Penggunaan yang disarankan pada controller adalah:

```php
config('app.name');
```

Dengan demikian, nilai konfigurasi tetap dapat diambil meskipun konfigurasi sudah disimpan dalam cache.

### 4. Menghentikan Supervisor dan Membuat Tugas Baru

Percobaan dilakukan dengan menghentikan worker, kemudian membuat tugas baru melalui aplikasi.

Ketika tugas diterbitkan, Event `AssignmentPublished` akan memicu Listener `SendAssignmentNotification`. Karena listener menggunakan `ShouldQueue`, pekerjaan dimasukkan ke antrean database.

Jika worker berhenti, pekerjaan tersebut belum diproses sehingga notifikasi tidak langsung masuk ke tabel `notifications`. Notifikasi baru diproses setelah worker dijalankan kembali.

### 5. Melakukan Deployment Tanpa queue:restart

Worker Laravel merupakan proses yang berjalan terus-menerus dan dapat menyimpan kode aplikasi yang sudah dimuat sebelumnya.

Jika kode baru sudah di-deploy tetapi worker tidak dimulai ulang, worker yang masih berjalan berpotensi menggunakan implementasi kode lama.

Untuk meminta worker memuat ulang kode, gunakan perintah:

```bash
php artisan queue:restart
```

Perintah tersebut meminta worker menyelesaikan pekerjaan yang sedang berjalan sebelum berhenti. Selanjutnya, process manager dapat menjalankan worker kembali dengan kode terbaru.

### 6. Mengubah Izin Folder storage Menjadi 555

Percobaan dilakukan dengan mengubah izin folder `storage` menjadi 555.

Folder tersebut digunakan Laravel untuk menyimpan log, cache, session, dan file aplikasi. Izin 555 hanya memberikan hak baca dan eksekusi sehingga proses aplikasi tidak dapat menulis file baru.

Akibatnya, proses yang membutuhkan penulisan data dapat mengalami error 500. Bahkan, Laravel mungkin tidak dapat mencatat kesalahan ke file log karena tidak memiliki izin menulis.

Izin folder harus disesuaikan dengan pengguna yang menjalankan proses aplikasi, misalnya `www-data`.

### 7. Mengatur upload_max_filesize Menjadi 1M dan Mengunggah File 3 MB

Percobaan dilakukan dengan membatasi ukuran upload PHP menjadi 1 MB, kemudian mencoba mengunggah file berukuran 3 MB.

Meskipun validasi Laravel mengizinkan ukuran hingga 5 MB melalui `max:5120`, PHP tetap memiliki batas upload tersendiri.

Karena ukuran file melebihi batas PHP, proses upload dapat ditolak sebelum file diperiksa oleh validasi Laravel. Oleh sebab itu, `upload_max_filesize` dan `post_max_size` harus disesuaikan dengan kebutuhan aplikasi.

### 8. Mengakses Situs Melalui HTTP Saat SESSION_SECURE_COOKIE=true

Cookie session dengan atribut `Secure` hanya dikirim oleh browser melalui koneksi HTTPS.

Jika aplikasi dibuka menggunakan HTTP, browser tidak mengirim cookie session tersebut. Akibatnya, session login tidak dapat dipertahankan dan pengguna berpotensi kembali ke halaman login.

Oleh karena itu, pengaturan `SESSION_SECURE_COOKIE=true` perlu digunakan bersama HTTPS pada lingkungan production.

## Ringkasan

Pada Minggu 12, saya mempelajari konfigurasi server production, penggunaan Nginx, pemeriksaan log, serta pengujian koneksi HTTPS. Saya juga memahami pentingnya menjaga keamanan aplikasi melalui pengaturan `APP_DEBUG=false` dan document root yang mengarah ke folder `public`. Selain itu, worker Queue harus dikelola dengan benar agar notifikasi tetap diproses setelah deployment. Pengaturan izin folder, batas upload PHP, dan keamanan cookie session juga perlu diperhatikan agar aplikasi dapat berjalan dengan baik dan aman di lingkungan production.