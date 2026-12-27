'use strict';

const byId = id => document.getElementById(id);
const sections = Object.fromEntries(['schedule', 'detail', 'bookings', 'membership', 'editor']
  .map(name => [name, byId(name + '-page')]));
const typeNames = { group: 'Групповое', individual: 'Индивидуальное' };
const statusNames = { active: 'Активно', done: 'Проведено' };
const dateFormat = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long', timeZone: 'UTC' });
const isoDayFormat = new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeZone: 'Europe/Moscow' });
let user = null;
const loginForm = byId('login-form');
const logout = byId('logout');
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
let schedulePage = 1;
let scheduleTotal = 0;
const scheduleLimit = 10;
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
  return user?.role === 'client';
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

async function api(path, { method = 'GET', data, query = {}, withHeaders = false } = {}) {
  const token = localStorage.getItem('token');
  const params = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== ''));
  const init = { method, headers: { Accept: 'application/json' } };
  if (token && path !== '/api/auth/login') init.headers.Authorization = 'Bearer ' + token;
  if (data !== undefined) {
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(data);
  }
  let response;
  try {
    response = await fetch(path + (params.size ? '?' + params : ''), init);
  } catch {
    throw new Error('Нет связи с сервером. Повторите попытку.');
  }
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    if (response.status === 401 && path !== '/api/auth/login' && token === localStorage.getItem('token')) {
      showLogin('Сессия истекла. Войдите снова.');
    }
    const error = new Error(body.error ?? 'Ошибка сервера ' + response.status);
    error.status = response.status;
    error.fields = body.errors ?? {};
    throw error;
  }
  if (response.status === 204) return null;
  try {
    const body = await response.json();
    return withHeaders ? {body, total:Number(response.headers.get('X-Total-Count'))} : body;
  } catch {
    throw new Error('Сервер вернул некорректный JSON.');
  }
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
  document.querySelector('[data-page="schedule"]').textContent = user?.role === 'trainer' ? 'Моё расписание' : 'Расписание';
  document.querySelector('[data-page="bookings"]').hidden = !isClient();
  document.querySelector('[data-page="membership"]').hidden = !isClient();
  byId('new-class').hidden = user?.role !== 'admin';
  byId('schedule-heading').textContent = user?.role === 'trainer' ? 'Моё расписание' : 'Расписание занятий';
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
  byId('schedule-prev').disabled = busy || schedulePage <= 1;
  byId('schedule-next').disabled = busy || schedulePage * scheduleLimit >= scheduleTotal;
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
  const aiButton = button('Резюме', 'secondary', () => summarizeClass(item, aiButton));
  actions.append(aiButton);

  if (user?.role === 'admin') {
    actions.append(
      button('Редактировать', 'secondary', () => openEditor(item)),
      ...(item.status === 'active' ? [button('Отметить', 'secondary', async () => {
        if (writing || listBusy) return;
        const result = await write('info', () => api('/api/classes/' + item.id, {method:'PATCH', data:{status:'done'}}));
        if (result) refreshList('Занятие отмечено как проведённое.');
      })] : []),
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
    const path = user?.role === 'trainer' ? '/api/trainer/classes' : '/api/schedule';
    const query = { page:schedulePage, limit:scheduleLimit, sort: '-id', q: search.value.trim(), date: dateFilter.value, type: typeFilter.value, status: statusFilter.value };
    const result = await api(path, { query, withHeaders:true });
    const list = result.body;
    if (version !== listVersion) return;
    scheduleTotal = result.total;
    if (!list.length && schedulePage > 1 && scheduleTotal > 0) { schedulePage = Math.ceil(scheduleTotal / scheduleLimit); return refreshList(note); }
    byId('schedule-count').textContent = 'Страница ' + schedulePage + ' · всего ' + scheduleTotal;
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
  schedulePage = 1;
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
  panel.hidden = user?.role === 'admin';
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
  logout.disabled = value;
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

async function openEditor(item = null) {
  if (writing || user?.role !== 'admin') return;
  const version = viewVersion;
  let trainers;
  try {
    trainers = await api('/api/trainers');
  } catch (error) {
    if (user) message('info', errorText(error), 'error');
    return;
  }
  if (version !== viewVersion || user?.role !== 'admin') return;
  const control = form.elements.namedItem('trainerId');
  control.replaceChildren(...trainers.map(trainer => new Option(trainer.name, trainer.id)));
  editedClass = item;
  byId('editor-heading').textContent = item ? 'Редактирование занятия' : 'Новое занятие';
  form.reset();
  const values = item ?? { date: dayValue(1), startTime: '08:00', endTime: '09:00' };
  for (const [key, value] of Object.entries(values)) {
    if (form.elements.namedItem(key)) form.elements.namedItem(key).value = value;
  }
  clearFormErrors();
  message('editor-message', '');
  setPage('editor');
}

async function onFormSubmit(event) {
  event.preventDefault();
  if (writing || user?.role !== 'admin') return;
  clearFormErrors();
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
  const path = '/api/classes';
  data.capacity = Number(data.capacity);
  data.trainerId = Number(data.trainerId);
  const saved = await write('editor-message', () => editedClass
    ? api(path + '/' + editedClass.id, { method: 'PUT', data })
    : api(path, { method: 'POST', data }), error => {
    if (error.status === 422) displayFormErrors(error.fields);
  });
  if (saved) {
    form.reset();
    goSchedule(editedClass ? 'Изменения сохранены.' : 'Занятие добавлено.');
  } else if (!byId('error-title').hidden) {
    titleInput.focus();
  }
}

async function deleteClass(item, row) {
  if (writing || listBusy || user?.role !== 'admin' || !confirm('Удалить занятие «' + item.title + '»?')) return;
  const deleted = await write('info', async () => {
    await api('/api/classes/' + item.id, { method: 'DELETE' });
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
    schedulePage = 1;
    refreshList();
  });
}
refresh.addEventListener('click', () => refreshList());
dateFilter.addEventListener('change', () => {
  highlightDays();
  schedulePage = 1;
  refreshList();
});
typeFilter.addEventListener('change', () => { schedulePage=1; refreshList(); });
statusFilter.addEventListener('change', () => { schedulePage=1; refreshList(); });
search.addEventListener('input', () => {
  schedulePage=1;
  clearTimeout(searchTimer);
  listVersion++;
  setListBusy(true);
  message('info', 'Загрузка…', 'loading');
  searchTimer = setTimeout(refreshList, 300);
});
byId('new-class').addEventListener('click', () => openEditor());
bookingAction.addEventListener('click', () => changeBooking(selectedClass, Boolean(selectedClass.myBooking)));
form.addEventListener('submit', onFormSubmit);
form.addEventListener('input', event => {
  if (event.target === titleInput) titleError();
  event.target.parentElement.querySelector('.server-field-error')?.remove();
  event.target.removeAttribute('aria-invalid');
  if (event.target !== titleInput) event.target.removeAttribute('aria-describedby');
});

function clearFormErrors() {
  titleError();
  for (const hint of form.querySelectorAll('.server-field-error')) {
    const input = form.elements.namedItem(hint.dataset.field);
    input.removeAttribute('aria-invalid');
    input.removeAttribute('aria-describedby');
    hint.remove();
  }
}

function displayFormErrors(fields) {
  for (const [name, text] of Object.entries(fields)) {
    const input = form.elements.namedItem(name);
    if (!input) continue;
    if (input === titleInput) {
      titleError(text);
      continue;
    }
    const hint = node('span', text, 'field-error server-field-error');
    hint.id = 'field-error-' + name;
    hint.dataset.field = name;
    input.setAttribute('aria-invalid','true');
    input.setAttribute('aria-describedby',hint.id);
    input.after(hint);
  }
}

function showLogin(note = '', removeToken = true) {
  document.getElementById('full-search-results')?.replaceChildren();
  document.getElementById('full-search-info').textContent='';
  document.getElementById('full-search-pages').hidden=true;

  user = null;
  if (removeToken) localStorage.removeItem('token');
  viewVersion++;
  listVersion++;
  clearTimeout(searchTimer);
  rows.replaceChildren();
  byId('bookings-list').replaceChildren();
  byId('detail-list').replaceChildren();
  byId('profile-list').replaceChildren();
  byId('membership-list').replaceChildren();
  form.reset();
  byId('application').hidden = true;
  byId('account').hidden = true;
  byId('navigation').hidden = true;
  byId('login-page').hidden = false;
  message('login-message', note, 'error');
}

function startSession(account) {
  user = account;
  byId('login-page').hidden = true;
  byId('account').hidden = false;
  byId('navigation').hidden = false;
  byId('application').hidden = false;
  const roles = {admin:'Администратор',trainer:'Тренер',client:'Клиент'};
  byId('user-label').textContent = account.name + ' · ' + roles[account.role];
  message('account-message', '');
  search.value = dateFilter.value = statusFilter.value = typeFilter.value = '';
  byId('ai-answer').textContent = byId('ai-summary').textContent = byId('ai-question').value = '';
  byId('ai-sources').replaceChildren();
  bookingTab = 'upcoming';
  highlightDays();
  goSchedule('', false);
}

loginForm.addEventListener('submit', async event => {
  event.preventDefault();
  const submit = loginForm.querySelector('button');
  submit.disabled = true;
  message('login-message','');
  try {
    const response = await api('/api/auth/login', {method:'POST', data:Object.fromEntries(new FormData(loginForm))});
    localStorage.setItem('token',response.token);
    loginForm.reset();
    startSession(response.user);
  } catch (error) {
    message('login-message',error.message,'error');
  } finally {
    submit.disabled = false;
  }
});

logout.addEventListener('click', async () => {
  logout.disabled = true;
  try {
    await api('/api/auth/logout', {method:'POST'});
    showLogin();
  } catch (error) {
    if (user) message('account-message','Выход не подтверждён. ' + error.message,'error');
  } finally {
    logout.disabled = false;
  }
});

if (localStorage.getItem('token')) {
  api('/api/auth/me').then(response => startSession(response.user)).catch(error => {
    if (error.status !== 401) showLogin(error.message,false);
  });
}


// Полнотекстовый поиск — отдельный режим, карточки и запись остаются на основном API.
let fullSearchOffset=0;
let fullSearchVersion=0;
function appendHighlight(target, value, plain) {
  if (!value) { target.textContent=plain; return; }
  const template=document.createElement('template');
  template.innerHTML=value;
  for (const child of template.content.childNodes) {
    if (child.nodeName==='MARK') target.append(node('mark',child.textContent));
    else target.append(document.createTextNode(child.textContent));
  }
}
async function fullSearch(offset=0) {
  const version=++fullSearchVersion;
  const info=byId('full-search-info'), list=byId('full-search-results');
  const token=localStorage.getItem('token');
  list.replaceChildren(); byId('full-search-pages').hidden=true;
  info.textContent='Поиск…';
  try {
    const result=await api('/api/search',{query:{q:byId('full-search-input').value.trim(),status:byId('full-search-status').value,limit:10,offset}});
    if (version!==fullSearchVersion || token!==localStorage.getItem('token')) return;
    fullSearchOffset=offset;
    info.textContent=(result.engine==='postgres'?'Резервный поиск PostgreSQL':'OpenSearch')+' · найдено '+result.total+(result.message?' · '+result.message:'');
    for(const hit of result.results) {
      const item=node('li',undefined,'card');
      const title=node('strong');
      appendHighlight(title,hit.highlight.title,hit.title);
      const desc=node('p');
      appendHighlight(desc,hit.highlight.description,hit.description);
      const trainer=node('p');
      appendHighlight(trainer,hit.highlight.trainer,hit.trainer);
      item.append(title,desc,trainer,node('small',hit.date+' · '+statusNames[hit.status]),
        button('Подробнее','secondary',async ()=>{
          try { await openDetail(await api('/api/classes/'+hit.id)); }
          catch(err) { info.textContent=err.message; }
        }));
      list.append(item);
    }
    byId('full-search-pages').hidden=result.total<=10;
    byId('full-search-prev').disabled=offset===0;
    byId('full-search-next').disabled=offset+10>=result.total || offset+10>=10000;
  } catch(err) {
    if (version===fullSearchVersion) info.textContent=err.message;
  }
}
byId('full-search-form').addEventListener('submit',event=>{event.preventDefault();fullSearch(0);});
byId('full-search-prev').addEventListener('click',()=>fullSearch(Math.max(0,fullSearchOffset-10)));
byId('full-search-next').addEventListener('click',()=>fullSearch(fullSearchOffset+10));

async function summarizeClass(item, control) {
  const account = user;
  control.disabled = true;
  const area = byId('ai-summary');
  area.textContent = 'AI формирует резюме…';
  try {
    const result = await api('/api/classes/' + item.id + '/ai/summary', {method:'POST'});
    if (user === account) area.textContent = result.summary + (result.cached ? ' · из кеша' : '');
  } catch (error) {
    if (user === account) area.textContent = errorText(error);
  } finally {
    control.disabled = false;
  }
}
byId('ai-ask').addEventListener('submit', async event => {
  event.preventDefault();
  const account = user;
  const control = event.currentTarget.querySelector('button');
  const area = byId('ai-answer');
  const sources = byId('ai-sources');
  control.disabled = true;
  sources.replaceChildren();
  area.textContent = 'AI ищет ответ…';
  try {
    const result = await api('/api/ai/ask',{method:'POST',data:{question:byId('ai-question').value.trim()}});
    if (user !== account) return;
    area.textContent = result.answer + (result.cached ? ' · из кеша' : '');
    sources.replaceChildren(...result.sources.map(source => node('li', '#' + source.id + ' ' + source.title)));
  } catch (error) {
    if (user === account) area.textContent = errorText(error);
  } finally {
    control.disabled = false;
  }
});

byId('schedule-prev').addEventListener('click',()=>{ if(schedulePage>1){--schedulePage;refreshList();} });
byId('schedule-next').addEventListener('click',()=>{ if(schedulePage*scheduleLimit<scheduleTotal){++schedulePage;refreshList();} });
