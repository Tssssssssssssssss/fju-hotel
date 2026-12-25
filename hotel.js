const { DatabaseSync } = require('node:sqlite');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { randomBytes } = require('node:crypto');

const calendar = new Intl.DateTimeFormat('sv-SE', {timeZone: 'Asia/Taipei'});
const today = () => calendar.format(new Date());
const dayMs = 86400000;

function check(ok, message, status = 400) {
  if (!ok) throw Object.assign(new Error(message), {status});
}

function field(value, max, label, optional = false) {
  check(typeof value === 'string' && (optional || value.trim()) && value.length <= max,
    `請確認${label}，最多 ${max} 字。`);
  return value.trim();
}

function date(value) {
  check(typeof value === 'string' && /^(20|21)\d\d-\d\d-\d\d$/.test(value) &&
    Number.isFinite(Date.parse(value)) && new Date(value).toISOString().startsWith(value),
    '請輸入有效日期。');
  return value;
}

function stay({arrival, departure, guests}) {
  const length = (Date.parse(date(departure)) - Date.parse(date(arrival))) / dayMs;
  check(arrival >= today(), '入住日期不可早於今天。');
  check(length >= 1 && length <= 30, '退房須晚於入住，單次可預約 1 至 30 晚。');
  check(guests === 1 || guests === 2, '請選擇 1 或 2 位住客。');
  return length;
}

function phone(value) {
  const number = field(value, 30, '電話').replace(/[\s()-]/g, '');
  check(/^\+?\d{8,15}$/.test(number), '電話須包含 8 至 15 位數字。');
  return number;
}

function contact(input) {
  const name = field(input.name, 80, '姓名');
  const email = field(input.email, 254, '電子信箱');
  check(/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email), '請確認電子信箱。');
  check(['invited-guest','parent','alumni','event-participant'].includes(input.identity), '請選擇住宿身分。');
  return [name, phone(input.phone), email, input.identity, field(input.note ?? '', 500, '備註', true)];
}

function transaction(db, work) {
  db.exec('BEGIN IMMEDIATE');
  try {
    const result = work();
    db.exec('COMMIT');
    return result;
  } catch (err) {
    db.exec('ROLLBACK');
    throw err;
  }
}

