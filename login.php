<?php
require_once __DIR__ . "/../config/session_helper.php";
simdotek_session_start();
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/account_helper.php";

$username = strtolower(trim($_POST["username"] ?? ""));
$password = (string) ($_POST["password"] ?? "");

$accounts = simdotek_accounts();

/* ---------- Kunci login setelah salah berkali-kali ----------
   - 5x salah untuk satu username dari satu alamat IP dalam 15 menit -> dikunci 15 menit
   - 20x salah dari satu alamat IP (username apa pun) dalam 15 menit -> IP itu dikunci 15 menit
   Selama terkunci password tidak diperiksa sama sekali. Login berhasil menghapus catatan salahnya.
   Membuka kunci lebih cepat (IT): DELETE FROM login_attempts; */
const LOGIN_MAX_USER = 5;
const LOGIN_MAX_IP   = 20;
const LOGIN_WINDOW   = 15;   // menit

$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    at DATETIME NOT NULL,
    INDEX idx_user_ip (username, ip, at),
    INDEX idx_ip (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$ip    = simdotek_client_ip();   // IP asli pengunjung, juga di belakang Cloudflare Tunnel / proxy
$uname = substr($username, 0, 100);
$win   = LOGIN_WINDOW;

$fails = function (string $sql, string $types, ...$args) use ($conn): array {
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$args);
    $st->execute();
    $r = $st->get_result()->fetch_row();
    $st->close();
    return [(int) ($r[0] ?? 0), $r[1] ?? null];   // [jumlah salah, waktu salah tertua yang dihitung]
};
[$nUser, $firstUser] = $fails("SELECT COUNT(*), MIN(at) FROM login_attempts WHERE username = ? AND ip = ? AND at > (NOW() - INTERVAL $win MINUTE)", "ss", $uname, $ip);
[$nIp, $firstIp]     = $fails("SELECT COUNT(*), MIN(at) FROM login_attempts WHERE ip = ? AND at > (NOW() - INTERVAL $win MINUTE)", "s", $ip);

if ($nUser >= LOGIN_MAX_USER || $nIp >= LOGIN_MAX_IP) {
    $since = $nUser >= LOGIN_MAX_USER ? $firstUser : $firstIp;
    $wait  = max(1, (int) ceil((strtotime((string) $since) + $win * 60 - time()) / 60));
    http_response_code(429);
    echo json_encode(["success" => false,
        "message" => "Terlalu banyak percobaan login yang salah. Coba lagi dalam " . $wait . " menit, atau hubungi Admin."],
        JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($accounts[$username]) || !simdotek_verify_password($conn, $username, $password)) {
    $ins = $conn->prepare("INSERT INTO login_attempts (username, ip, at) VALUES (?, ?, NOW())");
    $ins->bind_param("ss", $uname, $ip);
    $ins->execute();
    $ins->close();
    if (mt_rand(1, 50) === 1) $conn->query("DELETE FROM login_attempts WHERE at < (NOW() - INTERVAL 1 DAY)");

    $left = LOGIN_MAX_USER - ($nUser + 1);
    http_response_code(401);
    echo json_encode(["success" => false,
        "message" => "Username atau kata sandi salah." . ($left > 0 && $left <= 2
            ? " Sisa " . $left . " kali percobaan sebelum dikunci " . $win . " menit."
            : ($left <= 0 ? " Login dikunci " . $win . " menit." : ""))],
        JSON_UNESCAPED_UNICODE);
    exit;
}

// berhasil: catatan salah untuk username ini dari IP ini dihapus
$clr = $conn->prepare("DELETE FROM login_attempts WHERE username = ? AND ip = ?");
$clr->bind_param("ss", $uname, $ip);
$clr->execute();
$clr->close();

$account = $accounts[$username];

/* Electrical memakai menu Drafter (satu divisi): role aktif di sesi = "drafter".
   Production Control (pc) memakai menu QC (satu divisi): role aktif di sesi = "qc".
   Admin mulai sebagai PPIC dan bisa berganti peran lewat admin-dashboard.html.
   Identitas asli tetap tersimpan di "division". */
$realRole = $account["role"];
if ($realRole === "electrical")   $effectiveRole = "drafter";
elseif ($realRole === "pc")       $effectiveRole = "qc";
elseif ($realRole === "admin")    $effectiveRole = "ppic";
else                              $effectiveRole = $realRole;

session_regenerate_id(true);
$_SESSION["trd_user"] = [
    "id"       => (int) $account["id"],
    "name"     => $account["name"],
    "username" => $username,
    "role"     => $effectiveRole,
    "division" => $realRole,
    "is_admin" => ($realRole === "admin"),
];

echo json_encode(["success" => true, "data" => $_SESSION["trd_user"]], JSON_UNESCAPED_UNICODE);