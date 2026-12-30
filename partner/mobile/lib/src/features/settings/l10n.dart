import '../../l10n/l10n.dart';

/// Texts of the `settings` feature. Keys start with `settings.`; every text is written in the three languages
/// (test/l10n_test.dart checks it).
const L10nTable settingsL10n = <String, L10nText>{
  'settings.title': L10nText(uz: 'Sozlamalar', ru: 'Настройки', en: 'Settings'),
  'settings.alarm': L10nText(uz: 'Signal', ru: 'Сигнал', en: 'Alarm'),
  'settings.alarm.ready': L10nText(
    uz: "Bu telefonda sinab ko'rilgan, signal chaladi",
    ru: 'На этом телефоне проверен, сигнал зазвучит',
    en: 'Tested on this phone, the alarm will ring',
  ),
  'settings.alarm.notReady': L10nText(
    uz: "Bu telefonda signal hali sinab ko'rilmagan",
    ru: 'На этом телефоне сигнал ещё не проверен',
    en: 'The alarm has not been tested on this phone yet',
  ),
  'settings.alarm.tested': L10nText(
    uz: "Bu telefonda sinab ko'rilgan",
    ru: 'На этом телефоне проверен',
    en: 'Tested on this phone',
  ),
  'settings.alarm.off': L10nText(
    uz: "Signalni hamma filial uchun o'chirib qo'ygansiz: bu telefon chalmaydi",
    ru: 'Вы отключили сигнал для всех филиалов: этот телефон не зазвонит',
    en: 'You turned the alarm off for every branch: this phone will not ring',
  ),
  'settings.alarm.noRight': L10nText(
    uz: "Buyurtmalarni boshqarish ruxsati yo'q, signal kelmaydi",
    ru: 'Нет права управлять заказами, сигнал не придёт',
    en: 'No right to handle orders, no alarm will come',
  ),
  'settings.alarm.noToken': L10nText(
    uz: "Ilova yopiq bo'lsa, chalmaydi: telefon hali serverda ro'yxatga olinmadi",
    ru: 'При закрытом приложении не зазвонит: телефон ещё не записан на сервере',
    en: 'It will not ring while the app is closed: the server does not have this phone yet',
  ),
  'settings.alarm.unsure': L10nText(
    uz: "Aloqa uzildi: sozlama o'zgargan-o'zgarmagani noma'lum",
    ru: 'Связь прервалась: неизвестно, изменилась ли настройка',
    en: 'The connection broke: it is not known whether the setting changed',
  ),
  'settings.alarm.away': L10nText(
    uz: 'Siz ishda emassiz, {time} gacha chalmaydi',
    ru: 'Вы не на работе, до {time} сигнала не будет',
    en: 'You are not at work, it will not ring until {time}',
  ),
  'settings.checks.hint': L10nText(
    uz: 'Bu telefon chaladimi, sinov signali',
    ru: 'Зазвонит ли этот телефон, пробный сигнал',
    en: 'Will this phone ring, a test alarm',
  ),
  'settings.pushOff': L10nText(
    uz: "Bu ilovada signal o'chiq",
    ru: 'В этой сборке сигнал выключен',
    en: 'The alarm is off in this build',
  ),
  'settings.pushOff.text': L10nText(
    uz: "Ilova yopiq turganda yangi buyurtma chalmaydi. Buyurtmalarni ilovani ochib ko'ring.",
    ru: 'При закрытом приложении новый заказ не зазвучит. Открывайте приложение, чтобы видеть заказы.',
    en: 'A new order will not ring while the app is closed. Open the app to see the orders.',
  ),
  'settings.language': L10nText(uz: 'Til', ru: 'Язык', en: 'Language'),
  'settings.app': L10nText(uz: 'Ilova', ru: 'Приложение', en: 'App'),
  'settings.newVersion': L10nText(
    uz: 'Yangi versiya chiqdi. Yangilash uchun bosing.',
    ru: 'Вышла новая версия. Нажмите, чтобы обновить.',
    en: 'A new version is out. Tap to update.',
  ),
  'settings.phones.title': L10nText(
    uz: 'Telefonlarim',
    ru: 'Мои телефоны',
    en: 'My phones',
  ),
  'settings.phones.hint': L10nText(
    uz: 'Hisobingiz ochiq telefonlar',
    ru: 'Телефоны, где открыта ваша запись',
    en: 'Where your account is open',
  ),
  'settings.phones.text': L10nText(
    uz: "Yo'qolgan yoki boshqa odamga berilgan telefonni shu yerdan chiqarib yuboring.",
    ru: 'Если телефон потерян или отдан другому человеку, выйдите на нём отсюда.',
    en: 'If a phone is lost or was given to somebody else, sign it out here.',
  ),
  'settings.phones.this': L10nText(
    uz: 'Shu telefon',
    ru: 'Этот телефон',
    en: 'This phone',
  ),
  'settings.phones.unnamed': L10nText(
    uz: 'Nomsiz telefon',
    ru: 'Телефон без названия',
    en: 'Unnamed phone',
  ),
  'settings.phones.otherApp': L10nText(
    uz: 'Boshqa Rizqim ilovasi yoki brauzer',
    ru: 'Другое приложение Rizqim или браузер',
    en: 'Another Rizqim app or a browser',
  ),
  'settings.phones.hears': L10nText(
    uz: 'Signal yuboriladi',
    ru: 'Сигнал отправляется',
    en: 'The alarm is sent to it',
  ),
  'settings.phones.deaf': L10nText(
    uz: 'Signal yuborilmaydi: shu telefonda ilovani bir marta oching',
    ru: 'Сигнал не отправляется: откройте на этом телефоне приложение',
    en: 'No alarm is sent to it: open the app on that phone once',
  ),
  'settings.phones.seen': L10nText(
    uz: 'Oxirgi marta: {time}',
    ru: 'Последний раз: {time}',
    en: 'Last used: {time}',
  ),
  'settings.phones.onlyThis': L10nText(
    uz: 'Hisobingiz faqat shu telefonda ochiq.',
    ru: 'Ваша учётная запись открыта только на этом телефоне.',
    en: 'Your account is open on this phone only.',
  ),
  'settings.phones.remove': L10nText(
    uz: 'Chiqarib yuborish',
    ru: 'Выйти на нём',
    en: 'Sign it out',
  ),
  'settings.phones.remove.ask': L10nText(
    uz: 'Bu telefonni chiqarib yuborasizmi?',
    ru: 'Выйти на этом телефоне?',
    en: 'Sign this phone out?',
  ),
  'settings.phones.remove.text': L10nText(
    uz: "«{name}» da hisobingiz yopiladi va u signal olmaydi. Qayta kirish uchun SMS kod kerak bo'ladi.",
    ru: 'На «{name}» ваша учётная запись закроется, сигнал туда больше не придёт. Чтобы войти снова, понадобится код из SMS.',
    en: 'Your account closes on “{name}” and it gets no alarm any more. Signing in there again needs an SMS code.',
  ),
};
