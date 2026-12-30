import 'l10n.dart';

/// Texts every screen may use (`common.*`) and the server's refusal codes (`reason.*`). Feature texts live in
/// `features/<x>/l10n.dart`.
const L10nTable commonL10n = <String, L10nText>{
  'common.appName': L10nText(
    uz: 'Rizqim Hamkor',
    ru: 'Rizqim Партнёр',
    en: 'Rizqim Partner',
  ),
  'common.ok': L10nText(uz: 'OK', ru: 'ОК', en: 'OK'),
  'common.cancel': L10nText(uz: 'Bekor qilish', ru: 'Отмена', en: 'Cancel'),
  'common.close': L10nText(uz: 'Yopish', ru: 'Закрыть', en: 'Close'),
  'common.retry': L10nText(
    uz: 'Qayta urinish',
    ru: 'Повторить',
    en: 'Try again',
  ),
  'common.noConnection': L10nText(
    uz: "Aloqa yo'q",
    ru: 'Нет связи',
    en: 'No connection',
  ),
  'common.version': L10nText(
    uz: 'Versiya {version}',
    ru: 'Версия {version}',
    en: 'Version {version}',
  ),
  'common.recheck': L10nText(
    uz: 'Qayta tekshirish',
    ru: 'Проверить снова',
    en: 'Check again',
  ),
  'common.checking': L10nText(
    uz: 'Tekshirilmoqda…',
    ru: 'Проверяем…',
    en: 'Checking…',
  ),
  'common.loading': L10nText(
    uz: 'Yuklanmoqda…',
    ru: 'Загружаем…',
    en: 'Loading…',
  ),
  'common.starting': L10nText(
    uz: "Restoran ma'lumoti olinmoqda…",
    ru: 'Загружаем данные заведения…',
    en: 'Loading your store…',
  ),
  'common.wait': L10nText(
    uz: 'Kuting: {time}',
    ru: 'Подождите: {time}',
    en: 'Wait: {time}',
  ),
  'common.waitText': L10nText(
    uz: "Urinishlar ko'payib ketdi. {time} kuting va qayta urinib ko'ring.",
    ru: 'Слишком много попыток. Подождите {time} и попробуйте снова.',
    en: 'Too many attempts. Wait {time} and try again.',
  ),
  'common.tooMany': L10nText(
    uz: "Urinishlar ko'payib ketdi. Tugmadagi vaqt tugashini kuting.",
    ru: 'Слишком много попыток. Подождите, пока не истечёт время на кнопке.',
    en: 'Too many attempts. Wait until the time on the button is over.',
  ),
  'common.noConnection.text': L10nText(
    uz: "Internet yo'q. Aloqani tekshirib, qayta urinib ko'ring.",
    ru: 'Нет интернета. Проверьте связь и попробуйте снова.',
    en: 'No internet. Check the connection and try again.',
  ),
  'common.serverFailed': L10nText(
    uz: "Server javob bermadi. Birozdan keyin qayta urinib ko'ring.",
    ru: 'Сервер не ответил. Попробуйте чуть позже.',
    en: 'The server did not answer. Try again in a moment.',
  ),
  'common.wifiPage': L10nText(
    uz: "Internet o'rniga Wi-Fi sahifasi javob beryapti. Brauzerni ochib, Wi-Fi'ga kiring yoki mobil internetga o'ting.",
    ru: 'Вместо интернета отвечает страница Wi-Fi. Откройте браузер и войдите в сеть Wi-Fi или включите мобильный интернет.',
    en: 'A Wi-Fi page answers instead of the internet. Open the browser and sign in to the Wi-Fi, or switch to mobile data.',
  ),
  'common.sessionEnded': L10nText(
    uz: 'Hisobdan chiqilgan. Qayta kiring.',
    ru: 'Вы вышли из учётной записи. Войдите снова.',
    en: 'You are signed out. Please sign in again.',
  ),
  'common.dayTime': L10nText(
    uz: '{day}, soat {time}',
    ru: '{day}, {time}',
    en: '{day}, {time}',
  ),
  'common.tab.orders': L10nText(uz: 'Buyurtmalar', ru: 'Заказы', en: 'Orders'),
  'common.tab.soon': L10nText(
    uz: "Bu bo'lim keyingi versiyada ochiladi.",
    ru: 'Этот раздел появится в следующей версии.',
    en: 'This section opens in the next version.',
  ),
  'common.offline': L10nText(
    uz: "Internet yo'q: bu telefonga signal kelmaydi. Aloqani tekshiring.",
    ru: 'Нет интернета: сигнал на этот телефон не придёт. Проверьте связь.',
    en: 'No internet: no alarm will reach this phone. Check the connection.',
  ),
  'common.serverSilent': L10nText(
    uz: "Server javob bermayapti: signal kelmasligi mumkin, ko'rinayotgan ma'lumot esa eskirgan bo'lishi mumkin.",
    ru: 'Сервер не отвечает: сигнал может не прийти, а данные на экране могли устареть.',
    en: 'The server is not answering: the alarm may not come, and what you see may be out of date.',
  ),
  'common.wifiPage.alarm': L10nText(
    uz: "Wi-Fi sahifasi internetni to'sib turibdi: bu telefonga signal kelmaydi. Brauzerni ochib, Wi-Fi'ga kiring yoki mobil internetga o'ting.",
    ru: 'Страница Wi-Fi закрывает интернет: сигнал на этот телефон не придёт. Откройте браузер и войдите в сеть Wi-Fi или включите мобильный интернет.',
    en: 'A Wi-Fi page blocks the internet: no alarm will reach this phone. Open the browser and sign in to the Wi-Fi, or switch to mobile data.',
  ),
  'common.serverError': L10nText(
    uz: "Server ilovani tushunmadi (xato {code}): signal kelmasligi mumkin. Ilovani yangilang; yordam bermasa, Rizqim'ga shu raqamni ayting.",
    ru: 'Сервер не понял приложение (ошибка {code}): сигнал может не прийти. Обновите приложение; если не поможет, сообщите этот номер в Rizqim.',
    en: 'The server did not understand the app (error {code}): the alarm may not come. Update the app; if that does not help, tell Rizqim this number.',
  ),
  'common.noToken': L10nText(
    uz: "Bu telefon hali serverda ro'yxatga olinmadi: ilova yopiq bo'lsa, u chalmaydi. Ilovani ochiq qoldiring, o'zi qayta urinadi.",
    ru: 'Этот телефон ещё не записан на сервере: при закрытом приложении он не зазвонит. Оставьте приложение открытым, оно попробует снова само.',
    en: 'The server does not have this phone yet: it will not ring while the app is closed. Keep the app open, it tries again by itself.',
  ),
  'common.unsure': L10nText(
    uz: "Aloqa uzildi: signal sozlamangiz o'zgargan-o'zgarmagani noma'lum. Aloqa tiklangach, o'zi tekshiriladi.",
    ru: 'Связь прервалась: неизвестно, изменилась ли настройка вашего сигнала. Проверится само, когда связь вернётся.',
    en: 'The connection broke: it is not known whether your alarm setting changed. It will be checked when the connection is back.',
  ),
  'common.noPhone': L10nText(
    uz: "Buyurtmani qabul qilishga tayyor telefon yo'q: {branches}. U yerga tushgan yangi buyurtma javobsiz qolishi mumkin.",
    ru: 'Нет телефона, готового принять заказ: {branches}. Новый заказ там может остаться без ответа.',
    en: 'No phone is ready to accept an order for: {branches}. A new order there may go unanswered.',
  ),
  'common.noPhone.one': L10nText(
    uz: "Buyurtmani qabul qilishga tayyor telefon yo'q. Yangi buyurtma javobsiz qolishi mumkin.",
    ru: 'Нет телефона, готового принять заказ. Новый заказ может остаться без ответа.',
    en: 'No phone is ready to accept an order. A new order may go unanswered.',
  ),
  'common.noPhone.open': L10nText(
    uz: 'Signalni sozlash',
    ru: 'Настроить сигнал',
    en: 'Set up the alarm',
  ),
  'common.away': L10nText(
    uz: 'Siz ishda emassiz: {time} gacha telefoningiz chalmaydi.',
    ru: 'Вы не на работе: до {time} ваш телефон не зазвонит.',
    en: 'You are not at work: your phone will not ring until {time}.',
  ),
  'common.away.back': L10nText(
    uz: 'Ishga qaytdim',
    ru: 'Я на работе',
    en: 'I am back at work',
  ),
  'common.lastListener': L10nText(
    uz: "Bo'lmadi: {branches} uchun signalni eshitib, buyurtmani qabul qiladigan boshqa odam yo'q. Avval boshqa xodim shu ilovaga kirib, signalni yoqsin.",
    ru: 'Не получилось: кроме вас, некому услышать сигнал для «{branches}» и принять заказ. Сначала пусть другой сотрудник войдёт в это приложение и включит сигнал.',
    en: 'Not possible: nobody but you can hear the alarm for {branches} and accept the order. First another staff member has to sign in to this app and turn the alarm on.',
  ),
  'common.branch.all': L10nText(
    uz: 'Hamma filiallar',
    ru: 'Все филиалы',
    en: 'All branches',
  ),
  'common.branch.title': L10nText(
    uz: 'Filialni tanlash',
    ru: 'Выбор филиала',
    en: 'Choose a branch',
  ),
  'common.branch.text': L10nText(
    uz: "Ro'yxatda tanlangan filial buyurtmalari ko'rinadi. Signal baribir hamma filialdan keladi.",
    ru: 'В списке будут заказы выбранного филиала. Сигнал всё равно приходит от всех филиалов.',
    en: 'The list shows the orders of the chosen branch. The alarm still comes from every branch.',
  ),
  'common.branch.closed': L10nText(
    uz: 'Hozir yopiq',
    ru: 'Сейчас закрыт',
    en: 'Closed now',
  ),
  'common.branch.noPhone': L10nText(
    uz: "Buyurtmani qabul qilishga tayyor telefon yo'q",
    ru: 'Нет телефона, готового принять заказ',
    en: 'No phone is ready to accept an order',
  ),
  'common.update.title': L10nText(
    uz: 'Ilovani yangilang',
    ru: 'Обновите приложение',
    en: 'Update the app',
  ),
  'common.update.text': L10nText(
    uz: 'Bu versiya eskirgan.',
    ru: 'Эта версия устарела.',
    en: 'This version is out of date.',
  ),
  'common.update.closed': L10nText(
    uz: "Bu versiya eskirgan, shuning uchun bu bo'lim yopildi. Signal, uning sozlamalari va buyurtmalar ishlashda davom etadi.",
    ru: 'Эта версия устарела, поэтому раздел закрыт. Сигнал, его настройки и заказы продолжают работать.',
    en: 'This version is out of date, so this section is closed. The alarm, its settings and the orders go on working.',
  ),
  'common.update.required': L10nText(
    uz: 'Ilova eskirgan, uni yangilang. Signal va buyurtmalar hozircha ishlaydi.',
    ru: 'Приложение устарело, обновите его. Сигнал и заказы пока работают.',
    en: 'The app is out of date, please update it. The alarm and the orders still work.',
  ),
  'common.privacy': L10nText(
    uz: 'Maxfiylik siyosati',
    ru: 'Политика конфиденциальности',
    en: 'Privacy policy',
  ),
  'common.privacy.notOpened': L10nText(
    uz: 'Sahifa ochilmadi. Brauzerda yozing: {address}',
    ru: 'Страница не открылась. Наберите в браузере: {address}',
    en: 'The page did not open. Type this in the browser: {address}',
  ),
  'common.update.open': L10nText(uz: 'Yangilash', ru: 'Обновить', en: 'Update'),
  'common.update.back': L10nText(
    uz: 'Buyurtmalarga qaytish',
    ru: 'Вернуться к заказам',
    en: 'Back to the orders',
  ),
  'common.update.notOpened': L10nText(
    uz: "Yangilanish sahifasi ochilmadi. Ilovani bergan odamdan yangi versiyani so'rang.",
    ru: 'Страница обновления не открылась. Попросите новую версию у того, кто дал вам приложение.',
    en: 'The update page did not open. Ask whoever gave you the app for the new version.',
  ),
  'common.signOut': L10nText(uz: 'Chiqish', ru: 'Выйти', en: 'Sign out'),
  'common.signOut.ask': L10nText(
    uz: 'Hisobdan chiqasizmi?',
    ru: 'Выйти из учётной записи?',
    en: 'Sign out?',
  ),
  'common.signOut.text': L10nText(
    uz: "Bu telefonda yangi buyurtma signali chalmay qoladi. Qayta kirish uchun SMS kod kerak bo'ladi.",
    ru: 'На этом телефоне больше не будет сигнала о новых заказах. Чтобы войти снова, понадобится код из SMS.',
    en: 'This phone will no longer ring for new orders. To sign in again you will need an SMS code.',
  ),
  'common.signOut.offline': L10nText(
    uz: "Hozir internet yo'q. Telefondagi ma'lumot darhol o'chadi, serverga esa aloqa tiklangach, ilova ochilganda aytiladi.",
    ru: 'Сейчас нет интернета. Данные на телефоне удалятся сразу, а сервер узнает о выходе, когда связь появится и приложение будет открыто.',
    en: 'There is no internet now. The data on the phone goes at once; the server is told when the connection is back and the app is open.',
  ),
};

