# 10.3 Read → Break → Fix → Build

__Nama : Fabyo Nathanael Suoth__

__NIM : 10241027__

## READ

### 1. Matikan worker. Buat satu tugas baru. Buka tabel `jobs` — apa isinya?

Ketika `QUEUE_CONNECTION=database` dan worker tidak dijalankan, pekerjaan pengiriman notifikasi akan disimpan terlebih dahulu ke tabel `jobs`.

Event yang dipanggil ketika tugas diterbitkan berada di:

```text
app/Http/Controllers/AssignmentController.php
```

Contoh pemanggilan event:

```php
event(new AssignmentPublished($assignment->id));
```

Listener `SendAssignmentNotification` menggunakan `ShouldQueue`, sehingga proses pengiriman notifikasi tidak langsung dilakukan ketika dosen membuat tugas.

Akibatnya, tabel `jobs` akan menyimpan pekerjaan yang masih menunggu untuk diproses worker. Sementara itu, notifikasi belum masuk ke tabel `notifications`.

### 2. Baca kolom `payload`. Bisakah Anda mengenali nama Listener dan ID tugasnya?

Nama Listener dapat ditemukan pada isi kolom `payload`, yaitu:

```text
App\Listeners\SendAssignmentNotification
```

ID tugas juga tersimpan di dalam data Event `AssignmentPublished`, melalui properti `assignmentId`.

Contoh bagian data yang menunjukkan ID tugas:

```text
assignmentId
```

Dengan membaca informasi tersebut, kita dapat mengetahui Listener yang akan dijalankan dan tugas yang menjadi sumber notifikasi.

### 3. Jalankan `php artisan queue:work`, amati keluarannya. Periksa tabel `jobs` lagi.

Perintah untuk menjalankan worker:

```bash
php artisan queue:work
```

Worker akan mengambil pekerjaan yang masih menunggu di tabel `jobs`, kemudian menjalankan method `handle()` pada Listener `SendAssignmentNotification`.

Setelah pekerjaan berhasil diselesaikan, baris job akan dihapus dari tabel `jobs`. Hal ini menandakan bahwa pekerjaan tersebut sudah selesai diproses.

### 4. Periksa tabel `notifications`. Berapa baris yang muncul? Cocok dengan jumlah mahasiswa?

Setelah worker selesai, tabel `notifications` akan berisi notifikasi yang dikirimkan kepada mahasiswa yang terdaftar pada mata kuliah tersebut.

Jumlah notifikasi seharusnya mengikuti jumlah mahasiswa yang memenuhi syarat sebagai penerima, bukan jumlah seluruh mahasiswa di LMS.

Pada proyek ini, Listener mengambil mahasiswa melalui relasi mata kuliah dan memprosesnya menggunakan `chunkById(100)`.

```php
$assignment->course->students()
    ->where('role', 'mahasiswa')
    ->chunkById(100, function ($students) use ($assignment) {
        Notification::send($students, new NewAssignmentNotification(
            $assignment->id,
            $assignment->title
        ));
    });
```

Dengan demikian, mahasiswa dari mata kuliah lain tidak ikut menerima notifikasi tugas tersebut.

### 5. Baca kolom `data` pada satu notifikasi. Adakah yang tidak seharusnya tersimpan di situ?

Contoh isi kolom `data` pada tabel `notifications`:

```json
{"assignment_id":17,"title":"WEEK 10"}
```

Data tersebut hanya berisi ID dan judul tugas yang diperlukan untuk menampilkan informasi notifikasi.

Informasi seperti nilai mahasiswa, komentar penilaian pribadi, atau data sensitif lainnya tidak seharusnya dimasukkan ke dalam payload jika tidak diperlukan.

Sebaiknya notifikasi hanya menyimpan informasi seperlunya. Jika pengguna ingin melihat detail tugas atau nilai, aplikasi dapat mengambilnya melalui halaman yang sudah dilindungi oleh pemeriksaan hak akses.

## BREAK

### 1. Set `QUEUE_CONNECTION=database`, jangan jalankan worker, buat tugas baru

Prediksi: tugas tetap berhasil dibuat, tetapi notifikasi tidak langsung diterima mahasiswa karena pekerjaan masih berada di antrean database.

