'use strict';

const $ = id => document.getElementById(id);
const money = n => 'NT$' + n.toLocaleString('en-US');
const value = id => $(id).value.trim();
const popup = $('popup');
const identities = [...$('guest-identity').options].map(o => [o.value, o.text]);
let today, rooms = [], bookings = [], choices = [], selected, onApply, expiration;
let dashboardVersion = 0, quoteVersion = 0, queryVersion = 0;

function node(tag, text = '', css = '') {
  const item = document.createElement(tag);
  item.className = css;
  item.textContent = text;
  return item;
}

function button(text, click, css = 'button-outline') {
  const item = node('button', text, css);
  item.type = 'button';
  item.onclick = click;
  return item;
}

function message(id, text = '', error = true) {
  const el = $(id);
  el.textContent = text;
  el.hidden = !text;
  el.classList.toggle('text-danger', error);
  if (el.classList.contains('alert')) {
    el.classList.toggle('alert-danger', error);
    el.classList.toggle('alert-success', !error);
  }
}

async function api(route, data = {}) {
  let response;
  try {
    response = await fetch('api.php?action=' + encodeURIComponent(route), {
      method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(data)
    });
  } catch {
    throw new Error('無法連線，請確認已啟動伺服器，再重試。');
  }
  if (response.status === 401 && route.startsWith('admin/')) {
    setAdmin(null);
    message('site-error', '登入已失效，請重新登入。');
    $('admin-login-button').focus();
  }
  const result = await response.json();
  if (!response.ok) throw new Error(result.error || '操作失敗，請再試一次。');
  return result;
}

function dialog(title, content, action, handler) {
  $('popup-title').textContent = title;
  $('popup-content').replaceChildren(...content);
  $('apply').hidden = !action;
  $('apply').textContent = action || '';
  $('dismiss').textContent = action ? '返回' : '關閉';
  message('popup-error');
  onApply = handler;
  popup.showModal();
  popup.scrollTop = 0;
}

$('dismiss').onclick = $('close-popup').onclick = () => popup.close();
popup.oncancel = event => { if ($('apply').disabled) event.preventDefault(); };
popup.onclose = () => {
  $('popup-content').replaceChildren();
  onApply = null;
};
$('popup-form').onsubmit = async event => {
  event.preventDefault();
  if (!onApply || $('apply').disabled) return;
  const controls = [$('apply'), $('dismiss'), $('close-popup')];
  controls.forEach(b => b.disabled = true);
  try {
    await onApply();
    popup.close();
  } catch (err) {
    message('popup-error', err.message);
    $('popup-error').scrollIntoView({block:'nearest'});
  } finally {
    controls.forEach(b => b.disabled = false);
  }
};

function renderNotices(items) {
  const list = $('notice-list');
  list.replaceChildren();
  if (!items.length) list.append(node('p', '目前沒有公告。'));
  const table = document.querySelector('#admin-announcements-panel tbody');
  table.replaceChildren();
  for (const item of items) {
    const period = item.start + ' 至 ' + item.end;
    const tag = item.end < today ? '已結束' : item.start > today ? '即將開始' : '活動中';
    const card = node('article', '', 'announcement-card');
    const meta = node('div', '', 'announcement-meta');
    meta.append(node('span', tag, 'announcement-tag'), node('time', item.published));
    const preview = Array.from(item.content);
    card.append(meta, node('h3', item.title), node('p', preview.slice(0,52).join('') + (preview.length > 52 ? '…' : '')),
      button('查看詳情 →', () => dialog(item.title, [
        node('p', '公告日期 ' + item.published), node('p', period, 'summary'),
        node('p', item.content, 'prose'), node('small', '課堂示範。公告優惠須另行確認，系統僅自動計算間數及長住折扣。')
      ]), 'announcement-detail'));
    list.append(card);
    const actions = node('td');
    actions.append(button('修改', () => editNotice(item)), button('刪除', () =>
      dialog('刪除公告確認', [node('p', item.title)], '確認刪除', async () => {
        renderNotices(await api('admin/delete', {id:item.id, version:item.version}));
        message('admin-message', '公告已刪除。', false);
      })));
    table.append(row([item.title, period, actions]));
  }
  if (!items.length) emptyTable(table, 3);
}

function criteria() {
  return {arrival:value('check-in'), departure:value('check-out'), guests:+value('guest-count'), quantity:+value('quantity')};
}

