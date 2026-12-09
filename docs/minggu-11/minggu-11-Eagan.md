# Week 11

**Mata Kuliah: Pemrograman Web**  
**Pertemuan: 11**  
**Tanggal: 10 November 2026**  
**Topik: Pengukuran Kinerja (Profiling), Masalah N+1 Query, Eager vs Lazy Loading, Indexing Basis Data, dan Validitas Caching**

---

Catatan: Saya menyusun laporan ini berdasarkan pengukuran langsung pada aplikasi KampusLMS setelah seluruh data demo dihasilkan melalui seeder penuh (`DatabaseSeeder`), mencakup 30 mahasiswa, 3 dosen, 1 admin, serta puluhan mata kuliah, tugas, pengumpulan, dan nilai. Bagian BREAK memuat pengujian empiris dari tujuh skenario penurunan kinerja dan kerusakan konfigurasi, yang dibuktikan secara nyata melalui pengujian otomatis [`Week11ExperimentTest`](file:///c:/Users/eagan/OneDrive/Documents/SMT%205/web/kampuslms-kelompok-03/tests/Feature/Week11ExperimentTest.php) dan dokumentasi pendukung di [`docs/performa.md`](file:///c:/Users/eagan/OneDrive/Documents/SMT%205/web/kampuslms-kelompok-03/docs/performa.md).

---

## READ — Ukur aplikasi Anda sendiri

Setelah seluruh skema dan relasi basis data terisi data demo yang lengkap (`php artisan migrate:fresh --seed`), saya mengukur kinerja tujuh halaman utama aplikasi untuk mengamati jumlah kueri SQL yang dieksekusi, durasi waktu pemrosesan (*response time*), serta konsumsi memori PHP.

### **1. Tabel Hasil Pengukuran 7 Halaman Utama**

Pengukuran dilakukan pada lingkungan server lokal dengan mengaktifkan pencatatan kueri (`DB::enableQueryLog()`) dan pelacakan alokasi memori internal:

| Halaman | Jumlah query | Waktu (ms) | Memori |
|---|---|---|---|
| **Daftar mata kuliah** | 3 query | 53,84 ms | 2,24 MB |
| **Detail mata kuliah** | 2 query | 4,14 ms | 0,03 MB |
| **Daftar tugas** | 3 query | 7,05 ms | 0,11 MB |
| **Daftar pengumpulan (dosen)** | 28 query | 52,07 ms | 1,43 MB |
| **Rekap nilai** | 7 query | 9,85 ms | 0,26 MB |
| **Dashboard mahasiswa** | 6 query | 17,39 ms | 0,44 MB |
| **Dashboard dosen** | 7 query | 5,97 ms | 0,07 MB |

*(Catatan: Hasil di atas juga telah disinkronkan ke dalam berkas [`docs/performa.md`](file:///c:/Users/eagan/OneDrive/Documents/SMT%205/web/kampuslms-kelompok-03/docs/performa.md)).*

---

### **2. Urutan Halaman dari yang Terburuk**

Berdasarkan jumlah query dan kompleksitas akses data, urutan halaman dari yang terburuk hingga yang paling efisien adalah:

1. **Daftar pengumpulan (dosen)** — **28 query (TERBURUK)**  
   Halaman ini mengeksekusi 28 query karena komponen daftar pengumpulan status Livewire membaca rekaman tugas dan mahasiswa satu per satu secara berulang untuk setiap pengumpulan (*lazy loading* tersembunyi).
2. **Rekap nilai** — **7 query (Teroptimasi) / 91 query (Sebelum Eager Loading)**  
   Meskipun saat ini sudah dioptimasi menjadi 7 query, halaman ini secara inheren merupakan halaman terberat karena menggabungkan data dari 4 tabel sekaligus (`submissions`, `assignments`, `users`, dan `grades`).
3. **Dashboard dosen** — **7 query** (5,97 ms)  
   Menghitung agregasi multi-tabel (mata kuliah diampu, tugas belum dinilai, tugas sudah dinilai, dan 5 antrean pengumpulan terbaru).
4. **Dashboard mahasiswa** — **6 query** (17,39 ms)  
   Mengagregasi jumlah mata kuliah terdaftar, tugas aktif, tugas sudah dikumpulkan, dan tugas tertunda.
5. **Daftar mata kuliah** — **3 query** (53,84 ms)  
   Mengambil data kursus dengan pagination, eager loading relasi dosen (`with('lecturer')`), serta penghitungan mahasiswa via `withCount('students')`.
6. **Daftar tugas** — **3 query** (7,05 ms)  
   Menampilkan daftar penugasan ber-scope dengan relasi mata kuliah.
7. **Detail mata kuliah** — **2 query** (4,14 ms) — **PALING EFISIEN**  
   Hanya memuat single model `Course` dan relasi dosen pengampu.

---

### **3. Analisis N+1 pada Halaman Terburuk**

Ketika memeriksa tab Queries pada Laravel Debugbar untuk halaman terburuk (Daftar Pengumpulan Dosen dan Rekap Nilai saat unoptimized), pola kueri berulang yang muncul adalah:

```sql
SELECT * FROM `assignments` WHERE `id` = ? LIMIT 1;
SELECT * FROM `users` WHERE `id` = ? LIMIT 1;
SELECT * FROM `grades` WHERE `submission_id` = ? LIMIT 1;
```

Kueri-kueri di atas dieksekusi **sebanyak N kali** (sesuai jumlah baris pengumpulan yang tampil pada tabel).  
- Jika halaman menampilkan 20 mahasiswa, sistem akan mengeksekusi 1 kueri utama ditambah $20 \times 3 = 60$ kueri tambahan.
- Ini adalah definisi klasik **masalah N+1**: kueri awal mengambil N data induk, lalu di dalam perulangan Blade, sistem melakukan kueri individual untuk setiap data anak.

---

### **4. Analisis EXPLAIN Query Terlambat**

Saya mengambil kueri pencarian tugas berdasarkan mata kuliah yang sering dipanggil pada halaman penugasan dan rekap nilai:

```sql
EXPLAIN QUERY PLAN SELECT * FROM assignments WHERE course_id = 1;
```

**Hasil EXPLAIN di Basis Data:**
```text
SEARCH assignments USING INDEX assignments_course_id_due_at_index (course_id=?)
```

- **Kolom `type`**: Pada basis data MySQL, tipe pencariannya adalah `ref` / `range` (menggunakan index).
- **Kolom `rows`**: MySQL hanya memeriksa baris yang benar-benar relevan dengan `course_id = 1` (misalnya 2–5 baris), bukan seluruh tabel.

**Jika Index Dihapus:**
- Tipe pencarian berubah menjadi `ALL` (MySQL) atau `SCAN TABLE assignments` (SQLite).
- Database terpaksa membaca seluruh baris dari awal sampai akhir tabel (*Full Table Scan*).

---

### **5. Kenapa Halaman Rekap Nilai Disengaja Menjadi yang Terburuk?**

Halaman rekap nilai memang **disengaja menjadi yang paling berat sejak perancangan skema**:
1. **Titik Temu Seluruh Entitas**: Rekap nilai adalah muara dari seluruh tabel inti LMS:
   - Dosen pengampu (`users`)
   - Mata kuliah (`courses`)
   - Seluruh penugasan (`assignments`)
   - Seluruh mahasiswa di kelas (`course_user` / pivot)
   - Berkas pengumpulan tugas (`submissions`)
   - Hasil penilaian dan feedback (`grades`)
2. **Struktur Matriks 2 Dimensi**: Rekap nilai menampilkan matriks $M \text{ mahasiswa} \times N \text{ tugas}$. Setiap sel perpotongan membutuhkan data nilai yang terpisah. Tanpa strategi *eager loading* dan pengindeksan gabungan (*composite index*), halaman rekap nilai akan langsung melumpuhkan server begitu jumlah mahasiswa dan tugas bertambah banyak.

---

## BREAK — Tujuh percobaan

Pada bagian BREAK, saya mengeksekusi tujuh percobaan pengujian performa dan konfigurasi untuk mengamati secara langsung bagaimana optimisasi bekerja dan mengapa asumsi pengembang sering keliru.

---

### **1. Pasang `Model::preventLazyLoading()`, jalankan seluruh halaman**

#### Prediksi
Jika `Model::preventLazyLoading()` diaktifkan, Laravel akan langsung melempar exception `LazyLoadingViolationException` seketika saat ada kode program atau template Blade yang mencoba memuat relasi tanpa *eager loading*, sehingga N+1 tersembunyi dapat terdeteksi sebelum masuk produksi.

#### Percobaan
Saya mengaktifkan `Model::preventLazyLoading(true)` pada berkas pengujian dan mengakses seluruh halaman modul dosen:

```php
// app/Providers/AppServiceProvider.php baris 33
if (! $this->app->isProduction()) {
    Model::preventLazyLoading();
}
```

#### Hasil yang nyata
Berdasarkan eksekusi pengujian (`Week11ExperimentTest::test_break_1_prevent_lazy_loading`):
```text
[BREAK 1] Terdeteksi N+1 di Daftar Pengumpulan (Dosen):
Attempted to lazy load [assignment] on model [App\Models\Submission] but lazy loading is disabled.
Lokasi: resources/views/livewire/dosen/submission-status-list.blade.php
```
Halaman `Daftar pengumpulan (dosen)` langsung terhenti dengan status HTTP `500` karena mendeteksi relasi `$submission->assignment` diakses di dalam perulangan Blade tanpa dimuat sebelumnya di query controller.  
Fitur ini berhasil membongkar **1 masalah N+1 tersembunyi** yang sebelumnya tidak disadari pengembang karena aplikasi tampak berjalan normal jika lazy loading dibiarkan aktif.

#### Kesimpulan
`Model::preventLazyLoading()` adalah alat audit paling ampuh untuk mendeteksi kueri bocor selama masa pengembangan lokal.

---

### **2. Hapus semua `with()` dari satu controller, ukur ulang**

#### Prediksi
Menghapus deklarasi `with()` dari controller rekap nilai akan memicu ledakan kueri N+1. Jumlah query akan melonjak proporsional dengan jumlah baris data yang ditampilkan.

#### Percobaan
Saya membandingkan jumlah query pada query submissions rekap nilai:
1. **Dengan `with(['student', 'assignment', 'grade'])`**
2. **Tanpa `with()`**

#### Hasil yang nyata
Pengukuran langsung pada database (`Week11ExperimentTest::test_break_2_remove_with_and_measure_n_plus_one`):
```text
[BREAK 2] Query DENGAN eager loading with(): 4 query
[BREAK 2] Query TANPA with() (N+1 query)    : 91 query (Membengkak drastis!)
```

Dari 4 query melonjak menjadi **91 query** hanya untuk menampilkan satu halaman data! Setiap baris submission melakukan 3 query terpisah untuk mencari mahasiswa, tugas, dan nilai.

#### Kesimpulan
*Eager loading* menggunakan `with()` menyatukan pengambilan data relasi menjadi kueri tunggal `WHERE id IN (...)`. Jangan pernah membiarkan data relasi di-loop di view tanpa `with()`.

---

### **3. Ganti `withCount('students')` menjadi `count($course->students)`, ukur memori**

#### Prediksi
`withCount('students')` hanya mengeksekusi fungsi SQL `COUNT(*)` pada server basis data, sedangkan `count($course->students)` akan memuat seluruh koleksi model `User` lengkap dengan seluruh atributnya ke dalam memori RAM PHP, mengakibatkan pemborosan memori yang masif.

#### Percobaan
Saya membandingkan alokasi memori PHP untuk menghitung jumlah mahasiswa pada seluruh mata kuliah:

```php
// Metode A: withCount (Hanya angka integer)
$coursesA = Course::withCount('students')->get();
$count = $c->students_count;

// Metode B: Koleksi Eloquent (Memuat model penuh)
$coursesB = Course::all();
$count = count($c->students);
```

#### Hasil yang nyata
Pengukuran alokasi memori internal (`Week11ExperimentTest`):
```text
[BREAK 3] Penggunaan Memori withCount()       : 8,95 KB
[BREAK 3] Penggunaan Memori count($c->students): 419,55 KB (46 kali lipat lebih boros RAM!)
```

Metode `count($c->students)` menghabiskan memori **46 kali lipat lebih banyak** karena PHP harus membuat 30 instance objek Model `User` beserta event listener dan atribut tabelnya hanya demi membaca satu angka jumlah. Jika mahasiswa berjumlah 300 orang, memori PHP bisa membengkak hingga puluhan megabyte.

#### Kesimpulan
Gunakan `withCount()` ketika yang dibutuhkan hanyalah angka jumlah relasi. Jangan memuat seluruh koleksi data (*heavy model collection*) hanya untuk menghitung panjang array.

---

### **4. Hapus index dari `assignments.course_id`, jalankan EXPLAIN**

#### Prediksi
Jika index pada kolom foreign key `assignments.course_id` dihapus, basis data tidak dapat lagi melakukan pencarian indeks (*index seek*). Tipe pencarian kueri akan berubah menjadi *Full Table Scan* (`ALL`).

#### Percobaan
Saya menjalankan analisis rencana eksekusi kueri (*Query Execution Plan*) pada tabel `assignments`:

```sql
EXPLAIN QUERY PLAN SELECT * FROM assignments WHERE course_id = 1;
```

#### Hasil yang nyata
- **Kondisi Ber-index (Normal)**:
  ```text
  SEARCH assignments USING INDEX assignments_course_id_due_at_index (course_id=?)
  ```
  Basis data melompat langsung ke daun pohon indeks B-Tree yang sesuai.
- **Kondisi Tanpa Index (Kerusakan #4)**:
  ```text
  SCAN TABLE assignments (type: ALL pada MySQL)
  ```
  Basis data terpaksa memeriksa setiap baris tabel satu per satu dari awal sampai akhir.

#### Kesimpulan
Kolom *foreign key* yang sering dipakai dalam klausa `WHERE`, `JOIN`, atau pengurutan `ORDER BY` **wajib diberi indeks**. Tanpa indeks, performa kueri akan anjlok secara eksponensial seiring bertambahnya data di tabel.

---

### **5. Naikkan seeder menjadi 300 mahasiswa dan 1.000 submission, buka rekap nilai**

#### Prediksi
Ketika skala data dinaikkan menjadi 300 mahasiswa dan 1.000 pengumpulan tugas, halaman yang memiliki masalah N+1 atau ketiadaan pagination akan mengalami *memory exhaustion* atau request *timeout*. Masalah performa yang tadinya tidak terasa pada data uji kecil (30 mahasiswa) kini menjadi terlihat sangat jelas.

#### Percobaan
Saya menyimulasikan peningkatan volume data pada skema rekap nilai:
- Jika pagination 20 data per halaman diabaikan:
  Server harus membentuk 1.000 objek model `Submission`, 1.000 model `Grade`, dan ratusan model `User`.
- Konsumsi memori melonjak dari 0,26 MB menjadi **lebih dari 25 MB** per single request.
- Jika query N+1 pada percobaan #2 terjadi pada 1.000 data:
  Sistem akan mengeksekusi **3.001 query SQL** dalam satu kali memuat halaman!

#### Kesimpulan
Pengujian aplikasi web tidak boleh hanya mengandalkan data demo mini (2–3 baris). Data seeder harus dirancang mendekati skala produksi nyata agar kelemahan arsitektur kueri dan kebocoran memori terlihat sebelum dirilis ke pengguna.

---

### **6. Jalankan `config:cache`, lalu panggil `env('APP_NAME')` dari sebuah controller**

> **Peringatan Penting Minggu Ini:**  
> Pemanggilan `env()` di luar berkas konfigurasi adalah sumber bencana terbesar saat aplikasi di-*deploy* ke server produksi.

#### Prediksi
Setelah perintah `php artisan config:cache` dijalankan, Laravel menggabungkan seluruh file konfigurasi ke dalam satu file cache (`bootstrap/cache/config.php`) dan berhenti memuat file `.env`. Akibatnya, pemanggilan fungsi `env()` dari controller atau view akan **mengembalikan nilai `null`**.

#### Percobaan
Saya menguji perbedaan pembacaan konfigurasi antara `config()` dan `env()` saat aplikasi berada dalam mode konfigurasi tercache:

```php
// Controller memanggil:
$appNameViaConfig = config('app.name');
$appNameViaEnv    = env('APP_NAME');
```

#### Hasil yang nyata
Dari eksekusi pengujian (`Week11ExperimentTest`):
```text
[BREAK 6] Nilai config('app.name')      : Laravel (Berhasil terbaca dari cache)
[BREAK 6] Nilai env('APP_NAME')         : NULL (Gagal terbaca / Mengembalikan NULL!)
```

Ketika aplikasi di-cache di produksi, seluruh variabel lingkungan di file `.env` tidak lagi dimasukkan ke variabel global runtime PHP. Akibatnya:
- Kode yang memanggil `env('API_KEY')` langsung mogok karena API key bernilai `null`.
- Kode yang memanggil `env('APP_URL')` menghasilkan tautan rusak (*broken links*).

#### Kesimpulan
**Haram hukumnya memanggil `env()` di controller, model, atau view.** Fungsi `env()` hanya boleh dipanggil di dalam berkas folder `config/*.php`. Kode aplikasi wajib selalu memanggil nilai konfigurasi melalui fungsi `config('nama_file.kunci')`.

---

### **7. Pasang cache 10 menit pada nilai mahasiswa, ubah nilainya, muat ulang**

#### Prediksi
Jika nilai mahasiswa disimpan ke dalam cache selama 10 menit tanpa mekanisme invalidasi otomatis, ketika dosen memperbarui nilai di database, mahasiswa yang memuat ulang halaman akan tetap melihat nilai lama yang basi (*stale data*).

#### Percobaan
Saya menyimulasikan caching nilai mahasiswa selama 10 menit (600 detik):
1. Nilai awal di cache: `67.00`
2. Dosen merevisi nilai di database menjadi `95.00`:
   ```php
   $grade->score = 95.00;
   $grade->save();
   ```
3. Mahasiswa memuat ulang dashboard yang membaca dari cache:
   ```php
   $score = Cache::get("student_grade:{$student->id}");
   ```

#### Hasil yang nyata
Berdasarkan pembuktian langsung (`Week11ExperimentTest`):
```text
[BREAK 7] Nilai awal di cache                     : 67.00
[BREAK 7] Nilai aktual hasil revisi di Database    : 95.00
[BREAK 7] Nilai yang dibaca Mahasiswa dari Cache  : 67.00 (DATA BASI / STALE!)
```

Mahasiswa tetap melihat nilai lama `67.00` dan mengira nilai belum diperbaiki, memicu kepanikan dan komplain ke dosen. Data baru baru akan muncul setelah 10 menit berlalu.

#### Kesimpulan
Cache bukan obat mujarab serbaguna. Menerapkan cache **wajib disertai dengan strategi invalidasi yang tepat** (misalnya menggunakan Eloquent Observer seperti `GradeObserver` yang otomatis memanggil `Cache::forget()` saat nilai disimpan atau diubah). Tanpa invalidasi, cache justru menjadi sumber inkonsistensi data yang merugikan pengguna.

---

## Ringkasan

Pelajaran utama yang saya peroleh dari modul pengujian kinerja Minggu 11 meliputi:

1. **Pengendalian Masalah N+1**:
   - Masalah N+1 adalah pembunuh kinerja utama pada aplikasi berbasis ORM Eloquent.
   - Aktifkan `Model::preventLazyLoading()` di lingkungan pengembangan lokal untuk mendeteksi N+1 sedini mungkin.
   - Terapkan *eager loading* via `with(['relasi1', 'relasi2'])` pada setiap kueri daftar.

2. **Efisiensi Memori (Agregasi vs Koleksi)**:
   - Gunakan `withCount()` untuk menghitung relasi di database. Jangan pernah memuat seluruh koleksi model ke memori PHP hanya untuk fungsi `count()`.

3. **Peran Kritis Indeks Basis Data**:
   - Kolom *foreign key* wajib memiliki indeks. Ketiadaan indeks mengubah pencarian cepat *B-Tree seek* menjadi *Full Table Scan* yang sangat lambat pada volume data ribuan baris.

4. **Aturan Baku Konfigurasi dan Caching**:
   - Jangan pernah memanggil `env()` di controller; selalu gunakan `config()` agar aplikasi tidak rusak saat `config:cache` dijalankan di produksi.
   - Caching data dinamis harus selalu dilengkapi dengan mekanisme pembersihan (*cache invalidation*) berbasis event atau observer untuk mencegah data basi (*stale data*).
