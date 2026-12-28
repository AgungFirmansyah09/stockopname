
<?php
// =====================================================
// KONFIGURASI DAN AUTHENTICATION
// =====================================================
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

checkAuth();

date_default_timezone_set('Asia/Jakarta');

// =====================================================
// FUNGSI ESCAPE
// =====================================================
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// =====================================================
// IDENTITAS USER LOGIN
// =====================================================
$nik_user = trim($_SESSION['nik_user'] ?? '');

if (!preg_match('/^(\d+)SM-([12])$/i', $nik_user, $match)) {
    http_response_code(403);
    exit('Akses ditolak. Format NIK harus NCVS-SM-1 atau NCVS-SM-2.');
}

$ncvsLogin = $match[1];
$lineLogin = $match[2];
$areaLogin = 'Area-SM' . $lineLogin;
$updatedBy = $nik_user;

// =====================================================
// CSRF TOKEN
// =====================================================
if (empty($_SESSION['csrf_sm_vss'])) {
    $_SESSION['csrf_sm_vss'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_sm_vss'];

// =====================================================
// DAFTAR SIZE
// =====================================================
$sizes = [
    '001','01T','002','02T','003','03T','004','04T',
    '005','05T','006','06T','007','07T','008','08T',
    '009','09T','010','10T','011','11T','012','12T',
    '013','13T','014','14T','015','016'
];

// =====================================================
// PROSES POST
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $flash = '';
    $flashType = 'success';

    // =================================================
    // VALIDASI CSRF
    // =================================================
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf, $postedToken)) {

        $flash = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $flashType = 'danger';

    } else {

        $action = $_POST['action'] ?? '';

        // =============================================
        // 1. TAMBAH DATA MANUAL
        // =============================================
        if ($action === 'add') {

            $style = trim($_POST['style_name'] ?? '');
            $size  = trim($_POST['size'] ?? '');
            $qty   = trim($_POST['qty'] ?? '');

            if (
                $style === '' ||
                !in_array($size, $sizes, true) ||
                $qty === '' ||
                !is_numeric($qty) ||
                !is_finite((float)$qty) ||
                (float)$qty < 0
            ) {

                $flash = 'Periksa kembali Style, Size, dan Qty.';
                $flashType = 'danger';

            } else {

                // Pastikan style tersedia di master
                $stmtMaster = mysqli_prepare(
                    $conn,
                    "SELECT id_master_style
                     FROM tbl_master_style
                     WHERE name_style = ?
                     LIMIT 1"
                );

                if (!$stmtMaster) {

                    $flash = 'Gagal memeriksa master style.';
                    $flashType = 'danger';

                } else {

                    mysqli_stmt_bind_param($stmtMaster, 's', $style);
                    mysqli_stmt_execute($stmtMaster);

                    $masterResult = mysqli_stmt_get_result($stmtMaster);
                    $masterStyle = mysqli_fetch_assoc($masterResult);

                    mysqli_stmt_close($stmtMaster);

                    if (!$masterStyle) {

                        $flash = 'Style tidak ditemukan di master style.';
                        $flashType = 'danger';

                    } else {

                        // Default berdasarkan login
                        $ncvs          = $ncvsLogin;
                        $area          = $areaLogin;
                        $category      = 'SA.UPR';
                        $statusSet     = 'Non Set';
                        $statusTransac = 'For_Validation';
                        $lastUpdate    = date('Y-m-d H:i:s');
                        $qtyValue      = (float)$qty;

                        $insertSql = "
                            INSERT INTO tbl_transac
                            (
                                ncvs,
                                style_name,
                                size,
                                qty,
                                category,
                                status_set,
                                area,
                                updated_by,
                                status_transac,
                                last_update
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ";

                        $stmtInsert = mysqli_prepare($conn, $insertSql);

                        if (!$stmtInsert) {

                            $flash = 'Gagal menyiapkan penyimpanan data.';
                            $flashType = 'danger';

                        } else {

                            mysqli_stmt_bind_param(
                                $stmtInsert,
                                'sssdssssss',
                                $ncvs,
                                $style,
                                $size,
                                $qtyValue,
                                $category,
                                $statusSet,
                                $area,
                                $updatedBy,
                                $statusTransac,
                                $lastUpdate
                            );

                            if (mysqli_stmt_execute($stmtInsert)) {

                                $flash = 'Data berhasil ditambahkan.';
                                $flashType = 'success';

                            } else {

                                $flash = 'Data gagal ditambahkan: ' .
                                         mysqli_stmt_error($stmtInsert);
                                $flashType = 'danger';
                            }

                            mysqli_stmt_close($stmtInsert);
                        }
                    }
                }
            }

        // =============================================
        // 2. UPDATE / DELETE
        // =============================================
        } elseif (in_array($action, ['update', 'delete'], true)) {

            $id = filter_var(
                $_POST['id_transac'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id <= 0) {

                $flash = 'ID transaksi tidak valid.';
                $flashType = 'danger';

            } else {

                // Pastikan data milik user login
                $stmtOwn = mysqli_prepare(
                    $conn,
                    "SELECT id_transac
                     FROM tbl_transac
                     WHERE id_transac = ?
                       AND ncvs = ?
                       AND area = ?
                       AND status_transac = 'For_Validation'
                     LIMIT 1"
                );

                if (!$stmtOwn) {

                    $flash = 'Gagal memeriksa data transaksi.';
                    $flashType = 'danger';

                } else {

                    mysqli_stmt_bind_param(
                        $stmtOwn,
                        'iss',
                        $id,
                        $ncvsLogin,
                        $areaLogin
                    );

                    mysqli_stmt_execute($stmtOwn);

                    $ownResult = mysqli_stmt_get_result($stmtOwn);
                    $isOwned = mysqli_fetch_assoc($ownResult);

                    mysqli_stmt_close($stmtOwn);

                    if (!$isOwned) {

                        $flash = 'Data tidak ditemukan atau bukan milik line Anda.';
                        $flashType = 'danger';

                    // =================================
                    // DELETE
                    // =================================
                    } elseif ($action === 'delete') {

                        $stmtDelete = mysqli_prepare(
                            $conn,
                            "DELETE FROM tbl_transac
                             WHERE id_transac = ?
                               AND ncvs = ?
                               AND area = ?
                               AND status_transac = 'For_Validation'"
                        );

                        if (!$stmtDelete) {

                            $flash = 'Gagal menyiapkan proses hapus.';
                            $flashType = 'danger';

                        } else {

                            mysqli_stmt_bind_param(
                                $stmtDelete,
                                'iss',
                                $id,
                                $ncvsLogin,
                                $areaLogin
                            );

                            if (
                                mysqli_stmt_execute($stmtDelete) &&
                                mysqli_stmt_affected_rows($stmtDelete) === 1
                            ) {

                                $flash = 'Data berhasil dihapus.';

                            } else {

                                $flash = 'Data gagal dihapus.';
                                $flashType = 'danger';
                            }

                            mysqli_stmt_close($stmtDelete);
                        }

                    // =================================
                    // UPDATE
                    // =================================
                    } else {

                        $style = trim($_POST['style_name'] ?? '');
                        $size  = trim($_POST['size'] ?? '');
                        $qty   = trim($_POST['qty'] ?? '');

                        if (
                            $style === '' ||
                            !in_array($size, $sizes, true) ||
                            $qty === '' ||
                            !is_numeric($qty) ||
                            !is_finite((float)$qty) ||
                            (float)$qty < 0
                        ) {

                            $flash = 'Periksa kembali Style, Size, dan Qty.';
                            $flashType = 'danger';

                        } else {

                            // Pastikan style terdaftar di master
                            $stmtMaster = mysqli_prepare(
                                $conn,
                                "SELECT id_master_style
                                 FROM tbl_master_style
                                 WHERE name_style = ?
                                 LIMIT 1"
                            );

                            $validStyle = false;

                            if ($stmtMaster) {

                                mysqli_stmt_bind_param(
                                    $stmtMaster,
                                    's',
                                    $style
                                );

                                mysqli_stmt_execute($stmtMaster);

                                $masterResult = mysqli_stmt_get_result($stmtMaster);
                                $validStyle = mysqli_fetch_assoc($masterResult) !== null;

                                mysqli_stmt_close($stmtMaster);
                            }

                            if (!$validStyle) {

                                $flash = 'Style tidak ditemukan di master style.';
                                $flashType = 'danger';

                            } else {

                                $lastUpdate = date('Y-m-d H:i:s');
                                $qtyValue = (float)$qty;

                                $stmtUpdate = mysqli_prepare(
                                    $conn,
                                    "UPDATE tbl_transac
                                     SET style_name = ?,
                                         size = ?,
                                         qty = ?,
                                         updated_by = ?,
                                         last_update = ?
                                     WHERE id_transac = ?
                                       AND ncvs = ?
                                       AND area = ?
                                       AND status_transac = 'For_Validation'"
                                );

                                if (!$stmtUpdate) {

                                    $flash = 'Gagal menyiapkan proses update.';
                                    $flashType = 'danger';

                                } else {

                                    mysqli_stmt_bind_param(
                                        $stmtUpdate,
                                        'ssdssiss',
                                        $style,
                                        $size,
                                        $qtyValue,
                                        $updatedBy,
                                        $lastUpdate,
                                        $id,
                                        $ncvsLogin,
                                        $areaLogin
                                    );

                                    if (mysqli_stmt_execute($stmtUpdate)) {

                                        $flash = 'Perubahan data berhasil disimpan.';

                                    } else {

                                        $flash = 'Data gagal diperbarui: ' .
                                                 mysqli_stmt_error($stmtUpdate);
                                        $flashType = 'danger';
                                    }

                                    mysqli_stmt_close($stmtUpdate);
                                }
                            }
                        }
                    }
                }
            }

        } else {

            $flash = 'Aksi tidak dikenali.';
            $flashType = 'danger';
        }
    }

    // =================================================
    // SIMPAN NOTIFIKASI KE SESSION
    // =================================================
    if ($flashType === 'success') {

        $_SESSION['green_notif'] = $flash ?: 'Proses berhasil.';

        // Pastikan notifikasi gagal lama tidak tertinggal
        unset($_SESSION['red_notif']);

    } else {

        $_SESSION['red_notif'] = $flash ?: 'Proses gagal.';

        unset($_SESSION['green_notif']);
    }

    // =================================================
    // REDIRECT (ANTI RESUBMIT)
    // =================================================
    header("Location: " . $_SERVER['PHP_SELF'], true, 303);
    exit;
}

// =====================================================
// AMBIL MASTER STYLE
// =====================================================
$masterStyles = [];

$masterStyleResult = mysqli_query(
    $conn,
    "SELECT DISTINCT name_style
     FROM tbl_master_style
     WHERE name_style IS NOT NULL
       AND name_style <> ''
     ORDER BY name_style ASC"
);

if ($masterStyleResult) {

    while ($masterRow = mysqli_fetch_assoc($masterStyleResult)) {
        $masterStyles[] = $masterRow['name_style'];
    }
}

// =====================================================
// AMBIL DATA TRANSAKSI
// =====================================================
$stmtData = mysqli_prepare(
    $conn,
    "SELECT *
     FROM tbl_transac
     WHERE status_transac = 'For_Validation'
       AND ncvs = ?
       AND area = ?
     ORDER BY style_name ASC, size ASC, last_update DESC"
);

mysqli_stmt_bind_param(
    $stmtData,
    'ss',
    $ncvsLogin,
    $areaLogin
);

mysqli_stmt_execute($stmtData);
$dataResult = mysqli_stmt_get_result($stmtData);

// =====================================================
// FILTER STYLE DAN SIZE
// =====================================================
$stmtFilters = mysqli_prepare(
    $conn,
    "SELECT DISTINCT style_name, size
     FROM tbl_transac
     WHERE status_transac = 'For_Validation'
       AND ncvs = ?
       AND area = ?
     ORDER BY style_name ASC, size ASC"
);

mysqli_stmt_bind_param(
    $stmtFilters,
    'ss',
    $ncvsLogin,
    $areaLogin
);

mysqli_stmt_execute($stmtFilters);

$filterResult = mysqli_stmt_get_result($stmtFilters);

$filterStyles = [];
$filterSizes = [];

while ($filterRow = mysqli_fetch_assoc($filterResult)) {

    if ($filterRow['style_name'] !== '') {
        $filterStyles[$filterRow['style_name']] = $filterRow['style_name'];
    }

    if ($filterRow['size'] !== '') {
        $filterSizes[$filterRow['size']] = $filterRow['size'];
    }
}

mysqli_stmt_close($stmtFilters);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Validasi SM VSS</title>

    <link rel="icon" type="image/png" href="dist/img/logo-stock.png">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">

    <link rel="stylesheet"
          href="plugins/fontawesome-free/css/all.min.css">

    <link rel="stylesheet"
          href="dist/css/adminlte.min.css">

    <link rel="stylesheet"
          href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">

    <link rel="stylesheet"
          href="plugins/select2/css/select2.min.css">

    <link rel="stylesheet"
          href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">

    <style>

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        #vssTable {
            width: 100% !important;
            min-width: 1120px;
            table-layout: auto;
            margin-bottom: 0;
        }

        #vssTable th,
        #vssTable td {
            white-space: nowrap;
            vertical-align: middle;
            padding: 6px;
        }

        #vssTable input,
        #vssTable select {
            display: block;
            width: 100%;
            min-width: 0;
            height: 34px;
            font-size: 13px;
        }

        #vssTable_wrapper,
        #vssTable_wrapper .dataTables_scroll {
            width: 100%;
            max-width: 100%;
        }

        #vssTable_wrapper .dataTables_scrollHeadInner,
        #vssTable_wrapper .dataTables_scrollHeadInner table,
        #vssTable_wrapper .dataTables_scrollBody table {
            width: 100% !important;
        }

        #vssTable_wrapper .dataTables_scrollBody {
            overflow-x: auto !important;
        }

        #vssTable .readonly-field {
            background: #f4f6f9;
            color: #495057;
        }

        #vssTable .style-field {
            min-width: 145px;
        }

        #vssTable .qty-field {
            min-width: 70px;
        }

        #vssTable .action-buttons {
            display: flex;
            gap: 4px;
            justify-content: center;
        }

        .vss-filter {
            min-width: 190px;
        }

        #vssTable tfoot th {
            background: #e9ecef;
            font-weight: 700;
        }

        .modal-header .close {
            color: white;
            opacity: 1;
        }

        .required-label {
            color: #dc3545;
        }

        /* SELECT2 */
        .select2-container {
            width: 100% !important;
        }

        .select2-container--bootstrap4 .select2-selection {
            min-height: 38px;
        }

        .select2-container--bootstrap4 .select2-selection--single {
            height: 38px;
            padding: 5px 10px;
        }

        .select2-container--bootstrap4 .select2-selection__arrow {
            height: 36px !important;
        }

        .select2-container--bootstrap4 .select2-selection__rendered {
            line-height: 26px !important;
        }



        /* =====================================================
           VSS UI REFRESH — hanya styling, proses PHP tetap sama
           ===================================================== */
        :root {
            --vss-primary: #2563eb;
            --vss-primary-dark: #1d4ed8;
            --vss-ink: #1e293b;
            --vss-muted: #64748b;
            --vss-border: #e2e8f0;
            --vss-surface: #ffffff;
            --vss-page: #f4f7fb;
            --vss-soft: #f8fafc;
            --vss-radius: 12px;
        }

        body {
            background: var(--vss-page);
            color: var(--vss-ink);
            font-family: "Source Sans Pro", "Segoe UI", sans-serif;
        }

        .content-wrapper {
            background: var(--vss-page);
        }

        .content-header {
            padding: 22px 1rem 14px;
        }

        .content-header h1 {
            color: var(--vss-ink);
            font-size: 1.65rem;
            font-weight: 700;
            letter-spacing: -.3px;
        }

        .breadcrumb {
            background: transparent;
            padding: 8px 0;
            font-size: .9rem;
        }

        .content {
            padding-bottom: 24px;
        }

        .content .container-fluid {
            padding-left: 18px;
            padding-right: 18px;
        }

        .card.card-primary {
            border: 1px solid var(--vss-border);
            border-top: 0;
            border-radius: var(--vss-radius);
            box-shadow: 0 5px 22px rgba(15, 23, 42, .055);
            overflow: hidden;
        }

        .card.card-primary > .card-header {
            display: flex;
            align-items: center;
            min-height: 58px;
            padding: 15px 22px;
            border: 0;
            background: linear-gradient(110deg, #2563eb, #3478ed);
        }

        .card.card-primary > .card-header .card-title {
            margin: 0;
            color: #fff;
            font-size: 1.08rem;
            font-weight: 600;
        }

        .card.card-primary > .card-body {
            padding: 24px;
        }

        .card-body > p.text-muted {
            margin-bottom: 22px;
            color: var(--vss-muted) !important;
            font-size: .96rem;
            line-height: 1.55;
        }

        label {
            margin-bottom: 7px;
            color: #334155;
            font-size: .9rem;
            font-weight: 600 !important;
        }

        .form-control,
        .custom-select {
            min-height: 40px;
            border: 1px solid #d8e0ea;
            border-radius: 7px;
            color: #334155;
            box-shadow: none;
            transition: border-color .18s ease, box-shadow .18s ease;
        }

        .form-control:focus,
        .custom-select:focus {
            border-color: #80a9fa;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .11);
        }

        .vss-filter {
            min-width: 210px;
        }

        .select2-container--bootstrap4 .select2-selection {
            border-color: #d8e0ea;
            border-radius: 7px;
        }

        .select2-container--bootstrap4.select2-container--focus .select2-selection {
            border-color: #80a9fa;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .11);
        }

        .btn {
            border-radius: 7px;
            font-weight: 600;
            transition: transform .15s ease, box-shadow .15s ease, background-color .15s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(15, 23, 42, .12);
        }

        .btn-primary {
            background: var(--vss-primary);
            border-color: var(--vss-primary);
        }

        .btn-primary:hover,
        .btn-primary:focus {
            background: var(--vss-primary-dark);
            border-color: var(--vss-primary-dark);
        }

        #resetVssFilter {
            min-height: 38px;
            padding-left: 14px;
            padding-right: 14px;
        }

        #modalTambahData .modal-content {
            border: 0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 18px 50px rgba(15, 23, 42, .2);
        }

        #modalTambahData .modal-header {
            padding: 17px 20px;
            border: 0;
        }

        #modalTambahData .modal-body {
            padding: 22px;
        }

        #modalTambahData .modal-footer {
            padding: 14px 22px;
            border-top: 1px solid var(--vss-border);
            background: var(--vss-soft);
        }

        #modalTambahData .alert-info {
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            background: #eff6ff;
            color: #1e40af;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            border: 1px solid var(--vss-border);
            border-radius: 9px;
            background: var(--vss-surface);
        }

        #vssTable {
            width: 100% !important;
            min-width: 1120px;
            margin-bottom: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: auto;
        }

        #vssTable thead th {
            padding: 13px 10px;
            border-top: 0;
            border-bottom: 1px solid #dce4ef;
            background: #f1f5f9;
            color: #334155;
            font-size: .87rem;
            font-weight: 700;
            vertical-align: middle;
        }

        #vssTable tbody td {
            padding: 7px 8px;
            border-top: 1px solid #edf1f6;
            vertical-align: middle;
            background: #fff;
        }

        #vssTable tbody tr:hover td {
            background: #f8fbff;
        }

        #vssTable tbody tr:nth-child(even) td {
            background: #fcfdff;
        }

        #vssTable tbody tr:nth-child(even):hover td {
            background: #f5f9ff;
        }

        #vssTable th,
        #vssTable td {
            white-space: nowrap;
        }

        #vssTable input,
        #vssTable select {
            display: block;
            width: 100%;
            min-width: 0;
            height: 36px;
            padding: 6px 9px;
            border: 1px solid #dbe2ea;
            border-radius: 6px;
            font-size: 13px;
        }

        #vssTable input:focus,
        #vssTable select:focus {
            border-color: #80a9fa;
            outline: 0;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, .1);
        }

        #vssTable .readonly-field {
            background: #f1f5f9;
            color: #64748b;
            cursor: default;
        }

        #vssTable .style-field {
            min-width: 155px;
        }

        #vssTable thead th:nth-child(7),
        #vssTable tbody td:nth-child(7) {
            min-width: 128px;
        }

        #vssTable thead th:nth-child(8),
        #vssTable tbody td:nth-child(8) {
            min-width: 88px;
        }

        /* Size dibuat lebih lebar agar dropdown mudah disentuh di Android */
        #vssTable .size-field {
            min-width: 112px;
            width: 112px;
            padding-right: 24px;
            font-size: 14px;
        }

        /* Qty lebih ringkas, tetapi tetap nyaman untuk input angka */
        #vssTable .qty-field {
            min-width: 76px;
            width: 76px;
            text-align: right;
            font-variant-numeric: tabular-nums;
            font-size: 14px;
        }

        #vssTable .action-buttons {
            display: flex;
            justify-content: center;
            gap: 6px;
        }

        #vssTable .action-buttons .btn {
            width: 34px;
            height: 34px;
            padding: 5px;
            border-radius: 6px;
        }

        #vssTable tfoot th {
            padding: 13px 10px;
            border-top: 2px solid #dbe5f1;
            background: #eff6ff;
            color: #1e40af;
            font-weight: 700;
        }

        #vssTable_wrapper {
            width: 100%;
            padding-top: 4px;
        }

        #vssTable_wrapper .dataTables_scrollHeadInner,
        #vssTable_wrapper .dataTables_scrollHeadInner table,
        #vssTable_wrapper .dataTables_scrollBody table {
            width: 100% !important;
        }

        #vssTable_wrapper .dataTables_scrollBody {
            overflow-x: auto !important;
        }

        .dataTables_wrapper .dataTables_filter {
            margin: 0 0 12px;
            text-align: right;
        }

        .dataTables_wrapper .dataTables_filter label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin: 0;
            color: #475569;
            font-weight: 600 !important;
        }

        .dataTables_wrapper .dataTables_filter input {
            width: 220px;
            height: 38px;
            margin-left: 0;
            border: 1px solid #d8e0ea;
            border-radius: 7px;
            padding: 6px 10px;
            outline: none;
        }

        .dataTables_wrapper .dataTables_filter input:focus {
            border-color: #80a9fa;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .11);
        }

        .dataTables_wrapper .dataTables_info {
            padding-top: 14px;
            color: var(--vss-muted);
            font-size: .88rem;
        }

        .dataTables_wrapper .dataTables_paginate {
            padding-top: 10px;
        }

        .dataTables_wrapper .page-item .page-link {
            margin-left: 3px;
            border: 1px solid var(--vss-border);
            border-radius: 6px !important;
            color: #475569;
        }

        .dataTables_wrapper .page-item.active .page-link {
            border-color: var(--vss-primary);
            background: var(--vss-primary);
            color: #fff;
        }

        .main-footer {
            border-top: 1px solid var(--vss-border);
            background: #fff;
            color: var(--vss-muted);
        }

        /* Filter toolbar: Select2 dan tombol sejajar konsisten */
        #vssFilterToolbar {
            row-gap: 4px;
            margin-top: 2px;
        }

        #vssFilterToolbar label {
            display: block;
            margin-bottom: 8px;
        }

        #vssFilterToolbar .select2-container {
            display: block;
            width: 100% !important;
        }

        #vssFilterToolbar .select2-container--bootstrap4 .select2-selection--single {
            display: flex;
            align-items: center;
            height: 42px;
            min-height: 42px;
            padding: 0 34px 0 12px;
            border: 1px solid #d8e0ea;
            border-radius: 7px;
            background: #fff;
        }

        #vssFilterToolbar .select2-container--bootstrap4 .select2-selection__rendered {
            display: block;
            width: 100%;
            padding: 0;
            overflow: hidden;
            color: #475569;
            line-height: 40px !important;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #vssFilterToolbar .select2-container--bootstrap4 .select2-selection__arrow {
            top: 3px;
            right: 7px;
            height: 36px !important;
        }

        #vssFilterToolbar .btn {
            min-height: 42px;
            padding: 8px 14px;
        }

        @media (max-width: 767.98px) {
            .content-header {
                padding: 17px 12px 10px;
            }

            .content-header h1 {
                font-size: 1.35rem;
            }

            .content .container-fluid {
                padding-left: 10px;
                padding-right: 10px;
            }

            .card.card-primary > .card-body {
                padding: 16px 12px;
            }

            .card.card-primary > .card-header {
                padding: 13px 15px;
            }

            .vss-filter {
                min-width: 100%;
            }

            #resetVssFilter {
                width: 100%;
            }

            .dataTables_wrapper .dataTables_filter {
                text-align: left;
            }

            .dataTables_wrapper .dataTables_filter label {
                display: flex;
                align-items: flex-start;
                flex-direction: column;
                gap: 5px;
                width: 100%;
            }

            .dataTables_wrapper .dataTables_filter input {
                width: 100%;
                margin: 0;
            }

            .dataTables_wrapper .dataTables_info,
            .dataTables_wrapper .dataTables_paginate {
                float: none !important;
                text-align: left;
            }

            .dataTables_wrapper .dataTables_paginate {
                margin-top: 8px;
                white-space: normal;
            }
        }

    </style>

