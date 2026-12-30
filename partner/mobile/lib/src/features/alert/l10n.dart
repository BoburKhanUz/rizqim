import '../../l10n/l10n.dart';

/// Texts of the `alert` feature: the alarm window over the app. Keys start with `alert.`. Every text is written in the
/// three languages (test/l10n_test.dart checks it).
const L10nTable alertL10n = <String, L10nText>{
  'alert.title.accept': L10nText(
    uz: 'Yangi buyurtma',
    ru: 'Новый заказ',
    en: 'New order',
  ),
  'alert.title.seen': L10nText(
    uz: "To'langan buyurtma",
    ru: 'Оплаченный заказ',
    en: 'Paid order',
  ),
  'alert.title.unknown': L10nText(
    uz: 'Buyurtma kutmoqda',
    ru: 'Заказ ждёт',
    en: 'An order is waiting',
  ),
  'alert.title.elsewhere': L10nText(
    uz: "Boshqa restoranda buyurtma",
    ru: 'Заказ в другом заведении',
    en: 'Order at another store',
  ),
  'alert.title.unread': L10nText(
    uz: 'Buyurtma signali keldi',
    ru: 'Пришёл сигнал о заказе',
    en: 'An order alarm came',
  ),
  'alert.count': L10nText(
    uz: '{n} ta buyurtma kutmoqda',
    ru: 'Ждут заказов: {n}',
    en: '{n} orders are waiting',
  ),
  'alert.waits': L10nText(
    uz: 'Kutmoqda: {time}',
    ru: 'Ждёт: {time}',
    en: 'Waiting: {time}',
  ),
  'alert.paid': L10nText(uz: "To'langan", ru: 'Оплачен', en: 'Paid'),
  'alert.unpaid': L10nText(uz: "To'lanmagan", ru: 'Не оплачен', en: 'Not paid'),
  'alert.accept': L10nText(uz: 'Qabul qilish', ru: 'Принять', en: 'Accept'),
  'alert.accepting': L10nText(
    uz: 'Qabul qilinmoqda…',
    ru: 'Принимаем…',
    en: 'Accepting…',
  ),
  'alert.reject': L10nText(uz: 'Rad etish', ru: 'Отклонить', en: 'Reject'),
  'alert.open': L10nText(
    uz: "Buyurtmani ko'rish",
    ru: 'Открыть заказ',
    en: 'Open the order',
  ),
  'alert.mute': L10nText(
    uz: "Ovozni o'chirish",
    ru: 'Выключить звук',
    en: 'Mute',
  ),
  'alert.seen': L10nText(uz: "Ko'rdim", ru: 'Просмотрено', en: 'Seen'),
  'alert.seen.done': L10nText(
    uz: "Ko'rildi deb belgilandi",
    ru: 'Отмечен как просмотренный',
    en: 'Marked as seen',
  ),
  'alert.seen.byOther': L10nText(
    uz: "{name} avvalroq ko'rgan",
    ru: 'Уже просмотрен: {name}',
    en: 'Already seen by {name}',
  ),
  'alert.seen.void': L10nText(
    uz: 'Buyurtma bekor qilingan',
    ru: 'Заказ отменён',
    en: 'The order was cancelled',
  ),
  'alert.silent.dnd': L10nText(
    uz: "Telefonda «Bezovta qilmang» yoqiq: ovoz chiqmaydi.",
    ru: 'На телефоне включён режим «Не беспокоить»: звука нет.',
    en: 'Do Not Disturb is on: there is no sound.',
  ),
  'alert.silent.call': L10nText(
    uz: "Telefonda suhbat ketmoqda: ovoz suhbat tugagach chiqadi.",
    ru: 'Идёт разговор по телефону: звук включится после него.',
    en: 'A phone call is on: the sound starts when it ends.',
  ),
  'alert.silent.volume': L10nText(
    uz: "Budilnik ovozi nolda: ovozni ko'taring.",
    ru: 'Громкость будильника на нуле: прибавьте звук.',
    en: 'The alarm volume is at zero: turn it up.',
  ),
  'alert.elsewhere.linked': L10nText(
    uz: "Bu buyurtma «{store}» restoranida. Uni bu hisobdan qabul qilib bo'lmaydi: hisobni almashtiring yoki Telegram orqali qabul qiling.",
    ru: 'Этот заказ в «{store}». Из этой учётной записи его не принять: смените учётную запись или примите его в Telegram.',
    en: 'This order is at “{store}”. It cannot be accepted from this account: switch the account or accept it in Telegram.',
  ),
  'alert.elsewhere.other': L10nText(
    uz: "Bu buyurtma boshqa restoranda. Uni bu hisobdan qabul qilib bo'lmaydi: hisobni almashtiring yoki Telegram orqali qabul qiling.",
    ru: 'Этот заказ в другом заведении. Из этой учётной записи его не принять: смените учётную запись или примите его в Telegram.',
    en: 'This order is at another store. It cannot be accepted from this account: switch the account or accept it in Telegram.',
  ),
  'alert.elsewhere.switch': L10nText(
    uz: 'Hisobni almashtirish',
    ru: 'Сменить учётную запись',
    en: 'Switch the account',
  ),
  'alert.unread.text': L10nText(
    uz: "Server javob bermayapti, buyurtma tafsilotini olib bo'lmadi. Aloqani tekshiring.",
    ru: 'Сервер не отвечает, данные заказа получить не удалось. Проверьте связь.',
    en: 'The server is not answering, so the order could not be read. Check the connection.',
  ),
  'alert.bar.one': L10nText(
    uz: 'Buyurtma {code} javob kutmoqda',
    ru: 'Заказ {code} ждёт ответа',
    en: 'Order {code} is waiting for an answer',
  ),
  'alert.bar.many': L10nText(
    uz: '{n} ta buyurtma javob kutmoqda',
    ru: 'Ждут ответа заказов: {n}',
    en: '{n} orders are waiting for an answer',
  ),
  'alert.bar.back': L10nText(
    uz: 'Signalga qaytish',
    ru: 'К сигналу',
    en: 'Back to the alarm',
  ),
  // The notification the phone shows when the app leaves the screen. No sum, no customer
  'alert.push.accept': L10nText(
    uz: 'Yangi buyurtma {code}',
    ru: 'Новый заказ {code}',
    en: 'New order {code}',
  ),
  'alert.push.seen': L10nText(
    uz: "To'langan buyurtma {code}",
    ru: 'Оплаченный заказ {code}',
    en: 'Paid order {code}',
  ),
};
