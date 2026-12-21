<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/jwt.php';

const ROLES = ['admin', 'resepsionis', 'tamu'];
$LOG_USER = null;   // diisi setelah autentikasi berhasil, dipakai oleh log

// Simpan satu baris log. Body request, password, dan token TIDAK pernah ikut disimpan.
function catat(string $jenis, string $method, string $path, int $status, int $durasi, string $pesan = ''): void {
  global $pdo, $LOG_USER;
  try {
    $pdo->prepare("INSERT INTO log_api(jenis,method,path,status,ip,username,durasi_ms,pesan) VALUES(?,?,?,?,?,?,?,?)")
        ->execute([$jenis, substr($method, 0, 10), mb_substr($path, 0, 150), $status,
                   $_SERVER['REMOTE_ADDR'] ?? '-', $LOG_USER, $durasi, mb_substr($pesan, 0, 200)]);
  } catch (Throwable $e) {}                                  // kegagalan log tidak boleh merusak response
}

// Satu-satunya pintu keluar response: set status, catat log, kirim JSON.
function keluar(int $kode, array $data = []): never {
  global $PATH, $MULAI;
  http_response_code($kode);
  $durasi = (int)round((microtime(true) - $MULAI) * 1000);
  catat('masuk', $_SERVER['REQUEST_METHOD'], $PATH ?? '/', $kode, $durasi,
        $data['pesan'] ?? ($kode < 400 ? 'OK' : 'Error'));
  if ($kode !== 204) echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function gagal_validasi(array $errors): never {
  keluar(422, ['pesan' => 'Validasi gagal', 'errors' => $errors]);
}

// ---------- Autentikasi & otorisasi ----------
function auth(): array {                                     // wajib login -> data user
  global $pdo, $LOG_USER;
  $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
  if (!preg_match('/^Bearer\s+(\S+)$/', $h, $m) || !($p = jwt_cek($m[1])))
    keluar(401, ['pesan' => 'Token tidak ada, rusak, atau kedaluwarsa']);
  // Role dibaca ulang dari database, jadi perubahan role oleh admin langsung berlaku
  $s = $pdo->prepare("SELECT id,nama,username,email,role FROM users WHERE id=?");
  $s->execute([(int)$p['sub']]);
  $u = $s->fetch() ?: keluar(401, ['pesan' => 'Akun tidak ditemukan']);
  $LOG_USER = $u['username'];
  return $u + ['exp' => $p['exp'], 'iat' => $p['iat']];
}
function wajib_role(string ...$boleh): array {               // wajib login + salah satu role
  $u = auth();
  if (!in_array($u['role'], $boleh, true))
    keluar(403, ['pesan' => 'Akses ditolak: khusus ' . implode('/', $boleh)]);
  return $u;
}

// ---------- Input ----------
function body(): array {                                     // body JSON -> array
  $mentah = file_get_contents('php://input');
  if (trim($mentah) === '') return [];
  $d = json_decode($mentah, true);
  if (!is_array($d)) keluar(400, ['pesan' => 'Body harus JSON yang valid']);
  return $d;
}
function teks(array $d, string $k): string {                 // ambil field sebagai teks
  return is_string($d[$k] ?? null) || is_int($d[$k] ?? null) ? trim((string)$d[$k]) : '';
}
function bulat($v, int $min, int $maks): bool {
  return (is_int($v) || (is_string($v) && ctype_digit($v))) && (int)$v >= $min && (int)$v <= $maks;
}
function cek_id(string $v): int {
  if (!ctype_digit($v) || (int)$v < 1) keluar(400, ['pesan' => 'ID tidak valid']);
  return (int)$v;
}
function tanggal_valid(string $t): bool {                    // format YYYY-MM-DD dan tanggalnya ada
  $d = DateTime::createFromFormat('!Y-m-d', $t);
  return $d && $d->format('Y-m-d') === $t;
}

// ---------- Daftar dengan ?page= &limit= &q= &sort= ----------
// $kolomSort: nama yang boleh dipakai di ?sort=  (awali "-" untuk urutan menurun)
function daftar(string $pilih, string $dari, array $where, array $param, array $kolomCari,
                array $kolomSort, string $sortBawaan): array {
  global $pdo;
  $page  = $_GET['page']  ?? '1';
  $limit = $_GET['limit'] ?? '10';
  if (!bulat($page, 1, 100000) || !bulat($limit, 1, 100))
    keluar(400, ['pesan' => 'Parameter page minimal 1, limit 1-100']);
  $q = $_GET['q'] ?? '';
  $sort = $_GET['sort'] ?? $sortBawaan;
  if (!is_string($q) || !is_string($sort)) keluar(400, ['pesan' => 'Parameter tidak valid']);

  if ($q !== '') {
    $pola = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(' . implode(' OR ', array_map(fn($k) => "$k LIKE ?", $kolomCari)) . ')';
    foreach ($kolomCari as $_) $param[] = $pola;
  }
  $arah = str_starts_with($sort, '-') ? 'DESC' : 'ASC';
  $nama = ltrim($sort, '-');
  if (!isset($kolomSort[$nama]))                             // daftar putih: cegah SQL injection
    keluar(400, ['pesan' => 'sort hanya boleh: ' . implode(', ', array_keys($kolomSort))]);
  $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

  $s = $pdo->prepare("SELECT COUNT(*) FROM $dari$w");
  $s->execute($param);
  $total = (int)$s->fetchColumn();

  $s = $pdo->prepare("SELECT $pilih FROM $dari$w ORDER BY {$kolomSort[$nama]} $arah LIMIT ? OFFSET ?");
  $i = 1;
  foreach ($param as $p) $s->bindValue($i++, $p);
  $s->bindValue($i++, (int)$limit, PDO::PARAM_INT);
  $s->bindValue($i, ((int)$page - 1) * (int)$limit, PDO::PARAM_INT);
  $s->execute();
  return ['data' => $s->fetchAll(),
          'meta' => ['page' => (int)$page, 'limit' => (int)$limit, 'total' => $total,
                     'total_halaman' => (int)ceil($total / (int)$limit)]];
}