</head>

<body class="hold-transition sidebar-mini">

<div class="wrapper">

    <!-- NAVBAR -->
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

        <!-- NOTIFICATION POJOK KANAN ATAS -->
        <?php include_once __DIR__ . '/notification.php'; ?>

        <!-- HEADER -->
        <section class="content-header">

            <div class="container-fluid">

                <div class="row mb-2">

                    <div class="col-sm-6">
                        <h1>Validasi SM VSS</h1>
                    </div>

                    <div class="col-sm-6">

                        <ol class="breadcrumb float-sm-right">

                            <li class="breadcrumb-item">
                                <a href="index.php">Home</a>
                            </li>

                            <li class="breadcrumb-item active">
                                Validasi SM VSS
                            </li>

                        </ol>

                    </div>

                </div>

            </div>

        </section>

        <!-- MAIN CONTENT -->
        <section class="content">

            <div class="container-fluid">

                <div class="card card-primary">

                    <div class="card-header">

                        <h3 class="card-title">

                            Data VSS Line Supermarket
                            <?= e($lineLogin) ?>
                            - NCVS <?= e($ncvsLogin) ?>

                        </h3>

                    </div>

                    <div class="card-body">

                        <p class="text-muted">

                            Edit nilai langsung pada baris tabel,
                            kemudian tekan tombol Update.

                            NCVS dan Area mengikuti akun login.

                        </p>

                        <!-- ================================= -->
                        <!-- FILTER -->
                        <!-- ================================= -->
                        <div class="row mb-3 align-items-end" id="vssFilterToolbar">

                            <div class="col-lg-3 col-md-4 col-sm-6 mb-3 mb-md-2">

                                <label for="filterStyle">
                                    Filter Style
                                </label>

                                <select id="filterStyle"
                                        class="form-control form-control-sm vss-filter">

                                    <option value="">Semua Style</option>

                                    <?php foreach ($filterStyles as $filterStyle): ?>

                                        <option value="<?= e($filterStyle) ?>">
                                            <?= e($filterStyle) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-lg-3 col-md-4 col-sm-6 mb-3 mb-md-2">

                                <label for="filterSize">
                                    Filter Size
                                </label>

                                <select id="filterSize"
                                        class="form-control form-control-sm vss-filter">

                                    <option value="">Semua Size</option>

                                    <?php foreach ($filterSizes as $filterSize): ?>

                                        <option value="<?= e($filterSize) ?>">
                                            <?= e($filterSize) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-lg-2 col-md-4 col-sm-6 mb-3 mb-md-2 d-flex align-items-end">

                                <button type="button"
                                        id="resetVssFilter"
                                        class="btn btn-secondary btn-sm">

                                    <i class="fas fa-undo mr-1"></i>
                                    Reset Filter

                                </button>

                            </div>

                        </div>

                        <!-- ================================= -->
                        <!-- TOMBOL TAMBAH DATA -->
                        <!-- ================================= -->
                        <div class="row mb-3">

                            <div class="col-12">

                                <button type="button"
                                        class="btn btn-primary"
                                        data-toggle="modal"
                                        data-target="#modalTambahData">

                                    <i class="fas fa-plus mr-1"></i>
                                    Tambah Data

                                </button>

                            </div>

                        </div>

                        <!-- ================================= -->
                        <!-- MODAL TAMBAH DATA -->
                        <!-- ================================= -->
                        <div class="modal fade"
                             id="modalTambahData"
                             tabindex="-1"
                             role="dialog"
                             aria-labelledby="modalTambahDataLabel"
                             aria-hidden="true">

                            <div class="modal-dialog" role="document">

                                <div class="modal-content">

                                    <form method="POST"
                                          action="<?= e($_SERVER['PHP_SELF']) ?>">

                                        <div class="modal-header bg-primary">

                                            <h5 class="modal-title"
                                                id="modalTambahDataLabel">

                                                <i class="fas fa-plus-circle mr-1"></i>
                                                Tambah Data VSS

                                            </h5>

                                            <button type="button"
                                                    class="close"
                                                    data-dismiss="modal">

                                                <span>&times;</span>

                                            </button>

                                        </div>

                                        <div class="modal-body">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($csrf) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="add">

                                            <!-- NCVS -->
                                            <div class="form-group">

                                                <label>NCVS</label>

                                                <input type="text"
                                                       class="form-control"
                                                       value="<?= e($ncvsLogin) ?>"
                                                       readonly>

                                            </div>

                                            <!-- AREA -->
                                            <div class="form-group">

                                                <label>Area</label>

                                                <input type="text"
                                                       class="form-control"
                                                       value="<?= e($areaLogin) ?>"
                                                       readonly>

                                            </div>

                                            <!-- STYLE -->
                                            <div class="form-group">

                                                <label>
                                                    Style
                                                    <span class="required-label">*</span>
                                                </label>

                                                <select name="style_name"
                                                        class="form-control select2bs4"
                                                        data-placeholder="Cari atau pilih Style"
                                                        required>

                                                    <option value=""></option>

                                                    <?php foreach ($masterStyles as $masterStyle): ?>

                                                        <option value="<?= e($masterStyle) ?>">

                                                            <?= e($masterStyle) ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <!-- SIZE -->
                                            <div class="form-group">

                                                <label>
                                                    Size
                                                    <span class="required-label">*</span>
                                                </label>

                                                <select name="size"
                                                        class="form-control select2bs4"
                                                        data-placeholder="Cari atau pilih Size"
                                                        required>

                                                    <option value=""></option>

                                                    <?php foreach ($sizes as $size): ?>

                                                        <option value="<?= e($size) ?>">

                                                            <?= e($size) ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <!-- QTY -->
                                            <div class="form-group">

                                                <label>
                                                    Qty
                                                    <span class="required-label">*</span>
                                                </label>

                                                <input type="number"
                                                       name="qty"
                                                       class="form-control"
                                                       min="0"
                                                       step="any"
                                                       placeholder="Masukkan Qty"
                                                       required>

                                            </div>

                                            <!-- DEFAULT -->
                                            <div class="alert alert-info mb-0">

                                                <small>

                                                    <strong>Informasi otomatis:</strong>

                                                    <br>

                                                    Category:
                                                    <b>SA.UPR</b>

                                                    <br>

                                                    Status Set:
                                                    <b>Non Set</b>

                                                    <br>

                                                    Status Transaksi:
                                                    <b>For_Validation</b>

                                                </small>

                                            </div>

                                        </div>

                                        <div class="modal-footer">

                                            <button type="button"
                                                    class="btn btn-secondary"
                                                    data-dismiss="modal">

                                                Batal

                                            </button>

                                            <button type="submit"
                                                    class="btn btn-primary">

                                                <i class="fas fa-save mr-1"></i>
                                                Simpan Data

                                            </button>

                                        </div>

                                    </form>

                                </div>

                            </div>

                        </div>

                        <!-- ================================= -->
                        <!-- TABEL DATA -->
                        <!-- ================================= -->
                        <div class="table-responsive">

                            <table id="vssTable"
                                   class="table table-bordered table-striped table-sm"
                                   style="width:100%">

                                <thead>

                                    <tr>

                                        <th>No</th>
                                        <th>NCVS</th>
                                        <th>Area</th>
                                        <th>Style</th>
                                        <th>Category</th>
                                        <th>Status Set</th>
                                        <th>Size</th>
                                        <th>Qty</th>
                                        <th>Action</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php
                                    $no = 1;

                                    while ($row = mysqli_fetch_assoc($dataResult)):

                                        $formId = 'vss-row-' . (int)$row['id_transac'];

                                    ?>

                                        <tr>

                                            <td><?= $no++ ?></td>

                                            <td>

                                                <input class="form-control form-control-sm readonly-field"
                                                       value="<?= e($row['ncvs']) ?>"
                                                       readonly>

                                            </td>

                                            <td>

                                                <input class="form-control form-control-sm readonly-field"
                                                       value="<?= e($row['area']) ?>"
                                                       readonly>

                                            </td>

                                            <!-- STYLE -->
                                            <td data-search="<?= e($row['style_name']) ?>">

                                                <input form="<?= e($formId) ?>"
                                                       class="form-control form-control-sm style-field"
                                                       name="style_name"
                                                       value="<?= e($row['style_name']) ?>"
                                                       required>

                                            </td>

                                            <!-- CATEGORY -->
                                            <td>

                                                <input class="form-control form-control-sm readonly-field"
                                                       value="<?= e($row['category']) ?>"
                                                       readonly>

                                            </td>

                                            <!-- STATUS SET -->
                                            <td>

                                                <input class="form-control form-control-sm readonly-field"
                                                       value="<?= e($row['status_set']) ?>"
                                                       readonly>

                                            </td>

                                            <!-- SIZE -->
                                            <td data-search="<?= e($row['size']) ?>">

                                                <select form="<?= e($formId) ?>"
                                                        class="form-control form-control-sm size-field"
                                                        name="size"
                                                        required>

                                                    <?php foreach ($sizes as $size): ?>

                                                        <option value="<?= e($size) ?>"
                                                            <?= (string)$row['size'] === (string)$size ? 'selected' : '' ?>>

                                                            <?= e($size) ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                    <?php if (!in_array((string)$row['size'], $sizes, true)): ?>

                                                        <option value="<?= e($row['size']) ?>" selected>

                                                            <?= e($row['size']) ?>

                                                        </option>

                                                    <?php endif; ?>

                                                </select>

                                            </td>

                                            <!-- QTY -->
                                            <td>

                                                <input form="<?= e($formId) ?>"
                                                       class="form-control form-control-sm qty-field"
                                                       type="text"
                                                       inputmode="decimal"
                                                       pattern="[0-9]*[.,]?[0-9]*"
                                                       autocomplete="off"
                                                       enterkeyhint="done"
                                                       name="qty"
                                                       value="<?= e($row['qty']) ?>"
                                                       required>

                                            </td>

                                            <!-- ACTION -->
                                            <td>

                                                <form id="<?= e($formId) ?>"
                                                      method="POST"
                                                      action="<?= e($_SERVER['PHP_SELF']) ?>">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?= e($csrf) ?>">

                                                    <input type="hidden"
                                                           name="id_transac"
                                                           value="<?= (int)$row['id_transac'] ?>">

                                                    <div class="action-buttons">

                                                        <button class="btn btn-success btn-sm"
                                                                type="submit"
                                                                name="action"
                                                                value="update"
                                                                title="Update">

                                                            <i class="fas fa-save"></i>

                                                        </button>

                                                        <button class="btn btn-danger btn-sm"
                                                                type="submit"
                                                                name="action"
                                                                value="delete"
                                                                title="Hapus"
                                                                onclick="return confirm('Yakin ingin menghapus data ini?')">

                                                            <i class="fas fa-trash"></i>

                                                        </button>

                                                    </div>

                                                </form>

                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                </tbody>

                                <tfoot>

                                    <tr>

                                        <th colspan="7" class="text-right">
                                            TOTAL QTY
                                        </th>

                                        <th id="vssTotalQty">0</th>

                                        <th></th>

                                    </tr>

                                </tfoot>

                            </table>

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

    <aside class="control-sidebar control-sidebar-dark"></aside>

