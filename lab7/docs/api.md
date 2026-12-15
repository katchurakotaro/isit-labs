# Документация REST API

Адрес для запуска: `http://127.0.0.1:8000`. Примеры ниже получены при реальном прогоне. ID созданных записей следует брать из `Location`. У POST, PUT и PATCH тело — JSON-объект с заголовком `Content-Type: application/json`. У остальных методов тела запроса нет. В ответах 200, 201 и при ошибках используется JSON; у 204 тело пустое.

## Сводка

| Метод | URL | Назначение | Успех |
| --- | --- | --- | --- |
| GET | `/api/classes` | Получить список в ресурсе занятий | 200 |
| GET | `/api/classes/{id}` | Получить запись по ID в ресурсе занятий | 200 |
| POST | `/api/classes` | Создать запись в ресурсе занятий | 201 |
| PUT | `/api/classes/{id}` | Заменить изменяемые поля записи в ресурсе занятий | 200 |
| PATCH | `/api/classes/{id}` | Изменить переданные поля в ресурсе занятий | 200 |
| DELETE | `/api/classes/{id}` | Удалить запись без зависимостей в ресурсе занятий | 204 |
| GET | `/api/trainers` | Получить список в ресурсе тренеров | 200 |
| GET | `/api/trainers/{id}` | Получить запись по ID в ресурсе тренеров | 200 |
| POST | `/api/trainers` | Создать запись в ресурсе тренеров | 201 |
| PUT | `/api/trainers/{id}` | Заменить изменяемые поля записи в ресурсе тренеров | 200 |
| PATCH | `/api/trainers/{id}` | Изменить переданные поля в ресурсе тренеров | 200 |
| DELETE | `/api/trainers/{id}` | Удалить запись без зависимостей в ресурсе тренеров | 204 |
| GET | `/api/clients` | Получить список в ресурсе клиентов | 200 |
| GET | `/api/clients/{id}` | Получить запись по ID в ресурсе клиентов | 200 |
| POST | `/api/clients` | Создать запись в ресурсе клиентов | 201 |
| PUT | `/api/clients/{id}` | Заменить изменяемые поля записи в ресурсе клиентов | 200 |
| PATCH | `/api/clients/{id}` | Изменить переданные поля в ресурсе клиентов | 200 |
| DELETE | `/api/clients/{id}` | Удалить запись без зависимостей в ресурсе клиентов | 204 |
| GET | `/api/trainers/{id}/classes` | Получить занятия тренера | 200 |
| GET | `/api/schedule` | Получить список занятий по адресу расписания | 200 |

## Параметры

- `{id}` — положительное целое число. Идентификатор назначается сервером.
- Списки поддерживают `page` и `limit`. Без обоих возвращается весь массив. Если указан один параметр, значения по умолчанию — страница 1 и лимит 10. Лимит от 1 до 100. Списки возвращают `X-Total-Count`, при включённой пагинации также `X-Page` и `X-Limit`. Страница за пределами списка возвращает пустой массив.
- У занятий есть фильтры `status=active|done` и `trainerId`, поиск по названию `q` без учёта регистра и сортировка `sort=id|date|capacity`. Префикс `-` задаёт порядок по убыванию. При совпадении значения поля порядок определяется ID. Для `/api/schedule` действуют те же параметры.
- POST и PUT требуют все изменяемые поля ресурса. PATCH принимает один или несколько изменяемых полей, оставляя остальные без изменения. Неизвестное поле даёт 422.

| Ресурс | Поля тела POST/PUT, также допустимые в PATCH |
| --- | --- |
| Занятие | `title` — строка 3–80 символов; `type` — group или individual; `trainerId` — ID существующего тренера; `capacity` — целое 1–100; `description` — строка 1–500; `date` — YYYY-MM-DD; `startTime/endTime` — HH:MM по Москве, окончание позже начала; `room` — Зал 1, Зал 2 или Зал 3; `status` — active или done. |
| Тренер | `name` — строка 3–100, `specialty` — строка 1–150. |
| Клиент | `name` — строка 3–100, `email` — корректный и уникальный адрес до 254 байт, `phone` — от 7 цифр, можно использовать пробелы, скобки, дефис и ведущий плюс. |

В карточке занятия также возвращаются поля только для чтения `scheduleId`, `trainer`, `freeSeats` и `upcoming`. Места считаются по подтверждённым записям. Нельзя удалить занятие с историей, связанного тренера или клиента. Учебные профили, используемые HTML-интерфейсом, также защищены от удаления.

## Точки и реальные примеры

### GET `/api/classes`

Получить список в ресурсе занятий. Параметры — page, limit; status, trainerId, q, sort. Ошибки — 422 неверный фильтр или пагинация.

