<?php
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit;
}

ini_set('display_errors', '0');
date_default_timezone_set('Asia/Taipei');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

// 只供本機課堂展示。拒絕遠端來源及跨站寫入。
$host = $_SERVER['HTTP_HOST'] ?? '';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    || !preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/iD', $host)
    || ($origin !== '' && $origin !== $scheme . '://' . $host)) {
    http_response_code(403);
    exit('僅限本機同站操作。');
}

function connectDB(bool $selectDatabase = true): PDO
{
    $socket = '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock';
    $config = [
        'host' => '127.0.0.1', 'port' => 3306,
        'socket' => file_exists($socket) ? $socket : '',
        'user' => 'root', 'password' => ''
    ];
    if (is_file(__DIR__ . '/config.local.php')) {
        $config = array_replace($config, require __DIR__ . '/config.local.php');
    }
    $target = $config['socket'] !== '' ? 'unix_socket=' . $config['socket']
        : 'host=' . $config['host'] . ';port=' . (int)$config['port'];
    $dsn = 'mysql:' . $target . ';charset=utf8mb4' . ($selectDatabase ? ';dbname=fju_hotel' : '');
    $pdo = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
    return $pdo;
}

function sql(PDO $db, string $query, array $params = []): PDOStatement
{
    $statement = $db->prepare($query);
    $statement->execute($params);
    return $statement;
}

function validAdminPassword(mixed $pass): bool
{
    return is_string($pass) && strlen($pass) <= 72 && preg_match('/^.{10,72}$/usD', $pass)
        && !str_contains($pass, "\0") && trim($pass) !== '';
}

function hasAdmin(PDO $db): bool
{
    return (bool)$db->query("SELECT 1 FROM admins WHERE account='admin'")->fetchColumn();
}

function atomic(PDO $db, callable $work)
{
    $db->beginTransaction();
    try {
        $result = $work();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
