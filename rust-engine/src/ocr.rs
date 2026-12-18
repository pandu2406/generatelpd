use image::{DynamicImage, GenericImageView, ImageFormat};
use regex::Regex;
use serde::Serialize;
use std::path::Path;
use std::process::Command;

#[derive(Debug, Serialize, Default)]
pub struct ParsedWatermark {
    pub app_detected: Option<String>,
    pub date: Option<String>,
    pub time: Option<String>,
    pub lat: Option<f64>,
    pub lon: Option<f64>,
    pub location_hint: Option<String>,
    pub notes: Option<String>,
    pub raw_ocr: String,
}

#[derive(Debug, Serialize, Default)]
pub struct ParsedVisum {
    pub detected_dates: Vec<String>,
    pub primary_date: Option<String>,
    pub time: Option<String>,
    pub lat: Option<f64>,
    pub lon: Option<f64>,
    pub location_hint: Option<String>,
    pub app_detected: Option<String>,
    pub notes: Option<String>,
    pub desa_hints: Vec<String>,
    pub raw_ocr: String,
}

pub fn resolve_tesseract_bin(custom: Option<&str>) -> String {
    if let Some(p) = custom {
        if !p.trim().is_empty() && Path::new(p).exists() {
            return p.to_string();
        }
    }
    let candidates = [
        r"C:\Program Files\Tesseract-OCR\tesseract.exe",
        r"C:\Program Files (x86)\Tesseract-OCR\tesseract.exe",
        "tesseract",
    ];
    for c in candidates {
        if c == "tesseract" || Path::new(c).exists() {
            return c.to_string();
        }
    }
    "tesseract".to_string()
}

pub fn run_tesseract(bin: &str, img_path: &Path, psm: &str) -> Result<String, String> {
    let output = Command::new(bin)
        .arg(img_path)
        .arg("stdout")
        .arg("--psm")
        .arg(psm)
        .arg("-l")
        .arg("ind+eng")
        .output();

    let out = match output {
        Ok(o) if o.status.success() => o,
        _ => Command::new(bin)
            .arg(img_path)
            .arg("stdout")
            .arg("--psm")
            .arg(psm)
            .arg("-l")
            .arg("eng")
            .output()
            .map_err(|e| format!("Failed to execute tesseract: {e}"))?,
    };

    Ok(String::from_utf8_lossy(&out.stdout).to_string())
}

pub fn run_tesseract_clock(bin: &str, img_path: &Path, whitelist: Option<&str>, psm: &str) -> Result<String, String> {
    let mut cmd = Command::new(bin);
    cmd.arg(img_path)
        .arg("stdout")
        .arg("--psm")
        .arg(psm)
        .arg("-l")
        .arg("eng");
    if let Some(wl) = whitelist {
        cmd.arg("-c").arg(format!("tessedit_char_whitelist={wl}"));
    }
    let out = cmd
        .output()
        .map_err(|e| format!("Failed to execute tesseract: {e}"))?;

    Ok(String::from_utf8_lossy(&out.stdout).to_string())
}

fn pad_white_gray(img: &image::GrayImage, border: u32) -> image::GrayImage {
    let (w, h) = img.dimensions();
    let mut out = image::GrayImage::from_pixel(w + border * 2, h + border * 2, image::Luma([255]));
    image::imageops::overlay(&mut out, img, border as i64, border as i64);
    out
}

fn normalize_clock_chars(raw: &str) -> String {
    raw.chars()
        .map(|c| match c {
            'I' | 'l' | '|' | ']' | '[' | '!' => '1',
            'O' | 'o' => '0',
            'S' | 's' => '5',
            '-' | '~' => ':',
            _ => c,
        })
        .collect()
}

