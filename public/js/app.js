const API = '../api/';
let me = null, cursor = null, curHouse = null, regMode = false, pumping = false;
let upMsg = {house: 0, html: ''};

const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => Number(n).toLocaleString('vi-VN') + ' đ';
const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
const stars = n => '★'.repeat(Math.round(n)) + '☆'.repeat(5 - Math.round(n));
const statusBadge = st => st === 'rented' ? '<span class="badge bg-secondary">Đã cho thuê</span>' : '<span class="badge bg-success">Còn trống</span>';
const dmy = d => String(d || '').split('-').reverse().join('/');
const SENT = {positive: ['success', 'Tích cực'], neutral: ['secondary', 'Trung tính'], negative: ['danger', 'Tiêu cực']};

let expiring = false;
function flash(text, type = 'warning') { $('#flash').innerHTML = `<div class="alert alert-${type}">${esc(text)}</div>`; }
function handleExpired() {                                   // phiên hết hạn: báo và tự chuyển về đăng nhập
  if (expiring) return;
  expiring = true;
  me = null; renderNav();
  document.querySelectorAll('.modal.show').forEach(m => bootstrap.Modal.getOrCreateInstance(m).hide());
  flash('Phiên đăng nhập đã hết hạn. Đang chuyển về trang đăng nhập...');
  setTimeout(() => { expiring = false; $('#flash').innerHTML = ''; openAuth(false); loadList(true); }, 1500);
}

