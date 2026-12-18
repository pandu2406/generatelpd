use serde::Serialize;
use serde_json::Value;
use std::fs;
use std::path::Path;

#[derive(Debug, Serialize, Clone)]
pub struct GeoMatch {
    pub kode_desa: Option<String>,
    pub nama_desa: Option<String>,
    pub nama_kecamatan: Option<String>,
    pub nama_kabupaten: Option<String>,
}

fn pick_prop(props: &serde_json::Map<String, Value>, keys: &[&str]) -> Option<String> {
    for k in keys {
        if let Some(v) = props.get(*k) {
            match v {
                Value::String(s) if !s.trim().is_empty() => return Some(s.trim().to_string()),
                Value::Number(n) => return Some(n.to_string()),
                _ => {}
            }
        }
    }
    None
}

fn point_in_ring(lon: f64, lat: f64, ring: &[Value]) -> bool {
    let mut inside = false;
    let n = ring.len();
    if n < 3 {
        return false;
    }
    let mut j = n - 1;
    for i in 0..n {
        let xi = ring[i].get(0).and_then(|v| v.as_f64()).unwrap_or(0.0);
        let yi = ring[i].get(1).and_then(|v| v.as_f64()).unwrap_or(0.0);
        let xj = ring[j].get(0).and_then(|v| v.as_f64()).unwrap_or(0.0);
        let yj = ring[j].get(1).and_then(|v| v.as_f64()).unwrap_or(0.0);

        let intersect = ((yi > lat) != (yj > lat))
            && (lon < (xj - xi) * (lat - yi) / ((yj - yi) + 1e-15) + xi);
        if intersect {
            inside = !inside;
        }
        j = i;
    }
    inside
}

fn point_in_polygon_coords(lon: f64, lat: f64, rings: &[Value]) -> bool {
    if rings.is_empty() {
        return false;
    }
    let outer = match rings[0].as_array() {
        Some(r) => r,
        None => return false,
    };
    if !point_in_ring(lon, lat, outer) {
        return false;
    }
    // Exclude holes
    for hole in rings.iter().skip(1) {
        if let Some(h) = hole.as_array() {
            if point_in_ring(lon, lat, h) {
                return false;
            }
        }
    }
    true
}

pub fn lookup_desa(geojson_path: &Path, lat: f64, lon: f64) -> Result<Option<GeoMatch>, String> {
    let content = fs::read_to_string(geojson_path).map_err(|e| e.to_string())?;
    let root: Value = serde_json::from_str(&content).map_err(|e| e.to_string())?;
    let features = root
        .get("features")
        .and_then(|f| f.as_array())
        .ok_or_else(|| "GeoJSON missing 'features' array".to_string())?;

    for feat in features {
        let geom = match feat.get("geometry") {
            Some(g) => g,
            None => continue,
        };
        let gtype = geom.get("type").and_then(|t| t.as_str()).unwrap_or("");
        let coords = match geom.get("coordinates").and_then(|c| c.as_array()) {
            Some(c) => c,
            None => continue,
        };

        let matched = match gtype {
            "Polygon" => point_in_polygon_coords(lon, lat, coords),
            "MultiPolygon" => coords.iter().any(|poly| {
                poly.as_array()
                    .map(|rings| point_in_polygon_coords(lon, lat, rings))
                    .unwrap_or(false)
            }),
            _ => false,
        };

        if matched {
            if let Some(props) = feat.get("properties").and_then(|p| p.as_object()) {
                return Ok(Some(GeoMatch {
                    kode_desa: pick_prop(props, &["iddesa", "kddesa", "KDEPUM", "kode_desa", "idsubsls"]),
                    nama_desa: pick_prop(props, &["nmdesa", "NAMOBJ", "WADMKD", "desa", "nama_desa"]),
                    nama_kecamatan: pick_prop(props, &["nmkec", "WADMKC", "kecamatan", "nama_kecamatan"]),
                    nama_kabupaten: pick_prop(props, &["nmkab", "WADMKK", "kabupaten", "nama_kabupaten"]),
                }));
            }
        }
    }

    Ok(None)
}
