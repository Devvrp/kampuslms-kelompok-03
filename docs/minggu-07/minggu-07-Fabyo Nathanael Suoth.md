# 7.3 Read → Break → Fix → Build

__Nama : Fabyo Nathanael Suoth  
NIM : 10241027__

## READ

### 1. Berkas mana yang menangani POST login? Method apa?

Proses login pada aplikasi web dimulai dari route yang terdapat di `routes/web.php`. Request dengan method POST menuju `/login` diarahkan ke controller `AuthenticatedSessionController`, tepatnya method `store()`.

```php
Route::post('/login', [
    AuthenticatedSessionController::class,
    'store',
])->name('login.store');
```

Lokasi controller berada di `app/Http/Controllers/Auth/AuthenticatedSessionController.php`. Method `store()` bertugas menerima data email dan password, memeriksa kredensial pengguna, kemudian membuat sesi login jika data yang dimasukkan sesuai.

### 2. Di baris mana `Auth::attempt()` atau setaranya dipanggil?

Pemeriksaan email dan password dilakukan di dalam method `store()` pada file `app/Http/Controllers/Auth/AuthenticatedSessionController.php`.

Kode yang digunakan adalah:

```php
if (! Auth::guard('web')->attempt($credentials, $remember)) {
    throw ValidationException::withMessages([
        'email' => 'Email atau kata sandi tidak sesuai.',
    ]);
}
```

Proyek ini menggunakan `Auth::guard('web')->attempt()` untuk memeriksa data login melalui autentikasi berbasis session. Laravel mencocokkan email dengan data pengguna, kemudian memeriksa password yang dimasukkan dengan hash password di database. Jika sesuai, pengguna berhasil login. Jika tidak, sistem memberikan pesan kesalahan.

Variabel `$remember` digunakan untuk menentukan apakah pengguna ingin tetap diingat oleh aplikasi.

### 3. Temukan `session()->regenerate()`. Kenapa kode tersebut digunakan?

Pemanggilan `session()->regenerate()` terdapat pada method `store()` di file `app/Http/Controllers/Auth/AuthenticatedSessionController.php`, setelah proses login berhasil.

```php
$request->session()->regenerate();
```

Kode tersebut berfungsi mengganti ID session lama dengan ID yang baru setelah pengguna berhasil login. Tujuannya adalah mencegah session fixation, yaitu kondisi ketika penyerang mencoba menggunakan ID session yang sudah diketahui sebelum pengguna melakukan autentikasi.

Dengan mengganti ID session setelah login, sesi sebelum autentikasi tidak lagi digunakan sebagai sesi pengguna yang sudah berhasil masuk. Oleh karena itu, regenerasi session merupakan salah satu bagian penting dalam menjaga keamanan proses login.

### 4. Di mana kata sandi di-hash? Cari cast `hashed` pada model User.

Pengaturan hashing password terdapat pada file `app/Models/User.php`, tepatnya di dalam method `casts()`.

```php
protected function casts(): array
{
    return [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];
}
```

Cast `hashed` membuat Laravel memproses password secara otomatis ketika nilai tersebut disimpan melalui model User. Dengan demikian, password tidak disimpan sebagai teks biasa di database.

Jika seseorang mendapatkan akses ke database, nilai password yang tersimpan tidak langsung memperlihatkan password asli pengguna. Penggunaan hashing ini membantu melindungi kredensial akun apabila terjadi kebocoran data.

### 5. Buka DevTools → Cookies sebelum dan sesudah login. Bandingkan nilai cookie session.

Pemeriksaan cookie session dapat dilakukan melalui Developer Tools pada browser, tepatnya di bagian Application → Cookies. Sebelum login, browser memiliki cookie untuk menyimpan identitas sesi pengunjung. Setelah login berhasil, nilai session akan diperbarui karena adanya pemanggilan `session()->regenerate()`.

Perbandingannya dapat dilihat sebagai berikut:

| Kondisi | Status Pengguna | Nilai Cookie Session |
|---|---|---|
| Sebelum login | Guest | ID session awal |
| Setelah login | Authenticated | ID session baru |

Nilai cookie setelah login seharusnya berbeda dari sebelumnya. Perubahan ini menunjukkan bahwa Laravel membuat session baru setelah proses autentikasi berhasil. Tujuannya untuk mengurangi risiko session fixation.

### 6. Logout, lalu tekan tombol Back. Apa yang terjadi? Kenapa?

Proses logout terdapat pada method `destroy()` di file `app/Http/Controllers/Auth/AuthenticatedSessionController.php`.

```php
Auth::guard('web')->logout();

$request->session()->invalidate();
$request->session()->regenerateToken();
```

