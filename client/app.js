const API = '..';                                   // client ada di /client, API satu level di atasnya
let token = sessionStorage.getItem('token');
let me = JSON.parse(sessionStorage.getItem('me') || 'null');
let tab = null, st = {};                            // st: state tiap tab (halaman, filter)

const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const rp = n => 'Rp ' + Number(n).toLocaleString('id-ID');
const isStaf = () => me && me.role !== 'tamu';
const isAdmin = () => me && me.role === 'admin';

function toast(msg, tipe = 'ok') {
  const t = document.createElement('div'); t.className = 'toast ' + tipe; t.textContent = msg;
  $('#toasts').append(t); setTimeout(() => t.remove(), 4000);
}
async function api(path, method = 'GET', body, diam = false) {
  const h = {'Content-Type': 'application/json'};
  if (token) h.Authorization = 'Bearer ' + token;
  let r;
  try { r = await fetch(API + path, {method, headers: h, body: body ? JSON.stringify(body) : undefined}); }
  catch { toast('Server tidak dapat dihubungi', 'err'); throw {status: 0}; }
  const j = await r.json().catch(() => ({}));
  if (r.ok) return j;
  if (r.status === 401 && token) { logout(); toast('Sesi berakhir, silakan login ulang', 'err'); }
  else if (r.status === 429) toast(`Terlalu banyak percobaan. Coba lagi ${r.headers.get('Retry-After') || ''} detik lagi`, 'err');
  else if (r.status === 503) toast(j.pesan || 'Layanan tidak tersedia', 'err');
  else if (r.status !== 422 && !diam) toast(j.pesan || 'Terjadi kesalahan', 'err');
  throw {status: r.status, ...j};
}
const qs = o => Object.entries(o).filter(([, v]) => v !== '' && v != null).map(([k, v]) => k + '=' + encodeURIComponent(v)).join('&');

// ---------- Login / daftar ----------
function tampil() {
  const masuk = !!token;
  $('#viewLogin').hidden = masuk; $('#viewApp').hidden = !masuk;
  if (!masuk) return;
  document.body.dataset.role = me.role;
  $('#whoName').textContent = me.username; $('#whoRole').textContent = me.role;
  const menu = [['kamar', 'Kamar'], ['reservasi', isStaf() ? 'Reservasi' : 'Reservasi Saya']];
  if (isAdmin()) menu.push(['users', 'Pengguna']);
  menu.push(['libur', 'Hari Libur']);
  if (isAdmin()) menu.push(['logs', 'Log']);
  $('#nav').innerHTML = menu.map(([k, l]) => `<button class="tab" data-tab="${k}">${l}</button>`).join('');
  document.querySelectorAll('.tab').forEach(b => b.onclick = () => buka(b.dataset.tab));
  buka('kamar');
}
function logout() { token = null; me = null; sessionStorage.clear(); delete document.body.dataset.role; tampil(); }
$('#btnLogout').onclick = logout;
$('#keDaftar').onclick = () => { $('#formLogin').hidden = true; $('#formDaftar').hidden = false; };
$('#keLogin').onclick = () => { $('#formLogin').hidden = false; $('#formDaftar').hidden = true; };
$('#formLogin').onsubmit = async e => {
  e.preventDefault(); const b = $('#btnLogin'); b.disabled = true;
  try {
    const j = await api('/auth/login', 'POST', {username: $('#lUser').value, password: $('#lPass').value});
    token = j.token; me = j.user;
    sessionStorage.setItem('token', token); sessionStorage.setItem('me', JSON.stringify(me));
    $('#lPass').value = ''; tampil(); toast('Selamat datang, ' + me.nama);
  } catch {} finally { b.disabled = false; }
};
$('#formDaftar').onsubmit = async e => {
  e.preventDefault(); const b = $('#btnDaftar'); b.disabled = true;
  document.querySelectorAll('[data-e]').forEach(x => x.textContent = '');
  try {
    await api('/auth/register', 'POST', {nama: $('#dNama').value, username: $('#dUser').value, email: $('#dEmail').value, password: $('#dPass').value});
    toast('Pendaftaran berhasil, silakan masuk'); $('#lUser').value = $('#dUser').value; $('#keLogin').click(); $('#formDaftar').reset();
  } catch (er) {
    if (er.status === 422) document.querySelectorAll('[data-e]').forEach(x => x.textContent = er.errors?.[x.dataset.e] || '');
  } finally { b.disabled = false; }
};

