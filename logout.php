<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];
session_destroy();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helper.php';
kirimJson(200, ['status' => 'success', 'message' => 'Logout berhasil.']);