Ketika pengguna logout, Laravel mengakhiri autentikasi, menghapus data session yang sedang digunakan, dan membuat token CSRF baru. Setelah itu, pengguna diarahkan kembali ke halaman login.

Jika tombol Back ditekan, browser mungkin masih menampilkan halaman sebelumnya karena halaman tersebut tersimpan sementara di cache browser. Namun, ketika halaman dimuat ulang atau pengguna mencoba membuka halaman yang membutuhkan autentikasi, Laravel akan memeriksa session dan mengarahkan pengguna kembali ke halaman login.

Artinya, tampilan halaman yang masih terlihat setelah logout tidak berarti session pengguna masih aktif. Akses ke halaman yang dilindungi tetap diperiksa oleh server.

## BREAK

### 1. Hapus `session()->regenerate()` dari proses login

Prediksi: Jika regenerasi session dihilangkan, ID session yang digunakan sebelum login berpotensi tetap sama setelah pengguna berhasil masuk. Kondisi tersebut dapat membuka peluang terjadinya session fixation.

Hasil: Tanpa pemanggilan `session()->regenerate()`, tidak ada pergantian ID session secara eksplisit pada bagian controller setelah login. Sebaliknya, ketika kode tersebut digunakan, ID session sebelum dan sesudah login akan berbeda. Hal ini menunjukkan pentingnya mengganti ID session setelah autentikasi berhasil agar ID lama tidak terus digunakan.

### 2. Hapus `Gate::authorize()` dari method update, tetapi biarkan `@can` di Blade

Prediksi: Tombol update mungkin tetap tidak terlihat pada halaman pengguna yang tidak memiliki izin, tetapi request langsung ke endpoint masih berpotensi diproses karena pemeriksaan otorisasi di controller sudah dihilangkan.

Hasil: Direktif `@can` hanya mengatur apakah tombol ditampilkan pada halaman. Jika `Gate::authorize()` dihapus dan tidak ada pemeriksaan otorisasi lain di server, pengguna masih dapat mencoba mengirim request PUT secara langsung menggunakan curl atau Postman. Pada pengujian, penghapusan pemeriksaan di controller memungkinkan perubahan data lolos meskipun tombol update tidak ditampilkan.

Percobaan ini menunjukkan bahwa menyembunyikan tombol bukan berarti akses sudah diamankan. Pemeriksaan hak akses harus tetap dilakukan di sisi server menggunakan Gate atau Policy.

### 3. Sebagai dosen A, kirim PUT ke mata kuliah milik dosen B melalui curl

Prediksi: Dosen A tidak seharusnya dapat mengubah data mata kuliah yang dimiliki dosen B. Request tersebut diperkirakan ditolak dengan status `403 Forbidden`.

Hasil: Sistem menolak permintaan karena Policy memeriksa kepemilikan mata kuliah sebelum perubahan dilakukan. Pada `CoursePolicy` atau `AssignmentPolicy`, pengguna yang bukan pemilik data tidak mendapatkan izin untuk melakukan update. Dengan demikian, data milik dosen B tetap tidak berubah ketika dosen A mencoba mengubahnya.

Percobaan ini memperlihatkan bahwa pengguna yang memiliki role sama belum tentu mempunyai akses terhadap seluruh data milik pengguna lain.

### 4. Sebagai mahasiswa, buka submission milik mahasiswa lain (IDOR Minggu 5)

Prediksi: Mahasiswa A tidak dapat membuka submission milik mahasiswa B meskipun mengetahui ID submission dan memasukkannya langsung ke URL. Sistem seharusnya memberikan status `403 Forbidden`.

Hasil: Akses ditolak karena `SubmissionPolicy` memeriksa apakah ID pemilik submission sesuai dengan ID pengguna yang sedang login. Jika kedua ID berbeda, pengguna tidak diizinkan melihat data tersebut.

Pemeriksaan kepemilikan ini penting untuk mencegah IDOR (*Insecure Direct Object Reference*). Celah IDOR dapat terjadi ketika aplikasi hanya menggunakan ID dari URL tanpa memastikan apakah pengguna memang berhak mengakses data yang diminta.

### 5. Ubah index menjadi `Course::paginate()` polos, lalu login sebagai mahasiswa

Prediksi: Jika query daftar mata kuliah hanya menggunakan `Course::paginate()` tanpa filter berdasarkan enrollment, mahasiswa dapat melihat mata kuliah yang sebenarnya tidak diikutinya.

Hasil: Query tanpa pembatasan akan mengambil seluruh mata kuliah yang tersedia di database, bukan hanya mata kuliah yang terdaftar untuk mahasiswa tersebut. Akibatnya, informasi mata kuliah lain dapat ikut muncul pada halaman daftar.

