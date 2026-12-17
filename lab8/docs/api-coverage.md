# Покрытие REST API ЛР №7

SQL из `04_crud.sql` выполняется в PostgreSQL и откатывает демонстрационные изменения. Имена API-полей в camelCase соответствуют колонкам в snake_case, например `trainerId` → `trainer_id` и `startTime` → `start_time`.

| Метод и маршрут | SQL |
| --- | --- |
| GET /api/classes, GET /api/schedule | SELECT из class_overview с условиями по статусу, тренеру, поиском по названию, ORDER BY, LIMIT и OFFSET |
| GET /api/classes/{id} | SELECT карточки из представления по ID |
| POST /api/classes | INSERT занятия и связанного слота |
| PUT /api/classes/{id} | Полный UPDATE занятия и слота по ID |
| PATCH /api/classes/{id} | UPDATE выбранного поля занятия, остальные сохраняются |
| DELETE /api/classes/{id} | DELETE по ID, слот удаляется каскадом, при наличии записей действует RESTRICT |
| GET /api/trainers, GET /api/trainers/{id} | Список и SELECT по ID |
| GET /api/trainers/{id}/classes | Проверка родительского ID и SELECT по trainer_id |
| POST /api/trainers | INSERT RETURNING |
| PUT /api/trainers/{id}, PATCH /api/trainers/{id} | Полный и частичный UPDATE |
| DELETE /api/trainers/{id} | DELETE по ID, ссылки занятий защищены |
| GET /api/clients, GET /api/clients/{id} | Список и SELECT по ID |
| POST /api/clients | INSERT RETURNING, email уникален без учёта регистра |
| PUT /api/clients/{id}, PATCH /api/clients/{id} | Полный и частичный UPDATE |
| DELETE /api/clients/{id} | DELETE по ID, ссылки абонементов и записей защищены |

Для будущего подключения API сортировка выбирается из разрешённого списка, а параметры значений передаются через подготовленный запрос. Проверки HTTP-формата, прав и пересечений интервалов из PHP остаются частью прикладной логики.
