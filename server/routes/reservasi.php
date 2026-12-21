<?php
// F4 resource kedua (relasi ke kamar & users) + F6 data pihak ketiga per reservasi

const KOLOM_RESERVASI = 'r.*, k.no_kamar, k.tipe, u.username, u.nama AS nama_tamu';
const DARI_RESERVASI  = 'reservasi r JOIN kamar k ON k.id=r.kamar_id JOIN users u ON u.id=r.user_id';
const STATUS_RESERVASI = ['menunggu', 'dikonfirmasi', 'checkin', 'selesai', 'dibatalkan'];

function cari_reservasi(int $id, array $user): array {       // sekaligus cek kepemilikan data
  global $pdo;
  $s = $pdo->prepare("SELECT " . KOLOM_RESERVASI . " FROM " . DARI_RESERVASI . " WHERE r.id=?");
  $s->execute([$id]);
  $r = $s->fetch() ?: keluar(404, ['pesan' => 'Reservasi tidak ditemukan']);
  if ($user['role'] === 'tamu' && (int)$r['user_id'] !== (int)$user['id'])
    keluar(403, ['pesan' => 'Akses ditolak: ini bukan reservasi Anda']);
  return $r;
}

// Simpan reservasi baru (id null) atau ubah. Semua aturan bisnis ada di sini.
function simpan_reservasi(?int $id, int $userId, array $in): int {
  global $pdo;
  $masuk = teks($in, 'check_in'); $keluarTgl = teks($in, 'check_out'); $catatan = teks($in, 'catatan');
  $e = [];
  if (!bulat($in['kamar_id'] ?? null, 1, PHP_INT_MAX)) $e['kamar_id'] = 'kamar_id wajib diisi';
  if (!bulat($in['jumlah_tamu'] ?? null, 1, 10)) $e['jumlah_tamu'] = 'Jumlah tamu 1-10';
  if (!tanggal_valid($masuk) || $masuk < date('Y-m-d')) $e['check_in'] = 'Format YYYY-MM-DD, tidak boleh tanggal lampau';
  if (!tanggal_valid($keluarTgl) || $keluarTgl <= $masuk) $e['check_out'] = 'Format YYYY-MM-DD, harus setelah check_in';
  if (mb_strlen($catatan) > 200) $e['catatan'] = 'Catatan maksimal 200 karakter';
  if (!$e) {
    $malam = (new DateTime($masuk))->diff(new DateTime($keluarTgl))->days;
    if ($malam > 30) $e['check_out'] = 'Maksimal menginap 30 malam';
  }
  if ($e) gagal_validasi($e);

  $pdo->beginTransaction();
  // FOR UPDATE: mengunci baris kamar agar dua orang tidak bisa memesan bersamaan
  $s = $pdo->prepare("SELECT * FROM kamar WHERE id=? FOR UPDATE"); $s->execute([(int)$in['kamar_id']]);
  $k = $s->fetch();
  $tolak = function (int $kode, string $pesan, array $errors = []) use ($pdo) {
    $pdo->rollBack();                                        // batalkan dulu agar log tetap tersimpan
    keluar($kode, ['pesan' => $pesan] + ($errors ? ['errors' => $errors] : []));
  };
  if (!$k) $tolak(422, 'Validasi gagal', ['kamar_id' => 'Kamar tidak ditemukan']);
  if ((int)$in['jumlah_tamu'] > (int)$k['kapasitas'])
    $tolak(422, 'Validasi gagal', ['jumlah_tamu' => "Kapasitas kamar hanya {$k['kapasitas']} orang"]);
  if ($k['status'] === 'perawatan') $tolak(409, 'Kamar sedang dalam perawatan');

  $s = $pdo->prepare("SELECT COUNT(*) FROM reservasi WHERE kamar_id=? AND id<>? AND status NOT IN ('dibatalkan','selesai')
                      AND check_in < ? AND check_out > ?");
  $s->execute([$k['id'], $id ?? 0, $keluarTgl, $masuk]);
  if ($s->fetchColumn() > 0) $tolak(409, 'Kamar sudah dipesan pada tanggal tersebut');

  $total = $malam * (int)$k['harga_per_malam'];              // harga dihitung server, bukan dari client
  if ($id === null) {
    $pdo->prepare("INSERT INTO reservasi(kamar_id,user_id,check_in,check_out,jumlah_tamu,total_harga,catatan) VALUES(?,?,?,?,?,?,?)")
        ->execute([$k['id'], $userId, $masuk, $keluarTgl, (int)$in['jumlah_tamu'], $total, $catatan]);
    $id = (int)$pdo->lastInsertId();
  } else {
    $pdo->prepare("UPDATE reservasi SET kamar_id=?,check_in=?,check_out=?,jumlah_tamu=?,total_harga=?,catatan=? WHERE id=?")
        ->execute([$k['id'], $masuk, $keluarTgl, (int)$in['jumlah_tamu'], $total, $catatan, $id]);
  }
  $pdo->commit();
  return $id;
}

$user = auth();
$id  = isset($seg[1]) ? cek_id($seg[1]) : null;
$sub = $seg[2] ?? null;
if (count($seg) > 3) keluar(404, ['pesan' => 'Endpoint tidak ditemukan']);

if ($id === null) {
  if ($method === 'GET') {
    $where = []; $param = [];
    if ($user['role'] === 'tamu') { $where[] = 'r.user_id=?'; $param[] = $user['id']; }   // hanya miliknya
    if (is_string($_GET['status'] ?? null) && $_GET['status'] !== '') { $where[] = 'r.status=?'; $param[] = $_GET['status']; }
    keluar(200, daftar(KOLOM_RESERVASI, DARI_RESERVASI, $where, $param,
      ['k.no_kamar', 'k.tipe', 'u.username', 'u.nama', 'r.catatan'],
      ['id' => 'r.id', 'check_in' => 'r.check_in', 'total_harga' => 'r.total_harga', 'status' => 'r.status'], '-id'));
  }
  if ($method === 'POST') {
    $in = body();
    $pemilik = (int)$user['id'];
    if ($user['role'] !== 'tamu' && isset($in['user_id'])) {  // staf boleh memesankan untuk tamu lain
      $s = $pdo->prepare("SELECT id FROM users WHERE id=?");
      $s->execute([bulat($in['user_id'], 1, PHP_INT_MAX) ? (int)$in['user_id'] : 0]);
      $pemilik = (int)($s->fetchColumn() ?: 0);
      if (!$pemilik) gagal_validasi(['user_id' => 'Pengguna tidak ditemukan']);
    }
    $baru = simpan_reservasi(null, $pemilik, $in);
    keluar(201, ['pesan' => 'Reservasi dibuat', 'data' => cari_reservasi($baru, $user)]);
  }
  keluar(405, ['pesan' => 'Method tidak diizinkan']);
}

$r = cari_reservasi($id, $user);

// ---------- F6: kurs ----------
if ($sub === 'kurs' && $method === 'GET') {
  $mata = strtoupper(is_string($_GET['mata_uang'] ?? null) ? $_GET['mata_uang'] : 'USD');
  if (!preg_match('/^[A-Z]{3}$/D', $mata)) gagal_validasi(['mata_uang' => 'Kode 3 huruf, mis. USD']);
  $k = ambil_kurs();
  $rates = $k['data']['rates'];
  if (empty($rates[$mata])) gagal_validasi(['mata_uang' => 'Mata uang tidak dikenal']);
  $satuMata = $rates['IDR'] / $rates[$mata];                 // 1 mata uang tujuan = ? rupiah
  keluar(200, ['data' => [
      'reservasi_id' => $id, 'total_idr' => (int)$r['total_harga'], 'mata_uang' => $mata,
      'total_konversi' => round($r['total_harga'] / $satuMata, 2), 'kurs_idr' => round($satuMata, 2),
      'kurs_diperbarui' => $k['data']['diperbarui']],
    'asal_data' => $k['asal'], 'sumber' => SUMBER_KURS]);
}

// ---------- F6: hari libur selama menginap ----------
if ($sub === 'libur' && $method === 'GET') {
  $hasil = []; $asal = [];
  foreach (range((int)substr($r['check_in'], 0, 4), (int)substr($r['check_out'], 0, 4)) as $tahun) {
    $l = ambil_libur($tahun);
    $asal[] = $l['asal'];
    foreach ($l['data'] as $h)
      if ($h['tanggal'] >= $r['check_in'] && $h['tanggal'] < $r['check_out']) $hasil[] = $h;
  }
  keluar(200, ['data' => ['reservasi_id' => $id, 'check_in' => $r['check_in'], 'check_out' => $r['check_out'],
                          'ada_libur' => (bool)$hasil, 'hari_libur' => $hasil],
               'asal_data' => implode(', ', array_unique($asal)), 'sumber' => SUMBER_LIBUR]);
}

// ---------- ubah status ----------
if ($sub === 'status' && $method === 'PATCH') {
  $status = teks(body(), 'status');
  if (!in_array($status, STATUS_RESERVASI, true)) gagal_validasi(['status' => 'Status: ' . implode(', ', STATUS_RESERVASI)]);
  if ($user['role'] === 'tamu' && $status !== 'dibatalkan') keluar(403, ['pesan' => 'Tamu hanya boleh membatalkan reservasi']);
  // Alur status yang diizinkan
  $alur = ['menunggu' => ['dikonfirmasi', 'dibatalkan'], 'dikonfirmasi' => ['checkin', 'dibatalkan'],
           'checkin' => ['selesai'], 'selesai' => [], 'dibatalkan' => []];
  if (!in_array($status, $alur[$r['status']], true))
    keluar(409, ['pesan' => "Status '{$r['status']}' tidak bisa diubah menjadi '$status'"]);
  $pdo->prepare("UPDATE reservasi SET status=? WHERE id=?")->execute([$status, $id]);
  keluar(200, ['pesan' => 'Status reservasi diperbarui', 'data' => cari_reservasi($id, $user)]);
}

if ($sub !== null) keluar(404, ['pesan' => 'Endpoint tidak ditemukan']);

if ($method === 'GET') keluar(200, ['data' => $r]);

if ($method === 'PUT') {
  if (in_array($r['status'], ['selesai', 'dibatalkan'], true)) keluar(409, ['pesan' => 'Reservasi sudah ditutup']);
  if ($user['role'] === 'tamu' && $r['status'] !== 'menunggu')
    keluar(409, ['pesan' => 'Reservasi yang sudah diproses tidak bisa diubah']);
  simpan_reservasi($id, (int)$r['user_id'], body());
  keluar(200, ['pesan' => 'Reservasi diperbarui', 'data' => cari_reservasi($id, $user)]);
}

if ($method === 'DELETE') {
  if ($user['role'] !== 'admin') keluar(403, ['pesan' => 'Akses ditolak: hanya admin yang boleh menghapus']);
  $pdo->prepare("DELETE FROM reservasi WHERE id=?")->execute([$id]);
  keluar(200, ['pesan' => 'Reservasi dihapus']);
}
keluar(405, ['pesan' => 'Method tidak diizinkan']);
