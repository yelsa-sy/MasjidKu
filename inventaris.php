<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

$kolomTersedia = [];
$colRes = $conn->query("SHOW COLUMNS FROM inventaris_masjid");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $kolomTersedia[] = $c['Field'];
    }
}

$colKode     = in_array('kode', $kolomTersedia, true) ? 'kode' : (in_array('kode_barang', $kolomTersedia, true) ? 'kode_barang' : '');
$colNama     = in_array('nama_barang', $kolomTersedia, true) ? 'nama_barang' : 'nama';
$colTotal    = in_array('jumlah', $kolomTersedia, true) ? 'jumlah' : (in_array('total', $kolomTersedia, true) ? 'total' : 'jumlah_total');
$colTersedia = in_array('tersedia', $kolomTersedia, true) ? 'tersedia' : (in_array('jumlah_tersedia', $kolomTersedia, true) ? 'jumlah_tersedia' : '');
$colKondisi  = in_array('kondisi', $kolomTersedia, true) ? 'kondisi' : 'status';
$colLokasi   = in_array('lokasi', $kolomTersedia, true) ? 'lokasi' : (in_array('keterangan', $kolomTersedia, true) ? 'keterangan' : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = ambilInputBody();
    $action = $body['action'] ?? 'create';
    $id     = (int) ($body['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $stmt = $conn->prepare("DELETE FROM inventaris_masjid WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        kirimJson(200, ['status' => 'success', 'message' => 'Barang dihapus']);
    }

    $kode     = trim((string) ($body['kode'] ?? ''));
    $nama     = trim((string) ($body['nama_barang'] ?? $body['nama'] ?? ''));
    $total    = (int) ($body['jumlah'] ?? $body['total'] ?? 0);
    $tersedia = (int) ($body['tersedia'] ?? $total);
    $kondisi  = trim((string) ($body['kondisi'] ?? 'Baik'));
    $lokasi   = trim((string) ($body['lokasi'] ?? ''));

    if ($nama === '' || $total <= 0) {
        kirimJson(400, ['status' => 'error', 'message' => 'Nama barang dan jumlah wajib diisi']);
    }

    $fields = [$colNama, $colTotal, $colKondisi];
    $values = [$nama, $total, $kondisi];
    $types  = 'sis';

    if ($colKode !== '') {
        $fields[] = $colKode;
        $values[] = $kode;
        $types   .= 's';
    }
    if ($colTersedia !== '') {
        $fields[] = $colTersedia;
        $values[] = $tersedia;
        $types   .= 'i';
    }
    if ($colLokasi !== '') {
        $fields[] = $colLokasi;
        $values[] = $lokasi;
        $types   .= 's';
    }

    if ($action === 'update' && $id > 0) {
        $setClause = implode(', ', array_map(fn($f) => "{$f} = ?", $fields));
        $values[] = $id;
        $types   .= 'i';
        $stmt = $conn->prepare("UPDATE inventaris_masjid SET {$setClause} WHERE id = ?");
        $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()) {
            kirimJson(500, ['status' => 'error', 'message' => 'Gagal memperbarui inventaris: ' . $stmt->error]);
        }
        $stmt->close();
        kirimJson(200, ['status' => 'success', 'message' => 'Inventaris diperbarui']);
    } else {
        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        $stmt = $conn->prepare("INSERT INTO inventaris_masjid (" . implode(', ', $fields) . ") VALUES ({$placeholders})");
        $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()) {
            kirimJson(500, ['status' => 'error', 'message' => 'Gagal menambah inventaris: ' . $stmt->error]);
        }
        $stmt->close();
        kirimJson(201, ['status' => 'success', 'message' => 'Inventaris ditambahkan']);
    }
}

$orderBy = in_array('id', $kolomTersedia, true) ? 'id ASC' : '1 ASC';
$res = $conn->query("SELECT * FROM inventaris_masjid ORDER BY {$orderBy}");
$rows = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
}

kirimJson(200, ['status' => 'success', 'data' => $rows]);