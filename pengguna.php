<?php
require_once 'config.php';
cek_login();
cek_admin();

// Tidak boleh hapus diri sendiri
 $current_user_id = $_SESSION['user_id'];

// Proses hapus
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    if ($id === $current_user_id) {
        alert('Anda tidak bisa menghapus akun sendiri.', 'error');
    } else {
        // Cek apakah user memiliki transaksi
        $cek = $conn->prepare("SELECT COUNT(*) FROM transaksi WHERE id_user = ?");
        $cek->execute([$id]);
        if ($cek->fetchColumn() > 0) {
            // Nonaktifkan saja
            $conn->prepare("UPDATE users SET status = 0 WHERE id = ?")->execute([$id]);
            alert('Pengguna dinonaktifkan karena memiliki riwayat transaksi.');
        } else {
            $conn->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            alert('Pengguna berhasil dihapus.');
        }
    }
    redirect('pengguna.php');
}

// Proses tambah/ubah
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_user = (int)($_POST['id_user'] ?? 0);
    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $role = $_POST['role'] ?? 'kasir';
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if (empty($nama) || empty($username)) {
        alert('Nama dan username wajib diisi.', 'error');
    } elseif ($id_user === 0 && (empty($password) || $password !== $password2)) {
        alert('Password wajib diisi dan harus cocok.', 'error');
    } elseif (!empty($password) && $password !== $password2) {
        alert('Konfirmasi password tidak cocok.', 'error');
    } else {
        // Cek username unik
        $cek_uname = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
        $cek_uname->execute([$username, $id_user]);
        if ($cek_uname->fetchColumn() > 0) {
            alert('Username sudah digunakan oleh pengguna lain.', 'error');
        } else {
            if ($id_user > 0) {
                // Update
                if (!empty($password)) {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET nama=?, username=?, role=?, password=? WHERE id=?");
                    $stmt->execute([$nama, $username, $role, $hashed, $id_user]);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET nama=?, username=?, role=? WHERE id=?");
                    $stmt->execute([$nama, $username, $role, $id_user]);
                }
                alert('Data pengguna berhasil diperbarui.');
            } else {
                // Insert
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (nama, username, password, role) VALUES (?, ?, ?, ?)");
                $stmt->execute([$nama, $username, $hashed, $role]);
                alert('Pengguna baru berhasil ditambahkan.');
            }
            redirect('pengguna.php');
        }
    }
}

// Edit data
 $edit_data = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_data = $stmt->fetch();
}

