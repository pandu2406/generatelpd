mod docx;
mod geo;
mod ocr;

use clap::{Parser, Subcommand};
use image::imageops::FilterType;
use serde::Serialize;
use sha2::{Digest, Sha256};
use std::fs::File;
use std::io::BufReader;
use std::path::PathBuf;

#[derive(Parser)]
#[command(name = "lpd-engine", about = "High-speed OCR, EXIF, GeoJSON, and DOCX engine for BPS LPD")]
struct Cli {
    #[command(subcommand)]
    command: Commands,
}

#[derive(Subcommand)]
enum Commands {
    /// Extract EXIF, OCR watermark (Timemark/GPS Camera), hashes, and GeoJSON village match from a geotag photo
    AnalyzePhoto {
        #[arg(long)]
        photo: PathBuf,
        #[arg(long)]
        geojson: Option<PathBuf>,
        #[arg(long)]
        tesseract: Option<String>,
    },
    /// Extract dates, time, GPS, and village hints from a physical visum photo/scan via EXIF + OCR
    AnalyzeVisum {
        #[arg(long)]
        photo: PathBuf,
        #[arg(long)]
        geojson: Option<PathBuf>,
        #[arg(long)]
        tesseract: Option<String>,
    },
    /// Generate a formatted DOCX report from template + JSON payload + photo
    GenerateDocx {
        #[arg(long)]
        template: PathBuf,
        #[arg(long)]
        data: PathBuf,
        #[arg(long)]
        output: PathBuf,
    },
}

#[derive(Serialize, Default)]
struct ExifInfo {
    date: Option<String>,
    time: Option<String>,
    lat: Option<f64>,
    lon: Option<f64>,
}

#[derive(Serialize)]
struct PhotoAnalysisOutput {
    ok: bool,
    sha256: String,
    dhash: String,
    width: u32,
    height: u32,
    is_field_photo: bool,
    skip_reason: Option<String>,
    exif: ExifInfo,
    ocr: ocr::ParsedWatermark,
    best_date: Option<String>,
    best_time: Option<String>,
    best_lat: Option<f64>,
    best_lon: Option<f64>,
    geo_match: Option<geo::GeoMatch>,
}

#[derive(Serialize)]
struct VisumAnalysisOutput {
    ok: bool,
    sha256: String,
    detected_dates: Vec<String>,
    primary_date: Option<String>,
    best_time: Option<String>,
    best_lat: Option<f64>,
    best_lon: Option<f64>,
    app_detected: Option<String>,
    location_hint: Option<String>,
    notes: Option<String>,
    geo_match: Option<geo::GeoMatch>,
    desa_hints: Vec<String>,
    raw_ocr: String,
}

fn sha256_file(path: &PathBuf) -> Result<String, String> {
    let bytes = std::fs::read(path).map_err(|e| format!("Cannot read file: {e}"))?;
    let mut hasher = Sha256::new();
    hasher.update(&bytes);
    Ok(hex::encode(hasher.finalize()))
}

fn compute_dhash(img: &image::DynamicImage) -> String {
    let small = img.resize_exact(9, 8, FilterType::Triangle).to_luma8();
    let mut bits: u64 = 0;
    let mut idx = 0;
    for y in 0..8 {
        for x in 0..8 {
            let left = small.get_pixel(x, y)[0];
            let right = small.get_pixel(x + 1, y)[0];
            if left > right {
                bits |= 1u64 << idx;
            }
            idx += 1;
        }
    }
    format!("{bits:016x}")
}

fn parse_gps_dms(field: &exif::Field) -> Option<f64> {
    if let exif::Value::Rational(ref v) = field.value {
        if v.len() >= 3 {
            let d = v[0].to_f64();
            let m = v[1].to_f64();
            let s = v[2].to_f64();
            if d.is_finite() && m.is_finite() && s.is_finite() {
                return Some(d + m / 60.0 + s / 3600.0);
            }
        }
    }
    None
}

