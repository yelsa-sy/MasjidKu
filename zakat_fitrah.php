<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

$kolomTersedia = [];
$colRes = $conn->query("SHOW COLUMNS FROM zakat_fitrah");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $kolomTersedia[] = $c['Field'];
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $jenisBayar = strtolower(trim((string) ($input['jenis_pembayaran'] ?? $input['bentuk'] ?? 'beras')));
    if (!in_array($jenisBayar, ['beras', 'uang'], true)) {
        $jenisBayar = 'beras';
    }

    $jumlahJiwa = max(1, (int) ($input['jumlah_jiwa'] ?? 1));
    $berasKg    = round($jumlahJiwa * 2.5, 2);
    $totalUang  = $jumlahJiwa * 40000;

    $cols = [];
    $placeholders = [];
    $types = '';
    $values = [];

    if (in_array('jenis_pembayaran', $kolomTersedia, true)) {
        $cols[] = 'jenis_pembayaran';
        $placeholders[] = '?';
        $types .= 's';
        $values[] = $jenisBayar;
    } elseif (in_array('bentuk_bayar', $kolomTersedia, true)) {
        $cols[] = 'bentuk_bayar';
        $placeholders[] = '?';
        $types .= 's';
        $values[] = $jenisBayar;
    }

    if (in_array('jumlah_jiwa', $kolomTersedia, true)) {
        $cols[] = 'jumlah_jiwa';
        $placeholders[] = '?';
        $types .= 'i';
        $values[] = $jumlahJiwa;
    }

    if (in_array('total_beras', $kolomTersedia, true)) {
        $cols[] = 'total_beras';
        $placeholders[] = '?';
        $types .= 'd';
        $values[] = $jenisBayar === 'beras' ? $berasKg : 0.0;
    } elseif (in_array('jumlah_beras_kg', $kolomTersedia, true)) {
        $cols[] = 'jumlah_beras_kg';
        $placeholders[] = '?';
        $types .= 'd';
        $values[] = $jenisBayar === 'beras' ? $berasKg : 0.0;
    }

    if (in_array('total_uang', $kolomTersedia, true)) {
        $cols[] = 'total_uang';
        $placeholders[] = '?';
        $types .= 'i';
        $values[] = $jenisBayar === 'uang' ? $totalUang : 0;
    } elseif (in_array('nominal', $kolomTersedia, true)) {
        $cols[] = 'nominal';
        $placeholders[] = '?';
        $types .= 'i';
        $values[] = $jenisBayar === 'uang' ? $totalUang : 0;
    }

    if (!empty($cols)) {
        $sqlInsert = "INSERT INTO zakat_fitrah (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $conn->prepare($sqlInsert);
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $stmt->close();
    }

    kirimJson(200, [
        'status'           => 'success',
        'jenis_pembayaran' => $jenisBayar,
        'jumlah_jiwa'      => $jumlahJiwa,
        'total_beras_kg'   => $berasKg,
        'total_uang'       => $totalUang,
    ]);
}

// GET: kembalikan standar tarif zakat fitrah
$berasPerJiwa = 2.5;
$uangPerJiwa  = 40000;

if (in_array('tarif_beras_kg', $kolomTersedia, true) || in_array('tarif_uang', $kolomTersedia, true)) {
    $q = $conn->query("SELECT * FROM zakat_fitrah ORDER BY id DESC LIMIT 1");
    if ($q && $r = $q->fetch_assoc()) {
        if (!empty($r['tarif_beras_kg'])) {
            $berasPerJiwa = (float) $r['tarif_beras_kg'];
        }
        if (!empty($r['tarif_uang'])) {
            $uangPerJiwa = (int) $r['tarif_uang'];
        }
    }
}

kirimJson(200, [
    'status'         => 'success',
    'beras_per_jiwa' => $berasPerJiwa,
    'uang_per_jiwa'  => $uangPerJiwa,
]);