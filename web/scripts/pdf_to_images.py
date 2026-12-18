import json
import os
import sys
import uuid

import fitz
from PIL import Image


def render_pdf(pdf_path: str, dest_dir: str, max_pages: int = 5) -> dict:
    os.makedirs(dest_dir, exist_ok=True)
    doc = fitz.open(pdf_path)
    pages_out = []
    try:
        total_pages = len(doc)
        limit = min(max(1, max_pages), total_pages)
        for pi in range(limit):
            pix = doc[pi].get_pixmap(dpi=180, alpha=False)
            img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
            out_path = os.path.join(dest_dir, f"{uuid.uuid4().hex}.jpg")
            img.save(out_path, format="JPEG", quality=90)
            pages_out.append({
                "path": out_path,
                "page_no": pi + 1,
            })
    finally:
        doc.close()

    return {
        "ok": True,
        "total_pages": total_pages,
        "pages": pages_out,
    }


if __name__ == "__main__":
    if len(sys.argv) < 3:
        print(json.dumps({"ok": False, "error": "Usage: pdf_to_images.py <pdf_path> <dest_dir> [max_pages]"}))
        sys.exit(1)

    pdf_arg = sys.argv[1]
    dest_arg = sys.argv[2]
    max_arg = int(sys.argv[3]) if len(sys.argv) >= 4 else 5

    try:
        out = render_pdf(pdf_arg, dest_arg, max_arg)
        print(json.dumps(out, ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        sys.exit(1)
