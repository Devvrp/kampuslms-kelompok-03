# 5.3 Read → Break → Fix → Build

__Nama : Fabyo Nathanael Suoth\
NIM : 10241027__

---

## READ

### 1. Jalankan `php artisan route:list --except-vendor`. Salin keluarannya ke catatan.

Saya menjalankan perintah tersebut melalui terminal untuk melihat seluruh route yang tersedia pada proyek KampusLMS.

Dari hasil pemeriksaan, route sudah dikelompokkan berdasarkan peran pengguna, yaitu `admin/`, `dosen/`, dan `mahasiswa/`. Route tersebut digunakan untuk mengakses fitur seperti courses, assignments, materials, dan submissions.

Berikut beberapa contoh route yang ditemukan:

| Method | URI | Controller / Method |
|---|---|---|
| GET | `admin/courses` | CourseController@index |
| POST | `admin/courses` | CourseController@store |
| GET | `admin/courses/{course}` | CourseController@show |
| PUT/PATCH | `admin/courses/{course}` | CourseController@update |
| DELETE | `admin/courses/{course}` | CourseController@destroy |
| GET | `dosen/courses/{course}/assignments` | AssignmentController@index |
| POST | `dosen/courses/{course}/assignments` | AssignmentController@store |
| GET | `dosen/assignments/{assignment}` | AssignmentController@show |
| GET | `dosen/assignments/{assignment}/submissions` | SubmissionController@index |
| GET | `dosen/submissions/{submission}` | SubmissionController@show |
| GET | `mahasiswa/courses/{course}/assignments` | AssignmentController@index |
| GET | `mahasiswa/assignments/{assignment}` | AssignmentController@show |
| POST | `mahasiswa/assignments/{assignment}/submissions` | SubmissionController@store |
| GET | `mahasiswa/submissions/{submission}` | SubmissionController@show |

Saya juga menemukan penggunaan `Route::resource()` yang dapat menghasilkan beberapa route sekaligus, seperti `index`, `create`, `store`, `show`, `edit`, `update`, dan `destroy`.

Pada route assignments, proyek menggunakan `shallow()`. Artinya, route untuk daftar dan pembuatan tugas masih menggunakan parameter `{course}`, sedangkan route untuk melihat, mengedit, memperbarui, dan menghapus tugas cukup menggunakan `{assignment}`.

---

### 2. Tandai setiap route yang menerima parameter model (`{course}`, `{assignment}`, dan lainnya).

Saya menemukan beberapa parameter model yang digunakan pada route proyek, yaitu `{course}`, `{assignment}`, `{submission}`, `{user}`, dan `{material}`. Parameter tersebut menunjukkan bahwa bagian URL dapat berubah sesuai ID data yang ingin diakses.

Berikut beberapa contoh route yang menggunakan parameter model:

| Parameter | Contoh Route |
|---|---|
| `{course}` | `admin/courses/{course}` |
| `{course}` | `dosen/courses/{course}/assignments` |
| `{assignment}` | `dosen/assignments/{assignment}` |
| `{assignment}` | `mahasiswa/assignments/{assignment}` |
| `{submission}` | `dosen/submissions/{submission}` |
| `{submission}` | `mahasiswa/submissions/{submission}` |
| `{material}` | `dosen/materials/{material}` |
| `{user}` | `admin/users/{user}` |

Contohnya terdapat pada method berikut:

```php
public function show(Submission $submission)
{
    return view('submissions.show', compact('submission'));
}
```

Ketika route dipanggil dengan ID submission tertentu, Laravel akan mencari data berdasarkan ID tersebut dan memasukkannya ke variabel `$submission`. Jika data tidak ditemukan, Laravel akan memberikan respons `404 Not Found`.

Namun, Route Model Binding hanya membantu menemukan data. Fitur tersebut tidak otomatis memeriksa apakah pengguna yang sedang login memiliki izin untuk melihat data tersebut.

---

### 3. Untuk setiap route bertanda, tentukan siapa saja yang seharusnya boleh mengaksesnya dan apa yang saat ini mencegah orang lain.

Menurut saya, hak akses setiap route harus disesuaikan dengan peran dan kepemilikan data.

Admin seharusnya dapat mengelola data mata kuliah dan pengguna. Dosen hanya boleh mengelola tugas serta materi dari mata kuliah yang diampunya. Mahasiswa hanya boleh melihat tugas dan materi dari mata kuliah yang diikutinya.

Untuk submission, mahasiswa hanya boleh melihat hasil pekerjaannya sendiri, sedangkan dosen pengampu boleh melihat submission mahasiswa dari mata kuliah yang diajarnya.

