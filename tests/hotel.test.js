const test = require('node:test');
const assert = require('node:assert/strict');
const { once } = require('node:events');
const { join } = require('node:path');
const { mkdtempSync, rmSync, readFileSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { openHotel, today } = require('../hotel');
const { createServer, setup } = require('../server');

const day = n => new Date(Date.parse(today()) + n*86400000).toISOString().slice(0,10);
const guest = (extra = {}) => ({
  arrival:day(7), departure:day(9), room:'vip-suite', guests:2,
  name:"O'Neil 測試", phone:'0900-000-000', email:'test@example.com',
  identity:'alumni', note:'<b>備註</b>', requestId:crypto.randomUUID(), ...extra
});
const year = +today().slice(0,4) + 1;

async function fixture(t, file = ':memory:', password = crypto.randomUUID()) {
  const hotel = openHotel(file);
  setup(hotel.db, false, password);
  const server = createServer(hotel).listen(0, '127.0.0.1');
  await once(server,'listening');
  const url = 'http://127.0.0.1:' + server.address().port;
  let closed = false;
  async function stop() {
    if (closed) return;
    closed = true;
    await new Promise(resolve => server.close(resolve));
    hotel.db.close();
  }
  t.after(stop);
  let cookie = '';
  async function post(path, data = {}, status = 200, headers = {}) {
    const result = await fetch(url + '/api/' + path, {method:'POST',
      headers:{'Content-Type':'application/json',cookie,...headers},body:JSON.stringify(data)});
    const body = await result.json();
    assert.equal(result.status,status, path + ' ' + JSON.stringify(body));
    const saved = result.headers.get('set-cookie');
    if (saved) {
      assert.match(saved,/HttpOnly; SameSite=Strict/);
      cookie = saved.split(';')[0];
    }
    return body;
  }
  const login = () => post('login',{account:'admin',password});
  return {hotel, url, post, stop, login, cookie:()=>cookie};
}

test('首頁、5 種房型、16 間、3 則公告、6 張照片、4 個下載及本機資源',async t=>{
  const {url,post} = await fixture(t);
  const home = await post('home');
  assert.deepEqual(home.rooms.map(x=>x.stock),[11,1,2,1,1]);
  assert.deepEqual(home.rooms.map(x=>x.price),[1200,1800,1800,2500,3000]);
  assert.equal(home.notices.length,3);
  const html = await (await fetch(url)).text();
  const paths = [...html.matchAll(/(?:href|src)="([^"#][^"]*)"/g)].map(m=>m[1]).filter(x=>!x.startsWith('data:'));
  assert.equal(paths.length,14);
  for(const path of paths) {
    const res = await fetch(url+'/'+path);
    assert.equal(res.status,200,path);
    assert.deepEqual(Buffer.from(await res.arrayBuffer()),readFileSync(join(__dirname,'../期中網站',path)));
  }
  const ids = [...html.matchAll(/\bid="([^"]+)"/g)].map(m=>m[1]);
  assert.equal(new Set(ids).size,ids.length);
  for (const m of html.matchAll(/(?:href|data-bs-target)="#([^"]+)"/g)) assert(ids.includes(m[1]));
  assert.doesNotMatch(html,/DEMO001|1234/);
});

test('建立訂房、重新送出、查詢、錯誤電話、取消與釋出房間',async t=>{
  const {post} = await fixture(t);
  const input = guest({rate:1,total:1});
  const b = await post('book',input);
  assert.equal(b.total,6000);
  assert.equal(b.phone,'0900000000');
  assert.equal((await post('book',input)).code,b.code);
  await post('book',{...input,name:'另一位'},409);
  assert.equal((await post('lookup',{code:b.code.toLowerCase(),phone:input.phone})).name,input.name);
  for (const op of ['lookup','cancel']) await post(op,{...b,phone:'0999999999'},404);
  assert.equal((await post('availability',input))[4].remaining,0);
  const cancelled = await post('cancel',b);
  assert.equal(cancelled.status,'已取消');
  await post('cancel',cancelled,409);
  assert.equal((await post('availability',input))[4].remaining,1);
  assert.notEqual((await post('book',guest())).code,b.code);
});

test('八個同時請求只有一筆能訂到最後一間，退房當天可接續入住',async t=>{
  const {url,post} = await fixture(t);
  const requests = await Promise.all(Array.from({length:8},()=>fetch(url+'/api/book',
    {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(guest())})));
  assert.deepEqual(requests.map(r=>r.status).sort(),[200,409,409,409,409,409,409,409]);
  await post('book',guest({arrival:day(8),departure:day(10)}),409);
  await post('book',guest({arrival:day(9),departure:day(11)}));
});

test('雙床房逐晚檢查，不把不同晚的訂單加總成滿房',async t=>{
  const {post} = await fixture(t);
  const room = 'deluxe-twin';
  await post('book',guest({room,departure:day(8)}));
  await post('book',guest({room,arrival:day(8)}));
  assert.equal((await post('availability',guest()))[2].remaining,1);
  await post('book',guest({room}));
  await post('book',guest({room}),409);
});

test('拒絕無效日期、人數、房型、聯絡資料、身分和過長備註',async t=>{
  const {post,hotel} = await fixture(t);
  for (const input of [{arrival:day(-1)},{departure:day(7)},{departure:day(6)},{departure:day(38)},
    {arrival:'2096-02-31'},{guests:3},{guests:0},{room:'deluxe-single'},{room:'missing'},
    {phone:'1234'},{email:'bad@'},{note:'A'.repeat(501)},{identity:'other'},{name:' '},{requestId:''}]) {
    await post('book',guest(input),400);
  }
  assert.equal(hotel.bookings().length,0);
});

test('入住日僅管理員可取消',async t=>{
  const {post, login} = await fixture(t);
  const b = await post('book',guest({arrival:today(),departure:day(1)}));
  assert.equal(b.canCancel,false);
  await post('cancel',b,409);
  await login();
  assert.equal((await post('admin/cancel',b)).status,'已取消');
  await post('admin/edit',b,409);
});

test('權限、錯誤密碼、登出、過期與重設密碼',async t=>{
  const {post,login,cookie,hotel} = await fixture(t);
  for(const op of ['dashboard','notice','delete','edit','cancel']) await post('admin/'+op,{},401);
  await post('login',{account:'admin',password:'1234'},401);
  await login();
  assert((await post('home')).expires);
  const old = cookie();
  await post('logout');
  await post('admin/dashboard',{year},401,{cookie:old});
  await login();
  hotel.db.exec('UPDATE sessions SET expires=0');
  await post('admin/dashboard',{year},401);
  await login();
  setup(hotel.db,true,crypto.randomUUID());
  await post('admin/dashboard',{year},401);
});

test('後臺修改、滿房回滾、舊版本衝突及查詢資料同步',async t=>{
  const {post,login} = await fixture(t);
  const b = await post('book',guest({room:'premium-double'}));
  await post('book',guest());
  await login();
  await post('admin/edit',{...b,room:'vip-suite'},409);
  assert.equal((await post('availability',b))[3].remaining,0);
  const updated = await post('admin/edit',{...b,room:'deluxe-single',guests:1,name:'新姓名',phone:'0900000002'});
  assert.equal(updated.total,2400);
  assert.equal((await post('lookup',updated)).name,'新姓名');
  await post('lookup',b,404);
  await post('admin/edit',b,409);
  await post('admin/cancel',b,409);
  assert.equal((await post('availability',b))[3].remaining,1);
  assert.equal((await post('admin/dashboard',{year})).bookings.length,2);
});

test('公告新增、修改、版本衝突、日期驗證及刪除',async t=>{
  const {post,login} = await fixture(t);
  await login();
  const data = {title:'測試',content:'測試內容',start:day(1),end:day(5)};
  await post('admin/notice',{...data,end:today()},400);
  const [notice] = await post('admin/notice',data);
  const [updated] = await post('admin/notice',{...notice,title:'新標題'});
  assert.equal((await post('home')).notices[0].title,'新標題');
  await post('admin/delete',notice,409);
  assert.equal((await post('admin/delete',updated)).length,3);
});

test('報表跨年、跨月、閏年、15 晚九折、按房型與取消重算',async t=>{
  const {post,login} = await fixture(t);
  await login();
  const stats = async y => (await post('admin/dashboard',{year:y})).report;
  const b = await post('book',guest({arrival:year+'-12-31',departure:(year+1)+'-01-15'}));
  assert.equal(b.total,40500);
  const a = await stats(year);
  const next = await stats(year+1);
  assert.equal(a.months[11].revenue,2700);
  assert.equal(a.types[4].sold,1);
  assert.equal(next.months[0].sold,14);
  assert.equal(next.total.revenue,37800);
  assert.equal((await stats(2028)).total.available,366*16);
  await post('cancel',b);
  assert.equal((await stats(year)).total.sold,0);
  assert.equal((await stats(year+1)).total.revenue,0);
  await post('admin/dashboard',{year:0},400);
});

test('SQLite 關閉再開與伺服器重啟後，訂單、登入與公告保留，不重複建立種子資料',async t=>{
  const folder = mkdtempSync(join(tmpdir(),'hotel-test-'));
  const file = join(folder,'hotel.sqlite');
  const password = crypto.randomUUID();
  const a = await fixture(t,file,password);
  await a.login();
  const b = await a.post('book',guest());
  for(const notice of (await a.post('home')).notices) await a.post('admin/delete',notice);
  await a.stop();
  const next = await fixture(t,file,password);
  assert.equal((await next.post('lookup',b)).code,b.code);
  assert.equal((await next.post('home')).notices.length,0);
  assert.equal((await next.post('admin/dashboard',{year},200,{cookie:a.cookie()})).bookings.length,1);
  await next.login();
  await next.stop();
  rmSync(folder,{recursive:true});
});

test('資料庫、伺服器原始碼與未授權來源不對外開放',async t=>{
  const {url,post} = await fixture(t);
  for(const file of ['data/hotel.sqlite','server.js','schema.sql','.git/config','downloads/missing.pdf']) {
    assert.equal((await fetch(url+'/'+file)).status,404);
  }
  await post('book',guest(),403,{origin:'https://example.com'});
  await post('book',guest(),415,{'Content-Type':'text/plain'});
  assert.equal((await fetch(url+'/api/home')).status,405);
});
