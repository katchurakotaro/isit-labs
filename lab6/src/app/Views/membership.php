<h1 class="page-heading">Профиль и абонемент</h1>
<div class="profile-layout">
  <section class="card"><h2>Профиль</h2><dl><dt>Имя</dt><dd><?= e($client['name']) ?></dd><dt>Email</dt><dd><?= e($client['email']) ?></dd></dl></section>
  <section class="card"><h2>Абонемент</h2><?php if ($pass): ?>
    <dl><dt>Тип</dt><dd><?= e($pass['type']) ?></dd><dt>Начало</dt><dd><?= e($pass['startDate']) ?></dd><dt>Окончание</dt><dd><?= e($pass['endDate']) ?></dd><dt>Статус</dt><dd><?= $pass['endDate'] < date('Y-m-d') ? 'Истёк' : ($pass['status'] === 'active' && $pass['startDate'] <= date('Y-m-d') ? 'Активен' : 'Не действует') ?></dd></dl>
  <?php else: ?><p>Абонемента нет.</p><?php endif ?></section>
</div>
