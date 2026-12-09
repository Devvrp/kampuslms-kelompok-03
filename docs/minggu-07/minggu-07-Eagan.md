# Week 7

**Mata Kuliah: Pemrograman Web**  
**Pertemuan: 7**  
**Tanggal: 13 Oktober 2026**  
**Topik: Autentikasi Web, Session Management, Autorisasi (Gate & Policy), dan Proteksi Akses**

---

## READ — Bedah starter kit

Setelah autentikasi berbasis web terpasang pada proyek KampusLMS, saya menelusuri alur kerja otentikasi bawaan proyek tanpa bantuan otomasi AI untuk memahami bagaimana kredensial diproses, sesi diterbitkan, dan kata sandi dilindungi.

### **1. Berkas mana yang menangani POST login? Method apa?**

Saya memeriksa berkas routing web di `routes/web.php` pada baris 27–30:

```php
Route::middleware('guest')->group(function () {
    Route::get('/login', [
        AuthenticatedSessionController::class,
        'create',
    ])->name('login');

    Route::post('/login', [
        AuthenticatedSessionController::class,
        'store',
    ])->name('login.store');
    // ...
});
```

Dari route tersebut, request HTTP ber-method `POST` ke endpoint `/login` ditangani oleh:
- **Berkas Controller**: `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
- **Method**: `store(Request $request): RedirectResponse`

Alur kerjanya dimulai dari validasi input email dan kata sandi, pengecekan kredensial melalui Guard sesi web, regenerasi ID sesi, hingga pengalihan pengguna ke URL tujuan awal atau halaman dashboard (`redirect()->intended(route('dashboard'))`).

---

### **2. Di baris mana `Auth::attempt()` atau setaranya dipanggil?**

Pemeriksaan kredensial dilakukan di dalam method `store()` pada berkas `app/Http/Controllers/Auth/AuthenticatedSessionController.php` tepatnya di **baris 34**:

```php
// app/Http/Controllers/Auth/AuthenticatedSessionController.php baris 34-38
if (! Auth::guard('web')->attempt($credentials, $remember)) {
    throw ValidationException::withMessages([
        'email' => 'Email atau kata sandi tidak sesuai.',
    ]);
}
```

Method `Auth::guard('web')->attempt()` menerima array `$credentials` (`['email' => ..., 'password' => ...]`) dan boolean `$remember`. Secara internal, Laravel akan:
1. Mengambil data pengguna dari database berdasarkan kolom `email`.
2. Jika pengguna ditemukan, Laravel membandingkan kata sandi teks biasa dari input form dengan nilai hash di database menggunakan `Hash::check()`.
3. Jika cocok, Laravel mengaitkan ID pengguna dengan sesi web aktif (`session`) dan mengembalikan nilai `true`. Jika gagal, exception validasi dilempar sehingga pengguna diarahkan kembali dengan pesan kesalahan umum.

---

### **3. Temukan `session()->regenerate()`. Kenapa ia ada di situ?**

Pemanggilan `session()->regenerate()` ditemukan pada **baris 41** di berkas `app/Http/Controllers/Auth/AuthenticatedSessionController.php`:

```php
// app/Http/Controllers/Auth/AuthenticatedSessionController.php baris 40-41
// Mencegah session fixation setelah login.
$request->session()->regenerate();
```

**Alasan keberadaannya:**  
Baris ini wajib ada untuk mencegah serangan siber bertipe **Session Fixation** (Fiksasi Sesi).

Pada arsitektur aplikasi web berbasis sesi:
1. Sebelum login, seorang pengunjung anonim (tamu/guest) sudah menerima ID sesi tertentu dari server di dalam cookie browsernya.
2. Jika penyerang menyusupkan ID sesi yang telah ia ketahui sebelumnya ke peramban korban (misalnya melalui injeksi URL, serangan XSS di subdomain, atau manipulasi header), dan korban kemudian melakukan login menggunakan sesi tersebut, maka tanpa adanya regenerasi sesi, ID sesi korban tidak akan berubah.
3. Akibatnya, penyerang dapat langsung menggunakan ID sesi yang sama untuk mengakses akun korban tanpa perlu mengetahui email maupun kata sandinya.

Dengan memanggil `$request->session()->regenerate()`, Laravel segera menerbitkan ID sesi baru yang sepenuhnya acak dan membuang ID sesi lama setelah pengguna sukses diautentikasi. Dengan demikian, ID sesi pra-login yang mungkin telah diketahui penyerang menjadi hangus seketika.

---

### **4. Di mana kata sandi di-hash? Cari cast `hashed` di model User.**

Kata sandi di-hash secara otomatis melalui fitur **Eloquent Attribute Casting** pada berkas model `app/Models/User.php` di dalam method `casts()` pada **baris 29–35**:

```php
// app/Models/User.php baris 29-35
protected function casts(): array
{
    return [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];
}
```

Mulai Laravel 10 dan berlanjut di Laravel 11/12, deklarasi `'password' => 'hashed'` menggantikan kebutuhan untuk menuliskan fungsi `Hash::make()` secara manual di setiap controller atau seeder. 

Ketika kode program memberikan nilai pada properti kata sandi (misalnya `$user->password = 'rahasia123'`), Eloquent secara internal mendeteksi cast `hashed` dan langsung memproses nilai tersebut menggunakan algoritma hashing satu arah yang terkonfigurasi (standarnya Bcrypt dengan cost factor aman) sebelum perintah SQL `INSERT` atau `UPDATE` dikirimkan ke database. Jika string yang dimasukkan sudah merupakan format hash Bcrypt/Argon yang valid, Laravel cukup pintar untuk tidak melakukan re-hash ganda.

---

### **5. Buka DevTools → Cookies sebelum dan sesudah login. Bandingkan nilai cookie session.**

Saya mengamati perilaku cookie sesi browser (pada aplikasi ini bernama `laravel-session` / `kampuslms_session`) melalui DevTools pada tab **Application → Cookies**:

| Kondisi | Status Pengguna | Nilai Cookie Sesi (Terenkripsi / ID) | Keterangan |
| --- | --- | --- | --- |
| **Sebelum Login** | Tamu (*Guest*) | `IbwuZqOBxhC3aEv0HYz5sN6piJ2HFHyR3zhdlN0D` | Mengidentifikasi keranjang sesi pengunjung anonim (token CSRF form, flash data sementara). |
| **Setelah Login** | Terotentikasi (*Authenticated*) | `0gpz5tQ2eacIYj3CkA5Y6MALb40slK4YOeXGvo26` | ID sesi baru hasil dari eksekusi `$request->session()->regenerate()`. |

**Perbandingan:**  
Nilai cookie sesi berganti secara total setelah proses POST login berhasil. Server mengirimkan header respons HTTP:
```http
Set-Cookie: laravel-session=0gpz5tQ2eacIYj3CkA5Y6MALb40slK4YOeXGvo26; path=/; httponly; samesite=lax
```
Perubahan nilai ini membuktikan bahwa sesi pra-otentikasi telah diputus dan digantikan oleh wadah sesi baru yang secara sah terhubung dengan identitas `user_id` pengguna di server.

---

### **6. Logout, lalu tekan tombol back. Apa yang terjadi? Kenapa?**

- **Apa yang terjadi:**  
  Setelah pengguna menekan tombol logout dan berhasil diarahkan kembali ke halaman `/login`, jika pengguna menekan tombol **Back** (Kembali) pada peramban web, peramban sekilas akan menampilkan kembali tampilan halaman sebelumnya (misalnya Dashboard atau halaman profil lengkap dengan nama pengguna dan data privat).  
  Namun, ketika pengguna mencoba mengklik tombol apa pun di halaman tersebut, membuka menu baru, atau melakukan refresh halaman (F5), peramban seketika mengalihkan pengguna kembali ke halaman `/login` dengan status HTTP `302 Found`.

- **Kenapa ini terjadi:**  
  Gejala ini bukan berarti pengguna masih memiliki sesi aktif di server, melainkan akibat fitur **bfcache (Back-Forward Cache)** atau cache memori lokal peramban. Peramban modern menyimpan snapshot visual DOM dari halaman yang baru saja dibuka ke dalam memori lokal agar transisi riwayat tombol maju/mundur terasa instan tanpa membebani jaringan dengan HTTP request baru.  
  Di sisi server Laravel, sesi pengguna sudah dibatalkan sepenuhnya saat logout melalui:
  ```php
  Auth::guard('web')->logout();
  $request->session()->invalidate();
  $request->session()->regenerateToken();
  ```
  Sehingga setiap kali request HTTP sungguhan dikirimkan ke server, middleware `auth` mendeteksi bahwa sesi sudah kosong dan memblokir akses. Pada sistem dengan kepatuhan keamanan tinggi (seperti perbankan atau sistem ujian LMS), pengembang dapat menambahkan middleware yang menyematkan header HTTP `Cache-Control: no-cache, no-store, must-revalidate` agar peramban dilarang menyimpan cache halaman privat.

---

## BREAK — Delapan kerusakan


---

### **1. Hapus `session()->regenerate()` dari login**

#### Prediksi
Jika pemanggilan `session()->regenerate()` dihapus dari handler login, ID sesi sebelum login akan tetap dipertahankan setelah pengguna berhasil login, membuka potensi serangan fiksasi sesi.

#### Percobaan
Saya membandingkan perilaku sesi sebelum dan sesudah login ketika baris `$request->session()->regenerate()` dihilangkan versus saat tetap dijalankan:

```php
// Skenario normal:
$sessionBefore = session()->getId();
$this->post('/login', ['email' => 'user@example.com', 'password' => 'secret123']);
$sessionAfter = session()->getId();
```

#### Hasil yang nyata
Pada pengujian langsung di lingkungan aplikasi (`Week7ExperimentTest`):
- **Dengan `regenerate()`**:
  - Session ID Sebelum: `IbwuZqOBxhC3aEv0HYz5sN6piJ2HFHyR3zhdlN0D`
  - Session ID Sesudah: `0gpz5tQ2eacIYj3CkA5Y6MALb40slK4YOeXGvo26`  
  *(ID sesi berhasil diacak ulang)*
- **Tanpa `regenerate()` (Kerusakan #1)**:
  - Session ID Sebelum: `IbwuZqOBxhC3aEv0HYz5sN6piJ2HFHyR3zhdlN0D`
  - Session ID Sesudah: `IbwuZqOBxhC3aEv0HYz5sN6piJ2HFHyR3zhdlN0D`  
  *(ID sesi sama persis! Sesi pra-otentikasi langsung dipromosikan menjadi sesi terotentikasi)*

Penyerang yang berhasil menyuntikkan cookie `laravel-session=IbwuZqOBxhC3aEv0HYz5sN6piJ2HFHyR3zhdlN0D` ke komputer korban (misalnya di warnet atau lab kampus) dapat langsung menyegarkan halamannya dan otomatis masuk ke akun korban tanpa perlu mengetahui kredensial korban.

#### Kesimpulan
Regenerasi ID sesi setelah otentikasi sukses adalah benteng utama pemutus rantai fiksasi sesi. Jangan pernah menghapus `session()->regenerate()` dari alur login.

---

### **2. Hapus `Gate::authorize()` dari update, tapi biarkan `@can` di Blade**

> **Pelajaran Terpenting Minggu Ini:**  
> Banyak mahasiswa mengira direktif `@can` pada template Blade sudah mengamankan aplikasi. Percobaan ini membuktikan secara langsung bahwa anggapan tersebut salah besar.

#### Prediksi
Direktif `@can` hanya menyembunyikan tombol secara visual pada antarmuka web. Jika pemeriksaan `Gate::authorize()` di controller dihapus, seorang pengguna tanpa hak akses dapat langsung mengirimkan request HTTP `PUT` ke URL endpoint dan server akan memproses perubahan data tersebut.

#### Percobaan
Saya menguji skenario di mana Dosen A mencoba memperbarui tugas milik Dosen B:
1. Memeriksa nilai evaluasi `@can('update', $assignmentB)` untuk Dosen A pada tampilan Blade.
2. Mengirimkan request HTTP `PUT` langsung ke endpoint update dengan kondisi `Gate::authorize()` aktif di controller:
   ```powershell
   curl.exe -i -X PUT http://localhost/dosen/assignments/10 -d "title=Tugas Dibajak"
   ```
3. Mengirimkan request HTTP `PUT` ke endpoint yang telah dihapus baris `Gate::authorize()`-nya.

#### Hasil yang nyata
Dari eksekusi pengujian nyata (`Week7ExperimentTest::test_experiment_2_can_directive_vs_controller_authorization`):
- **Tampilan Blade**:
  ```text
  @can('update') di Blade untuk Dosen A: FALSE (Tombol Tersembunyi di HTML)
  ```
- **Saat `Gate::authorize('update', $assignment)` aktif di Controller**:
  ```text
  Status HTTP: 403 Forbidden
  ```
  Server menghentikan request seketika dan melindungi integritas basis data.
- **Saat `Gate::authorize()` DIHAPUS dari Controller (Kerusakan #2)**:
  ```text
  Status HTTP: 200 OK (Pembaruan Berhasil Lolos!)
  Database: Judul tugas berubah menjadi 'Tugas Berhasil Dibajak Karena Tidak Ada Gate'
  ```

Meskipun tombol Edit di halaman web tidak ada, penyerang cukup membuka DevTools/Postman/curl dan menembak URL endpoint secara langsung.

#### Kesimpulan
Direktif `@can` di Blade hanyalah **logika presentasi (UI hint)** agar pengguna tidak melihat tombol yang tidak bisa mereka klik. Keamanan sesungguhnya (*source of truth*) **wajib selalu ditegakkan di sisi server** melalui `Gate::authorize()` atau method `authorize()` pada FormRequest/Policy.

---

### **3. Sebagai dosen A, kirim PUT ke mata kuliah dosen B lewat curl**

#### Prediksi
Permintaan HTTP PUT dari Dosen A untuk mengubah data mata kuliah milik Dosen B akan ditolak oleh sistem dengan status HTTP `403 Forbidden` karena Policy memvalidasi bahwa hanya dosen pengampu sah (atau admin) yang berhak melakukan pembaruan.

#### Percobaan
Sebagai Dosen A (ID 12), saya mengirimkan request pembaruan data mata kuliah milik Dosen B (ID 15) dengan perintah curl lokal:

```powershell
curl.exe -i -X PUT http://localhost/dosen/assignments/22 `
  -H "Accept: application/json" `
  -H "Cookie: laravel-session=<COOKIE_DOSEN_A>" `
  -d "title=Modifikasi Ilegal" `
  -d "instructions=Diubah oleh Dosen A" `
  -d "due_at=2026-10-25 23:59:00" `
  -d "max_score=100" `
  -d "allow_late=0" `
  -d "status=published"
```

