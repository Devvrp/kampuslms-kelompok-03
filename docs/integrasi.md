# Integrasi KampusLMS

Pengujian integrasi dilakukan pada alur Admin, Dosen, dan Mahasiswa menggunakan mata kuliah percobaan TEST2026.

## Ringkasan Alur Integrasi

| Proses | Pelaksanaan dan Hasil |
|---|---|
| Pengelolaan mata kuliah | Admin membuat mata kuliah TEST2026, menetapkan Dosen Demo 3, dan mendaftarkan 20 mahasiswa. |
| Pengelolaan materi dan tugas | Dosen berhasil mengunggah 1 materi dan membuat serta memublikasikan 1 tugas. |
| Notifikasi tugas | 20 mahasiswa menerima notifikasi setelah queue worker memproses pekerjaan. |
| Pengumpulan tugas | Tercatat 15 submission tepat waktu, 3 terlambat, dan 2 belum mengumpulkan. |
| Penilaian | Sebanyak 18 submission berhasil dinilai, sedangkan 2 mahasiswa tidak mengumpulkan tugas. |
| Notifikasi nilai | 18 notifikasi nilai berhasil diproses. Pending jobs dan failed jobs tercatat 0 setelah pemrosesan. |
| Pemeriksaan mahasiswa | Mahasiswa berhasil melihat notifikasi, nilai, dan Feedback. Pengujian akun mahasiswa menunjukkan nilai 90 beserta Feedback. |
| Statistik Admin | Admin dapat melihat ringkasan statistik pengguna dan mata kuliah, termasuk jumlah mahasiswa, materi, dan tugas pada setiap mata kuliah. |

## Ringkasan Temuan dan Perbaikan Week 15

## Ringkasan Temuan dan Perbaikan Week 15

| No. | Temuan | Perbaikan yang Dilakukan | Hasil |
|---|---|---|---|
| 1 | Halaman error 403 dan 404 sudah tersedia, tetapi tampilannya belum seragam. Sementara itu, halaman error 419 dan 500 belum tersedia. | Menyeragamkan tampilan halaman error 403 dan 404 serta membuat halaman error baru untuk 419 dan 500. | Halaman 403, 404, dan 419 berhasil diuji. Halaman 500 telah dibuat dan disediakan dalam aplikasi. |
| 2 | Format tanggal pada beberapa tampilan belum konsisten. Sebagian masih menggunakan format `d-m-Y`, sedangkan tampilan lainnya menggunakan `d/m/Y`. | Menyeragamkan format tanggal menjadi `d/m/Y` dan format tanggal beserta waktu menjadi `d/m/Y H:i`. | Format tanggal pada tampilan yang diperbaiki menjadi konsisten. |
| 3 | Penggunaan istilah pada antarmuka belum konsisten, khususnya antara `Umpan Balik` dan `Feedback`, serta `Batas Pengumpulan` dan `Deadline`. | Menyeragamkan istilah menjadi `Feedback` dan `Deadline` pada antarmuka serta pesan terkait. Istilah `Submission` tetap dipertahankan. | Penggunaan istilah pada bagian yang diperbaiki menjadi lebih konsisten. |

**Catatan:** Sebagian data pengumpulan dan penilaian dibuat melalui script pengujian menggunakan service dan mekanisme otorisasi aplikasi. Pengujian interaksi antarmuka juga dilakukan secara langsung pada akun Admin, Dosen, dan Mahasiswa.