<?php
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';
checkAuth();

/*
 * Endpoint AJAX internal:
 * detail-data.php?action=fetch&ncvs=101&area=Area-SM1&status=both
 * Status yang didukung: both, For_Validation, Final_SO.
 * Halaman report-validation.php tetap terpisah dan tidak diubah.
 */
if (isset($_GET['action']) && $_GET['action'] === 'fetch') {
    header('Content-Type: application/json; charset=utf-8');

    $ncvsRaw = trim((string)($_GET['ncvs'] ?? ''));
    $areaRaw = trim((string)($_GET['area'] ?? ''));
    $statusRaw = strtolower(trim((string)($_GET['status'] ?? 'both')));

    if ($ncvsRaw === '' || !preg_match('/^\d+$/', $ncvsRaw)) {
        http_response_code(400);
        echo json_encode(['error' => 'Parameter NCVS tidak valid.']);
        exit;
    }

    $statusConditions = [
        'both' => "LOWER(TRIM(status_transac)) IN ('for_validation', 'final_so')",
        'for_validation' => "LOWER(TRIM(status_transac)) = 'for_validation'",
        'final_so' => "LOWER(TRIM(status_transac)) = 'final_so'"
    ];
    if (!isset($statusConditions[$statusRaw])) {
        http_response_code(400);
        echo json_encode(['error' => 'Status transaksi tidak valid.']);
        exit;
    }

    $allowedAreas = ['Area-SM1', 'Area-SM2', 'Area-Lasting', 'Area-Cementing', 'Area-Finishing', 'Area-CTPAT'];
    $areaCondition = '';
    if ($areaRaw !== '') {
        $areaValues = array_values(array_unique(array_filter(array_map('trim', explode(',', $areaRaw)), function ($v) { return $v !== ''; })));
        foreach ($areaValues as $areaValue) {
            if (!in_array($areaValue, $allowedAreas, true)) {
                http_response_code(400);
                echo json_encode(['error' => 'Parameter Area tidak valid.']);
                exit;
            }
        }
        if ($areaValues) {
            $quotedAreas = array_map(function ($value) use ($conn) {
                return "'" . mysqli_real_escape_string($conn, $value) . "'";
            }, $areaValues);
            $areaCondition = ' AND area IN (' . implode(',', $quotedAreas) . ')';
        }
    }

    $ncvs = (int)$ncvsRaw;
    $statusCondition = $statusConditions[$statusRaw];
    $sql = "SELECT *
            FROM tbl_transac
            WHERE CAST(ncvs AS UNSIGNED) = {$ncvs}
              AND {$statusCondition}
              {$areaCondition}
            ORDER BY
              FIELD(area, 'Area-SM1', 'Area-SM2', 'Area-Lasting', 'Area-Cementing', 'Area-Finishing', 'Area-CTPAT'),
              CASE WHEN LOWER(TRIM(status_transac)) = 'for_validation' THEN 1 ELSE 2 END,
              CASE WHEN status_set = 'SET' THEN 1 WHEN status_set = 'NON-SET' THEN 2 ELSE 3 END,
              CASE WHEN category LIKE 'SA.UPR.%' THEN 1 WHEN category LIKE 'SA.BTM.%' THEN 2 WHEN category LIKE 'SA.UCI.%' THEN 3 WHEN category LIKE 'SA.UTS.%' THEN 4 ELSE 5 END,
              style_name ASC, category ASC, size ASC, last_update DESC";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Query database gagal.']);
        exit;
    }

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    echo json_encode($rows);
    exit;
}

