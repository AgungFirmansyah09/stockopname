
<?php
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';

checkAuth();

/*
|--------------------------------------------------------------------------
| QUERY STOCK OPNAME
|--------------------------------------------------------------------------
| For_validation = Stock Awal
| Final_SO       = Final Audit
| Perbandingan berdasarkan:
| NCVS + Area + Style + Category + Status Set + Size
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
    WHERE LOWER(TRIM(status_transac)) IN ('for_validation', 'final_so')
    GROUP BY
        ncvs,
        area,
        style_name,
        category,
        status_set,
        size,
        LOWER(TRIM(status_transac))
    ORDER BY CAST(ncvs AS UNSIGNED) ASC
";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die('Query Error: ' . mysqli_error($conn));
}

/*
|--------------------------------------------------------------------------
| PENAMPUNG DATA
|--------------------------------------------------------------------------
*/

$stockData = [
    'For_validation' => [],
    'Final_SO' => []
];

$itemData = [];

while ($row = mysqli_fetch_assoc($result)) {

    $ncvs = trim((string)$row['ncvs']);
    $qty = (float)$row['total_qty'];

    $status = ($row['status_key'] === 'for_validation')
        ? 'For_validation'
        : 'Final_SO';

    // Total quantity per NCVS untuk grafik
    if (!isset($stockData[$status][$ncvs])) {
        $stockData[$status][$ncvs] = 0;
    }

    $stockData[$status][$ncvs] += $qty;

    // Identitas item yang dibandingkan
    // status_set WAJIB ikut menjadi bagian identitas
    $itemKey = json_encode([
        $ncvs,
        $row['area'],
        $row['style_name'],
        $row['category'],
        $row['status_set'],
        $row['size']
    ], JSON_UNESCAPED_UNICODE);

    if (!isset($itemData[$itemKey])) {
        $itemData[$itemKey] = [
            'ncvs' => $ncvs,
            'stock' => 0,
            'audit' => 0
        ];
    }

    if ($status === 'For_validation') {
        $itemData[$itemKey]['stock'] += $qty;
    } else {
        $itemData[$itemKey]['audit'] += $qty;
    }
}

/*
|--------------------------------------------------------------------------
| KELOMPOK ADIS
|--------------------------------------------------------------------------
*/

$groups = [

    'adis1' => [
        'name' => 'ADIS 1',
        'ncvs' => [],
        'stock' => [],
        'audit' => [],
        'total_stock' => 0,
        'total_audit' => 0,
        'match_qty' => 0,
        'match_rate' => 0
    ],

    'adis2' => [
        'name' => 'ADIS 2',
        'ncvs' => [],
        'stock' => [],
        'audit' => [],
        'total_stock' => 0,
        'total_audit' => 0,
        'match_qty' => 0,
        'match_rate' => 0
    ]

];

/*
|--------------------------------------------------------------------------
| GABUNGKAN NCVS
|--------------------------------------------------------------------------
*/

$allNcvs = array_unique(array_merge(
    array_keys($stockData['For_validation']),
    array_keys($stockData['Final_SO'])
));

usort($allNcvs, function ($a, $b) {
    return (int)$a <=> (int)$b;
});

/*
|--------------------------------------------------------------------------
| MASUKKAN DATA KE ADIS
|--------------------------------------------------------------------------
*/

foreach ($allNcvs as $ncvs) {

    $prefix = substr($ncvs, 0, 1);

    if ($prefix === '1') {
        $groupKey = 'adis1';
    } elseif ($prefix === '2') {
        $groupKey = 'adis2';
    } else {
        continue;
    }

    $stock = $stockData['For_validation'][$ncvs] ?? 0;
    $audit = $stockData['Final_SO'][$ncvs] ?? 0;

    $groups[$groupKey]['ncvs'][] = $ncvs;
    $groups[$groupKey]['stock'][] = $stock;
    $groups[$groupKey]['audit'][] = $audit;

    $groups[$groupKey]['total_stock'] += $stock;
    $groups[$groupKey]['total_audit'] += $audit;
}

/*
|--------------------------------------------------------------------------
| HITUNG QUANTITY YANG COCOK PER ITEM
|--------------------------------------------------------------------------
*/

