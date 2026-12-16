<?php
// rekap_keluar.php - Rincian Pengeluaran Barang Bulanan (Siapa, Area, Jumlah, & Tanggal)
$pageTitle = "Pengeluaran Bulanan";
$pageHeading = "Rekap & Rincian Barang Keluar Bulanan";
$pageSubheading = "Pantau Detail Pengambilan Barang per Bulan: Tanggal, Pengambil, Area Tujuan & Jumlah";

require_once __DIR__ . '/includes/header.php';

// Daftar bulan yang tersedia pada transaksi KELUAR
$availableMonths = $pdo->query("
    SELECT DISTINCT DATE_FORMAT(tanggal, '%Y-%m') AS ym
    FROM transactions
    WHERE jenis = 'KELUAR'
    ORDER BY ym DESC
")->fetchAll(PDO::FETCH_COLUMN);

$defaultMonth = !empty($availableMonths) ? $availableMonths[0] : date('Y-m');
$selectedMonth = trim((string)($_GET['month'] ?? $defaultMonth));
if ($selectedMonth !== 'ALL' && !preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = $defaultMonth;
}

$filterLokasi = trim((string)($_GET['lokasi'] ?? 'ALL'));
$filterPemohon = trim((string)($_GET['pemohon'] ?? 'ALL'));
$filterItemId = trim((string)($_GET['item_id'] ?? 'ALL'));
$search = trim((string)($_GET['search'] ?? ''));

// Dropdown options
$lokasiOptions = $pdo->query("SELECT DISTINCT keperluan_lokasi FROM transactions WHERE jenis = 'KELUAR' ORDER BY keperluan_lokasi ASC")->fetchAll(PDO::FETCH_COLUMN);
$pemohonOptions = $pdo->query("SELECT DISTINCT penerima_pemohon FROM transactions WHERE jenis = 'KELUAR' ORDER BY penerima_pemohon ASC")->fetchAll(PDO::FETCH_COLUMN);
$itemOptions = $pdo->query("SELECT id, name, satuan FROM items ORDER BY name ASC")->fetchAll();

// Build WHERE clause
$where = ["t.jenis = 'KELUAR'"];
$params = [];

if ($selectedMonth !== 'ALL') {
    $where[] = "DATE_FORMAT(t.tanggal, '%Y-%m') = :ym";
    $params[':ym'] = $selectedMonth;
}
if ($filterLokasi !== 'ALL' && $filterLokasi !== '') {
    $where[] = "t.keperluan_lokasi = :lokasi";
    $params[':lokasi'] = $filterLokasi;
}
if ($filterPemohon !== 'ALL' && $filterPemohon !== '') {
    $where[] = "t.penerima_pemohon = :pemohon";
    $params[':pemohon'] = $filterPemohon;
}
if ($filterItemId !== 'ALL' && ctype_digit($filterItemId)) {
    $where[] = "t.item_id = :item_id";
    $params[':item_id'] = (int)$filterItemId;
}
if ($search !== '') {
    $where[] = "(i.name LIKE :s OR t.penerima_pemohon LIKE :s OR t.keperluan_lokasi LIKE :s OR t.trans_no LIKE :s)";
    $params[':s'] = "%{$search}%";
}

$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT t.*, i.name AS item_name, c.name AS category_name
    FROM transactions t
    JOIN items i ON t.item_id = i.id
    JOIN categories c ON i.category_id = c.id
    WHERE {$whereSql}
    ORDER BY t.tanggal DESC, t.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Helpers format bulan & hari Indonesia
$indoMonths = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];
$indoMonthsShort = [
    '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
    '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
    '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
];
$indoDays = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
];

