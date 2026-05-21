<?php
require_once 'config.php';
cek_login();
cek_admin();

// Proses hapus
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $cek = $conn->prepare("SELECT COUNT(*) FROM barang WHERE id_kategori = ?");
    $cek->execute([$id]);
    if ($cek->fetchColumn() > 0) {
        alert('Kategori tidak bisa dihapus karena masih digunakan oleh barang.', 'error');
    } else {
        $conn->prepare("DELETE FROM kategori WHERE id = ?")->execute([$id]);
        alert('Kategori berhasil dihapus.');
    }
    redirect('kategori.php');
}

// Proses tambah/ubah
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_kategori = (int)($_POST['id_kategori'] ?? 0);
    $nama = trim($_POST['nama_kategori'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');

    if (empty($nama)) {
        alert('Nama kategori wajib diisi.', 'error');
    } else {
        $cek_nama = $conn->prepare("SELECT COUNT(*) FROM kategori WHERE nama_kategori = ? AND id != ?");
        $cek_nama->execute([$nama, $id_kategori]);
        if ($cek_nama->fetchColumn() > 0) {
            alert('Nama kategori sudah digunakan.', 'error');
        } else {
            if ($id_kategori > 0) {
                $conn->prepare("UPDATE kategori SET nama_kategori=?, deskripsi=? WHERE id=?")->execute([$nama, $deskripsi, $id_kategori]);
                alert('Kategori berhasil diperbarui.');
            } else {
                $conn->prepare("INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)")->execute([$nama, $deskripsi]);
                alert('Kategori baru berhasil ditambahkan.');
            }
        }
        redirect('kategori.php');
    }
}

 $edit_data = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM kategori WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_data = $stmt->fetch();
}

// Ambil daftar kategori dengan statistik barang
 $kategori_list = $conn->query("
    SELECT k.*,
           COALESCE(b_stats.jumlah_barang, 0) as jumlah_barang,
           COALESCE(b_stats.total_stok, 0) as total_stok,
           COALESCE(b_stats.total_nilai, 0) as total_nilai,
           COALESCE(b_stats.barang_aktif, 0) as barang_aktif,
           COALESCE(b_stats.barang_habis, 0) as barang_habis
    FROM kategori k
    LEFT JOIN (
        SELECT 
            id_kategori,
            COUNT(*) as jumlah_barang,
            COALESCE(SUM(stok), 0) as total_stok,
            COALESCE(SUM(stok * harga_jual), 0) as total_nilai,
            SUM(CASE WHEN stok > 0 THEN 1 ELSE 0 END) as barang_aktif,
            SUM(CASE WHEN stok = 0 THEN 1 ELSE 0 END) as barang_habis
        FROM barang
        GROUP BY id_kategori
    ) b_stats ON b_stats.id_kategori = k.id
    ORDER BY k.nama_kategori ASC
")->fetchAll();

// Hitung ringkasan (dari SEMUA data, bukan per halaman)
 $total_kategori = count($kategori_list);
 $total_barang = array_sum(array_column($kategori_list, 'jumlah_barang'));
 $total_stok = array_sum(array_column($kategori_list, 'total_stok'));
 $total_nilai = array_sum(array_column($kategori_list, 'total_nilai'));
 $kategori_kosong = count(array_filter($kategori_list, fn($k) => $k['jumlah_barang'] == 0));
 $stok_habis_total = array_sum(array_column($kategori_list, 'barang_habis'));

// Detail kategori
 $detail_kategori = null;
 $barang_detail = [];
if (isset($_GET['detail'])) {
    $stmt = $conn->prepare("SELECT * FROM kategori WHERE id = ?");
    $stmt->execute([(int)$_GET['detail']]);
    $detail_kategori = $stmt->fetch();
    if ($detail_kategori) {
        $stmt2 = $conn->prepare("SELECT * FROM barang WHERE id_kategori = ? ORDER BY nama_barang ASC");
        $stmt2->execute([$detail_kategori['id']]);
        $barang_detail = $stmt2->fetchAll();
    }
}

// Cari kategori
 $search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $kategori_list = array_filter($kategori_list, function($k) use ($search) {
        return stripos($k['nama_kategori'], $search) !== false || stripos($k['deskripsi'], $search) !== false;
    });
}