const radios = [...document.querySelectorAll('[name="room-type"]')];
function discountText(room) {
  return room.discount === 20 ? '（八折）' : room.discount === 10 ? '（九折）' : '';
}

function drawRooms(data, ready) {
  choices = ready ? data : [];
  const {guests,quantity} = criteria();
  for (const radio of radios) {
    const room = data.find(item => item.id === radio.value);
    if (!room) continue;
    const card = radio.closest('article');
    const small = guests > room.capacity;
    radio.disabled = small || (ready && room.remaining < quantity);
    if (radio.disabled) radio.checked = false;
    card.querySelector('.room-price').textContent = money(room.price) + '／晚';
    const note = small ? '入住人數超過上限' : !ready ? '選擇日期後顯示空房' :
      !room.remaining ? '已客滿' : room.remaining < quantity ? `只剩 ${room.remaining} 間，間數不足` :
      `剩 ${room.remaining} 間 · ${quantity} 間 × ${room.length} 晚合計 ${money(room.total)}${discountText(room)}`;
    card.querySelector('.room-note').textContent = `最多 ${room.capacity} 人 · ${note}`;
  }
  $('booking-next').disabled = !ready || !radios.some(r => !r.disabled);
}

async function refreshRooms() {
  const version = ++quoteVersion;
  const data = criteria();
  drawRooms(rooms, false);
  $('check-out').min = data.arrival || today;
  if (data.arrival && data.departure && data.departure <= data.arrival) {
    return message('availability', '退房日期須晚於入住日期。');
  }
  if (!data.arrival || !data.departure) return message('availability');
  message('availability', '正在查詢空房…', false);
  try {
    const result = await api('availability', data);
    if (version !== quoteVersion) return;
    drawRooms(result, true);
    const full = $('booking-next').disabled;
    message('availability', full ? '此期間沒有符合條件的空房。' : '已更新空房，請選擇房型。', full);
  } catch (err) {
    if (version === quoteVersion) message('availability', err.message);
  }
}

for (const id of ['check-in','check-out','guest-count','quantity']) $(id).onchange = refreshRooms;

function showGuest(step) {
  $('guest-details').hidden = !step;
  $('room-step').hidden = step;
  $('booking-panel').scrollIntoView();
}

$('room-step').onsubmit = event => {
  event.preventDefault();
  if ($('booking-next').disabled) return;
  const room = choices.find(r => r.id === radios.find(el => el.checked)?.value);
  if (!room) return message('availability', '請選擇可預約的房型。');
  selected = {...criteria(), room:room.id, requestId:crypto.randomUUID()};
  $('quote').textContent = `${room.name} · 每間 ${selected.guests} 人 · ${selected.arrival} 至 ${selected.departure} · ${selected.quantity} 間 × ${room.length} 晚 × ${money(room.rate)} = ${money(room.total)}${discountText(room)}`;
  message('booking-error');
  showGuest(true);
};
$('booking-back').onclick = () => { showGuest(false); refreshRooms(); };

function summary(b) {
  return node('p', `${b.roomName} × ${b.quantity} 間 · 每間 ${b.guests} 人 · ${b.arrival} 至 ${b.departure} · ${b.length} 晚 · ${money(b.total)} · ${b.status}`, 'summary');
}

$('guest-details').onsubmit = async event => {
  event.preventDefault();
  if ($('booking-confirm').disabled) return;
  $('booking-confirm').disabled = $('booking-back').disabled = true;
  try {
    const booking = await api('book', {...selected, name:value('guest-name'), phone:value('guest-phone'),
      email:value('guest-email'), identity:value('guest-identity'), note:value('guest-note')});
    $('guest-details').reset();
    $('room-step').reset();
    $('reservation-number').value = booking.code;
    $('reservation-phone').value = booking.phone;
    clearLookup();
    showGuest(false);
    refreshRooms();
    dialog('預約完成', [node('p', '請保存編號，日後可搭配訂房電話查詢或取消。'),
      node('strong', booking.code, 'fs-5'), summary(booking), node('small', '課堂模擬預約，不會發送通知信。')]);
    if (!$('admin-panel').hidden) refreshAdmin();
  } catch (err) {
    message('booking-error', err.message);
  } finally {
    $('booking-confirm').disabled = $('booking-back').disabled = false;
  }
};