foreach ($itemData as $item) {

    $ncvs = $item['ncvs'];
    $prefix = substr($ncvs, 0, 1);

    if ($prefix === '1') {
        $groupKey = 'adis1';
    } elseif ($prefix === '2') {
        $groupKey = 'adis2';
    } else {
        continue;
    }

    $stock = $item['stock'];
    $audit = $item['audit'];

    // Quantity cocok hanya jika identitas item sama
    $matched = min($stock, $audit);

    $groups[$groupKey]['match_qty'] += $matched;
}

/*
|--------------------------------------------------------------------------
| HITUNG MATCH RATE PER ADIS
|--------------------------------------------------------------------------
*/

foreach ($groups as $key => $group) {

    if ($group['total_stock'] > 0) {
        $groups[$key]['match_rate'] =
            ($group['match_qty'] / $group['total_stock']) * 100;
    } else {
        $groups[$key]['match_rate'] = 0;
    }
}

/*
|--------------------------------------------------------------------------
| HITUNG TOTAL KESELURUHAN ADIS 1 + ADIS 2
|--------------------------------------------------------------------------
*/

$overallStock = 0;
$overallAudit = 0;
$overallMatched = 0;

foreach ($groups as $group) {

    $overallStock += $group['total_stock'];
    $overallAudit += $group['total_audit'];
    $overallMatched += $group['match_qty'];
}

$overallMatchRate = $overallStock > 0
    ? ($overallMatched / $overallStock) * 100
    : 0;

/*
|--------------------------------------------------------------------------
| FORMAT ANGKA
|--------------------------------------------------------------------------
*/

function formatQty($number) {
    return number_format($number, 0, ',', '.');
}

function formatRate($number) {
    return number_format($number, 2, ',', '.') . '%';
}

?>



