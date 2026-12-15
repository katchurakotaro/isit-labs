<?php use App\Models\ClassRepository as Classes; ?>
<a class="button secondary" href="<?= e(route('classes.index')) ?>">← К расписанию</a>
<h1 class="section-title"><?= e($item['title']) ?></h1>
<div class="detail-layout">
  <div class="card">
    <dl>
      <dt>Дата</dt><dd><?= e($item['date']) ?></dd>
      <dt>Время</dt><dd><?= e($item['startTime'] . '–' . $item['endTime']) ?></dd>
      <dt>Тренер</dt><dd><a href="<?= e(route('trainers.show', ['id' => $item['trainerId']])) ?>"><?= e($item['trainer']) ?></a></dd>
      <dt>Зал</dt><dd><?= e($item['room']) ?></dd>
      <dt>Тип</dt><dd><?= e(Classes::TYPES[$item['type']]) ?></dd>
      <dt>Свободные места</dt><dd><?= e($item['freeSeats'] . ' из ' . $item['capacity']) ?></dd>
      <dt>Статус</dt><dd><?= e(Classes::STATUSES[$item['status']]) ?></dd>
    </dl>
    <h2 class="description-title">Описание</h2><p><?= e($item['description']) ?></p>
  </div>
  <?php if (profile() === 'admin'): ?>
  <aside class="card detail-actions"><h2>Управление занятием</h2>
    <a class="button secondary" href="<?= e(route('classes.edit', ['id' => $item['id']])) ?>">Редактировать</a>
    <form method="post" action="<?= e(route('classes.delete', ['id' => $item['id']])) ?>" onsubmit="return confirm('Удалить занятие?')"><?= csrfField() ?><button class="danger">Удалить занятие</button></form>
  </aside>
  <?php elseif (profile() === 'trainer'): ?>
  <aside class="card detail-actions"><h2>Участники</h2>
    <?php if (!$people): ?><p>Подтверждённых записей пока нет.</p><?php else: ?>
    <ul class="participants"><?php foreach ($people as $person): ?><li><?= e($person) ?></li><?php endforeach ?></ul><?php endif ?>
  </aside>
  <?php else: ?>
  <aside class="card detail-actions"><h2>Запись на занятие</h2>
    <p><a href="<?= e(route('membership')) ?>">Проверить абонемент</a></p>
    <?php if ($item['upcoming']): ?>
    <form method="post" action="<?= e(route($item['myBooking'] ? 'classes.cancel' : 'classes.book', ['id' => $item['id']])) ?>">
      <?= csrfField() ?><button class="primary"><?= $item['myBooking'] ? 'Отменить запись' : 'Записаться' ?></button>
    </form>
    <?php else: ?><p>Запись закрыта.</p><?php endif ?>
  </aside>
  <?php endif ?>
</div>
