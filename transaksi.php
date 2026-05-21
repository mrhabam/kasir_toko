<?php
require_once 'config.php';
cek_login();

// Proses simpan transaksi
if (isset($_GET['act']) && $_GET['act'] === 'proses') {
    header('Content-Type: application/json');
    $items = json_decode($_POST['items'] ?? '[]', true);
    if (empty($items)) {
        echo json_encode(['ok' => false, 'msg' => 'Keranjang kosong.']);
        exit;
    }

    $idUser = $_SESSION['user_id'];
    $metode = $_POST['metode'] ?? 'tunai';
    $bayar = (float) str_replace(['.', ','], '', $_POST['bayar'] ?? '0');
    $total = 0;
    $err = '';

    try {
        $conn->beginTransaction();

        // PENTING: Generate kode INSIDE transaction agar lock terjaga
        $kode = generate_kode_transaksi();

        // Validasi stok dengan FOR UPDATE (kunci baris agar aman)
        foreach ($items as &$it) {
            $s = $conn->prepare("SELECT harga_jual, stok, nama_barang FROM barang WHERE id = ? AND status = 1 FOR UPDATE");
            $s->execute([$it['id']]);
            $b = $s->fetch();
            if (!$b) {
                $err = "Barang tidak ditemukan.";
                break;
            }
            if ($b['stok'] < $it['qty']) {
                $err = "Stok '{$b['nama_barang']}' sisa {$b['stok']}.";
                break;
            }
            $it['harga'] = (float) $b['harga_jual'];
            $it['sub'] = $it['harga'] * $it['qty'];
            $total += $it['sub'];
        }

        if ($err) {
            $conn->rollBack();
            echo json_encode(['ok' => false, 'msg' => $err]);
            exit;
        }

        if ($bayar < $total) {
            $conn->rollBack();
            echo json_encode(['ok' => false, 'msg' => 'Pembayaran kurang.']);
            exit;
        }

        // Insert transaksi
        $conn->prepare("INSERT INTO transaksi (kode_transaksi, id_user, tanggal, total, bayar, kembalian, metode_pembayaran, status) VALUES (?, ?, NOW(), ?, ?, ?, ?, ?)")
            ->execute([$kode, $idUser, $total, $bayar, $bayar - $total, $metode, 'selesai']);
        $idTrx = $conn->lastInsertId();

        // Insert detail & kurangi stok
        $ins = $conn->prepare("INSERT INTO detail_transaksi (id_transaksi, id_barang, harga, jumlah, subtotal) VALUES (?, ?, ?, ?, ?)");
        $stk = $conn->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?");
        foreach ($items as $it) {
            $ins->execute([$idTrx, $it['id'], $it['harga'], $it['qty'], $it['sub']]);
            $stk->execute([$it['qty'], $it['id']]);
        }

        $conn->commit();
        echo json_encode(['ok' => true, 'id' => $idTrx]);
    } catch (Exception $e) {
        $conn->rollBack();
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Ambil data struk
if (isset($_GET['act']) && $_GET['act'] === 'struk') {
    header('Content-Type: application/json');
    $id = (int) $_GET['id'];
    $t = $conn->prepare("SELECT t.*, u.nama AS kasir FROM transaksi t JOIN users u ON t.id_user = u.id WHERE t.id = ?");
    $t->execute([$id]);
    $trx = $t->fetch();
    $d = $conn->prepare("SELECT dt.*, b.nama_barang, b.kode_barang FROM detail_transaksi dt JOIN barang b ON dt.id_barang = b.id WHERE dt.id_transaksi = ? ORDER BY dt.id");
    $d->execute([$id]);
    $det = $d->fetchAll();
    echo json_encode(['ok' => true, 'trx' => $trx, 'det' => $det]);
    exit;
}

// Ambil daftar barang
 $barang = $conn->query("SELECT b.*, k.nama_kategori FROM barang b JOIN kategori k ON b.id_kategori = k.id WHERE b.status = 1 AND b.stok > 0 ORDER BY b.nama_barang")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Transaksi Baru - Sistem Kasir</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
    --sb:#0F172A;--sb-h:#1E293B;--bg:#F1F5F9;--card:#FFF;
    --pr:#0D9488;--pr-d:#0F766E;--pr-l:#CCFBF1;
    --ac:#F59E0B;--ac-l:#FEF3C7;
    --dn:#EF4444;--dn-l:#FEE2E2;
    --ok:#22C55E;--ok-l:#DCFCE7;
    --inf:#2563EB;--inf-l:#DBEAFE;
    --td:#0F172A;--tb:#334155;--tm:#94A3B8;--bd:#E2E8F0;
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--tb);min-height:100vh}

