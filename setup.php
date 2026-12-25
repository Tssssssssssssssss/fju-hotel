<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';

session_name('FJUSetup');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$ready = false;
$message = '';
try {
    $db = connectDB(false);
    $schema = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='fju_hotel'")->fetchColumn();
    $installed = $db->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema='fju_hotel' AND table_name='installation'")->fetchColumn();
    if ($schema && !$installed) {
        throw new RuntimeException('已有同名資料庫，請先在 phpMyAdmin 核對內容。為保留原資料，系統未修改它。');
    }
    if ($installed) {
        $db->exec('USE fju_hotel');
        if (hasAdmin($db)) {
            header('Location: index.php');
            exit;
        }
    }
    $ready = true;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $pass = $_POST['password'] ?? null;
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            $message = '請重新載入設定頁。';
        } elseif (!is_string($pass) || !preg_match('/^.{10,72}$/usD', $pass) || strlen($pass) > 72
            || str_contains($pass, "\0") || trim($pass) === '') {
            $message = '請設定至少 10 個字、最多 72 位元組的管理密碼。';
        } elseif ($pass !== ($_POST['confirm'] ?? null)) {
            $message = '兩次輸入的密碼不同。';
        } else {
            if (!$installed || !$db->query('SELECT 1 FROM installation WHERE id=1')->fetchColumn()) {
                // 安裝程式與 phpMyAdmin 共用這份固定的結構檔。
                $script = file_get_contents(__DIR__ . '/fju_hotel.sql');
                foreach (preg_split('/;\s*(?:\r?\n|$)/', $script) as $statement) {
                    if (trim($statement) !== '') {
                        $db->exec($statement);
                    }
                }
            }
            sql($db, "INSERT INTO admins(account,passwordHash) VALUES('admin',?)", [password_hash($pass, PASSWORD_DEFAULT)]);
            session_destroy();
            header('Location: index.php', true, 303);
            exit;
        }
    }
} catch (Throwable $error) {
    $ready = false;
    $message = $error instanceof PDOException
        ? '無法連線或建立資料表。請確認 XAMPP 的 MySQL 正在執行，並檢查資料庫密碼與連接埠。錯誤代碼 ' . ($error->errorInfo[1] ?? $error->getCode())
        : ($error instanceof RuntimeException ? $error->getMessage() : '請確認已啟用 PHP 8 和 PDO MySQL，並保留完整專案檔案。');
}
?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>初次設定｜聖心學苑教學旅館</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="style.css">
</head>
<body class="bg-light">
  <main class="container py-5" style="max-width: 590px">
    <div class="announcement-card">
      <p class="hero-label">聖心學苑教學旅館</p>
      <h1 class="fs-3 mb-3">初次設定</h1>
      <?php if ($message !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($ready): ?>
        <p>網站將使用本機資料庫 <strong>fju_hotel</strong>。完成設定後可在 phpMyAdmin 查看訂房資料。</p>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
          <p class="summary">網站管理帳號為 <strong>admin</strong>。請另外設定網站密碼，避免使用資料庫密碼。</p>
          <label for="password" class="form-label">管理密碼（至少 10 個字）</label>
          <input id="password" class="form-control mb-3" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
          <label for="confirm" class="form-label">再次輸入密碼</label>
          <input id="confirm" class="form-control mb-4" name="confirm" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
          <button class="button-primary w-100" id="install">完成設定並進入網站</button>
        </form>
      <?php else: ?>
        <a class="button-outline text-center" href="setup.php">重新檢查連線</a>
      <?php endif; ?>
    </div>
  </main>
</body>
</html>
