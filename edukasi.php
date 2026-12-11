<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
$conn->set_charset('utf8mb4');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = ambilInputBody();
    $action = $body['action'] ?? 'create';
    $id     = (int) ($body['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $stmt = $conn->prepare("DELETE FROM edukasi WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        kirimJson(200, ['status' => 'success', 'message' => 'Konten edukasi dihapus']);
    }

    $judul     = trim((string) ($body['judul'] ?? ''));
    $kategori  = trim((string) ($body['kategori'] ?? 'Fiqih'));
    $ringkasan = trim((string) ($body['ringkasan'] ?? ''));
    $konten    = trim((string) ($body['konten'] ?? ''));
    $url       = trim((string) ($body['url'] ?? ''));
    $featured  = !empty($body['is_featured']) ? 1 : 0;

    if ($judul === '') {
        kirimJson(400, ['status' => 'error', 'message' => 'Judul wajib diisi']);
    }
    if ($konten === '') {
        $konten = $ringkasan !== '' ? $ringkasan : ($url !== '' ? "Tautan kajian: {$url}" : $judul);
    }
    if ($ringkasan === '') {
        $ringkasan = mb_substr(strip_tags($konten), 0, 150);
    }

    $gambarBaru = simpanUploadFile('thumbnail_file', 'edu');

    if ($action === 'update' && $id > 0) {
        if ($gambarBaru !== '') {
            $stmt = $conn->prepare("UPDATE edukasi SET judul=?, kategori=?, ringkasan=?, konten=?, gambar=? WHERE id=?");
            $stmt->bind_param('sssssi', $judul, $kategori, $ringkasan, $konten, $gambarBaru, $id);
        } else {
            $stmt = $conn->prepare("UPDATE edukasi SET judul=?, kategori=?, ringkasan=?, konten=? WHERE id=?");
            $stmt->bind_param('ssssi', $judul, $kategori, $ringkasan, $konten, $id);
        }
        if (!$stmt->execute()) {
            kirimJson(500, ['status' => 'error', 'message' => 'Gagal mengubah edukasi: ' . $stmt->error]);
        }
        $stmt->close();
        kirimJson(200, ['status' => 'success', 'message' => 'Konten edukasi diperbarui']);
    }

    $slugBase = preg_replace('/[\s-]+/', '-', trim(preg_replace('/[^a-z0-9\s-]/', '', strtolower($judul))));
    $slug     = ($slugBase ?: 'artikel') . '-' . time();

    $stmt = $conn->prepare("
        INSERT INTO edukasi (judul, slug, kategori, ringkasan, konten, gambar, is_featured)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('ssssssi', $judul, $slug, $kategori, $ringkasan, $konten, $gambarBaru, $featured);

    if (!$stmt->execute()) {
        kirimJson(500, ['status' => 'error', 'message' => 'Gagal menyimpan edukasi: ' . $stmt->error]);
    }
    $newId = $conn->insert_id;
    $stmt->close();

    kirimJson(201, ['status' => 'success', 'message' => 'Artikel edukasi ditambahkan', 'id' => $newId, 'slug' => $slug]);
}

if (!empty($_GET['slug']) || !empty($_GET['id'])) {
    if (!empty($_GET['slug'])) {
        $slug = trim($_GET['slug']);
        $stmt = $conn->prepare("SELECT * FROM edukasi WHERE slug = ? LIMIT 1");
        $stmt->bind_param('s', $slug);
    } else {
        $id = (int) $_GET['id'];
        $stmt = $conn->prepare("SELECT * FROM edukasi WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $id);
    }
    $stmt->execute();
    $artikel = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$artikel) {
        kirimJson(404, ['status' => 'error', 'message' => 'Artikel tidak ditemukan']);
    }
    kirimJson(200, ['status' => 'success', 'data' => $artikel]);
}

$kategori = trim($_GET['kategori'] ?? 'semua');
$cari     = trim($_GET['q'] ?? '');
$sql      = "SELECT id, judul, slug, kategori, ringkasan, gambar, is_featured, created_at FROM edukasi WHERE 1=1";
$types    = '';
$params   = [];

if ($kategori !== '' && strtolower($kategori) !== 'semua') {
    $sql .= " AND kategori = ?";
    $types .= 's';
    $params[] = $kategori;
}
if ($cari !== '') {
    $sql .= " AND (judul LIKE ? OR ringkasan LIKE ? OR konten LIKE ?)";
    $like = '%' . $cari . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY is_featured DESC, created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
}
$stmt->close();

kirimJson(200, ['status' => 'success', 'data' => $rows]);