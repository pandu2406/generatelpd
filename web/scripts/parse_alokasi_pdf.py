import json
import re
import sys
import pdfplumber

LINE_RE = re.compile(
    r"^(\d+)\s+(\d{2})\s+([A-Z\s.'-]+?)\s+(\d{3})\s+([A-Z0-9\s.'-]+?)\s+(\d{3})\s+([A-Z0-9\s.'-]+?)\s*(\d{4})\s+(\d{2})\s+(.+?)\s+(\d{5,8})\s+(.+)$"
)


def parse_pdf(pdf_path: str) -> dict:
    rows = []
    title = ""
    with pdfplumber.open(pdf_path) as pdf:
        for page_idx, page in enumerate(pdf.pages):
            txt = page.extract_text() or ""
            lines = [ln.strip() for ln in txt.splitlines() if ln.strip()]
            if page_idx == 0 and lines:
                for ln in lines[:3]:
                    if not ln.startswith("NO.") and not re.match(r"^\d+\s+\d{2}\s+", ln):
                        title = ln
                        break

            # Extract tables to get clean PPL & PML column splits
            table_map = {}
            for tbl in page.extract_tables() or []:
                for tr in tbl:
                    if tr and tr[0] and str(tr[0]).strip().isdigit():
                        no = int(str(tr[0]).strip())
                        ppl = (tr[-2] or "").replace("\n", " ").strip() if len(tr) >= 2 else ""
                        pml = (tr[-1] or "").replace("\n", " ").strip() if len(tr) >= 1 else ""
                        table_map[no] = (ppl, pml)

            for line in lines:
                m = LINE_RE.match(line)
                if m:
                    no = int(m.group(1))
                    ppl, pml = table_map.get(no, ("", ""))
                    if not ppl and not pml:
                        tail = m.group(12).strip()
                        ppl = tail
                    rows.append({
                        "no": no,
                        "kd_kab": m.group(2).strip(),
                        "nm_kab": m.group(3).strip(),
                        "kd_kec": m.group(4).strip(),
                        "nm_kec": m.group(5).strip(),
                        "kd_desa": m.group(6).strip(),
                        "nm_desa": m.group(7).strip(),
                        "kd_sls": m.group(8).strip(),
                        "kd_subsls": m.group(9).strip(),
                        "nm_sls": m.group(10).strip(),
                        "nks": m.group(11).strip(),
                        "ppl": ppl,
                        "pml": pml,
                    })

    return {"ok": True, "title": title, "rows": rows}


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Missing PDF path"}))
        sys.exit(1)
    try:
        result = parse_pdf(sys.argv[1])
        print(json.dumps(result, ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}))
        sys.exit(1)
