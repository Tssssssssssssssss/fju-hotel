<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    http_response_code(403);
    exit('請直接開啟本機網站。');
}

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
    if (!$installed || !$db->query('SELECT 1 FROM installation WHERE id=1')->fetchColumn()) {
        $script = file_get_contents(__DIR__ . '/fju_hotel.sql');
        if ($script === false) {
            throw new RuntimeException('找不到資料庫結構檔，請確認已完整解壓縮網站。');
        }
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $script) as $statement) {
            if (trim($statement) !== '') {
                $db->exec($statement);
            }
        }
    }
    // 本機課堂展示用的初始帳號，重開設定頁時不可蓋掉已修改的密碼。
    sql($db, "INSERT INTO admins(account,passwordHash) VALUES('admin',?)
        ON DUPLICATE KEY UPDATE account=account", [password_hash('1234', PASSWORD_DEFAULT)]);
    header('Location: index.php', true, 303);
    exit;
} catch (Throwable $error) {
    http_response_code(503);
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
      <div class="alert alert-danger" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
      <a class="button-outline text-center" href="setup.php">重新檢查連線</a>
    </div>
  </main>
</body>
</html>
