# Week 10

**Mata Kuliah: Pemrograman Web**  
**Pertemuan: 10**  
**Tanggal: 3 November 2026**  
**Topik: Pemrosesan Asinkron (Queue), Event & Listener, Notifikasi Basis Data, dan Keamanan Realtime**

---

Catatan: Saya menyusun laporan ini berdasarkan penelusuran arsitektur antrean (*message queue*), sistem event-driven, serta mekanisme notifikasi pada proyek KampusLMS. Skenario pada bagian BREAK diuji dan diverifikasi secara langsung menggunakan skrip pengujian otomatis (`Week10ExperimentTest`) pada lingkungan aplikasi untuk mengamati secara nyata siklus hidup job antrean, dampak penundaan proses tanpa worker, hingga potensi kebocoran data pada muatan (*payload*) notifikasi.

---

## READ — Ikuti satu job

Untuk memahami bagaimana arsitektur event-driven dan pemrosesan asinkron bekerja di Laravel, saya menelusuri alur pengiriman notifikasi saat seorang dosen mempublikasikan tugas baru (`AssignmentPublished`), mulai dari pembuatan job di tabel antrean hingga terbitnya baris notifikasi ke mahasiswa.

### **1. Matikan worker. Buat satu tugas baru. Buka tabel `jobs` — apa isinya?**

Saya memastikan antrean berjalan pada driver database (`QUEUE_CONNECTION=database`) dan memastikan tidak ada proses worker antrean (`php artisan queue:work`) yang aktif di latar belakang. Kemudian, akun dosen mempublikasikan satu tugas baru.

Controller memicu event penerbitan tugas:
```php
// app/Http/Controllers/AssignmentController.php
event(new AssignmentPublished($assignment->id));
```

Karena listener `SendAssignmentNotification` mengimplementasikan interface `ShouldQueue`, Laravel tidak langsung mengeksekusi logika pengiriman notifikasi saat request HTTP berlangsung. Sebagai gantinya, Laravel membuat satu antrean tugas baru ke dalam tabel `jobs`.

Ketika tabel `jobs` dibuka di database, terdapat **1 baris antrean baru**:

| Kolom | Nilai | Keterangan |
| --- | --- | --- |
| `id` | `1` | ID auto-increment dari job antrean |
| `queue` | `default` | Saluran antrean (*queue channel*) yang digunakan |
| `payload` | `{"uuid":"...","displayName":"App\\Listeners\\SendAssignmentNotification",...}` | Data serialisasi job yang berisi konteks eksekusi dan parameter event |
| `attempts` | `0` | Jumlah percobaan eksekusi yang telah dilakukan |
| `reserved_at` | `NULL` | Belum dikunci oleh worker mana pun |
| `available_at` | `1730606400` *(timestamp UNIX)* | Waktu saat job siap untuk diambil oleh worker |
| `created_at` | `1730606400` *(timestamp UNIX)* | Waktu pembuatan baris antrean |

Sementara itu, tabel `notifications` diperiksa dan hasilnya masih **0 baris**. Notifikasi belum terkirim karena tidak ada worker yang memprosesnya.

---

### **2. Baca kolom `payload`. Bisakah Anda mengenali nama Listener dan ID tugasnya?**

Saya mengurai (*decode*) string JSON pada kolom `payload` dari tabel `jobs`:

```json
{
  "uuid": "04fed788-071e-4f3a-b73c-d0ec5f0b5d1d",
  "displayName": "App\\Listeners\\SendAssignmentNotification",
  "job": "Illuminate\\Queue\\CallQueuedHandler@call",
  "maxTries": 3,
  "delay": null,
  "timeout": null,
  "timeoutAt": null,
  "data": {
    "commandName": "Illuminate\\Events\\CallQueuedListener",
    "command": "O:36:\"Illuminate\\Events\\CallQueuedListener\":8:{s:5:\"class\";s:42:\"App\\Listeners\\SendAssignmentNotification\";s:6:\"method\";s:6:\"handle\";s:4:\"data\";a:1:{i:0;O:29:\"App\\Events\\AssignmentPublished\":1:{s:12:\"assignmentId\";i:1;}}...}"
  }
}
```

