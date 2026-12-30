import '../../l10n/l10n.dart';

/// Texts of the `order_detail` feature. Keys start with `orderDetail.`; the words shared with the list (statuses,
/// payment, failures) are `orders.*`.
const L10nTable orderDetailL10n = <String, L10nText>{
  'orderDetail.title': L10nText(uz: 'Buyurtma', ru: 'Заказ', en: 'Order'),
  'orderDetail.missing': L10nText(
    uz: "Bu buyurtma endi bu yerda yo'q",
    ru: 'Этого заказа здесь больше нет',
    en: 'This order is no longer here',
  ),
  'orderDetail.missing.text': L10nText(
    uz: "U boshqa filialga tegishli yoki sizga ko'rinmaydigan bo'lgan.",
    ru: 'Он относится к другому филиалу или вам больше не виден.',
    en: 'It belongs to another branch, or you can no longer see it.',
  ),
  'orderDetail.offline': L10nText(
    uz: "Internet yo'q. Buyurtmaning oxirgi ma'lum holati ko'rsatilgan.",
    ru: 'Нет интернета. Показано последнее известное состояние заказа.',
    en: 'No internet. This is the last known state of the order.',
  ),
  'orderDetail.check': L10nText(
    uz: 'Tekshirish',
    ru: 'Проверить',
    en: 'Check now',
  ),
  // --- buttons
  'orderDetail.accept': L10nText(
    uz: 'Qabul qilish',
    ru: 'Принять',
    en: 'Accept',
  ),
  'orderDetail.acceptRetry': L10nText(
    uz: 'Aloqa yomon. Bir daqiqagacha qayta urinamiz.',
    ru: 'Плохая связь. Пробуем снова, до одной минуты.',
    en: 'Bad connection. We keep trying for up to a minute.',
  ),
  'orderDetail.reject': L10nText(
    uz: 'Rad etish',
    ru: 'Отклонить',
    en: 'Reject',
  ),
  'orderDetail.cancel': L10nText(
    uz: 'Bekor qilish',
    ru: 'Отменить',
    en: 'Cancel order',
  ),
  'orderDetail.step.preparing': L10nText(
    uz: 'Tayyorlashni boshlash',
    ru: 'Начать готовить',
    en: 'Start preparing',
  ),
  'orderDetail.step.ready': L10nText(
    uz: 'Tayyor deb belgilash',
    ru: 'Отметить готовым',
    en: 'Mark as ready',
  ),
  'orderDetail.step.on_the_way': L10nText(
    uz: 'Kuryerga topshirish',
    ru: 'Передать курьеру',
    en: 'Hand to the courier',
  ),
  'orderDetail.step.delivered': L10nText(
    uz: 'Mijozga topshirish',
    ru: 'Выдать клиенту',
    en: 'Hand to the customer',
  ),
  'orderDetail.assign': L10nText(
    uz: 'Kuryer biriktirish',
    ru: 'Назначить курьера',
    en: 'Assign a courier',
  ),
  'orderDetail.assignOther': L10nText(
    uz: 'Kuryerni almashtirish',
    ru: 'Сменить курьера',
    en: 'Change courier',
  ),
  'orderDetail.deliveredAsk': L10nText(
    uz: "Buyurtma mijozning qo'lidami?",
    ru: 'Заказ уже у клиента?',
    en: 'Does the customer have the order?',
  ),
  'orderDetail.deliveredAsk.text': L10nText(
    uz: "Buyurtma yopiladi, buni ortga qaytarib bo'lmaydi.",
    ru: 'Заказ закроется, вернуть его назад нельзя.',
    en: 'The order will be closed. This cannot be undone.',
  ),
  'orderDetail.deliveredYes': L10nText(
    uz: 'Ha, topshirildi',
    ru: 'Да, выдан',
    en: 'Yes, it was handed over',
  ),
  'orderDetail.notYet': L10nText(uz: "Hali yo'q", ru: 'Ещё нет', en: 'Not yet'),
  'orderDetail.courierDoesIt': L10nText(
    uz: "Odatda buni kuryer o'z ilovasida belgilaydi.",
    ru: 'Обычно это отмечает сам курьер в своём приложении.',
    en: 'The courier usually marks this in their own app.',
  ),
  // No courier yet: whoever presses it carries the order
  'orderDetail.youCarry': L10nText(
    uz: "Kuryer biriktirilmagan. Buni bossangiz, buyurtmani o'zingiz yetkazasiz.",
    ru: 'Курьер не назначен. Если нажмёте, заказ доставите вы сами.',
    en: 'No courier is assigned. If you press this, you deliver the order yourself.',
  ),
  'orderDetail.takenBy': L10nText(
    uz: 'Buyurtmani {name} olib ketdi.',
    ru: 'Заказ уже везёт {name}.',
    en: '{name} has already taken the order.',
  ),
  'orderDetail.pos': L10nText(
    uz: 'Kassa buyurtmasi: kassada yopiladi yoki bekor qilinadi.',
    ru: 'Заказ с кассы: закрывается и отменяется на кассе.',
    en: 'A till order: it is closed or cancelled at the till.',
  ),
  // --- what is known of it
  'orderDetail.acceptedBy': L10nText(
    uz: 'Qabul qilgan: {name}',
    ru: 'Принял(а): {name}',
    en: 'Accepted by: {name}',
  ),
  'orderDetail.cancelReason': L10nText(
    uz: 'Sababi: {reason}',
    ru: 'Причина: {reason}',
    en: 'Reason: {reason}',
  ),
  'orderDetail.note': L10nText(
    uz: 'Izoh: {text}',
    ru: 'Комментарий: {text}',
    en: 'Note: {text}',
  ),
  'orderDetail.items': L10nText(uz: 'Tarkibi', ru: 'Состав', en: 'Items'),
  'orderDetail.lineReady': L10nText(uz: 'Tayyor', ru: 'Готово', en: 'Ready'),
  'orderDetail.voided': L10nText(
    uz: 'Olib tashlangan',
    ru: 'Убрано из заказа',
    en: 'Removed',
  ),
  'orderDetail.customer': L10nText(uz: 'Mijoz', ru: 'Клиент', en: 'Customer'),
  'orderDetail.customer.noName': L10nText(
    uz: "Ismi ko'rsatilmagan",
    ru: 'Имя не указано',
    en: 'No name given',
  ),
  'orderDetail.delivery': L10nText(
    uz: 'Yetkazish',
    ru: 'Доставка',
    en: 'Delivery',
  ),
  'orderDetail.km': L10nText(
    uz: '{km}\u00a0km',
    ru: '{km}\u00a0км',
    en: '{km}\u00a0km',
  ),
  'orderDetail.zone': L10nText(
    uz: 'Hudud: {name}',
    ru: 'Зона: {name}',
    en: 'Zone: {name}',
  ),
  'orderDetail.courier': L10nText(
    uz: 'Kuryer: {name}',
    ru: 'Курьер: {name}',
    en: 'Courier: {name}',
  ),
  // A store that chose "RIZQIM yetkazadi"
  'orderDetail.fleet.searching': L10nText(
    uz: 'RIZQIM kuryeri qidirilmoqda',
    ru: 'Ищем курьера RIZQIM',
    en: 'Looking for a RIZQIM courier',
  ),
  'orderDetail.fleet.found': L10nText(
    uz: 'RIZQIM kuryeri',
    ru: 'Курьер RIZQIM',
    en: 'RIZQIM courier',
  ),
  'orderDetail.fleet.named': L10nText(
    uz: 'RIZQIM kuryeri: {name}',
    ru: 'Курьер RIZQIM: {name}',
    en: 'RIZQIM courier: {name}',
  ),
  'orderDetail.fleet.yours': L10nText(
    uz: "Kuryer topilmadi, o'zingiz yetkazing",
    ru: 'Курьер не нашёлся, доставьте сами',
    en: 'No courier found, deliver it yourself',
  ),
  'orderDetail.noCourier': L10nText(
    uz: 'Kuryer hali biriktirilmagan',
    ru: 'Курьер ещё не назначен',
    en: 'No courier yet',
  ),
  'orderDetail.payment': L10nText(uz: "To'lov", ru: 'Оплата', en: 'Payment'),
  'orderDetail.subtotal': L10nText(
    uz: 'Mahsulotlar',
    ru: 'Товары',
    en: 'Items total',
  ),
  'orderDetail.discount': L10nText(
    uz: 'Chegirma',
    ru: 'Скидка',
    en: 'Discount',
  ),
  'orderDetail.deliveryPrice': L10nText(
    uz: 'Yetkazish narxi',
    ru: 'Стоимость доставки',
    en: 'Delivery fee',
  ),
  'orderDetail.serviceCharge': L10nText(
    uz: 'Xizmat haqi',
    ru: 'Обслуживание',
    en: 'Service charge',
  ),
  'orderDetail.packaging': L10nText(
    uz: 'Qadoq',
    ru: 'Упаковка',
    en: 'Packaging',
  ),
  'orderDetail.placeFee': L10nText(
    uz: 'Joy puli',
    ru: 'Плата за место',
    en: 'Place fee',
  ),
  'orderDetail.total': L10nText(uz: 'Jami', ru: 'Итого', en: 'Total'),
  'orderDetail.tillUnpaid': L10nText(
    uz: 'Puli kassada olinmagan. Buyurtmani topshirish mumkin.',
    ru: 'Деньги на кассе не приняты. Заказ можно выдать.',
    en: 'Not paid at the till yet. The order can still be handed over.',
  ),
  'orderDetail.refund.byStore': L10nText(
    uz: "Pul restoran hisobiga tushgan: uni mijozga restoraningiz o'zi qaytaradi.",
    ru: 'Деньги поступили на счёт заведения: вернуть их клиенту должно само заведение.',
    en: 'The money went to the store’s own account: your store has to give it back to the customer.',
  ),
  'orderDetail.refund.cash': L10nText(
    uz: "Pulni mijozga naqd qaytaring: kassada Smena → «Mijozga qaytariladigan pul». Kassangiz bo'lmasa, panelda belgilang.",
    ru: 'Верните деньги клиенту наличными: на кассе Smena → «Mijozga qaytariladigan pul». Если кассы нет, отметьте это в панели.',
    en: 'Give the customer the cash back: at the till, Smena → «Mijozga qaytariladigan pul». Without a till, mark it in the partner panel.',
  ),
  // Review LR, E1: the server's own sentence, the same in the panels
  'orderDetail.refund.till': L10nText(
    uz: 'Bu buyurtmaning puli kassada olingan: uni restoran kassadan qaytaradi. Summa: {sum}.',
    ru: 'Деньги за этот заказ приняты на кассе: ресторан возвращает их из кассы. Сумма: {sum}.',
    en: 'The money for this order was taken at the till: the restaurant gives it back from the till. Amount: {sum}.',
  ),
  'orderDetail.refund.done': L10nText(
    uz: 'Pul mijozga qaytarilgan.',
    ru: 'Деньги клиенту возвращены.',
    en: 'The money has been given back to the customer.',
  ),
  'orderDetail.refund.support': L10nText(
    uz: "Topshirilgan buyurtma pulini ilovadan qaytarib bo'lmaydi. RIZQIM yordamiga murojaat qiling.",
    ru: 'Деньги за выданный заказ нельзя вернуть из приложения. Обратитесь в поддержку RIZQIM.',
    en: 'Money for a finished order cannot be returned from the app. Contact RIZQIM support.',
  ),
  'orderDetail.history': L10nText(
    uz: "Buyurtma yo'li",
    ru: 'История заказа',
    en: 'Order history',
  ),
};
