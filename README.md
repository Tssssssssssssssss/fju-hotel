# 聖心學苑教學旅館

這是輔大旅館網站的課堂專案，供本機展示。請用虛構資料練習，本站不會通知旅館、寄信、收款或向真實旅館保留房間。

## 啟動

1. 使用 [Node.js](https://nodejs.org/) 24。下載本分支的 ZIP 並解壓縮，或用 GitHub Desktop 切到含有 `server.js` 的分支。
2. 用 VS Code 開啟最外層的 `fju-hotel` 專案資料夾，在包含 `package.json` 的位置開終端機，執行下方指令。網站本身不需要安裝 npm 套件。

```sh
node -v
npm start
```

3. 第一次啟動會建立 `data/hotel.sqlite`，終端機只顯示一次隨機管理密碼。請先保存，管理帳號為 `admin`。
4. 保持終端機開啟，瀏覽 [本機網站](http://127.0.0.1:3000/)。直接點開 HTML、使用 Live Server 或只上傳到靜態主機都無法連線到資料庫。
5. 用 Ctrl+C 關閉。下次在同一個資料夾執行 `npm start` 即可讀回資料。忘記密碼可停機執行 `npm run reset-admin`，保存新密碼再啟動。舊管理登入會失效，訂單與公告會保留。

Windows 若 PowerShell 不允許執行 npm 指令，可用 `node server.js` 啟動、`node server.js --reset-admin` 重設密碼。連接埠被占用時可設定環境變數 `PORT`，再依終端機顯示的網址開啟。

## 課堂示範

1. 在「預約訂房」選擇未來的日期和兩位住客。單人房會停用。選擇只有一間的貴賓聖心套房，填入測試資料，送出後保存 FJ 開頭的預約編號。
2. 關閉伺服器再啟動，用另一個瀏覽器透過編號和訂房電話查詢。再查相同日期，套房應顯示客滿。
3. 登入管理後臺，用姓名、電話、房型、編號或狀態篩選。打開詳情查看備註，修改房型後，檢查原房型是否重新開放。
4. 切換至營運報表，查詢入住年度，對照月份和房型統計。取消預約後再查一次，房晚和預估房費應一起扣除。
5. 新增、修改、刪除公告，重新整理首頁檢查結果。四份原始 ODT 與 PDF 可由「表單下載」取得。

## 實作與資料

- `期中網站/index.html`、`style.css`、`script.js` 為使用中的前端。原倉庫內另有較早的巢狀副本，伺服器不會提供該副本。
- `server.js` 只監聽本機，提供前端及 JSON API。管理密碼以加鹽 scrypt 雜湊儲存，管理權限由伺服器檢查，登入有效兩小時。
- `hotel.js` 使用 Node 內建 SQLite、參數化 SQL 與交易處理。瀏覽器只保留操作中資料與登入 Cookie。請勿將資料庫或管理密碼提交至 GitHub。
- [schema.sql](schema.sql) 包含初始資料表和公告。只在新資料庫初始化時執行。備份時先停止伺服器，再複製資料庫檔案。不同電腦各自執行會有各自的資料庫。

| 資料表 | 用途 |
| --- | --- |
| rooms | 房型、基本房價、人數上限和房間數 |
| bookings | 訂房聯絡資料、日期、成交單晚價格、版本及取消時間 |
| nights | 有效訂單每晚一列，計算房量及報表 |
| announcements | 公告標題、內容、活動起訖、發布日期與版本 |
| admins、sessions | 管理帳號與登入狀態 |

可在停機後使用 SQLite 工具開啟資料庫，執行下列查詢核對訂房與房晚。

```sql
SELECT b.code, r.name, b.arrival, b.departure, b.cancelledAt,
       COUNT(n.day) AS reserved_nights, COUNT(n.day) * b.rate AS amount
FROM bookings AS b
JOIN rooms AS r ON r.id = b.room
LEFT JOIN nights AS n ON n.code = b.code
GROUP BY b.code
ORDER BY b.createdAt DESC;
```

## 訂房與報表規則

房型、數量、基本價格取自專案附的[旅館簡介](期中網站/downloads/hotel-introduction.pdf)。五種房型依序為豪華單人房 11 間、尊榮單人房 1 間、豪華雙床房 2 間、尊榮雙人房 1 間、貴賓聖心套房 1 間。以下為課堂系統採用的規則。

- 以臺灣日期為準。每筆一間，單人房限一人，其他房型最多兩人。建議提前三天，展示時可訂當天。每筆 1 至 30 晚，滿 15 晚自動九折。沒有團體訂房或自動套用公告優惠。
- 系統逐晚確認庫存，退房當天釋出房間。送出及管理修改時會在同一筆交易內重新核對。相同送出識別碼重試不會新增第二筆。版本衝突時請更新列表。
- 住客在入住日前可自行取消。管理員可於入住當天協助修改或取消。已過入住日或已取消的預約只供查閱。
- 每月與房型報表依住宿夜拆分，包含未來預約，排除取消訂單。可售房晚為當期天數乘以房量。預訂率為有效預訂房晚除以可售房晚。預估房費為逐晚成交價加總，不等於實際入住率或已收款。

## 測試

`npm test` 使用獨立的測試資料庫，涵蓋 API、重啟、資料驗證、併發訂房、報表、登入權限與靜態資源。GitHub Actions 另跑 Chromium 桌機和手機寬度的操作測試。本機若要重跑瀏覽器測試，可在專案根目錄執行以下指令。

```sh
npm install --no-save --package-lock=false playwright@1.56.1
npx playwright install chromium
node tests/browser.js
```
