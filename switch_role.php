<?php
/**
 * Khusus ADMIN: lihat / ganti peran aktif sesi.
 * GET  -> data sesi + daftar peran
 * POST -> role=<peran>  (ganti peran aktif)
 * Semua halaman dan endpoint lama tetap memakai $_SESSION["trd_user"]["role"],
 * jadi setelah diganti admin otomatis punya akses penuh seperti peran tsb.
 */
require_once __DIR__ . "/../config/auth_helper.php";
header("Content-Type: application/json; charset=UTF-8");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat mengganti peran.", 403);
}

$routes = [
    "ppic"      => "ppic-dashboard.html?v=3",   // ?v=3: paksa browser mengambil versi terbaru
    "drafter"   => "drafter-dashboard.html",
    "engineer"  => "engineer-dashboard.html",
    "produksi"  => "produksi-dashboard.html",
    "qc"        => "qc-dashboard.html",
    "warehouse" => "warehouse-dashboard.html",
    "customer"  => "customer-workorder.html",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $role = strtolower(trim($_POST["role"] ?? ""));
    if (!isset($routes[$role])) json_error("Peran tidak dikenal.", 400);
    $_SESSION["trd_user"]["role"] = $role;
    $user = $_SESSION["trd_user"];
}

echo json_encode([
    "success" => true,
    "data"    => ["user" => $user, "routes" => $routes, "redirect" => $routes[$user["role"]] ?? "admin-dashboard.html"],
], JSON_UNESCAPED_UNICODE);