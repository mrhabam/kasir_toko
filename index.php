<?php
require_once 'config.php';
cek_login();

// ========== DATA HARI INI ==========
 $today = date('Y-m-d');

 $stmt_today = $conn->prepare("
    SELECT 
        COALESCE(COUNT(*), 0) as total_trx,
        COALESCE(SUM(total), 0) as total_pendapatan
    FROM transaksi 
    WHERE DATE(tanggal) = ? AND status = 'selesai'
");
 $stmt_today->execute([$today]);
 $today_data = $stmt_today->fetch();

// ========== DATA BULAN INI ==========
 $month_start = date('Y-m-01');
 $month_end = date('Y-m-t');

 $stmt_month = $conn->prepare("
    SELECT 
        COALESCE(COUNT(*), 0) as total_trx,
        COALESCE(SUM(total), 0) as total_pendapatan
    FROM transaksi 
    WHERE DATE(tanggal) BETWEEN ? AND ? AND status = 'selesai'
");
 $stmt_month->execute([$month_start, $month_end]);
 $month_data = $stmt_month->fetch();

// ========== TOTAL BARANG ==========
 $stmt_barang = $conn->query("SELECT COUNT(*) FROM barang");
 $total_barang = $stmt_barang->fetchColumn();

// ========== STOK RENDAH ==========
 $stok_rendah = $conn->query("SELECT COUNT(*) FROM barang WHERE stok <= 5")->fetchColumn();

// ========== BARANG STOK RENDAH DETAIL ==========
 $stmt_low = $conn->query("
    SELECT b.nama_barang, b.stok, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id
    WHERE b.stok <= 5
    ORDER BY b.stok ASC
    LIMIT 8
");
 $low_stock_items = $stmt_low->fetchAll();

// ========== BARANG TERLARIS ==========
 $stmt_best = $conn->query("
    SELECT b.nama_barang, b.kode_barang, COALESCE(SUM(dt.jumlah), 0) as total_terjual
    FROM barang b
    LEFT JOIN detail_transaksi dt ON b.id = dt.id_barang
    LEFT JOIN transaksi t ON dt.id_transaksi = t.id AND t.status = 'selesai'
    GROUP BY b.id
    HAVING total_terjual > 0
    ORDER BY total_terjual DESC
    LIMIT 8
");
 $best_sellers = $stmt_best->fetchAll();

// ========== PENDAPATAN CHART (DARI 18/05/2026) ==========
 $chart_start_str = '2026-05-18';
 $chart_data = [];
 $chart_labels = [];
 $chart_mode = 'daily';
 $total_chart_items = 0;

 $start_dt = new DateTime($chart_start_str);
 $end_dt = new DateTime($today);
 $end_dt->modify('+1 day');

if ($start_dt <= $end_dt) {
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start_dt, $interval, $end_dt);
    $daily_data = [];

    foreach ($period as $d) {
        $date_str = $d->format('Y-m-d');
        $stmt_c = $conn->prepare("SELECT COALESCE(SUM(total), 0) as pendapatan FROM transaksi WHERE DATE(tanggal) = ? AND status = 'selesai'");
        $stmt_c->execute([$date_str]);
        $daily_data[$date_str] = (float)$stmt_c->fetch()['pendapatan'];
    }

    $total_days = count($daily_data);

    if ($total_days <= 35) {
        $chart_mode = 'daily';
        foreach ($daily_data as $date_str => $val) {
            $chart_labels[] = (new DateTime($date_str))->format('d/m');
            $chart_data[] = $val;
        }
    } else {
        $chart_mode = 'weekly';
        $week_label_start = null;
        $week_sum = 0;

        foreach ($daily_data as $date_str => $val) {
            $dt = new DateTime($date_str);
            $dow = (int)$dt->format('N');

            if ($week_label_start === null) {
                $week_label_start = $dt->format('d/m');
            }

            $week_sum += $val;

            if ($dow === 7 || $date_str === $today) {
                $week_label_end = $dt->format('d/m');
                $chart_labels[] = $week_label_start === $week_label_end
                    ? $week_label_start
                    : $week_label_start . '-' . $week_label_end;
                $chart_data[] = $week_sum;
                $week_label_start = null;
                $week_sum = 0;
            }
        }
    }
}

 $max_chart = max($chart_data) ?: 1;
 $total_chart_items = count($chart_data);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0F172A; --sidebar-hover: #1E293B;
            --main-bg: #F1F5F9; --card-bg: #FFF;
            --primary: #0D9488; --primary-light: #CCFBF1; --primary-dark: #0F766E;
            --accent: #F59E0B; --accent-light: #FEF3C7;
            --danger: #EF4444; --danger-light: #FEE2E2;
            --success: #22C55E; --success-light: #DCFCE7;
            --info: #2563EB; --info-light: #DBEAFE;
            --purple: #8B5CF6; --purple-light: #EDE9FE;
            --text-dark: #0F172A; --text-body: #334155;
            --text-muted: #94A3B8; --border: #E2E8F0;
        }
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--main-bg); color: var(--text-body); min-height: 100vh; }

        /* ===== SIDEBAR ===== */
        .sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 260px; background: var(--sidebar-bg); color: #fff; z-index: 1000; display: flex; flex-direction: column; transition: transform .3s ease; }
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
        .btn-logout:hover { background: rgba(239,68,68,.1); color: var(--danger); }

        /* ===== MAIN ===== */
        .main-content { margin-left: 260px; min-height: 100vh; }
        .topbar { background: var(--card-bg); border-bottom: 1px solid var(--border); padding: 16px 28px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-left { display: flex; align-items: center; gap: 12px; }
        .topbar h4 { font-weight: 800; color: var(--text-dark); font-size: 1.25rem; margin: 0; }
        .topbar-date { font-size: .8rem; color: var(--text-muted); font-weight: 500; }
        .content-area { padding: 28px; }

        /* ===== WELCOME BANNER ===== */
        .welcome-banner { background: linear-gradient(135deg, #0F766E 0%, #0D9488 40%, #14B8A6 100%); border-radius: 20px; padding: 32px 36px; color: #fff; position: relative; overflow: hidden; margin-bottom: 28px; }
        .welcome-banner::before { content: ''; position: absolute; top: -40px; right: -40px; width: 200px; height: 200px; background: rgba(255,255,255,.06); border-radius: 50%; }
        .welcome-banner::after { content: ''; position: absolute; bottom: -60px; right: 80px; width: 140px; height: 140px; background: rgba(255,255,255,.04); border-radius: 50%; }
        .welcome-banner h2 { font-weight: 800; font-size: 1.5rem; margin-bottom: 6px; position: relative; z-index: 1; }
        .welcome-banner p { font-size: .9rem; opacity: .85; margin: 0; position: relative; z-index: 1; }
        .welcome-banner .wb-stats { display: flex; gap: 32px; margin-top: 20px; position: relative; z-index: 1; flex-wrap: wrap; }
        .welcome-banner .wb-stat-val { font-size: 1.4rem; font-weight: 800; }
        .welcome-banner .wb-stat-label { font-size: .75rem; opacity: .7; margin-top: 2px; }

        /* ===== STAT CARDS ===== */
        .stat-card { background: var(--card-bg); border-radius: 16px; border: 1px solid var(--border); padding: 22px 24px; transition: transform .2s, box-shadow .2s; position: relative; overflow: hidden; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(0,0,0,.07); }
        .stat-card .sc-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; margin-bottom: 16px; }
        .stat-card .sc-value { font-size: 1.6rem; font-weight: 800; color: var(--text-dark); line-height: 1.2; }
        .stat-card .sc-label { font-size: .8rem; color: var(--text-muted); font-weight: 500; margin-top: 4px; }
        .stat-card .sc-trend { display: inline-flex; align-items: center; gap: 4px; font-size: .75rem; font-weight: 600; margin-top: 10px; padding: 3px 8px; border-radius: 6px; }
        .sc-trend.up { background: var(--success-light); color: var(--success); }
        .sc-trend.down { background: var(--danger-light); color: var(--danger); }
        .sc-trend.neutral { background: #F1F5F9; color: var(--text-muted); }

        /* ===== CARD PANEL ===== */
        .panel { background: var(--card-bg); border-radius: 16px; border: 1px solid var(--border); overflow: hidden; }
        .panel-header { padding: 18px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
        .panel-header h6 { font-weight: 700; color: var(--text-dark); margin: 0; font-size: .95rem; }
        .panel-header .ph-badge { font-size: .75rem; color: var(--text-muted); font-weight: 400; }
        .panel-body { padding: 20px 24px; }

        /* ===== MINI CHART (LENGKAP) ===== */
        .chart-scroll { overflow-x: auto; overflow-y: hidden; padding-bottom: 4px; }
        .chart-scroll::-webkit-scrollbar { height: 4px; }
        .chart-scroll::-webkit-scrollbar-track { background: transparent; }
        .chart-scroll::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }
        .mini-chart { display: flex; align-items: flex-end; gap: 6px; height: 150px; padding-top: 10px; min-width: max-content; }
        .mini-chart .mc-col { flex: 0 0 auto; width: 42px; display: flex; flex-direction: column; align-items: center; gap: 8px; }
        .mini-chart .mc-bar-wrap { width: 100%; height: 108px; display: flex; align-items: flex-end; justify-content: center; }
        .mini-chart .mc-bar { width: 28px; border-radius: 6px 6px 2px 2px; background: linear-gradient(180deg, var(--primary), var(--primary-dark)); transition: height .6s cubic-bezier(.21,1.02,.73,1); position: relative; min-height: 4px; cursor: pointer; }
        .mini-chart .mc-bar.today { background: linear-gradient(180deg, #0F766E, #0D9488); box-shadow: 0 4px 14px rgba(13,148,136,.35); }
        .mini-chart .mc-bar.zero { background: var(--border); }
        .mini-chart .mc-bar .mc-tooltip { position: absolute; bottom: calc(100% + 8px); left: 50%; transform: translateX(-50%); background: var(--text-dark); color: #fff; font-size: .68rem; font-weight: 600; padding: 5px 10px; border-radius: 8px; white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity .2s; z-index: 5; }
        .mini-chart .mc-bar .mc-tooltip::after { content: ''; position: absolute; top: 100%; left: 50%; transform: translateX(-50%); border: 5px solid transparent; border-top-color: var(--text-dark); }
        .mini-chart .mc-bar:hover .mc-tooltip { opacity: 1; }
        .mini-chart .mc-label { font-size: .65rem; color: var(--text-muted); font-weight: 500; white-space: nowrap; max-width: 50px; overflow: hidden; text-overflow: ellipsis; text-align: center; }
        .mini-chart .mc-label.today { color: var(--primary-dark); font-weight: 700; }
        .chart-period { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
        .chart-period .cp-pill { font-size: .72rem; font-weight: 600; background: var(--primary-light); color: var(--primary-dark); padding: 4px 10px; border-radius: 6px; }
        .chart-period .cp-mode { font-size: .72rem; font-weight: 600; background: var(--accent-light); color: #D97706; padding: 4px 10px; border-radius: 6px; }
        .chart-period .cp-range { font-size: .78rem; color: var(--text-muted); font-weight: 500; }

        /* ===== BEST SELLERS ===== */
        .bs-item { display: flex; align-items: center; gap: 14px; padding: 12px 0; border-bottom: 1px solid #F1F5F9; }
        .bs-item:last-child { border-bottom: none; }
        .bs-rank { width: 28px; height: 28px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: .78rem; flex-shrink: 0; }
        .bs-rank.gold { background: #FEF3C7; color: #D97706; }
        .bs-rank.silver { background: #F1F5F9; color: #64748B; }
        .bs-rank.bronze { background: #FED7AA; color: #C2410C; }
        .bs-rank.normal { background: #F8FAFC; color: var(--text-muted); }
        .bs-info { flex: 1; min-width: 0; }
        .bs-name { font-weight: 600; font-size: .85rem; color: var(--text-dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .bs-code { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
        .bs-qty { font-weight: 800; font-size: .9rem; color: var(--primary); flex-shrink: 0; }
        .bs-qty span { font-size: .7rem; font-weight: 500; color: var(--text-muted); }

        /* ===== LOW STOCK ===== */
        .ls-item { display: flex; align-items: center; gap: 14px; padding: 12px 0; border-bottom: 1px solid #F1F5F9; }
        .ls-item:last-child { border-bottom: none; }
        .ls-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
        .ls-dot.red { background: var(--danger); box-shadow: 0 0 8px rgba(239,68,68,.3); }
        .ls-dot.orange { background: var(--accent); box-shadow: 0 0 8px rgba(245,158,11,.3); }
        .ls-info { flex: 1; min-width: 0; }
        .ls-name { font-weight: 600; font-size: .85rem; color: var(--text-dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ls-cat { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
        .ls-stock { font-weight: 800; font-size: .9rem; flex-shrink: 0; padding: 4px 10px; border-radius: 8px; }
        .ls-stock.danger { background: var(--danger-light); color: var(--danger); }
        .ls-stock.warning { background: var(--accent-light); color: #D97706; }

        /* ===== QUICK ACTIONS ===== */
        .qa-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .qa-btn { display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 20px 12px; border-radius: 14px; border: 1px solid var(--border); background: #fff; text-decoration: none; color: var(--text-body); transition: all .2s; cursor: pointer; }
        .qa-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(13,148,136,.1); border-color: var(--primary); color: var(--primary); }
        .qa-btn .qa-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: var(--primary-light); color: var(--primary); }
        .qa-btn .qa-text { font-size: .8rem; font-weight: 600; text-align: center; }

        /* ===== EMPTY STATE ===== */
        .empty-state { text-align: center; padding: 32px 20px; color: var(--text-muted); }
        .empty-state svg { margin-bottom: 12px; opacity: .25; }
        .empty-state p { font-size: .85rem; margin: 0; }

        /* ===== BUTTONS ===== */
        .btn-primary-custom { background: var(--primary); color: #fff; border: none; border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; font-size: .85rem; }
        .btn-primary-custom:hover { background: var(--primary-dark); color: #fff; }

        .sidebar-toggle { display: none; background: none; border: none; color: var(--text-dark); cursor: pointer; }
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 999; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .sidebar-overlay.show { display: block; }
            .main-content { margin-left: 0; }
            .sidebar-toggle { display: block; }
        }
        @media (max-width: 768px) {
            .welcome-banner { padding: 24px; }
            .welcome-banner h2 { font-size: 1.2rem; }
            .welcome-banner .wb-stats { gap: 20px; }
            .qa-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 576px) {
            .content-area { padding: 16px; }
            .topbar { padding: 12px 16px; }
            .welcome-banner .wb-stats { flex-direction: column; gap: 8px; }
            .qa-grid { grid-template-columns: 1fr 1fr; gap: 8px; }
            .qa-btn { padding: 14px 8px; }
            .mini-chart { height: 120px; }
            .mini-chart .mc-bar-wrap { height: 80px; }
            .mini-chart .mc-col { width: 36px; }
            .mini-chart .mc-bar { width: 24px; }
        }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div>
        <div><h5>Kasir Digital</h5><small>AFANDER</small></div>
    </div>
    <nav class="sidebar-menu">
        <div class="menu-label">Menu Utama</div>
        <a href="index.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
        <a href="transaksi.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>Transaksi Baru</a>
        <a href="riwayat.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>Riwayat Transaksi</a>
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
        <a href="logout.php" class="btn-logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar</a>
    </div>
</aside>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <div>
                <h4>Dashboard</h4>
                <div class="topbar-date"><?= date('l, d F Y', strtotime($today)) ?></div>
            </div>
        </div>
        <a href="transaksi.php" class="btn-primary-custom">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Transaksi Baru
        </a>
    </div>

    <div class="content-area">
        <?= tampil_alert() ?>

        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <h2>Selamat Datang, <?= htmlspecialchars($_SESSION['user_nama']) ?>!</h2>
            <p>Berikut ringkasan performa toko Anda hari ini.</p>
            <div class="wb-stats">
                <div class="wb-stat-item">
                    <div class="wb-stat-val"><?= $today_data['total_trx'] ?></div>
                    <div class="wb-stat-label">Transaksi Hari Ini</div>
                </div>
                <div class="wb-stat-item">
                    <div class="wb-stat-val"><?= format_rupiah($today_data['total_pendapatan']) ?></div>
                    <div class="wb-stat-label">Pendapatan Hari Ini</div>
                </div>
                <div class="wb-stat-item">
                    <div class="wb-stat-val"><?= $month_data['total_trx'] ?></div>
                    <div class="wb-stat-label">Transaksi Bulan Ini</div>
                </div>
                <div class="wb-stat-item">
                    <div class="wb-stat-val"><?= format_rupiah($month_data['total_pendapatan']) ?></div>
                    <div class="wb-stat-label">Pendapatan Bulan Ini</div>
                </div>
            </div>
        </div>

        <!-- Stat Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="sc-icon" style="background:var(--primary-light);color:var(--primary)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </div>
                    <div class="sc-value"><?= $today_data['total_trx'] ?></div>
                    <div class="sc-label">Transaksi Hari Ini</div>
                    <div class="sc-trend neutral">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Hari ini
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="sc-icon" style="background:var(--primary-light);color:var(--primary)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                    </div>
                    <div class="sc-value" style="font-size:1.3rem"><?= format_rupiah($today_data['total_pendapatan']) ?></div>
                    <div class="sc-label">Pendapatan Hari Ini</div>
                    <div class="sc-trend neutral">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Hari ini
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="sc-icon" style="background:var(--primary-light);color:var(--primary)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                    </div>
                    <div class="sc-value"><?= $total_barang ?></div>
                    <div class="sc-label">Total Barang</div>
                    <div class="sc-trend neutral">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="18" height="18" rx="2"/></svg>
                        Terdaftar
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="sc-icon" style="background:<?= $stok_rendah > 0 ? 'var(--danger-light)' : 'var(--primary-light)' ?>;color:<?= $stok_rendah > 0 ? 'var(--danger)' : 'var(--primary)' ?>">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <div class="sc-value"><?= $stok_rendah ?></div>
                    <div class="sc-label">Stok Rendah (≤5)</div>
                    <div class="sc-trend <?= $stok_rendah > 0 ? 'down' : 'up' ?>">
                        <?php if ($stok_rendah > 0): ?>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/></svg>
                        Perlu restok
                        <?php else: ?>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        Stok aman
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Grid: Chart + Quick Actions -->
        <div class="row g-3 mb-4">
            <!-- CHART PANEL (ini yang sebelumnya hilang wrapper-nya) -->
            <div class="col-lg-8">
                <div class="panel" style="height:100%">
                    <div class="panel-header">
                        <h6>Pendapatan Harian</h6>
                        <a href="laporan.php" style="font-size:.8rem;color:var(--primary);text-decoration:none;font-weight:600">Lihat Laporan →</a>
                    </div>
                    <div class="panel-body">
                        <div class="chart-period">
                            <span class="cp-pill"><?= $total_chart_items ?> <?= $chart_mode === 'weekly' ? 'minggu' : 'hari' ?></span>
                            <?php if ($chart_mode === 'weekly'): ?>
                            <span class="cp-mode">Per Minggu</span>
                            <?php endif; ?>
                            <span class="cp-range">18/05/2026 — <?= date('d/m/Y', strtotime($today)) ?></span>
                        </div>
                        <div class="chart-scroll">
                            <div class="mini-chart">
                                <?php if (empty($chart_data)): ?>
                                <div style="width:100%;display:flex;align-items:center;justify-content:center;height:100px;color:var(--text-muted);font-size:.85rem">Belum ada data periode ini</div>
                                <?php else: ?>
                                <?php foreach ($chart_data as $i => $val):
                                    $height_pct = $max_chart > 0 ? max(4, ($val / $max_chart) * 100) : 4;
                                    $is_last = ($i === $total_chart_items - 1);
                                    $is_zero = ($val == 0);
                                    $tooltip_prefix = $chart_mode === 'weekly' ? 'Minggu ' : '';
                                ?>
                                <div class="mc-col">
                                    <div class="mc-bar-wrap">
                                        <div class="mc-bar <?= $is_last ? 'today' : '' ?> <?= $is_zero ? 'zero' : '' ?>" style="height:<?= $height_pct ?>%">
                                            <div class="mc-tooltip"><?= $tooltip_prefix ?><?= $chart_labels[$i] ?><br><?= format_rupiah($val) ?></div>
                                        </div>
                                    </div>
                                    <div class="mc-label <?= $is_last ? 'today' : '' ?>"><?= $chart_labels[$i] ?></div>
                                </div>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="col-lg-4">
                <div class="panel" style="height:100%">
                    <div class="panel-header">
                        <h6>Akses Cepat</h6>
                    </div>
                    <div class="panel-body">
                        <div class="qa-grid">
                            <a href="transaksi.php" class="qa-btn">
                                <div class="qa-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>
                                </div>
                                <div class="qa-text">Transaksi Baru</div>
                            </a>
                            <a href="riwayat.php" class="qa-btn">
                                <div class="qa-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                </div>
                                <div class="qa-text">Riwayat</div>
                            </a>
                            <?php if ($_SESSION['user_role'] === 'admin'): ?>
                            <a href="barang.php" class="qa-btn">
                                <div class="qa-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                                </div>
                                <div class="qa-text">Kelola Barang</div>
                            </a>
                            <a href="laporan.php" class="qa-btn">
                                <div class="qa-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                                </div>
                                <div class="qa-text">Laporan</div>
                            </a>
                            <?php else: ?>
                            <a href="logout.php" class="qa-btn">
                                <div class="qa-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                </div>
                                <div class="qa-text">Keluar</div>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Grid -->
        <div class="row g-3">
            <!-- Best Sellers -->
            <div class="col-lg-6">
                <div class="panel" style="height:100%">
                    <div class="panel-header">
                        <h6>Barang Terlaris</h6>
                        <span class="ph-badge">Berdasarkan jumlah terjual</span>
                    </div>
                    <div class="panel-body" style="padding-top:8px;padding-bottom:8px">
                        <?php if (empty($best_sellers)): ?>
                        <div class="empty-state">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                            <p>Belum ada data penjualan</p>
                        </div>
                        <?php else: ?>
                        <?php foreach ($best_sellers as $idx => $bs): ?>
                        <?php $rank_class = $idx === 0 ? 'gold' : ($idx === 1 ? 'silver' : ($idx === 2 ? 'bronze' : 'normal')); ?>
                        <div class="bs-item">
                            <div class="bs-rank <?= $rank_class ?>"><?= $idx + 1 ?></div>
                            <div class="bs-info">
                                <div class="bs-name"><?= htmlspecialchars($bs['nama_barang']) ?></div>
                                <div class="bs-code"><?= htmlspecialchars($bs['kode_barang']) ?></div>
                            </div>
                            <div class="bs-qty"><?= $bs['total_terjual'] ?> <span>pcs</span></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Low Stock -->
            <div class="col-lg-6">
                <div class="panel" style="height:100%">
                    <div class="panel-header">
                        <h6>Peringatan Stok</h6>
                        <span class="ph-badge">Stok ≤ 5 pcs</span>
                    </div>
                    <div class="panel-body" style="padding-top:8px;padding-bottom:8px">
                        <?php if (empty($low_stock_items)): ?>
                        <div class="empty-state">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <p>Semua stok aman! 👍</p>
                        </div>
                        <?php else: ?>
                        <?php foreach ($low_stock_items as $ls): ?>
                        <?php
                        $dot_class = $ls['stok'] <= 2 ? 'red' : 'orange';
                        $stock_class = $ls['stok'] <= 2 ? 'danger' : 'warning';
                        ?>
                        <div class="ls-item">
                            <div class="ls-dot <?= $dot_class ?>"></div>
                            <div class="ls-info">
                                <div class="ls-name"><?= htmlspecialchars($ls['nama_barang']) ?></div>
                                <div class="ls-cat"><?= htmlspecialchars($ls['nama_kategori'] ?: 'Tanpa kategori') ?></div>
                            </div>
                            <div class="ls-stock <?= $stock_class ?>"><?= $ls['stok'] ?> pcs</div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

document.addEventListener('DOMContentLoaded', function() {
    const bars = document.querySelectorAll('.mc-bar');
    bars.forEach((bar, i) => {
        const targetHeight = bar.style.height;
        bar.style.height = '4px';
        setTimeout(() => {
            bar.style.height = targetHeight;
        }, 100 + (i * 60));
    });

    const scrollEl = document.querySelector('.chart-scroll');
    if (scrollEl) {
        setTimeout(() => {
            scrollEl.scrollLeft = scrollEl.scrollWidth;
        }, 400 + (bars.length * 60));
    }
});
</script>
</body>
</html>