fn parse_clock_candidate(raw: &str, allow_compact: bool) -> Option<String> {
    let re_strict = Regex::new(r"\b([01]?\d|2[0-3])\s*[:.]\s*([0-5]\d)\b").unwrap();
    if let Some(cap) = re_strict.captures(raw) {
        let hh: u32 = cap[1].parse().unwrap_or(0);
        let mm: u32 = cap[2].parse().unwrap_or(0);
        return Some(format!("{hh:02}:{mm:02}"));
    }

    let norm = normalize_clock_chars(raw);
    if let Some(cap) = re_strict.captures(&norm) {
        let hh: u32 = cap[1].parse().unwrap_or(0);
        let mm: u32 = cap[2].parse().unwrap_or(0);
        return Some(format!("{hh:02}:{mm:02}"));
    }

    if allow_compact {
        let digits: String = norm.chars().filter(|c| c.is_ascii_digit()).collect();
        if digits.len() == 4 {
            let hh: u32 = digits[0..2].parse().unwrap_or(99);
            let mm: u32 = digits[2..4].parse().unwrap_or(99);
            if hh <= 23 && mm <= 59 {
                return Some(format!("{hh:02}:{mm:02}"));
            }
        }
    }
    None
}

/// Crop solid white padding borders (top/bottom/left/right) if present (e.g., collage/Canva exports).
fn trim_white_side_padding(img: &DynamicImage) -> DynamicImage {
    let rgb = img.to_rgb8();
    let (w, h) = rgb.dimensions();
    let is_non_white = |p: &image::Rgb<u8>| p[0] < 245 || p[1] < 245 || p[2] < 245;

    let mut min_x = 0u32;
    while min_x < w.saturating_sub(50) {
        let non_white = (0..h).filter(|&y| is_non_white(rgb.get_pixel(min_x, y))).count();
        if (non_white as f32 / h as f32) > 0.03 {
            break;
        }
        min_x += 1;
    }
    let mut max_x = w.saturating_sub(1);
    while max_x > min_x + 50 {
        let non_white = (0..h).filter(|&y| is_non_white(rgb.get_pixel(max_x, y))).count();
        if (non_white as f32 / h as f32) > 0.03 {
            break;
        }
        max_x -= 1;
    }

    let cw = max_x - min_x + 1;
    let mut min_y = 0u32;
    while min_y < h.saturating_sub(50) {
        let non_white = (min_x..=max_x).filter(|&x| is_non_white(rgb.get_pixel(x, min_y))).count();
        if (non_white as f32 / cw as f32) > 0.03 {
            break;
        }
        min_y += 1;
    }
    let mut max_y = h.saturating_sub(1);
    while max_y > min_y + 50 {
        let non_white = (min_x..=max_x).filter(|&x| is_non_white(rgb.get_pixel(x, max_y))).count();
        if (non_white as f32 / cw as f32) > 0.03 {
            break;
        }
        max_y -= 1;
    }

    if min_x > 10 || (w - 1 - max_x) > 10 || min_y > 10 || (h - 1 - max_y) > 10 {
        img.crop_imm(min_x, min_y, cw, max_y - min_y + 1)
    } else {
        img.clone()
    }
}

