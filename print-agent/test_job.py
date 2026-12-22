import tempfile
import unittest
from pathlib import Path

import pypdfium2 as pdfium
from ams_print_agent import load_job


class TestJob(unittest.TestCase):
    def test_paper_formats(self):
        with tempfile.TemporaryDirectory() as tmp:
            p = Path(tmp) / "fixture.amsprint"
            for name, w, h in (("A4", 595.28, 841.89), ("A5", 419.53, 595.28)):
                doc = pdfium.PdfDocument.new()
                doc.new_page(width=w, height=h).close()
                doc.save(p)
                doc.close()
                loaded, paper = load_job(p)
                self.assertEqual(paper, name)
                loaded.close()

    def test_reject_continuous_and_invalid(self):
        with tempfile.TemporaryDirectory() as tmp:
            p = Path(tmp) / "fixture.amsprint"
            p.write_bytes(b"not PDF")
            with self.assertRaises(ValueError):
                load_job(p)
            doc = pdfium.PdfDocument.new()
            doc.new_page(width=595.28, height=1800).close()
            doc.save(p)
            doc.close()
            with self.assertRaises(ValueError):
                load_job(p)
