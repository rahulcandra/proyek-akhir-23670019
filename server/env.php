<?php
// Baca pengaturan dari file .env di folder proyek. Variabel lingkungan (Docker) diutamakan.
function env(string $kunci, string $bawaan = ''): string {
  static $file = null;
  if ($file === null) {
    $file = [];
    $path = __DIR__ . '/../.env';
    if (is_file($path)) {
      foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $baris) {
        $baris = trim($baris);
        if ($baris === '' || $baris[0] === '#' || !str_contains($baris, '=')) continue;
        [$k, $v] = explode('=', $baris, 2);
        $file[trim($k)] = trim(trim($v), "\"'");
      }
    }
  }
  $v = getenv($kunci);
  return $v !== false ? $v : ($file[$kunci] ?? $bawaan);
}
