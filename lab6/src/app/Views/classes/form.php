<?php
use App\Models\ClassRepository as Classes;
$fields = [
    'title' => ['Название', 'text'], 'type' => ['Тип', Classes::TYPES],
    'trainerId' => ['Тренер', array_column($trainers, 'name', 'id')], 'date' => ['Дата', 'date'],
    'startTime' => ['Начало', 'time'], 'endTime' => ['Окончание', 'time'],
    'room' => ['Зал', array_combine(Classes::ROOMS, Classes::ROOMS)], 'capacity' => ['Вместимость', 'number'],
    'status' => ['Статус', Classes::STATUSES], 'description' => ['Описание', 'textarea'],
];
?>
<h1 class="page-heading"><?= e($title) ?></h1>
<form class="card" method="post" action="<?= e($id === null ? route('classes.store') : route('classes.update', ['id' => $id])) ?>" novalidate>
  <?= csrfField() ?>
  <?php if ($errors): ?><p class="message error-message" role="alert"><?= e($errors['form'] ?? 'Проверьте выделенные поля.') ?></p><?php endif ?>
  <div class="form-grid">
  <?php foreach ($fields as $name => [$label, $type]): $value = (string) ($values[$name] ?? ''); ?>
    <div class="<?= $name === 'description' ? 'description-field' : '' ?>">
      <label for="<?= e($name) ?>"><?= e($label) ?></label>
      <?php $invalid = isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="error-' . e($name) . '"' : ''; ?>
      <?php if (is_array($type)): ?>
        <select name="<?= e($name) ?>" id="<?= e($name) ?>"<?= $invalid ?>>
          <option value="">Выберите</option>
          <?php foreach ($type as $key => $caption): ?><option value="<?= e($key) ?>" <?= (string) $key === $value ? 'selected' : '' ?>><?= e($caption) ?></option><?php endforeach ?>
        </select>
      <?php elseif ($type === 'textarea'): ?>
        <textarea id="<?= e($name) ?>" name="<?= e($name) ?>" rows="3" maxlength="500"<?= $invalid ?>><?= e($value) ?></textarea>
      <?php else: ?>
        <input id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>"<?= $invalid ?><?= $name === 'title' ? ' maxlength="80"' : '' ?>>
      <?php endif ?>
      <?php if (isset($errors[$name])): ?><p class="field-error" id="error-<?= e($name) ?>"><?= e($errors[$name]) ?></p><?php endif ?>
    </div>
  <?php endforeach ?>
  </div>
  <div class="form-buttons"><button class="primary">Сохранить</button><a class="button secondary" href="<?= e(route('classes.index')) ?>">Отмена</a></div>
</form>
