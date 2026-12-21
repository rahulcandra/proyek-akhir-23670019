<?php
// Koneksi PDO ke MySQL/MariaDB. Host, user, dan password dibaca dari .env
require_once __DIR__ . '/env.php';
try {
  $pdo = new PDO('mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME', 'db_hotel') . ';charset=utf8mb4',
    env('DB_USER', 'root'), env('DB_PASS'), [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,   // prepared statement asli di sisi MySQL
    ]);
} catch (PDOException $e) {
  http_response_code(503);
  header('Content-Type: application/json');
  die(json_encode(['pesan' => 'Layanan database tidak tersedia']));
}