<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Stock Opname | Dashboard</title>

    <link rel="icon" type="image/png" href="dist/img/logo-stock.png">

    <!-- FONT -->
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,600,700">

    <!-- FONT AWESOME -->
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">

    <!-- ADMINLTE -->
    <link rel="stylesheet" href="dist/css/adminlte.min.css">

    <style>

        body {
            font-family: 'Source Sans Pro', sans-serif;
            background: #f3f6fb;
        }

        .content-wrapper {
            background: #f3f6fb;
        }

        .dashboard-title {
            font-size: 28px;
            font-weight: 700;
            color: #172b4d;
            margin-bottom: 20px;
        }

        /* MAIN LAYOUT */

        .dashboard-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 300px;
            gap: 18px;
            align-items: stretch;
        }

        .dashboard-main {
            display: flex;
            flex-direction: column;
            gap: 18px;
            min-width: 0;
        }

        /* ADIS PANEL */

        .adis-panel {
            background: #fff;
            border: 1px solid #e4eaf2;
            border-radius: 18px;
            padding: 20px;
            box-shadow: 0 4px 18px rgba(30, 55, 90, .055);
            position: relative;
            overflow: hidden;
        }

        .adis-panel::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, #2563eb, #38bdf8);
        }

        .adis-panel.adis-two::before {
            background: linear-gradient(90deg, #059669, #34d399);
        }

        .adis-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 10px;
        }

        .adis-heading {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .adis-icon {
            width: 45px;
            height: 45px;
            border-radius: 13px;
            background: #eaf1ff;
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .adis-two .adis-icon {
            background: #e5f8f0;
            color: #059669;
        }

        .adis-heading h3 {
            font-size: 21px;
            font-weight: 700;
            color: #172b4d;
            margin: 0;
        }

        .adis-heading small {
            color: #8a99ad;
            font-size: 13px;
        }

        .adis-tag {
            background: #edf3ff;
            color: #2563eb;
            border-radius: 20px;
            padding: 6px 13px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .adis-two .adis-tag {
            background: #e6f8ef;
            color: #059669;
        }

        /* CHART */

        .chart-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .chart-card {
            background: #f9fbfe;
            border: 1px solid #edf1f6;
            border-radius: 14px;
            padding: 15px;
            min-width: 0;
            transition: all .25s ease;
        }

        .chart-card:hover {
            box-shadow: 0 5px 16px rgba(30, 55, 90, .08);
            transform: translateY(-2px);
        }

        .chart-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            gap: 5px;
        }

        .chart-card-header h5 {
            font-size: 15px;
            font-weight: 700;
            color: #34445c;
            margin: 0;
        }

        .chart-indicator {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 5px;
        }

        .indicator-stock {
            background: #3b82f6;
        }

        .indicator-audit {
            background: #10b981;
        }

        .chart-container {
            position: relative;
            width: 100%;
            height: 230px;
        }

        /* TOTAL SUMMARY */

        .total-summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 15px;
        }

        .total-box {
            border-radius: 13px;
            padding: 13px 15px;
            background: linear-gradient(135deg, #edf4ff, #e4edff);
            border: 1px solid #dce8fc;
        }

        .total-box.audit-total {
            background: linear-gradient(135deg, #e9f8f2, #dff5eb);
            border-color: #d4f0e3;
        }

        .total-label {
            font-size: 12px;
            color: #718096;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .total-number {
            font-size: 27px;
            color: #244a83;
            font-weight: 700;
            margin-top: 4px;
        }

        .total-number small {
            font-size: 13px;
            font-weight: 600;
        }

        .audit-total .total-number {
            color: #07865d;
        }

        /* RESULT PANEL */

        .result-panel {
            background: #fff;
            border: 1px solid #e4eaf2;
            border-radius: 18px;
            padding: 17px;
            box-shadow: 0 4px 18px rgba(30, 55, 90, .055);
            display: flex;
            flex-direction: column;
            gap: 13px;
        }

        .result-title {
            font-size: 20px;
            color: #172b4d;
            font-weight: 700;
            margin: 3px 0 8px;
        }

        .result-card {
            background: #f8faff;
            border: 1px solid #e3ebf8;
            border-radius: 15px;
            padding: 15px;
            flex: 1;
        }

        .result-card h4 {
            font-size: 18px;
            font-weight: 700;
            color: #243b5e;
            margin-bottom: 15px;
        }

        .result-rate {
            text-align: center;
            font-size: 53px;
            line-height: 1.15;
            font-weight: 700;
            color: #079669;
        }

        .result-rate.warning {
          color: #e09b25;
        }

        /* Warna Hijau */
        .result-rate.success {
            color: #28a745;
        }

        /* Warna Biru (Primary) */
        .result-rate.primary {
            color: #007bff;
        }

        /* Warna Biru Muda / Cyan (Info) */
        .result-rate.info {
            color: #17a2b8;
        }

        .match-label {
            width: 85%;
            margin: 7px auto 18px;
            padding: 5px;
            text-align: center;
            border-radius: 20px;
            background: #e3f7ed;
            color: #07865d;
            font-size: 13px;
            font-weight: 700;
        }

        .match-label.warning {
            background: #fff3dc;
            color: #bd8018;
        }

        .result-detail {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 5px;
            text-align: center;
            border-top: 1px solid #e7edf5;
            padding-top: 13px;
        }

        .result-detail span {
            display: block;
            font-size: 12px;
            color: #8391a5;
        }

        .result-detail strong {
            display: block;
            font-size: 20px;
            color: #253d5e;
            margin-top: 5px;
        }

        .note-box {
            background: #fff8e7;
            border: 1px solid #f4df9e;
            color: #a77a16;
            border-radius: 12px;
            padding: 12px;
            font-size: 13px;
        }

        .overall-result {
          border: 2px solid #c9dafa;
          background: linear-gradient(135deg, #f0f6ff, #e5efff);
        }

        .overall-result h4 {
            color: #244a83;
            font-weight: 700;
        }

        .overall-result .result-rate {
            color: #244a83;
        }

        /* RESPONSIVE */

        @media (max-width: 1100px) {

            .dashboard-layout {
                grid-template-columns: 1fr;
            }

            .result-panel {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .result-title,
            .note-box {
                grid-column: 1 / -1;
            }

        }

        @media (max-width: 650px) {

            .chart-grid {
                grid-template-columns: 1fr;
            }

            .total-summary {
                grid-template-columns: 1fr;
            }

            .result-panel {
                display: flex;
            }

            .dashboard-title {
                font-size: 22px;
            }

            .adis-panel {
                padding: 14px;
            }

            .chart-container {
                height: 220px;
            }

            .total-number {
                font-size: 23px;
            }

            .adis-tag {
                font-size: 10px;
                padding: 5px 8px;
            }

        }

    </style>

</head>

<body class="hold-transition sidebar-mini layout-fixed">

<div class="wrapper">

    <!-- NAVBAR -->

    <nav class="main-header navbar navbar-expand navbar-white navbar-light">

        <ul class="navbar-nav">

            <li class="nav-item">
                <a class="nav-link" data-widget="pushmenu" href="#">
                    <i class="fas fa-bars"></i>
                </a>
            </li>

            <li class="nav-item d-none d-sm-inline-block">
                <a href="index.php" class="nav-link">Home</a>
            </li>

        </ul>

    </nav>


    <!-- SIDEBAR -->

    <aside class="main-sidebar sidebar-dark-primary elevation-4">

        <?php include 'sidebar.php'; ?>

    </aside>


    <!-- CONTENT -->

    <div class="content-wrapper">

        <?php include_once __DIR__ . '/notification.php'; ?>

        <section class="content pt-3">

            <div class="container-fluid">

                <h1 class="dashboard-title">
                    <i class="fas fa-chart-line mr-2 text-primary"></i>
                    Dashboard Stock Opname MFG-Upper 2026
                </h1>

                <div class="dashboard-layout">

                    <!-- AREA GRAFIK -->

                    <div class="dashboard-main">

                        <?php foreach ($groups as $key => $group): ?>

                        <div class="adis-panel <?= $key === 'adis2' ? 'adis-two' : '' ?>">

                            <!-- HEADER ADIS -->

                            <div class="adis-header">

                                <div class="adis-heading">

                                    <div class="adis-icon">
                                        <i class="fas fa-industry"></i>
                                    </div>

                                    <div>

                                        <h3>
                                            <?= htmlspecialchars($group['name']) ?>
                                        </h3>

                                        <small>
                                            Stock Opname Performance · 2026
                                        </small>

                                    </div>

                                </div>

                                <span class="adis-tag">

                                    <?= $key === 'adis1'
                                        ? 'NCVS 101 - 114'
                                        : 'NCVS 201 - 209' ?>

                                </span>

                            </div>


                            <!-- CHART GRID -->

                            <div class="chart-grid">

                                <!-- STOCK AWAL -->

                                <div class="chart-card">

                                    <div class="chart-card-header">

                                        <h5>
                                            <span class="chart-indicator indicator-stock"></span>
                                            Stock Awal
                                        </h5>

                                        <i class="fas fa-chart-bar text-primary"></i>

                                    </div>

                                    <div class="chart-container">

                                        <canvas id="stockChart_<?= $key ?>"></canvas>

                                    </div>

                                </div>


                                <!-- FINAL AUDIT -->

                                <div class="chart-card">

                                    <div class="chart-card-header">

                                        <h5>
                                            <span class="chart-indicator indicator-audit"></span>
                                            Final Audit
                                        </h5>

                                        <i class="fas fa-chart-bar text-success"></i>

                                    </div>

                                    <div class="chart-container">

                                        <canvas id="auditChart_<?= $key ?>"></canvas>

                                    </div>

                                </div>

                            </div>


                            <!-- TOTAL SUMMARY -->

                            <div class="total-summary">

                                <div class="total-box">

                                    <div class="total-label">
                                        <i class="fas fa-boxes mr-1"></i>
                                        Total Stock Awal
                                    </div>

                                    <div class="total-number">

                                        <?= formatQty($group['total_stock']) ?>

                                        <small>Prs</small>

                                    </div>

                                </div>


                                <div class="total-box audit-total">

                                    <div class="total-label">
                                        <i class="fas fa-clipboard-check mr-1"></i>
                                        Total Final Audit
                                    </div>

                                    <div class="total-number">

                                        <?= formatQty($group['total_audit']) ?>

                                        <small>Prs</small>

                                    </div>

                                </div>

                            </div>

                        </div>

                        <?php endforeach; ?>

                    </div>


                    <!-- RESULT STOCK OPNAME -->

                    <div class="result-panel">

                      <h3 class="result-title">
                          <i class="fas fa-chart-pie mr-2 text-primary"></i>
                          Result Stock Opname
                      </h3>

                      <!-- OVERALL RESULT -->
                      <div class="result-card overall-result">

                          <h4>
                              <i class="fas fa-globe mr-1"></i>
                              Overall Result (ADIS 1 + ADIS 2)
                          </h4>

                          <div class="result-rate <?= $overallMatchRate < 100 ? 'warning' : '' ?>">
                              <?= formatRate($overallMatchRate) ?>
                          </div>

                          <div class="match-label <?= $overallMatchRate < 100 ? 'info' : '' ?>">
                              <i class="fas fa-check-circle mr-1"></i>
                              Overall Match Rate
                          </div>

                          <div class="result-detail">
                              <div>
                                  <span>T.Stock Awal</span>
                                  <strong><?= formatQty($overallStock) ?></strong>
                              </div>

                              <div>
                                  <span>T.Final Audit</span>
                                  <strong><?= formatQty($overallAudit) ?></strong>
                              </div>

                              <div>
                                <span>Qty Match</span>
                                <strong><?= formatQty($overallMatched) ?></strong>
                              </div>
                          </div>

                      </div>


                      <!-- RESULT PER ADIS -->
                      <?php foreach ($groups as $key => $group): ?>

                      <div class="result-card">

                          <h4>
                              <?= htmlspecialchars($group['name']) ?>
                          </h4>

                          <div class="result-rate <?= $group['match_rate'] < 100 ? 'warning' : '' ?>">
                              <?= formatRate($group['match_rate']) ?>
                          </div>

                          <div class="match-label <?= $group['match_rate'] < 100 ? 'warning' : '' ?>">
                              <i class="fas fa-check-circle mr-1"></i>
                              Match Rate
                          </div>

                          <div class="result-detail">
                              <div>
                                  <span>Stock Awal</span>
                                  <strong><?= formatQty($group['total_stock']) ?></strong>
                              </div>

                              <div>
                                  <span>Final Audit</span>
                                  <strong><?= formatQty($group['total_audit']) ?></strong>
                              </div>

                              <div>
                                  <span>Qty Match</span>
                                  <strong><?= formatQty($group['match_qty']) ?></strong>
                              </div>
                          </div>

                      </div>

                      <?php endforeach; ?>


                      <!-- NOTE -->
                      <div class="note-box">
                          <strong>
                              <i class="fas fa-info-circle mr-1"></i>
                              Note:
                          </strong>
                          <br>
                          Data diambil dari internal MFG berdasarkan
                          Stock Awal dan hasil Final Audit.
                      </div>

                  </div>

                </div>

            </div>

        </section>

    </div>


    <!-- FOOTER -->

    <footer class="main-footer">

        <?php include 'footer.php'; ?>

    </footer>


    <!-- CONTROL SIDEBAR -->

    <aside class="control-sidebar control-sidebar-dark"></aside>

</div>


<!-- JAVASCRIPT -->

<script src="plugins/jquery/jquery.min.js"></script>

<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="plugins/chart.js/Chart.min.js"></script>

<script src="dist/js/adminlte.js"></script>


<script>

// DATA PHP KE JAVASCRIPT

const dashboardData = <?= json_encode(
    $groups,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
) ?>;


// PLUGIN LABEL ANGKA

Chart.plugins.register({

    afterDatasetsDraw: function(chart) {

        const ctx = chart.ctx;

        chart.data.datasets.forEach(function(dataset, i) {

            const meta = chart.getDatasetMeta(i);

            meta.data.forEach(function(bar, index) {

                const value = dataset.data[index];

                if (value === 0) return;

                ctx.save();

                ctx.fillStyle = '#34445c';

                ctx.font = 'bold 12px Arial';

                ctx.textAlign = 'center';

                ctx.textBaseline = 'bottom';

                ctx.fillText(
                    Number(value).toLocaleString('id-ID'),
                    bar._model.x,
                    bar._model.y - 7
                );

                ctx.restore();

            });

        });

    }

});


// MEMBUAT GRADASI WARNA

function createGradient(ctx, color1, color2) {

    const gradient = ctx.createLinearGradient(
        0, 0, 0, ctx.canvas.height
    );

    gradient.addColorStop(0, color1);

    gradient.addColorStop(1, color2);

    return gradient;

}


// FUNGSI MEMBUAT CHART


function createChart(canvasId, labels, values, colorType) {

    const canvas = document.getElementById(canvasId);

    if (!canvas) return;

    const ctx = canvas.getContext('2d');

    let color1, color2, hoverColor;

    if (colorType === 'stock') {

        color1 = '#60a5fa';
        color2 = '#1d4ed8';
        hoverColor = '#2563eb';

    } else {

        color1 = '#34d399';
        color2 = '#047857';
        hoverColor = '#059669';

    }

    const gradient = createGradient(ctx, color1, color2);

    new Chart(ctx, {

        type: 'bar',

        data: {
            labels: labels,

            datasets: [{
                data: values,
                backgroundColor: gradient,
                hoverBackgroundColor: hoverColor,
                borderWidth: 0,
                barPercentage: 0.72,
                categoryPercentage: 0.85
            }]
        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            animation: {
                duration: 1200,
                easing: 'easeOutQuart'
            },

            legend: {
                display: false
            },

            tooltips: {
                enabled: true,
                backgroundColor: '#172b4d',
                titleFontSize: 12,
                bodyFontSize: 13,

                callbacks: {
                    label: function(tooltipItem) {
                        return Number(tooltipItem.yLabel)
                            .toLocaleString('id-ID') + ' Prs';
                    }
                }
            },

            scales: {

                xAxes: [{
                    gridLines: {
                        display: false
                    },
                    ticks: {
                        fontColor: '#718096',
                        fontSize: 12,
                        fontStyle: 'bold'
                    }
                }],

                yAxes: [{
                    gridLines: {
                        color: '#edf1f7',
                        drawBorder: false,
                        borderDash: [4, 4]
                    },
                    ticks: {
                        beginAtZero: true,
                        display: false,
                        suggestedMax: Math.max(...values, 1) * 1.18
                    }
                }]

            },

            // KLIK BATANG GRAFIK STOCK AWAL
            onClick: function(event, elements) {

                if (colorType !== 'stock') return;

                if (elements.length > 0) {

                    const index = elements[0]._index;
                    const ncvs = labels[index];

                    window.location.href =
                        'detail-data.php?ncvs=' + encodeURIComponent(ncvs);

                }

            },

            // UBAH KURSOR JADI POINTER
            onHover: function(event, elements) {

                canvas.style.cursor =
                    (colorType === 'stock' && elements.length > 0)
                        ? 'pointer'
                        : 'default';

            }

        }

    });

}



// GENERATE CHART ADIS 1 DAN ADIS 2

Object.keys(dashboardData).forEach(function(key) {

    const data = dashboardData[key];

    // STOCK AWAL - BIRU

    createChart(
        'stockChart_' + key,
        data.ncvs,
        data.stock,
        'stock'
    );

    // FINAL AUDIT - HIJAU

    createChart(
        'auditChart_' + key,
        data.ncvs,
        data.audit,
        'audit'
    );

});

</script>


<!-- NOTIFICATION -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const toast = document.getElementById("liveToast");

    if (!toast) return;

    const progress = toast.querySelector(".toast-progress-bar");

    const duration = 3000;

    if (progress) {
        progress.style.animationDuration = duration + "ms";
    }

    const closeButton = toast.querySelector('.close');

    if (closeButton) {

        closeButton.onclick = () => {

            toast.classList.add("hide");

            setTimeout(() => toast.remove(), 400);

        };

    }

    setTimeout(() => {

        if (document.body.contains(toast)) {

            toast.classList.add("hide");

            setTimeout(() => toast.remove(), 400);

        }

    }, duration);

});

</script>

</body>

</html>
