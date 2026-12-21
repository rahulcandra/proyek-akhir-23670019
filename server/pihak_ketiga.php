<?php
// Semua panggilan ke API luar ada di sini (dari server, memakai cURL).

function panggil_api(string $url): ?array {
  $mulai = microtime(true);
  $batas = max(1, min(5, (int)env('API_TIMEOUT', '5')));    // timeout maksimal 5 detik
  $c = curl_init($url);
  curl_setopt_array($c, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => $batas,
    CURLOPT_TIMEOUT        => $batas,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_USERAGENT      => 'GoldenCandraHotel/1.0 (tugas kuliah 23670019)',
  ]);
  $isi    = curl_exec($c);
  $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
  $error  = curl_error($c);
  curl_close($c);
  $data = ($isi !== false && $status === 200) ? json_decode($isi, true) : null;
  $ok = is_array($data);
  catat('keluar', 'GET', $url, $status, (int)round((microtime(true) - $mulai) * 1000),
        $ok ? 'API luar berhasil' : ('API luar gagal' . ($error ? ": $error" : '')));
  return $ok ? $data : null;
}

// Cache di database: hemat kuota + cadangan bila layanan luar mati.
// $olah menyaring data mentah; mengembalikan null bila bentuk datanya tidak sesuai.
function ambil_dengan_cache(string $kunci, string $url, int $ttl, callable $olah): array {
  global $pdo;
  $s = $pdo->prepare("SELECT isi, TIMESTAMPDIFF(SECOND, diambil, NOW()) AS umur, diambil FROM cache_api WHERE kunci=?");
  $s->execute([$kunci]);
  $lama = $s->fetch();
  if ($lama && $lama['umur'] < $ttl)
    return ['data' => json_decode($lama['isi'], true), 'asal' => 'cache', 'diambil' => $lama['diambil']];

  $mentah = panggil_api($url);
  $hasil = $mentah !== null ? $olah($mentah) : null;
  if ($hasil !== null) {
    $pdo->prepare("REPLACE INTO cache_api(kunci,isi,diambil) VALUES(?,?,NOW())")
        ->execute([$kunci, json_encode($hasil)]);
    return ['data' => $hasil, 'asal' => 'langsung', 'diambil' => date('Y-m-d H:i:s')];
  }
  if ($lama)                                                 // layanan gagal -> pakai data lama
    return ['data' => json_decode($lama['isi'], true), 'asal' => 'cache-cadangan', 'diambil' => $lama['diambil']];
  keluar(503, ['pesan' => 'Layanan pihak ketiga sedang tidak tersedia. Coba lagi nanti']);
}

function ambil_kurs(): array {                               // kurs dengan basis USD
  return ambil_dengan_cache('kurs_usd', env('KURS_URL', 'https://open.er-api.com/v6/latest/USD'), 12 * 3600,
    fn(array $d) => ($d['result'] ?? '') === 'success' && !empty($d['rates']['IDR'])
      ? ['rates' => $d['rates'], 'diperbarui' => $d['time_last_update_utc'] ?? null] : null);
}

function ambil_libur(int $tahun): array {                    // hari libur Indonesia setahun
  $url = rtrim(env('LIBUR_URL', 'https://nagerholidays.com/api/v4/Holidays/ID'), '/') . "/$tahun";
  return ambil_dengan_cache("libur_$tahun", $url, 7 * 86400, function (array $d) {
    $hasil = [];
    foreach ($d as $h) {
      if (!is_array($h) || !isset($h['date'], $h['name'])) return null;
      $hasil[] = ['tanggal' => $h['date'], 'nama' => $h['name']];
    }
    return $hasil ?: null;
  });
}

const SUMBER_KURS  = ['nama' => 'Rates By Exchange Rate API', 'url' => 'https://www.exchangerate-api.com'];
const SUMBER_LIBUR = ['nama' => 'Nager.Date', 'url' => 'https://nagerholidays.com'];