/* ========== SIDEBAR ========== */
.sidebar{position:fixed;left:0;top:0;bottom:0;width:260px;background:var(--sb);color:#fff;z-index:1000;display:flex;flex-direction:column;transition:transform .3s ease}
.sidebar-brand{padding:24px 20px;border-bottom:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:12px}
.sidebar-brand .brand-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--pr),var(--ac));border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sidebar-brand h5{font-weight:800;font-size:1rem;margin:0}
.sidebar-brand small{color:var(--tm);font-size:.7rem}
.sidebar-menu{flex:1;padding:16px 12px;overflow-y:auto}
.menu-label{color:var(--tm);font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;padding:8px 12px 6px;margin-top:8px}
.menu-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;color:#CBD5E1;text-decoration:none;font-size:.875rem;font-weight:500;transition:all .2s;margin-bottom:2px}
.menu-item:hover{background:var(--sb-h);color:#fff}
.menu-item.active{background:var(--pr);color:#fff;box-shadow:0 4px 12px rgba(13,148,136,.3)}
.menu-item svg{width:18px;height:18px;flex-shrink:0}
.sidebar-footer{padding:16px 12px;border-top:1px solid rgba(255,255,255,.06)}
.user-info{display:flex;align-items:center;gap:10px;padding:8px 12px;margin-bottom:8px}
.user-avatar{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--pr),var(--ac));display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0}
.user-info .user-name{font-weight:600;font-size:.85rem}
.user-info .user-role{font-size:.7rem;color:var(--tm);text-transform:capitalize}
.btn-logout{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;color:#FCA5A5;text-decoration:none;font-size:.85rem;font-weight:500;transition:all .2s;width:100%;border:none;background:none;cursor:pointer}
.btn-logout:hover{background:rgba(239,68,68,.1);color:var(--dn)}

/* ========== MAIN ========== */
.main-content{margin-left:260px;min-height:100vh;display:flex;flex-direction:column}
.topbar{background:var(--card);border-bottom:1px solid var(--bd);padding:16px 28px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
.topbar h4{font-weight:800;color:var(--td);font-size:1.25rem;margin:0}
.topbar-meta{display:flex;align-items:center;gap:16px}
.topbar-time{font-size:.85rem;color:var(--tm);font-weight:500;display:flex;align-items:center;gap:6px}
.topbar-time svg{opacity:.5}
.content-area{padding:24px 28px;flex:1}

/* ========== PANEL ========== */
.panel{background:var(--card);border-radius:18px;border:1px solid var(--bd);overflow:hidden;display:flex;flex-direction:column}
.panel-header{padding:18px 22px;border-bottom:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.panel-header h6{font-weight:700;color:var(--td);margin:0;font-size:.95rem}
.panel-header .ph-sub{font-size:.75rem;color:var(--tm);font-weight:400}
.panel-body{flex:1;overflow:hidden;display:flex;flex-direction:column}

/* ========== SEARCH ========== */
.search-box{padding:14px 18px;border-bottom:1px solid var(--bd);flex-shrink:0}
.search-input{width:100%;border:1px solid var(--bd);border-radius:12px;padding:11px 14px 11px 42px;font-size:.88rem;font-family:inherit;background:#F8FAFC;transition:all .2s;color:var(--td)}
.search-input:focus{border-color:var(--pr);box-shadow:0 0 0 3px rgba(13,148,136,.1);background:#fff;outline:none}
.search-wrap{position:relative}
.search-wrap svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--tm);pointer-events:none}

/* ========== PRODUCT LIST ========== */
.product-list{flex:1;overflow-y:auto;scrollbar-width:thin;scrollbar-color:#E2E8F0 transparent}
.product-list::-webkit-scrollbar{width:5px}
.product-list::-webkit-scrollbar-thumb{background:#E2E8F0;border-radius:10px}
.product-item{padding:14px 18px;border-bottom:1px solid #F1F5F9;cursor:pointer;transition:all .15s;display:flex;justify-content:space-between;align-items:center;gap:12px}
.product-item:hover{background:var(--pr-l);padding-left:22px}
.product-item:active{transform:scale(.99)}
.product-item .pi-info{flex:1;min-width:0}
.product-item .pi-name{font-weight:600;color:var(--td);font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.product-item .pi-meta{display:flex;align-items:center;gap:8px;margin-top:4px;flex-wrap:wrap}
.product-item .pi-code{font-size:.72rem;color:var(--tm);font-family:'Courier New',monospace;background:#F1F5F9;padding:2px 6px;border-radius:4px}
.product-item .pi-cat{font-size:.7rem;color:var(--pr);background:var(--pr-l);padding:2px 8px;border-radius:6px;font-weight:600}
.product-item .pi-stock{font-size:.7rem;color:var(--tm)}
.product-item .pi-price{font-weight:700;color:var(--pr);font-size:.92rem;white-space:nowrap;flex-shrink:0}

/* ========== CART ========== */
.cart-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:60px 20px;color:var(--tm);flex:1}
.cart-empty svg{opacity:.15;margin-bottom:16px}
.cart-empty .ce-title{font-size:1rem;font-weight:700;color:var(--td);margin-bottom:4px}
.cart-empty .ce-sub{font-size:.82rem}
.cart-table{width:100%;border-collapse:collapse}
.cart-table thead th{background:#F8FAFC;color:var(--tm);font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:12px 18px;border-bottom:1px solid var(--bd);text-align:left;position:sticky;top:0;z-index:2}
.cart-table thead th:nth-child(2),
.cart-table thead th:nth-child(3){text-align:center}
.cart-table thead th:nth-child(4){text-align:right}
.cart-table tbody td{padding:14px 18px;font-size:.85rem;border-bottom:1px solid #F1F5F9;vertical-align:middle}
.cart-table tbody td:nth-child(2){text-align:center}
.cart-table tbody td:nth-child(3){text-align:right;font-weight:700;color:var(--td)}
.cart-table tbody td:nth-child(4){text-align:center;width:50px}
.cart-table .ci-name{font-weight:600;color:var(--td);font-size:.85rem}
.cart-table .ci-price{font-size:.73rem;color:var(--tm);margin-top:2px}

/* Qty Control */
.qty-ctrl{display:inline-flex;align-items:center;background:#F8FAFC;border-radius:10px;border:1px solid var(--bd);overflow:hidden}
.qty-btn{width:32px;height:32px;border:none;background:transparent;cursor:pointer;font-size:1.1rem;font-weight:700;color:var(--tb);display:flex;align-items:center;justify-content:center;transition:all .15s;font-family:inherit}
.qty-btn:hover{background:var(--pr-l);color:var(--pr)}
.qty-input{width:44px;height:32px;border:none;text-align:center;font-size:.85rem;font-weight:700;font-family:inherit;background:transparent;color:var(--td);outline:none}
.qty-input::-webkit-inner-spin-button,.qty-input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}

/* Remove Button */
.btn-rm{width:32px;height:32px;border-radius:8px;border:none;background:var(--dn-l);color:var(--dn);display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all .15s}
.btn-rm:hover{background:var(--dn);color:#fff;transform:scale(1.08)}

/* ========== CART SUMMARY ========== */
.cart-summary{background:linear-gradient(180deg,#FAFBFC 0%,#F1F5F9 100%);padding:22px 24px;border-top:1px solid var(--bd);flex-shrink:0}
.cs-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:.88rem}
.cs-row .cs-label{color:var(--tm)}
.cs-row .cs-val{font-weight:600;color:var(--td)}
.cs-total{display:flex;justify-content:space-between;align-items:center;margin-top:14px;padding-top:14px;border-top:2px dashed var(--bd)}
.cs-total .cs-label{font-size:1rem;font-weight:800;color:var(--td)}
.cs-total .cs-val{font-size:1.5rem;font-weight:800;color:var(--pr)}

/* ========== PAYMENT SECTION ========== */
.payment-section{margin-top:18px;padding-top:18px;border-top:1px solid var(--bd)}
.payment-grid{display:grid;grid-template-columns:140px 1fr;gap:12px;margin-bottom:12px}
.payment-label{font-size:.72rem;font-weight:700;color:var(--tm);text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px;display:block}
.form-select,.form-input{border:1px solid var(--bd);border-radius:12px;padding:11px 14px;font-size:.9rem;font-family:inherit;background:#fff;transition:all .2s;width:100%;color:var(--td)}
.form-select:focus,.form-input:focus{border-color:var(--pr);box-shadow:0 0 0 3px rgba(13,148,136,.1);outline:none}

/* Bayar Box */
.bayar-wrap{position:relative}
.bayar-box{border:2px solid var(--bd);border-radius:14px;overflow:hidden;transition:all .2s;background:#fff}
.bayar-box.focused{border-color:var(--pr);box-shadow:0 0 0 4px rgba(13,148,136,.08)}
.bayar-box.paid{border-color:var(--pr);background:var(--pr-l)}
.bayar-input{width:100%;border:none;padding:14px 16px;font-size:1.15rem;font-weight:800;font-family:inherit;color:var(--td);background:transparent;outline:none;letter-spacing:.02em}
.bayar-input::placeholder{color:#CBD5E1;font-weight:500}
.bayar-hint{position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:.78rem;color:var(--pr);font-weight:600;display:none}
.bayar-box.paid .bayar-hint{display:block}

/* Quick Money Buttons */
.quick-money{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}
.btn-exact{background:var(--pr-l);color:var(--pr);border:1px solid rgba(13,148,136,.25);border-radius:10px;padding:7px 14px;font-size:.8rem;font-weight:700;cursor:pointer;transition:all .15s;font-family:inherit;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
.btn-exact:hover{background:var(--pr);color:#fff;border-color:var(--pr)}
.btn-money{background:#fff;border:1px solid var(--bd);border-radius:10px;padding:7px 12px;font-size:.78rem;font-weight:600;color:var(--tb);cursor:pointer;transition:all .15s;font-family:inherit}
.btn-money:hover{background:var(--pr-l);border-color:var(--pr);color:var(--pr)}

/* Warning */
.pay-warning{background:var(--dn-l);color:var(--dn);padding:10px 14px;border-radius:10px;font-size:.82rem;font-weight:600;display:none;align-items:center;gap:8px;animation:shakeX .4s ease}
.pay-warning.show{display:flex}
@keyframes shakeX{0%,100%{transform:translateX(0)}25%{transform:translateX(-6px)}75%{transform:translateX(6px)}}

/* Kembalian */
.change-box{display:none;margin-top:12px;animation:fadeUp .3s ease}
.change-box.show{display:block}
@keyframes fadeUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
.change-inner{background:var(--pr-l);border:1px solid rgba(13,148,136,.2);border-radius:14px;padding:16px 20px;display:flex;justify-content:space-between;align-items:center}
.change-label{font-size:.72rem;color:var(--pr);font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.change-value{font-size:1.35rem;font-weight:800;color:var(--pr);margin-top:2px}

/* Pay Button */
.btn-pay{background:var(--pr);color:#fff;border:none;border-radius:14px;padding:16px;font-weight:700;font-size:1rem;width:100%;cursor:pointer;transition:all .25s;font-family:inherit;display:flex;align-items:center;justify-content:center;gap:10px;margin-top:16px}
.btn-pay:hover:not(:disabled){background:var(--pr-d);transform:translateY(-2px);box-shadow:0 10px 30px rgba(13,148,136,.35)}
.btn-pay:active:not(:disabled){transform:translateY(0)}
.btn-pay:disabled{opacity:.35;cursor:not-allowed;transform:none!important;box-shadow:none!important}
.btn-pay.ready{background:linear-gradient(135deg,var(--pr),#14B8A6);animation:glow 2s ease infinite}
@keyframes glow{0%,100%{box-shadow:0 6px 20px rgba(13,148,136,.35)}50%{box-shadow:0 6px 36px rgba(13,148,136,.55)}}

/* ========== MODAL STRUK ========== */
.modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.75);backdrop-filter:blur(8px);z-index:2000;display:none;align-items:center;justify-content:center;padding:20px}
.modal-overlay.open{display:flex}
.modal-box{background:var(--bg);border-radius:24px;width:100%;max-width:420px;max-height:92vh;overflow-y:auto;box-shadow:0 32px 80px rgba(0,0,0,.3);animation:modalIn .4s cubic-bezier(.21,1.02,.73,1)}
@keyframes modalIn{from{opacity:0;transform:translateY(30px) scale(.96)}to{opacity:1;transform:none}}

/* Success Header */
.success-header{text-align:center;padding:36px 28px 24px;background:linear-gradient(180deg,var(--pr-l) 0%,var(--bg) 100%)}
.success-icon{width:72px;height:72px;border-radius:50%;background:var(--pr);display:inline-flex;align-items:center;justify-content:center;margin-bottom:14px;box-shadow:0 8px 24px rgba(13,148,136,.3);animation:popIn .5s cubic-bezier(.21,1.02,.73,1)}
.success-icon svg{width:36px;height:36px;color:#fff}
@keyframes popIn{0%{transform:scale(0)}60%{transform:scale(1.15)}100%{transform:scale(1)}}
.success-title{font-size:1.15rem;font-weight:800;color:var(--td);margin-bottom:4px}
.success-sub{font-size:.85rem;color:var(--tm)}

/* Receipt */
.receipt{background:#fff;margin:0 20px;border-radius:4px;padding:28px 22px;position:relative;box-shadow:0 2px 12px rgba(0,0,0,.04)}
.receipt::before,.receipt::after{content:'';position:absolute;left:0;right:0;height:10px;background:radial-gradient(circle at 6px -2px,transparent 5px,var(--bg) 5px);background-size:12px 10px}
.receipt::before{top:-10px}
.receipt::after{bottom:-10px;transform:rotate(180deg)}
.receipt-shop{text-align:center;padding-bottom:14px;border-bottom:2px dashed var(--bd);margin-bottom:14px}
.receipt-shop h3{font-weight:800;font-size:1.1rem;color:var(--td);letter-spacing:.03em}
.receipt-shop p{font-size:.72rem;color:var(--tm);line-height:1.5;margin-top:4px}
.receipt-row{display:flex;justify-content:space-between;font-size:.8rem;margin-bottom:3px}
.receipt-row .rr-l{color:var(--tm)}
.receipt-row .rr-v{font-weight:600;color:var(--td)}
.receipt-hr{border:none;border-top:1px dashed #CBD5E1;margin:10px 0}
.receipt-item{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;font-size:.85rem}
.receipt-item .ri-name{font-weight:600;color:var(--td);line-height:1.3}
.receipt-item .ri-qty{font-size:.73rem;color:var(--tm);margin-top:1px}
.receipt-item .ri-sub{text-align:right;font-weight:700;color:var(--td);white-space:nowrap}
.receipt-total{text-align:right;padding-top:10px}
.receipt-total .rt-label{font-size:.95rem;font-weight:800;color:var(--td)}
.receipt-total .rt-val{font-size:1.25rem;font-weight:800;color:var(--pr)}
.receipt-pay{margin-top:10px}
.receipt-pay .rp-row{display:flex;justify-content:space-between;font-size:.85rem;margin-bottom:3px}
.receipt-footer{text-align:center;margin-top:16px;padding-top:14px;border-top:2px dashed var(--bd)}
.receipt-footer p{font-size:.73rem;color:var(--tm);line-height:1.6}
.receipt-barcode{margin-top:12px;font-family:'Courier New',monospace;font-size:.6rem;letter-spacing:2px;color:var(--td);opacity:.4}

/* Modal Actions */
.modal-actions{padding:20px 28px 28px;display:flex;gap:10px}
.modal-actions .mb{flex:1;padding:14px;border-radius:14px;font-weight:700;font-size:.88rem;border:none;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:8px;font-family:inherit}
.mb-print{background:var(--pr);color:#fff}
.mb-print:hover{background:var(--pr-d);transform:translateY(-2px);box-shadow:0 8px 20px rgba(13,148,136,.3)}
.mb-new{background:#fff;color:var(--td);border:1px solid var(--bd)!important}
.mb-new:hover{background:var(--bg)}

/* ========== LOADING ========== */
.loading-overlay{position:fixed;inset:0;background:rgba(15,23,42,.6);backdrop-filter:blur(6px);z-index:3000;display:none;align-items:center;justify-content:center}
.loading-overlay.open{display:flex}
.loading-card{background:#fff;border-radius:24px;padding:48px 56px;text-align:center;box-shadow:0 24px 64px rgba(0,0,0,.15);animation:modalIn .3s ease}
.spinner{width:52px;height:52px;border:4px solid #E2E8F0;border-top-color:var(--pr);border-radius:50%;animation:spin .7s linear infinite;margin:0 auto 18px}
@keyframes spin{to{transform:rotate(360deg)}}
.loading-card p{font-weight:700;font-size:1rem;color:var(--td)}
.loading-card span{font-size:.82rem;color:var(--tm);display:block;margin-top:4px}

/* ========== TOAST ========== */
.toast-wrap{position:fixed;top:24px;right:24px;z-index:4000;display:flex;flex-direction:column;gap:8px;pointer-events:none}
.toast-item{background:#fff;border-radius:14px;padding:14px 18px;box-shadow:0 8px 32px rgba(0,0,0,.1);display:flex;align-items:center;gap:10px;animation:toastIn .35s ease;pointer-events:auto;max-width:380px;border-left:4px solid var(--dn)}
.toast-item.ok{border-left-color:var(--pr)}
@keyframes toastIn{from{opacity:0;transform:translateX(40px)}to{opacity:1;transform:none}}
@keyframes toastOut{to{opacity:0;transform:translateX(40px)}}
.toast-icon{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.toast-icon.err{background:var(--dn-l);color:var(--dn)}
.toast-icon.ok{background:var(--pr-l);color:var(--pr)}
.toast-msg{font-size:.85rem;font-weight:500;flex:1}

/* ========== MISC ========== */
.btn-clear{font-size:.8rem;color:var(--dn);font-weight:600;background:none;border:1px solid var(--dn-l);border-radius:8px;padding:5px 12px;cursor:pointer;transition:all .15s;font-family:inherit}
.btn-clear:hover{background:var(--dn-l);color:var(--dn)}
.sidebar-toggle{display:none;background:none;border:none;color:var(--td);cursor:pointer}
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}

/* ========== RESPONSIVE ========== */
@media(max-width:992px){
    .sidebar{transform:translateX(-100%)}.sidebar.open{transform:none}
    .sidebar-overlay.open{display:block}
    .main-content{margin-left:0}
    .sidebar-toggle{display:block}
}
@media(max-width:768px){
    .content-area{padding:16px}
    .topbar{padding:12px 16px}
    .payment-grid{grid-template-columns:1fr}
    .modal-actions{flex-direction:column}
    .quick-money{gap:6px}
}
@media(max-width:576px){
    .topbar h4{font-size:1.05rem}
    .product-item{padding:12px 14px}
    .cart-table thead th,.cart-table tbody td{padding:10px 12px;font-size:.8rem}
    .cart-summary{padding:16px 18px}
    .cs-total .cs-val{font-size:1.25rem}
    .btn-money{padding:6px 8px;font-size:.72rem}
}
</style>
</head>
<body>

<!-- Overlays -->
<div class="sidebar-overlay" id="sbOverlay" onclick="togSB()"></div>
<div class="toast-wrap" id="toastWrap"></div>
<div class="loading-overlay" id="loadOverlay">
    <div class="loading-card">
        <div class="spinner"></div>
        <p>Memproses Pembayaran</p>
        <span>Harap tunggu sebentar...</span>
    </div>
</div>

<!-- Modal Struk -->
<div class="modal-overlay" id="modalStruk">
    <div class="modal-box">
        <div id="strukContent"></div>
        <div class="modal-actions">
            <button class="mb mb-print" onclick="cetakSk()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Cetak Struk
            </button>
            <button class="mb mb-new" onclick="trxBaru()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Transaksi Baru
            </button>
        </div>
    </div>
</div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div>
        <div><h5>Kasir Digital</h5><small>AFANDER</small></div>
    </div>
    <nav class="sidebar-menu">
        <div class="menu-label">Menu Utama</div>
        <a href="index.php" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
        <a href="transaksi.php" class="menu-item active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>Transaksi Baru</a>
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
            <div class="user-avatar"><?= strtoupper(mb_substr($_SESSION['user_nama'],0,2)) ?></div>
            <div><div class="user-name"><?= htmlspecialchars($_SESSION['user_nama']) ?></div><div class="user-role"><?= $_SESSION['user_role'] ?></div></div>
        </div>
        <a href="logout.php" class="btn-logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Keluar</a>
    </div>
</aside>

<!-- Main -->
<div class="main-content">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px">
            <button class="sidebar-toggle" onclick="togSB()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <h4>Transaksi Baru</h4>
        </div>
        <div class="topbar-meta">
            <div class="topbar-time">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= date('d/m/Y H:i') ?>
            </div>
        </div>
    </div>

    <div class="content-area">
        <div class="row g-3" style="height:calc(100vh - 100px)">
            <!-- KOLOM KIRI: DAFTAR BARANG -->
            <div class="col-lg-5 d-flex flex-column" style="min-height:0">
                <div class="panel" style="flex:1;display:flex;flex-direction:column;min-height:0">
                    <div class="panel-header">
                        <h6>Pilih Barang</h6>
                        <span class="ph-sub"><?= count($barang) ?> item tersedia</span>
                    </div>
                    <div class="search-box">
                        <div class="search-wrap">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" class="search-input" id="srcBar" placeholder="Cari nama atau kode barang...">
                        </div>
                    </div>
                    <div class="product-list" id="prodList">
                        <?php foreach ($barang as $b): ?>
                        <div class="product-item" onclick="addK(<?= $b['id'] ?>,'<?= addslashes($b['nama_barang']) ?>',<?= (float)$b['harga_jual'] ?>,<?= $b['stok'] ?>)">
                            <div class="pi-info">
                                <div class="pi-name"><?= htmlspecialchars($b['nama_barang']) ?></div>
                                <div class="pi-meta">
                                    <span class="pi-code"><?= $b['kode_barang'] ?></span>
                                    <span class="pi-cat"><?= htmlspecialchars($b['nama_kategori']) ?></span>
                                    <span class="pi-stock">Stok: <?= $b['stok'] ?></span>
                                </div>
                            </div>
                            <div class="pi-price"><?= format_rupiah($b['harga_jual']) ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php if(empty($barang)): ?>
                        <div class="cart-empty">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
                            <div class="ce-title">Tidak ada barang</div>
                            <div class="ce-sub">Tambahkan barang terlebih dahulu</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: KERANJANG -->
            <div class="col-lg-7 d-flex flex-column" style="min-height:0">
                <div class="panel" style="flex:1;display:flex;flex-direction:column;min-height:0">
                    <div class="panel-header">
                        <h6>Keranjang Belanja</h6>
                        <button type="button" class="btn-clear" id="btnClear" onclick="clearK()" style="display:none">
                            <svg style="display:inline;vertical-align:middle;margin-right:3px" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                            Kosongkan
                        </button>
                    </div>

                    <div class="panel-body" style="min-height:0">
                        <!-- Empty State -->
                        <div class="cart-empty" id="cartEmpty">
                            <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>
                            <div class="ce-title">Keranjang Kosong</div>
                            <div class="ce-sub">Klik barang di sebelah kiri untuk menambahkan</div>
                        </div>

                        <!-- Cart Table -->
                        <div style="flex:1;overflow-y:auto;min-height:0;scrollbar-width:thin;scrollbar-color:#E2E8F0 transparent;display:none" id="cartTableWrap">
                            <table class="cart-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th style="width:110px">Qty</th>
                                        <th style="width:130px">Subtotal</th>
                                        <th style="width:50px"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Summary & Payment -->
                    <div class="cart-summary" id="cartSummary" style="display:none">
                        <div class="cs-row">
                            <span class="cs-label">Total Item</span>
                            <span class="cs-val" id="sumItems">0 item</span>
                        </div>
                        <div class="cs-total">
                            <span class="cs-label">TOTAL</span>
                            <span class="cs-val" id="sumTotal">Rp 0</span>
                        </div>

                        <!-- Payment -->
                        <div class="payment-section">
                            <div class="payment-grid">
                                <div>
                                    <label class="payment-label">Metode Bayar</label>
                                    <select class="form-select" id="metodeBayar">
                                        <option value="tunai">Tunai</option>
                                        <option value="transfer">Transfer</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="payment-label">Jumlah Bayar <span id="bayarHint" style="color:var(--pr);font-weight:700"></span></label>
                                    <div class="bayar-wrap">
                                        <div class="bayar-box" id="bayarBox">
                                            <input type="text" class="bayar-input" id="iBayar" placeholder="Ketik jumlah bayar..." autocomplete="off">
                                            <span class="bayar-hint" id="bayarBadge">✓ LUNAS</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="quick-money">
                                <button type="button" class="btn-exact" onclick="uangPas()">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                    Uang Pas
                                </button>
                                <button type="button" class="btn-money" onclick="tambahUang(50000)">+50rb</button>
                                <button type="button" class="btn-money" onclick="tambahUang(100000)">+100rb</button>
                                <button type="button" class="btn-money" onclick="tambahUang(200000)">+200rb</button>
                                <button type="button" class="btn-money" onclick="tambahUang(500000)">+500rb</button>
                            </div>

                            <div class="pay-warning" id="payWarn">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                <span id="payWarnTxt">Pembayaran kurang Rp 0</span>
                            </div>

                            <div class="change-box" id="changeBox">
                                <div class="change-inner">
                                    <div>
                                        <div class="change-label">Kembalian</div>
                                        <div class="change-value" id="changeVal">Rp 0</div>
                                    </div>
                                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--pr)" stroke-width="1.5" style="opacity:.3"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                                </div>
                            </div>

                            <button type="button" class="btn-pay" id="btnPay" onclick="proses()" disabled>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                Proses Pembayaran
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
var KR = [];

function fRp(n) { n = Number(n) || 0; return 'Rp ' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
function angka(str) { if (!str) return 0; return parseInt(str.replace(/[^\d]/g, ''), 10) || 0; }
function getTotal() { var t = 0; for (var i = 0; i < KR.length; i++) t += KR[i].sub; return t; }

// ===== INPUT BAYAR =====
var elBayar = document.getElementById('iBayar');
var elBayarBox = document.getElementById('bayarBox');
var elBayarHint = document.getElementById('bayarHint');

elBayar.addEventListener('focus', function() { elBayarBox.classList.add('focused'); });
elBayar.addEventListener('blur', function() { elBayarBox.classList.remove('focused'); });

elBayar.addEventListener('keydown', function(e) {
    var ctrl = ['Backspace','Delete','Tab','ArrowLeft','ArrowRight','Home','End','F5'];
    if (ctrl.indexOf(e.key) >= 0) return;
    if ((e.ctrlKey || e.metaKey) && 'acvxz'.indexOf(e.key) >= 0) return;
    if (e.key === 'Enter') { e.preventDefault(); var b = document.getElementById('btnPay'); if (!b.disabled) proses(); return; }
    if (e.key < '0' || e.key > '9') e.preventDefault();
});

elBayar.addEventListener('input', function() {
    var raw = elBayar.value.replace(/[^\d]/g, '');
    elBayar.value = raw ? raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
    hitKembalian();
});

elBayar.addEventListener('paste', function() {
    var s = this;
    setTimeout(function() {
        var raw = s.value.replace(/[^\d]/g, '');
        s.value = raw ? raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
        hitKembalian();
    }, 50);
});

// ===== HITUNG KEMBALIAN =====
function hitKembalian() {
    var tot = getTotal(), bayar = angka(elBayar.value), kembalian = bayar - tot;
    var btn = document.getElementById('btnPay');
    var cBox = document.getElementById('changeBox');
    var cVal = document.getElementById('changeVal');
    var warn = document.getElementById('payWarn');
    var wTxt = document.getElementById('payWarnTxt');

    elBayarHint.textContent = bayar > 0 ? '( ' + fRp(bayar) + ' )' : '';

    if (bayar <= 0) {
        btn.disabled = true; btn.classList.remove('ready');
        cBox.classList.remove('show'); warn.classList.remove('show');
        elBayarBox.classList.remove('paid');
        return;
    }
    if (kembalian < 0) {
        btn.disabled = true; btn.classList.remove('ready');
        cBox.classList.remove('show'); warn.classList.add('show');
        wTxt.textContent = 'Pembayaran kurang ' + fRp(Math.abs(kembalian));
        elBayarBox.classList.remove('paid');
    } else {
        btn.disabled = false; btn.classList.add('ready');
        warn.classList.remove('show'); elBayarBox.classList.add('paid');
        if (kembalian === 0) { cBox.classList.remove('show'); }
        else { cBox.classList.add('show'); cVal.textContent = fRp(kembalian); }
    }
}

function uangPas() { var t = getTotal(); elBayar.value = t.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); hitKembalian(); }
function tambahUang(n) { var s = angka(elBayar.value) + n; elBayar.value = s.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); hitKembalian(); }

// ===== SIDEBAR =====
function togSB() { document.getElementById('sidebar').classList.toggle('open'); document.getElementById('sbOverlay').classList.toggle('open'); }

// ===== TOAST =====
function toast(m, t) {
    t = t || 'err';
    var c = document.getElementById('toastWrap');
    var e = document.createElement('div');
    e.className = 'toast-item ' + t;
    var ic = t === 'err'
        ? '<div class="toast-icon err"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg></div>'
        : '<div class="toast-icon ok"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg></div>';
    e.innerHTML = ic + '<span class="toast-msg">' + m + '</span>';
    c.appendChild(e);
    setTimeout(function() { e.style.animation = 'toastOut .3s ease forwards'; setTimeout(function() { e.remove(); }, 300); }, 3500);
}

// ===== SEARCH =====
document.getElementById('srcBar').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('.product-item').forEach(function(r) { r.style.display = r.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; });
});

// ===== KERANJANG =====
function addK(id, nm, hg, stk) {
    var ex = KR.find(function(i) { return i.id === id; });
    if (ex) { if (ex.qty >= stk) { toast('Stok sisa ' + stk); return; } ex.qty++; ex.sub = ex.qty * ex.hg; }
    else { KR.push({ id: id, nm: nm, hg: hg, qty: 1, sub: hg, mx: stk }); }
    renK();
}
function rmK(id) { KR = KR.filter(function(i) { return i.id !== id; }); renK(); }
function clearK() { if (!KR.length) return; if (confirm('Kosongkan seluruh keranjang?')) { KR = []; renK(); } }
function chgQ(id, d) {
    var i = KR.find(function(x) { return x.id === id; }); if (!i) return;
    var n = i.qty + d; if (n < 1) { rmK(id); return; }
    if (n > i.mx) { toast('Stok sisa ' + i.mx); return; }
    i.qty = n; i.sub = i.qty * i.hg; renK();
}
function setQ(id, v) {
    var i = KR.find(function(x) { return x.id === id; }); if (!i) return;
    var q = parseInt(v, 10) || 1; if (q < 1) q = 1;
    if (q > i.mx) { q = i.mx; toast('Stok tidak cukup!'); }
    i.qty = q; i.sub = i.qty * i.hg; renK();
}

function renK() {
    var tb = document.getElementById('cartBody');
    var tw = document.getElementById('cartTableWrap');
    var em = document.getElementById('cartEmpty');
    var sm = document.getElementById('cartSummary');
    var bc = document.getElementById('btnClear');

    if (!KR.length) {
        tw.style.display = 'none'; em.style.display = 'flex'; sm.style.display = 'none'; bc.style.display = 'none';
        elBayar.value = ''; elBayarHint.textContent = '';
        elBayarBox.classList.remove('paid','focused');
        document.getElementById('changeBox').classList.remove('show');
        document.getElementById('payWarn').classList.remove('show');
        document.getElementById('btnPay').disabled = true;
        document.getElementById('btnPay').classList.remove('ready');
        return;
    }

    tw.style.display = 'block'; em.style.display = 'none'; sm.style.display = 'block'; bc.style.display = 'inline-flex';

    var h = '', tot = 0, cnt = 0;
    for (var idx = 0; idx < KR.length; idx++) {
        var i = KR[idx];
        h += '<tr>'
            + '<td><div class="ci-name">' + i.nm + '</div><div class="ci-price">' + fRp(i.hg) + ' /item</div></td>'
            + '<td><div class="qty-ctrl">'
            + '<button type="button" class="qty-btn" onclick="chgQ(' + i.id + ',-1)">−</button>'
            + '<input type="text" class="qty-input" value="' + i.qty + '" onchange="setQ(' + i.id + ',this.value)">'
            + '<button type="button" class="qty-btn" onclick="chgQ(' + i.id + ',1)">+</button>'
            + '</div></td>'
            + '<td style="text-align:right">' + fRp(i.sub) + '</td>'
            + '<td style="text-align:center"><button type="button" class="btn-rm" onclick="rmK(' + i.id + ')">'
            + '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
            + '</button></td></tr>';
        tot += i.sub; cnt += i.qty;
    }
    tb.innerHTML = h;
    document.getElementById('sumItems').textContent = cnt + ' item';
    document.getElementById('sumTotal').textContent = fRp(tot);
    hitKembalian();
}

// ===== PROSES =====
async function proses() {
    if (!KR.length) return;
    var tot = getTotal(), bayar = angka(elBayar.value);
    if (bayar < tot) { toast('Pembayaran kurang ' + fRp(tot - bayar) + '!'); return; }

    document.getElementById('loadOverlay').classList.add('open');
    var fd = new FormData();
    var arr = [];
    for (var j = 0; j < KR.length; j++) arr.push({ id: KR[j].id, qty: KR[j].qty });
    fd.append('items', JSON.stringify(arr));
    fd.append('metode', document.getElementById('metodeBayar').value);
    fd.append('bayar', bayar.toString());

    try {
        var r = await fetch('transaksi.php?act=proses', { method: 'POST', body: fd });
        var j = await r.json();
        document.getElementById('loadOverlay').classList.remove('open');
        if (j.ok) await tampilSk(j.id); else toast(j.msg);
    } catch (e) { document.getElementById('loadOverlay').classList.remove('open'); toast('Gagal menghubungi server.'); }
}

// ===== STRUK =====
async function tampilSk(id) {
    try {
        var r = await fetch('transaksi.php?act=struk&id=' + id);
        var j = await r.json();
        if (!j.ok) { toast('Gagal memuat struk.'); return; }
        var t = j.trx, d = j.det, items = '';
        for (var i = 0; i < d.length; i++) {
            items += '<div class="receipt-item"><div><div class="ri-name">' + d[i].nama_barang + '</div><div class="ri-qty">' + d[i].jumlah + ' x ' + fRp(d[i].harga) + '</div></div><div class="ri-sub">' + fRp(d[i].subtotal) + '</div></div>';
        }
        var dt = new Date(t.tanggal);
        var tgl = ('0'+dt.getDate()).slice(-2)+'/'+('0'+(dt.getMonth()+1)).slice(-2)+'/'+dt.getFullYear();
        var jam = ('0'+dt.getHours()).slice(-2)+':'+('0'+dt.getMinutes()).slice(-2);

        document.getElementById('strukContent').innerHTML =
            '<div class="success-header">'
            + '<div class="success-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg></div>'
            + '<div class="success-title">Pembayaran Berhasil!</div>'
            + '<div class="success-sub">Transaksi telah dicatat</div></div>'
            + '<div id="strukPrint" style="margin:0 20px 20px">'
            + '<div class="receipt">'
            + '<div class="receipt-shop"><h3>TOKO PAKAIAN</h3><p>Jl. Danga<br>Mbay Nagekeo, NTT<br>Telp: 0822-9973-7028</p></div>'
            + '<div class="receipt-row"><span class="rr-l">No. Transaksi</span><span class="rr-v">' + t.kode_transaksi + '</span></div>'
            + '<div class="receipt-row"><span class="rr-l">Tanggal</span><span class="rr-v">' + tgl + ' ' + jam + '</span></div>'
            + '<div class="receipt-row"><span class="rr-l">Kasir</span><span class="rr-v">' + t.kasir + '</span></div>'
            + '<div class="receipt-row"><span class="rr-l">Metode</span><span class="rr-v" style="text-transform:capitalize">' + t.metode_pembayaran + '</span></div>'
            + '<hr class="receipt-hr">' + items + '<hr class="receipt-hr">'
            + '<div class="receipt-total"><div class="rt-label">TOTAL</div><div class="rt-val">' + fRp(t.total) + '</div></div>'
            + '<div class="receipt-pay" style="margin-top:10px">'
            + '<div class="rp-row"><span style="color:var(--tm)">Bayar</span><span style="font-weight:600">' + fRp(t.bayar) + '</span></div>'
            + '<div class="rp-row"><span style="color:var(--tm)">Kembalian</span><span style="font-weight:700;color:var(--pr)">' + fRp(t.kembalian) + '</span></div></div>'
            + '<div class="receipt-footer"><p>Terima kasih atas kunjungan Anda!<br>Barang yang sudah dibeli tidak dapat ditukar atau dikembalikan.</p>'
            + '<div class="receipt-barcode">||| ' + t.kode_transaksi + ' |||</div></div></div></div>';
        document.getElementById('modalStruk').classList.add('open');
    } catch (e) { toast('Gagal memuat struk.'); }
}

// ===== CETAK =====
function cetakSk() {
    var c = document.getElementById('strukPrint').innerHTML;
    var w = window.open('', '_blank', 'width=380,height=660');
    w.document.write('<!DOCTYPE html><html><head><title>Struk</title>'
        + '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
        + '<style>*{margin:0;padding:0;box-sizing:border-box}body{font-family:"Plus Jakarta Sans",sans-serif;padding:6mm;max-width:80mm;margin:0 auto;font-size:12px}'
        + '.receipt{box-shadow:none;padding:0!important}.receipt::before,.receipt::after{display:none!important}'
        + '.receipt-shop{text-align:center;margin-bottom:10px;padding-bottom:8px;border-bottom:2px dashed #ccc}.receipt-shop h3{font-size:14px;font-weight:800;margin-bottom:1px}.receipt-shop p{font-size:9px;color:#888;line-height:1.3}'
        + '.receipt-row{display:flex;justify-content:space-between;font-size:10px;margin-bottom:2px}.receipt-row .rr-l{color:#888}.receipt-row .rr-v{font-weight:600}'
        + '.receipt-hr{border:none;border-top:1px dashed #ccc;margin:6px 0}'
        + '.receipt-item{display:flex;justify-content:space-between;margin-bottom:5px;font-size:10px}.receipt-item .ri-name{font-weight:600}.receipt-item .ri-qty{font-size:8px;color:#888}.receipt-item .ri-sub{text-align:right;font-weight:700}'
        + '.receipt-total{text-align:right;padding-top:4px}.receipt-total .rt-label{font-size:12px;font-weight:800}.receipt-total .rt-val{font-size:14px;font-weight:800;color:#0D9488}'
        + '.receipt-pay{margin-top:4px}.receipt-pay .rp-row{display:flex;justify-content:space-between;font-size:10px;margin-bottom:2px}'
        + '.receipt-footer{text-align:center;margin-top:8px;padding-top:8px;border-top:2px dashed #ccc}.receipt-footer p{font-size:8px;color:#888;line-height:1.4}'
        + '.receipt-barcode{margin-top:8px;font-family:"Courier New",monospace;font-size:5.5pt;letter-spacing:2px;opacity:.4}'
        + '</style></head><body>' + c + '</body></html>');
    w.document.close(); w.focus();
    setTimeout(function() { w.print(); }, 300);
}

// ===== TRANSAKSI BARU =====
function trxBaru() {
    document.getElementById('modalStruk').classList.remove('open');
    KR = []; renK();
    elBayar.value = ''; elBayarHint.textContent = '';
    elBayarBox.classList.remove('paid','focused');
    document.getElementById('metodeBayar').value = 'tunai';
    document.getElementById('srcBar').value = '';
    document.querySelectorAll('.product-item').forEach(function(r) { r.style.display = ''; });
}

// ===== AUTO-SCROLL PRODUCT LIST =====
document.getElementById('srcBar').addEventListener('focus', function() {
    document.getElementById('prodList').scrollTop = 0;
});
</script>
</body>
</html>