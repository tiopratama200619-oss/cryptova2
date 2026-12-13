
<?php
require 'koneksi.php';
require 'fungsi_kripto.php';
session_start();
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

// Migrasi ringan agar database lama juga mendukung tautan QR.
$columnCheck = mysqli_query($conn, "SHOW COLUMNS FROM data_enkripsi LIKE 'download_token'");
if ($columnCheck && mysqli_num_rows($columnCheck) === 0) {
    mysqli_query($conn, "ALTER TABLE data_enkripsi ADD download_token CHAR(64) NULL UNIQUE");
}

$pesan = "";
$hasilDekripsiTeks = "";

// Proses hapus data (menghapus file fisik dan record database).
if (isset($_POST['hapus_data'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pesan = "<div class='alert error'>Permintaan tidak valid. Muat ulang halaman.</div>";
    } else {
        $idHapus = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $stmt = mysqli_prepare($conn, "SELECT jenis, nama_file_enkripsi FROM data_enkripsi WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $idHapus);
        mysqli_stmt_execute($stmt);
        $hasil = mysqli_stmt_get_result($stmt);
        $dataHapus = mysqli_fetch_assoc($hasil);
        mysqli_stmt_close($stmt);
        if ($dataHapus) {
            $stmt = mysqli_prepare($conn, "DELETE FROM data_enkripsi WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'i', $idHapus);
            if (mysqli_stmt_execute($stmt)) {
                if ($dataHapus['jenis'] === 'file' && !empty($dataHapus['nama_file_enkripsi'])) {
                    $namaAman = basename($dataHapus['nama_file_enkripsi']);
                    $pathAman = __DIR__ . '/uploads/' . $namaAman;
                    if (is_file($pathAman)) { @unlink($pathAman); }
                }
                $pesan = "<div class='alert success'>Data berhasil dihapus.</div>";
            } else {
                $pesan = "<div class='alert error'>Data gagal dihapus.</div>";
            }
            mysqli_stmt_close($stmt);
        } else {
            $pesan = "<div class='alert error'>Data tidak ditemukan.</div>";
        }
    }
}

// Proses Enkripsi
if (isset($_POST['submit_enkripsi'])) {
    $jenis = $_POST['jenis'];
    $judul = mysqli_real_escape_string($conn, $_POST['judul']);
    $password = $_POST['password'];
    $ivHex = buatIV();

    if ($jenis === 'teks') {
        $teks = $_POST['konten_teks'];
        $teksTerenkripsi = enkripsiTeks($teks, $password, $ivHex);

        $query = "INSERT INTO data_enkripsi
        (jenis, judul, konten_teks, iv)
        VALUES ('teks', '$judul', '$teksTerenkripsi', '$ivHex')";

        if (mysqli_query($conn, $query)) {
            $pesan = "<div class='alert success'>✓ Teks berhasil dienkripsi dan disimpan!</div>";
        }
    } elseif ($jenis === 'file' && isset($_FILES['file_upload'])) {
        $fileTmp = $_FILES['file_upload']['tmp_name'];
        $fileName = basename($_FILES['file_upload']['name']);
        $mimeType = $_FILES['file_upload']['type'];

        $namaFileEnkripsi = bin2hex(random_bytes(12)) . '.enc';
        $downloadToken = bin2hex(random_bytes(32));
        $tujuanPath = 'uploads/' . $namaFileEnkripsi;

        if (enkripsiFile($fileTmp, $tujuanPath, $password, $ivHex)) {
            $fileNameEsc = mysqli_real_escape_string($conn, $fileName);
            $mimeTypeEsc = mysqli_real_escape_string($conn, $mimeType);
            $query = "INSERT INTO data_enkripsi
            (jenis, judul, nama_file_asli, nama_file_enkripsi, mime_type, iv, download_token)
            VALUES ('file', '$judul', '$fileNameEsc', '$namaFileEnkripsi', '$mimeTypeEsc', '$ivHex', '$downloadToken')";

            if (mysqli_query($conn, $query)) {
                $pesan = "<div class='alert success'>✓ File berhasil dienkripsi dan disimpan!</div>";
            }
        } else {
            $pesan = "<div class='alert error'>Gagal mengenkripsi file.</div>";
        }
    }
}

// Proses Dekripsi Teks
if (isset($_POST['dekripsi_teks'])) {
    $id = (int)$_POST['id'];
    $password = $_POST['password_dekripsi'];

    $res = mysqli_query($conn, "SELECT * FROM data_enkripsi WHERE id = $id");

    if ($row = mysqli_fetch_assoc($res)) {
        $hasil = dekripsiTeks(
            $row['konten_teks'],
            $password,
            $row['iv']
        );

        if ($hasil !== false) {
            $hasilDekripsiTeks =
            "<div class='alert success'><strong>Hasil Dekripsi - "
            . htmlspecialchars($row['judul']) .
            "</strong><p>" . htmlspecialchars($hasil) . "</p></div>";
        } else {
            $hasilDekripsiTeks =
            "<div class='alert error'>Password salah! Dekripsi gagal.</div>";
        }
    }
}



// Beri token acak pada file lama yang belum memilikinya.
$oldFiles = mysqli_query($conn, "SELECT id FROM data_enkripsi WHERE jenis='file' AND (download_token IS NULL OR download_token='')");
if ($oldFiles) {
    while ($old = mysqli_fetch_assoc($oldFiles)) {
        $tokenLama = bin2hex(random_bytes(32));
        $stmtToken = mysqli_prepare($conn, "UPDATE data_enkripsi SET download_token=? WHERE id=? AND (download_token IS NULL OR download_token='')");
        mysqli_stmt_bind_param($stmtToken, 'si', $tokenLama, $old['id']);
        mysqli_stmt_execute($stmtToken);
        mysqli_stmt_close($stmtToken);
    }
}

$dataList = mysqli_query(
    $conn,
    "SELECT * FROM data_enkripsi ORDER BY id DESC"
);

$totalData = mysqli_num_rows($dataList);
$totalTeks = 0;
$totalFile = 0;

// Hitung statistik
$stat = mysqli_query($conn, "SELECT jenis, COUNT(*) AS total FROM data_enkripsi GROUP BY jenis");

while ($s = mysqli_fetch_assoc($stat)) {
    if ($s['jenis'] === 'teks') {
        $totalTeks = (int)$s['total'];
    } else {
        $totalFile = (int)$s['total'];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRYPTOVA | Secure Vault</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --bg: #070d1b;
    --panel: #101a30;
    --panel2: #14213b;
    --blue: #287bff;
    --cyan: #36d5ff;
    --text: #edf4ff;
    --muted: #8293b1;
    --border: rgba(130,160,210,.13);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
}

body::before {
    content: "";
    position: fixed;
    width: 500px;
    height: 500px;
    background: #1262d5;
    filter: blur(180px);
    opacity: .13;
    top: -200px;
    right: -100px;
    pointer-events: none;
}

.container {
    width: 92%;
    max-width: 1250px;
    margin: auto;
    padding: 30px 0 60px;
    position: relative;
}

/* HEADER */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 25px;
    background: rgba(16,26,48,.9);
    border: 1px solid var(--border);
    border-radius: 16px;
    margin-bottom: 35px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
}

.logo-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg,#1675ff,#22c9ff);
    font-size: 20px;
    box-shadow: 0 0 20px #1675ff50;
}

.logo h2 {
    font-size: 21px;
    letter-spacing: 2px;
}

.logo span {
    color: var(--cyan);
}

.secure-status {
    color: #46e6b0;
    font-size: 12px;
    background: #12372f;
    padding: 9px 15px;
    border-radius: 30px;
}

/* HERO */

.hero {
    margin-bottom: 30px;
}

.hero h1 {
    font-size: 34px;
    margin-bottom: 12px;
}

.hero h1 span {
    color: var(--cyan);
}

.hero p {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.7;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    padding: 23px;
    background: linear-gradient(145deg,#14233f,#101a30);
    border: 1px solid var(--border);
    border-radius: 15px;
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: #287bff80;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
    background: #1d4d8b50;
    display: grid;
    place-items: center;
    color: var(--cyan);
    font-size: 18px;
}

.stat-card h3 {
    font-size: 27px;
    margin-top: 18px;
}

.stat-card p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 5px;
}

/* MAIN PANEL */

.panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 27px;
    margin-bottom: 25px;
    box-shadow: 0 10px 35px #00000015;
}

.panel-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 25px;
}