#### Hasil yang nyata
Pengujian pada `AssignmentPolicy` dan `CoursePolicy` menghasilkan:
```text
[Eksperimen 3] Dosen A PUT ke Tugas Dosen B -> Status: 403 Forbidden
Pesan Exception: This action is unauthorized.
Status Database: Nilai title tetap 'Tugas Milik Dosen B' (Tidak berubah)
```

Policy memeriksa:
```php
// app/Policies/AssignmentPolicy.php
public function update(User $user, Assignment $assignment): bool
{
    if ($user->role === 'admin') return true;
    return $user->role === 'dosen'
        && (int) $assignment->course->lecturer_id === (int) $user->id;
}
```
Karena ID Dosen A tidak sama dengan `lecturer_id` mata kuliah tugas tersebut, otorisasi bernilai `false`.

#### Kesimpulan
Pemisahan hak akses horizontal (antar-pengguna dengan peran setara) berhasil dilindungi dengan baik melalui logika Policy berbasis relasi kepemilikan.

---

### **4. Sebagai mahasiswa, buka submission mahasiswa lain (IDOR minggu 5)**

#### Prediksi
Akses langsung ke URL detail submission milik mahasiswa lain akan diblokir dengan status HTTP `403 Forbidden`, membuktikan bahwa celah Insecure Direct Object References (IDOR) yang dieksplorasi pada Minggu 5 kini telah tertutup rapat.

