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
    uz: "Hisobingizda buyurtmalarni boshqarish ruxsati yo'q, shuning uchun signal kelmaydi. Ruxsatni restoran egasi beradi.",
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
    uz: "Boshqa restoranlarim",
    ru: 'Другие мои заведения',
    en: 'My other stores',
  ),
  'alertSettings.linked': L10nText(
    uz: "Bu telefonda boshqa restoraningiz signali ham chaladi: {stores}. U yerdagi buyurtmani qabul qilish uchun hisobni almashtiring.",
    ru: 'На этом телефоне звучит и сигнал другого вашего заведения: {stores}. Чтобы принять заказ оттуда, смените учётную запись.',
    en: 'The alarm of your other store rings on this phone too: {stores}. To accept an order there, switch the account.',
  ),
  'alertSettings.notLinked': L10nText(
    uz: "Shu raqam bilan boshqa restoranda ham ishlaysizmi? Uning signali bu yerda chalishi uchun hisobdan chiqib, SMS kod bilan qayta kiring.",
    ru: 'Работаете с этим номером и в другом заведении? Чтобы его сигнал звучал здесь, выйдите и снова войдите по коду из SMS.',
    en: 'Do you also work in another store with this number? For its alarm to ring here, sign out and sign in again with the SMS code.',
  ),
  'alertSettings.notAllLinked': L10nText(
    uz: "Biror restoraningiz bu ro'yxatda yo'qmi? Hisobdan chiqib, SMS kod bilan qayta kiring.",
    ru: 'Какого-то вашего заведения нет в списке? Выйдите и снова войдите по коду из SMS.',
    en: 'Is one of your stores missing here? Sign out and sign in again with the SMS code.',
  ),
  'alertSettings.switchAccount': L10nText(
    uz: 'Hisobni almashtirish',
    ru: 'Сменить учётную запись',
    en: 'Switch the account',
  ),
  'alertSettings.sms.title': L10nText(
    uz: 'Javobsiz buyurtma uchun SMS',
    ru: 'SMS о заказе без ответа',
    en: 'SMS for an unanswered order',
  ),
  // On one line of the title bar, also with large letters
  'alertSettings.sms.page': L10nText(
    uz: 'SMS sozlamasi',
    ru: 'Настройка SMS',
    en: 'SMS settings',
  ),
  'alertSettings.sms.hint': L10nText(
    uz: "Kimga borishi va qo'shimcha raqamlar",
    ru: 'Кому приходит и дополнительные номера',
    en: 'Who gets it, and extra numbers',
  ),
  'alertSettings.sms.oneBranch': L10nText(
    uz: 'Pastdagilar faqat shu filial uchun',
    ru: 'Всё ниже только для этого филиала',
    en: 'Everything below is for this branch only',
  ),
  'alertSettings.sms.switch': L10nText(
    uz: 'SMS yuborish',
    ru: 'Отправлять SMS',
    en: 'Send SMS',
  ),
  'alertSettings.sms.on': L10nText(uz: 'Yoqilgan', ru: 'Включено', en: 'On'),
  'alertSettings.sms.off': L10nText(
    uz: "O'chirilgan",
    ru: 'Выключено',
    en: 'Off',
  ),
  'alertSettings.sms.who': L10nText(
    uz: "Yangi buyurtmaga bir necha daqiqa hech kim javob bermasa, SMS avval restoran egasiga, keyin qo'shimcha raqamlarga, keyin menejerlarga boradi, jami ko'pi bilan 3 ta raqamga.",
    ru: 'Если на новый заказ несколько минут никто не отвечает, SMS приходит сначала владельцу, затем на дополнительные номера, затем менеджерам, всего не больше чем на 3 номера.',
    en: 'If nobody answers a new order for a few minutes, the SMS goes to the owner first, then to the extra numbers, then to the managers, to 3 numbers at most.',
  ),
  'alertSettings.sms.whoIfOn': L10nText(
    uz: "Yoqilsa, SMS avval restoran egasiga, keyin qo'shimcha raqamlarga, keyin menejerlarga boradi, jami ko'pi bilan 3 ta raqamga.",
    ru: 'Если включить, SMS придёт сначала владельцу, затем на дополнительные номера, затем менеджерам, всего не больше чем на 3 номера.',
    en: 'When on, the SMS goes to the owner first, then to the extra numbers, then to the managers, to 3 numbers at most.',
  ),
  'alertSettings.sms.offMeans': L10nText(
    uz: "O'chirsangiz, SMS hech kimga bormaydi, restoran egasiga ham. Ilova signali ishlayveradi.",
    ru: 'Если выключить, SMS не придёт никому, даже владельцу. Сигнал в приложении останется.',
    en: 'If you switch it off, nobody gets an SMS, not even the owner. The alarm in the app stays.',
  ),
  'alertSettings.sms.isOff': L10nText(
    uz: "SMS hech kimga bormaydi, restoran egasiga ham. Telefonda internet bo'lmasa, javobsiz buyurtmadan xabar yetmasligi mumkin.",
    ru: 'SMS не приходит никому, даже владельцу. Если на телефоне нет интернета, о заказе без ответа можно не узнать.',
    en: 'Nobody gets an SMS, not even the owner. A phone without internet may never hear of an unanswered order.',
  ),
  'alertSettings.sms.off.ask': L10nText(
    uz: "SMS o'chirilsinmi?",
    ru: 'Выключить SMS?',
    en: 'Switch the SMS off?',
  ),
  'alertSettings.sms.off.text': L10nText(
    uz: "Javobsiz buyurtma haqida SMS hech kimga bormaydi, restoran egasiga ham. Ilova signali ishlayveradi, qo'shimcha raqamlar saqlanadi.",
    ru: 'SMS о заказе без ответа не придёт никому, даже владельцу. Сигнал в приложении останется, дополнительные номера сохранятся.',
    en: 'Nobody gets an SMS about an unanswered order, not even the owner. The alarm in the app stays, and the extra numbers are kept.',
  ),
  'alertSettings.sms.off.yes': L10nText(
    uz: "O'chirish",
    ru: 'Выключить',
    en: 'Switch off',
  ),
  'alertSettings.sms.readOnly': L10nText(
    uz: "Bu sozlamani faqat restoran egasi o'zgartiradi.",
    ru: 'Эту настройку меняет только владелец заведения.',
    en: 'Only the store owner changes this setting.',
  ),
  'alertSettings.sms.noRight': L10nText(
    uz: "Bu amal uchun ruxsatingiz yo'q. Restoran egasiga murojaat qiling.",
    ru: 'У вас нет права на это действие. Обратитесь к владельцу заведения.',
    en: 'You have no right to do this. Ask the store owner.',
  ),
  'alertSettings.sms.noBranch': L10nText(
    uz: "Filial topilmadi: u o'chirilgan yoki endi sizga tegishli emas.",
    ru: 'Филиал не найден: он удалён или больше не относится к вам.',
    en: 'The branch was not found: it was removed or is not yours any more.',
  ),
  'alertSettings.sms.phones': L10nText(
    uz: "Qo'shimcha raqamlar",
    ru: 'Дополнительные номера',
    en: 'Extra numbers',
  ),
  'alertSettings.sms.noPhones': L10nText(
    uz: "Hali qo'shilmagan. Masalan, oshpaz yoki administrator raqamini qo'shish mumkin.",
    ru: 'Пока нет. Можно добавить, например, номер повара или администратора.',
    en: 'None yet. You can add the number of a cook or an administrator, for example.',
  ),
  'alertSettings.sms.since': L10nText(
    uz: 'Tasdiqlangan: {day}',
    ru: 'Подтверждён: {day}',
    en: 'Confirmed: {day}',
  ),
  'alertSettings.sms.full': L10nText(
    uz: "Ko'pi bilan {n} ta raqam qo'shiladi. Boshqasini qo'shish uchun avval bittasini olib tashlang.",
    ru: 'Можно добавить не больше {n} номеров. Чтобы добавить другой, сначала уберите один.',
    en: 'There can be {n} numbers at most. To add another one, remove one first.',
  ),
  'alertSettings.sms.add': L10nText(
    uz: "Raqam qo'shish",
    ru: 'Добавить номер',
    en: 'Add a number',
  ),
  'alertSettings.sms.added': L10nText(
    uz: "Raqam qo'shildi",
    ru: 'Номер добавлен',
    en: 'The number was added',
  ),
  'alertSettings.sms.remove': L10nText(
    uz: 'Olib tashlash',
    ru: 'Убрать',
    en: 'Remove',
  ),
  'alertSettings.sms.remove.hint': L10nText(
    uz: '{phone} raqamini olib tashlash',
    ru: 'Убрать номер {phone}',
    en: 'Remove {phone}',
  ),
  'alertSettings.sms.remove.ask': L10nText(
    uz: 'Raqam olib tashlansinmi?',
    ru: 'Убрать номер?',
    en: 'Remove the number?',
  ),
  'alertSettings.sms.remove.text': L10nText(
    uz: "{phone} raqamiga javobsiz buyurtma haqida SMS bormaydi. Qayta qo'shish uchun yana kod kerak bo'ladi.",
    ru: 'На {phone} больше не придёт SMS о заказе без ответа. Чтобы вернуть номер, снова понадобится код.',
    en: '{phone} gets no SMS about unanswered orders any more. To add it again a new code is needed.',
  ),
  'alertSettings.sms.phone.text': L10nText(
    uz: "Shu raqamga SMS kod boradi. Raqam egasi yoningizda bo'lsin yoki kodni sizga aytsin.",
    ru: 'На этот номер придёт код по SMS. Пусть владелец номера будет рядом или продиктует вам код.',
    en: 'A code goes to this number by SMS. Its owner should be next to you or read the code out to you.',
  ),
  'alertSettings.sms.send': L10nText(
    uz: 'Kod yuborish',
    ru: 'Отправить код',
    en: 'Send the code',
  ),
  'alertSettings.sms.haveCode': L10nText(
    uz: 'Kod keldi, uni kiritaman',
    ru: 'Код пришёл, ввести его',
    en: 'The code has come, enter it',
  ),
  'alertSettings.sms.code.text': L10nText(
    uz: "{phone} raqamiga kelgan kodni kiriting. Kod kiritilmaguncha raqam qo'shilmaydi.",
    ru: 'Введите код, который пришёл на {phone}. Пока код не введён, номер не добавлен.',
    en: 'Enter the code sent to {phone}. Until then the number is not added.',
  ),
  'alertSettings.sms.confirm': L10nText(
    uz: 'Tasdiqlash',
    ru: 'Подтвердить',
    en: 'Confirm',
  ),
  'alertSettings.sms.toList': L10nText(
    uz: "Ro'yxatga qaytish",
    ru: 'Вернуться к списку',
    en: 'Back to the list',
  ),
  'alertSettings.sms.waitUntil': L10nText(
    uz: 'Kuting: {time} gacha',
    ru: 'Подождите до {time}',
    en: 'Wait until {time}',
  ),
  'alertSettings.sms.tooManyCodes': L10nText(
    uz: "Hozircha yangi kod yuborib bo'lmaydi: kodlar juda tez-tez so'ralgan. Tugmadagi vaqtdan keyin qayta urinib ko'ring.",
    ru: 'Пока нельзя отправить новый код: их запрашивали слишком часто. Попробуйте после времени на кнопке.',
    en: 'No new code can be sent yet: they were asked for too often. Try again after the time on the button.',
  ),
  'alertSettings.sms.sendUnsure': L10nText(
    uz: "Aloqa uzildi: kod ketgan bo'lishi ham mumkin. Kelgan bo'lsa, kiriting, bo'lmasa qayta yuboring.",
    ru: 'Связь прервалась: код мог и уйти. Если он пришёл, введите его, если нет, отправьте снова.',
    en: 'The connection broke: the code may have been sent. If it came, enter it, if not, send it again.',
  ),
  'alertSettings.sms.fullNow': L10nText(
    uz: "Raqam qo'shilmadi: ro'yxat to'lgan. Avval bitta raqamni olib tashlang.",
    ru: 'Номер не добавлен: список заполнен. Сначала уберите один номер.',
    en: 'The number was not added: the list is full. Remove one number first.',
  ),
  'alertSettings.sms.notAdded': L10nText(
    uz: "Aloqa uzildi va raqam qo'shilmadi. Shu kodni qayta kiriting.",
    ru: 'Связь прервалась, и номер не добавлен. Введите тот же код снова.',
    en: 'The connection broke and the number was not added. Enter the same code again.',
  ),
  'alertSettings.sms.unsure': L10nText(
    uz: "Aloqa uzildi: raqam qo'shilgan-qo'shilmagani hozircha noma'lum. Aloqa tiklangach, o'zi tekshiriladi.",
    ru: 'Связь прервалась: пока неизвестно, добавлен ли номер. Проверится само, когда связь вернётся.',
    en: 'The connection broke: it is not known yet whether the number was added. It is checked when the connection is back.',
  ),
  'reason.phone_exists': L10nText(
    uz: "Bu raqam ro'yxatda allaqachon bor.",
    ru: 'Этот номер уже есть в списке.',
    en: 'This number is in the list already.',
  ),
  'reason.phone_limit': L10nText(
    uz: "Ro'yxat to'lgan. Avval bitta raqamni olib tashlang.",
    ru: 'Список заполнен. Сначала уберите один номер.',
    en: 'The list is full. Remove one number first.',
  ),
  'reason.sms_failed': L10nText(
    uz: "SMS ketmadi. Birozdan keyin qayta urinib ko'ring.",
    ru: 'SMS не отправлено. Попробуйте чуть позже.',
    en: 'The SMS was not sent. Try again a little later.',
  ),
  'reason.code_invalid': L10nText(
    uz: "Kod noto'g'ri. SMS dagi 6 ta raqamni kiriting.",
    ru: 'Неверный код. Введите 6 цифр из SMS.',
    en: 'Wrong code. Enter the 6 digits from the SMS.',
  ),
  'reason.code_expired': L10nText(
    uz: "Kod endi ishlamaydi. Yangi kod so'rang.",
    ru: 'Код больше не действует. Запросите новый.',
    en: 'The code does not work any more. Ask for a new one.',
  ),
};
