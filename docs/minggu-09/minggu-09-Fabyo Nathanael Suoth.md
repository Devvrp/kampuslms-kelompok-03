# 9.3 Read → Break → Fix → Build

__Nama : Fabyo Nathanael Suoth__

__NIM : 10241027__

## READ

### 1. Temukan berkas fisiknya di sistem berkas. Path lengkapnya apa?

Lokasi kode: `app/Http/Controllers/MaterialController.php`, method `store()`.

```php
$storedPath = $file->store('materials', 'local');
```

Kode tersebut menyimpan file materi ke folder `materials` menggunakan disk `local`.

Pada `config/filesystems.php`, disk `local` memiliki root penyimpanan:

```php
'root' => storage_path('app/private'),
```

Dengan demikian, file tersimpan pada lokasi:

```text
storage/app/private/materials/<nama-file>
```

Path lengkap di komputer Windows:

```text
C:\Users\fabyo\kampuslms-kelompok-03\storage\app\private\materials\<nama-file>
```

Nama file dibuat secara otomatis oleh Laravel sehingga tidak selalu sama dengan nama file yang diunggah. Hal ini juga membantu menghindari nama file yang bertabrakan.

### 2. Buka baris database yang bersangkutan. Bandingkan `file_path` dengan lokasi fisiknya.

Lokasi kode: `app/Http/Controllers/MaterialController.php`, method `store()`.

```php
$data['file_path'] = $storedPath;
$data['original_name'] = $file->getClientOriginalName();
```

Database menyimpan lokasi file melalui kolom `file_path`, misalnya:

```text
materials/AbCd1234.pdf
```

Sementara itu, lokasi fisiknya berada di:

```text
storage/app/private/materials/AbCd1234.pdf
```

Perbedaannya adalah `file_path` hanya berisi alamat relatif dari root disk `local`, bukan seluruh alamat folder pada komputer.

Nama asli file juga dicatat secara terpisah pada kolom `original_name`. Dengan cara ini, aplikasi tetap dapat menggunakan nama asli ketika file diunduh tanpa harus menjadikannya nama penyimpanan di server.

### 3. Coba akses berkas itu langsung lewat browser dengan menebak URL-nya. Berhasil atau tidak? Kenapa?

File materi yang tersimpan di disk `local` tidak dapat dibuka langsung melalui URL publik seperti:

```text
http://localhost/storage/materials/nama-file.pdf
```

Hal tersebut karena file berada di dalam `storage/app/private`, bukan pada direktori publik website.

Untuk mengunduhnya, pengguna harus melewati endpoint aplikasi yang terdapat pada `MaterialController.php`.

Contoh kode:

```php
Gate::authorize('view', $material);

$disk = Storage::disk('local');

return $disk->download(
    $material->file_path,
    $material->original_name ?: basename($material->file_path)
);
```

Sebelum file dikirimkan, Laravel memeriksa hak akses pengguna melalui `Gate::authorize()`. Jadi, pengguna tidak cukup hanya mengetahui lokasi file, tetapi juga harus memiliki izin untuk mengunduhnya.

### 4. Buka `config/filesystems.php`. Identifikasi disk `local` dan `public` — apa persis bedanya?

Lokasi: `config/filesystems.php`.

Konfigurasi disk `local`:

```php
'local' => [
    'driver' => 'local',
    'root' => storage_path('app/private'),
    'serve' => false,
    'throw' => false,
    'report' => false,
],
```

Konfigurasi disk `public`:

```php
'public' => [
    'driver' => 'local',
    'root' => storage_path('app/public'),
    'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
    'visibility' => 'public',
    'throw' => false,
    'report' => false,
],
```

Perbedaan kedua disk tersebut:

- `local` digunakan untuk menyimpan file yang bersifat privat dan membutuhkan pemeriksaan izin sebelum diakses.
- `public` digunakan untuk menyimpan file yang memang diperbolehkan untuk dilihat atau diunduh oleh publik.
- Disk `local` berada di `storage/app/private`, sedangkan disk `public` berada di `storage/app/public`.
- File pada disk `public` dapat diakses melalui URL setelah symbolic link dibuat.

Materi perkuliahan dan submission mahasiswa sebaiknya menggunakan disk `local` karena tidak semua pengguna boleh mengaksesnya.

### 5. Jalankan `php artisan storage:link`. Apa yang dibuatnya? Kenapa materi Anda tidak boleh ada di sana?

Perintah yang digunakan:

```bash
php artisan storage:link
```

Perintah tersebut membuat symbolic link dari folder:

```text
public/storage
```

yang terhubung ke:

```text
storage/app/public
```

Konfigurasi hubungan folder tersebut dapat dilihat pada `config/filesystems.php`:

```php
'links' => [
    public_path('storage') => storage_path('app/public'),
],
```

Setelah symbolic link dibuat, file yang berada di `storage/app/public` dapat diakses melalui URL publik website.

Materi perkuliahan dan tugas mahasiswa tidak boleh disimpan di folder tersebut karena orang lain berpotensi membuka file tanpa melewati pemeriksaan login dan Policy. Oleh karena itu, file yang membutuhkan perlindungan harus disimpan pada disk `local`.

