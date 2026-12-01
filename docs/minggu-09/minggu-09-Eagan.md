# Week 9

**Mata Kuliah: Pemrograman Web**  
**Pertemuan: 9**  
**Tanggal: 27 Oktober 2026**  
**Topik: Pengelolaan Berkas (File Upload), Abstraksi Storage Filesystem, Autorisasi Unduhan, Validasi Keamanan, dan Integritas Data**



---

## READ — Telusuri satu berkas

Untuk memahami bagaimana berkas fisik dikelola dan dihubungkan dengan rekaman basis data di Laravel, saya mengunggah satu berkas materi perkuliahan (`silabus_pemrograman_web.pdf`) melalui antarmuka modul dosen, lalu menelusuri jejak penyimpanannya di sistem berkas dan database.

### **1. Temukan berkas fisiknya di sistem berkas. Path lengkapnya apa?**

Ketika berkas diunggah melalui formulir materi, controller menjalankan perintah penyimpanan berikut:

```php
// app/Http/Controllers/MaterialController.php baris 74
$storedPath = $file->store('materials', 'local');
```

Saya menelusuri letak fisik berkas yang dihasilkan di penyimpanan server:
- **Path relatif pada disk `local`**:  
  `materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`
- **Path absolut lengkap pada sistem berkas (Windows)**:  
  `C:\Users\eagan\OneDrive\Documents\SMT 5\web\kampuslms-kelompok-03\storage\app\private\materials\hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`

Laravel secara otomatis mengacak nama berkas menjadi string hash 40 karakter menggunakan algoritma hash acak (`UploadedFile::hashName()`) untuk mencegah konflik nama dan bahaya injeksi path.

---

### **2. Buka baris database yang bersangkutan. Bandingkan `file_path` dengan lokasi fisiknya.**

Saya membuka rekaman data pada tabel `materials` yang baru saja tersimpan:

| Kolom | Nilai pada Database |
| --- | --- |
| `id` | `1` |
| `course_id` | `1` |
| `title` | `Silabus Pemrograman Web` |
| `type` | `file` |
| `file_path` | `materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf` |
| `original_name` | `silabus_pemrograman_web.pdf` |
| `file_size` | `153600` *(dalam satuan bytes)* |
| `mime_type` | `application/pdf` |

**Perbandingan:**
- Kolom `file_path` di database **hanya menyimpan path relatif terhadap root disk**, yaitu `materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`.
- Basis data **tidak pernah menyimpan path absolut sistem operasi** (`C:\Users\...\storage\app\private\...`).

Pemisahan ini penting agar aplikasi tetap portabel (*portable*). Jika aplikasi dipindahkan ke server lain, berganti sistem operasi (misalnya Linux di container Docker atau produksi), atau dialihkan ke media penyimpanan cloud (seperti Amazon S3), seluruh path di database tetap valid tanpa perlu melakukan migrasi string lokasi direktori server.

---

### **3. Coba akses berkas itu langsung lewat browser dengan menebak URL-nya. Berhasil atau tidak? Kenapa?**

Saya mencoba membuka berkas tersebut secara langsung melalui bilah alamat peramban web dengan menebak beberapa variasi URL:
- `http://localhost/materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`
- `http://localhost/storage/materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`
- `http://localhost/storage/app/private/materials/hLOGIy0A4HLfWDiHFqlXY7ZVbO2o5qg6HdulL3hK.pdf`

**Hasilnya:**  
**Gagal** — Peramban menampilkan status `404 Not Found`.

**Kenapa hal ini terjadi?**  
1. Server web (Nginx, Apache, atau server lokal PHP) dikonfigurasi agar Document Root publik hanya menunjuk ke folder `public/` proyek (`public_path()`).
2. Direktori fisik `storage/app/private` terletak **di luar** Document Root server web, dan tidak ada tautan simbolik (*symlink*) publik yang mengarah ke folder privat tersebut.
3. Server web tidak memiliki akses routing langsung ke dalam `storage/app/private`. Satu-satunya cara mengunduh berkas tersebut adalah melalui route resmi aplikasi:
   ```text
   GET /materials/{material}/download
   ```
   di mana request wajib melewati siklus framework Laravel, diperiksa autentikasinya, dan divalidasi hak aksesnya oleh Policy sebelum controller mengalirkan (*streaming*) isi berkas ke peramban.

---

### **4. Buka `config/filesystems.php`. Identifikasi disk `local` dan `public` — apa persis bedanya?**

