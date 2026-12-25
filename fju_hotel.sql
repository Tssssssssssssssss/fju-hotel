-- 適用於 phpMyAdmin。重複匯入不會清除訂單、密碼或還原已刪公告。
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS fju_hotel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fju_hotel;

CREATE TABLE IF NOT EXISTS rooms (
  id VARCHAR(32) PRIMARY KEY,
  name VARCHAR(60) UNIQUE NOT NULL,
  price INT UNSIGNED NOT NULL CHECK (price > 0),
  capacity TINYINT UNSIGNED NOT NULL CHECK (capacity > 0),
  stock SMALLINT UNSIGNED NOT NULL CHECK (stock > 0),
  positionNo TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
  code CHAR(18) PRIMARY KEY,
  requestId CHAR(36) NOT NULL UNIQUE,
  room VARCHAR(32) NOT NULL,
  arrival DATE NOT NULL,
  departure DATE NOT NULL,
  guests TINYINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  phone VARCHAR(16) NOT NULL,
  email VARCHAR(254) NOT NULL,
  `identity` VARCHAR(32) NOT NULL,
  note VARCHAR(500) NOT NULL,
  rate INT UNSIGNED NOT NULL,
  createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelledAt DATETIME NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  FOREIGN KEY(room) REFERENCES rooms(id),
  CHECK (departure > arrival),
  CHECK (guests IN (1,2))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stays (
  code CHAR(18) PRIMARY KEY,
  quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1 CHECK (quantity > 0),
  checkedInAt DATETIME NULL,
  checkedOutAt DATETIME NULL,
  FOREIGN KEY(code) REFERENCES bookings(code) ON DELETE CASCADE,
  CHECK (checkedOutAt IS NULL OR checkedInAt IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nights (
  code CHAR(18) NOT NULL,
  `day` DATE NOT NULL,
  PRIMARY KEY (code, `day`),
  INDEX by_day (`day`),
  FOREIGN KEY(code) REFERENCES bookings(code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(80) NOT NULL,
  `start` DATE NOT NULL,
  `end` DATE NOT NULL,
  content TEXT NOT NULL,
  published DATE NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  CHECK (`end` >= `start`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admins (
  account VARCHAR(40) PRIMARY KEY,
  passwordHash VARCHAR(255) NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  lastFailure INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sessions (
  digest CHAR(64) PRIMARY KEY,
  account VARCHAR(40) NOT NULL,
  expires BIGINT NOT NULL,
  FOREIGN KEY(account) REFERENCES admins(account) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS installation (
  id TINYINT PRIMARY KEY,
  installedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

START TRANSACTION;
INSERT IGNORE INTO rooms VALUES
  ('deluxe-single','豪華單人房',1200,1,11,1),
  ('premium-single','尊榮單人房',1800,1,1,2),
  ('deluxe-twin','豪華雙床房',1800,2,2,3),
  ('premium-double','尊榮雙人房',2500,2,1,4),
  ('vip-suite','貴賓聖心套房',3000,2,1,5);

INSERT INTO announcements(title,`start`,`end`,content,published)
SELECT '校園活動住宿專案','2026-10-10','2026-11-30','參與輔仁大學校園活動者，可預約活動住宿專案。請於備註填寫活動名稱。','2026-10-10'
WHERE NOT EXISTS (SELECT 1 FROM installation WHERE id=1)
UNION ALL
SELECT '平日住宿優惠方案','2026-10-20','2026-12-20','符合本館住宿資格之住客，週一至週四入住指定房型可洽詢平日優惠，例假日不適用。','2026-10-20'
WHERE NOT EXISTS (SELECT 1 FROM installation WHERE id=1)
UNION ALL
SELECT '校友返校住宿優惠','2026-11-01','2026-12-31','返校參與活動之校友可洽詢指定房型九折優惠。請於備註填寫「校友返校優惠」，由櫃檯確認資格。','2026-11-01'
WHERE NOT EXISTS (SELECT 1 FROM installation WHERE id=1);
INSERT IGNORE INTO installation(id) VALUES (1);
COMMIT;
