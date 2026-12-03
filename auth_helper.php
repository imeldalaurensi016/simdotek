<?php
// Zona waktu PHP disamakan dengan MySQL & Windows (WIB). Bawaan php.ini XAMPP = Europe/Berlin (selisih 6 jam).
date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/session_helper.php";
simdotek_session_start();   // cookie httponly + samesite, dan secure otomatis di HTTPS
function json_error(string $message, int $status = 403): void { http_response_code($status); header("Content-Type: application/json; charset=UTF-8"); echo json_encode(["success"=>false,"message"=>$message], JSON_UNESCAPED_UNICODE); exit; }
function current_user(): ?array { return $_SESSION["trd_user"] ?? null; }
function require_login(): array { $user=current_user(); if(!$user) json_error("Sesi login tidak ditemukan. Silakan login kembali.",401); return $user; }
function require_role(array $roles): array { $user=require_login(); if(!in_array($user["role"],$roles,true)) json_error("Anda tidak memiliki hak akses untuk tindakan ini.",403); return $user; }