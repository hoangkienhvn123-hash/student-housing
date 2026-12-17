const API = '../api/';
let me = null;
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const n = v => Number(v || 0);
const fmt = v => n(v).toLocaleString('vi-VN');

async function api(path, method = 'GET', body = null) {
  const res = await fetch(API + path, {
    method, credentials: 'same-origin',
    headers: body ? {'Content-Type': 'application/json'} : {},
    body: body ? JSON.stringify(body) : null
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (data.code === 'session_expired') showGate(true);
    throw new Error(data.error || 'Lỗi ' + res.status);
  }
  return data;
}
const msg = (sel, text, ok = true) => { $(sel).className = 'small mt-2 text-' + (ok ? 'success' : 'danger'); $(sel).textContent = text; };

function showGate(notLoggedIn) {                           // không đủ quyền hoặc hết phiên: báo rồi chuyển trang
  $('#app').classList.add('d-none');
  const g = $('#gate'); g.classList.remove('d-none');
  g.innerHTML = notLoggedIn
    ? '<strong>Phiên đăng nhập đã hết hạn hoặc bạn chưa đăng nhập.</strong> Đang chuyển về trang đăng nhập...'
    : '<strong>403 Forbidden.</strong> Tài khoản của bạn không có quyền vào trang quản trị. Đang chuyển về trang chủ...';
  setTimeout(() => { location.href = notLoggedIn ? 'index.html?login=1' : 'index.html'; }, 2500);
}

/* ---------- Tổng quan ---------- */
function card(title, value, sub, color = 'dark') {
  return `<div class="col-6 col-lg-3"><div class="card stat h-100"><div class="card-body">
    <div class="small text-muted">${title}</div><div class="v text-${color}">${value}</div>
    <div class="small text-muted">${sub}</div></div></div></div>`;
}

async function loadStats() {
  const s = await api('admin.php?action=stats');
  const u = s.users, rv = s.reviews, im = s.images, jb = s.jobs;
  const usersTotal = n(u.student) + n(u.landlord) + n(u.admin);
  $('#stamp').textContent = '· ' + new Date().toLocaleString('vi-VN');
  $('#cards').innerHTML =
    card('Nhà trọ', fmt(s.houses), `đã thuê ${n(s.house_status.rented)} · còn trống ${n(s.house_status.available)}`, 'primary') +
    card('Doanh thu thuê / tháng', fmt(s.revenue) + ' đ', `${n(s.rentals.active)} hợp đồng đang hiệu lực`, 'success') +
    card('Hợp đồng thuê', fmt(n(s.rentals.active) + n(s.rentals.ended) + n(s.rentals.cancelled)), `kết thúc ${n(s.rentals.ended)} · hủy ${n(s.rentals.cancelled)}`) +
    card('Người dùng', fmt(usersTotal), `SV ${n(u.student)} · Chủ trọ ${n(u.landlord)} · Admin ${n(u.admin)} · Khóa ${n(s.locked)}`) +
    card('Review', fmt(n(rv.pending) + n(rv.done) + n(rv.failed)), `AI xong ${n(rv.done)} · chờ ${n(rv.pending)}`, 'info') +
    card('Ảnh nhà trọ', fmt(n(im.pending) + n(im.processing) + n(im.done) + n(im.failed)), `AI xong ${n(im.done)} · chờ ${n(im.pending) + n(im.processing)}`, 'success') +
    card('Hàng đợi AI chờ xử lý', fmt(n(jb.pending) + n(jb.processing)), `Hoàn tất ${n(jb.done)}`, n(jb.pending) ? 'warning' : 'dark') +
    card('Tác vụ AI thất bại', fmt(n(jb.failed) + n(rv.failed)), `ảnh/review cần chạy lại`, (n(jb.failed) + n(rv.failed)) ? 'danger' : 'dark') +
    card('Token đã dùng', fmt(s.tokens.in + s.tokens.out), `vào ${fmt(s.tokens.in)} · ra ${fmt(s.tokens.out)}`) +
    card('Lượt gọi AI', fmt(s.calls.ok + s.calls.error), `thành công ${fmt(s.calls.ok)} · lỗi ${fmt(s.calls.error)}`);

  $('#tasks').innerHTML = s.tasks.length ? s.tasks.map(t => `<tr><td>${esc(t.task)}</td><td>${fmt(t.calls)}</td>
    <td>${fmt(t.err)}</td><td>${fmt(t.tin)}</td><td>${fmt(t.tout)}</td></tr>`).join('')
    : '<tr><td colspan="5" class="text-muted">Chưa có lượt gọi AI nào.</td></tr>';
  $('#errors').innerHTML = s.errors.length ? s.errors.map(e => `<tr><td class="text-nowrap">${esc(e.created_at)}</td>
    <td>${esc(e.task)}</td><td>${esc(e.error_message)}</td></tr>`).join('')
    : '<tr><td colspan="3" class="text-muted">Không có lỗi.</td></tr>';
}

$('#btnRescan').onclick = async () => {
  const b = $('#btnRescan'); b.disabled = true; msg('#rescanMsg', 'Đang quét và chạy lại AI...');
  try {
    const r = await api('admin.php?action=rescan', 'POST', {});
    msg('#rescanMsg', `Review chờ: ${r.reviews_checked} (xử lý được ${r.reviews_ok}). Job lỗi đưa lại hàng đợi: ${r.jobs_requeued}. Job vừa chạy: ${r.jobs_processed} (thành công ${r.jobs_ok}).`);
    loadStats();
  } catch (e) { msg('#rescanMsg', e.message, false); }
  b.disabled = false;
};

$('#btnPrint').onclick = () => {
  bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-bs-target="#tab-overview"]')).show();
  setTimeout(() => window.print(), 300);
};

