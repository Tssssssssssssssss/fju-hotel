<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/hotel.php';
header('Content-Type: application/json; charset=utf-8');

function cookieToken(string $token, int $expires): void
{
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    setcookie('FJUHotel', $token, [
        'expires' => $expires, 'path' => $path, 'httponly' => true, 'samesite' => 'Strict',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    ]);
}

function login(PDO $db, array $data, string $old): array
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + 7200;
    $ok = atomic($db, function () use ($db, $data, $old, $token, $expires) {
        $user = $db->query("SELECT * FROM admins WHERE account='admin' FOR UPDATE")->fetch();
        ensure($user, '請先完成網站初次設定。', 503);
        $recent = time() - $user['lastFailure'] < 60 ? $user['attempts'] : 0;
        ensure($recent < 6, '登入失敗多次，請一分鐘後再試。', 429);
        $password = $data['password'] ?? null;
        if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
            || !password_verify($password, $user['passwordHash']) || ($data['account'] ?? '') !== $user['account']) {
            sql($db, 'UPDATE admins SET attempts=?,lastFailure=? WHERE account=?', [$recent + 1, time(), $user['account']]);
            return false;
        }
        sql($db, 'UPDATE admins SET attempts=0,lastFailure=0 WHERE account=?', [$user['account']]);
        sql($db, 'DELETE FROM sessions WHERE expires<=? OR digest=?', [time(), $old]);
        sql($db, 'INSERT INTO sessions(digest,account,expires) VALUES(?,?,?)',
            [hash('sha256', $token), $user['account'], $expires]);
        return true;
    });
    ensure($ok, '帳號或密碼錯誤，請重新輸入。', 401);
    cookieToken($token, $expires);
    return ['expires' => $expires * 1000];
}

function changePassword(PDO $db, array $data, string $key): array
{
    $next = $data['newPassword'] ?? null;
    ensure(validAdminPassword($next), '新密碼至少 10 個字，最多 72 位元組。');
    $current = $data['currentPassword'] ?? null;
    ensure(is_string($current) && strlen($current) <= 72 && !str_contains($current, "\0"), '請輸入目前密碼。');
    atomic($db, function () use ($db, $current, $next, $key) {
        $hash = $db->query("SELECT passwordHash FROM admins WHERE account='admin' FOR UPDATE")->fetchColumn();
        // 等待帳號鎖定期間，其他分頁可能已經變更密碼或登出。
        ensure(sql($db, "SELECT 1 FROM sessions WHERE digest=? AND account='admin' AND expires>? FOR UPDATE",
            [$key, time()])->fetchColumn(), '請重新登入管理後臺。', 401);
        ensure(password_verify($current, $hash), '目前密碼錯誤。');
        ensure($current !== $next, '請使用不同的新密碼。');
        sql($db, "UPDATE admins SET passwordHash=?, attempts=0, lastFailure=0 WHERE account='admin'",
            [password_hash($next, PASSWORD_DEFAULT)]);
        $db->exec("DELETE FROM sessions WHERE account='admin'");
    });
    cookieToken('', 1);
    return ['ok' => true];
}

function handle(): array
{
    ensure($_SERVER['REQUEST_METHOD'] === 'POST', '請使用 POST。', 405);
    ensure(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0] === 'application/json', '請使用 JSON。', 415);
    $body = file_get_contents('php://input', false, null, 0, 16385);
    ensure(strlen($body) <= 16384, '資料過長。', 413);
    $data = json_decode($body, true, 32);
    ensure(is_array($data) && str_starts_with(ltrim($body), '{'), '資料格式錯誤。');
    $action = $_GET['action'] ?? '';
    ensure(is_string($action), '功能錯誤。');
    $db = connectDB();
    ensure(hasAdmin($db), '請先完成網站初次設定。', 503);
    $token = $_COOKIE['FJUHotel'] ?? '';
    $key = hash('sha256', is_string($token) ? $token : '');
    $expiry = sql($db, 'SELECT expires FROM sessions WHERE digest=? AND expires>?', [$key, time()])->fetchColumn();
    if (str_starts_with($action, 'admin/')) {
        ensure($expiry, '請重新登入管理後臺。', 401);
    }
    switch ($action) {
        case 'home':
            return ['today' => date('Y-m-d'), 'rooms' => rooms($db), 'notices' => notices($db),
                'expires' => $expiry ? $expiry * 1000 : null];
        case 'availability': return availability($db, $data);
        case 'book': return saveBooking($db, $data);
        case 'lookup': return lookup($db, $data);
        case 'cancel': return cancelBooking($db, $data);
        case 'login': return login($db, $data, $key);
        case 'logout':
            sql($db, 'DELETE FROM sessions WHERE digest=?', [$key]);
            cookieToken('', 1);
            return ['ok' => true];
        case 'admin/dashboard':
            return atomic($db, fn() => [
                'bookings' => array_map('details', $db->query(BOOKING_QUERY . ' ORDER BY b.createdAt DESC,b.code')->fetchAll()),
                'notices' => notices($db),
                'report' => report($db, $data['year'] ?? null)
            ]);
        case 'admin/password': return changePassword($db, $data, $key);
        case 'admin/checkin': return reception($db, $data, false);
        case 'admin/checkout': return reception($db, $data, true);
        case 'admin/edit': return saveBooking($db, $data, true);
        case 'admin/cancel': return cancelBooking($db, $data, true);
        case 'admin/notice': return changeNotice($db, $data);
        case 'admin/delete': return changeNotice($db, $data, true);
        default: throw new HotelError('無此功能。', 404);
    }
}

try {
    $result = handle();
} catch (HotelError $e) {
    http_response_code($e->getCode());
    $result = ['error' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('FJU hotel ' . get_class($e) . ' ' . $e->getCode() . ' line ' . $e->getLine());
    http_response_code(500);
    $result = ['error' => '伺服器無法處理，請確認資料庫連線及資料表。'];
}
echo json_encode($result, JSON_UNESCAPED_UNICODE);
