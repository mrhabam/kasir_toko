<?php
/**
 * BACKUP DATABASE OTOMATIS
 * 
 * Cara pakai:
 * 1. Upload ke server (sejajar dengan config.php)
 * 2. Akses via browser untuk test: http://domain.com/backup_database.php
 * 3. Atur cron job (lihat instruksi di bawah)
 * 4. JANGAN hapus file ini (butuh untuk cron job)
 * 
 * Keamanan: Hanya bisa diakses via cron/cli, diblokir dari browser
 *            Kecuali Anda tambahkan ?key=KUNCI_ANDA
 */

require_once 'config.php';

// ===== KONFIGURASI =====
 $KUNCI_AKSES    = 'afander_backup_2025';  // Ganti sesuai keinginan
 $MAX_BACKUP     = 14;                      // Simpan 14 hari backup terakhir
 $FOLDER_BACKUP  = __DIR__ . '/backups';    // Folder penyimpanan

// ===== KEAMANAN =====
 $is_cli     = (php_sapi_name() === 'cli');
 $is_authorized = ($is_cli || (isset($_GET['key']) && $_GET['key'] === $KUNCI_AKSES));

if (!$is_authorized) {
    http_response_code(403);
    die('Akses ditolak.');
}

// ===== FUNGSI =====
function backupDatabase($host, $user, $pass, $dbname, $folder, $max_files) {
    // Buat folder jika belum ada
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }
    
    // Buat file .htaccess untuk keamanan
    $htaccess = $folder . '/.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess, "Deny from all\n");
    }
    
    // Nama file backup
    $date      = date('Y-m-d_His');
    $filename  = "backup_{$dbname}_{$date}.sql.gz";
    $filepath  = $folder . '/' . $filename;
    
    // Perintah mysqldump
    $command = sprintf(
        'mysqldump --host=%s --user=%s --password=%s --single-transaction --routines --triggers %s 2>/dev/null | gzip > %s',
        escapeshellarg($host),
        escapeshellarg($user),
        escapeshellarg($pass),
        escapeshellarg($dbname),
        escapeshellarg($filepath)
    );
    
    $output = [];
    $return_var = 0;
    exec($command, $output, $return_var);
    
    if ($return_var !== 0 || !file_exists($filepath) || filesize($filepath) < 100) {
        // mysqldump gagal, coba pakai PHP native
        return backupNative($host, $user, $pass, $dbname, $filepath, $folder, $max_files);
    }
    
    // Hapus backup lama
    cleanOldBackups($folder, $max_files);
    
    $size = filesize($filepath);
    return [
        'ok'      => true,
        'method'  => 'mysqldump',
        'file'    => $filename,
        'size'    => formatSize($size),
        'path'    => $filepath
    ];
}

function backupNative($host, $user, $pass, $dbname, $filepath, $folder, $max_files) {
    // Fallback: backup pakai PHP PDO (lebih lambat tapi tidak perlu mysqldump)
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        
        $date     = date('Y-m-d_His');
        $filename = "backup_{$dbname}_{$date}.sql";
        $filepath = $folder . '/' . $filename;
        
        $sql  = "-- Backup Database: $dbname\n";
        $sql .= "-- Tanggal: " . date('d/m/Y H:i:s') . "\n";
        $sql .= "-- Metode: PHP Native (mysqldump tidak tersedia)\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
        
        // Ambil semua tabel
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($tables as $table) {
            $sql .= "-- --------------------------------------------------------\n";
            $sql .= "-- Tabel: $table\n";
            $sql .= "-- --------------------------------------------------------\n\n";
            
            // CREATE TABLE
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
            $sql .= $create['Create Table'] . ";\n\n";
            
            // INSERT data
            $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                $columns = array_keys($rows[0]);
                $sql .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";
                
                $values = [];
                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($row as $val) {
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } else {
                            $vals[] = $pdo->quote($val);
                        }
                    }
                    $values[] .= "(" . implode(', ', $vals) . ")";
                }
                $sql .= implode(",\n", $values) . ";\n\n";
            }
        }
        
        $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";
        
        // Compress
        $gz = gzopen($filepath . '.gz', 'w9');
        gzwrite($gz, $sql);
        gzclose($gz);
        
        $final_path = $filepath . '.gz';
        $final_name = $filename . '.gz';
        
        // Hapus file sql mentah
        @unlink($filepath);
        
        cleanOldBackups($folder, $max_files);
        
        return [
            'ok'      => true,
            'method'  => 'PHP Native',
            'file'    => $final_name,
            'size'    => formatSize(filesize($final_path)),
            'path'    => $final_path
        ];
    } catch (Exception $e) {
        return [
            'ok'     => false,
            'error'  => $e->getMessage()
        ];
    }
}

