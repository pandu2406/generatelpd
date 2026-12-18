import calendar
import datetime
import json
import re
import sys
import openpyxl

MONTHS = {
    "januari": 1, "jan": 1,
    "februari": 2, "pebruari": 2, "feb": 2,
    "maret": 3, "mar": 3,
    "april": 4, "apr": 4,
    "mei": 5, "may": 5,
    "juni": 6, "jun": 6,
    "juli": 7, "jul": 7,
    "agustus": 8, "agt": 8, "ags": 8, "aug": 8,
    "september": 9, "sep": 9, "sept": 9,
    "oktober": 10, "okt": 10, "oct": 10,
    "november": 11, "nopember": 11, "nov": 11,
    "desember": 12, "des": 12, "dec": 12,
}
MP = "|".join(sorted(MONTHS.keys(), key=len, reverse=True))


def clean_str(val) -> str:
    if val is None:
        return ""
    return re.sub(r"\s+", " ", str(val)).strip()


def make_clamped_date(year: int, month: int, day: int) -> str:
    last_day = calendar.monthrange(year, month)[1]
    d = max(1, min(day, last_day))
    return datetime.date(year, month, d).isoformat()


def parse_single_date(val) -> str | None:
    if isinstance(val, datetime.datetime):
        return val.date().isoformat()
    if isinstance(val, datetime.date):
        return val.isoformat()
    s = clean_str(val)
    if not s:
        return None
    m = re.search(rf"\b(\d{{1,2}})\s*({MP})\s*(20\d{{2}})\b", s, re.IGNORECASE)
    if not m:
        return None
    return make_clamped_date(int(m.group(3)), MONTHS[m.group(2).lower()], int(m.group(1)))


def parse_date_range(val) -> tuple[str | None, str | None]:
    if isinstance(val, (datetime.datetime, datetime.date)):
        d = val.date().isoformat() if isinstance(val, datetime.datetime) else val.isoformat()
        return d, d

    s = clean_str(val)
    if not s:
        return None, None

    # 1. Cross-year: 28 Desember 2025 - 5 Januari 2026
    m0 = re.search(
        rf"\b(\d{{1,2}})\s*({MP})\s*(20\d{{2}})\s*(?:-|–|—|s\.?\s*d\.?|s/d|sampai(?:\s+dengan)?)\s*(\d{{1,2}})\s*({MP})\s*(20\d{{2}})\b",
        s,
        re.IGNORECASE,
    )
    if m0:
        d1 = make_clamped_date(int(m0.group(3)), MONTHS[m0.group(2).lower()], int(m0.group(1)))
        d2 = make_clamped_date(int(m0.group(6)), MONTHS[m0.group(5).lower()], int(m0.group(4)))
        return d1, d2

    # 2. Cross-month with day on both sides: 15 Juni - 31 Agustus 2026
    m1 = re.search(
        rf"\b(\d{{1,2}})\s*({MP})\s*(?:-|–|—|s\.?\s*d\.?|s/d|sampai(?:\s+dengan)?)\s*(\d{{1,2}})\s*({MP})\s*(20\d{{2}})\b",
        s,
        re.IGNORECASE,
    )
    if m1:
        y = int(m1.group(5))
        d1 = make_clamped_date(y, MONTHS[m1.group(2).lower()], int(m1.group(1)))
        d2 = make_clamped_date(y, MONTHS[m1.group(4).lower()], int(m1.group(3)))
        return d1, d2

    # 3. Day + month1 - month2 + year (no end day): 11 Februari - April 2025 -> 2025-02-11 .. 2025-04-30
    m2 = re.search(
        rf"\b(\d{{1,2}})\s*({MP})\s*(?:-|–|—|s\.?\s*d\.?|s/d|sampai(?:\s+dengan)?)\s*({MP})\s*(20\d{{2}})\b",
        s,
        re.IGNORECASE,
    )
    if m2:
        y = int(m2.group(4))
        mon1 = MONTHS[m2.group(2).lower()]
        mon2 = MONTHS[m2.group(3).lower()]
        d1 = make_clamped_date(y, mon1, int(m2.group(1)))
        d2 = make_clamped_date(y, mon2, calendar.monthrange(y, mon2)[1])
        return d1, d2

    # 4. Same-month range (optional space before year): 15 - 18 Januari 2025 or 1 - 10 Juli2025
    m3 = re.search(
        rf"\b(\d{{1,2}})\s*(?:-|–|—|s\.?\s*d\.?|s/d|sampai(?:\s+dengan)?|dan|&|,)\s*(\d{{1,2}})\s*({MP})\s*(20\d{{2}})\b",
        s,
        re.IGNORECASE,
    )
    if m3:
        y = int(m3.group(4))
        mon = MONTHS[m3.group(3).lower()]
        d1 = make_clamped_date(y, mon, int(m3.group(1)))
        d2 = make_clamped_date(y, mon, int(m3.group(2)))
        return d1, d2

    # 5. Month1 - Month2 + year: Mei - Agustus 2025 / Juni -Juli 2025 / April - Mei 2026
    m4 = re.search(
        rf"\b({MP})\s*(?:-|–|—|s\.?\s*d\.?|s/d|sampai(?:\s+dengan)?)\s*({MP})\s*(20\d{{2}})\b",
        s,
        re.IGNORECASE,
    )
    if m4:
        y = int(m4.group(3))
        mon1 = MONTHS[m4.group(1).lower()]
        mon2 = MONTHS[m4.group(2).lower()]
        d1 = make_clamped_date(y, mon1, 1)
        d2 = make_clamped_date(y, mon2, calendar.monthrange(y, mon2)[1])
        return d1, d2

    # 6. Single date
    d = parse_single_date(s)
    if d:
        return d, d

    return None, None