Hal ini merupakan kebocoran data pada tingkat daftar. Untuk menghindarinya, query perlu membatasi hasil berdasarkan relasi mata kuliah yang diikuti oleh pengguna, bukan hanya mengandalkan pemeriksaan akses pada halaman detail.

### 6. Kirim `role=admin` melalui form edit profil

Prediksi: Pengguna mencoba menambahkan parameter `role=admin` ketika memperbarui profil agar hak akses akunnya berubah menjadi admin. Namun, perubahan tersebut seharusnya tidak berhasil karena atribut role tidak diizinkan untuk diisi melalui mass assignment.

Hasil: Pada file `app/Models/User.php`, properti `$fillable` hanya mengizinkan atribut berikut:

```php
protected $fillable = [
    'name',
    'email',
    'password',
];
```

Karena `role` tidak terdapat dalam daftar tersebut, atribut itu tidak dapat diubah melalui mass assignment biasa. Dengan demikian, nama atau email pengguna masih dapat diperbarui, tetapi role tetap menggunakan nilai sebelumnya.

Pembatasan `$fillable` berfungsi mencegah pengguna mengubah atribut penting yang tidak seharusnya dapat dikendalikan melalui form profil, seperti role dan hak akses akun.

### 7. Hapus cast `hashed`, buat user baru, lalu periksa kolom password di database

Prediksi: Jika cast `hashed` dihapus dan tidak ada proses hashing lain ketika pengguna dibuat, password yang dimasukkan berpotensi tersimpan dalam bentuk teks biasa di database.

Hasil: Cast `hashed` pada model `User` bertugas mengubah password menjadi hash secara otomatis ketika disimpan melalui model. Jika pengaturan tersebut dihapus tanpa menggantinya dengan proses hashing lain, password dapat tersimpan sebagai teks biasa. Kondisi ini sangat berbahaya karena password pengguna dapat langsung terbaca apabila database mengalami kebocoran.

Namun, hasilnya juga bergantung pada proses penyimpanan. Jika controller masih menggunakan `Hash::make()`, password tetap di-hash meskipun cast `hashed` sudah dihapus.

### 8. Login, salin cookie session, lalu tempel di browser lain

Prediksi: Jika cookie session yang masih berlaku disalin ke browser lain, browser tersebut berpotensi menggunakan identitas pengguna yang sama tanpa harus login kembali.

Hasil: Cookie session berfungsi sebagai tanda pengenal sesi pengguna. Apabila cookie yang disalin masih valid dan diterima oleh server, browser kedua dapat mengakses aplikasi menggunakan session pemilik cookie tersebut. Kondisi ini dikenal sebagai session hijacking.

Karena itu, cookie session perlu dilindungi melalui beberapa pengaturan:

- `HttpOnly`: Mencegah JavaScript membaca cookie secara langsung melalui `document.cookie`.
- `Secure`: Membatasi pengiriman cookie agar hanya dilakukan melalui koneksi HTTPS.
- `SameSite`: Membantu mengurangi risiko pengiriman cookie pada request lintas situs yang tidak diinginkan.

Pengaturan tersebut membantu menjaga cookie session, tetapi tidak menjamin cookie yang sudah berhasil dicuri tidak dapat digunakan. Oleh karena itu, keamanan session tetap perlu diperhatikan selama pengguna mengakses aplikasi.

## Ringkasan

Pada Minggu 7, saya mempelajari proses autentikasi menggunakan session web, pengelolaan cookie, serta pembatasan hak akses menggunakan Gate dan Policy. Saya memahami bahwa autentikasi digunakan untuk memastikan identitas pengguna, sedangkan otorisasi menentukan data dan tindakan yang boleh dilakukan oleh pengguna tersebut.

Dari percobaan BREAK, saya mengetahui bahwa keamanan aplikasi tidak cukup hanya dengan menyembunyikan tombol melalui Blade. Pemeriksaan izin tetap harus dilakukan di server agar request langsung tidak dapat melewati aturan akses. Saya juga memahami pentingnya memeriksa kepemilikan data untuk mencegah IDOR, membatasi atribut melalui `$fillable`, serta menggunakan hashing agar password tidak tersimpan sebagai teks biasa.

Selain itu, pengelolaan session juga perlu diperhatikan. Regenerasi ID session setelah login, penghapusan session saat logout, dan perlindungan cookie melalui `HttpOnly`, `Secure`, serta `SameSite` membantu mengurangi risiko penyalahgunaan sesi pengguna.

Secara keseluruhan, autentikasi, otorisasi, validasi kepemilikan data, dan perlindungan session harus diterapkan bersama agar akses ke aplikasi KampusLMS tetap sesuai dengan hak masing-masing pengguna.