Pada kode proyek yang diperiksa, beberapa pengecekan kepemilikan sudah tersedia. Contohnya, `SubmissionController@show` memeriksa apakah submission merupakan milik mahasiswa yang mengakses atau berkaitan dengan dosen pengampu.

Namun, perlindungan tersebut tetap perlu diperiksa pada setiap route. Pembagian URL menggunakan prefix `admin/`, `dosen/`, dan `mahasiswa/` saja belum cukup untuk memastikan pengguna hanya dapat mengakses data miliknya.

Saya memahami bahwa ada perbedaan antara pengguna yang boleh masuk ke suatu bagian aplikasi dan pengguna yang boleh mengakses data tertentu. Keduanya membutuhkan pemeriksaan yang sesuai.

---

### 4. Buat tabel di `docs/minggu-05-<nama>.md` berjudul "Daftar Titik Rawan IDOR".

Saya membuat daftar route yang perlu diperhatikan karena menggunakan ID data pada URL. Jika sistem tidak memeriksa kepemilikan data, pengguna dapat mencoba mengganti ID untuk membuka data milik pengguna lain. Kondisi tersebut disebut IDOR (*Insecure Direct Object Reference*).

Berikut daftar titik rawan yang saya identifikasi:

| No | Route | Siapa yang Boleh Mengakses | Risiko | Rencana Perbaikan |
|---|---|---|---|---|
| 1 | `mahasiswa/submissions/{submission}` | Mahasiswa pemilik submission | Mahasiswa lain dapat melihat jawaban dan nilai | Memeriksa pemilik submission |
| 2 | `dosen/assignments/{assignment}` | Dosen pengampu | Dosen lain dapat membuka tugas yang bukan miliknya | Memeriksa kepemilikan assignment |
| 3 | `dosen/assignments/{assignment}/submissions` | Dosen pengampu | Dosen lain dapat melihat daftar submission | Memeriksa dosen pengampu |
| 4 | `dosen/courses/{course}/assignments` | Dosen pengampu mata kuliah | Dosen lain dapat mengelola tugas pada course tersebut | Memeriksa kepemilikan course |
| 5 | `dosen/materials/{material}` | Dosen pengampu | Materi milik dosen lain dapat diakses atau diubah | Memeriksa kepemilikan material |
| 6 | `mahasiswa/assignments/{assignment}` | Mahasiswa yang terdaftar | Mahasiswa yang tidak terdaftar dapat membuka tugas | Memeriksa keikutsertaan mahasiswa |

Daftar tersebut menjadi acuan untuk melihat bagian mana yang perlu diperiksa dan diperbaiki. Penerapan Policy pada minggu 7 dapat membantu mengatur pemeriksaan hak akses agar lebih terstruktur.

---

## BREAK

### 1. Login sebagai mahasiswa A. Buka submission milik mahasiswa B dengan mengubah angka di URL

Prediksi: Saya memperkirakan mahasiswa A tidak dapat melihat submission mahasiswa B. Namun, jika controller hanya mencari data berdasarkan ID tanpa memeriksa pemiliknya, submission tersebut masih berpotensi terbuka.

Hasil: Pada kode `SubmissionController@show` yang diperiksa, sudah terdapat pengecekan kepemilikan menggunakan `abort_unless()`. Jika ID pengguna tidak sesuai dengan pemilik submission, sistem akan memberikan respons `403 Forbidden`. Jadi, pada kode tersebut akses mahasiswa lain sudah dibatasi. Percobaan melalui browser belum dapat dilakukan karena kondisi proyek yang diperiksa belum memiliki halaman login yang dapat digunakan untuk simulasi tersebut.

---

### 2. Buka `/courses/1/assignments/99` di mana tugas 99 milik mata kuliah lain

Prediksi: Jika route tidak menggunakan pembatasan relasi, Laravel hanya akan mencari course dengan ID 1 dan assignment dengan ID 99 secara terpisah. Akibatnya, tugas dari mata kuliah lain masih berpotensi ditampilkan.

Hasil: Pada proyek yang diperiksa, URL tersebut tidak tersedia karena route assignments menggunakan `shallow()`. Detail tugas dibuka melalui route seperti `dosen/assignments/{assignment}`. Namun, jika menggunakan route bertingkat tanpa `scopeBindings()`, assignment masih berpotensi ditemukan meskipun bukan bagian dari course yang tercantum pada URL.

---

### 3. Aktifkan `Route::scopeBindings()`, lalu ulangi percobaan nomor 2

