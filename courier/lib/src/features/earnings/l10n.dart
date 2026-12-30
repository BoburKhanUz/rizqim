import '../../l10n/l10n.dart';

/// Texts of the `earnings` feature (wave K2-A5). Keys start with `earnings.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable earningsL10n = <String, L10nText>{
  'earnings.title': L10nText(uz: 'Daromad', ru: 'Заработок', en: 'Earnings'),
  'earnings.today': L10nText(uz: 'Bugun', ru: 'Сегодня', en: 'Today'),
  'earnings.days': L10nText(
    uz: '{count} kun',
    ru: '{count} дн.',
    en: '{count} days',
  ),
  'earnings.shift': L10nText(
    uz: 'Shu smenada',
    ru: 'За эту смену',
    en: 'This shift',
  ),
  'earnings.total': L10nText(
    uz: 'Tanlangan kunlarda',
    ru: 'За выбранные дни',
    en: 'In the chosen days',
  ),
  'earnings.count': L10nText(
    uz: 'Topshirilgan buyurtmalar: {count}',
    ru: 'Вручено заказов: {count}',
    en: 'Orders delivered: {count}',
  ),
  'earnings.paid': L10nText(
    uz: "To'langan: {sum}",
    ru: 'Выплачено: {sum}',
    en: 'Paid: {sum}',
  ),
  'earnings.unpaid': L10nText(
    uz: "To'lanmagan: {sum}",
    ru: 'Не выплачено: {sum}',
    en: 'Not paid yet: {sum}',
  ),
  'earnings.cash': L10nText(
    uz: 'Mijozlardan olingan naqd: {sum}',
    ru: 'Взято наличными у клиентов: {sum}',
    en: 'Cash taken from customers: {sum}',
  ),
  'earnings.byDay': L10nText(
    uz: "Kunlar bo'yicha",
    ru: 'По дням',
    en: 'By day',
  ),
  'earnings.empty': L10nText(
    uz: "Bu kunlarda topshirilgan buyurtma yo'q",
    ru: 'В эти дни доставок не было',
    en: 'No deliveries in these days',
  ),
  'earnings.noPay': L10nText(
    uz: "Restoran yetkazish haqini ilovada hisoblamaydi.",
    ru: 'Заведение не считает оплату за доставку в приложении.',
    en: 'The store does not work out the pay for deliveries in the app.',
  ),
  'earnings.notYet': L10nText(
    uz: 'Daromad bu yerda hali hisoblanmayapti',
    ru: 'Заработок здесь пока не считается',
    en: 'Earnings are not counted here yet',
  ),
};