// ---------- Navigasi ----------
function buka(t) {
  tab = t; st[t] = st[t] || {page: 1};
  document.querySelectorAll('.tab').forEach(b => b.classList.toggle('active', b.dataset.tab === t));
  ({kamar: tabKamar, reservasi: tabReservasi, users: tabUsers, libur: tabLibur, logs: tabLogs})[t]();
}
function pager(meta, fn) {
  return `<div class="pager"><button class="btn ghost dark" ${meta.page <= 1 ? 'disabled' : ''} onclick="${fn}(${meta.page - 1})">‹ Sebelumnya</button>
    <span class="muted">Hal. ${meta.page} / ${Math.max(meta.total_halaman, 1)} · ${meta.total} data</span>
    <button class="btn ghost dark" ${meta.page >= meta.total_halaman ? 'disabled' : ''} onclick="${fn}(${meta.page + 1})">Berikutnya ›</button></div>`;
}
function form(judul, isi, kirim, tombol = 'Simpan') {
  $('#dlgForm').innerHTML = `<h3>${judul}</h3>${isi}<div class="actions"><button type="button" class="btn ghost dark" id="dBatal">Batal</button><button class="btn gold" id="dOk">${tombol}</button></div>`;
  $('#dBatal').onclick = () => $('#dlg').close();
  $('#dlgForm').onsubmit = async e => {
    e.preventDefault(); $('#dOk').disabled = true;
    document.querySelectorAll('#dlgForm [data-err]').forEach(x => x.textContent = '');
    try { await kirim(); $('#dlg').close(); }
    catch (er) { if (er.status === 422) document.querySelectorAll('#dlgForm [data-err]').forEach(x => x.textContent = er.errors?.[x.dataset.err] || ''); }
    finally { $('#dOk').disabled = false; }
  };
  $('#dlg').showModal();
}
const fld = (id, label, tipe = 'text', extra = '', val = '') => `<label>${label}<input id="${id}" type="${tipe}" value="${esc(val)}" ${extra}><em data-err="${id.slice(1)}"></em></label>`;

