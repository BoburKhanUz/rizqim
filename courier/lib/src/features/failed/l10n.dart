import '../../l10n/l10n.dart';

/// Texts of the `failed` feature (wave K1-A3). Keys start with `failed.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable failedL10n = <String, L10nText>{
  'failed.title': L10nText(
    uz: "Yetkazib bo'lmadi",
    ru: 'Не удалось доставить',
    en: 'Could not deliver',
  ),
  'failed.onTheWay': L10nText(
    uz: "Mijoz yo'q yoki olmayaptimi? Avval \"Yetib keldim\" tugmasini bosing.",
    ru: 'Клиента нет или он отказывается? Сначала нажмите «Я на месте».',
    en: 'Nobody there or refused? Press "I am there" first.',
  ),
  'failed.call': L10nText(
    uz: "Mijozga qo'ng'iroq",
    ru: 'Позвонить клиенту',
    en: 'Call the customer',
  ),
  'failed.note': L10nText(
    uz: 'Izoh (majburiy emas)',
    ru: 'Комментарий (необязательно)',
    en: 'Note (optional)',
  ),
  'failed.wait': L10nText(
    uz: "Yana {time} kuting va mijozga qo'ng'iroq qiling",
    ru: 'Подождите ещё {time} и позвоните клиенту',
    en: 'Wait {time} more and call the customer',
  ),
  'failed.send': L10nText(
    uz: "Yetkazib bo'lmadi",
    ru: 'Не удалось доставить',
    en: 'Could not deliver',
  ),
  'failed.ask': L10nText(
    uz: "Rostdan yetkazib bo'lmadimi?",
    ru: 'Точно не удалось доставить?',
    en: 'Really not delivered?',
  ),
  'failed.askText': L10nText(
    uz: "{reason}. Do'konga xabar boradi, ovqat sizda qoladi.",
    ru: '{reason}. Заведение узнает об этом, еда останется у вас.',
    en: '{reason}. The store will be told, the food stays with you.',
  ),
  'failed.yes': L10nText(
    uz: "Ha, bo'lmadi",
    ru: 'Да, не удалось',
    en: 'Yes, not delivered',
  ),
  'failed.back': L10nText(uz: 'Orqaga', ru: 'Назад', en: 'Back'),
  'failed.changed': L10nText(
    uz: "Buyurtma holati o'zgardi. Buyurtma ekraniga qarang.",
    ru: 'Состояние заказа изменилось. Посмотрите экран заказа.',
    en: 'The order has changed. See the order screen.',
  ),
  'failed.resolve.title': L10nText(
    uz: 'Siz qaror qila olasiz',
    ru: 'Вы можете решить сами',
    en: 'You may decide this',
  ),
  'failed.resolve.retry': L10nText(
    uz: 'Qayta olib borish',
    ru: 'Везти снова',
    en: 'Try the delivery again',
  ),
  'failed.resolve.retryAsk': L10nText(
    uz: 'Qayta olib borilsinmi?',
    ru: 'Везти снова?',
    en: 'Try it again?',
  ),
  'failed.resolve.retryText': L10nText(
    uz: "Buyurtma yana yo'lda bo'ladi.",
    ru: 'Заказ снова будет в пути.',
    en: 'The order will be on the way again.',
  ),
  'failed.resolve.cancel': L10nText(
    uz: 'Buyurtmani bekor qilish',
    ru: 'Отменить заказ',
    en: 'Cancel the order',
  ),
  'failed.resolve.cancelAsk': L10nText(
    uz: 'Buyurtma bekor qilinsinmi?',
    ru: 'Отменить заказ?',
    en: 'Cancel the order?',
  ),
  'failed.resolve.cancelText': L10nText(
    uz: "Buni qaytarib bo'lmaydi. Ovqatni do'konga qaytarish kerak bo'ladi.",
    ru: 'Это нельзя вернуть. Еду нужно будет привезти в заведение.',
    en: 'This cannot be undone. The food then has to go back to the store.',
  ),
  'reason.not_failed': L10nText(
    uz: "Bu buyurtma bo'yicha qaror allaqachon qilingan.",
    ru: 'По этому заказу уже принято решение.',
    en: 'This order has already been decided.',
  ),
  'reason.already_returned': L10nText(
    uz: "Ovqat do'konga qaytgan, qayta olib borib bo'lmaydi. Buyurtmani bekor qiling yoki yangisini oching.",
    ru: 'Еда уже в заведении, везти снова нельзя. Отмените заказ или создайте новый.',
    en: 'The food is back at the store and cannot go out again. Cancel the order or make a new one.',
  ),
  'reason.version_conflict': L10nText(
    uz: "Buyurtma shu orada o'zgardi. Yangi holatini ko'rib, qayta bosing.",
    ru: 'Заказ за это время изменился. Посмотрите новое состояние и нажмите снова.',
    en: 'The order changed meanwhile. Look at it again and press once more.',
  ),
};
