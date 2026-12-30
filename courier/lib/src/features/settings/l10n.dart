import '../../l10n/l10n.dart';

/// Texts of the `settings` feature (wave K1-A2). Keys start with `settings.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable settingsL10n = <String, L10nText>{
  'settings.title': L10nText(uz: 'Sozlamalar', ru: 'Настройки', en: 'Settings'),
  'settings.language': L10nText(uz: 'Til', ru: 'Язык', en: 'Language'),
  'settings.phone': L10nText(uz: 'Telefon', ru: 'Телефон', en: 'Phone'),
  'settings.app': L10nText(uz: 'Ilova', ru: 'Приложение', en: 'App'),
  'settings.permissions.all': L10nText(
    uz: 'Hammasi berilgan',
    ru: 'Всё разрешено',
    en: 'All granted',
  ),
  'settings.permissions.missing': L10nText(
    uz: '{count} ta ruxsat berilmagan',
    ru: 'Не выдано разрешений: {count}',
    en: '{count} not granted',
  ),
  'settings.navigator': L10nText(
    uz: 'Navigator',
    ru: 'Навигатор',
    en: 'Navigator',
  ),
  'settings.navigator.ask': L10nText(
    uz: "Birinchi yo'lda so'ralsin",
    ru: 'Спросить при первом маршруте',
    en: 'Ask with the next route',
  ),
  'settings.pushOff': L10nText(
    uz: 'Bu telefonga bildirishnoma kelmaydi',
    ru: 'Push-уведомления выключены',
    en: 'Push notifications are off',
  ),
  'settings.pushOff.text': L10nText(
    uz: 'Yangi buyurtma ovozi faqat ilova ochiq turganda eshitiladi.',
    ru: 'О новом заказе вы услышите, только пока приложение открыто.',
    en: 'You hear a new order only while the app is open.',
  ),
  'settings.newVersion': L10nText(
    uz: 'Yangi versiya bor: {version}',
    ru: 'Есть новая версия: {version}',
    en: 'New version: {version}',
  ),
  'settings.signOut.ask': L10nText(
    uz: 'Ilovadan chiqasizmi?',
    ru: 'Выйти из приложения?',
    en: 'Sign out?',
  ),
  'settings.signOut.text': L10nText(
    uz: "Qayta kirish uchun SMS kod kerak bo'ladi.",
    ru: 'Чтобы войти снова, понадобится код из SMS.',
    en: 'You will need an SMS code to sign in again.',
  ),
  'settings.signOut.onShift': L10nText(
    uz: "Smenangiz ochiq. Chiqsangiz, yangi buyurtma kelmaydi va smena tugaydi. Qabul qilgan buyurtmangiz bo'lsa, u sizda qoladi, lekin restoran uni boshqa kuryerga berishi mumkin.",
    ru: 'Смена открыта. После выхода новых заказов не будет, и смена закончится. Если вы уже приняли заказ, он останется за вами, но заведение может передать его другому курьеру.',
    en: 'Your shift is open. After you sign out no new orders will come and the shift ends. An order you have accepted stays yours, but the store may give it to another courier.',
  ),
  'settings.signOut.onShift.fleet': L10nText(
    uz: "Smenangiz ochiq. Chiqsangiz, yangi buyurtma kelmaydi va smena tugaydi. Restorandan hali olmagan buyurtmangiz restoranga qaytadi.",
    ru: 'Смена открыта. После выхода новых заказов не будет, и смена закончится. Заказ, который вы ещё не забрали из заведения, вернётся заведению.',
    en: 'Your shift is open. After you sign out no new orders will come and the shift ends. An order you have not picked up yet goes back to the store.',
  ),
  'settings.signOut.waiting': L10nText(
    uz: 'Yuborilmagan yozuvlar bor',
    ru: 'Есть неотправленные действия',
    en: 'There are unsent actions',
  ),
  'settings.signOut.waiting.text': L10nText(
    uz: '{count} ta yozuv hali yuborilmagan. Ular telefonda saqlanadi va faqat siz shu telefondan qayta kirganingizda yuboriladi. Baribir chiqasizmi?',
    ru: 'Действий, не дошедших до сервера: {count}. Они останутся на телефоне и уйдут, только когда вы снова войдёте с него. Всё равно выйти?',
    en: '{count} actions have not reached the server. They stay on this phone and are sent only when you sign in on it again. Sign out anyway?',
  ),
  'settings.signOut.refused': L10nText(
    uz: "Hozir chiqib bo'lmaydi",
    ru: 'Сейчас выйти нельзя',
    en: 'You cannot sign out now',
  ),
  'settings.signOut.refused.text': L10nText(
    uz: "Qo'lingizda buyurtma bor: {orders}. Avval uni topshiring yoki restoranga qaytaring.",
    ru: 'У вас на руках заказ: {orders}. Сначала отдайте его клиенту или верните в заведение.',
    en: 'You have an order in hand: {orders}. Deliver it or bring it back to the store first.',
  ),
  'settings.signOut.refused.blocked': L10nText(
    uz: "Hisobingiz bloklangan, qayta kira olmaysiz. Hali yuborilmagan yozuvlar: {count} ta. Internetga ulaning va ular yuborilguncha kuting.",
    ru: 'Ваш аккаунт заблокирован, войти снова не получится. Ещё не отправлено действий: {count}. Подключитесь к интернету и подождите, пока они уйдут.',
    en: 'Your account is blocked, so you cannot sign in again. Actions not sent yet: {count}. Connect to the internet and wait until they are sent.',
  ),
};
