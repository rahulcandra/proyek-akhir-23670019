<?php
// F2: kelola pengguna (khusus admin). Password tidak pernah dipilih/dikirim.

if (count($seg) === 1 && $method === 'GET') {
  wajib_role('admin');
  keluar(200, daftar('id,nama,username,email,role,dibuat', 'users', [], [], ['nama', 'username', 'email'],
    ['id' => 'id', 'nama' => 'nama', 'username' => 'username', 'role' => 'role'], 'id'));
}

if (count($seg) === 3 && $seg[2] === 'role' && $method === 'PATCH') {
  $admin = wajib_role('admin');
  $id = cek_id($seg[1]);
  $role = teks(body(), 'role');
  if (!in_array($role, ROLES, true)) gagal_validasi(['role' => 'Role: ' . implode(', ', ROLES)]);
  if ($id === (int)$admin['id']) keluar(409, ['pesan' => 'Admin tidak boleh mengubah role miliknya sendiri']);
  $s = $pdo->prepare("SELECT id,nama,username,email FROM users WHERE id=?"); $s->execute([$id]);
  $u = $s->fetch() ?: keluar(404, ['pesan' => 'Pengguna tidak ditemukan']);
  $pdo->prepare("UPDATE users SET role=? WHERE id=?")->execute([$role, $id]);
  keluar(200, ['pesan' => 'Role diperbarui', 'data' => $u + ['role' => $role]]);
}
