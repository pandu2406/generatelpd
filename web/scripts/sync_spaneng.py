import json
import os
import sys
import paramiko


def main():
    host = os.environ.get("SPANENG_SSH_HOST", "").strip()
    port = int(os.environ.get("SPANENG_SSH_PORT", "65002"))
    user = os.environ.get("SPANENG_SSH_USER", "").strip()
    password = os.environ.get("SPANENG_SSH_PASS", "")
    remote_path = os.environ.get("SPANENG_REMOTE_PATH", "").strip()
    tahun = sys.argv[1] if len(sys.argv) > 1 else "2026"

    if not host or not user or not password or not remote_path:
        print(json.dumps({"ok": False, "error": "Konfigurasi SSH Spaneng di .env belum lengkap."}))
        sys.exit(1)

    remote_php = r'''php -r '
define("BASEPATH", "/tmp");
define("ENVIRONMENT", "production");
$base = $argv[1];
$tahun = $argv[2];
require $base . "/application/config/production/database.php";
$c = $db["default"];
$pdo = new PDO("mysql:host={$c["hostname"]};dbname={$c["database"]};charset=utf8mb4", $c["username"], $c["password"]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$kecMap = [];
foreach ($pdo->query("SELECT kode, nama FROM kode_kecamatan")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $kecMap[trim($r["kode"])] = trim($r["nama"]);
}
$kelMap = [];
foreach ($pdo->query("SELECT kode, nama FROM kode_keldes")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $kelMap[trim($r["kode"])] = trim($r["nama"]);
}

if ($tahun === "all") {
    $sqlMitra = "SELECT m.id_mitra, m.nik, m.nama, m.posisi, m.email, m.kecamatan, m.desa, m.no_hp, m.sobat_id, m.tahun, m.is_active
                 FROM mitra m WHERE m.is_active = 1 ORDER BY m.nama";
    $stmt = $pdo->query($sqlMitra);
} else {
    $yr = (int) $tahun;
    $sqlMitra = "SELECT m.id_mitra, m.nik, m.nama, COALESCE(mt.posisi, m.posisi) AS posisi, m.email, m.kecamatan, m.desa, m.no_hp, m.sobat_id, mt.tahun, mt.is_active
                 FROM mitra m
                 INNER JOIN mitra_tahun mt ON mt.id_mitra = m.id_mitra AND mt.tahun = :yr AND mt.is_active = 1
                 ORDER BY m.nama";
    $stmt = $pdo->prepare($sqlMitra);
    $stmt->execute([":yr" => $yr]);
}

$mitra = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $kKec = str_pad(trim((string)$r["kecamatan"]), 3, "0", STR_PAD_LEFT);
    $kDesa = str_pad(trim((string)$r["desa"]), 3, "0", STR_PAD_LEFT);
    $nmKec = $kecMap[$kKec] ?? "";
    $nmDesa = $kelMap[$kKec . $kDesa] ?? "";
    $mitra[] = [
        "id_mitra" => (string) $r["id_mitra"],
        "nama" => trim((string) $r["nama"]),
        "nik" => trim((string) $r["nik"]),
        "sobat_id" => trim((string) $r["sobat_id"]),
        "email" => trim((string) ($r["email"] ?? "")),
        "posisi" => trim((string) ($r["posisi"] ?: "Mitra Statistik")),
        "no_hp" => trim((string) $r["no_hp"]),
        "kecamatan_nama" => $nmKec,
        "desa_nama" => $nmDesa,
    ];
}

$pegawai = [];
$pStmt = $pdo->query("SELECT id_peg, nip, nama, email, jabatan, is_active FROM pegawai WHERE is_active = 1 ORDER BY nama");
foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $pegawai[] = [
        "id_peg" => (string) $r["id_peg"],
        "nama" => trim((string) $r["nama"]),
        "nip" => trim((string) $r["nip"]),
        "email" => trim((string) ($r["email"] ?? "")),
        "jabatan" => trim((string) ($r["jabatan"] ?: "Pegawai BPS")),
    ];
}

echo json_encode(["ok" => true, "tahun" => $tahun, "mitra" => $mitra, "pegawai" => $pegawai], JSON_UNESCAPED_UNICODE);
' ''' + f'"{remote_path}" "{tahun}"'

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    try:
        client.connect(host, port=port, username=user, password=password, timeout=20)
        stdin, stdout, stderr = client.exec_command(remote_php, timeout=30)
        out = stdout.read().decode("utf-8", "replace").strip()
        err = stderr.read().decode("utf-8", "replace").strip()
        if not out:
            print(json.dumps({"ok": False, "error": err or "Empty response from Spaneng SSH"}))
            sys.exit(1)
        print(out)
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}))
        sys.exit(1)
    finally:
        client.close()


if __name__ == "__main__":
    main()
