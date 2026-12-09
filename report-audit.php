<?php
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';
checkAuth();

// AJAX endpoint: khusus hasil audit (Final_SO).
// Filter NCVS dan Area opsional; tanpa keduanya tampilkan seluruh data Final_SO.
if (isset($_GET['action']) && $_GET['action'] === 'search') {
    header('Content-Type: application/json; charset=utf-8');

    $ncvs = trim((string)($_GET['ncvs'] ?? ''));
    $areaRaw = trim((string)($_GET['area'] ?? ''));

    if ($ncvs !== '' && !preg_match('/^\d{3}$/', $ncvs)) {
        http_response_code(400);
        echo json_encode(['error' => 'Filter NCVS tidak valid.']);
        exit;
    }

    $allowedNcvs = ['101','102','103','104','105','106','107','108','109','110','111','112','113','114','115','116',
                    '201','202','203','204','205','206','207','208','209'];
    if ($ncvs !== '' && !in_array($ncvs, $allowedNcvs, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'NCVS tidak tersedia.']);
        exit;
    }

    $allowedAreas = ['Area-SM1','Area-SM2','Area-Lasting','Area-Cementing','Area-Finishing','Area-CTPAT'];
    $areaValues = [];
    if ($areaRaw !== '') {
        $areaValues = array_values(array_unique(array_filter(array_map('trim', explode(',', $areaRaw)), function($v) { return $v !== ''; })));
        foreach ($areaValues as $value) {
            if (!in_array($value, $allowedAreas, true)) {
                http_response_code(400);
                echo json_encode(['error' => 'Filter Area tidak valid.']);
                exit;
            }
        }
    }

    // Ambil Stock Awal dan Final Audit untuk dibandingkan berdasarkan identitas item.
    $conditions = ["LOWER(TRIM(status_transac)) IN ('for_validation', 'final_so')"];
    if ($ncvs !== '') {
        $conditions[] = "ncvs = '" . mysqli_real_escape_string($conn, $ncvs) . "'";
    }
    if (!empty($areaValues)) {
        $quotedAreas = array_map(function($value) use ($conn) {
            return "'" . mysqli_real_escape_string($conn, $value) . "'";
        }, $areaValues);
        $conditions[] = 'area IN (' . implode(',', $quotedAreas) . ')';
    }

    $sql = "SELECT ncvs, area, style_name, category, status_set, size, qty, status_transac, last_update
            FROM tbl_transac
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY CAST(ncvs AS UNSIGNED) ASC,
                     FIELD(area, 'Area-SM1','Area-SM2','Area-Lasting','Area-Cementing','Area-Finishing','Area-CTPAT'),
                     style_name ASC, category ASC, size ASC, last_update DESC";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Query perbandingan hasil audit gagal dijalankan.']);
        exit;
    }

    // Samakan kapitalisasi dan spasi berulang, mengikuti aturan matching dashboard.
    $normalize = function($value) {
        $value = preg_replace('/\\s+/u', ' ', trim((string)$value));
        return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
    };

    $items = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $identity = [
            (string)(int)$row['ncvs'],
            $normalize($row['area']),
            $normalize($row['style_name']),
            $normalize($row['category']),
            $normalize($row['status_set']),
            $normalize($row['size'])
        ];
        $key = json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!isset($items[$key])) {
            $items[$key] = [
                'ncvs' => $row['ncvs'], 'area' => $row['area'],
                'style_name' => $row['style_name'], 'category' => $row['category'],
                'status_set' => $row['status_set'], 'size' => $row['size'],
                'qty_stock' => 0, 'qty_audit' => 0
            ];
        }
        $qty = (float)$row['qty'];
        $statusKey = strtolower(trim((string)$row['status_transac']));
        if ($statusKey === 'for_validation') {
            $items[$key]['qty_stock'] += $qty;
        } elseif ($statusKey === 'final_so') {
            $items[$key]['qty_audit'] += $qty;
        }
    }

    $rows = [];
    $totals = ['stock' => 0, 'audit' => 0, 'match' => 0, 'unmatched_stock' => 0, 'unmatched_audit' => 0];
    foreach ($items as $item) {
        $item['qty_match'] = min($item['qty_stock'], $item['qty_audit']);
        $item['unmatched_stock'] = max(0, $item['qty_stock'] - $item['qty_audit']);
        $item['unmatched_audit'] = max(0, $item['qty_audit'] - $item['qty_stock']);
        $item['comparison_status'] = ($item['unmatched_stock'] == 0 && $item['unmatched_audit'] == 0)
            ? 'Match'
            : (($item['qty_stock'] > 0 && $item['qty_audit'] > 0) ? 'Qty Berbeda' : ($item['qty_stock'] > 0 ? 'Hanya Stock Awal' : 'Hanya Final Audit'));
        $totals['stock'] += $item['qty_stock'];
        $totals['audit'] += $item['qty_audit'];
        $totals['match'] += $item['qty_match'];
        $totals['unmatched_stock'] += $item['unmatched_stock'];
        $totals['unmatched_audit'] += $item['unmatched_audit'];
        $rows[] = $item;
    }

    echo json_encode(['rows' => $rows, 'totals' => $totals]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Stock Opname | Report Hasil Audit</title>

  <!-- Favicon -->
  <link rel="icon" type="image/png" href="dist/img/logo-stock.png">

  <!-- Google Font: Source Sans Pro -->
  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
  <!-- Font Awesome -->
  <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
  <!-- daterange picker -->
  <link rel="stylesheet" href="plugins/daterangepicker/daterangepicker.css">
  <!-- iCheck for checkboxes and radio inputs -->
  <link rel="stylesheet" href="plugins/icheck-bootstrap/icheck-bootstrap.min.css">
  <!-- Bootstrap Color Picker -->
  <link rel="stylesheet" href="plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css">
  <!-- Tempusdominus Bootstrap 4 -->
  <link rel="stylesheet" href="plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
  <!-- Select2 -->
  <link rel="stylesheet" href="plugins/select2/css/select2.min.css">
  <link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
  <!-- Bootstrap4 Duallistbox -->
  <link rel="stylesheet" href="plugins/bootstrap4-duallistbox/bootstrap-duallistbox.min.css">
  <!-- BS Stepper -->
  <link rel="stylesheet" href="plugins/bs-stepper/css/bs-stepper.min.css">
  <!-- dropzonejs -->
  <link rel="stylesheet" href="plugins/dropzone/min/dropzone.min.css">
  <!-- Theme style -->
  <link rel="stylesheet" href="dist/css/adminlte.min.css">
  <!-- DataTables -->
  <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
  <!-- <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css"> -->
  <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">

  <style>
    /* PAKSA HEADER & BODY UKURAN SAMA */
    .dataTables_scrollHeadInner,
    .dataTables_scrollHeadInner table,
    .dataTables_scrollBody table {
        width: 100% !important;
    }

    /* HILANGKAN SCROLL GANDA */
    .dataTables_scrollBody {
        overflow-x: auto !important;
        overflow-y: auto !important;
    }

    /* HEADER LEBIH STABIL */
    .dataTables_scrollHead {
        overflow: hidden !important;
    }

    /* JANGAN BIARKAN KOLOM PECALAH */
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
    <!-- Left navbar links -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
      </li>
      <li class="nav-item d-none d-sm-inline-block">
        <a href="index.php" class="nav-link">Home</a>
      </li>
    </ul>
  </nav>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  <aside class="main-sidebar sidebar-dark-primary elevation-4">
    <?php
    include 'sidebar.php';
    ?>
  </aside>

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Notification -->
    <?php include_once __DIR__ . '/notification.php'; ?>
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report Hasil Audit (Final SO)</h1>
          </div>
          <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
              <li class="breadcrumb-item"><a href="index.php">Home</a></li>
              <li class="breadcrumb-item">Report</li>
              <li class="breadcrumb-item active">Report Hasil Audit</li>
            </ol>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">
      <div class="container-fluid">
        <div class="row">
          <!-- left column -->
          <div class="col-md-12">
            <!-- Form Stock Opname elements -->
            <div class="card card-primary">

              <!-- /.card-header -->
              <!-- form start -->
              <form id="formSearch">
                <div class="card-body">
                  <div class="row">
                    <div class="col-md-6">
                      <div class="form-group mb-md-0">
                        <label for="ncvs">NCVS <small class="text-muted font-weight-normal">(Opsional)</small></label>
                        <select class="form-control select2" name="ncvs" id="ncvs" style="width:100%;">
                          <option value="">Semua NCVS</option>
                          <option value="101">101</option>
                          <option value="102">102</option>
                          <option value="103">103</option>
                          <option value="104">104</option>
                          <option value="105">105</option>
                          <option value="106">106</option>
                          <option value="107">107</option>
                          <option value="108">108</option>
                          <option value="109">109</option>
                          <option value="110">110</option>
                          <option value="111">111</option>
                          <option value="112">112</option>
                          <option value="113">113</option>
                          <option value="114">114</option>
                          <option value="115">115</option>
                          <option value="116">116</option>
                          <option value="201">201</option>
                          <option value="202">202</option>
                          <option value="203">203</option>
                          <option value="204">204</option>
                          <option value="205">205</option>
                          <option value="206">206</option>
                          <option value="207">207</option>
                          <option value="208">208</option>
                          <option value="209">209</option>
                          
                        </select>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="form-group mb-0">
                        <label for="area">Area <small class="text-muted font-weight-normal">(Opsional)</small></label>
                        <select class="form-control select2" name="area" id="area" style="width:100%;">
                          <option value="">Semua Area</option>
                          <option value="Area-SM1">Supermarket-1</option>
                          <option value="Area-SM2">Supermarket-2</option>
                          <option value="Area-Lasting,Area-Cementing,Area-Finishing,Area-CTPAT">Assembly (4 Area)</option>
                          <option value="Area-Lasting">Area-Lasting</option>
                          <option value="Area-Cementing">Area-Cementing</option>
                          <option value="Area-Finishing">Area-Finishing</option>
                          <option value="Area-CTPAT">Area-CTPAT</option>
                        </select>
                      </div>
                    </div>
                  </div>
                  <small class="form-text text-muted mt-2">Pilih NCVS, Area, keduanya, atau biarkan keduanya kosong untuk menampilkan seluruh hasil audit.</small>
                </div>
                <div class="card-footer d-flex flex-wrap">
                  <button type="submit" class="btn btn-primary mr-2"><i class="fas fa-search mr-1"></i> Tampilkan Data</button>
                  <button type="button" id="btnReset" class="btn btn-default"><i class="fas fa-undo mr-1"></i> Reset Filter</button>
                </div>
              </form>
            </div>
            <!-- /.card -->

            <div class="card">
              <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Perbandingan Stock Awal vs Final Audit</h3>

              </div>
              <!-- /.card-header -->
              <div class="card-body" id="tabelHasil">
                <div id="comparisonSummary" class="row mb-3" style="display:none;">
                  <div class="col-md col-6 mb-2"><div class="small-box bg-light border mb-0"><div class="inner"><p>Qty Stock Awal</p><h4 id="sumStock">0</h4></div></div></div>
                  <div class="col-md col-6 mb-2"><div class="small-box bg-light border mb-0"><div class="inner"><p>Qty Final Audit</p><h4 id="sumAudit">0</h4></div></div></div>
                  <div class="col-md col-6 mb-2"><div class="small-box bg-light border mb-0"><div class="inner"><p>Qty Match</p><h4 id="sumMatch">0</h4></div></div></div>
                  <div class="col-md col-6 mb-2"><div class="small-box bg-light border mb-0"><div class="inner"><p>Belum Match Stock Awal</p><h4 id="sumUnmatchedStock">0</h4></div></div></div>
                  <div class="col-md col-6 mb-2"><div class="small-box bg-light border mb-0"><div class="inner"><p>Selisih Final Audit</p><h4 id="sumUnmatchedAudit">0</h4></div></div></div>
                </div>
                <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Filter status komparasi">
                  <button type="button" class="btn btn-primary active" id="filterAll">Semua</button>
                  <button type="button" class="btn btn-outline-success" id="filterMatched">Qty Match</button>
                  <button type="button" class="btn btn-outline-warning" id="filterUnmatched">Belum Match</button>
                </div>
                <table id="example1" class="table table-bordered table-striped">
                  <thead>
                  <tr>
                    <th>No</th>
                    <th>NCVS</th>
                    <th>Area</th>
                    <th>Style</th>
                    <th>Kategori</th>
                    <th>Status Set</th>
                    <th>Size</th>
                    <th>Qty Awal</th>
                    <th>Qty Audit</th>
                    <th>Qty Match</th>
                    <th>Belum Match Awal</th>
                    <th>Selisih Audit</th>
                    <th>Status Perbandingan</th>
                  </tr>
                  </thead>
                    <tbody id="dataBody">
                        <tr>
                            <td colspan="13" class="text-center py-3 text-muted">
                                Silakan pilih filter (opsional), lalu klik Tampilkan Data.
                            </td>
                        </tr>
                    </tbody>
                </table>
              </div>
              <!-- /.card-body -->
            </div>
          </div>
        </div>
        <!-- /.row -->
      </div><!-- /.container-fluid -->
    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
  <!-- /.content-wrapper -->
  <footer class="main-footer">
    <?php
    include 'footer.php';
    ?>
  </footer>

  <!-- Control Sidebar -->
  <aside class="control-sidebar control-sidebar-dark">
    <!-- Control sidebar content goes here -->
  </aside>
  <!-- /.control-sidebar -->
</div>
<!-- ./wrapper -->

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- bs-custom-file-input -->
<script src="plugins/bs-custom-file-input/bs-custom-file-input.min.js"></script>
<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>
<!-- AdminLTE for demo purposes -->
<!-- <script src="dist/js/demo.js"></script> -->

<!-- DataTables  & Plugins -->
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<!-- <script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script> -->
<script src="plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.bootstrap4.min.js"></script>
<script src="plugins/jszip/jszip.min.js"></script>
<script src="plugins/pdfmake/pdfmake.min.js"></script>
<script src="plugins/pdfmake/vfs_fonts.js"></script>
<script src="plugins/datatables-buttons/js/buttons.php5.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.print.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.colVis.min.js"></script>

<!-- DataTables Buttons HTML5 export -->
<script src="plugins/datatables-buttons/js/buttons.html5.min.js"></script>

<script>
let auditTable = null;
let comparisonRows = [];
let comparisonFilter = 'all';

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, function(ch) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];
    });
}
function fmtQty(value) {
    return Number(value || 0).toLocaleString('id-ID', {maximumFractionDigits: 2});
}
function showMessage(message, className = 'text-muted') {
    document.getElementById('dataBody').innerHTML =
        `<tr><td colspan="13" class="text-center py-4 ${className}">${escapeHtml(message)}</td></tr>`;
    document.getElementById('comparisonSummary').style.display = 'none';
}
function rowIsMatched(row) {
    return Number(row.unmatched_stock) === 0 && Number(row.unmatched_audit) === 0;
}
function renderComparisonTable() {
    if (auditTable) { auditTable.destroy(); auditTable = null; }
    const filtered = comparisonRows.filter(row => {
        if (comparisonFilter === 'matched') return rowIsMatched(row) && Number(row.qty_match) > 0;
        if (comparisonFilter === 'unmatched') return !rowIsMatched(row);
        return true;
    });
    if (!filtered.length) {
        showMessage('Tidak ada item untuk kategori perbandingan ini.');
        return;
    }
    document.getElementById('comparisonSummary').style.display = '';
    let html = '';
    filtered.forEach((row, index) => {
        const statusClass = row.comparison_status === 'Match' ? 'success' : 'warning';
        html += `<tr>
            <td>${index + 1}</td><td>${escapeHtml(row.ncvs)}</td><td>${escapeHtml(row.area)}</td>
            <td>${escapeHtml(row.style_name)}</td><td>${escapeHtml(row.category)}</td>
            <td>${escapeHtml(row.status_set)}</td><td>${escapeHtml(row.size)}</td>
            <td class="text-right">${fmtQty(row.qty_stock)}</td><td class="text-right">${fmtQty(row.qty_audit)}</td>
            <td class="text-right font-weight-bold">${fmtQty(row.qty_match)}</td>
            <td class="text-right">${fmtQty(row.unmatched_stock)}</td><td class="text-right">${fmtQty(row.unmatched_audit)}</td>
            <td><span class="badge badge-${statusClass}">${escapeHtml(row.comparison_status)}</span></td>
        </tr>`;
    });
    document.getElementById('dataBody').innerHTML = html;
    auditTable = $('#example1').DataTable({
        responsive: false, autoWidth: false, scrollX: true, pageLength: 25,
        lengthChange: true, ordering: true, searching: true, info: true, order: [],
        dom: "<'row'<'col-md-6'B><'col-md-6'f>>" + "<'row'<'col-sm-12'tr>>" + "<'row'<'col-md-5'i><'col-md-7'p>>",
        buttons: [
            {extend:'excelHtml5', text:'<i class="fas fa-file-excel mr-1"></i> Excel', className:'btn btn-success btn-sm', title:'Perbandingan Stock Awal vs Final Audit'},
            {extend:'pdfHtml5', text:'<i class="fas fa-file-pdf mr-1"></i> PDF', className:'btn btn-danger btn-sm', title:'Perbandingan Stock Awal vs Final Audit', orientation:'landscape', pageSize:'A3'},
            {extend:'print', text:'<i class="fas fa-print mr-1"></i> Print', className:'btn btn-secondary btn-sm', title:'Perbandingan Stock Awal vs Final Audit'}
        ],
        language: {search:'Cari:', lengthMenu:'Tampilkan _MENU_ data', info:'Menampilkan _START_–_END_ dari _TOTAL_ data', infoEmpty:'Tidak ada data', zeroRecords:'Data tidak ditemukan', paginate:{first:'Awal',last:'Akhir',next:'Berikutnya',previous:'Sebelumnya'}}
    });
}

