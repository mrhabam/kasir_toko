<?php
require_once 'config.php';
cek_login();
cek_admin();

// Proses hapus barang
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $conn->prepare("UPDATE barang SET status = 0 WHERE id = ?")->execute([$id]);
    alert('Barang berhasil dihapus (dinonaktifkan).');
    // Redirect dengan mempertahankan parameter search & page
    $redir = 'barang.php';
    $params = [];
    if (!empty($_GET['search'])) $params['search'] = $_GET['search'];
    redirect($redir . ($params ? '?' . http_build_query($params) : ''));
}

// Proses tambah/ubah barang
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_barang = $_POST['id_barang'] ?? 0;
    $kode = trim($_POST['kode_barang'] ?? '');
    $nama = trim($_POST['nama_barang'] ?? '');
    $id_kategori = (int)($_POST['id_kategori'] ?? 0);
    $harga_beli = (float)str_replace('.', '', $_POST['harga_beli'] ?? '0');
    $harga_jual = (float)str_replace('.', '', $_POST['harga_jual'] ?? '0');
    $stok = (int)($_POST['stok'] ?? 0);
    $satuan = trim($_POST['satuan'] ?? 'pcs');

    if (empty($kode) || empty($nama) || $id_kategori <= 0 || $harga_jual <= 0) {
        alert('Semua field wajib diisi dengan benar.', 'error');
    } else {
        if ($id_barang > 0) {
            $stmt = $conn->prepare("
                UPDATE barang SET kode_barang=?, nama_barang=?, id_kategori=?, harga_beli=?, harga_jual=?, stok=?, satuan=?
                WHERE id=?
            ");
            $stmt->execute([$kode, $nama, $id_kategori, $harga_beli, $harga_jual, $stok, $satuan, $id_barang]);
            alert('Data barang berhasil diperbarui.');
        } else {
            $stmt = $conn->prepare("
                INSERT INTO barang (kode_barang, nama_barang, id_kategori, harga_beli, harga_jual, stok, satuan)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$kode, $nama, $id_kategori, $harga_beli, $harga_jual, $stok, $satuan]);
            alert('Barang baru berhasil ditambahkan.');
        }
        $redir = 'barang.php';
        $params = [];
        if (!empty($_POST['search_keep'])) $params['search'] = $_POST['search_keep'];
        redirect($redir . ($params ? '?' . http_build_query($params) : ''));
    }
}

// Ambil data untuk edit
 $edit_data = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM barang WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_data = $stmt->fetch();
}

// Ambil semua kategori
 $kategori_list = $conn->query("SELECT * FROM kategori ORDER BY nama_kategori")->fetchAll();

// ========== PENCARIAN & PAGINATION ==========
 $search = trim($_GET['search'] ?? '');

// Bangun WHERE clause untuk pencarian
 $where = "WHERE b.status = 1";
 $search_params = [];
if ($search !== '') {
    $where .= " AND (b.kode_barang LIKE ? OR b.nama_barang LIKE ? OR k.nama_kategori LIKE ?)";
    $search_params[] = "%$search%";
    $search_params[] = "%$search%";
    $search_params[] = "%$search%";
}

// Hitung total data (dengan filter)
 $count_sql = "SELECT COUNT(*) FROM barang b LEFT JOIN kategori k ON b.id_kategori = k.id $where";
 $stmt_count = $conn->prepare($count_sql);
 $stmt_count->execute($search_params);
 $total_items = (int)$stmt_count->fetchColumn();

// Pagination
 $per_page = 10;
 $current_page = max(1, (int)($_GET['page'] ?? 1));
 $total_pages = max(1, ceil($total_items / $per_page));

// Redirect jika halaman melebihi total
if ($current_page > $total_pages) {
    $redir = 'barang.php';
    $params = [];
    if ($search) $params['search'] = $search;
    $params['page'] = $total_pages;
    redirect($redir . '?' . http_build_query($params));
}

 $offset = ($current_page - 1) * $per_page;

