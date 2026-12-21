<?php
// Pintu masuk API: membaca path lalu meneruskan ke file di routes/
$MULAI = microtime(true);
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Expose-Headers: Retry-After');
date_default_timezone_set('Asia/Jakarta');
ini_set('display_errors', '0');

require_once __DIR__ . '/fungsi.php';
require_once __DIR__ . '/pihak_ketiga.php';
$pdo->exec("SET time_zone = '+07:00'");

// Path relatif terhadap folder proyek, mis. /kamar/3
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');
$uri  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$PATH = '/' . trim(substr($uri, strlen($base)), '/');
$seg  = explode('/', trim($PATH, '/'));
$method = $_SERVER['REQUEST_METHOD'];

try {
  if ($method === 'OPTIONS') keluar(204);                    // preflight CORS
  switch ($seg[0]) {
    case 'auth':      require __DIR__ . '/routes/auth.php';      break;
    case 'users':     require __DIR__ . '/routes/users.php';     break;
    case 'kamar':     require __DIR__ . '/routes/kamar.php';     break;
    case 'reservasi': require __DIR__ . '/routes/reservasi.php'; break;
    case 'libur':     require __DIR__ . '/routes/libur.php';     break;
    case 'logs':      require __DIR__ . '/routes/logs.php';      break;
  }
  keluar(404, ['pesan' => 'Endpoint tidak ditemukan']);
} catch (Throwable $e) {
  error_log($e->getMessage());                               // detail hanya di log server
  keluar(500, ['pesan' => 'Terjadi kesalahan pada server']);
}
