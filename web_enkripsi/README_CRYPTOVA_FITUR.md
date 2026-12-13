CRYPTOVA - Fitur Hapus Data dan QR Code Download Gratis
=======================================================

File yang diperbarui:
- index.php
- download.php
- db_CRYPTOVA.sql
- uploads/.htaccess

CARA PEMASANGAN
1. Backup folder proyek dan database lama terlebih dahulu.
2. Salin file index.php dan download.php ini untuk menggantikan file lama.
3. Salin folder uploads/.htaccess. Jangan menghapus file .enc yang sudah ada.
4. Jika membuat database baru, import db_CRYPTOVA.sql.
   Jika database lama sudah digunakan, index.php akan mencoba menambahkan
   kolom download_token secara otomatis saat halaman dibuka.
5. Pastikan folder uploads dapat ditulisi oleh PHP (permission sesuai server).
6. Buka website melalui alamat server yang dapat dijangkau HP.

FITUR
- Tombol Hapus menghapus record database dan file terenkripsi terkait.
- QR Code dibuat untuk setiap file.
- Scan QR membuka halaman download gratis; password enkripsi tetap wajib.
- QR tidak memuat password dan tidak mendekripsi file dengan sendirinya.

CATATAN QR
Untuk scan dari HP, website harus diakses melalui alamat IP/domain yang dapat
dijangkau HP. QR yang dibuat saat website dibuka melalui localhost akan
mengarah ke localhost HP dan tidak dapat dijangkau. Gunakan IP LAN komputer
(misalnya http://192.168.x.x/nama-folder/) saat komputer dan HP berada pada
jaringan yang sama, atau hosting/domain aktif.

QR memakai pustaka QRCode.js dari CDN, sehingga koneksi internet diperlukan
saat halaman index dimuat untuk membuat gambar QR.
