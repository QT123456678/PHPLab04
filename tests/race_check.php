<?php
declare(strict_types=1);
// Chạy: php tests/race_check.php [số_người=8]
// Mô phỏng N sinh viên bấm "Đăng ký" cùng lúc vào sự kiện chỉ còn 1 chỗ (mục 2.4).
//  - safe : RegistrationModel::register()  (transaction + SELECT ... FOR UPDATE)
//  - naive: đếm chỗ rồi INSERT, KHÔNG khoá, có usleep(200ms) giữa 2 bước để làm lộ race condition
define('BASE_PATH', dirname(__DIR__));
require __DIR__ . '/../app/core/helpers.php';
spl_autoload_register(function (string $c): void {
    foreach (['core', 'models', 'services/tickets', 'controllers'] as $d) {
        $f = __DIR__ . "/../app/$d/$c.php";
        if (is_file($f)) { require $f; return; }
    }
});

if (($argv[1] ?? '') === 'child') {                  // tiến trình con: 1 sinh viên
    [, , $mode, $eventId, $userId] = $argv;
    usleep(random_int(0, 20000));
    try {
        if ($mode === 'safe') {
            (new RegistrationModel())->register((int)$eventId, (int)$userId, new StandardPricing());
        } else {
            $db = Database::connection();
            $n = (int)$db->query("SELECT COUNT(*) FROM registrations WHERE event_id=$eventId")->fetchColumn();
            if ($n >= 1) throw new DomainException('hết chỗ');
            usleep(200000);                          // khoảng trống giữa "kiểm tra" và "ghi"
            $db->prepare("INSERT INTO registrations (event_id,user_id,pricing,price_paid) VALUES (?,?,'standard',0)")
               ->execute([$eventId, $userId]);
        }
        echo "OK\n";
    } catch (DomainException $e) { echo "TỪ CHỐI: {$e->getMessage()}\n"; }
    exit;
}

$n  = (int)($argv[1] ?? 8);
$db = Database::connection();
foreach (['safe', 'naive'] as $mode) {
    $db->exec("DELETE FROM events WHERE title='RACE-$mode'");
    $db->prepare("INSERT INTO events (title,description,category,location,start_at,capacity,price) VALUES (?,?,?,?,?,?,?)")
       ->execute(["RACE-$mode", 'Sự kiện thử đua chỗ', 'sport', 'Lab', date('Y-m-d H:i:s', time() + 86400 * 5), 1, 0]);
    $eid = (int)$db->lastInsertId();
    $procs = [];
    for ($i = 0; $i < $n; $i++) {
        $uid = 100 + $i;
        $db->exec("INSERT IGNORE INTO users (id,username,password_hash,full_name,email,role) VALUES ($uid,'race$uid','x','Race $uid','race$uid@x.vn','student')");
        $procs[] = proc_open([PHP_BINARY, __FILE__, 'child', $mode, (string)$eid, (string)$uid], [1 => ['pipe', 'w']], $pipes);
        $procs[$i] = [$procs[$i], $pipes];
    }
    $ok = 0; $no = 0;
    foreach ($procs as [$p, $pipes]) {
        $out = trim(stream_get_contents($pipes[1])); proc_close($p);
        str_starts_with($out, 'OK') ? $ok++ : $no++;
    }
    $rows = (int)$db->query("SELECT COUNT(*) FROM registrations WHERE event_id=$eid")->fetchColumn();
    printf("%-5s: %d tiến trình · %d được nhận · %d bị từ chối · DB có %d dòng đăng ký cho sự kiện chỉ có 1 chỗ → %s\n",
        $mode, $n, $ok, $no, $rows, $rows <= 1 ? 'ĐÚNG' : 'SAI (bán lố chỗ)');
    $db->exec("DELETE FROM registrations WHERE event_id=$eid");
    $db->exec("DELETE FROM events WHERE id=$eid");
}
$db->exec("DELETE FROM registrations WHERE user_id>=100");
$db->exec("DELETE FROM users WHERE id>=100");