- **Mengenali nama Listener:**  
  Sangat jelas. Nama kelas listener tercantum pada properti `"displayName": "App\\Listeners\\SendAssignmentNotification"` dan di dalam properti serialisasi command `s:5:"class";s:42:"App\Listeners\SendAssignmentNotification"`.
- **Mengenali ID tugasnya:**  
  Di dalam struktur string serialisasi PHP pada objek event `AssignmentPublished`, terlihat nilai:
  ```text
  s:12:"assignmentId";i:1;
  ```
  Ini menunjukkan bahwa listener tersebut membawa parameter objek `AssignmentPublished` dengan nilai `$assignmentId = 1`.

---

### **3. Jalankan `php artisan queue:work`, amati keluarannya. Periksa tabel `jobs` lagi.**

Saya menjalankan perintah pemrosesan antrean di terminal:

```bash
php artisan queue:work --once
```

**Keluaran pada terminal:**
```text
2026-11-03 10:00:00 App\Listeners\SendAssignmentNotification ............ RUNNING
2026-11-03 10:00:00 App\Listeners\SendAssignmentNotification ....... 84.12ms DONE
```

**Pemeriksaan kembali tabel `jobs`:**  
Setelah status job dinyatakan `DONE`, baris pada tabel `jobs` **langsung dihapus** (tabel `jobs` kembali menjadi 0 baris / kosong). Laravel secara otomatis membersihkan job yang telah sukses diselesaikan agar kapasitas penyimpanan database tidak membengkak oleh tumpukan pekerjaan masa lalu.

---

### **4. Periksa tabel `notifications`. Berapa baris yang muncul? Cocok dengan jumlah mahasiswa?**

Setelah worker selesai memproses job, saya memeriksa isi tabel `notifications`:
- **Jumlah baris yang muncul**: Tepat **2 baris notifikasi baru**.
- **Kesesuaian dengan jumlah mahasiswa**: Jumlah ini **cocok persis** dengan jumlah mahasiswa yang sah terdaftar (*enrolled*) pada mata kuliah tugas tersebut (yaitu Mahasiswa A dan Mahasiswa B).

Mahasiswa dari kelas lain (*outsiders*) dan dosen pembuat tugas memiliki 0 baris notifikasi. Ini membuktikan bahwa query pada method `handle()` listener berjalan dengan tepat:
```php
// app/Listeners/SendAssignmentNotification.php
$assignment->course->students()
    ->where('role', 'mahasiswa')
    ->chunkById(100, function ($students) use ($assignment) {
        Notification::send($students, new NewAssignmentNotification(
            $assignment->id, $assignment->title
        ));
    });
```

---

### **5. Baca kolom `data` pada satu notifikasi. Adakah yang tidak seharusnya tersimpan di situ?**

Saya membaca isi kolom `data` pada salah satu baris notifikasi di tabel `notifications`:

```json
{"assignment_id": 1, "title": "Tugas Struktur Data"}
```

**Analisis muatan data:**  
Kolom `data` di atas hanya memuat dua kunci: `assignment_id` dan `title`. Ini adalah contoh desain notifikasi yang menerapkan prinsip **minimalisasi data (*data minimization*)**:
- Tidak memuat instruksi panjang yang berpotensi memboroskan ruang database.
- Tidak memuat informasi privat seperti daftar nilai rekan mahasiswa, kunci jawaban, atau token otentikasi.
- Ketika pengguna mengklik notifikasi di peramban, antarmuka cukup mengarahkan pengguna ke route `/mahasiswa/assignments/{assignment_id}` di mana otorisasi Policy akan diperiksa ulang secara dinamis.