/* ---------- Người dùng ---------- */
const ROLE_NAMES = {student: 'Sinh viên', landlord: 'Chủ trọ', admin: 'Admin'};
const opts = (map, cur) => Object.entries(map).map(([k, v]) => `<option value="${k}" ${k === cur ? 'selected' : ''}>${v}</option>`).join('');

async function loadUsers() {
  const rows = await api('admin.php?action=users&q=' + encodeURIComponent($('#uq').value));
  $('#users').innerHTML = rows.map(u => {
    const self = +u.id === +me.id;
    return `<tr data-id="${u.id}">
      <td>${esc(u.email)}</td><td>${esc(u.full_name)}</td>
      <td><select class="form-select form-select-sm f-role" ${self ? 'disabled' : ''}>${opts(ROLE_NAMES, u.role)}</select></td>
      <td><select class="form-select form-select-sm f-status" ${self ? 'disabled' : ''}>${opts({active: 'Hoạt động', locked: 'Khóa'}, u.status)}</select></td>
      <td>${u.house_count}</td><td>${u.review_count}</td>
      <td class="text-nowrap">${self ? '<span class="text-muted small">(bạn)</span>' : `
        <button class="btn btn-sm btn-primary" data-act="save">Lưu</button>
        <button class="btn btn-sm btn-secondary" data-act="pw">Đặt lại MK</button>
        <button class="btn btn-sm btn-outline-danger" data-act="del">Xóa</button>`}</td></tr>`;
  }).join('') || '<tr><td colspan="7" class="text-muted">Không có tài khoản nào.</td></tr>';
}

$('#users').onclick = async e => {
  const act = e.target.dataset.act;
  if (!act) return;
  const tr = e.target.closest('tr'), id = +tr.dataset.id;
  const note = t => { $('#usersMsg').className = 'small text-success'; $('#usersMsg').textContent = t; };
  const fail = err => { $('#usersMsg').className = 'small text-danger'; $('#usersMsg').textContent = err.message; };
  try {
    if (act === 'save') {
      await api('admin.php?action=update_user', 'POST', {id, role: tr.querySelector('.f-role').value, status: tr.querySelector('.f-status').value});
      note('Đã lưu thay đổi.');
    } else if (act === 'pw') {
      const p = prompt('Nhập mật khẩu mới cho tài khoản này (từ 6 ký tự):');
      if (p === null) return;
      await api('admin.php?action=reset_password', 'POST', {id, password: p});
      note('Đã đặt lại mật khẩu.');
    } else if (act === 'del') {
      if (!confirm('Xóa tài khoản này?')) return;
      await api('admin.php?action=delete_user&id=' + id, 'DELETE');
      note('Đã xóa tài khoản.'); loadUsers(); loadStats();
    }
  } catch (err) { fail(err); }
};
$('#btnUq').onclick = loadUsers;
$('#uq').onkeydown = e => { if (e.key === 'Enter') loadUsers(); };

$('#newUser').onsubmit = async e => {
  e.preventDefault();
  try {
    await api('admin.php?action=create_user', 'POST', Object.fromEntries(new FormData(e.target)));
    e.target.reset(); msg('#newUserMsg', 'Đã tạo tài khoản.'); loadUsers(); loadStats();
  } catch (err) { msg('#newUserMsg', err.message, false); }
};

/* ---------- Cài đặt ---------- */
async function loadSettings() {
  const {values, defs} = await api('admin.php?action=settings');
  $('#settingsGrid').innerHTML = Object.entries(defs).map(([k, d]) => `
    <div class="col-md-4"><div class="card h-100"><div class="card-body">
      <label class="form-label small fw-bold" for="s_${k}">${esc(d.label)}</label>
      <input id="s_${k}" name="${k}" type="number" min="${d.min}" max="${d.max}" class="form-control" value="${values[k]}">
      <div class="form-text">Từ ${d.min} đến ${d.max}</div></div></div></div>`).join('');
}
$('#settingsForm').onsubmit = async e => {
  e.preventDefault();
  try {
    await api('admin.php?action=settings', 'POST', Object.fromEntries(new FormData(e.target)));
    msg('#settingsMsg', 'Đã lưu. Cài đặt có hiệu lực ngay.');
  } catch (err) { msg('#settingsMsg', err.message, false); }
};

/* ---------- Chống gửi trùng: khóa nút submit trong lúc form đang được xử lý ---------- */
document.querySelectorAll('form').forEach(f => {
  const handler = f.onsubmit;
  if (!handler) return;
  f.onsubmit = async e => {
    const btn = e.submitter || f.querySelector('button');
    if (btn && btn.disabled) { e.preventDefault(); return; }
    if (btn) btn.disabled = true;
    try { await handler.call(f, e); } finally { if (btn) btn.disabled = false; }
  };
});

/* ---------- Khởi động ---------- */
(async () => {
  try { me = (await api('auth.php?action=me')).user; } catch (e) {}
  if (!me || me.role !== 'admin') { showGate(!me); return; }
  $('#app').classList.remove('d-none');
  $('#who').textContent = me.full_name + ' (Admin)';
  loadStats(); loadUsers(); loadSettings();
})();
