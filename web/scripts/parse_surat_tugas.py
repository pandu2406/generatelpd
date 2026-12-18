import datetime
import io
import json
import os
import re
import sys

MONTHS_ID = {
    "januari": 1,
    "jan": 1,
    "februari": 2,
    "pebruari": 2,
    "feb": 2,
    "maret": 3,
    "mar": 3,
    "april": 4,
    "apr": 4,
    "mei": 5,
    "may": 5,
    "juni": 6,
    "jun": 6,
    "juli": 7,
    "jul": 7,
    "agustus": 8,
    "agt": 8,
    "ags": 8,
    "aug": 8,
    "september": 9,
    "sep": 9,
    "sept": 9,
    "oktober": 10,
    "okt": 10,
    "oct": 10,
    "november": 11,
    "nopember": 11,
    "nov": 11,
    "desember": 12,
    "des": 12,
    "dec": 12,
}

MONTH_PATTERN = "|".join(sorted(MONTHS_ID.keys(), key=len, reverse=True))


def clean_ws(val: str) -> str:
    return re.sub(r"\s+", " ", (val or "")).strip()


def extract_text_pdf(pdf_path: str, tesseract_bin: str) -> tuple[str, str]:
    import pdfplumber

    pages_text = []
    with pdfplumber.open(pdf_path) as pdf:
        for pg in pdf.pages[:2]:
            txt = pg.extract_text() or ""
            if txt.strip():
                pages_text.append(txt.strip())

    combined = "\n".join(pages_text).strip()
    if len(re.sub(r"\s+", "", combined)) >= 60:
        return combined, "pdf_text"

    # Scanned PDF fallback via PyMuPDF + Tesseract
    import fitz
    import pytesseract
    from PIL import Image

    if tesseract_bin and os.path.exists(tesseract_bin):
        pytesseract.pytesseract.tesseract_cmd = tesseract_bin

    ocr_pages = []
    doc = fitz.open(pdf_path)
    try:
        for i in range(min(2, len(doc))):
            pix = doc[i].get_pixmap(dpi=220)
            img = Image.open(io.BytesIO(pix.tobytes("png")))
            txt = pytesseract.image_to_string(img, lang="eng", config="--psm 6")
            if txt.strip():
                ocr_pages.append(txt.strip())
    finally:
        doc.close()

    return "\n".join(ocr_pages).strip(), "pdf_ocr"


def extract_text_docx(docx_path: str) -> tuple[str, str]:
    import docx

    d = docx.Document(docx_path)
    parts = []
    for p in d.paragraphs:
        if p.text and p.text.strip():
            parts.append(p.text.strip())
    for tbl in d.tables:
        for row in tbl.rows:
            row_txt = " | ".join(clean_ws(c.text) for c in row.cells if clean_ws(c.text))
            if row_txt:
                parts.append(row_txt)
    return "\n".join(parts).strip(), "docx"


def extract_text_image(img_path: str, tesseract_bin: str) -> tuple[str, str]:
    import pytesseract
    from PIL import Image

    if tesseract_bin and os.path.exists(tesseract_bin):
        pytesseract.pytesseract.tesseract_cmd = tesseract_bin

    img = Image.open(img_path)
    txt = pytesseract.image_to_string(img, lang="eng", config="--psm 6")
    return txt.strip(), "image_ocr"


def safe_date(y: int, m: int, d: int) -> str | None:
    try:
        return datetime.date(y, m, d).strftime("%Y-%m-%d")
    except ValueError:
        return None


def parse_single_id_date(text: str) -> str | None:
    m = re.search(
        rf"\b(\d{{1,2}})\s+({MONTH_PATTERN})\s+(20\d{{2}})\b",
        text,
        re.IGNORECASE,
    )
    if not m:
        return None
    day = int(m.group(1))
    month = MONTHS_ID.get(m.group(2).lower())
    year = int(m.group(3))
    return safe_date(year, month, day) if month else None


