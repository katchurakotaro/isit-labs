<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Страница') . ' · ' . config('name')) ?></title>
<link rel="stylesheet" href="/css/style.css"></head>
<body>
<header class="site-header"><div class="header-content">
  <a href="<?= e(route('home')) ?>" class="brand"><span class="brand-mark" aria-hidden="true">Р</span> РИТМ <span class="brand-label">Фитнес-центр</span></a>
  <nav aria-label="Разделы">
    <a href="<?= e(route('classes.index')) ?>"><?= profile() === 'trainer' ? 'Моё расписание' : 'Расписание' ?></a>
    <a href="<?= e(route('trainers.index')) ?>">Тренеры</a>
    <?php if (clientId()): ?><a href="<?= e(route('bookings')) ?>">Мои записи</a><a href="<?= e(route('membership')) ?>">Абонемент</a><?php endif ?>
  </nav>
  <form method="post" action="<?= e(route('profile.select')) ?>" class="role-control">
    <?= csrfField() ?>
    <label>Учебный профиль <select name="profile">
      <?php foreach (profileNames() as $key => $name): ?><option value="<?= e($key) ?>" <?= profile() === $key ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
    </select></label>
    <button class="secondary">Выбрать</button>
  </form>
</div></header>
<main class="workspace">
<?php if ($_SERVER['REQUEST_METHOD'] === 'GET'
    && ($_SESSION['flash']['path'] ?? null) === parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)): ?>
  <p class="message" role="status"><?= e($_SESSION['flash']['message']) ?></p>
  <?php unset($_SESSION['flash']) ?>
<?php endif ?>
