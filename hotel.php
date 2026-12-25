<?php
declare(strict_types=1);

class HotelError extends RuntimeException {}

function ensure($ok, string $message, int $status = 400): void
{
    if (!$ok) {
        throw new HotelError($message, $status);
    }
}

function field($value, int $limit, string $label, bool $optional = false): string
{
    ensure(is_string($value) && ($optional || trim($value) !== '')
        && preg_match('/^.{0,' . $limit . '}$/usD', $value), "請確認{$label}，最多 {$limit} 字。");
    return trim($value);
}

function validDay($value): string
{
    ensure(is_string($value) && preg_match('/^2[01]\d{2}-\d{2}-\d{2}$/D', $value)
        && checkdate((int)substr($value, 5, 2), (int)substr($value, 8), (int)$value), '請輸入有效日期。');
    return $value;
}

function phone($value): string
{
    $digits = preg_replace('/[\s()-]/u', '', field($value, 30, '電話'));
    ensure(preg_match('/^\+?\d{8,15}$/D', $digits), '電話須包含 8 至 15 位數字。');
    return $digits;
}

function rooms(PDO $db): array
{
    return $db->query('SELECT id, name, price, capacity, stock FROM rooms ORDER BY positionNo')->fetchAll();
}

function notices(PDO $db): array
{
    return $db->query('SELECT * FROM announcements ORDER BY published DESC, id DESC')->fetchAll();
}

function availability(PDO $db, array $data, string $exclude = ''): array
{
    $arrival = validDay($data['arrival'] ?? null);
    $departure = validDay($data['departure'] ?? null);
    $length = (int)((strtotime($departure) - strtotime($arrival)) / 86400);
    ensure($arrival >= date('Y-m-d'), '入住日期不可早於今天。');
    ensure($length >= 1 && $length <= 30, '退房須晚於入住，單次可預約 1 至 30 晚。');
    ensure(in_array($data['guests'] ?? null, [1, 2], true), '請選擇 1 或 2 位住客。');

    // 每種房型以最滿的那一晚計算剩餘房數。修改時先排除同一筆預約。
    $peaks = sql($db, 'SELECT room, MAX(usedRooms) AS peak FROM (
        SELECT b.room, n.`day`, COUNT(*) AS usedRooms FROM nights n JOIN bookings b USING(code)
        WHERE n.`day` >= ? AND n.`day` < ? AND n.code <> ? GROUP BY b.room, n.`day`
        ) AS daily GROUP BY room', [$arrival, $departure, $exclude])->fetchAll(PDO::FETCH_KEY_PAIR);
    $result = [];
    foreach (rooms($db) as $room) {
        $rate = $length >= 15 ? (int)round($room['price'] * .9) : $room['price'];
        $result[] = $room + [
            'remaining' => $room['stock'] - ($peaks[$room['id']] ?? 0),
            'length' => $length, 'rate' => $rate, 'total' => $length * $rate
        ];
    }
    return $result;
}

const BOOKING_QUERY = 'SELECT b.*, r.name AS roomName, DATEDIFF(departure,arrival) AS `length`
    FROM bookings b JOIN rooms r ON b.room=r.id';

function details(array $row): array
{
    unset($row['requestId']);
    $now = date('Y-m-d');
    $row['status'] = match (true) {
        $row['cancelledAt'] !== null => '已取消',
        $row['departure'] <= $now => '已結束',
        $row['arrival'] < $now => '住宿期間',
        default => '已預約'
    };
    $row['canCancel'] = !$row['cancelledAt'] && $row['arrival'] > $now;
    $row['canManage'] = !$row['cancelledAt'] && $row['arrival'] >= $now;
    $row['total'] = $row['length'] * $row['rate'];
    return $row;
}

function lookup(PDO $db, array $data, bool $admin = false): array
{
    $code = strtoupper(field($data['code'] ?? null, 32, '預約編號'));
    $row = sql($db, BOOKING_QUERY . ' WHERE b.code=?', [$code])->fetch();
    ensure($row && ($admin || $row['phone'] === phone($data['phone'] ?? null)), '查無預約，請確認編號及電話。', 404);
    return details($row);
}

function checkVersion($row, array $data): void
{
    ensure($row && $row['version'] === ($data['version'] ?? null), '資料已變動，請重新查詢或更新列表。', 409);
}

