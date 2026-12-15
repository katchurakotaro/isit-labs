<h1>Фитнес-центр «Ритм»</h1>
<p class="intro">Расписание тренировок, карточки занятий и тренеров</p>
<div class="metrics">
<?php foreach (['Занятий' => $total, 'Активно' => $counts['active'] ?? 0, 'Проведено' => $counts['done'] ?? 0, 'Тренеров' => $trainers] as $label => $value): ?>
  <div class="card metric"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
<?php endforeach ?>
</div>
<div class="actions"><a class="button primary" href="<?= e(route('classes.index')) ?>">Открыть расписание</a><a class="button secondary" href="<?= e(route('trainers.index')) ?>">Посмотреть тренеров</a></div>