$ncvs = trim((string)($_GET['ncvs'] ?? ''));
$area = trim((string)($_GET['area'] ?? ''));
$status = strtolower(trim((string)($_GET['status'] ?? 'both')));
if ($ncvs === '' || !preg_match('/^\d+$/', $ncvs)) {
    die('NCVS tidak ditemukan atau tidak valid! Silakan kembali ke dashboard.');
}
if (!in_array($status, ['both', 'for_validation', 'final_so'], true)) {
    $status = 'both';
}
$statusLabel = $status === 'both' ? 'Stock Awal & Final Audit' : ($status === 'final_so' ? 'Final Audit' : 'Stock Awal');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Stock Opname | Detail Data NCVS</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="dist/img/logo-stock.png">

    <!-- Google Font -->
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">

    <!-- Select2 -->
    <link rel="stylesheet" href="plugins/select2/css/select2.min.css">

    <!-- AdminLTE -->
    <link rel="stylesheet" href="dist/css/adminlte.min.css">

    <!-- DataTables -->
    <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">

    <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">

    <style>
        .dataTables_scrollHeadInner,
        .dataTables_scrollHeadInner table,
        .dataTables_scrollBody table {
            width: 100% !important;
        }

        .dataTables_scrollBody {
            overflow-x: auto !important;
            overflow-y: auto !important;
        }

        .dataTables_scrollHead {
            overflow: hidden !important;
        }

        #example1 th,
        #example1 td {
            white-space: nowrap;
        }

        .card-body {
            overflow-x: visible !important;
        }
    </style>

</head>

<body class="hold-transition sidebar-mini">

<div class="wrapper">

    <!-- Navbar -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">

        <ul class="navbar-nav">

            <li class="nav-item">
                <a class="nav-link"
                   data-widget="pushmenu"
                   href="#"
                   role="button">
                    <i class="fas fa-bars"></i>
                </a>
            </li>

            <li class="nav-item d-none d-sm-inline-block">
                <a href="index.php" class="nav-link">
                    Home
                </a>
            </li>

        </ul>

    </nav>
    <!-- /.navbar -->


    <!-- Sidebar -->
    <aside class="main-sidebar sidebar-dark-primary elevation-4">

        <?php include 'sidebar.php'; ?>

    </aside>
    <!-- /.sidebar -->


    <!-- Content Wrapper -->
    <div class="content-wrapper">

        <!-- Notification -->
        <?php include_once __DIR__ . '/notification.php'; ?>


        <!-- Content Header -->
        <section class="content-header">

            <div class="container-fluid">

                <div class="row mb-2">

                    <div class="col-sm-6">

                        <h1>Detail Data Stock Opname</h1>

                    </div>

                    <div class="col-sm-6">

                        <ol class="breadcrumb float-sm-right">

                            <li class="breadcrumb-item">
                                <a href="index.php">Home</a>
                            </li>

                            <li class="breadcrumb-item">
                                Report
                            </li>

                            <li class="breadcrumb-item active">
                                Detail Data
                            </li>

                        </ol>

                    </div>

                </div>

            </div>

        </section>
        <!-- /.content-header -->


        <!-- Main Content -->
        <section class="content">

            <div class="container-fluid">

                <div class="row">

                    <div class="col-md-12">

                        <!-- Detail Card -->
                        <div class="card card-primary">

                            <div class="card-header">

                                <h3 class="card-title">
                                    Detail Data NCVS: <?= htmlspecialchars($ncvs, ENT_QUOTES, 'UTF-8'); ?>
                                </h3>

                            </div>

                            <div class="card-body">

                                <div class="row mb-3">

                                    <div class="col-md-6">

                                        <h5><strong>NCVS:</strong> <?= htmlspecialchars($ncvs, ENT_QUOTES, 'UTF-8'); ?></h5>
                                        <h6><strong>Area:</strong> <?= htmlspecialchars($area !== '' ? $area : 'Semua Area', ENT_QUOTES, 'UTF-8'); ?></h6>
                                        <h6><strong>Jenis Data:</strong> <?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></h6>

                                    </div>

                                    <div class="col-md-6 text-right">

                                        <a id="btnExportPdf"
                                           target="_blank"
                                           class="btn btn-info">

                                            <i class="fas fa-file-pdf mr-2"></i>
                                            Print PDF

                                        </a>

                                        <a id="btnExportCsv"
                                           class="btn btn-warning">

                                            <i class="fas fa-file-excel mr-2"></i>
                                            Print Excel

                                        </a>

                                    </div>

                                </div>


                                <!-- Table -->
                                <div class="table-responsive">

                                    <table id="example1"
                                           class="table table-bordered table-striped">

                                        <thead>

                                            <tr>
                                                <th>No</th>
                                                <th>NCVS</th>
                                                <th>Area</th>
                                                <th>Status Transaksi</th>
                                                <th>Style</th>
                                                <th>Kategori</th>
                                                <th>Status Set</th>
                                                <th>Size</th>
                                                <th>Qty</th>
                                            </tr>

                                        </thead>

                                        <tbody id="dataBody">

                                            <tr>
                                                <td colspan="9" class="text-center">
                                                    Loading data...
                                                </td>
                                            </tr>

                                        </tbody>

                                    </table>

                                </div>
                                <!-- /.table-responsive -->

                            </div>

                        </div>
                        <!-- /.card -->

                    </div>

                </div>

            </div>

        </section>
        <!-- /.content -->

    </div>
    <!-- /.content-wrapper -->


    <!-- Footer -->
    <footer class="main-footer">

        <?php include 'footer.php'; ?>

    </footer>


    <!-- Control Sidebar -->
    <aside class="control-sidebar control-sidebar-dark"></aside>

