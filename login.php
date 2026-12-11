<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    kirimJson(405, [
        'status'  => 'error',
        'message' => 'Metode request harus POST.',
    ]);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? $input['username'] ?? ''));
$password   = (string) ($input['password'] ?? '');

if ($identifier === '' || $password === '') {
    kirimJson(400, [
        'status'  => 'error',
        'message' => 'Email/username dan password wajib diisi.',
    ]);
}

$kolomTersedia = [];
$colRes = $conn->query("SHOW COLUMNS FROM users");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $kolomTersedia[] = $c['Field'];
    }
}

$kondisiCari = [];
$types = '';
$params = [];

if (in_array('email', $kolomTersedia, true)) {
    $kondisiCari[] = 'email = ?';
    $types .= 's';
    $params[] = $identifier;
}
if (in_array('username', $kolomTersedia, true)) {
    $kondisiCari[] = 'username = ?';
    $types .= 's';
    $params[] = $identifier;
}

if (empty($kondisiCari)) {
    kirimJson(500, [
        'status'  => 'error',
        'message' => 'Kolom email/username tidak ditemukan pada tabel users.',
    ]);
}

$whereSql = implode(' OR ', $kondisiCari);
$stmt = $conn->prepare("SELECT * FROM users WHERE ({$whereSql}) LIMIT 1");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$storedHash = (string) ($user['password_hash'] ?? $user['password'] ?? '');
$passwordValid = false;

if ($user && $storedHash !== '') {
    if (password_verify($password, $storedHash)) {
        $passwordValid = true;
    } elseif (strpos($storedHash, '$plain$') === 0) {
        $passwordValid = hash_equals(substr($storedHash, 7), $password);
    } elseif (hash_equals($storedHash, $password)) {
        $passwordValid = true;
    }
}
if (!$user || !$passwordValid) {
    kirimJson(401, [
        'status'  => 'error',
        'message' => 'Email/username atau password salah.',
    ]);
}

$namaUser = (string) ($user['nama'] ?? $user['nama_lengkap'] ?? $user['username'] ?? $user['email'] ?? 'Admin DKM');
$roleUser = (string) ($user['role'] ?? $user['level'] ?? 'admin');

$_SESSION['user_id']   = $user['id'] ?? null;
$_SESSION['user_nama'] = $namaUser;
$_SESSION['user_role'] = $roleUser;

kirimJson(200, [
    'status'  => 'success',
    'message' => 'Login berhasil.',
    'user'    => [
        'id'   => $user['id'] ?? null,
        'nama' => $namaUser,
        'role' => $roleUser,
    ],
]);