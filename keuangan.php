<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

try {
    $kolomTx     = [];
    $metaKolomTx = [];
    $resCol      = $conn->query("SHOW COLUMNS FROM transaksi_keuangan");
    if ($resCol) {
        while ($r = $resCol->fetch_assoc()) {
            $kolomTx[] = $r['Field'];
            $metaKolomTx[$r['Field']] = $r;
        }
    }

    $colTgl      = in_array('tanggal', $kolomTx, true) ? 'tanggal' : (in_array('tgl_transaksi', $kolomTx, true) ? 'tgl_transaksi' : 'tanggal');
    $colJenis    = in_array('jenis', $kolomTx, true) ? 'jenis' : 'tipe';
    $colNominal  = in_array('nominal', $kolomTx, true) ? 'nominal' : 'jumlah';
    $colKategori = in_array('kategori', $kolomTx, true) ? 'kategori' : (in_array('sumber', $kolomTx, true) ? 'sumber' : '');
    $colKet      = in_array('keterangan', $kolomTx, true) ? 'keterangan' : (in_array('deskripsi', $kolomTx, true) ? 'deskripsi' : '');
    $colBukti    = in_array('bukti', $kolomTx, true) ? 'bukti' : (in_array('nota', $kolomTx, true) ? 'nota' : (in_array('gambar', $kolomTx, true) ? 'gambar' : ''));

    // =========================================================================
    // 1. PROSES SIMPAN TRANSAKSI BARU (POST)
    // =========================================================================
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body     = ambilInputBody();
        $jenisRaw = strtolower(trim((string) ($body['jenis'] ?? 'masuk')));
        $isMasuk  = in_array($jenisRaw, ['masuk', 'pemasukan'], true);

        $tipeJenis  = $metaKolomTx[$colJenis]['Type'] ?? '';
        $pakaiMasuk = stripos($tipeJenis, "'masuk'") !== false;
        $jenisDb    = $pakaiMasuk ? ($isMasuk ? 'masuk' : 'keluar') : ($isMasuk ? 'pemasukan' : 'pengeluaran');

        $nominal    = (float) ($body['nominal'] ?? 0);
        $kategori   = trim((string) ($body['kategori'] ?? 'Umum'));
        $tanggal    = trim((string) ($body['tanggal'] ?? date('Y-m-d')));
        $keterangan = trim((string) ($body['keterangan'] ?? $kategori));
        $buktiPath  = simpanUploadFile('bukti_file', 'nota');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        if ($nominal <= 0) {
            kirimJson(400, ['status' => 'error', 'message' => 'Nominal transaksi harus lebih dari 0']);
        }

        // Sesuaikan nilai kategori jika kolom kategori di database bertipe ENUM
        if ($colKategori !== '' && isset($metaKolomTx[$colKategori])) {
            $tipeKat = $metaKolomTx[$colKategori]['Type'] ?? '';
            if (stripos($tipeKat, 'enum(') === 0 && preg_match_all("/'([^']+)'/", $tipeKat, $matches)) {
                $opsiEnum = $matches[1];
                if (!in_array($kategori, $opsiEnum, true)) {
                    $kategori = $opsiEnum[0];
                }
            }
        }

        $dataInsert = [
            $colTgl     => $tanggal,
            $colJenis   => $jenisDb,
            $colNominal => $nominal,
        ];
        if ($colKategori !== '') $dataInsert[$colKategori] = $kategori;
        if ($colKet !== '')      $dataInsert[$colKet]      = $keterangan;
        if ($colBukti !== '')    $dataInsert[$colBukti]    = $buktiPath;

        // Isi otomatis kolom NOT NULL tanpa default (misalnya user_id) agar tidak ditolak MySQL
        foreach ($metaKolomTx as $field => $info) {
            if (isset($dataInsert[$field])) continue;
            if (($info['Null'] ?? '') === 'NO' && $info['Default'] === null && stripos($info['Extra'] ?? '', 'auto_increment') === false) {
                $t = strtolower($info['Type'] ?? '');
                if (str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'float')) {
                    $dataInsert[$field] = 1;
                } elseif (str_contains($t, 'datetime') || str_contains($t, 'timestamp')) {
                    $dataInsert[$field] = date('Y-m-d H:i:s');
                } elseif (str_contains($t, 'date')) {
                    $dataInsert[$field] = date('Y-m-d');
                } else {
                    $dataInsert[$field] = '';
                }
            }
        }

        $fields       = array_keys($dataInsert);
        $values       = array_values($dataInsert);
        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        $types        = '';
        foreach ($values as $v) {
            $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
        }

        $sql  = "INSERT INTO transaksi_keuangan (" . implode(', ', $fields) . ") VALUES ({$placeholders})";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $newId = $conn->insert_id;
        $stmt->close();

        kirimJson(201, ['status' => 'success', 'message' => 'Transaksi berhasil disimpan', 'id' => $newId]);
    }

    // =========================================================================
    // 2. PROSES AMBIL DATA (GET)
    // =========================================================================
    $tanggalInput = trim($_GET['tanggal'] ?? date('Y-m-d'));
    $periodeInput = trim($_GET['periode'] ?? 'minggu');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalInput)) {
        $tanggalInput = date('Y-m-d');
    }

    $ts = strtotime($tanggalInput);
    if ($periodeInput === 'bulan') {
        $dari   = date('Y-m-01', $ts);
        $sampai = date('Y-m-t', $ts);
    } elseif ($periodeInput === 'tahun') {
        $dari   = date('Y-01-01', $ts);
        $sampai = date('Y-12-31', $ts);
    } else {
        $dari   = date('Y-m-d', strtotime('-6 days', $ts));
        $sampai = date('Y-m-d', $ts);
    }

    $stmt = $conn->prepare("SELECT * FROM transaksi_keuangan WHERE {$colTgl} BETWEEN ? AND ? ORDER BY {$colTgl} ASC, id ASC");
    $stmt->bind_param('ss', $dari, $sampai);
    $stmt->execute();
    $res = $stmt->get_result();

    $totalIn    = 0.0;
    $totalOut   = 0.0;
    $labels     = [];
    $trendIn    = [];
    $trendOut   = [];
    $indexByKey = [];

    if ($periodeInput === 'tahun') {
        $namaBulan   = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
        $tahunTarget = date('Y', $ts);
        for ($m = 1; $m <= 12; $m++) {
            $key = sprintf('%s-%02d', $tahunTarget, $m);
            $indexByKey[$key] = count($labels);
            $labels[]   = $namaBulan[$m];
            $trendIn[]  = 0.0;
            $trendOut[] = 0.0;
        }
    } elseif ($periodeInput === 'bulan') {
        for ($w = 1; $w <= 4; $w++) {
            $indexByKey['W' . $w] = count($labels);
            $labels[]   = 'Minggu ' . $w;
            $trendIn[]  = 0.0;
            $trendOut[] = 0.0;
        }
    } else {
        $namaHari = ['Sun' => 'Minggu', 'Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu', 'Thu' => 'Kamis', 'Fri' => 'Jumat', 'Sat' => 'Sabtu'];
        $cursor   = strtotime($dari);
        $endTs    = strtotime($sampai);
        while ($cursor <= $endTs) {
            $key = date('Y-m-d', $cursor);
            $indexByKey[$key] = count($labels);
            $labels[]   = $namaHari[date('D', $cursor)] ?? date('d/m', $cursor);
            $trendIn[]  = 0.0;
            $trendOut[] = 0.0;
            $cursor = strtotime('+1 day', $cursor);
        }
    }

    $sumberMap         = ['kotak' => 0.0, 'infak' => 0.0, 'donasi' => 0.0];
    $realisasiAnggaran = ['operasional' => 0.0, 'kegiatan' => 0.0, 'perawatan' => 0.0];

    while ($row = $res->fetch_assoc()) {
        $tglRow   = (string) ($row[$colTgl] ?? '');
        $jenisRow = strtolower(trim((string) ($row[$colJenis] ?? '')));
        $nomRow   = (float) ($row[$colNominal] ?? 0);
        $katRow   = strtolower(trim((string) ($colKategori ? ($row[$colKategori] ?? '') : '')));

        $isMasuk  = in_array($jenisRow, ['pemasukan', 'masuk', 'income', 'debit'], true);
        $isKeluar = in_array($jenisRow, ['pengeluaran', 'keluar', 'expense', 'kredit'], true);

        if ($periodeInput === 'tahun') {
            $bucketKey = substr($tglRow, 0, 7);
        } elseif ($periodeInput === 'bulan') {
            $tglHari   = (int) date('j', strtotime($tglRow ?: $dari));
            $bucketKey = 'W' . min(4, max(1, (int) ceil($tglHari / 7)));
        } else {
            $bucketKey = $tglRow;
        }

        if ($isMasuk) {
            $totalIn += $nomRow;
            if (isset($indexByKey[$bucketKey])) $trendIn[$indexByKey[$bucketKey]] += $nomRow;
            if (str_contains($katRow, 'kotak')) $sumberMap['kotak'] += $nomRow;
            elseif (str_contains($katRow, 'infak') || str_contains($katRow, 'sedekah')) $sumberMap['infak'] += $nomRow;
            else $sumberMap['donasi'] += $nomRow;
        } elseif ($isKeluar) {
            $totalOut += $nomRow;
            if (isset($indexByKey[$bucketKey])) $trendOut[$indexByKey[$bucketKey]] += $nomRow;
            if (str_contains($katRow, 'kegiatan') || str_contains($katRow, 'acara')) $realisasiAnggaran['kegiatan'] += $nomRow;
            elseif (str_contains($katRow, 'rawat') || str_contains($katRow, 'perbaikan') || str_contains($katRow, 'listrik')) $realisasiAnggaran['perawatan'] += $nomRow;
            else $realisasiAnggaran['operasional'] += $nomRow;
        }
    }
    $stmt->close();

    $allRows = [];
    $resAll  = $conn->query("SELECT * FROM transaksi_keuangan ORDER BY {$colTgl} DESC, id DESC");
    if ($resAll) {
        while ($r = $resAll->fetch_assoc()) {
            $allRows[] = $r;
        }
    }

    $saldo       = $totalIn - $totalOut;
    $rasio       = $totalIn > 0 ? round(($totalOut / $totalIn) * 100, 1) : 0;
    $totalSumber = $sumberMap['kotak'] + $sumberMap['infak'] + $sumberMap['donasi'];
    $sourcesPct  = $totalSumber > 0
        ? [(int) round(($sumberMap['kotak'] / $totalSumber) * 100), (int) round(($sumberMap['infak'] / $totalSumber) * 100), max(0, 100 - (int) round(($sumberMap['kotak'] / $totalSumber) * 100) - (int) round(($sumberMap['infak'] / $totalSumber) * 100))]
        : [0, 0, 0];

    $budgetPct = $totalOut > 0
        ? [min(100, (int) round(($realisasiAnggaran['operasional'] / $totalOut) * 100)), min(100, (int) round(($realisasiAnggaran['kegiatan'] / $totalOut) * 100)), min(100, (int) round(($realisasiAnggaran['perawatan'] / $totalOut) * 100))]
        : [0, 0, 0];

    kirimJson(200, [
        'status' => 'success',
        'dari'   => $dari,
        'sampai' => $sampai,
        'ringkasan' => [
            'pemasukan'   => 'Rp ' . number_format($totalIn, 0, ',', '.'),
            'pengeluaran' => 'Rp ' . number_format($totalOut, 0, ',', '.'),
            'saldo'       => 'Rp ' . number_format($saldo, 0, ',', '.'),
            'rasio'       => $rasio . '%',
        ],
        'labels'   => $labels,
        'trendIn'  => $trendIn,
        'trendOut' => $trendOut,
        'sources'  => $sourcesPct,
        'budget'   => $budgetPct,
        'insights' => [
            sprintf('Total pemasukan tercatat Rp %s.', number_format($totalIn, 0, ',', '.')),
            sprintf('Total pengeluaran tercatat Rp %s (%.1f%%).', number_format($totalOut, 0, ',', '.'), $rasio),
            sprintf('Saldo kas bersih sebesar Rp %s.', number_format($saldo, 0, ',', '.')),
        ],
        'data' => $allRows,
    ]);
} catch (Throwable $e) {
    kirimJson(500, ['status' => 'error', 'message' => 'Error DB Keuangan: ' . $e->getMessage()]);
}