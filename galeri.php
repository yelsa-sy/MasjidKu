<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

function formatTanggalMySQL(string $tgl): string
{
    $tgl = trim($tgl);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        return $tgl;
    }
    $bulanIndo = [
        'januari' => '01', 'februari' => '02', 'maret' => '03', 'april' => '04',
        'mei' => '05', 'juni' => '06', 'juli' => '07', 'agustus' => '08',
        'september' => '09', 'oktober' => '10', 'november' => '11', 'desember' => '12',
    ];
    if (preg_match('/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/', $tgl, $m)) {
        $bln = $bulanIndo[strtolower($m[2])] ?? '01';
        return sprintf('%04d-%s-%02d', (int) $m[3], $bln, (int) $m[1]);
    }
    $ts = strtotime($tgl);
    return $ts ? date('Y-m-d', $ts) : date('Y-m-d');
}

try {
    $kolomTersedia = [];
    $metaKolom     = [];
    $colRes        = $conn->query("SHOW COLUMNS FROM galeri");
    if ($colRes) {
        while ($c = $colRes->fetch_assoc()) {
            $kolomTersedia[] = $c['Field'];
            $metaKolom[$c['Field']] = $c;
        }
    }

    $colJudul    = in_array('judul', $kolomTersedia, true) ? 'judul' : (in_array('nama_kegiatan', $kolomTersedia, true) ? 'nama_kegiatan' : 'judul');
    $colTanggal  = in_array('tanggal', $kolomTersedia, true) ? 'tanggal' : (in_array('tgl_kegiatan', $kolomTersedia, true) ? 'tgl_kegiatan' : '');
    $colKategori = in_array('kategori', $kolomTersedia, true) ? 'kategori' : '';
    $colKet      = in_array('keterangan', $kolomTersedia, true) ? 'keterangan' : (in_array('deskripsi', $kolomTersedia, true) ? 'deskripsi' : (in_array('ringkasan', $kolomTersedia, true) ? 'ringkasan' : ''));
    $colGambar   = in_array('gambar', $kolomTersedia, true) ? 'gambar' : (in_array('foto', $kolomTersedia, true) ? 'foto' : (in_array('image', $kolomTersedia, true) ? 'image' : ''));

    // =========================================================================
    // 1. SIMPAN / UBAH / HAPUS DOKUMENTASI (POST)
    // =========================================================================
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body   = ambilInputBody();
        $action = $body['action'] ?? 'create';
        $id     = (int) ($body['id'] ?? 0);

        if ($action === 'delete' && $id > 0) {
            $stmt = $conn->prepare("DELETE FROM galeri WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
            kirimJson(200, ['status' => 'success', 'message' => 'Dokumentasi dihapus']);
        }

        $judul      = trim((string) ($body['judul'] ?? ''));
        $tanggal    = formatTanggalMySQL((string) ($body['tanggal'] ?? ''));
        $kategori   = trim((string) ($body['kategori'] ?? 'Kegiatan umum'));
        $keterangan = trim((string) ($body['keterangan'] ?? ''));
        $gambarBaru = simpanUploadFile('gambar_file', 'galeri');

        if ($judul === '') {
            kirimJson(400, ['status' => 'error', 'message' => 'Judul kegiatan wajib diisi']);
        }

        // Cocokkan nilai kategori jika kolom kategori di database bertipe ENUM
        if ($colKategori !== '' && isset($metaKolom[$colKategori])) {
            $tipeKat = $metaKolom[$colKategori]['Type'] ?? '';
            if (stripos($tipeKat, 'enum(') === 0 && preg_match_all("/'([^']+)'/", $tipeKat, $matches)) {
                $opsiEnum = $matches[1];
                $cocok = null;
                foreach ($opsiEnum as $opsi) {
                    if (strcasecmp($opsi, $kategori) === 0) {
                        $cocok = $opsi;
                        break;
                    }
                }
                $kategori = $cocok ?? $opsiEnum[0];
            }
        }

        $dataRow = [$colJudul => $judul];
        if ($colTanggal !== '')  $dataRow[$colTanggal]  = $tanggal;
        if ($colKategori !== '') $dataRow[$colKategori] = $kategori;
        if ($colKet !== '')      $dataRow[$colKet]      = $keterangan;
        if ($colGambar !== '' && ($gambarBaru !== '' || $action === 'create')) {
            $dataRow[$colGambar] = $gambarBaru;
        }

        if ($action === 'update' && $id > 0) {
            $fields    = array_keys($dataRow);
            $values    = array_values($dataRow);
            $setClause = implode(', ', array_map(fn($f) => "{$f} = ?", $fields));
            $types     = str_repeat('s', count($values)) . 'i';
            $values[]  = $id;

            $stmt = $conn->prepare("UPDATE galeri SET {$setClause} WHERE id = ?");
            $stmt->bind_param($types, ...$values);
            $stmt->execute();
            $stmt->close();

            kirimJson(200, ['status' => 'success', 'message' => 'Dokumentasi diperbarui']);
        }

        // Isi otomatis kolom NOT NULL tanpa default (misal user_id / slug) saat INSERT
        foreach ($metaKolom as $field => $info) {
            if (isset($dataRow[$field])) continue;
            if (($info['Null'] ?? '') === 'NO' && $info['Default'] === null && stripos($info['Extra'] ?? '', 'auto_increment') === false) {
                $t = strtolower($info['Type'] ?? '');
                if ($field === 'slug') {
                    $slugBase = preg_replace('/[\s-]+/', '-', trim(preg_replace('/[^a-z0-9\s-]/', '', strtolower($judul))));
                    $dataRow[$field] = ($slugBase ?: 'galeri') . '-' . time();
                } elseif (str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'float')) {
                    $dataRow[$field] = 1;
                } elseif (str_contains($t, 'datetime') || str_contains($t, 'timestamp')) {
                    $dataRow[$field] = date('Y-m-d H:i:s');
                } elseif (str_contains($t, 'date')) {
                    $dataRow[$field] = date('Y-m-d');
                } else {
                    $dataRow[$field] = '';
                }
            }
        }

        $fields       = array_keys($dataRow);
        $values       = array_values($dataRow);
        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        $types        = '';
        foreach ($values as $v) {
            $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
        }

        $stmt = $conn->prepare("INSERT INTO galeri (" . implode(', ', $fields) . ") VALUES ({$placeholders})");
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $newId = $conn->insert_id;
        $stmt->close();

        kirimJson(201, ['status' => 'success', 'message' => 'Dokumentasi berhasil diunggah', 'id' => $newId]);
    }

    // =========================================================================
    // 2. AMBIL DAFTAR DOKUMENTASI (GET)
    // =========================================================================
    $orderBy = in_array('id', $kolomTersedia, true) ? 'id DESC' : '1 DESC';
    $res     = $conn->query("SELECT * FROM galeri ORDER BY {$orderBy}");
    $rows    = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    kirimJson(200, ['status' => 'success', 'data' => $rows]);
} catch (Throwable $e) {
    kirimJson(500, ['status' => 'error', 'message' => 'Error DB Galeri: ' . $e->getMessage()]);
}