// ---------- Kamar ----------
async function tabKamar(page) {
  const s = st.kamar; if (page) s.page = page;
  $('#main').innerHTML = `<div class="toolbar"><div class="search"><input id="cari" placeholder="Cari no. kamar atau tipe…" value="${esc(s.q || '')}"></div>
    <select id="fs"><option value="">Semua status</option>${['tersedia','terisi','perawatan'].map(x => `<option ${s.status === x ? 'selected' : ''}>${x}</option>`).join('')}</select>
    <select id="so"><option value="no_kamar">Urut: nomor</option><option value="harga" ${s.sort === 'harga' ? 'selected' : ''}>Harga ↑</option><option value="-harga" ${s.sort === '-harga' ? 'selected' : ''}>Harga ↓</option></select>
    <button class="btn gold staf-only" id="tambah">+ Tambah Kamar</button></div><div class="grid" id="grid"><div class="skel"></div><div class="skel"></div></div><div id="pg"></div>`;
  $('#cari').onchange = e => { s.q = e.target.value; s.page = 1; tabKamar(); };
  $('#fs').onchange = e => { s.status = e.target.value; s.page = 1; tabKamar(); };
  $('#so').onchange = e => { s.sort = e.target.value; s.page = 1; tabKamar(); };
  $('#tambah').onclick = () => formKamar();
  try {
    const j = await api('/kamar?' + qs({page: s.page, limit: 8, q: s.q, status: s.status, sort: s.sort}));
    s.data = j.data;
    $('#grid').innerHTML = j.data.length ? j.data.map(k => `<article class="kamar"><div class="head"><div><div class="no">${esc(k.no_kamar)}</div><div class="tipe">${esc(k.tipe)}</div></div>
      <span class="pill ${esc(k.status)}">${esc(k.status)}</span></div>
      <div class="body"><div class="harga">${rp(k.harga_per_malam)} <small>/ malam</small></div><div class="meta">Maks. ${esc(k.kapasitas)} orang</div></div>
      <div class="aksi">${k.status !== 'perawatan' ? `<button class="btn" onclick="formReservasi(${k.id})">Pesan</button>` : ''}
      <button class="btn staf-only" onclick="formKamar(${k.id})">Ubah</button><button class="btn del admin-only" onclick="hapus('kamar',${k.id})">Hapus</button></div></article>`).join('')
      : '<div class="empty">Tidak ada kamar yang cocok.</div>';
    $('#pg').innerHTML = pager(j.meta, 'tabKamar');
  } catch { $('#grid').innerHTML = ''; }
}
function formKamar(id) {
  const k = st.kamar.data.find(x => x.id === id) || {no_kamar: '', tipe: 'Standard', harga_per_malam: '', kapasitas: '', status: 'tersedia'};
  const sel = (i, l, o, v) => `<label>${l}<select id="${i}">${o.map(x => `<option ${x === v ? 'selected' : ''}>${x}</option>`).join('')}</select><em data-err="${i.slice(1)}"></em></label>`;
  form(id ? 'Ubah Kamar' : 'Tambah Kamar',
    fld('fno_kamar', 'No. Kamar', 'text', 'maxlength=10', k.no_kamar) + sel('ftipe', 'Tipe', ['Standard','Deluxe','Suite','Family'], k.tipe) +
    fld('fharga_per_malam', 'Harga / malam (Rp)', 'number', '', k.harga_per_malam) + fld('fkapasitas', 'Kapasitas', 'number', '', k.kapasitas) +
    sel('fstatus', 'Status', ['tersedia','terisi','perawatan'], k.status),
    async () => {
      const j = await api(id ? '/kamar/' + id : '/kamar', id ? 'PUT' : 'POST', {no_kamar: $('#fno_kamar').value.trim(), tipe: $('#ftipe').value,
        harga_per_malam: $('#fharga_per_malam').value, kapasitas: $('#fkapasitas').value, status: $('#fstatus').value});
      toast(j.pesan); tabKamar();
    });
}
function hapus(jenis, id) {
  form('Hapus data?', `<p class="muted">Data ${jenis} #${id} akan dihapus permanen.</p>`, async () => {
    const j = await api(`/${jenis}/${id}`, 'DELETE'); toast(j.pesan); buka(tab);
  }, 'Ya, hapus');
}

