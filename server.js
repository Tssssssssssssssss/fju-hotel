const http = require('node:http');
const { mkdirSync, readFileSync } = require('node:fs');
const { join, dirname, extname } = require('node:path');
const { randomBytes, createHash, scryptSync, timingSafeEqual } = require('node:crypto');
const { openHotel, check, today, transaction } = require('./hotel');

const root = join(__dirname, '期中網站');
const mime = {
  '.html':'text/html; charset=utf-8', '.js':'text/javascript; charset=utf-8',
  '.css':'text/css; charset=utf-8', '.jpg':'image/jpeg', '.pdf':'application/pdf',
  '.odt':'application/vnd.oasis.opendocument.text'
};
const hash = token => createHash('sha256').update(token).digest('hex');

function setup(db, reset, password) {
  return transaction(db, () => {
    if (!reset && db.prepare('SELECT 1 FROM admins').get()) return;
    const secret = password || randomBytes(15).toString('base64url');
    check(secret.length >= 12 && secret.length <= 128, '管理密碼需為 12 至 128 字。');
    const salt = randomBytes(16).toString('hex');
    db.exec('DELETE FROM sessions');
    db.prepare('INSERT OR REPLACE INTO admins VALUES(?,?,?)').run('admin', salt, scryptSync(secret, salt, 64));
    if (!password) console.log('管理帳號 admin，請保存本次產生的密碼 ' + secret);
  });
}

async function body(req) {
  check(req.headers['content-type']?.split(';')[0] === 'application/json', '請使用 JSON。', 415);
  const chunks = [];
  let size = 0;
  for await (const chunk of req) {
    size += chunk.length;
    check(size <= 16384, '資料過長。', 413);
    chunks.push(chunk);
  }
  let input;
  try { input = JSON.parse(Buffer.concat(chunks).toString()); }
  catch { check(false, '資料格式錯誤。'); }
  check(input && typeof input === 'object' && !Array.isArray(input), '資料格式錯誤。');
  return input;
}

function createServer(hotel) {
  const {db} = hotel;
  const attempts = new Map();
  function api(req, res, path, input) {
    const token = /(?:^|;\s*)hotel=([a-f0-9]{64})(?:;|$)/.exec(req.headers.cookie || '')?.[1] || '';
    const key = hash(token);
    const now = Date.now();
    const session = db.prepare('SELECT expires FROM sessions WHERE digest=? AND expires>?').get(key, now);
    if (path.startsWith('/api/admin/')) check(session, '請重新登入管理後臺。', 401);
    switch (path) {
      case '/api/home':
        return {today:today(), rooms:hotel.rooms(), notices:hotel.notices(), expires:session?.expires};
      case '/api/availability': return hotel.availability(input);
      case '/api/book': return hotel.saveBooking(input);
      case '/api/lookup': return hotel.lookup(input);
      case '/api/cancel': return hotel.cancel(input);
      case '/api/login': {
        const ip = req.socket.remoteAddress;
        const recent = (attempts.get(ip) || []).filter(time => now - time < 60000);
        check(recent.length < 6, '登入失敗多次，請一分鐘後再試。', 429);
        attempts.set(ip, [...recent, now]);
        const user = db.prepare('SELECT * FROM admins WHERE account=?').get('admin');
        check(typeof input.password === 'string' && input.password.length <= 128 &&
          timingSafeEqual(scryptSync(input.password, user.salt, 64), user.digest) && input.account === user.account,
          '帳號或密碼錯誤，請重新輸入。', 401);
        attempts.delete(ip);
        const secret = randomBytes(32).toString('hex');
        const expires = now + 2 * 3600000;
        db.prepare('DELETE FROM sessions WHERE expires<=? OR digest=?').run(now, key);
        db.prepare('INSERT INTO sessions VALUES(?,?,?)').run(hash(secret), user.account, expires);
        res.setHeader('Set-Cookie', `hotel=${secret}; HttpOnly; SameSite=Strict; Path=/; Max-Age=7200`);
        return {expires};
      }
      case '/api/logout':
        db.prepare('DELETE FROM sessions WHERE digest=?').run(key);
        res.setHeader('Set-Cookie', 'hotel=; HttpOnly; SameSite=Strict; Path=/; Max-Age=0');
        return {ok:true};
      case '/api/admin/dashboard':
        return {bookings:hotel.bookings(), notices:hotel.notices(), report:hotel.report(input.year)};
      case '/api/admin/edit': return hotel.saveBooking(input, true);
      case '/api/admin/cancel': return hotel.cancel(input, true);
      case '/api/admin/notice': return hotel.notice(input);
      case '/api/admin/delete': return hotel.notice(input, true);
      default: check(false, '無此功能。', 404);
    }
  }

  return http.createServer(async (req, res) => {
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Cache-Control', 'no-store');
    res.setHeader('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    res.setHeader('Content-Type', 'application/json; charset=utf-8');
    try {
      const port = req.socket.localPort;
      check([`127.0.0.1:${port}`, `localhost:${port}`].includes(req.headers.host), '請使用本機網址。', 403);
      const path = req.url.split('?')[0];
      if (path.startsWith('/api/')) {
        check(req.method === 'POST', '請使用 POST。', 405);
        check(!req.headers.origin || req.headers.origin === 'http://' + req.headers.host, '來源錯誤。', 403);
        const input = await body(req);
        res.end(JSON.stringify(api(req, res, path, input)));
        return;
      }
      check(['GET','HEAD'].includes(req.method), '方法錯誤。', 405);
      const file = path === '/' ? '/index.html' : path;
      check(/^\/(index\.html|script\.js|style\.css|css\/bootstrap\.min\.css|js\/bootstrap\.bundle\.min\.js|images\/[\w-]+\.jpg|downloads\/[\w-]+\.(pdf|odt))$/.test(file), '找不到檔案。', 404);
      const bytes = readFileSync(join(root, file));
      res.setHeader('Content-Type', mime[extname(file)]);
      res.setHeader('Content-Length', bytes.length);
      res.end(bytes);
    } catch (error) {
      const status = error.status || (error.code === 'ENOENT' ? 404 : 500);
      if (status === 500) console.error(error.code || error.name);
      res.writeHead(status);
      res.end(JSON.stringify({error:error.status ? error.message : status === 404 ? '找不到檔案。' : '伺服器忙碌，請稍後再試。'}));
    }
  });
}

if (require.main === module) {
  const file = process.env.HOTEL_DB || join(__dirname, 'data', 'hotel.sqlite');
  mkdirSync(dirname(file), {recursive:true, mode:0o700});
  const hotel = openHotel(file);
  const reset = process.argv.includes('--reset-admin');
  setup(hotel.db, reset, process.env.HOTEL_ADMIN_PASSWORD);
  if (reset) hotel.db.close();
  else {
    const server = createServer(hotel);
    server.listen(Number(process.env.PORT || 3000), '127.0.0.1', () => {
      console.log('聖心學苑教學旅館 http://127.0.0.1:' + server.address().port);
    });
  }
}
module.exports = {createServer, setup};
