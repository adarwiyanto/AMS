# AMS — UI dan verifikasi dokumen medis

Patch berbasis `main` commit `aee5c91cdc526a023f559bf92838f87c80b697ce`.
Tidak ada data pasien atau konfigurasi produksi dalam patch.

## Ringkasan

- Tema biru global, menu Pemeriksaan Pasien, Dokumen Medis, Riwayat Dokumen, navigasi aktif, dashboard dokumen terbaru.
- Pemeriksaan mempertahankan field anamnesa, pemeriksaan fisik, diagnosis/ICD, terapi, **ekspertise USG** dan upload JPG/PNG (multiple, caption, preview, gambar tersimpan). Tidak mengubah tabel maupun handler file USG.
- Resep mempertahankan input teks bebas; pilihan tambah baris obat menghasilkan teks yang tetap bisa diedit. PDF resep A5 148×210 mm, tidak mengubah data resep lama.
- Surat sehat, surat pengantar lab/radiologi dan surat lainnya dibuat dari kunjungan terdokumentasi; kesimpulan surat sehat adalah input dokter, tidak otomatis dihitung.
- Registry untuk resep, rujukan, surat sakit, surat sehat, hasil pemeriksaan, persetujuan tindakan dan surat tambahan.
- Finalisasi eksplisit oleh pengguna dokter (atau admin dokter dengan SIP pada profil). Draft bukan dokumen valid. Dokumen lama tidak diterbitkan massal otomatis.
- QR berisi URL HTTPS/token acak, dibuat lokal tanpa layanan QR pihak ketiga. Dokumen final berupa PDF yang disimpan di database beserta SHA-256. Hasil pemeriksaan juga memiliki varian A4 untuk cetak; PDF kontinu dipertahankan.
- Halaman verifikasi publik menampilkan metadata minimal dan status; PDF asli hanya setelah memasukkan kode akses acak 16 karakter yang dicetak di dokumen (atau melalui menu internal). QR saja tidak mengungkap isi resep atau diagnosis.
- Cetak PDF menggunakan viewer browser. Tidak ada klaim TTE tersertifikasi; tanda tangan dokter lama tidak digunakan pada PDF final baru. Tanda tangan pasien/keluarga pada informed consent tetap dipertahankan sebagai persetujuan mereka.
- Pencabutan dan revisi mencatat audit trail. QR dokumen lama tetap dapat diperiksa statusnya; PDF yang tidak aktif tidak disajikan ke publik.

## Deployment otomatis

Tidak ada pipeline hosting/deploy produksi yang tersedia pada repository saat patch dibuat.
Pasang langkah migrasi **sekali** pada deployment runner hosting/staging, sesudah source baru tersedia tetapi sebelum route baru diekspos. Jangan menjalankan DDL pada setiap halaman.

Persyaratan: PHP 8+, PDO MySQL, iconv, GD untuk PNG/hasil USG/persetujuan, MySQL/MariaDB InnoDB; PHP CLI, `mysqldump` dengan akses baca dan izin CREATE untuk proses migrasi. Pastikan `max_allowed_packet`, batas upload/memori sesuai ukuran PDF/gambar aktual.

Set satu kali di runner:
- `AMS_DB_BACKUP_DIR`: direktori privat 0700 di luar web root, tersedia dan writable.
- `AMS_MYSQLDUMP` jika executable mysqldump bukan di PATH.
- `AMS_PUBLIC_ORIGIN`: URL HTTPS publik tanpa path. Alternatif isi **Kop Surat & Theme → Domain verifikasi QR** sekali. `base_path` yang ada tetap dipakai; pastikan benar. Jangan bergantung pada Host header dari request.

Langkah deployment:
```sh
php tools/migrate_medical_documents.php
```
Exit code nonzero **wajib menghentikan deployment**. Runner mengambil lock, membuat backup database privat otomatis, menjalankan migration 005 yang additive (tanpa DROP/ALTER data existing), memeriksa tabel, mencatat versi. Pengulangan setelah berhasil tidak membuat backup/migrasi ulang. MySQL DDL tidak transactional; migrasi dapat diulang setelah kegagalan parsial yang sudah diinvestigasi. Jangan otomatis memulihkan backup ke DB aktif karena dapat menimpa data baru. Lakukan pemulihan terencana bila diperlukan.

Sebelum deployment production:
1. Uji staging dengan database uji atau salinan yang sudah dideidentifikasi; pastikan seluruh migrasi sebelumnya sudah terpasang.
2. Pastikan backup dapat direstore di database terpisah.
3. Pastikan domain HTTPS diakses dari ponsel di luar jaringan.
4. Terbitkan resep dan surat sehat uji; scan QR dari kertas A5, masukkan kode akses di modal, unduh dan bandingkan PDF.
5. Uji revisi, pencabutan, masa berlaku, token palsu, akses PDF tanpa kode, dan akses perawat.
6. Uji multiple upload JPG/PNG, caption, hapus, preview, PDF kontinu dan cetak A4 hasil USG.
7. Uji resep panjang, beberapa gambar USG, dan print A5 ukuran aktual pada Chrome/Safari; pastikan tidak ada clipping.

## Catatan pengujian
Jalankan `php tests/medical_qr_test.php` untuk mencocokkan matriks QR dengan fixture independen dan memeriksa ukuran PDF. Workflow checks juga menjalankan PHP lint serta migrasi/issuance/revisi pada database MySQL isolasi. Environment patch tidak memiliki PHP/MySQL; jangan anggap pengujian runtime produksi sudah selesai.
