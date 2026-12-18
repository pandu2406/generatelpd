from concurrent.futures import ThreadPoolExecutor, as_completed
import json
import os
import re
import sys
import threading
import uuid
import zipfile
from urllib.parse import parse_qs, urlparse

import fitz
from PIL import Image
import requests
from bs4 import BeautifulSoup

IMAGE_EXTS = {".jpg", ".jpeg", ".png", ".webp"}
MAX_PDF_PAGES = 5
_thread_local = threading.local()


def get_session() -> requests.Session:
    sess = getattr(_thread_local, "session", None)
    if sess is None:
        sess = requests.Session()
        _thread_local.session = sess
    return sess


def clean_filename(fname: str) -> str:
    s = (fname or "").replace("\\", "/").strip()
    base = os.path.basename(s).strip()
    return base or "file"


def render_pdf_bytes_to_jpegs(pdf_bytes: bytes, dest_dir: str, orig_name: str, sender_hint: str | None) -> list[dict]:
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    rendered = []
    try:
        total_pages = len(doc)
        limit = min(MAX_PDF_PAGES, total_pages)
        for pi in range(limit):
            pix = doc[pi].get_pixmap(dpi=180, alpha=False)
            img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
            out_path = os.path.join(dest_dir, f"{uuid.uuid4().hex}.jpg")
            img.save(out_path, format="JPEG", quality=90)
            page_label = f"{orig_name} (Hlm {pi + 1})" if total_pages > 1 else orig_name
            rendered.append({
                "path": out_path,
                "orig_name": page_label,
                "sender_hint": sender_hint,
            })
    finally:
        doc.close()
    return rendered


def extract_folder_id(url_or_id: str) -> str:
    s = url_or_id.strip()
    if re.fullmatch(r"[A-Za-z0-9_-]{15,}", s):
        return s
    m = re.search(r"/folders/([A-Za-z0-9_-]+)", s)
    if m:
        return m.group(1)
    m = re.search(r"/d/([A-Za-z0-9_-]+)", s)
    if m:
        return m.group(1)
    qs = parse_qs(urlparse(s).query)
    if "id" in qs and qs["id"]:
        return qs["id"][0]
    return ""


def detect_image_ext(data: bytes) -> str:
    if len(data) < 16:
        return ""
    if data.startswith(b"\xff\xd8\xff"):
        return ".jpg"
    if data.startswith(b"\x89PNG\r\n\x1a\n"):
        return ".png"
    if data.startswith(b"RIFF") and data[8:12] == b"WEBP":
        return ".webp"
    return ""


def download_drive_file(session: requests.Session, file_id: str, api_key: str = "") -> bytes:
    if api_key:
        url = f"https://www.googleapis.com/drive/v3/files/{file_id}?alt=media&key={api_key}"
        r = session.get(url, timeout=45)
        r.raise_for_status()
        return r.content

    url = f"https://drive.google.com/uc?export=download&id={file_id}"
    r = session.get(url, timeout=45, allow_redirects=True)
    r.raise_for_status()
    ct = r.headers.get("Content-Type", "").lower()
    if "text/html" in ct and b"confirm=" in r.content:
        m = re.search(rb'confirm=([0-9A-Za-z_]+)', r.content)
        if m:
            confirm = m.group(1).decode("ascii", "ignore")
            r = session.get(f"{url}&confirm={confirm}", timeout=45, allow_redirects=True)
            r.raise_for_status()
    return r.content


def list_folder_api(session: requests.Session, folder_id: str, api_key: str) -> tuple[list, list]:
    files_out = []
    folders_out = []
    page_token = None
    while True:
        params = {
            "q": f"'{folder_id}' in parents and trashed = false",
            "fields": "nextPageToken, files(id, name, mimeType)",
            "pageSize": 200,
            "key": api_key,
        }
        if page_token:
            params["pageToken"] = page_token
        r = session.get("https://www.googleapis.com/drive/v3/files", params=params, timeout=30)
        if r.status_code in (401, 403, 404):
            raise PermissionError("Folder GDrive tidak dapat diakses lewat API Key (pastikan folder dibagikan publik).")
        r.raise_for_status()
        data = r.json()
        for f in data.get("files", []):
            if f.get("mimeType") == "application/vnd.google-apps.folder":
                folders_out.append((f["id"], f["name"]))
            else:
                files_out.append((f["id"], f["name"]))
        page_token = data.get("nextPageToken")
        if not page_token:
            break
    return files_out, folders_out


