'use strict';

const byId = id => document.getElementById(id);
const sections = Object.fromEntries(['schedule', 'detail', 'bookings', 'membership', 'editor']
  .map(name => [name, byId(name + '-page')]));
const typeNames = { group: 'Групповое', individual: 'Индивидуальное' };
const statusNames = { active: 'Активно', done: 'Проведено' };
const dateFormat = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long', timeZone: 'UTC' });
const isoDayFormat = new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeZone: 'Europe/Moscow' });
const roleSelect = byId('role-select');
const search = byId('search-input');
const dateFilter = byId('date-filter');
const typeFilter = byId('type-filter');
const statusFilter = byId('status-filter');
const refresh = byId('refresh-button');
const rows = byId('lesson-body');
const form = byId('lesson-form');
const titleInput = byId('lesson-title');
const bookingAction = byId('booking-action');

let page = 'schedule';
let viewVersion = 0;
let listVersion = 0;
let searchTimer;
let listBusy = false;
let writing = false;
let selectedClass;
let editedClass;
let bookingTab = 'upcoming';

function dayValue(offset = 0) {
  const date = new Date(isoDayFormat.format(new Date()) + 'T00:00:00Z');
  date.setUTCDate(date.getUTCDate() + offset);
  return date.toISOString().slice(0, 10);
}

function humanDate(date) {
  return dateFormat.format(new Date(date + 'T00:00:00Z'));
}

function isClient() {
  return roleSelect.value === 'client' || roleSelect.value === 'expired';
}

function message(id, content, state = 'success') {
  const area = byId(id);
  area.textContent = content;
  area.hidden = !content;
  area.dataset.state = state;
  area.classList.toggle('error-message', state === 'error');
}

function errorText(error) {
  if (error instanceof TypeError && error.message === 'Failed to fetch') {
    return 'Нет связи с сервером. Повторите попытку.';
  }
  return error.message;
}

async function api(path, { method = 'GET', data, query = {} } = {}) {
  const params = new URLSearchParams({ ...query, demo: roleSelect.value });
  const init = { method };
  if (data !== undefined) {
    init.headers = { 'Content-Type': 'application/json' };
    init.body = JSON.stringify(data);
  }
  const response = await fetch(path + '?' + params, init);
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    const error = new Error('Ошибка сервера ' + response.status + '. ' + (body.error ?? 'Повторите попытку.'));
    error.status = response.status;
    error.field = body.field;
    error.detail = body.error;
    throw error;
  }
  return response.status === 204 ? null : await response.json();
}

function node(tag, text, className) {
  const element = document.createElement(tag);
  if (text !== undefined) element.textContent = text;
  if (className) element.className = className;
  return element;
}

function button(label, className, handler) {
  const element = node('button', label, className);
  element.type = 'button';
  element.addEventListener('click', handler);
  return element;
}

function fieldList(id, fields) {
  byId(id).replaceChildren(...fields.flatMap(([label, value]) => [node('dt', label), node('dd', value)]));
}

function setPage(next, focus = true) {
  page = next;
  viewVersion++;
  listVersion++;
  listBusy = false;
  clearTimeout(searchTimer);
  for (const [name, section] of Object.entries(sections)) section.hidden = name !== next;
  for (const nav of document.querySelectorAll('[data-page]')) {
    const navPage = next === 'detail' || next === 'editor' ? 'schedule' : next;
    if (nav.dataset.page === navPage) nav.setAttribute('aria-current', 'page');
    else nav.removeAttribute('aria-current');
  }
  if (focus) sections[next].querySelector('h1').focus();
  return viewVersion;
}

function setupRole() {
  document.querySelector('[data-page="schedule"]').textContent = roleSelect.value === 'trainer' ? 'Моё расписание' : 'Расписание';
  document.querySelector('[data-page="bookings"]').hidden = !isClient();
  document.querySelector('[data-page="membership"]').hidden = !isClient();
  byId('new-class').hidden = roleSelect.value !== 'admin';
  byId('schedule-heading').textContent = roleSelect.value === 'trainer' ? 'Моё расписание' : 'Расписание занятий';
}

function updateCounter() {
  const count = rows.children.length;
  byId('counter').textContent = count;
  rows.hidden = count === 0;
  return count;
}

function setListBusy(busy) {
  listBusy = busy;
  refresh.disabled = busy || writing;
  rows.inert = busy || writing;
  rows.setAttribute('aria-busy', String(busy));
}

