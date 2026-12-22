"""AMS Print Agent: local file hand-off, no web service or background printing."""
import sys
from pathlib import Path
import tkinter as tk
from tkinter import filedialog, messagebox, ttk

import pypdfium2 as pdfium
from PIL import ImageWin
import win32con
import win32gui
import win32print
import win32ui

MAX_BYTES = 100 * 1024 * 1024
MAX_PAGES = 200
PAPERS = {"A4": (595.28, 841.89, win32con.DMPAPER_A4),
          "A5": (419.53, 595.28, win32con.DMPAPER_A5)}


def load_job(path):
    file = Path(path)
    if file.suffix.lower() != ".amsprint" or not file.is_file():
        raise ValueError("Pilih file .amsprint yang diunduh dari AMS.")
    with file.open("rb") as src:
        data = src.read(MAX_BYTES + 1)
    if not data.startswith(b"%PDF-") or len(data) > MAX_BYTES:
        raise ValueError("File cetak bukan PDF atau terlalu besar.")
    doc = pdfium.PdfDocument(data)
    try:
        if not 0 < len(doc) <= MAX_PAGES:
            raise ValueError("PDF terkunci atau jumlah halaman tidak didukung.")
        size = None
        for index in range(len(doc)):
            w, h = doc.get_page_size(index)
            kind = next((k for k, (pw, ph, _) in PAPERS.items()
                         if abs(w - pw) < 2 and abs(h - ph) < 2), None)
            if kind is None or (size is not None and size != kind):
                raise ValueError("Ukuran halaman harus A4 atau A5 potret, dan seragam.")
            size = kind
        return doc, size
    except Exception:
        doc.close()
        raise


def printers():
    flags = win32print.PRINTER_ENUM_LOCAL | win32print.PRINTER_ENUM_CONNECTIONS
    return sorted({p[2] for p in win32print.EnumPrinters(flags, None, 1)})


def print_document(doc, paper, printer):
    # Per-job DEVMODE, not a change to system/default printer preferences.
    handle = win32print.OpenPrinter(printer)
    try:
        mode = win32print.GetPrinter(handle, 2)["pDevMode"]
        if mode is None:
            raise RuntimeError("Driver printer tidak memberikan pengaturan kertas.")
        mode.PaperSize = PAPERS[paper][2]
        mode.Orientation = win32con.DMORIENT_PORTRAIT
        mode.Fields |= win32con.DM_PAPERSIZE | win32con.DM_ORIENTATION
        result = win32print.DocumentProperties(0, handle, printer, mode, mode,
                                                win32con.DM_IN_BUFFER | win32con.DM_OUT_BUFFER)
        if result != win32con.IDOK or mode.PaperSize != PAPERS[paper][2]:
            raise RuntimeError("Driver menolak ukuran kertas " + paper + ".")
        hdc = win32gui.CreateDC("WINSPOOL", printer, mode)
    finally:
        win32print.ClosePrinter(handle)
    dc = win32ui.CreateDCFromHandle(hdc)
    started = False
    try:
        # Validate the actual physical driver page before sending any patient data to the spooler.
        dpi_x, dpi_y = dc.GetDeviceCaps(win32con.LOGPIXELSX), dc.GetDeviceCaps(win32con.LOGPIXELSY)
        pw, ph = dc.GetDeviceCaps(win32con.PHYSICALWIDTH), dc.GetDeviceCaps(win32con.PHYSICALHEIGHT)
        width, height = dc.GetDeviceCaps(win32con.HORZRES), dc.GetDeviceCaps(win32con.VERTRES)
        target_w, target_h, _ = PAPERS[paper]
        if min(dpi_x, dpi_y, width, height, pw, ph) <= 0:
            raise RuntimeError("Driver tidak memberikan ukuran area cetak.")
        if abs(pw * 72 / dpi_x - target_w) > 12 or abs(ph * 72 / dpi_y - target_h) > 12:
            raise RuntimeError("Kertas aktual driver tidak sesuai " + paper + ". Periksa tray/pengaturan printer.")
        dc.StartDoc("AMS Medical Document")
        started = True
        for index in range(len(doc)):
            # PDFium raster rendering at 300 dpi; aspect ratio and quiet zone preserved.
            page = doc[index]
            try:
                w, h = page.get_size()
                bitmap = page.render(scale=300/72, draw_annots=False)
                try:
                    img = bitmap.to_pil().convert("RGB")
                    physical_scale = min(width / dpi_x / (w / 72),
                                         height / dpi_y / (h / 72), 1.0)
                    dw = round(w / 72 * dpi_x * physical_scale)
                    dh = round(h / 72 * dpi_y * physical_scale)
                    x, y = (width - dw) // 2, (height - dh) // 2
                    dc.StartPage()
                    ImageWin.Dib(img).draw(dc.GetHandleOutput(), (x, y, x + dw, y + dh))
                    dc.EndPage()
                finally:
                    bitmap.close()
            finally:
                page.close()
        dc.EndDoc()
        started = False
    except Exception:
        if started:
            try:
                dc.AbortDoc()
            except Exception:
                pass
        raise
    finally:
        dc.DeleteDC()


