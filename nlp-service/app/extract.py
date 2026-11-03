"""Text extraction from PDFs: PyMuPDF for digital pages, Tesseract OCR for scans."""
from __future__ import annotations

import io

from . import config

MIN_TEXT_CHARS = 25  # a page with less text than this is treated as a scan


def extract_pages(pdf_bytes: bytes) -> tuple[list[str], list[int]]:
    """Returns (text of each page, numbers of the pages that needed OCR)."""
    import fitz  # PyMuPDF

    pages: list[str] = []
    ocr_pages: list[int] = []
    with fitz.open(stream=pdf_bytes, filetype="pdf") as doc:
        for number, page in enumerate(doc, start=1):
            text = page.get_text("text") or ""
            if len(text.strip()) < MIN_TEXT_CHARS:
                ocr_text = _ocr_page(page)
                if ocr_text is not None:
                    text = ocr_text
                    ocr_pages.append(number)
            pages.append(text)
    return pages, ocr_pages


def _ocr_page(page) -> str | None:
    """Renders the page at 300 dpi and runs Tesseract. None if OCR is unavailable."""
    try:
        import pytesseract
        from PIL import Image
    except ImportError:
        return None

    if config.TESSERACT_CMD:
        pytesseract.pytesseract.tesseract_cmd = config.TESSERACT_CMD

    try:
        pixmap = page.get_pixmap(dpi=300)
        image = Image.open(io.BytesIO(pixmap.tobytes("png")))
        return pytesseract.image_to_string(image, lang=config.OCR_LANG)
    except Exception:  # Tesseract not installed or the page could not be rendered
        return None
