<?php
// F6: daftar hari libur nasional per tahun

if (count($seg) === 1 && $method === 'GET') {
  auth();
  $tahun = $_GET['tahun'] ?? date('Y');
  if (!bulat($tahun, (int)date('Y'), (int)date('Y') + 5))
    gagal_validasi(['tahun' => 'Tahun antara ' . date('Y') . ' dan ' . (date('Y') + 5)]);
  $l = ambil_libur((int)$tahun);
  keluar(200, ['data' => $l['data'], 'tahun' => (int)$tahun, 'asal_data' => $l['asal'], 'sumber' => SUMBER_LIBUR]);
}