## BREAK

### 1. Pindahkan berkas submission ke `storage/app/public`, akses URL-nya tanpa login

Prediksi: file submission yang dipindahkan ke disk `public` dapat dibuka melalui URL tanpa harus masuk ke akun LMS.

Contoh penyimpanan file:

```php
Storage::disk('public')->put(
    'submissions/tugas_rahasia_mahasiswa.pdf',
    'Konten Tugas Rahasia Mahasiswa'
);
```

Hasil: jika symbolic link sudah tersedia, file dapat diakses melalui alamat:

```text
http://localhost/storage/submissions/tugas_rahasia_mahasiswa.pdf
```

File dapat dibuka tanpa login karena web server melayani file tersebut secara langsung dari folder publik. Dengan begitu, dokumen tugas mahasiswa berisiko dilihat atau diunduh oleh orang yang tidak memiliki hak akses.

Kesimpulan: file submission harus disimpan pada disk `local`, bukan `public`, agar aksesnya tetap melewati pemeriksaan aplikasi.

### 2. Hapus `Gate::authorize()` dari endpoint download, akses submission orang lain

Lokasi: `app/Http/Controllers/SubmissionController.php`, method `download()`.

Kode yang dihapus:

```php
Gate::authorize('download', $submission);
```

Prediksi: mahasiswa dapat mencoba mengunduh file milik mahasiswa lain dengan mengganti ID submission pada URL.

Hasil: apabila pemeriksaan otorisasi tersebut dihapus dan tidak ada pemeriksaan lain, pengguna yang sudah login berpotensi mengunduh file milik pengguna lain. Kondisi ini termasuk IDOR (*Insecure Direct Object Reference*).

`Gate::authorize()` diperlukan agar Laravel dapat memastikan bahwa pengguna yang meminta file memang memiliki hak untuk mengaksesnya.

### 3. Simpan berkas dengan `storeAs()` memakai nama asli, lalu dua akun mahasiswa berbeda mengunggah `tugas.pdf` dengan isi berbeda ke tugas yang sama

Contoh kode:

```php
$file->storeAs(
    'submissions',
    $file->getClientOriginalName(),
    'local'
);
```

Prediksi: kedua mahasiswa akan menyimpan file pada lokasi yang sama karena nama file yang digunakan identik.

Hasil: ketika mahasiswa kedua mengunggah `tugas.pdf`, file tersebut dapat menggantikan file milik mahasiswa pertama. Akibatnya, isi file sebelumnya tidak lagi tersedia.

Pada implementasi aplikasi, penyimpanan menggunakan:

```php
$newFilePath = $file->store('submissions', $disk);
```

Laravel akan membuat nama file yang berbeda secara otomatis. Nama asli tetap dapat disimpan di database melalui kolom `original_name`.

Kesimpulan: gunakan `store()` agar setiap file memiliki nama penyimpanan yang unik dan tidak saling menimpa.

### 4. Unggah berkas PHP yang diganti namanya jadi `.pdf` dengan validasi `extensions`, lalu dengan `mimes`

Lokasi validasi: `app/Http/Controllers/SubmissionController.php`, method `store()`.

Contoh aturan validasi pada aplikasi:

```php
'file' => [
    'required',
    'file',
    'mimes:pdf,doc,docx',
    'max:5120',
],
```

Prediksi: file PHP yang hanya diubah nama menjadi `.pdf` dapat memberikan hasil berbeda pada kedua jenis validasi.

Hasil:

- `extensions` memeriksa ekstensi yang tertulis pada nama file.
- `mimes` memeriksa jenis file berdasarkan konten yang terdeteksi.

File PHP yang hanya diganti namanya menjadi `.pdf` berpotensi lolos pemeriksaan `extensions`, tetapi akan ditolak oleh `mimes` jika isi file tidak sesuai dengan format PDF.

Kesimpulan: pemeriksaan MIME diperlukan agar aplikasi tidak hanya mempercayai ekstensi yang diberikan oleh pengguna.

### 5. Ubah `max:5120` menjadi `max:5`, unggah berkas 1 MB

Lokasi: `app/Http/Controllers/SubmissionController.php`, method `store()`.

Aturan ukuran file pada kode awal:

```php
'max:5120',
```

Prediksi: ketika batas ukuran diubah menjadi `max:5`, file berukuran 1 MB akan ditolak karena ukurannya melewati batas yang ditentukan.

Hasil: validasi gagal karena ukuran file 1 MB lebih besar daripada batas maksimal 5 KB.

Pada validasi file Laravel, nilai `max` menggunakan satuan kilobyte (KB).

Contoh perhitungannya:

- `max:5` = 5 KB.
- `max:1024` = 1 MB.
- `max:5120` = 5 MB.
- `max:20480` = 20 MB.

Kesimpulan: nilai maksimal harus disesuaikan dengan kebutuhan unggahan agar file yang sebenarnya diperbolehkan tidak ikut ditolak.