function listResult(note = '') {
  const count = updateCounter();
  if (count) message('info', note || 'Загружено занятий: ' + count + '.');
  else message('info', (note ? note + ' ' : '') + 'Занятия не найдены. Измените фильтры или поиск.', 'empty');
}

function createLessonRow(item) {
  const row = node('li', undefined, 'schedule-row');
  row.setAttribute('data-id', item.id);
  row.classList.toggle('done', item.status === 'done');

  const time = node('time', item.startTime);
  time.dateTime = item.date + 'T' + item.startTime + ':00+03:00';
  const slot = node('div', undefined, 'slot');
  slot.append(time, node('span', humanDate(item.date), 'cell-meta'));
  const label = node('div', undefined, 'class-label');
  label.append(node('strong', item.title), node('span', 'Тренер: ' + item.trainer + ' · ' + item.room + ' · ' + typeNames[item.type], 'cell-meta'));
  const seats = node('div', undefined, 'seats');
  seats.append(node('strong', item.freeSeats ? 'Свободно: ' + item.freeSeats : 'Нет мест'),
    node('span', statusNames[item.status], 'cell-meta'));
  const actions = node('div', undefined, 'actions');
  const details = button('Подробнее', 'secondary', () => openDetail(item));
  details.setAttribute('aria-label', 'Подробнее: ' + item.title);
  actions.append(details);

  if (roleSelect.value === 'admin') {
    actions.append(
      button('Редактировать', 'secondary', () => openEditor(item)),
      button('Удалить', 'danger', () => deleteClass(item, row))
    );
  }
  row.append(slot, label, seats, actions);
  return row;
}

function highlightDays() {
  for (const control of document.querySelectorAll('[data-day]')) {
    control.setAttribute('aria-pressed', String(dateFilter.value === dayValue(Number(control.dataset.day))));
  }
}

async function refreshList(note = '') {
  if (page !== 'schedule' || writing) return;
  clearTimeout(searchTimer);
  const version = ++listVersion;
  setListBusy(true);
  message('info', 'Загрузка…', 'loading');
  try {
    const path = roleSelect.value === 'trainer' ? '/api/trainer/classes' : '/api/schedule';
    const query = { q: search.value.trim(), date: dateFilter.value, type: typeFilter.value, status: statusFilter.value };
    const list = await api(path, { query });
    if (version !== listVersion) return;
    rows.replaceChildren(...list.map(createLessonRow));
    listResult(note);
  } catch (error) {
    if (version !== listVersion) return;
    rows.replaceChildren();
    updateCounter();
    message('info', 'Не удалось загрузить расписание. ' + errorText(error), 'error');
  } finally {
    if (version === listVersion) setListBusy(false);
  }
}

function goSchedule(note = '', focus = true) {
  setPage('schedule', focus);
  setupRole();
  refreshList(note);
}

function describeMembership(membership) {
  if (!membership) return 'Нет абонемента';
  const today = dayValue();
  if (membership.endDate < today || membership.status === 'expired') return 'Истёк';
  if (membership.startDate > today) return 'Ещё не действует';
  return membership.status === 'active' ? 'Активен' : 'Неактивен';
}

function renderDetails(item) {
  byId('detail-title').textContent = item.title;
  fieldList('detail-list', [
    ['Дата', humanDate(item.date)], ['Время', item.startTime + '–' + item.endTime],
    ['Тренер', item.trainer], ['Зал', item.room], ['Тип', typeNames[item.type]],
    ['Свободные места', item.freeSeats + ' из ' + item.capacity], ['Статус', statusNames[item.status]]
  ]);
  byId('detail-description').textContent = item.description;
  byId('detail-seats').textContent = item.freeSeats ? 'Свободные места: ' + item.freeSeats : 'Нет свободных мест';
  bookingAction.textContent = item.myBooking ? 'Отменить запись' : 'Записаться';
  bookingAction.title = item.myBooking ? 'Отменить свою подтверждённую запись' : 'Отправить запрос на запись';
  bookingAction.hidden = !isClient() || !item.upcoming;
}

