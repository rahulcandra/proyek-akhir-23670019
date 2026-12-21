<?php
require_once __DIR__ . '/env.php';

function b64u($d){ return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
function b64d($d){ return base64_decode(strtr($d, '-_', '+/')); }

function jwt_secret(): string {
  $s = env('JWT_SECRET');
  if (strlen($s) < 32) throw new RuntimeException('JWT_SECRET di .env belum diisi (min. 32 karakter)');
  return $s;
}
function jwt_ttl(): int {                                    // masa berlaku, dibatasi maks. 1 jam
  return max(60, min(3600, (int)env('JWT_TTL', '3600')));
}
function jwt_buat(array $p): string {
  $h = b64u(json_encode(['alg'=>'HS256','typ'=>'JWT']));
  $p['iat'] = time();
  $p['exp'] = $p['iat'] + jwt_ttl();
  $b = b64u(json_encode($p));
  $s = b64u(hash_hmac('sha256', "$h.$b", jwt_secret(), true));
  return "$h.$b.$s";
}
function jwt_cek(string $t): ?array {
  $x = explode('.', $t);
  if (count($x) !== 3) return null;                          // bentuk rusak
  [$h, $b, $s] = $x;
  $ok = b64u(hash_hmac('sha256', "$h.$b", jwt_secret(), true));
  if (!hash_equals($ok, $s)) return null;                    // tanda tangan salah
  $p = json_decode(b64d($b), true);
  if (!is_array($p) || ($p['exp'] ?? 0) <= time()) return null; // kedaluwarsa
  return $p;
}