function formatIndoMonthLabel(string $ym, array $indoMonths): string {
    if ($ym === 'ALL') return 'Semua Bulan';
    $parts = explode('-', $ym);
    if (count($parts) !== 2) return $ym;
    return ($indoMonths[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
}

// Hitung KPI & Agregasi Per Tanggal / Per Barang / Per Area
$totalTx = count($rows);
$totalQty = 0;
$uniqueItems = [];
$uniqueAreas = [];
$uniquePemohon = [];
$groupedByDate = [];
$groupedByItem = [];
$groupedByArea = [];

foreach ($rows as $r) {
    $qty = (int)$r['jumlah'];
    $totalQty += $qty;
    $uniqueItems[$r['item_id']] = true;
    $uniqueAreas[$r['keperluan_lokasi']] = true;
    $uniquePemohon[$r['penerima_pemohon']] = true;

    $tgl = $r['tanggal'];
    $groupedByDate[$tgl][] = $r;

    $itemKey = $r['item_id'];
    if (!isset($groupedByItem[$itemKey])) {
        $groupedByItem[$itemKey] = [
            'item_name' => $r['item_name'],
            'category_name' => $r['category_name'],
            'satuan' => $r['satuan'],
            'total_qty' => 0,
            'total_tx' => 0,
            'by_area' => [],
        ];
    }
    $groupedByItem[$itemKey]['total_qty'] += $qty;
    $groupedByItem[$itemKey]['total_tx']++;

    $areaKey = $r['keperluan_lokasi'];
    if (!isset($groupedByItem[$itemKey]['by_area'][$areaKey])) {
        $groupedByItem[$itemKey]['by_area'][$areaKey] = [
            'area' => $areaKey,
            'qty' => 0,
            'tx' => 0,
        ];
    }
    $groupedByItem[$itemKey]['by_area'][$areaKey]['qty'] += $qty;
    $groupedByItem[$itemKey]['by_area'][$areaKey]['tx']++;
    if (!isset($groupedByArea[$areaKey])) {
        $groupedByArea[$areaKey] = ['area' => $areaKey, 'total_tx' => 0, 'total_qty' => 0];
    }
    $groupedByArea[$areaKey]['total_tx']++;
    $groupedByArea[$areaKey]['total_qty'] += $qty;
}

foreach ($groupedByItem as &$gItemRef) {
    uasort($gItemRef['by_area'], fn($a, $b) => $b['qty'] <=> $a['qty']);
}
unset($gItemRef);
uasort($groupedByItem, fn($a, $b) => $b['total_qty'] <=> $a['total_qty']);
uasort($groupedByArea, fn($a, $b) => $b['total_qty'] <=> $a['total_qty']);

$periodTitle = formatIndoMonthLabel($selectedMonth, $indoMonths);
$csvExportQuery = http_build_query([
    'type' => 'keluar_bulanan',
    'month' => $selectedMonth,
    'lokasi' => $filterLokasi,
    'pemohon' => $filterPemohon,
    'item_id' => $filterItemId,
    'search' => $search,
]);
?>

<div class="space-y-6">
    <!-- Filter Bar (Hidden on Print) -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4 no-print">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-slate-900">
                    Pengeluaran Bulan: <span class="text-emerald-700"><?= htmlspecialchars($periodTitle) ?></span>
                </h3>
                <p class="text-xs text-slate-500">
                    Menampilkan rincian tanggal pengambilan, nama pengambil, area tujuan, dan jumlah barang keluar.
                </p>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="api/export_csv.php?<?= htmlspecialchars($csvExportQuery) ?>" class="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-all">
                    <i class="fa-solid fa-file-csv text-emerald-600"></i>
                    Export CSV Bulan Ini
                </a>
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-bold text-white bg-slate-900 hover:bg-black rounded-xl shadow-sm transition-all">
                    <i class="fa-solid fa-print"></i>
                    Cetak / PDF
                </button>
            </div>
        </div>

        <form method="GET" action="rekap_keluar.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 pt-3 border-t border-slate-100">
            <!-- Bulan -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Pilih Bulan</label>
                <select name="month" onchange="this.form.submit()" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500 font-semibold">
                    <?php foreach ($availableMonths as $ym): ?>
                        <option value="<?= htmlspecialchars($ym) ?>" <?= $selectedMonth === $ym ? 'selected' : '' ?>>
                            <?= htmlspecialchars(formatIndoMonthLabel($ym, $indoMonths)) ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="ALL" <?= $selectedMonth === 'ALL' ? 'selected' : '' ?>>Semua Bulan</option>
                </select>
            </div>

            <!-- Area / Lokasi -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Area / Lokasi</label>
                <select name="lokasi" onchange="this.form.submit()" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <option value="ALL">Semua Area</option>
                    <?php foreach ($lokasiOptions as $loc): ?>
                        <option value="<?= htmlspecialchars($loc) ?>" <?= $filterLokasi === $loc ? 'selected' : '' ?>>
                            <?= htmlspecialchars($loc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Pengambil / Pemohon -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Pengambil</label>
                <select name="pemohon" onchange="this.form.submit()" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <option value="ALL">Semua Pengambil</option>
                    <?php foreach ($pemohonOptions as $pem): ?>
                        <option value="<?= htmlspecialchars($pem) ?>" <?= $filterPemohon === $pem ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pem) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Nama Barang -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Nama Barang</label>
                <select name="item_id" onchange="this.form.submit()" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <option value="ALL">Semua Barang</option>
                    <?php foreach ($itemOptions as $itm): ?>
                        <option value="<?= (int)$itm['id'] ?>" <?= $filterItemId === (string)$itm['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($itm['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Pencarian -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Cepat</label>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Barang / orang / area" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>

            <!-- Action Buttons -->
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 px-3 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl transition-all h-[34px]">
                    <i class="fa-solid fa-filter mr-1"></i> Filter
                </button>
                <a href="rekap_keluar.php" title="Reset Filter" class="px-3 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-all h-[34px] flex items-center justify-center">
                    <i class="fa-solid fa-arrow-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Print Header (Visible on Print Only) -->
    <div class="hidden print-only border-b-2 border-slate-900 pb-3 mb-4 text-center">
        <h2 class="text-lg font-black uppercase">RINCIAN BARANG KELUAR BULAN <?= strtoupper(htmlspecialchars($periodTitle)) ?></h2>
        <p class="text-xs text-slate-600">Departemen Rumah Tangga &amp; Logistik Operasional</p>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Pengambilan</p>
            <h3 class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($totalTx) ?> <span class="text-xs font-semibold text-slate-400">Transaksi</span></h3>
        </div>
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Barang Keluar</p>
            <h3 class="text-2xl font-extrabold text-rose-600 mt-1"><?= number_format($totalQty) ?> <span class="text-xs font-semibold text-slate-400">Unit / Qty</span></h3>
        </div>
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Varian Barang</p>
            <h3 class="text-2xl font-extrabold text-emerald-700 mt-1"><?= count($uniqueItems) ?> <span class="text-xs font-semibold text-slate-400">Jenis</span></h3>
        </div>
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Area / Pengambil</p>
            <h3 class="text-2xl font-extrabold text-blue-700 mt-1"><?= count($uniqueAreas) ?> <span class="text-xs font-semibold text-slate-400">Area</span> &bull; <?= count($uniquePemohon) ?> <span class="text-xs font-semibold text-slate-400">Orang</span></h3>
        </div>
    </div>

    <!-- View Mode Switcher Tabs -->
    <div class="flex items-center gap-2 no-print">
        <button type="button" onclick="switchRekapTab('tanggal')" id="tabBtn-tanggal" class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-all">
            <i class="fa-solid fa-calendar-day mr-1.5"></i> Rincian Per Tanggal
        </button>
        <button type="button" onclick="switchRekapTab('barang')" id="tabBtn-barang" class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold bg-white text-slate-600 border border-slate-200 hover:bg-slate-50 transition-all">
            <i class="fa-solid fa-boxes-stacked mr-1.5"></i> Ringkasan Per Barang
        </button>
    </div>

    <?php if (empty($rows)): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center text-slate-400 shadow-sm">
            <i class="fa-solid fa-calendar-xmark text-4xl mb-3 text-slate-300"></i>
            <p class="text-sm font-semibold text-slate-600">Tidak ada data barang keluar pada periode &amp; filter yang dipilih.</p>
        </div>
    <?php else: ?>
        <!-- TAB 1: RINCIAN PER TANGGAL (CHRONOLOGICAL) -->
        <div id="tabPanel-tanggal" class="space-y-4">
            <?php foreach ($groupedByDate as $tgl => $dayRows):
                $ts = strtotime($tgl);
                $dayName = $indoDays[date('l', $ts)] ?? date('l', $ts);
                $mShort = $indoMonthsShort[date('m', $ts)] ?? date('M', $ts);
                $formattedDate = $dayName . ', ' . date('d', $ts) . ' ' . $mShort . ' ' . date('Y', $ts);
                $dayQty = array_sum(array_map(fn($x) => (int)$x['jumlah'], $dayRows));
            ?>
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold">
                                <i class="fa-regular fa-calendar"></i>
                            </span>
                            <div>
                                <h4 class="text-sm font-bold text-slate-900"><?= htmlspecialchars($formattedDate) ?></h4>
                                <p class="text-[11px] text-slate-500"><?= count($dayRows) ?> pengambilan barang</p>
                            </div>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            Total Keluar: <?= number_format($dayQty) ?> Qty
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs sm:text-sm">
                            <thead class="bg-slate-50/60 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="py-2.5 px-4 w-12 text-center">No</th>
                                    <th class="py-2.5 px-4">Kode TRX</th>
                                    <th class="py-2.5 px-4">Nama Barang</th>
                                    <th class="py-2.5 px-4 text-center">Jumlah</th>
                                    <th class="py-2.5 px-4">Siapa yang Mengambil</th>
                                    <th class="py-2.5 px-4">Area / Lokasi</th>
                                    <th class="py-2.5 px-4">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <?php $no = 1; foreach ($dayRows as $tx): ?>
                                    <tr class="hover:bg-slate-50/70 transition-colors">
                                        <td class="py-3 px-4 text-center text-slate-400 font-mono text-xs"><?= $no++ ?></td>
                                        <td class="py-3 px-4 font-mono text-xs text-slate-500 font-semibold whitespace-nowrap">
                                            <?= htmlspecialchars($tx['trans_no'] ?: 'TRX-' . str_pad($tx['id'], 4, '0', STR_PAD_LEFT)) ?>
                                        </td>
                                        <td class="py-3 px-4 font-bold text-slate-900">
                                            <?= htmlspecialchars($tx['item_name']) ?>
                                            <span class="block text-[11px] text-slate-400 font-normal"><?= htmlspecialchars($tx['category_name']) ?></span>
                                        </td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap">
                                            <span class="font-extrabold text-rose-600 text-sm"><?= (int)$tx['jumlah'] ?></span>
                                            <span class="text-xs text-slate-500 font-mono ml-0.5"><?= htmlspecialchars($tx['satuan']) ?></span>
                                        </td>
                                        <td class="py-3 px-4 font-bold text-slate-800 whitespace-nowrap">
                                            <span class="inline-flex items-center gap-1.5">
                                                <i class="fa-solid fa-user text-[10px] text-emerald-600"></i>
                                                <?= htmlspecialchars($tx['penerima_pemohon']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-semibold text-xs">
                                                <?= htmlspecialchars($tx['keperluan_lokasi']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 text-xs text-slate-500">
                                            <?php
                                            $ket = trim((string)($tx['keterangan'] ?? ''));
                                            echo ($ket !== '' && $ket !== 'Import data awal') ? htmlspecialchars($ket) : '<span class="text-slate-300">-</span>';
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- TAB 2: RINGKASAN PER BARANG (KESIMPULAN PER AREA) -->
        <div id="tabPanel-barang" class="hidden space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="p-5 border-b border-slate-100">
                    <h4 class="text-base font-bold text-slate-900">Rekap Pengeluaran per Barang — <?= htmlspecialchars($periodTitle) ?></h4>
                    <p class="text-xs text-slate-500">Total kuantitas keluar tiap barang beserta kesimpulan jumlah pengambilan per area pada bulan ini</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs sm:text-sm">
                        <thead class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-4 text-center w-12">No</th>
                                <th class="py-3 px-4">Nama Barang</th>
                                <th class="py-3 px-4 text-center">Total Keluar</th>
                                <th class="py-3 px-4">Kesimpulan Per Area</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $iNo = 1; foreach ($groupedByItem as $gItem): ?>
                                <tr class="align-top hover:bg-slate-50/60">
                                    <td class="py-3.5 px-4 text-center text-slate-400 font-mono text-xs"><?= $iNo++ ?></td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="font-bold text-slate-900"><?= htmlspecialchars($gItem['item_name']) ?></span>
                                        <span class="block text-[11px] text-slate-400"><?= htmlspecialchars($gItem['category_name']) ?> &bull; <?= $gItem['total_tx'] ?>x ambil</span>
                                    </td>
                                    <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-extrabold text-sm border border-rose-200">
                                            <?= (int)$gItem['total_qty'] ?> <?= htmlspecialchars($gItem['satuan']) ?>
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="flex flex-wrap gap-2">
                                            <?php foreach ($gItem['by_area'] as $ar): ?>
                                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700">
                                                    <span class="font-bold text-slate-800"><?= htmlspecialchars($ar['area']) ?></span>
                                                    <span class="text-slate-300">&bull;</span>
                                                    <strong class="text-rose-600"><?= (int)$ar['qty'] ?> <?= htmlspecialchars($gItem['satuan']) ?></strong>
                                                    <?php if ($ar['tx'] > 1): ?>
                                                        <span class="text-[10px] text-slate-400">(<?= (int)$ar['tx'] ?>x)</span>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Ringkasan Area pada Bulan Terpilih -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="p-5 border-b border-slate-100">
                    <h4 class="text-base font-bold text-slate-900">Ringkasan Pengeluaran per Area — <?= htmlspecialchars($periodTitle) ?></h4>
                </div>
                <div class="p-5 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                    <?php foreach ($groupedByArea as $ga): ?>
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                            <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($ga['area']) ?></p>
                            <p class="text-lg font-extrabold text-emerald-700 mt-1"><?= number_format($ga['total_qty']) ?> <span class="text-[11px] font-normal text-slate-500">Qty</span></p>
                            <p class="text-[11px] text-slate-400"><?= $ga['total_tx'] ?>x transaksi</p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function switchRekapTab(mode) {
    const pTanggal = document.getElementById('tabPanel-tanggal');
    const pBarang = document.getElementById('tabPanel-barang');
    const bTanggal = document.getElementById('tabBtn-tanggal');
    const bBarang = document.getElementById('tabBtn-barang');

    if (!pTanggal || !pBarang) return;

    if (mode === 'barang') {
        pTanggal.classList.add('hidden');
        pBarang.classList.remove('hidden');
        bBarang.className = 'px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-all';
        bTanggal.className = 'px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold bg-white text-slate-600 border border-slate-200 hover:bg-slate-50 transition-all';
    } else {
        pBarang.classList.add('hidden');
        pTanggal.classList.remove('hidden');
        bTanggal.className = 'px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-all';
        bBarang.className = 'px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold bg-white text-slate-600 border border-slate-200 hover:bg-slate-50 transition-all';
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