def main():
    root = tk.Tk()
    root.title("AMS Print Agent")
    root.geometry("490x300")
    root.resizable(False, False)
    frame = ttk.Frame(root, padding=20)
    frame.pack(fill="both", expand=True)
    ttk.Label(frame, text="Cetak dokumen AMS", font=("Segoe UI", 16, "bold")).pack(anchor="w")
    info = tk.StringVar(value="Belum ada dokumen.")
    ttk.Label(frame, textvariable=info, wraplength=430).pack(anchor="w", pady=(12, 8))
    state = {"doc": None, "paper": None}

    def select(path=None):
        path = path or filedialog.askopenfilename(filetypes=[("AMS Print Job", "*.amsprint")])
        if not path:
            return
        try:
            doc, paper = load_job(path)
            if state["doc"] is not None:
                state["doc"].close()
            state.update(doc=doc, paper=paper)
            info.set(f"{Path(path).name}\n{paper} · {len(doc)} halaman")
        except Exception as err:
            messagebox.showerror("File tidak dapat dibuka", str(err))

    ttk.Button(frame, text="Pilih file .amsprint", command=select).pack(anchor="w")
    ttk.Label(frame, text="Printer").pack(anchor="w", pady=(14, 3))
    choices = printers()
    selected = tk.StringVar()
    combo = ttk.Combobox(frame, state="readonly", textvariable=selected, values=choices, width=55)
    combo.pack(fill="x")
    try:
        default = win32print.GetDefaultPrinter()
        if default in choices:
            selected.set(default)
    except Exception:
        pass

    def run_print():
        doc, paper = state["doc"], state["paper"]
        if doc is None or selected.get() not in choices:
            messagebox.showwarning("Cetak", "Pilih dokumen dan printer."); return
        if not messagebox.askyesno("Konfirmasi", f"Kirim {len(doc)} halaman {paper} ke printer {selected.get()}?\nPastikan printer dan kertas sesuai."):
            return
        try:
            root.config(cursor="watch");root.update_idletasks()
            print_document(doc, paper, selected.get())
            messagebox.showinfo("Cetak", "Dokumen dikirim ke antrean printer. Periksa hasil fisik.")
        except Exception as err:
            messagebox.showerror("Cetak gagal", str(err))
        finally:
            root.config(cursor="")

    ttk.Button(frame, text="Cetak", command=run_print).pack(anchor="e", pady=15)
    if len(sys.argv) == 2:
        root.after(0, lambda: select(sys.argv[1]))
    root.mainloop()
    if state["doc"] is not None:
        state["doc"].close()


if __name__ == "__main__":
    main()