function clearLookup() {
  queryVersion++;
  $('reservation-result').replaceChildren();
  message('lookup-error');
}
$('lookup').oninput = clearLookup;
$('lookup').onsubmit = async event => {
  event.preventDefault();
  clearLookup();
  const version = queryVersion;
  try {
    const b = await api('lookup', {code:value('reservation-number'), phone:value('reservation-phone')});
    if (version === queryVersion) showBooking(b);
  } catch (err) {
    if (version === queryVersion) message('lookup-error', err.message);
  }
};

function showBooking(b) {
  const result = $('reservation-result');
  const card = node('div', '', 'card card-body mt-4');
  card.append(node('h3', b.code + ' · ' + b.name, 'fs-5'), summary(b));
  if (b.canCancel) card.append(button('取消預約', () => cancelBooking(b, false)));
  else if (b.canManage) card.append(node('p','入住當天無法自行取消，請聯絡管理者。'));
  result.replaceChildren(card);
  result.scrollIntoView({block:'nearest'});
}

function cancelBooking(b, admin) {
  dialog(admin ? '管理者取消預約' : '取消預約確認',
    [node('p', b.code + ' · ' + b.name), summary(b)], '確認取消', async () => {
      const result = await api(admin ? 'admin/cancel' : 'cancel', {code:b.code, phone:b.phone, version:b.version});
      if (admin) clearLookup();
      else showBooking(result);
      refreshRooms();
      if (!$('admin-panel').hidden) refreshAdmin('已取消預約 ' + b.code);
    });
}

function row(values) {
  const tr = node('tr');
  values.forEach((val, i) => {
    const cell = val instanceof Node ? val : node(i ? 'td' : 'th', val);
    if (!i) cell.scope = 'row';
    tr.append(cell);
  });
  return tr;
}

function emptyTable(table, count) {
  const cell = node('td', '目前沒有符合條件的資料。', 'text-center py-4');
  cell.colSpan = count;
  const tr = node('tr');
  tr.append(cell);
  table.append(tr);
}

function renderBookings() {
  const table = document.querySelector('#admin-bookings-panel tbody');
  table.replaceChildren();
  const keyword = value('filter').toLowerCase();
  for (const b of bookings) {
    if (value('desk-filter') && b.status !== value('desk-filter')) continue;
    if (![b.code,b.name,b.phone,b.roomName,b.status].some(s => s.toLowerCase().includes(keyword))) continue;
    const actions = node('td');
    actions.append(button('詳情', () => dialog('預約詳情', [node('p', b.code), summary(b),
      node('p', '辦理入住　' + (b.checkedInAt || '尚未辦理') + '　／　退房　' + (b.checkedOutAt || '尚未辦理')),
      node('p', b.name + ' · ' + identities.find(i => i[0] === b.identity)[1]),
      node('p', b.phone + ' · ' + b.email), node('p', b.note || '無備註', 'prose')])));
    if (b.canCheckIn) actions.append(button('辦理入住', () => reception(b, false), 'button-primary'));
    if (b.canCheckOut) actions.append(button('退房結帳', () => reception(b, true), 'button-primary'));
    if (b.canManage) actions.append(button('修改', () => editBooking(b)), button('取消', () => cancelBooking(b, true)));
    table.append(row([b.code, b.name, b.roomName + ' × ' + b.quantity, b.arrival + ' ～ ' + b.departure, money(b.total), b.status, actions]));
  }
  if (!table.children.length) emptyTable(table, 7);
}
$('filter').oninput = $('desk-filter').onchange = renderBookings;

function reception(b, checkout) {
  const title = checkout ? '退房結帳' : '辦理入住';
  const explanation = checkout
    ? `依原單價結算 ${b.settleNights} 晚，共 ${money(b.settleNights * b.rate * b.quantity)}。至少計一晚，提前退房會釋出剩餘房晚。僅記帳，不會實際扣款。`
    : '確認住客已到店。登記入住後即無法修改或取消。';
  dialog(title, [node('p', b.name + ' · ' + b.code), summary(b), node('p',explanation)], '確認' + title, async () => {
    const result = await api(checkout ? 'admin/checkout' : 'admin/checkin', {code:b.code,version:b.version});
    clearLookup();
    refreshRooms();
    $('desk-filter').value = '';
    await refreshAdmin(result.code + ' ' + result.status + (checkout ? '，已結帳 ' + money(result.total) : ''));
  });
}

