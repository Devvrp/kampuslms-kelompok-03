# 6.3 Read → Break → Fix → Build

__Nama : Fabyo Nathanael Suoth  
NIM : 10241027__

## READ

### 1. Jalankan `php artisan install:api` dan periksa perubahan pada `bootstrap/app.php`

Perintah `php artisan install:api` digunakan untuk menambahkan dukungan API pada Laravel. Proses ini memasang Sanctum, menyediakan file `routes/api.php`, serta menyiapkan migration untuk tabel `personal_access_tokens` yang digunakan untuk menyimpan token autentikasi.

Pada proyek KampusLMS, fitur API sudah tersedia sehingga saya tidak perlu menjalankan instalasi kembali. Di dalam `bootstrap/app.php` sudah terdapat konfigurasi:

```php
api: __DIR__.'/../routes/api.php',
```

Konfigurasi tersebut membuat Laravel membaca route yang berada di `routes/api.php`. Sanctum juga digunakan untuk memeriksa token yang dikirim melalui header `Authorization: Bearer <TOKEN>` pada request API yang membutuhkan autentikasi.

### 2. Buat endpoint sederhana `GET /api/v1/courses`

Endpoint untuk mengambil daftar mata kuliah sudah tersedia di `Api\CourseController@index` dan didaftarkan melalui `routes/api.php`.

Endpoint tersebut mengambil data mata kuliah berdasarkan jenis pengguna. Dosen hanya mendapatkan mata kuliah yang menjadi tanggung jawabnya, mahasiswa hanya melihat mata kuliah yang diikutinya, sedangkan admin dapat melihat seluruh mata kuliah.

Data diurutkan berdasarkan kode mata kuliah dan menggunakan pagination sebanyak 15 data. Hasilnya dikirim dalam format JSON melalui `CourseResource`. Controller mengatur data yang akan diambil, sedangkan Resource menentukan bentuk data yang dikirim kepada pengguna API.

### 3. Bandingkan `CourseController` versi Web dan API

Kedua controller menggunakan model `Course` untuk mengambil informasi mata kuliah dari database. Keduanya juga menggunakan relasi dosen, pengurutan berdasarkan kode, dan pagination sebanyak 15 data.

Perbedaannya terdapat pada tujuan dan cara penyajian data. Controller Web menampilkan halaman HTML menggunakan Blade serta menyediakan fitur pencarian, filter status, dan operasi CRUD. Sementara itu, controller API menghasilkan JSON melalui `CourseResource` dan membatasi data berdasarkan role pengguna.

API juga menyediakan jumlah materi dan tugas melalui `withCount()`, sedangkan fitur tersebut tidak digunakan pada daftar mata kuliah versi Web. Pada bagian `show`, API mengizinkan mahasiswa yang terdaftar untuk melihat mata kuliah, sedangkan versi Web membatasi akses kepada admin atau dosen pemilik mata kuliah.

Jadi, keduanya mengambil sumber data yang sama, tetapi controller Web lebih berfokus pada tampilan aplikasi, sedangkan API menyediakan data untuk digunakan oleh klien lain.

### 4. Panggil endpoint API tanpa dan dengan header `Accept: application/json`

Perintah tanpa header:

```powershell
curl.exe -i http://127.0.0.1:8000/api/v1/courses
```

Hasilnya menampilkan error HTML `RouteNotFoundException: Route [login] not defined`. Hal ini terjadi karena Laravel mencoba mengarahkan pengguna yang belum login ke route login, tetapi route tersebut tidak tersedia pada proyek.

Perintah dengan header JSON:

```powershell
curl.exe -i -H "Accept: application/json" http://127.0.0.1:8000/api/v1/courses
```

Hasilnya adalah `401 Unauthorized` dengan respons:

```json
{
    "message": "Unauthenticated."
}
```

Perbedaan tersebut menunjukkan bahwa header `Accept: application/json` membuat Laravel memberikan respons dalam format JSON ketika autentikasi gagal. Tanpa header tersebut, Laravel mencoba menggunakan mekanisme pengalihan seperti pada request browser.

### 5. Jalankan `php artisan route:list --path=api` dan cocokkan dengan API contract

Perintah yang digunakan:

```bash
php artisan route:list --path=api
```

