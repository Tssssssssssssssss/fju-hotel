# 聖心學苑教學旅館 · PHP 版

在 Mac 上使用 XAMPP 的 Apache、PHP 8 與 MariaDB。可用 phpMyAdmin 查看和管理資料。網站本身不需要 Node.js、npm、Composer 或另外安裝 MySQL。這是僅供本機操作的課堂作品，請使用虛構資料，不會送出真實訂單、寄信或收款。

## 第一次在 Mac 上開啟

1. 打開 XAMPP 的 manager-osx，在 Manage Servers 啟動 **Apache Web Server** 和 **MySQL Database**，兩個都應顯示 Running。先試開 [localhost](http://localhost/)。
2. [下載 PHP 版 ZIP](https://github.com/Tssssssssssssssss/fju-hotel/archive/refs/heads/hotel-php.zip) 並解壓縮。把內含 `index.php` 的那一層資料夾改名為 `fju-hotel`。
3. 在 Finder 按 **⌘ ⇧ G**，貼上 `/Applications/XAMPP/xamppfiles/htdocs/`。將整個 `fju-hotel` 資料夾放進去。若已經有同名資料夾，請保留原資料夾，改用 `fju-hotel-php` 等新名稱，網址也要跟著換。
4. 開啟 [旅館網站](http://localhost/fju-hotel/)。第一次會看到「初次設定」。為網站帳號 `admin` 設定一組至少 10 個字的密碼並保存，按「完成設定並進入網站」。網站會建立 `fju_hotel` 和資料表。
5. 到 [phpMyAdmin](http://localhost/phpmyadmin/) 重新整理，點左側的 `fju_hotel`。訂房後點 `bookings` →「瀏覽」就能看到剛剛的預約編號。

之後只要開啟 XAMPP 的兩個服務和旅館網址。直接雙擊 PHP 檔、Live Server 或 GitHub Pages 無法執行 PHP。

## 變更網站管理密碼

在首頁選「管理者登入」，輸入 `admin` 與目前的網站密碼。進入「後臺管理」後，選「變更密碼」，輸入目前密碼和兩次新密碼。新密碼至少 10 個字，最多 72 位元組。儲存後所有管理者連線都會登出，請使用新密碼登入。這項操作只會更新網站帳號，phpMyAdmin 的登入方式保持不變。

## 老師要求手動匯入時

若已完成上面的步驟，可以直接使用現有資料庫。要在全新環境示範匯入，請先在 phpMyAdmin 首頁按「匯入」，選擇專案最外層的 [fju_hotel.sql](fju_hotel.sql)，以 UTF-8 和 SQL 格式執行，再開啟網站設定管理密碼。

SQL 內含建立及選擇 `fju_hotel` 的指令。它不含任何管理密碼或既有住客個資。匯入以前請先確定沒有其他專案使用同名資料庫。舊版 SQLite 檔案會留在原電腦，新版不會自動搬移舊訂單。

## 常見問題

| 看到的情況 | 處理方式 |
| --- | --- |
| 404 或出現檔案清單 | 確認 `htdocs/fju-hotel/index.php` 存在，避免多包一層資料夾。可直接開啟 [index.php](http://localhost/fju-hotel/index.php)。 |
| 連不上 localhost | 確認 Apache 顯示 Running。若使用自訂埠，例如 8080，改開 [localhost:8080](http://localhost:8080/fju-hotel/)。 |
| MySQL 啟動失敗 | 查看 XAMPP 的日誌與連接埠。如果電腦另有 MySQL Server，先確認哪個服務使用 3306，請保留兩邊的資料。 |
| 1045 或 2002 | 檢查 XAMPP 資料庫帳密、連接埠和 socket。可依下方範例調整。 |
| 顯示已有同名資料庫 | 內建安裝程式會停止。先用 phpMyAdmin 確認並備份原資料，請勿直接刪除。 |
| 無法登入管理後臺 | 網站帳號為 `admin`，使用第一次設定的網站密碼。連續失敗六次需等一分鐘。 |

### 有更改資料庫密碼或連接埠才需要設定

程式優先尋找 XAMPP 的 MySQL socket，否則使用本機 3306。若設定不同，在 `database.php` 旁邊新增 `config.local.php`，只填自己本機的設定。此檔已被 Git 忽略，繳交 ZIP 時也請移除。下例停用 socket 並指定 TCP 連線。

```php
<?php
return [
    'socket' => '',
    'host' => '127.0.0.1',
    'port' => 3306,
    'user' => 'root',
    'password' => '填入本機資料庫密碼',
];
```

## 怎麼向老師示範資料真的有寫進去

1. 選未來日期、兩人、貴賓聖心套房，住兩晚，記下 FJ 開頭的訂單編號。應為 NT$6,000。
2. 在 phpMyAdmin 的 `bookings` 找到該編號，`nights` 則會有同一編號的兩筆紀錄。在另一個瀏覽器查相同日期，這個房型應顯示客滿。
3. 關閉再啟動 Apache，用訂房編號及電話查詢同一筆訂單。到管理後臺修改為豪華雙床房，預估房費應改為 NT$3,600。
4. 查看入住年度的每月及房型報表，再取消此預約。訂單仍保留取消時間，原本兩筆房晚會釋出，報表也會跟著更新。
5. 新增、修改和刪除公告，重新整理首頁比對。

| 資料表 | 存放內容 |
| --- | --- |
| rooms | 5 種房型，合計 16 間，名稱和基本房價取自[專案旅館簡介](downloads/hotel-introduction.pdf) |
| bookings | 預約編號、住客、日期、房型、單晚成交價、版本和取消時間 |
| nights | 有效預約每晚一列，退房日不佔房 |
| announcements | 公告內容、日期及版本 |
| admins、sessions | 網站管理密碼雜湊與登入狀態，登入有效兩小時 |
| installation | 初始化紀錄，讓再次匯入不會還原已刪公告 |

請透過網站修改及取消訂單，避免手動更改單一資料表造成訂單與房晚不一致。

## 程式分工及規則

- `index.php` 和 `script.js` 顯示房型、查詢表單和後臺，透過 `api.php` 送出請求。資料寫入 MySQL 或 MariaDB。
- `setup.php` 負責初次安裝，`database.php` 使用 PDO 連線，`hotel.php` 處理訂房、公告與報表。寫入訂單時在同一個交易內鎖住房型、重查庫存並更新每晚明細。
- 以臺灣日期為準，每筆一間、1 至 30 晚。單人房限一位，其餘最多兩位。連住滿 15 晚九折。促銷公告不會自動折抵。
- 住客可在入住日前取消，管理員可於入住當天協助修改和取消。報表按每晚日期拆分月份及年度，排除取消訂單，包含未來預約。房費為預估值。
- 自動化測試留在 GitHub 的 `.github` 目錄，使用獨立的測試資料庫，涵蓋瀏覽器操作、多人搶房、重啟及報表。測試環境的工具不必安裝到你的 Mac。

[Mac 版 XAMPP 官方說明](https://www.apachefriends.org/faq_osx.html) · [phpMyAdmin 匯入說明](https://docs.phpmyadmin.net/en/latest/import_export.html)