Saya memeriksa konfigurasi driver penyimpanan pada berkas `config/filesystems.php`:

```php
// config/filesystems.php baris 33-49
'disks' => [

    'local' => [
        'driver' => 'local',
        'root' => storage_path('app/private'),
        // Akses berkas privat harus melalui controller yang memeriksa policy.
        'serve' => false,
        'throw' => false,
        'report' => false,
    ],

    'public' => [
        'driver' => 'local',
        'root' => storage_path('app/public'),
        'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
        'visibility' => 'public',
        'throw' => false,
        'report' => false,
    ],

],
```

Berikut adalah perbandingan mendalam antara kedua disk tersebut:

| Parameter Pembeda | Disk `local` | Disk `public` |
| --- | --- | --- |
| **Lokasi Direktori Root** | `storage/app/private` | `storage/app/public` |
| **Visibilitas Bawaan** | `private` (`serve => false`) | `public` (`visibility => 'public'`) |
| **Properti `url`** | **Tidak ada** (tidak memiliki pemetaan URL publik) | Ada: `env('APP_URL') . '/storage'` |
| **Cara Mengakses Berkas** | Harus melalui endpoint controller PHP via `Storage::download()` dengan verifikasi Policy | Dapat langsung diakses oleh web server via URL statis tanpa melewati PHP |
| **Kebutuhan Autentikasi** | Wajib login dan lolos otorisasi Gate/Policy | Siapa saja di internet dapat mengunduh tanpa login |
| **Peruntukan Data** | Dokumen sensitif: berkas tugas mahasiswa (*submissions*), soal ujian privat, dan materi perkuliahan berbayar | Aset publik: avatar profil pengguna, thumbnail kursus, banner pengumuman, dan logo kampus |

---

### **5. Jalankan `php artisan storage:link`. Apa yang dibuatnya? Kenapa materi Anda tidak boleh ada di sana?**

Perintah yang dijalankan:

```bash
php artisan storage:link
```

- **Apa yang dibuatnya:**  
  Perintah ini membuat **symbolic link** (tautan simbolik di Unix atau *directory junction* di Windows) dari folder `public/storage` yang mengarah langsung ke folder fisik `storage/app/public`:
  ```text
  [public/storage]  --->  [storage/app/public]
  ```

- **Kenapa materi perkuliahan dan tugas mahasiswa tidak boleh ada di sana?**  
  Karena apapun berkas yang diletakkan di dalam `storage/app/public` otomatis terpapar ke jaringan publik melalui URL:
  ```text
  http://localhost/storage/<nama_subfolder>/<nama_file>
  ```
  Web server akan melayani permintaan URL tersebut secara langsung pada tingkat sistem operasi tanpa menjalankan kode PHP Laravel sama sekali. Akibatnya:
  - Tidak ada middleware `auth` yang memeriksa apakah pengunjung sudah login atau belum.
  - Tidak ada `Gate::authorize()` atau Policy yang memeriksa apakah mahasiswa tersebut terdaftar pada mata kuliah yang bersangkutan.
  - Mahasiswa dari kelas lain, orang luar kampus, maupun perayap (*web crawler*) mesin pencari dapat mengunduh seluruh materi berhak cipta atau tugas privat rekan sekelas hanya dengan mengetahui atau menebak URL berkasnya.

---

## BREAK — Delapan kerusakan

Pada sesi BREAK ini, saya melakukan pengujian langsung terhadap delapan potensi kerusakan sistem berkas untuk membuktikan bahaya salah konfigurasi disk, bypass otorisasi unduhan, tabrakan nama berkas, celah validasi ekstensi, batas ukuran server, hingga berkas yatim piatu (*orphan files*).

---

### **1. Pindahkan berkas submission ke `storage/app/public`, akses URL-nya tanpa login**

> **Peringatan Modul:**  
> Nomor 1 wajib benar-benar dicoba. Membuka tugas teman sekelas dari jendela penyamaran (*incognito*), tanpa login, adalah pengalaman yang menjelaskan seluruh modul minggu ini dalam sepuluh detik.

#### Prediksi
Jika berkas pengumpulan tugas (*submission*) disimpan di disk `public` alih-alih `local`, berkas tersebut akan memiliki URL publik statis di `/storage/...`. Penyerang atau rekan sekelas dapat mengunduh tugas tersebut dari jendela penyamaran tanpa perlu login ke sistem LMS.