function saveBooking(PDO $db, array $data, bool $edit = false): array
{
    $fields = [
        'room' => field($data['room'] ?? null, 32, '房型'),
        'arrival' => validDay($data['arrival'] ?? null),
        'departure' => validDay($data['departure'] ?? null),
        'guests' => $data['guests'] ?? null,
        'name' => field($data['name'] ?? null, 80, '姓名'),
        'phone' => phone($data['phone'] ?? null),
        'email' => field($data['email'] ?? null, 254, '電子信箱'),
        'identity' => $data['identity'] ?? null,
        'note' => field($data['note'] ?? '', 500, '備註', true)
    ];
    ensure(filter_var($fields['email'], FILTER_VALIDATE_EMAIL), '請確認電子信箱。');
    ensure(in_array($fields['identity'], ['invited-guest','parent','alumni','event-participant'], true), '請選擇住宿身分。');

    return atomic($db, function () use ($db, $fields, $data, $edit) {
        // 先鎖房型再讀庫存。所有訂單寫入使用相同順序，避免兩位住客搶到最後一間。
        $db->query('SELECT id FROM rooms ORDER BY id FOR UPDATE')->fetchAll();
        if ($edit) {
            $current = lookup($db, $data, true);
            checkVersion($current, $data);
            ensure($current['canManage'], '已取消或已過入住日，無法修改。', 409);
            $code = $current['code'];
        } else {
            $request = $data['requestId'] ?? null;
            ensure(is_string($request) && preg_match('/^[a-f0-9-]{36}$/D', $request), '請重新選房。');
            $prior = sql($db, BOOKING_QUERY . ' WHERE b.requestId=?', [$request])->fetch();
            if ($prior) {
                foreach ($fields as $key => $value) {
                    ensure(!$prior['cancelledAt'] && $prior[$key] === $value, '此預約已處理，請重新查詢。', 409);
                }
                return details($prior);
            }
            $code = 'FJ' . strtoupper(bin2hex(random_bytes(8)));
        }
        $available = array_column(availability($db, $fields, $edit ? $code : ''), null, 'id');
        $room = $available[$fields['room']] ?? null;
        ensure($room && $fields['guests'] <= $room['capacity'], '房型或入住人數不符。');
        ensure($room['remaining'] > 0, '這段期間已客滿，請返回選房並更換日期或房型。', 409);
        $params = array_merge(array_values($fields), [$room['rate'], $code]);
        if ($edit) {
            sql($db, 'UPDATE bookings SET room=?,arrival=?,departure=?,guests=?,name=?,phone=?,email=?,
                `identity`=?,note=?,rate=?,version=version+1 WHERE code=?', $params);
            sql($db, 'DELETE FROM nights WHERE code=?', [$code]);
        } else {
            $params[] = $request;
            sql($db, 'INSERT INTO bookings(room,arrival,departure,guests,name,phone,email,`identity`,note,rate,code,requestId)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        $insert = $db->prepare('INSERT INTO nights(code,`day`) VALUES(?,?)');
        $day = new DateTimeImmutable($fields['arrival']);
        for ($i = 0; $i < $room['length']; $i++) {
            $insert->execute([$code, $day->format('Y-m-d')]);
            $day = $day->modify('+1 day');
        }
        return lookup($db, ['code' => $code], true);
    });
}

function cancelBooking(PDO $db, array $data, bool $admin = false): array
{
    return atomic($db, function () use ($db, $data, $admin) {
        $db->query('SELECT id FROM rooms ORDER BY id FOR UPDATE')->fetchAll();
        $row = lookup($db, $data, $admin);
        checkVersion($row, $data);
        ensure($admin ? $row['canManage'] : $row['canCancel'], '此預約不可取消，入住當天請聯絡管理者。', 409);
        sql($db, 'UPDATE bookings SET cancelledAt=NOW(),version=version+1 WHERE code=?', [$row['code']]);
        sql($db, 'DELETE FROM nights WHERE code=?', [$row['code']]);
        return lookup($db, $row, true);
    });
}

function changeNotice(PDO $db, array $data, bool $remove = false): array
{
    return atomic($db, function () use ($db, $data, $remove) {
        $id = $data['id'] ?? null;
        if ($remove || $id !== null) {
            ensure(is_int($id) && $id > 0, '公告編號錯誤。');
            checkVersion(sql($db, 'SELECT version FROM announcements WHERE id=? FOR UPDATE', [$id])->fetch(), $data);
        }
        if ($remove) {
            sql($db, 'DELETE FROM announcements WHERE id=?', [$id]);
        } else {
            $fields = [field($data['title'] ?? null, 80, '標題'), validDay($data['start'] ?? null),
                validDay($data['end'] ?? null), field($data['content'] ?? null, 3000, '內容')];
            ensure($fields[1] <= $fields[2], '活動結束日不可早於開始日。');
            if ($id) {
                $fields[] = $id;
                sql($db, 'UPDATE announcements SET title=?,`start`=?,`end`=?,content=?,version=version+1 WHERE id=?', $fields);
            } else {
                sql($db, 'INSERT INTO announcements(title,`start`,`end`,content,published) VALUES(?,?,?,?,CURDATE())', $fields);
            }
        }
        return notices($db);
    });
}

function totals(array $records, int $capacity): array
{
    $sold = (int)array_sum(array_column($records, 'sold'));
    return ['sold' => $sold, 'available' => $capacity,
        'revenue' => (int)array_sum(array_column($records, 'revenue')),
        'occupancy' => number_format(100 * $sold / max(1, $capacity), 1) . '%'];
}

function report(PDO $db, $year): array
{
    ensure(is_int($year) && $year >= 2000 && $year <= 2199, '請選擇有效年度。');
    $records = sql($db, 'SELECT room, MONTH(n.`day`) AS monthNo, COUNT(*) AS sold, SUM(rate) AS revenue
        FROM nights n JOIN bookings b USING(code) WHERE n.`day` >= ? AND n.`day` < ?
        GROUP BY room, MONTH(n.`day`)', ["$year-01-01", ($year + 1) . '-01-01'])->fetchAll();
    $rooms = rooms($db);
    $count = array_sum(array_column($rooms, 'stock'));
    $days = 0;
    $months = $types = [];
    for ($m = 1; $m <= 12; $m++) {
        $length = (int)date('t', strtotime("$year-$m-01"));
        $days += $length;
        $months[] = totals(array_filter($records, fn($r) => (int)$r['monthNo'] === $m), $length * $count);
    }
    foreach ($rooms as $room) {
        $types[] = $room + totals(array_filter($records, fn($r) => $r['room'] === $room['id']), $days * $room['stock']);
    }
    $total = totals($records, $days * $count);
    return compact('year', 'total', 'months', 'types');
}
