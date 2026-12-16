<?php
// api/export_csv.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
$pdo = Database::getConnection();
Auth::requireLogin($pdo);

$type = $_GET['type'] ?? 'stock';

if ($type === 'keluar_bulanan') {
    $month = trim((string)($_GET['month'] ?? 'ALL'));
    $lokasi = trim((string)($_GET['lokasi'] ?? 'ALL'));
    $pemohon = trim((string)($_GET['pemohon'] ?? 'ALL'));
    $itemId = trim((string)($_GET['item_id'] ?? 'ALL'));
    $search = trim((string)($_GET['search'] ?? ''));

    $where = ["t.jenis = 'KELUAR'"];
    $params = [];
    if ($month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[] = "DATE_FORMAT(t.tanggal, '%Y-%m') = :ym";
        $params[':ym'] = $month;
    }
    if ($lokasi !== 'ALL' && $lokasi !== '') {
        $where[] = "t.keperluan_lokasi = :lokasi";
        $params[':lokasi'] = $lokasi;
    }
    if ($pemohon !== 'ALL' && $pemohon !== '') {
        $where[] = "t.penerima_pemohon = :pemohon";
        $params[':pemohon'] = $pemohon;
    }
    if ($itemId !== 'ALL' && ctype_digit($itemId)) {
        $where[] = "t.item_id = :item_id";
        $params[':item_id'] = (int)$itemId;
    }
    if ($search !== '') {
        $where[] = "(i.name LIKE :s OR t.penerima_pemohon LIKE :s OR t.keperluan_lokasi LIKE :s OR t.trans_no LIKE :s)";
        $params[':s'] = "%{$search}%";
    }

    $tagMonth = ($month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) ? $month : 'semua_bulan';
    $filename = "pengeluaran_bulanan_rumtang_{$tagMonth}_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['NO', 'TANGGAL', 'KODE TRX', 'NAMA BARANG', 'KATEGORI', 'JUMLAH', 'SATUAN', 'PENGAMBIL', 'AREA / LOKASI', 'KETERANGAN']);

    $sql = "
        SELECT t.id, t.trans_no, t.tanggal, i.name AS item_name, c.name AS category_name,
               t.jumlah, t.satuan, t.penerima_pemohon, t.keperluan_lokasi, t.keterangan
        FROM transactions t
        JOIN items i ON t.item_id = i.id
        JOIN categories c ON i.category_id = c.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.tanggal DESC, t.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $no = 1;
    while ($row = $stmt->fetch()) {
        fputcsv($output, [
            $no++,
            $row['tanggal'],
            $row['trans_no'] ?: 'TRX-' . str_pad($row['id'], 4, '0', STR_PAD_LEFT),
            $row['item_name'],
            $row['category_name'],
            $row['jumlah'],
            $row['satuan'],
            $row['penerima_pemohon'],
            $row['keperluan_lokasi'],
            $row['keterangan'],
        ]);
    }
    fclose($output);
    exit;

} elseif ($type === 'transactions') {
    $filename = "rekap_transaksi_rumtang_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    // Output BOM for Excel UTF-8 support
    fputs($output, "\xEF\xBB\xBF");
    
    // Header
    fputcsv($output, ['NO', 'KODE TRX', 'TANGGAL', 'JENIS', 'NAMA BARANG', 'KATEGORI', 'JUMLAH (QTY)', 'SATUAN', 'PENERIMA / PEMOHON', 'KEPERLUAN / LOKASI', 'KETERANGAN']);

    $sql = "
        SELECT 
            t.id, t.trans_no, t.tanggal, t.jenis, i.name as item_name, c.name as category_name, 
            t.jumlah, t.satuan, t.penerima_pemohon, t.keperluan_lokasi, t.keterangan
        FROM transactions t
        JOIN items i ON t.item_id = i.id
        JOIN categories c ON i.category_id = c.id
        ORDER BY t.tanggal DESC, t.id DESC
    ";
    $stmt = $pdo->query($sql);
    $no = 1;
    while ($row = $stmt->fetch()) {
        fputcsv($output, [
            $no++,
            $row['trans_no'] ?: 'TRX-' . str_pad($row['id'], 4, '0', STR_PAD_LEFT),
            $row['tanggal'],
            $row['jenis'],
            $row['item_name'],
            $row['category_name'],
            $row['jumlah'],
            $row['satuan'],
            $row['penerima_pemohon'],
            $row['keperluan_lokasi'],
            $row['keterangan']
        ]);
    }
    fclose($output);
    exit;

} else {
    // Export Stock
    $filename = "inventaris_stok_rumtang_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header
    fputcsv($output, ['NO', 'NAMA BARANG', 'KATEGORI', 'STOK AWAL', 'TOTAL MASUK', 'TOTAL KELUAR', 'STOK AKHIR', 'SATUAN', 'STATUS STOK']);

    $stmt = $pdo->query("SELECT * FROM v_inventory_stock ORDER BY category_id ASC, id ASC");
    $no = 1;
    while ($row = $stmt->fetch()) {
        fputcsv($output, [
            $no++,
            $row['name'],
            $row['category_name'],
            $row['stok_awal'],
            $row['total_masuk'],
            $row['total_keluar'],
            $row['stok_akhir'],
            $row['satuan'],
            $row['status_stok']
        ]);
    }
    fclose($output);
    exit;
}