#### Percobaan
Saya menaruh sebuah berkas tugas di disk publik:
```php
Storage::disk('public')->put(
    'submissions/tugas_rahasia_mahasiswa.pdf',
    'Konten Tugas Rahasia Mahasiswa'
);
```
Kemudian mengambil URL publiknya via `Storage::disk('public')->url(...)` dan mengaksesnya tanpa header autentikasi/cookie sesi:
```powershell
curl.exe -i http://localhost/storage/submissions/tugas_rahasia_mahasiswa.pdf
```

#### Hasil yang nyata
Berdasarkan eksekusi pengujian (`Week9ExperimentTest::test_experiment_1_public_disk_allows_unauthenticated_direct_access`):
```text
[Eksperimen 1] URL Publik Berkas: /storage/submissions/tugas_rahasia_mahasiswa.pdf
[Eksperimen 1] Status HTTP: 200 OK
[Eksperimen 1] Body Response: Konten Tugas Rahasia Mahasiswa
```
Tugas mahasiswa langsung terbuka bebas di jendela penyamaran! Siapa pun yang memiliki tautan tersebut dapat menyalin pekerjaan teman sekelas tanpa terdeteksi oleh sistem riwayat akses atau audit log aplikasi.

#### Kesimpulan
Berkas tugas mahasiswa dan data privat **wajib mutlak disimpan di disk `local` (privat)**. Disk `public` hanya boleh digunakan untuk data yang memang diniatkan untuk konsumsi publik.

---

### **2. Hapus `Gate::authorize()` dari endpoint download, akses submission orang lain**

#### Prediksi
Jika baris otorisasi `Gate::authorize('download', $submission)` dihapus dari method `download` di controller, mahasiswa dapat mengunduh berkas jawaban milik mahasiswa lain hanya dengan mengganti parameter ID di URL (IDOR pada berkas fisik).

#### Percobaan
Saya menguji skenario di mana Mahasiswa A mencoba mengakses berkas submission milik Mahasiswa B (ID `submissionB`):
1. Mengakses endpoint resmi `GET /submissions/{id}/download` yang masih memiliki proteksi `Gate::authorize()`.
2. Mengakses endpoint yang sengaja dihapus baris `Gate::authorize()`-nya:
   ```php
   Route::get('/test-vulnerable-download/{id}', function ($id) {
       $submission = Submission::findOrFail($id);
       // VULNERABLE: Tidak ada Gate::authorize('download', $submission)
       return Storage::disk('local')->download($submission->file_path, $submission->original_name);
   });
   ```

#### Hasil yang nyata
Dari eksekusi pengujian riil (`Week9ExperimentTest`):
- **Saat `Gate::authorize('download', $submission)` aktif**:
  ```text
  Status HTTP: 403 Forbidden (Pemberian akses diblokir aman oleh Policy)
  ```