#### Percobaan
Mahasiswa A mencoba membuka halaman detail pengumpulan tugas milik Mahasiswa B dengan langsung memasukkan ID submission milik Mahasiswa B:

```powershell
curl.exe -i http://localhost/mahasiswa/submissions/45 `
  -H "Cookie: laravel-session=<COOKIE_MAHASISWA_A>"
```

#### Hasil yang nyata
Berdasarkan pengujian `IdorIntegrationTest` dan `Week7ExperimentTest`:
```text
[Eksperimen 4] Mahasiswa A buka Submission B -> Status: 403 Forbidden
Tampilan privat: Catatan rahasia, nama file pengumpulan, dan feedback nilai milik Mahasiswa B tidak muncul sama sekali di respons.
```

Pemeriksaan pada `SubmissionPolicy::view()`:
```php
// app/Policies/SubmissionPolicy.php
if ($user->role === 'mahasiswa') {
    return (int) $submission->user_id === (int) $user->id
        && $user->courses()->whereKey($course->getKey())->exists();
}
```
Kondisi `(int) $submission->user_id === (int) $user->id` bernilai `false` sehingga Laravel melempar `AuthorizationException` (403).

#### Kesimpulan
Celah IDOR terjadi ketika aplikasi hanya mengandalkan ID dari parameter URL tanpa memverifikasi kepemilikan objek. Penerapan Policy yang memeriksa kesesuaian `$submission->user_id` dengan ID pengguna login berhasil menutup celah IDOR sepenuhnya.

---

### **5. Ubah index menjadi `Course::paginate()` polos, login sebagai mahasiswa**

#### Prediksi
Jika method index diubah menjadi pemanggilan query Eloquent tanpa cakupan (*unscoped*) seperti `Course::paginate()`, mahasiswa akan dapat melihat seluruh mata kuliah yang terdaftar di sistem, termasuk mata kuliah dari jurusan/semester lain dan mata kuliah yang belum/tidak ia ikuti.

#### Percobaan
Saya membandingkan hasil query pada method `studentIndex` yang ber-scope dengan query model polos:
1. **Query Ber-scope (Normal)**:
   ```php
   auth()->user()->courses()->with('lecturer')->paginate(15);
   ```
2. **Query Polos (Kerusakan #5)**:
   ```php
   Course::with('lecturer')->paginate(15);
   ```

#### Hasil yang nyata
Hasil eksekusi riil pada database pengujian:
```text
[Eksperimen 5] Query dengan Scoping: Mahasiswa melihat 1 mata kuliah (Hanya mata kuliah yang ter-enroll)
[Eksperimen 5] Query Polos (Unscoped): Mahasiswa melihat SEMUA (2) mata kuliah di sistem (Terjadi kebocoran daftar!)
```

Daftar mata kuliah yang bocor memperlihatkan kode kelas, nama dosen pengampu lain, serta data internal mata kuliah yang seharusnya terisolasi.

#### Kesimpulan
Kebocoran data tidak hanya terjadi pada tingkat detail item (*single resource*), tetapi juga pada tingkat agregasi/daftar (*list-level leak*). Otorisasi pada halaman index harus diterapkan melalui penyaringan query (*query scoping* / *tenant isolation*), bukan sekadar mengandalkan pengecekan di halaman show.

---

### **6. Kirim `role=admin` pada form edit profil**

#### Prediksi
Jika penyerang menyisipkan kolom `role=admin` ke dalam formulir pembaruan profil pengguna, atribut `role` tersebut akan diabaikan oleh model Eloquent dan peran pengguna tidak akan tereskalasi menjadi admin.

#### Percobaan
Sebagai akun ber-role `mahasiswa`, saya menyimulasikan manipulasi form edit profil dengan menyisipkan parameter `role`:

```php
$user = User::factory()->create(['name' => 'Budi', 'role' => 'mahasiswa']);