async function api(path, method = 'GET', body = null) {
  const isForm = body instanceof FormData;
  const res = await fetch(API + path, {
    method, credentials: 'same-origin',
    headers: body && !isForm ? {'Content-Type': 'application/json'} : {},
    body: body ? (isForm ? body : JSON.stringify(body)) : null
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (data.code === 'session_expired' && me) handleExpired();
    throw new Error(data.error || 'Lỗi ' + res.status);
  }
  return data;
}

/* ---------- Nav & Auth ---------- */
function renderNav() {
  const n = $('#nav');
  if (!me) {
    n.innerHTML = '<button class="btn btn-light btn-sm" id="btnLogin">Đăng nhập</button>';
    $('#btnLogin').onclick = () => openAuth(false);
    return;
  }
  const roleName = {student: 'Sinh viên', landlord: 'Chủ trọ', admin: 'Admin'}[me.role];
  n.innerHTML = `<a href="profile.html" class="btn btn-outline-light btn-sm">👤 Tài khoản <span id="notifBadge" class="badge bg-danger"></span></a>` +
    `<span>${esc(me.full_name)} (${roleName})</span>` +
    (me.role === 'admin' ? '<a href="admin.html" class="btn btn-info btn-sm">⚙ Quản trị</a>' : '') +
    (['landlord', 'admin'].includes(me.role) ? '<button class="btn btn-warning btn-sm" id="btnAdd">+ Thêm trọ</button>' : '') +
    '<button class="btn btn-light btn-sm" id="btnOut">Đăng xuất</button>';
  if ($('#btnAdd')) $('#btnAdd').onclick = () => openHouseForm(null);
  $('#btnOut').onclick = async () => { await api('auth.php?action=logout'); me = null; renderNav(); loadList(true); };
  refreshBadge();
}

async function refreshBadge() {
  try {
    const r = await api('notifications.php?count=1');
    const el = $('#notifBadge');
    if (el) el.textContent = r.unread > 0 ? r.unread : '';
  } catch (e) { /* chưa đăng nhập */ }
}

function openAuth(reg) {
  regMode = reg;
  $('#authTitle').textContent = reg ? 'Đăng ký' : 'Đăng nhập';
  $('#regOnly').classList.toggle('d-none', !reg);
  $('#authSwitch').textContent = reg ? 'Đã có tài khoản? Đăng nhập' : 'Chưa có tài khoản? Đăng ký';
  $('#authErr').classList.add('d-none');
  modal('authModal').show();
}
$('#authSwitch').onclick = () => openAuth(!regMode);

$('#authForm').onsubmit = async e => {
  e.preventDefault();
  const d = Object.fromEntries(new FormData(e.target));
  try {
    if (regMode) {
      await api('auth.php?action=register', 'POST', d);
      openAuth(false);
      $('#authErr').className = 'alert alert-success';
      $('#authErr').textContent = 'Đăng ký thành công. Hãy đăng nhập.';
      return;
    }
    me = (await api('auth.php?action=login', 'POST', d)).user;
    modal('authModal').hide();
    renderNav(); loadList(true);
  } catch (err) {
    $('#authErr').className = 'alert alert-danger';
    $('#authErr').textContent = err.message;
  }
};

/* ---------- Danh sách trọ (keyset pagination) ---------- */
async function loadList(reset) {
  if (reset) { cursor = null; $('#list').innerHTML = ''; }
  const p = new URLSearchParams(new FormData($('#filter')));
  if (cursor) p.set('cursor', cursor);
  const data = await api('houses.php?' + p.toString());
  if (data.total !== null && data.total !== undefined) $('#count').textContent = 'Hiển thị ' + data.total + ' nhà trọ';
  if (reset && !data.items.length) $('#list').innerHTML = '<p class="text-muted">Không tìm thấy nhà trọ phù hợp.</p>';
  for (const h of data.items) {
    const col = document.createElement('div');
    col.className = 'col-md-4';
    col.innerHTML = `<div class="card h-100 shadow-sm" role="button">
      ${h.cover_id ? `<img src="${API}image.php?id=${h.cover_id}&thumb=1" class="card-img-top" style="height:160px;object-fit:cover" alt="${esc(h.cover_alt || h.title)}">` : ''}
      <div class="card-body">
        <h6 class="card-title">${esc(h.title)} ${statusBadge(h.status)}</h6>
        <p class="text-muted small mb-1">📍 ${esc(h.address)}${h.district ? ', ' + esc(h.district) : ''}</p>
        <p class="fw-bold text-primary mb-1">${money(h.price)}/tháng</p>
        <p class="small mb-0">${h.area_m2 ? esc(h.area_m2) + ' m² · ' : ''}<span class="text-warning">${stars(h.avg_rating)}</span> ${h.avg_rating} (${h.review_count})</p>
      </div></div>`;
    col.onclick = () => openHouse(h.id);
    $('#list').appendChild(col);
  }
  cursor = data.next_cursor;
  $('#more').classList.toggle('d-none', !cursor);
}
$('#filter').onsubmit = e => {
  e.preventDefault();
  const f = e.target.elements, lo = f.min.value, hi = f.max.value;
  if (lo !== '' && hi !== '' && +lo > +hi) { $('#count').textContent = 'Giá "từ" phải nhỏ hơn hoặc bằng giá "đến".'; return; }
  loadList(true);
};
$('#more').onclick = () => loadList(false);

/* ---------- Chi tiết trọ + review ---------- */
async function openHouse(id) {
  const [h, reviews, images] = await Promise.all([api('houses.php?id=' + id), api('reviews.php?house_id=' + id), api('images.php?house_id=' + id)]);
  curHouse = h;
  $('#hTitle').textContent = h.title;

  const s = h.ai_summary;
  const aiBlock = s ? `<div class="alert alert-info">
      <strong>🤖 AI tóm tắt đánh giá</strong>
      <p class="mb-1">${esc(s.overview)}</p>
      <div class="row"><div class="col-md-6"><strong class="text-success">Ưu điểm</strong><ul>${(s.pros||[]).map(x => `<li>${esc(x)}</li>`).join('')}</ul></div>
      <div class="col-md-6"><strong class="text-danger">Nhược điểm</strong><ul>${(s.cons||[]).map(x => `<li>${esc(x)}</li>`).join('')}</ul></div></div>
      <small class="text-muted">Cập nhật: ${esc(h.ai_summary_at)}</small></div>`
    : '<div class="alert alert-light border">Chưa đủ đánh giá để AI tổng hợp.</div>';

  const canEdit = me && (me.role === 'admin' || (me.role === 'landlord' && +me.id === +h.owner_id));

  const galleryHtml = images.length ? `<h6>Hình ảnh (${images.length})</h6><div class="row g-2 mb-3">` + images.map(im => `
    <div class="col-6 col-md-3"><div class="card h-100">
      <a href="${API}image.php?id=${im.id}" target="_blank"><img src="${API}image.php?id=${im.id}&thumb=1" class="card-img-top" style="height:110px;object-fit:cover" alt="${esc(im.ai_alt || h.title)}"></a>
      <div class="card-body p-2 small">
        ${im.ai_status === 'done'
          ? `<div>${esc(im.ai_alt)}</div><div class="mt-1">${(im.ai_tags || []).map(t => `<span class="badge bg-light text-dark border">#${esc(t)}</span>`).join(' ')}</div>`
          : im.ai_status === 'failed' ? '<span class="text-danger">AI lỗi</span>'
          : '<span class="text-muted">⏳ AI đang xử lý</span>'}
        ${canEdit ? `<button class="btn btn-sm btn-outline-danger mt-1 w-100" data-delimg="${im.id}">Xóa ảnh</button>` : ''}
      </div></div></div>`).join('') + '</div>' : '';

  const uploadHtml = canEdit ? `<div class="border rounded p-2 mb-3">
      <h6>Tải ảnh lên (nhiều ảnh cùng lúc)</h6>
      <input type="file" id="imgFiles" class="form-control mb-2" accept="image/jpeg,image/png,image/webp" multiple>
      <button class="btn btn-sm btn-primary" id="btnUpload">Tải lên &amp; để AI mô tả</button>
      <div id="upStatus" class="small mt-2">${upMsg.house === h.id ? upMsg.html : ''}</div>
      <div id="qStatus" class="small text-primary mt-1"></div></div>` : '';

  const viewForm = me && me.role === 'student' && h.status === 'rented' ? '<div class="alert alert-secondary py-1">Phòng này đã cho thuê, không nhận đặt lịch xem.</div>' : me && me.role === 'student' ? `<div class="border rounded p-2 mb-3"><h6>📅 Đặt lịch xem phòng</h6>
      <div id="vwMsg"></div>
      <div class="row g-2">
        <div class="col-md-5"><input type="datetime-local" id="vwWhen" class="form-control"></div>
        <div class="col-md-5"><input id="vwNote" class="form-control" maxlength="255" placeholder="Ghi chú cho chủ trọ (tùy chọn)"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100" id="btnView">Đặt lịch</button></div>
      </div></div>` : '';
  const revHtml = reviews.length ? reviews.map(r => {
    const sent = SENT[r.sentiment];
    const canDel = me && (me.role === 'admin' || +me.id === +r.user_id);
    return `<div class="border rounded p-2 mb-2">
      <div class="d-flex justify-content-between">
        <strong>${esc(r.full_name)}</strong><span class="text-warning">${stars(r.rating)}</span>
      </div>
      <p class="mb-1">${esc(r.content)}</p>
      ${r.ai_status === 'done'
        ? `<div class="small">🤖 ${esc(r.ai_summary)} <span class="badge bg-${sent[0]}">${sent[1]}</span>
           ${(r.ai_tags||[]).map(t => `<span class="badge bg-light text-dark border">#${esc(t)}</span>`).join(' ')}</div>`
        : '<div class="small text-muted">⏳ AI đang chờ xử lý</div>'}
      ${canDel ? `<button class="btn btn-sm btn-outline-danger mt-1" data-del="${r.id}">Xóa</button>` : ''}
    </div>`;
  }).join('') : '<p class="text-muted">Chưa có đánh giá nào.</p>';

  const form = me && me.role === 'student' ? `<form id="reviewForm" class="mt-3">
      <h6>Viết đánh giá</h6><div id="rvMsg"></div>
      <select name="rating" class="form-select mb-2" required>
        <option value="">Chọn số sao</option>${[5,4,3,2,1].map(n => `<option value="${n}">${n} sao</option>`).join('')}
      </select>
      <textarea name="content" rows="3" class="form-control mb-2" placeholder="Chia sẻ trải nghiệm (ít nhất 10 ký tự)" required></textarea>
      <button class="btn btn-primary">Gửi đánh giá</button></form>`
    : '<p class="text-muted small mt-3">Đăng nhập bằng tài khoản sinh viên để viết đánh giá.</p>';

  $('#hBody').innerHTML = `
    <p class="mb-1">${statusBadge(h.status)}</p>
    <p class="mb-1">📍 ${esc(h.address)}${h.district ? ', ' + esc(h.district) : ''}</p>
    <p class="fw-bold text-primary mb-1">${money(h.price)}/tháng ${h.area_m2 ? '· ' + esc(h.area_m2) + ' m²' : ''}</p>
    <p class="small text-muted">Chủ trọ: ${esc(h.owner_name)} · <span class="text-warning">${stars(h.avg_rating)}</span> ${h.avg_rating} (${h.review_count} đánh giá)</p>
    <p>${esc(h.description)}</p>
    ${canEdit ? '<div class="mb-3"><button class="btn btn-sm btn-outline-primary" id="btnEdit">Sửa</button> <button class="btn btn-sm btn-outline-danger" id="btnDelHouse">Xóa trọ</button></div>' : ''}
    ${galleryHtml}${uploadHtml}${canEdit ? '<div id="rentalBox"></div>' : ''}${viewForm}${aiBlock}<h6>Đánh giá của sinh viên</h6>${revHtml}${form}`;

  if (canEdit) {
    $('#btnEdit').onclick = () => { modal('houseModal').hide(); openHouseForm(h); };
    $('#btnDelHouse').onclick = async () => {
      if (!confirm('Xóa nhà trọ này?')) return;
      await api('houses.php?id=' + h.id, 'DELETE');
      modal('houseModal').hide(); loadList(true);
    };
  }
  document.querySelectorAll('[data-del]').forEach(b => b.onclick = async () => {
    if (!confirm('Xóa đánh giá này?')) return;
    await api('reviews.php?id=' + b.dataset.del, 'DELETE');
    openHouse(h.id); loadList(true);
  });
  if ($('#reviewForm')) $('#reviewForm').onsubmit = async e => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(e.target));
    const btn = e.target.querySelector('button'); btn.disabled = true; btn.textContent = 'Đang gửi (AI đang phân tích)...';
    try {
      const r = await api('reviews.php', 'POST', {house_id: h.id, rating: +d.rating, content: d.content});
      await openHouse(h.id); loadList(true);
      if (r.note) $('#hBody').insertAdjacentHTML('afterbegin', `<div class="alert alert-warning">${esc(r.note)}</div>`);
    } catch (err) {
      $('#rvMsg').innerHTML = `<div class="alert alert-danger">${esc(err.message)}</div>`;
      btn.disabled = false; btn.textContent = 'Gửi đánh giá';
    }
  };
  bindGallery(h, canEdit, images);
  bindViewing(h);
  if (canEdit) loadRentalBox(h);
  modal('houseModal').show();
}

