'use strict';

// Учебный backend: связанные сущности, маршруты и правила записи.
const trainers = [
  { id: 1, name: 'Анна Смирнова', specialty: 'Йога' },
  { id: 2, name: 'Илья Орлов', specialty: 'Функциональные и силовые тренировки' },
  { id: 3, name: 'Мария Котова', specialty: 'Пилатес и стретчинг' }
];
const clients = [
  { id: 1, name: 'Алексей Соколов', email: 'alex@example.test', phone: '+7 900 000-00-01' },
  { id: 2, name: 'Вера Петрова', email: 'vera@example.test', phone: '+7 900 000-00-02' },
  { id: 3, name: 'Ольга Лебедева' },
  { id: 4, name: 'Денис Крылов' }
];
const demoAccounts = {
  client: { role: 'client', clientId: 1 },
  expired: { role: 'client', clientId: 2 },
  trainer: { role: 'trainer', trainerId: 2 },
  admin: { role: 'admin' }
};
const types = { group: 'Групповое', individual: 'Индивидуальное' };
const rooms = ['Зал 1', 'Зал 2', 'Зал 3'];
const statuses = { active: 'Активно', done: 'Проведено' };
const calendarFormat = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Moscow', dateStyle: 'short' });
const demoToday = calendarFormat.format(new Date());

function dateOffset(offset) {
  const date = new Date(demoToday + 'T00:00:00Z');
  date.setUTCDate(date.getUTCDate() + offset);
  return date.toISOString().slice(0, 10);
}

const memberships = [
  { id: 1, clientId: 1, type: 'Безлимитный', startDate: dateOffset(-20), endDate: dateOffset(20), status: 'active', price: 3500 },
  { id: 2, clientId: 2, type: 'Групповые тренировки', startDate: dateOffset(-31), endDate: dateOffset(-1), status: 'expired', price: 2400 }
];
const classes = [
  { id: 1, title: 'Йога', type: 'group', trainerId: 1, capacity: 6, description: 'Мягкая практика дыхания, баланса и подвижности.' },
  { id: 2, title: 'Функциональная тренировка', type: 'group', trainerId: 2, capacity: 2, description: 'Групповая тренировка на развитие силы и выносливости.' },
  { id: 3, title: 'Пилатес', type: 'group', trainerId: 3, capacity: 10, description: 'Упражнения для укрепления мышц корпуса и улучшения осанки.' },
  { id: 4, title: 'Силовая тренировка', type: 'group', trainerId: 2, capacity: 2, description: 'Базовые силовые упражнения под руководством тренера.' },
  { id: 5, title: 'Здоровая спина', type: 'individual', trainerId: 3, capacity: 1, description: 'Индивидуальная работа над подвижностью и осанкой.' },
  { id: 6, title: 'Стретчинг', type: 'group', trainerId: 3, capacity: 8, description: 'Занятие на гибкость и спокойное восстановление.' }
];
const schedule = [
  { id: 1, classId: 1, date: demoToday, startTime: '09:00', endTime: '10:00', room: 'Зал 2', status: 'active' },
  { id: 2, classId: 2, date: dateOffset(1), startTime: '11:30', endTime: '12:30', room: 'Зал 1', status: 'active' },
  { id: 3, classId: 3, date: demoToday, startTime: '15:00', endTime: '16:00', room: 'Зал 3', status: 'active' },
  { id: 4, classId: 4, date: dateOffset(1), startTime: '18:30', endTime: '19:30', room: 'Зал 1', status: 'active' },
  { id: 5, classId: 5, date: dateOffset(1), startTime: '12:00', endTime: '13:00', room: 'Зал 3', status: 'active' },
  { id: 6, classId: 6, date: dateOffset(-1), startTime: '17:00', endTime: '18:00', room: 'Зал 3', status: 'done' }
];
const bookings = [
  { id: 1, clientId: 3, classId: 2, status: 'confirmed', createdAt: dateOffset(-2) + 'T09:00:00+03:00' },
  { id: 2, clientId: 3, classId: 4, status: 'confirmed', createdAt: dateOffset(-2) + 'T09:00:00+03:00' },
  { id: 3, clientId: 4, classId: 4, status: 'confirmed', createdAt: dateOffset(-2) + 'T09:00:00+03:00' },
  { id: 4, clientId: 1, classId: 6, status: 'confirmed', createdAt: dateOffset(-3) + 'T09:00:00+03:00' }
];
let nextClassId = 7;
let nextScheduleId = 7;
let nextBookingId = 5;

