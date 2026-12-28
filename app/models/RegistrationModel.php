<?php
declare(strict_types=1);

final class RegistrationModel extends Model
{
    protected static string $table = 'registrations';

    /**
     * Đăng ký trong MỘT transaction. Khoá dòng sự kiện (FOR UPDATE) để hai người
     * bấm cùng lúc không thể cùng lấy chỗ cuối cùng.
     * @throws DomainException thông báo nghiệp vụ cho người dùng
     */
    public function register(int $eventId, int $userId, TicketPricing $pricing): int
    {
        $this->db->beginTransaction();
        try {
            // 1) Khoá dòng sự kiện: request thứ hai cùng sự kiện phải CHỜ ở đây đến khi request thứ nhất commit.
            $stmt = $this->db->prepare('SELECT * FROM events WHERE id = ? FOR UPDATE');
            $stmt->execute([$eventId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new DomainException('Sự kiện không tồn tại.');
            }
            // 2) Đếm SAU khi đã giữ khoá nên thấy cả những lượt đã commit của request trước.
            $row['registered'] = $this->countFor($eventId);
            $event = Event::fromRow($row);

            // 3) Các quy tắc nghiệp vụ G01 — mỗi vi phạm là một DomainException.
            if ($event->hasStarted()) {
                throw new DomainException('Sự kiện đã diễn ra, không thể đăng ký.');
            }
            if ($event->isFull()) {
                throw new DomainException('Sự kiện đã hết chỗ.');
            }
            if ($this->findFor($eventId, $userId) !== null) {
                throw new DomainException('Bạn đã đăng ký sự kiện này rồi.');
            }
            if (!$pricing->isAvailable($event)) {        // kiểm ở SERVER: sửa HTML để chọn vé không áp dụng vẫn bị chặn
                throw new DomainException('Loại vé "' . $pricing->label() . '" không áp dụng cho sự kiện này.');
            }

            // 4) G02: giá do class vé tính NGAY LÚC NÀY và được lưu lại (price_paid), không tính lại về sau.
            $insert = $this->db->prepare(
                'INSERT INTO registrations (event_id, user_id, pricing, price_paid) VALUES (?, ?, ?, ?)'
            );
            $insert->execute([$eventId, $userId, $pricing->code(), $pricing->price($event)]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (PDOException $ex) {
            $this->db->rollBack();
            if ($ex->getCode() === '23000') {            // UNIQUE(event_id, user_id): lưới an toàn cuối cùng
                throw new DomainException('Bạn đã đăng ký sự kiện này rồi.', 0, $ex);
            }
            throw $ex;
        } catch (Throwable $ex) {
            $this->db->rollBack();
            throw $ex;
        }
    }

    /** Lượt đăng ký kèm thông tin sự kiện. */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, e.title, e.start_at FROM registrations r JOIN events e ON e.id = r.event_id WHERE r.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function listFor(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, e.title, e.start_at, e.location FROM registrations r
             JOIN events e ON e.id = r.event_id WHERE r.user_id = ? ORDER BY e.start_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Sự kiện này user đã đăng ký chưa? Trả về dòng đăng ký hoặc null. */
    public function findFor(int $eventId, int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM registrations WHERE event_id = ? AND user_id = ?');
        $stmt->execute([$eventId, $userId]);
        return $stmt->fetch() ?: null;
    }

    public function countFor(int $eventId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = ?');
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }
}