/// Dedicated OCR on the large Timemark clock region (works across landscape & portrait, and handles thin '11:11' digits).
fn ocr_timemark_clock(bin: &str, trimmed: &DynamicImage, dir: &Path) -> Option<String> {
    let (w, h) = trimmed.dimensions();
    let windows: Vec<(u32, u32, u32, u32)> = if w > h {
        vec![
            (0, (h as f32 * 0.56) as u32, (w as f32 * 0.15) as u32, (h as f32 * 0.18) as u32),
            (0, (h as f32 * 0.50) as u32, (w as f32 * 0.14) as u32, (h as f32 * 0.18) as u32),
        ]
    } else {
        vec![
            (0, (h as f32 * 0.77) as u32, (w as f32 * 0.36) as u32, (h as f32 * 0.13) as u32),
            (0, (h as f32 * 0.72) as u32, (w as f32 * 0.36) as u32, (h as f32 * 0.15) as u32),
        ]
    };

    let mut fallback_candidates: Vec<String> = Vec::new();

    for (wi, (cx, cy, cw, ch)) in windows.iter().enumerate() {
        let clock = trimmed.crop_imm(*cx, *cy, (*cw).max(1), (*ch).max(1));
        let rgb = clock.to_rgb8();
        let (rw, rh) = rgb.dimensions();

        let mut white_mask = image::GrayImage::new(rw, rh);
        for (x, y, px) in rgb.enumerate_pixels() {
            let min_ch = px[0].min(px[1]).min(px[2]);
            let max_ch = px[0].max(px[1]).max(px[2]);
            let is_white = min_ch >= 200 && (max_ch - min_ch) <= 45;
            white_mask.put_pixel(x, y, image::Luma([if is_white { 0 } else { 255 }]));
        }
        let p_white = dir.join(format!("clk_w_{wi}.png"));
        let _ = DynamicImage::ImageLuma8(pad_white_gray(&white_mask, 14))
            .save_with_format(&p_white, ImageFormat::Png);

        let p_orig = dir.join(format!("clk_o_{wi}.png"));
        let _ = clock.save_with_format(&p_orig, ImageFormat::Png);

        // Pass A: strict HH:MM with colon (prefer daytime 2-digit hours 06..22; demote 00..05 in case leading '1' was dropped like 11:11 -> 1:11)
        for p in [&p_white, &p_orig] {
            if let Ok(txt) = run_tesseract_clock(bin, p, Some("0123456789:."), "7") {
                if let Some(t) = parse_clock_candidate(&txt, false) {
                    let hh: u32 = t[0..2].parse().unwrap_or(0);
                    if (6..=22).contains(&hh) {
                        return Some(t);
                    }
                    fallback_candidates.push(t);
                }
            }
        }

        // Pass B: permissive whitelist / no whitelist for condensed '11:11' (reads as Il-I] / IIIT / IlIl)
        for wl in [None, Some("0123456789:.|Il")] {
            if let Ok(txt) = run_tesseract_clock(bin, &p_white, wl, "7") {
                if let Some(t) = parse_clock_candidate(&txt, true) {
                    let hh: u32 = t[0..2].parse().unwrap_or(0);
                    if (6..=22).contains(&hh) {
                        return Some(t);
                    }
                    fallback_candidates.push(t);
                }
            }
        }
    }

    fallback_candidates.into_iter().next()
}

