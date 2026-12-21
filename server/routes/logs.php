<?php
// F5: lihat log (khusus admin), filter ?status= ?username= dan paginasi

if (count($seg) === 1 && $method === 'GET') {
  wajib_role('admin');
  $where = []; $param = [];
  if (($_GET['status'] ?? '') !== '') {
    if (!bulat($_GET['status'], 0, 599)) keluar(400, ['pesan' => 'status harus angka']);
    $where[] = 'status=?'; $param[] = (int)$_GET['status'];
  }
  if (is_string($_GET['username'] ?? null) && $_GET['username'] !== '') { $where[] = 'username=?'; $param[] = $_GET['username']; }
  keluar(200, daftar('*', 'log_api', $where, $param, ['path', 'method', 'pesan'],
    ['id' => 'id', 'waktu' => 'id', 'status' => 'status', 'durasi' => 'durasi_ms'], '-id'));
}