### 6. Set `upload_max_filesize=1M` di `php.ini`, unggah berkas 3 MB dengan validasi `max:5120`

Prediksi: file berukuran 3 MB tetap gagal diunggah meskipun validasi Laravel mengizinkan ukuran hingga 5 MB.

Hasil: PHP membatasi ukuran unggahan maksimal 1 MB. Karena file yang dikirim berukuran 3 MB, proses upload dapat ditolak sebelum Laravel menjalankan validasinya.

Hal ini menunjukkan bahwa batas dari server PHP harus diperhatikan selain aturan validasi pada controller.

Pada Dockerfile KampusLMS, konfigurasi batas upload PHP ditulis sebagai berikut:

```dockerfile
echo 'upload_max_filesize=10M';
echo 'post_max_size=12M';
```

Konfigurasi tersebut memberikan batas upload PHP yang lebih besar daripada batas submission sebesar 5 MB.

Kesimpulan: pengaturan `php.ini`, web server, dan validasi Laravel harus disesuaikan agar proses upload berjalan dengan benar.

### 7. Hapus `updateOrCreate`, ganti `create`, kumpulkan tugas dua kali

Lokasi: `app/Services/AssignmentSubmissionService.php`.

Kode yang digunakan aplikasi:

```php
$submission = $assignment->submissions()->updateOrCreate(
    [
        'user_id' => $student->id,
    ],
    [
        'file_path' => $newFilePath,
        'original_name' => $file->getClientOriginalName(),
        'file_size' => $file->getSize(),
        'note' => $note,
        'submitted_at' => $submittedAt,
        'is_late' => $isLate,
    ]
);
```

Prediksi: apabila `updateOrCreate()` diganti menjadi `create()`, pengumpulan kedua akan mencoba membuat record baru meskipun mahasiswa tersebut sudah pernah mengumpulkan tugas yang sama.

Hasil: database akan menolak record kedua karena terdapat aturan unique constraint pada kombinasi `assignment_id` dan `user_id`.

Lokasi: `database/migrations/2026_09_13_065958_create_submissions_table.php`.

```php
$table->unique(['assignment_id', 'user_id']);
```

Aturan tersebut memastikan satu mahasiswa hanya memiliki satu record submission untuk satu tugas.

`updateOrCreate()` digunakan agar pengumpulan ulang memperbarui data sebelumnya. Jika proses penyimpanan gagal, service juga menghapus file baru yang sudah terunggah agar tidak meninggalkan file yang tidak terhubung dengan record database.

### 8. Hapus satu submission dari database lewat SQL langsung, cek folder storage

Lokasi model: `app/Models/Submission.php`.

Model tersebut menggunakan trait:

```php
use App\Models\Concerns\DeletesStoredFiles;

class Submission extends Model
{
    use HasFactory;
    use DeletesStoredFiles;
}
```

Trait penghapusan file berada di:

```text
app/Models/Concerns/DeletesStoredFiles.php
```

Prediksi: apabila record submission dihapus langsung melalui SQL, file fisiknya masih tertinggal di folder storage.

Contoh penghapusan menggunakan query langsung:

```php
DB::table('submissions')
    ->where('id', $submission->id)
    ->delete();
```

Hasil: penghapusan melalui query langsung tidak menjalankan event Eloquent seperti `deleting` dan `deleted`. Akibatnya, trait `DeletesStoredFiles` tidak mendapatkan kesempatan untuk menghapus file terkait.

Record sudah tidak ada di database, tetapi file masih tersimpan di:

```text
storage/app/private/submissions
```

File yang tidak lagi memiliki hubungan dengan record database disebut *orphan file* atau file yatim.

Kesimpulan: penghapusan data yang memiliki file terkait sebaiknya dilakukan melalui Eloquent agar mekanisme penghapusan file dapat berjalan.

## Ringkasan

Pengelolaan file pada Laravel tidak hanya berkaitan dengan proses mengunggah dan menyimpan dokumen, tetapi juga harus memperhatikan keamanan akses serta hubungan file dengan database.

File yang bersifat privat seperti materi perkuliahan dan submission mahasiswa harus disimpan pada disk `local` agar tidak dapat diakses langsung oleh publik. Proses unduhan juga perlu dilindungi menggunakan `Gate::authorize()` supaya pengguna hanya dapat mengambil file yang memang menjadi haknya.

Penggunaan `store()` membantu menghasilkan nama file yang unik sehingga tidak terjadi penimpaan file ketika beberapa pengguna mengunggah dokumen dengan nama yang sama. Selain itu, validasi `mimes` digunakan untuk memeriksa jenis file, sedangkan aturan `max` membatasi ukuran unggahan dalam satuan KB. Batas tersebut juga harus disesuaikan dengan konfigurasi server PHP.

Pada sisi database, `updateOrCreate()` dan unique constraint mencegah terbentuknya submission ganda untuk mahasiswa dan tugas yang sama. Penghapusan file juga perlu dilakukan melalui Eloquent agar record dan file fisiknya tidak terpisah. Dengan demikian, keamanan penyimpanan, proses unduhan, dan konsistensi data dapat tetap terjaga.