.panel-title i {
    color: var(--cyan);
    font-size: 20px;
}

.panel-title h3 {
    font-size: 18px;
}

.panel-title p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 10px;
}

input, select, textarea {
    width: 100%;
    background: #091326;
    border: 1px solid #263956;
    border-radius: 10px;
    padding: 13px 15px;
    color: white;
    font-family: inherit;
    outline: none;
    transition: .3s;
}

input:focus, select:focus, textarea:focus {
    border-color: var(--blue);
    box-shadow: 0 0 0 3px #287bff20;
}

input::placeholder, textarea::placeholder {
    color: #60718e;
}

textarea {
    resize: vertical;
    min-height: 120px;
}

select option {
    background: #101a30;
}

input[type=file] {
    padding: 12px;
    cursor: pointer;
}

input[type=file]::file-selector-button {
    background: #1b4c8c;
    border: none;
    color: white;
    padding: 9px 13px;
    border-radius: 7px;
    margin-right: 12px;
    cursor: pointer;
}

.btn-primary {
    border: none;
    border-radius: 10px;
    padding: 14px 22px;
    background: linear-gradient(100deg,#1764ed,#16b8ec);
    color: white;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: .3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 22px #168aff60;
}

.btn-primary i {
    margin-right: 8px;
}

/* ALERT */

.alert {
    padding: 15px 18px;
    margin-bottom: 20px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.7;
}

.success {
    background: #103a32;
    color: #68edba;
    border: 1px solid #236c55;
}

.error {
    background: #431f2b;
    color: #ff9aa8;
    border: 1px solid #80394b;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th {
    text-align: left;
    padding: 15px;
    color: #8fa4c7;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .8px;
    background: #0b1528;
}

td {
    padding: 16px 15px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
    vertical-align: middle;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #172640;
}

.type {
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
}

.type-teks {
    background: #173c72;
    color: #69b8ff;
}

.type-file {
    background: #254332;
    color: #71e4a4;
}

.inline-form {
    display: flex;
    gap: 7px;
    min-width: 235px;
}

.inline-form input {
    width: 150px;
    padding: 9px;
    font-size: 11px;
}

.btn-open {
    background: #1677ec;
    border: none;
    color: white;
    border-radius: 7px;
    padding: 9px 12px;
    cursor: pointer;
    font-size: 11px;
    white-space: nowrap;
}

.btn-open:hover {
    background: #2994ff;
}

.file-info {
    color: var(--muted);
    line-height: 1.8;
}

.empty {
    text-align: center;
    padding: 40px;
    color: var(--muted);
}

.empty i {
    font-size: 30px;
    color: #315c91;
    margin-bottom: 15px;
}

.action-cell { display:flex; flex-direction:column; gap:10px; min-width:250px; }
.qr-area { display:flex; align-items:center; gap:9px; }
.qr-code { background:#fff; padding:6px; border-radius:7px; width:92px; min-height:92px; }
.qr-caption { color:var(--muted); font-size:10px; max-width:135px; line-height:1.5; }
.btn-delete { background:#a52c45; color:#fff; border:0; border-radius:7px; padding:9px 12px; cursor:pointer; font-size:11px; }
.btn-delete:hover { background:#d43d59; }
/* FOOTER */

.footer {
    text-align: center;
    color: #657894;
    font-size: 11px;
    margin-top: 35px;
}

.footer span {
    color: var(--cyan);
}

@media(max-width:750px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .hero h1 {
        font-size: 26px;
    }

    .header {
        padding: 15px;
    }

    .secure-status {
        font-size: 10px;
        padding: 8px;
    }

    .panel {
        padding: 18px;
    }
}
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
function toggleInput() {
    const jenis = document.getElementById('jenis').value;

    document.getElementById('input_teks').style.display =
        jenis === 'teks' ? 'block' : 'none';

    document.getElementById('input_file').style.display =
        jenis === 'file' ? 'block' : 'none';

    document.getElementById('konten_teks').required =
        jenis === 'teks';

    document.getElementById('file_upload').required =
        jenis === 'file';
}
</script>
</head>

<body>

<div class="container">

    <!-- HEADER -->
    <header class="header">
        <div class="logo">
            <div class="logo-icon">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2>CRYPT<span>OVA</span></h2>
        </div>

        <div class="secure-status">
            <i class="fa-solid fa-circle-check"></i>
            SYSTEM SECURE
        </div>
    </header>

    <!-- HERO -->
    <section class="hero">
        <h1>Welcome to <span>CRYPTOVA</span></h1>
        <p>
            Lindungi teks dan file pentingmu dalam satu tempat.
        </p>
    </section>

    <?= $pesan ?>
    <?= $hasilDekripsiTeks ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-top">
                <p>Total Data Tersimpan</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-database"></i>
                </div>
            </div>
            <h3><?= $totalData ?></h3>
            <p>Seluruh data terenkripsi</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <p>Teks Terenkripsi</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-file-lines"></i>
                </div>
            </div>
            <h3><?= $totalTeks ?></h3>
            <p>Data teks rahasia</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <p>File Terenkripsi</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-folder-closed"></i>
                </div>
            </div>
            <h3><?= $totalFile ?></h3>
            <p>Foto, video, audio, dokumen</p>
        </div>

    </section>

    <!-- FORM ENKRIPSI -->
    <section class="panel">

        <div class="panel-title">
            <i class="fa-solid fa-lock"></i>
            <div>
                <h3>Enkripsi Data Baru</h3>
                <p>Masukkan data yang ingin kamu amankan.</p>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data">

            <div class="form-grid">

                <div class="form-group">
                    <label>Jenis Data</label>
                    <select name="jenis" id="jenis" onchange="toggleInput()">
                        <option value="teks">Teks Rahasia</option>
                        <option value="file">File Digital</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Judul / Keterangan</label>
                    <input type="text" name="judul"
                    required placeholder="Contoh: Dokumen Pribadi">
                </div>

                <div class="form-group full" id="input_teks">
                    <label>Masukkan Teks Rahasia</label>
                    <textarea name="konten_teks" id="konten_teks"
                    placeholder="Tuliskan pesan rahasia di sini..."></textarea>
                </div>

                <div class="form-group full" id="input_file" style="display:none;">
                    <label>Upload File</label>
                    <input type="file" name="file_upload" id="file_upload">
                </div>

                <div class="form-group full">
                    <label>Password Enkripsi</label>
                    <input type="password" name="password"
                    required placeholder="Masukkan password untuk mengamankan data">
                </div>

            </div>

            <button type="submit" name="submit_enkripsi" class="btn-primary">
                <i class="fa-solid fa-shield-halved"></i>
                Enkripsi & Simpan Data
            </button>

        </form>
    </section>

    <!-- DAFTAR DATA -->
    <section class="panel">

        <div class="panel-title">
            <i class="fa-solid fa-vault"></i>
            <div>
                <h3>Secure Vault</h3>
                <p>Daftar seluruh data yang tersimpan dan terenkripsi.</p>
            </div>
        </div>

        <div class="table-wrapper">
            <table>

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Judul Data</th>
                        <th>Jenis</th>
                        <th>Detail Data</th>
                        <th>Dekripsi / Download QR</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                $no = 1;
                mysqli_data_seek($dataList, 0);

                if (mysqli_num_rows($dataList) > 0):
                while ($row = mysqli_fetch_assoc($dataList)):
                ?>

                    <tr>
                        <td><?= $no++ ?></td>

                        <td>
                            <strong><?= htmlspecialchars($row['judul']) ?></strong>
                        </td>

                        <td>
                            <span class="type type-<?= htmlspecialchars($row['jenis']) ?>">
                                <?= strtoupper($row['jenis']) ?>
                            </span>
                        </td>

                        <td class="file-info">

                        <?php if ($row['jenis'] === 'teks'): ?>

                            <i class="fa-solid fa-file-lines"></i>
                            Ciphertext:
                            <?= htmlspecialchars(substr($row['konten_teks'], 0, 35)) ?>...

                        <?php else: ?>

                            <i class="fa-solid fa-file"></i>
                            <?= htmlspecialchars($row['nama_file_asli']) ?>

                        <?php endif; ?>

                        </td>

                        <td>

                        <?php if ($row['jenis'] === 'teks'): ?>

                            <form method="POST" class="inline-form">
                                <input type="hidden" name="id"
                                value="<?= (int)$row['id'] ?>">

                                <input type="password"
                                name="password_dekripsi"
                                placeholder="Password..." required>

                                <button class="btn-open"
                                type="submit" name="dekripsi_teks">
                                    <i class="fa-solid fa-unlock"></i>
                                    Buka
                                </button>
                            </form>

                        <?php else: ?>

                            <div class="action-cell">
                                <form action="download.php" method="POST" class="inline-form">
                                    <input type="hidden" name="token" value="<?= htmlspecialchars($row['download_token'] ?? '', ENT_QUOTES) ?>">
                                    <input type="password" name="password_dekripsi" placeholder="Password..." required>
                                    <button class="btn-open" type="submit"><i class="fa-solid fa-download"></i> Unduh</button>
                                </form>
                                <div class="qr-area">
                                    <div class="qr-code" id="qr-<?= (int)$row['id'] ?>" data-url="<?= htmlspecialchars('download.php?token=' . ($row['download_token'] ?? ''), ENT_QUOTES) ?>"></div>
                                    <span class="qr-caption">Scan untuk membuka halaman download. Password tetap diperlukan.</span>
                                </div>
                            </div>

                        <?php endif; ?>

                        </td>
                        <td>
                            <form method="POST" onsubmit="return confirm('Yakin ingin menghapus data ini? File terenkripsi juga akan dihapus permanen.');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES) ?>">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <button type="submit" name="hapus_data" class="btn-delete"><i class="fa-solid fa-trash"></i> Hapus</button>
                            </form>
                        </td>
                    </tr>

                <?php
                endwhile;
                else:
                ?>

                    <tr>
                        <td colspan="6">
                            <div class="empty">
                                <i class="fa-solid fa-folder-open"></i>
                                <p>Belum ada data terenkripsi.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

    </section>

    <footer class="footer">
        <p>© 2026 <span>CRYPTOVA</span> — Enkripsi</p>
        <p style="margin-top:7px;">
           - Tio Pratama - 
        </p>
    </footer>

</div>

<script>
toggleInput();
document.querySelectorAll('.qr-code').forEach(function(el) {
    var target = new URL(el.dataset.url, window.location.href).href;
    if (window.QRCode) new QRCode(el, { text: target, width: 80, height: 80, correctLevel: QRCode.CorrectLevel.M });
    else el.textContent = 'QR tidak dapat dimuat';
});
</script>

</body>
</html>
