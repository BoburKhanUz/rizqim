import '../../l10n/l10n.dart';

/// Texts of the `alerts` feature (wave K1-A3). Keys start with `alerts.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable alertsL10n = <String, L10nText>{
  'alerts.offer.title': L10nText(
    uz: 'Yangi buyurtma',
    ru: 'Новый заказ',
    en: 'New order',
  ),
  'alerts.offer.left': L10nText(
    uz: 'Javob berish uchun',
    ru: 'На ответ осталось',
    en: 'Time to answer',
  ),
  'alerts.offer.from': L10nText(uz: 'Qayerdan', ru: 'Откуда', en: 'From'),
  'alerts.offer.to': L10nText(uz: 'Qayerga', ru: 'Куда', en: 'To'),
  'alerts.offer.items': L10nText(
    uz: '№ {code}, {count} ta mahsulot',
    ru: '№ {code}, позиций: {count}',
    en: 'No. {code}, items: {count}',
  ),
  'alerts.offer.earning': L10nText(
    uz: 'Sizga: {sum}',
    ru: 'Вам: {sum}',
    en: 'You earn: {sum}',
  ),
  'alerts.offer.accept': L10nText(
    uz: 'Qabul qilish',
    ru: 'Принять',
    en: 'Accept',
  ),
  'alerts.offer.decline': L10nText(
    uz: 'Rad etish',
    ru: 'Отказаться',
    en: 'Decline',
  ),
  'alerts.offer.over': L10nText(
    uz: "Bu taklif tugadi: vaqti chiqdi yoki restoran uni qaytarib oldi.",
    ru: 'Предложение больше не действует: время вышло или заведение его забрало.',
    en: 'This offer is over: the time ran out or the store took it back.',
  ),
  'alerts.decline.title': L10nText(
    uz: 'Nega olmaysiz?',
    ru: 'Почему отказываетесь?',
    en: 'Why not?',
  ),
  'alerts.decline.tooFar': L10nText(
    uz: 'Juda uzoq',
    ru: 'Слишком далеко',
    en: 'Too far',
  ),
  'alerts.decline.tooMany': L10nText(
    uz: "Qo'limda buyurtma ko'p",
    ru: 'Уже много заказов',
    en: 'Too many orders already',
  ),
  'alerts.decline.vehicle': L10nText(
    uz: 'Transport buzildi',
    ru: 'Проблема с транспортом',
    en: 'Vehicle trouble',
  ),
  'alerts.decline.personal': L10nText(
    uz: 'Shaxsiy sabab',
    ru: 'Личная причина',
    en: 'Personal reason',
  ),
  'alerts.decline.other': L10nText(
    uz: 'Boshqa sabab',
    ru: 'Другая причина',
    en: 'Another reason',
  ),
  'alerts.decline.note': L10nText(
    uz: 'Sababini yozing',
    ru: 'Напишите причину',
    en: 'Write the reason',
  ),
  'alerts.decline.send': L10nText(
    uz: 'Rad etish',
    ru: 'Отказаться',
    en: 'Decline',
  ),
  'reason.offer_expired': L10nText(
    uz: 'Kechikdingiz: taklif vaqti tugagan.',
    ru: 'Поздно: время предложения вышло.',
    en: 'Too late: the offer has run out.',
  ),
  'reason.not_assigned': L10nText(
    uz: "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.",
    ru: 'Этот заказ больше не ваш. Если еда у вас, позвоните в заведение.',
    en: 'This order is no longer yours. If you have the food, call the store.',
  ),
  'reason.decline_disabled': L10nText(
    uz: "Bu restoranda buyurtmani rad etib bo'lmaydi. Restoranga qo'ng'iroq qiling.",
    ru: 'В этом заведении отказаться от заказа нельзя. Позвоните в заведение.',
    en: 'Orders cannot be declined in this store. Call the store.',
  ),
  'reason.already_picked_up': L10nText(
    uz: "Ovqat allaqachon olingan, endi rad etib bo'lmaydi. Restoranga qo'ng'iroq qiling.",
    ru: 'Еда уже получена, отказаться нельзя. Позвоните в заведение.',
    en: 'The food is already picked up, so it cannot be declined. Call the store.',
  ),
};