function openHotel(file) {
  const db = new DatabaseSync(file);
  db.exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
  transaction(db, () => {
    if (!db.prepare('PRAGMA user_version').get().user_version) {
      db.exec(readFileSync(join(__dirname, 'schema.sql'), 'utf8'));
    }
  });
  const rooms = () => db.prepare('SELECT * FROM rooms ORDER BY rowid').all();
  const notices = () => db.prepare('SELECT * FROM announcements ORDER BY published DESC, id DESC').all();

  // 連續住宿可訂數取各晚剩餘房數的最小值。修改時排除自己的原預約。
  function availability(input, exclude = '') {
    const length = stay(input);
    const occupied = db.prepare(`SELECT room, MAX(used) AS peak FROM (
      SELECT b.room, n.day, COUNT(*) AS used FROM nights n JOIN bookings b USING(code)
      WHERE n.day >= ? AND n.day < ? AND n.code <> ? GROUP BY b.room, n.day
    ) GROUP BY room`).all(input.arrival, input.departure, exclude);
    return rooms().map(room => {
      const peak = occupied.find(row => row.room === room.id)?.peak ?? 0;
      const rate = length >= 15 ? Math.round(room.price * 0.9) : room.price;
      return {...room, remaining: room.stock - peak, length, rate, total: length * rate};
    });
  }

  const bookingSelect = `SELECT b.*, r.name AS roomName,
      CAST(julianday(departure)-julianday(arrival) AS INTEGER) AS length
      FROM bookings b JOIN rooms r ON b.room=r.id`;

  function present(row) {
    check(row, '查無預約，請確認編號及電話。', 404);
    const {requestId, ...data} = row;
    const now = today();
    const status = row.cancelledAt ? '已取消' : row.departure <= now ? '已結束'
      : row.arrival < now ? '住宿期間' : '已預約';
    return {...data, status, total: row.length * row.rate,
      canCancel: !row.cancelledAt && row.arrival > now,
      canManage: !row.cancelledAt && row.arrival >= now};
  }

  function lookup(input, admin = false) {
    const code = field(input.code, 32, '預約編號').toUpperCase();
    const row = admin ? db.prepare(bookingSelect + ' WHERE code=?').get(code)
      : db.prepare(bookingSelect + ' WHERE code=? AND phone=?').get(code, phone(input.phone));
    return present(row);
  }

  function verifyVersion(row, input) {
    check(row && row.version === input.version, '資料已變動，請重新查詢或更新列表。', 409);
  }

  function saveBooking(input, edit = false) {
    return transaction(db, () => {
      let code;
      if (edit) {
        const current = lookup(input, true);
        verifyVersion(current, input);
        check(current.canManage, '已取消或已過入住日，無法修改。', 409);
        code = current.code;
      } else {
        check(typeof input.requestId === 'string' && /^[a-f0-9-]{36}$/.test(input.requestId), '請重新選房。');
        const previous = db.prepare(bookingSelect + ' WHERE requestId=?').get(input.requestId);
        if (previous) {
          check(previous.phone === phone(input.phone) && previous.email === field(input.email, 254, '電子信箱') &&
            previous.name === field(input.name, 80, '姓名') && previous.identity === input.identity &&
            previous.note === field(input.note ?? '', 500, '備註', true) &&
            previous.room === input.room && previous.arrival === input.arrival && previous.departure === input.departure &&
            previous.guests === input.guests && !previous.cancelledAt, '此預約已處理，請重新查詢。', 409);
          return present(previous);
        }
        code = 'FJ' + randomBytes(8).toString('hex').toUpperCase();
      }
      const room = availability(input, edit ? code : '').find(item => item.id === input.room);
      check(room && input.guests <= room.capacity, '房型或入住人數不符。');
      check(room.remaining > 0, '這段期間已客滿，請返回選房並更換日期或房型。', 409);
      const args = [room.id, input.arrival, input.departure, input.guests, ...contact(input), room.rate, code];
      if (edit) {
        db.prepare(`UPDATE bookings SET room=?, arrival=?, departure=?, guests=?, name=?, phone=?,
          email=?, identity=?, note=?, rate=?, version=version+1 WHERE code=?`).run(...args);
        db.prepare('DELETE FROM nights WHERE code=?').run(code);
      } else {
        db.prepare(`INSERT INTO bookings(room, arrival, departure, guests, name, phone, email,
          identity, note, rate, code, requestId) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)`).run(...args, input.requestId);
      }
      const insert = db.prepare('INSERT INTO nights VALUES(?,?)');
      for (let i = 0; i < room.length; i++) {
        insert.run(code, new Date(Date.parse(input.arrival) + i * dayMs).toISOString().slice(0,10));
      }
      return lookup({code}, true);
    });
  }

  function cancel(input, admin = false) {
    return transaction(db, () => {
      const row = lookup(input, admin);
      verifyVersion(row, input);
      check(admin ? row.canManage : row.canCancel, '此預約不可取消，入住當天請聯絡管理者。', 409);
      db.prepare('UPDATE bookings SET cancelledAt=CURRENT_TIMESTAMP, version=version+1 WHERE code=?').run(row.code);
      db.prepare('DELETE FROM nights WHERE code=?').run(row.code);
      return lookup(row, true);
    });
  }

  function notice(input, remove = false) {
    return transaction(db, () => {
      if (remove || input.id !== undefined) {
        check(Number.isSafeInteger(input.id), '公告編號錯誤。');
        verifyVersion(db.prepare('SELECT version FROM announcements WHERE id=?').get(input.id), input);
      }
      if (remove) {
        db.prepare('DELETE FROM announcements WHERE id=?').run(input.id);
      } else {
        const values = [field(input.title, 80, '標題'), date(input.start), date(input.end), field(input.content, 3000, '內容')];
        check(input.start <= input.end, '活動結束日不可早於開始日。');
        if (input.id) {
          db.prepare(`UPDATE announcements SET title=?, start=?, end=?, content=?, version=version+1
            WHERE id=?`).run(...values, input.id);
        } else {
          db.prepare('INSERT INTO announcements(title,start,end,content,published) VALUES(?,?,?,?,?)').run(...values, today());
        }
      }
      return notices();
    });
  }

  function report(year) {
    check(Number.isInteger(year) && year >= 2000 && year <= 2199, '請選擇有效年度。');
    const rows = db.prepare(`SELECT room, substr(day,6,2) AS month, COUNT(*) AS sold,
      SUM(rate) AS revenue FROM nights JOIN bookings USING(code)
      WHERE day >= ? AND day < ? GROUP BY room, month`).all(year+'-01-01', (year+1)+'-01-01');
    const types = rooms();
    const count = types.reduce((sum, room) => sum + room.stock, 0);
    const days = month => new Date(Date.UTC(year,month,0)).getUTCDate();
    const totalDays = days(2) === 29 ? 366 : 365;
    function sum(records, available) {
      const sold = records.reduce((s, r) => s + r.sold, 0);
      const revenue = records.reduce((s, r) => s + r.revenue, 0);
      return {sold, available, occupancy: (100 * sold / available).toFixed(1) + '%', revenue};
    }
    return {
      year, total: sum(rows, count * totalDays),
      months: Array.from({length:12}, (_, i) => sum(rows.filter(r => +r.month === i+1), days(i+1) * count)),
      types: types.map(type => ({...type, ...sum(rows.filter(r => r.room === type.id), totalDays * type.stock)}))
    };
  }

  return {db, rooms, notices, availability, saveBooking, lookup, cancel, notice, report,
    bookings: () => db.prepare(bookingSelect + ' ORDER BY b.rowid DESC').all().map(present)};
}

module.exports = {openHotel, check, today, transaction};
