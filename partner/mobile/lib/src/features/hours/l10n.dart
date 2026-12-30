import '../../l10n/l10n.dart';

/// Texts of the `hours` feature: the pause ("Pauza") and the working hours. Keys start with `hours.`; a refusal code of
/// the server goes under `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable hoursL10n = <String, L10nText>{
  'hours.pause': L10nText(uz: 'Pauza', ru: 'Пауза', en: 'Pause'),
  'hours.pause.title': L10nText(
    uz: 'Pauza qo\'yish',
    ru: 'Поставить на паузу',
    en: 'Pause new orders',
  ),
  'hours.pause.text': L10nText(
    uz: "Yangi buyurtma kelmaydi. Kelgan buyurtmalar davom etadi. Vaqti tugagach filial o'zi ochiladi.",
    ru: 'Новые заказы не приходят. Принятые заказы продолжаются. Когда время выйдет, филиал откроется сам.',
    en: 'No new orders come. Orders already received go on. The branch opens by itself when the time is up.',
  ),
  'hours.pause.which': L10nText(
    uz: "Qaysi filialga pauza qo'yasiz?",
    ru: 'Какой филиал поставить на паузу?',
    en: 'Which branch do you want to pause?',
  ),
  'hours.pause.closed': L10nText(
    uz: "Filial sozlamalarda yopib qo'yilgan. Uni bu yerdan ochib bo'lmaydi: hamkor panelida, filial sozlamasida oching.",
    ru: 'Филиал закрыт в настройках. Отсюда его не открыть: откройте в кабинете, в настройках филиала.',
    en: 'The branch is closed in its settings. It cannot be opened here: open it in the web panel, in the branch settings.',
  ),
  'hours.pause.left': L10nText(
    uz: 'Pauza: {time} qoldi',
    ru: 'Пауза: ещё {time}',
    en: 'Paused: {time} left',
  ),
  'hours.pause.until': L10nText(
    uz: "{time} da o'zi ochiladi",
    ru: 'Откроется сам: {time}',
    en: 'Opens by itself at {time}',
  ),
  'hours.pause.opening': L10nText(
    uz: 'Hozir ochiladi…',
    ru: 'Сейчас откроется…',
    en: 'Opening now…',
  ),
  'hours.pause.unsure': L10nText(
    uz: "Aloqa uzildi: filial pauzada yoki ochiqligi noma'lum. Tekshirilmoqda…",
    ru: 'Связь прервалась: на паузе филиал или открыт, неизвестно. Проверяем…',
    en: 'The connection broke: it is not known whether the branch is paused or open. Checking…',
  ),
  'hours.pause.unknown': L10nText(
    uz: "holati noma'lum",
    ru: 'неизвестно',
    en: 'not known',
  ),
  'hours.pause.choose': L10nText(uz: 'Tanlash', ru: 'Выбрать', en: 'Choose'),
  'hours.pause.open': L10nText(uz: 'Ochish', ru: 'Открыть', en: 'Open'),
  'hours.pause.openNow': L10nText(
    uz: 'Hozir ochish',
    ru: 'Открыть сейчас',
    en: 'Open now',
  ),
  'hours.pause.change': L10nText(
    uz: "Vaqtini o'zgartirish (hozirdan boshlab)",
    ru: 'Изменить время (считая с этого момента)',
    en: 'Change the time (counted from now)',
  ),
  'hours.pause.untilClose': L10nText(
    uz: 'Yopilguncha ({time})',
    ru: 'До закрытия ({time})',
    en: 'Until closing ({time})',
  ),
  'hours.pause.notDone': L10nText(
    uz: "Tekshirildi: pauza qo'yilmadi. Kerak bo'lsa, qayta bosing.",
    ru: 'Проверили: пауза не поставлена. Если нужно, нажмите ещё раз.',
    en: 'Checked: the pause was not set. Press again if you need it.',
  ),
  'hours.pause.notChanged': L10nText(
    uz: "Tekshirildi: pauza vaqti o'zgarmadi. Kerak bo'lsa, qayta bosing.",
    ru: 'Проверили: время паузы не изменилось. Если нужно, нажмите ещё раз.',
    en: 'Checked: the time of the pause did not change. Press again if you need it.',
  ),
  'hours.pause.offHours': L10nText(
    uz: "Pauza olib tashlandi, lekin filialning hozir ish vaqti emas.",
    ru: 'Пауза снята, но сейчас у филиала нерабочее время.',
    en: 'The pause is over, but the branch is outside its working hours now.',
  ),
  'hours.pause.notOpened': L10nText(
    uz: "Tekshirildi: filial hali ham pauzada. Kerak bo'lsa, qayta bosing.",
    ru: 'Проверили: филиал всё ещё на паузе. Если нужно, нажмите ещё раз.',
    en: 'Checked: the branch is still paused. Press again if you need it.',
  ),
  'hours.minutes': L10nText(
    uz: '{n} daqiqa',
    ru: '{n} минут',
    en: '{n} minutes',
  ),
  'hours.hours': L10nText(uz: '{n} soat', ru: '{n} ч', en: '{n} h'),
  'hours.check': L10nText(
    uz: 'Holatni tekshirish',
    ru: 'Проверить',
    en: 'Check now',
  ),
  'hours.noAnswer': L10nText(
    uz: "Javob kelmadi: bajarilgani noma'lum, ilova o'zi qayta yubormaydi.",
    ru: 'Нет ответа: неизвестно, выполнено ли. Приложение само не отправит это снова.',
    en: 'No answer: it is not known whether it was done. The app will not send it again by itself.',
  ),
  'hours.notYet': L10nText(
    uz: "Bu imkoniyat serverda hali yo'q.",
    ru: 'Этой возможности на сервере ещё нет.',
    en: 'The server does not have this yet.',
  ),
  'hours.branchGone': L10nText(
    uz: 'Filial topilmadi.',
    ru: 'Филиал не найден.',
    en: 'The branch was not found.',
  ),
  'hours.noRights': L10nText(
    uz: "Bunga ruxsatingiz yo'q",
    ru: 'У вас нет на это права',
    en: 'You are not allowed to do this',
  ),
  'hours.state.open': L10nText(uz: 'Ochiq', ru: 'Открыт', en: 'Open'),
  'hours.state.offHours': L10nText(
    uz: 'Hozir ish vaqti emas',
    ru: 'Сейчас нерабочее время',
    en: 'Outside its working hours',
  ),
  'hours.state.paused': L10nText(uz: 'Pauza', ru: 'На паузе', en: 'Paused'),
  'hours.state.closedByHand': L10nText(
    uz: "Sozlamalarda yopib qo'yilgan",
    ru: 'Закрыт в настройках',
    en: 'Closed in the settings',
  ),
  'hours.title': L10nText(uz: 'Ish vaqti', ru: 'Часы работы', en: 'Hours'),
  'hours.hint': L10nText(
    uz: 'Filial qachon ochiladi va yopiladi',
    ru: 'Когда филиал открывается и закрывается',
    en: 'When the branch opens and closes',
  ),
  'hours.which': L10nText(
    uz: 'Filialni tanlang',
    ru: 'Выберите филиал',
    en: 'Choose a branch',
  ),
  'hours.text': L10nText(
    uz: 'Har kuni bir xil. Shu vaqtdan tashqari mijozlar buyurtma bera olmaydi.',
    ru: 'Одинаково на каждый день. В другое время клиенты не могут заказать.',
    en: 'The same every day. Customers cannot order outside these hours.',
  ),
  'hours.allDay': L10nText(
    uz: 'Kechayu kunduz',
    ru: 'Круглосуточно',
    en: 'Round the clock',
  ),
  'hours.window': L10nText(
    uz: '{open} – {close}',
    ru: '{open} – {close}',
    en: '{open} – {close}',
  ),
  'hours.window.overnight': L10nText(
    uz: '{open} – {close} (ertasi kuni)',
    ru: '{open} – {close} (на следующий день)',
    en: '{open} – {close} (next day)',
  ),
  'hours.open': L10nText(uz: 'Ochilish', ru: 'Открытие', en: 'Opens'),
  'hours.close': L10nText(uz: 'Yopilish', ru: 'Закрытие', en: 'Closes'),
  'hours.overnight': L10nText(
    uz: 'Yarim tundan keyin: ertasi kuni {time} da yopiladi.',
    ru: 'После полуночи: закрывается на следующий день в {time}.',
    en: 'Past midnight: closes the next day at {time}.',
  ),
  'hours.equal': L10nText(
    uz: "Ikki vaqt bir xil: filial kechayu kunduz ochiq bo'ladi.",
    ru: 'Время одинаковое: филиал будет открыт круглосуточно.',
    en: 'Both times are the same: the branch will be open round the clock.',
  ),
  'hours.closesNow': L10nText(
    uz: "Diqqat: bu vaqt bilan filial hozir yopiq bo'ladi, yangi buyurtma kelmaydi.",
    ru: 'Внимание: с этими часами филиал сейчас закроется, новые заказы не придут.',
    en: 'Careful: with these hours the branch is closed right now, no new orders come.',
  ),
  'hours.paused': L10nText(
    uz: "Filial {time} gacha pauzada. Ish vaqti o'zgarsa ham bu vaqt o'zgarmaydi.",
    ru: 'Филиал на паузе до {time}. Смена часов работы это время не меняет.',
    en: 'The branch is paused until {time}. Changing the hours does not change that.',
  ),
  'hours.changed': L10nText(
    uz: "Boshqa odam ish vaqtini o'zgartirdi: {hours}. Saqlasangiz, sizniki qoladi.",
    ru: 'Другой человек изменил часы: {hours}. Если сохраните, останутся ваши.',
    en: 'Somebody else changed the hours: {hours}. If you save, yours stay.',
  ),
  'hours.take': L10nText(
    uz: 'Yangisini olish',
    ru: 'Взять новые',
    en: 'Take the new ones',
  ),
  'hours.save': L10nText(uz: 'Saqlash', ru: 'Сохранить', en: 'Save'),
  'hours.saving': L10nText(uz: 'Saqlanmoqda…', ru: 'Сохраняем…', en: 'Saving…'),
  'hours.saved': L10nText(uz: 'Saqlandi.', ru: 'Сохранено.', en: 'Saved.'),
  'hours.notSaved': L10nText(
    uz: "Tekshirildi. Saqlanmadi, qayta urinib ko'ring.",
    ru: 'Проверили: не сохранилось, попробуйте ещё раз.',
    en: 'Checked: it was not saved, try again.',
  ),
  'reason.branch_not_open': L10nText(
    uz: "Filial allaqachon yopiq, pauza qo'yib bo'lmaydi.",
    ru: 'Филиал уже закрыт, паузу поставить нельзя.',
    en: 'The branch is closed already, it cannot be paused.',
  ),
  'reason.no_closing_time': L10nText(
    uz: "Filial kechayu kunduz ishlaydi, yopilish vaqti yo'q. Daqiqani tanlang.",
    ru: 'Филиал работает круглосуточно, времени закрытия нет. Выберите минуты.',
    en: 'The branch is open round the clock, it has no closing time. Choose the minutes.',
  ),
  'reason.outside_hours': L10nText(
    uz: 'Filial hozir ish vaqtida emas. Daqiqani tanlang.',
    ru: 'Филиал сейчас не в рабочих часах. Выберите минуты.',
    en: 'The branch is outside its working hours now. Choose the minutes.',
  ),
};
