<?php
// Endpoint REST API artikel: mengirim JSON murni (tanpa template HTML)
ini_set("display_errors", "0"); // error PHP jangan bocor ke body JSON
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../class/Database.php";

header("Content-Type: application/json; charset=utf-8");

function kirim($status, $body)
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER["REQUEST_METHOD"];
if (!in_array($method, ["GET", "POST", "PUT", "DELETE"], true)) {
    kirim(405, ["success" => false, "message" => "Method tidak diizinkan"]);
}

try {
    if ($method === "GET") {
        $db = new Database();
        kirim(200, ["success" => true, "data" => $db->getAllArticles()]);
    }

    // POST, PUT, DELETE: wajib login + token CSRF
    session_set_cookie_params(["httponly" => true, "samesite" => "Lax"]);
    session_start();
    if (!isset($_SESSION["user"])) {
        kirim(401, ["success" => false, "message" => "Silakan login terlebih dahulu"]);
    }
    $token = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";
    if (empty($_SESSION["csrf"]) || !hash_equals($_SESSION["csrf"], $token)) {
        kirim(403, ["success" => false, "message" => "Token CSRF tidak valid"]);
    }

    $db = new Database();

    if ($method === "DELETE" || $method === "PUT") {
        $id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            kirim(400, ["success" => false, "message" => "ID tidak valid"]);
        }
    }

    if ($method === "DELETE") {
        if ($db->deleteArticle($id) < 1) {
            kirim(404, ["success" => false, "message" => "Artikel tidak ditemukan"]);
        }
        kirim(200, ["success" => true, "message" => "Artikel berhasil dihapus"]);
    }

    // POST dan PUT membaca body JSON
    $input = json_decode(file_get_contents("php://input"), true);
    $judul = trim($input["judul"] ?? "");
    $isi = trim($input["isi"] ?? "");
    if ($judul === "" || $isi === "") {
        kirim(400, ["success" => false, "message" => "Judul dan isi wajib diisi"]);
    }

    if ($method === "POST") {
        $newId = $db->createArticle($judul, $isi);
        if (!$newId) {
            kirim(500, ["success" => false, "message" => "Gagal menyimpan artikel"]);
        }
        kirim(201, ["success" => true, "message" => "Artikel berhasil ditambahkan", "id" => $newId]);
    }

    // PUT: affected_rows bernilai 0 jika data sama persis, jadi cek keberadaan dulu
    $ada = array_filter($db->getAllArticles(), fn($a) => (int) $a["id"] === $id);
    if (!$ada) {
        kirim(404, ["success" => false, "message" => "Artikel tidak ditemukan"]);
    }
    $db->updateArticle($id, $judul, $isi);
    kirim(200, ["success" => true, "message" => "Artikel berhasil diperbarui"]);
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    kirim(500, ["success" => false, "message" => "Terjadi kesalahan pada server"]);
}