def parse_date_ranges_from_text(text: str) -> list[str]:
    found = []
    # Cross-month range: 28 November - 5 Desember 2026 or 28 November s.d. 5 Desember 2026
    for m in re.finditer(
        rf"\b(\d{{1,2}})\s+({MONTH_PATTERN})\s*(?:-|–|—|s\.?\s*d\.?|s/d|hingga|sampai(?:\s+dengan)?)\s*(\d{{1,2}})\s+({MONTH_PATTERN})\s+(20\d{{2}})\b",
        text,
        re.IGNORECASE,
    ):
        y = int(m.group(5))
        m1 = MONTHS_ID.get(m.group(2).lower())
        m2 = MONTHS_ID.get(m.group(4).lower())
        d1_val = safe_date(y, m1, int(m.group(1))) if m1 else None
        d2_val = safe_date(y, m2, int(m.group(3))) if m2 else None
        if d1_val:
            found.append(d1_val)
        if d2_val:
            found.append(d2_val)

    # Same-month range: 9 - 10 November 2026
    for m in re.finditer(
        rf"\b(\d{{1,2}})\s*(?:-|–|—|s\.?\s*d\.?|s/d|hingga|sampai(?:\s+dengan)?)\s*(\d{{1,2}})\s+({MONTH_PATTERN})\s+(20\d{{2}})\b",
        text,
        re.IGNORECASE,
    ):
        y = int(m.group(4))
        mon = MONTHS_ID.get(m.group(3).lower())
        if mon:
            d1_val = safe_date(y, mon, int(m.group(1)))
            d2_val = safe_date(y, mon, int(m.group(2)))
            if d1_val:
                found.append(d1_val)
            if d2_val:
                found.append(d2_val)

    # Standalone full dates: 11 November 2026
    for m in re.finditer(
        rf"\b(\d{{1,2}})\s+({MONTH_PATTERN})\s+(20\d{{2}})\b",
        text,
        re.IGNORECASE,
    ):
        y = int(m.group(3))
        mon = MONTHS_ID.get(m.group(2).lower())
        if mon:
            d_val = safe_date(y, mon, int(m.group(1)))
            if d_val:
                found.append(d_val)

    return sorted(set(found))


def extract_nomor_st(text: str) -> str:
    m = re.search(
        r"\bNOMOR\s*:?\s*([A-Z0-9][A-Z0-9./\-]{4,})",
        text,
        re.IGNORECASE,
    )
    if m:
        return m.group(1).strip().rstrip(".,;")

    m2 = re.search(r"\b[A-Z]{1,3}-\d+/\d{4,5}/[A-Z0-9.]+/\d{4}\b", text)
    if m2:
        return m2.group(0).strip()

    return ""


def extract_tanggal_st(text: str) -> str | None:
    patterns = [
        rf"(?:Muara\s+Bulian|Jambi|Ditetapkan(?:\s+di\s+[A-Za-z\s]+)?(?:\s+pada\s+tanggal)?)\s*,?\s*(\d{{1,2}}\s+(?:{MONTH_PATTERN})\s+20\d{{2}})",
        rf"(?:^|\n)\s*Tanggal\s*:?\s*(\d{{1,2}}\s+(?:{MONTH_PATTERN})\s+20\d{{2}})",
    ]
    for pat in patterns:
        m = re.search(pat, text, re.IGNORECASE)
        if m:
            d = parse_single_id_date(m.group(1))
            if d:
                return d
    return None


def extract_section(text: str, start_pattern: str, stop_patterns: list[str]) -> str:
    m_start = re.search(start_pattern, text, re.IGNORECASE)
    if not m_start:
        return ""
    tail = text[m_start.end() :]
    stop_regex = "|".join(stop_patterns)
    m_stop = re.search(rf"(?:^|\n)\s*(?:{stop_regex})", tail, re.IGNORECASE)
    body = tail[: m_stop.start()] if m_stop else tail
    return clean_ws(body).strip(" :;-")


