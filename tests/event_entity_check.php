<?php
declare(strict_types=1);
// Chạy bằng terminal:  php tests/event_entity_check.php
// Thử entity Event mà KHÔNG cần web server hay database.

require __DIR__ . '/../app/models/Event.php';

$start = new DateTimeImmutable('+10 days');
$e = new Event('Giải bóng đá khoa CNTT', 'Giải giao hữu giữa các lớp trong khoa.', 'sport', 'Sân bóng KTX', $start, 40, 50000, 2, null, 12);
echo "1) Tạo OK: {$e->title()} · {$e->categoryLabel()} · còn {$e->seatsLeft()}/{$e->capacity()} chỗ · hết chỗ? " . var_export($e->isFull(), true) . "\n";

foreach ([['setPrice', -5], ['setCapacity', 0], ['setCapacity', 5], ['setCategory', 'hack']] as [$method, $value]) {
    try {
        $e->$method($value);
        echo "   $method(" . var_export($value, true) . ") → chấp nhận (SAI!)\n";
    } catch (InvalidArgumentException $ex) {
        echo "2) $method(" . var_export($value, true) . ") bị chặn: {$ex->getMessage()}\n";
    }
}
echo "   Giá vẫn là {$e->price()} đ, sức chứa vẫn là {$e->capacity()}\n";

try {
    $e->price = 0;                                   // gán thẳng property private
} catch (Error $ex) {
    echo "3) \$e->price = 0 → " . $ex->getMessage() . "\n";
}

$full = new Event('Workshop Git', 'Thực hành branch và pull request.', 'academic', 'Phòng Lab 3', $start, 2, 20000, 5, null, 2);
echo "4) Sức chứa 2, đã có 2 người → seatsLeft = {$full->seatsLeft()}, isFull = " . var_export($full->isFull(), true) . "\n";
$past = new Event('Talkshow IT', 'Gặp gỡ cựu sinh viên các công ty phần mềm.', 'academic', 'Hội trường B', new DateTimeImmutable('-2 days'), 100, 0);
echo "5) Sự kiện cách đây 2 ngày → hasStarted = " . var_export($past->hasStarted(), true) . "\n";

[$bad, $errors] = Event::fromInput([
    'title' => 'A', 'description' => 'ngắn', 'category' => 'x', 'location' => '',
    'start_at' => date('Y-m-d\TH:i', strtotime('-1 day')), 'capacity' => '0', 'price' => '-5',
]);
echo "6) fromInput dữ liệu sai → object = " . var_export($bad, true) . ", lỗi:\n";
foreach ($errors as $field => $msg) {
    echo "   - $field: $msg\n";
}
[$small, $errors] = Event::fromInput([
    'title' => 'Workshop Git & GitHub', 'description' => 'Thực hành branch và pull request.', 'category' => 'academic',
    'location' => 'Phòng Lab 3', 'start_at' => date('Y-m-d\TH:i', strtotime('+3 days')), 'capacity' => '1', 'price' => '20000',
], 5, null, 2);
echo "7) Giảm capacity xuống 1 khi đã có 2 người → " . ($errors['capacity'] ?? 'không lỗi (SAI!)') . "\n";