Hasil: proses pembuatan tugas dapat selesai tanpa menampilkan error. Namun, job tetap tersimpan pada tabel `jobs` dan belum menghasilkan notifikasi sampai worker dijalankan.

Hal ini dapat membuat pengguna mengira seluruh fitur berjalan normal, padahal proses pengiriman notifikasi belum selesai.

Kesimpulan: penggunaan driver `database` membutuhkan worker yang aktif agar pekerjaan dalam antrean dapat diproses.

### 2. Hapus `implements ShouldQueue` dari Listener, buat tugas untuk 40 mahasiswa

Lokasi: `app/Listeners/SendAssignmentNotification.php`.

Prediksi: Listener tidak lagi menggunakan antrean sehingga proses pengiriman notifikasi dilakukan langsung ketika event dipanggil.

Hasil: aplikasi harus menjalankan proses pengiriman kepada mahasiswa sebelum menyelesaikan request pembuatan tugas. Semakin banyak penerima, semakin besar pekerjaan yang harus ditangani dalam satu request.

Pada kode Listener, pengambilan data mahasiswa menggunakan `chunkById(100)` agar data diproses secara bertahap.

Kesimpulan: `ShouldQueue` membantu memisahkan proses pengiriman notifikasi dari request utama sehingga halaman tidak perlu menunggu seluruh pekerjaan selesai.

### 3. Ganti `QUEUE_CONNECTION=sync`, ulangi nomor 2

Prediksi: driver `sync` akan menjalankan pekerjaan secara langsung tanpa menunggu worker.

Hasil: pekerjaan tidak disimpan sebagai antrean yang menunggu worker. Method `handle()` dijalankan pada proses request yang sama.

Perbedaan ketiga kondisi:

- `database` tanpa worker: job menunggu di tabel `jobs`.
- Listener tanpa `ShouldQueue`: proses notifikasi dijalankan langsung.
- Driver `sync`: job yang menggunakan antrean tetap dijalankan langsung tanpa worker.

Kesimpulan: driver `sync` tidak memberikan keuntungan pemrosesan latar belakang karena pekerjaan tetap dilakukan saat request berlangsung.

### 4. Buat Notification melempar exception, jalankan worker

Prediksi: ketika terjadi exception, job dianggap gagal dan Laravel akan mencoba menjalankannya kembali sesuai batas percobaan yang ditentukan.

Hasil: konfigurasi Listener pada proyek menggunakan maksimal tiga percobaan (`tries = 3`) dengan jeda 10 detik (`backoff = 10`).

Jika seluruh percobaan gagal, job akan dipindahkan ke tabel `failed_jobs`. Informasi kegagalan tersebut dapat diperiksa untuk mengetahui penyebab pekerjaan tidak berhasil.

Method `failed()` pada Listener juga dapat digunakan untuk mencatat kegagalan ke log aplikasi.

Kesimpulan: tabel `failed_jobs` membantu pengembang menemukan pekerjaan yang gagal dan melakukan pemeriksaan sebelum mencoba menjalankannya kembali.

### 5. Hentikan worker di tengah pemrosesan job

Prediksi: job yang belum selesai tidak langsung dihapus dari antrean ketika worker berhenti secara mendadak.

Hasil: jika worker mati saat sedang memproses job, pekerjaan tersebut dapat tersedia kembali setelah waktu `retry_after` berakhir.

Pada konfigurasi proyek, nilai `retry_after` untuk driver database adalah 90 detik.

Jika worker dihentikan secara normal setelah menyelesaikan pekerjaan, job akan dihapus dari antrean. Namun, jika proses terhenti sebelum selesai, Laravel dapat memberikan pekerjaan tersebut kepada worker lain untuk dicoba kembali.

Kesimpulan: sistem antrean perlu memperhatikan kemungkinan job dijalankan lebih dari satu kali. Karena itu, proses di dalam Listener sebaiknya dirancang agar tidak menghasilkan data atau notifikasi ganda.

### 6. Masukkan nilai mahasiswa ke payload notifikasi, lalu buka tabel `notifications` sebagai admin

Prediksi: nilai mahasiswa yang dimasukkan ke payload akan tersimpan pada kolom `data` di tabel `notifications`.

Contoh data yang berisiko:

```php
$leakedPayload = [
    'assignment_id' => 10,
    'score' => 45,
    'feedback' => 'Jawaban perlu diperbaiki.',
];
```

Hasil: informasi nilai dan feedback akan tersimpan dalam bentuk JSON pada database. Pengguna yang memiliki akses langsung ke database dapat membaca informasi tersebut.

Hal ini dapat menjadi masalah apabila data penilaian pribadi dapat dilihat oleh pihak yang tidak berwenang.

Kesimpulan: payload notifikasi sebaiknya hanya berisi informasi yang diperlukan, seperti ID tugas atau ID submission. Detail nilai tetap harus diambil melalui halaman yang memiliki pemeriksaan otorisasi.

### 7. Panggil endpoint "tandai dibaca" dengan ID notifikasi orang lain

Prediksi: mahasiswa tidak boleh mengubah status notifikasi milik pengguna lain meskipun mengetahui ID notifikasinya.

Lokasi: `app/Http/Controllers/Api/NotificationController.php`.

Controller memeriksa kepemilikan notifikasi melalui:

```php
abort_unless(
    $notification->notifiable_type === $request->user()->getMorphClass()
        && (string) $notification->notifiable_id === (string) $request->user()->id,
    403,
    'Anda tidak memiliki akses ke sumber daya ini.'
);
```

Hasil: apabila Mahasiswa A mencoba menandai notifikasi milik Mahasiswa B sebagai sudah dibaca, sistem akan menolak permintaan tersebut dengan HTTP 403 Forbidden.

Status notifikasi milik Mahasiswa B juga tidak berubah.

Kesimpulan: setiap proses yang mengubah data notifikasi harus memeriksa apakah data tersebut benar-benar milik pengguna yang sedang login.

### 8. Kalau memakai Reverb: ganti `PrivateChannel` menjadi `Channel`, langganan channel orang lain

Prediksi: penggunaan `Channel` publik memungkinkan pengguna lain berlangganan saluran tanpa pemeriksaan kepemilikan seperti pada `PrivateChannel`.

Perbedaannya:

- `Channel` merupakan saluran publik yang tidak membutuhkan proses otorisasi private channel.
- `PrivateChannel` memerlukan pemeriksaan izin sebelum pengguna dapat berlangganan.
- `routes/channels.php` digunakan untuk menentukan pengguna yang diperbolehkan mengakses private channel.

Hasil: proyek KampusLMS saat ini tidak menggunakan Laravel Reverb. Package `laravel/reverb` tidak ditemukan dan file `routes/channels.php` juga tidak tersedia.

Oleh karena itu, percobaan mengganti `PrivateChannel` menjadi `Channel` belum dapat diterapkan pada konfigurasi proyek saat ini.

Kesimpulan: apabila fitur realtime nantinya digunakan untuk mengirim informasi pribadi, saluran harus menggunakan mekanisme privat dan dilengkapi pemeriksaan hak akses.

## Ringkasan

Pemrosesan antrean pada Laravel membantu aplikasi menjalankan pekerjaan yang tidak harus diselesaikan langsung ketika pengguna melakukan request. Dengan menggunakan `ShouldQueue` dan driver `database`, pekerjaan pengiriman notifikasi dapat disimpan terlebih dahulu sampai worker mengambil dan memprosesnya.

Worker harus selalu berjalan agar job tidak terus menumpuk di tabel `jobs`. Jika terjadi kegagalan, Laravel menyediakan pengaturan percobaan ulang dan tabel `failed_jobs` untuk membantu pemeriksaan. Selain itu, penggunaan driver `sync` membuat pekerjaan dijalankan langsung sehingga tidak memberikan manfaat pemrosesan di latar belakang.

Keamanan notifikasi juga perlu diperhatikan. Payload sebaiknya tidak menyimpan informasi pribadi seperti nilai mahasiswa, sedangkan endpoint untuk menandai notifikasi sebagai sudah dibaca harus memeriksa kepemilikan data. Jika aplikasi menggunakan fitur realtime, akses ke channel yang berisi informasi pribadi juga harus dilindungi.

Dengan demikian, sistem antrean dan notifikasi tidak hanya perlu berjalan dengan baik, tetapi juga harus memperhatikan keandalan proses, keamanan informasi, dan hak akses setiap pengguna.