def extract_execution_dates(text: str, untuk_text: str, menimbang_text: str) -> tuple[str | None, str | None]:
    waktu_section = extract_section(
        text,
        r"(?:^|\n)\s*(?:Waktu|Tanggal\s+Pelaksanaan|Jadwal)\s*:",
        [
            r"Tempat\s*:",
            r"Pembiayaan\s*:",
            r"Biaya\s*:",
            r"Demikian",
            r"Muara\s+Bulian\s*,",
            r"Jambi\s*,",
            r"Kepala\s+",
            r"\*\s*Dokumen",
            r"Lampiran",
        ],
    )
    candidates = []
    if waktu_section:
        candidates.extend(parse_date_ranges_from_text(waktu_section))

    if not candidates:
        # Look for explicit "pada tanggal ..." / "mulai tanggal ..." in body before signature
        body_part = text.split("Lampiran")[0] if "Lampiran" in text else text
        for pat in [
            r"(?:pada\s+tanggal|mulai\s+tanggal|tanggal\s+pelaksanaan)\s*:?\s*([^\n.;]+)",
        ]:
            for m in re.finditer(pat, body_part, re.IGNORECASE):
                candidates.extend(parse_date_ranges_from_text(m.group(1)))

    if not candidates and untuk_text:
        candidates.extend(parse_date_ranges_from_text(untuk_text))

    if not candidates and menimbang_text:
        candidates.extend(parse_date_ranges_from_text(menimbang_text))

    candidates = sorted(set(candidates))
    if not candidates:
        return None, None
    return candidates[0], candidates[-1]


def clean_activity_name(raw: str) -> str:
    s = clean_ws(raw).strip(" .,:;-")
    s = re.sub(
        r"^(?:bahwa\s+)?(?:dalam\s+rangka\s+)?(?:pelaksanaan\s+)?(?:kegiatan\s+)?",
        "",
        s,
        flags=re.IGNORECASE,
    )
    s = re.sub(
        r"^(?:sebagai\s+peserta|peserta|melaksanakan\s+kegiatan|melakukan\s+kegiatan|melaksanakan|melakukan|mengikuti|menjadi)\s+",
        "",
        s,
        flags=re.IGNORECASE,
    )
    s = re.sub(
        r"\s+(?:pada\s+tanggal|di\s+kabupaten|di\s+kecamatan|yang\s+dilaksanakan|mulai\s+tanggal)\b.*$",
        "",
        s,
        flags=re.IGNORECASE,
    )
    s = clean_ws(s).strip(" .,:;-")
    if len(s) > 150:
        s = s[:147].rstrip(" ,;:-") + "..."
    return s


def fallback_name_from_filename(orig_name: str) -> str:
    stem = os.path.splitext(os.path.basename(orig_name or ""))[0]
    stem = re.sub(r"[_\-]+", " ", stem)
    stem = re.sub(r"\b(?:surat\s+tugas|st|b\s+\d+(?:\s+\d+)*)\b", " ", stem, flags=re.IGNORECASE)
    stem = clean_ws(stem)
    return stem[:150] if len(stem) >= 4 else ""


def extract_nama_kegiatan(menimbang: str, untuk: str, full_text: str, orig_name: str) -> str:
    # 1. Menimbang clause: "dalam rangka (pelaksanaan) (kegiatan) ... , maka perlu"
    if menimbang:
        m = re.search(
            r"dalam\s+rangka\s+(?:pelaksanaan\s+)?(?:kegiatan\s+)?(.+?)(?:,|;|\bmaka\b|\bperlu\b)",
            menimbang,
            re.IGNORECASE,
        )
        if m:
            cand = clean_activity_name(m.group(1))
            if len(cand) >= 5:
                return cand

    # 2. Untuk section
    if untuk:
        cand = clean_activity_name(untuk)
        if len(cand) >= 5:
            return cand

    # 3. Lampiran heading: DAFTAR (NAMA) PESERTA / PETUGAS ...
    m_lamp = re.search(
        r"DAFTAR\s+(?:NAMA\s+)?(?:PESERTA|PETUGAS)[^\n]*\n(.+?)(?=\n(?:No\.|Nama|1[.\s]))",
        full_text,
        re.IGNORECASE | re.DOTALL,
    )
    if m_lamp:
        cand = clean_activity_name(m_lamp.group(1))
        if len(cand) >= 5:
            return cand

    # 4. Cleaned original filename
    return fallback_name_from_filename(orig_name)


