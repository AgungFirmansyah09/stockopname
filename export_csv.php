<?php
require_once __DIR__ . '/function.php';

if (!isset($_GET['ncvs']) || $_GET['ncvs'] === "") {
    die("Parameter NCVS tidak ada.");
}

$NCVS = mysqli_real_escape_string($conn, $_GET['ncvs']);
$areaParam = $_GET['area'] ?? '';

// === BANGUN KONDISI FILTER AREA ===
$areaCondition = "";
if (!empty($areaParam)) {
    $areaArray = array_map(function($item) use ($conn) {
        return "'" . mysqli_real_escape_string($conn, trim($item)) . "'";
    }, explode(',', $areaParam));

    $areaIn = implode(',', $areaArray);
    $areaCondition = " AND area IN ($areaIn) ";
}

$sql = "
    SELECT ncvs, area, style_name, size, qty, category, status_set
    FROM tbl_transac
    WHERE status_transac='For_Validation'
      AND ncvs='$NCVS'
      $areaCondition
    ORDER BY
        FIELD(area,
            'Area-SM1',
            'Area-SM2',
            'Area-Lasting',
            'Area-Cementing',
            'Area-Cementing-1',
            'Area-Cementing-2',
            'Area-Cementing-3',
            'Area-Finishing',
            'Area-CTPAT',
            'Area-CTPAT-2'
        ),
        CASE
            WHEN status_set = 'SET' THEN 1
            WHEN status_set = 'NON-SET' THEN 2
            ELSE 3
        END,
        CASE
            WHEN category LIKE 'SA.UPR.%' THEN 1
            WHEN category LIKE 'SA.BTM.%' THEN 2
            WHEN category LIKE 'SA.UCI.%' THEN 3
            WHEN category LIKE 'SA.UTS.%' THEN 4
            ELSE 5
        END,
        style_name ASC,
        category ASC,
        size ASC,
        last_update DESC
";

$query = mysqli_query($conn, $sql);

if (!$query) {
    die("ERROR QUERY: " . mysqli_error($conn));
}

if (mysqli_num_rows($query) == 0) {
    die("DATA TIDAK DITEMUKAN UNTUK NCVS = $NCVS");
}

header("Content-Type: text/csv");
header("Content-Disposition: attachment; filename=stock_opname_$NCVS.csv");
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen('php://output', 'w');

fputcsv($output, [
    'NCVS', 'STYLE', 'SIZE', 'QTY', 'ORACLE CODE', 'MATERIAL SET', 'AREA'
]);

while ($row = mysqli_fetch_assoc($query)) {

    $oracle = "{$row['category']}";

    fputcsv($output, [
        $row['ncvs'],
        $row['style_name'],
        $row['size'],
        $row['qty'],
        $oracle,
        $row['status_set'],
        $row['area']
    ]);
}

fclose($output);
exit;