function account(query) {
  return Object.hasOwn(demoAccounts, query.demo) ? demoAccounts[query.demo] : null;
}

function denied() {
  return reply(403, { error: 'Действие недоступно для этой учебной роли.' });
}

function notFound() {
  return reply(404, { error: 'Занятие не найдено.' });
}

function confirmedBookings(classId) {
  return bookings.filter(item => item.classId === classId && item.status === 'confirmed');
}

function isUpcoming(entry) {
  return entry.status === 'active' && new Date(entry.date + 'T' + entry.startTime + ':00+03:00') > new Date();
}

function classView(entry, currentAccount) {
  const item = classes.find(item => item.id === entry.classId);
  const confirmed = confirmedBookings(item.id);
  return {
    ...entry, scheduleId: entry.id, ...item,
    trainer: trainers.find(trainer => trainer.id === item.trainerId).name,
    freeSeats: item.capacity - confirmed.length,
    upcoming: isUpcoming(entry),
    myBooking: confirmed.find(booking => booking.clientId === currentAccount.clientId) ?? null
  };
}

function listSchedule(query, currentAccount) {
  const q = (query.q ?? '').trim().toLowerCase();
  return schedule.map(entry => classView(entry, currentAccount)).filter(item =>
    (currentAccount.role !== 'trainer' || item.trainerId === currentAccount.trainerId)
    && (!query.date || item.date === query.date)
    && (!query.type || item.type === query.type)
    && (!query.status || item.status === query.status)
    && [item.title, item.trainer, item.room].some(value => value.toLowerCase().includes(q))
  );
}

function isDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(value + 'T00:00:00Z');
  return !Number.isNaN(date.valueOf()) && date.toISOString().slice(0, 10) === value;
}

function saveClass(body, existingId) {
  const title = typeof body?.title === 'string' ? body.title.trim() : '';
  if (title.length < 3 || title.length > 80) {
    return reply(422, { field: 'title', error: 'Введите название от 3 до 80 символов.' });
  }
  const { type, trainerId, capacity, description, date, startTime, endTime, room, status } = body;
  const timePattern = /^(?:[01]\d|2[0-3]):[0-5]\d$/;
  if (!isDate(date) || !timePattern.test(startTime) || !timePattern.test(endTime) || startTime >= endTime) {
    return reply(422, { error: 'Укажите дату и время окончания позже начала.' });
  }
  if (!Object.hasOwn(types, type) || !trainers.some(trainer => trainer.id === trainerId)
      || !rooms.includes(room) || !Object.hasOwn(statuses, status)) {
    return reply(422, { error: 'Проверьте тип, тренера, зал и статус.' });
  }
  if (!Number.isInteger(capacity) || capacity < 1 || capacity > 100
      || typeof description !== 'string' || description.trim().length === 0 || description.length > 500) {
    return reply(422, { error: 'Укажите вместимость от 1 до 100 и заполните описание (до 500 символов).' });
  }
  if (confirmedBookings(existingId).length > capacity) {
    return reply(409, { error: 'Вместимость меньше числа записанных клиентов.' });
  }
  const conflict = status === 'active' && schedule.some(entry => entry.classId !== existingId
    && entry.status === 'active' && entry.date === date && startTime < entry.endTime && endTime > entry.startTime
    && (entry.room === room || classes.find(item => item.id === entry.classId).trainerId === trainerId));
  if (conflict) return reply(409, { error: 'Зал или тренер уже занят в это время.' });

  const classData = { title, type, trainerId, capacity, description: description.trim() };
  const scheduleData = { date, startTime, endTime, room, status };
  if (existingId) {
    Object.assign(classes.find(item => item.id === existingId), classData);
    const entry = schedule.find(item => item.classId === existingId);
    Object.assign(entry, scheduleData);
    return classView(entry, demoAccounts.admin);
  }

  const classId = nextClassId++;
  const entry = { id: nextScheduleId++, classId, ...scheduleData };
  classes.unshift({ id: classId, ...classData });
  schedule.unshift(entry);
  return reply(201, classView(entry, demoAccounts.admin));
}

function hasValidMembership(membership, date) {
  return membership?.status === 'active' && membership.startDate <= demoToday
    && membership.endDate >= demoToday && membership.startDate <= date && membership.endDate >= date;
}