Dari hasil pemeriksaan, terdapat 15 route API yang sudah tersedia pada proyek KampusLMS.

| Method | URI | Controller |
|---|---|---|
| POST | `/api/v1/auth/login` | AuthController@login |
| POST | `/api/v1/auth/logout` | AuthController@logout |
| GET | `/api/v1/me` | AuthController@me |
| GET | `/api/v1/courses` | CourseController@index |
| GET | `/api/v1/courses/{course}` | CourseController@show |
| GET | `/api/v1/courses/{course}/materials` | MaterialController@index |
| GET | `/api/v1/courses/{course}/assignments` | AssignmentController@index |
| POST | `/api/v1/assignments` | AssignmentController@store |
| PUT/PATCH | `/api/v1/assignments/{assignment}` | AssignmentController@update |
| DELETE | `/api/v1/assignments/{assignment}` | AssignmentController@destroy |
| GET | `/api/v1/assignments/{assignment}/submissions` | SubmissionController@index |
| POST | `/api/v1/assignments/{assignment}/submissions` | SubmissionController@store |
| PUT | `/api/v1/submissions/{submission}/grade` | GradeController@update |
| GET | `/api/v1/notifications` | NotificationController@index |
| POST | `/api/v1/notifications/{notification}/read` | NotificationController@read |

Setelah dibandingkan dengan API contract, route yang tersedia sudah sesuai dengan kebutuhan endpoint yang ditentukan. Route login dapat diakses tanpa autentikasi, sedangkan route lainnya menggunakan `auth:sanctum`. Perbedaan nama parameter seperti `{course}` dan `{assignment}` dari `{id}` pada spesifikasi tidak mengubah alamat endpoint yang digunakan.

## BREAK

### 1. Kembalikan `response()->json(User::all())`, lalu hapus sementara `$hidden`

Prediksi: Jika seluruh data User dikembalikan secara langsung, atribut yang seharusnya tidak ditampilkan berpotensi ikut masuk ke respons JSON. Menghapus `$hidden` akan membuat data yang sebelumnya disembunyikan menjadi terlihat.

Hasil: Sebelum `$hidden` dihapus, atribut seperti `password` dan `remember_token` tidak ditampilkan, tetapi informasi lain seperti email masih dapat terlihat. Setelah `$hidden` dihapus, hash password ikut muncul dalam respons. Hal ini memperlihatkan bahwa mengembalikan model secara langsung dapat membuka informasi yang sebenarnya tidak dibutuhkan oleh pengguna API. Karena itu, API Resource lebih tepat digunakan untuk menentukan atribut yang boleh ditampilkan.

### 2. Hapus `auth:sanctum` dari grup route, lalu panggil tanpa token

Prediksi: Endpoint yang sebelumnya membutuhkan token dapat diakses tanpa login apabila middleware `auth:sanctum` dihilangkan.

Hasil: Pada endpoint pengujian yang langsung mengambil data, request tanpa token dapat memperoleh respons `200 OK`. Artinya, siapa pun yang mengetahui alamat endpoint tersebut dapat meminta datanya. Namun, jika controller masih menggunakan `$request->user()->role`, penghapusan middleware dapat menyebabkan error karena pengguna belum dikenali. Hal ini menunjukkan bahwa middleware autentikasi berperan penting dalam membatasi akses API.

### 3. Panggil endpoint terlindungi menggunakan token yang sudah dihapus

Prediksi: Token yang sudah dicabut melalui logout tidak seharusnya dapat digunakan kembali meskipun nilainya masih tersimpan di sisi pengguna.

Hasil: Request menggunakan token yang sudah dihapus akan ditolak dengan status `401 Unauthorized` dan pesan `Unauthenticated.`. Pada proyek ini, proses logout menghapus token aktif melalui `currentAccessToken()?->delete()`. Setelah data token dihapus dari database, Sanctum tidak lagi mengenali token tersebut sebagai token yang valid.

### 4. Login sebagai mahasiswa, lalu panggil `POST /api/v1/assignments`

Prediksi: Mahasiswa yang sudah berhasil login tetap tidak memiliki izin untuk membuat tugas karena tindakan tersebut merupakan hak dosen.

