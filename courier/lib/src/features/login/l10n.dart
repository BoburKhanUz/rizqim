import '../../l10n/l10n.dart';

/// Texts of the `login` feature (wave K1-A2). Keys start with `login.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable loginL10n = <String, L10nText>{
  'login.phone.title': L10nText(
    uz: 'Telefon raqamingiz',
    ru: 'Ваш номер телефона',
    en: 'Your phone number',
  ),
  'login.phone.text': L10nText(
    uz: "Restoran yoki RIZQIM sizni ro'yxatga qo'shgan raqamni yozing. Raqam ro'yxatda bo'lsa, SMS kod keladi.",
    ru: 'Введите номер, с которым заведение или RIZQIM добавили вас в список. Если номер в списке, придёт код по SMS.',
    en: 'Enter the number the store or RIZQIM has put on its list for you. If it is on the list, a code comes by SMS.',
  ),
  'login.phone.label': L10nText(
    uz: 'Telefon raqami',
    ru: 'Номер телефона',
    en: 'Phone number',
  ),
  'login.phone.send': L10nText(
    uz: 'Kod olish',
    ru: 'Получить код',
    en: 'Get a code',
  ),
  'login.privacy': L10nText(
    uz: 'Kirish orqali maxfiylik siyosatiga rozilik bildirasiz.',
    ru: 'Входя в приложение, вы соглашаетесь с политикой конфиденциальности.',
    en: 'By signing in you agree to the privacy policy.',
  ),
  'login.phoneInvalid': L10nText(
    uz: "Raqam to'liq emas: +998 dan keyin 9 ta raqam yozing.",
    ru: 'Номер неполный: после +998 нужно 9 цифр.',
    en: 'The number is not complete: 9 digits after +998.',
  ),
  'login.code.title': L10nText(uz: 'SMS kod', ru: 'Код из SMS', en: 'SMS code'),
  'login.code.text': L10nText(
    uz: '{phone} raqamiga yuborilgan 6 xonali kodni yozing. Kod kelmasa, raqamni tekshiring.',
    ru: 'Введите 6 цифр, отправленные на {phone}. Если код не пришёл, проверьте номер.',
    en: 'Enter the 6 digits sent to {phone}. If no code arrives, check the number.',
  ),
  'login.code.label': L10nText(
    uz: '6 xonali kod',
    ru: 'Код из 6 цифр',
    en: '6-digit code',
  ),
  'login.code.enter': L10nText(uz: 'Kirish', ru: 'Войти', en: 'Sign in'),
  'login.code.resend': L10nText(
    uz: 'Yangi kod olish',
    ru: 'Получить новый код',
    en: 'Get a new code',
  ),
  'login.code.resendIn': L10nText(
    uz: 'Yangi kod: {time} dan keyin',
    ru: 'Новый код через {time}',
    en: 'New code in {time}',
  ),
  'login.codeWrong': L10nText(
    uz: "Kod noto'g'ri yoki eskirgan. Qayta yozing yoki yangi kod oling.",
    ru: 'Код неверный или устарел. Введите ещё раз или получите новый.',
    en: 'The code is wrong or too old. Type it again or get a new one.',
  ),
  'login.notStaff': L10nText(
    uz: "{phone} raqami ro'yxatda yo'q. Restoran kuryeri bo'lsangiz, restoran egasidan, RIZQIM kuryeri bo'lsangiz, RIZQIM yordamidan shu raqamni qo'shishni so'rang, keyin qayta kiring.",
    ru: 'Номера {phone} нет в списке. Попросите добавить его: курьер заведения — владельца заведения, курьер RIZQIM — поддержку RIZQIM, затем войдите снова.',
    en: "The number {phone} is on no list. Ask for it to be added: a store's courier asks the store's owner, a RIZQIM courier asks RIZQIM support. Then sign in again.",
  ),
  'login.platformAccount': L10nText(
    uz: 'Bu raqam RIZQIM xodimlarining hisobiga tegishli. Kuryer ilovasiga kuryer raqami bilan kiriladi.',
    ru: 'Этот номер принадлежит учётной записи платформы Rizqim. В приложение курьера входят с номером сотрудника заведения.',
    en: 'This number belongs to a Rizqim platform account. The courier app is for the number of a store employee.',
  ),
  'login.accountBlocked': L10nText(
    uz: 'Hisobingiz bloklangan. RIZQIM yordamiga murojaat qiling.',
    ru: 'Ваша учётная запись заблокирована, войти в неё нельзя. Обратитесь в поддержку Rizqim.',
    en: 'Your account is blocked, so you cannot sign in to it. Contact Rizqim support.',
  ),
  'login.choiceExpired': L10nText(
    uz: "Tanlash vaqti o'tib ketdi. Yangi kod olib, qayta kiring.",
    ru: 'Время выбора истекло. Получите новый код и войдите снова.',
    en: 'The choice took too long. Get a new code and sign in again.',
  ),
  'login.account.title': L10nText(
    uz: "Qaysi restoranda ishlaysiz?",
    ru: 'В каком заведении вы работаете?',
    en: 'Which store do you work in?',
  ),
  'login.account.text': L10nText(
    uz: "Raqamingiz bir nechta restoran ro'yxatida bor.",
    ru: 'Ваш номер есть в списках нескольких заведений.',
    en: 'Your number is on the lists of several stores.',
  ),
  'login.account.title.fleet': L10nText(
    uz: 'Qaysi hisob bilan kirasiz?',
    ru: 'С какой учётной записью войти?',
    en: 'Which account do you want to use?',
  ),
  'login.account.text.fleet': L10nText(
    uz: 'Raqamingizda bir nechta hisob bor.',
    ru: 'На вашем номере несколько учётных записей.',
    en: 'Your number has several accounts.',
  ),
  'login.role.owner': L10nText(uz: 'Ega', ru: 'Владелец', en: 'Owner'),
  'login.role.manager': L10nText(uz: 'Menejer', ru: 'Менеджер', en: 'Manager'),
  'login.role.cashier': L10nText(uz: 'Kassir', ru: 'Кассир', en: 'Cashier'),
  'login.role.waiter': L10nText(uz: 'Ofitsiant', ru: 'Официант', en: 'Waiter'),
  'login.role.cook': L10nText(uz: 'Oshpaz', ru: 'Повар', en: 'Cook'),
  'login.role.hostess': L10nText(uz: 'Hostes', ru: 'Хостес', en: 'Hostess'),
  'login.role.courier': L10nText(uz: 'Kuryer', ru: 'Курьер', en: 'Courier'),
  'login.role.fleet_courier': L10nText(
    uz: 'RIZQIM kuryeri',
    ru: 'Курьер RIZQIM',
    en: 'RIZQIM courier',
  ),
  'reason.fleet_not_approved': L10nText(
    uz: "Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz.",
    ru: 'Ваша заявка рассматривается. Мы сообщим, когда её одобрят.',
    en: 'Your application is being reviewed. We will tell you when it is approved.',
  ),
  'login.fleetBlocked.title': L10nText(
    uz: 'Hisobingiz bloklangan',
    ru: 'Ваш аккаунт заблокирован',
    en: 'Your account is blocked',
  ),
  'login.fleetBlocked.text': L10nText(
    uz: 'RIZQIM yordamiga murojaat qiling.',
    ru: 'Обратитесь в поддержку RIZQIM.',
    en: 'Contact RIZQIM support.',
  ),
  'login.ended': L10nText(
    uz: 'Kirish vaqti tugadi, qayta kiring. Yuborilmagan yozuvlaringiz telefonda saqlangan.',
    ru: 'Сеанс завершён, войдите снова. Неотправленные действия сохранены на телефоне.',
    en: 'The session has ended, please sign in again. Your unsent actions are kept on the phone.',
  ),
  'login.checking': L10nText(
    uz: 'Hisob tekshirilmoqda…',
    ru: 'Проверяем учётную запись…',
    en: 'Checking the account…',
  ),
  'login.leaving': L10nText(
    uz: 'Chiqilmoqda…',
    ru: 'Выходим…',
    en: 'Signing out…',
  ),
  'login.otherNumber': L10nText(
    uz: 'Boshqa raqam bilan kirish',
    ru: 'Войти с другим номером',
    en: 'Use another number',
  ),
  'login.notCourier.title': L10nText(
    uz: "Bu hisob kuryer qilib qo'shilmagan",
    ru: 'У этой записи нет прав курьера',
    en: 'This account is not a courier',
  ),
  'login.notCourier.text': L10nText(
    uz: 'Restoran egasi yoki menejeri sizni xodimlar ro\'yxatiga kuryer qilib qo\'shishi kerak. Qo\'shgach, "Qayta tekshirish"ni bosing.',
    ru: 'Владелец или менеджер заведения должен дать вам права курьера в списке сотрудников. После этого нажмите «Проверить снова».',
    en: 'The store owner or manager has to give you the courier right in the staff list. Then press "Check again".',
  ),
  'login.appOff.title': L10nText(
    uz: "Kuryer ilovasi bu restoranda yoqilmagan",
    ru: 'Приложение курьера не включено в этом заведении',
    en: 'The courier app is off in this store',
  ),
  'login.appOff.text': L10nText(
    uz: "Restoran egasidan kuryer ilovasini yoqishni so'rang, keyin \"Qayta tekshirish\"ni bosing.",
    ru: 'Попросите владельца заведения включить приложение курьера и нажмите «Проверить снова».',
    en: 'Ask the store owner to turn the courier app on, then press "Check again".',
  ),
  'login.noConnection.title': L10nText(
    uz: "Aloqa yo'q",
    ru: 'Нет связи',
    en: 'No connection',
  ),
  'login.noConnection.text': L10nText(
    uz: "Kirdingiz, lekin ma'lumotni olib bo'lmadi. Internetni tekshiring: yangi kod kerak emas.",
    ru: 'Вы вошли, но данные не загрузились. Проверьте интернет: новый код не нужен.',
    en: 'You are signed in, but the data did not load. Check the internet: no new code is needed.',
  ),
  'login.tooMany.title': L10nText(
    uz: "Urinishlar ko'payib ketdi",
    ru: 'Слишком много попыток',
    en: 'Too many attempts',
  ),
  'login.tooMany.text': L10nText(
    uz: "Urinishlar ko'payib ketdi. Tugmadagi vaqt tugashini kuting.",
    ru: 'Слишком много попыток. Подождите, пока не истечёт время на кнопке.',
    en: 'Too many attempts. Wait until the time on the button is over.',
  ),
  'login.serverFailed.title': L10nText(
    uz: 'Server javob bermadi',
    ru: 'Сервер не ответил',
    en: 'The server did not answer',
  ),
  'login.serverFailed.text': L10nText(
    uz: 'Birozdan keyin qayta tekshiring. Yangi kod kerak emas.',
    ru: 'Проверьте снова чуть позже. Новый код не нужен.',
    en: 'Check again in a moment. No new code is needed.',
  ),
};