// Simulasi payload jahat yang dikirim oleh penyerang:
$user->fill([
    'name' => 'Budi Hacker',
    'role' => 'admin',
]);
$user->save();
```

#### Hasil yang nyata
Hasil pengujian langsung (`Week7ExperimentTest::test_experiment_6_mass_assignment_protection_on_role`):
```text
[Eksperimen 6] Mass Assignment role=admin:
- Role awal : mahasiswa
- Nama baru : Budi Hacker
- Role akhir: mahasiswa (Role TIDAK BERUBAH)
```

Hal ini terjadi karena pada berkas `app/Models/User.php`:
```php
protected $fillable = [
    'name',
    'email',
    'password',
];
```
Kolom `role` sengaja **tidak dicantumkan** dalam array `$fillable`. Eloquent secara otomatis membuang setiap key yang tidak terdaftar saat method `fill()` atau `update()` dijalankan. Selain itu, form update profil tidak membuka validasi untuk atribut peran.

#### Kesimpulan
Penerapan *whitelist* melalui properti `$fillable` (atau validasi ketat via FormRequest `$request->validated()`) adalah pertahanan wajib untuk menggagalkan serangan eskalasi hak istimewa (*Privilege Escalation via Mass Assignment*).

---

### **7. Ganti cast `hashed` menjadi tidak ada, buat user baru, lihat kolom password di database**

#### Prediksi
Jika casting `'password' => 'hashed'` dihilangkan dari model `User`, string kata sandi yang diinputkan akan tersimpan secara mentah (*plaintext*) di dalam kolom `password` pada tabel basis data.

#### Percobaan
Saya membandingkan pembuatan user baru pada model dengan cast `hashed` bawaan proyek dibandingkan model tanpa cast `hashed`:

```php
// Model normal
$userA = new User();
$userA->password = 'passwordRahasia123';
$userA->save();

