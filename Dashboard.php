<?php
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';
checkAuth();

/*
 * Pembagian dashboard:
 * Upper-1 : NCVS 101-116
 * Upper-2 : NCVS 201-209
 * Assy    : Area-Lasting, Area-Cementing, Area-Finishing, Area-CTPAT
 * SM-1    : Area-SM1
 * SM-2    : Area-SM2
 * For_validation = Stock Awal, Final_SO = Final Audit
 */

$sql = "
    SELECT
        ncvs,
        area,
        style_name,
        category,
        status_set,
        size,
        LOWER(TRIM(status_transac)) AS status_key,
        SUM(qty) AS total_qty
    FROM tbl_transac
    WHERE
        LOWER(TRIM(status_transac)) IN ('for_validation', 'final_so')
        AND (
            CAST(ncvs AS UNSIGNED) BETWEEN 101 AND 116
            OR CAST(ncvs AS UNSIGNED) BETWEEN 201 AND 209
        )
    GROUP BY
        ncvs, area, style_name, category, status_set, size,
        LOWER(TRIM(status_transac))
";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Query Error: ' . htmlspecialchars(mysqli_error($conn)));
}

$departments = [
    'assy' => ['name' => 'Assy', 'areas' => ['Area-Lasting', 'Area-Cementing', 'Area-Finishing', 'Area-CTPAT']],
    'sm1'  => ['name' => 'SM-1', 'areas' => ['Area-SM1']],
    'sm2'  => ['name' => 'SM-2', 'areas' => ['Area-SM2']]
];

$dashboard = [
    'upper1' => ['name' => 'Upper-1', 'departments' => []],
    'upper2' => ['name' => 'Upper-2', 'departments' => []]
];

foreach ($dashboard as $upperKey => &$upper) {
    foreach ($departments as $deptKey => $dept) {
        $upper['departments'][$deptKey] = [
            'name' => $dept['name'],
            'stock' => 0,
            'audit' => 0,
            'match' => 0,
            'rate' => 0
        ];
    }
    $upper['total_stock'] = 0;
    $upper['total_audit'] = 0;
    $upper['total_match'] = 0;
    $upper['rate'] = 0;
}
unset($upper);

$itemData = [];
$ncvsDetail = []; // Data grafik modal: per Upper, departemen, dan NCVS.

/**
 * Normalisasi identitas item untuk pencocokan Stock Awal vs Final Audit.
 * Mengabaikan beda kapitalisasi dan spasi berulang, tetapi tetap mempertahankan
 * nilai identitas (termasuk Status Set dan Size) sebagai syarat match.
 */
function normalizeMatchField($value) {
    $value = trim((string)$value);
    $value = preg_replace('/\s+/u', ' ', $value);
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($value, 'UTF-8');
    }
    return strtoupper($value);
}

while ($row = mysqli_fetch_assoc($result)) {
    $ncvsNumber = (int)$row['ncvs'];

    if ($ncvsNumber >= 101 && $ncvsNumber <= 116) {
        $upperKey = 'upper1';
    } elseif ($ncvsNumber >= 201 && $ncvsNumber <= 209) {
        $upperKey = 'upper2';
    } else {
        continue;
    }

    $area = trim((string)$row['area']);
    $deptKey = null;
    foreach ($departments as $key => $dept) {
        if (in_array($area, $dept['areas'], true)) {
            $deptKey = $key;
            break;
        }
    }

    // Dashboard hanya menampilkan Assy, SM-1, dan SM-2.
    if ($deptKey === null) {
        continue;
    }

    $qty = (float)$row['total_qty'];
    $statusKey = strtolower(trim((string)$row['status_key']));

    $ncvsKey = (string)(int)$row['ncvs'];
    if (!isset($ncvsDetail[$upperKey][$deptKey][$ncvsKey])) {
        $ncvsDetail[$upperKey][$deptKey][$ncvsKey] = ['stock' => 0, 'audit' => 0];
    }
    if ($statusKey === 'for_validation') {
        $ncvsDetail[$upperKey][$deptKey][$ncvsKey]['stock'] += $qty;
    } elseif ($statusKey === 'final_so') {
        $ncvsDetail[$upperKey][$deptKey][$ncvsKey]['audit'] += $qty;
    }

    // Kunci identitas item: NCVS + Area + Style + Category + Status Set + Size.
    // Normalisasi mencegah item gagal match hanya karena kapitalisasi/spasi berbeda.
    $itemIdentity = [
        (string)$ncvsNumber,
        normalizeMatchField($area),
        normalizeMatchField($row['style_name']),
        normalizeMatchField($row['category']),
        normalizeMatchField($row['status_set']),
        normalizeMatchField($row['size'])
    ];
    $itemKey = json_encode($itemIdentity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!isset($itemData[$itemKey])) {
        $itemData[$itemKey] = [
            'upper' => $upperKey,
            'department' => $deptKey,
            'ncvs' => $ncvsNumber,
            'area' => $area,
            'style' => (string)$row['style_name'],
            'category' => (string)$row['category'],
            'status_set' => (string)$row['status_set'],
            'size' => (string)$row['size'],
            'stock' => 0,
            'audit' => 0
        ];
    }

    if ($statusKey === 'for_validation') {
        $dashboard[$upperKey]['departments'][$deptKey]['stock'] += $qty;
        $itemData[$itemKey]['stock'] += $qty;
    } elseif ($statusKey === 'final_so') {
        $dashboard[$upperKey]['departments'][$deptKey]['audit'] += $qty;
        $itemData[$itemKey]['audit'] += $qty;
    }
}

