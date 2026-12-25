CREATE TABLE rooms (
  id TEXT PRIMARY KEY,
  name TEXT UNIQUE NOT NULL,
  price INTEGER NOT NULL CHECK(price > 0),
  capacity INTEGER NOT NULL CHECK(capacity > 0),
  stock INTEGER NOT NULL CHECK(stock > 0)
) STRICT;

INSERT INTO rooms VALUES
  ('deluxe-single','豪華單人房',1200,1,11),
  ('premium-single','尊榮單人房',1800,1,1),
  ('deluxe-twin','豪華雙床房',1800,2,2),
  ('premium-double','尊榮雙人房',2500,2,1),
  ('vip-suite','貴賓聖心套房',3000,2,1);

CREATE TABLE bookings (
  code TEXT PRIMARY KEY,
  requestId TEXT UNIQUE NOT NULL,
  room TEXT NOT NULL REFERENCES rooms(id),
  arrival TEXT NOT NULL,
  departure TEXT NOT NULL CHECK(departure > arrival),
  guests INTEGER NOT NULL CHECK(guests IN (1,2)),
  name TEXT NOT NULL,
  phone TEXT NOT NULL,
  email TEXT NOT NULL,
  identity TEXT NOT NULL,
  note TEXT NOT NULL,
  rate INTEGER NOT NULL CHECK(rate > 0),
  createdAt TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelledAt TEXT,
  version INTEGER NOT NULL DEFAULT 1
) STRICT;

-- 每筆有效預約每晚一列，退房當日不佔房。
CREATE TABLE nights (
  code TEXT NOT NULL REFERENCES bookings(code),
  day TEXT NOT NULL,
  PRIMARY KEY(code, day)
) STRICT;
CREATE INDEX nights_day ON nights(day);

CREATE TABLE announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL,
  start TEXT NOT NULL,
  end TEXT NOT NULL CHECK(end >= start),
  content TEXT NOT NULL,
  published TEXT NOT NULL,
  version INTEGER NOT NULL DEFAULT 1
) STRICT;

INSERT INTO announcements(title,start,end,content,published) VALUES
('校園活動住宿專案','2026-10-10','2026-11-30','參與輔仁大學校園活動者，可預約活動住宿專案。請於備註填寫活動名稱。','2026-10-10'),
('平日住宿優惠方案','2026-10-20','2026-12-20','符合本館住宿資格之住客，週一至週四入住指定房型可洽詢平日優惠，例假日不適用。','2026-10-20'),
('校友返校住宿優惠','2026-11-01','2026-12-31','返校參與活動之校友可洽詢指定房型九折優惠。請於備註填寫「校友返校優惠」，由櫃檯確認資格。','2026-11-01');

CREATE TABLE admins (
  account TEXT PRIMARY KEY,
  salt TEXT NOT NULL,
  digest BLOB NOT NULL
) STRICT;
CREATE TABLE sessions (
  digest TEXT PRIMARY KEY,
  account TEXT NOT NULL REFERENCES admins(account),
  expires INTEGER NOT NULL
) STRICT;
PRAGMA user_version = 1;
