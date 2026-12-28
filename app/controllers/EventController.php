<?php
declare(strict_types=1);

final class EventController extends Controller
{
    private EventModel $events;
    private ImageUploader $uploader;

    public function __construct()
    {
        $this->events = new EventModel();
        $this->uploader = new ImageUploader(BASE_PATH . '/public/uploads/events', config('upload_max_bytes'));
    }

    // GET /events?q=&category=&when=upcoming|all&sort=&page=
    public function index(): void
    {
        $q        = trim((string)($_GET['q'] ?? ''));
        $category = array_key_exists($_GET['category'] ?? '', Event::CATEGORIES) ? $_GET['category'] : '';
        $when     = ($_GET['when'] ?? 'upcoming') === 'all' ? 'all' : 'upcoming';
        $sort     = array_key_exists($_GET['sort'] ?? '', EventModel::SORTS) ? $_GET['sort'] : 'soonest';
        $page     = max(1, (int)($_GET['page'] ?? 1));

        $result = $this->events->search($q, $category, $when === 'upcoming', $sort, $page, config('per_page'));
        $this->view('events/index', [
            'title' => 'Sự kiện', 'q' => $q, 'category' => $category, 'when' => $when, 'sort' => $sort,
        ] + $result);
    }

    // GET /events/{id}
    public function show(string $id): void
    {
        $event = $this->findOr404($id);
        $me = Auth::user();
        $this->view('events/show', [
            'title'   => $event->title(),
            'event'   => $event,
            'mine'    => $me ? (new RegistrationModel())->findFor($event->id(), $me->id) : null,
            'tickets' => Tickets::availableFor($event),
        ]);
    }

    // GET /events/create
    public function create(): void
    {
        Auth::requireRole('admin');
        $this->form('Tạo sự kiện', '/events', null, [
            'title' => '', 'description' => '', 'category' => '', 'location' => '',
            'start_at' => '', 'capacity' => '30', 'price' => '0',
        ], []);
    }

    // POST /events
    public function store(): void
    {
        $me = Auth::requireRole('admin');
        Csrf::verify();
        [$event, $errors] = Event::fromInput($_POST);
        if (!$errors) {
            try {
                $event->setImage($this->uploader->save($_FILES['image'] ?? null));
            } catch (RuntimeException $ex) {
                $errors['image'] = $ex->getMessage();
            }
        }
        if ($errors) {
            $this->form('Tạo sự kiện', '/events', null, $_POST, $errors, 422);
            return;
        }
        $id = $this->events->create($event, $me->id);
        Flash::set('success', "Đã tạo sự kiện #$id.");
        $this->redirect("/events/$id");
    }

    // GET /events/{id}/edit
    public function edit(string $id): void
    {
        Auth::requireRole('admin');
        $event = $this->findOr404($id);
        $this->guardNotStarted($event);
        $this->form('Sửa sự kiện', '/events/' . $event->id(), $event, [
            'title'       => $event->title(),
            'description' => $event->description(),
            'category'    => $event->category(),
            'location'    => $event->location(),
            'start_at'    => $event->startAt()->format('Y-m-d\TH:i'),   // đúng định dạng của <input type="datetime-local">
            'capacity'    => (string)$event->capacity(),
            'price'       => (string)$event->price(),
        ], []);
    }

    // POST /events/{id}
    public function update(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify();
        $old = $this->findOr404($id);
        $this->guardNotStarted($old);

        // registered được truyền vào để Event kiểm tra "sức chứa không nhỏ hơn số người đã đăng ký" (E05).
        [$event, $errors] = Event::fromInput($_POST, $old->id(), $old->image(), $old->registered());

        $newImage = null;
        if (!$errors) {
            try {
                $newImage = $this->uploader->save($_FILES['image'] ?? null);   // null = không chọn ảnh → giữ ảnh cũ
            } catch (RuntimeException $ex) {
                $errors['image'] = $ex->getMessage();
            }
        }
        if (!$errors) {
            if ($newImage !== null) {
                $event->setImage($newImage);
            }
            try {
                $this->events->update($event);                 // transaction + khoá dòng, xem EventModel::update
            } catch (DomainException $ex) {                    // có người đăng ký chen vào sau khi form được mở
                $errors['capacity'] = $ex->getMessage();
            } catch (Throwable $ex) {
                $this->uploader->delete($newImage);            // không để lại ảnh mồ côi nếu lưu DB lỗi
                throw $ex;
            }
        }
        if ($errors) {
            $this->uploader->delete($newImage);                // chỉ khác null khi lỗi xảy ra ở bước lưu DB
            $this->form('Sửa sự kiện', '/events/' . $old->id(), $old, $_POST, $errors, 422);
            return;
        }
        if ($newImage !== null) {
            $this->uploader->delete($old->image());            // xoá ảnh cũ SAU khi đã lưu thành công
        }
        Flash::set('success', 'Đã cập nhật sự kiện.');
        $this->redirect('/events/' . $old->id());
    }

    // POST /events/{id}/delete
    public function destroy(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify();
        $event = $this->findOr404($id);

        $blocked = 'Không thể xoá: sự kiện đã có ' . $event->registered() . ' người đăng ký.';
        if ($event->registered() > 0) {
            Flash::set('error', $blocked);
            $this->redirect('/events/' . $event->id());
        }
        try {
            $this->events->delete($event->id());
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {                  // khoá ngoại: có người vừa đăng ký xong
                throw $ex;
            }
            Flash::set('error', 'Không thể xoá: sự kiện vừa có người đăng ký.');
            $this->redirect('/events/' . $event->id());
        }
        $this->uploader->delete($event->image());
        Flash::set('success', 'Đã xoá sự kiện "' . $event->title() . '".');
        $this->redirect('/events');
    }

    // GET /events/{id}/attendees
    public function attendees(string $id): void
    {
        Auth::requireRole('admin');
        $event = $this->findOr404($id);
        $rows = $this->events->attendees($event->id());
        $revenue = array_sum(array_column($rows, 'price_paid'));   // doanh thu = tổng giá ĐÃ TRẢ, không phải price × số người (G02)
        $this->view('events/attendees', [
            'title' => 'Người tham gia · ' . $event->title(),
            'event' => $event, 'rows' => $rows, 'revenue' => (int)$revenue,
        ]);
    }

    private function form(string $title, string $action, ?Event $event, array $data, array $errors, int $status = 200): void
    {
        $this->view('events/form', compact('title', 'action', 'event', 'data', 'errors'), $status);
    }

    private function guardNotStarted(Event $event): void
    {
        if ($event->hasStarted()) {
            Flash::set('error', 'Sự kiện đã diễn ra, không thể sửa.');
            $this->redirect('/events/' . $event->id());
        }
    }

    private function findOr404(string $rawId): Event
    {
        $id = $this->toId($rawId);
        $event = $id ? $this->events->find($id) : null;
        if ($event === null) {
            abort(404, 'Sự kiện không tồn tại.');
        }
        return $event;
    }
}
