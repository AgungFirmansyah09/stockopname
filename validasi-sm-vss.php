<?php

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

// mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// echo "DEBUG 1: PHP BERJALAN<br>";

// require_once 'function.php';

// echo "DEBUG 2: FUNCTION BERHASIL<br>";

// require_once 'auth.php';

// echo "DEBUG 3: AUTH BERHASIL<br>";

// checkAuth();

// echo "DEBUG 4: AUTH CHECK BERHASIL<br>";

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';
checkAuth();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Username contoh: 101SM-1 atau 101SM-2
$nik_user = trim($_SESSION['nik_user'] ?? '');
if (!preg_match('/^(\d+)SM-([12])$/i', $nik_user, $match)) {
    http_response_code(403);
    exit('Akses ditolak. Nik User harus mengikuti format NCVS-SM-1 atau NCVS-SM-2, contoh 101SM-1.');
}

$ncvsLogin = $match[1];
$lineLogin = $match[2];
$areaLogin = 'Area-SM' . $lineLogin;
$flash = '';
$flashType = 'success';

if (empty($_SESSION['csrf_sm_vss'])) {
    $_SESSION['csrf_sm_vss'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_sm_vss'];

// Semua update/delete dibatasi pada NCVS dan area milik username login.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrf, $postedToken)) {
        $flash = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $flashType = 'danger';
    } else {
        $id = filter_var($_POST['id_transac'] ?? null, FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';

        if (!$id || !in_array($action, ['update', 'delete'], true)) {
            $flash = 'Data atau aksi tidak valid.';
            $flashType = 'danger';
        } else {
            // Pastikan record memang milik line user yang sedang login.
            $stmtOwn = mysqli_prepare($conn, "SELECT id_transac FROM tbl_transac WHERE id_transac = ? AND ncvs = ? AND area = ? AND status_transac = 'For_Validation' LIMIT 1");
            mysqli_stmt_bind_param($stmtOwn, 'iss', $id, $ncvsLogin, $areaLogin);
            mysqli_stmt_execute($stmtOwn);
            $ownResult = mysqli_stmt_get_result($stmtOwn);
            $isOwned = mysqli_fetch_assoc($ownResult);
            mysqli_stmt_close($stmtOwn);

            if (!$isOwned) {
                $flash = 'Data tidak ditemukan atau bukan milik line Anda.';
                $flashType = 'danger';
            } elseif ($action === 'delete') {
                $stmt = mysqli_prepare($conn, "DELETE FROM tbl_transac WHERE id_transac = ? AND ncvs = ? AND area = ? AND status_transac = 'For_Validation'");
                mysqli_stmt_bind_param($stmt, 'iss', $id, $ncvsLogin, $areaLogin);
                if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
                    $flash = 'Data berhasil dihapus.';
                } else {
                    $flash = 'Data gagal dihapus.';
                    $flashType = 'danger';
                }
                mysqli_stmt_close($stmt);
            } else {
                $style = trim($_POST['style_name'] ?? '');
                $size = trim($_POST['size'] ?? '');
                $qty = trim($_POST['qty'] ?? '');

                $allowedSizes = ['001','01T','002','02T','003','03T','004','04T','005','05T','006','06T','007','07T','008','08T','009','09T','010','10T','011','11T','012','12T','013','13T','014','14T','015','016'];
                if ($style === '' || !in_array($size, $allowedSizes, true) || $qty === '' || !is_numeric($qty) || (float)$qty < 0) {
                    $flash = 'Periksa kembali Style, Size, dan Qty.';
                    $flashType = 'danger';
                } else {
                    date_default_timezone_set('Asia/Jakarta');
                    $updatedBy = $_SESSION['nik_user'] ?? '';
                    $lastUpdate = date('Y-m-d H:i:s');
                    $stmt = mysqli_prepare($conn, "UPDATE tbl_transac SET style_name = ?, size = ?, qty = ?, updated_by = ?, last_update = ? WHERE id_transac = ? AND ncvs = ? AND area = ? AND status_transac = 'For_Validation'");
                    mysqli_stmt_bind_param($stmt, 'sssssiss', $style, $size, $qty, $updatedBy, $lastUpdate, $id, $ncvsLogin, $areaLogin);
                    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) >= 0) {
                        $flash = 'Perubahan data berhasil disimpan.';
                    } else {
                        $flash = 'Data gagal diperbarui.';
                        $flashType = 'danger';
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }
}

// Hanya menampilkan data For_Validation pada line yang sesuai username login.
$stmtData = mysqli_prepare($conn, "SELECT * FROM tbl_transac WHERE status_transac = 'For_Validation' AND ncvs = ? AND area = ? ORDER BY style_name ASC, size ASC, last_update DESC");
mysqli_stmt_bind_param($stmtData, 'ss', $ncvsLogin, $areaLogin);
mysqli_stmt_execute($stmtData);
$dataResult = mysqli_stmt_get_result($stmtData);

// Pilihan filter diambil langsung dari data transaksi milik line yang sedang login.
$stmtFilters = mysqli_prepare($conn, "SELECT DISTINCT style_name, size FROM tbl_transac WHERE status_transac = 'For_Validation' AND ncvs = ? AND area = ? ORDER BY style_name ASC, size ASC");
mysqli_stmt_bind_param($stmtFilters, 'ss', $ncvsLogin, $areaLogin);
mysqli_stmt_execute($stmtFilters);
$filterResult = mysqli_stmt_get_result($stmtFilters);
$filterStyles = [];
$filterSizes = [];
while ($filterRow = mysqli_fetch_assoc($filterResult)) {
    if ($filterRow['style_name'] !== '') $filterStyles[$filterRow['style_name']] = $filterRow['style_name'];
    if ($filterRow['size'] !== '') $filterSizes[$filterRow['size']] = $filterRow['size'];
}
mysqli_stmt_close($stmtFilters);
$sizes = ['001','01T','002','02T','003','03T','004','04T','005','05T','006','06T','007','07T','008','08T','009','09T','010','10T','011','11T','012','12T','013','13T','014','14T','015','016'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Validasi SM VSS</title>
  <link rel="icon" type="image/png" href="dist/img/logo-stock.png">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
  <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
  <link rel="stylesheet" href="dist/css/adminlte.min.css">
  <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
  <style>
    .table-responsive { width: 100%; overflow-x: auto; }
    /* Jaga lebar kolom agar tidak bertumpuk saat sidebar dibuka/tutup. */
    .table-responsive { width: 100%; overflow-x: auto; }
    #vssTable { width: 100% !important; min-width: 1120px; table-layout: auto; margin-bottom: 0; }
    #vssTable th, #vssTable td { white-space: nowrap; vertical-align: middle; padding: 6px; }
    #vssTable input, #vssTable select { display: block; width: 100%; min-width: 0; height: 34px; font-size: 13px; }
    #vssTable_wrapper, #vssTable_wrapper .dataTables_scroll { width: 100%; max-width: 100%; }
    #vssTable_wrapper .dataTables_scrollHeadInner,
    #vssTable_wrapper .dataTables_scrollHeadInner table,
    #vssTable_wrapper .dataTables_scrollBody table { width: 100% !important; }
    #vssTable_wrapper .dataTables_scrollBody { overflow-x: auto !important; }
    #vssTable .readonly-field { background: #f4f6f9; color: #495057; }
    #vssTable .style-field { min-width: 145px; }
    #vssTable .qty-field { min-width: 70px; }
    #vssTable th:nth-child(1) { width: 45px; }
    #vssTable th:nth-child(2) { width: 75px; }
    #vssTable th:nth-child(3) { width: 105px; }
    #vssTable th:nth-child(4) { width: 165px; }
    #vssTable th:nth-child(5) { width: 105px; }
    #vssTable th:nth-child(6) { width: 95px; }
    #vssTable th:nth-child(7) { width: 75px; }
    #vssTable th:nth-child(8) { width: 85px; }
    #vssTable th:nth-child(9) { width: 90px; }
    #vssTable .action-buttons { display: flex; gap: 4px; justify-content: center; }
    .vss-filter { min-width: 190px; }
    #vssTable tfoot th { background: #e9ecef; font-weight: 700; }
  </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">
  <nav class="main-header navbar navbar-expand navbar-white navbar-light">
    <ul class="navbar-nav">
      <li class="nav-item"><a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a></li>
      <li class="nav-item d-none d-sm-inline-block"><a href="index.php" class="nav-link">Home</a></li>
    </ul>
  </nav>
  <aside class="main-sidebar sidebar-dark-primary elevation-4"><?php include 'sidebar.php'; ?></aside>
  <div class="content-wrapper">
    <?php include_once __DIR__ . '/notification.php'; ?>
    <section class="content-header">
      <div class="container-fluid"><div class="row mb-2">
        <div class="col-sm-6"><h1>Validasi SM VSS</h1></div>
        <div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="index.php">Home</a></li><li class="breadcrumb-item active">Validasi SM VSS</li></ol></div>
      </div></div>
    </section>
    <section class="content"><div class="container-fluid">
      <?php if ($flash !== ''): ?><div class="alert alert-<?= htmlspecialchars($flashType) ?> alert-dismissible"><button type="button" class="close" data-dismiss="alert">&times;</button><?= htmlspecialchars($flash) ?></div><?php endif; ?>
      <div class="card card-primary">
        <div class="card-header"><h3 class="card-title">Data VSS Line Supermarket <?= htmlspecialchars($lineLogin) ?> - NCVS <?= htmlspecialchars($ncvsLogin) ?></h3></div>
        <div class="card-body">
          <p class="text-muted">Edit nilai langsung pada baris tabel, lalu tekan Update. NCVS dan Area ditampilkan sesuai hak akses username.</p>
          <div class="row mb-3">
            <div class="col-md-3 col-sm-6 mb-2">
              <label for="filterStyle">Filter Style</label>
              <select id="filterStyle" class="form-control form-control-sm vss-filter">
                <option value="">Semua Style</option>
                <?php foreach ($filterStyles as $filterStyle): ?>
                  <option value="<?= htmlspecialchars($filterStyle, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($filterStyle) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
              <label for="filterSize">Filter Size</label>
              <select id="filterSize" class="form-control form-control-sm vss-filter">
                <option value="">Semua Size</option>
                <?php foreach ($filterSizes as $filterSize): ?>
                  <option value="<?= htmlspecialchars($filterSize, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($filterSize) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2 col-sm-6 mb-2 d-flex align-items-end">
              <button type="button" id="resetVssFilter" class="btn btn-secondary btn-sm"><i class="fas fa-undo mr-1"></i>Reset Filter</button>
            </div>
          </div>
          <div class="table-responsive">
            <table id="vssTable" class="table table-bordered table-striped table-sm" style="width:100%">
              <thead><tr><th>No</th><th>NCVS</th><th>Area</th><th>Style</th><th>Category</th><th>Status Set</th><th>Size</th><th>Qty</th><th>Action</th></tr></thead>
              <tbody>
              <?php $no = 1; while ($row = mysqli_fetch_assoc($dataResult)): ?>
                <tr>
                    <?php $formId = 'vss-row-' . (int)$row['id_transac']; ?>
                    <td><?= $no++ ?></td>
                    <td><input class="form-control form-control-sm readonly-field" value="<?= htmlspecialchars($row['ncvs']) ?>" readonly></td>
                    <td><input class="form-control form-control-sm readonly-field" value="<?= htmlspecialchars($row['area']) ?>" readonly></td>
                    <td data-search="<?= htmlspecialchars($row['style_name'], ENT_QUOTES, 'UTF-8') ?>"><input form="<?= $formId ?>" class="form-control form-control-sm style-field" name="style_name" value="<?= htmlspecialchars($row['style_name']) ?>" required></td>
                    <td><input class="form-control form-control-sm readonly-field" value="<?= htmlspecialchars($row['category']) ?>" readonly></td>
                    <td><input class="form-control form-control-sm readonly-field" value="<?= htmlspecialchars($row['status_set']) ?>" readonly></td>
                    <td data-search="<?= htmlspecialchars($row['size'], ENT_QUOTES, 'UTF-8') ?>"><select form="<?= $formId ?>" class="form-control form-control-sm" name="size" required><?php foreach ($sizes as $size): ?><option value="<?= htmlspecialchars($size) ?>" <?= (string)$row['size'] === (string)$size ? 'selected' : '' ?>><?= htmlspecialchars($size) ?></option><?php endforeach; ?><?php if (!in_array((string)$row['size'], $sizes, true)): ?><option value="<?= htmlspecialchars($row['size']) ?>" selected><?= htmlspecialchars($row['size']) ?></option><?php endif; ?></select></td>
                    <td><input form="<?= $formId ?>" class="form-control form-control-sm qty-field" type="number" min="0" step="any" name="qty" value="<?= htmlspecialchars((string)$row['qty']) ?>" required></td>
                    <td>
                      <form id="<?= $formId ?>" method="post" action="validasi-sm-vss.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="id_transac" value="<?= (int)$row['id_transac'] ?>">
                        <div class="action-buttons">
                          <button class="btn btn-success btn-sm" type="submit" name="action" value="update" title="Update"><i class="fas fa-save"></i></button>
                          <button class="btn btn-danger btn-sm" type="submit" name="action" value="delete" title="Hapus" onclick="return confirm('Yakin ingin menghapus data ini?')"><i class="fas fa-trash"></i></button>
                        </div>
                      </form>
                    </td>
                </tr>
              <?php endwhile; ?>
              </tbody>
              <tfoot>
                <tr>
                  <th colspan="7" class="text-right">TOTAL QTY</th>
                  <th id="vssTotalQty">0</th>
                  <th></th>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </div></section>
  </div>
  <footer class="main-footer"><?php include 'footer.php'; ?></footer>
  <aside class="control-sidebar control-sidebar-dark"></aside>
</div>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="dist/js/adminlte.min.js"></script>
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script>
$(function () {
  var table = $('#vssTable').DataTable({
    scrollX: true,
    autoWidth: false,
    responsive: false,
    lengthChange: false,
    pageLength: 25,
    order: [[3, 'asc'], [6, 'asc']],
    columnDefs: [{ targets: [0, 8], orderable: false }],
    footerCallback: function () {
      var api = this.api();
      var total = 0;
      // Jumlahkan seluruh baris yang lolos filter Style, Size, dan Search,
      // bukan hanya baris pada halaman pagination yang sedang terlihat.
      api.rows({ search: 'applied' }).nodes().each(function (row) {
        var field = row.querySelector('input[name="qty"]');
        var value = field ? parseFloat(field.value) : 0;
        if (Number.isFinite(value)) total += value;
      });
      $('#vssTotalQty').text(total.toLocaleString('id-ID', { maximumFractionDigits: 2 }));
    }
  });

  // Filter menggunakan kolom Style (index 3) dan Size (index 6).
  $('#filterStyle').on('change', function () {
    table.column(3).search(this.value ? '^' + $.fn.dataTable.util.escapeRegex(this.value) + '$' : '', true, false).draw();
  });
  $('#filterSize').on('change', function () {
    table.column(6).search(this.value ? '^' + $.fn.dataTable.util.escapeRegex(this.value) + '$' : '', true, false).draw();
  });
  $('#resetVssFilter').on('click', function () {
    $('#filterStyle, #filterSize').val('');
    table.column(3).search('').column(6).search('').draw();
  });

  // Sesuaikan ulang lebar kolom setelah sidebar AdminLTE dibuka/disembunyikan.
  function adjustVssTable() {
    window.setTimeout(function () {
      table.columns.adjust().draw(false);
    }, 250);
  }
  $(window).on('resize', adjustVssTable);
  $(document).on('collapsed.lte.pushmenu shown.lte.pushmenu', adjustVssTable);
  adjustVssTable();
});
</script>
</body>
</html>
