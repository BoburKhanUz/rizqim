import '../../l10n/l10n.dart';

/// Texts of the `confirm` feature (wave K1-A3). Keys start with `confirm.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable confirmL10n = <String, L10nText>{
  'confirm.title': L10nText(uz: 'Topshirish', ru: 'Вручение', en: 'Hand over'),
  'confirm.ask': L10nText(
    uz: '№ {code} buyurtma mijozga berildimi?',
    ru: 'Заказ № {code} отдан клиенту?',
    en: 'Did the customer get order {code}?',
  ),
  'confirm.yes': L10nText(
    uz: 'Ha, topshirdim',
    ru: 'Да, вручил(а)',
    en: 'Yes, handed over',
  ),
  'confirm.yesCash': L10nText(
    uz: 'Ha, {sum} oldim va topshirdim',
    ru: 'Да, {sum} взял(а), заказ отдал(а)',
    en: 'Yes, took {sum} and handed over',
  ),
  'confirm.no': L10nText(
    uz: "Yo'q, orqaga",
    ru: 'Нет, назад',
    en: 'No, go back',
  ),
  'confirm.back': L10nText(uz: 'Orqaga', ru: 'Назад', en: 'Back'),
  'confirm.code.ask': L10nText(
    uz: 'Mijoz aytgan 4 xonali kod',
    ru: 'Код из 4 цифр от клиента',
    en: 'The 4-digit code from the customer',
  ),
  'confirm.code.wrong': L10nText(
    uz: "Kod noto'g'ri. Yana {count} marta urinish mumkin.",
    ru: 'Код неверный. Осталось попыток: {count}.',
    en: 'Wrong code. Tries left: {count}.',
  ),
  'confirm.code.offline': L10nText(
    uz: "Aloqa yo'q: kod keyin tekshiriladi. Kodsiz yoki noto'g'ri kod bilan topshirsangiz, restoran buni tekshiradi.",
    ru: 'Нет связи: код проверится позже. Если вручить без кода или с неверным, заведение будет разбираться.',
    en: 'No connection: the code is checked later. Without a code or with a wrong one the store will look into it.',
  ),
  'confirm.code.unchecked': L10nText(
    uz: "Kodni hozir tekshirib bo'lmaydi: keyin tekshiriladi. Kodsiz yoki noto'g'ri kod bilan topshirsangiz, restoran buni tekshiradi.",
    ru: 'Сейчас код не проверить: проверится позже. Если вручить без кода или с неверным, заведение будет разбираться.',
    en: 'The code cannot be checked now: it is checked later. Without a code or with a wrong one the store will look into it.',
  ),
  'confirm.locked': L10nText(
    uz: "Kod 5 marta noto'g'ri kiritildi. Restoranga qo'ng'iroq qiling: topshirilganini restoran tasdiqlaydi.",
    ru: 'Код 5 раз введён неверно. Позвоните в заведение: вручение подтвердят там.',
    en: 'The code was wrong 5 times. Call the store: they will confirm the delivery.',
  ),
  'confirm.unknown': L10nText(
    uz: "Bu buyurtmani tasdiqlash usulini ilovaning ushbu versiyasi bilmaydi. Restoranga qo'ng'iroq qiling: topshirilganini restoran tasdiqlaydi.",
    ru: 'Эта версия приложения не знает, как подтвердить этот заказ. Позвоните в заведение: вручение подтвердят там.',
    en: 'This version of the app does not know how to confirm this order. Call the store: they will confirm the delivery.',
  ),
  'confirm.callStore': L10nText(
    uz: "Restoranga qo'ng'iroq",
    ru: 'Позвонить в заведение',
    en: 'Call the store',
  ),
  'confirm.changed': L10nText(
    uz: "To'xtang: buyurtma bekor qilindi yoki endi sizda emas. Mijozga bermang, buyurtma ekraniga qarang.",
    ru: 'Стоп: заказ отменён или больше не ваш. Не отдавайте его, посмотрите экран заказа.',
    en: 'Stop: the order was cancelled or is no longer yours. Do not hand it over, see the order screen.',
  ),
  'reason.code_invalid': L10nText(
    uz: "Mijoz kodi noto'g'ri. Qayta so'rab, yana kiriting.",
    ru: 'Код клиента неверный. Спросите ещё раз и введите снова.',
    en: 'The customer code is wrong. Ask again and enter it once more.',
  ),
  'reason.code_locked': L10nText(
    uz: "Kod juda ko'p marta noto'g'ri kiritildi. Restoranga qo'ng'iroq qiling: topshirilganini restoran tasdiqlaydi.",
    ru: 'Код слишком много раз введён неверно. Позвоните в заведение: вручение подтвердят там.',
    en: 'The code was wrong too many times. Call the store: they will confirm the delivery.',
  ),
  'reason.confirmation_required': L10nText(
    uz: "Mijozning kodi kerak. Kodni so'rab, qayta topshiring.",
    ru: 'Нужен код клиента. Спросите код и отметьте вручение снова.',
    en: 'The customer code is needed. Ask for it and mark it delivered again.',
  ),
};
