<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

// Buat tabel jadwal_marbot otomatis jika belum ada di database
$conn->query("
    CREATE TABLE IF NOT EXISTS jadwal_marbot (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hari VARCHAR(20) NOT NULL UNIQUE,
        subuh VARCHAR(100) DEFAULT '',
        siang VARCHAR(100) DEFAULT '',
        malam VARCHAR(100) DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$cek = $conn->query("SELECT COUNT(*) AS jml FROM jadwal_marbot");
if ($cek && (int) $cek->fetch_assoc()['jml'] === 0) {
    $conn->query("
        INSERT INTO jadwal_marbot (hari, subuh, siang, malam) VALUES
        ('Senin', 'Ustadz Ahmad', 'Kang Ridwan', 'Pak Hasan'),
        ('Selasa', 'Kang Yusuf', 'Pak Dedi', 'Ustadz Budi'),
        ('Rabu', 'Pak Hasan', 'Kang Ridwan', ''),
        ('Kamis', 'Ustadz Ahmad', 'Pak Dedi', 'Kang Yusuf'),
        ('Jumat', '', 'Ustadz Budi', 'Pak Hasan'),
        ('Sabtu', 'Kang Yusuf', '', 'Kang Ridwan'),
        ('Minggu', 'Pak Dedi', 'Ustadz Ahmad', 'Ustadz Budi')
    ");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = ambilInputBody();
    $jadwal = $body['jadwal'] ?? [];
    if (is_array($jadwal)) {
        $stmt = $conn->prepare("
            INSERT INTO jadwal_marbot (hari, subuh, siang, malam)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE subuh = VALUES(subuh), siang = VALUES(siang), malam = VALUES(malam)
        ");
        foreach ($jadwal as $row) {
            $hari  = trim((string) ($row['hari'] ?? ''));
            $subuh = trim((string) ($row['subuh'] ?? ''));
            $siang = trim((string) ($row['siang'] ?? ''));
            $malam = trim((string) ($row['malam'] ?? ''));
            if ($hari !== '') {
                $stmt->bind_param('ssss', $hari, $subuh, $siang, $malam);
                $stmt->execute();
            }
        }
        $stmt->close();
    }
    kirimJson(200, ['status' => 'success', 'message' => 'Jadwal marbot tersimpan']);
}

$res = $conn->query("SELECT id, hari, subuh, siang, malam FROM jadwal_marbot ORDER BY id ASC");
$rows = [];
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
}

kirimJson(200, ['status' => 'success', 'data' => $rows]);