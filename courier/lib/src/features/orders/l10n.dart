import '../../l10n/l10n.dart';

/// Texts of the `orders` feature (wave K1-A3). Keys start with `orders.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable ordersL10n = <String, L10nText>{
  'orders.title': L10nText(uz: 'Buyurtmalar', ru: 'Заказы', en: 'Orders'),
  'orders.code': L10nText(uz: '№ {code}', ru: '№ {code}', en: 'No. {code}'),
  'orders.empty.title': L10nText(
    uz: "Hozir buyurtma yo'q",
    ru: 'Сейчас заказов нет',
    en: 'No orders right now',
  ),
  'orders.empty.text': L10nText(
    uz: 'Yangi buyurtma kelsa, telefon jiringlaydi.',
    ru: 'Когда придёт заказ, телефон зазвонит.',
    en: 'The phone rings when an order comes.',
  ),
  'orders.noShift.title': L10nText(
    uz: 'Smena yopiq',
    ru: 'Смена закрыта',
    en: 'Off shift',
  ),
  'orders.noShift.text': L10nText(
    uz: 'Buyurtma olish uchun smenani boshlang.',
    ru: 'Чтобы получать заказы, начните смену.',
    en: 'Start your shift to get orders.',
  ),
  'orders.noShift.open': L10nText(
    uz: "Smenaga o'tish",
    ru: 'Перейти к смене',
    en: 'Go to the shift',
  ),
  'orders.state.offered': L10nText(
    uz: 'Yangi buyurtma',
    ru: 'Новый заказ',
    en: 'New order',
  ),
  'orders.state.accepted': L10nText(
    uz: 'Filialdan oling',
    ru: 'Заберите в филиале',
    en: 'Pick up at the branch',
  ),
  'orders.state.pickedUp': L10nText(
    uz: "Yo'lda",
    ru: 'В пути',
    en: 'On the way',
  ),
  'orders.state.atCustomer': L10nText(
    uz: 'Mijoz oldida',
    ru: 'У клиента',
    en: 'At the customer',
  ),
  'orders.state.failed': L10nText(
    uz: "Yetkazib bo'lmadi",
    ru: 'Не удалось доставить',
    en: 'Could not deliver',
  ),
  'orders.state.returned': L10nText(
    uz: "Restoran qarori kutilmoqda",
    ru: 'Ждём решения заведения',
    en: 'Waiting for the store',
  ),
  'orders.state.delivered': L10nText(
    uz: 'Yetkazildi',
    ru: 'Доставлен',
    en: 'Delivered',
  ),
  'orders.state.canceled': L10nText(
    uz: 'Bekor qilindi',
    ru: 'Отменён',
    en: 'Cancelled',
  ),
  'orders.state.bringBack': L10nText(
    uz: 'Ovqatni qaytaring',
    ru: 'Верните еду',
    en: 'Bring the food back',
  ),
  'orders.state.takeOver': L10nText(
    uz: 'Boshqa kuryerdan oling',
    ru: 'Заберите у другого курьера',
    en: 'Take it from another courier',
  ),
  'orders.state.giveAway': L10nText(
    uz: 'Boshqa kuryerga bering',
    ru: 'Передайте другому курьеру',
    en: 'Give it to another courier',
  ),
  'orders.state.unknown': L10nText(
    uz: "Holati noma'lum",
    ru: 'Неизвестное состояние',
    en: 'Unknown state',
  ),
  'orders.trip': L10nText(
    uz: '~{km} km, ~{minutes} daqiqa',
    ru: '~{km} км, ~{minutes} мин',
    en: '~{km} km, ~{minutes} min',
  ),
  'orders.door.entrance': L10nText(
    uz: '{value}-kirish',
    ru: 'подъезд {value}',
    en: 'entrance {value}',
  ),
  'orders.door.floor': L10nText(
    uz: '{value}-qavat',
    ru: 'этаж {value}',
    en: 'floor {value}',
  ),
  'orders.door.apartment': L10nText(
    uz: '{value}-xonadon',
    ru: 'кв. {value}',
    en: 'flat {value}',
  ),
  'orders.money.collect': L10nText(
    uz: 'Mijozdan oling',
    ru: 'Возьмите с клиента',
    en: 'Take from the customer',
  ),
  'orders.money.paid': L10nText(uz: "To'langan", ru: 'Оплачено', en: 'Paid'),
  'orders.money.paid.text': L10nText(
    uz: 'Mijozdan pul olmang',
    ru: 'Денег с клиента не берите',
    en: 'Take no money from the customer',
  ),
  'orders.money.unpaid': L10nText(
    uz: "To'lov o'tmagan",
    ru: 'Оплата не прошла',
    en: 'Not paid yet',
  ),
  'orders.money.unpaid.text': L10nText(
    uz: "Naqd pul olmang. Topshirishdan oldin restoranga qo'ng'iroq qiling.",
    ru: 'Наличные не берите. Перед вручением позвоните в заведение.',
    en: 'Take no cash. Call the store before you hand it over.',
  ),
  'orders.fail.absent': L10nText(
    uz: "Mijoz yo'q yoki javob bermayapti",
    ru: 'Клиента нет или он не отвечает',
    en: 'Nobody there or no answer',
  ),
  'orders.fail.refused': L10nText(
    uz: 'Mijoz ovqatni olmadi',
    ru: 'Клиент не взял заказ',
    en: 'The customer refused the food',
  ),
  'orders.fail.wrongAddress': L10nText(
    uz: "Manzil noto'g'ri yoki topilmadi",
    ru: 'Адрес неверный или не найден',
    en: 'The address is wrong or not found',
  ),
  'orders.fail.other': L10nText(
    uz: 'Boshqa sabab',
    ru: 'Другая причина',
    en: 'Another reason',
  ),
  'orders.action.pickedUp': L10nText(
    uz: 'Ovqat olindi',
    ru: 'Еда получена',
    en: 'Food picked up',
  ),
  'orders.action.arrived': L10nText(
    uz: 'Yetib kelindi',
    ru: 'Прибытие',
    en: 'Arrived',
  ),
  'orders.action.delivered': L10nText(
    uz: 'Topshirildi',
    ru: 'Вручено',
    en: 'Delivered',
  ),
  'orders.action.failed': L10nText(
    uz: "Yetkazib bo'lmadi",
    ru: 'Не удалось доставить',
    en: 'Could not deliver',
  ),
  'orders.action.returned': L10nText(
    uz: 'Ovqat qaytarildi',
    ru: 'Еда возвращена',
    en: 'Food brought back',
  ),
  'orders.action.unknown': L10nText(uz: 'Yozuv', ru: 'Действие', en: 'Action'),
  'orders.waiting': L10nText(
    uz: 'Bajarildi: {actions}. Telefonda saqlandi, hali yuborilmagan.',
    ru: 'Отмечено: {actions}. Сохранено в телефоне, ещё не отправлено.',
    en: 'Done: {actions}. Saved on the phone, not sent yet.',
  ),
  'orders.notSent': L10nText(
    uz: 'Hali yuborilmagan',
    ru: 'Ещё не отправлено',
    en: 'Not sent yet',
  ),
  'orders.alreadySent': L10nText(
    uz: 'Birinchi bosishingiz yuborilmoqda. Javobini kuting.',
    ru: 'Первое нажатие уже отправляется. Дождитесь ответа.',
    en: 'Your first press is already on its way. Wait for the answer.',
  ),
  'orders.notSaved': L10nText(
    uz: "Saqlanmadi, hech narsa belgilanmadi. Telefonda bo'sh joy borligini tekshirib, qayta bosing.",
    ru: 'Не сохранено, ничего не отмечено. Проверьте свободное место в телефоне и нажмите снова.',
    en: 'Not saved, nothing was marked. Check the free space on the phone and press again.',
  ),
  'orders.issue.title': L10nText(
    uz: 'Qabul qilinmadi: {action}',
    ru: 'Не принято: {action}',
    en: 'Not accepted: {action}',
  ),
  'orders.issue.waitLeft': L10nText(
    uz: 'Hali erta: yana {time} kuting, keyin qayta bosing.',
    ru: 'Ещё рано: подождите {time} и нажмите снова.',
    en: 'Too early: wait {time} more, then press again.',
  ),
  'orders.issue.cashDue': L10nText(
    uz: "Buyurtma hali sizniki emas. Kassaga {sum} to'lang, kassir pulni qabul qilgach, tugmani qayta bosing. Buyurtma sizda turadi.",
    ru: 'Заказ пока нельзя забрать. Внесите в кассу {sum}, а когда кассир примет деньги, нажмите кнопку снова. Заказ остаётся за вами.',
    en: 'You cannot take the order yet. Pay {sum} at the till, and when the cashier has taken it, press the button again. The order stays with you.',
  ),
  'orders.issue.codeLeft': L10nText(
    uz: "Mijoz kodi noto'g'ri. Yana {count} marta urinish mumkin.",
    ru: 'Код клиента неверный. Осталось попыток: {count}.',
    en: 'The customer code is wrong. Tries left: {count}.',
  ),
  'orders.issue.notYours': L10nText(
    uz: 'Bu buyurtma endi sizda emas. Ovqatni olmang.',
    ru: 'Этот заказ больше не ваш. Не забирайте еду.',
    en: 'This order is not yours any more. Do not take the food.',
  ),
  'orders.issue.unpaid': L10nText(
    uz: "Buyurtma to'lovi bekor bo'lgan. Olib ketmang.",
    ru: 'Оплата заказа отменена. Не забирайте еду.',
    en: 'The payment for the order was taken back. Do not take the food.',
  ),
  'orders.issue.unknown': L10nText(
    uz: "Sababi noma'lum. Restoranga qo'ng'iroq qilib, buyurtma holatini ayting.",
    ru: 'Сервер не принял это действие. Позвоните в заведение и скажите, что с заказом.',
    en: 'The server did not accept this. Call the store and tell them how the order stands.',
  ),
  'orders.sure.no': L10nText(uz: "Yo'q", ru: 'Нет', en: 'No'),
  'orders.lost': L10nText(
    uz: "Ovqat yo'qolgan deb belgilangan",
    ru: 'Еда отмечена как пропавшая',
    en: 'The food was marked as lost',
  ),
  'orders.lost.charged': L10nText(
    uz: "Yo'qolgan ovqat puli hisobingizga yozildi: {sum}",
    ru: 'Стоимость пропавшей еды записана на ваш счёт: {sum}',
    en: 'The price of the lost food was added to your account: {sum}',
  ),
  'orders.history': L10nText(uz: 'Tarix', ru: 'История', en: 'History'),
  'orders.history.empty': L10nText(
    uz: "Hali tugallangan buyurtma yo'q",
    ru: 'Завершённых заказов пока нет',
    en: 'No finished orders yet',
  ),
  'orders.history.more': L10nText(
    uz: "Yana ko'rsatish",
    ru: 'Показать ещё',
    en: 'Show more',
  ),
  'orders.history.earned': L10nText(
    uz: 'Haqingiz: {sum}',
    ru: 'Ваша оплата: {sum}',
    en: 'Your pay: {sum}',
  ),
  'orders.history.cash': L10nText(
    uz: 'Naqd: {sum}',
    ru: 'Наличные: {sum}',
    en: 'Cash: {sum}',
  ),
  'reason.order_canceled': L10nText(
    uz: "Buyurtma bekor qilingan. Ovqat qo'lingizda bo'lsa, restoranga qaytaring. Mijozga berib bo'lgan bo'lsangiz, restoranga qo'ng'iroq qiling.",
    ru: 'Заказ отменён. Если еда у вас, верните её в заведение. Если уже отдали клиенту, позвоните в заведение.',
    en: 'The order was cancelled. If you have the food, bring it back. If the customer already has it, call the store.',
  ),
  'reason.not_ready': L10nText(
    uz: 'Ovqat hali tayyor emas. Kuting va qayta bosing.',
    ru: 'Еда ещё не готова. Подождите и нажмите снова.',
    en: 'The food is not ready yet. Wait and press again.',
  ),
  'reason.invalid_state': L10nText(
    uz: "Buyurtma holati o'zgargan, endi buni bosib bo'lmaydi. Ekrandagi holatga qarang.",
    ru: 'Состояние заказа изменилось, это действие уже не подходит. Смотрите, что на экране.',
    en: 'The order has changed and this no longer fits. Go by what the screen shows.',
  ),
  'reason.too_old': L10nText(
    uz: "Juda kech yuborildi va hisobga olinmadi. Restoranga qo'ng'iroq qilib, buyurtma holatini ayting.",
    ru: 'Действие отправлено слишком поздно и не засчитано. Позвоните в заведение и скажите, что с заказом.',
    en: 'This was sent too late and did not count. Call the store and tell them how the order stands.',
  ),
  'reason.cash_limit': L10nText(
    uz: "Avval kassaga to'lang, keyin qayta bosing.",
    ru: 'Сначала внесите деньги в кассу, затем нажмите снова.',
    en: 'Pay at the till first, then press again.',
  ),
  'reason.cash_required': L10nText(
    uz: 'Naqd pul olinganini tasdiqlab, qayta topshiring.',
    ru: 'Подтвердите, что взяли наличные, и отметьте вручение снова.',
    en: 'Confirm that you took the cash, then mark it delivered again.',
  ),
  'reason.wait_required': L10nText(
    uz: 'Hali erta. Biroz kutib, qayta bosing.',
    ru: 'Ещё рано. Подождите и нажмите снова.',
    en: 'Too early. Wait a little and press again.',
  ),
  'reason.validation': L10nText(
    uz: "Yozuv o'qilmadi. Restoranga qo'ng'iroq qilib, buyurtma holatini ayting.",
    ru: 'Сервер не смог прочитать действие. Позвоните в заведение и скажите, что с заказом.',
    en: 'The server could not read this. Call the store and tell them how the order stands.',
  ),
  'reason.unknown_status': L10nText(
    uz: "Server javobi tushunarsiz. Restoranga qo'ng'iroq qiling va ilovani yangilang.",
    ru: 'Непонятный ответ сервера. Позвоните в заведение и обновите приложение.',
    en: 'The answer of the server was not understood. Call the store and update the app.',
  ),
  'reason.not_found': L10nText(
    uz: 'Bu buyurtma topilmadi yoki endi sizda emas.',
    ru: 'Заказ не найден или уже не ваш.',
    en: 'The order was not found or is no longer yours.',
  ),
};
