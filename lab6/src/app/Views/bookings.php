<h1 class="page-heading">Мои записи</h1>
<?php if (!$rows): ?><p class="message" data-state="empty">Записей пока нет.</p><?php endif ?>
<ul class="schedule-list">
<?php foreach ($rows as $row): $item = $row['class']; ?>
  <li class="booking-row"><div><strong><?= e($item['title']) ?></strong><span class="cell-meta"><?= e($item['date'] . ' · ' . $item['startTime']) ?></span></div>
  <span><?= $row['status'] === 'confirmed' ? 'Подтверждена' : 'Отменена' ?></span><div class="actions"><a class="button secondary" href="<?= e(route('classes.show', ['id' => $item['id']])) ?>">Подробнее</a></div></li>
<?php endforeach ?>
</ul>