Prediksi: Saya memperkirakan Laravel akan memeriksa hubungan antara course dan assignment. Jika assignment tidak termasuk ke dalam course yang diminta, sistem akan memberikan respons `404 Not Found`.

Hasil: Pada proyek yang diperiksa, `scopeBindings()` sudah digunakan pada grup route dosen dan mahasiswa. Fitur ini membantu Laravel mencari model anak berdasarkan hubungan dengan model induknya. Jadi, assignment 99 tidak akan ditemukan melalui course 1 jika sebenarnya tugas tersebut merupakan bagian dari course 2.

Namun, karena route assignments menggunakan `shallow()`, route detail yang hanya membawa parameter `{assignment}` tidak lagi memiliki parameter `{course}` untuk diperiksa. Oleh karena itu, pengecekan kepemilikan tetap diperlukan pada route tersebut.

---

### 4. Daftarkan middleware di `app/Http/Kernel.php` seperti tutorial lama

Prediksi: Saya memperkirakan berkas `app/Http/Kernel.php` tidak tersedia karena proyek menggunakan Laravel 12.

Hasil: Setelah memeriksa struktur folder proyek, berkas `app/Http/Kernel.php` memang tidak ditemukan. Pada Laravel 12, pendaftaran alias middleware dilakukan melalui `bootstrap/app.php`.

Contoh pendaftarannya:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'role' => \App\Http\Middleware\EnsureUserHasRole::class,
    ]);
})
```

Jika alias middleware tidak didaftarkan dengan benar, route yang menggunakan `role:dosen` dapat menghasilkan error `Target class [role] does not exist`.

---

### 5. Pasang `role:admin` pada grup, lalu akses sebagai dosen

Prediksi: Saya memperkirakan pengguna dengan role dosen akan ditolak ketika mencoba membuka route yang hanya diperuntukkan bagi admin.

Hasil: Middleware akan memeriksa role pengguna sebelum request diteruskan ke controller. Jika pengguna yang mengakses adalah dosen, sistem akan memberikan respons `403 Forbidden`. Pada proyek, halaman penolakan tersebut menggunakan tampilan khusus di `resources/views/errors/403.blade.php`.

Dengan demikian, pengguna yang tidak memiliki role sesuai tidak dapat melanjutkan request ke controller. Percobaan ini merupakan simulasi penerapan middleware berdasarkan konfigurasi role.

---

### 6. Sebagai dosen A, edit mata kuliah milik dosen B (keduanya lolos `role:dosen`)

Prediksi: Saya memperkirakan dosen A tetap dapat melewati middleware karena memiliki role dosen. Hal ini terjadi karena middleware hanya memeriksa peran pengguna, bukan memeriksa siapa pemilik data yang sedang diakses.

Hasil: Middleware saja belum cukup untuk membatasi akses berdasarkan kepemilikan data. Sistem membutuhkan pemeriksaan tambahan, misalnya membandingkan `lecturer_id` pada course dengan ID dosen yang sedang login.

Pada proyek yang diperiksa, pengelolaan mata kuliah berada di area admin. Jadi, percobaan dosen A mengedit mata kuliah dosen B merupakan simulasi konsep, bukan route aktif yang dapat langsung digunakan oleh dosen. Contoh pengecekan kepemilikan yang sudah ada dapat dilihat pada `SubmissionController@index`, yang memeriksa apakah course memang milik dosen yang sedang mengakses.

Pemeriksaan seperti ini nantinya dapat dirapikan menggunakan Policy pada minggu 7.

---

## Ringkasan

Dari pembelajaran Minggu 5, saya memahami bahwa Route Model Binding membantu Laravel mencari data berdasarkan parameter URL, tetapi tidak otomatis memastikan pengguna memiliki izin untuk mengakses data tersebut. Jika tidak ada pemeriksaan kepemilikan, pengguna dapat mencoba mengganti ID pada URL untuk melihat data milik orang lain.

Saya juga memahami bahwa `scopeBindings()` digunakan untuk memastikan hubungan antara model induk dan anak pada route bertingkat. Sementara itu, middleware berfungsi membatasi akses berdasarkan role pengguna, sedangkan Policy digunakan untuk memeriksa hak akses terhadap data tertentu.

Selain itu, pada Laravel 12, alias middleware didaftarkan melalui `bootstrap/app.php`, bukan `app/Http/Kernel.php` seperti pada tutorial versi lama. Ke depannya, pemeriksaan kepemilikan perlu diterapkan secara konsisten pada setiap route agar data tidak dapat diakses atau diubah oleh pengguna yang tidak berhak.