// ---------- Reservasi ----------
function formReservasi(kamarId, id) {
  const r = id ? st.reservasi.data.find(x => x.id === id) : {kamar_id: kamarId, check_in: '', check_out: '', jumlah_tamu: 1, catatan: ''};
  const k = st.kamar?.data?.find(x => x.id === r.kamar_id);
  form(id ? 'Ubah Reservasi' : 'Pesan Kamar ' + (k ? k.no_kamar : ''),
    fld('fcheck_in', 'Check-in', 'date', '', r.check_in) + fld('fcheck_out', 'Check-out', 'date', '', r.check_out) +
    fld('fjumlah_tamu', 'Jumlah tamu', 'number', 'min=1', r.jumlah_tamu) + fld('fcatatan', 'Catatan', 'text', 'maxlength=200', r.catatan) +
    '<em data-err="kamar_id"></em>',
    async () => {
      const j = await api(id ? '/reservasi/' + id : '/reservasi', id ? 'PUT' : 'POST', {kamar_id: r.kamar_id, check_in: $('#fcheck_in').value,
        check_out: $('#fcheck_out').value, jumlah_tamu: $('#fjumlah_tamu').value, catatan: $('#fcatatan').value});
      toast(j.pesan + ` · total ${rp(j.data.total_harga)}`); buka('reservasi');
    });
}
async function tabReservasi(page) {
  const s = st.reservasi; if (page) s.page = page;
  $('#main').innerHTML = `<div class="filters"><select id="fs"><option value="">Semua status</option>${['menunggu','dikonfirmasi','checkin','selesai','dibatalkan'].map(x => `<option ${s.status === x ? 'selected' : ''}>${x}</option>`).join('')}</select>
    <input id="cari" placeholder="Cari kamar/nama…" value="${esc(s.q || '')}"></div><div id="info"></div><div class="table-wrap"><table><thead><tr><th>#</th><th>Kamar</th>${isStaf() ? '<th>Tamu</th>' : ''}<th>Menginap</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead><tbody id="rows"></tbody></table></div><div id="pg"></div>`;
  $('#fs').onchange = e => { s.status = e.target.value; s.page = 1; tabReservasi(); };
  $('#cari').onchange = e => { s.q = e.target.value; s.page = 1; tabReservasi(); };
  try {
    const j = await api('/reservasi?' + qs({page: s.page, limit: 8, q: s.q, status: s.status, sort: '-id'}));
    s.data = j.data;
    $('#rows').innerHTML = j.data.map(r => `<tr><td>${r.id}</td><td>${esc(r.no_kamar)} (${esc(r.tipe)})</td>${isStaf() ? `<td>${esc(r.nama_tamu)}</td>` : ''}
      <td>${esc(r.check_in)} → ${esc(r.check_out)}</td><td>${rp(r.total_harga)}</td><td><span class="pill ${esc(r.status)}">${esc(r.status)}</span></td>
      <td><button class="btn" onclick="kurs(${r.id})">Kurs</button> <button class="btn" onclick="liburRsv(${r.id})">Libur</button>
      ${r.status === 'menunggu' ? `<button class="btn" onclick="formReservasi(null,${r.id})">Ubah</button>` : ''}
      ${['menunggu','dikonfirmasi'].includes(r.status) ? `<button class="btn" onclick="ubahStatus(${r.id},'dibatalkan')">Batalkan</button>` : ''}
      ${isStaf() && r.status === 'menunggu' ? `<button class="btn" onclick="ubahStatus(${r.id},'dikonfirmasi')">Konfirmasi</button>` : ''}
      ${isStaf() && r.status === 'dikonfirmasi' ? `<button class="btn" onclick="ubahStatus(${r.id},'checkin')">Check-in</button>` : ''}
      ${isStaf() && r.status === 'checkin' ? `<button class="btn" onclick="ubahStatus(${r.id},'selesai')">Selesai</button>` : ''}
      ${isAdmin() ? `<button class="btn" onclick="hapus('reservasi',${r.id})">Hapus</button>` : ''}</td></tr>`).join('') || `<tr><td colspan="7" class="muted">Belum ada reservasi.</td></tr>`;
    $('#pg').innerHTML = pager(j.meta, 'tabReservasi');
  } catch {}
}
async function ubahStatus(id, status) {
  try { const j = await api(`/reservasi/${id}/status`, 'PATCH', {status}); toast(j.pesan); tabReservasi(); } catch {}
}
const infoBox = h => { $('#info').innerHTML = `<div class="info">${h}</div>`; $('#info').scrollIntoView({behavior: 'smooth'}); };
async function kurs(id) {
  try {
    const j = await api(`/reservasi/${id}/kurs?mata_uang=USD`);
    infoBox(`<b>Reservasi #${id}</b>: ${rp(j.data.total_idr)} ≈ <b>USD ${j.data.total_konversi}</b> (1 USD = ${rp(j.data.kurs_idr)})<br>
      <small>Data: ${esc(j.asal_data)}${j.asal_data === 'cache-cadangan' ? ' (layanan kurs sedang gagal, memakai data tersimpan)' : ''} · Sumber: <a href="${esc(j.sumber.url)}" target="_blank" rel="noopener">${esc(j.sumber.nama)}</a></small>`);
  } catch (e) { infoBox(`Kurs belum tersedia: ${esc(e.pesan || 'terjadi kesalahan')}`); }
}
async function liburRsv(id) {
  try {
    const j = await api(`/reservasi/${id}/libur`); const d = j.data;
    infoBox(d.ada_libur ? `<b>Reservasi #${id}</b> menginap saat libur nasional: ${d.hari_libur.map(h => `${esc(h.tanggal)} ${esc(h.nama)}`).join(', ')}` : `<b>Reservasi #${id}</b>: tidak ada hari libur nasional selama menginap.`
      + `<br><small>Data: ${esc(j.asal_data)} · Sumber: <a href="${esc(j.sumber.url)}" target="_blank" rel="noopener">${esc(j.sumber.nama)}</a></small>`);
  } catch (e) { infoBox(`Data libur belum tersedia: ${esc(e.pesan || 'terjadi kesalahan')}`); }
}