// List pengguna
 $user_list = $conn->query("
    SELECT u.*,
           (SELECT COUNT(*) FROM transaksi t WHERE t.id_user = u.id) as total_transaksi,
           (SELECT COALESCE(SUM(t.total),0) FROM transaksi t WHERE t.id_user = u.id AND t.status='selesai') as total_penjualan
    FROM users u
    ORDER BY u.role ASC, u.nama ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengguna - Sistem Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-bg:#0F172A;--sidebar-hover:#1E293B;--main-bg:#F1F5F9;--card-bg:#FFF;--primary:#0D9488;--primary-light:#CCFBF1;--accent:#F59E0B;--accent-light:#FEF3C7;--danger:#EF4444;--danger-light:#FEE2E2;--text-dark:#0F172A;--text-body:#334155;--text-muted:#94A3B8;--border:#E2E8F0}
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
        .btn-primary-custom{background:var(--primary);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-weight:600;transition:all .2s}
        .btn-primary-custom:hover{background:#0F766E;color:#fff;transform:translateY(-1px)}
        .btn-sm-action{width:32px;height:32px;border-radius:8px;border:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all .2s;text-decoration:none}
        .btn-edit{background:#DBEAFE;color:#2563EB}.btn-edit:hover{background:#BFDBFE}
        .btn-delete{background:var(--danger-light);color:var(--danger)}.btn-delete:hover{background:#FECACA}
        .btn-toggle{background:var(--accent-light);color:#D97706}.btn-toggle:hover{background:#FDE68A}
        .table-card .table{margin:0}
        .table-card .table th{background:#F8FAFC;color:var(--text-muted);font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:12px 20px;border-bottom:1px solid var(--border)}
        .table-card .table td{padding:14px 20px;font-size:.875rem;border-bottom:1px solid #F1F5F9;vertical-align:middle}
        .badge-role{padding:4px 10px;border-radius:8px;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em}
        .badge-admin{background:var(--accent-light);color:#D97706}
        .badge-kasir{background:var(--primary-light);color:var(--primary)}
        .badge-aktif{background:#D1FAE5;color:#065F46}
        .badge-nonaktif{background:var(--danger-light);color:var(--danger)}
        .user-card-avatar{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:1rem;flex-shrink:0}
        .avatar-admin{background:linear-gradient(135deg,#FDE68A,#F59E0B);color:#92400E}
        .avatar-kasir{background:linear-gradient(135deg,#99F6E4,#0D9488);color:#065F46}
        .sidebar-toggle{display:none;background:none;border:none;color:var(--text-dark);cursor:pointer}
        .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}
        @media(max-width:992px){.sidebar{transform:translateX(-100%)}.sidebar.show{transform:translateX(0)}.sidebar-overlay.show{display:block}.main-content{margin-left:0}.sidebar-toggle{display:block}}
        @media(max-width:576px){.content-area{padding:16px}.topbar{padding:12px 16px}}
        .modal .modal-content{border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.15)}
        .modal .modal-header{border-bottom:1px solid var(--border);padding:20px 24px}
        .modal .modal-body{padding:24px}.modal .modal-footer{border-top:1px solid var(--border);padding:16px 24px}
        .password-hint{font-size:.75rem;color:var(--text-muted);margin-top:4px}
        .stat-mini{display:flex;flex-direction:column;align-items:center;gap:2px}
        .stat-mini .val{font-weight:700;font-size:.85rem;color:var(--text-dark)}
        .stat-mini .lbl{font-size:.7rem;color:var(--text-muted)}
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
        <a href="pengguna.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>Pengguna</a>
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
            <h4>Data Pengguna</h4>
        </div>
        <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalPengguna" onclick="resetForm()">
            <svg style="display:inline;vertical-align:middle;margin-right:6px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Tambah Pengguna
        </button>
    </div>

    <div class="content-area">
        <?= tampil_alert() ?>

        <!-- Info Cards -->
        <div class="row g-3 mb-4">
            <div class="col-4">
                <div class="card-custom" style="padding:20px;text-align:center">
                    <div style="font-size:1.8rem;font-weight:800;color:var(--text-dark)"><?= count($user_list) ?></div>
                    <div style="font-size:.8rem;color:var(--text-muted);font-weight:500">Total Pengguna</div>
                </div>
            </div>
            <div class="col-4">
                <div class="card-custom" style="padding:20px;text-align:center">
                    <?php $admin_count = count(array_filter($user_list, fn($u) => $u['role']==='admin' && $u['status']==1)); ?>
                    <div style="font-size:1.8rem;font-weight:800;color:var(--accent)"><?= $admin_count ?></div>
                    <div style="font-size:.8rem;color:var(--text-muted);font-weight:500">Admin Aktif</div>
                </div>
            </div>
            <div class="col-4">
                <div class="card-custom" style="padding:20px;text-align:center">
                    <?php $kasir_count = count(array_filter($user_list, fn($u) => $u['role']==='kasir' && $u['status']==1)); ?>
                    <div style="font-size:1.8rem;font-weight:800;color:var(--primary)"><?= $kasir_count ?></div>
                    <div style="font-size:.8rem;color:var(--text-muted);font-weight:500">Kasir Aktif</div>
                </div>
            </div>
        </div>

        <!-- Tabel Pengguna -->
        <div class="card-custom table-card">
            <div class="card-header-custom">
                <span>Daftar Pengguna</span>
            </div>
            <div style="overflow-x:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Pengguna</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th style="text-align:center">Transaksi</th>
                            <th style="text-align:right">Total Penjualan</th>
                            <th style="width:120px;text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($user_list as $u): ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:12px">
                                    <div class="user-card-avatar avatar-<?= $u['role'] ?>">
                                        <?= strtoupper(mb_substr($u['nama'], 0, 2)) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:700;color:var(--text-dark)"><?= htmlspecialchars($u['nama']) ?></div>
                                        <div style="font-size:.75rem;color:var(--text-muted)">Bergabung <?= date('d/m/Y', strtotime($u['created_at'])) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><code style="background:#F1F5F9;padding:3px 8px;border-radius:6px;font-size:.85rem"><?= htmlspecialchars($u['username']) ?></code></td>
                            <td><span class="badge-role badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                            <td>
                                <?php if ($u['status'] == 1): ?>
                                    <span class="badge-aktif" style="padding:4px 10px;border-radius:8px;font-size:.75rem;font-weight:600;background:#D1FAE5;color:#065F46">Aktif</span>
                                <?php else: ?>
                                    <span class="badge-nonaktif" style="padding:4px 10px;border-radius:8px;font-size:.75rem;font-weight:600;background:var(--danger-light);color:var(--danger)">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center"><strong><?= $u['total_transaksi'] ?></strong></td>
                            <td style="text-align:right;font-weight:600"><?= format_rupiah($u['total_penjualan']) ?></td>
                            <td style="text-align:center">
                                <div style="display:flex;gap:4px;justify-content:center">
                                    <button class="btn-sm-action btn-edit" title="Edit" onclick='loadEdit(<?= json_encode($u) ?>)'>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    </button>
                                    <?php if ($u['id'] !== $current_user_id): ?>
                                        <?php if ($u['status'] == 1): ?>
                                        <a href="pengguna.php?hapus=<?= $u['id'] ?>" class="btn-sm-action btn-delete" title="Hapus/Nonaktifkan" onclick="return confirm('Yakin nonaktifkan pengguna ini?')">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                        </a>
                                        <?php else: ?>
                                        <a href="pengguna.php?aktifkan=<?= $u['id'] ?>" class="btn-sm-action btn-toggle" title="Aktifkan" onclick="return confirm('Aktifkan pengguna ini?')">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                        </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="font-size:.7rem;color:var(--text-muted);padding:0 4px">Anda</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah/Edit Pengguna -->
<div class="modal fade" id="modalPengguna" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="pengguna.php">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle" style="font-weight:800">Tambah Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_user" id="fId">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Nama Lengkap</label>
                            <input type="text" name="nama" id="fNama" class="form-control" placeholder="Bebbi Aulia Maharani" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Username</label>
                            <input type="text" name="username" id="fUsername" class="form-control" placeholder="bebbi123" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Role</label>
                            <select name="role" id="fRole" class="form-select" required>
                                <option value="kasir">Kasir</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Password</label>
                            <input type="password" name="password" id="fPassword" class="form-control" placeholder="Min. 6 karakter" minlength="6">
                            <div class="password-hint" id="passHint">Wajib diisi untuk pengguna baru</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Konfirmasi Password</label>
                            <input type="password" name="password2" id="fPassword2" class="form-control" placeholder="Ulangi password">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius:10px">Batal</button>
                    <button type="submit" class="btn btn-primary-custom">Simpan Pengguna</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
// Proses aktifkan pengguna (di luar HTML atas agar tidak interfere)
if (isset($_GET['aktifkan'])) {
    $id = (int)$_GET['aktifkan'];
    $conn->prepare("UPDATE users SET status = 1 WHERE id = ?")->execute([$id]);
    alert('Pengguna berhasil diaktifkan.');
    redirect('pengguna.php');
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

function resetForm(){
    document.getElementById('fId').value='';
    document.getElementById('fNama').value='';
    document.getElementById('fUsername').value='';
    document.getElementById('fRole').value='kasir';
    document.getElementById('fPassword').value='';
    document.getElementById('fPassword2').value='';
    document.getElementById('fPassword').removeAttribute('required');
    document.getElementById('modalTitle').textContent='Tambah Pengguna';
    document.getElementById('passHint').textContent='Wajib diisi untuk pengguna baru';
}

function loadEdit(data){
    document.getElementById('fId').value=data.id;
    document.getElementById('fNama').value=data.nama;
    document.getElementById('fUsername').value=data.username;
    document.getElementById('fRole').value=data.role;
    document.getElementById('fPassword').value='';
    document.getElementById('fPassword2').value='';
    document.getElementById('fPassword').removeAttribute('required');
    document.getElementById('modalTitle').textContent='Edit Pengguna';
    document.getElementById('passHint').textContent='Kosongkan jika tidak ingin mengubah password';
    new bootstrap.Modal(document.getElementById('modalPengguna')).show();
}
</script>
</body>
</html>