// Hitung Qty Match sekaligus siapkan rincian komparasi per identitas item.
$matchingItemDetails = ['upper1' => ['assy' => [], 'sm1' => [], 'sm2' => []], 'upper2' => ['assy' => [], 'sm1' => [], 'sm2' => []]];
foreach ($itemData as $item) {
    $matchedQty = min($item['stock'], $item['audit']);
    $unmatchedStock = max(0, $item['stock'] - $item['audit']);
    $unmatchedAudit = max(0, $item['audit'] - $item['stock']);
    $dashboard[$item['upper']]['departments'][$item['department']]['match'] += $matchedQty;

    // Simpan identitas asli untuk ditampilkan di tabel modal; key normalisasi hanya untuk proses matching.
    $matchingItemDetails[$item['upper']][$item['department']][] = [
        'ncvs' => $item['ncvs'],
        'area' => $item['area'],
        'style' => $item['style'],
        'category' => $item['category'],
        'status_set' => $item['status_set'],
        'size' => $item['size'],
        'stock' => $item['stock'],
        'audit' => $item['audit'],
        'match' => $matchedQty,
        'unmatched_stock' => $unmatchedStock,
        'unmatched_audit' => $unmatchedAudit
    ];
}

// Hitung Match Rate setiap departemen dan total setiap Upper.
foreach ($dashboard as $upperKey => $upper) {
    foreach ($upper['departments'] as $deptKey => $dept) {
        $stock = $dept['stock'];
        $match = $dept['match'];
        $dashboard[$upperKey]['departments'][$deptKey]['rate'] = $stock > 0
            ? ($match / $stock) * 100
            : 0;

        $dashboard[$upperKey]['total_stock'] += $stock;
        $dashboard[$upperKey]['total_audit'] += $dept['audit'];
        $dashboard[$upperKey]['total_match'] += $match;
    }

    $dashboard[$upperKey]['rate'] = $dashboard[$upperKey]['total_stock'] > 0
        ? ($dashboard[$upperKey]['total_match'] / $dashboard[$upperKey]['total_stock']) * 100
        : 0;
}

// Overall Upper-1 + Upper-2.
$overallStock = $dashboard['upper1']['total_stock'] + $dashboard['upper2']['total_stock'];
$overallAudit = $dashboard['upper1']['total_audit'] + $dashboard['upper2']['total_audit'];
$overallMatch = $dashboard['upper1']['total_match'] + $dashboard['upper2']['total_match'];
$overallRate = $overallStock > 0 ? ($overallMatch / $overallStock) * 100 : 0;

function dashboardQty($value) {
    return number_format((float)$value, 0, ',', '.');
}
function dashboardRate($value) {
    return number_format((float)$value, 1, ',', '.') . '%';
}

