<?php
/*
 * import-user.php
 * Membutuhkan PhpSpreadsheet:
 * composer require phpoffice/phpspreadsheet
 *
 * Pastikan file koneksi database yang mendefinisikan $conn dimuat sebelum
 * handler ini dijalankan. Contoh: require_once __DIR__ . '/function.php';
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

// function.php menyediakan koneksi $conn dan handler submit manual.
// Pada request import, handler submit-user tidak aktif karena tombolnya berbeda.
require_once __DIR__ . '/function.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Koneksi database ($conn) belum tersedia. Muat file koneksi database terlebih dahulu.');
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    exit('Library PhpSpreadsheet belum terpasang. Jalankan: composer require phpoffice/phpspreadsheet');
}
require_once $autoload;

use PhpOffice\PhpSpreadsheet\IOFactory;

function userImportRedirect(string $message, string $type = 'red'): void {
    $_SESSION[$type . '_notif'] = $message;
    header('Location: input-data-user.php');
    exit;
}

function readUserExcel(string $path): array {
    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getActiveSheet();
    $rows = $sheet->toArray(null, true, true, true);

    if (count($rows) < 2) {
        throw new RuntimeException('File Excel belum berisi data user.');
    }

    $header = array_map(
        static fn($v) => strtolower(trim((string)$v)),
        array_values($rows[1] ?? [])
    );
    $required = ['username', 'nik_user', 'name_ncvs', 'authorize'];
    foreach ($required as $column) {
        if (!in_array($column, $header, true)) {
            throw new RuntimeException('Kolom wajib tidak ditemukan: ' . $column);
        }
    }

    $indexes = array_flip($header);
    $data = [];
    foreach (array_slice($rows, 1, null, true) as $rowNumber => $row) {
        $values = array_values($row);
        $item = [];
        foreach ($required as $column) {
            $item[$column] = trim((string)($values[$indexes[$column]] ?? ''));
        }

        if (implode('', $item) === '') {
            continue;
        }
        $item['_row'] = $rowNumber;
        $data[] = $item;
    }
    return $data;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method tidak diizinkan.');
}

/* Tahap 1: Upload dan validasi awal, simpan data preview di session. */
if (isset($_POST['preview_users'])) {
    if (!isset($_FILES['file_user']) || $_FILES['file_user']['error'] !== UPLOAD_ERR_OK) {
        userImportRedirect('File Excel gagal diunggah.');
    }

    $file = $_FILES['file_user'];
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($extension !== 'xlsx' || $file['size'] > 5 * 1024 * 1024) {
        userImportRedirect('Gunakan file .xlsx dengan ukuran maksimal 5 MB.');
    }

    try {
        $users = readUserExcel($file['tmp_name']);
    } catch (Throwable $e) {
        userImportRedirect('File tidak dapat dibaca: ' . $e->getMessage());
    }

    if (!$users) {
        userImportRedirect('Tidak ada baris user yang dapat diproses.');
    }

    $seenUsername = [];
    $seenNik = [];
    $valid = [];
    $errors = [];

    $check = $conn->prepare(
        'SELECT username, nik_user FROM tbl_user WHERE username = ? OR nik_user = ?'
    );
    if (!$check) {
        userImportRedirect('Gagal menyiapkan pemeriksaan duplikasi database.');
    }

    foreach ($users as $user) {
        $rowNo = (int)$user['_row'];
        $username = $user['username'];
        $nik = $user['nik_user'];
        $issues = [];

        foreach (['username', 'nik_user', 'name_ncvs', 'authorize'] as $field) {
            if ($user[$field] === '') $issues[] = $field . ' wajib diisi';
        }

        if ($username !== '') {
            $key = mb_strtolower($username);
            if (isset($seenUsername[$key])) $issues[] = 'Username duplikat di file';
            $seenUsername[$key] = true;
        }
        if ($nik !== '') {
            if (isset($seenNik[$nik])) $issues[] = 'NIK duplikat di file';
            $seenNik[$nik] = true;
        }

        $check->bind_param('ss', $username, $nik);
        $check->execute();
        $existing = $check->get_result();
        if ($existing && $existing->num_rows > 0) {
            while ($found = $existing->fetch_assoc()) {
                if ($found['username'] === $username) $issues[] = 'Username sudah terdaftar';
                if ($found['nik_user'] === $nik) $issues[] = 'NIK sudah terdaftar';
            }
        }

        if ($issues) {
            $errors[] = ['row' => $rowNo, 'username' => $username, 'nik_user' => $nik, 'reason' => implode('; ', array_unique($issues))];
        } else {
            unset($user['_row']);
            $valid[] = $user;
        }
    }
    $check->close();

    $_SESSION['user_import_preview'] = $valid;
    $_SESSION['user_import_errors'] = $errors;
    $_SESSION['user_import_updated_by'] = trim((string)($_POST['updated_by'] ?? ''));
    $_SESSION['user_import_token'] = bin2hex(random_bytes(24));

    header('Location: input-data-user.php?import_preview=1');
    exit;
}

/* Tahap 2: Submit. Hanya baris valid dari preview yang disimpan. */
if (isset($_POST['submit_import_users'])) {
    $token = (string)($_POST['import_token'] ?? '');
    if (
        empty($_SESSION['user_import_token']) ||
        !hash_equals($_SESSION['user_import_token'], $token)
    ) {
        userImportRedirect('Sesi preview tidak valid. Silakan upload ulang.');
    }

    $users = $_SESSION['user_import_preview'] ?? [];
    if (!$users) {
        userImportRedirect('Tidak ada user valid untuk disimpan.');
    }

    $updatedBy = (string)($_SESSION['user_import_updated_by'] ?? '');
    $password = '123456'; // Mengikuti mekanisme submit-user lama.
    $lastUpdate = date('Y-m-d H:i:s');

    $insert = $conn->prepare(
        'INSERT INTO tbl_user (username, nik_user, password, authorize, name_ncvs, updated_by, `last_update`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$insert) {
        userImportRedirect('Gagal menyiapkan query penyimpanan user.');
    }

    $saved = 0;
    $skipped = 0;
    $conn->begin_transaction();

    try {
        foreach ($users as $user) {
            $username = $user['username'];
            $nik = $user['nik_user'];
            $authorize = $user['authorize'];
            $nameNcvs = $user['name_ncvs'];

            $insert->bind_param(
                'sssssss',
                $username, $nik, $password, $authorize, $nameNcvs, $updatedBy, $lastUpdate
            );

            if (!$insert->execute()) {
                // Duplikasi yang muncul setelah preview tidak menghentikan baris lainnya.
                if ($insert->errno === 1062) {
                    $skipped++;
                    continue;
                }
                throw new RuntimeException($insert->error);
            }
            $saved++;
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        $insert->close();
        userImportRedirect('Import dibatalkan karena kesalahan database: ' . $e->getMessage());
    }

    $insert->close();
    unset(
        $_SESSION['user_import_preview'],
        $_SESSION['user_import_errors'],
        $_SESSION['user_import_updated_by'],
        $_SESSION['user_import_token']
    );

    $message = "Import selesai. Berhasil: {$saved} user.";
    if ($skipped) $message .= " Dilewati karena duplikat saat submit: {$skipped} user.";
    userImportRedirect($message, 'green');
}

userImportRedirect('Aksi import tidak dikenali.');
