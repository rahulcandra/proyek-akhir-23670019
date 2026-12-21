<?php
// F1 & F3: daftar, login, me

if ($PATH === '/auth/register' && $method === 'POST') {
  $in = body();
  $nama = teks($in, 'nama'); $username = teks($in, 'username'); $email = teks($in, 'email');
  $password = is_string($in['password'] ?? null) ? $in['password'] : '';

  $e = [];
  if ($nama === '' || mb_strlen($nama) > 100) $e['nama'] = 'Nama wajib diisi (maks. 100 karakter)';
  if (!preg_match('/^[A-Za-z0-9]{4,30}$/D', $username)) $e['username'] = 'Username 4-30 huruf/angka';
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $e['email'] = 'Format email tidak valid';
  if (strlen($password) < 8 || strlen($password) > 72) $e['password'] = 'Password 8-72 karakter';
  if ($e) gagal_validasi($e);

  try {
    // role tidak diambil dari input: selalu "tamu"
    $pdo->prepare("INSERT INTO users(nama,username,email,password,role) VALUES(?,?,?,?,'tamu')")
        ->execute([$nama, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
  } catch (PDOException $ex) {
    if ($ex->getCode() === '23000') keluar(409, ['pesan' => 'Username atau email sudah terdaftar']);
    throw $ex;
  }
  keluar(201, ['pesan' => 'Pendaftaran berhasil', 'data' =>
    ['id' => (int)$pdo->lastInsertId(), 'nama' => $nama, 'username' => $username, 'email' => $email, 'role' => 'tamu']]);
}

if ($PATH === '/auth/login' && $method === 'POST') {
  // Rate limit: maksimal 5 login gagal per IP dalam 5 menit
  $s = $pdo->prepare("SELECT COUNT(*) FROM log_api WHERE path='/auth/login' AND status=401 AND ip=? AND waktu > NOW() - INTERVAL 5 MINUTE");
  $s->execute([$_SERVER['REMOTE_ADDR']]);
  if ($s->fetchColumn() >= 5) {
    header('Retry-After: 300');
    keluar(429, ['pesan' => 'Terlalu banyak login gagal. Coba lagi 5 menit lagi']);
  }
  $in = body();
  $u = teks($in, 'username'); $p = is_string($in['password'] ?? null) ? $in['password'] : '';
  if ($u === '' || $p === '') gagal_validasi(['login' => 'Username dan password wajib diisi']);

  $s = $pdo->prepare("SELECT * FROM users WHERE username=?"); $s->execute([$u]);
  $row = $s->fetch();
  if (!$row || !password_verify($p, $row['password']))      // pesan sama: tidak membocorkan username valid
    keluar(401, ['pesan' => 'Username atau password salah']);
  $GLOBALS['LOG_USER'] = $row['username'];
  $token = jwt_buat(['sub' => (int)$row['id'], 'username' => $row['username'], 'role' => $row['role']]);
  keluar(200, ['pesan' => 'Login berhasil', 'token' => $token, 'berlaku_detik' => jwt_ttl(),
    'user' => ['id' => (int)$row['id'], 'nama' => $row['nama'], 'username' => $row['username'], 'role' => $row['role']]]);
}

if ($PATH === '/auth/me' && $method === 'GET') {
  keluar(200, ['user' => auth()]);
}