function inputField(id, title, type, data, options, max) {
  const label = node('label', title);
  const control = node(options ? 'select' : type === 'textarea' ? 'textarea' : 'input', '', 'form-control');
  if (control.tagName === 'INPUT') control.type = type;
  if (options) for (const [key,text] of options) control.add(new Option(text, key));
  if (type === 'textarea') control.rows = 5;
  if (max) control.maxLength = max;
  control.required = id !== 'edit-note';
  control.id = id;
  control.value = data ?? '';
  label.append(control);
  return label;
}

function editBooking(b) {
  dialog('修改預約', [
    node('p', b.code + ' · 更改日期與房型會重新計算房費。'),
    inputField('edit-room','房型','',b.room,rooms.map(r => [r.id,r.name + ' · ' + money(r.price) + '／晚'])),
    inputField('edit-count','間數','',b.quantity,Array.from({length:11},(_,i)=>[i+1,(i+1)+' 間'])),
    inputField('edit-guests','每間人數','',b.guests,[[1,'1 位'],[2,'2 位']]),
    inputField('edit-in','入住日期','date',b.arrival),
    inputField('edit-out','退房日期','date',b.departure),
    inputField('edit-name','姓名','text',b.name,null,80),
    inputField('edit-phone','聯絡電話','tel',b.phone,null,30),
    inputField('edit-email','Email','email',b.email,null,254),
    inputField('edit-identity','住宿身分','',b.identity,identities),
    inputField('edit-note','備註（選填）','textarea',b.note,null,500)
  ], '儲存修改', async () => {
    const saved = await api('admin/edit', {code:b.code, version:b.version, room:value('edit-room'), quantity:+value('edit-count'),
      arrival:value('edit-in'), departure:value('edit-out'), guests:+value('edit-guests'),
      name:value('edit-name'), phone:value('edit-phone'), email:value('edit-email'),
      identity:value('edit-identity'), note:value('edit-note')});
    clearLookup();
    refreshRooms();
    refreshAdmin('已修改預約 ' + b.code + '，總房費 ' + money(saved.total));
  });
}

function editNotice(item = {}) {
  dialog(item.id ? '修改公告' : '新增公告', [
    inputField('announcement-title','公告標題','text',item.title,null,80),
    inputField('announcement-start','活動開始日期','date',item.start || today),
    inputField('announcement-end','活動結束日期','date',item.end || today),
    inputField('announcement-content','公告內容','textarea',item.content,null,3000)
  ], '儲存公告', async () => {
    renderNotices(await api('admin/notice', {id:item.id, version:item.version, title:value('announcement-title'),
      start:value('announcement-start'), end:value('announcement-end'), content:value('announcement-content')}));
    message('admin-message', '已儲存公告。', false);
  });
}
$('announcement-add').onclick = () => editNotice();

function renderReport(report) {
  const {year,total,months,types} = report;
  const metrics = item => [item.sold, item.available, item.occupancy, money(item.revenue), item.occupied, item.actualRate, money(item.settled)];
  $('totals').replaceChildren();
  for (const [title,number] of [['入住房晚',total.occupied],['年度入住率',total.actualRate],['結帳營收',money(total.settled)]]) {
    const col = node('div','','col-md-4');
    const stat = node('div','','report-stat');
    stat.append(node('h3', year + ' 年' + title,'fs-6'),node('strong',number,'report-value'));
    col.append(stat);
    $('totals').append(col);
  }
  for (const [id, title, records, columns] of [
    ['monthly-report-table','每月營運',months.map((m,i) => row([i+1+' 月',...metrics(m)])),1],
    ['room-report-table','房型營運',types.map(t => row([t.name,money(t.price),...metrics(t)])),2]
  ]) {
    const table = $(id);
    table.caption.textContent = year + ' 年' + title;
    table.tBodies[0].replaceChildren(...records);
    const footer = row(['全年合計', ...metrics(total)]);
    footer.firstChild.colSpan = columns;
    table.tFoot.replaceChildren(footer);
  }
}

