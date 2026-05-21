<?php
require_once 'config.php';
cek_login();

// Filter dengan berbagai mode
$filter_mode    = $_GET['mode'] ?? 'today';  // today, week, month, year, custom
$filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$filter_dari    = $_GET['dari'] ?? '';
$filter_sampai  = $_GET['sampai'] ?? '';
$filter_status  = $_GET['status'] ?? '';
$filter_kode    = trim($_GET['kode'] ?? '');

// Tentukan range tanggal berdasarkan mode
$tanggal_dari = $filter_tanggal;
$tanggal_sampai = $filter_tanggal;

switch($filter_mode) {
    case 'today':
        $tanggal_dari = date('Y-m-d');
        $tanggal_sampai = date('Y-m-d');
        break;
    case 'week':
        $tanggal_dari = date('Y-m-d', strtotime('monday this week'));
        $tanggal_sampai = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'month':
        $tanggal_dari = date('Y-m-01');
        $tanggal_sampai = date('Y-m-t');
        break;
    case 'year':
        $tanggal_dari = date('Y-01-01');
        $tanggal_sampai = date('Y-12-31');
        break;
    case 'custom':
        $tanggal_dari = !empty($filter_dari) ? $filter_dari : date('Y-m-d', strtotime('-7 days'));
        $tanggal_sampai = !empty($filter_sampai) ? $filter_sampai : date('Y-m-d');
        break;
}

// Query dasar
 $where  = ["t.status != 'batal'"];
 $params = [];

// Apply date range filter
$where[]  = "DATE(t.tanggal) BETWEEN ? AND ?";
$params[] = $tanggal_dari;
$params[] = $tanggal_sampai;

if (!empty($filter_status)) {
    $where[]  = "t.status = ?";
    $params[] = $filter_status;
}
if (!empty($filter_kode)) {
    $where[]  = "t.kode_transaksi LIKE ?";
    $params[] = "%$filter_kode%";
}

 $whereClause = implode(' AND ', $where);

// Summary
 $stmt_total = $conn->prepare("SELECT COALESCE(SUM(total),0) as total_pendapatan, COUNT(*) as total_transaksi FROM transaksi t WHERE $whereClause");
 $stmt_total->execute($params);
 $summary = $stmt_total->fetch();

// Pagination
 $limit      = 20;
 $page       = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
 $offset     = ($page - 1) * $limit;

 $stmt_count     = $conn->prepare("SELECT COUNT(*) FROM transaksi t WHERE $whereClause");
 $stmt_count->execute($params);
 $total_rows     = $stmt_count->fetchColumn();
 $total_pages    = ceil($total_rows / $limit);

