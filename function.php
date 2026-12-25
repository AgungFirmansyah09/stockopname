<?php
session_start(); // ready to go!

//Koneksi ke DBMS
$conn = mysqli_connect("localhost", "root", "", "db_stockopname");
date_default_timezone_set('Asia/Jakarta');

// REGISTER USERS
if (isset($_POST['submit-user'])) {
    date_default_timezone_set('Asia/Jakarta');

    // Ambil dan filter data
    $updated_by = mysqli_real_escape_string($conn, $_POST['updated_by']);
    $username   = mysqli_real_escape_string($conn, $_POST['username']);
    $nik_user   = mysqli_real_escape_string($conn, $_POST['nik_user']);
    $authorize  = mysqli_real_escape_string($conn, $_POST['authorize']);
    $name_ncvs  = mysqli_real_escape_string($conn, $_POST['name_ncvs']);
    $password   = mysqli_real_escape_string($conn, $_POST['password']);
    $last_update  = date('Y-m-d H:i:s');

    // Cek apakah NIK sudah ada
    $check_nik = mysqli_query($conn, "SELECT 1 FROM tbl_user WHERE nik_user = '$nik_user'");
    if (mysqli_num_rows($check_nik) > 0) {
        $_SESSION['red_notif'] = "NIK sudah terdaftar, mohon gunakan NIK lain.";
        header("Location: /stockopname/input-data-user.php");
        exit();
    }

    // Simpan ke tbl_user
    $query_user = mysqli_query($conn, "INSERT INTO tbl_user 
        (username, nik_user, password, authorize, name_ncvs, updated_by, `last_update`) 
        VALUES 
        ('$username', '$nik_user', '$password', '$authorize', '$name_ncvs', '$updated_by', '$last_update')
    ");

    if ($query_user) {
        $_SESSION['green_notif'] = "User berhasil didaftarkan.";
    } else {
        $_SESSION['red_notif'] = "User tidak berhasil didaftarkan.";
    }

    header("Location: /stockopname/input-data-user.php");
    exit();
}

// SUBMIT STYLE
if (isset($_POST['submit-style'])) {
    date_default_timezone_set('Asia/Jakarta');

    // Ambil dan filter data
    $updated_by = mysqli_real_escape_string($conn, $_POST['updated_by']);
    $name_style   = mysqli_real_escape_string($conn, $_POST['name_style']);
    $last_update  = date('Y-m-d H:i:s');

    // Cek apakah Style sudah ada
    $check_style = mysqli_query($conn, "SELECT 1 FROM tbl_master_style WHERE name_style = '$name_style'");
    if (mysqli_num_rows($check_style) > 0) {
        $_SESSION['red_notif'] = "Style sudah terdaftar, mohon gunakan Style lain.";
        header("Location: /stockopname/input-style.php");
        exit();
    }

    // Simpan ke tbl_master_style
    $query_user = mysqli_query($conn, "INSERT INTO tbl_master_style 
        (name_style, updated_by, `last_update`) 
        VALUES 
        ('$name_style', '$updated_by', '$last_update')
    ");

    if ($query_user) {
        $_SESSION['green_notif'] = "Style berhasil didaftarkan.";
    } else {
        $_SESSION['red_notif'] = "Style tidak berhasil didaftarkan.";
    }

    header("Location: /stockopname/input-style.php");
    exit();
}

// SUBMIT SET
if (isset($_POST['Set-submit'])) {

    date_default_timezone_set('Asia/Jakarta');

    $updated_by       = $_SESSION['username'] ?? '';
    $ncvs             = $_SESSION['name_ncvs'] ?? '';
    $style_name       = trim($_POST['style_name'] ?? '');
    $area             = trim($_POST['area'] ?? '');
    $category         = 'SA.UPR';
    $status_set       = 'SET';
    $status_transac   = 'For_Validation';
    $last_update      = date('Y-m-d H:i:s');

    $sizes = $_POST['size'] ?? [];

    if ($area === '' || $style_name === '') {
        $_SESSION['red_notif'] = "Area dan Style wajib dipilih!";
        header("Location: input-set.php");
        exit();
    }

    if (!is_array($sizes)) {
        $_SESSION['red_notif'] = "Format data size tidak valid!";
        header("Location: input-set.php");
        exit();
    }

    $pending = [];
    $adaDuplikat = false;

    // Prepared statement untuk mencari duplikat
    $stmtCheck = mysqli_prepare($conn, "
        SELECT id_transac, qty
        FROM tbl_transac
        WHERE ncvs = ?
          AND area = ?
          AND style_name = ?
          AND category = ?
          AND size = ?
          AND qty = ?
          AND status_set = 'SET'
        LIMIT 1
    ");

    foreach ($sizes as $size_code => $qty) {

        $qty = trim((string)$qty);
        $size_code = trim((string)$size_code);

        if ($qty === '' || !is_numeric($qty) || (float)$qty <= 0) {
            continue;
        }

        if ($size_code === '') {
            continue;
        }

        // Cek duplikat berdasarkan 6 field
        mysqli_stmt_bind_param(
            $stmtCheck,
            "ssssss",
            $ncvs,
            $area,
            $style_name,
            $category,
            $size_code,
            $qty
        );

        mysqli_stmt_execute($stmtCheck);

        $result = mysqli_stmt_get_result($stmtCheck);
        $duplicate = mysqli_fetch_assoc($result);

        if ($duplicate) {

            $adaDuplikat = true;

            $pending[] = [
                'id'       => $duplicate['id_transac'],
                'ncvs'     => $ncvs,
                'area'     => $area,
                'style_name' => $style_name,
                'category' => $category,
                'status_set' => $status_set,
                'status_transac' => $status_transac,
                'size'     => $size_code,
                'qty'      => $qty,
                'updated_by' => $updated_by,
                'last_update' => $last_update
            ];

        } else {

            // Data baru, belum ditemukan duplikat
            $pending[] = [
                'id'       => null,
                'ncvs'     => $ncvs,
                'area'     => $area,
                'style_name' => $style_name,
                'category' => $category,
                'status_set' => $status_set,
                'status_transac' => $status_transac,
                'size'     => $size_code,
                'qty'      => $qty,
                'updated_by' => $updated_by,
                'last_update' => $last_update
            ];
        }
    }

    mysqli_stmt_close($stmtCheck);

    if (empty($pending)) {
        $_SESSION['red_notif'] = "Tidak ada qty yang diinput.";
        header("Location: input-set.php");
        exit();
    }

    // Jika ada duplikat, simpan sementara dan tampilkan modal
    if ($adaDuplikat) {

        $_SESSION['pending_set'] = $pending;

        header("Location: input-set.php");
        exit();
    }

    // Jika tidak ada duplikat, langsung INSERT
    mysqli_begin_transaction($conn);

    try {

        $stmtInsert = mysqli_prepare($conn, "
            INSERT INTO tbl_transac
            (ncvs, style_name, category, status_set, size, qty,
             area, updated_by, status_transac, last_update)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($pending as $row) {

            mysqli_stmt_bind_param(
                $stmtInsert,
                "ssssssssss",
                $row['ncvs'],
                $row['style_name'],
                $row['category'],
                $row['status_set'],
                $row['size'],
                $row['qty'],
                $row['area'],
                $row['updated_by'],
                $row['status_transac'],
                $row['last_update']
            );

            if (!mysqli_stmt_execute($stmtInsert)) {
                throw new Exception(mysqli_stmt_error($stmtInsert));
            }
        }

        mysqli_stmt_close($stmtInsert);
        mysqli_commit($conn);

        $_SESSION['green_notif'] = "Data berhasil disimpan.";

    } catch (Exception $e) {

        mysqli_rollback($conn);
        $_SESSION['red_notif'] = "Gagal menyimpan data SET.";

    }

    header("Location: input-set.php");
    exit();
}

// SET CONFIRMATION
if (isset($_POST['Set-confirm'])) {

    date_default_timezone_set('Asia/Jakarta');

    $pending = $_SESSION['pending_set'] ?? [];
    $newQty  = $_POST['new_qty'] ?? [];

    if (empty($pending)) {
        $_SESSION['red_notif'] = "Data konfirmasi tidak ditemukan.";
        header("Location: input-set.php");
        exit();
    }

    mysqli_begin_transaction($conn);

    try {

        $stmtCheck = mysqli_prepare($conn, "
            SELECT id_transac
            FROM tbl_transac
            WHERE id_transac = ?
              AND ncvs = ?
              AND area = ?
              AND style_name = ?
              AND category = ?
              AND size = ?
              AND qty = ?
              AND status_set = 'SET'
            LIMIT 1
        ");

        $stmtUpdate = mysqli_prepare($conn, "
            UPDATE tbl_transac
            SET qty = ?, updated_by = ?, last_update = ?
            WHERE id_transac = ?
        ");

        $stmtInsert = mysqli_prepare($conn, "
            INSERT INTO tbl_transac
            (ncvs, style_name, category, status_set, size, qty,
             area, updated_by, status_transac, last_update)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($pending as $i => $row) {

            if (!empty($row['id'])) {

                // Validasi Qty baru
                $qtyBaru = trim((string)($newQty[$i] ?? ''));

                if ($qtyBaru === '' || !is_numeric($qtyBaru) || (float)$qtyBaru <= 0) {
                    throw new Exception("Qty baru tidak valid.");
                }

                // Pastikan record lama belum berubah
                $id = (string)$row['id'];

                mysqli_stmt_bind_param(
                    $stmtCheck,
                    "sssssss",
                    $id,
                    $row['ncvs'],
                    $row['area'],
                    $row['style_name'],
                    $row['category'],
                    $row['size'],
                    $row['qty']
                );

                mysqli_stmt_execute($stmtCheck);
                $checkResult = mysqli_stmt_get_result($stmtCheck);

                if (!mysqli_fetch_assoc($checkResult)) {
                    throw new Exception("Data duplikat sudah berubah. Silakan ulangi input.");
                }

                // Update Qty data lama
                $updatedBy = $_SESSION['username'] ?? '';
                $lastUpdate = date('Y-m-d H:i:s');

                mysqli_stmt_bind_param(
                    $stmtUpdate,
                    "ssss",
                    $qtyBaru,
                    $updatedBy,
                    $lastUpdate,
                    $id
                );

                if (!mysqli_stmt_execute($stmtUpdate)) {
                    throw new Exception(mysqli_stmt_error($stmtUpdate));
                }

            } else {

                // Insert data yang bukan duplikat
                mysqli_stmt_bind_param(
                    $stmtInsert,
                    "ssssssssss",
                    $row['ncvs'],
                    $row['style_name'],
                    $row['category'],
                    $row['status_set'],
                    $row['size'],
                    $row['qty'],
                    $row['area'],
                    $row['updated_by'],
                    $row['status_transac'],
                    $row['last_update']
                );

                if (!mysqli_stmt_execute($stmtInsert)) {
                    throw new Exception(mysqli_stmt_error($stmtInsert));
                }
            }
        }

        mysqli_stmt_close($stmtCheck);
        mysqli_stmt_close($stmtUpdate);
        mysqli_stmt_close($stmtInsert);

        mysqli_commit($conn);

        unset($_SESSION['pending_set']);

        $_SESSION['green_notif'] = "Konfirmasi berhasil. Data SET berhasil diproses.";

    } catch (Exception $e) {

        mysqli_rollback($conn);

        $_SESSION['red_notif'] = $e->getMessage();
    }

    header("Location: input-set.php");
    exit();
}

// Handle Cancel
if (isset($_POST['Set-cancel'])) {

    unset($_SESSION['pending_set']);

    $_SESSION['red_notif'] = "Input data SET dibatalkan.";

    header("Location: input-set.php");
    exit();
}

// Update data SET
if (isset($_POST['update-set'])) {

    // Ambil data wajib
    $id_transac = $_POST['id_transac'];
    $style_name = $_POST['style_name'];
    $size       = $_POST['size'];
    $area       = $_POST['area'];
    $qty        = $_POST['qty'];
    $updated_by = $_SESSION['username'] ?? 'system';

    // Validasi ID
    if (empty($id_transac)) {
        $_SESSION['green_notif'] = "Data gagal diperbarui.";
        header("Location: input-non-set.php");
        exit();
    }

    // Query UPDATE (hanya field yang boleh diedit)
    $query = "
        UPDATE tbl_transac
        SET
            style_name   = ?,
            size         = ?,
            area         = ?,
            qty          = ?,
            updated_by   = ?,
            last_update  = CURRENT_TIMESTAMP
        WHERE id_transac = ?
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param(
        "sssssi",
        $style_name,
        $size,
        $area,
        $qty,
        $updated_by,
        $id_transac
    );

    $adaData = $stmt->execute();

    // NOTIF (SESUAI REQUEST KAMU)
    $_SESSION['green_notif'] = 
        $adaData ? "Data berhasil disimpan." : "Tidak ada qty yang diinput.";

    $stmt->close();
    $conn->close();

    header("Location: input-set.php");
    exit();
}

// Delete Data Set
if (isset($_POST['delete-set'])) {

    $id_transac = $_POST['id_transac'];

    if (empty($id_transac)) {
        $_SESSION['green_notif'] = "Data gagal dihapus.";
        header("Location: input-set.php");
        exit();
    }

    $query = "DELETE FROM tbl_transac WHERE id_transac = ?";
    $stmt  = $conn->prepare($query);
    $stmt->bind_param("i", $id_transac);

    $adaData = $stmt->execute();

    // NOTIFIKASI (SESUAI POLA KAMU)
    $_SESSION['green_notif'] = 
        $adaData ? "Data berhasil dihapus." : "Data gagal dihapus.";

    $stmt->close();
    $conn->close();

    header("Location: input-set.php");
    exit();
}



// SUBMIT NON-SET
// ==========================================
// NON SET - CEK DUPLIKASI DAN SIMPAN DATA
// ==========================================
if (isset($_POST['NonSet-submit'])) {

    date_default_timezone_set('Asia/Jakarta');

    $updated_by     = $_SESSION['username'] ?? '';
    $ncvs           = $_SESSION['name_ncvs'] ?? '';
    $style_name     = trim($_POST['style_name'] ?? '');
    $area           = trim($_POST['area'] ?? '');
    $category       = trim($_POST['category'] ?? '');
    $status_set     = 'NON-SET';
    $status_transac = 'For_Validation';
    $last_update    = date('Y-m-d H:i:s');

    // VALIDASI WAJIB
    if ($area == '' || $style_name == '' || $category == '') {
        $_SESSION['red_notif'] = "Area, Style & Kategori wajib dipilih!";
        header("Location: input-non-set.php");
        exit();
    }

    $sizes = $_POST['size'] ?? [];

    $pending = [];
    $adaData = false;

    foreach ($sizes as $size_code => $qty) {

        $qty = trim($qty);

        if ($qty === '' || !is_numeric($qty) || $qty <= 0) {
            continue;
        }

        $adaData = true;

        // CEK DATA DENGAN 6 KRITERIA SAMA PERSIS
        $stmt = mysqli_prepare($conn, "
            SELECT id_transac
            FROM tbl_transac
            WHERE ncvs = ?
              AND area = ?
              AND style_name = ?
              AND category = ?
              AND size = ?
              AND qty = ?
            LIMIT 1
        ");

        mysqli_stmt_bind_param(
            $stmt,
            "ssssss",
            $ncvs,
            $area,
            $style_name,
            $category,
            $size_code,
            $qty
        );

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $duplicate_id = null;

        if ($duplicate = mysqli_fetch_assoc($result)) {
            $duplicate_id = $duplicate['id_transac'];
        }

        mysqli_stmt_close($stmt);

        $pending[] = [
            'id'           => $duplicate_id,
            'ncvs'         => $ncvs,
            'area'         => $area,
            'style_name'   => $style_name,
            'category'     => $category,
            'size'         => $size_code,
            'qty'          => $qty,
            'updated_by'   => $updated_by,
            'status_set'   => $status_set,
            'status_transac' => $status_transac
        ];
    }

    if (!$adaData) {
        $_SESSION['red_notif'] = "Tidak ada Qty yang diinput!";
        header("Location: input-non-set.php");
        exit();
    }

    // CEK APAKAH ADA DUPLIKASI
    $adaDuplicate = false;

    foreach ($pending as $row) {
        if ($row['id'] !== null) {
            $adaDuplicate = true;
            break;
        }
    }

    if ($adaDuplicate) {

        // SIMPAN SEMENTARA KE SESSION
        $_SESSION['pending_nonset'] = $pending;

        header("Location: input-non-set.php");
        exit();
    }

    // JIKA TIDAK ADA DUPLIKASI, LANGSUNG INSERT
    foreach ($pending as $row) {

        $stmt = mysqli_prepare($conn, "
            INSERT INTO tbl_transac
            (ncvs, style_name, category, status_set, size, qty,
             area, updated_by, status_transac, last_update)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        mysqli_stmt_bind_param(
            $stmt,
            "ssssssssss",
            $row['ncvs'],
            $row['style_name'],
            $row['category'],
            $row['status_set'],
            $row['size'],
            $row['qty'],
            $row['area'],
            $row['updated_by'],
            $row['status_transac'],
            $last_update
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    $_SESSION['green_notif'] = "Data berhasil disimpan.";

    header("Location: input-non-set.php");
    exit();
}

// ==========================================
// NON SET - KONFIRMASI UPDATE QTY
// ==========================================
if (isset($_POST['NonSet-confirm'])) {

    date_default_timezone_set('Asia/Jakarta');

    $pending = $_SESSION['pending_nonset'] ?? [];

    if (empty($pending)) {
        $_SESSION['red_notif'] = "Data konfirmasi tidak ditemukan!";
        header("Location: input-non-set.php");
        exit();
    }

    $last_update = date('Y-m-d H:i:s');
    $success = true;

    foreach ($pending as $i => $row) {

        if ($row['id'] !== null) {

            // UPDATE QTY DATA LAMA
            $new_qty = trim($_POST['new_qty'][$i] ?? '');

            if (!is_numeric($new_qty) || $new_qty <= 0) {
                $success = false;
                break;
            }

            $stmt = mysqli_prepare($conn, "
                UPDATE tbl_transac
                SET qty = ?,
                    updated_by = ?,
                    last_update = ?
                WHERE id_transac = ?
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "sssi",
                $new_qty,
                $row['updated_by'],
                $last_update,
                $row['id']
            );

        } else {

            // INSERT SIZE YANG BELUM ADA DUPLIKAT
            $stmt = mysqli_prepare($conn, "
                INSERT INTO tbl_transac
                (ncvs, style_name, category, status_set, size, qty,
                 area, updated_by, status_transac, last_update)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "ssssssssss",
                $row['ncvs'],
                $row['style_name'],
                $row['category'],
                $row['status_set'],
                $row['size'],
                $row['qty'],
                $row['area'],
                $row['updated_by'],
                $row['status_transac'],
                $last_update
            );
        }

        if (!mysqli_stmt_execute($stmt)) {
            $success = false;
            mysqli_stmt_close($stmt);
            break;
        }

        mysqli_stmt_close($stmt);
    }

    if ($success) {
        unset($_SESSION['pending_nonset']);
        $_SESSION['green_notif'] =
            "Data berhasil diproses. Qty duplikat berhasil diperbarui.";
    } else {
        $_SESSION['red_notif'] =
            "Proses gagal. Periksa kembali Qty dan koneksi database.";
    }

    header("Location: input-non-set.php");
    exit();
}


// ==========================================
// NON SET - BATAL KONFIRMASI
// ==========================================
if (isset($_POST['NonSet-cancel'])) {

    unset($_SESSION['pending_nonset']);

    $_SESSION['red_notif'] = "Proses input dibatalkan.";

    header("Location: input-non-set.php");
    exit();
}



// Update data NON-SET
if (isset($_POST['update-nonset'])) {

    // Ambil data wajib
    $id_transac = $_POST['id_transac'];
    $style_name = $_POST['style_name'];
    $category   = $_POST['category'];
    $size       = $_POST['size'];
    $area       = $_POST['area'];
    $qty        = $_POST['qty'];
    $updated_by = $_SESSION['username'] ?? 'system';

    // Validasi ID
    if (empty($id_transac)) {
        $_SESSION['green_notif'] = "Data gagal diperbarui.";
        header("Location: input-non-set.php");
        exit();
    }

    // Query UPDATE (hanya field yang boleh diedit)
    $query = "
        UPDATE tbl_transac
        SET
            style_name   = ?,
            category     = ?,
            size         = ?,
            area         = ?,
            qty          = ?,
            updated_by   = ?,
            last_update  = CURRENT_TIMESTAMP
        WHERE id_transac = ?
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param(
        "ssssssi",
        $style_name,
        $category,
        $size,
        $area,
        $qty,
        $updated_by,
        $id_transac
    );

    $adaData = $stmt->execute();

    // NOTIF (SESUAI REQUEST KAMU)
    $_SESSION['green_notif'] = 
        $adaData ? "Data berhasil disimpan." : "Tidak ada qty yang diinput.";

    $stmt->close();
    $conn->close();

    header("Location: input-non-set.php");
    exit();
}

// Delete Data NON Set
if (isset($_POST['delete-nonset'])) {

    $id_transac = $_POST['id_transac'];

    if (empty($id_transac)) {
        $_SESSION['green_notif'] = "Data gagal dihapus.";
        header("Location: input-non-set.php");
        exit();
    }

    $query = "DELETE FROM tbl_transac WHERE id_transac = ?";
    $stmt  = $conn->prepare($query);
    $stmt->bind_param("i", $id_transac);

    $adaData = $stmt->execute();

    // NOTIFIKASI (SESUAI POLA KAMU)
    $_SESSION['green_notif'] = 
        $adaData ? "Data berhasil dihapus." : "Data gagal dihapus.";

    $stmt->close();
    $conn->close();

    header("Location: input-non-set.php");
    exit();
}

// UPLOAD Master STYLE
if (isset($_POST['upload-data-style'])) {

    // pastikan autoload tersedia (jika belum di-include di file ini)
    if (file_exists(__DIR__ . '/vendor/autoload.php')) {
        require_once __DIR__ . '/vendor/autoload.php';
    }

    if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['red_notif'] = "Gagal upload file.";
        header("Location: input-style.php");
        exit;
    }

    $updated_by = mysqli_real_escape_string($conn, $_POST['updated_by']);
    $fileTmp    = $_FILES['file_csv']['tmp_name'];
    $fileName   = $_FILES['file_csv']['name'];

    if (!file_exists($fileTmp)) {
        $_SESSION['red_notif'] = "File tidak ditemukan.";
        header("Location: input-style.php");
        exit;
    }

    // detect extension
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $fileRows = [];

    if ($ext === "csv") {
        // CSV
        if (($fh = fopen($fileTmp, 'r')) === false) {
            $_SESSION['red_notif'] = "Gagal membuka CSV.";
            header("Location: input-style.php");
            exit;
        }
        // optional: apakah ada header? skip satu baris
        $maybeHeader = fgetcsv($fh);
        // if header looks like header (non-numeric etc) we keep skipping — for simplicity we already skip first row
        while (($row = fgetcsv($fh)) !== false) {
            $style = trim($row[0] ?? "");
            if ($style !== "") {
                $style = preg_replace('/^\xEF\xBB\xBF/', '', $style);
                $fileRows[] = $style;
            }
        }
        fclose($fh);

    } elseif ($ext === "xlsx" || $ext === "xls") {
        // Excel: use fully-qualified class name (no "use" inside block)
        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($fileTmp);
        } catch (\Throwable $e) {
            $_SESSION['red_notif'] = "Gagal membaca file Excel: " . $e->getMessage();
            header("Location: input-style.php");
            exit;
        }

        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true); // returns indexed array
        // If first row is header, skip it
        $skipHeader = true;
        foreach ($rows as $idx => $row) {
            if ($skipHeader) { $skipHeader = false; continue; }
            // For spreadsheets using numeric indexes, access A column:
            $style = "";
            if (is_array($row)) {
                // try column A or first element
                if (isset($row['A'])) $style = trim($row['A']);
                else {
                    // fallback: get first element value
                    $vals = array_values($row);
                    $style = trim($vals[0] ?? "");
                }
            }
            if ($style !== "") {
                $style = preg_replace('/^\xEF\xBB\xBF/', '', $style);
                $fileRows[] = $style;
            }
        }

    } else {
        $_SESSION['red_notif'] = "Format tidak didukung. Gunakan CSV / XLS / XLSX.";
        header("Location: input-style.php");
        exit;
    }

    // dedupe within file
    $seen = [];
    $uniqueRows = [];
    $fileDup = 0;
    foreach ($fileRows as $style) {
        $style = trim($style);
        if ($style === "") continue;
        if (isset($seen[$style])) { $fileDup++; continue; }
        $seen[$style] = 1;
        $uniqueRows[] = $style;
    }

    // prepared statements
    $checkSql = "SELECT id_master_style FROM tbl_master_style WHERE name_style = ?";
    $checkStmt = mysqli_prepare($conn, $checkSql);
    if (!$checkStmt) {
        $_SESSION['red_notif'] = "DB prepare error: " . mysqli_error($conn);
        header("Location: input-style.php");
        exit;
    }
    $insertSql = "INSERT INTO tbl_master_style (name_style, updated_by) VALUES (?, ?)";
    $insertStmt = mysqli_prepare($conn, $insertSql);
    if (!$insertStmt) {
        $_SESSION['red_notif'] = "DB prepare error: " . mysqli_error($conn);
        header("Location: input-style.php");
        exit;
    }

    $inserted = 0;
    $dbDup = 0;

    foreach ($uniqueRows as $style) {
        mysqli_stmt_bind_param($checkStmt, "s", $style);
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        if (mysqli_stmt_num_rows($checkStmt) > 0) {
            $dbDup++;
            continue;
        }

        mysqli_stmt_bind_param($insertStmt, "ss", $style, $updated_by);
        mysqli_stmt_execute($insertStmt);
        $inserted++;
    }

    // set notification
    if ($inserted > 0) {
        $_SESSION['green_notif'] =
            "Upload selesai.<br>Baru masuk: <b>$inserted</b><br>Duplikat dalam file: <b>$fileDup</b><br>Sudah ada di database: <b>$dbDup</b>";
    } else {
        $_SESSION['red_notif'] =
            "Tidak ada data baru.<br>Duplikat dalam file: <b>$fileDup</b><br>Sudah ada di database: <b>$dbDup</b>";
    }

    header("Location: input-style.php");
    exit;
}



// ==========================================
//  UPLOAD FINAL SO CSV
// ==========================================
if (isset($_POST['upload-final-data'])) {

    // ================================
    // VALIDASI FILE
    // ================================
    if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['red_notif'] = "Gagal upload file.";
        header("Location: input-final-data.php");
        exit;
    }

    $updated_by     = mysqli_real_escape_string($conn, $_POST['updated_by']);
    $status_transac = mysqli_real_escape_string($conn, $_POST['status_transac']);

    $filename = $_FILES['file_csv']['tmp_name'];
    if (!file_exists($filename)) {
        $_SESSION['red_notif'] = "File tidak ditemukan.";
        header("Location: input-final-data.php");
        exit;
    }

    // ================================
    // BACA CSV
    // ================================
    $file = fopen($filename, "r");

    // Lewati header
    fgetcsv($file);

    $seen     = []; // deteksi duplikat dalam file
    $fileRows = [];
    $fileDup  = 0;
    $fileOk   = 0;

    while (($row = fgetcsv($file)) !== false) {

        // Pastikan minimal 7 kolom
        $row = array_pad($row, 7, "");

        // Hilangkan BOM
        $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);

        // TRIM semua data
        $ncvs     = trim($row[0]);
        $style    = trim($row[1]);
        $size     = trim($row[2]);
        $qty      = trim($row[3]); // QTY STRING
        $category = trim($row[4]); // CATEGORY langsung pakai file
        $material = trim($row[5]);
        $area     = trim($row[6]);

        // Skip full blank row
        if ($ncvs === "" && $style === "" && $size === "") continue;

        // Format size menjadi 3 digit dengan awalan '0' jika tidak kosong
        if ($size !== "") {
            $size = str_pad($size, 3, "0", STR_PAD_LEFT);
        }

        // KEY unik untuk deteksi duplikat dalam file
        $key = "$ncvs|$style|$size|$category|$material|$area|$qty";

        if (isset($seen[$key])) {
            $fileDup++;
            continue;
        }

        $seen[$key] = 1;

        $fileRows[] = [
            $ncvs, $style, $size, $qty, $category, $material, $area
        ];

        $fileOk++;
    }

    fclose($file);

    // ================================
    // PREPARED STATEMENTS
    // ================================
    $checkSql = "
        SELECT id_transac FROM tbl_transac
        WHERE ncvs=? AND style_name=? AND size=? 
          AND category=? AND status_set=? AND area=? 
          AND qty=? AND status_transac=?
    ";
    $checkStmt = mysqli_prepare($conn, $checkSql);

    $insertSql = "
        INSERT INTO tbl_transac
        (ncvs, style_name, size, qty, category, status_set, area, updated_by, status_transac)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";
    $insertStmt = mysqli_prepare($conn, $insertSql);

    $inserted = 0;
    $dbDup    = 0;

    // ================================
    // PROSES DATA
    // ================================
    foreach ($fileRows as $r) {

        list($ncvs, $style, $size, $qty, $category, $material, $area) = $r;

        // === CEK APAKAH SUDAH ADA DI DATABASE ===
        mysqli_stmt_bind_param(
            $checkStmt,
            "ssssssss", // semua string
            $ncvs, $style, $size, $category, $material, $area, $qty, $status_transac
        );
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        if (mysqli_stmt_num_rows($checkStmt) > 0) {
            $dbDup++;
            continue;
        }

        // === INSERT DATA BARU ===
        mysqli_stmt_bind_param(
            $insertStmt,
            "sssssssss", // semua string!
            $ncvs, $style, $size, $qty,
            $category, $material, $area,
            $updated_by, $status_transac
        );
        mysqli_stmt_execute($insertStmt);

        $inserted++;
    }

    // ================================
    // NOTIF
    // ================================
    if ($inserted > 0) {
        $_SESSION['green_notif'] =
        "Upload selesai.<br>
         Data baru masuk: <b>$inserted</b><br>
         Duplikat dalam file: <b>$fileDup</b><br>
         Duplikat database: <b>$dbDup</b>";
    } else {
        $_SESSION['red_notif'] =
        "Tidak ada data baru yang masuk.<br>
         Duplikat dalam file: <b>$fileDup</b><br>
         Duplikat database: <b>$dbDup</b>";
    }

    header("Location: input-final-data.php");
    exit;
}


// ==========================================
//  UPLOAD DATA AWAL SUPERMARKET
// ==========================================
if (isset($_POST['upload-data-sm'])) {

    // ================================
    // VALIDASI FILE
    // ================================
    if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['red_notif'] = "Gagal upload file.";
        header("Location: input-sm.php");
        exit;
    }

    $updated_by = mysqli_real_escape_string($conn, $_POST['updated_by']);
    $status_transac = mysqli_real_escape_string($conn, $_POST['status_transac']);
    $filename = $_FILES['file_csv']['tmp_name'];

    if (!file_exists($filename)) {
        $_SESSION['red_notif'] = "File tidak ditemukan.";
        header("Location: input-sm.php");
        exit;
    }

    // ================================
    // BACA CSV & GROUPING (SUM QTY)
    // ================================
    $file = fopen($filename, "r");

    // Lewati header
    fgetcsv($file);

    $groupedRows = []; // Menyimpan data yang sudah digabung & di-SUM
    $fileMerged = 0;   // Menghitung jumlah baris yang digabung/dijumlahkan

    while (($row = fgetcsv($file)) !== false) {

        // Pastikan minimal 7 kolom
        $row = array_pad($row, 7, "");

        // Hilangkan BOM
        $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);

        // TRIM semua data
        $ncvs     = trim($row[0]);
        $style    = trim($row[1]);
        $size     = trim($row[2]);
        $qty      = (int) trim($row[3]); // Ubah ke integer/float agar bisa dijumlahkan
        $category = trim($row[4]);
        $material = trim($row[5]);
        $area     = trim($row[6]);

        // Skip full blank row
        if ($ncvs === "" && $style === "" && $size === "") continue;

        // Format size menjadi 3 digit dengan awalan '0' jika tidak kosong
        if ($size !== "") {
            $size = str_pad($size, 3, "0", STR_PAD_LEFT);
        }

        // KEY unik TANPA $qty (agar baris dengan ncvs, style, dll yang sama bisa di-SUM)
        $key = "$ncvs|$style|$size|$category|$material|$area";

        if (isset($groupedRows[$key])) {
            // Jika kombinasi sudah ada, jumlahkan QTY-nya
            $groupedRows[$key]['qty'] += $qty;
            $fileMerged++;
        } else {
            // Jika belum ada, buat entri baru
            $groupedRows[$key] = [
                'ncvs'     => $ncvs,
                'style'    => $style,
                'size'     => $size,
                'qty'      => $qty,
                'category' => $category,
                'material' => $material,
                'area'     => $area
            ];
        }
    }

    fclose($file);

    // ================================
    // PREPARED STATEMENTS
    // ================================
    $checkSql = "
        SELECT id_transac FROM tbl_transac 
        WHERE ncvs=? AND style_name=? AND size=? AND category=? AND status_set=? AND area=? AND qty=? AND status_transac=?
    ";
    $checkStmt = mysqli_prepare($conn, $checkSql);

    $insertSql = "
        INSERT INTO tbl_transac (ncvs, style_name, size, qty, category, status_set, area, updated_by, status_transac)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";
    $insertStmt = mysqli_prepare($conn, $insertSql);

    $inserted = 0;
    $dbDup = 0;

    // ================================
    // PROSES DATA
    // ================================
    foreach ($groupedRows as $r) {

        $ncvs     = $r['ncvs'];
        $style    = $r['style'];
        $size     = $r['size'];
        $qty      = (string) $r['qty']; // Kembalikan ke string sesuai binding parameter
        $category = $r['category'];
        $material = $r['material'];
        $area     = $r['area'];

        // === CEK APAKAH SUDAH ADA DI DATABASE ===
        mysqli_stmt_bind_param(
            $checkStmt,
            "ssssssss",
            $ncvs, $style, $size, $category, $material, $area, $qty, $status_transac
        );
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        if (mysqli_stmt_num_rows($checkStmt) > 0) {
            $dbDup++;
            continue;
        }

        // === INSERT DATA BARU ===
        mysqli_stmt_bind_param(
            $insertStmt,
            "sssssssss",
            $ncvs, $style, $size, $qty, $category, $material, $area, $updated_by, $status_transac
        );
        mysqli_stmt_execute($insertStmt);
        $inserted++;
    }

    // ================================
    // NOTIF
    // ================================
    if ($inserted > 0) {
        $_SESSION['green_notif'] = "Upload selesai.<br>
        Data baru masuk: <b>$inserted</b><br>
        Baris digabung (SUM): <b>$fileMerged</b><br>
        Duplikat database: <b>$dbDup</b>";
    } else {
        $_SESSION['red_notif'] = "Tidak ada data baru yang masuk.<br>
        Baris digabung (SUM): <b>$fileMerged</b><br>
        Duplikat database: <b>$dbDup</b>";
    }

    header("Location: input-sm.php");
    exit;
}


?>
