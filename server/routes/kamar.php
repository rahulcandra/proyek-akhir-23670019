<?php
// F4: CRUD objek UTS (kamar)

function validasi_kamar(array $d): array {                   // kembalikan daftar error per field
  $e = [];
  if (!preg_match('/^[A-Za-z0-9-]{1,10}$/D', teks($d, 'no_kamar'))) $e['no_kamar'] = 'Nomor kamar 1-10 karakter (huruf/angka/-)';
  if (!in_array($d['tipe'] ?? '', ['Standard','Deluxe','Suite','Family'], true)) $e['tipe'] = 'Tipe: Standard, Deluxe, Suite, atau Family';
  if (!bulat($d['harga_per_malam'] ?? null, 50000, 50000000)) $e['harga_per_malam'] = 'Harga bulat antara 50.000 dan 50.000.000';
  if (!bulat($d['kapasitas'] ?? null, 1, 10)) $e['kapasitas'] = 'Kapasitas 1-10 orang';
  if (!in_array($d['status'] ?? '', ['tersedia','terisi','perawatan'], true)) $e['status'] = 'Status: tersedia, terisi, atau perawatan';
  return $e;
}
function cari_kamar(int $id): array {
  global $pdo;
  $s = $pdo->prepare("SELECT * FROM kamar WHERE id=?"); $s->execute([$id]);
  return $s->fetch() ?: keluar(404, ['pesan' => 'Kamar tidak ditemukan']);
}

if (count($seg) > 2) keluar(404, ['pesan' => 'Endpoint tidak ditemukan']);
$id = isset($seg[1]) ? cek_id($seg[1]) : null;

if ($method === 'GET' && $id === null) {                     // daftar (semua role yang login)
  auth();
  $where = []; $param = [];
  if (is_string($_GET['status'] ?? null) && $_GET['status'] !== '') { $where[] = 'status=?'; $param[] = $_GET['status']; }
  keluar(200, daftar('*', 'kamar', $where, $param, ['no_kamar', 'tipe'],
    ['no_kamar' => 'no_kamar', 'tipe' => 'tipe', 'harga' => 'harga_per_malam', 'kapasitas' => 'kapasitas'], 'no_kamar'));
}
if ($method === 'GET') { auth(); keluar(200, ['data' => cari_kamar($id)]); }

if (($method === 'POST' && $id === null) || ($method === 'PUT' && $id !== null)) {
  wajib_role('admin', 'resepsionis');
  if ($id !== null) cari_kamar($id);
  $in = body();
  if ($e = validasi_kamar($in)) gagal_validasi($e);
  $nilai = [teks($in, 'no_kamar'), $in['tipe'], (int)$in['harga_per_malam'], (int)$in['kapasitas'], $in['status']];
  try {
    if ($id === null) {
      $pdo->prepare("INSERT INTO kamar(no_kamar,tipe,harga_per_malam,kapasitas,status) VALUES(?,?,?,?,?)")->execute($nilai);
      keluar(201, ['pesan' => 'Kamar ditambahkan', 'data' => cari_kamar((int)$pdo->lastInsertId())]);
    }
    $pdo->prepare("UPDATE kamar SET no_kamar=?,tipe=?,harga_per_malam=?,kapasitas=?,status=? WHERE id=?")->execute([...$nilai, $id]);
    keluar(200, ['pesan' => 'Kamar diperbarui', 'data' => cari_kamar($id)]);
  } catch (PDOException $ex) {
    if ($ex->getCode() === '23000') keluar(409, ['pesan' => 'Nomor kamar sudah dipakai']);
    throw $ex;
  }
}

if ($method === 'DELETE' && $id !== null) {
  wajib_role('admin');
  cari_kamar($id);
  try {
    $pdo->prepare("DELETE FROM kamar WHERE id=?")->execute([$id]);
  } catch (PDOException $ex) {                               // foreign key: masih dipakai reservasi
    if ($ex->getCode() === '23000') keluar(409, ['pesan' => 'Kamar masih memiliki reservasi, tidak bisa dihapus']);
    throw $ex;
  }
  keluar(200, ['pesan' => 'Kamar dihapus']);
}
keluar(405, ['pesan' => 'Method tidak diizinkan']);
