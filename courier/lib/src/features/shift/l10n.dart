import '../../l10n/l10n.dart';

/// Texts of the `shift` feature (wave K1-A3 (location: K3-A6)). Keys start with `shift.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable shiftL10n = <String, L10nText>{
  'shift.title': L10nText(uz: 'Smena', ru: 'Смена', en: 'Shift'),
  'shift.on': L10nText(uz: 'Smena ochiq', ru: 'Смена открыта', en: 'On shift'),
  'shift.on.text': L10nText(
    uz: 'Yangi buyurtma kelsa, telefon jiringlaydi.',
    ru: 'Когда придёт заказ, телефон зазвонит.',
    en: 'The phone rings when an order comes.',
  ),
  'shift.off': L10nText(
    uz: 'Smena yopiq',
    ru: 'Смена закрыта',
    en: 'Off shift',
  ),
  'shift.off.text': L10nText(
    uz: 'Buyurtma olish uchun smenani boshlang.',
    ru: 'Чтобы получать заказы, начните смену.',
    en: 'Start your shift to get orders.',
  ),
  'shift.since': L10nText(
    uz: 'Boshlangan: {time}',
    ru: 'Начата в {time}',
    en: 'Started at {time}',
  ),
  'shift.start': L10nText(
    uz: 'Smenani boshlash',
    ru: 'Начать смену',
    en: 'Start shift',
  ),
  'shift.waits': L10nText(
    uz: "Smena to'xtab turibdi",
    ru: 'Смена приостановлена',
    en: 'Shift on hold',
  ),
  'shift.waits.text': L10nText(
    uz: "Hisobdan chiqilgani uchun yangi buyurtma kelmaydi. Qo'lingizdagi buyurtmalarni yetkazishingiz mumkin. Yangilarini olish uchun smenani davom ettiring.",
    ru: 'Был выполнен выход из аккаунта, поэтому новые заказы не приходят. Заказы, которые у вас, можно довезти. Чтобы получать новые, продолжите смену.',
    en: 'The account was signed out, so no new orders come. You can still deliver the ones you have. To get new ones, continue the shift.',
  ),
  'shift.continue': L10nText(
    uz: 'Smenani davom ettirish',
    ru: 'Продолжить смену',
    en: 'Continue shift',
  ),
  'shift.refused': L10nText(
    uz: 'Avval bildirishnomalarni yoqing: hozir yangi buyurtma eshitilmaydi.',
    ru: 'Сначала включите уведомления: сейчас нового заказа не будет слышно.',
    en: 'Turn notifications on first: a new order would not be heard now.',
  ),
  'shift.end': L10nText(
    uz: 'Smenani tugatish',
    ru: 'Закончить смену',
    en: 'End shift',
  ),
  'shift.end.ask': L10nText(
    uz: 'Smena tugatilsinmi?',
    ru: 'Закончить смену?',
    en: 'End the shift?',
  ),
  'shift.end.text': L10nText(
    uz: "Yangi buyurtmalar kelmay qo'yadi.",
    ru: 'Новые заказы приходить не будут.',
    en: 'No more new orders will come.',
  ),
  'shift.end.yes': L10nText(uz: 'Tugatish', ru: 'Закончить', en: 'End it'),
  'shift.blocked.title': L10nText(
    uz: "Hali tugatib bo'lmaydi",
    ru: 'Пока нельзя закончить',
    en: 'Not yet',
  ),
  'shift.blocked.text': L10nText(
    uz: "Qo'lingizda buyurtma bor: {orders}. Avval topshiring yoki do'konga qaytaring.",
    ru: 'У вас на руках заказы: {orders}. Сначала отдайте их или верните в заведение.',
    en: 'You still have orders: {orders}. Deliver them or bring them back first.',
  ),
  'shift.blocked.open': L10nText(
    uz: "Buyurtmalarni ko'rish",
    ru: 'Открыть заказы',
    en: 'Show orders',
  ),
  'shift.cash.warn': L10nText(
    uz: "Qo'lingizda do'konning {sum} puli bor. Uni kassaga topshirishni unutmang.",
    ru: 'У вас на руках деньги заведения: {sum}. Не забудьте сдать их в кассу.',
    en: "You are holding the store's money: {sum}. Do not forget to hand it in.",
  ),
  'shift.cash.block': L10nText(
    uz: "Qo'lingizda do'konning {sum} puli bor. Avval uni kassaga topshiring, keyin smena tugaydi.",
    ru: 'У вас на руках деньги заведения: {sum}. Сначала сдайте их в кассу, потом смену можно закончить.',
    en: "You are holding the store's money: {sum}. Hand it in first, then the shift can end.",
  ),
  'shift.cash.stop': L10nText(
    uz: 'Avval pulni topshiring',
    ru: 'Сначала сдайте деньги',
    en: 'Hand in the money first',
  ),
  'shift.cash.open': L10nText(
    uz: "Hisobni ko'rish",
    ru: 'Посмотреть расчёт',
    en: 'See the account',
  ),
  'shift.cash.owed': L10nText(
    uz: "Do'kon sizga qaytaradi: {sum}. Ketishdan oldin kassadan so'rang.",
    ru: 'Заведение вернёт вам: {sum}. Спросите в кассе, прежде чем уйти.',
    en: 'The store pays you back: {sum}. Ask at the till before you leave.',
  ),
  'shift.needsReassign': L10nText(
    uz: "Do'kon qo'lingizdagi buyurtmalarni boshqa kuryerga beradi. Yangi buyurtma kelmaydi.",
    ru: 'Заведение передаст ваши заказы другому курьеру. Новых заказов не будет.',
    en: 'The store will give your orders to another courier. No new ones will come.',
  ),
  'shift.ended.forced': L10nText(
    uz: "Smenangizni do'kon tugatdi.",
    ru: 'Вашу смену закончило заведение.',
    en: 'The store ended your shift.',
  ),
  'shift.ended.stale': L10nText(
    uz: "Telefon bilan aloqa uzoq bo'lmagani uchun smena yopildi.",
    ru: 'Смена закрыта: с телефоном долго не было связи.',
    en: 'The shift was closed: the phone was out of reach for too long.',
  ),
  'shift.ended.max': L10nText(
    uz: 'Smena juda uzoq davom etgani uchun yopildi.',
    ru: 'Смена закрыта: она длилась слишком долго.',
    en: 'The shift was closed: it had run for too long.',
  ),
  'shift.ended.signedOut': L10nText(
    uz: 'Hisobdan chiqilgani uchun smena yopildi.',
    ru: 'Смена закрыта: был выполнен выход из аккаунта.',
    en: 'The shift was closed because the account was signed out.',
  ),
  'reason.active_deliveries': L10nText(
    uz: "Qo'lingizda tugallanmagan buyurtma bor.",
    ru: 'У вас есть незаконченный заказ.',
    en: 'You still have an unfinished order.',
  ),
  'reason.cash_in_hand': L10nText(
    uz: "Avval qo'lingizdagi pulni kassaga topshiring.",
    ru: 'Сначала сдайте деньги в кассу.',
    en: 'Hand in the cash first.',
  ),
};