</div>

<!-- ============================================= -->
<!-- JAVASCRIPT -->
<!-- ============================================= -->

<script src="plugins/jquery/jquery.min.js"></script>

<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="dist/js/adminlte.min.js"></script>

<script src="plugins/datatables/jquery.dataTables.min.js"></script>

<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>

<script src="plugins/select2/js/select2.full.min.js"></script>

<script>

$(function () {

    // =========================================
    // SELECT2 MODAL
    // =========================================
    $('#modalTambahData .select2bs4').select2({

        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Cari atau pilih data',
        allowClear: true,
        dropdownParent: $('#modalTambahData')

    });

    // =========================================
    // SELECT2 FILTER
    // =========================================
    $('#filterStyle, #filterSize').select2({

        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Cari data',
        allowClear: true

    });

    // =========================================
    // DATATABLE
    // =========================================
    var table = $('#vssTable').DataTable({

        scrollX: true,
        autoWidth: false,
        responsive: false,
        lengthChange: false,
        pageLength: 25,

        order: [
            [3, 'asc'],
            [6, 'asc']
        ],

        columnDefs: [
            {
                targets: [0, 8],
                orderable: false
            }
        ],

        // =====================================
        // TOTAL QTY
        // =====================================
        footerCallback: function () {

            var api = this.api();
            var total = 0;

            api.rows({
                search: 'applied'
            }).nodes().each(function (row) {

                var field = row.querySelector('input[name="qty"]');

                var value = field ? parseFloat(field.value) : 0;

                if (Number.isFinite(value)) {
                    total += value;
                }

            });

            $('#vssTotalQty').text(

                total.toLocaleString('id-ID', {
                    maximumFractionDigits: 2
                })

            );

        }

    });

    // =========================================
    // FILTER STYLE
    // =========================================
    $('#filterStyle').on('change', function () {

        table.column(3)
            .search(
                this.value
                    ? '^' + $.fn.dataTable.util.escapeRegex(this.value) + '$'
                    : '',
                true,
                false
            )
            .draw();

    });

    // =========================================
    // FILTER SIZE
    // =========================================
    $('#filterSize').on('change', function () {

        table.column(6)
            .search(
                this.value
                    ? '^' + $.fn.dataTable.util.escapeRegex(this.value) + '$'
                    : '',
                true,
                false
            )
            .draw();

    });

    // =========================================
    // RESET FILTER
    // =========================================
    $('#resetVssFilter').on('click', function () {

        $('#filterStyle, #filterSize')
            .val('')
            .trigger('change');

        table.column(3).search('');
        table.column(6).search('');

        table.draw();

    });

    // =========================================
    // UPDATE TOTAL QTY TANPA REDRAW DATATABLES
    // Redraw setiap ketikan membuat input kehilangan fokus.
    // =========================================
    function refreshVssTotalQty() {
        var total = 0;

        table.rows({ search: 'applied' }).nodes().each(function (row) {
            var field = row.querySelector('input[name="qty"]');
            var value = field ? parseFloat(field.value) : 0;

            if (Number.isFinite(value)) {
                total += value;
            }
        });

        $('#vssTotalQty').text(total.toLocaleString('id-ID', {
            maximumFractionDigits: 2
        }));
    }

    $('#vssTable').on('input', 'input[name="qty"]', function () {
        refreshVssTotalQty();
    });

    // =========================================
    // ADJUST TABLE
    // =========================================
    function adjustVssTable() {
        // Jangan redraw DataTables ketika viewport berubah.
        // Di Android, keyboard virtual memicu event resize; redraw dapat
        // menghilangkan fokus input Qty dan menutup keyboard.
        window.setTimeout(function () {
            table.columns.adjust();
        }, 250);
    }

    $(window).on('resize orientationchange', adjustVssTable);

    $(document).on(
        'collapsed.lte.pushmenu shown.lte.pushmenu',
        adjustVssTable
    );

    $('#modalTambahData').on('shown.bs.modal', function () {

        $('#modalTambahData .select2bs4').trigger('change');

    });

    adjustVssTable();

});

</script>

<!-- ============================================= -->
<!-- NOTIFICATION AUTO CLOSE -->
<!-- ============================================= -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const toast = document.getElementById('liveToast');

    if (!toast) return;

    const progress = toast.querySelector('.toast-progress-bar');
    const closeButton = toast.querySelector('.close');

    const duration = 3000;

    if (progress) {
        progress.style.animationDuration = duration + 'ms';
    }

    if (closeButton) {

        closeButton.onclick = function () {

            toast.classList.add('hide');

            setTimeout(function () {
                toast.remove();
            }, 400);

        };

    }

    setTimeout(function () {

        if (!document.body.contains(toast)) return;

        toast.classList.add('hide');

        setTimeout(function () {
            toast.remove();
        }, 400);

    }, duration);

});

</script>

</body>
</html>