/// Preprocess bottom regions for watermark OCR (handles both landscape upper-date/desa and lower coordinate strip).
pub fn ocr_geotag_watermark(bin: &str, img: &DynamicImage) -> Result<(String, Option<String>), String> {
    let trimmed = trim_white_side_padding(img);
    let (w, h) = trimmed.dimensions();
    let dir = tempfile::tempdir().map_err(|e| e.to_string())?;

    let clock_time = ocr_timemark_clock(bin, &trimmed, dir.path());
    let mut texts = Vec::new();

    // Pass 1: Bottom 48% (0.52*h..1.0*h) — focus on left 58% width for landscape Timemark so faces/trees on right don't add OCR junk
    let scale = if w > 2400 { 1u32 } else { 2u32 };
    let y48 = (h as f32 * 0.52) as u32;
    let h48 = h.saturating_sub(y48).max(1);
    let w_left = if w > h { (w as f32 * 0.58) as u32 } else { w };
    let crop48 = trimmed.crop_imm(0, y48, w_left.max(1), h48);
    let up48 = if scale > 1 {
        crop48.resize(w_left.max(1) * scale, h48 * scale, image::imageops::FilterType::Lanczos3)
    } else {
        crop48
    };

    let p48_color = dir.path().join("b48_color.png");
    up48.save_with_format(&p48_color, ImageFormat::Png).map_err(|e| e.to_string())?;
    let mut g48 = up48.to_luma8();
    for px in g48.pixels_mut() {
        px[0] = if px[0] >= 220 { 0 } else { 255 };
    }
    let p48_g = dir.path().join("b48_g220.png");
    DynamicImage::ImageLuma8(g48).save_with_format(&p48_g, ImageFormat::Png).map_err(|e| e.to_string())?;

    // Pass 2: Tighter bottom 28% (0.72*h..1.0*h) for crystal-clear Coordinate & App watermark line
    let y28 = (h as f32 * 0.72) as u32;
    let h28 = h.saturating_sub(y28).max(1);
    let crop28 = trimmed.crop_imm(0, y28, w, h28);
    let up28 = if scale > 1 {
        crop28.resize(w * scale, h28 * scale, image::imageops::FilterType::Lanczos3)
    } else {
        crop28
    };
    let mut g28 = up28.to_luma8();
    for px in g28.pixels_mut() {
        px[0] = if px[0] >= 225 { 0 } else { 255 };
    }
    let p28_g = dir.path().join("b28_g225.png");
    DynamicImage::ImageLuma8(g28).save_with_format(&p28_g, ImageFormat::Png).map_err(|e| e.to_string())?;
    let p28_color = dir.path().join("b28_color.png");
    up28.save_with_format(&p28_color, ImageFormat::Png).map_err(|e| e.to_string())?;

    for p in [&p48_g, &p48_color, &p28_g, &p28_color] {
        if let Ok(t) = run_tesseract(bin, p, "6") {
            if !t.trim().is_empty() {
                texts.push(t);
            }
        }
    }

    // Pass 3: Bottom-right 45% width for Open Camera / Timestamp Camera right-aligned DMS watermarks
    if w > h {
        let xr = (w as f32 * 0.45) as u32;
        let wr = w.saturating_sub(xr).max(1);
        let y30 = (h as f32 * 0.65) as u32;
        let h30 = h.saturating_sub(y30).max(1);
        let up_r = trimmed
            .crop_imm(xr, y30, wr, h30)
            .resize(wr * 2, h30 * 2, image::imageops::FilterType::Lanczos3);
        let mut gr = up_r.to_luma8();
        for px in gr.pixels_mut() {
            px[0] = if px[0] >= 220 { 0 } else { 255 };
        }
        let pr_g = dir.path().join("br_g220.png");
        let _ = DynamicImage::ImageLuma8(gr).save_with_format(&pr_g, ImageFormat::Png);
        if let Ok(tr) = run_tesseract(bin, &pr_g, "6") {
            if !tr.trim().is_empty() {
                texts.push(tr);
            }
        }
    }

    if texts.is_empty() {
        let p_full = dir.path().join("full.png");
        trimmed.save_with_format(&p_full, ImageFormat::Png).map_err(|e| e.to_string())?;
        if let Ok(t3) = run_tesseract(bin, &p_full, "11") {
            texts.push(t3);
        }
    }

    Ok((texts.join("\n---\n"), clock_time))
}

pub fn ocr_visum_document(bin: &str, img: &DynamicImage) -> Result<String, String> {
    let (w, h) = img.dimensions();
    let dir = tempfile::tempdir().map_err(|e| e.to_string())?;

    // Resize so long side is ~2000px for optimal Tesseract accuracy on paper scans/photos
    let max_side = w.max(h);
    let processed = if max_side < 1400 {
        img.resize(w * 2, h * 2, image::imageops::FilterType::Lanczos3)
    } else if max_side > 2600 {
        let scale = 2200.0 / max_side as f32;
        img.resize(
            (w as f32 * scale) as u32,
            (h as f32 * scale) as u32,
            image::imageops::FilterType::Lanczos3,
        )
    } else {
        img.clone()
    };

    let p_gray = dir.path().join("visum_gray.png");
    DynamicImage::ImageLuma8(processed.to_luma8())
        .save_with_format(&p_gray, ImageFormat::Png)
        .map_err(|e| e.to_string())?;

    let t6 = run_tesseract(bin, &p_gray, "6").unwrap_or_default();
    let t3 = run_tesseract(bin, &p_gray, "3").unwrap_or_default();
    if t3.trim().len() > t6.trim().len() {
        Ok(format!("{t3}\n---\n{t6}"))
    } else {
        Ok(t6)
    }
}

