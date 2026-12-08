<?php use App\Models\ClassRepository as Classes; ?>
<div class="page-heading section-heading"><h1><?= e($title) ?></h1>
<?php if (profile() === 'admin'): ?><a class="button primary" href="<?= e(route('classes.create')) ?>">Новое занятие</a><?php endif ?></div>
<form method="get" action="<?= e(route('classes.index')) ?>" class="toolbar">
  <label>Дата <input name="date" type="date" value="<?= e($filters['date']) ?>"></label>
  <label>Тип <select name="type"><option value="">Все типы</option><?php foreach (Classes::TYPES as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['type'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
  <label>Статус <select name="status"><option value="">Все статусы</option><?php foreach (Classes::STATUSES as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
  <label class="search-control">Поиск <input name="q" type="search" placeholder="Название, тренер или зал" value="<?= e($filters['q']) ?>"></label>
  <button class="secondary">Применить</button><a class="button secondary" href="<?= e(route('classes.index')) ?>">Сбросить</a>
</form>
<p class="counter list-count">Найдено занятий <strong><?= e($count) ?></strong></p>
<?php if (!$items): ?><p class="message" data-state="empty">Занятия не найдены.</p><?php endif ?>
<ul class="schedule-list">
  <?php foreach ($items as $item): ?>
    <li class="schedule-row <?= $item['status'] === 'done' ? 'done' : '' ?>" data-id="<?= e($item['id']) ?>">
      <div class="slot"><time><?= e($item['startTime']) ?></time><span class="cell-meta"><?= e($item['date']) ?></span></div>
      <div class="class-label"><strong><?= e($item['title']) ?></strong><span class="cell-meta"><?= e($item['trainer'] . ' · ' . $item['room'] . ' · ' . Classes::TYPES[$item['type']]) ?></span></div>
      <div class="seats"><strong><?= $item['freeSeats'] ? 'Мест: ' . e($item['freeSeats']) : 'Нет мест' ?></strong><span class="cell-meta"><?= e(Classes::STATUSES[$item['status']]) ?></span></div>
      <div class="actions"><a class="button secondary" href="<?= e(route('classes.show', ['id' => $item['id']])) ?>">Подробнее</a></div>
    </li>
  <?php endforeach ?>
</ul>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Страницы расписания">
<?php for ($n = 1; $n <= $pages; $n++): ?>
<a class="button secondary" <?= $page === $n ? 'aria-current="page"' : '' ?> href="<?= e(route('classes.index') . '?' . http_build_query(array_filter($filters, fn($v) => $v !== '') + ['page' => $n])) ?>"><?= e($n) ?></a>
<?php endfor ?>
</nav>
<?php endif ?>