def extract_pembebanan(text: str, tanggal_st: str | None) -> str:
    sec = extract_section(
        text,
        r"(?:^|\n)\s*(?:Pembiayaan|Pembebanan(?:\s+Pembiayaan)?|Biaya)\s*:",
        [
            r"Demikian",
            r"Muara\s+Bulian\s*,",
            r"Jambi\s*,",
            r"Kepala\s+",
            r"\*\s*Dokumen",
            r"Lampiran",
        ],
    )
    if sec and len(sec) >= 4:
        return sec[:200]

    m_dipa = re.search(r"\b(DIPA\s+BPS[^\n.;]{3,120})", text, re.IGNORECASE)
    if m_dipa:
        return clean_ws(m_dipa.group(1))[:200]

    year = tanggal_st[:4] if tanggal_st else str(datetime.date.today().year)
    return f"DIPA BPS Kabupaten Batang Hari TA {year}"


def parse_surat_tugas(file_path: str, tesseract_bin: str = "", orig_name: str = "") -> dict:
    ext = os.path.splitext(file_path)[1].lower()
    if ext == ".pdf":
        text, method = extract_text_pdf(file_path, tesseract_bin)
    elif ext == ".docx":
        text, method = extract_text_docx(file_path)
    elif ext in {".jpg", ".jpeg", ".png", ".webp", ".bmp"}:
        text, method = extract_text_image(file_path, tesseract_bin)
    else:
        raise ValueError(f"Format file Surat Tugas tidak didukung: {ext}")

    nomor_st = extract_nomor_st(text)
    tanggal_st = extract_tanggal_st(text)

    menimbang = extract_section(
        text,
        r"(?:^|\n)\s*Menimbang\s*:",
        [r"Mengingat\s*:", r"Dasar\s*:", r"Memberi\s+Tugas", r"Menugaskan"],
    )
    untuk = extract_section(
        text,
        r"(?:^|\n)\s*Untuk\s*:",
        [
            r"Waktu\s*:",
            r"Tanggal\s+Pelaksanaan\s*:",
            r"Tempat\s*:",
            r"Pembiayaan\s*:",
            r"Biaya\s*:",
            r"Demikian",
            r"Muara\s+Bulian\s*,",
            r"Jambi\s*,",
            r"Kepala\s+",
            r"\*\s*Dokumen",
            r"Lampiran",
        ],
    )

    tanggal_mulai, tanggal_selesai = extract_execution_dates(text, untuk, menimbang)
    nama_kegiatan = extract_nama_kegiatan(menimbang, untuk, text, orig_name or os.path.basename(file_path))

    tujuan_tugas = untuk
    if not tujuan_tugas and nama_kegiatan:
        tujuan_tugas = f"Melaksanakan kegiatan {nama_kegiatan}"

    pembebanan = extract_pembebanan(text, tanggal_st)

    detected_fields = []
    if nama_kegiatan:
        detected_fields.append("nama_kegiatan")
    if nomor_st:
        detected_fields.append("nomor_st")
    if tanggal_st:
        detected_fields.append("tanggal_st")
    if tanggal_mulai:
        detected_fields.append("tanggal_mulai")
    if tanggal_selesai:
        detected_fields.append("tanggal_selesai")
    if tujuan_tugas:
        detected_fields.append("tujuan_tugas")

    return {
        "ok": True,
        "method": method,
        "nama_kegiatan": nama_kegiatan,
        "nomor_st": nomor_st,
        "tanggal_st": tanggal_st,
        "tanggal_mulai": tanggal_mulai,
        "tanggal_selesai": tanggal_selesai,
        "tujuan_tugas": tujuan_tugas[:500] if tujuan_tugas else "",
        "pembebanan_pembiayaan": pembebanan,
        "detected_fields": detected_fields,
        "raw_excerpt": clean_ws(text)[:350],
    }


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Missing file path"}))
        sys.exit(1)

    path_arg = sys.argv[1]
    tess_arg = sys.argv[2] if len(sys.argv) >= 3 else ""
    orig_arg = sys.argv[3] if len(sys.argv) >= 4 else ""

    try:
        out = parse_surat_tugas(path_arg, tess_arg, orig_arg)
        print(json.dumps(out, ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        sys.exit(1)