async function refreshAdmin(note = '') {
  const version = ++dashboardVersion;
  try {
    const year = $('year').validity.valid ? +value('year') : +today.slice(0,4);
    $('year').value = year;
    const result = await api('admin/dashboard', {year});
    if (version !== dashboardVersion || $('admin-panel').hidden) return;
    bookings = result.bookings;
    renderBookings();
    renderNotices(result.notices);
    renderReport(result.report);
    message('admin-message', note, false);
  } catch (err) {
    if (version === dashboardVersion) message('admin-message', note + ' ' + err.message);
  }
}

$('reload').onclick = () => refreshAdmin('已更新資料。');
$('year-form').onsubmit = event => { event.preventDefault(); refreshAdmin(); };
$('admin-reports-tab').addEventListener('shown.bs.tab', () => refreshAdmin());
$('admin-panel-link').onclick = () => refreshAdmin();

function setAdmin(expires) {
  clearTimeout(expiration);
  $('admin-panel').hidden = $('admin-panel-link').hidden = $('admin-logout').hidden = !expires;
  $('admin-login-button').hidden = Boolean(expires);
  dashboardVersion++;
  if (expires) {
    expiration = setTimeout(() => setAdmin(null), Math.max(0, expires - Date.now()));
    refreshAdmin();
  } else {
    bookings = [];
    $('filter').value = $('desk-filter').value = '';
    $('totals').replaceChildren();
    document.querySelectorAll('#admin-panel tbody, #admin-panel tfoot').forEach(el => el.replaceChildren());
    message('admin-message');
    popup.close();
  }
}

const login = $('admin-login-modal');
login.addEventListener('hidden.bs.modal', () => {
  $('admin-login-form').reset();
  message('admin-login-error');
  if (!$('admin-panel').hidden) {
    $('admin-panel').scrollIntoView();
    $('admin-panel').focus({preventScroll:true});
  }
});
$('admin-login-form').onsubmit = async event => {
  event.preventDefault();
  $('admin-submit').disabled = true;
  try {
    const result = await api('login', {account:value('admin-account'), password:$('admin-password').value});
    message('site-error');
    setAdmin(result.expires);
    bootstrap.Modal.getOrCreateInstance(login).hide();
  } catch (err) {
    message('admin-login-error', err.message);
  } finally { $('admin-submit').disabled = false; }
};
function finishLogout() {
  setAdmin(null);
  clearLookup();
  $('lookup').reset();
  adminChannel?.postMessage('logout');
  $('admin-login-button').focus();
}
$('change-password').onclick = () => {
  const passwordField = (id, label) => {
    const field = inputField(id, label, 'password', '', null, 72);
    field.querySelector('input').autocomplete = id === 'current-password' ? 'current-password' : 'new-password';
    return field;
  };
  dialog('變更管理密碼', [
    node('p','新密碼至少 10 個字，最多 72 位元組。儲存後所有裝置都需要重新登入。'),
    passwordField('current-password','目前密碼'),
    passwordField('new-password','新密碼'),
    passwordField('confirm-password','再次輸入新密碼')
  ], '儲存並登出', async () => {
    const newPassword = $('new-password').value;
    if (newPassword !== $('confirm-password').value) throw new Error('兩次輸入的新密碼不同。');
    await api('admin/password', {currentPassword:$('current-password').value, newPassword});
    finishLogout();
    message('site-error', '密碼已更新，請使用新密碼登入。', false);
    $('site-error').scrollIntoView({block:'nearest'});
  });
};
$('admin-logout').onclick = async () => {
  try {
    await api('logout');
    finishLogout();
  } catch (err) {
    message('site-error', '登出失敗。' + err.message);
    $('site-error').scrollIntoView();
  }
};

// 同一瀏覽器中另一個分頁登出時，立即清除後臺畫面。
const adminChannel = 'BroadcastChannel' in window ? new BroadcastChannel('hotel-admin') : null;
if (adminChannel) adminChannel.onmessage = event => {
  if (event.data === 'logout' && !$('admin-panel').hidden) setAdmin(null);
};

async function start() {
  try {
    const home = await api('home');
    today = home.today;
    rooms = home.rooms;
    $('year').value = today.slice(0,4);
    $('check-in').min = $('check-out').min = today;
    renderNotices(home.notices);
    if (home.expires) setAdmin(home.expires);
    refreshRooms();
  } catch (err) {
    message('site-error', err.message + ' 請確認 XAMPP 的 Apache 和 MySQL 已啟動，然後重新整理。');
  }
}
start();
