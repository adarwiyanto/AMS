# AMS — PDF Engine V2 & Windows Print Agent

## Deploy setelah PR lulus pemeriksaan
1. Backup database dan file website (terutama app/config.php dan storage/). Jangan menimpa konfigurasi cPanel dengan config.sample.php.
2. Database adey8293_ams: impor **migrations/006_medical_pdf_v2.sql** dari phpMyAdmin setelah 005. Migrasi hanya menambah dua tabel dan marker; tidak mengubah/menghapus isi tabel lama. Pastikan 005 sudah tercatat. Periksa:
   SELECT version,applied_at FROM ams_schema_migrations WHERE version IN ('005_medical_documents','006_medical_pdf_v2');
   Alternatif CLI dengan backup privat: AMS_DB_BACKUP_DIR=/path/privat php tools/migrate_medical_documents.php
3. Deploy seluruh file dari commit yang sama, termasuk public/assets/vendor/pdfjs/ dan file .htaccess di dalamnya. Pastikan .mjs dilayani dengan Content-Type application/javascript. Tidak perlu npm/CDN/Composer untuk server.
4. Buka preview surat sehat, resep, rujukan, pemeriksaan/USG dan QR dengan data dummy. Jalankan cetak A4/A5 pada printer yang dipakai.

## Perubahan
- Template terpisah berdasarkan jenis dokumen; surat sehat dan sakit satu A4 dengan pemeriksaan overflow, resep A5, rujukan/consent/pengantar A4; hasil pemeriksaan mempunyai PDF kontinu dan A4 untuk cetak. Foto serta ekspertise USG tidak dihapus.
- TB/BB, BMI dihitung di server, tekanan darah, nadi, respirasi, suhu, visus, buta warna. Data kosong berarti tidak diperiksa. Kesimpulan tidak ditentukan sistem. Surat lama dapat diperbarui melalui Ubah data pemeriksaan lalu finalisasi revisi; QR/PDF lama tetap menyimpan snapshot aslinya.
- PDF.js lokal menggantikan iframe PDF native; kode akses masih diperlukan di halaman QR. Tombol cetak mengambil varian A4/A5 snapshot dan mengunduh .amsprint. Pengguna Windows memasang/membuka AMS Print Agent dari artefak build GitHub Actions. Agent tidak bergantung pada browser untuk rendering dan spool, tetapi driver printer dan konfirmasi lokal tetap diperlukan.
- QR membuktikan status penerbitan di sistem, bukan tanda tangan digital tersertifikasi. Dokumen yang sudah diunduh tidak dapat ditarik kembali. Selalu verifikasi status sebelum cetak ulang.
- V2 masih memakai font PDF standar WinAnsi (Bahasa Indonesia, angka, karakter Latin umum); Unicode di luar WinAnsi ditransliterasi seperti sebelumnya. Tidak menjanjikan hasil identik piksel-per-piksel dengan mockup atau printer fisik.
- Jika isi surat sehat/sakit terlalu panjang, finalisasi dibatalkan agar tidak memotong data. Ringkas atau pilih jenis dokumen pemeriksaan multi-halaman; jangan hapus informasi wajib.
- Tidak ada deploy produksi, data pasien, kredensial, atau dump database dalam patch.
