<h1 class="page-heading"><?= e($trainer['name']) ?></h1>
<div class="card detail-actions"><p><?= e($trainer['specialty']) ?></p><h2>Занятия тренера</h2>
  <?php if (!$items): ?><p>В этом профиле занятия недоступны.</p><?php endif ?>
  <ul><?php foreach ($items as $item): ?><li><a href="<?= e(route('classes.show', ['id' => $item['id']])) ?>"><?= e($item['title']) ?></a> · <?= e($item['date'] . ' ' . $item['startTime']) ?></li><?php endforeach ?></ul>
</div>
