<?php
$host = 'localhost';
$user = 'root';
$password = '';
$dbname = 'masjidku';

$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

date_default_timezone_set('Asia/Jakarta');
$conn->set_charset('utf8mb4');
?>
