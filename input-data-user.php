<?php
// Koneksi database dan data Master User
require_once __DIR__ . '/function.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$users = mysqli_query($conn, "SELECT * FROM `tbl_user`");
$importPreview = $_SESSION['user_import_preview'] ?? [];
$importErrors = $_SESSION['user_import_errors'] ?? [];
$importToken = $_SESSION['user_import_token'] ?? '';
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Stock Opname | Form-Input</title>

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

<body class="hold-transition sidebar-mini layout-fixed">

<div class="wrapper">
  <!-- Notification -->
  <?php include_once __DIR__ . '/notification.php'; ?>
  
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
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Master User</h1>
          </div>
          <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
              <li class="breadcrumb-item"><a href="index.php">Home</a></li>
              <li class="breadcrumb-item">Input Data</li>
              <li class="breadcrumb-item active">Master User</li>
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
            <!-- IMPORT EXCEL MASTER USER -->
            <div class="card card-success">
              <div class="card-header">
                <h3 class="card-title"><i class="fas fa-file-excel mr-1"></i> Import Master User dari Excel</h3>
              </div>
              <form action="import-user.php" method="POST" enctype="multipart/form-data">
                <div class="card-body">
                  <div class="form-group">
                    <label>File Excel (.xlsx)</label>
                    <div class="custom-file">
                      <input type="file" class="custom-file-input" id="file_user" name="file_user" accept=".xlsx" required>
                      <label class="custom-file-label" for="file_user">Pilih file Excel</label>
                    </div>
                    <small class="form-text text-muted">Maksimal 5 MB. Kolom wajib: username, nik_user, name_ncvs, authorize.</small>
                  </div>
                  <div class="form-group mb-0">
                    <label>Updated By</label>
                    <input type="text" class="form-control" name="updated_by" value="Agung" required>
                  </div>
                </div>
                <div class="card-footer">
                  <button type="submit" name="preview_users" class="btn btn-success"><i class="fas fa-upload mr-1"></i> Upload & Preview</button>
                  <a href="template/template-master-user.xlsx" class="btn btn-default"><i class="fas fa-download mr-1"></i> Download Template</a>
                </div>
              </form>
            </div>

            <?php if (isset($_GET['import_preview']) && $importToken !== ''): ?>
            <div class="card card-info">
              <div class="card-header"><h3 class="card-title">Preview Hasil Import</h3></div>
              <div class="card-body">
                <div class="alert alert-info">Periksa data sebelum disimpan. Password seluruh user baru akan menggunakan <b>123456</b>.</div>
                <p><b>Data valid:</b> <?= count($importPreview); ?> &nbsp; | &nbsp; <b>Data bermasalah:</b> <?= count($importErrors); ?></p>
                <?php if ($importPreview): ?>
                <div class="table-responsive">
                  <table class="table table-bordered table-sm">
                    <thead><tr><th>No</th><th>Username</th><th>NIK</th><th>NCVS</th><th>Authorize</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($importPreview as $i => $row): ?>
                      <tr><td><?= $i + 1; ?></td><td><?= htmlspecialchars($row['username']); ?></td><td><?= htmlspecialchars($row['nik_user']); ?></td><td><?= htmlspecialchars($row['name_ncvs']); ?></td><td><?= htmlspecialchars($row['authorize']); ?></td><td><span class="badge badge-success">Valid</span></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <?php endif; ?>
                <?php if ($importErrors): ?>
                <h5 class="mt-3 text-danger">Baris yang tidak dapat diimport</h5>
                <div class="table-responsive">
                  <table class="table table-bordered table-sm">
                    <thead><tr><th>Baris Excel</th><th>Username</th><th>NIK</th><th>Keterangan</th></tr></thead>
                    <tbody>
                    <?php foreach ($importErrors as $error): ?>
                      <tr><td><?= (int)$error['row']; ?></td><td><?= htmlspecialchars($error['username']); ?></td><td><?= htmlspecialchars($error['nik_user']); ?></td><td><?= htmlspecialchars($error['reason']); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <?php endif; ?>
              </div>
              <div class="card-footer">
                <?php if ($importPreview): ?>
                <form action="import-user.php" method="POST" class="d-inline">
                  <input type="hidden" name="import_token" value="<?= htmlspecialchars($importToken, ENT_QUOTES); ?>">
                  <button type="submit" name="submit_import_users" class="btn btn-primary" onclick="return confirm('Simpan <?= count($importPreview); ?> user valid ke database?')"><i class="fas fa-save mr-1"></i> Submit Data Valid</button>
                </form>
                <?php endif; ?>
                <a href="input-data-user.php" class="btn btn-default">Batal / Reset Preview</a>
              </div>
            </div>
            <?php endif; ?>

            <!-- Form input manual (tetap dipertahankan) -->
            <div class="card card-primary">
              <div class="card-header">
                <h3 class="card-title">Input Master User Manual</h3>
              </div>
              <!-- /.card-header -->
              <!-- form start -->
              <form action="function.php" method="POST">
                <div class="card-body">
                    <!-- <input type="text" name="username" hidden   value="<?php echo $_GET['username']; ?>"> -->
                     <input type="text" name="updated_by" hidden   value="Agung">
                     <input type="text" name="password" hidden   value="123456">

                    <div class="form-group">
                      <label>Username</label>
                      <input type="text" class="form-control" name="username" placeholder="Masukkan Username">
                    </div>

                    <div class="form-group">
                      <label>Nik</label>
                      <input type="text" class="form-control" name="nik_user" placeholder="Masukkan Nik">
                    </div>

                    <div class="form-group">

                      <label>NCVS</label>
                      <select class="form-control select2" style="width: 100%;" name="name_ncvs"> 
                        <option selected="selected" value="">NCVS</option>
                        <option value="101">101</option>
                        <option value="102">102</option>
                        <option value="103">103</option>
                        <option value="104">104</option>
                        <option value="105">105</option>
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
                      </select>
                    </div>

                    <div class="form-group">
                        <label>Authorize</label>
                        <select class="form-control select2" style="width: 100%;" name="authorize">
                          <option selected="selected" value="">Authorize</option>
                          <option value="Admin">Admin</option>
                          <option value="User">User</option>
                        </select>
                    </div>                    

                  <!-- <div class="form-group">
                    <label for="exampleInputPassword1">Password</label>
                    <input type="password" class="form-control" id="exampleInputPassword1" placeholder="Password">
                  </div> -->
                </div>
                <!-- /.card-body -->
                
                <div class="card-footer">
                  <button type="submit" name="submit-user" class="btn btn-primary">Submit</button>
                </div>
              </form>
            </div>
            <!-- /.card -->

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Data Master User</h3>
                </div>
                <div class="card-body">

                    <!-- ✅ HILANGKAN table-responsive -->
                    <table id="example1" class="table table-bordered table-striped" style="width:100%">
                    <thead>
                    <tr>
                        <th>No</th>
                        <th>Style</th>
                        <th>Nik</th>
                        <th>NCVS</th>
                        <th>Authorize</th>
                        <th>Last Update</th>
                    </tr>
                    </thead>
                    <tbody>
                      <?php $no = 1; ?>
                      <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= $no++; ?></td>
                        <td><?= htmlspecialchars($user['username']); ?></td>
                        <td><?= htmlspecialchars($user['nik_user']); ?></td>
                        <td><?= htmlspecialchars($user['name_ncvs']); ?></td>
                        <td><?= htmlspecialchars($user['authorize']); ?></td>
                        <td><?= htmlspecialchars($user['last_update']); ?></td>
                    </tr>
                      <?php endforeach; ?>                   
                    </tbody>
                    </table>

                </div>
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