fn month_to_num(m: &str) -> Option<u32> {
    match m.to_lowercase().trim_matches('.') {
        "jan" | "januari" | "january" => Some(1),
        "feb" | "februari" | "february" | "peb" => Some(2),
        "mar" | "maret" | "march" => Some(3),
        "apr" | "april" => Some(4),
        "mei" | "may" => Some(5),
        "jun" | "juni" | "june" => Some(6),
        "jul" | "juli" | "july" => Some(7),
        "agu" | "agustus" | "agt" | "aug" | "august" => Some(8),
        "sep" | "sept" | "september" => Some(9),
        "okt" | "oktober" | "oct" | "october" => Some(10),
        "nov" | "november" | "nop" | "nopember" => Some(11),
        "des" | "desember" | "dec" | "december" => Some(12),
        _ => None,
    }
}

pub fn extract_all_dates(text: &str) -> Vec<String> {
    let mut results = Vec::new();

    // Pattern 1: DD Month YYYY (Indonesian & English)
    let re_named = Regex::new(
        r"(?i)\b(\d{1,2})\s+(jan(?:uari|uary)?|feb(?:ruari|ruary)?|peb|mar(?:et|ch)?|apr(?:il)?|mei|may|jun(?:i|e)?|jul(?:i|y)?|agu(?:stus)?|agt|aug(?:ust)?|sep(?:t(?:ember)?)?|okt(?:ober)?|oct(?:ober)?|nov(?:ember)?|nop(?:ember)?|des(?:ember)?|dec(?:ember)?)\.?\s+(20\d{2})\b"
    ).unwrap();
    for cap in re_named.captures_iter(text) {
        if let (Ok(d), Some(m), Ok(y)) = (
            cap[1].parse::<u32>(),
            month_to_num(&cap[2]),
            cap[3].parse::<u32>(),
        ) {
            if (1..=31).contains(&d) {
                let iso = format!("{y:04}-{m:02}-{d:02}");
                if !results.contains(&iso) {
                    results.push(iso);
                }
            }
        }
    }

    // Pattern 2: YYYY-MM-DD or YYYY/MM/DD
    let re_iso = Regex::new(r"\b(20\d{2})[-/](\d{1,2})[-/](\d{1,2})\b").unwrap();
    for cap in re_iso.captures_iter(text) {
        if let (Ok(y), Ok(m), Ok(d)) = (
            cap[1].parse::<u32>(),
            cap[2].parse::<u32>(),
            cap[3].parse::<u32>(),
        ) {
            if (1..=12).contains(&m) && (1..=31).contains(&d) {
                let iso = format!("{y:04}-{m:02}-{d:02}");
                if !results.contains(&iso) {
                    results.push(iso);
                }
            }
        }
    }

    // Pattern 3: DD/MM/YYYY or DD-MM-YYYY or DD.MM.YYYY
    let re_dmy = Regex::new(r"\b(\d{1,2})[/\-.](\d{1,2})[/\-.](20\d{2})\b").unwrap();
    for cap in re_dmy.captures_iter(text) {
        if let (Ok(d), Ok(m), Ok(y)) = (
            cap[1].parse::<u32>(),
            cap[2].parse::<u32>(),
            cap[3].parse::<u32>(),
        ) {
            if (1..=12).contains(&m) && (1..=31).contains(&d) {
                let iso = format!("{y:04}-{m:02}-{d:02}");
                if !results.contains(&iso) {
                    results.push(iso);
                }
            }
        }
    }

    results
}

