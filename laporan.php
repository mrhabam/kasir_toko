<?php
require_once 'config.php';
cek_login();
cek_admin();

// Parameter filter
 $filter_type = $_GET['type'] ?? 'harian';
 $filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
 $filter_bulan = $_GET['bulan'] ?? date('Y-m');
 $filter_tahun = $_GET['tahun'] ?? date('Y');

 $where = "t.status = 'selesai'";
 $params = [];
 $label_periode = '';

switch ($filter_type) {
    case 'harian':
        $where .= " AND DATE(t.tanggal) = ?";
        $params[] = $filter_tanggal;
        $label_periode = date('d F Y', strtotime($filter_tanggal));
        break;
    case 'bulanan':
        $where .= " AND DATE_FORMAT(t.tanggal, '%Y-%m') = ?";
        $params[] = $filter_bulan;
        $label_periode = date('F Y', strtotime($filter_bulan . '-01'));
        break;
    case 'tahunan':
        $where .= " AND YEAR(t.tanggal) = ?";
        $params[] = $filter_tahun;
        $label_periode = 'Tahun ' . $filter_tahun;
        break;
}

// Summary
 $stmt_summary = $conn->prepare("
    SELECT 
        COUNT(*) as total_transaksi,
        COALESCE(SUM(t.total),0) as total_pendapatan,
        COALESCE(SUM(t.bayar),0) as total_bayar,
        COALESCE(SUM(t.kembalian),0) as total_kembalian
    FROM transaksi t
    WHERE $where
");
 $stmt_summary->execute($params);
 $summary = $stmt_summary->fetch();

// Detail transaksi
 $stmt_detail = $conn->prepare("
    SELECT t.*, u.nama as nama_kasir,
           (SELECT COUNT(*) FROM detail_transaksi dt WHERE dt.id_transaksi = t.id) as jumlah_item
    FROM transaksi t
    JOIN users u ON t.id_user = u.id
    WHERE $where
    ORDER BY t.tanggal DESC
");
 $stmt_detail->execute($params);
 $transaksi_list = $stmt_detail->fetchAll();

// Barang terlaris
 $stmt_terlaris = $conn->prepare("
    SELECT b.nama_barang, b.kode_barang, SUM(dt.jumlah) as total_terjual, SUM(dt.subtotal) as total_pendapatan
    FROM detail_transaksi dt
    JOIN barang b ON dt.id_barang = b.id
    JOIN transaksi t ON dt.id_transaksi = t.id
    WHERE $where
    GROUP BY dt.id_barang
    ORDER BY total_terjual DESC
    LIMIT 10
");
 $stmt_terlaris->execute($params);
 $barang_terlaris = $stmt_terlaris->fetchAll();

// Penjualan per kasir
 $stmt_kasir = $conn->prepare("
    SELECT u.nama, u.username, COUNT(t.id) as total_transaksi, SUM(t.total) as total_penjualan
    FROM transaksi t
    JOIN users u ON t.id_user = u.id
    WHERE $where
    GROUP BY t.id_user
    ORDER BY total_penjualan DESC
");
 $stmt_kasir->execute($params);
 $penjualan_kasir = $stmt_kasir->fetchAll();

// Grafik data
 $chart_data = [];
if ($filter_type === 'bulanan') {
    $stmt_chart = $conn->prepare("
        SELECT DATE(t.tanggal) as tgl, SUM(t.total) as pendapatan, COUNT(*) as trx
        FROM transaksi t WHERE $where
        GROUP BY DATE(t.tanggal) ORDER BY tgl ASC
    ");
    $stmt_chart->execute($params);
    $chart_data = $stmt_chart->fetchAll();
} elseif ($filter_type === 'tahunan') {
    $stmt_chart = $conn->prepare("
        SELECT DATE_FORMAT(t.tanggal, '%Y-%m') as tgl, SUM(t.total) as pendapatan, COUNT(*) as trx
        FROM transaksi t WHERE $where
        GROUP BY DATE_FORMAT(t.tanggal, '%Y-%m') ORDER BY tgl ASC
    ");
    $stmt_chart->execute($params);
    $chart_data = $stmt_chart->fetchAll();
}

// Profit
 $stmt_profit = $conn->prepare("
    SELECT 
        SUM(dt.subtotal) as total_jual,
        SUM(dt.jumlah * b.harga_beli) as total_beli
    FROM detail_transaksi dt
    JOIN barang b ON dt.id_barang = b.id
    JOIN transaksi t ON dt.id_transaksi = t.id
    WHERE $where
");
 $stmt_profit->execute($params);
 $profit_data = $stmt_profit->fetch();
 $estimasi_profit = $profit_data['total_jual'] - $profit_data['total_beli'];
 $margin = $profit_data['total_jual'] > 0 ? ($estimasi_profit / $profit_data['total_jual']) * 100 : 0;

// Hitung total item terjual
 $total_item_terjual = array_sum(array_column($barang_terlaris, 'total_terjual'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-bg:#0F172A;--sidebar-hover:#1E293B;--main-bg:#F1F5F9;--card-bg:#FFF;--primary:#0D9488;--primary-light:#CCFBF1;--accent:#F59E0B;--accent-light:#FEF3C7;--danger:#EF4444;--danger-light:#FEE2E2;--text-dark:#0F172A;--text-body:#334155;--text-muted:#94A3B8;--border:#E2E8F0;--success:#10B981;--success-light:#D1FAE5}
        *{margin:0;padding:0;box-sizing:border-box}body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--main-bg);color:var(--text-body);min-height:100vh}
        .sidebar{position:fixed;left:0;top:0;bottom:0;width:260px;background:var(--sidebar-bg);color:#fff;z-index:1000;display:flex;flex-direction:column;transition:transform .3s}
        .sidebar-brand{padding:24px 20px;border-bottom:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:12px}
        .sidebar-brand .brand-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--primary),var(--accent));border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .sidebar-brand h5{font-weight:800;font-size:1rem;margin:0}.sidebar-brand small{color:var(--text-muted);font-size:.7rem}
        .sidebar-menu{flex:1;padding:16px 12px;overflow-y:auto}
        .menu-label{color:var(--text-muted);font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;padding:8px 12px 6px;margin-top:8px}
        .menu-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;color:#CBD5E1;text-decoration:none;font-size:.875rem;font-weight:500;transition:all .2s;margin-bottom:2px}
        .menu-item:hover{background:var(--sidebar-hover);color:#fff}.menu-item.active{background:var(--primary);color:#fff;box-shadow:0 4px 12px rgba(13,148,136,.3)}
        .menu-item svg{width:18px;height:18px;flex-shrink:0}
        .sidebar-footer{padding:16px 12px;border-top:1px solid rgba(255,255,255,.06)}
        .user-info{display:flex;align-items:center;gap:10px;padding:8px 12px;margin-bottom:8px}
        .user-avatar{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0}
        .user-info .user-name{font-weight:600;font-size:.85rem}.user-info .user-role{font-size:.7rem;color:var(--text-muted);text-transform:capitalize}
        .btn-logout{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;color:#FCA5A5;text-decoration:none;font-size:.85rem;font-weight:500;transition:all .2s;width:100%;border:none;background:none;cursor:pointer}
        .btn-logout:hover{background:rgba(239,68,68,.1);color:#EF4444}
        .main-content{margin-left:260px;min-height:100vh}
        .topbar{background:var(--card-bg);border-bottom:1px solid var(--border);padding:16px 28px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
        .topbar h4{font-weight:800;color:var(--text-dark);font-size:1.25rem}
        .content-area{padding:28px}
        .card-custom{background:var(--card-bg);border-radius:16px;border:1px solid var(--border);overflow:hidden}
        .card-header-custom{padding:18px 24px;border-bottom:1px solid var(--border);font-weight:700;color:var(--text-dark);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
        .form-control,.form-select{border:1px solid var(--border);border-radius:10px;padding:10px 14px;font-size:.9rem;transition:all .2s}
        .form-control:focus,.form-select:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(13,148,136,.15)}
        .btn-primary-custom{background:var(--primary);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-weight:600;transition:all .2s}
        .btn-primary-custom:hover{background:#0F766E;color:#fff}
        .table-card .table{margin:0}
        .table-card .table th{background:#F8FAFC;color:var(--text-muted);font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:12px 20px;border-bottom:1px solid var(--border)}
        .table-card .table td{padding:12px 20px;font-size:.875rem;border-bottom:1px solid #F1F5F9;vertical-align:middle}
        .stat-card{background:var(--card-bg);border-radius:16px;padding:24px;border:1px solid var(--border);transition:all .3s;position:relative;overflow:hidden}
        .stat-card:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,.08)}
        .stat-icon{width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;margin-bottom:16px}
        .stat-icon.teal{background:var(--primary-light);color:var(--primary)}
        .stat-icon.amber{background:var(--accent-light);color:var(--accent)}
        .stat-icon.green{background:var(--success-light);color:var(--success)}
        .stat-icon.blue{background:#DBEAFE;color:#3B82F6}
        .stat-card .stat-value{font-size:1.6rem;font-weight:800;color:var(--text-dark);line-height:1;margin-bottom:4px}
        .stat-card .stat-label{font-size:.8rem;color:var(--text-muted);font-weight:500}
        .tab-btn{padding:8px 16px;border-radius:8px;border:1px solid var(--border);background:#fff;color:var(--text-body);font-size:.85rem;font-weight:600;cursor:pointer;transition:all .2s}
        .tab-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
        .tab-btn:hover:not(.active){background:var(--main-bg)}
        .chart-bar-container{display:flex;align-items:flex-end;gap:4px;height:160px;padding:0 4px}
        .chart-bar-wrap{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px}
        .chart-bar{width:100%;border-radius:6px 6px 0 0;background:linear-gradient(180deg,var(--primary),#99F6E4);transition:all .3s;min-height:2px;cursor:pointer;position:relative}
        .chart-bar:hover{opacity:.8}
        .chart-bar-label{font-size:.65rem;color:var(--text-muted);text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}
        .chart-bar-value{font-size:.65rem;font-weight:700;color:var(--text-dark);text-align:center;white-space:nowrap}
        .rank-badge{width:24px;height:24px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800}
        .rank-1{background:#FEF3C7;color:#D97706}.rank-2{background:#F1F5F9;color:#64748B}.rank-3{background:#FED7AA;color:#C2410C}.rank-other{background:#F1F5F9;color:#94A3B8}
        .sidebar-toggle{display:none;background:none;border:none;color:var(--text-dark);cursor:pointer}
        .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}
        .badge-metode{padding:3px 8px;border-radius:6px;font-size:.7rem;font-weight:600;text-transform:capitalize}
        .badge-tunai{background:#DBEAFE;color:#2563EB}.badge-transfer{background:var(--accent-light);color:#D97706}
        @media(max-width:992px){.sidebar{transform:translateX(-100%)}.sidebar.show{transform:translateX(0)}.sidebar-overlay.show{display:block}.main-content{margin-left:0}.sidebar-toggle{display:block}}
        @media(max-width:576px){.content-area{padding:16px}.topbar{padding:12px 16px}.stat-card{padding:18px}.stat-card .stat-value{font-size:1.3rem}}

        /* ========== PRINT AREA (hidden on screen) ========== */
        .print-area{display:none}
        @media print{
            html,body{background:#fff!important;margin:0;padding:0}
            .sidebar,.topbar,.no-print,.main-content{display:none!important}
            .print-area{display:block!important;padding:0}
            .print-area *{color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
            .print-header{text-align:center;padding:24px 0 16px;border-bottom:3px double #000;margin-bottom:20px}
            .print-header h2{font-size:18pt;font-weight:800;margin:0 0 2px;letter-spacing:.5px}
            .print-header h3{font-size:13pt;font-weight:700;margin:0 0 8px;text-transform:uppercase}
            .print-header .print-meta{font-size:9pt;color:#555;margin:0;line-height:1.6}
            .print-section-title{font-size:11pt;font-weight:800;margin:20px 0 8px;padding:6px 12px;background:#f0f0f0;border-left:4px solid #000;text-transform:uppercase;letter-spacing:.5px}
            .print-table{width:100%;border-collapse:collapse;margin-bottom:6px;font-size:9pt}
            .print-table th,.print-table td{border:1px solid #999;padding:6px 10px;text-align:left;vertical-align:top}
            .print-table th{background:#e8e8e8;font-weight:700;font-size:8pt;text-transform:uppercase;letter-spacing:.3px}
            .print-table td{font-size:9pt}
            .print-table tr:nth-child(even) td{background:#fafafa}
            .print-table .text-right{text-align:right}
            .print-table .text-center{text-align:center}
            .print-table tfoot td{background:#e8e8e8!important;font-weight:800;font-size:10pt;border-top:2px solid #000}
            .print-summary-grid{display:grid;grid-template-columns:1fr 1fr;gap:0;border:1px solid #999;margin-bottom:4px}
            .print-summary-grid .sg-item{display:flex;justify-content:space-between;padding:7px 12px;border-bottom:1px solid #ddd;font-size:9pt}
            .print-summary-grid .sg-item:nth-child(odd){border-right:1px solid #ddd}
            .print-summary-grid .sg-item .sg-label{color:#555;font-weight:500}
            .print-summary-grid .sg-item .sg-value{font-weight:800}
            .print-footer{margin-top:30px;padding-top:16px;border-top:1px solid #ccc;display:flex;justify-content:space-between;font-size:8pt;color:#777}
            .print-signatures{margin-top:40px;display:flex;justify-content:space-between}
            .print-sig{text-align:center;width:180px}
            .print-sig .sig-line{margin-top:60px;border-bottom:1px solid #000;font-size:9pt;font-weight:600}
            .print-sig .sig-role{font-size:8pt;color:#555;margin-top:4px}
            .print-qr-info{margin-top:20px;padding:10px;background:#f9f9f9;border:1px dashed #ccc;font-size:7.5pt;color:#777;text-align:center}
            @page{margin:15mm 15mm 20mm 15mm;size:A4 portrait}
        }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand"><div class="brand-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div><div><h5>Kasir Digital</h5><small>AFANDER</small></div></div>
    <nav class="sidebar-menu">
        <div class="menu-label">Menu Utama</div>
        <a href="index.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
        <a href="transaksi.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>Transaksi Baru</a>
        <a href="riwayat.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>Riwayat Transaksi</a>
        <div class="menu-label">Manajemen Data</div>
        <a href="barang.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>Data Barang</a>
        <a href="kategori.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg>Kategori</a>
        <a href="pengguna.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Pengguna</a>
        <div class="menu-label">Laporan</div>
        <a href="laporan.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Laporan Penjualan</a>
    </nav>
    <div class="sidebar-footer">
        <div class="user-info"><div class="user-avatar"><?= strtoupper(mb_substr($_SESSION['user_nama'],0,2)) ?></div><div><div class="user-name"><?= htmlspecialchars($_SESSION['user_nama']) ?></div><div class="user-role"><?= $_SESSION['user_role'] ?></div></div></div>
        <a href="logout.php" class="btn-logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar</a>
    </div>
</aside>

<!-- ==================== SCREEN VIEW ==================== -->
<div class="main-content">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <h4>Laporan Penjualan</h4>
        </div>
        <button class="btn btn-primary-custom no-print" onclick="window.print()">
            <svg style="display:inline;vertical-align:middle;margin-right:6px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Cetak Laporan
        </button>
    </div>

    <div class="content-area">
        <!-- Filter Bar -->
        <div class="card-custom mb-4 no-print">
            <div style="padding:16px 20px">
                <form method="GET" action="" class="row g-2 align-items-end" style="display:flex;flex-wrap:wrap">
                    <div class="col-auto">
                        <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Tipe Laporan</label>
                        <div style="display:flex;gap:4px">
                            <button type="submit" name="type" value="harian" class="tab-btn <?= $filter_type==='harian'?'active':'' ?>">Harian</button>
                            <button type="submit" name="type" value="bulanan" class="tab-btn <?= $filter_type==='bulanan'?'active':'' ?>">Bulanan</button>
                            <button type="submit" name="type" value="tahunan" class="tab-btn <?= $filter_type==='tahunan'?'active':'' ?>">Tahunan</button>
                        </div>
                    </div>
                    <div class="col-auto">
                        <?php if ($filter_type === 'harian'): ?>
                            <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>" style="width:180px">
                        <?php elseif ($filter_type === 'bulanan'): ?>
                            <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Bulan</label>
                            <input type="month" name="bulan" class="form-control" value="<?= htmlspecialchars($filter_bulan) ?>" style="width:180px">
                        <?php else: ?>
                            <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Tahun</label>
                            <select name="tahun" class="form-select" style="width:120px">
                                <?php for ($y = date('Y'); $y >= 2020; $y--): ?>
                                <option value="<?= $y ?>" <?= $filter_tahun==$y?'selected':'' ?>><?= $y ?></option>
                                <?php endfor; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary-custom" style="height:44px">Tampilkan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Stat Cards -->
        <div class="row g-3 mb-4 no-print">
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon teal"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg></div>
                    <div class="stat-value"><?= $summary['total_transaksi'] ?></div>
                    <div class="stat-label">Total Transaksi</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon amber"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
                    <div class="stat-value"><?= format_rupiah($summary['total_pendapatan']) ?></div>
                    <div class="stat-label">Total Pendapatan</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon green"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg></div>
                    <div class="stat-value"><?= format_rupiah($estimasi_profit) ?></div>
                    <div class="stat-label">Estimasi Profit (<?= number_format($margin, 1) ?>%)</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg></div>
                    <div class="stat-value"><?= $summary['total_transaksi'] > 0 ? format_rupiah($summary['total_pendapatan'] / $summary['total_transaksi']) : 'Rp 0' ?></div>
                    <div class="stat-label">Rata-rata/Transaksi</div>
                </div>
            </div>
        </div>

        <!-- Grafik -->
        <?php if (!empty($chart_data) && $filter_type !== 'harian'): ?>
        <div class="card-custom mb-4 no-print">
            <div class="card-header-custom"><span>Grafik Penjualan</span></div>
            <div style="padding:24px">
                <div class="chart-bar-container">
                    <?php
                    $max_val = max(array_column($chart_data, 'pendapatan'));
                    foreach ($chart_data as $cd):
                        $height = $max_val > 0 ? max(2, ($cd['pendapatan'] / $max_val) * 140) : 2;
                        $label = $filter_type === 'bulanan' ? date('d', strtotime($cd['tgl'])) : date('M', strtotime($cd['tgl'] . '-01'));
                    ?>
                    <div class="chart-bar-wrap">
                        <div class="chart-bar-value"><?= format_rupiah($cd['pendapatan']) ?></div>
                        <div class="chart-bar" style="height:<?= $height ?>px" title="<?= $label ?>: <?= format_rupiah($cd['pendapatan']) ?> (<?= $cd['trx'] ?> trx)"></div>
                        <div class="chart-bar-label"><?= $label ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-3 mb-4 no-print">
            <div class="col-lg-6">
                <div class="card-custom table-card">
                    <div class="card-header-custom"><span>Barang Terlaris</span><span style="font-size:.8rem;color:var(--text-muted);font-weight:400">Top 10</span></div>
                    <?php if (empty($barang_terlaris)): ?>
                    <div style="padding:40px;text-align:center;color:var(--text-muted)">Tidak ada data penjualan</div>
                    <?php else: ?>
                    <table class="table">
                        <thead><tr><th>#</th><th>Barang</th><th style="text-align:center">Terjual</th><th style="text-align:right">Pendapatan</th></tr></thead>
                        <tbody>
                            <?php $i=1; foreach ($barang_terlaris as $b): ?>
                            <tr>
                                <td><span class="rank-badge rank-<?= $i<=3?$i:'other' ?>"><?= $i ?></span></td>
                                <td><div style="font-weight:600;color:var(--text-dark);font-size:.85rem"><?= htmlspecialchars($b['nama_barang']) ?></div><div style="font-size:.72rem;color:var(--text-muted)"><?= $b['kode_barang'] ?></div></td>
                                <td style="text-align:center"><strong><?= $b['total_terjual'] ?></strong></td>
                                <td style="text-align:right;font-weight:600"><?= format_rupiah($b['total_pendapatan']) ?></td>
                            </tr>
                            <?php $i++; endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card-custom table-card">
                    <div class="card-header-custom"><span>Penjualan per Kasir</span></div>
                    <?php if (empty($penjualan_kasir)): ?>
                    <div style="padding:40px;text-align:center;color:var(--text-muted)">Tidak ada data penjualan</div>
                    <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Kasir</th><th style="text-align:center">Transaksi</th><th style="text-align:right">Total Penjualan</th></tr></thead>
                        <tbody>
                            <?php foreach ($penjualan_kasir as $pk): ?>
                            <tr>
                                <td><div style="font-weight:600;color:var(--text-dark)"><?= htmlspecialchars($pk['nama']) ?></div><div style="font-size:.72rem;color:var(--text-muted)">@<?= $pk['username'] ?></div></td>
                                <td style="text-align:center"><strong><?= $pk['total_transaksi'] ?></strong></td>
                                <td style="text-align:right;font-weight:700;color:var(--primary)"><?= format_rupiah($pk['total_penjualan']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Detail Transaksi -->
        <div class="card-custom table-card no-print">
            <div class="card-header-custom"><span>Detail Transaksi (<?= count($transaksi_list) ?>)</span></div>
            <?php if (empty($transaksi_list)): ?>
            <div style="padding:48px;text-align:center;color:var(--text-muted)">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="display:block;margin:0 auto 12px;opacity:.3"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                Tidak ada transaksi pada periode ini
            </div>
            <?php else: ?>
            <div style="overflow-x:auto">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Tanggal</th><th>Kasir</th><th>Metode</th><th style="text-align:center">Item</th><th style="text-align:right">Total</th></tr></thead>
                    <tbody>
                        <?php foreach ($transaksi_list as $t): ?>
                        <tr>
                            <td><strong style="color:var(--text-dark);font-size:.85rem"><?= $t['kode_transaksi'] ?></strong></td>
                            <td><div style="font-size:.85rem"><?= date('d/m/Y', strtotime($t['tanggal'])) ?></div><div style="font-size:.75rem;color:var(--text-muted)"><?= date('H:i', strtotime($t['tanggal'])) ?></div></td>
                            <td><?= htmlspecialchars($t['nama_kasir']) ?></td>
                            <td><span class="badge-metode badge-<?= $t['metode_pembayaran'] ?>"><?= $t['metode_pembayaran'] ?></span></td>
                            <td style="text-align:center"><?= $t['jumlah_item'] ?></td>
                            <td style="text-align:right;font-weight:700"><?= format_rupiah($t['total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background:#F8FAFC">
                            <td colspan="5" style="padding:14px 20px;font-weight:800;color:var(--text-dark);text-align:right;font-size:.95rem">TOTAL</td>
                            <td style="padding:14px 20px;font-weight:800;color:var(--primary);text-align:right;font-size:1.05rem"><?= format_rupiah($summary['total_pendapatan']) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ==================== PRINT VIEW (tersembunyi di layar, muncul saat cetak) ==================== -->
<div class="print-area">

    <!-- Kop Laporan -->
    <div class="print-header">
        <h2>KASIR DIGITAL — AFANDER</h2>
        <h3>Laporan Penjualan</h3>
        <p class="print-meta">
            Periode : <strong><?= $label_periode ?></strong><br>
            Dicetak : <?= date('d F Y, H:i:s') ?> oleh <?= htmlspecialchars($_SESSION['user_nama']) ?>
        </p>
    </div>

    <!-- Ringkasan -->
    <div class="print-section-title">Ringkasan Penjualan</div>
    <div class="print-summary-grid">
        <div class="sg-item">
            <span class="sg-label">Total Transaksi</span>
            <span class="sg-value"><?= $summary['total_transaksi'] ?> trx</span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Total Pendapatan</span>
            <span class="sg-value"><?= format_rupiah($summary['total_pendapatan']) ?></span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Total Pembayaran</span>
            <span class="sg-value"><?= format_rupiah($summary['total_bayar']) ?></span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Total Kembalian</span>
            <span class="sg-value"><?= format_rupiah($summary['total_kembalian']) ?></span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Total Item Terjual</span>
            <span class="sg-value"><?= $total_item_terjual ?> item</span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Rata-rata / Transaksi</span>
            <span class="sg-value"><?= $summary['total_transaksi'] > 0 ? format_rupiah($summary['total_pendapatan'] / $summary['total_transaksi']) : 'Rp 0' ?></span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Estimasi Profit</span>
            <span class="sg-value"><?= format_rupiah($estimasi_profit) ?></span>
        </div>
        <div class="sg-item">
            <span class="sg-label">Margin Profit</span>
            <span class="sg-value"><?= number_format($margin, 1) ?>%</span>
        </div>
    </div>

    <!-- Barang Terlaris -->
    <?php if (!empty($barang_terlaris)): ?>
    <div class="print-section-title">Barang Terlaris (Top 10)</div>
    <table class="print-table">
        <thead>
            <tr>
                <th class="text-center" style="width:30px">No</th>
                <th>Kode Barang</th>
                <th>Nama Barang</th>
                <th class="text-center">Qty Terjual</th>
                <th class="text-right">Pendapatan</th>
            </tr>
        </thead>
        <tbody>
            <?php $no=1; foreach ($barang_terlaris as $b): ?>
            <tr>
                <td class="text-center"><?= $no ?></td>
                <td><?= htmlspecialchars($b['kode_barang']) ?></td>
                <td><?= htmlspecialchars($b['nama_barang']) ?></td>
                <td class="text-center"><?= $b['total_terjual'] ?></td>
                <td class="text-right"><?= format_rupiah($b['total_pendapatan']) ?></td>
            </tr>
            <?php $no++; endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right"><strong>Total</strong></td>
                <td class="text-center"><strong><?= $total_item_terjual ?></strong></td>
                <td class="text-right"><strong><?= format_rupiah(array_sum(array_column($barang_terlaris, 'total_pendapatan'))) ?></strong></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <!-- Penjualan per Kasir -->
    <?php if (!empty($penjualan_kasir)): ?>
    <div class="print-section-title">Penjualan per Kasir</div>
    <table class="print-table">
        <thead>
            <tr>
                <th class="text-center" style="width:30px">No</th>
                <th>Nama Kasir</th>
                <th>Username</th>
                <th class="text-center">Jumlah Transaksi</th>
                <th class="text-right">Total Penjualan</th>
                <th class="text-right">Kontribusi (%)</th>
            </tr>
        </thead>
        <tbody>
            <?php $no=1; $total_all_penjualan = array_sum(array_column($penjualan_kasir, 'total_penjualan')); foreach ($penjualan_kasir as $pk):
                $kontribusi = $total_all_penjualan > 0 ? ($pk['total_penjualan'] / $total_all_penjualan) * 100 : 0;
            ?>
            <tr>
                <td class="text-center"><?= $no ?></td>
                <td><?= htmlspecialchars($pk['nama']) ?></td>
                <td>@<?= $pk['username'] ?></td>
                <td class="text-center"><?= $pk['total_transaksi'] ?></td>
                <td class="text-right"><?= format_rupiah($pk['total_penjualan']) ?></td>
                <td class="text-right"><?= number_format($kontribusi, 1) ?>%</td>
            </tr>
            <?php $no++; endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right"><strong>Total</strong></td>
                <td class="text-center"><strong><?= $summary['total_transaksi'] ?></strong></td>
                <td class="text-right"><strong><?= format_rupiah($total_all_penjualan) ?></strong></td>
                <td class="text-right"><strong>100%</strong></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <!-- Detail Transaksi -->
    <div class="print-section-title">Detail Transaksi (<?= count($transaksi_list) ?>)</div>
    <?php if (empty($transaksi_list)): ?>
    <p style="text-align:center;padding:20px;color:#777;font-size:10pt">Tidak ada transaksi pada periode ini.</p>
    <?php else: ?>
    <table class="print-table">
        <thead>
            <tr>
                <th class="text-center" style="width:30px">No</th>
                <th>Kode Transaksi</th>
                <th>Tanggal</th>
                <th>Waktu</th>
                <th>Kasir</th>
                <th class="text-center">Metode</th>
                <th class="text-center">Item</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php $no=1; foreach ($transaksi_list as $t): ?>
            <tr>
                <td class="text-center"><?= $no ?></td>
                <td><?= $t['kode_transaksi'] ?></td>
                <td><?= date('d/m/Y', strtotime($t['tanggal'])) ?></td>
                <td><?= date('H:i:s', strtotime($t['tanggal'])) ?></td>
                <td><?= htmlspecialchars($t['nama_kasir']) ?></td>
                <td class="text-center" style="text-transform:capitalize"><?= $t['metode_pembayaran'] ?></td>
                <td class="text-center"><?= $t['jumlah_item'] ?></td>
                <td class="text-right"><?= format_rupiah($t['total']) ?></td>
            </tr>
            <?php $no++; endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7" class="text-right"><strong>GRAND TOTAL PENDAPATAN</strong></td>
                <td class="text-right"><strong><?= format_rupiah($summary['total_pendapatan']) ?></strong></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <!-- Grafik Teks (ringkasan harian saat bulanan/tahunan) -->
    <?php if (!empty($chart_data) && $filter_type !== 'harian'): ?>
    <div class="print-section-title">Ringkasan <?= $filter_type === 'bulanan' ? 'Harian' : 'Bulanan' ?></div>
    <table class="print-table">
        <thead>
            <tr>
                <th class="text-center" style="width:30px">No</th>
                <th><?= $filter_type === 'bulanan' ? 'Tanggal' : 'Bulan' ?></th>
                <th class="text-center">Jumlah Transaksi</th>
                <th class="text-right">Pendapatan</th>
            </tr>
        </thead>
        <tbody>
            <?php $no=1; foreach ($chart_data as $cd):
                $tgl_label = $filter_type === 'bulanan' ? date('d F Y', strtotime($cd['tgl'])) : date('F Y', strtotime($cd['tgl'] . '-01'));
            ?>
            <tr>
                <td class="text-center"><?= $no ?></td>
                <td><?= $tgl_label ?></td>
                <td class="text-center"><?= $cd['trx'] ?></td>
                <td class="text-right"><?= format_rupiah($cd['pendapatan']) ?></td>
            </tr>
            <?php $no++; endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right"><strong>Total</strong></td>
                <td class="text-center"><strong><?= array_sum(array_column($chart_data, 'trx')) ?></strong></td>
                <td class="text-right"><strong><?= format_rupiah(array_sum(array_column($chart_data, 'pendapatan'))) ?></strong></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <!-- Tanda Tangan -->
    <div class="print-signatures">
        <div class="print-sig">
            <div class="sig-role">Kasir</div>
            <div class="sig-line"><?= htmlspecialchars($_SESSION['user_nama']) ?></div>
        </div>
        <div class="print-sig">
            <div class="sig-role">Admin / Pemilik</div>
            <div class="sig-line">____________________</div>
        </div>
    </div>

    <!-- Footer cetak -->
    <div class="print-qr-info">
        Dokumen ini dicetak secara otomatis dari Sistem Kasir Digital AFANDER pada <?= date('d/m/Y H:i:s') ?>. <br>
        Laporan ini bersifat rahasia dan hanya untuk keperluan internal.
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}
</script>
</body>
</html>