fn read_exif_info(path: &PathBuf) -> ExifInfo {
    let mut info = ExifInfo::default();
    let Ok(file) = File::open(path) else {
        return info;
    };
    let mut buf = BufReader::new(&file);
    let Ok(exif) = exif::Reader::new().read_from_container(&mut buf) else {
        return info;
    };

    for tag in [
        exif::Tag::DateTimeOriginal,
        exif::Tag::DateTimeDigitized,
        exif::Tag::DateTime,
    ] {
        if let Some(f) = exif.get_field(tag, exif::In::PRIMARY) {
            let raw = f.display_value().to_string();
            // Format typically "2026-11-20 11:03:22" or "2026:11:20 11:03:22"
            let normalized = raw.replace(':', "-");
            let parts: Vec<&str> = normalized.split_whitespace().collect();
            if let Some(d) = parts.first() {
                if d.len() >= 10 {
                    info.date = Some(d[..10].to_string());
                }
            }
            if let Some(t) = parts.get(1) {
                let t_orig = raw.split_whitespace().nth(1).unwrap_or(t);
                if t_orig.len() >= 5 {
                    info.time = Some(t_orig[..5].to_string());
                }
            }
            if info.date.is_some() {
                break;
            }
        }
    }

    if let Some(lat_f) = exif.get_field(exif::Tag::GPSLatitude, exif::In::PRIMARY) {
        if let Some(mut lat) = parse_gps_dms(lat_f) {
            if let Some(ref_f) = exif.get_field(exif::Tag::GPSLatitudeRef, exif::In::PRIMARY) {
                if ref_f.display_value().to_string().to_uppercase().contains('S') {
                    lat = -lat.abs();
                }
            }
            info.lat = Some(lat);
        }
    }

    if let Some(lon_f) = exif.get_field(exif::Tag::GPSLongitude, exif::In::PRIMARY) {
        if let Some(mut lon) = parse_gps_dms(lon_f) {
            if let Some(ref_f) = exif.get_field(exif::Tag::GPSLongitudeRef, exif::In::PRIMARY) {
                if ref_f.display_value().to_string().to_uppercase().contains('W') {
                    lon = -lon.abs();
                }
            }
            info.lon = Some(lon);
        }
    }

    info
}

fn classify_field_photo(
    img: &image::DynamicImage,
    exif: &ExifInfo,
    ocr: &ocr::ParsedWatermark,
    best_date: Option<&str>,
    best_lat: Option<f64>,
) -> (bool, Option<String>) {
    // Definite field photo if GPS or camera app/location + date was detected
    if exif.lat.is_some()
        || ocr.lat.is_some()
        || (best_date.is_some() && (ocr.location_hint.is_some() || ocr.app_detected.is_some()))
    {
        return (true, None);
    }

    let raw_l = ocr.raw_ocr.to_lowercase();
    if ["fasih", "dashboard", "rekap", "progress", "excel", "assignment"]
        .iter()
        .any(|kw| raw_l.contains(kw))
    {
        return (
            false,
            Some("Terdeteksi screenshot dashboard / tabel (bukan foto lapangan).".to_string()),
        );
    }

    // Check if mostly white UI/spreadsheet background
    let thumb = img.resize_exact(48, 48, FilterType::Triangle).to_rgb8();
    let white_cnt = thumb
        .pixels()
        .filter(|p| p[0] >= 238 && p[1] >= 238 && p[2] >= 238)
        .count();
    if (white_cnt as f32 / (48.0 * 48.0)) > 0.58 {
        return (
            false,
            Some("Terdeteksi screenshot layar/tabel dominan putih tanpa watermark geotag.".to_string()),
        );
    }

    if best_date.is_none() && best_lat.is_none() && ocr.location_hint.is_none() {
        return (
            false,
            Some("Foto biasa tanpa watermark tanggal/lokasi atau EXIF GPS.".to_string()),
        );
    }

    (true, None)
}

