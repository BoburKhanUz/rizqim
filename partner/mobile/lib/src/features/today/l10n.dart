import '../../l10n/l10n.dart';
import 'day_story_l10n.dart';

/// Texts of the `today` feature. Keys start with `today.`; every text is written in the three languages
/// (test/l10n_test.dart checks it).
const L10nTable todayL10n = <String, L10nText>{
  ...dayStoryL10n,
  'today.title': L10nText(uz: 'Bugun', ru: 'Сегодня', en: 'Today'),
  'today.scope': L10nText(
    uz: '{day} · {branch}',
    ru: '{day} · {branch}',
    en: '{day} · {branch}',
  ),
  'today.computed': L10nText(
    uz: 'Hisoblangan vaqti: {time}. Yangilash uchun pastga torting.',
    ru: 'Подсчитано: {time}. Чтобы обновить, потяните вниз.',
    en: 'Counted at {time}. Pull down to refresh.',
  ),
  'today.revenue': L10nText(
    uz: 'Topshirilgan buyurtmalar puli',
    ru: 'Сумма выданных заказов',
    en: 'Money of the orders handed over',
  ),
  'today.revenue.text': L10nText(
    uz: 'Bugun tushgan va topshirilgan buyurtmalar. Puli qaytarilganlari kirmaydi.',
    ru: 'Заказы, которые пришли сегодня и выданы. Возвраты не входят.',
    en: 'Orders placed today and handed over. Refunded ones are not included.',
  ),
  'today.average': L10nText(
    uz: "O'rtacha chek",
    ru: 'Средний чек',
    en: 'Average check',
  ),
  'today.orders': L10nText(
    uz: 'Buyurtmalar: {n}',
    ru: 'Заказы: {n}',
    en: 'Orders: {n}',
  ),
  'today.lost': L10nText(
    uz: 'Bekor qilingan va qaytarilgan',
    ru: 'Отмены и возвраты',
    en: 'Cancelled and refunded',
  ),
  'today.canceled': L10nText(
    uz: 'Bekor qilingan yoki rad etilgan',
    ru: 'Отменены или отклонены',
    en: 'Cancelled or rejected',
  ),
  'today.refunded': L10nText(
    uz: 'Puli qaytarilgan',
    ru: 'Деньги возвращены',
    en: 'Refunded',
  ),
  'today.alarm': L10nText(
    uz: 'Yangi buyurtma signali',
    ru: 'Сигнал нового заказа',
    en: 'The alarm of a new order',
  ),
  'today.alarm.time': L10nText(
    uz: 'Odatda javob berish vaqti',
    ru: 'Обычное время ответа',
    en: 'Usual time to answer',
  ),
  'today.alarm.noTime': L10nText(
    uz: "hali javob yo'q",
    ru: 'ответов ещё нет',
    en: 'no answer yet',
  ),
  'today.alarm.answered': L10nText(
    uz: 'Javob berilgan',
    ru: 'Отвечено',
    en: 'Answered',
  ),
  'today.alarm.missed': L10nText(
    uz: "O'tkazib yuborilgan",
    ru: 'Пропущено',
    en: 'Missed',
  ),
  'today.alarm.missed.text': L10nText(
    uz: "Hech kim javob bermagan yoki javob 5 daqiqadan kechikkan.",
    ru: 'Никто не ответил или ответили позже 5 минут.',
    en: 'Nobody answered, or the answer took more than 5 minutes.',
  ),
  'today.minutes': L10nText(uz: '{n} daqiqa', ru: '{n} мин', en: '{n} min'),
  'today.seconds': L10nText(uz: '{n} soniya', ru: '{n} сек', en: '{n} s'),
  'today.empty': L10nText(
    uz: "Bugun hali buyurtma yo'q",
    ru: 'Сегодня заказов ещё нет',
    en: 'No orders yet today',
  ),
  'today.empty.text': L10nText(
    uz: "Birinchi buyurtma tushgach, shu yerda kunlik hisob ko'rinadi.",
    ru: 'Когда придёт первый заказ, здесь появятся итоги дня.',
    en: 'After the first order the figures of the day appear here.',
  ),
  'today.noRight': L10nText(
    uz: "Hisobotlarni ko'rish ruxsatingiz yo'q",
    ru: 'У вас нет права смотреть отчёты',
    en: 'You have no right to see the reports',
  ),
  'today.noRight.text': L10nText(
    uz: "Ruxsatni restoran egasi beradi.",
    ru: 'Право даёт владелец заведения.',
    en: 'The store owner can give it.',
  ),
  'today.noBranch': L10nText(
    uz: 'Filial topilmadi',
    ru: 'Филиал не найден',
    en: 'The branch was not found',
  ),
  'today.noBranch.text': L10nText(
    uz: "U o'chirilgan yoki endi sizga tegishli emas.",
    ru: 'Он удалён или больше не относится к вам.',
    en: 'It was removed or is not yours any more.',
  ),
};