async function openDetail(item) {
  if (writing) return;
  selectedClass = item;
  renderDetails(item);
  const version = setPage('detail');
  const panel = byId('booking-panel');
  const membership = byId('detail-membership');
  byId('booking-heading').textContent = isClient() ? 'Запись на занятие' : 'Участники';
  panel.hidden = roleSelect.value === 'admin';
  message('detail-message', '');
  membership.replaceChildren();
  if (panel.hidden) return;
  membership.textContent = 'Загрузка…';
  try {
    if (isClient()) {
      const result = await api('/api/memberships/me');
      if (version === viewVersion) membership.textContent = 'Абонемент: ' + describeMembership(result.membership);
    } else {
      const people = await api('/api/trainer/classes/' + item.id + '/participants');
      if (version !== viewVersion) return;
      const list = node('ul', undefined, 'participants');
      list.append(...people.map(person => node('li', person.name)));
      membership.replaceChildren(people.length ? list : 'Подтверждённых записей пока нет.');
    }
  } catch (error) {
    if (version === viewVersion) membership.textContent = errorText(error);
  }
}

function setWriting(value) {
  writing = value;
  roleSelect.disabled = value;
  byId('navigation').inert = value;
  byId('form-fields').disabled = value;
  bookingAction.disabled = value;
  byId('bookings-list').inert = value;
  for (const control of document.querySelectorAll('.back-button, [data-bookings], #new-class, .toolbar input, .toolbar select, [data-day]')) {
    control.disabled = value;
  }
  setListBusy(listBusy);
}

async function write(messageId, action, handleError) {
  setWriting(true);
  message(messageId, 'Сохраняем изменения…', 'loading');
  try {
    return await action();
  } catch (error) {
    message(messageId, errorText(error), 'error');
    handleError?.(error);
    return null;
  } finally {
    setWriting(false);
  }
}

async function changeBooking(item, cancel, fromBookings = false) {
  if (writing || !isClient()) return;
  if (cancel && !confirm('Отменить запись на «' + item.title + '»?')) return;
  const messageId = fromBookings ? 'bookings-message' : 'detail-message';
  const result = await write(messageId, () => api('/api/classes/' + item.id + '/book', {
    method: cancel ? 'DELETE' : 'POST'
  }));
  if (!result) return;
  const note = cancel ? 'Запись отменена. Место снова свободно.' : 'Запись подтверждена.';
  if (fromBookings) {
    openBookings(note, false);
  } else {
    selectedClass = result.class;
    renderDetails(selectedClass);
    message(messageId, note);
  }
}

async function openBookings(note = '', focus = true) {
  if (!isClient() || writing) return;
  const version = setPage('bookings', focus);
  const list = byId('bookings-list');
  list.replaceChildren();
  message('bookings-message', 'Загрузка…', 'loading');
  for (const control of document.querySelectorAll('[data-bookings]')) {
    control.setAttribute('aria-pressed', String(control.dataset.bookings === bookingTab));
  }
  try {
    const records = await api('/api/bookings/me');
    if (version !== viewVersion) return;
    const visible = records.filter(record => record.class.upcoming === (bookingTab === 'upcoming'));
    list.replaceChildren(...visible.map(record => {
      const item = record.class;
      const row = node('li', undefined, 'booking-row');
      const label = node('div');
      label.append(node('strong', item.title), node('span', humanDate(item.date) + ' · ' + item.startTime, 'cell-meta'));
      const actions = node('div', undefined, 'actions');
      actions.append(button('Подробнее', 'secondary', () => openDetail(item)));
      if (record.status === 'confirmed' && item.upcoming) {
        actions.append(button('Отменить', 'danger', () => changeBooking(item, true, true)));
      }
      row.append(label, node('span', record.status === 'confirmed' ? 'Подтверждена' : 'Отменена'), actions);
      return row;
    }));
    message('bookings-message', note || (visible.length ? '' : 'В этом разделе пока нет записей.'), visible.length ? 'success' : 'empty');
  } catch (error) {
    if (version === viewVersion) message('bookings-message', errorText(error), 'error');
  }
}

async function openMembership() {
  if (!isClient() || writing) return;
  const version = setPage('membership');
  const panels = byId('membership-panels');
  panels.hidden = true;
  message('membership-message', 'Загрузка…', 'loading');
  try {
    const { client, membership } = await api('/api/memberships/me');
    if (version !== viewVersion) return;
    fieldList('profile-list', [['ФИО', client.name], ['Email', client.email], ['Телефон', client.phone]]);
    fieldList('membership-list', membership ? [
      ['Тип', membership.type], ['Начало', humanDate(membership.startDate)],
      ['Окончание', humanDate(membership.endDate)], ['Статус', describeMembership(membership)]
    ] : [['Статус', 'Нет абонемента']]);
    panels.hidden = false;
    message('membership-message', '');
  } catch (error) {
    if (version === viewVersion) message('membership-message', errorText(error), 'error');
  }
}