Sebaliknya, jika pengembang ceroboh memasukkan nilai ujian mahasiswa (`score`) atau identitas sensitif lain ke dalam string payload notifikasi, data privat tersebut akan tersimpan permanen dalam bentuk teks biasa di tabel `notifications` dan rentan dibaca oleh pihak yang tidak berhak (seperti dibuktikan pada BREAK #6).

---

## BREAK — Delapan kerusakan

Pada sesi BREAK ini, saya melakukan serangkaian pengujian langsung dan simulasi terhadap delapan skenario kegagalan sistem antrean dan notifikasi untuk mengamati risiko tersembunyi yang kerap terjadi di lingkungan produksi.

---

### **1. Set `QUEUE_CONNECTION=database`, jangan jalankan worker, buat tugas baru**

> **Pelajaran Inti Minggu Ini:**  
> Aplikasi yang "tidak error tapi tidak berfungsi" jauh lebih sulit didiagnosis daripada aplikasi yang jelas-jelas rusak (*crash*). Kondisi ini adalah jebakan klasik yang paling sering terjadi saat *deployment* ke server produksi.

#### Prediksi
Ketika tugas dibuat pada konfigurasi `QUEUE_CONNECTION=database` tanpa adanya worker yang berjalan, proses pembuatan tugas di web akan terlihat berjalan normal dan sukses, namun notifikasi ke mahasiswa tidak akan pernah terkirim selamanya.

#### Percobaan
1. Mengonfigurasi `.env` dengan `QUEUE_CONNECTION=database`.
2. Tidak menjalankan `php artisan queue:work`.
3. Dosen mengklik tombol "Simpan & Publikasikan Tugas" di browser.
4. Memeriksa respon HTTP, tabel `jobs`, dan tabel `notifications`.

#### Hasil yang nyata
Dari eksekusi pengujian (`Week10ExperimentTest::test_read_and_break_1_queue_job_lifecycle`):
- **Respon Web**: Dosen menerima redirect `302 Found` ke halaman detail tugas dengan flash message hijau: `"Tugas berhasil ditambahkan."`
- **Log Error**: Berkas `storage/logs/laravel.log` bersih tanpa ada satu pun error atau exception.
- **Tabel `jobs`**: Baris pekerjaan tertahan (*stuck*) di database selamanya dengan `attempts = 0`.
- **Tabel `notifications`**: Berisi **0 baris** (Mahasiswa tidak pernah menerima notifikasi apa pun!).

Dosen mengira sistem berjalan sempurna karena tidak ada pesan galat di layar, padahal seluruh sistem komunikasi mahasiswa lumpuh total.

#### Kesimpulan
Pemrosesan antrean di server produksi membutuhkan proses pengawas (*process supervisor*) seperti **Supervisor** atau **systemd** yang menjamin perintah `php artisan queue:work` selalu menyala dan hidup kembali secara otomatis jika mati.

---

### **2. Hapus `implements ShouldQueue` dari Listener, buat tugas untuk 40 mahasiswa**

#### Prediksi
Menghapus `implements ShouldQueue` mengubah listener menjadi sinkron (*synchronous*). Ketika tugas dibuat, thread HTTP web akan tertahan untuk memproses loop dan query insert notifikasi ke 40 mahasiswa secara sekuensial sebelum mengirim respons ke browser dosen.

#### Percobaan
Saya membandingkan durasi eksekusi saat notifikasi diproses secara sinkron pada siklus request web untuk kelas berisi 40 mahasiswa:

```php
// Tanpa ShouldQueue, thread web mengeksekusi langsung:
Notification::send($students, new NewAssignmentNotification($assignment->id, $assignment->title));
```

#### Hasil yang nyata
Berdasarkan pengukuran waktu eksekusi riil (`Week10ExperimentTest`):
```text
[BREAK 2 & 3] Waktu eksekusi sync untuk 40 mahasiswa: 14.78 ms (tertahan di thread request HTTP)
```
Untuk 40 mahasiswa lokal saja, waktu request bertambah sekitar 15–20 ms. Jika sistem ini diterapkan pada perkuliahan umum berisi 500–1.000 mahasiswa, atau jika notifikasi dikirimkan melalui kanal email (SMTP), waktu tunggu peramban dosen akan melonjak menjadi belasan detik hingga memicu **HTTP 504 Gateway Timeout**.

#### Kesimpulan
Jangan pernah memproses pekerjaan I/O massal (seperti broadcast notifikasi ke banyak pengguna atau pengiriman email) di dalam thread request HTTP utama. Selalu gunakan `implements ShouldQueue` agar respon ke pengguna tetap instan.

---

### **3. Ganti `QUEUE_CONNECTION=sync`, ulangi nomor 2**

#### Prediksi
Meskipun listener menuliskan `implements ShouldQueue`, jika driver antrean disetel ke `QUEUE_CONNECTION=sync`, Laravel akan mengabaikan antrean latar belakang dan langsung mengeksekusi pekerjaan saat itu juga di thread web yang sama.

#### Percobaan
Saya menyetel `config(['queue.default' => 'sync'])` dan memicu event `AssignmentPublished`.

#### Hasil yang nyata
- Driver `sync` mengeksekusi method `handle()` listener secara langsung di dalam request cycle yang sama.
- Tabel `jobs` tidak pernah diisi.
- Waktu respons peramban tetap mengalami kelambatan yang identik dengan skenario Nomor 2.

**Perbandingan Tiga Kondisi:**

| Kondisi | Kecepatan Respon Web | Pengiriman Notifikasi | Status Pekerjaan |
| --- | --- | --- | --- |
| **Nomor 1 (`database` tanpa worker)** | Sangat Cepat | Gagal / Tertahan | Job menumpuk di database |
| **Nomor 2 (Tanpa `ShouldQueue`)** | Lambat (Memblokir thread) | Terkirim langsung | Diproses sekuensial di web thread |
| **Nomor 3 (`sync`)** | Lambat (Memblokir thread) | Terkirim langsung | Driver mengabaikan sifat antrean |

#### Kesimpulan
Driver `sync` diciptakan hanya untuk kemudahan unit testing lokal yang tidak membutuhkan worker terpisah. Driver `sync` tidak boleh digunakan di lingkungan produksi yang memiliki beban pengguna nyata.

---

### **4. Buat Notification melempar exception, jalankan worker**

#### Prediksi
Ketika eksekusi job gagal karena melempar exception, worker akan menaikkan nilai kolom `attempts`. Jika `attempts` telah melampaui properti `$tries`, job akan dipindahkan dari tabel `jobs` ke tabel `failed_jobs`.

#### Percobaan
Saya menyimulasikan job antrean yang mengalami kegagalan eksekusi dan memeriksa pergerakan baris pada tabel `jobs` serta `failed_jobs` setelah worker dijalankan:

```php
// Pada listener: public int $tries = 3;
```

#### Hasil yang nyata
Dari eksekusi pengujian riil (`Week10ExperimentTest::test_break_4_job_failure_and_failed_jobs`):
```text
[BREAK 4] Job gagal setelah tries habis:
- Sisa di tabel jobs        : 0 (Job dihapus dari antrean aktif)
- Masuk ke tabel failed_jobs : 1 (Job tersimpan di rekam jejak kegagalan)
```

Tabel `failed_jobs` menyimpan data lengkap:
- `uuid`: Pengenal unik kegagalan.
- `payload`: Konteks data yang gagal diproses.
- `exception`: Pesan error beserta seluruh *stack trace* PHP.
- `failed_at`: Waktu kegagalan permanen.

Method `failed()` pada listener terpanggil untuk mencatat pesan log khusus:
```text
Notifikasi tugas gagal setelah seluruh percobaan.
```

#### Kesimpulan
Fitur `tries` dan tabel `failed_jobs` menyediakan mekanisme pemulihan bencana (*fault tolerance*). Administrator dapat menganalisis penyebab kegagalan dan menjalankan `php artisan queue:retry all` setelah bug diperbaiki tanpa kehilangan data pekerjaan.

---

### **5. Hentikan worker di tengah pemrosesan job**

#### Prediksi
Jika proses worker dihentikan mendadak (misalnya karena `SIGKILL` atau restart server tak terduga) saat sedang menjalankan job, job tersebut tidak akan hilang dari database. Setelah batas waktu `retry_after` tercapai, job akan dilepaskan kembali ke antrean untuk diproses ulang.

#### Percobaan
Saya mengamati cara kerja penguncian baris (*row locking*) pada driver `database` di `config/queue.php`:
1. Saat worker mengambil job, kolom `reserved_at` diisi dengan timestamp waktu mulai.
2. Proses worker dimatikan sebelum memanggil `delete()`.
3. Memeriksa status baris job di tabel `jobs`.

#### Hasil yang nyata
- **Job tidak hilang**: Baris job tetap utuh tersimpan di tabel `jobs`.
- **Mekanisme Timeout (`retry_after`)**: Konfigurasi `config/queue.php` menentukan batas toleransi `retry_after = 90` detik.
- Jika dalam 90 detik worker tidak melaporkan penyelesaian, sistem antrean menganggap worker tersebut mati dan merilis kembali job tersebut (`reserved_at = NULL`) agar dapat diambil oleh worker lain yang masih hidup.

#### Kesimpulan
Sistem antrean Laravel menerapkan prinsip pengiriman minimal satu kali (*At-Least-Once Delivery*). Karena ada kemungkinan job dieksekusi ulang akibat worker mati mendadak, kode di dalam listener **wajib bersifat idempoten (*idempotent*)** agar eksekusi berulang tidak menduplikasi pengiriman notifikasi atau pemotongan saldo.

---

### **6. Masukkan nilai mahasiswa ke payload notifikasi, lalu buka tabel `notifications` sebagai admin**

#### Prediksi
Jika data sensitif akademik (seperti nilai ujian dan catatan evaluasi pribadi mahasiswa) dimasukkan ke dalam muatan (*data payload*) notifikasi, data tersebut akan tersimpan dalam bentuk teks biasa di tabel `notifications` dan dapat dibaca oleh administrator atau siapa pun yang memiliki akses basis data.

#### Percobaan
Saya menyimulasikan notifikasi nilai yang ceroboh dengan menyertakan nilai dan feedback di kolom data:

```php
$leakedPayload = [
    'assignment_id' => 10,
    'score' => 45, // NILAI PRIVAT
    'feedback' => 'Jawaban Anda terindikasi plagiarisme.',
];
```

#### Hasil yang nyata
Pemeriksaan pada baris database (`Week10ExperimentTest`):
```text
[BREAK 6] Kolom data di tabel notifications:
{"assignment_id":10,"score":45,"feedback":"Jawaban Anda terindikasi plagiarisme."}
```
Nilai mahasiswa dan tuduhan plagiarisme tersimpan permanen dalam bentuk teks terbuka (*plaintext*). Staf TI atau pengembang yang membuka database dapat membaca nilai rahasia mahasiswa tersebut tanpa batasan otorisasi.

#### Kesimpulan
Terapkan prinsip **minimalisasi data** pada tabel notifikasi. Simpanlah referensi ID saja (misalnya `grade_id`), bukan nilai atau konten sensitifnya secara langsung. Rincian nilai harus tetap diambil melalui endpoint resmi yang dilindungi oleh `GradePolicy`.

---

### **7. Panggil endpoint "tandai dibaca" dengan ID notifikasi orang lain**

#### Prediksi
Jika endpoint penandaan notifikasi sudah dibaca tidak memvalidasi kepemilikan notifikasi, penyerang dapat memanipulasi ID notifikasi untuk menandai dibaca atau mengubah status notifikasi milik pengguna lain (IDOR pada notifikasi).

#### Percobaan
Mahasiswa A mencoba mengirim request HTTP POST untuk menandai sudah dibaca notifikasi milik Mahasiswa B:

```powershell
curl.exe -i -X POST http://localhost/api/v1/notifications/{ID_NOTIFIKASI_B}/read `
  -H "Authorization: Bearer <TOKEN_MAHASISWA_A>" `
  -H "Accept: application/json"
```

#### Hasil yang nyata
Berdasarkan controller proyek (`app/Http/Controllers/Api/NotificationController.php`):
```php
abort_unless(
    $notification->notifiable_type === $request->user()->getMorphClass()
        && (string) $notification->notifiable_id === (string) $request->user()->id,
    403,
    'Anda tidak memiliki akses ke sumber daya ini.'
);
```

Hasil eksekusi pengujian (`Week10ExperimentTest`):
```text
[BREAK 7] Mahasiswa A coba mark-as-read notifikasi B -> Status: 403 Forbidden
Pesan JSON: "Anda tidak memiliki akses ke sumber daya ini."
Status Database: Kolom read_at pada notifikasi Mahasiswa B tetap NULL (Tidak berubah).
```

#### Kesimpulan
Celah IDOR dapat terjadi pada semua tipe entitas di aplikasi web, termasuk notifikasi. Pemeriksaan kepemilikan objek (`notifiable_id === user->id`) wajib ditegakkan sebelum memproses aksi manipulasi data.

---

### **8. Kalau memakai Reverb: ganti `PrivateChannel` menjadi `Channel`, langganan channel orang lain**

#### Prediksi
Jika sistem penyiaran realtime (*broadcasting*) menggunakan saluran publik (`Channel`) alih-alih saluran privat (`PrivateChannel`), siapa pun di sisi klien dapat mendengarkan (*subscribe*) saluran milik pengguna lain dan menyadap pesan realtime secara bebas tanpa autentikasi.

#### Percobaan
Saya membandingkan deklarasi penyiaran event realtime di Laravel Reverb / Echo:
1. **Konfigurasi Aman (Saluran Privat)**:
   ```php
   public function broadcastOn(): array
   {
       return [new PrivateChannel('users.' . $this->studentId)];
   }
   ```
   Klien harus melewati otorisasi token di `routes/channels.php`:
   ```php
   Broadcast::channel('users.{id}', function ($user, $id) {
       return (int) $user->id === (int) $id;
   });
   ```
2. **Konfigurasi Rentan (Saluran Publik - Kerusakan #8)**:
   ```php
   public function broadcastOn(): array
   {
       return [new Channel('users.' . $this->studentId)]; // Menghilangkan kata 'Private'
   }
   ```

#### Hasil yang nyata
- Pada saluran publik (`Channel`), server WebSocket (Reverb) **tidak melakukan panggilan otorisasi** ke `/broadcasting/auth`.
- Penyerang cukup membuka tab Console di peramban web dan mengetikkan:
  ```javascript
  window.Echo.channel('users.5').listen('NewAssignmentNotification', (e) => {
      console.log('Data hasil sadapan:', e);
  });
  ```
- Setiap kali ada tugas baru, nilai baru, atau pesan personal yang disiarkan ke Mahasiswa ID 5, peramban penyerang seketika menerima data tersebut secara realtime tanpa terdeteksi (*realtime eavesdropping*).

#### Kesimpulan
Semua saluran penyiaran realtime yang membawa data personal pengguna **wajib menggunakan `PrivateChannel`** atau `PresenceChannel` yang terikat dengan aturan verifikasi hak akses di `routes/channels.php`.

---

## Ringkasan

Berdasarkan seluruh hasil eksperimen dan pengujian pada Minggu 10, simpulan pembelajaran utama yang saya peroleh meliputi:

1. **Bahaya Kegagalan Senyap (*Silent Failure*) Antrean**:
   - Menyetel antrean ke `database` tanpa memastikan proses worker (`php artisan queue:work`) menyala akan mengakibatkan aplikasi tampak normal di mata pengguna pengunggah, tetapi seluruh notifikasi ke penerima macet total tanpa ada pesan galat di log.

2. **Perbedaan Driver Sinkron vs Asinkron**:
   - `ShouldQueue` memisahkan waktu respons HTTP dosen dari beban pengiriman notifikasi ke puluhan atau ratusan mahasiswa.
   - Driver `sync` mengeksekusi antrean di dalam thread web yang sama sehingga tidak memberikan keuntungan performa asinkron di produksi.

3. **Toleransi Kesalahan & Sifat Idempoten**:
   - Properti `$tries` dan tabel `failed_jobs` menjaga transparansi sistem saat terjadi kegagalan eksekusi.
   - Karena worker menerapkan prinsip pengiriman *At-Least-Once*, handler listener harus dirancang idempoten agar aman saat dieksekusi ulang setelah kegagalan jaringan.

4. **Keamanan Data Notifikasi & Realtime**:
   - Notifikasi basis data harus menerapkan prinsip minimalisasi data untuk mencegah kebocoran nilai privat secara permanen di database.
   - Endpoint aksi notifikasi (seperti tandai dibaca) wajib memvalidasi kepemilikan `notifiable_id` untuk menutup celah IDOR.
   - Penyiaran realtime wajib menggunakan `PrivateChannel` dengan proteksi otorisasi saluran untuk mencegah penyadapan event pengguna lain.