</div>
<!-- ./wrapper -->


<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>

<!-- Bootstrap -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>

<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>

<!-- AdminLTE -->
<script src="dist/js/adminlte.min.js"></script>

<!-- DataTables -->
<script src="plugins/datatables/jquery.dataTables.min.js"></script>

<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>

<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>

<script src="plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>


<!-- AJAX LOAD DATA -->
<script>
$(document).ready(function() {
    const ncvs = <?= json_encode($ncvs); ?>;
    const area = <?= json_encode($area); ?>;
    const status = <?= json_encode($status); ?>;
    const tbody = document.getElementById('dataBody');

    const params = new URLSearchParams({
        action: 'fetch',
        ncvs: ncvs,
        area: area,
        status: status
    });

    fetch('detail-data.php?' + params.toString())
        .then(response => {
            if (!response.ok) throw new Error('HTTP Error: ' + response.status);
            return response.json();
        })
        .then(data => {
            tbody.innerHTML = '';
            if (!Array.isArray(data) || data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">Tidak ada data ditemukan.</td></tr>';
                return;
            }

            data.forEach((r, index) => {
                const row = document.createElement('tr');
                const values = [
                    index + 1,
                    r.ncvs,
                    r.area,
                    r.status_transac,
                    r.style_name,
                    `${r.category ?? ''}.${r.style_name ?? ''}.${r.size ?? ''}`,
                    r.status_set,
                    r.size,
                    r.qty
                ];
                values.forEach(value => {
                    const td = document.createElement('td');
                    td.textContent = value ?? '';
                    row.appendChild(td);
                });
                tbody.appendChild(row);
            });

            $('#example1').DataTable({
                responsive: true,
                autoWidth: false,
                scrollX: true,
                pageLength: 25,
                lengthChange: true,
                ordering: true,
                searching: true,
                info: true,
                order: []
            });
        })
        .catch(error => {
            console.error('AJAX Error:', error);
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger">Gagal mengambil data. Periksa koneksi database atau query.</td></tr>';
        });

    const exportParams = new URLSearchParams({ ncvs: ncvs, area: area, status: status });
    document.getElementById('btnExportPdf').href = 'export_pdf.php?' + exportParams.toString();
    document.getElementById('btnExportCsv').href = 'export_csv.php?' + exportParams.toString();
});
</script>


<!-- Notification -->
<script>

document.addEventListener('DOMContentLoaded', function() {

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

        toast.classList.add("hide");

        setTimeout(() => toast.remove(), 400);

    }, duration);

});

</script>


</body>
</html>