function titleError(text = '') {
  const error = byId('error-title');
  error.textContent = text;
  error.hidden = !text;
  if (text) titleInput.setAttribute('aria-invalid', 'true');
  else titleInput.removeAttribute('aria-invalid');
}

function openEditor(item = null) {
  if (writing || roleSelect.value !== 'admin') return;
  editedClass = item;
  byId('editor-heading').textContent = item ? 'Редактирование занятия' : 'Новое занятие';
  form.reset();
  const values = item ?? { date: dayValue(1), startTime: '08:00', endTime: '09:00' };
  for (const [key, value] of Object.entries(values)) {
    if (form.elements.namedItem(key)) form.elements.namedItem(key).value = value;
  }
  titleError();
  message('editor-message', '');
  setPage('editor');
}

async function onFormSubmit(event) {
  event.preventDefault();
  if (writing || roleSelect.value !== 'admin') return;
  titleError();
  message('editor-message', '');
  const data = Object.fromEntries(new FormData(form));
  data.title = data.title.trim();
  if (data.title.length < 3 || data.title.length > 80) {
    titleError('Введите название от 3 до 80 символов.');
    titleInput.focus();
    return;
  }
  const invalid = [...form.elements].find(input => !input.validity?.valid && input.willValidate);
  if (invalid) {
    message('editor-message', 'Проверьте дату, время, вместимость и описание занятия.', 'error');
    invalid.focus();
    return;
  }
  const path = '/api/admin/classes';
  data.capacity = Number(data.capacity);
  data.trainerId = Number(data.trainerId);
  const saved = await write('editor-message', () => editedClass
    ? api(path + '/' + editedClass.id, { method: 'PUT', data })
    : api(path, { method: 'POST', data }), error => {
    if (error.status === 422 && error.field === 'title') titleError(error.detail);
  });
  if (saved) {
    form.reset();
    goSchedule(editedClass ? 'Изменения сохранены.' : 'Занятие добавлено.');
  } else if (!byId('error-title').hidden) {
    titleInput.focus();
  }
}

async function deleteClass(item, row) {
  if (writing || listBusy || roleSelect.value !== 'admin' || !confirm('Удалить занятие «' + item.title + '»?')) return;
  const deleted = await write('info', async () => {
    await api('/api/admin/classes/' + item.id, { method: 'DELETE' });
    return true;
  });
  if (deleted) {
    row.remove();
    listResult('Занятие удалено.');
    refresh.focus();
  }
}

byId('navigation').addEventListener('click', event => {
  if (writing) return;
  const target = event.target.closest('[data-page]')?.dataset.page;
  if (target === 'schedule') goSchedule();
  if (target === 'bookings') openBookings();
  if (target === 'membership') openMembership();
});
for (const control of document.querySelectorAll('.back-button')) {
  control.addEventListener('click', () => goSchedule());
}
for (const control of document.querySelectorAll('[data-bookings]')) {
  control.addEventListener('click', () => {
    bookingTab = control.dataset.bookings;
    openBookings('', false);
  });
}
for (const control of document.querySelectorAll('[data-day]')) {
  control.addEventListener('click', () => {
    const date = dayValue(Number(control.dataset.day));
    dateFilter.value = dateFilter.value === date ? '' : date;
    highlightDays();
    refreshList();
  });
}
roleSelect.addEventListener('change', () => {
  rows.replaceChildren();
  updateCounter();
  search.value = '';
  dateFilter.value = '';
  statusFilter.value = '';
  typeFilter.value = '';
  bookingTab = 'upcoming';
  highlightDays();
  goSchedule('', false);
});
refresh.addEventListener('click', () => refreshList());
dateFilter.addEventListener('change', () => {
  highlightDays();
  refreshList();
});
typeFilter.addEventListener('change', () => refreshList());
statusFilter.addEventListener('change', () => refreshList());
search.addEventListener('input', () => {
  clearTimeout(searchTimer);
  listVersion++;
  setListBusy(true);
  message('info', 'Загрузка…', 'loading');
  searchTimer = setTimeout(refreshList, 300);
});
byId('new-class').addEventListener('click', () => openEditor());
bookingAction.addEventListener('click', () => changeBooking(selectedClass, Boolean(selectedClass.myBooking)));
form.addEventListener('submit', onFormSubmit);
titleInput.addEventListener('input', () => titleError());

highlightDays();
goSchedule('', false);
