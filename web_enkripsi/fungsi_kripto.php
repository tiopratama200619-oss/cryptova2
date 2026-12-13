<?php
declare(strict_types=1);

define('CIPHER_METHOD', 'AES-256-CBC');

/*
|--------------------------------------------------------------------------
| MEMBUAT IV ACAK
|--------------------------------------------------------------------------
*/

function buatIV(): string
{
    $ivLength = openssl_cipher_iv_length(CIPHER_METHOD);

    if ($ivLength === false) {
        throw new RuntimeException('Gagal membaca panjang IV.');
    }

    return bin2hex(random_bytes($ivLength));
}

/*
|--------------------------------------------------------------------------
| VALIDASI IV DAN KEY
|--------------------------------------------------------------------------
*/

function buatKey(string $password): string
{
    return hash('sha256', $password, true);
}

function validasiIV(string $ivHex): string|false
{
    $iv = hex2bin($ivHex);

    if ($iv === false) {
        return false;
    }

    if (strlen($iv) !== openssl_cipher_iv_length(CIPHER_METHOD)) {
        return false;
    }

    return $iv;
}

/*
|--------------------------------------------------------------------------
| ENKRIPSI TEKS
|--------------------------------------------------------------------------
*/

function enkripsiTeks(
    string $teks,
    string $password,
    string $ivHex
): string|false {

    $iv = validasiIV($ivHex);

    if ($iv === false) {
        return false;
    }

    $key = buatKey($password);

    $encrypted = openssl_encrypt(
        $teks,
        CIPHER_METHOD,
        $key,
        0,
        $iv
    );

    if ($encrypted === false) {
        return false;
    }

    return base64_encode($encrypted);
}

/*
|--------------------------------------------------------------------------
| DEKRIPSI TEKS
|--------------------------------------------------------------------------
*/

function dekripsiTeks(
    string $teksEnkripsi,
    string $password,
    string $ivHex
): string|false {

    $iv = validasiIV($ivHex);

    if ($iv === false) {
        return false;
    }

    $data = base64_decode($teksEnkripsi, true);

    if ($data === false) {
        return false;
    }

    $key = buatKey($password);

    return openssl_decrypt(
        $data,
        CIPHER_METHOD,
        $key,
        0,
        $iv
    );
}

/*
|--------------------------------------------------------------------------
| ENKRIPSI FILE
|--------------------------------------------------------------------------
*/

function enkripsiFile(
    string $sourcePath,
    string $destPath,
    string $password,
    string $ivHex
): bool {

    // Pastikan file sumber tersedia
    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        return false;
    }

    // Validasi IV
    $iv = validasiIV($ivHex);

    if ($iv === false) {
        return false;
    }

    // Baca file asli
    $data = file_get_contents($sourcePath);

    if ($data === false) {
        return false;
    }

    // Buat key
    $key = buatKey($password);

    // Enkripsi data file
    $encryptedData = openssl_encrypt(
        $data,
        CIPHER_METHOD,
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($encryptedData === false) {
        return false;
    }

    // Pastikan folder tujuan tersedia
    $folder = dirname($destPath);

    if (!is_dir($folder)) {
        if (!mkdir($folder, 0755, true)) {
            return false;
        }
    }

    // Simpan hasil enkripsi
    $saved = file_put_contents(
        $destPath,
        $encryptedData,
        LOCK_EX
    );

    return $saved !== false && $saved === strlen($encryptedData);
}

/*
|--------------------------------------------------------------------------
| DEKRIPSI FILE
|--------------------------------------------------------------------------
*/

function dekripsiFile(
    string $sourcePath,
    string $password,
    string $ivHex
): string|false {

    // Pastikan file terenkripsi tersedia
    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        return false;
    }

    // Validasi IV
    $iv = validasiIV($ivHex);

    if ($iv === false) {
        return false;
    }

    // Baca ciphertext
    $encryptedData = file_get_contents($sourcePath);

    if ($encryptedData === false) {
        return false;
    }

    // Buat key
    $key = buatKey($password);

    // Dekripsi file
    return openssl_decrypt(
        $encryptedData,
        CIPHER_METHOD,
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );
}
?>
