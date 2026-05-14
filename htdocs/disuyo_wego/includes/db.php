<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'disuyo_wegodb');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

function sanitize($conn, $val) {
    return $conn->real_escape_string(trim($val));
}

function getairports($conn) {
    $r = $conn->query("SELECT * FROM airport ORDER BY Air_City");
    $a = [];
    while ($row = $r->fetch_assoc()) $a[] = $row;
    return $a;
}

function getCityByCode($conn, $code) {
    $code = sanitize($conn, $code);
    $r = $conn->query("SELECT Air_City FROM airport WHERE Air_Code='$code' LIMIT 1");
    if ($r && $r->num_rows) return $r->fetch_assoc()['Air_City'];
    return $code;
}
?>