def list_folder_public_embed(session: requests.Session, folder_id: str) -> tuple[list, list]:
    url = f"https://drive.google.com/embeddedfolderview?id={folder_id}#list"
    r = session.get(url, timeout=30, headers={"User-Agent": "Mozilla/5.0"})
    if r.status_code in (401, 403) or "accounts.google.com" in r.url:
        raise PermissionError(
            "Folder Google Drive bersifat privat. Ubah akses share folder menjadi 'Siapa saja yang memiliki link (Pelihat)'."
        )
    r.raise_for_status()
    soup = BeautifulSoup(r.text, "html.parser")

    files_out = []
    folders_out = []
    seen = set()

    for entry in soup.select(".flip-entry"):
        eid = (entry.get("id") or "").replace("entry-", "").strip()
        title_el = entry.select_one(".flip-entry-title")
        link_el = entry.select_one("a")
        name = title_el.get_text(strip=True) if title_el else ""
        href = link_el.get("href", "") if link_el else ""
        if not eid and href:
            eid = extract_folder_id(href)
        if not eid or eid in seen:
            continue
        seen.add(eid)
        if "/folders/" in href:
            folders_out.append((eid, name))
        else:
            files_out.append((eid, name))

    if not files_out and not folders_out:
        for a in soup.find_all("a", href=True):
            href = a["href"]
            name = a.get_text(strip=True)
            fid = extract_folder_id(href)
            if not fid or fid == folder_id or fid in seen or not name:
                continue
            seen.add(fid)
            if "/folders/" in href:
                folders_out.append((fid, name))
            elif "/file/d/" in href:
                files_out.append((fid, name))

    return files_out, folders_out


def list_folder_auto(folder_id: str, api_key: str) -> tuple[list, list]:
    sess = get_session()
    if api_key:
        return list_folder_api(sess, folder_id, api_key)
    return list_folder_public_embed(sess, folder_id)


def process_single_file(task: tuple[str, str, str | None], dest_dir: str, api_key: str) -> dict:
    file_id, raw_name, sender_hint = task
    fname = clean_filename(raw_name)
    ext = os.path.splitext(fname)[1].lower()

    # Allow images, PDFs, _chat.txt, .zip, and extensionless uploads (sniffed via magic bytes)
    if ext != "" and ext not in IMAGE_EXTS and ext not in {".pdf", ".txt", ".zip"}:
        return {}

    try:
        content = download_drive_file(get_session(), file_id, api_key)
    except Exception:
        if ext == ".pdf":
            return {"skipped_pdf": {"orig_name": fname, "sender_hint": sender_hint}}
        return {}

    out_files = []
    skipped_pdfs = []
    chat_txt_path = None

    if ext == ".pdf" or (ext == "" and content.startswith(b"%PDF")):
        try:
            out_files.extend(render_pdf_bytes_to_jpegs(content, dest_dir, fname, sender_hint))
        except Exception:
            skipped_pdfs.append({"orig_name": fname, "sender_hint": sender_hint})
    elif ext == ".txt" and "chat" in fname.lower():
        p = os.path.join(dest_dir, f"{uuid.uuid4().hex}.txt")
        with open(p, "wb") as fh:
            fh.write(content)
        chat_txt_path = p
    elif ext == ".zip":
        zp = os.path.join(dest_dir, f"{uuid.uuid4().hex}.zip")
        with open(zp, "wb") as fh:
            fh.write(content)
        try:
            with zipfile.ZipFile(zp, "r") as z:
                for zi in z.infolist():
                    if zi.is_dir():
                        continue
                    zbase = clean_filename(zi.filename)
                    zext = os.path.splitext(zbase)[1].lower()
                    zbytes = z.read(zi.filename)
                    if zext == ".pdf" or (zext == "" and zbytes.startswith(b"%PDF")):
                        try:
                            out_files.extend(render_pdf_bytes_to_jpegs(zbytes, dest_dir, zbase, sender_hint))
                        except Exception:
                            skipped_pdfs.append({"orig_name": zbase, "sender_hint": sender_hint})
                    elif zext == ".txt" and "chat" in zbase.lower():
                        cp = os.path.join(dest_dir, f"{uuid.uuid4().hex}.txt")
                        with open(cp, "wb") as cf:
                            cf.write(zbytes)
                        chat_txt_path = cp
                    elif (zext in IMAGE_EXTS or zext == "") and detect_image_ext(zbytes):
                        img_ext = zext if zext in IMAGE_EXTS else detect_image_ext(zbytes)
                        ip = os.path.join(dest_dir, f"{uuid.uuid4().hex}{img_ext}")
                        with open(ip, "wb") as imf:
                            imf.write(zbytes)
                        out_files.append({
                            "path": ip,
                            "orig_name": zbase,
                            "sender_hint": sender_hint,
                        })
        except Exception:
            pass
    elif (ext in IMAGE_EXTS or ext == "") and detect_image_ext(content):
        img_ext = ext if ext in IMAGE_EXTS else detect_image_ext(content)
        ip = os.path.join(dest_dir, f"{uuid.uuid4().hex}{img_ext}")
        with open(ip, "wb") as imf:
            imf.write(content)
        out_files.append({
            "path": ip,
            "orig_name": fname,
            "sender_hint": sender_hint,
        })

    return {"files": out_files, "skipped_pdfs": skipped_pdfs, "chat_txt_path": chat_txt_path}