// Re-index array setelah filter
 $kategori_list = array_values($kategori_list);

// ===================== PAGINATION =====================
 $per_page = 5;
 $current_page = max(1, (int)($_GET['page'] ?? 1));
 $total_items = count($kategori_list);
 $total_pages = max(1, ceil($total_items / $per_page));

// Redirect jika halaman melebihi total
if ($current_page > $total_pages) {
    $redirect_url = 'kategori.php';
    $params = [];
    if ($search) $params['search'] = $search;
    $params['page'] = $total_pages;
    $redirect_url .= '?' . http_build_query($params);
    redirect($redirect_url);
}

 $offset = ($current_page - 1) * $per_page;
 $paginated_list = array_slice($kategori_list, $offset, $per_page);

// Helper: buat URL pagination dengan mempertahankan parameter lain
function build_page_url($page, $search) {
    $params = [];
    if ($search) $params['search'] = $search;
    if ($page > 1) $params['page'] = $page;
    return 'kategori.php' . ($params ? '?' . http_build_query($params) : '');
}
// ======================================================

 $kategori_colors = ['#0D9488','#F59E0B','#EF4444','#3B82F6','#8B5CF6','#EC4899','#10B981','#F97316','#6366F1','#14B8A6'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-bg:#0F172A;--sidebar-hover:#1E293B;--main-bg:#F1F5F9;--card-bg:#FFF;--primary:#0D9488;--primary-light:#CCFBF1;--accent:#F59E0B;--accent-light:#FEF3C7;--danger:#EF4444;--danger-light:#FEE2E2;--success:#10B981;--success-light:#D1FAE5;--info:#3B82F6;--info-light:#DBEAFE;--text-dark:#0F172A;--text-body:#334155;--text-muted:#94A3B8;--border:#E2E8F0}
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
        .card-header-custom{padding:18px 24px;border-bottom:1px solid var(--border);font-weight:700;color:var(--text-dark);display:flex;align-items:center;justify-content:space-between}
        .form-control,.form-select{border:1px solid var(--border);border-radius:10px;padding:10px 14px;font-size:.9rem;transition:all .2s}
        .form-control:focus,.form-select:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(13,148,136,.15)}
        .btn-primary-custom{background:var(--primary);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-weight:600;transition:all .2s;font-size:.875rem}
        .btn-primary-custom:hover{background:#0F766E;color:#fff;transform:translateY(-1px)}
        .btn-sm-action{width:32px;height:32px;border-radius:8px;border:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all .2s}
        .btn-edit{background:#DBEAFE;color:#2563EB}.btn-edit:hover{background:#BFDBFE}
        .btn-delete{background:var(--danger-light);color:var(--danger)}.btn-delete:hover{background:#FECACA}
        .btn-detail{background:var(--primary-light);color:var(--primary)}.btn-detail:hover{background:#99F6E4}
        .table-card .table{margin:0}
        .table-card .table th{background:#F8FAFC;color:var(--text-muted);font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:12px 20px;border-bottom:1px solid var(--border)}
        .table-card .table td{padding:12px 20px;font-size:.875rem;border-bottom:1px solid #F1F5F9;vertical-align:middle}
        .kategori-icon{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#fff;font-weight:800;font-size:1rem}
        .sidebar-toggle{display:none;background:none;border:none;color:var(--text-dark);cursor:pointer}
        .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}
        .badge-barang{background:var(--primary-light);color:var(--primary);padding:3px 8px;border-radius:6px;font-size:.75rem;font-weight:600}
        .badge-stok{background:var(--accent-light);color:#D97706;padding:3px 8px;border-radius:6px;font-size:.75rem;font-weight:600}
        .badge-habis{background:var(--danger-light);color:var(--danger);padding:3px 8px;border-radius:6px;font-size:.75rem;font-weight:600}
        .badge-nilai{background:var(--info-light);color:var(--info);padding:3px 8px;border-radius:6px;font-size:.75rem;font-weight:600}
        @media(max-width:992px){.sidebar{transform:translateX(-100%)}.sidebar.show{transform:translateX(0)}.sidebar-overlay.show{display:block}.main-content{margin-left:0}.sidebar-toggle{display:block}}
        @media(max-width:576px){.content-area{padding:16px}.topbar{padding:12px 16px}}
        .modal .modal-content{border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.15)}
        .modal .modal-header{border-bottom:1px solid var(--border);padding:20px 24px}
        .modal .modal-body{padding:24px}.modal .modal-footer{border-top:1px solid var(--border);padding:16px 24px}

        .stat-card{background:var(--card-bg);border-radius:14px;border:1px solid var(--border);padding:20px;transition:all .3s;position:relative;overflow:hidden}
        .stat-card::after{content:'';position:absolute;top:0;right:0;width:80px;height:80px;border-radius:50%;opacity:.06;transform:translate(20px,-20px)}
        .stat-card:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.06)}
        .stat-card .stat-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-bottom:12px}
        .stat-card .stat-value{font-size:1.5rem;font-weight:800;color:var(--text-dark);line-height:1.2}
        .stat-card .stat-label{font-size:.75rem;color:var(--text-muted);font-weight:500;margin-top:2px}
        .stat-card.sc-primary .stat-icon{background:var(--primary-light);color:var(--primary)}
        .stat-card.sc-primary::after{background:var(--primary)}
        .stat-card.sc-accent .stat-icon{background:var(--accent-light);color:var(--accent)}
        .stat-card.sc-accent::after{background:var(--accent)}
        .stat-card.sc-info .stat-icon{background:var(--info-light);color:var(--info)}
        .stat-card.sc-info::after{background:var(--info)}
        .stat-card.sc-danger .stat-icon{background:var(--danger-light);color:var(--danger)}
        .stat-card.sc-danger::after{background:var(--danger)}
        .stat-card.sc-success .stat-icon{background:var(--success-light);color:var(--success)}
        .stat-card.sc-success::after{background:var(--success)}

        .search-box{position:relative;max-width:320px}
        .search-box input{padding-left:40px}
        .search-box svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted);pointer-events:none}

        .detail-panel{background:var(--card-bg);border-radius:16px;border:1px solid var(--border);margin-bottom:24px;overflow:hidden;animation:slideIn .3s ease}
        @keyframes slideIn{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
        .detail-panel .dp-header{padding:18px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
        .detail-panel .dp-header h5{font-weight:800;color:var(--text-dark);margin:0;font-size:1rem}
        .detail-panel .dp-body{padding:0}
        .detail-panel .barang-row{display:flex;align-items:center;padding:12px 24px;border-bottom:1px solid #F1F5F9;transition:background .15s}
        .detail-panel .barang-row:hover{background:#F8FAFC}
        .detail-panel .barang-row:last-child{border-bottom:none}
        .barang-thumb{width:36px;height:36px;border-radius:8px;background:var(--main-bg);display:flex;align-items:center;justify-content:center;color:var(--text-muted);flex-shrink:0;margin-right:12px}
        .barang-info{flex:1;min-width:0}
        .barang-info .bi-name{font-weight:600;color:var(--text-dark);font-size:.85rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .barang-info .bi-sku{font-size:.72rem;color:var(--text-muted)}
        .barang-stok{text-align:right}
        .barang-stok .bs-qty{font-weight:700;font-size:.9rem}
        .barang-stok .bs-label{font-size:.68rem;color:var(--text-muted)}
        .stok-zero{color:var(--danger)!important}
        .stok-low{color:var(--accent)!important}
        .stok-ok{color:var(--success)!important}

        .rank-badge{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:8px;font-weight:700;font-size:.78rem}

        .detail-empty{padding:40px 24px;text-align:center;color:var(--text-muted)}
        .detail-empty svg{display:block;margin:0 auto 10px;opacity:.3}

        .stok-bar{width:100%;height:4px;background:var(--main-bg);border-radius:2px;margin-top:4px;overflow:hidden}
        .stok-bar-fill{height:100%;border-radius:2px;transition:width .5s ease}

        .has-tooltip{position:relative}
        .has-tooltip:hover::after{content:attr(data-tip);position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);background:var(--text-dark);color:#fff;font-size:.7rem;padding:4px 8px;border-radius:6px;white-space:nowrap;z-index:10;pointer-events:none}

        /* ===== PAGINATION ===== */
        .pagination-wrapper{padding:16px 24px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:#FAFBFC}
        .pagination-info{font-size:.8rem;color:var(--text-muted);font-weight:500}
        .pagination-info strong{color:var(--text-dark);font-weight:700}
        .pagination{margin:0}
        .pagination .page-link{border:1px solid var(--border);color:var(--text-body);font-size:.82rem;font-weight:600;padding:7px 12px;border-radius:8px!important;margin:0 2px;transition:all .2s;background:var(--card-bg);line-height:1.2}
        .pagination .page-link:hover{background:var(--primary-light);color:var(--primary);border-color:var(--primary);transform:translateY(-1px)}
        .pagination .page-item.active .page-link{background:var(--primary);color:#fff;border-color:var(--primary);box-shadow:0 3px 8px rgba(13,148,136,.3)}
        .pagination .page-item.disabled .page-link{background:var(--main-bg);color:var(--text-muted);border-color:var(--border);pointer-events:none;opacity:.6}
        .pagination .page-item:first-child .page-link{border-radius:8px!important}
        .pagination .page-item:last-child .page-link{border-radius:8px!important}
        .pagination .page-ellipsis{background:none;border:none!important;color:var(--text-muted);padding:7px 6px;font-weight:700;cursor:default}
        @media(max-width:576px){
            .pagination-wrapper{flex-direction:column;align-items:stretch;text-align:center}
            .pagination{justify-content:center}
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
        <a href="kategori.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg>Kategori</a>
        <a href="pengguna.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>Pengguna</a>
        <div class="menu-label">Laporan</div>
        <a href="laporan.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Laporan Penjualan</a>
    </nav>
    <div class="sidebar-footer">
        <div class="user-info"><div class="user-avatar"><?= strtoupper(mb_substr($_SESSION['user_nama'],0,2)) ?></div><div><div class="user-name"><?= htmlspecialchars($_SESSION['user_nama']) ?></div><div class="user-role"><?= $_SESSION['user_role'] ?></div></div></div>
        <a href="logout.php" class="btn-logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar</a>
    </div>
</aside>

<div class="main-content">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <h4>Data Kategori</h4>
        </div>
        <div style="display:flex;align-items:center;gap:10px">
            <form method="GET" class="search-box" style="margin:0">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" name="search" class="form-control" placeholder="Cari kategori..." value="<?= htmlspecialchars($search) ?>" style="font-size:.85rem;padding:8px 14px 8px 40px">
            </form>
            <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalKategori" onclick="resetForm()">
                <svg style="display:inline;vertical-align:middle;margin-right:6px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Tambah Kategori
            </button>
        </div>
    </div>

    <div class="content-area">
        <?= tampil_alert() ?>

        <!-- Ringkasan Statistik -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg">
                <div class="stat-card sc-primary">
                    <div class="stat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg></div>
                    <div class="stat-value"><?= $total_kategori ?></div>
                    <div class="stat-label">Total Kategori</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="stat-card sc-info">
                    <div class="stat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg></div>
                    <div class="stat-value"><?= $total_barang ?></div>
                    <div class="stat-label">Total Barang</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="stat-card sc-accent">
                    <div class="stat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg></div>
                    <div class="stat-value"><?= number_format($total_stok, 0, ',', '.') ?></div>
                    <div class="stat-label">Total Stok</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="stat-card sc-success">
                    <div class="stat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
                    <div class="stat-value"><?= 'Rp '.number_format($total_nilai, 0, ',', '.') ?></div>
                    <div class="stat-label">Nilai Inventori</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="stat-card sc-danger">
                    <div class="stat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
                    <div class="stat-value"><?= $stok_habis_total ?></div>
                    <div class="stat-label">Stok Habis</div>
                </div>
            </div>
        </div>

        <!-- Detail Panel -->
        <?php if ($detail_kategori): ?>
        <div class="detail-panel">
            <div class="dp-header">
                <div style="display:flex;align-items:center;gap:12px">
                    <div class="kategori-icon" style="background:<?= $kategori_colors[($detail_kategori['id'] - 1) % count($kategori_colors)] ?>;width:36px;height:36px;border-radius:10px;font-size:.8rem"><?= strtoupper(mb_substr($detail_kategori['nama_kategori'], 0, 2)) ?></div>
                    <div>
                        <h5>Barang dalam Kategori: <?= htmlspecialchars($detail_kategori['nama_kategori']) ?></h5>
                        <small style="color:var(--text-muted);font-size:.75rem"><?= count($barang_detail) ?> barang ditemukan</small>
                    </div>
                </div>
                <a href="kategori.php<?= $search ? '?search='.urlencode($search) : '' ?>" style="text-decoration:none;color:var(--text-muted);padding:6px;border-radius:8px;transition:all .2s" onmouseenter="this.style.background='var(--main-bg)'" onmouseleave="this.style.background=''">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </a>
            </div>
            <div class="dp-body">
                <?php if (empty($barang_detail)): ?>
                <div class="detail-empty">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                    Belum ada barang dalam kategori ini.
                </div>
                <?php else: ?>
                    <?php foreach ($barang_detail as $b):
                        $stok_class = $b['stok'] == 0 ? 'stok-zero' : ($b['stok'] <= 5 ? 'stok-low' : 'stok-ok');
                        $bar_pct = $b['stok'] > 0 ? min(100, ($b['stok'] / max($b['stok'], 50)) * 100) : 0;
                        $bar_color = $b['stok'] == 0 ? 'var(--danger)' : ($b['stok'] <= 5 ? 'var(--accent)' : 'var(--success)');
                    ?>
                    <div class="barang-row">
                        <div class="barang-thumb">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                        </div>
                        <div class="barang-info">
                            <div class="bi-name"><?= htmlspecialchars($b['nama_barang']) ?></div>
                            <div class="bi-sku">
                                <?php if (!empty($b['sku'])): ?>SKU: <?= htmlspecialchars($b['sku']) ?><?php else: ?>ID: #<?= $b['id'] ?><?php endif; ?>
                                &middot; Rp <?= number_format($b['harga_jual'] ?? 0, 0, ',', '.') ?>
                            </div>
                        </div>
                        <div class="barang-stok">
                            <div class="bs-qty <?= $stok_class ?>"><?= $b['stok'] ?></div>
                            <div class="bs-label">stok</div>
                            <div class="stok-bar" style="width:60px"><div class="stok-bar-fill" style="width:<?= $bar_pct ?>%;background:<?= $bar_color ?>"></div></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>


        <!-- Tabel Kategori -->
        <div class="card-custom table-card">
            <div class="card-header-custom">
                <span>Daftar Kategori (<?= $total_items ?>)</span>
                <?php if ($kategori_kosong > 0 && !$search): ?>
                <small style="font-weight:400;color:var(--text-muted);font-size:.75rem"><?= $kategori_kosong ?> kategori tanpa barang</small>
                <?php endif; ?>
            </div>
            <?php if (!empty($paginated_list)): ?>
            <div style="overflow-x:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:40px">No</th>
                            <th>Nama Kategori</th>
                            <th>Deskripsi</th>
                            <th style="text-align:center">Jumlah Barang</th>
                            <th style="text-align:center">Total Stok</th>
                            <th style="text-align:center">Nilai Inventori</th>
                            <th style="text-align:center">Status</th>
                            <th style="width:120px;text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = $offset + 1; foreach ($paginated_list as $idx => $k):
                            $color = $kategori_colors[($k['id'] - 1) % count($kategori_colors)];
                            $is_active = ($detail_kategori && $detail_kategori['id'] == $k['id']);
                        ?>
                        <tr style="<?= $is_active ? 'background:#F0FDFA' : '' ?>">
                            <td><span class="rank-badge" style="background:<?= $color ?>20;color:<?= $color ?>"><?= $no ?></span></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px">
                                    <div class="kategori-icon" style="background:<?= $color ?>;width:32px;height:32px;border-radius:8px;font-size:.7rem"><?= strtoupper(mb_substr($k['nama_kategori'], 0, 2)) ?></div>
                                    <div>
                                        <strong style="color:var(--text-dark);display:block"><?= htmlspecialchars($k['nama_kategori']) ?></strong>
                                        <small style="color:var(--text-muted);font-size:.7rem">ID: <?= $k['id'] ?></small>
                                    </div>
                                </div>
                            </td>
                            <td style="color:var(--text-muted);max-width:200px;font-size:.82rem"><?= $k['deskripsi'] ? htmlspecialchars($k['deskripsi']) : '<em style="opacity:.5">-</em>' ?></td>
                            <td style="text-align:center">
                                <span class="badge-barang"><?= $k['jumlah_barang'] ?></span>
                                <?php if ($k['barang_habis'] > 0): ?>
                                <div style="font-size:.68rem;color:var(--danger);margin-top:2px"><?= $k['barang_habis'] ?> habis</div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center">
                                <span class="badge-stok"><?= number_format($k['total_stok'], 0, ',', '.') ?></span>
                            </td>
                            <td style="text-align:center">
                                <?php if ($k['jumlah_barang'] > 0): ?>
                                <span class="badge-nilai"><?= 'Rp '.number_format($k['total_nilai'], 0, ',', '.') ?></span>
                                <?php else: ?>
                                <span style="color:var(--text-muted);font-size:.8rem">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center">
                                <?php if ($k['jumlah_barang'] == 0): ?>
                                <span style="background:var(--main-bg);color:var(--text-muted);padding:3px 8px;border-radius:6px;font-size:.72rem;font-weight:600">Kosong</span>
                                <?php elseif ($k['barang_habis'] > 0): ?>
                                <span style="background:var(--danger-light);color:var(--danger);padding:3px 8px;border-radius:6px;font-size:.72rem;font-weight:600">Peringatan</span>
                                <?php else: ?>
                                <span style="background:var(--success-light);color:var(--success);padding:3px 8px;border-radius:6px;font-size:.72rem;font-weight:600">Aktif</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center">
                                <div style="display:flex;gap:4px;justify-content:center">
                                    <button class="btn-sm-action btn-detail has-tooltip" data-tip="Lihat Barang" onclick="window.location='kategori.php?detail=<?= $k['id'] ?>&page=<?= $current_page ?><?= $search ? '&search='.urlencode($search) : '' ?>'">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                    <button class="btn-sm-action btn-edit has-tooltip" data-tip="Edit" onclick='loadEdit(<?= json_encode($k) ?>)'>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    </button>
                                    <?php if ($k['jumlah_barang'] == 0): ?>
                                    <a href="kategori.php?hapus=<?= $k['id'] ?>&page=<?= $current_page ?><?= $search ? '&search='.urlencode($search) : '' ?>" class="btn-sm-action btn-delete has-tooltip" data-tip="Hapus" onclick="return confirm('Yakin hapus kategori &quot;<?= addslashes($k['nama_kategori']) ?>&quot;?')">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                    </a>
                                    <?php else: ?>
                                    <span class="has-tooltip" data-tip="Masih ada <?= $k['jumlah_barang'] ?> barang" style="display:inline-flex;width:32px;height:32px;align-items:center;justify-content:center">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--text-muted)" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php $no++; endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- ===== PAGINATION FOOTER ===== -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination-wrapper">
                <div class="pagination-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_items) ?></strong> dari <strong><?= $total_items ?></strong> kategori
                </div>
                <nav>
                    <ul class="pagination">
                        <!-- Tombol Previous -->
                        <?php if ($current_page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= build_page_url($current_page - 1, $search) ?>" aria-label="Previous">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
                            </a>
                        </li>
                        <?php else: ?>
                        <li class="page-item disabled">
                            <span class="page-link">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
                            </span>
                        </li>
                        <?php endif; ?>

                        <?php
                        // Logika penomoran halaman dengan ellipsis
                        $start_page = 1;
                        $end_page = $total_pages;
                        $max_visible = 5;

                        if ($total_pages > $max_visible) {
                            $half = floor($max_visible / 2);
                            $start_page = max(1, $current_page - $half);
                            $end_page = min($total_pages, $start_page + $max_visible - 1);

                            if ($end_page - $start_page < $max_visible - 1) {
                                $start_page = max(1, $end_page - $max_visible + 1);
                            }
                        }

                        // Tombol halaman 1 + ellipsis kiri
                        if ($start_page > 1) {
                            echo '<li class="page-item"><a class="page-link" href="' . build_page_url(1, $search) . '">1</a></li>';
                            if ($start_page > 2) {
                                echo '<li class="page-item disabled"><span class="page-link page-ellipsis">&hellip;</span></li>';
                            }
                        }

                        // Nomor halaman
                        for ($i = $start_page; $i <= $end_page; $i++) {
                            $active = ($i === $current_page) ? ' active' : '';
                            echo '<li class="page-item' . $active . '"><a class="page-link" href="' . build_page_url($i, $search) . '">' . $i . '</a></li>';
                        }

                        // Ellipsis kanan + tombol halaman terakhir
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) {
                                echo '<li class="page-item disabled"><span class="page-link page-ellipsis">&hellip;</span></li>';
                            }
                            echo '<li class="page-item"><a class="page-link" href="' . build_page_url($total_pages, $search) . '">' . $total_pages . '</a></li>';
                        }
                        ?>

                        <!-- Tombol Next -->
                        <?php if ($current_page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= build_page_url($current_page + 1, $search) ?>" aria-label="Next">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                            </a>
                        </li>
                        <?php else: ?>
                        <li class="page-item disabled">
                            <span class="page-link">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                            </span>
                        </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
            <!-- ===== END PAGINATION ===== -->

            <?php else: ?>
            <div style="padding:40px;text-align:center;color:var(--text-muted);font-size:.875rem">
                <?php if ($search): ?>Tidak ada hasil pencarian.<?php else: ?>Belum ada data kategori.<?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Tambah/Edit Kategori -->
<div class="modal fade" id="modalKategori" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="kategori.php<?= $search ? '?search='.urlencode($search).'&page='.$current_page : '?page='.$current_page ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle" style="font-weight:800">Tambah Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_kategori" id="fId">
                    <div class="mb-3">
                        <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Nama Kategori <span style="color:var(--danger)">*</span></label>
                        <input type="text" name="nama_kategori" id="fNama" class="form-control" placeholder="Contoh: Kemeja, Kaos, Celana..." required autofocus>
                        <div style="font-size:.72rem;color:var(--text-muted);margin-top:4px">Nama kategori harus unik, tidak boleh sama dengan kategori lain.</div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Deskripsi (Opsional)</label>
                        <textarea name="deskripsi" id="fDeskripsi" class="form-control" rows="3" placeholder="Deskripsi singkat tentang kategori ini..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius:10px;font-weight:600">Batal</button>
                    <button type="submit" class="btn btn-primary-custom">
                        <svg style="display:inline;vertical-align:middle;margin-right:4px" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        Simpan Kategori
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

function resetForm(){
    document.getElementById('fId').value='';
    document.getElementById('fNama').value='';
    document.getElementById('fDeskripsi').value='';
    document.getElementById('modalTitle').textContent='Tambah Kategori';
}

function loadEdit(data){
    document.getElementById('fId').value=data.id;
    document.getElementById('fNama').value=data.nama_kategori;
    document.getElementById('fDeskripsi').value=data.deskripsi||'';
    document.getElementById('modalTitle').textContent='Edit Kategori';
    new bootstrap.Modal(document.getElementById('modalKategori')).show();
}

document.addEventListener('keydown', function(e){
    if(e.key==='Escape' && <?= $detail_kategori ? 'true' : 'false' ?>){
        window.location='kategori.php?page=<?= $current_page ?><?= $search ? '&search='.urlencode($search) : '' ?>';
    }
});
</script>
</body>
</html>