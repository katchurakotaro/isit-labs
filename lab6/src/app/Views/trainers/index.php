<h1 class="page-heading">Тренеры</h1>
<div class="trainer-grid">
<?php foreach ($trainers as $trainer): ?>
  <article class="card detail-actions"><h2><?= e($trainer['name']) ?></h2><p><?= e($trainer['specialty']) ?></p><a class="button secondary" href="<?= e(route('trainers.show', ['id' => $trainer['id']])) ?>">Карточка тренера</a></article>
<?php endforeach ?>
</div>