<!-- Notification -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toast = document.getElementById("liveToast");
    if (!toast) return;

    const progress = toast.querySelector(".toast-progress-bar");
    const duration = 3000; // 3 detik

    progress.style.animationDuration = duration + "ms";

    // Close manual
    toast.querySelector('.close').onclick = () => {
        toast.classList.add("hide");
        setTimeout(() => toast.remove(), 400);
    };

    // Auto close
    setTimeout(() => {
        toast.classList.add("hide");
        setTimeout(() => toast.remove(), 400);
    }, duration);
});
</script>


<!-- Page specific script -->
<script>
//Initialize Select2 Elements
    $('.select2').select2();

    // Tampilkan nama file yang dipilih
    $('#file_user').on('change', function () {
      var fileName = this.files && this.files.length ? this.files[0].name : 'Pilih file Excel';
      $(this).next('.custom-file-label').text(fileName);
    });

    //Initialize Select2 Elements
    $('.select2bs4').select2({
      theme: 'bootstrap4'
    })

</script>

<!-- Data_table -->
<script>
$(function () {

  var table = $("#example1").DataTable({
    scrollX: true,
    scrollCollapse: true,
    responsive: false,
    autoWidth: true,          // ✅ HIDUPKAN auto width
    fixedHeader: false,
    lengthChange: false,
    buttons: ["copy", "csv", "excel", "pdf"] // Print & Colvis sudah dihilangkan
  });

  table.buttons().container().appendTo('#example1_wrapper .col-md-6:eq(0)');

  table.columns.adjust().draw();

});
</script>

</body>
</html>
