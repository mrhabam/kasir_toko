<?php
require_once 'config.php';
cek_login();

// Ambil ID transaksi
 $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id === 0) {
    set_alert('ID transaksi tidak valid', 'danger');
    header('Location: riwayat.php');
    exit;
}

// Query data transaksi
 $stmt = $conn->prepare("
    SELECT t.*, u.nama as nama_kasir, u.id as id_kasir
    FROM transaksi t
    JOIN users u ON t.id_user = u.id
    WHERE t.id = ?
");
 $stmt->execute([$id]);
 $transaksi = $stmt->fetch();

if (!$transaksi) {
    set_alert('Transaksi tidak ditemukan', 'danger');
    header('Location: riwayat.php');
    exit;
}

// Query detail items
 $stmt_items = $conn->prepare("
    SELECT dt.*, b.nama_barang, b.kode_barang, b.berat
    FROM detail_transaksi dt
    JOIN barang b ON dt.id_barang = b.id
    WHERE dt.id_transaksi = ?
    ORDER BY dt.id ASC
");
 $stmt_items->execute([$id]);
 $items = $stmt_items->fetchAll();

// Query toko info (dari settings atau hardcoded)
 $nama_toko = 'AFANDER';
 $alamat_toko = 'Jl. Contoh No. 123';
 $telp_toko = '0812-3456-7890';

// Cek apakah ini permintaan cetak
 $is_print = isset($_GET['print']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk <?= $transaksi['kode_transaksi'] ?> - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0F172A;
            --sidebar-hover: #1E293B;
            --main-bg: #F1F5F9;
            --card-bg: #FFF;
            --primary: #0D9488;
            --primary-light: #CCFBF1;
            --accent: #F59E0B;
            --accent-light: #FEF3C7;
            --danger: #EF4444;
            --danger-light: #FEE2E2;
            --success: #22C55E;
            --success-light: #DCFCE7;
            --text-dark: #0F172A;
            --text-body: #334155;
            --text-muted: #94A3B8;
            --border: #E2E8F0;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--main-bg); color: var(--text-body); min-height: 100vh; }
        
        /* Sidebar */
        .sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 260px; background: var(--sidebar-bg); color: #fff; z-index: 1000; display: flex; flex-direction: column; transition: transform .3s; }
        .sidebar-brand { padding: 24px 20px; border-bottom: 1px solid rgba(255,255,255,.06); display: flex; align-items: center; gap: 12px; }
        .sidebar-brand .brand-icon { width: 40px; height: 40px; background: linear-gradient(135deg, var(--primary), var(--accent)); border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .sidebar-brand h5 { font-weight: 800; font-size: 1rem; margin: 0; }
        .sidebar-brand small { color: var(--text-muted); font-size: .7rem; }
        .sidebar-menu { flex: 1; padding: 16px 12px; overflow-y: auto; }
        .menu-label { color: var(--text-muted); font-size: .65rem; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; padding: 8px 12px 6px; margin-top: 8px; }
        .menu-item { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-radius: 10px; color: #CBD5E1; text-decoration: none; font-size: .875rem; font-weight: 500; transition: all .2s; margin-bottom: 2px; }
        .menu-item:hover { background: var(--sidebar-hover); color: #fff; }
        .menu-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(13,148,136,.3); }
        .menu-item svg { width: 18px; height: 18px; flex-shrink: 0; }
        .sidebar-footer { padding: 16px 12px; border-top: 1px solid rgba(255,255,255,.06); }
        .user-info { display: flex; align-items: center; gap: 10px; padding: 8px 12px; margin-bottom: 8px; }
        .user-avatar { width: 36px; height: 36px; border-radius: 10px; background: linear-gradient(135deg, var(--primary), var(--accent)); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .85rem; flex-shrink: 0; }
        .user-info .user-name { font-weight: 600; font-size: .85rem; }
        .user-info .user-role { font-size: .7rem; color: var(--text-muted); text-transform: capitalize; }
        .btn-logout { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 10px; color: #FCA5A5; text-decoration: none; font-size: .85rem; font-weight: 500; transition: all .2s; width: 100%; border: none; background: none; cursor: pointer; }
        .btn-logout:hover { background: rgba(239,68,68,.1); color: #EF4444; }
        
        .main-content { margin-left: 260px; min-height: 100vh; }
        .topbar { background: var(--card-bg); border-bottom: 1px solid var(--border); padding: 16px 28px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar h4 { font-weight: 800; color: var(--text-dark); font-size: 1.25rem; }
        .content-area { padding: 28px; }
        .card-custom { background: var(--card-bg); border-radius: 16px; border: 1px solid var(--border); overflow: hidden; }
        
        /* Buttons */
        .btn-primary-custom { background: var(--primary); color: #fff; border: none; border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; font-size: .875rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary-custom:hover { background: #0F766E; color: #fff; }
        .btn-outline-custom { background: transparent; color: var(--text-body); border: 1px solid var(--border); border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; font-size: .875rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-outline-custom:hover { background: var(--main-bg); color: var(--text-dark); }
        .btn-danger-custom { background: var(--danger); color: #fff; border: none; border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; font-size: .875rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-danger-custom:hover { background: #DC2626; color: #fff; }
        .btn-success-custom { background: var(--success); color: #fff; border: none; border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; font-size: .875rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-success-custom:hover { background: #16A34A; color: #fff; }
        
        .sidebar-toggle { display: none; background: none; border: none; color: var(--text-dark); cursor: pointer; }
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 999; }
        
        /* Struk Styles */
        .receipt-container { max-width: 400px; margin: 0 auto; }
        .receipt-paper {
            background: #fff;
            border-radius: 4px;
            box-shadow: 0 4px 24px rgba(0,0,0,.08);
            padding: 32px 24px;
            position: relative;
        }
        .receipt-paper::before,
        .receipt-paper::after {
            content: '';
            position: absolute;
            left: 0; right: 0;
            height: 12px;
            background: 
                radial-gradient(circle at 8px 0, transparent 6px, var(--main-bg) 6px);
            background-size: 16px 12px;
        }
        .receipt-paper::before { top: -12px; }
        .receipt-paper::after { bottom: -12px; transform: rotate(180deg); }
        
        .receipt-header { text-align: center; padding-bottom: 16px; border-bottom: 2px dashed var(--border); margin-bottom: 16px; }
        .receipt-header .toko-name { font-weight: 800; font-size: 1.25rem; color: var(--text-dark); letter-spacing: .05em; }
        .receipt-header .toko-alamat { font-size: .75rem; color: var(--text-muted); margin-top: 4px; line-height: 1.4; }
        .receipt-header .toko-telp { font-size: .75rem; color: var(--text-muted); }
        
        .receipt-info { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: .8rem; }
        .receipt-info .label { color: var(--text-muted); }
        .receipt-info .value { color: var(--text-dark); font-weight: 600; }
        
        .receipt-divider { border: none; border-top: 1px dashed var(--border); margin: 12px 0; }
        
        .receipt-items { margin-bottom: 8px; }
        .receipt-item { display: flex; justify-content: space-between; align-items: flex-start; padding: 8px 0; border-bottom: 1px dotted #F1F5F9; }
        .receipt-item:last-child { border-bottom: none; }
        .receipt-item .item-info { flex: 1; }
        .receipt-item .item-name { font-size: .85rem; font-weight: 600; color: var(--text-dark); }
        .receipt-item .item-detail { font-size: .75rem; color: var(--text-muted); margin-top: 2px; }
        .receipt-item .item-price { text-align: right; min-width: 100px; }
        .receipt-item .item-price .price { font-size: .85rem; font-weight: 600; color: var(--text-dark); }
        .receipt-item .item-price .subtotal { font-size: .75rem; color: var(--text-muted); margin-top: 2px; }
        
        .receipt-totals { padding-top: 12px; }
        .receipt-total-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; font-size: .85rem; }
        .receipt-total-row.grand { border-top: 2px solid var(--text-dark); margin-top: 8px; padding-top: 12px; }
        .receipt-total-row.grand .total-label { font-weight: 800; font-size: 1rem; color: var(--text-dark); }
        .receipt-total-row.grand .total-value { font-weight: 800; font-size: 1.1rem; color: var(--primary); }
        
        .receipt-footer { text-align: center; padding-top: 16px; border-top: 2px dashed var(--border); margin-top: 16px; }
        .receipt-footer .terima-kasih { font-weight: 700; font-size: .9rem; color: var(--text-dark); }
        .receipt-footer .tagline { font-size: .75rem; color: var(--text-muted); margin-top: 4px; }
        .receipt-footer .barcode { margin-top: 16px; font-family: 'Courier New', monospace; font-size: .65rem; letter-spacing: 3px; color: var(--text-dark); }
        
        /* Detail Cards */
        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .detail-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 12px; padding: 16px 20px; }
        .detail-card .detail-label { font-size: .75rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .05em; margin-bottom: 6px; }
        .detail-card .detail-value { font-size: 1rem; font-weight: 700; color: var(--text-dark); }
        .detail-card .detail-value.primary { color: var(--primary); }
        .detail-card .detail-value.accent { color: var(--accent); }
        
        .badge-status { padding: 4px 12px; border-radius: 8px; font-size: .8rem; font-weight: 600; }
        .badge-selesai { background: var(--success-light); color: var(--success); }
        .badge-batal { background: var(--danger-light); color: var(--danger); }
        .badge-tunai { background: #DBEAFE; color: #2563EB; }
        .badge-transfer { background: var(--accent-light); color: #D97706; }
        
        /* Action bar */
        .action-bar { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 24px; }
        
        /* Modal */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 2000; align-items: center; justify-content: center; padding: 20px; }
        .modal-overlay.show { display: flex; }
        .modal-box { background: #fff; border-radius: 16px; width: 100%; max-width: 420px; overflow: hidden; animation: modalIn .2s ease; }
        @keyframes modalIn { from { opacity: 0; transform: scale(.95) translateY(-10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid var(--border); }
        .modal-header h5 { font-weight: 700; color: var(--text-dark); margin: 0; }
        .modal-body { padding: 24px; }
        .modal-footer { padding: 16px 24px; border-top: 1px solid var(--border); display: flex; gap: 12px; justify-content: flex-end; }
        
        /* Toast */
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 3000; }
        .toast-item { background: #fff; border-radius: 12px; padding: 16px 20px; box-shadow: 0 8px 32px rgba(0,0,0,.12); display: flex; align-items: center; gap: 12px; margin-bottom: 8px; animation: toastIn .3s ease; min-width: 300px; border-left: 4px solid var(--success); }
        .toast-item.danger { border-left-color: var(--danger); }
        @keyframes toastIn { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }
        .toast-item .toast-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .toast-item .toast-icon.success { background: var(--success-light); color: var(--success); }
        .toast-item .toast-icon.danger { background: var(--danger-light); color: var(--danger); }
        .toast-item .toast-text { flex: 1; }
        .toast-item .toast-title { font-weight: 700; font-size: .85rem; color: var(--text-dark); }
        .toast-item .toast-msg { font-size: .8rem; color: var(--text-muted); margin-top: 2px; }
        
        /* Print Styles */
        @media print {
            body { background: #fff !important; }
            .sidebar, .topbar, .action-bar, .no-print, .sidebar-overlay { display: none !important; }
            .main-content { margin-left: 0 !important; }
            .content-area { padding: 0 !important; }
            .detail-section { display: none !important; }
            .receipt-container { max-width: 80mm; margin: 0 auto; }
            .receipt-paper { box-shadow: none !important; padding: 8mm 4mm !important; }
            .receipt-paper::before, .receipt-paper::after { display: none !important; }
            .receipt-header .toko-name { font-size: 14pt !important; }
            .receipt-item .item-name { font-size: 10pt !important; }
            .receipt-total-row.grand .total-value { font-size: 12pt !important; }
        }
        
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .sidebar-overlay.show { display: block; }
            .main-content { margin-left: 0; }
            .sidebar-toggle { display: block; }
        }
        @media (max-width: 576px) {
            .content-area { padding: 16px; }
            .topbar { padding: 12px 16px; }
            .action-bar { flex-direction: column; }
            .action-bar .btn-primary-custom,
            .action-bar .btn-outline-custom,
            .action-bar .btn-danger-custom { width: 100%; justify-content: center; }
            .detail-grid { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
    
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
            </div>
            <div><h5>Kasir Pakaian</h5><small>AFANDER</small></div>
        </div>
        <nav class="sidebar-menu">
            <div class="menu-label">Menu Utama</div>
            <a href="index.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
            <a href="transaksi.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>Transaksi Baru</a>
            <a href="riwayat.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>Riwayat Transaksi</a>
            <?php if ($_SESSION['user_role'] === 'admin'): ?>
            <div class="menu-label">Manajemen Data</div>
            <a href="barang.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>Data Barang</a>
            <a href="kategori.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg>Kategori</a>
            <a href="pengguna.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Pengguna</a>
            <div class="menu-label">Laporan</div>
            <a href="laporan.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Laporan Penjualan</a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar"><?= strtoupper(mb_substr($_SESSION['user_nama'], 0, 2)) ?></div>
                <div><div class="user-name"><?= htmlspecialchars($_SESSION['user_nama']) ?></div><div class="user-role"><?= $_SESSION['user_role'] ?></div></div>
            </div>
            <a href="logout.php" class="btn-logout">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar
            </a>
        </div>
    </aside>

    <div class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <div style="display:flex;align-items:center;gap:12px">
                <button class="sidebar-toggle" onclick="toggleSidebar()">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h4>Detail Transaksi</h4>
            </div>
            <a href="riwayat.php" class="btn btn-outline-custom no-print">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                Kembali
            </a>
        </div>

        <div class="content-area">
            <!-- Action Buttons -->
            <div class="action-bar no-print">
                <button onclick="window.print()" class="btn-primary-custom">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    Cetak Struk
                </button>
                <button onclick="downloadStruk()" class="btn-outline-custom">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download Struk
                </button>
                <?php if ($transaksi['status'] === 'selesai' && $_SESSION['user_role'] === 'admin'): ?>
                <button onclick="showCancelModal()" class="btn-danger-custom" style="margin-left:auto">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    Batalkan Transaksi
                </button>
                <?php endif; ?>
            </div>

            <!-- Detail Info Cards -->
            <div class="detail-section no-print" style="margin-bottom:28px">
                <div class="detail-grid">
                    <div class="detail-card">
                        <div class="detail-label">Kode Transaksi</div>
                        <div class="detail-value"><?= $transaksi['kode_transaksi'] ?></div>
                    </div>
                    <div class="detail-card">
                        <div class="detail-label">Tanggal & Waktu</div>
                        <div class="detail-value"><?= date('d/m/Y', strtotime($transaksi['tanggal'])) ?></div>
                        <div style="font-size:.8rem;color:var(--text-muted)"><?= date('H:i:s', strtotime($transaksi['tanggal'])) ?></div>
                    </div>
                    <div class="detail-card">
                        <div class="detail-label">Kasir</div>
                        <div class="detail-value"><?= htmlspecialchars($transaksi['nama_kasir']) ?></div>
                    </div>
                    <div class="detail-card">
                        <div class="detail-label">Status</div>
                        <div class="detail-value">
                            <span class="badge-status badge-<?= $transaksi['status'] ?>">
                                <?= ucfirst($transaksi['status']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="detail-card">
                        <div class="detail-label">Metode Pembayaran</div>
                        <div class="detail-value">
                            <span class="badge-status badge-<?= $transaksi['metode_pembayaran'] ?>">
                                <?= ucfirst($transaksi['metode_pembayaran']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="detail-card">
                        <div class="detail-label">Total Item</div>
                        <div class="detail-value"><?= count($items) ?> item</div>
                    </div>
                </div>
            </div>

            <!-- Receipt / Struk -->
            <div class="receipt-container" id="receiptArea">
                <div class="receipt-paper">
                    <!-- Header Struk -->
                    <div class="receipt-header">
                        <div class="toko-name"><?= $nama_toko ?></div>
                        <div class="toko-alamat"><?= $alamat_toko ?></div>
                        <div class="toko-telp">Telp: <?= $telp_toko ?></div>
                    </div>

                    <!-- Info Transaksi -->
                    <div class="receipt-info">
                        <div><span class="label">No. </span><span class="value"><?= $transaksi['kode_transaksi'] ?></span></div>
                        <div><span class="label">Kasir: </span><span class="value"><?= htmlspecialchars($transaksi['nama_kasir']) ?></span></div>
                    </div>
                    <div class="receipt-info">
                        <div><span class="label">Tgl: </span><span class="value"><?= date('d/m/Y H:i', strtotime($transaksi['tanggal'])) ?></span></div>
                        <div><span class="label">Bayar: </span><span class="value"><?= ucfirst($transaksi['metode_pembayaran']) ?></span></div>
                    </div>

                    <hr class="receipt-divider">

                    <!-- Daftar Barang -->
                    <div class="receipt-items">
                        <?php foreach ($items as $item): ?>
                        <div class="receipt-item">
                            <div class="item-info">
                                <div class="item-name"><?= htmlspecialchars($item['nama_barang']) ?></div>
                                <div class="item-detail">
                                    <?= $item['jumlah'] ?> x <?= format_rupiah($item['harga']) ?>
                                    <?php if (!empty($item['berat'])): ?>
                                        &bull; <?= $item['berat'] ?>g
                                    <?php endif; ?>
                                    <?php if ($item['diskon'] > 0): ?>
                                        &bull; Disc <?= $item['diskon'] ?>%
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="item-price">
                                <div class="price"><?= format_rupiah($item['subtotal']) ?></div>
                                <?php if ($item['diskon'] > 0): ?>
                                <div class="subtotal" style="text-decoration:line-through"><?= format_rupiah($item['jumlah'] * $item['harga']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <hr class="receipt-divider">

                    <!-- Total -->
                    <div class="receipt-totals">
                        <?php 
                        $total_diskon = 0;
                        foreach ($items as $item) {
                            if ($item['diskon'] > 0) {
                                $total_diskon += ($item['jumlah'] * $item['harga']) - $item['subtotal'];
                            }
                        }
                        ?>
                        <?php if ($total_diskon > 0): ?>
                        <div class="receipt-total-row">
                            <span style="color:var(--text-muted)">Total Diskon</span>
                            <span style="color:var(--danger);font-weight:600">-<?= format_rupiah($total_diskon) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="receipt-total-row grand">
                            <span class="total-label">TOTAL</span>
                            <span class="total-value"><?= format_rupiah($transaksi['total']) ?></span>
                        </div>
                        <div class="receipt-total-row" style="margin-top:8px">
                            <span style="color:var(--text-muted)">Bayar</span>
                            <span style="font-weight:600"><?= format_rupiah($transaksi['bayar']) ?></span>
                        </div>
                        <div class="receipt-total-row">
                            <span style="color:var(--text-muted)">Kembali</span>
                            <span style="font-weight:700;color:var(--primary)"><?= format_rupiah($transaksi['kembalian']) ?></span>
                        </div>
                    </div>

                    <!-- Footer Struk -->
                    <div class="receipt-footer">
                        <div class="terima-kasih">TERIMA KASIH</div>
                        <div class="tagline">Barang yang sudah dibeli tidak dapat dikembalikan</div>
                        <div class="barcode">||| <?= $transaksi['kode_transaksi'] ?> |||</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Batal -->
    <div class="modal-overlay" id="cancelModal">
        <div class="modal-box">
            <div class="modal-header">
                <h5>Konfirmasi Pembatalan</h5>
            </div>
            <div class="modal-body">
                <div style="text-align:center;margin-bottom:16px">
                    <div style="width:56px;height:56px;border-radius:50%;background:var(--danger-light);display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    </div>
                    <p style="font-size:.9rem;color:var(--text-body);margin:0">
                        Apakah Anda yakin ingin membatalkan transaksi <strong><?= $transaksi['kode_transaksi'] ?></strong>?
                    </p>
                    <p style="font-size:.8rem;color:var(--text-muted);margin:8px 0 0">
                        Stok barang akan dikembalikan. Tindakan ini tidak dapat dibatalkan.
                    </p>
                </div>
                <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:10px;padding:12px 16px;font-size:.8rem;color:#991B1B">
                    <strong>Perhatian:</strong> Pembatalan akan mengembalikan stok barang yang terjual pada transaksi ini.
                </div>
            </div>
            <div class="modal-footer">
                <button onclick="hideCancelModal()" class="btn-outline-custom" style="padding:8px 16px">Batal</button>
                <button onclick="cancelTransaction()" class="btn-danger-custom" style="padding:8px 16px" id="btnCancelSubmit">
                    Ya, Batalkan
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('show');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }

    function showCancelModal() {
        document.getElementById('cancelModal').classList.add('show');
    }

    function hideCancelModal() {
        document.getElementById('cancelModal').classList.remove('show');
    }

    function showToast(type, title, msg) {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast-item ${type}`;
        toast.innerHTML = `
            <div class="toast-icon ${type}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    ${type === 'success' ? '<polyline points="20 6 9 17 4 12"/>' : '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>'}
                </svg>
            </div>
            <div class="toast-text">
                <div class="toast-title">${title}</div>
                <div class="toast-msg">${msg}</div>
            </div>
        `;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            toast.style.transition = 'all .3s';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    }

    function cancelTransaction() {
        const btn = document.getElementById('btnCancelSubmit');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Membatalkan...';

        fetch('aksi_batal_transaksi.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: <?= $transaksi['id'] ?>, _token: '<?= $_SESSION['csrf_token'] ?? '' ?>' })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                hideCancelModal();
                showToast('success', 'Berhasil', data.message);
                setTimeout(() => window.location.href = 'riwayat.php', 1500);
            } else {
                showToast('danger', 'Gagal', data.message);
                btn.disabled = false;
                btn.textContent = 'Ya, Batalkan';
            }
        })
        .catch(() => {
            showToast('danger', 'Error', 'Terjadi kesalahan koneksi');
            btn.disabled = false;
            btn.textContent = 'Ya, Batalkan';
        });
    }

    function downloadStruk() {
        const receipt = document.getElementById('receiptArea').innerHTML;
        const html = `<!DOCTYPE html>
<html><head><meta charset="UTF-8">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Plus Jakarta Sans', sans-serif; padding: 20px; }
    .receipt-container { max-width: 80mm; margin: 0 auto; }
    .receipt-paper { padding: 8mm 4mm; }
    .receipt-header { text-align: center; padding-bottom: 12px; border-bottom: 2px dashed #ccc; margin-bottom: 12px; }
    .toko-name { font-weight: 800; font-size: 14pt; }
    .toko-alamat, .toko-telp { font-size: 8pt; color: #666; }
    .receipt-info { display: flex; justify-content: space-between; font-size: 8pt; margin-bottom: 8px; }
    .receipt-info .label { color: #888; }
    .receipt-info .value { font-weight: 600; }
    .receipt-divider { border: none; border-top: 1px dashed #ccc; margin: 10px 0; }
    .receipt-item { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px dotted #eee; font-size: 8pt; }
    .item-name { font-weight: 600; }
    .item-detail { color: #888; margin-top: 2px; }
    .item-price { text-align: right; }
    .price { font-weight: 600; }
    .receipt-totals { padding-top: 8px; }
    .receipt-total-row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 9pt; }
    .receipt-total-row.grand { border-top: 2px solid #000; margin-top: 6px; padding-top: 8px; }
    .receipt-total-row.grand .total-label { font-weight: 800; font-size: 10pt; }
    .receipt-total-row.grand .total-value { font-weight: 800; font-size: 11pt; }
    .receipt-footer { text-align: center; padding-top: 12px; border-top: 2px dashed #ccc; margin-top: 12px; }
    .terima-kasih { font-weight: 700; font-size: 9pt; }
    .tagline { font-size: 7pt; color: #888; margin-top: 4px; }
    .barcode { margin-top: 12px; font-family: 'Courier New', monospace; font-size: 6pt; letter-spacing: 2px; }
    .receipt-paper::before, .receipt-paper::after { display: none !important; }
</style></head><body>${receipt}</body></html>`;

        const blob = new Blob([html], { type: 'text/html' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'struk-<?= $transaksi['kode_transaksi'] ?>.html';
        a.click();
        URL.revokeObjectURL(url);
    }

    // Close modal on overlay click
    document.getElementById('cancelModal').addEventListener('click', function(e) {
        if (e.target === this) hideCancelModal();
    });

    // Keyboard shortcut
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') hideCancelModal();
        if (e.ctrlKey && e.key === 'p') {
            e.preventDefault();
            window.print();
        }
    });
    </script>
</body>
</html>