pub fn parse_geotag_text(raw: &str) -> ParsedWatermark {
    let mut out = ParsedWatermark {
        raw_ocr: raw.to_string(),
        ..Default::default()
    };

    let lower = raw.to_lowercase();
    if lower.contains("timemark") {
        out.app_detected = Some("Timemark".to_string());
    } else if lower.contains("gps map camera") {
        out.app_detected = Some("GPS Map Camera".to_string());
    } else if lower.contains("timestamp") {
        out.app_detected = Some("Timestamp Camera".to_string());
    } else if lower.contains("wib") || lower.contains("kabupaten") || lower.contains("jambi") {
        out.app_detected = Some("GPS / Open Camera".to_string());
    }

    let dates = extract_all_dates(raw);
    out.date = dates.into_iter().next();

    // Time HH:MM:SS or HH:MM (covers Timemark, Open Camera 'at 16:31:16', GPS Map Camera '09:58:11 WIB')
    let re_hms = Regex::new(r"(?i)(?:at\s+)?\b([01]?\d|2[0-3])[:.]([0-5]\d)[:.]([0-5]\d)\b").unwrap();
    let re_time = Regex::new(r"\b([01]?\d|2[0-3])[:.]([0-5]\d)\b").unwrap();
    if let Some(cap) = re_hms.captures(raw) {
        let h: u32 = cap[1].parse().unwrap_or(0);
        let m: u32 = cap[2].parse().unwrap_or(0);
        out.time = Some(format!("{h:02}:{m:02}"));
    } else if let Some(cap) = re_time.captures(raw) {
        let h: u32 = cap[1].parse().unwrap_or(0);
        let m: u32 = cap[2].parse().unwrap_or(0);
        out.time = Some(format!("{h:02}:{m:02}"));
    } else {
        let re_time_loose = Regex::new(
            r#"(?i)\b([01]?\d|2[0-3])\s*["'|:\.\s]{1,3}\s*([0-5]\d)\s+\d{1,2}\s+(?:jan|feb|mar|apr|mei|may|jun|jul|agu|aug|sep|okt|oct|nov|des|dec)"#
        ).unwrap();
        if let Some(cap) = re_time_loose.captures(raw) {
            let h: u32 = cap[1].parse().unwrap_or(0);
            let m: u32 = cap[2].parse().unwrap_or(0);
            out.time = Some(format!("{h:02}:{m:02}"));
        }
    }

    // Coordinates Priority 1: Decimal hemisphere "1.582970°S, 102.958368°E"
    let re_hem = Regex::new(
        r"(?i)(\d{1,2}\.\d{3,})\s*[°o*]?\s*([NS])\s*[,;\s]+\s*(\d{2,3}\.\d{3,})\s*[°o*]?\s*([EW])",
    )
    .unwrap();
    // Coordinates Priority 2: DMS "1°50'23,74028\"S 103°15'42,10\"E" (Open Camera / Timestamp)
    let re_dms = Regex::new(
        r#"(?i)(\d{1,2})\s*[°o*]\s*(\d{1,2})\s*['’]\s*(\d{1,2}(?:[.,]\d+)?)\s*["”']?\s*([NS])\s*[,;\s]+\s*(\d{2,3})\s*[°o*]\s*(\d{1,2})\s*['’]\s*(\d{1,2}(?:[.,]\d+)?)\s*["”']?\s*([EW])"#,
    )
    .unwrap();

    if let Some(cap) = re_hem.captures(raw) {
        if let (Ok(mut lat), Ok(mut lon)) = (cap[1].parse::<f64>(), cap[3].parse::<f64>()) {
            if cap[2].eq_ignore_ascii_case("S") {
                lat = -lat.abs();
            }
            if cap[4].eq_ignore_ascii_case("W") {
                lon = -lon.abs();
            }
            out.lat = Some(lat);
            out.lon = Some(lon);
        }
    } else if let Some(cap) = re_dms.captures(raw) {
        let d_lat: f64 = cap[1].parse().unwrap_or(0.0);
        let m_lat: f64 = cap[2].parse().unwrap_or(0.0);
        let s_lat: f64 = cap[3].replace(',', ".").parse().unwrap_or(0.0);
        let d_lon: f64 = cap[5].parse().unwrap_or(0.0);
        let m_lon: f64 = cap[6].parse().unwrap_or(0.0);
        let s_lon: f64 = cap[7].replace(',', ".").parse().unwrap_or(0.0);
        let mut lat = d_lat + m_lat / 60.0 + s_lat / 3600.0;
        let mut lon = d_lon + m_lon / 60.0 + s_lon / 3600.0;
        if cap[4].eq_ignore_ascii_case("S") {
            lat = -lat.abs();
        }
        if cap[8].eq_ignore_ascii_case("W") {
            lon = -lon.abs();
        }
        if (-90.0..=90.0).contains(&lat) && (-180.0..=180.0).contains(&lon) {
            out.lat = Some((lat * 1_000_000.0).round() / 1_000_000.0);
            out.lon = Some((lon * 1_000_000.0).round() / 1_000_000.0);
        }
    } else {
        // Coordinates Priority 3: Signed decimal fallback "-1.923826, +103.137451"
        let re_dec = Regex::new(r"(-?\d{1,2}\.\d{4,})\s*[,;\s]+\s*\+?(-?\d{2,3}\.\d{4,})").unwrap();
        if let Some(cap) = re_dec.captures(raw) {
            if let (Ok(lat), Ok(lon)) = (cap[1].parse::<f64>(), cap[2].parse::<f64>()) {
                if (-90.0..=90.0).contains(&lat) && (-180.0..=180.0).contains(&lon) {
                    out.lat = Some(lat);
                    out.lon = Some(lon);
                }
            }
        }
    }

    // Extract Notes line (e.g. "Notes: SPDT NTP 2026")
    let re_notes = Regex::new(r"(?im)^notes\s*[:.]\s*(.+)$").unwrap();
    if let Some(cap) = re_notes.captures(raw) {
        let mut n = cap[1].trim().to_string();
        let re_trail = Regex::new(r"(?i)\s*(?:photo by|timemark|[|_~•<>«»]+).*").unwrap();
        n = re_trail.replace(&n, "").trim().to_string();
        if !n.is_empty() {
            out.notes = Some(n);
        }
    }

    // Extract & clean location hint line (pick single cleanest address line without noisy OCR symbols)
    let re_strip = Regex::new(r"[^A-Za-z0-9,.\s\-]").unwrap();
    let re_spaces = Regex::new(r"\s{2,}").unwrap();
    let re_postal_tail = Regex::new(r"(?i)(jambi\s+366\d{2}).*").unwrap();
    let re_junk_tail = Regex::new(r"(?:\s+[a-z]{1,2})+$").unwrap();

    let mut best_line: Option<(i32, String)> = None;
    let lines_vec: Vec<&str> = raw.lines().collect();
    for (idx, line) in lines_vec.iter().enumerate() {
        let orig = line.trim();
        let orig_lower = orig.to_lowercase();
        if orig.len() < 6
            || orig_lower.contains("coordinate")
            || orig_lower.starts_with("notes")
            || orig_lower.contains("photo by")
        {
            continue;
        }
        let looks_like_loc = orig_lower.contains("desa")
            || orig_lower.contains("kec")
            || orig_lower.contains("batang hari")
            || orig_lower.contains("batanghari")
            || orig_lower.contains("regency")
            || orig_lower.contains("jambi")
            || orig.matches(',').count() >= 2;
        if !looks_like_loc {
            continue;
        }

        // If previous line looks like a street line (e.g. "Jl. Lintas Jambi Muara Bungo,"), prepend it cleanly
        let mut combined = orig.to_string();
        if idx > 0 {
            let prev = lines_vec[idx - 1].trim();
            let prev_l = prev.to_lowercase();
            if prev.len() >= 6
                && (prev_l.starts_with("jl") || prev_l.starts_with("jalan") || prev_l.starts_with("lr") || prev_l.starts_with("gang"))
                && !prev_l.contains("coordinate")
            {
                combined = format!("{prev} {orig}");
            }
        }

        let cleaned = re_strip.replace_all(&combined, " ");
        let cleaned = re_postal_tail.replace(&cleaned, "$1");
        let cleaned = re_spaces.replace_all(&cleaned, " ").trim().trim_matches(|c| c == ',' || c == '.' || c == '-').trim().to_string();
        let cleaned = re_junk_tail.replace(&cleaned, "").trim().trim_matches(',').trim().to_string();
        if cleaned.len() < 6 {
            continue;
        }

        // Score preference: has comma-separated parts, mentions Batang Hari / Mersam / Desa, high alphanumeric ratio
        let commas = cleaned.matches(',').count() as i32;
        let alpha_cnt = cleaned.chars().filter(|c| c.is_ascii_alphanumeric()).count() as i32;
        let noise_penalty = (combined.len() as i32 - cleaned.len() as i32).max(0);
        let mut score = commas * 25 + alpha_cnt - noise_penalty * 2;
        let cl = cleaned.to_lowercase();
        if cl.contains("batang hari") || cl.contains("batanghari") {
            score += 40;
        }
        if cl.contains("regency") && commas == 1 {
            score -= 15; // prefer the primary "Desa, Kecamatan, Batang Hari" line over the second "Regency, Jambi" line
        }

        if best_line.as_ref().map(|(s, _)| score > *s).unwrap_or(true) {
            best_line = Some((score, cleaned));
        }
    }

    if let Some((_, best)) = best_line {
        out.location_hint = Some(best);
    }

    out
}