$chartData = [];
foreach ($dashboard as $upperKey => $upper) {
    $chartData[$upperKey] = [
        'labels' => ['Assy', 'SM-1', 'SM-2'],
        'stock' => [
            $upper['departments']['assy']['stock'],
            $upper['departments']['sm1']['stock'],
            $upper['departments']['sm2']['stock']
        ],
        'audit' => [
            $upper['departments']['assy']['audit'],
            $upper['departments']['sm1']['audit'],
            $upper['departments']['sm2']['audit']
        ],
        'ncvsDetail' => $ncvsDetail[$upperKey] ?? []
    ];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Stock Opname MFG Upper 2026</title>
    <link rel="icon" type="image/png" href="dist/img/logo-stock.png">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <style>
        .content-wrapper { background: linear-gradient(135deg, #f4f7fb 0%, #eef3f9 100%); }
        .dashboard-title { font-size: 30px; font-weight: 800; letter-spacing: -.5px; margin: 4px 0 18px; color: #172b4d; }
        .upper-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .upper-panel { background: #fff; border: 1px solid #dce6f2; border-radius: 22px; padding: 17px 19px 15px; min-width: 0; box-shadow: 0 8px 24px rgba(31, 55, 90, .07); transition: transform .2s ease, box-shadow .2s ease; }
        .upper-panel:hover, .department-panel:hover, .overall-card:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(31, 55, 90, .10); }
        .upper-title { font-size: 21px; font-weight: 700; margin: 0 0 8px 20px; color: #111; }
        .chart-box { height: 355px; border: 1px solid #dce6f2; border-radius: 18px; padding: 16px 16px 9px; background: linear-gradient(180deg, #fff 0%, #fbfdff 100%); overflow: hidden; }
        .chart-box canvas { width: 100% !important; height: 100% !important; cursor: pointer; }
        .upper-panel { overflow: hidden; }
        .chart-hint { color: #8492a6; font-size: 12px; margin: 7px 3px 0; }
        .chart-box:hover { border-color: #c8d7ea; box-shadow: inset 0 1px 10px rgba(41, 76, 126, .035); }
        .chart-hint { color: #7b8ba3; font-size: 12px; margin: 5px 3px 0; }
        .summary-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 9px; }
        .summary-card { border-radius: 16px; padding: 12px 7px 13px; text-align: center; min-width: 0; box-shadow: inset 0 1px 0 rgba(255,255,255,.7), 0 4px 12px rgba(31,55,90,.04); }
        .summary-card.stock { background: #e0ecfa; border: 2px solid #8db1eb; color: #315b9b; }
        .summary-card.audit { background: #e5f2dc; border: 2px solid #a6d48b; color: #548238; }
        .summary-card.match { background: #fff3d2; border: 2px solid #ffc83d; color: #c18b00; }
        .summary-label { display: block; font-size: 15px; font-weight: 700; white-space: nowrap; }
        .summary-value { display: block; font-size: clamp(20px, 2.2vw, 36px); line-height: 1.2; font-weight: 700; white-space: nowrap; }
        .summary-unit { font-size: 15px; }
        .bottom-grid { display: grid; grid-template-columns: 1.3fr 1fr 1fr 1fr; gap: 16px; margin-top: 18px; align-items: stretch; }
        .overall-card, .department-panel { border: 1px solid #dce6f2; border-radius: 22px; background: #fff; padding: 15px; min-width: 0; box-shadow: 0 8px 24px rgba(31, 55, 90, .06); transition: transform .2s ease, box-shadow .2s ease; }
        .overall-card { background: linear-gradient(145deg, #e8f4e2 0%, #dcefd2 100%); border-color: #b9dca8; color: #355b25; text-align: center; display: flex; flex-direction: column; justify-content: space-between; }
        .overall-title { text-align: left; font-size: 22px; font-weight: 700; margin: 0 0 8px 8px; }
        .overall-rate { font-size: clamp(48px, 5vw, 82px); line-height: 1.12; font-weight: 700; }
        .rate-pill { background: #cce4bd; border: 2px solid #75b94d; border-radius: 30px; padding: 5px 10px; font-size: 18px; font-weight: 700; margin: 3px 6px 12px; }
        .overall-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; }
        .overall-stats span { display: block; font-size: 12px; white-space: nowrap; }
        .overall-stats strong { display: block; font-size: clamp(17px, 1.6vw, 25px); white-space: nowrap; }
        .department-panel { display: flex; flex-direction: column; }
        .department-title { font-size: 22px; font-weight: 700; margin: 0 0 12px 8px; color: #111; }
        .department-pair { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; flex: 1; }
        .department-rate-card { background: linear-gradient(145deg, #edf7e8 0%, #e1f0d9 100%); border: 1px solid #c5dfb8; border-radius: 18px; padding: 13px 7px; text-align: center; color: #355b25; display: flex; flex-direction: column; justify-content: space-between; min-width: 0; }
        .department-rate-card { cursor: pointer; transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
        .department-rate-card:hover, .department-rate-card:focus { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(53,91,37,.14); border-color: #86bd68; outline: none; }
        .department-rate-card:focus-visible { box-shadow: 0 0 0 3px rgba(117,185,77,.25); }
        .rate-card-hint { font-size: 10px; color: #648052; margin-top: 7px; }
        .match-detail-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .match-detail-metric { border-radius: 14px; padding: 16px 10px; text-align: center; border: 1px solid #dce6f2; background: #f8fafc; }
        .match-detail-metric.stock { background: #eaf2fc; border-color: #c4d8f4; color: #315b9b; }
        .match-detail-metric.audit { background: #edf6e8; border-color: #cce2bd; color: #548238; }
        .match-detail-metric.match { background: #fff5dc; border-color: #f5dda0; color: #a87900; }
        .match-detail-label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 5px; }
        .match-detail-value { display: block; font-size: clamp(22px, 3vw, 32px); line-height: 1.2; font-weight: 800; white-space: nowrap; }
        .match-detail-unit { font-size: 12px; font-weight: 600; }
        .match-detail-footer { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: #f5f8fc; color: #52627a; }
        @media (max-width: 575px) { .match-detail-grid { grid-template-columns: 1fr; } }
        .department-upper { font-size: 16px; font-weight: 700; }
        .department-rate { font-size: clamp(27px, 3vw, 49px); font-weight: 700; line-height: 1.2; white-space: nowrap; }
        .department-pill { background: #cce4bd; border: 2px solid #75b94d; border-radius: 25px; padding: 6px 2px; font-size: 12px; font-weight: 700; }
        @media (max-width: 1200px) {
            .bottom-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 850px) {
            .upper-grid { grid-template-columns: 1fr; }
            .chart-box { height: 320px; }
        }
        @media (max-width: 575px) {
            .dashboard-title { font-size: 23px; }
            .bottom-grid { grid-template-columns: 1fr; }
            .summary-grid { gap: 6px; }
            .summary-label { font-size: 12px; }
            .summary-value { font-size: 20px; }
            .summary-unit { font-size: 11px; }
            .overall-rate { font-size: 58px; }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <ul class="navbar-nav">
            <li class="nav-item"><a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a></li>
            <li class="nav-item d-none d-sm-inline-block"><a href="index.php" class="nav-link">Home</a></li>
        </ul>
    </nav>

    <aside class="main-sidebar sidebar-dark-primary elevation-4">
        <?php include 'sidebar.php'; ?>
    </aside>

    <div class="content-wrapper">
        <?php include_once __DIR__ . '/notification.php'; ?>
        <section class="content pt-3 pb-4">
            <div class="container-fluid">
                <h1 class="dashboard-title">Dashboard Stock Opname MFG UPPER 2026</h1>

                <div class="upper-grid">
                    <?php foreach ($dashboard as $upperKey => $upper): ?>
                        <div class="upper-panel">
                            <h3 class="upper-title"><?= htmlspecialchars($upper['name']) ?></h3>
                            <div class="chart-box">
                                <canvas id="chart-<?= htmlspecialchars($upperKey) ?>" aria-label="Grafik <?= htmlspecialchars($upper['name']) ?>. Klik batang grafik untuk melihat detail data."></canvas>
                            </div>
                            <div class="chart-hint"><i class="fas fa-mouse-pointer mr-1"></i>Klik batang Stock Awal atau Final Audit untuk membuka detail.</div>
                            <div class="summary-grid">
                                <div class="summary-card stock">
                                    <span class="summary-label">Total Stock Awal</span>
                                    <span class="summary-value"><?= dashboardQty($upper['total_stock']) ?> <small class="summary-unit">Prs</small></span>
                                </div>
                                <div class="summary-card audit">
                                    <span class="summary-label">Total Final Audit</span>
                                    <span class="summary-value"><?= dashboardQty($upper['total_audit']) ?> <small class="summary-unit">Prs</small></span>
                                </div>
                                <div class="summary-card match">
                                    <span class="summary-label">Total Data Match</span>
                                    <span class="summary-value"><?= dashboardQty($upper['total_match']) ?> <small class="summary-unit">Prs</small></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="bottom-grid">
                    <div class="overall-card">
                        <h3 class="overall-title">Over All (Upper-1 &amp; Upper-2)</h3>
                        <div class="overall-rate"><?= dashboardRate($overallRate) ?></div>
                        <div class="rate-pill">Matching Rate</div>
                        <div class="overall-stats">
                            <div><span>Total Stock Awal</span><strong><?= dashboardQty($overallStock) ?></strong></div>
                            <div><span>Total Final Audit</span><strong><?= dashboardQty($overallAudit) ?></strong></div>
                            <div><span>Total Data Match</span><strong><?= dashboardQty($overallMatch) ?></strong></div>
                        </div>
                    </div>

                    <?php
                    $departmentCards = [
                        'sm1' => 'Supermarket - 1',
                        'sm2' => 'Supermarket - 2',
                        'assy' => 'Assembling'
                    ];
                    foreach ($departmentCards as $deptKey => $deptTitle):
                    ?>
                        <div class="department-panel">
                            <h3 class="department-title"><?= htmlspecialchars($deptTitle) ?></h3>
                            <div class="department-pair">
                                <?php foreach (['upper1' => 'Upper-1', 'upper2' => 'Upper-2'] as $upperKey => $upperTitle): ?>
                                    <div class="department-rate-card" role="button" tabindex="0"
                                         data-upper="<?= htmlspecialchars($upperKey, ENT_QUOTES, 'UTF-8') ?>"
                                         data-department="<?= htmlspecialchars($deptKey, ENT_QUOTES, 'UTF-8') ?>"
                                         aria-label="Lihat rincian Matching Rate <?= htmlspecialchars($deptTitle . ' ' . $upperTitle, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="department-upper"><?= $upperTitle ?></div>
                                        <div class="department-rate"><?= dashboardRate($dashboard[$upperKey]['departments'][$deptKey]['rate']) ?></div>
                                        <div class="department-pill">Matching Rate</div>
                                        <div class="rate-card-hint"><i class="fas fa-mouse-pointer mr-1"></i>Klik untuk rincian Qty</div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </div>

    <!-- Modal Rincian Matching Rate per Upper dan Departemen -->
    <div class="modal fade" id="matchingRateDetailModal" tabindex="-1" role="dialog" aria-labelledby="matchingRateDetailTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content" style="border:0;border-radius:18px;overflow:hidden;">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title font-weight-bold" id="matchingRateDetailTitle">Rincian Matching Rate</h5>
                        <small class="text-muted" id="matchingRateDetailSubtitle"></small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="match-detail-grid">
                        <div class="match-detail-metric stock">
                            <span class="match-detail-label">Qty Stock Awal</span>
                            <span class="match-detail-value" id="detailStockQty">0</span>
                            <span class="match-detail-unit">Prs</span>
                        </div>
                        <div class="match-detail-metric audit">
                            <span class="match-detail-label">Qty Final Audit</span>
                            <span class="match-detail-value" id="detailAuditQty">0</span>
                            <span class="match-detail-unit">Prs</span>
                        </div>
                        <div class="match-detail-metric match">
                            <span class="match-detail-label">Qty Match</span>
                            <span class="match-detail-value" id="detailMatchQty">0</span>
                            <span class="match-detail-unit">Prs</span>
                        </div>
                    </div>
                    <div class="match-detail-footer">
                        <span>Matching Rate: <strong id="detailMatchRate">0%</strong></span>
                        <span>Belum Match dari Stock Awal: <strong id="detailUnmatchedStock">0</strong> Prs</span>
                        <span>Selisih Final Audit: <strong id="detailUnmatchedAudit">0</strong> Prs</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between mt-4 mb-2">
                        <div class="font-weight-bold">Komparasi per Item</div>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Filter detail matching">
                            <button type="button" class="btn btn-primary active" id="showMatchedItems">Qty Match</button>
                            <button type="button" class="btn btn-outline-warning" id="showUnmatchedItems">Belum Match</button>
                        </div>
                    </div>
                    <div class="table-responsive" style="max-height:390px;overflow:auto;border:1px solid #e5eaf1;border-radius:10px;">
                        <table class="table table-sm table-hover table-bordered mb-0" style="font-size:12px;white-space:nowrap;">
                            <thead class="thead-light" style="position:sticky;top:0;z-index:1;">
                                <tr><th>NCVS</th><th>Area</th><th>Style</th><th>Category</th><th>Status Set</th><th>Size</th><th>Qty Awal</th><th>Qty Audit</th><th>Qty Match</th><th>Belum Match Awal</th><th>Selisih Audit</th></tr>
                            </thead>
                            <tbody id="matchingItemDetailBody"><tr><td colspan="11" class="text-center text-muted">Pilih kartu Matching Rate untuk melihat rincian.</td></tr></tbody>
                        </table>
                    </div>
                    <p class="text-muted small mt-2 mb-0">Qty Match per item = nilai terkecil antara Stock Awal dan Final Audit. Tab Belum Match menampilkan item yang hanya ada di salah satu sisi atau memiliki selisih Qty.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Grafik Detail NCVS -->
    <div class="modal fade" id="ncvsDetailModal" tabindex="-1" role="dialog" aria-labelledby="ncvsDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title font-weight-bold" id="ncvsDetailModalLabel">Perbandingan Qty per NCVS</h5>
                        <small class="text-muted" id="ncvsDetailSubtitle"></small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div style="height:420px; position:relative;">
                        <canvas id="chart-ncvs-detail"></canvas>
                    </div>
                    <div class="text-muted small mt-2"><i class="fas fa-mouse-pointer mr-1"></i>Klik batang NCVS untuk membuka detail transaksi.</div>
                </div>
            </div>
        </div>
    </div>

    <footer class="main-footer">
        <?php include 'footer.php'; ?>
    </footer>
    <aside class="control-sidebar control-sidebar-dark"></aside>
</div>

<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/chart.js/Chart.min.js"></script>
<script src="dist/js/adminlte.js"></script>
<script>
const dashboardChartData = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const departmentMeta = {
    assy: { label: 'Assy', areas: ['Area-Lasting', 'Area-Cementing', 'Area-Finishing', 'Area-CTPAT'] },
    sm1:  { label: 'SM-1', areas: ['Area-SM1'] },
    sm2:  { label: 'SM-2', areas: ['Area-SM2'] }
};
let ncvsDetailChart = null;

// Batas sumbu Y dibuat sedikit lebih tinggi dari batang tertinggi agar label tidak terpotong.
function getChartAxisMax(values) {
    const maxValue = Math.max(0, ...values.map(function(value) { return Number(value) || 0; }));
    if (maxValue === 0) return 5;
    const target = maxValue * 1.22;
    const magnitude = Math.pow(10, Math.floor(Math.log10(target)));
    const normalized = target / magnitude;
    const niceStep = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10;
    return niceStep * magnitude;
}

// Ruang maksimum sumbu Y dibuat otomatis agar label angka tidak terpotong di atas grafik.
function getChartYAxisMax(datasets) {
    let maxValue = 0;
    datasets.forEach(function(dataset) {
        (dataset.data || []).forEach(function(value) {
            maxValue = Math.max(maxValue, Number(value) || 0);
        });
    });
    if (maxValue <= 0) return 10;
    const target = maxValue * 1.24;
    const roughStep = target / 5;
    const magnitude = Math.pow(10, Math.floor(Math.log10(roughStep)));
    const normalized = roughStep / magnitude;
    const niceStep = (normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10) * magnitude;
    return Math.ceil(target / niceStep) * niceStep;
}

// Label Qty berbentuk kapsul putih agar terbaca dan tidak menempel pada batas grafik.
const qtyValueLabels = {
    afterDatasetsDraw: function(chart) {
        const ctx = chart.chart.ctx;
        const chartArea = chart.chartArea;
        if (!chartArea) return;
        ctx.save();
        ctx.font = '700 11px Source Sans Pro, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        chart.data.datasets.forEach(function(dataset, datasetIndex) {
            const meta = chart.getDatasetMeta(datasetIndex);
            if (meta.hidden) return;
            meta.data.forEach(function(bar, index) {
                const value = Number(dataset.data[index] || 0);
                if (value <= 0) return;
                const pos = bar.tooltipPosition();
                const label = value.toLocaleString('id-ID');
                const textWidth = ctx.measureText(label).width;
                const boxWidth = textWidth + 12;
                const boxHeight = 19;
                const x = Math.max(chartArea.left + boxWidth / 2, Math.min(chartArea.right - boxWidth / 2, pos.x));
                const y = Math.max(chartArea.top + boxHeight / 2 + 2, pos.y - 13);
                const left = x - boxWidth / 2;
                const top = y - boxHeight / 2;
                ctx.beginPath();
                ctx.moveTo(left + 6, top);
                ctx.lineTo(left + boxWidth - 6, top);
                ctx.quadraticCurveTo(left + boxWidth, top, left + boxWidth, top + 6);
                ctx.lineTo(left + boxWidth, top + boxHeight - 6);
                ctx.quadraticCurveTo(left + boxWidth, top + boxHeight, left + boxWidth - 6, top + boxHeight);
                ctx.lineTo(left + 6, top + boxHeight);
                ctx.quadraticCurveTo(left, top + boxHeight, left, top + boxHeight - 6);
                ctx.lineTo(left, top + 6);
                ctx.quadraticCurveTo(left, top, left + 6, top);
                ctx.closePath();
                ctx.fillStyle = 'rgba(255,255,255,.96)';
                ctx.fill();
                ctx.strokeStyle = 'rgba(148,163,184,.35)';
                ctx.lineWidth = 1;
                ctx.stroke();
                ctx.fillStyle = '#344054';
                ctx.fillText(label, x, y + .5);
            });
        });
        ctx.restore();
    }
};

function openNcvsModal(upperKey, departmentKey) {
    const detail = dashboardChartData[upperKey].ncvsDetail[departmentKey] || {};
    const ncvsLabels = Object.keys(detail).sort(function(a, b) { return Number(a) - Number(b); });
    if (!ncvsLabels.length) {
        alert('Data NCVS untuk area ini tidak ditemukan.');
        return;
    }

    document.getElementById('ncvsDetailModalLabel').textContent = 'Perbandingan Qty per NCVS - ' + departmentMeta[departmentKey].label;
    document.getElementById('ncvsDetailSubtitle').textContent = (upperKey === 'upper1' ? 'Upper-1' : 'Upper-2') + ' | Stock Awal vs Final Audit';
    $('#ncvsDetailModal').modal('show');

    const canvas = document.getElementById('chart-ncvs-detail');
    if (ncvsDetailChart) {
        ncvsDetailChart.destroy();
        ncvsDetailChart = null;
    }

    const stockGradient = canvas.getContext('2d').createLinearGradient(0, 0, 0, 360);
    stockGradient.addColorStop(0, '#668bd0'); stockGradient.addColorStop(1, '#2860b8');
    const auditGradient = canvas.getContext('2d').createLinearGradient(0, 0, 0, 360);
    auditGradient.addColorStop(0, '#78b64d'); auditGradient.addColorStop(1, '#5b9f36');
    const modalValues = ncvsLabels.reduce(function(values, n) {
        values.push(Number(detail[n].stock) || 0, Number(detail[n].audit) || 0);
        return values;
    }, []);
    const modalAxisMax = getChartAxisMax(modalValues);

    ncvsDetailChart = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: ncvsLabels,
            datasets: [
                { label: 'Stock Awal', data: ncvsLabels.map(n => detail[n].stock), backgroundColor: stockGradient, borderWidth: 0 },
                { label: 'Final Audit', data: ncvsLabels.map(n => detail[n].audit), backgroundColor: auditGradient, borderWidth: 0 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: { top: 28, right: 12, left: 4, bottom: 4 } },
            onClick: function(event, elements) {
                if (!elements || !elements.length) return;
                const ncvs = ncvsLabels[elements[0]._index];
                const areaParam = departmentMeta[departmentKey].areas.join(',');
                window.location.href = 'detail-data.php?ncvs=' + encodeURIComponent(ncvs)
                    + '&area=' + encodeURIComponent(areaParam) + '&status=both';
            },
            onHover: function(event, elements) { canvas.style.cursor = elements && elements.length ? 'pointer' : 'default'; },
            legend: { display: true, position: 'bottom', labels: { fontStyle: 'bold', fontColor: '#52627a' } },
            tooltips: { callbacks: { label: function(item, data) {
                return data.datasets[item.datasetIndex].label + ': ' + Number(item.yLabel).toLocaleString('id-ID') + ' Prs';
            } } },
            scales: {
                xAxes: [{ gridLines: { display: false }, ticks: { fontColor: '#52627a' } }],
                yAxes: [{ gridLines: { color: 'rgba(148,163,184,.22)', drawBorder: false, zeroLineColor: '#cbd5e1' }, ticks: { beginAtZero: true, max: modalAxisMax, fontColor: '#64748b', padding: 9, callback: function(v) { return Number(v).toLocaleString('id-ID'); } } }]
            }
        },
        plugins: [qtyValueLabels]
    });
}

function makeUpperChart(canvasId, chartData) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    const stockGradient = ctx.createLinearGradient(0, 0, 0, 320);
    stockGradient.addColorStop(0, '#668bd0');
    stockGradient.addColorStop(1, '#2860b8');

    const auditGradient = ctx.createLinearGradient(0, 0, 0, 320);
    auditGradient.addColorStop(0, '#78b64d');
    auditGradient.addColorStop(1, '#5b9f36');

    const upperKey = canvasId === 'chart-upper1' ? 'upper1' : 'upper2';
    const departmentKeys = ['assy', 'sm1', 'sm2'];
    const upperAxisMax = getChartAxisMax(chartData.stock.concat(chartData.audit));

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartData.labels,
            datasets: [
                {
                    label: 'Stock Awal',
                    data: chartData.stock,
                    backgroundColor: stockGradient,
                    borderWidth: 0
                },
                {
                    label: 'Final Audit',
                    data: chartData.audit,
                    backgroundColor: auditGradient,
                    borderWidth: 0
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: { top: 28, right: 10, left: 4, bottom: 2 } },
            onClick: function(event, elements) {
                if (!elements || elements.length === 0) return;
                const pointIndex = elements[0]._index; // Chart.js versi 2 (AdminLTE)
                const departmentKey = departmentKeys[pointIndex];
                if (!departmentKey) return;
                // Klik Stock Awal maupun Final Audit membuka modal perbandingan dua status.
                openNcvsModal(upperKey, departmentKey);
            },
            onHover: function(event, elements) {
                canvas.style.cursor = elements && elements.length ? 'pointer' : 'default';
            },
            legend: {
                display: true,
                position: 'bottom',
                labels: { fontStyle: 'bold', fontColor: '#52627a', boxWidth: 9 }
            },
            tooltips: {
                callbacks: {
                    label: function(tooltipItem, data) {
                        const label = data.datasets[tooltipItem.datasetIndex].label || '';
                        return label + ': ' + Number(tooltipItem.yLabel).toLocaleString('id-ID') + ' Prs';
                    }
                }
            },
            scales: {
                xAxes: [{
                    gridLines: { display: false },
                    ticks: { fontColor: '#52627a' },
                    barPercentage: 0.78,
                    categoryPercentage: 0.72
                }],
                yAxes: [{
                    gridLines: { color: 'rgba(148,163,184,.22)', drawBorder: false, zeroLineColor: '#cbd5e1' },
                    ticks: {
                        beginAtZero: true,
                        min: 0,
                        max: upperAxisMax,
                        maxTicksLimit: 6,
                        padding: 9,
                        fontColor: '#64748b',
                        callback: function(value) { return Number(value).toLocaleString('id-ID'); }
                    }
                }]
            }
        },
        plugins: [qtyValueLabels]
    });
}

// Data rincian yang sama dengan angka pembentuk kartu Matching Rate di PHP.
const matchingRateDetails = <?= json_encode([
    'upper1' => $dashboard['upper1']['departments'],
    'upper2' => $dashboard['upper2']['departments']
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const matchingDeptNames = { sm1: 'Supermarket - 1', sm2: 'Supermarket - 2', assy: 'Assembling' };
const matchingItemDetails = <?= json_encode($matchingItemDetails, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let matchingItemDetailMode = 'matched';
let activeMatchingItems = [];

function formatDashboardNumber(value) {
    return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

function renderMatchingItemDetails() {
    const tbody = document.getElementById('matchingItemDetailBody');
    const rows = activeMatchingItems.filter(function(item) {
        return matchingItemDetailMode === 'matched' ? Number(item.match) > 0 : (Number(item.unmatched_stock) > 0 || Number(item.unmatched_audit) > 0);
    });
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted py-3">Tidak ada item pada kategori ini.</td></tr>';
        return;
    }
    tbody.innerHTML = '';
    rows.forEach(function(item) {
        const tr = document.createElement('tr');
        const values = [item.ncvs, item.area, item.style, item.category, item.status_set, item.size,
            formatDashboardNumber(item.stock), formatDashboardNumber(item.audit), formatDashboardNumber(item.match),
            formatDashboardNumber(item.unmatched_stock), formatDashboardNumber(item.unmatched_audit)];
        values.forEach(function(value) {
            const td = document.createElement('td');
            td.textContent = value == null ? '' : value;
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
}

function showMatchingRateDetail(card) {
    const upperKey = card.getAttribute('data-upper');
    const deptKey = card.getAttribute('data-department');
    const detail = matchingRateDetails[upperKey] && matchingRateDetails[upperKey][deptKey];
    if (!detail) return;

    const stock = Number(detail.stock) || 0;
    const audit = Number(detail.audit) || 0;
    const match = Number(detail.match) || 0;
    const rate = stock > 0 ? (match / stock) * 100 : 0;
    activeMatchingItems = (matchingItemDetails[upperKey] && matchingItemDetails[upperKey][deptKey]) || [];
    matchingItemDetailMode = 'matched';
    document.getElementById('showMatchedItems').className = 'btn btn-primary active';
    document.getElementById('showUnmatchedItems').className = 'btn btn-outline-warning';
    renderMatchingItemDetails();

    document.getElementById('matchingRateDetailTitle').textContent = 'Rincian Matching Rate - ' + (matchingDeptNames[deptKey] || deptKey);
    document.getElementById('matchingRateDetailSubtitle').textContent = (upperKey === 'upper1' ? 'Upper-1' : 'Upper-2') + ' | Perbandingan Stock Awal dan Final Audit';
    document.getElementById('detailStockQty').textContent = formatDashboardNumber(stock);
    document.getElementById('detailAuditQty').textContent = formatDashboardNumber(audit);
    document.getElementById('detailMatchQty').textContent = formatDashboardNumber(match);
    document.getElementById('detailMatchRate').textContent = rate.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
    document.getElementById('detailUnmatchedStock').textContent = formatDashboardNumber(Math.max(0, stock - match));
    document.getElementById('detailUnmatchedAudit').textContent = formatDashboardNumber(Math.max(0, audit - match));
    $('#matchingRateDetailModal').modal('show');
}

document.getElementById('showMatchedItems').addEventListener('click', function() {
    matchingItemDetailMode = 'matched';
    this.className = 'btn btn-primary active';
    document.getElementById('showUnmatchedItems').className = 'btn btn-outline-warning';
    renderMatchingItemDetails();
});
document.getElementById('showUnmatchedItems').addEventListener('click', function() {
    matchingItemDetailMode = 'unmatched';
    this.className = 'btn btn-warning active';
    document.getElementById('showMatchedItems').className = 'btn btn-outline-primary';
    renderMatchingItemDetails();
});

document.querySelectorAll('.department-rate-card[role="button"]').forEach(function(card) {
    card.addEventListener('click', function() { showMatchingRateDetail(card); });
    card.addEventListener('keydown', function(event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            showMatchingRateDetail(card);
        }
    });
});

makeUpperChart('chart-upper1', dashboardChartData.upper1);
makeUpperChart('chart-upper2', dashboardChartData.upper2);
</script>
</body>
</html>
