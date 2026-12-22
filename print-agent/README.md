# AMS Print Agent (Windows) — direct handoff

1. Dari GitHub Actions, unduh artefak **AMS-Windows-Print-Agent** untuk commit terbaru setelah PR ini. Ekstrak AMSPrintAgent.exe ke folder permanen yang hanya dapat diakses operator, mis. %LOCALAPPDATA%\AMSPrintAgent. Ganti versi lama; jangan jalankan langsung dari ZIP.
2. Jalankan EXE sekali. Klik **Daftarkan AMS Print Agent** dan masukkan alamat HTTPS AMS persis seperti yang ditampilkan halaman Cetak (termasuk subfolder jika ada). Ini mendaftarkan protokol amsprint untuk akun Windows saat ini, tanpa administrator atau XAMPP. Jika EXE dipindah atau versi diubah, jalankan dan daftarkan lagi.
3. Di AMS, buka dokumen terbit atau scan QR, masukkan kode softcopy, klik **Cetak → Buka AMS Print Agent**. Bila Chrome mengonfirmasi pembukaan aplikasi eksternal, izinkan. PDF diterima melalui HTTPS di memori aplikasi, tanpa file unduhan .amsprint dan tanpa print dialog browser.
4. Pilih printer, pastikan tray/kertas A4 atau A5 sesuai, lalu konfirmasi cetak. Setelah spooler menerima job, aplikasi melepas dokumen. Cetak ulang memerlukan tiket baru. Status antrean tidak membuktikan hasil fisik sudah keluar.
5. Tiket acak sekali pakai berlaku 3 menit. Server memeriksa status dokumen saat ditebus dan SHA-256 PDF. Agent hanya menerima alamat server yang didaftarkan pengguna, tidak mengikuti redirect, tidak membuka port lokal, dan tidak mencetak otomatis tanpa konfirmasi.
6. File cetak .amsprint lama dapat dibuka manual sebagai kompatibilitas; status lama harus diperiksa via QR. Perangkat non-Windows tetap dapat mengunduh PDF.
7. Build CI tidak menggantikan uji driver/printer fisik. Uji A4 dan A5 dengan dokumen dummy sebelum penggunaan klinis. Jika gagal, periksa printer/tray, pendaftaran alamat website, dan buat tiket baru.

Build manual: Python 3.12, `pip install -r requirements.txt`, `pyinstaller --onefile --collect-all pypdfium2 --collect-all pypdfium2_raw --windowed --name AMSPrintAgent ams_print_agent.py`.
