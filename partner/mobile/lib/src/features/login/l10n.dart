import '../../l10n/l10n.dart';

/// Texts of the `login` feature (wave H1-A2). Keys start with `login.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable loginL10n = <String, L10nText>{
  'login.phone.title': L10nText(
    uz: 'Telefon raqamingiz',
    ru: 'Ваш номер телефона',
    en: 'Your phone number',
  ),
  'login.phone.text': L10nText(
    uz: "Restoran sizni xodim qilib qo'shgan raqamni yozing. Raqam ro'yxatda bo'lsa, SMS kod keladi.",
    ru: 'Введите номер, на который заведение добавило вас как сотрудника. Если он есть в списке, придёт SMS с кодом.',
    en: 'Enter the number the store added you with. If it is on the staff list, an SMS code will arrive.',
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
    uz: "{phone} raqami hech bir restoranning xodimlar ro'yxatida yo'q. Restoran egasidan shu raqamni xodimlar ro'yxatiga qo'shishni so'rang, keyin qayta kiring.",
    ru: 'Номера {phone} нет в списке сотрудников ни одного заведения. Попросите владельца добавить его в список сотрудников и войдите снова.',
    en: '{phone} is not on the staff list of any store. Ask the store owner to add this number to the staff list, then sign in again.',
  ),
  'login.platformAccount': L10nText(
    uz: "Bu raqam Rizqim platformasining hisobiga tegishli. Hamkor ilovasiga restoran egasi yoki menejeri raqami bilan kiriladi.",
    ru: 'Этот номер принадлежит учётной записи платформы Rizqim. В приложение партнёра входят с номером владельца или менеджера заведения.',
    en: 'This number belongs to a Rizqim platform account. The partner app is for the number of a store owner or manager.',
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
    uz: "Raqamingiz bir nechta restoran ro'yxatida bor. Buyurtmalarini shu telefonda boshqaradigan restoranni tanlang.",
    ru: 'Ваш номер есть в списках нескольких заведений. Выберите то, заказами которого будете управлять на этом телефоне.',
    en: 'Your number is on the lists of several stores. Choose the one whose orders you will handle on this phone.',
  ),
  'login.role.owner': L10nText(uz: 'Biznes egasi', ru: 'Владелец', en: 'Owner'),
  'login.role.manager': L10nText(uz: 'Menejer', ru: 'Менеджер', en: 'Manager'),
  'login.role.cashier': L10nText(uz: 'Kassir', ru: 'Кассир', en: 'Cashier'),
  'login.role.waiter': L10nText(uz: 'Ofitsiant', ru: 'Официант', en: 'Waiter'),
  'login.role.cook': L10nText(uz: 'Oshpaz', ru: 'Повар', en: 'Cook'),
  'login.role.hostess': L10nText(uz: 'Hostes', ru: 'Хостес', en: 'Hostess'),
  'login.role.courier': L10nText(uz: 'Kuryer', ru: 'Курьер', en: 'Courier'),
  'login.ended': L10nText(
    uz: 'Hisobdan chiqarildingiz, bu telefon signal olmayapti. Qayta kiring.',
    ru: 'Вы вышли из учётной записи, этот телефон не получает сигнал. Войдите снова.',
    en: 'You were signed out and this phone gets no alarm. Please sign in again.',
  ),
  'login.otherNumber': L10nText(
    uz: 'Boshqa raqam bilan kirish',
    ru: 'Войти с другим номером',
    en: 'Use another number',
  ),
  'login.appOff.title': L10nText(
    uz: "Hamkor ilovasi bu restoranda yoqilmagan",
    ru: 'Приложение партнёра не включено в этом заведении',
    en: 'The partner app is off in this store',
  ),
  'login.appOff.text': L10nText(
    uz: 'Buyurtmalarni hozircha panel yoki Telegram orqali boshqaring. Ilovani yoqish uchun RIZQIM yordamiga yozing, keyin "Qayta tekshirish"ni bosing.',
    ru: 'Пока управляйте заказами в панели или в Telegram. Чтобы включить приложение, напишите в поддержку Rizqim, затем нажмите «Проверить снова».',
    en: 'For now handle the orders in the panel or in Telegram. To turn the app on, write to Rizqim support, then press "Check again".',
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
  'login.wifiPage.title': L10nText(
    uz: "Wi-Fi sahifasi to'sib turibdi",
    ru: 'Мешает страница Wi-Fi',
    en: 'A Wi-Fi page is in the way',
  ),
  'login.wifiPage.text': L10nText(
    uz: "Brauzerni ochib, Wi-Fi'ga kiring yoki mobil internetga o'ting, keyin qayta tekshiring. Yangi kod kerak emas.",
    ru: 'Откройте браузер и войдите в сеть Wi-Fi или включите мобильный интернет, затем проверьте снова. Новый код не нужен.',
    en: 'Open the browser and sign in to the Wi-Fi, or switch to mobile data, then check again. No new code is needed.',
  ),
  'login.serverError.title': L10nText(
    uz: 'Server ilovani tushunmadi',
    ru: 'Сервер не понял приложение',
    en: 'The server did not understand the app',
  ),
  'login.serverError.text': L10nText(
    uz: "Xato {code}. Ilovani yangilang; yordam bermasa, Rizqim'ga shu raqamni ayting. Yangi kod kerak emas.",
    ru: 'Ошибка {code}. Обновите приложение; если не поможет, сообщите этот номер в Rizqim. Новый код не нужен.',
    en: 'Error {code}. Update the app; if that does not help, tell Rizqim this number. No new code is needed.',
  ),
  'login.outdated': L10nText(
    uz: "Bu versiya bilan kirib bo'lmaydi. Ilovani yangilang va qayta kiring.",
    ru: 'С этой версией войти нельзя. Обновите приложение и войдите снова.',
    en: 'This version cannot sign in any more. Update the app and sign in again.',
  ),
  'login.account.both': L10nText(
    uz: "Boshqa restoraningizning signali ham shu telefonda chaladi. Uning buyurtmasini qabul qilish uchun hisobni almashtirasiz: chiqib, SMS kod bilan qayta kirasiz.",
    ru: 'Сигнал другого вашего заведения тоже звучит на этом телефоне. Чтобы принять его заказ, смените учётную запись: выйдите и снова войдите по коду из SMS.',
    en: 'The alarm of your other store rings on this phone too. To accept its order, switch the account: sign out and sign in again with an SMS code.',
  ),
  'login.role.title': L10nText(
    uz: 'Bu ilova biznes egasi va menejerlar uchun',
    ru: 'Это приложение для владельцев и менеджеров',
    en: 'This app is for owners and managers',
  ),
  'login.role.text': L10nText(
    uz: "Hisobingizda biznes egasi yoki menejer ruxsati yo'q, shuning uchun buyurtmalar bu yerda ochilmaydi va signal chalmaydi. Kassada Rizqim kassa ilovasida ishlang. Ruxsat kerak bo'lsa, restoran egasiga ayting.",
    ru: 'У вашей учётной записи нет прав владельца или менеджера, поэтому заказы здесь не открываются и сигнал не звучит. На кассе работайте в приложении Rizqim для кассы. Если права нужны, скажите владельцу заведения.',
    en: 'Your account is not an owner or a manager, so orders do not open here and no alarm rings. At the till use the Rizqim till app. If you need the right, ask the store owner.',
  ),
  'login.refused.title': L10nText(
    uz: "Bu hisob bilan kirib bo'lmadi",
    ru: 'С этой учётной записью войти не удалось',
    en: 'This account cannot be used here',
  ),
  'login.tooManyReads.title': L10nText(
    uz: "So'rovlar ko'payib ketdi",
    ru: 'Слишком много запросов',
    en: 'Too many requests',
  ),
  'login.tooManyReads.text': L10nText(
    uz: 'Tugmadagi vaqt tugashini kuting, keyin qayta tekshiring. Yangi kod kerak emas.',
    ru: 'Подождите, пока не истечёт время на кнопке, и проверьте снова. Новый код не нужен.',
    en: 'Wait until the time on the button is over, then check again. No new code is needed.',
  ),
};