Hasil: Request menggunakan token mahasiswa menghasilkan `403 Forbidden`, bukan `401 Unauthorized`. Penolakan terjadi karena controller memeriksa apakah `lecturer_id` pada mata kuliah sesuai dengan ID pengguna yang sedang login. Mahasiswa memang sudah dikenali oleh sistem, tetapi tidak memiliki hak untuk melakukan tindakan tersebut. Jadi, `401` berkaitan dengan autentikasi, sedangkan `403` berkaitan dengan izin akses.

### 5. Hapus eager loading, lalu panggil daftar mata kuliah

Prediksi: Penghapusan eager loading dapat menyebabkan query tambahan ketika setiap data mata kuliah membutuhkan informasi dosen. Kondisi tersebut berpotensi menimbulkan masalah N+1.

Hasil: Jika relasi dosen diakses secara langsung melalui `$this->lecturer`, Laravel dapat menjalankan query tambahan untuk setiap mata kuliah yang ditampilkan. Misalnya, 15 mata kuliah dapat menghasilkan sekitar satu query utama dan hingga 15 query tambahan untuk mengambil data dosen.

Namun, `CourseResource` pada proyek ini menggunakan `whenLoaded('lecturer')`. Jika eager loading dihapus, relasi dosen tidak akan ditampilkan karena belum dimuat. Dengan cara tersebut, penghapusan eager loading saja tidak otomatis menghasilkan N+1. Masalah tersebut dapat terjadi apabila relasi tetap diakses melalui lazy loading.

### 6. Hapus throttle login, lalu jalankan 50 percobaan berturut-turut

Prediksi: Tanpa pembatasan request, pengguna dapat mengirimkan banyak percobaan login secara berulang. Kondisi ini meningkatkan risiko brute force karena sistem tidak membatasi frekuensi percobaan.

Hasil: Route login pada proyek menggunakan `throttle:5,1`, sehingga maksimal lima request dapat diproses dalam satu menit pada batas yang sama. Request berikutnya akan mendapatkan status `429 Too Many Requests`. Jika middleware tersebut dihapus, 50 percobaan login dapat terus diproses selama tidak ada pembatasan lain. Kredensial yang salah tetap dapat menghasilkan respons `422`, tetapi tidak lagi dihentikan oleh batas request tersebut.

### 7. Buat pesan berbeda untuk email tidak terdaftar dan password salah

Prediksi: Pesan kesalahan yang berbeda dapat memberikan informasi kepada pihak lain mengenai apakah suatu email benar-benar terdaftar di dalam sistem.

Hasil: Jika sistem menampilkan pesan seperti `Email tidak ditemukan` dan `Password salah`, orang lain dapat mengetahui keberadaan akun hanya dengan mencoba login. Informasi tersebut dapat digunakan untuk mengumpulkan daftar email yang terdaftar dan menjadi sasaran serangan berikutnya. Pada proyek KampusLMS, kedua kondisi menggunakan pesan umum `Email atau kata sandi salah.` sehingga pengguna tidak dapat membedakan apakah email tidak terdaftar atau password yang keliru.

## Ringkasan

Pada Minggu 6, saya mempelajari pembuatan dan pengelolaan REST API menggunakan Laravel, termasuk penggunaan API Resource, autentikasi Sanctum, dan Rate Limiting. Saya memahami bahwa API tidak hanya bertugas mengirimkan data dalam format JSON, tetapi juga harus memastikan data yang diberikan sesuai dengan hak akses pengguna.

Dari skenario BREAK, saya mengetahui beberapa risiko yang dapat muncul apabila pengamanan API dihilangkan, seperti terbukanya informasi pengguna, akses tanpa autentikasi, penggunaan token yang tidak valid, serta percobaan login berulang. Saya juga memahami bahwa penggunaan eager loading dapat membantu mengurangi query berulang, sedangkan pesan login yang bersifat umum dapat mencegah kebocoran informasi akun.

Secara keseluruhan, setiap bagian memiliki fungsi masing-masing. Route menentukan alamat endpoint, controller mengatur proses pengambilan data, API Resource mengatur bentuk respons, Sanctum memeriksa identitas pengguna, dan Rate Limiting membatasi jumlah request. Semua bagian tersebut diperlukan agar API dapat berjalan dengan baik dan tetap aman.