```http
GET /api/classes
```

Ответ **200**.

```json
[
  {"id": 1, "title": "Йога", "type": "group", "trainerId": 1, "capacity": 6, "description": "Мягкая практика дыхания, баланса и подвижности.", "startTime": "09:00", "endTime": "10:00", "room": "Зал 2", "status": "active", "date": "2026-12-15", "scheduleId": 1, "trainer": "Анна Смирнова", "freeSeats": 6, "upcoming": false},
  {"id": 2, "title": "Функциональная тренировка", "type": "group", "trainerId": 2, "capacity": 2, "description": "Групповая тренировка на развитие силы и выносливости.", "startTime": "11:30", "endTime": "12:30", "room": "Зал 1", "status": "active", "date": "2026-12-16", "scheduleId": 2, "trainer": "Илья Орлов", "freeSeats": 1, "upcoming": true},
  {"id": 3, "title": "Пилатес", "type": "group", "trainerId": 3, "capacity": 10, "description": "Упражнения для укрепления мышц корпуса и улучшения осанки.", "startTime": "15:00", "endTime": "16:00", "room": "Зал 3", "status": "active", "date": "2026-12-15", "scheduleId": 3, "trainer": "Мария Котова", "freeSeats": 10, "upcoming": false},
  {"id": 4, "title": "Силовая тренировка", "type": "group", "trainerId": 2, "capacity": 2, "description": "Базовые силовые упражнения под руководством тренера.", "startTime": "18:30", "endTime": "19:30", "room": "Зал 1", "status": "active", "date": "2026-12-16", "scheduleId": 4, "trainer": "Илья Орлов", "freeSeats": 0, "upcoming": true},
  {"id": 5, "title": "Здоровая спина", "type": "individual", "trainerId": 3, "capacity": 1, "description": "Индивидуальная работа над подвижностью и осанкой.", "startTime": "12:00", "endTime": "13:00", "room": "Зал 3", "status": "active", "date": "2026-12-16", "scheduleId": 5, "trainer": "Мария Котова", "freeSeats": 1, "upcoming": true},
  {"id": 6, "title": "Стретчинг", "type": "group", "trainerId": 3, "capacity": 8, "description": "Занятие на гибкость и спокойное восстановление.", "startTime": "17:00", "endTime": "18:00", "room": "Зал 3", "status": "done", "date": "2026-12-14", "scheduleId": 6, "trainer": "Мария Котова", "freeSeats": 7, "upcoming": false}
]
```

### GET `/api/classes/{id}`

Получить запись по ID в ресурсе занятий. Параметры — id. Ошибки — 404 нет записи.

```http
GET /api/classes/1
```

Ответ **200**.

```json
{
  "id": 1,
  "title": "Йога",
  "type": "group",
  "trainerId": 1,
  "capacity": 6,
  "description": "Мягкая практика дыхания, баланса и подвижности.",
  "startTime": "09:00",
  "endTime": "10:00",
  "room": "Зал 2",
  "status": "active",
  "date": "2026-12-15",
  "scheduleId": 1,
  "trainer": "Анна Смирнова",
  "freeSeats": 6,
  "upcoming": false
}
```

### POST `/api/classes`

Создать запись в ресурсе занятий. Параметры — JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 409 конфликт.

```http
POST /api/classes
Content-Type: application/json

{
  "title": "Стретчинг для начинающих",
  "type": "group",
  "trainerId": 1,
  "capacity": 12,
  "description": "Упражнения на гибкость.",
  "date": "2026-12-30",
  "startTime": "08:00",
  "endTime": "09:00",
  "room": "Зал 1",
  "status": "active"
}
```

Ответ **201**, `Location: /api/classes/7`.

```json
{
  "id": 7,
  "title": "Стретчинг для начинающих",
  "type": "group",
  "trainerId": 1,
  "capacity": 12,
  "description": "Упражнения на гибкость.",
  "date": "2026-12-30",
  "startTime": "08:00",
  "endTime": "09:00",
  "room": "Зал 1",
  "status": "active",
  "scheduleId": 7,
  "trainer": "Анна Смирнова",
  "freeSeats": 12,
  "upcoming": true
}
```

### PUT `/api/classes/{id}`

Заменить изменяемые поля записи в ресурсе занятий. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи, 409 конфликт.

```http
PUT /api/classes/7
Content-Type: application/json

{
  "title": "Стретчинг для начинающих",
  "type": "group",
  "trainerId": 1,
  "capacity": 10,
  "description": "Упражнения на гибкость.",
  "date": "2026-12-30",
  "startTime": "08:00",
  "endTime": "09:00",
  "room": "Зал 1",
  "status": "done"
}
```

Ответ **200**.

