<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

$kota   = trim($_GET['kota'] ?? 'Bandung');
$bulan  = (int) ($_GET['bulan'] ?? date('n'));
$tahun  = (int) ($_GET['tahun'] ?? date('Y'));
$jamNow = date('H:i:s');

if ($bulan < 1 || $bulan > 12) {
    $bulan = (int) date('n');
}
if ($tahun < 2000 || $tahun > 2100) {
    $tahun = (int) date('Y');
}

$periodePrefix = sprintf('%04d-%02d-%%', $tahun, $bulan);

$stmt = $conn->prepare("
    SELECT id, kota, tanggal, subuh, dzuhur, ashar, maghrib, isya
    FROM jadwal_sholat
    WHERE kota = ? AND tanggal LIKE ?
    ORDER BY tanggal ASC
");
$stmt->bind_param('ss', $kota, $periodePrefix);
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
$jadwalHariIni = null;
$todayStr = date('Y-m-d');

while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
    if ($row['tanggal'] === $todayStr) {
        $jadwalHariIni = $row;
    }
}
$stmt->close();

if (!$jadwalHariIni) {
    $stmtToday = $conn->prepare("
        SELECT id, kota, tanggal, subuh, dzuhur, ashar, maghrib, isya
        FROM jadwal_sholat
        WHERE kota = ? AND tanggal = ?
        LIMIT 1
    ");
    $stmtToday->bind_param('ss', $kota, $todayStr);
    $stmtToday->execute();
    $jadwalHariIni = $stmtToday->get_result()->fetch_assoc();
    $stmtToday->close();
}

$sholatBerikutnya = null;
if ($jadwalHariIni) {
    $daftarWaktu = [
        'subuh'   => 'Subuh',
        'dzuhur'  => 'Dzuhur',
        'ashar'   => 'Ashar',
        'maghrib' => 'Maghrib',
        'isya'    => 'Isya',
    ];

    $nextKey   = 'subuh';
    $nextNama  = 'Subuh';
    $nextWaktu = $jadwalHariIni['subuh'];
    $besok     = true;

    foreach ($daftarWaktu as $kolom => $label) {
        if ($jadwalHariIni[$kolom] > $jamNow) {
            $nextKey   = $kolom;
            $nextNama  = $label;
            $nextWaktu = $jadwalHariIni[$kolom];
            $besok     = false;
            break;
        }
    }

    $sholatBerikutnya = [
        'key'       => $nextKey,
        'nama'      => $nextNama,
        'jam'       => substr($nextWaktu, 0, 5),
        'jam_penuh' => $nextWaktu,
        'besok'     => $besok,
    ];
}

kirimJson(200, [
    'status'            => 'success',
    'kota'              => $kota,
    'bulan'             => $bulan,
    'tahun'             => $tahun,
    'server_time'       => $jamNow,
    'jadwal'            => $jadwalHariIni,
    'sholat_berikutnya' => $sholatBerikutnya,
    'data'              => $rows,
]);