fn main() {
    let cli = Cli::parse();

    let exit_code = match cli.command {
        Commands::AnalyzePhoto {
            photo,
            geojson,
            tesseract,
        } => match (|| -> Result<(), String> {
            let sha256 = sha256_file(&photo)?;
            let img = image::open(&photo).map_err(|e| format!("Invalid image: {e}"))?;
            let width = img.width();
            let height = img.height();
            let dhash = compute_dhash(&img);
            let exif = read_exif_info(&photo);

            let tess_bin = ocr::resolve_tesseract_bin(tesseract.as_deref());
            let (raw_ocr, clock_time) =
                ocr::ocr_geotag_watermark(&tess_bin, &img).unwrap_or_default();
            let mut ocr_parsed = ocr::parse_geotag_text(&raw_ocr);
            if clock_time.is_some() {
                ocr_parsed.time = clock_time;
            }

            let best_date = exif.date.clone().or_else(|| ocr_parsed.date.clone());
            let best_time = exif.time.clone().or_else(|| ocr_parsed.time.clone());
            let best_lat = exif.lat.or(ocr_parsed.lat);
            let best_lon = exif.lon.or(ocr_parsed.lon);

            let (is_field_photo, skip_reason) = classify_field_photo(
                &img,
                &exif,
                &ocr_parsed,
                best_date.as_deref(),
                best_lat,
            );

            let geo_match = match (geojson, best_lat, best_lon) {
                (Some(ref gp), Some(lat), Some(lon)) if gp.exists() => {
                    geo::lookup_desa(gp, lat, lon).unwrap_or(None)
                }
                _ => None,
            };

            let out = PhotoAnalysisOutput {
                ok: true,
                sha256,
                dhash,
                width,
                height,
                is_field_photo,
                skip_reason,
                exif,
                ocr: ocr_parsed,
                best_date,
                best_time,
                best_lat,
                best_lon,
                geo_match,
            };
            println!("{}", serde_json::to_string_pretty(&out).unwrap());
            Ok(())
        })() {
            Ok(_) => 0,
            Err(e) => {
                eprintln!("{{\"ok\":false,\"error\":{}}}", serde_json::to_string(&e).unwrap());
                1
            }
        },

        Commands::AnalyzeVisum {
            photo,
            geojson,
            tesseract,
        } => match (|| -> Result<(), String> {
            let sha256 = sha256_file(&photo)?;
            let img = image::open(&photo).map_err(|e| format!("Invalid visum image: {e}"))?;
            let exif = read_exif_info(&photo);
            let tess_bin = ocr::resolve_tesseract_bin(tesseract.as_deref());

            let (wm_raw, clock_time) =
                ocr::ocr_geotag_watermark(&tess_bin, &img).unwrap_or_default();
            let mut wm_parsed = ocr::parse_geotag_text(&wm_raw);
            if clock_time.is_some() {
                wm_parsed.time = clock_time;
            }

            let doc_raw = ocr::ocr_visum_document(&tess_bin, &img).unwrap_or_default();
            let combined_raw = format!("{wm_raw}\n===\n{doc_raw}");
            let parsed = ocr::parse_visum_text(&combined_raw, Some(&wm_parsed));

            let primary_date = exif.date.clone().or(parsed.primary_date.clone());
            let best_time = exif.time.clone().or(parsed.time.clone());
            let best_lat = exif.lat.or(parsed.lat);
            let best_lon = exif.lon.or(parsed.lon);

            let geo_match = match (geojson, best_lat, best_lon) {
                (Some(ref gp), Some(lat), Some(lon)) if gp.exists() => {
                    geo::lookup_desa(gp, lat, lon).unwrap_or(None)
                }
                _ => None,
            };

            let out = VisumAnalysisOutput {
                ok: true,
                sha256,
                detected_dates: parsed.detected_dates,
                primary_date,
                best_time,
                best_lat,
                best_lon,
                app_detected: parsed.app_detected,
                location_hint: parsed.location_hint,
                notes: parsed.notes,
                geo_match,
                desa_hints: parsed.desa_hints,
                raw_ocr: parsed.raw_ocr,
            };
            println!("{}", serde_json::to_string_pretty(&out).unwrap());
            Ok(())
        })() {
            Ok(_) => 0,
            Err(e) => {
                eprintln!("{{\"ok\":false,\"error\":{}}}", serde_json::to_string(&e).unwrap());
                1
            }
        },

        Commands::GenerateDocx {
            template,
            data,
            output,
        } => match (|| -> Result<(), String> {
            let raw_json = std::fs::read_to_string(&data).map_err(|e| format!("Cannot read JSON: {e}"))?;
            let payload: docx::DocxPayload =
                serde_json::from_str(&raw_json).map_err(|e| format!("Invalid JSON payload: {e}"))?;
            docx::generate_docx(&template, &payload, &output)?;
            println!(
                "{{\"ok\":true,\"output\":{}}}",
                serde_json::to_string(&output.display().to_string()).unwrap()
            );
            Ok(())
        })() {
            Ok(_) => 0,
            Err(e) => {
                eprintln!("{{\"ok\":false,\"error\":{}}}", serde_json::to_string(&e).unwrap());
                1
            }
        },
    };

    std::process::exit(exit_code);
}
