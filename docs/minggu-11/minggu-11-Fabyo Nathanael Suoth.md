# 11.3 Read → Break → Fix → Build

Nama: Fabyo Nathanael Suoth  
NIM: 10241027

## READ

### 1. Hasil Pengukuran Performa

Pengukuran dilakukan pada tujuh halaman utama KampusLMS. Aspek yang diamati meliputi jumlah query database, waktu pemrosesan, dan penggunaan memori.

| Halaman | Jumlah Query | Waktu (ms) | Memori |
|---|---:|---:|---:|
| Daftar mata kuliah | 3 | 53,84 | 2,24 MB |
| Detail mata kuliah | 2 | 4,14 | 0,03 MB |
| Daftar tugas | 3 | 7,05 | 0,11 MB |
| Daftar pengumpulan (dosen) | 28 | 52,07 | 1,43 MB |
| Rekap nilai | 7 | 9,85 | 0,26 MB |
| Dashboard mahasiswa | 6 | 17,39 | 0,44 MB |
| Dashboard dosen | 7 | 5,97 | 0,07 MB |

### 2. Urutan Halaman Berdasarkan Jumlah Query (Terburuk)

Halaman daftar pengumpulan dosen memiliki jumlah query paling banyak, yaitu 28 query. Halaman tersebut perlu diperiksa karena kemungkinan terdapat pengambilan relasi secara berulang.

Urutan berdasarkan jumlah query terbanyak:

1. Daftar pengumpulan dosen: 28 query.
2. Rekap nilai: 7 query.
3. Dashboard dosen: 7 query.
4. Dashboard mahasiswa: 6 query.
5. Daftar mata kuliah: 3 query.
6. Daftar tugas: 3 query.
7. Detail mata kuliah: 2 query.

### 3. Menemukan Masalah N+1 Query

N+1 merupakan masalah ketika aplikasi mengambil data utama, kemudian menjalankan query tambahan berulang kali untuk mengambil relasi dari setiap data.

Contohnya, halaman pengumpulan dosen membutuhkan informasi mahasiswa dan tugas dari setiap submission. Jika relasi belum dimuat sebelumnya, Laravel dapat menjalankan query tambahan setiap kali relasi tersebut dipanggil.

Masalah ini dapat diatasi menggunakan eager loading pada `app/Http/Controllers/GradeController.php`:

```php
->with([
    'student',
    'assignment',
    'grade.grader',
])
```

Eager loading mengambil data relasi secara bersamaan sehingga jumlah query yang dijalankan menjadi lebih sedikit.

### 4. Memeriksa Query Menggunakan EXPLAIN

Pemeriksaan query dilakukan untuk mengetahui apakah database menggunakan index ketika mencari data tugas berdasarkan `course_id`.

Contoh perintah:

```sql
EXPLAIN QUERY PLAN SELECT * FROM assignments WHERE course_id = 1;
```

Hasil pemeriksaan:

```text
SEARCH assignments USING INDEX assignments_course_id_due_at_index (course_id=?)
```

Hasil tersebut menunjukkan bahwa SQLite menggunakan index `assignments_course_id_due_at_index` untuk mencari data berdasarkan `course_id`.

Project juga memiliki composite index `assignments_course_status_due_index` yang mencakup kolom `course_id`, `status`, dan `due_at`.

### 5. Mengapa Rekap Nilai Membutuhkan Banyak Proses?

Halaman rekap nilai menggabungkan beberapa informasi, seperti mahasiswa, mata kuliah, tugas, submission, dan hasil penilaian. Karena harus mengambil beberapa data yang saling berhubungan, prosesnya lebih kompleks dibandingkan halaman biasa.

Ketika jumlah mahasiswa dan tugas bertambah, data yang diproses juga semakin banyak. Oleh karena itu, penggunaan eager loading, pagination, dan index diperlukan untuk membantu menjaga performa halaman.

## BREAK

### 1. Mengaktifkan Model::preventLazyLoading()

Percobaan ini dilakukan untuk mendeteksi relasi yang dipanggil tanpa menggunakan eager loading.

Pengaturan dilakukan pada `app/Providers/AppServiceProvider.php`:

```php
if (! $this->app->isProduction()) {
    Model::preventLazyLoading();
}
```

Setelah diaktifkan, Laravel dapat mendeteksi pemanggilan relasi yang belum dimuat sebelumnya. Pada pengujian halaman pengumpulan dosen, ditemukan pemanggilan relasi `assignment` pada model `Submission` di file:

`resources/views/livewire/dosen/submission-status-list.blade.php`

### 2. Menghapus with() dari Controller

Percobaan dilakukan dengan membandingkan jumlah query pada halaman rekap nilai ketika menggunakan dan tidak menggunakan eager loading.