```json
{
  "id": 7,
  "title": "Стретчинг для начинающих",
  "type": "group",
  "trainerId": 1,
  "capacity": 10,
  "description": "Упражнения на гибкость.",
  "date": "2026-12-30",
  "startTime": "08:00",
  "endTime": "09:00",
  "room": "Зал 1",
  "status": "done",
  "scheduleId": 7,
  "trainer": "Анна Смирнова",
  "freeSeats": 10,
  "upcoming": false
}
```

### PATCH `/api/classes/{id}`

Изменить переданные поля в ресурсе занятий. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи, 409 конфликт.

```http
PATCH /api/classes/7
Content-Type: application/json

{
  "title": "Обновлённая запись"
}
```

Ответ **200**.

```json
{
  "id": 7,
  "title": "Обновлённая запись",
  "type": "group",
  "trainerId": 1,
  "capacity": 10,
  "description": "Упражнения на гибкость.",
  "date": "2026-12-30",
  "startTime": "08:00",
  "endTime": "09:00",
  "room": "Зал 1",
  "status": "done",
  "scheduleId": 7,
  "trainer": "Анна Смирнова",
  "freeSeats": 10,
  "upcoming": false
}
```

### DELETE `/api/classes/{id}`

Удалить запись без зависимостей в ресурсе занятий. Параметры — id. Ошибки — 404 нет записи, 409 связанные данные.

```http
DELETE /api/classes/7
```

Ответ **204**.

Тело отсутствует.

### GET `/api/trainers`

Получить список в ресурсе тренеров. Параметры — page, limit. Ошибки — 422 неверная пагинация.

```http
GET /api/trainers
```

Ответ **200**.

```json
[
  {"id": 1, "name": "Анна Смирнова", "specialty": "Йога"},
  {"id": 2, "name": "Илья Орлов", "specialty": "Функциональные и силовые тренировки"},
  {"id": 3, "name": "Мария Котова", "specialty": "Пилатес и стретчинг"}
]
```

### GET `/api/trainers/{id}`

Получить запись по ID в ресурсе тренеров. Параметры — id. Ошибки — 404 нет записи.

```http
GET /api/trainers/3
```

Ответ **200**.

```json
{
  "id": 3,
  "name": "Мария Котова",
  "specialty": "Пилатес и стретчинг"
}
```

### POST `/api/trainers`

Создать запись в ресурсе тренеров. Параметры — JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация.

```http
POST /api/trainers
Content-Type: application/json

{
  "name": "Виктор Белый",
  "specialty": "Мобилити"
}
```

Ответ **201**, `Location: /api/trainers/4`.

```json
{
  "id": 4,
  "name": "Виктор Белый",
  "specialty": "Мобилити"
}
```

### PUT `/api/trainers/{id}`

Заменить изменяемые поля записи в ресурсе тренеров. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи.

```http
PUT /api/trainers/4
Content-Type: application/json

{
  "name": "Виктор Белый",
  "specialty": "Стретчинг"
}
```

Ответ **200**.

```json
{
  "id": 4,
  "name": "Виктор Белый",
  "specialty": "Стретчинг"
}
```

### PATCH `/api/trainers/{id}`

Изменить переданные поля в ресурсе тренеров. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи.

```http
PATCH /api/trainers/4
Content-Type: application/json

{
  "name": "Обновлённая запись"
}
```

Ответ **200**.

```json
{
  "id": 4,
  "name": "Обновлённая запись",
  "specialty": "Стретчинг"
}
```

### DELETE `/api/trainers/{id}`

Удалить запись без зависимостей в ресурсе тренеров. Параметры — id. Ошибки — 404 нет записи, 409 связанные данные.

```http
DELETE /api/trainers/4
```

Ответ **204**.

Тело отсутствует.

### GET `/api/clients`

Получить список в ресурсе клиентов. Параметры — page, limit. Ошибки — 422 неверная пагинация.

```http
GET /api/clients
```

Ответ **200**.

```json
[
  {"id": 1, "name": "Алексей Соколов", "email": "alex@example.test", "phone": "+7 900 000-00-01"},
  {"id": 2, "name": "Вера Петрова", "email": "vera@example.test", "phone": "+7 900 000-00-02"},
  {"id": 3, "name": "Ольга Лебедева", "email": "olga@example.test", "phone": "+7 900 000-00-03"},
  {"id": 4, "name": "Денис Крылов", "email": "denis@example.test", "phone": "+7 900 000-00-04"}
]
```

### GET `/api/clients/{id}`

Получить запись по ID в ресурсе клиентов. Параметры — id. Ошибки — 404 нет записи.

```http
GET /api/clients/4
```

Ответ **200**.

