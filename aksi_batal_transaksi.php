<?php
require_once 'config.php';

// Set header JSON PERTAMA - sebelum output apapun
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Cek login
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesi tidak valid']);
    exit;
}

// Hanya admin
if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Hanya admin yang dapat membatalkan transaksi']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);

    if ($id === 0) {
        echo json_encode(['success' => false, 'message' => 'ID transaksi tidak valid']);
        exit;
    }

    $conn->beginTransaction();

    // Lock & cek transaksi
    $stmt = $conn->prepare("SELECT * FROM transaksi WHERE id = ? AND status = 'selesai' FOR UPDATE");
    $stmt->execute([$id]);
    $trx = $stmt->fetch();

    if (!$trx) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'message' => 'Transaksi tidak ditemukan atau sudah dibatalkan']);
        exit;
    }

    // Ambil detail & kembalikan stok
    $stmt_items = $conn->prepare("SELECT id_barang, jumlah FROM detail_transaksi WHERE id_transaksi = ?");
    $stmt_items->execute([$id]);
    $items = $stmt_items->fetchAll();

    $stmt_stok = $conn->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");
    $jumlah_dikembalikan = 0;
    foreach ($items as $item) {
        $stmt_stok->execute([$item['jumlah'], $item['id_barang']]);
        $jumlah_dikembalikan += $item['jumlah'];
    }

    // Update status - HANYA status, tidak ada kolom tanggal_batal
    $stmt_update = $conn->prepare("UPDATE transaksi SET status = 'batal' WHERE id = ?");
    $stmt_update->execute([$id]);

    // Log (opsional - abaikan jika tabel log_aktivitas belum ada)
    try {
        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (id_user, aksi, deskripsi, tanggal) VALUES (?, 'batal_transaksi', ?, NOW())");
        $stmt_log->execute([
            $_SESSION['user_id'],
            "Membatalkan transaksi {$trx['kode_transaksi']} senilai " . format_rupiah($trx['total']) . ", stok {$jumlah_dikembalikan} item dikembalikan"
        ]);
    } catch (Exception $e) {
        // Tabel log belum ada, abaikan
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => "Transaksi {$trx['kode_transaksi']} dibatalkan. {$jumlah_dikembalikan} item stok dikembalikan."
    ]);
    exit;

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Batal transaksi error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()]);
    exit;
}
?>