- **Saat `Gate::authorize()` DIHAPUS (Kerusakan #2)**:
  ```text
  Status HTTP: 200 OK
  Header: Content-Disposition: attachment; filename="jawaban_b.pdf"
  Isi Berkas: 'Isi tugas milik Mahasiswa B' berhasil diunduh oleh Mahasiswa A!
  ```

#### Kesimpulan
Menyimpan berkas di folder privat belumlah cukup jika pintu controller-nya tidak digembok. Pengecekan `Gate::authorize('download', $submission)` adalah benteng penentu yang mencegah celah IDOR (*Insecure Direct Object Reference*) pada unduhan berkas privat.

---

### **3. Simpan berkas dengan `storeAs()` memakai nama asli, lalu dua akun mahasiswa berbeda mengunggah `tugas.pdf` dengan isi berbeda ke tugas yang sama**

#### Prediksi
Jika pengembang menyimpan berkas menggunakan nama asli klien (`getClientOriginalName()`) via `storeAs()`, pengunggahan berkas dengan nama yang sama oleh mahasiswa kedua akan menimpa (*overwrite*) berkas fisik milik mahasiswa pertama.

#### Percobaan
Saya menyimulasikan dua mahasiswa yang mengunggah berkas dengan nama file yang identik (`tugas.pdf`) menggunakan metode `storeAs()`:

```php
// Mahasiswa A mengunggah:
$fileA->storeAs('submissions', 'tugas.pdf', 'local');

// Mahasiswa B mengunggah:
$fileB->storeAs('submissions', 'tugas.pdf', 'local');
```

#### Hasil yang nyata
Hasil eksekusi pada disk penyimpanan (`Week9ExperimentTest`):
```text
[Eksperimen 3] Isi submissions/tugas.pdf sebelum: 'JAWABAN MILIK MAHASISWA A'
[Eksperimen 3] Isi submissions/tugas.pdf sesudah: 'JAWABAN MILIK MAHASISWA B'
HASIL: Berkas milik Mahasiswa A lenyap dan tertimpa secara permanen!
```

Ketika dosen mengunduh tugas Mahasiswa A di kemudian hari, berkas yang keluar justru isi jawaban Mahasiswa B. Mahasiswa A bisa kehilangan nilai karena pekerjaannya terhapus tanpa disengaja.

Bandingkan dengan implementasi aman proyek yang memakai `$file->store('submissions', 'local')`:
```text
Berkas Mahasiswa A: submissions/iQQK4gUQehZRwUEOv5mQaLgvBr0AhiUMcdrDR9Dx.pdf
Berkas Mahasiswa B: submissions/ZfcBqQ86XBEfz3fGYcAN1QTy0TtN5sHpJLzognlr.pdf
```
Keduanya mendapatkan nama hash unik dan tidak akan pernah saling menimpa. Nama asli tetap disimpan dengan aman di kolom `original_name` pada database untuk disajikan kembali saat proses unduh.

#### Kesimpulan
Jangan pernah memakai nama berkas asli dari pengguna sebagai nama penyimpanan fisik di server. Selalu gunakan nama acak/hash unik (`store()` acak atau UUID).

---

### **4. Unggah berkas PHP yang diganti namanya jadi `.pdf` dengan validasi `extensions`, lalu dengan `mimes`**

#### Prediksi
Validasi aturan `extensions:pdf` hanya memeriksa string nama akhiran berkas, sehingga skrip PHP berbahaya yang diganti namanya menjadi `exploit.pdf` akan lolos. Sebaliknya, aturan `mimes:pdf` memeriksa tipe konten berkas sebenarnya (*magic bytes*), sehingga skrip PHP tersebut akan ditolak.

#### Percobaan
Saya membuat sebuah berkas berekstensi `.pdf` yang sebenarnya berisi skrip PHP berbahaya (`<?php echo 'script berbahaya'; ?>`), lalu mengujinya terhadap dua aturan validasi Laravel:

```php
// 1. Validasi extensions
Validator::make(['file' => $maliciousFile], ['file' => 'file|extensions:pdf']);

// 2. Validasi mimes
Validator::make(['file' => $maliciousFile], ['file' => 'file|mimes:pdf']);
```

#### Hasil yang nyata
Hasil pengujian langsung (`Week9ExperimentTest`):
```text
[Eksperimen 4] Validasi 'extensions:pdf' : LOLOS (Hanya mencocokkan string akhiran nama berkas)
[Eksperimen 4] Validasi 'mimes:pdf'      : GAGAL DITOLAK (Deteksi konten MIME asli bukan application/pdf)
```

Aturan `extensions` tertipu karena melihat nama berkas berakhiran `.pdf`.  
Aturan `mimes` menggunakan ekstensi PHP `fileinfo` untuk membaca *magic bytes* awal berkas. Karena berkas diawali dengan tag teks PHP `<?php`, MIME type yang terdeteksi adalah `text/x-php` atau `text/plain`, bukan `application/pdf`, sehingga berkas langsung ditolak demi keamanan server.

#### Kesimpulan
Untuk berkas yang diunggah oleh pengguna, selalu gunakan aturan validasi `mimes` (atau `mimetypes`) agar isi berkas sungguh-sungguh diverifikasi, bukan sekadar percaya pada nama ekstensi yang mudah dipalsukan penyerang.

---

### **5. Ubah `max:5120` menjadi `max:5`, unggah berkas 1 MB**

#### Prediksi
Angka pada aturan validasi berkas `max` di Laravel memiliki satuan **kilobyte (KB)**. Jika diubah menjadi `max:5` (artinya maksimal 5 KB), berkas berukuran 1 MB (1024 KB) akan ditolak oleh validator.

#### Percobaan
Saya menguji berkas berukuran 1 MB (1024 KB) terhadap validator dengan aturan:

```php
$validator = Validator::make(['file' => $file1MB], [
    'file' => 'file|max:5',
]);
```

#### Hasil yang nyata
Hasil validasi langsung (`Week9ExperimentTest`):
```text
Status Validasi: Gagal (passes = false)
Pesan Kesalahan: "The file field must not be greater than 5 kilobytes."
```

Pesan kesalahan bawaan Laravel secara eksplisit menegaskan teks `"5 kilobytes"`.

#### Kesimpulan
Satuan ukuran berkas pada validasi Laravel adalah **kilobyte**, bukan byte atau megabyte:
- `max:5` = 5 KB (5.120 bytes)
- `max:1024` = 1 MB
- `max:5120` = 5 MB (5.242.880 bytes)
- `max:20480` = 20 MB

Kesalahan memahami satuan ini bisa menyebabkan kuota unggahan terlalu sempit atau justru terlalu longgar sehingga server kehabisan ruang disk.

---

### **6. Set `upload_max_filesize=1M` di `php.ini`, unggah berkas 3 MB dengan validasi `max:5120`**

#### Prediksi
Batas konfigurasi pada tingkat server PHP (`php.ini`) akan memotong request sebelum kode validasi aplikasi Laravel sempat dijalankan. Berkas 3 MB akan gagal diunggah dengan status galat server, bukan pesan validasi ukuran Laravel.

#### Percobaan
Saya menyimulasikan unggahan berkas yang melampaui batas direktif `upload_max_filesize` di PHP engine (menghasilkan kode status internal PHP `UPLOAD_ERR_INI_SIZE = 1`):

```php
$oversizedFile = new UploadedFile(
    path: '',
    originalName: 'file_raksasa.pdf',
    mimeType: 'application/pdf',
    error: UPLOAD_ERR_INI_SIZE, // Kode error 1 dari PHP
    test: true
);

$validator = Validator::make(['file' => $oversizedFile], [
    'file' => 'required|file|max:5120',
]);
```

#### Hasil yang nyata
Berdasarkan pengujian aplikasi (`Week9ExperimentTest`):
```text
[Eksperimen 6] Status Validasi: Gagal
[Eksperimen 6] Pesan Kesalahan: "The file failed to upload."
```

Validator **tidak menampilkan pesan** `"The file field must not be greater than 5120 kilobytes"`.  
Hal ini membuktikan bahwa PHP engine sudah menggugurkan berkas tersebut sebelum framework memprosesnya. Di level PHP, larik global `$_FILES['file']['tmp_name']` kosong dan `error` bernilai 1.

#### Kesimpulan
Konfigurasi server (`php.ini` dan Nginx/Apache) selalu berada di atas validasi framework:
- Direktif `upload_max_filesize` dan `post_max_size` di `php.ini`
- Direktif `client_max_body_size` di Nginx

Jika aplikasi ingin mengizinkan berkas 20 MB, batas di `php.ini` dan web server harus dinaikkan terlebih dahulu, baru kemudian diselaraskan dengan validasi `max:20480` di Laravel.

---

### **7. Hapus `updateOrCreate`, ganti `create`, kumpulkan tugas dua kali**

#### Prediksi
Pada alur pengumpulan tugas, method `updateOrCreate` digunakan agar mahasiswa yang mengumpulkan ulang tugas hanya memperbarui rekaman yang ada. Jika diganti dengan `create()` polos, pengumpulan kedua akan memicu pelanggaran `Unique Constraint` pada basis data yang telah dirancang sejak Minggu 3.

#### Percobaan
Saya menguji pembuatan dua rekaman pengumpulan tugas berturut-turut untuk pasangan `assignment_id` dan `user_id` yang sama menggunakan method `create()`:

```php
// Pengumpulan 1
Submission::create(['assignment_id' => 1, 'user_id' => 5, ...]);

// Pengumpulan 2 (simulasi kumpul ulang tanpa updateOrCreate)
Submission::create(['assignment_id' => 1, 'user_id' => 5, ...]);
```

#### Hasil yang nyata
Hasil eksekusi pada basis data (`Week9ExperimentTest`):
```text
[Eksperimen 7] QueryException tertangkap!
Pesan Database: SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: submissions.assignment_id, submissions.user_id
```

Pada migrasi tabel `submissions` di berkas `database/migrations/2026_09_13_065958_create_submissions_table.php` baris 34:
```php
$table->unique(['assignment_id', 'user_id']);
```
Terdapat indeks unik gabungan (*composite unique key*). Sekalipun logika aplikasi mengalami kekeliruan atau diserang kondisi balapan (*race condition/double click*), basis data menolak duplikasi data secara tegas.

#### Kesimpulan
*Unique constraint* di tingkat basis data adalah penyelamat terakhir integritas data (*last line of defense*). Logika aplikasi harus mendukungnya dengan menggunakan `updateOrCreate()` serta membersihkan berkas fisik lama saat berkas baru berhasil diunggah.

---

### **8. Hapus satu submission dari database lewat SQL langsung, cek folder storage**

#### Prediksi
Jika rekaman submission dihapus langsung melalui kueri SQL mentah (`DELETE FROM submissions`), event model Eloquent (`deleting` / `deleted`) tidak akan terpicu. Akibatnya, berkas fisik di dalam folder storage tetap tertinggal dan menjadi **berkas yatim piatu (*orphan file*)**.

#### Percobaan
Saya menyimpan berkas fisik `submissions/berkas_akan_dihapus.pdf`, membuat record submission yang menunjuk ke berkas tersebut, lalu menghapus record tersebut lewat SQL mentah:

```php
// Hapus langsung lewat query builder / SQL mentah
DB::table('submissions')->where('id', $submission->id)->delete();
```

Kemudian saya memeriksa ketersediaan berkas fisiknya via `Storage::disk('local')->exists(...)`.

#### Hasil yang nyata
Hasil pengecekan langsung pada storage (`Week9ExperimentTest`):
```text
[Eksperimen 8] Status Record di Database: NULL (Terhapus)
[Eksperimen 8] Status Berkas Fisik Disk : TRUE (MASIH ADA / TERTINGGAL SEBAGAI BERKAS YATIM)
```

Pada model `Submission`, aplikasi menggunakan trait `DeletesStoredFiles`:
```php
// app/Models/Concerns/DeletesStoredFiles.php
static::deleted(function (Model $model): void {
    DB::afterCommit(function () use ($paths): void {
        Storage::disk('local')->delete($paths);
    });
});
```
Trait ini hanya bekerja jika penghapusan dilakukan melalui siklus Eloquent (`$submission->delete()`). Ketika kueri SQL mentah dieksekusi, database menghapus baris tanpa memberi tahu Laravel, sehingga berkas fisiknya tertinggal selamanya di hard disk tanpa ada pemiliknya.

#### Kesimpulan
Selalu gunakan siklus resmi model Eloquent saat menghapus data yang memiliki kaitan dengan berkas fisik, atau buat perintah terjadwal (*scheduled cleanup job*) untuk memindai dan membersihkan berkas yatim piatu di folder penyimpanan.

---

## Ringkasan

Dari seluruh rangkaian penelusuran dan pengujian langsung pada materi Minggu 9, saya menarik beberapa pelajaran penting terkait pengelolaan berkas web:

1. **Pemisahan Disk Lokal dan Publik**:
   - Berkas sensitif (tugas mahasiswa, materi kuliah berbayar) **wajib berada di disk `local`** (`storage/app/private`), di mana Document Root web server tidak memiliki akses langsung.
   - Disk `public` (`storage/app/public` via symlink `public/storage`) hanya untuk berkas publik yang boleh diunduh siapa saja tanpa login.

2. **Otorisasi Unduhan Bersifat Non-Negosiasi**:
   - Penyimpanan privat hanya aman jika endpoint unduhannya (`Storage::download()`) dilindungi oleh `Gate::authorize()`. Tanpa Gate, URL unduhan menjadi celah IDOR berkas.

3. **Integritas Nama Berkas**:
   - Menyimpan nama asli klien langsung ke storage adalah celah benturan data fatal. Berkas fisik harus diberi nama acak/hash unik oleh Laravel (`$file->store()`), sedangkan nama asli disimpan pada database untuk keperluan penyajian nama unduhan.

4. **Validasi Berkas Sebenarnya**:
   - Aturan `mimes` membedah isi berkas (*magic bytes*), sedangkan `extensions` hanya memeriksa nama string di peramban. Selalu gunakan `mimes` untuk menangkal serangan pengunggahan skrip berbahaya.
   - Pahami satuan ukuran berkas di Laravel adalah **kilobyte (KB)**, dan pastikan konfigurasi `upload_max_filesize` di `php.ini` mendukung kuota tersebut.

5. **Konsistensi Siklus Hidup Berkas**:
   - Gunakan `updateOrCreate()` dan *composite unique key* `[assignment_id, user_id]` untuk mencegah duplikasi pengumpulan.
   - Hapus record melalui Eloquent agar event penghapusan berkas fisik terpicu dan tidak meninggalkan berkas yatim piatu yang membebani kapasitas server.
