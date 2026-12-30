import type { Localized } from '@rizqim/staff';

// Phase 7 (K1): the words of the delivery decisions and of the customer's code in the staff screens. What a decision does
// and what happens to the money is the package's (@rizqim/staff i18n/dispatch.ts), the same as in the panel.
export const DELIVERY_TEXT = {
  section: { uz: 'Yetkazish', ru: 'Доставка', en: 'Delivery' },
  loading: { uz: 'Yuklanmoqda…', ru: 'Загрузка…', en: 'Loading…' },
  loadError: { uz: "Yetkazish ma'lumoti yuklanmadi", ru: 'Данные о доставке не загрузились', en: 'The delivery did not load' },
  stale: { uz: "Aloqa yo'q: ma'lumot eski bo'lishi mumkin.", ru: 'Нет связи: данные могли устареть.', en: 'No connection: this may be out of date.' },
  courier: { uz: 'Kuryer: {{name}}', ru: 'Курьер: {{name}}', en: 'Courier: {{name}}' },
  noCourier: { uz: "Kuryer yo'q", ru: 'Курьера нет', en: 'No courier' },
  handover: { uz: 'Ovqatni hozir ushlab turgan: {{name}}', ru: 'Еда сейчас у: {{name}}', en: 'The food is still with: {{name}}' },
  actions: { uz: 'Yetkazish: qaror', ru: 'Доставка: решение', en: 'Delivery: decision' },
  done: { uz: 'Bajarildi. Endi: {{state}}.', ru: 'Готово. Теперь: {{state}}.', en: 'Done. Now: {{state}}.' },
  back: { uz: 'Orqaga', ru: 'Назад', en: 'Back' },
  close: { uz: 'Yopish', ru: 'Закрыть', en: 'Close' },
  reason: { uz: 'Sababi', ru: 'Причина', en: 'Reason' },
  reasonHint: { uz: 'Kamida 3 ta harf. Harakatlar jurnalida qoladi.', ru: 'Не меньше 3 букв. Останется в журнале действий.', en: 'At least 3 letters. It stays in the activity log.' },
  reasonShort: { uz: 'Sababini yozing (kamida 3 ta harf).', ru: 'Напишите причину (не меньше 3 букв).', en: 'Write the reason (at least 3 letters).' },
  note: { uz: 'Izoh (ixtiyoriy)', ru: 'Комментарий (необязательно)', en: 'Note (optional)' },
  couriers: { uz: 'Kuryer', ru: 'Курьер', en: 'Courier' },
  couriersError: { uz: "Kuryerlar ro'yxati yuklanmadi", ru: 'Список курьеров не загрузился', en: 'The couriers did not load' },
  couriersNone: { uz: "Beradigan boshqa kuryer yo'q.", ru: 'Другого курьера нет.', en: 'There is no other courier.' },
  couriersPick: { uz: 'Kuryerni tanlang.', ru: 'Выберите курьера.', en: 'Choose a courier.' },
  onShift: { uz: "smenada, qo'lida {{n}} ta buyurtma", ru: 'на смене, заказов на руках: {{n}}', en: 'on shift, orders in hand: {{n}}' },
  offShift: { uz: "smenada emas: qo'ng'iroq qilib ayting", ru: 'не на смене: позвоните и скажите', en: 'not on shift: call and tell them' },

  // The courier at the door of a store that hands over by code
  codeTitle: { uz: '{{code}}: mijoz kodi', ru: '{{code}}: код клиента', en: "{{code}}: the customer's code" },
  codeText: {
    uz: "Mijozdan 4 xonali kodni so'rang: u mijozning ilovasida, buyurtmasida yozilgan. Ovqatni kod to'g'ri chiqqach bering.",
    ru: 'Попросите у клиента код из 4 цифр: он написан в заказе в приложении клиента. Отдайте еду, когда код подойдет.',
    en: 'Ask the customer for the 4-digit code: it is on the order in their app. Hand the food over once the code is right.',
  },
  codeNoApp: {
    uz: "Mijozda ilova bo'lmasa (buyurtma telefon yoki kassa orqali berilgan), unda kod ham yo'q. Restoranga qo'ng'iroq qiling: topshirilganini restoran tasdiqlaydi.",
    ru: 'Если у клиента нет приложения (заказ сделан по телефону или на кассе), кода у него нет. Позвоните в заведение: вручение подтвердят там.',
    en: 'A customer without the app (the order came by phone or at the till) has no code. Call the store: they will confirm the delivery.',
  },
  codeLabel: { uz: 'Kod', ru: 'Код', en: 'Code' },
  codeSubmit: { uz: 'Topshirdim', ru: 'Передал', en: 'Handed over' },
  codeShort: { uz: '4 ta raqamni kiriting.', ru: 'Введите 4 цифры.', en: 'Enter the 4 digits.' },
  codeWrong: { uz: "Kod noto'g'ri. Yana {{n}} marta urinish mumkin.", ru: 'Код неверный. Осталось попыток: {{n}}.', en: 'Wrong code. Tries left: {{n}}.' },
  codeWrongPlain: { uz: "Kod noto'g'ri.", ru: 'Код неверный.', en: 'Wrong code.' },
  codeLocked: {
    uz: "Kod 5 marta noto'g'ri kiritildi. Restoranga qo'ng'iroq qiling: topshirilganini restoran tasdiqlaydi.",
    ru: 'Код 5 раз введен неверно. Позвоните в заведение: вручение подтвердят там.',
    en: 'The code was wrong 5 times. Call the store: they will confirm the delivery.',
  },
  codeRefused: {
    uz: "Bu buyurtmani shu yerdan yopib bo'lmadi: u o'zgargan yoki endi sizda emas. Buyurtmalar ro'yxatini qarang yoki restoranga qo'ng'iroq qiling.",
    ru: 'Отсюда этот заказ закрыть не получилось: он изменился или уже не у вас. Посмотрите список заказов или позвоните в заведение.',
    en: 'This order could not be closed from here: it has changed or is no longer yours. Look at the list of orders or call the store.',
  },
  codeSlow: { uz: "Juda ko'p urinish. Bir daqiqadan keyin yana bosing.", ru: 'Слишком много попыток. Нажмите еще раз через минуту.', en: 'Too many attempts. Press again in a minute.' },
  codeFailed: { uz: "Yuborilmadi. Internetni tekshirib, yana bosing.", ru: 'Не отправлено. Проверьте интернет и нажмите еще раз.', en: 'Not sent. Check the connection and press again.' },
} satisfies Record<string, Localized>;
