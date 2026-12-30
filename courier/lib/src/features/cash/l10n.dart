import '../../l10n/l10n.dart';

/// Texts of the `cash` feature (wave K2-A5). Keys start with `cash.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
///
/// Who owes whom is always said in words: a minus sign means nothing to somebody on a motorbike.
const L10nTable cashL10n = <String, L10nText>{
  'cash.title': L10nText(uz: 'Pul', ru: 'Деньги', en: 'Money'),
  'cash.owe': L10nText(
    uz: "Restoranga berishingiz kerak",
    ru: 'Вы должны заведению',
    en: 'You owe the store',
  ),
  'cash.owe.text': L10nText(
    uz: "Bu restoranning puli. Uni kassaga topshiring.",
    ru: 'Это деньги заведения. Сдайте их в кассу.',
    en: "This is the store's money. Hand it in at the till.",
  ),
  'cash.owed': L10nText(
    uz: "Restoranda sizning pulingiz bor",
    ru: 'У заведения есть ваши деньги',
    en: 'The store has money of yours',
  ),
  'cash.owed.text': L10nText(
    uz: "Mijozdan naqd olganingizda shu summa hisobga o'tadi, qolganini restoran qaytaradi.",
    ru: 'Когда вы возьмёте наличные у клиента, эта сумма зачтётся, остаток заведение вернёт.',
    en: 'It is counted when you take cash from a customer; the store pays back what is left.',
  ),
  'cash.even': L10nText(
    uz: 'Hisob teng',
    ru: 'Расчёт сведён',
    en: 'All settled',
  ),
  'cash.even.text': L10nText(
    uz: "Siz restoranga qarz emassiz, restoran ham sizga.",
    ru: 'Вы ничего не должны заведению, и оно вам тоже.',
    en: 'You owe the store nothing, and it owes you nothing.',
  ),
  'cash.asOf': L10nText(
    uz: 'Yangilangan: {time}',
    ru: 'Обновлено: {time}',
    en: 'Updated: {time}',
  ),
  'cash.asOf.old': L10nText(
    uz: "Oxirgi ma'lumot: {time}. Aloqa tiklangach yangilanadi.",
    ru: 'Последние данные: {time}. Обновятся, когда появится связь.',
    en: 'Last known: {time}. Updated once there is a connection.',
  ),
  'cash.held': L10nText(
    uz: "Qo'lingizdagi mahsulot puli",
    ru: 'Стоимость еды у вас на руках',
    en: 'Worth of the food in your hands',
  ),
  'cash.limit': L10nText(uz: 'Limit', ru: 'Лимит', en: 'Limit'),
  'cash.limit.text': L10nText(
    uz: "Shu summagacha buyurtmani to'lamasdan olasiz, pulni keyin topshirasiz.",
    ru: 'До этой суммы вы берёте заказы без оплаты и сдаёте деньги потом.',
    en: 'Up to this sum you take orders without paying and hand the money in later.',
  ),
  'cash.limit.zero': L10nText(
    uz: "Naqd buyurtmani olishdan oldin kassaga to'laysiz.",
    ru: 'За заказ с наличными вы платите в кассу до получения.',
    en: 'You pay at the till before you take a cash order.',
  ),
  'cash.history': L10nText(
    uz: 'Pul tarixi',
    ru: 'История денег',
    en: 'Money history',
  ),
  'cash.history.empty': L10nText(
    uz: "Hali yozuv yo'q",
    ru: 'Записей пока нет',
    en: 'Nothing here yet',
  ),
  'cash.history.more': L10nText(
    uz: "Yana ko'rsatish",
    ru: 'Показать ещё',
    en: 'Show more',
  ),
  'cash.after.owe': L10nText(
    uz: "Shundan keyin restoranga berishingiz kerak: {sum}",
    ru: 'После этого вы должны заведению: {sum}',
    en: 'After this you owe the store: {sum}',
  ),
  'cash.after.owed': L10nText(
    uz: "Shundan keyin restoranda sizning pulingiz: {sum}",
    ru: 'После этого у заведения ваших денег: {sum}',
    en: 'After this the store has of yours: {sum}',
  ),
  'cash.after.even': L10nText(
    uz: 'Shundan keyin hisob teng',
    ru: 'После этого расчёт сведён',
    en: 'After this all is settled',
  ),
  'cash.type.collected': L10nText(
    uz: 'Mijozdan naqd oldingiz',
    ru: 'Вы взяли наличные у клиента',
    en: 'You took cash from the customer',
  ),
  'cash.type.handover': L10nText(
    uz: "Restoranga pul berdingiz",
    ru: 'Вы отдали деньги заведению',
    en: 'You gave money to the store',
  ),
  'cash.type.payout': L10nText(
    uz: "Restoran sizga pul berdi",
    ru: 'Заведение отдало вам деньги',
    en: 'The store gave you money',
  ),
  'cash.type.feeKept': L10nText(
    uz: 'Yetkazish haqingiz',
    ru: 'Ваша оплата за доставку',
    en: 'Your pay for the delivery',
  ),
  'cash.type.goodsLost': L10nText(
    uz: 'Qaytmagan mahsulot puli',
    ru: 'За еду, которая не вернулась',
    en: 'For food that did not come back',
  ),
  'cash.type.shortage': L10nText(
    uz: "Restoran kamomadni yopdi",
    ru: 'Заведение закрыло недостачу',
    en: 'The store wrote off a shortage',
  ),
  'cash.type.nonCash': L10nText(
    uz: "Mijoz restoranga naqdsiz to'ladi",
    ru: 'Клиент заплатил заведению без наличных',
    en: 'The customer paid the store without cash',
  ),
  'cash.type.adjustment.more': L10nText(
    uz: "Restoran sizga qarz yozdi",
    ru: 'Заведение записало вам долг',
    en: 'The store added to what you owe',
  ),
  'cash.type.adjustment.less': L10nText(
    uz: "Restoran hisobni sizning foydangizga tuzatdi",
    ru: 'Заведение исправило расчёт в вашу пользу',
    en: 'The store corrected the account in your favour',
  ),
  'cash.reason': L10nText(
    uz: 'Sababi: {text}',
    ru: 'Причина: {text}',
    en: 'Reason: {text}',
  ),
  'cash.type.unknown': L10nText(
    uz: 'Boshqa yozuv',
    ru: 'Другая запись',
    en: 'Another entry',
  ),
  'cash.due': L10nText(
    uz: "Avval kassaga to'lang: {sum}",
    ru: 'Сначала внесите в кассу: {sum}',
    en: 'Pay at the till first: {sum}',
  ),
  'cash.due.text': L10nText(
    uz: "Kassir pulni qabul qilgach, buyurtmani olasiz.",
    ru: 'Когда кассир примет деньги, вы получите заказ.',
    en: 'You get the order once the cashier has taken the money.',
  ),
};
