<?php
require 'koneksi.php';
require 'fungsi_kripto.php';

function halamanGagal(string $pesan, int $kode = 400): never {
    http_response_code($kode);
    $aman = htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Download CRYPTOVA</title><body style="font-family:Arial;background:#070d1b;color:#edf4ff;display:grid;place-items:center;min-height:100vh"><main style="background:#101a30;padding:28px;border-radius:14px;max-width:420px"><h2>CRYPTOVA</h2><p>'.$aman.'</p><p><a style="color:#36d5ff" href="index.php">Kembali</a></p></main></body></html>';
    exit;
}

// Token pada QR hanya mengidentifikasi file, bukan menggantikan password enkripsi.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = $_GET['token'] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) halamanGagal('QR atau tautan download tidak valid.');
    $stmt = mysqli_prepare($conn, "SELECT judul, nama_file_asli FROM data_enkripsi WHERE download_token=? AND jenis='file'");
    mysqli_stmt_bind_param($stmt, 's', $token);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) halamanGagal('File tidak ditemukan atau sudah dihapus.', 404);
    $judul = htmlspecialchars($row['judul'], ENT_QUOTES, 'UTF-8');
    $nama = htmlspecialchars($row['nama_file_asli'], ENT_QUOTES, 'UTF-8');
    $tokenHtml = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Download CRYPTOVA</title><body style="font-family:Arial;background:#070d1b;color:#edf4ff;display:grid;place-items:center;min-height:100vh;margin:0"><main style="background:#101a30;padding:28px;border-radius:14px;width:min(90%,390px);box-sizing:border-box"><h2 style="color:#36d5ff">CRYPTOVA</h2><h3>'.$judul.'</h3><p style="color:#9aabc5">File: '.$nama.'</p><form method="post" action="download.php"><input type="hidden" name="token" value="'.$tokenHtml.'"><label for="pw">Password dekripsi</label><input id="pw" type="password" name="password_dekripsi" required autocomplete="current-password" style="display:block;box-sizing:border-box;width:100%;padding:13px;margin:10px 0 16px;background:#091326;color:white;border:1px solid #263956;border-radius:8px"><button style="padding:12px 18px;background:#1677ec;color:white;border:0;border-radius:8px;font-weight:bold">Download Gratis</button></form><p style="color:#8293b1;font-size:12px">Masukkan password yang digunakan saat enkripsi. QR tidak membuka isi file tanpa password.</p></main></body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') halamanGagal('Metode permintaan tidak diizinkan.', 405);
$token = $_POST['token'] ?? '';
$password = $_POST['password_dekripsi'] ?? '';
if (!preg_match('/^[a-f0-9]{64}$/', $token) || $password === '') halamanGagal('Tautan atau password tidak valid.');
$stmt = mysqli_prepare($conn, "SELECT nama_file_asli,nama_file_enkripsi,mime_type,iv FROM data_enkripsi WHERE download_token=? AND jenis='file'");
mysqli_stmt_bind_param($stmt, 's', $token);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$row) halamanGagal('File tidak ditemukan atau sudah dihapus.', 404);
$fileName = basename($row['nama_file_enkripsi']);
$filePath = __DIR__ . '/uploads/' . $fileName;
if (!is_file($filePath)) halamanGagal('File fisik tidak ditemukan di server.', 404);
$decryptedContent = dekripsiFile($filePath, $password, $row['iv']);
if ($decryptedContent === false) halamanGagal('Password salah. File gagal didekripsi.', 403);
$namaAsli = basename($row['nama_file_asli']);
$namaFallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $namaAsli) ?: 'download.bin';
header('Content-Description: File Transfer');
header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . addcslashes($namaFallback, "\\\"") . '"; filename*=UTF-8\'\'' . rawurlencode($namaAsli));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($decryptedContent));
echo $decryptedContent;
exit;