// Data transaksi
 $stmt = $conn->prepare("
    SELECT t.*, u.nama as nama_kasir
    FROM transaksi t
    JOIN users u ON t.id_user = u.id
    WHERE $whereClause
    ORDER BY t.tanggal DESC
    LIMIT $limit OFFSET $offset
");
 $stmt->execute($params);
 $transaksi_list = $stmt->fetchAll();

// Total item terjual
 $total_items = $conn->prepare("
    SELECT COALESCE(SUM(dt.jumlah),0)
    FROM detail_transaksi dt
    JOIN transaksi t ON dt.id_transaksi = t.id
    WHERE $whereClause
");
 $total_items->execute($params);
 $item_count = $total_items->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0F172A; --sidebar-hover: #1E293B;
            --main-bg: #F1F5F9; --card-bg: #FFF;
            --primary: #0D9488; --primary-light: #CCFBF1;
            --accent: #F59E0B; --accent-light: #FEF3C7;
            --danger: #EF4444; --danger-light: #FEE2E2;
            --success: #22C55E; --success-light: #DCFCE7;
            --info: #2563EB; --info-light: #DBEAFE;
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
        .topbar h4 { font-weight: 800; color: var(--text-dark); font-size: 1.25rem; }
        .content-area { padding: 28px; }

        /* ===== COMPONENTS ===== */
        .card-custom { background: var(--card-bg); border-radius: 16px; border: 1px solid var(--border); overflow: hidden; }
        .card-header-custom { padding: 18px 24px; border-bottom: 1px solid var(--border); font-weight: 700; color: var(--text-dark); display: flex; align-items: center; justify-content: space-between; }
        .form-control, .form-select { border: 1px solid var(--border); border-radius: 10px; padding: 10px 14px; font-size: .9rem; transition: all .2s; }
        .form-control:focus, .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(13,148,136,.15); }
        .btn-primary-custom { background: var(--primary); color: #fff; border: none; border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; }
        .btn-primary-custom:hover { background: #0F766E; color: #fff; }
        .btn-outline-custom { background: transparent; color: var(--text-body); border: 1px solid var(--border); border-radius: 10px; padding: 10px 20px; font-weight: 600; transition: all .2s; cursor: pointer; text-decoration: none; }
        .btn-outline-custom:hover { background: var(--main-bg); color: var(--text-dark); }

        /* ===== TABLE ===== */
        .table-card .table { margin: 0; }
        .table-card .table th { background: #F8FAFC; color: var(--text-muted); font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; padding: 12px 20px; border-bottom: 1px solid var(--border); white-space: nowrap; }
        .table-card .table td { padding: 14px 20px; font-size: .875rem; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
        .table-card .table tbody tr { transition: background .15s; }
        .table-card .table tbody tr:hover { background: #F8FAFC; }

        /* ===== BADGES ===== */
        .badge-status { padding: 4px 10px; border-radius: 8px; font-size: .75rem; font-weight: 600; display: inline-block; }
        .badge-selesai { background: var(--success-light); color: var(--success); }
        .badge-tunai { background: var(--info-light); color: var(--info); }
        .badge-transfer { background: var(--accent-light); color: #D97706; }

        /* ===== SUMMARY ===== */
        .summary-card { background: var(--card-bg); border-radius: 14px; border: 1px solid var(--border); padding: 20px 24px; text-align: center; transition: transform .2s, box-shadow .2s; }
        .summary-card:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,.06); }
        .summary-card .summary-icon { width: 44px; height: 44px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 12px; }
        .summary-card .summary-value { font-size: 1.4rem; font-weight: 800; color: var(--text-dark); line-height: 1.2; }
        .summary-card .summary-label { font-size: .78rem; color: var(--text-muted); margin-top: 4px; font-weight: 500; }

        /* ===== ACTION BUTTONS ===== */
        .btn-sm-action { width: 32px; height: 32px; border-radius: 8px; border: none; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all .2s; text-decoration: none; flex-shrink: 0; }
        .btn-sm-action:disabled { opacity: .5; cursor: not-allowed; }
        .btn-view { background: var(--primary-light); color: var(--primary); }
        .btn-view:hover { background: #99F6E4; color: #0F766E; transform: scale(1.08); }
        .btn-print { background: var(--info-light); color: var(--info); }
        .btn-print:hover { background: #BFDBFE; color: #1D4ED8; transform: scale(1.08); }
        .btn-cancel { background: var(--danger-light); color: var(--danger); }
        .btn-cancel:hover { background: #FECACA; color: #DC2626; transform: scale(1.08); }
        .action-group { display: flex; gap: 6px; align-items: center; }

        /* ===== PAGINATION ===== */
        .pagination-custom { display: flex; gap: 4px; align-items: center; }
        .pagination-custom .page-btn { width: 36px; height: 36px; border-radius: 10px; border: 1px solid var(--border); background: #fff; display: flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 600; color: var(--text-body); cursor: pointer; transition: all .2s; text-decoration: none; }
        .pagination-custom .page-btn:hover { background: var(--primary-light); color: var(--primary); border-color: var(--primary); }
        .pagination-custom .page-btn.active { background: var(--primary); color: #fff; border-color: var(--primary); }
        .pagination-custom .page-info { font-size: .8rem; color: var(--text-muted); padding: 0 8px; }

        /* ===== TOAST ===== */
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 5000; display: flex; flex-direction: column; gap: 8px; }
        .toast-item { background: #fff; border-radius: 12px; padding: 14px 18px; box-shadow: 0 8px 32px rgba(0,0,0,.12); display: flex; align-items: center; gap: 12px; min-width: 320px; max-width: 420px; border-left: 4px solid var(--success); animation: toastSlideIn .35s cubic-bezier(.21,1.02,.73,1); }
        .toast-item.error { border-left-color: var(--danger); }
        .toast-item .toast-icon { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .toast-item .toast-icon.success { background: var(--success-light); color: var(--success); }
        .toast-item .toast-icon.error { background: var(--danger-light); color: var(--danger); }
        .toast-item .toast-title { font-weight: 700; font-size: .85rem; color: var(--text-dark); }
        .toast-item .toast-msg { font-size: .78rem; color: var(--text-muted); margin-top: 2px; }
        @keyframes toastSlideIn { from { opacity: 0; transform: translateX(80px); } to { opacity: 1; transform: translateX(0); } }

        /* ===== MODAL STRUK ===== */
        .modal-backdrop-custom { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.6); backdrop-filter: blur(4px); z-index: 2000; animation: fadeIn .2s ease; }
        .modal-backdrop-custom.show { display: block; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .modal-dialog-custom { position: fixed; inset: 0; z-index: 2001; display: none; align-items: center; justify-content: center; padding: 20px; }
        .modal-dialog-custom.show { display: flex; }
        .modal-content-custom { background: var(--main-bg); border-radius: 20px; width: 100%; max-width: 960px; max-height: 90vh; overflow: hidden; display: flex; flex-direction: column; animation: modalPopIn .3s cubic-bezier(.21,1.02,.73,1); box-shadow: 0 24px 64px rgba(0,0,0,.2); }
        @keyframes modalPopIn { from { opacity: 0; transform: scale(.92) translateY(20px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .modal-top-bar { background: #fff; padding: 18px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
        .modal-top-bar h5 { font-weight: 800; color: var(--text-dark); margin: 0; font-size: 1.1rem; }
        .modal-close-btn { width: 36px; height: 36px; border-radius: 10px; border: 1px solid var(--border); background: #fff; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all .2s; color: var(--text-muted); }
        .modal-close-btn:hover { background: var(--danger-light); color: var(--danger); border-color: #FECACA; }
        .modal-body-custom { flex: 1; overflow-y: auto; padding: 24px; }
        .modal-footer-custom { background: #fff; padding: 16px 24px; border-top: 1px solid var(--border); display: flex; gap: 10px; justify-content: flex-end; flex-shrink: 0; flex-wrap: wrap; }
        .modal-footer-custom .btn-m { padding: 10px 20px; border-radius: 10px; font-weight: 600; font-size: .85rem; cursor: pointer; transition: all .2s; display: inline-flex; align-items: center; gap: 8px; border: none; }
        .btn-m-primary { background: var(--primary); color: #fff; }
        .btn-m-primary:hover { background: #0F766E; }
        .btn-m-outline { background: transparent; color: var(--text-body); border: 1px solid var(--border) !important; }
        .btn-m-outline:hover { background: var(--main-bg); }
        .btn-m-danger { background: var(--danger); color: #fff; }
        .btn-m-danger:hover { background: #DC2626; }

        /* ===== STRUK RECEIPT ===== */
        .modal-body-custom .detail-layout { display: grid; grid-template-columns: 1fr 380px; gap: 24px; align-items: start; }
        .detail-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px; }
        .detail-info-item { background: #fff; border: 1px solid var(--border); border-radius: 12px; padding: 14px 16px; }
        .detail-info-item .dii-label { font-size: .7rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: .05em; margin-bottom: 4px; }
        .detail-info-item .dii-value { font-size: .95rem; font-weight: 700; color: var(--text-dark); }
        .detail-items-table { width: 100%; border-collapse: collapse; }
        .detail-items-table thead th { background: #F8FAFC; color: var(--text-muted); font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--border); }
        .detail-items-table thead th:nth-child(3),
        .detail-items-table thead th:nth-child(4),
        .detail-items-table thead th:nth-child(5) { text-align: right; }
        .detail-items-table tbody td { padding: 12px 14px; font-size: .85rem; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
        .detail-items-table tbody td:nth-child(3),
        .detail-items-table tbody td:nth-child(4),
        .detail-items-table tbody td:nth-child(5) { text-align: right; }

        /* Receipt Paper */
        .receipt-paper { background: #fff; border-radius: 6px; padding: 28px 22px; box-shadow: 0 2px 16px rgba(0,0,0,.06); position: relative; }
        .receipt-paper::before, .receipt-paper::after { content: ''; position: absolute; left: 0; right: 0; height: 10px; background: radial-gradient(circle at 6px -2px, transparent 5px, var(--main-bg) 5px); background-size: 12px 10px; }
        .receipt-paper::before { top: -10px; }
        .receipt-paper::after { bottom: -10px; transform: rotate(180deg); }
        .receipt-header { text-align: center; padding-bottom: 14px; border-bottom: 2px dashed var(--border); margin-bottom: 14px; }
        .receipt-header .toko-name { font-weight: 800; font-size: 1.15rem; color: var(--text-dark); letter-spacing: .04em; }
        .receipt-header .toko-sub { font-size: .72rem; color: var(--text-muted); margin-top: 3px; line-height: 1.4; }
        .receipt-meta { display: flex; justify-content: space-between; font-size: .78rem; margin-bottom: 10px; }
        .receipt-meta .rm-label { color: var(--text-muted); }
        .receipt-meta .rm-val { color: var(--text-dark); font-weight: 600; }
        .receipt-divider { border: none; border-top: 1px dashed var(--border); margin: 10px 0; }
        .receipt-item-row { display: flex; justify-content: space-between; align-items: flex-start; padding: 7px 0; border-bottom: 1px dotted #F1F5F9; }
        .receipt-item-row:last-child { border-bottom: none; }
        .rir-info { flex: 1; min-width: 0; }
        .rir-name { font-size: .82rem; font-weight: 600; color: var(--text-dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .rir-detail { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
        .rir-price { text-align: right; min-width: 90px; padding-left: 10px; }
        .rir-price .rp-sub { font-size: .82rem; font-weight: 600; color: var(--text-dark); }
        .rir-price .rp-old { font-size: .7rem; color: var(--text-muted); text-decoration: line-through; margin-top: 1px; }
        .receipt-total-row { display: flex; justify-content: space-between; padding: 5px 0; font-size: .85rem; }
        .receipt-total-row.grand { border-top: 2px solid var(--text-dark); margin-top: 8px; padding-top: 10px; }
        .receipt-total-row.grand .rtl { font-weight: 800; font-size: .95rem; }
        .receipt-total-row.grand .rtv { font-weight: 800; font-size: 1rem; color: var(--primary); }
        .receipt-footer { text-align: center; padding-top: 14px; border-top: 2px dashed var(--border); margin-top: 14px; }
        .receipt-footer .rf-thanks { font-weight: 700; font-size: .88rem; color: var(--text-dark); }
        .receipt-footer .rf-sub { font-size: .72rem; color: var(--text-muted); margin-top: 3px; }
        .receipt-footer .rf-code { margin-top: 14px; font-family: 'Courier New', monospace; font-size: .62rem; letter-spacing: 2px; color: var(--text-dark); opacity: .6; }

        /* ===== CONFIRM MODAL ===== */
        .confirm-box { background: #fff; border-radius: 16px; width: 100%; max-width: 420px; overflow: hidden; animation: modalPopIn .25s cubic-bezier(.21,1.02,.73,1); box-shadow: 0 24px 64px rgba(0,0,0,.2); }
        .confirm-box .cb-header { padding: 20px 24px; }
        .confirm-box .cb-header h5 { font-weight: 700; color: var(--text-dark); margin: 0; }
        .confirm-box .cb-body { padding: 0 24px 20px; }
        .confirm-box .cb-footer { padding: 16px 24px; border-top: 1px solid var(--border); display: flex; gap: 10px; justify-content: flex-end; }

        /* ===== LOADING OVERLAY ===== */
        .loading-spinner { display: inline-block; width: 16px; height: 16px; border: 2px solid rgba(255,255,255,.3); border-top-color: #fff; border-radius: 50%; animation: spin .6s linear infinite; }
        .loading-spinner.dark { border-color: rgba(0,0,0,.1); border-top-color: var(--text-muted); }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ===== RESPONSIVE ===== */
        .sidebar-toggle { display: none; background: none; border: none; color: var(--text-dark); cursor: pointer; }
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 999; }
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .sidebar-overlay.show { display: block; }
            .main-content { margin-left: 0; }
            .sidebar-toggle { display: block; }
        }
        @media (max-width: 768px) {
            .modal-body-custom .detail-layout { grid-template-columns: 1fr; }
            .receipt-paper { order: -1; }
        }
        @media (max-width: 576px) {
            .content-area { padding: 16px; }
            .topbar { padding: 12px 16px; }
            .filter-row { flex-direction: column !important; }
            .detail-info-grid { grid-template-columns: 1fr; }
            .modal-footer-custom { flex-direction: column; }
            .modal-footer-custom .btn-m { width: 100%; justify-content: center; }
            .toast-item { min-width: auto; max-width: calc(100vw - 40px); }
        }

        /* ===== PRINT ONLY STRUK ===== */
        @media print {
            body * { visibility: hidden; }
            #printArea, #printArea * { visibility: visible; }
            #printArea { position: absolute; left: 0; top: 0; width: 80mm; }
            .receipt-paper { box-shadow: none !important; padding: 6mm 3mm !important; }
            .receipt-paper::before, .receipt-paper::after { display: none !important; }
        }
    </style>
</head>
<body>
<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div>
        <div><h5>Kasir Digital</h5><small>AFANDER</small></div>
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
        <a href="logout.php" class="btn-logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar</a>
    </div>
</aside>

<!-- Main Content -->
<div class="main-content">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <h4>Riwayat Transaksi</h4>
        </div>
        <a href="transaksi.php" class="btn btn-primary-custom" style="text-decoration:none;font-size:.85rem;display:inline-flex;align-items:center;gap:8px">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>
            Transaksi Baru
        </a>
    </div>

    <div class="content-area">
        <?= tampil_alert() ?>

        <!-- Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="summary-card">
                    <div class="summary-icon" style="background:var(--primary-light);color:var(--primary)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </div>
                    <div class="summary-value"><?= $summary['total_transaksi'] ?></div>
                    <div class="summary-label">Total Transaksi</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="summary-card">
                    <div class="summary-icon" style="background:#DCFCE7;color:#22C55E">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                    </div>
                    <div class="summary-value" style="color:#22C55E"><?= format_rupiah($summary['total_pendapatan']) ?></div>
                    <div class="summary-label">Pendapatan</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="summary-card">
                    <div class="summary-icon" style="background:var(--accent-light);color:var(--accent)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18.7 8l-5.1 5.2-2.8-2.7L7 14.3"/></svg>
                    </div>
                    <?php $avg = $summary['total_transaksi'] > 0 ? $summary['total_pendapatan'] / $summary['total_transaksi'] : 0; ?>
                    <div class="summary-value"><?= format_rupiah($avg) ?></div>
                    <div class="summary-label">Rata-rata/Transaksi</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="summary-card">
                    <div class="summary-icon" style="background:var(--info-light);color:var(--info)">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                    </div>
                    <div class="summary-value"><?= $item_count ?></div>
                    <div class="summary-label">Item Terjual</div>
                </div>
            </div>
        </div>

        <!-- Filter -->
        <div class="card-custom mb-3">
            <div style="padding:16px 20px">
                <form method="GET" action="" class="row g-2 align-items-end filter-row" style="display:flex">
                    <div class="col-md-3">
                        <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Tanggal</label>
                        <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Kode Transaksi</label>
                        <input type="text" name="kode" class="form-control" placeholder="Cari kode..." value="<?= htmlspecialchars($filter_kode) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:.75rem;font-weight:600;color:var(--text-muted)">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Semua</option>
                            <option value="selesai" <?= $filter_status === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <div style="display:flex;gap:8px">
                            <button type="submit" class="btn btn-primary-custom" style="flex:1">Filter</button>
                            <a href="riwayat.php" class="btn btn-outline-custom" style="white-space:nowrap">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabel -->
        <div class="card-custom table-card">
            <div class="card-header-custom">
                <span>Daftar Transaksi</span>
                <span style="font-size:.8rem;color:var(--text-muted);font-weight:400"><?= $total_rows ?> data ditemukan</span>
            </div>
            <div style="overflow-x:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode Transaksi</th>
                            <th>Tanggal</th>
                            <th>Kasir</th>
                            <th>Metode</th>
                            <th style="text-align:right">Total</th>
                            <th style="text-align:right">Bayar</th>
                            <th style="text-align:right">Kembali</th>
                            <th style="text-align:center;width:120px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transaksi_list)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center;padding:48px;color:var(--text-muted)">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="display:block;margin:0 auto 12px;opacity:.3"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Tidak ada data transaksi untuk filter ini
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($transaksi_list as $t): ?>
                        <tr>
                            <td><strong style="color:var(--text-dark);font-size:.85rem"><?= $t['kode_transaksi'] ?></strong></td>
                            <td>
                                <div style="font-size:.85rem"><?= date('d/m/Y', strtotime($t['tanggal'])) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted)"><?= date('H:i', strtotime($t['tanggal'])) ?></div>
                            </td>
                            <td><?= htmlspecialchars($t['nama_kasir']) ?></td>
                            <td><span class="badge-status badge-<?= $t['metode_pembayaran'] ?>" style="text-transform:capitalize"><?= $t['metode_pembayaran'] ?></span></td>
                            <td style="text-align:right"><strong style="color:var(--text-dark)"><?= format_rupiah($t['total']) ?></strong></td>
                            <td style="text-align:right"><?= format_rupiah($t['bayar']) ?></td>
                            <td style="text-align:right;color:var(--primary);font-weight:600"><?= format_rupiah($t['kembalian']) ?></td>
                            <td>
                                <div class="action-group" style="justify-content:center">
                                    <button onclick="lihatDetail(<?= $t['id'] ?>)" class="btn-sm-action btn-view" title="Lihat Detail & Struk">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                    <button onclick="cetakStruk(<?= $t['id'] ?>)" class="btn-sm-action btn-print" title="Cetak Struk">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                    </button>
                                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                                    <button onclick="konfirmasiBatal(<?= $t['id'] ?>, '<?= addslashes($t['kode_transaksi']) ?>', '<?= format_rupiah($t['total']) ?>')" class="btn-sm-action btn-cancel" title="Batalkan Transaksi" id="btnBatal_<?= $t['id'] ?>">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div style="padding:16px 24px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
                <div class="pagination-custom">
                    <?php if ($page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-btn">&laquo;</a>
                    <?php endif; ?>
                    <?php
                    $start = max(1, $page - 2);
                    $end   = min($total_pages, $page + 2);
                    if ($start > 1) echo '<span class="page-info">...</span>';
                    for ($i = $start; $i <= $end; $i++):
                    ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; if ($end < $total_pages) echo '<span class="page-info">...</span>'; ?>
                    <?php if ($page < $total_pages): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-btn">&raquo;</a>
                    <?php endif; ?>
                </div>
                <div style="font-size:.8rem;color:var(--text-muted)">Halaman <?= $page ?> dari <?= $total_pages ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ==================== MODAL DETAIL STRUK ==================== -->
<div class="modal-backdrop-custom" id="modalBackdrop" onclick="tutupModal()"></div>
<div class="modal-dialog-custom" id="modalDialog">
    <div class="modal-content-custom">
        <div class="modal-top-bar">
            <h5 id="modalTitle">Detail Transaksi</h5>
            <button class="modal-close-btn" onclick="tutupModal()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body-custom" id="modalBody">
            <div style="text-align:center;padding:40px;color:var(--text-muted)">
                <div class="loading-spinner dark" style="width:32px;height:32px;border-width:3px;margin:0 auto 12px"></div>
                Memuat data...
            </div>
        </div>
        <div class="modal-footer-custom" id="modalFooter" style="display:none">
            <button class="btn-m btn-m-outline" onclick="tutupModal()">Tutup</button>
            <button class="btn-m btn-m-primary" onclick="cetakStrukDariModal()" id="btnCetakModal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Cetak Struk
            </button>
            <?php if ($_SESSION['user_role'] === 'admin'): ?>
            <button class="btn-m btn-m-danger" onclick="batalDariModal()" id="btnBatalModal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                Batalkan Transaksi
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ==================== MODAL KONFIRMASI BATAL ==================== -->
<div class="modal-backdrop-custom" id="confirmBackdrop" onclick="tutupKonfirmasi()"></div>
<div class="modal-dialog-custom" id="confirmDialog">
    <div class="confirm-box">
        <div class="cb-header">
            <h5>Konfirmasi Pembatalan</h5>
        </div>
        <div class="cb-body">
            <div style="text-align:center;margin-bottom:16px">
                <div style="width:56px;height:56px;border-radius:50%;background:var(--danger-light);display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                </div>
                <p style="font-size:.9rem;color:var(--text-body);margin:0">
                    Batalkan transaksi <strong id="confirmKode"></strong>?
                </p>
                <p style="font-size:.8rem;color:var(--text-muted);margin:6px 0 0">
                    Total: <strong id="confirmTotal"></strong>
                </p>
            </div>
            <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:10px;padding:12px 16px;font-size:.8rem;color:#991B1B">
                <strong>Perhatian:</strong> Stok barang yang terjual akan dikembalikan secara otomatis. Tindakan ini tidak dapat dibatalkan.
            </div>
        </div>
        <div class="cb-footer">
            <button class="btn-m btn-m-outline" onclick="tutupKonfirmasi()" id="btnConfirmBatal">Batal</button>
            <button class="btn-m btn-m-danger" onclick="prosesBatal()" id="btnProsesBatal">Ya, Batalkan</button>
        </div>
    </div>
</div>

<!-- Hidden print area -->
<div id="printArea" style="display:none"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ===== STATE =====
let currentTrxId = null;
let batalId = null;

// ===== SIDEBAR =====
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

// ===== TOAST =====
function showToast(type, title, msg) {
    const c = document.getElementById('toastContainer');
    const t = document.createElement('div');
    t.className = 'toast-item ' + (type === 'error' ? 'error' : '');
    const iconSvg = type === 'error'
        ? '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>'
        : '<polyline points="20 6 9 17 4 12"/>';
    t.innerHTML = `
        <div class="toast-icon ${type === 'error' ? 'error' : 'success'}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">${iconSvg}</svg>
        </div>
        <div style="flex:1;min-width:0">
            <div class="toast-title">${title}</div>
            <div class="toast-msg">${msg}</div>
        </div>
    `;
    c.appendChild(t);
    setTimeout(() => {
        t.style.transition = 'all .3s ease';
        t.style.opacity = '0';
        t.style.transform = 'translateX(80px)';
        setTimeout(() => t.remove(), 300);
    }, 4000);
}

// ===== MODAL DETAIL =====
function bukaModal() {
    document.getElementById('modalBackdrop').classList.add('show');
    document.getElementById('modalDialog').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function tutupModal() {
    document.getElementById('modalBackdrop').classList.remove('show');
    document.getElementById('modalDialog').classList.remove('show');
    document.body.style.overflow = '';
    currentTrxId = null;
}

function lihatDetail(id) {
    currentTrxId = id;
    document.getElementById('modalTitle').textContent = 'Memuat...';
    document.getElementById('modalBody').innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-muted)"><div class="loading-spinner dark" style="width:32px;height:32px;border-width:3px;margin:0 auto 12px"></div>Memuat data transaksi...</div>';
    document.getElementById('modalFooter').style.display = 'none';
    bukaModal();

    fetch('aksi_detail_transaksi.php?id=' + id)
        .then(r => { if (!r.ok) throw new Error('Server error'); return r.json(); })
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Data tidak ditemukan');
            renderDetail(data.data);
        })
        .catch(err => {
            document.getElementById('modalBody').innerHTML = `<div style="text-align:center;padding:48px;color:var(--danger)"><svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="display:block;margin:0 auto 12px;opacity:.4"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg><strong>Gagal memuat data</strong><div style="font-size:.8rem;margin-top:4px;color:var(--text-muted)">${err.message}</div></div>`;
        });
}

function renderDetail(d) {
    document.getElementById('modalTitle').textContent = 'Detail ' + d.kode_transaksi;

    // Hitung total diskon
    let totalDiskon = 0;
    d.items.forEach(it => {
        if (it.diskon > 0) totalDiskon += (it.jumlah * it.harga) - it.subtotal;
    });

    let itemsHtml = d.items.map(it => `
        <tr>
            <td>
                <div style="font-weight:600;color:var(--text-dark)">${escHtml(it.nama_barang)}</div>
                <div style="font-size:.72rem;color:var(--text-muted)">${it.kode_barang || ''}</div>
            </td>
            <td style="text-align:center">${it.jumlah}</td>
            <td style="text-align:right">${formatRp(it.harga)}</td>
            <td style="text-align:right">
                ${it.diskon > 0 ? '<span style="color:var(--danger);font-size:.8rem">' + it.diskon + '%</span>' : '-'}
            </td>
            <td style="text-align:right"><strong>${formatRp(it.subtotal)}</strong></td>
        </tr>
    `).join('');

    // Struk HTML
    let strukItemsHtml = d.items.map(it => `
        <div class="receipt-item-row">
            <div class="rir-info">
                <div class="rir-name">${escHtml(it.nama_barang)}</div>
                <div class="rir-detail">${it.jumlah} x ${formatRp(it.harga)}${it.diskon > 0 ? ' &bull; Disc ' + it.diskon + '%' : ''}</div>
            </div>
            <div class="rir-price">
                <div class="rp-sub">${formatRp(it.subtotal)}</div>
                ${it.diskon > 0 ? '<div class="rp-old">' + formatRp(it.jumlah * it.harga) + '</div>' : ''}
            </div>
        </div>
    `).join('');

    document.getElementById('modalBody').innerHTML = `
        <div class="detail-layout">
            <div class="detail-left">
                <div class="detail-info-grid">
                    <div class="detail-info-item">
                        <div class="dii-label">Kode Transaksi</div>
                        <div class="dii-value" style="font-size:.88rem">${d.kode_transaksi}</div>
                    </div>
                    <div class="detail-info-item">
                        <div class="dii-label">Tanggal & Waktu</div>
                        <div class="dii-value" style="font-size:.88rem">${d.tanggal_format}</div>
                    </div>
                    <div class="detail-info-item">
                        <div class="dii-label">Kasir</div>
                        <div class="dii-value" style="font-size:.88rem">${escHtml(d.nama_kasir)}</div>
                    </div>
                    <div class="detail-info-item">
                        <div class="dii-label">Metode Pembayaran</div>
                        <div class="dii-value"><span class="badge-status badge-${d.metode_pembayaran}" style="text-transform:capitalize">${d.metode_pembayaran}</span></div>
                    </div>
                </div>

                <div style="background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden">
                    <div style="padding:14px 16px;border-bottom:1px solid var(--border);font-weight:700;font-size:.85rem;color:var(--text-dark)">
                        Daftar Item (${d.items.length} barang)
                    </div>
                    <div style="overflow-x:auto">
                        <table class="detail-items-table">
                            <thead>
                                <tr>
                                    <th>Barang</th>
                                    <th style="text-align:center">Qty</th>
                                    <th>Harga</th>
                                    <th>Disc</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>${itemsHtml}</tbody>
                        </table>
                    </div>
                    ${totalDiskon > 0 ? '<div style="padding:10px 16px;border-top:1px solid var(--border);text-align:right;font-size:.85rem;color:var(--danger);font-weight:600">Total Diskon: -' + formatRp(totalDiskon) + '</div>' : ''}
                    <div style="padding:14px 16px;border-top:2px solid var(--border);background:#F8FAFC">
                        <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:.88rem">
                            <span style="color:var(--text-muted)">Bayar</span>
                            <span style="font-weight:600">${formatRp(d.bayar)}</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;font-size:.88rem">
                            <span style="color:var(--text-muted)">Kembali</span>
                            <span style="font-weight:700;color:var(--primary)">${formatRp(d.kembalian)}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="detail-right">
                <div class="receipt-paper" id="strukContent">
                    <div class="receipt-header">
                        <div class="toko-name">AFANDER</div>
                        <div class="toko-sub">Kasir Pakaian<br>Jl. Contoh No. 123 &bull; Telp: 0812-3456-7890</div>
                    </div>
                    <div class="receipt-meta">
                        <div><span class="rm-label">No: </span><span class="rm-val">${d.kode_transaksi}</span></div>
                        <div><span class="rm-label">Kasir: </span><span class="rm-val">${escHtml(d.nama_kasir)}</span></div>
                    </div>
                    <div class="receipt-meta">
                        <div><span class="rm-label">Tgl: </span><span class="rm-val">${d.tanggal_format}</span></div>
                        <div><span class="rm-label">Bayar: </span><span class="rm-val" style="text-transform:capitalize">${d.metode_pembayaran}</span></div>
                    </div>
                    <hr class="receipt-divider">
                    <div>${strukItemsHtml}</div>
                    <hr class="receipt-divider">
                    <div>
                        ${totalDiskon > 0 ? '<div class="receipt-total-row"><span style="color:var(--text-muted);font-size:.8rem">Diskon</span><span style="color:var(--danger);font-weight:600;font-size:.8rem">-' + formatRp(totalDiskon) + '</span></div>' : ''}
                        <div class="receipt-total-row grand">
                            <span class="rtl">TOTAL</span>
                            <span class="rtv">${formatRp(d.total)}</span>
                        </div>
                        <div class="receipt-total-row" style="margin-top:6px">
                            <span style="color:var(--text-muted);font-size:.8rem">Bayar</span>
                            <span style="font-weight:600;font-size:.85rem">${formatRp(d.bayar)}</span>
                        </div>
                        <div class="receipt-total-row">
                            <span style="color:var(--text-muted);font-size:.8rem">Kembali</span>
                            <span style="font-weight:700;color:var(--primary);font-size:.85rem">${formatRp(d.kembalian)}</span>
                        </div>
                    </div>
                    <div class="receipt-footer">
                        <div class="rf-thanks">TERIMA KASIH</div>
                        <div class="rf-sub">Barang yang sudah dibeli tidak dapat dikembalikan</div>
                        <div class="rf-code">||| ${d.kode_transaksi} |||</div>
                    </div>
                </div>
            </div>
        </div>
    `;

    document.getElementById('modalFooter').style.display = 'flex';

    // Sembunyikan tombol batal di modal jika bukan admin (double safety)
    const btnB = document.getElementById('btnBatalModal');
    if (btnB) btnB.style.display = '<?= $_SESSION["user_role"] === "admin" ? "inline-flex" : "none" ?>';
}

function cetakStrukDariModal() {
    if (!currentTrxId) return;
    cetakStruk(currentTrxId);
}

function batalDariModal() {
    if (!currentTrxId) return;
    tutupModal();
    // Ambil info dari data yang sudah dimuat
    const kode = document.getElementById('modalTitle').textContent.replace('Detail ', '');
    // Fetch ulang untuk dapat total
    fetch('aksi_detail_transaksi.php?id=' + currentTrxId)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                konfirmasiBatal(currentTrxId, data.data.kode_transaksi, formatRp(data.data.total));
            }
        });
}

// ===== CETAK STRUK =====
function cetakStruk(id) {
    showToast('success', 'Mencetak...', 'Struk sedang disiapkan untuk dicetak');

    fetch('aksi_detail_transaksi.php?id=' + id + '&struk=1')
        .then(r => r.json())
        .then(data => {
            if (!data.success) throw new Error(data.message);
            const printArea = document.getElementById('printArea');
            printArea.innerHTML = data.struk_html;
            printArea.style.display = 'block';
            setTimeout(() => {
                window.print();
                setTimeout(() => { printArea.style.display = 'none'; }, 500);
            }, 300);
        })
        .catch(err => {
            showToast('error', 'Gagal Cetak', err.message);
        });
}

// ===== KONFIRMASI BATAL =====
function konfirmasiBatal(id, kode, total) {
    batalId = id;
    document.getElementById('confirmKode').textContent = kode;
    document.getElementById('confirmTotal').textContent = total;
    document.getElementById('confirmBackdrop').classList.add('show');
    document.getElementById('confirmDialog').classList.add('show');
    document.body.style.overflow = 'hidden';
    document.getElementById('btnProsesBatal').disabled = false;
    document.getElementById('btnProsesBatal').innerHTML = 'Ya, Batalkan';
}

function tutupKonfirmasi() {
    document.getElementById('confirmBackdrop').classList.remove('show');
    document.getElementById('confirmDialog').classList.remove('show');
    document.body.style.overflow = '';
    batalId = null;
}

function prosesBatal() {
    if (!batalId) return;
    const btn = document.getElementById('btnProsesBatal');
    btn.disabled = true;
    btn.innerHTML = '<span class="loading-spinner" style="width:16px;height:16px"></span> Memproses...';

    fetch('aksi_batal_transaksi.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: batalId })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            tutupKonfirmasi();
            showToast('success', 'Berhasil Dibatalkan', data.message);
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast('error', 'Gagal Membatalkan', data.message);
            btn.disabled = false;
            btn.innerHTML = 'Ya, Batalkan';
        }
    })
    .catch(() => {
        showToast('error', 'Koneksi Gagal', 'Tidak dapat terhubung ke server');
        btn.disabled = false;
        btn.innerHTML = 'Ya, Batalkan';
    });
}

// ===== HELPERS =====
function escHtml(str) {
    const div = document.createElement('div');
    div.textContent = str || '';
    return div.innerHTML;
}

function formatRp(num) {
    if (num === null || num === undefined) return 'Rp0';
    return 'Rp' + Number(num).toLocaleString('id-ID');
}

// ===== KEYBOARD =====
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        if (document.getElementById('confirmDialog').classList.contains('show')) {
            tutupKonfirmasi();
        } else if (document.getElementById('modalDialog').classList.contains('show')) {
            tutupModal();
        }
    }
});
</script>
</body>
</html>