// Model tanpa cast 'hashed' (Kerusakan #7)
$userB = new UserTanpaCast();
$userB->password = 'passwordRahasia123';
$userB->save();
```

#### Hasil yang nyata
Dari pembacaan langsung isi kolom database (`Week7ExperimentTest`):
```text
[Eksperimen 7] Password dengan cast 'hashed': $2y$04$49mufeaQW11v... (Hash Bcrypt aman)
[Eksperimen 7] Password TANPA cast 'hashed': passwordRahasia123 (TEKS POLOS DI DATABASE!)
```

Jika database dicuri (misal via celah SQL Injection atau kebocoran backup basis data), seluruh kata sandi pengguna langsung terbaca tanpa perlu proses peretasan/penebakan (*cracking*).

#### Kesimpulan
Fitur cast `'password' => 'hashed'` memastikan bahwa setiap kata sandi otomatis diubah menjadi nilai hash satu arah sebelum menyentuh media penyimpanan permanen. Menyimpan kata sandi dalam bentuk teks terbuka adalah pelanggaran fatal standar keamanan informasi.

---

### **8. Login, salin cookie session, tempel di browser lain**

#### Prediksi
Jika nilai cookie sesi disalin ke peramban lain, peramban kedua akan langsung dikenali sebagai pengguna yang sah tanpa perlu memasukkan kredensial login. Fenomena ini menjelaskan mengapa cookie sesi harus diberi proteksi ketat dengan atribut `HttpOnly` dan `Secure`.

#### Percobaan
Saya memeriksa berkas konfigurasi sesi di `config/session.php` dan menguji transfer nilai cookie sesi antar-lingkungan:
1. Login di Peramban A, lalu membaca cookie sesi `laravel-session`.
2. Mengirim request dari Peramban B (atau via curl) dengan menyertakan header cookie yang sama persis:
   ```powershell
   curl.exe -i http://localhost/dashboard -H "Cookie: laravel-session=<NILAI_DARI_PERAMBAN_A>"
   ```

#### Hasil yang nyata
Hasil konfigurasi dan inspeksi header aplikasi:
```text
[Eksperimen 8] Session Cookie Name : laravel-session
[Eksperimen 8] Session HttpOnly    : true
[Eksperimen 8] Session Secure      : false (standar pada env lokal HTTP; true pada env production HTTPS)
[Eksperimen 8] Session SameSite    : lax
```
Ketika cookie yang valid dikirimkan dari peramban lain, server Laravel mengenali token sesi tersebut dan merespons dengan halaman Dashboard (`200 OK`) lengkap dengan identitas pengguna pemilik sesi. Sesi berhasil dibajak (*Session Hijacking*).

#### Kesimpulan
Karena server sepenuhnya mempercayai cookie sesi sebagai tanda pengenal pengguna, cookie sesi setara dengan kunci rumah digital. Oleh sebab itu, cookie sesi wajib dilindungi dengan:
- **`HttpOnly = true`**: Mencegah script berbahaya (XSS) di peramban mengakses nilai cookie melalui `document.cookie`.
- **`Secure = true`**: Memastikan cookie hanya dapat dikirimkan melalui jalur terenkripsi HTTPS, mencegah penyadapan data oleh penyerang di jaringan publik/Wi-Fi (*Man-in-the-Middle attack*).
- **`SameSite = lax / strict`**: Memitigasi serangan Cross-Site Request Forgery (CSRF).

---

## Ringkasan

Berdasarkan seluruh hasil analisis dan pengujian praktis pada materi Minggu 7, poin-poin pembelajaran utama yang saya peroleh meliputi:

1. **Autentikasi vs Otorisasi**:
   - Autentikasi (`Auth::attempt()`) bertugas membuktikan **siapa** pengguna yang sedang mengakses sistem.
   - Otorisasi (`Gate::authorize()`, `Policy`) bertugas menentukan **apa saja** tindakan dan data yang boleh diakses atau dimodifikasi oleh pengguna tersebut.

2. **Perbedaan Krusial `@can` Blade vs `Gate::authorize()` Controller**:
   - Direktif `@can` di template Blade **hanya mengatur antarmuka visual** di sisi klien agar tombol tidak terlihat.
   - `@can` **bukan mekanisme keamanan backend**. Tanpa pengecekan `Gate::authorize()` di controller, penyerang dapat mengeksekusi aksi terlarang secara bebas melalui HTTP request langsung (curl/Postman).

3. **Keamanan Sesi & Penangkalan Fiksasi**:
   - Pemanggilan `$request->session()->regenerate()` mutlak diperlukan saat proses login berhasil untuk mencegah serangan pembajakan sesi pra-otentikasi (*Session Fixation*).
   - Penggunaan flag cookie `HttpOnly`, `Secure`, dan `SameSite` melindungi token sesi dari bahaya pencurian lewat serangan XSS dan sniffing jaringan.

4. **Pencegahan Celah Tingkat Objek (IDOR & Mass Assignment)**:
   - Kebocoran data antar-pengguna (IDOR) dituntaskan dengan memvalidasi kepemilikan objek pada Policy (seperti `SubmissionPolicy` dan `AssignmentPolicy`).
   - Penolakan parameter tak diundang (seperti `role=admin`) wajib dijaga melalui properti `$fillable` pada model dan validasi FormRequest yang ketat.
   - Atribut sensitif seperti kata sandi harus selalu memanfaatkan cast `hashed` agar tidak pernah tersimpan dalam bentuk teks terbuka di basis data.