def norm_no_surtu(val) -> str | None:
    if val is None:
        return None
    if isinstance(val, int):
        return str(val)
    if isinstance(val, float):
        if val.is_integer():
            return str(int(val))
        return str(val)
    s = clean_str(val)
    return s if s and s != "-" else None


def norm_int_opt(val) -> int | None:
    s = clean_str(val)
    if re.match(r"^\d+$", s):
        n = int(s)
        return n if 1 <= n <= 12 else None
    return None


def parse_excel(excel_path: str) -> dict:
    wb = openpyxl.load_workbook(excel_path, read_only=True, data_only=True)
    rows_out = []
    sheets_processed = []
    unparsed_dates = 0

    try:
        for sname in wb.sheetnames:
            ws = wb[sname]
            hdr = None
            idx_map = {}

            for rno, raw_row in enumerate(ws.iter_rows(max_col=25, values_only=True), 1):
                if rno == 1:
                    hdr = [clean_str(c).upper() for c in raw_row]
                    idx_map = {h: i for i, h in enumerate(hdr) if h}
                    continue

                if "NAMA" not in idx_map or "TUGAS" not in idx_map:
                    break

                if not any(v is not None and str(v).strip() != "" for v in raw_row):
                    continue

                def col(name: str):
                    pos = idx_map.get(name)
                    return raw_row[pos] if pos is not None and pos < len(raw_row) else None

                nama_raw = clean_str(col("NAMA"))
                tugas = clean_str(col("TUGAS"))
                if not nama_raw and not tugas:
                    continue

                nip_val = clean_str(col("NIP"))
                nip_raw = None if nip_val in ("", "-") else nip_val

                jab_val = clean_str(col("JABATAN"))
                jab_raw = None if jab_val in ("", "-") else jab_val

                pg_val = clean_str(col("PANGKAT/GOL"))
                pangkat_gol = None if pg_val in ("", "-") else pg_val

                tgl_st_raw = clean_str(col("TANGGAL SURTU DAN SPD"))
                tgl_st = parse_single_date(col("TANGGAL SURTU DAN SPD"))

                tgl_brg_raw = clean_str(col("TANGGAL BERANGKAT"))
                tgl_mulai, tgl_selesai = parse_date_range(col("TANGGAL BERANGKAT"))

                if (tgl_st_raw and not tgl_st) or (tgl_brg_raw and not tgl_mulai):
                    unparsed_dates += 1

                tahun = None
                if tgl_mulai:
                    tahun = int(tgl_mulai[:4])
                elif tgl_st:
                    tahun = int(tgl_st[:4])

                no_spd_raw = clean_str(col("NO SPD"))

                rows_out.append({
                    "source_key": f"{sname}:{rno}",
                    "sheet_name": sname,
                    "row_no": rno,
                    "nama_raw": nama_raw[:180],
                    "nip_raw": nip_raw[:60] if nip_raw else None,
                    "jabatan_raw": jab_raw[:180] if jab_raw else None,
                    "pangkat_gol": pangkat_gol[:80] if pangkat_gol else None,
                    "tugas": tugas,
                    "tanggal_st": tgl_st,
                    "tanggal_st_raw": tgl_st_raw[:80] if tgl_st_raw else None,
                    "tanggal_mulai": tgl_mulai,
                    "tanggal_selesai": tgl_selesai,
                    "tanggal_berangkat_raw": tgl_brg_raw[:100] if tgl_brg_raw else None,
                    "no_surtu": (norm_no_surtu(col("NO SURTU")) or "")[:40] or None,
                    "no_spd": (no_spd_raw[:60] if no_spd_raw and no_spd_raw != "-" else None),
                    "bulan_spd": norm_int_opt(col("BULAN SPD")),
                    "tahun": tahun,
                })

            if "NAMA" in idx_map and "TUGAS" in idx_map:
                sheets_processed.append(sname)
    finally:
        wb.close()

    return {
        "ok": True,
        "sheets": sheets_processed,
        "total_rows": len(rows_out),
        "unparsed_dates": unparsed_dates,
        "rows": rows_out,
    }


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Missing Excel path"}))
        sys.exit(1)

    try:
        out = parse_excel(sys.argv[1])
        print(json.dumps(out, ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        sys.exit(1)