/// `data.reason` codes of the server that the app words itself. A code that is not here is shown with the server's
/// own message (AppL10n.reason). Waves H1-H2 add their codes to their own feature tables under `reason.*`.
const L10nTable reasonL10n = <String, L10nText>{
  'reason.partner_app_off': L10nText(
    uz: "Hamkor ilovasi bu restoran uchun yoqilmagan.",
    ru: 'Приложение партнёра не включено для этого заведения.',
    en: 'The partner app is not enabled for this store.',
  ),
  'reason.app_outdated': L10nText(
    uz: 'Ilova eskirgan. Yangilang.',
    ru: 'Приложение устарело. Обновите его.',
    en: 'The app is out of date. Please update it.',
  ),
  'reason.decision_required': L10nText(
    uz: 'Bu buyurtmani qabul qilish yoki rad etish kerak.',
    ru: 'Этот заказ нужно принять или отклонить.',
    en: 'This order has to be accepted or rejected.',
  ),
  'reason.last_listener': L10nText(
    uz: "Sizdan boshqa signal oluvchi yo'q: avval boshqa xodimga signalni yoqing.",
    ru: 'Кроме вас сигнал никто не получает: сначала включите его другому сотруднику.',
    en: 'Nobody else receives the alarm: turn it on for another staff member first.',
  ),
};
