<?php
declare(strict_types=1);
// Chạy bằng terminal:  php tests/ticket_pricing_check.php
// Thử từng class TicketPricing bằng các sự kiện dựng sẵn, không cần web hay database.

require __DIR__ . '/../app/models/Event.php';
foreach (['TicketPricing', 'StandardPricing', 'EarlyBirdPricing', 'GroupPricing', 'Tickets'] as $c) {
    require __DIR__ . "/../app/services/tickets/$c.php";
}

function ev(string $name, int $days, int $capacity, int $price): Event
{
    return new Event($name, 'Mô tả sự kiện để thử vé.', 'academic', 'Hội trường A', new DateTimeImmutable("+$days days +1 hour"), $capacity, $price);
}

$cases = [
    ev('Còn 30 ngày, 100.000 đ, 60 chỗ', 30, 60, 100000),
    ev('Còn 3 ngày, 30.000 đ, 150 chỗ',   3, 150, 30000),
    ev('Còn 30 ngày, miễn phí',          30, 200, 0),
    ev('Còn 30 ngày, 20.000 đ, 2 chỗ',   30, 2, 20000),
    ev('Đúng 7 ngày + 1 giờ, 50.000 đ',   7, 40, 50000),
];
foreach ($cases as $event) {
    echo '== ' . $event->title() . "\n";
    foreach (Tickets::all() as $code => $t) {
        $ok = $t->isAvailable($event);
        printf("   %-9s %s %-10s %s\n", $code, mb_str_pad($t->label(), 20), $ok ? 'dùng được' : 'KHÔNG', $ok ? number_format($t->price($event), 0, ',', '.') . ' đ' : '');
    }
    echo '   → availableFor() trả về: ' . implode(', ', array_keys(Tickets::availableFor($event))) . "\n";
}