/* ---------- Upload nhiều ảnh + hàng đợi AI (Chủ đề 22) ---------- */
function bindGallery(h, canEdit, images) {
  document.querySelectorAll('[data-delimg]').forEach(b => b.onclick = async () => {
    if (!confirm('Xóa ảnh này?')) return;
    await api('images.php?id=' + b.dataset.delimg, 'DELETE');
    openHouse(h.id); loadList(true);
  });
  if (!canEdit) return;
  // Mở lại trọ còn ảnh đang chờ AI thì tiếp tục chạy hàng đợi
  if (images.some(i => ['pending', 'processing'].includes(i.ai_status))) pumpQueue(h.id);

  $('#btnUpload').onclick = async () => {
    const picked = [...$('#imgFiles').files];
    if (!picked.length) { $('#upStatus').textContent = 'Hãy chọn ít nhất 1 ảnh.'; return; }
    const btn = $('#btnUpload');
    btn.disabled = true;
    // Kiểm tra ngay tại trình duyệt: sai định dạng, quá dung lượng, quá số lượng
    const lim = await api('images.php?limits=1').catch(() => ({max_mb: 5, max_files: 10}));
    const okFiles = [], errs = [];
    for (const f of picked) {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) errs.push(`❌ ${esc(f.name)}: chỉ nhận ảnh JPG, PNG, WEBP`);
      else if (f.size > lim.max_mb * 1048576) errs.push(`❌ ${esc(f.name)}: vượt quá ${lim.max_mb} MB`);
      else okFiles.push(f);
    }
    if (okFiles.length > lim.max_files) { errs.push(`❌ Tối đa ${lim.max_files} ảnh mỗi lần tải (bạn chọn ${okFiles.length})`); okFiles.length = 0; }
    if (!okFiles.length) { $('#upStatus').innerHTML = errs.join('<br>'); btn.disabled = false; return; }

    const fd = new FormData();
    fd.append('house_id', h.id);
    okFiles.forEach(f => fd.append('images[]', f));
    $('#upStatus').textContent = 'Đang tải ' + okFiles.length + ' ảnh lên...';
    try {
      const data = await api('images.php', 'POST', fd);
      upMsg = {house: h.id, html: errs.concat(data.results.map(r => r.ok
        ? `✅ ${esc(r.name)}: đã vào hàng đợi AI`
        : `❌ ${esc(r.name)}: ${esc(r.error)}`)).join('<br>')};
      $('#upStatus').innerHTML = upMsg.html;
      $('#imgFiles').value = '';
      await pumpQueue(h.id);
    } catch (err) {
      $('#upStatus').innerHTML = errs.concat(['❌ ' + esc(err.message)]).join('<br>');
    }
    btn.disabled = false;
  };
}