// Ambil data per halaman
 $data_sql = "
    SELECT b.*, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id
    $where
    ORDER BY b.nama_barang ASC
    LIMIT $per_page OFFSET $offset
";
 $stmt_data = $conn->prepare($data_sql);
 $stmt_data->execute($search_params);
 $barang_list = $stmt_data->fetchAll();

// Helper: buat URL pagination
function build_page_url($p, $search) {
    $params = [];
    if ($search) $params['search'] = $search;
    if ($p > 1) $params['page'] = $p;
    return 'barang.php' . ($params ? '?' . http_build_query($params) : '');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Barang - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg:#0F172A; --sidebar-hover:#1E293B; --main-bg:#F1F5F9;
            --card-bg:#FFFFFF; --primary:#0D9488; --primary-light:#CCFBF1; --primary-dark:#0F766E;
            --accent:#F59E0B; --accent-light:#FEF3C7;
            --danger:#EF4444; --danger-light:#FEE2E2;
            --success:#22C55E; --success-light:#DCFCE7;
            --info:#2563EB; --info-light:#DBEAFE;
            --text-dark:#0F172A; --text-body:#334155; --text-muted:#94A3B8; --border:#E2E8F0;
        }
        *,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--main-bg);color:var(--text-body);min-height:100vh}

        .sidebar{position:fixed;left:0;top:0;bottom:0;width:260px;background:var(--sidebar-bg);color:#fff;z-index:1000;display:flex;flex-direction:column;transition:transform .3s}
        .sidebar-brand{padding:24px 20px;border-bottom:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:12px}
        .sidebar-brand .brand-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--primary),var(--accent));border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .sidebar-brand h5{font-weight:800;font-size:1rem;margin:0}
        .sidebar-brand small{color:var(--text-muted);font-size:.7rem}
        .sidebar-menu{flex:1;padding:16px 12px;overflow-y:auto}
        .menu-label{color:var(--text-muted);font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;padding:8px 12px 6px;margin-top:8px}
        .menu-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;color:#CBD5E1;text-decoration:none;font-size:.875rem;font-weight:500;transition:all .2s;margin-bottom:2px}
        .menu-item:hover{background:var(--sidebar-hover);color:#fff}
        .menu-item.active{background:var(--primary);color:#fff;box-shadow:0 4px 12px rgba(13,148,136,.3)}
        .menu-item svg{width:18px;height:18px;flex-shrink:0}
        .sidebar-footer{padding:16px 12px;border-top:1px solid rgba(255,255,255,.06)}
        .user-info{display:flex;align-items:center;gap:10px;padding:8px 12px;margin-bottom:8px}
        .user-avatar{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0}
        .user-info .user-name{font-weight:600;font-size:.85rem}
        .user-info .user-role{font-size:.7rem;color:var(--text-muted);text-transform:capitalize}
        .btn-logout{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;color:#FCA5A5;text-decoration:none;font-size:.85rem;font-weight:500;transition:all .2s;width:100%;border:none;background:none;cursor:pointer}
        .btn-logout:hover{background:rgba(239,68,68,.1);color:#EF4444}

        .main-content{margin-left:260px;min-height:100vh}
        .topbar{background:var(--card-bg);border-bottom:1px solid var(--border);padding:16px 28px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
        .topbar h4{font-weight:800;color:var(--text-dark);font-size:1.25rem}
        .content-area{padding:28px}

        .card-custom{background:var(--card-bg);border-radius:16px;border:1px solid var(--border);overflow:hidden}
        .card-header-custom{padding:18px 24px;border-bottom:1px solid var(--border);font-weight:700;color:var(--text-dark);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}
        .form-control,.form-select{border:1px solid var(--border);border-radius:10px;padding:10px 14px;font-size:.9rem;transition:all .2s}
        .form-control:focus,.form-select:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(13,148,136,.15)}
        .btn-primary-custom{background:var(--primary);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-weight:600;transition:all .2s}
        .btn-primary-custom:hover{background:var(--primary-dark);color:#fff;transform:translateY(-1px)}

        .btn-sm-action{width:32px;height:32px;border-radius:8px;border:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all .2s}
        .btn-edit{background:#DBEAFE;color:#2563EB}.btn-edit:hover{background:#BFDBFE}
        .btn-delete{background:var(--danger-light);color:var(--danger)}.btn-delete:hover{background:#FECACA}

        .table-card .table{margin:0}
        .table-card .table th{background:#F8FAFC;color:var(--text-muted);font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:12px 20px;border-bottom:1px solid var(--border)}
        .table-card .table td{padding:12px 20px;font-size:.875rem;border-bottom:1px solid #F1F5F9;vertical-align:middle}

        .badge-stok{padding:3px 8px;border-radius:6px;font-size:.75rem;font-weight:600;display:inline-flex;align-items:center;gap:4px}
        .stok-aman{background:var(--success-light);color:#065F46}
        .stok-rendah{background:var(--accent-light);color:#92400E}
        .stok-habis{background:var(--danger-light);color:var(--danger)}

        .search-box{position:relative;max-width:280px}
        .search-box input{padding-left:38px;font-size:.85rem}
        .search-box svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted);pointer-events:none}

        .sidebar-toggle{display:none;background:none;border:none;color:var(--text-dark);cursor:pointer}
        .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}

        /* ===== PAGINATION ===== */
        .pagination-wrapper{padding:16px 24px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:#FAFBFC}
        .pagination-info{font-size:.8rem;color:var(--text-muted);font-weight:500}
        .pagination-info strong{color:var(--text-dark);font-weight:700}
        .pagination{margin:0;display:flex;flex-wrap:wrap;gap:4px}
        .pagination .page-link{border:1px solid var(--border);color:var(--text-body);font-size:.82rem;font-weight:600;padding:7px 12px;border-radius:8px!important;margin:0 2px;transition:all .2s;background:var(--card-bg);line-height:1.2;text-decoration:none;display:inline-block}
        .pagination .page-link:hover{background:var(--primary-light);color:var(--primary);border-color:var(--primary);transform:translateY(-1px)}
        .pagination .page-item.active .page-link{background:var(--primary);color:#fff;border-color:var(--primary);box-shadow:0 3px 8px rgba(13,148,136,.3)}
        .pagination .page-item.disabled .page-link{background:var(--main-bg);color:var(--text-muted);border-color:var(--border);pointer-events:none;opacity:.6}
        .pagination .page-item:first-child .page-link{border-radius:8px!important}
        .pagination .page-item:last-child .page-link{border-radius:8px!important}
        .pagination .page-ellipsis{background:none;border:none!important;color:var(--text-muted);padding:7px 6px;font-weight:700;cursor:default}

        /* ===== MODAL ===== */
        .modal .modal-content{border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.15)}
        .modal .modal-header{border-bottom:1px solid var(--border);padding:20px 24px}
        .modal .modal-body{padding:24px}
        .modal .modal-footer{border-top:1px solid var(--border);padding:16px 24px}

        .highlight{background:var(--accent-light);color:#92400E;padding:0 2px;border-radius:3px}

        @media(max-width:992px){.sidebar{transform:translateX(-100%)}.sidebar.show{transform:translateX(0)}.sidebar-overlay.show{display:block}.main-content{margin-left:0}.sidebar-toggle{display:block}}
        @media(max-width:576px){.content-area{padding:16px}.topbar{padding:12px 16px}.pagination-wrapper{flex-direction:column;align-items:stretch;text-align:center}.pagination{justify-content:center}.search-box{max-width:100%}.card-header-custom{flex-direction:column;align-items:stretch}.card-header-custom .search-box{max-width:100%}}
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
        <a href="barang.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>Data Barang</a>
        <a href="kategori.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg>Kategori</a>
        <a href="pengguna.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Pengguna</a>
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
            <h4>Data Barang</h4>
        </div>
        <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalBarang" onclick="resetForm()">
            <svg style="display:inline;vertical-align:middle;margin-right:6px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Tambah Barang
        </button>
    </div>

    <div class="content-area">
        <?= tampil_alert() ?>

        <div class="card-custom table-card">
            <div class="card-header-custom">
                <span>Daftar Barang<?= $search ? ' (Ditemukan: ' . $total_items . ')' : ' (Total: ' . $total_items . ')' ?></span>
                <form method="GET" class="search-box" style="margin:0">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" name="search" class="form-control" placeholder="Cari kode, nama, kategori..." value="<?= htmlspecialchars($search) ?>">
                </form>
            </div>
            <div style="overflow-x:auto">
                <table class="table" id="tableBarang">
                    <thead>
                        <tr>
                            <th style="width:40px">No</th>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th>Kategori</th>
                            <th>Harga Beli</th>
                            <th>Harga Jual</th>
                            <th>Stok</th>
                            <th style="width:100px;text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($barang_list)):
                            $no = $offset + 1;
                            foreach ($barang_list as $b):
                                $stokClass = $b['stok'] <= 0 ? 'habis' : ($b['stok'] <= 10 ? 'rendah' : 'aman');
                                $stokText = $b['stok'] <= 0 ? 'Habis' : ($b['stok'] <= 10 ? 'Rendah' : $b['stok'] . ' ' . htmlspecialchars($b['satuan']));
                        ?>
                        <tr>
                            <td style="color:var(--text-muted);font-size:.8rem;font-weight:600"><?= $no ?></td>
                            <td><code style="font-size:.8rem;background:#F1F5F9;padding:3px 8px;border-radius:6px;color:var(--text-dark)"><?= highlight_search($b['kode_barang'], $search) ?></code></td>
                            <td><strong style="color:var(--text-dark)"><?= highlight_search($b['nama_barang'], $search) ?></strong></td>
                            <td style="color:var(--text-muted)"><?= highlight_search($b['nama_kategori'] ?? '-', $search) ?></td>
                            <td style="font-size:.85rem"><?= format_rupiah($b['harga_beli']) ?></td>
                            <td><strong style="color:var(--text-dark)"><?= format_rupiah($b['harga_jual']) ?></strong></td>
                            <td>
                                <span class="badge-stok stok-<?= $stokClass ?>">
                                    <?php if ($b['stok'] <= 0): ?>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                                    <?php endif; ?>
                                    <?= $stokText ?>
                                </span>
                            </td>
                            <td style="text-align:center">
                                <div style="display:flex;gap:4px;justify-content:center">
                                    <button class="btn-sm-action btn-edit" title="Edit" onclick='loadEdit(<?= json_encode($b) ?>)'>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    </button>
                                    <a href="<?= build_page_url($current_page, $search) ?>&hapus=<?= $b['id'] ?>" class="btn-sm-action btn-delete" title="Hapus" onclick="return confirm('Yakin hapus barang &quot;<?= addslashes($b['nama_barang']) ?>&quot;?')">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php $no++; endforeach; ?>
                        <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align:center;padding:48px 20px;color:var(--text-muted)">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="display:block;margin:0 auto 12px;opacity:.25"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                                <?php if ($search): ?>Tidak ada hasil untuk "<?= htmlspecialchars($search) ?>"<?php else: ?>Belum ada data barang<?php endif; ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- ===== PAGINATION ===== -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination-wrapper">
                <div class="pagination-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_items) ?></strong> dari <strong><?= $total_items ?></strong> barang
                </div>
                <nav>
                    <ul class="pagination">
                        <!-- Previous -->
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
                        // Smart ellipsis
                        $max_visible = 5;
                        $start_p = 1;
                        $end_p = $total_pages;

                        if ($total_pages > $max_visible) {
                            $half = floor($max_visible / 2);
                            $start_p = max(1, $current_page - $half);
                            $end_p = min($total_pages, $start_p + $max_visible - 1);
                            if ($end_p - $start_p < $max_visible - 1) {
                                $start_p = max(1, $end_p - $max_visible + 1);
                            }
                        }

                        // Halaman 1 + ellipsis kiri
                        if ($start_p > 1) {
                            echo '<li class="page-item"><a class="page-link" href="' . build_page_url(1, $search) . '">1</a></li>';
                            if ($start_p > 2) {
                                echo '<li class="page-item disabled"><span class="page-link page-ellipsis">&hellip;</span></li>';
                            }
                        }

                        // Nomor halaman
                        for ($p = $start_p; $p <= $end_p; $p++) {
                            $active = ($p === $current_page) ? ' active' : '';
                            echo '<li class="page-item' . $active . '"><a class="page-link" href="' . build_page_url($p, $search) . '">' . $p . '</a></li>';
                        }

                        // Ellipsis kanan + halaman terakhir
                        if ($end_p < $total_pages) {
                            if ($end_p < $total_pages - 1) {
                                echo '<li class="page-item disabled"><span class="page-link page-ellipsis">&hellip;</span></li>';
                            }
                            echo '<li class="page-item"><a class="page-link" href="' . build_page_url($total_pages, $search) . '">' . $total_pages . '</a></li>';
                        }
                        ?>

                        <!-- Next -->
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
        </div>
    </div>
</div>

<!-- Modal Tambah/Edit Barang -->
<div class="modal fade" id="modalBarang" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?= build_page_url($current_page, $search) ?>">
                <input type="hidden" name="search_keep" value="<?= htmlspecialchars($search) ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle" style="font-weight:800">Tambah Barang</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_barang" id="fId">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Kode Barang <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="kode_barang" id="fKode" class="form-control" placeholder="KM-001" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Satuan</label>
                            <select name="satuan" id="fSatuan" class="form-select">
                                <option value="pcs">Pcs</option>
                                <option value="pasang">Pasang</option>
                                <option value="lusin">Lusin</option>
                                <option value="kg">Kg</option>
                                <option value="meter">Meter</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Nama Barang <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="nama_barang" id="fNama" class="form-control" placeholder="Kemeja Putih Slim Fit" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Kategori <span style="color:var(--danger)">*</span></label>
                            <select name="id_kategori" id="fKategori" class="form-select" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($kategori_list as $k): ?>
                                <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Harga Beli</label>
                            <input type="text" name="harga_beli" id="fHargaBeli" class="form-control" placeholder="0" oninput="formatNumberInput(this)">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Harga Jual <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="harga_jual" id="fHargaJual" class="form-control" placeholder="0" required oninput="formatNumberInput(this)">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Stok Awal</label>
                            <input type="number" name="stok" id="fStok" class="form-control" min="0" value="0" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius:10px;font-weight:600">Batal</button>
                    <button type="submit" class="btn btn-primary-custom">
                        <svg style="display:inline;vertical-align:middle;margin-right:4px" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

function formatNumberInput(el) {
    let val = el.value.replace(/\D/g, '');
    el.value = val ? parseInt(val).toLocaleString('id-ID') : '';
}

function resetForm() {
    document.getElementById('fId').value = '';
    document.getElementById('fKode').value = '';
    document.getElementById('fNama').value = '';
    document.getElementById('fKategori').value = '';
    document.getElementById('fHargaBeli').value = '';
    document.getElementById('fHargaJual').value = '';
    document.getElementById('fStok').value = '0';
    document.getElementById('fSatuan').value = 'pcs';
    document.getElementById('modalTitle').textContent = 'Tambah Barang';
    document.getElementById('fKode').removeAttribute('readonly');
}

function loadEdit(data) {
    document.getElementById('fId').value = data.id;
    document.getElementById('fKode').value = data.kode_barang;
    document.getElementById('fNama').value = data.nama_barang;
    document.getElementById('fKategori').value = data.id_kategori;
    document.getElementById('fHargaBeli').value = parseFloat(data.harga_beli).toLocaleString('id-ID');
    document.getElementById('fHargaJual').value = parseFloat(data.harga_jual).toLocaleString('id-ID');
    document.getElementById('fStok').value = data.stok;
    document.getElementById('fSatuan').value = data.satuan;
    document.getElementById('modalTitle').textContent = 'Edit Barang';
    document.getElementById('fKode').setAttribute('readonly', 'true');
    new bootstrap.Modal(document.getElementById('modalBarang')).show();
}
</script>
</body>
</html>