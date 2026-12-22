# AMS — Dokumen Hari Ini, Pemeriksaan, kode enam angka dan direct print

## Deploy
1. Tunggu pemeriksaan GitHub Actions pada PR. Backup database dan file (terutama config dan storage).
2. Jalankan migrations/007_medical_workflow_print.sql setelah 005 dan 006, atau gunakan tools/migrate_medical_documents.php dengan AMS_DB_BACKUP_DIR privat. Verifikasi marker 007_medical_workflow_print. Migrasi menambah tiga tabel tanpa mengubah data/QR/dokumen lama. Tidak menimpa app/config.php.
3. Deploy semua file dari commit yang sama. Pastikan public_origin HTTPS dan base_path benar.
4. Unduh artefak AMS-Windows-Print-Agent terbaru dari Actions, jalankan sekali dan daftarkan alamat HTTPS AMS; lihat print-agent/README.md. Chrome dapat meminta izin membuka aplikasi eksternal. Tidak perlu XAMPP, unduh .amsprint, atau print dialog browser.

## Perubahan
- Dashboard menampilkan hanya dokumen terbit dalam rentang hari WIB (00.00 sampai sebelum besok). Timestamp dibaca sesuai timezone PHP yang digunakan now_dt() untuk menulis issued_at. Cetak ulang tidak mengubah tanggal terbit. Riwayat lama tetap tersedia.
- Pemeriksaan yang disimpan memiliki tombol Simpan & Buat Dokumen, dan rekap/edit memiliki Buat / Kelola Dokumen. Pembuatan memakai visit_id yang sama, termasuk surat sehat, sakit, buta warna tersendiri, resep, rujukan, consent, pengantar dan hasil pemeriksaan. Finalisasi tetap memerlukan dokter/admin yang berwenang.
- Dokumen baru menghasilkan kode softcopy acak enam digit (nol awal dipertahankan), reservasi unik dalam transaksi. Kode lama 16 karakter tetap dapat digunakan via opsi kode lama. QR lama dan snapshot tidak diubah. QR tetap menjadi penunjuk dokumen; pasien hanya memasukkan kode pada dokumen. Batas kegagalan 5 per klien dan 30 total per dokumen per jam.
- Tombol Cetak internal maupun dari QR meminta tiket acak 256-bit sekali pakai, 3 menit, kemudian membuka aplikasi lokal melalui protokol AMS Print Agent. Aplikasi menarik PDF final dari endpoint HTTPS terpercaya tanpa menyimpan file unduhan. Resep A5, hasil kunjungan A4, surat lain A4. Dokumen dicabut/kedaluwarsa tidak dapat ditebus.
- Tidak ada perubahan database produksi atau printer saat membuat PR. Uji fisik tetap wajib dengan dokumen dummy.

## Uji setelah deploy
- Buat surat sehat/buta warna dari kunjungan, finalisasi, periksa PDF satu halaman serta kode enam angka dan scan QR.
- Pastikan dashboard pada hari berikutnya tidak memasukkan dokumen hari sebelumnya, riwayat tetap ada.
- Buka softcopy dengan kode benar/salah dan QR lama.
- Uji cetak dari internal dan dari QR di Chrome Windows; tidak ada .amsprint di Downloads; printer A4/A5 sesuai, QR terbaca. Uji tiket kedaluwarsa dan cetak ulang.