// Gọi "worker" liên tục: mỗi lần xử lý vài job, hiện tiến độ, hết hàng đợi thì tải lại ảnh
async function pumpQueue(houseId) {
  if (pumping) return;
  pumping = true;
  try {
    for (let i = 0; i < 200; i++) {
      const r = await api('queue.php?action=run&house_id=' + houseId, 'POST', {});
      const el = $('#qStatus');
      if (el) el.textContent = r.remaining > 0 ? `🤖 AI đang xử lý ảnh... còn ${r.remaining} ảnh trong hàng đợi` : '';
      if (r.remaining === 0) break;
      if (r.processed === 0) await new Promise(ok => setTimeout(ok, 3000));   // job đang chờ retry (backoff)
    }
  } catch (e) { /* hết quyền hoặc mất mạng: dừng im lặng */ }
  pumping = false;
  if (curHouse && curHouse.id === houseId) { openHouse(houseId); loadList(true); }
}

/* ---------- Hợp đồng thuê (chủ trọ / admin) ---------- */
const RENT_ST = {active: ['success', 'Đang hiệu lực'], ended: ['secondary', 'Đã kết thúc'], cancelled: ['danger', 'Đã hủy']};

async function loadRentalBox(h) {
  const box = $('#rentalBox');
  if (!box) return;
  let rows = [];
  try { rows = await api('rentals.php?scope=owner&house_id=' + h.id); } catch (e) { return; }
  const active = rows.find(r => r.status === 'active');
  const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  const hist = rows.map(r => `<tr><td>${esc(r.tenant_name)}<div class="small text-muted">${esc(r.tenant_email)}</div></td>
    <td>${dmy(r.start_date)} → ${dmy(r.end_date)}</td><td>${money(r.monthly_price)}<div class="small text-muted">Cọc ${money(r.deposit)}</div></td>
    <td><span class="badge bg-${RENT_ST[r.status][0]}">${RENT_ST[r.status][1]}</span></td></tr>`).join('');

  box.innerHTML = `<div class="border rounded p-2 mb-3"><h6>🏠 Hợp đồng thuê</h6><div id="rtMsg"></div>` +
    (active
      ? `<div class="alert alert-success py-2">Đang cho <strong>${esc(active.tenant_name)}</strong> thuê đến ${dmy(active.end_date)}.
         <button class="btn btn-sm btn-outline-danger ms-2" id="btnEndRental" data-id="${active.id}">Kết thúc hợp đồng</button></div>`
      : `<form id="rentalForm" class="row g-2 mb-2">
           <div class="col-md-4"><input name="tenant_email" type="email" class="form-control" placeholder="Email sinh viên thuê" required></div>
           <div class="col-md-3"><input name="start_date" type="date" class="form-control" value="${today}" required></div>
           <div class="col-md-2"><input name="months" type="number" min="1" max="36" class="form-control" value="12" title="Số tháng" required></div>
           <div class="col-md-3"><input name="deposit" type="number" min="0" class="form-control" placeholder="Tiền cọc (mặc định 1 tháng)"></div>
           <div class="col-12"><button class="btn btn-sm btn-primary">Tạo hợp đồng thuê</button></div></form>`) +
    (rows.length ? `<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Người thuê</th><th>Thời hạn</th><th>Giá/tháng</th><th>Trạng thái</th></tr></thead><tbody>${hist}</tbody></table></div>`
                 : '<div class="small text-muted">Chưa có hợp đồng nào cho nhà trọ này.</div>') + '</div>';

  const fail = err => { $('#rtMsg').innerHTML = `<div class="alert alert-danger py-1">${esc(err.message)}</div>`; };
  const done = () => { openHouse(h.id); loadList(true); };
  if ($('#rentalForm')) $('#rentalForm').onsubmit = async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button');
    if (btn.disabled) return;
    btn.disabled = true;
    const d = Object.fromEntries(new FormData(e.target));
    try {
      await api('rentals.php', 'POST', {house_id: h.id, tenant_email: d.tenant_email, start_date: d.start_date, months: +d.months, deposit: d.deposit});
      done();
    } catch (err) { fail(err); btn.disabled = false; }
  };
  if ($('#btnEndRental')) $('#btnEndRental').onclick = async e => {
    if (!confirm('Kết thúc hợp đồng thuê này? Nhà trọ sẽ trở lại trạng thái còn trống.')) return;
    try { await api('rentals.php', 'PUT', {id: +e.target.dataset.id, action: 'end'}); done(); } catch (err) { fail(err); }
  };
}

