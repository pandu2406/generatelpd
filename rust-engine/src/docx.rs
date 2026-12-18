use image::GenericImageView;
use regex::Regex;
use serde::Deserialize;
use std::collections::HashMap;
use std::fs::File;
use std::io::{Cursor, Read, Write};
use std::path::Path;
use zip::{ZipArchive, ZipWriter};

#[derive(Debug, Deserialize)]
pub struct DocxPayload {
    pub tanggal_laporan: String,
    pub nama: String,
    pub label_identitas: String,
    pub nilai_identitas: String,
    pub label_identitas_ttd: String,
    pub jabatan: String,
    pub unit_kerja: String,
    pub no_st: String,
    pub tanggal_st: String,
    pub tanggal_tugas: String,
    pub tujuan_tugas: String,
    pub tujuan_ringkas: Option<String>,
    pub pembebanan: String,
    pub hari_tanggal: String,
    pub waktu_berangkat: String,
    pub waktu_lapor: String,
    pub waktu_kegiatan: String,
    pub waktu_kembali: String,
    pub desa: String,
    pub kecamatan: String,
    pub resume_paragraf: String,
    pub kendala_paragraf: String,
    pub photo_path: Option<String>,
}

fn xml_escape(s: &str) -> String {
    s.replace('&', "&amp;")
        .replace('<', "&lt;")
        .replace('>', "&gt;")
        .replace('"', "&quot;")
        .replace('\'', "&apos;")
}

/// Auto-crops wide solid white borders (e.g. half-white collages) and scales cleanly for Word Page 2.
fn prepare_photo_png(photo_path: &Path) -> Result<(Vec<u8>, i64, i64), String> {
    let img = image::open(photo_path).map_err(|e| format!("Failed to open photo: {e}"))?;
    let rgb = img.to_rgb8();
    let (w, h) = rgb.dimensions();

    // Detect if left/right/top/bottom has pure-white padding columns/rows (>= 98% near-white)
    let mut min_x = 0u32;
    while min_x < w.saturating_sub(50) {
        let non_white = (0..h)
            .filter(|&y| {
                let p = rgb.get_pixel(min_x, y);
                p[0] < 245 || p[1] < 245 || p[2] < 245
            })
            .count();
        if (non_white as f32 / h as f32) > 0.03 {
            break;
        }
        min_x += 1;
    }

    let mut max_x = w.saturating_sub(1);
    while max_x > min_x + 50 {
        let non_white = (0..h)
            .filter(|&y| {
                let p = rgb.get_pixel(max_x, y);
                p[0] < 245 || p[1] < 245 || p[2] < 245
            })
            .count();
        if (non_white as f32 / h as f32) > 0.03 {
            break;
        }
        max_x -= 1;
    }

    let cw_span = max_x - min_x + 1;
    let mut min_y = 0u32;
    while min_y < h.saturating_sub(50) {
        let non_white = (min_x..=max_x)
            .filter(|&x| {
                let p = rgb.get_pixel(x, min_y);
                p[0] < 245 || p[1] < 245 || p[2] < 245
            })
            .count();
        if (non_white as f32 / cw_span as f32) > 0.03 {
            break;
        }
        min_y += 1;
    }

    let mut max_y = h.saturating_sub(1);
    while max_y > min_y + 50 {
        let non_white = (min_x..=max_x)
            .filter(|&x| {
                let p = rgb.get_pixel(x, max_y);
                p[0] < 245 || p[1] < 245 || p[2] < 245
            })
            .count();
        if (non_white as f32 / cw_span as f32) > 0.03 {
            break;
        }
        max_y -= 1;
    }

    let cropped = if min_x > 10 || (w - 1 - max_x) > 10 || min_y > 10 || (h - 1 - max_y) > 10 {
        img.crop_imm(min_x, min_y, cw_span, max_y - min_y + 1)
    } else {
        img
    };

    // Resize if overly huge so DOCX stays compact (< ~500 KB)
    let (cw, ch) = cropped.dimensions();
    let max_dim = cw.max(ch);
    let final_img = if max_dim > 1400 {
        let scale = 1400.0 / max_dim as f32;
        cropped.resize(
            (cw as f32 * scale) as u32,
            (ch as f32 * scale) as u32,
            image::imageops::FilterType::Lanczos3,
        )
    } else {
        cropped
    };

    let (fw, fh) = final_img.dimensions();
    let mut png_bytes = Cursor::new(Vec::new());
    final_img
        .write_to(&mut png_bytes, image::ImageFormat::Png)
        .map_err(|e| format!("Failed encoding PNG: {e}"))?;

    // Compute Word EMU dimensions (max width 4_600_000 EMU ~12.8cm, max height 3_900_000 EMU ~10.8cm)
    let max_w_emu = 4_600_000.0_f64;
    let max_h_emu = 3_900_000.0_f64;
    let ratio = fw as f64 / fh.max(1) as f64;

    let (cx, cy) = if max_w_emu / ratio <= max_h_emu {
        (max_w_emu as i64, (max_w_emu / ratio) as i64)
    } else {
        ((max_h_emu * ratio) as i64, max_h_emu as i64)
    };

    Ok((png_bytes.into_inner(), cx, cy))
}

