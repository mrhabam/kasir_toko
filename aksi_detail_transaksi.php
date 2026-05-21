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

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$is_struk = isset($_GET['struk']);

if ($id === 0) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    exit;
}

try {
    // Ambil data transaksi
    $stmt = $conn->prepare("SELECT t.*, u.nama as nama_kasir FROM transaksi t JOIN users u ON t.id_user = u.id WHERE t.id = ?");
    $stmt->execute([$id]);
    $trx = $stmt->fetch();

    if (!$trx) {
        echo json_encode(['success' => false, 'message' => 'Transaksi tidak ditemukan']);
        exit;
    }

    // Ambil detail items
    $stmt_items = $conn->prepare("SELECT dt.*, b.nama_barang, b.kode_barang FROM detail_transaksi dt JOIN barang b ON dt.id_barang = b.id WHERE dt.id_transaksi = ? ORDER BY dt.id ASC");
    $stmt_items->execute([$id]);
    $items = $stmt_items->fetchAll();

    // Hitung total diskon (safe)
    $total_diskon = 0;
    foreach ($items as $it) {
        $diskon = isset($it['diskon']) ? (float)$it['diskon'] : 0;
        if ($diskon > 0) {
            $total_diskon += ($it['jumlah'] * $it['harga']) - $it['subtotal'];
        }
    }

    $data = [
        'id'                => (int)$trx['id'],
        'kode_transaksi'    => $trx['kode_transaksi'],
        'tanggal_format'    => date('d/m/Y H:i', strtotime($trx['tanggal'])),
        'nama_kasir'        => $trx['nama_kasir'],
        'metode_pembayaran' => $trx['metode_pembayaran'],
        'status'            => $trx['status'],
        'total'             => (float)$trx['total'],
        'bayar'             => (float)$trx['bayar'],
        'kembalian'         => (float)$trx['kembalian'],
        'items'             => array_map(function($it) {
            return [
                'id'          => (int)$it['id'],
                'kode_barang' => $it['kode_barang'],
                'nama_barang' => $it['nama_barang'],
                'jumlah'      => (int)$it['jumlah'],
                'harga'       => (float)$it['harga'],
                'diskon'      => isset($it['diskon']) ? (float)$it['diskon'] : 0,
                'subtotal'    => (float)$it['subtotal'],
            ];
        }, $items),
        'total_diskon'      => (float)$total_diskon,
    ];

    // Jika request struk saja
    if ($is_struk) {
        $items_struk = '';
        foreach ($items as $it) {
            $diskon = isset($it['diskon']) ? (float)$it['diskon'] : 0;
            $old_price = $diskon > 0 ? '<div style="font-size:7pt;color:#888;text-decoration:line-through;margin-top:1px">' . format_rupiah($it['jumlah'] * $it['harga']) . '</div>' : '';
            $disc_text = $diskon > 0 ? ' &bull; Disc ' . $diskon . '%' : '';
            $items_struk .= "
            <div style='display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dotted #eee'>
                <div style='flex:1'>
                    <div style='font-size:9pt;font-weight:600'>" . htmlspecialchars($it['nama_barang']) . "</div>
                    <div style='font-size:7.5pt;color:#888'>{$it['jumlah']} x " . format_rupiah($it['harga']) . "$disc_text</div>
                </div>
                <div style='text-align:right;min-width:80px;padding-left:8px'>
                    <div style='font-size:9pt;font-weight:600'>" . format_rupiah($it['subtotal']) . "</div>
                    $old_price
                </div>
            </div>";
        }

        $diskon_row = $total_diskon > 0 ? "<div style='display:flex;justify-content:space-between;padding:4px 0;font-size:8pt'><span style='color:#888'>Diskon</span><span style='color:#EF4444;font-weight:600'>-" . format_rupiah($total_diskon) . "</span></div>" : '';

        $struk_html = "
        <div style='font-family:Plus Jakarta Sans,sans-serif;padding:6mm 4mm;color:#334155'>
            <div style='text-align:center;padding-bottom:10px;border-bottom:2px dashed #ccc;margin-bottom:10px'>
                <div style='font-weight:800;font-size:13pt;letter-spacing:.04em'>AFANDER</div>
                <div style='font-size:7.5pt;color:#888;margin-top:3px;line-height:1.4'>Kasir Pakaian<br>Jl. Contoh No. 123 &bull; 0812-3456-7890</div>
            </div>
            <div style='display:flex;justify-content:space-between;font-size:7.5pt;margin-bottom:6px'>
                <div><span style='color:#888'>No: </span><span style='font-weight:600'>" . htmlspecialchars($trx['kode_transaksi']) . "</span></div>
                <div><span style='color:#888'>Kasir: </span><span style='font-weight:600'>" . htmlspecialchars($trx['nama_kasir']) . "</span></div>
            </div>
            <div style='display:flex;justify-content:space-between;font-size:7.5pt;margin-bottom:8px'>
                <div><span style='color:#888'>Tgl: </span><span style='font-weight:600'>" . date('d/m/Y H:i', strtotime($trx['tanggal'])) . "</span></div>
                <div><span style='color:#888'>Bayar: </span><span style='font-weight:600;text-transform:capitalize'>" . htmlspecialchars($trx['metode_pembayaran']) . "</span></div>
            </div>
            <hr style='border:none;border-top:1px dashed #ccc;margin:0 0 6px'>
            $items_struk
            <hr style='border:none;border-top:1px dashed #ccc;margin:6px 0'>
            <div>
                $diskon_row
                <div style='display:flex;justify-content:space-between;border-top:2px solid #000;margin-top:6px;padding-top:8px'>
                    <span style='font-weight:800;font-size:10pt'>TOTAL</span>
                    <span style='font-weight:800;font-size:11pt;color:#0D9488'>" . format_rupiah($trx['total']) . "</span>
                </div>
                <div style='display:flex;justify-content:space-between;padding:4px 0;font-size:8pt;margin-top:4px'>
                    <span style='color:#888'>Bayar</span>
                    <span style='font-weight:600'>" . format_rupiah($trx['bayar']) . "</span>
                </div>
                <div style='display:flex;justify-content:space-between;padding:4px 0;font-size:8pt'>
                    <span style='color:#888'>Kembali</span>
                    <span style='font-weight:700;color:#0D9488'>" . format_rupiah($trx['kembalian']) . "</span>
                </div>
            </div>
            <div style='text-align:center;padding-top:10px;border-top:2px dashed #ccc;margin-top:10px'>
                <div style='font-weight:700;font-size:8.5pt'>TERIMA KASIH</div>
                <div style='font-size:7pt;color:#888;margin-top:3px'>Barang yang sudah dibeli tidak dapat dikembalikan</div>
                <div style='margin-top:10px;font-family:Courier New,monospace;font-size:5.5pt;letter-spacing:2px;opacity:.5'>||| " . htmlspecialchars($trx['kode_transaksi']) . " |||</div>
            </div>
        </div>";

        echo json_encode(['success' => true, 'struk_html' => $struk_html]);
        exit;
    }

    // Response normal detail
    echo json_encode(['success' => true, 'data' => $data]);
    exit;

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    exit;
}
?>
