<?php
// =============================================
// proses_transaksi.php
// Menerima data transaksi dari transaksi.php
// Menyimpan ke tabel: transaksi & detail_transaksi
// Mengurangi stok di tabel: barang
// PENTING: Generate kode DALAM transaction untuk mencegah duplicate
// =============================================
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesi tidak valid']);
    exit();
}

// Ambil data JSON dari request body
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || empty($input['items'])) {
    echo json_encode(['success' => false, 'message' => 'Data transaksi tidak lengkap']);
    exit();
}

$items = $input['items'];
$total = (float) ($input['total'] ?? 0);
$bayar = (float) ($input['bayar'] ?? 0);
$kembalian = (float) ($input['kembalian'] ?? 0);
$metode = $_POST['metode_pembayaran'] ?? $input['metode_pembayaran'] ?? 'Tunai';
$id_user = $_SESSION['user_id'];

try {
    $conn->beginTransaction();

    // 1. Generate kode transaksi dengan lock untuk mencegah duplicate
    // PENTING: Ini DALAM transaction, jadi lock terjaga sampai commit
    $tanggal = date('Ymd');
    $query = "SELECT COALESCE(MAX(CAST(SUBSTRING(kode_transaksi, -4) AS UNSIGNED)), 0) as last_num 
              FROM transaksi 
              WHERE DATE(tanggal) = CURDATE() 
              AND kode_transaksi LIKE ? 
              FOR UPDATE";
    
    $stmt = $conn->prepare($query);
    $stmt->execute(['TRX-' . $tanggal . '-%']);
    $data = $stmt->fetch();
    
    $nomor = ($data['last_num'] ?? 0) + 1;
    $kodeTransaksi = 'TRX-' . $tanggal . '-' . str_pad($nomor, 4, '0', STR_PAD_LEFT);

    // 2. Validasi stok sebelum insert (dengan FOR UPDATE lock)
    foreach ($items as $item) {
        $idBarang = (int) $item['id_barang'];
        $jumlah = (int) $item['jumlah'];
        
        $s = $conn->prepare("SELECT stok FROM barang WHERE id = ? FOR UPDATE");
        $s->execute([$idBarang]);
        $b = $s->fetch();
        
        if (!$b || $b['stok'] < $jumlah) {
            throw new Exception('Stok barang tidak cukup (ID: ' . $idBarang . ')');
        }
    }

    // 3. Insert ke tabel transaksi
    $now = date('Y-m-d H:i:s');
    $insertTrx = $conn->prepare("
        INSERT INTO transaksi (kode_transaksi, id_user, tanggal, total, bayar, kembalian, metode_pembayaran, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'selesai', ?)
    ");
    
    $insertTrx->execute([
        $kodeTransaksi,
        $id_user,
        $now,
        (float) $total,
        (float) $bayar,
        (float) $kembalian,
        $metode,
        $now
    ]);

    $idTransaksi = $conn->lastInsertId();

    // 4. Insert ke detail_transaksi & kurangi stok
    $ins = $conn->prepare("INSERT INTO detail_transaksi (id_transaksi, id_barang, harga, jumlah, subtotal) VALUES (?, ?, ?, ?, ?)");
    $stk = $conn->prepare("UPDATE barang SET stok = stok - ?, updated_at = ? WHERE id = ?");
    
    foreach ($items as $item) {
        $idBarang = (int) $item['id_barang'];
        $harga = (float) $item['harga'];
        $jumlah = (int) $item['jumlah'];
        $subtotal = (float) $item['subtotal'];

        $ins->execute([$idTransaksi, $idBarang, $harga, $jumlah, $subtotal]);
        $stk->execute([$jumlah, $now, $idBarang]);
    }

    // 5. Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'kode_transaksi' => $kodeTransaksi,
        'id_transaksi' => $idTransaksi,
        'created_at' => $now,
        'message' => 'Transaksi berhasil diproses'
    ]);

} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
