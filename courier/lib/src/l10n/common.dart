import 'l10n.dart';

/// Texts every screen may use (`common.*`) and the server's refusal codes (`reason.*`). Feature texts live in
/// `features/<x>/l10n.dart`.
const L10nTable commonL10n = <String, L10nText>{
  'common.appName': L10nText(
    uz: 'Rizqim Kuryer',
    ru: 'Rizqim Курьер',
    en: 'Rizqim Courier',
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
  'common.understood': L10nText(uz: 'Tushunarli', ru: 'Понятно', en: 'Got it'),
  'common.signOut': L10nText(uz: 'Chiqish', ru: 'Выйти', en: 'Sign out'),
  'common.signInAgain': L10nText(
    uz: 'Qayta kirish',
    ru: 'Войти снова',
    en: 'Sign in again',
  ),
  'common.recheck': L10nText(
    uz: 'Qayta tekshirish',
    ru: 'Проверить снова',
    en: 'Check again',
  ),
  'common.wait': L10nText(
    uz: 'Kuting: {time}',
    ru: 'Подождите: {time}',
    en: 'Wait: {time}',
  ),
  'common.noConnection.text': L10nText(
    uz: "Aloqa yo'q. Internetni tekshirib, qayta urining.",
    ru: 'Нет связи. Проверьте интернет и попробуйте снова.',
    en: 'No connection. Check the internet and try again.',
  ),
  'common.serverFailed': L10nText(
    uz: 'Server javob bermadi. Birozdan keyin qayta urining.',
    ru: 'Сервер не ответил. Попробуйте чуть позже.',
    en: 'The server did not answer. Try again in a moment.',
  ),
  'common.offline': L10nText(
    uz: "Aloqa yo'q. Ekrandagi ma'lumot eskirgan bo'lishi mumkin.",
    ru: 'Нет связи. Данные на экране могли устареть.',
    en: 'No connection. What you see may be out of date.',
  ),
  'common.offline.waiting': L10nText(
    uz: "Aloqa yo'q. {count} ta yozuv telefonda saqlangan, aloqa kelgach o'zi yuboriladi.",
    ru: 'Нет связи. Сохранено действий: {count}, они уйдут сами, когда связь появится.',
    en: 'No connection. {count} actions are saved and will be sent by themselves.',
  ),
  'common.silent': L10nText(
    uz: "Server javob bermayapti. Ekrandagi ma'lumot eskirgan bo'lishi mumkin.",
    ru: 'Сервер не отвечает. Данные на экране могли устареть.',
    en: 'The server does not answer. What you see may be out of date.',
  ),
  'common.silent.waiting': L10nText(
    uz: "Server javob bermayapti. {count} ta yozuv telefonda saqlangan, keyinroq o'zi yuboriladi.",
    ru: 'Сервер не отвечает. Сохранено действий: {count}, они уйдут сами чуть позже.',
    en: 'The server does not answer. {count} actions are saved and will be sent by themselves later.',
  ),
  'common.update.title': L10nText(
    uz: 'Ilovani yangilang',
    ru: 'Обновите приложение',
    en: 'Update the app',
  ),
  'common.update.text': L10nText(
    uz: "Bu versiya bilan endi ishlab bo'lmaydi. Yangisini o'rnating: ma'lumotlaringiz saqlanib qoladi.",
    ru: 'С этой версией работать больше нельзя. Установите новую: ваши данные сохранятся.',
    en: 'This version no longer works. Install the new one: your data is kept.',
  ),
  'common.update.textVersion': L10nText(
    uz: "Bu versiya bilan endi ishlab bo'lmaydi. {version} yoki undan yangisini o'rnating: ma'lumotlaringiz saqlanib qoladi.",
    ru: 'С этой версией работать больше нельзя. Установите {version} или новее: ваши данные сохранятся.',
    en: 'This version no longer works. Install {version} or newer: your data is kept.',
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
  'common.update.later': L10nText(
    uz: "Ilova eskirgan. Qo'lingizdagi ishni tugating, keyin yangilang: yangi smena eski versiyada ochilmaydi.",
    ru: 'Приложение устарело. Закончите начатое и обновите его: новая смена в старой версии не откроется.',
    en: 'The app is out of date. Finish what you have, then update: this version cannot start a new shift.',
  ),
  'common.update.notOpened': L10nText(
    uz: "Yuklab olish sahifasi ochilmadi. Restoran egasidan yangi versiyani so'rang.",
    ru: 'Страница загрузки не открылась. Попросите новую версию у владельца заведения.',
    en: 'The download page did not open. Ask the store owner for the new version.',
  ),
  'common.takeover.text': L10nText(
    uz: 'Smenangiz boshqa telefonda ochiq. Bu telefondan yozuvlar yuborilmaydi.',
    ru: 'Ваша смена открыта на другом телефоне. С этого действия не отправляются.',
    en: 'Your shift is open on another phone. Nothing is sent from this one.',
  ),
  'common.takeover.action': L10nText(
    uz: 'Shu telefonga olish',
    ru: 'Перенести сюда',
    en: 'Move it here',
  ),
  'common.takeover.ask': L10nText(
    uz: 'Smena shu telefonga olinsinmi?',
    ru: 'Перенести смену на этот телефон?',
    en: 'Move the shift to this phone?',
  ),
  'common.takeover.askText': L10nText(
    uz: "Boshqa telefonda ish to'xtaydi. U yerda yuborilmagan yozuv bo'lsa, avval o'sha telefonni internetga ulang.",
    ru: 'На другом телефоне работа остановится. Если там есть неотправленные действия, сначала подключите его к интернету.',
    en: 'Work on the other phone stops. If it has unsent actions, connect it to the internet first.',
  ),
  'common.storage.title': L10nText(
    uz: "Telefon xotirasi o'qilmadi",
    ru: 'Не удалось прочитать память телефона',
    en: 'The phone storage could not be read',
  ),
  'common.storage.text': L10nText(
    uz: "Yozuvlaringiz yo'qolmasligi uchun ilova to'xtadi. Telefonda bo'sh joy borligini tekshirib, qayta urining. Ilovani o'chirmang: yuborilmagan yozuvlar yo'qoladi.",
    ru: 'Приложение остановилось, чтобы не потерять ваши действия. Проверьте свободное место и попробуйте снова. Не удаляйте приложение: неотправленные действия пропадут.',
    en: 'The app stopped so that none of your actions is lost. Check the free space and try again. Do not uninstall the app: unsent actions would be lost.',
  ),
  'common.storage.inUse.title': L10nText(
    uz: 'Ilova ikki marta ochilgan',
    ru: 'Приложение открыто дважды',
    en: 'The app is open twice',
  ),
  'common.storage.inUse': L10nText(
    uz: 'Rizqim Kuryer boshqa oynada ham ochiq. Uni yoping va qayta urining. Yozuvlaringiz saqlangan.',
    ru: 'Rizqim Курьер открыт ещё в одном окне. Закройте его и попробуйте снова. Ваши действия сохранены.',
    en: 'Rizqim Courier is open in another window too. Close it and try again. Your actions are kept.',
  ),
  'common.storage.tokens': L10nText(
    uz: "Kirish ma'lumotlari o'qilmadi. Qayta urining; bo'lmasa, SMS kod bilan qayta kiring. Yuborilmagan yozuvlaringiz saqlangan.",
    ru: 'Не удалось прочитать данные входа. Попробуйте снова или войдите с кодом из SMS. Неотправленные действия сохранены.',
    en: 'Your sign-in could not be read. Try again, or sign in with an SMS code. Your unsent actions are kept.',
  ),
};

/// `data.reason` codes of the server that the app words itself. A code that is not here is shown with the server's
/// own message (AppL10n.reason). Waves K1-K3 add their codes to their own feature tables under `reason.*`.
const L10nTable reasonL10n = <String, L10nText>{
  'reason.courier_app_off': L10nText(
    uz: "Kuryer ilovasi bu restoran uchun yoqilmagan.",
    ru: 'Приложение курьера не включено для этого заведения.',
    en: 'The courier app is not enabled for this store.',
  ),
  'reason.app_outdated': L10nText(
    uz: 'Ilova eskirgan. Yangilang.',
    ru: 'Приложение устарело. Обновите его.',
    en: 'The app is out of date. Please update it.',
  ),
  'reason.not_courier': L10nText(
    uz: "Siz endi kuryerlar ro'yxatida emassiz. Restoran egasi yoki menejeriga murojaat qiling.",
    ru: 'У вас больше нет прав курьера. Обратитесь к владельцу или менеджеру заведения.',
    en: 'You no longer have the courier right. Talk to the store owner or manager.',
  ),
  'reason.shift_on_other_device': L10nText(
    uz: 'Smenangiz boshqa telefonda ochiq.',
    ru: 'Ваша смена открыта на другом телефоне.',
    en: 'Your shift is open on another phone.',
  ),
  'reason.device_mismatch': L10nText(
    uz: 'Smenangiz boshqa telefonda ochiq.',
    ru: 'Ваша смена открыта на другом телефоне.',
    en: 'Your shift is open on another phone.',
  ),
  'reason.device_invalid': L10nText(
    uz: 'Yozuvlar yuborilmayapti: server bu telefonni tanimayapti. Qayta kiring, yozuvlar saqlanib qoladi.',
    ru: 'Действия не отправляются: сервер не узнаёт этот телефон. Войдите снова, действия сохранятся.',
    en: 'Actions are not being sent: the server does not know this phone. Sign in again, your actions are kept.',
  ),
  'reason.notifications_required': L10nText(
    uz: "Bildirishnomalar o'chiq, yangi buyurtma eshitilmaydi. Avval ularni yoqing.",
    ru: 'Уведомления выключены, нового заказа не будет слышно. Сначала включите их.',
    en: 'Notifications are off, so a new order would not be heard. Turn them on first.',
  ),
  'reason.tracking_required': L10nText(
    uz: "Bu restoranda smena uchun joylashuvga ruxsat kerak.",
    ru: 'В этом заведении для смены нужен доступ к местоположению.',
    en: 'This store needs location access for a shift.',
  ),
};
