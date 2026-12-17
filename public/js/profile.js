const API = '../api/';
let me = null, isStudent = false;
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const when = v => new Date(String(v).replace(' ', 'T')).toLocaleString('vi-VN', {hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric'});
const stars = n => '★'.repeat(n) + '☆'.repeat(5 - n);

async function api(path, method = 'GET', body = null) {
  const res = await fetch(API + path, {
    method, credentials: 'same-origin',
    headers: body ? {'Content-Type': 'application/json'} : {},
    body: body ? JSON.stringify(body) : null
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (data.code === 'session_expired') gateLogin();
    throw new Error(data.error || 'Lỗi ' + res.status);
  }
  return data;
}
function gateLogin() {                                       // chưa đăng nhập / hết phiên: báo rồi chuyển về đăng nhập
  $('#app').classList.add('d-none');
  $('#gate').classList.remove('d-none');
  $('#gate').innerHTML = '<strong>Phiên đăng nhập đã hết hạn hoặc bạn chưa đăng nhập.</strong> Đang chuyển về trang đăng nhập...';
  setTimeout(() => { location.href = 'index.html?login=1'; }, 2500);
}
const msg = (sel, text, ok = true) => { $(sel).className = 'small mt-2 text-' + (ok ? 'success' : 'danger'); $(sel).textContent = text; };

const ST = {pending: ['warning', 'Chờ xác nhận'], confirmed: ['success', 'Đã xác nhận'], declined: ['danger', 'Bị từ chối'], cancelled: ['secondary', 'Đã hủy']};
const badge = s => `<span class="badge bg-${ST[s][0]}">${ST[s][1]}</span>`;
const SENT = {positive: ['success', 'Tích cực'], neutral: ['secondary', 'Trung tính'], negative: ['danger', 'Tiêu cực']};
const card = (t, v, sub) => `<div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">${t}</div>
  <div class="fs-3 fw-bold">${v}</div><div class="small text-muted">${sub}</div></div></div></div>`;

async function loadViewings() {
  const rows = await api('viewings.php?scope=' + (isStudent ? 'mine' : 'incoming'));
  const upcoming = rows.filter(v => v.status === 'confirmed' && new Date(v.visit_at.replace(' ', 'T')) > new Date()).length;
  const pending = rows.filter(v => v.status === 'pending').length;
  if (isStudent) {
    $('#viewTitle').textContent = 'Lịch xem phòng của tôi';
    $('#viewHint').textContent = 'Các yêu cầu bạn đã gửi tới chủ trọ. Bạn có thể hủy lịch chưa diễn ra.';
    $('#viewHead').innerHTML = '<tr><th>Nhà trọ</th><th>Thời gian</th><th>Chủ trọ</th><th>Trạng thái</th><th></th></tr>';
    $('#viewBody').innerHTML = rows.map(v => `<tr><td><strong>${esc(v.title)}</strong><div class="small text-muted">${esc(v.address)}</div></td>
      <td>${when(v.visit_at)}${v.note ? `<div class="small text-muted">${esc(v.note)}</div>` : ''}</td>
      <td>${esc(v.owner_name)}<div class="small text-muted">${esc(v.owner_phone || '')}</div></td><td>${badge(v.status)}</td>
      <td>${['pending', 'confirmed'].includes(v.status) ? `<button class="btn btn-sm btn-outline-danger" data-id="${v.id}" data-st="cancelled">Hủy lịch</button>` : ''}</td></tr>`).join('')
      || '<tr><td colspan="5" class="text-muted">Bạn chưa đặt lịch xem phòng nào. Mở một nhà trọ rồi bấm "Đặt lịch".</td></tr>';
  } else {
    $('#viewTitle').textContent = 'Yêu cầu xem phòng của khách';
    $('#viewHint').textContent = 'Xác nhận hoặc từ chối các lịch hẹn gửi tới nhà trọ của bạn.';
    $('#viewHead').innerHTML = '<tr><th>Nhà trọ</th><th>Khách</th><th>Thời gian</th><th>Trạng thái</th><th></th></tr>';
    $('#viewBody').innerHTML = rows.map(v => `<tr><td><strong>${esc(v.title)}</strong></td>
      <td>${esc(v.student_name)}<div class="small text-muted">${esc(v.student_phone || '')} ${esc(v.student_school || '')}</div></td>
      <td>${when(v.visit_at)}${v.note ? `<div class="small text-muted">${esc(v.note)}</div>` : ''}</td><td>${badge(v.status)}</td>
      <td class="text-nowrap">${v.status === 'pending' ? `<button class="btn btn-sm btn-success" data-id="${v.id}" data-st="confirmed">Xác nhận</button>
        <button class="btn btn-sm btn-outline-danger" data-id="${v.id}" data-st="declined">Từ chối</button>` : ''}</td></tr>`).join('')
      || '<tr><td colspan="5" class="text-muted">Chưa có yêu cầu xem phòng nào.</td></tr>';
  }
  return {upcoming, pending, total: rows.length};
}

$('#viewBody').onclick = async e => {
  const id = e.target.dataset.id;
  if (!id) return;
  if (e.target.dataset.st === 'cancelled' && !confirm('Hủy lịch xem phòng này?')) return;
  try {
    await api('viewings.php', 'PUT', {id: +id, status: e.target.dataset.st});
    loadAll();
  } catch (err) { msg('#viewMsg', err.message, false); }
};

const RS = {active: ['success', 'Đang hiệu lực'], ended: ['secondary', 'Đã kết thúc'], cancelled: ['danger', 'Đã hủy']};
const vnd = v => Number(v).toLocaleString('vi-VN') + ' đ';
const dmy = d => String(d || '').split('-').reverse().join('/');

async function loadRentals() {
  const rows = await api('rentals.php?scope=' + (isStudent ? 'mine' : 'owner'));
  const rs = r => `<span class="badge bg-${RS[r.status][0]}">${RS[r.status][1]}</span>`;
  const price = r => `${vnd(r.monthly_price)}<div class="small text-muted">Cọc ${vnd(r.deposit)}</div>`;
  if (isStudent) {
    $('#rentTitle').textContent = 'Phòng tôi thuê';
    $('#rentHint').textContent = 'Các hợp đồng thuê của bạn trên hệ thống. Chủ trọ là người tạo và kết thúc hợp đồng.';
    $('#rentHead').innerHTML = '<tr><th>Nhà trọ</th><th>Thời hạn</th><th>Giá/tháng</th><th>Chủ trọ</th><th>Trạng thái</th></tr>';
    $('#rentBody').innerHTML = rows.map(r => `<tr><td><strong>${esc(r.title)}</strong><div class="small text-muted">${esc(r.address)}</div></td>
      <td>${dmy(r.start_date)} → ${dmy(r.end_date)}</td><td>${price(r)}</td>
      <td>${esc(r.owner_name)}<div class="small text-muted">${esc(r.owner_phone || '')}</div></td><td>${rs(r)}</td></tr>`).join('')
      || '<tr><td colspan="5" class="text-muted">Bạn chưa có hợp đồng thuê nào.</td></tr>';
  } else {
    $('#rentTitle').textContent = 'Hợp đồng thuê các nhà trọ của tôi';
    $('#rentHint').textContent = 'Tạo hợp đồng ở trang chi tiết nhà trọ (trang Tìm trọ). Tại đây bạn theo dõi và kết thúc hợp đồng.';
    $('#rentHead').innerHTML = '<tr><th>Nhà trọ</th><th>Người thuê</th><th>Thời hạn</th><th>Giá/tháng</th><th>Trạng thái</th><th></th></tr>';
    $('#rentBody').innerHTML = rows.map(r => `<tr><td><strong>${esc(r.title)}</strong></td>
      <td>${esc(r.tenant_name)}<div class="small text-muted">${esc(r.tenant_phone || r.tenant_email)} ${esc(r.tenant_school || '')}</div></td>
      <td>${dmy(r.start_date)} → ${dmy(r.end_date)}</td><td>${price(r)}</td><td>${rs(r)}</td>
      <td>${r.status === 'active' ? `<button class="btn btn-sm btn-outline-danger" data-rent="${r.id}">Kết thúc</button>` : ''}</td></tr>`).join('')
      || '<tr><td colspan="6" class="text-muted">Chưa có hợp đồng thuê nào.</td></tr>';
  }
}
$('#rentBody').onclick = async e => {
  const id = e.target.dataset.rent;
  if (!id || !confirm('Kết thúc hợp đồng thuê này?')) return;
  try { await api('rentals.php', 'PUT', {id: +id, action: 'end'}); loadRentals(); }
  catch (err) { $('#rentMsg').className = 'small mt-2 text-danger'; $('#rentMsg').textContent = err.message; }
};

async function loadNotifs() {
  const r = await api('notifications.php');
  $('#unread').textContent = r.unread > 0 ? r.unread + ' mới' : '';
  $('#notifs').innerHTML = r.items.map(n => `<div class="border-bottom py-2 small ${n.is_read ? 'text-muted' : ''}">
    ${n.is_read ? '' : '<span class="text-primary">●</span> '}${esc(n.message)}<div class="text-muted">${when(n.created_at)}</div></div>`).join('')
    || '<p class="text-muted small mb-0">Chưa có thông báo nào.</p>';
  return r.unread;
}
$('#btnReadAll').onclick = async () => { await api('notifications.php', 'POST', {}); loadNotifs(); };

async function loadReviews() {
  const rows = await api('reviews.php?mine=1');
  $('#myReviews').innerHTML = rows.map(r => `<div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between">
    <strong>${esc(r.title)}</strong><span class="text-warning">${stars(r.rating)}</span></div>
    <div class="small">${esc(r.content)}</div>
    ${r.ai_status === 'done' ? `<div class="small mt-1">🤖 ${esc(r.ai_summary)} <span class="badge bg-${SENT[r.sentiment][0]}">${SENT[r.sentiment][1]}</span></div>`
      : '<div class="small text-muted mt-1">⏳ AI đang chờ xử lý</div>'}</div>`).join('')
    || '<p class="text-muted small mb-0">Bạn chưa viết đánh giá nào.</p>';
  return rows.length;
}

async function loadProfile() {
  const p = await api('profile.php');
  $('#pEmail').value = p.email;
  const f = $('#profileForm');
  f.elements.full_name.value = p.full_name || '';
  f.elements.phone.value = p.phone || '';
  f.elements.school.value = p.school || '';
}

$('#profileForm').onsubmit = async e => {
  e.preventDefault();
  try {
    await api('profile.php?action=update', 'POST', Object.fromEntries(new FormData(e.target)));
    msg('#profileMsg', 'Đã lưu thông tin cá nhân.');
  } catch (err) { msg('#profileMsg', err.message, false); }
};
$('#pwForm').onsubmit = async e => {
  e.preventDefault();
  const d = Object.fromEntries(new FormData(e.target));
  if (d.new_password !== d.confirm) { msg('#pwMsg', 'Mật khẩu nhập lại không khớp', false); return; }
  try {
    await api('profile.php?action=password', 'POST', {current_password: d.current_password, new_password: d.new_password});
    e.target.reset(); msg('#pwMsg', 'Đã đổi mật khẩu.');
  } catch (err) { msg('#pwMsg', err.message, false); }
};

async function loadAll() {
  loadRentals();
  const [v, unread, reviewCount] = await Promise.all([loadViewings(), loadNotifs(), isStudent ? loadReviews() : Promise.resolve(0)]);
  $('#cards').innerHTML = isStudent
    ? card('Đánh giá của tôi', reviewCount, 'nhà trọ đã đánh giá') + card('Lịch xem phòng sắp tới', v.upcoming, `${v.total} lịch hẹn tổng cộng`) + card('Thông báo chưa đọc', unread, 'từ hệ thống')
    : card('Yêu cầu chờ xác nhận', v.pending, `${v.total} yêu cầu tổng cộng`) + card('Lịch đã xác nhận sắp tới', v.upcoming, 'khách sẽ đến xem') + card('Thông báo chưa đọc', unread, 'từ hệ thống');
}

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

(async () => {
  try { me = (await api('auth.php?action=me')).user; } catch (e) {}
  if (!me) { gateLogin(); return; }
  isStudent = me.role === 'student';
  $('#app').classList.remove('d-none');
  $('#who').textContent = me.full_name;
  if (isStudent) $('#reviewCard').classList.remove('d-none');
  loadProfile();
  loadAll();
})();