/* ---------- Đặt lịch xem phòng ---------- */
function bindViewing(h) {
  const b = $('#btnView');
  if (!b) return;
  $('#vwWhen').min = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  b.onclick = async () => {
    const when = $('#vwWhen').value;
    if (!when) { $('#vwMsg').innerHTML = '<div class="alert alert-warning py-1">Hãy chọn ngày giờ.</div>'; return; }
    b.disabled = true;
    try {
      await api('viewings.php', 'POST', {house_id: h.id, visit_at: when, note: $('#vwNote').value});
      $('#vwMsg').innerHTML = '<div class="alert alert-success py-1">Đã gửi yêu cầu. Chủ trọ sẽ xác nhận, bạn xem kết quả ở mục Tài khoản.</div>';
      $('#vwWhen').value = ''; $('#vwNote').value = '';
    } catch (err) {
      $('#vwMsg').innerHTML = `<div class="alert alert-danger py-1">${esc(err.message)}</div>`;
    }
    b.disabled = false;
  };
}

/* ---------- Thêm / sửa trọ ---------- */
function openHouseForm(h) {
  const f = $('#houseForm'); f.reset();
  $('#formErr').classList.add('d-none');
  for (const k of ['id', 'title', 'address', 'district', 'price', 'area_m2', 'description']) f.elements[k].value = h ? (h[k] ?? '') : '';
  modal('formModal').show();
}
$('#houseForm').onsubmit = async e => {
  e.preventDefault();
  const d = Object.fromEntries(new FormData(e.target));
  try {
    if (d.id) await api('houses.php', 'PUT', {...d, id: +d.id});
    else await api('houses.php', 'POST', d);
    modal('formModal').hide(); loadList(true);
  } catch (err) {
    $('#formErr').textContent = err.message;
    $('#formErr').classList.remove('d-none');
  }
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
  renderNav(); loadList(true);
  if (!me && new URLSearchParams(location.search).has('login')) openAuth(false);
})();