function cleanOldBackups($folder, $max_files) {
    $files = glob($folder . '/backup_*.sql*');
    if (count($files) <= $max_files) return;
    
    // Sort by waktu (terlama dulu)
    usort($files, function($a, $b) {
        return filemtime($a) - filemtime($b);
    });
    
    // Hapus yang lebih lama dari batas
    $to_delete = count($files) - $max_files;
    for ($i = 0; $i < $to_delete; $i++) {
        @unlink($files[$i]);
    }
}

function formatSize($bytes) {
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

// ===== EKSEKUSI =====
 $result = backupDatabase(
    $conn->getAttribute(PDO::ATTR_CONNECTION_STATUS) ? null : DB_HOST,
    DB_USER,
    DB_PASS,
    DB_NAME,
    $FOLDER_BACKUP,
    $MAX_BACKUP
);

// ===== OUTPUT =====
if ($is_cli) {
    if ($result['ok']) {
        echo "[" . date('Y-m-d H:i:s') . "] ✅ Backup berhasil ({$result['method']})\n";
        echo "   File: {$result['file']}\n";
        echo "   Ukuran: {$result['size']}\n";
    } else {
        echo "[" . date('Y-m-d H:i:s') . "] ❌ Backup gagal: {$result['error']}\n";
    }
} else {
    echo '<div style="font-family:monospace;padding:20px;background:#1E293B;color:#E2E8F0;border-radius:12px;max-width:600px;margin:20px">';
    if ($result['ok']) {
        echo "<h3 style='color:#22C55E'>✅ Backup Berhasil</h3>";
        echo "<p>Metode: <strong>{$result['method']}</strong></p>";
        echo "<p>File: <code>{$result['file']}</code></p>";
        echo "<p>Ukuran: <strong>{$result['size']}</strong></p>";
        echo "<p>Waktu: " . date('d/m/Y H:i:s') . "</p>";
        
        // Tampilkan daftar backup
        $files = glob($FOLDER_BACKUP . '/backup_*.sql*');
        rsort($files);
        if (!empty($files)) {
            echo "<h4 style='margin-top:20px'>📦 Backup Tersimpan (" . count($files) . "/$MAX_BACKUP)</h4>";
            echo "<table style='width:100%;font-size:13px;border-collapse:collapse'>";
            echo "<tr style='border-bottom:1px solid #334155'><th style='text-align:left;padding:6px'>File</th><th style='text-align:right;padding:6px'>Ukuran</th><th style='text-align:right;padding:6px'>Tanggal</th></tr>";
            foreach (array_slice($files, 0, $MAX_BACKUP) as $f) {
                $name = basename($f);
                $size = formatSize(filesize($f));
                $date = date('d/m/Y H:i', filemtime($f));
                echo "<tr style='border-bottom:1px solid #1E293B'><td style='padding:6px'>$name</td><td style='text-align:right;padding:6px'>$size</td><td style='text-align:right;padding:6px'>$date</td></tr>";
            }
            echo "</table>";
        }
    } else {
        echo "<h3 style='color:#EF4444'>❌ Backup Gagal</h3>";
        echo "<p style='color:#FCA5A5'>{$result['error']}</p>";
    }
    echo '</div>';
}