function bookClass(classId, clientId) {
  const entry = schedule.find(item => item.classId === classId);
  if (!entry) return notFound();
  if (!isUpcoming(entry)) {
    return reply(409, { error: 'Запись на это занятие закрыта.' });
  }
  const membership = memberships.find(item => item.clientId === clientId);
  if (!hasValidMembership(membership, entry.date)) {
    return reply(403, { error: 'Для записи нужен действующий абонемент на дату занятия.' });
  }
  const confirmed = confirmedBookings(classId);
  if (confirmed.some(item => item.clientId === clientId)) {
    return reply(409, { error: 'Вы уже записаны на это занятие.' });
  }
  if (confirmed.length >= classes.find(item => item.id === classId).capacity) {
    return reply(409, { error: 'На занятии нет свободных мест.' });
  }
  // Проверки и вставка выполняются синхронно, одним вызовом обработчика в пределах вкладки.
  const booking = { id: nextBookingId++, clientId, classId, status: 'confirmed', createdAt: new Date().toISOString() };
  bookings.push(booking);
  return { booking, class: classView(entry, { clientId }) };
}

function cancelBooking(classId, clientId) {
  const entry = schedule.find(item => item.classId === classId);
  if (!entry) return notFound();
  const booking = confirmedBookings(classId).find(item => item.clientId === clientId);
  if (!booking) return reply(404, { error: 'У вас нет подтверждённой записи на это занятие.' });
  if (!isUpcoming(entry)) {
    return reply(409, { error: 'Запись на прошедшее занятие нельзя отменить.' });
  }
  booking.status = 'cancelled';
  return { booking, class: classView(entry, { clientId }) };
}

const ROUTES = {
  'GET /api/schedule'(query) {
    const actor = account(query);
    return actor && actor.role !== 'trainer' ? listSchedule(query, actor) : denied();
  },
  'GET /api/trainer/classes'(query) {
    const actor = account(query);
    return actor?.role === 'trainer' ? listSchedule(query, actor) : denied();
  },
  'GET /api/trainer/classes/:id/participants'(query, body, params) {
    const actor = account(query);
    const item = classes.find(item => item.id === Number(params.id));
    if (actor?.role !== 'trainer') return denied();
    if (!item) return notFound();
    if (item.trainerId !== actor.trainerId) return denied();
    return confirmedBookings(item.id).map(booking => ({
      id: booking.id, name: clients.find(client => client.id === booking.clientId).name, status: booking.status
    }));
  },
  'GET /api/memberships/me'(query) {
    const actor = account(query);
    if (actor?.role !== 'client') return denied();
    return {
      client: clients.find(item => item.id === actor.clientId),
      membership: memberships.find(item => item.clientId === actor.clientId) ?? null
    };
  },
  'GET /api/bookings/me'(query) {
    const actor = account(query);
    if (actor?.role !== 'client') return denied();
    return bookings.filter(item => item.clientId === actor.clientId).map(booking => {
      const entry = schedule.find(item => item.classId === booking.classId);
      return {
        ...booking, class: classView(entry, actor)
      };
    });
  },
  'POST /api/classes/:id/book'(query, body, params) {
    const actor = account(query);
    return actor?.role === 'client' ? bookClass(Number(params.id), actor.clientId) : denied();
  },
  'DELETE /api/classes/:id/book'(query, body, params) {
    const actor = account(query);
    return actor?.role === 'client' ? cancelBooking(Number(params.id), actor.clientId) : denied();
  },
  'POST /api/admin/classes'(query, body) {
    return account(query)?.role === 'admin' ? saveClass(body) : denied();
  },
  'PUT /api/admin/classes/:id'(query, body, params) {
    if (account(query)?.role !== 'admin') return denied();
    const id = Number(params.id);
    return classes.some(item => item.id === id) ? saveClass(body, id) : notFound();
  },
  'DELETE /api/admin/classes/:id'(query, body, params) {
    if (account(query)?.role !== 'admin') return denied();
    const id = Number(params.id);
    const index = classes.findIndex(item => item.id === id);
    if (index < 0) return notFound();
    if (bookings.some(item => item.classId === id)) {
      return reply(409, { error: 'У занятия есть история записей. Сохраните его в расписании.' });
    }
    classes.splice(index, 1);
    schedule.splice(schedule.findIndex(item => item.classId === id), 1);
    return reply(204);
  }
};
