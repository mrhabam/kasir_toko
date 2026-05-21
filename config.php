<?php
require_once __DIR__ . '/middleware.php';
// config.php - Koneksi Database
session_start();

 $host   = 'localhost';
 $dbname = 'kasir_toko_pakaian';
 $user   = 'root';
 $pass   = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

// Fungsi helper
function redirect($url) {
    header("Location: $url");
    exit();
}

function cek_login() {
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

function cek_admin() {
    if ($_SESSION['user_role'] !== 'admin') {
        redirect('index.php');
    }
}

function format_rupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function generate_kode_transaksi() {
    global $conn;
    $tanggal = date('Ymd');
    
    // PENTING: Jangan commit di sini! Biarkan caller menangani transaction
    // Lock tabel transaksi untuk mencegah race condition
    $query = "SELECT COALESCE(MAX(CAST(SUBSTRING(kode_transaksi, -4) AS UNSIGNED)), 0) as last_num 
              FROM transaksi 
              WHERE DATE(tanggal) = CURDATE() 
              AND kode_transaksi LIKE ? 
              FOR UPDATE";
    
    $stmt = $conn->prepare($query);
    $stmt->execute(['TRX-' . $tanggal . '-%']);
    $data = $stmt->fetch();
    
    $nomor = ($data['last_num'] ?? 0) + 1;
    $kode = 'TRX-' . $tanggal . '-' . str_pad($nomor, 4, '0', STR_PAD_LEFT);
    
    return $kode;
}

function alert($pesan, $tipe = 'success') {
    $_SESSION['alert'] = [
        'pesan' => $pesan,
        'tipe' => $tipe
    ];
}

function tampil_alert() {
    if (isset($_SESSION['alert'])) {
        $a = $_SESSION['alert'];
        $icon = $a['tipe'] === 'success' ? 'check-circle' : ($a['tipe'] === 'error' ? 'x-circle' : 'info');
        echo "<div class='alert alert-{$a['tipe']} alert-dismissible fade show' role='alert'>
                <i data-lucide='{$icon}' class='icon-inline'></i> {$a['pesan']}
                <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
              </div>";
        unset($_SESSION['alert']);
    }
}
// Tambahkan di config.php
function highlight_search($text, $keyword) {
    if (empty($keyword)) return htmlspecialchars($text);
    $escaped = htmlspecialchars($text);
    $keyword_escaped = htmlspecialchars($keyword);
    return preg_replace('/(' . preg_quote($keyword_escaped, '/') . ')/i', 
        '<span class="highlight">$1</span>', $escaped);
}
?>