// ---------- Pengguna (admin) ----------
async function tabUsers(page) {
  const s = st.users; if (page) s.page = page;
  $('#main').innerHTML = `<div class="filters"><input id="cari" placeholder="Cari nama/username/email…" value="${esc(s.q || '')}"></div>
    <div class="table-wrap"><table><thead><tr><th>#</th><th>Nama</th><th>Username</th><th>Email</th><th>Role</th></tr></thead><tbody id="rows"></tbody></table></div><div id="pg"></div>`;
  $('#cari').onchange = e => { s.q = e.target.value; s.page = 1; tabUsers(); };
  try {
    const j = await api('/users?' + qs({page: s.page, limit: 10, q: s.q}));
    $('#rows').innerHTML = j.data.map(u => `<tr><td>${u.id}</td><td>${esc(u.nama)}</td><td>${esc(u.username)}</td><td>${esc(u.email)}</td><td>
      <select onchange="ubahRole(${u.id},this)" ${u.id === me.id ? 'disabled' : ''}>${['admin','resepsionis','tamu'].map(r => `<option ${r === u.role ? 'selected' : ''}>${r}</option>`).join('')}</select></td></tr>`).join('');
    $('#pg').innerHTML = pager(j.meta, 'tabUsers');
  } catch {}
}
async function ubahRole(id, el) {
  try { const j = await api(`/users/${id}/role`, 'PATCH', {role: el.value}); toast(j.pesan); } catch { tabUsers(); }
}

// ---------- Hari libur ----------
async function tabLibur() {
  const th = new Date().getFullYear();
  $('#main').innerHTML = `<div class="filters"><select id="th">${[0,1,2].map(i => `<option>${th + i}</option>`).join('')}</select></div><div id="info"></div>`;
  const muat = async () => {
    try {
      const j = await api('/libur?tahun=' + $('#th').value);
      $('#info').innerHTML = `<div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Hari libur nasional</th></tr></thead><tbody>${j.data.map(h => `<tr><td>${esc(h.tanggal)}</td><td>${esc(h.nama)}</td></tr>`).join('')}</tbody></table></div>
        <p class="muted" style="margin-top:.6rem">Data: ${esc(j.asal_data)} · Sumber: <a href="${esc(j.sumber.url)}" target="_blank" rel="noopener">${esc(j.sumber.nama)}</a></p>`;
    } catch (e) { $('#info').innerHTML = `<div class="info">Data hari libur belum tersedia: ${esc(e.pesan || '')}</div>`; }
  };
  $('#th').onchange = muat; muat();
}

// ---------- Log (admin) ----------
async function tabLogs(page) {
  const s = st.logs; if (page) s.page = page;
  $('#main').innerHTML = `<div class="filters"><input id="fst" type="number" placeholder="Status, mis. 403" value="${esc(s.status || '')}"><input id="fu" placeholder="Username" value="${esc(s.username || '')}">
    <button class="btn gold" id="fcari">Filter</button></div><div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Jenis</th><th>Method</th><th>Path</th><th>Status</th><th>IP</th><th>User</th><th>ms</th><th>Pesan</th></tr></thead><tbody id="rows"></tbody></table></div><div id="pg"></div>`;
  $('#fcari').onclick = () => { s.status = $('#fst').value; s.username = $('#fu').value; s.page = 1; tabLogs(); };
  try {
    const j = await api('/logs?' + qs({page: s.page, limit: 15, status: s.status, username: s.username}));
    $('#rows').innerHTML = j.data.map(l => `<tr><td>${esc(l.waktu)}</td><td>${esc(l.jenis)}</td><td>${esc(l.method)}</td><td>${esc(l.path)}</td><td class="st s${String(l.status)[0]}">${esc(l.status)}</td>
      <td>${esc(l.ip)}</td><td>${esc(l.username ?? '-')}</td><td>${esc(l.durasi_ms)}</td><td>${esc(l.pesan)}</td></tr>`).join('');
    $('#pg').innerHTML = pager(j.meta, 'tabLogs');
  } catch {}
}

tampil();
