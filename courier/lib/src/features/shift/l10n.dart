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
    uz: "Qo'lingizda buyurtma bor: {orders}. Avval topshiring yoki restoranga qaytaring.",
    ru: 'У вас на руках заказы: {orders}. Сначала отдайте их или верните в заведение.',
    en: 'You still have orders: {orders}. Deliver them or bring them back first.',
  ),
  'shift.blocked.open': L10nText(
    uz: "Buyurtmalarni ko'rish",
    ru: 'Открыть заказы',
    en: 'Show orders',
  ),
  'shift.cash.warn': L10nText(
    uz: "Qo'lingizda restoranning {sum} puli bor. Uni kassaga topshirishni unutmang.",
    ru: 'У вас на руках деньги заведения: {sum}. Не забудьте сдать их в кассу.',
    en: "You are holding the store's money: {sum}. Do not forget to hand it in.",
  ),
  'shift.cash.block': L10nText(
    uz: "Qo'lingizda restoranning {sum} puli bor. Avval uni kassaga topshiring, keyin smena tugaydi.",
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
    uz: "Restoran sizga qaytaradi: {sum}. Ketishdan oldin kassadan so'rang.",
    ru: 'Заведение вернёт вам: {sum}. Спросите в кассе, прежде чем уйти.',
    en: 'The store pays you back: {sum}. Ask at the till before you leave.',
  ),
  'shift.location.on': L10nText(
    uz: "Joylashuv yoqilgan: restoran sizni xaritada ko'radi.",
    ru: 'Местоположение включено: заведение видит вас на карте.',
    en: 'Location is on: the store sees you on the map.',
  ),
  'shift.location.resting': L10nText(
    uz: "Hozir buyurtma yo'q, joylashuvingiz olinmayapti. Buyurtma bilan o'zi yoqiladi.",
    ru: 'Сейчас заказа нет, местоположение не читается. С заказом оно включится само.',
    en: 'You have no order now, so your location is not read. It turns on by itself with an order.',
  ),
  'shift.location.lost': L10nText(
    uz: "Joylashuv yo'qoldi.",
    ru: 'Местоположение потеряно.',
    en: 'Location is lost.',
  ),
  'shift.location.consent': L10nText(
    uz: "Restoran sizni xaritada ko'rmayapti: hali rozilik bermagansiz.",
    ru: 'Заведение не видит вас на карте: вы ещё не дали согласие.',
    en: 'The store does not see you on the map: you have not agreed yet.',
  ),
  'shift.location.consent.fix': L10nText(
    uz: "O'qib chiqish",
    ru: 'Прочитать',
    en: 'Read about it',
  ),
  'shift.location.permission': L10nText(
    uz: "Ilovaga joylashuvga ruxsat berilmagan. Ishlayverasiz, lekin restoran sizni ko'rmaydi.",
    ru: 'У приложения нет доступа к местоположению. Работать можно, но заведение вас не видит.',
    en: 'The app has no access to your location. You can go on working, but the store does not see you.',
  ),
  'shift.location.permission.fix': L10nText(
    uz: 'Ruxsat berish',
    ru: 'Разрешить',
    en: 'Allow',
  ),
  'shift.location.blocked': L10nText(
    uz: "Joylashuv ruxsati o'chirilgan. Ochilgan sahifada: Ruxsatlar, Joylashuv, \"Ilovadan foydalanilganda\".",
    ru: 'Доступ к местоположению выключен. На открывшейся странице: Разрешения, Местоположение, «При использовании приложения».',
    en: 'Access to your location is off. On the page that opens: Permissions, Location, "While using the app".',
  ),
  'shift.location.blocked.fix': L10nText(
    uz: 'Sozlamalarni ochish',
    ru: 'Открыть настройки',
    en: 'Open settings',
  ),
  'shift.location.approximate': L10nText(
    uz: 'Faqat taxminiy joylashuvga ruxsat berilgan, xaritaga bu yetmaydi. "Aniq joylashuv"ni yoqing.',
    ru: 'Разрешено только примерное местоположение, для карты этого мало. Включите «Точное местоположение».',
    en: 'Only the approximate location is allowed, which is not enough for the map. Turn on "Use precise location".',
  ),
  'shift.location.approximate.fix': L10nText(
    uz: 'Aniq joylashuvni yoqish',
    ru: 'Включить точное',
    en: 'Turn on precise',
  ),
  'shift.location.off': L10nText(
    uz: "Telefonda joylashuv o'chirilgan.",
    ru: 'В телефоне выключено местоположение.',
    en: 'Location is switched off in the phone.',
  ),
  'shift.location.off.fix': L10nText(
    uz: 'Joylashuvni yoqish',
    ru: 'Включить местоположение',
    en: 'Turn location on',
  ),
  'shift.location.stopped': L10nText(
    uz: "Joylashuv xizmati to'xtab qolgan.",
    ru: 'Служба местоположения остановилась.',
    en: 'The location service has stopped.',
  ),
  'shift.location.stopped.fix': L10nText(
    uz: 'Qayta yoqish',
    ru: 'Включить снова',
    en: 'Start it again',
  ),
  'shift.location.killed': L10nText(
    uz: "Telefon batareyani tejab, ilovani to'xtatib qo'ygan edi. Hozir hammasi joyida. Yana takrorlanmasligi uchun telefonni sozlang.",
    ru: 'Телефон остановил приложение, чтобы сберечь батарею. Сейчас всё работает. Настройте телефон, чтобы это не повторилось.',
    en: 'The phone had stopped the app to save the battery. It works again now. Set the phone up so that it does not happen again.',
  ),
  'shift.location.killed.fix': L10nText(
    uz: "Qanday sozlashni ko'rish",
    ru: 'Как настроить',
    en: 'See how',
  ),
  'shift.needsReassign': L10nText(
    uz: "Restoran qo'lingizdagi buyurtmalarni boshqa kuryerga beradi. Yangi buyurtma kelmaydi.",
    ru: 'Заведение передаст ваши заказы другому курьеру. Новых заказов не будет.',
    en: 'The store will give your orders to another courier. No new ones will come.',
  ),
  'shift.ended.forced': L10nText(
    uz: "Smenangizni restoran tugatdi.",
    ru: 'Вашу смену закончило заведение.',
    en: 'The store ended your shift.',
  ),
  'shift.ended.forced.fleet': L10nText(
    uz: 'Smenangizni RIZQIM tugatdi.',
    ru: 'Вашу смену закончил RIZQIM.',
    en: 'RIZQIM ended your shift.',
  ),
  'reason.store_shift_open': L10nText(
    uz: "Restorandagi smenangiz ochiq. Avval uni tugating.",
    ru: 'У вас открыта смена в заведении. Сначала закончите её.',
    en: 'Your shift at the store is open. End it first.',
  ),
  'reason.fleet_shift_open': L10nText(
    uz: 'RIZQIM kuryeri smenangiz ochiq. Avval uni tugating.',
    ru: 'У вас открыта смена курьера RIZQIM. Сначала закончите её.',
    en: 'Your RIZQIM courier shift is open. End it first.',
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
