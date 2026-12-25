<?php
require_once __DIR__ . '/database.php';
try {
    $db = connectDB();
    if (!hasAdmin($db)) {
        header('Location: setup.php');
        exit;
    }
} catch (Throwable $error) {
    header('Location: setup.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
  <head>
    <link rel="icon" href="data:,">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>聖心學苑教學旅館</title>

    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
  </head>

  <body id="top">
    <header class="site-header">
      <h1><a href="#top" aria-label="聖心學苑教學旅館，回到頁首">聖心學苑教學旅館</a></h1>
      <p>輔仁大學餐旅管理學系</p>

      <nav aria-label="主要導覽">
        <a href="#announcements">公告區</a>
        <a href="#booking">預約訂房</a>
        <a href="#downloads">表單下載</a>
        <button
          type="button"
          id="admin-login-button"
          data-bs-toggle="modal"
          data-bs-target="#admin-login-modal">
          管理者登入
        </button>
        <a href="#admin-panel" id="admin-panel-link" hidden>後臺管理</a>
        <button type="button" id="admin-logout" hidden>登出</button>
      </nav>
    </header>

    <main>

      <div id="site-error" role="alert" class="alert alert-danger" hidden></div>
      <noscript>請啟用 JavaScript 並從本機伺服器開啟網站。</noscript>
      <section class="hero" aria-labelledby="hero-title">
        <p class="hero-label">輔仁大學・聖心學苑</p>

        <h2 id="hero-title">聖心學苑教學旅館</h2>

        <p class="hero-description">讓學習走進服務，讓款待成為日常。</p>

        <div class="hero-actions">
          <a href="#booking" class="button-primary">查看房型</a>
          <a href="#hotel-intro" class="button-outline">認識旅館</a>
        </div>

        <figure class="hero-photo">
          <img
            src="images/hotel-entrance.jpg"
            alt="聖心學苑教學旅館入口"
            width="590"
            height="442"
          >
          <figcaption>聖心學苑教學旅館入口</figcaption>
        </figure>
      </section>
      <section id="hotel-intro">
        <h2>認識旅館</h2>

        <p>本系將校內原聖心學苑規劃為「教學旅館」，提供學生學習客務管理與房務管理課程之實際演練場所，並提供校內貴賓住宿服務。學生將從校內行銷宣傳、訂房確認、迎賓待客、房務服務及清潔整理，將所學的旅館管理實務運用於實習的教學旅館，以達到理論與實務接軌的目標。</p>

        <div class="intro-gallery">
          <figure>
            <img src="images/hotel-team.jpg" alt="聖心學苑教學旅館服務團隊合影" width="1252" height="296" loading="lazy">
            <figcaption>教學旅館服務團隊</figcaption>
          </figure>

          <figure>
            <img src="images/hotel-reception.jpg" alt="聖心學苑教學旅館接待櫃檯" width="584" height="439" loading="lazy">
            <figcaption>旅館接待櫃檯</figcaption>
          </figure>
        </div>
      </section>
      <section id="announcements">
        <div class="section-heading">
          <h2>最新公告</h2>
          <p>旅館優惠與住宿消息</p>
        </div>


        <div class="announcement-grid" id="notice-list"></div>
        <p class="demo-note">以上公告為課堂作業示範內容。</p>
      </section>

      <section id="booking">
        <div class="section-heading">
          <h2>預約訂房</h2>
          <p>課堂模擬系統，請使用測試資料。預約不會送至旅館。</p>
        </div>

        <div class="nav nav-underline booking-tabs" role="tablist" aria-label="訂房功能">
          <button
            class="nav-link active"
            id="booking-tab"
            data-bs-toggle="tab"
            data-bs-target="#booking-panel"
            type="button"
            role="tab"
            aria-controls="booking-panel"
            aria-selected="true">
            我要訂房
          </button>

          <button
            class="nav-link"
            id="reservation-tab"
            data-bs-toggle="tab"
            data-bs-target="#reservation-panel"
            type="button"
            role="tab"
            aria-controls="reservation-panel"
            aria-selected="false">
            查詢／取消預約
          </button>
        </div>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="booking-panel" role="tabpanel" aria-labelledby="booking-tab" tabindex="0">

            <form id="room-step" method="post">
              <p>每筆可訂同一房型 1 至 30 晚。訂滿 11 間或連住滿 15 晚享九折，兩者皆符合享八折。</p>
              <details class="stay-info">
                <summary>入住須知　入住 15:30 ／ 退房 12:00</summary>
                <p>正式住宿對象為校內受邀貴賓、校友及輔大活動參與者，原則上請提前三天預約。館內不供餐，22:00 至隔日 08:00 為門禁時段，晚歸請先告知櫃檯。</p>
                <p>本系統供課堂練習，開放當天模擬訂房。入住當天起住客無法自行取消。正式訂房請洽餐旅系分機 3597，詳見<a href="https://www.rhim.fju.edu.tw/tw/facility-introduction/sacred-teaching-hostel" target="_blank" rel="noopener">旅館官網</a>。</p>
              </details>
              <div class="row g-3">
                <div class="col-sm-6 col-lg-3">
                  <label for="check-in" class="form-label">入住日期</label>
                  <input type="date" id="check-in" name="check-in" class="form-control" required>
                </div>

                <div class="col-sm-6 col-lg-3">
                  <label for="check-out" class="form-label">退房日期</label>
                  <input type="date" id="check-out" name="check-out" class="form-control" required>
                </div>

                <div class="col-sm-6 col-lg-3">
                  <label for="guest-count" class="form-label">每間人數</label>
                  <select id="guest-count" name="guest-count" class="form-select">
                    <option value="1">1 位</option>
                    <option value="2">2 位</option>
                  </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                  <label for="quantity" class="form-label">預訂間數</label>
                  <select id="quantity" class="form-select">
                    <?php for ($n=1; $n<=11; $n++): ?>
                      <option value="<?= $n ?>"><?= $n ?> 間</option>
                    <?php endfor; ?>
                  </select>
                </div>
              </div>


              <p role="status" id="availability" class="mt-3"></p>
              <article class="room-card">
                <img class="room-media" src="images/deluxe-single.jpg" alt="豪華單人房，設有一張單人床與書桌" width="598" height="306" loading="lazy">
                <div>
                  <h3>豪華單人房</h3>
                  <p class="room-price">NT$1,200/晚</p>
                  <p class="room-note"></p>
                </div>

                <label class="room-choice">
                  <input type="radio" name="room-type" value="deluxe-single" required>
                  選擇此房型
                </label>
              </article>

              <article class="room-card">
                <img class="room-media" src="images/premium-single.jpg" alt="尊榮單人房，設有床鋪與床頭燈" width="640" height="360" loading="lazy">
                <div>
                  <h3>尊榮單人房</h3>
                  <p class="room-price">NT$1,800/晚</p>
                  <p class="room-note"></p>
                </div>

                <label class="room-choice">
                  <input type="radio" name="room-type" value="premium-single" required>
                  選擇此房型
                </label>
              </article>

              <article class="room-card">
                <img class="room-media" src="images/deluxe-twin.jpg" alt="豪華雙床房，設有兩張單人床" width="640" height="360" loading="lazy">
                <div>
                  <h3>豪華雙床房</h3>
                  <p class="room-price">NT$1,800/晚</p>
                  <p class="room-note"></p>
                </div>

                <label class="room-choice">
                  <input type="radio" name="room-type" value="deluxe-twin" required>
                  選擇此房型
                </label>
              </article>

              <article class="room-card">
                <div class="room-media room-placeholder">雙人住宿</div>
                <div>
                  <h3>尊榮雙人房</h3>
                  <p class="room-price">NT$2,500/晚</p>
                  <p class="room-note"></p>
                </div>

                <label class="room-choice">
                  <input type="radio" name="room-type" value="premium-double" required>
                  選擇此房型
                </label>
              </article>

              <article class="room-card">
                <div class="room-media room-placeholder">貴賓套房</div>
                <div>
                  <h3>貴賓聖心套房</h3>
                  <p class="room-price">NT$3,000/晚</p>
                  <p class="room-note"></p>
                </div>

                <label class="room-choice">
                  <input type="radio" name="room-type" value="vip-suite" required>
                  選擇此房型
                </label>
              </article>

              <button type="submit" class="button-primary booking-next" id="booking-next" disabled>
                下一步：填寫資料
              </button>
            </form>


            <form id="guest-details" method="post" hidden>
              <h3 class="fs-4">填寫預約資料</h3>
              <p class="summary" id="quote"></p>
              <div class="row g-3">
                <div class="col-md-6">
                  <label for="guest-name" class="form-label">姓名</label>
                  <input type="text" id="guest-name" name="guest-name" class="form-control" required autocomplete="name">
                </div>

                <div class="col-md-6">
                  <label for="guest-phone" class="form-label">聯絡電話</label>
                  <input type="tel" id="guest-phone" name="guest-phone" class="form-control" required autocomplete="tel">
                </div>

                <div class="col-md-6">
                  <label for="guest-email" class="form-label">Email</label>
                  <input type="email" id="guest-email" name="guest-email" class="form-control" required autocomplete="email">
                </div>

                <div class="col-md-6">
                  <label for="guest-identity" class="form-label">住宿身分</label>
                  <select id="guest-identity" name="guest-identity" required class="form-select">
                    <option value="">請選擇住宿身分</option>
                    <option value="invited-guest">系所邀請之貴賓</option>
                    <option value="parent">家長（受邀或參與校內活動）</option>
                    <option value="alumni">校友</option>
                    <option value="event-participant">輔大活動參與者</option>
                  </select>
                </div>

                <div class="col-12">
                  <label for="guest-note" class="form-label">備註（選填）</label>
                  <textarea id="guest-note" name="guest-note" class="form-control" maxlength="500" rows="3" placeholder="如有特殊需求，請在這裡填寫。"></textarea>
                </div>


                <div id="booking-error" role="alert" class="text-danger"></div>
                <div class="booking-actions">
                  <button type="button" class="button-outline" id="booking-back">返回選房</button>
                  <button type="submit" class="button-primary" id="booking-confirm">確認預約</button>
                </div>
              </div>
            </form>
          </div>
          <div class="tab-pane fade" id="reservation-panel" role="tabpanel" aria-labelledby="reservation-tab" tabindex="0">

            <form id="lookup" method="post">
            <div class="row g-3">
              <div class="col-md-6">
                <label for="reservation-number" class="form-label">預約編號</label>
                <input type="text" id="reservation-number" name="reservation-number" class="form-control" required placeholder="請輸入 FJ 開頭的編號">
              </div>

              <div class="col-md-6">
                <label for="reservation-phone" class="form-label">聯絡電話</label>
                <input type="tel" id="reservation-phone" name="reservation-phone" class="form-control" autocomplete="tel" required placeholder="請輸入訂房時填寫的電話">
              </div>
            </div>

              <button class="button-primary mt-4" id="reservation-search">查詢預約</button>
            </form>
            <p class="text-danger mt-3" role="alert" id="lookup-error"></p>
            <div id="reservation-result" aria-live="polite"></div>
          </div>
        </div>
      </section>

      <section id="downloads" aria-labelledby="downloads-title">
        <div class="section-heading">
          <h2 id="downloads-title">表單下載</h2>
          <p>住宿申請表單、旅館資訊與使用規範</p>
        </div>

        <div class="download-grid">
          <article class="download-card">
            <div>
              <span class="download-format">ODT · 10 KB</span>
              <h3>聖心教學旅館訂房單</h3>
              <p>填寫入住日期、房型與訂房聯絡資料。</p>
            </div>
            <a class="button-outline download-link" href="downloads/reservation-form.odt" download="聖心教學旅館訂房單.odt" aria-label="下載聖心教學旅館訂房單，ODT 檔">下載 ODT</a>
          </article>

          <article class="download-card">
            <div>
              <span class="download-format">ODT · 12 KB</span>
              <h3>聖心學苑器具借用表</h3>
              <p>器具借用申請與品項登記用表單。</p>
            </div>
            <a class="button-outline download-link" href="downloads/equipment-loan-form.odt" download="聖心學苑器具借用表.odt" aria-label="下載聖心學苑器具借用表，ODT 檔">下載 ODT</a>
          </article>

          <article class="download-card">
            <div>
              <span class="download-format">PDF · 204 KB</span>
              <h3>聖心教學旅館簡介</h3>
              <p>旅館介紹、房型資訊與住宿須知。</p>
            </div>
            <a class="button-outline download-link" href="downloads/hotel-introduction.pdf" download="聖心教學旅館簡介.pdf" aria-label="下載聖心教學旅館簡介，PDF 檔">下載 PDF</a>
          </article>

          <article class="download-card">
            <div>
              <span class="download-format">PDF · 302 KB</span>
              <h3>聖心學苑教學旅館使用管理辦法</h3>
              <p>場地使用規定、收費標準與借用申請表。</p>
            </div>
            <a class="button-outline download-link" href="downloads/hotel-usage-rules.pdf" download="聖心學苑教學旅館使用管理辦法.pdf" aria-label="下載聖心學苑教學旅館使用管理辦法，PDF 檔">下載 PDF</a>
          </article>
        </div>
      </section>

      <section id="admin-panel" tabindex="-1" hidden>
        <div class="section-heading">
          <h2>後臺管理</h2>
          <p>管理訂房、公告與營運報表</p>
        </div>


        <div class="d-flex flex-wrap gap-2 justify-content-end mb-2">
          <button id="change-password" class="button-outline">變更密碼</button>
          <button id="reload" class="button-outline">更新資料</button>
        </div>
        <p role="status" id="admin-message"></p>
        <div class="nav nav-underline admin-tabs" role="tablist" aria-label="管理功能">
          <button
            type="button"
            class="nav-link active"
            id="admin-bookings-tab"
            data-bs-toggle="tab"
            data-bs-target="#admin-bookings-panel"
            role="tab"
            aria-controls="admin-bookings-panel"
            aria-selected="true">
            訂房管理
          </button>

          <button
            type="button"
            class="nav-link"
            id="admin-announcements-tab"
            data-bs-toggle="tab"
            data-bs-target="#admin-announcements-panel"
            role="tab"
            aria-controls="admin-announcements-panel"
            aria-selected="false">
            公告管理
          </button>

          <button
            type="button"
            class="nav-link"
            id="admin-reports-tab"
            data-bs-toggle="tab"
            data-bs-target="#admin-reports-panel"
            role="tab"
            aria-controls="admin-reports-panel"
            aria-selected="false">
            營運報表
          </button>
        </div>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="admin-bookings-panel" role="tabpanel" aria-labelledby="admin-bookings-tab" tabindex="0">

            <label for="filter" class="form-label">搜尋預約</label>
            <select id="desk-filter" class="form-select mb-2" aria-label="篩選預約狀態"><option value="">全部訂單</option><option>今日抵達</option><option>已入住</option><option>已退房</option><option>已預約</option><option>已取消</option><option>未到店</option></select>
            <input type="search" id="filter" class="form-control mb-3" placeholder="編號、姓名、電話、房型或狀態">
            <div class="table-responsive">
              <table class="table table-bordered align-middle text-nowrap admin-table">
                <caption class="caption-top">預約清單</caption>

                <thead>
                  <tr>
                    <th scope="col">預約編號</th>
                    <th scope="col">預約人</th>
                    <th scope="col">房型與間數</th>
                    <th scope="col">入住／退房</th>
                    <th scope="col">總房費</th>
                    <th scope="col">狀態</th>
                    <th scope="col">操作</th>
                  </tr>
                </thead>

                <tbody>
                </tbody>
              </table>
            </div>
          </div>

          <div class="tab-pane fade" id="admin-announcements-panel" role="tabpanel" aria-labelledby="admin-announcements-tab" tabindex="0">
            <div class="d-flex justify-content-end mb-3">

              <button class="button-primary" id="announcement-add">新增公告</button>
            </div>

            <div class="table-responsive">
              <table class="table table-bordered align-middle text-nowrap admin-table">
                <caption class="caption-top">公告清單</caption>

                <thead>
                  <tr>
                    <th scope="col">公告標題</th>
                    <th scope="col">促銷期間</th>
                    <th scope="col">操作</th>
                  </tr>
                </thead>

                <tbody>
                </tbody>
              </table>
            </div>
          </div>

          <div class="tab-pane fade" id="admin-reports-panel" role="tabpanel" aria-labelledby="admin-reports-tab" tabindex="0">
            <section id="reports">

              <form id="year-form" class="d-flex align-items-center gap-2 flex-wrap mb-3">
                <label for="year">報表年度</label>
                <input id="year" type="number" min="2000" max="2199" class="form-control w-auto" required>
                <button class="button-outline">查詢年度</button>
              </form>
              <p>依住宿日分月，1 間住 1 晚為 1 房晚。預訂含未來訂單，入住計至今日，營收只計已退房結帳的房費。取消訂單不列入。</p>
              <div class="row g-3 mb-3" id="totals"></div>
              <div class="nav nav-underline report-tabs" role="tablist" aria-label="營運報表分類">
                <button
                  type="button"
                  class="nav-link active"
                  id="monthly-report-tab"
                  data-bs-toggle="tab"
                  data-bs-target="#monthly-report-panel"
                  role="tab"
                  aria-controls="monthly-report-panel"
                  aria-selected="true">
                  每月營運
                </button>

                <button
                  type="button"
                  class="nav-link"
                  id="room-report-tab"
                  data-bs-toggle="tab"
                  data-bs-target="#room-report-panel"
                  role="tab"
                  aria-controls="room-report-panel"
                  aria-selected="false">
                  房型營運
                </button>
              </div>

              <div class="tab-content">
                <div class="tab-pane fade show active" id="monthly-report-panel" role="tabpanel" aria-labelledby="monthly-report-tab" tabindex="0">
                  <div class="table-responsive mt-4">
                    <table class="table table-bordered align-middle text-nowrap admin-table" id="monthly-report-table">
                      <caption class="caption-top">每月營運明細</caption>
                      <thead>
                        <tr>
                          <th scope="col">月份</th>
                          <th scope="col" class="text-end">預訂房晚</th>
                          <th scope="col" class="text-end">可售房晚數</th>
                          <th scope="col" class="text-end">預訂率</th>
                          <th scope="col" class="text-end">預估房費</th>
                          <th scope="col">入住房晚</th>
                          <th scope="col">入住率</th>
                          <th scope="col">結帳營收</th>
                        </tr>
                      </thead>
                      <tbody></tbody>
                      <tfoot></tfoot>
                    </table>
                  </div>
                </div>
                <div class="tab-pane fade" id="room-report-panel" role="tabpanel" aria-labelledby="room-report-tab" tabindex="0">
                  <div class="table-responsive">
                    <table class="table table-bordered align-middle text-nowrap admin-table" id="room-report-table">
                      <caption class="caption-top">房型營運明細</caption>
                      <thead>
                        <tr>
                          <th scope="col">房型</th>
                          <th scope="col" class="text-end">每晚房價</th>
                          <th scope="col" class="text-end">預訂房晚</th>
                          <th scope="col" class="text-end">可售房晚數</th>
                          <th scope="col" class="text-end">預訂率</th>
                          <th scope="col" class="text-end">預估房費</th>
                          <th scope="col">入住房晚</th>
                          <th scope="col">入住率</th>
                          <th scope="col">結帳營收</th>
                        </tr>
                      </thead>
                      <tbody></tbody>
                      <tfoot></tfoot>
                    </table>
                  </div>
                </div>
              </div>
            </section>
          </div>
        </div>
      </section>
    </main>

    <div class="modal fade" id="admin-login-modal" tabindex="-1" aria-labelledby="admin-login-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" id="admin-login-form">
          <div class="modal-header">
            <h2 class="modal-title fs-4" id="admin-login-title">管理者登入</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉登入視窗"></button>
          </div>

          <div class="modal-body">
            <p class="text-secondary small" id="admin-login-hint">請輸入 admin 和初次設定的網站管理密碼。</p>
            <div class="mb-3">
              <label for="admin-account" class="form-label">帳號</label>
              <input type="text" id="admin-account" name="admin-account" class="form-control" autocomplete="username" aria-describedby="admin-login-hint" required>
            </div>

            <div>
              <label for="admin-password" class="form-label">密碼</label>
              <input type="password" id="admin-password" name="admin-password" class="form-control" autocomplete="current-password" aria-describedby="admin-login-hint" required>
            </div>

            <p class="text-danger small mt-3 mb-0" id="admin-login-error" role="alert" hidden>帳號或密碼錯誤，請重新輸入。</p>
          </div>

          <div class="modal-footer">
            <button type="button" class="button-outline" data-bs-dismiss="modal">
              取消
            </button>

            <button type="submit" class="button-primary" id="admin-submit">
              登入
            </button>
          </div>
        </form>
      </div>
    </div>

    <dialog id="popup" aria-labelledby="popup-title">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <h2 class="fs-4 mb-3" id="popup-title"></h2>
        <button class="btn-close" type="button" id="close-popup" aria-label="關閉視窗"></button>
      </div>
      <form id="popup-form" method="post">
        <div id="popup-content"></div>
        <p class="text-danger mt-3" role="alert" id="popup-error"></p>
        <div class="booking-actions">
          <button type="button" id="dismiss" class="button-outline">關閉</button>
          <button type="submit" id="apply" class="button-primary"></button>
        </div>
      </form>
    </dialog>
    <script src="js/bootstrap.bundle.min.js"></script>
  </body>
</html>
