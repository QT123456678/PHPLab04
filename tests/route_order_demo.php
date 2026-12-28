<?php
declare(strict_types=1);
// Chạy: php tests/route_order_demo.php   — minh hoạ mục 2.1 (thứ tự khai báo route)
define('BASE_PATH', dirname(__DIR__));
const BASE_URL = '';
require BASE_PATH . '/app/core/Router.php';
function abort(int $code, string $msg = ''): void { echo "   → HTTP $code: $msg\n"; }
final class DemoController {
    public function show(string $id): void   { echo "   → show('$id')  ← controller tìm sự kiện id='$id'" . (ctype_digit($id) ? "\n" : " → không có → 404 \"Sự kiện không tồn tại\"\n"); }
    public function create(): void           { echo "   → create()  ← hiện form tạo sự kiện\n"; }
}
echo "A) SAI — khai báo /events/{id} TRƯỚC /events/create\n";
$bad = new Router();
$bad->get('/events/{id}',    [DemoController::class, 'show']);
$bad->get('/events/create',  [DemoController::class, 'create']);
echo " GET /events/create\n"; $bad->dispatch('GET', '/events/create');
echo "\nB) ĐÚNG (cách 1) — route cụ thể đứng trước\n";
$ok = new Router();
$ok->get('/events/create',  [DemoController::class, 'create']);
$ok->get('/events/{id}',    [DemoController::class, 'show']);
echo " GET /events/create\n"; $ok->dispatch('GET', '/events/create');
echo " GET /events/7\n";      $ok->dispatch('GET', '/events/7');
echo "\nC) Cách 2 (chỉ minh hoạ regex, KHÔNG áp dụng vào Router của bài): {id} chỉ nhận chữ số\n";
foreach (['/events/create', '/events/7', '/events/abc'] as $p) {
    printf("   %-16s với '#^/events/(\\d+)$#' → %s\n", $p, preg_match('#^/events/(\d+)$#', $p) ? 'khớp' : 'không khớp');
}