pub fn parse_visum_text(raw: &str, watermark_fallback: Option<&ParsedWatermark>) -> ParsedVisum {
    let mut dates = extract_all_dates(raw);
    if let Some(wm) = watermark_fallback {
        if let Some(ref d) = wm.date {
            if !dates.contains(d) {
                dates.insert(0, d.clone());
            }
        }
    }

    // Prioritize dates appearing on lines near keywords like tanggal/tiba/berangkat/kades/desa
    let mut primary = dates.first().cloned();
    for line in raw.lines() {
        let tl = line.to_lowercase();
        if tl.contains("tanggal")
            || tl.contains("tgl")
            || tl.contains("tiba")
            || tl.contains("berangkat")
            || tl.contains("pada")
        {
            let line_dates = extract_all_dates(line);
            if let Some(d) = line_dates.first() {
                primary = Some(d.clone());
                break;
            }
        }
    }

    let mut desa_hints = Vec::new();
    let re_desa = Regex::new(r"(?i)\b(?:desa|kelurahan|kel\.?)\s+([A-Za-z][A-Za-z\s]{2,30})").unwrap();
    for cap in re_desa.captures_iter(raw) {
        let hint = cap[1].trim().lines().next().unwrap_or("").trim().to_string();
        if !hint.is_empty() && !desa_hints.contains(&hint) {
            desa_hints.push(hint);
        }
    }

    ParsedVisum {
        detected_dates: dates,
        primary_date: primary,
        time: watermark_fallback.and_then(|w| w.time.clone()),
        lat: watermark_fallback.and_then(|w| w.lat),
        lon: watermark_fallback.and_then(|w| w.lon),
        location_hint: watermark_fallback.and_then(|w| w.location_hint.clone()),
        app_detected: watermark_fallback.and_then(|w| w.app_detected.clone()),
        notes: watermark_fallback.and_then(|w| w.notes.clone()),
        desa_hints,
        raw_ocr: raw.to_string(),
    }
}
