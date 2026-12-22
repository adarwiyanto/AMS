# AMS Print Agent (Windows)
- Unduh artefak **AMS-Windows-Print-Agent** dari GitHub Actions. Ekstrak ke folder privat yang hanya dapat diakses operator.
- Jalankan AMSPrintAgent.exe, pilih file .amsprint yang diunduh dari tombol Cetak, pilih printer, periksa tray/kertas dan konfirmasi. Windows dapat mengasosiasikan .amsprint dengan aplikasi ini melalui Open with.
- File .amsprint adalah PDF final (A4/A5), telah diperiksa SHA-256 dan status di server sebelum diunduh. File lokal **tidak** membuktikan status terkini: periksa QR sebelum mencetak ulang. Agent tidak meminta token, tidak membuka port lokal, tidak mencetak otomatis dan tidak mengubah default printer.
- Aplikasi merender PDF dengan PDFium, mengirim raster 300 dpi ke driver Windows melalui GDI, fit-to-printable-area tanpa crop. Ukuran kertas aktual diverifikasi; jika ditolak, ganti pengaturan/printer. Tidak memakai print dialog browser.
- File unduhan dan antrean printer bisa berisi data medis. Gunakan perangkat/printer yang berwenang, hapus file unduhan saat tidak diperlukan.
- Build CI belum menggantikan uji fisik driver A4/A5; lakukan tes dokumen dummy pada printer yang digunakan. Perangkat non-Windows dapat mengunduh PDF dan mencetak melalui aplikasi cetak lokal.
- Build manual: Python 3.12, `pip install -r requirements.txt`, `pyinstaller --onefile --collect-all pypdfium2 --collect-all pypdfium2_raw --windowed --name AMSPrintAgent ams_print_agent.py`.