```json
{
  "id": 4,
  "name": "Денис Крылов",
  "email": "denis@example.test",
  "phone": "+7 900 000-00-04"
}
```

### POST `/api/clients`

Создать запись в ресурсе клиентов. Параметры — JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 409 конфликт.

```http
POST /api/clients
Content-Type: application/json

{
  "name": "Тестовый клиент",
  "email": "new@example.test",
  "phone": "+7 900 120-02-03"
}
```

Ответ **201**, `Location: /api/clients/5`.

```json
{
  "id": 5,
  "name": "Тестовый клиент",
  "email": "new@example.test",
  "phone": "+7 900 120-02-03"
}
```

### PUT `/api/clients/{id}`

Заменить изменяемые поля записи в ресурсе клиентов. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи, 409 конфликт.

```http
PUT /api/clients/5
Content-Type: application/json

{
  "name": "Клиент на пробном занятии",
  "email": "changed@example.test",
  "phone": "+7 900 120-02-04"
}
```

Ответ **200**.

```json
{
  "id": 5,
  "name": "Клиент на пробном занятии",
  "email": "changed@example.test",
  "phone": "+7 900 120-02-04"
}
```

### PATCH `/api/clients/{id}`

Изменить переданные поля в ресурсе клиентов. Параметры — id, JSON. Ошибки — 400 неверное тело, 415 тип содержимого, 422 валидация, 404 нет записи, 409 конфликт.

```http
PATCH /api/clients/5
Content-Type: application/json

{
  "name": "Обновлённая запись"
}
```

Ответ **200**.

```json
{
  "id": 5,
  "name": "Обновлённая запись",
  "email": "changed@example.test",
  "phone": "+7 900 120-02-04"
}
```

### DELETE `/api/clients/{id}`

Удалить запись без зависимостей в ресурсе клиентов. Параметры — id. Ошибки — 404 нет записи, 409 связанные данные.

```http
DELETE /api/clients/5
```

Ответ **204**.

Тело отсутствует.

### GET `/api/trainers/{id}/classes`

Получить занятия тренера. Параметры — id, page, limit. Ошибки — 404 нет тренера, 422 неверная пагинация.

```http
GET /api/trainers/2/classes
```

Ответ **200**.

```json
[
  {"id": 2, "title": "Функциональная тренировка", "type": "group", "trainerId": 2, "capacity": 2, "description": "Групповая тренировка на развитие силы и выносливости.", "startTime": "11:30", "endTime": "12:30", "room": "Зал 1", "status": "active", "date": "2026-12-16", "scheduleId": 2, "trainer": "Илья Орлов", "freeSeats": 1, "upcoming": true},
  {"id": 4, "title": "Силовая тренировка", "type": "group", "trainerId": 2, "capacity": 2, "description": "Базовые силовые упражнения под руководством тренера.", "startTime": "18:30", "endTime": "19:30", "room": "Зал 1", "status": "active", "date": "2026-12-16", "scheduleId": 4, "trainer": "Илья Орлов", "freeSeats": 0, "upcoming": true}
]
```

### GET `/api/schedule`

Получить список занятий по адресу расписания. Параметры — query как у GET /api/classes. Ошибки — 422 неверный фильтр или пагинация.

```http
GET /api/schedule?status=done
```

Ответ **200**.

```json
[
  {"id": 6, "title": "Стретчинг", "type": "group", "trainerId": 3, "capacity": 8, "description": "Занятие на гибкость и спокойное восстановление.", "startTime": "17:00", "endTime": "18:00", "room": "Зал 3", "status": "done", "date": "2026-12-14", "scheduleId": 6, "trainer": "Мария Котова", "freeSeats": 7, "upcoming": false}
]
```

## Общие ошибки

Метод для известного пути, который не зарегистрирован, даёт **405** с `Allow`. Неизвестный путь даёт **404**. Неожиданная ошибка сервера даёт **500** без внутренних деталей.

- **400** — POST `/api/classes`, ответ `{"error": "Некорректный JSON"}`
- **404** — GET `/api/classes/999`, ответ `{"error": "Занятие не найдено"}`
- **405** — DELETE `/api/clients`, ответ `{"error": "Метод запроса недоступен для этого адреса"}`, `Allow: GET, POST`
- **422** — POST `/api/classes`, ответ `{"error": "Ошибка валидации", "errors": {"title": "Введите от 3 до 80 символов"}}`
- **409** — DELETE `/api/trainers/2`, ответ `{"error": "У записи есть связанные данные или учебный профиль"}`
- **415** — POST `/api/clients`, ответ `{"error": "Ожидается Content-Type: application/json"}`
- **500** — GET `/api/classes`, ответ `{"error": "Внутренняя ошибка сервера"}`
