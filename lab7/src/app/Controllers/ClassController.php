<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\ClassRepository as Classes;
use App\Services\BookingService;

final class ClassController extends Controller
{
    public function index(): void
    {
        $filters = [];
        foreach (['status','type','date','q'] as $key) {
            $filters[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        }
        $items = (new Classes($this->store))->all();
        $items = array_values(array_filter($items, static function (array $item) use ($filters): bool {
            if (profile() === 'trainer' && $item['trainerId'] !== 2) return false;
            foreach (['status','type','date'] as $key) {
                if ($filters[$key] !== '' && $item[$key] !== $filters[$key]) return false;
            }
            $text = implode(' ', [$item['title'], $item['trainer'], $item['room']]);
            return $filters['q'] === '' || preg_match('~' . preg_quote($filters['q'], '~') . '~iu', $text) === 1;
        }));
        $count = count($items);
        $pages = max(1, (int) ceil($count / 4));
        $page = min($pages, max(1, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        view('classes/index', [
            'title' => profile() === 'trainer' ? 'Моё расписание' : 'Расписание занятий',
            'items' => array_slice($items, ($page - 1) * 4, 4),
            'count' => $count, 'page' => $page, 'pages' => $pages, 'filters' => $filters,
        ]);
    }

    public function show(string $id): void
    {
        $data = $this->store->read();
        $item = Classes::card($data, $this->id($id), clientId());
        if (!$item || (profile() === 'trainer' && $item['trainerId'] !== 2)) notFound();
        $people = profile() === 'trainer' ? array_map(
            fn($row) => Classes::findBy($data['clients'], 'id', $row['clientId'])['name'],
            Classes::enrolled($data, $item['id'])
        ) : [];
        view('classes/show', ['title' => $item['title'], 'item' => $item, 'people' => $people]);
    }

    public function create(): void
    {
        $this->requireRole('admin');
        $this->form(['date' => date('Y-m-d', strtotime('+1 day')), 'startTime' => '08:00', 'endTime' => '09:00', 'capacity' => '10']);
    }

    public function edit(string $id): void
    {
        $this->requireRole('admin');
        $item = Classes::card($this->store->read(), $this->id($id));
        if (!$item) notFound();
        $this->form($item, [], $item['id']);
    }

    public function store(): void { $this->save(null); }
    public function update(string $id): void { $this->save($this->id($id)); }

    private function save(?int $id): void
    {
        $this->requireRole('admin');
        $this->change();
        $input = [];
        foreach (['title','type','trainerId','capacity','description','date','startTime','endTime','room','status'] as $key) {
            $input[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        }
        $errors = [];
        $length = preg_match_all('/./us', $input['title']);
        if ($length < 3 || $length > 80) $errors['title'] = 'Введите название от 3 до 80 символов.';
        $length = preg_match_all('/./us', $input['description']);
        if ($length < 1 || $length > 500) $errors['description'] = 'Введите описание до 500 символов.';
        foreach ([
            'type' => array_keys(Classes::TYPES), 'status' => array_keys(Classes::STATUSES), 'room' => Classes::ROOMS,
            'trainerId' => array_map('strval', array_column($this->store->read()['trainers'], 'id')),
        ] as $key => $variants) {
            if (!in_array($input[$key], $variants, true)) $errors[$key] = 'Выберите значение из списка.';
        }
        $date = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $input['date'])
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $input['date']) : false;
        if (!$date || $date->format('Y-m-d') !== $input['date'] || $date->format('Y') === '0000') $errors['date'] = 'Укажите корректную дату.';
        foreach (['startTime','endTime'] as $key) {
            if (!preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $input[$key])) $errors[$key] = 'Укажите время в формате ЧЧ:ММ.';
        }
        if (!isset($errors['startTime']) && !isset($errors['endTime']) && $input['startTime'] >= $input['endTime']) {
            $errors['endTime'] = 'Окончание должно быть позже начала.';
        }
        $capacity = filter_var($input['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if (!$capacity) $errors['capacity'] = 'Укажите от 1 до 100 мест.';
        if ($errors) {
            http_response_code(422);
            $this->form($input, $errors, $id);
            return;
        }
        $clean = array_replace($input, ['trainerId' => (int) $input['trainerId'], 'capacity' => $capacity]);
        try {
            (new Classes($this->store))->save($clean, $id);
        } catch (\App\Core\RequestError $error) {
            if ($error->status !== 409) throw $error;
            http_response_code(409);
            $this->form($input, ['form' => $error->getMessage()], $id);
            return;
        }
        $this->success($id === null ? 'Занятие создано.' : 'Изменения сохранены.', route('classes.index'));
    }

    private function form(array $values, array $errors = [], ?int $id = null): void
    {
        $title = $id === null ? 'Новое занятие' : 'Редактирование занятия';
        $trainers = $this->store->read()['trainers'];
        view('classes/form', compact('values', 'errors', 'id', 'title', 'trainers'));
    }

    public function delete(string $id): void
    {
        $this->requireRole('admin');
        $this->change();
        (new Classes($this->store))->delete($this->id($id));
        $this->success('Занятие удалено.', route('classes.index'));
    }

    public function book(string $id): void { $this->changeBooking($id, false); }
    public function cancel(string $id): void { $this->changeBooking($id, true); }

    private function changeBooking(string $id, bool $cancel): void
    {
        $this->requireRole('client');
        $this->change();
        (new BookingService($this->store))->change($this->id($id), clientId(), $cancel);
        $this->success($cancel ? 'Запись отменена. Место снова свободно.' : 'Запись подтверждена.', route('classes.show', ['id' => $id]));
    }
}