document.getElementById('formSearch').addEventListener('submit', async function(event) {
    event.preventDefault();
    const ncvs = document.getElementById('ncvs').value;
    const area = document.getElementById('area').value;
    showMessage('Sedang mengambil data perbandingan...', 'text-primary');
    const params = new URLSearchParams({action:'search'});
    if (ncvs) params.set('ncvs', ncvs);
    if (area) params.set('area', area);
    try {
        const response = await fetch('report-audit.php?' + params.toString(), {headers:{'Accept':'application/json'}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Gagal mengambil data.');
        comparisonRows = Array.isArray(result.rows) ? result.rows : [];
        const totals = result.totals || {};
        document.getElementById('sumStock').textContent = fmtQty(totals.stock);
        document.getElementById('sumAudit').textContent = fmtQty(totals.audit);
        document.getElementById('sumMatch').textContent = fmtQty(totals.match);
        document.getElementById('sumUnmatchedStock').textContent = fmtQty(totals.unmatched_stock);
        document.getElementById('sumUnmatchedAudit').textContent = fmtQty(totals.unmatched_audit);
        if (!comparisonRows.length) { showMessage('Tidak ada data Stock Awal maupun Final Audit untuk filter yang dipilih.'); return; }
        comparisonFilter = 'all';
        setFilterButtons();
        renderComparisonTable();
    } catch (error) {
        console.error(error);
        showMessage(error.message || 'Terjadi kesalahan saat mengambil data.', 'text-danger');
    }
});
function setFilterButtons() {
    const configs = [
        ['filterAll','all','btn-primary','btn-outline-primary'],
        ['filterMatched','matched','btn-success','btn-outline-success'],
        ['filterUnmatched','unmatched','btn-warning','btn-outline-warning']
    ];
    configs.forEach(([id,key,activeClass,inactiveClass]) => {
        const button = document.getElementById(id);
        button.className = 'btn ' + (comparisonFilter === key ? activeClass : inactiveClass);
    });
}
document.getElementById('filterAll').addEventListener('click', () => { comparisonFilter='all'; setFilterButtons(); renderComparisonTable(); });
document.getElementById('filterMatched').addEventListener('click', () => { comparisonFilter='matched'; setFilterButtons(); renderComparisonTable(); });
document.getElementById('filterUnmatched').addEventListener('click', () => { comparisonFilter='unmatched'; setFilterButtons(); renderComparisonTable(); });
document.getElementById('btnReset').addEventListener('click', function() {
    $('#ncvs').val('').trigger('change'); $('#area').val('').trigger('change');
    comparisonRows = []; if (auditTable) { auditTable.destroy(); auditTable = null; }
    showMessage('Filter direset. Klik Tampilkan Data untuk memuat perbandingan.');
});
$(function() { $('.select2').select2({theme:'bootstrap4', allowClear:true}); });
</script>
</body>
</html>