Hasil pengujian:

```text
Dengan eager loading    : 4 query
Tanpa eager loading     : 91 query
```

Ketika `with()` dihapus, Laravel mengambil data relasi secara terpisah setiap kali dibutuhkan. Akibatnya, jumlah query meningkat dari 4 menjadi 91.

Hal ini menunjukkan bahwa eager loading membantu mengurangi query berulang.

### 3. Membandingkan withCount() dengan count()

Percobaan ini bertujuan membandingkan penggunaan memori ketika menghitung jumlah mahasiswa dalam mata kuliah.

Metode pertama menggunakan `withCount()`:

```php
$coursesA = Course::withCount('students')->get();
$count = $c->students_count;
```

Metode kedua menggunakan `count()` pada relasi:

```php
$coursesB = Course::all();
$count = count($c->students);
```

Hasil pengukuran:

```text
withCount()                   : 8,95 KB
count($c->students)           : 419,55 KB
```

Penggunaan `count($c->students)` membutuhkan memori lebih besar karena seluruh data mahasiswa dimuat terlebih dahulu. Sementara itu, `withCount()` hanya mengambil jumlah relasinya dari database.

### 4. Menghapus Index pada assignments.course_id

Percobaan ini dilakukan untuk mengetahui pengaruh penghapusan index terhadap proses pencarian data.

Ketika index tersedia, database dapat mencari data dengan lebih efisien. Jika tidak ada index lain yang dapat digunakan, database mungkin harus memeriksa seluruh baris dalam tabel atau melakukan full table scan.

Namun, project juga memiliki composite index `assignments_course_status_due_index` yang diawali dengan kolom `course_id`. Karena itu, penghapusan satu index belum tentu menyebabkan full table scan.

### 5. Menambah Seeder Menjadi 300 Mahasiswa dan 1.000 Submission

Percobaan ini bertujuan mengetahui pengaruh bertambahnya jumlah data terhadap performa aplikasi.

Semakin banyak submission, semakin banyak pula data yang perlu diproses. Jika masih terdapat masalah N+1, jumlah query dan waktu pemrosesan dapat meningkat.

Penggunaan pagination sebanyak 20 data per halaman dan eager loading membantu membatasi jumlah data yang diproses dalam satu permintaan sehingga beban aplikasi lebih terkendali.

### 6. Menjalankan config:cache dan Memanggil env('APP_NAME')

Percobaan ini dilakukan untuk memahami penggunaan `env()` dan `config()` setelah konfigurasi Laravel disimpan dalam cache.

Contoh kode:

```php
$appNameViaConfig = config('app.name');
$appNameViaEnv = env('APP_NAME');
```

Setelah menjalankan `php artisan config:cache`, pemanggilan `env()` dari controller dapat menghasilkan nilai `null` karena Laravel menggunakan konfigurasi yang sudah disimpan dalam cache.

Untuk mengambil nama aplikasi dari controller, sebaiknya gunakan:

```php
config('app.name');
```

Fungsi `env()` digunakan di dalam file konfigurasi, sedangkan bagian aplikasi lainnya sebaiknya mengambil nilai melalui `config()`.

### 7. Menguji Cache Nilai Mahasiswa Selama 10 Menit

Percobaan ini dilakukan untuk mengetahui apakah perubahan nilai di database langsung ditampilkan ketika data sebelumnya masih tersimpan dalam cache.

Contoh perubahan nilai:

```php
$grade->score = 95.00;
$grade->save();
```

Jika cache belum dihapus, mahasiswa masih dapat melihat nilai lama meskipun nilai di database sudah berubah. Kondisi ini disebut stale data.

Pada project, penghapusan cache dashboard mahasiswa diterapkan melalui `GradeObserver`:

```php
$this->dashboardCache->forgetStudent(
    (int) $submission->user_id
);
```

Dengan mekanisme tersebut, cache dashboard mahasiswa dihapus ketika nilai berubah sehingga aplikasi dapat menampilkan informasi terbaru.

## Ringkasan

Pada Minggu 11, saya mempelajari cara mengukur performa aplikasi melalui jumlah query, waktu pemrosesan, dan penggunaan memori. Saya juga memahami bahwa masalah N+1 dapat dikurangi menggunakan eager loading, sedangkan `withCount()` lebih efisien untuk menghitung jumlah relasi tanpa memuat seluruh datanya. Penggunaan index membantu proses pencarian database, terutama ketika jumlah data bertambah. Selain itu, konfigurasi aplikasi sebaiknya diakses menggunakan `config()` setelah menjalankan `config:cache`. Penggunaan cache juga perlu dilengkapi mekanisme invalidasi agar perubahan data tidak menyebabkan informasi lama tetap ditampilkan kepada pengguna.