pub fn generate_docx(template_path: &Path, payload: &DocxPayload, output_path: &Path) -> Result<(), String> {
    let tpl_file = File::open(template_path).map_err(|e| format!("Cannot open template: {e}"))?;
    let mut archive = ZipArchive::new(tpl_file).map_err(|e| format!("Invalid template zip: {e}"))?;

    if let Some(parent) = output_path.parent() {
        std::fs::create_dir_all(parent).map_err(|e| e.to_string())?;
    }
    let out_file = File::create(output_path).map_err(|e| format!("Cannot create output: {e}"))?;
    let mut writer = ZipWriter::new(out_file);

    let mut replacements: HashMap<&str, String> = HashMap::new();
    replacements.insert("{{TANGGAL_LAPORAN}}", xml_escape(&payload.tanggal_laporan));
    replacements.insert("{{NAMA}}", xml_escape(&payload.nama));
    replacements.insert("{{LABEL_IDENTITAS}}", xml_escape(&payload.label_identitas));
    replacements.insert("{{NILAI_IDENTITAS}}", xml_escape(&payload.nilai_identitas));
    replacements.insert("{{LABEL_IDENTITAS_TTD}}", xml_escape(&payload.label_identitas_ttd));
    replacements.insert("{{JABATAN}}", xml_escape(&payload.jabatan));
    replacements.insert("{{UNIT_KERJA}}", xml_escape(&payload.unit_kerja));
    replacements.insert("{{NO_ST}}", xml_escape(&payload.no_st));
    replacements.insert("{{TANGGAL_ST}}", xml_escape(&payload.tanggal_st));
    replacements.insert("{{TANGGAL_TUGAS}}", xml_escape(&payload.tanggal_tugas));
    replacements.insert("{{TUJUAN_TUGAS}}", xml_escape(&payload.tujuan_tugas));
    let ringkas = payload
        .tujuan_ringkas
        .as_deref()
        .unwrap_or(&payload.tujuan_tugas);
    replacements.insert("{{TUJUAN_RINGKAS}}", xml_escape(ringkas));
    replacements.insert("{{PEMBEBANAN}}", xml_escape(&payload.pembebanan));
    replacements.insert("{{HARI_TANGGAL}}", xml_escape(&payload.hari_tanggal));
    replacements.insert("{{WAKTU_BERANGKAT}}", xml_escape(&payload.waktu_berangkat));
    replacements.insert("{{WAKTU_LAPOR}}", xml_escape(&payload.waktu_lapor));
    replacements.insert("{{WAKTU_KEGIATAN}}", xml_escape(&payload.waktu_kegiatan));
    replacements.insert("{{WAKTU_KEMBALI}}", xml_escape(&payload.waktu_kembali));
    replacements.insert("{{DESA}}", xml_escape(&payload.desa));
    replacements.insert("{{KECAMATAN}}", xml_escape(&payload.kecamatan));
    replacements.insert("{{RESUME_PARAGRAF}}", xml_escape(&payload.resume_paragraf));
    replacements.insert("{{KENDALA_PARAGRAF}}", xml_escape(&payload.kendala_paragraf));

    let photo_data = if let Some(ref p) = payload.photo_path {
        let p_path = Path::new(p);
        if p_path.exists() {
            Some(prepare_photo_png(p_path)?)
        } else {
            None
        }
    } else {
        None
    };

    for i in 0..archive.len() {
        let mut entry = archive.by_index(i).map_err(|e| e.to_string())?;
        let name = entry.name().to_string();
        let options = zip::write::SimpleFileOptions::default()
            .compression_method(entry.compression());

        let mut buf = Vec::new();
        entry.read_to_end(&mut buf).map_err(|e| e.to_string())?;

        if name == "word/document.xml" {
            let mut xml = String::from_utf8(buf).map_err(|e| e.to_string())?;
            for (k, v) in &replacements {
                xml = xml.replace(k, v);
            }
            if let Some((_, cx, cy)) = photo_data {
                // Update rId8 extent dimensions & remove old left-crop srcRect
                let re_ext = Regex::new(r#"cx="2272030"\s+cy="4053205""#).unwrap();
                xml = re_ext
                    .replace_all(&xml, format!(r#"cx="{cx}" cy="{cy}""#).as_str())
                    .to_string();
                let re_crop = Regex::new(r#"<a:srcRect[^>]*/>"#).unwrap();
                xml = re_crop.replace_all(&xml, "<a:srcRect/>").to_string();
            }
            writer.start_file(&name, options).map_err(|e| e.to_string())?;
            writer.write_all(xml.as_bytes()).map_err(|e| e.to_string())?;
        } else if name == "word/media/image2.png" {
            if let Some((ref png_bytes, _, _)) = photo_data {
                writer.start_file(&name, options).map_err(|e| e.to_string())?;
                writer.write_all(png_bytes).map_err(|e| e.to_string())?;
            } else {
                writer.start_file(&name, options).map_err(|e| e.to_string())?;
                writer.write_all(&buf).map_err(|e| e.to_string())?;
            }
        } else {
            writer.start_file(&name, options).map_err(|e| e.to_string())?;
            writer.write_all(&buf).map_err(|e| e.to_string())?;
        }
    }

    writer.finish().map_err(|e| e.to_string())?;
    Ok(())
}
