import '../../l10n/l10n.dart';

/// Texts of the `orders` feature, and the words every order screen shares (statuses, payment, reasons, failures). Keys
/// start with `orders.`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable ordersL10n = <String, L10nText>{
  // --- the list
  'orders.tab.new': L10nText(uz: 'Yangi', ru: 'Новые', en: 'New'),
  'orders.tab.active': L10nText(uz: 'Faol', ru: 'В работе', en: 'Active'),
  'orders.tab.history': L10nText(uz: 'Bugun', ru: 'Сегодня', en: 'Today'),
  'orders.search': L10nText(
    uz: "Raqam bo'yicha qidirish",
    ru: 'Поиск по номеру',
    en: 'Search by number',
  ),
  'orders.newBar': L10nText(
    uz: 'Yangi buyurtma: {n} ta. Kutmoqda: {time}',
    ru: 'Новых заказов: {n}. Ждёт: {time}',
    en: 'New orders: {n}. Waiting: {time}',
  ),
  // For a screen reader: the time that goes on is not said again every second
  'orders.newBar.count': L10nText(
    uz: 'Yangi buyurtma: {n} ta',
    ru: 'Новых заказов: {n}',
    en: 'New orders: {n}',
  ),
  'orders.elsewhereBar': L10nText(
    uz: 'Boshqa filiallarda yangi buyurtma: {n} ta',
    ru: 'Новых заказов в других филиалах: {n}',
    en: 'New orders in other branches: {n}',
  ),
  'orders.empty.newHere': L10nText(
    uz: "Bu filialda yangi buyurtma yo'q",
    ru: 'В этом филиале новых заказов нет',
    en: 'No new orders in this branch',
  ),
  'orders.empty.new': L10nText(
    uz: "Yangi buyurtma yo'q",
    ru: 'Новых заказов нет',
    en: 'No new orders',
  ),
  'orders.empty.new.text': L10nText(
    uz: "Yangi buyurtma kelsa, shu yerda ko'rinadi.",
    ru: 'Новый заказ сразу появится здесь.',
    en: 'A new order will appear here at once.',
  ),
  'orders.empty.active': L10nText(
    uz: "Faol buyurtma yo'q",
    ru: 'Заказов в работе нет',
    en: 'No active orders',
  ),
  'orders.empty.active.text': L10nText(
    uz: 'Qabul qilingan buyurtmalar yakunlanguncha shu yerda turadi.',
    ru: 'Принятые заказы остаются здесь, пока не завершатся.',
    en: 'Accepted orders stay here until they are finished.',
  ),
  'orders.empty.history': L10nText(
    uz: "Bugun hali buyurtma bo'lmagan",
    ru: 'Сегодня заказов ещё не было',
    en: 'No orders today yet',
  ),
  'orders.history.since': L10nText(
    uz: "Soat 00:00 dan beri kelganlar. Oldingilarini raqami bo'yicha qidiring.",
    ru: 'Поступившие с 00:00. Более ранние ищите по номеру.',
    en: 'Orders since 00:00. Search for earlier ones by number.',
  ),
  'orders.empty.showActive': L10nText(
    uz: 'Faol buyurtmalar: {n} ta',
    ru: 'Заказов в работе: {n}',
    en: 'Active orders: {n}',
  ),
  'orders.loading': L10nText(
    uz: 'Buyurtmalar yuklanmoqda',
    ru: 'Загружаем заказы',
    en: 'Loading orders',
  ),
  'orders.more': L10nText(
    uz: "Yana ko'rsatish",
    ru: 'Показать ещё',
    en: 'Show more',
  ),
  'orders.stale': L10nText(
    uz: "Ro'yxatni yangilab bo'lmadi. U eskirgan bo'lishi mumkin.",
    ru: 'Не удалось обновить список. Он может быть устаревшим.',
    en: 'The list could not be updated. It may be out of date.',
  ),
  'orders.noRights': L10nText(
    uz: "Buyurtmalarni ko'rishga ruxsat yo'q",
    ru: 'Нет доступа к заказам',
    en: 'You have no access to orders',
  ),
  'orders.noRights.text': L10nText(
    uz: "Ruxsatni restoran egasi beradi.",
    ru: 'Доступ даёт владелец заведения.',
    en: 'The store owner can give you access.',
  ),
  'orders.accepting': L10nText(
    uz: 'Qabul qilinmoqda',
    ru: 'Принимаем',
    en: 'Accepting',
  ),
  'orders.result': L10nText(
    uz: '{code}: {text}',
    ru: '{code}: {text}',
    en: '{code}: {text}',
  ),
  // --- search
  'orders.search.title': L10nText(
    uz: 'Buyurtmani topish',
    ru: 'Найти заказ',
    en: 'Find an order',
  ),
  'orders.search.field': L10nText(
    uz: 'Buyurtma raqami',
    ru: 'Номер заказа',
    en: 'Order number',
  ),
  'orders.search.clear': L10nText(uz: 'Tozalash', ru: 'Очистить', en: 'Clear'),
  'orders.search.hint': L10nText(
    uz: 'Raqamni boshidan yozing. Yakunlangan buyurtmalar ham qidiriladi.',
    ru: 'Введите номер с начала. Ищем и среди завершённых заказов.',
    en: 'Type the number from its start. Finished orders are searched too.',
  ),
  'orders.search.none': L10nText(
    uz: 'Topilmadi',
    ru: 'Ничего не найдено',
    en: 'Nothing found',
  ),
  'orders.search.none.text': L10nText(
    uz: 'Raqamni boshidan yozganingizni tekshiring.',
    ru: 'Проверьте, что номер введён с начала.',
    en: 'Check that you typed the number from its start.',
  ),
  // --- time
  'orders.span.seconds': L10nText(uz: '{n} soniya', ru: '{n} сек', en: '{n} s'),
  'orders.span.minutes': L10nText(
    uz: '{n} daqiqa',
    ru: '{n} мин',
    en: '{n} min',
  ),
  'orders.span.hours': L10nText(
    uz: '{h} soat {n} daqiqa',
    ru: '{h} ч {n} мин',
    en: '{h} h {n} min',
  ),
  'orders.waits': L10nText(
    uz: 'Kutmoqda: {time}',
    ru: 'Ждёт: {time}',
    en: 'Waiting: {time}',
  ),
  'orders.at': L10nText(
    uz: 'Kelgan vaqti: {time}',
    ru: 'Поступил в {time}',
    en: 'Placed at {time}',
  ),
  // --- statuses, as the staff reads them
  'orders.status.new': L10nText(uz: 'Yangi', ru: 'Новый', en: 'New'),
  'orders.status.accepted': L10nText(
    uz: 'Qabul qilindi',
    ru: 'Принят',
    en: 'Accepted',
  ),
  'orders.status.preparing': L10nText(
    uz: 'Tayyorlanmoqda',
    ru: 'Готовится',
    en: 'Preparing',
  ),
  'orders.status.ready': L10nText(uz: 'Tayyor', ru: 'Готов', en: 'Ready'),
  'orders.status.courier_assigned': L10nText(
    uz: 'Kuryer biriktirildi',
    ru: 'Курьер назначен',
    en: 'Courier assigned',
  ),
  'orders.status.on_the_way': L10nText(
    uz: "Yo'lda",
    ru: 'В пути',
    en: 'On the way',
  ),
  'orders.status.delivery': L10nText(
    uz: "Yo'lda",
    ru: 'В пути',
    en: 'On the way',
  ),
  'orders.status.delivered': L10nText(
    uz: 'Yetkazildi',
    ru: 'Доставлен',
    en: 'Delivered',
  ),
  // `delivered` of a pickup order: it was collected at the counter
  'orders.status.handedOver': L10nText(
    uz: 'Topshirildi',
    ru: 'Выдан',
    en: 'Handed over',
  ),
  // A count over both kinds of order
  'orders.status.deliveredAny': L10nText(
    uz: 'Yetkazildi / topshirildi',
    ru: 'Доставлен / выдан',
    en: 'Delivered / handed over',
  ),
  'orders.status.canceled': L10nText(
    uz: 'Bekor qilindi',
    ru: 'Отменён',
    en: 'Cancelled',
  ),
  'orders.status.rejected': L10nText(
    uz: 'Rad etildi',
    ru: 'Отклонён',
    en: 'Rejected',
  ),
  'orders.status.refunded': L10nText(
    uz: 'Pul qaytarildi',
    ru: 'Деньги возвращены',
    en: 'Refunded',
  ),
  // --- types and payment
  'orders.type.delivery': L10nText(
    uz: 'Yetkazish',
    ru: 'Доставка',
    en: 'Delivery',
  ),
  'orders.type.pickup': L10nText(
    uz: 'Olib ketish',
    ru: 'Самовывоз',
    en: 'Pickup',
  ),
  'orders.type.dine_in': L10nText(uz: 'Zalda', ru: 'В зале', en: 'Dine-in'),
  'orders.pay.cash': L10nText(uz: 'Naqd pul', ru: 'Наличные', en: 'Cash'),
  'orders.pay.card': L10nText(uz: 'Karta', ru: 'Карта', en: 'Card'),
  'orders.pay.click': L10nText(uz: 'Click', ru: 'Click', en: 'Click'),
  'orders.pay.payme': L10nText(uz: 'Payme', ru: 'Payme', en: 'Payme'),
  'orders.pay.uzum': L10nText(uz: 'Uzum', ru: 'Uzum', en: 'Uzum'),
  'orders.pay.paynet': L10nText(uz: 'Paynet', ru: 'Paynet', en: 'Paynet'),
  'orders.pay.paylov': L10nText(uz: 'Paylov', ru: 'Paylov', en: 'Paylov'),
  'orders.pay.keshbek': L10nText(uz: 'Keshbek', ru: 'Кешбэк', en: 'Cashback'),
  'orders.pickupLater': L10nText(
    uz: 'Keyinroq olib ketadi: {time}',
    ru: 'Заберут позже: {time}',
    en: 'Picked up later: {time}',
  ),
  'orders.pickupLater.cook': L10nText(
    uz: 'Tayyorlashni boshlash vaqti: {time}',
    ru: 'Начать готовить: {time}',
    en: 'Start cooking: {time}',
  ),
  'orders.paid.pending': L10nText(
    uz: "To'lanmagan",
    ru: 'Не оплачен',
    en: 'Not paid',
  ),
  'orders.paid.awaited': L10nText(
    uz: "To'lov kutilmoqda",
    ru: 'Ждём оплату',
    en: 'Awaiting payment',
  ),
  'orders.paid.paid': L10nText(uz: "To'langan", ru: 'Оплачен', en: 'Paid'),
  'orders.paid.failed': L10nText(
    uz: "To'lov o'tmadi",
    ru: 'Оплата не прошла',
    en: 'Payment failed',
  ),
  'orders.paid.cancelled': L10nText(
    uz: "To'lov bekor qilingan",
    ru: 'Оплата отменена',
    en: 'Payment cancelled',
  ),
  'orders.paid.expired': L10nText(
    uz: "To'lov muddati o'tgan",
    ru: 'Срок оплаты истёк',
    en: 'Payment expired',
  ),
  'orders.paid.refunded': L10nText(
    uz: 'Pul qaytarilgan',
    ru: 'Деньги возвращены',
    en: 'Refunded',
  ),
  // --- why an order is cancelled (App\Enums\CancelReason)
  'orders.reason.customer_request': L10nText(
    uz: "Mijoz so'radi",
    ru: 'По просьбе клиента',
    en: 'The customer asked',
  ),
  'orders.reason.no_show': L10nText(
    uz: 'Mijoz kelmadi',
    ru: 'Клиент не пришёл',
    en: 'The customer did not come',
  ),
  'orders.reason.out_of_stock': L10nText(
    uz: 'Mahsulot qolmagan',
    ru: 'Нет в наличии',
    en: 'Out of stock',
  ),
  'orders.reason.store_closed': L10nText(
    uz: "Restoran yopiq",
    ru: 'Заведение закрыто',
    en: 'The store is closed',
  ),
  'orders.reason.courier_unavailable': L10nText(
    uz: "Kuryer yo'q",
    ru: 'Нет курьера',
    en: 'No courier',
  ),
  'orders.reason.payment_timeout': L10nText(
    uz: "To'lov muddati o'tdi",
    ru: 'Время оплаты истекло',
    en: 'The payment timed out',
  ),
  'orders.reason.other': L10nText(
    uz: 'Boshqa sabab',
    ru: 'Другая причина',
    en: 'Another reason',
  ),
  'orders.reason.delivery_failed_absent': L10nText(
    uz: "Yetkazib bo'lmadi: mijoz topilmadi",
    ru: 'Не доставлен: клиент не найден',
    en: 'Not delivered: customer not found',
  ),
  'orders.reason.delivery_failed_refused': L10nText(
    uz: "Yetkazib bo'lmadi: mijoz olmadi",
    ru: 'Не доставлен: клиент не взял заказ',
    en: 'Not delivered: the customer did not take it',
  ),
  'orders.reason.delivery_failed_address': L10nText(
    uz: "Yetkazib bo'lmadi: manzil noto'g'ri",
    ru: 'Не доставлен: неверный адрес',
    en: 'Not delivered: wrong address',
  ),
  // --- how "Qabul" ended
  'orders.accept.done': L10nText(
    uz: 'Buyurtma qabul qilindi',
    ru: 'Заказ принят',
    en: 'The order is accepted',
  ),
  'orders.accept.byOther': L10nText(
    uz: '{name} qabul qildi',
    ru: 'Уже принят: {name}',
    en: 'Already accepted by {name}',
  ),
  'orders.accept.cancelled': L10nText(
    uz: 'Qabul qilinmadi: buyurtma endi «{status}»',
    ru: 'Не принят: заказ уже «{status}»',
    en: 'Not accepted: the order is now “{status}”',
  ),
  'orders.accept.unknown': L10nText(
    uz: "Serverdan javob kelmadi. Buyurtma qabul qilingan-qilinmagani noma'lum: ro'yxatni tekshiring.",
    ru: 'Сервер не ответил. Неизвестно, принят ли заказ: проверьте список.',
    en: 'The server did not answer. We do not know if the order is accepted: check the list.',
  ),
  // --- failures
  'orders.error.network': L10nText(
    uz: "Internet yo'q. Aloqani tekshiring.",
    ru: 'Нет интернета. Проверьте связь.',
    en: 'No internet. Check the connection.',
  ),
  'orders.error.server': L10nText(
    uz: 'Server javob bermayapti. Birozdan keyin qayta urining.',
    ru: 'Сервер не отвечает. Попробуйте чуть позже.',
    en: 'The server is not answering. Try again a little later.',
  ),
  'orders.error.often': L10nText(
    uz: "So'rovlar juda ko'p. Bir daqiqadan keyin qayta urining.",
    ru: 'Слишком много запросов. Попробуйте через минуту.',
    en: 'Too many requests. Try again in a minute.',
  ),
  'orders.error.signedOut': L10nText(
    uz: 'Kirish muddati tugagan. Ilovaga qayta kiring.',
    ru: 'Вход устарел. Войдите в приложение снова.',
    en: 'Your sign-in has ended. Sign in again.',
  ),
  'orders.error.unknown': L10nText(
    uz: "Javob kelmadi. O'zgarish saqlangan-saqlanmagani noma'lum: buyurtma holatiga qarang.",
    ru: 'Ответа нет. Неизвестно, сохранилось ли изменение: посмотрите статус заказа.',
    en: 'No answer. We do not know if the change was saved: look at the order status.',
  ),
  'orders.error.stale': L10nText(
    uz: "Buyurtma shu orada o'zgardi. Hozir: «{status}».",
    ru: 'Заказ за это время изменился. Сейчас: «{status}».',
    en: 'The order has changed meanwhile. Now: “{status}”.',
  ),
  'orders.error.money': L10nText(
    uz: "Buyurtma to'lovi shu orada o'zgardi. Pul haqidagi yangi matnni o'qib, qaytadan tasdiqlang.",
    ru: 'Оплата заказа за это время изменилась. Прочитайте новый текст о деньгах и подтвердите ещё раз.',
    en: 'The payment of the order has changed meanwhile. Read the new text about the money and confirm again.',
  ),
  'orders.error.forbidden': L10nText(
    uz: "Sizda bu amalga ruxsat yo'q.",
    ru: 'У вас нет прав на это действие.',
    en: 'You are not allowed to do this.',
  ),
  'orders.error.gone': L10nText(
    uz: "Bu buyurtma endi sizga ko'rinmaydi.",
    ru: 'Этот заказ вам больше не виден.',
    en: 'You can no longer see this order.',
  ),
  'orders.error.pos': L10nText(
    uz: 'Bu kassa buyurtmasi: u faqat kassada yopiladi yoki bekor qilinadi.',
    ru: 'Это заказ с кассы: закрыть или отменить его можно только на кассе.',
    en: 'This order was made at the till: it can only be closed or cancelled there.',
  ),
  'orders.error.courier': L10nText(
    uz: 'Avval kuryer biriktiring.',
    ru: 'Сначала назначьте курьера.',
    en: 'Assign a courier first.',
  ),
  'orders.error.cashLimit.named': L10nText(
    uz: "Buyurtma yo'lga chiqmadi. Kuryer {name} avval {due} topshirishi kerak. Pulni kassada, panelda, Mini App yoki Telegramda qabul qiling, keyin qayta bosing.",
    ru: 'Заказ не отправлен. Сначала курьер {name} должен сдать {due}. Примите деньги на кассе, в панели, Mini App или Telegram и нажмите снова.',
    en: 'The order has not gone out. The courier {name} has to pay in {due} first. Take the money at the till, in the panel, the Mini App or Telegram, then press again.',
  ),
  'orders.error.cashLimit': L10nText(
    uz: "Buyurtma yo'lga chiqmadi. Kuryer avval {due} topshirishi kerak. Pulni kassada, panelda, Mini App yoki Telegramda qabul qiling, keyin qayta bosing.",
    ru: 'Заказ не отправлен. Сначала курьер должен сдать {due}. Примите деньги на кассе, в панели, Mini App или Telegram и нажмите снова.',
    en: 'The order has not gone out. The courier has to pay in {due} first. Take the money at the till, in the panel, the Mini App or Telegram, then press again.',
  ),
  'orders.error.cashLimit.assign': L10nText(
    uz: "Buyurtma yo'lga chiqmadi: unga hali kuryer biriktirilmagan. Avval kuryer biriktiring.",
    ru: 'Заказ не отправлен: курьер ещё не назначен. Сначала назначьте курьера.',
    en: 'The order has not gone out: it has no courier yet. Assign a courier first.',
  ),
  'orders.error.busy': L10nText(
    uz: "Kuryerning hisobi hozir band. Hech narsa o'zgarmadi. Birozdan keyin qayta bosing.",
    ru: 'Счёт курьера сейчас занят. Ничего не изменилось. Нажмите снова чуть позже.',
    en: 'The courier’s account is in use right now. Nothing has changed. Press again in a moment.',
  ),
  'orders.error.refused': L10nText(
    uz: 'Server bu amalni qabul qilmadi.',
    ru: 'Сервер не принял это действие.',
    en: 'The server did not accept this.',
  ),
  // --- calling
  'orders.call': L10nText(uz: "Qo'ng'iroq qilish", ru: 'Позвонить', en: 'Call'),
  'orders.call.failed': L10nText(
    uz: 'Telefon ilovasi ochilmadi. Raqam: {phone}',
    ru: 'Не удалось открыть телефон. Номер: {phone}',
    en: 'The phone app did not open. Number: {phone}',
  ),
  'orders.back': L10nText(
    uz: "Ro'yxatga qaytish",
    ru: 'Вернуться к списку',
    en: 'Back to the list',
  ),
};
