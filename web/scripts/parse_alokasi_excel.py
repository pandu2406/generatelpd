import json
import os
import re
import sys
import openpyxl


def clean_str(val) -> str:
    if val is None:
        return ""
    return re.sub(r"\s+", " ", str(val)).strip()


def pad_code(val, width: int) -> str:
    s = clean_str(val)
    if not s:
        return ""
    if re.fullmatch(r"\d+(\.0+)?", s):
        return str(int(float(s))).zfill(width)
    digits = re.sub(r"\D", "", s)
    return digits.zfill(width) if digits else s


def load_geojson_village_map(geojson_path: str) -> dict[str, tuple[str, str, str]]:
    if not geojson_path or not os.path.exists(geojson_path):
        return {}
    with open(geojson_path, "r", encoding="utf-8") as fh:
        data = json.load(fh)
    out = {}
    for feat in data.get("features", []):
        props = feat.get("properties") or {}
        iddesa = clean_str(props.get("iddesa"))
        if iddesa and iddesa not in out:
            out[iddesa] = (
                clean_str(props.get("nmkab")),
                clean_str(props.get("nmkec")),
                clean_str(props.get("nmdesa")),
            )
    return out


def parse_excel(excel_path: str, geojson_path: str = "") -> dict:
    village_map = load_geojson_village_map(geojson_path)
    wb = openpyxl.load_workbook(excel_path, read_only=True, data_only=True)
    rows = []

    try:
        ws = wb.active
        idx_map = {}
        row_seq = 0

        for rno, raw_row in enumerate(ws.iter_rows(max_col=30, values_only=True), 1):
            if not any(v is not None and str(v).strip() != "" for v in raw_row):
                continue

            if not idx_map:
                hdrs = [clean_str(c).upper() for c in raw_row]
                # Match standard FASIH export headers
                if any("KECAMATAN" in h for h in hdrs) and any("DESA" in h for h in hdrs):
                    for i, h in enumerate(hdrs):
                        if h:
                            idx_map[h] = i
                    continue
                continue

            def col_by(*candidates: str) -> str:
                for cand in candidates:
                    if cand in idx_map:
                        pos = idx_map[cand]
                        return clean_str(raw_row[pos] if pos < len(raw_row) else None)
                return ""

            kd_prov = pad_code(col_by("PROVINSI", "KD_PROV", "KODE PROVINSI"), 2) or "15"
            kd_kab = pad_code(col_by("KABUPATEN/KOTA", "KABUPATEN", "KD_KAB", "KODE KAB"), 2)
            kd_kec = pad_code(col_by("KECAMATAN", "KD_KEC", "KODE KECAMATAN"), 3)
            kd_desa = pad_code(col_by("DESA", "KELURAHAN", "DESA/KELURAHAN", "KD_DESA", "KODE DESA"), 3)
            kd_sls = pad_code(col_by("SLS", "KD_SLS", "KODE SLS"), 4)
            kd_subsls = pad_code(col_by("SUBSLS", "KD_SUBSLS", "SUB_SLS"), 2)

            if not kd_kec and not kd_desa:
                continue

            iddesa = f"{kd_prov}{kd_kab}{kd_kec}{kd_desa}"
            nm_kab, nm_kec, nm_desa = village_map.get(iddesa, ("", "", ""))

            nm_kab = col_by("NM_KAB", "NAMA KABUPATEN") or nm_kab or "BATANG HARI"
            nm_kec = col_by("NM_KEC", "NAMA KECAMATAN") or nm_kec
            nm_desa = col_by("NM_DESA", "NAMA DESA") or nm_desa

            pml_email = col_by("EMAIL PML", "EMAIL_PML").lower()
            ppl_email = col_by("EMAIL PPL", "EMAIL_PPL").lower()
            pml_name = col_by("PML", "NAMA PML", "NAMA_PML")
            ppl_name = col_by("PPL", "NAMA PPL", "NAMA_PPL")

            nm_sls = col_by("NM_SLS", "NAMA SLS")
            if not nm_sls and kd_sls:
                nm_sls = f"SLS {kd_sls}" + (f"-{kd_subsls}" if kd_subsls and kd_subsls != "00" else "")

            row_seq += 1
            rows.append({
                "no": row_seq,
                "kd_kab": kd_kab,
                "nm_kab": nm_kab,
                "kd_kec": kd_kec,
                "nm_kec": nm_kec,
                "kd_desa": kd_desa,
                "nm_desa": nm_desa,
                "kd_sls": kd_sls,
                "kd_subsls": kd_subsls,
                "nm_sls": nm_sls,
                "nks": col_by("NKS") or None,
                "ppl": ppl_name,
                "pml": pml_name,
                "ppl_email": ppl_email,
                "pml_email": pml_email,
            })
    finally:
        wb.close()

    stem = os.path.splitext(os.path.basename(excel_path))[0].replace("_", " ").strip()
    return {
        "ok": True,
        "title": stem,
        "format": "fasih_excel",
        "rows": rows,
    }


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Missing Excel path"}))
        sys.exit(1)

    xl_arg = sys.argv[1]
    geo_arg = sys.argv[2] if len(sys.argv) >= 3 else ""
    try:
        print(json.dumps(parse_excel(xl_arg, geo_arg), ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        sys.exit(1)
