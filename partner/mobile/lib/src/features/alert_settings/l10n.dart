import '../../l10n/l10n.dart';

/// Texts of the `alert_settings` feature. Keys start with `alertSettings.`; every text is written in the three languages
/// (test/l10n_test.dart checks it).
const L10nTable alertSettingsL10n = <String, L10nText>{
  'alertSettings.title': L10nText(
    uz: 'Signal sozlamalari',
    ru: 'Настройки сигнала',
    en: 'Alarm settings',
  ),
  'alertSettings.noRight': L10nText(
    uz: "Hisobingizda buyurtmalarni boshqarish huquqi yo'q, shuning uchun signal kelmaydi. Huquqni do'kon egasi beradi.",
    ru: 'У вашей учётной записи нет права управлять заказами, поэтому сигнал не приходит. Право даёт владелец заведения.',
    en: 'Your account has no right to handle orders, so no alarm comes. The store owner can give it.',
  ),
  'alertSettings.unsure': L10nText(
    uz: "Aloqa uzildi, shuning uchun sozlama o'zgargan-o'zgarmagani noma'lum. Serverdan o'qilgach, shu yerda ko'rinadi.",
    ru: 'Связь прервалась, поэтому неизвестно, изменилась ли настройка. Она появится здесь, когда сервер ответит.',
    en: 'The connection broke, so it is not known whether the setting changed. It appears here once the server answers.',
  ),
  'alertSettings.reread': L10nText(
    uz: "Aloqa uzilib qoldi. Pastda serverdagi hozirgi sozlama: kerakli o'zgarish ko'rinmasa, qayta tanlang.",
    ru: 'Связь прервалась. Ниже то, что сейчас на сервере: если нужного изменения нет, выберите снова.',
    en: 'The connection broke. Below is what the server has now: if your change is not there, choose it again.',
  ),
  'alertSettings.away.title': L10nText(
    uz: 'Ishda emasman',
    ru: 'Я не на работе',
    en: 'I am not at work',
  ),
  'alertSettings.away.text': L10nText(
    uz: "Tanlangan vaqtgacha telefoningiz chalmaydi, keyin signal o'zi yoqiladi. Hammaga emas, faqat sizga tegishli.",
    ru: 'До выбранного времени ваш телефон не зазвонит, потом сигнал включится сам. Это касается только вас.',
    en: 'Your phone will not ring until the chosen time, then the alarm comes back by itself. This is only about you.',
  ),
  'alertSettings.away.hours': L10nText(
    uz: '2 soatga',
    ru: 'На 2 часа',
    en: 'For 2 hours',
  ),
  'alertSettings.away.morning': L10nText(
    uz: 'Ertalab soat 7:00 gacha',
    ru: 'До 7:00 утра',
    en: 'Until 7:00 in the morning',
  ),
  'alertSettings.away.day': L10nText(
    uz: 'Boshqa kunni tanlash',
    ru: 'Выбрать другой день',
    en: 'Choose another day',
  ),
  'alertSettings.away.dayHelp': L10nText(
    uz: 'Shu kuni soat 7:00 da signal yoqiladi',
    ru: 'В этот день в 7:00 сигнал включится',
    en: 'The alarm comes back on this day at 7:00',
  ),
  'alertSettings.where': L10nText(
    uz: 'Yangi buyurtma tushganda',
    ru: 'Когда приходит новый заказ',
    en: 'When a new order comes in',
  ),
  'alertSettings.mode.ring': L10nText(
    uz: 'Darhol chaladi',
    ru: 'Звонит сразу',
    en: 'Rings at once',
  ),
  'alertSettings.mode.ring.text': L10nText(
    uz: 'Buyurtma tushishi bilan telefoningiz chaladi.',
    ru: 'Телефон зазвонит, как только придёт заказ.',
    en: 'Your phone rings as soon as the order comes in.',
  ),
  'alertSettings.mode.escalation': L10nText(
    uz: 'Hech kim javob bermasa chaladi',
    ru: 'Звонит, если никто не ответил',
    en: 'Rings if nobody answers',
  ),
  'alertSettings.mode.escalation.text': L10nText(
    uz: 'Boshqalar 1,5 daqiqa ichida javob bermasa, sizniki ham chaladi.',
    ru: 'Если другие не ответят за 1,5 минуты, зазвонит и ваш.',
    en: 'If the others do not answer within a minute and a half, yours rings too.',
  ),
  'alertSettings.mode.off': L10nText(
    uz: 'Chalmaydi',
    ru: 'Не звонит',
    en: 'Does not ring',
  ),
  'alertSettings.mode.off.text': L10nText(
    uz: 'Bu yerdagi buyurtmalar uchun telefoningiz chalmaydi.',
    ru: 'По этим заказам ваш телефон не звонит.',
    en: 'Your phone does not ring for these orders.',
  ),
  'alertSettings.mode.default': L10nText(
    uz: 'Odatdagidek',
    ru: 'Как обычно',
    en: 'The usual way',
  ),
  'alertSettings.mode.default.owner': L10nText(
    uz: "Menejer bo'lsa, u javob bermaganda chaladi. Menejer bo'lmasa, darhol chaladi.",
    ru: 'Если есть менеджер, звонит, когда он не ответил. Если менеджера нет, звонит сразу.',
    en: 'With a manager it rings when they do not answer. Without one it rings at once.',
  ),
  'alertSettings.mode.default.manager': L10nText(
    uz: 'Menejerning telefoni darhol chaladi.',
    ru: 'У менеджера телефон звонит сразу.',
    en: "A manager's phone rings at once.",
  ),
  'alertSettings.mode.asAll': L10nText(
    uz: '«Hamma filiallar» dagidek',
    ru: 'Как для всех филиалов',
    en: 'As for all branches',
  ),
  'alertSettings.mode.asAll.text': L10nText(
    uz: "Bu filial uchun alohida sozlama yo'q.",
    ru: 'Для этого филиала нет отдельной настройки.',
    en: 'This branch has no setting of its own.',
  ),
  'alertSettings.stores': L10nText(
    uz: "Boshqa do'konlarim",
    ru: 'Другие мои заведения',
    en: 'My other stores',
  ),
  'alertSettings.linked': L10nText(
    uz: "Bu telefonda boshqa do'koningiz signali ham chaladi: {stores}. U yerdagi buyurtmani qabul qilish uchun hisobni almashtiring.",
    ru: 'На этом телефоне звучит и сигнал другого вашего заведения: {stores}. Чтобы принять заказ оттуда, смените учётную запись.',
    en: 'The alarm of your other store rings on this phone too: {stores}. To accept an order there, switch the account.',
  ),
  'alertSettings.notLinked': L10nText(
    uz: "Shu raqam bilan boshqa do'konda ham ishlaysizmi? Uning signali bu yerda chalishi uchun hisobdan chiqib, SMS kod bilan qayta kiring.",
    ru: 'Работаете с этим номером и в другом заведении? Чтобы его сигнал звучал здесь, выйдите и снова войдите по коду из SMS.',
    en: 'Do you also work in another store with this number? For its alarm to ring here, sign out and sign in again with the SMS code.',
  ),
  'alertSettings.notAllLinked': L10nText(
    uz: "Biror do'koningiz bu ro'yxatda yo'qmi? Hisobdan chiqib, SMS kod bilan qayta kiring.",
    ru: 'Какого-то вашего заведения нет в списке? Выйдите и снова войдите по коду из SMS.',
    en: 'Is one of your stores missing here? Sign out and sign in again with the SMS code.',
  ),
  'alertSettings.switchAccount': L10nText(
    uz: 'Hisobni almashtirish',
    ru: 'Сменить учётную запись',
    en: 'Switch the account',
  ),
};