def main():
    if len(sys.argv) < 3:
        print(json.dumps({"ok": False, "error": "Usage: sync_gdrive.py <folder_url_or_id> <dest_dir>"}))
        sys.exit(1)

    folder_input = sys.argv[1]
    dest_dir = sys.argv[2]
    api_key = os.environ.get("GDRIVE_API_KEY", "").strip()

    folder_id = extract_folder_id(folder_input)
    if not folder_id:
        print(json.dumps({"ok": False, "error": "Link atau ID folder Google Drive tidak valid."}))
        sys.exit(1)

    os.makedirs(dest_dir, exist_ok=True)

    file_tasks = []
    visited_folders = {folder_id}

    try:
        current_level = [(folder_id, None)]
        for depth in range(3):
            if not current_level:
                break
            next_level = []
            with ThreadPoolExecutor(max_workers=10) as ex:
                fut_map = {
                    ex.submit(list_folder_auto, fid, api_key): (fid, shint)
                    for fid, shint in current_level
                }
                for fut in as_completed(fut_map):
                    fid, shint = fut_map[fut]
                    files, subfolders = fut.result()
                    for file_id, fname in files:
                        file_tasks.append((file_id, fname, shint))
                    if depth < 2:
                        for sub_id, sub_name in subfolders:
                            if sub_id not in visited_folders:
                                visited_folders.add(sub_id)
                                next_level.append((sub_id, sub_name))
            current_level = next_level

        downloaded_files = []
        skipped_pdfs = []
        chat_txt_path = None

        with ThreadPoolExecutor(max_workers=10) as ex:
            for res in ex.map(lambda t: process_single_file(t, dest_dir, api_key), file_tasks):
                if not res:
                    continue
                if "skipped_pdf" in res:
                    skipped_pdfs.append(res["skipped_pdf"])
                if res.get("skipped_pdfs"):
                    skipped_pdfs.extend(res["skipped_pdfs"])
                if res.get("files"):
                    downloaded_files.extend(res["files"])
                if res.get("chat_txt_path"):
                    chat_txt_path = res["chat_txt_path"]

        print(json.dumps({
            "ok": True,
            "folder_id": folder_id,
            "files": downloaded_files,
            "skipped_pdfs": skipped_pdfs,
            "chat_txt_path": chat_txt_path,
        }, ensure_ascii=False))
    except PermissionError as pe:
        print(json.dumps({"ok": False, "error": str(pe)}, ensure_ascii=False))
        sys.exit(1)
    except Exception as exc:
        print(json.dumps({"ok": False, "error": f"Gagal mengambil folder GDrive: {exc}"}, ensure_ascii=False))
        sys.exit(1)


if __name__ == "__main__":
    main()
