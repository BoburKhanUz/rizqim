import '../../l10n/l10n.dart';

/// Texts of the field test screen (wave K0-A; docs/PHASE7_PLAN.md 3.1).
const L10nTable fieldTestL10n = <String, L10nText>{
  'fieldTest.title': L10nText(
    uz: 'Dala sinovi',
    ru: 'Полевой тест',
    en: 'Field test',
  ),
  'fieldTest.homeHint': L10nText(
    uz: 'Joylashuv servisi shu telefonda qanday ishlashini tekshirish',
    ru: 'Проверка работы службы местоположения на этом телефоне',
    en: 'Check how the location service works on this phone',
  ),
  'fieldTest.pushOn': L10nText(
    uz: 'Push bildirishnomalar yoqilgan',
    ru: 'Push-уведомления включены',
    en: 'Push notifications are on',
  ),
  'fieldTest.pushOff': L10nText(
    uz: "Push o'chiq: bu yig'ilishda Firebase sozlamalari yo'q",
    ru: 'Push выключен: в этой сборке нет настроек Firebase',
    en: 'Push is off: this build has no Firebase settings',
  ),
  'fieldTest.scenario': L10nText(uz: 'Sinov', ru: 'Тест', en: 'Test'),
  'fieldTest.scenario.walk60': L10nText(
    uz: "60 daqiqa yurish, ekran o'chiq",
    ru: '60 минут ходьбы, экран выключен',
    en: '60 minutes walking, screen off',
  ),
  'fieldTest.scenario.swiped30': L10nText(
    uz: 'Ilova surib tashlangandan keyin 30 daqiqa',
    ru: '30 минут после смахивания приложения',
    en: '30 minutes after the app is swiped away',
  ),
  'fieldTest.scenario.navigator30': L10nText(
    uz: "Yandex Navigator yo'l ko'rsatayotganda 30 daqiqa",
    ru: '30 минут с Яндекс Навигатором на экране',
    en: '30 minutes with Yandex Navigator in front',
  ),
  'fieldTest.scenario.still90': L10nText(
    uz: "Qimirlamay 90 daqiqa, ekran o'chiq, quvvatsiz",
    ru: '90 минут без движения, экран выключен, без зарядки',
    en: '90 minutes still, screen off, not charging',
  ),
  'fieldTest.scenario.stillSaver90': L10nText(
    uz: "Qimirlamay 90 daqiqa, batareya tejash rejimi yoqiq",
    ru: '90 минут без движения, режим энергосбережения включён',
    en: '90 minutes still, battery saver on',
  ),
  'fieldTest.scenario.reopen': L10nText(
    uz: "“Hammasini tozalash”dan keyin ilovani qayta ochish",
    ru: 'Открыть приложение после «Очистить все»',
    en: 'Reopen the app after “Clear all”',
  ),
  // One line a step; the page numbers them. The same steps, with more words, are in docs/COURIER_FIELD_TEST.md
  'fieldTest.steps.walk60': L10nText(
    uz: "Telefonni quvvatdan uzing. Batareya kamida 30% bo'lsin.\n“Boshlash”ni bosing. Ruxsat so'ralsa “Aniq” va “Ilova ishlatilayotganda”ni tanlang.\nEkranni o'chirib, telefonni cho'ntakka soling.\n60 daqiqa ko'chada yuring. Uzoq to'xtab turmang, bino ichiga kirmang.\n60 daqiqadan keyin shu ekranni ochib, “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Отключите телефон от зарядки. Заряд не меньше 30%.\nНажмите «Начать». Если спросят разрешение, выберите «Точное» и «При использовании приложения».\nВыключите экран и положите телефон в карман.\nИдите по улице 60 минут. Не стойте подолгу, не заходите в здания.\nЧерез 60 минут откройте этот экран и нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Unplug the phone. The battery should be at least 30%.\nTap “Start”. If asked, choose “Precise” and “While using the app”.\nSwitch the screen off and put the phone in your pocket.\nWalk outdoors for 60 minutes. Do not stand for long, do not go inside buildings.\nAfter 60 minutes open this screen and tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.steps.swiped30': L10nText(
    uz: "“Boshlash”ni bosing.\nSo'nggi ilovalar ro'yxatini ochib, Rizqim Kuryer'ni surib tashlang.\nEkranni o'chirib, 30 daqiqa ko'chada yuring.\n30 daqiqadan keyin ilovani oching, “Dala sinovi”ga kirib, “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Нажмите «Начать».\nОткройте список недавних приложений и смахните Rizqim Kuryer.\nВыключите экран и идите по улице 30 минут.\nЧерез 30 минут откройте приложение, зайдите в «Полевой тест» и нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Tap “Start”.\nOpen the recent apps list and swipe Rizqim Kuryer away.\nSwitch the screen off and walk outdoors for 30 minutes.\nAfter 30 minutes open the app, go to “Field test” and tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.steps.navigator30': L10nText(
    uz: "“Boshlash”ni bosing.\nYandex Navigator'ni ochib, biror manzilga yo'nalish quring va yo'lga chiqing.\nNavigator ekranda turgan holda 30 daqiqa yuring (piyoda yoki transportda).\n30 daqiqadan keyin Rizqim Kuryer'ga qaytib, “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Нажмите «Начать».\nОткройте Яндекс Навигатор, постройте маршрут и начните движение.\nДвигайтесь 30 минут с Навигатором на экране (пешком или на транспорте).\nЧерез 30 минут вернитесь в Rizqim Kuryer и нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Tap “Start”.\nOpen Yandex Navigator, set a route and set off.\nMove for 30 minutes with Navigator on the screen (on foot or by transport).\nAfter 30 minutes come back to Rizqim Kuryer and tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.steps.still90': L10nText(
    uz: "Telefonni quvvatdan uzing. Batareya tejash rejimi o'chiq bo'lsin.\n“Boshlash”ni bosing.\nEkranni o'chirib, telefonni stol ustiga qo'ying.\n90 daqiqa telefonga tegmang va quvvatga ulamang.\n90 daqiqadan keyin shu ekranni ochib, “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Отключите телефон от зарядки. Режим энергосбережения выключен.\nНажмите «Начать».\nВыключите экран и положите телефон на стол.\n90 минут не трогайте телефон и не ставьте на зарядку.\nЧерез 90 минут откройте этот экран и нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Unplug the phone. Battery saver must be off.\nTap “Start”.\nSwitch the screen off and put the phone on a table.\nDo not touch or charge the phone for 90 minutes.\nAfter 90 minutes open this screen and tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.steps.stillSaver90': L10nText(
    uz: "Telefonni quvvatdan uzing va batareya tejash rejimini yoqing.\n“Boshlash”ni bosing.\nEkranni o'chirib, telefonni stol ustiga qo'ying.\n90 daqiqa telefonga tegmang va quvvatga ulamang.\n90 daqiqadan keyin shu ekranni ochib, “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Отключите телефон от зарядки и включите режим энергосбережения.\nНажмите «Начать».\nВыключите экран и положите телефон на стол.\n90 минут не трогайте телефон и не ставьте на зарядку.\nЧерез 90 минут откройте этот экран и нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Unplug the phone and turn battery saver on.\nTap “Start”.\nSwitch the screen off and put the phone on a table.\nDo not touch or charge the phone for 90 minutes.\nAfter 90 minutes open this screen and tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.steps.reopen': L10nText(
    uz: "Ko'chada, ochiq osmon ostida turing. “Boshlash”ni bosib, 1 daqiqa kuting.\nSo'nggi ilovalar ro'yxatini ochib, “Hammasini tozalash”ni bosing.\n5 daqiqa kuting. Telefonga tegmang.\nRizqim Kuryer'ni oching va darhol “Dala sinovi”ga kiring.\nJadvalda yashil yoki qizil belgi chiqishini kuting (yarim daqiqagacha), keyin “To'xtatish”ni bosing.\n“Natijani ulashish”ni bosib, natijani yuboring.",
    ru: 'Встаньте на улице под открытым небом. Нажмите «Начать» и подождите 1 минуту.\nОткройте список недавних приложений и нажмите «Очистить все».\nПодождите 5 минут. Не трогайте телефон.\nОткройте Rizqim Kuryer и сразу зайдите в «Полевой тест».\nДождитесь зелёного или красного значка в таблице (до полминуты), затем нажмите «Остановить».\nНажмите «Поделиться результатом» и отправьте результат.',
    en: 'Stand outdoors under open sky. Tap “Start” and wait 1 minute.\nOpen the recent apps list and tap “Clear all”.\nWait 5 minutes. Do not touch the phone.\nOpen Rizqim Kuryer and go to “Field test” at once.\nWait for a green or red mark in the table (up to half a minute), then tap “Stop”.\nTap “Share the result” and send it.',
  ),
  'fieldTest.run': L10nText(uz: 'Urinish', ru: 'Попытка', en: 'Attempt'),
  'fieldTest.run.1': L10nText(
    uz: '1-urinish: zavod sozlamalari',
    ru: 'Попытка 1: заводские настройки',
    en: 'Attempt 1: factory settings',
  ),
  'fieldTest.run.2': L10nText(
    uz: "2-urinish: sozlashdan keyin",
    ru: 'Попытка 2: после настройки',
    en: 'Attempt 2: after the set-up',
  ),
  'fieldTest.run2Hint': L10nText(
    uz: "2-urinishdan oldin: avtostartni yoqing, batareyani “cheklovsiz” qiling, ilovani so'nggi ilovalarda qulflang.",
    ru: 'Перед попыткой 2: включите автозапуск, батарею «без ограничений», закрепите приложение в недавних.',
    en: 'Before attempt 2: allow autostart, set the battery to “unrestricted”, lock the app in recent apps.',
  ),
  'fieldTest.legend': L10nText(
    uz: "Yashil: o'tdi. Qizil: o'tmadi. Kulrang: hali ma'lum emas, sinov davom etmoqda.",
    ru: 'Зелёный: пройдено. Красный: не пройдено. Серый: пока неизвестно, тест продолжается.',
    en: 'Green: passed. Red: failed. Grey: not known yet, the test is still running.',
  ),
  'fieldTest.start': L10nText(uz: 'Boshlash', ru: 'Начать', en: 'Start'),
  'fieldTest.stop': L10nText(uz: "To'xtatish", ru: 'Остановить', en: 'Stop'),
  'fieldTest.share': L10nText(
    uz: 'Natijani ulashish',
    ru: 'Поделиться результатом',
    en: 'Share the result',
  ),
  'fieldTest.battery': L10nText(
    uz: 'Batareya sozlamalari',
    ru: 'Настройки батареи',
    en: 'Battery settings',
  ),
  'fieldTest.appSettings': L10nText(
    uz: 'Ilova sozlamalari',
    ru: 'Настройки приложения',
    en: 'App settings',
  ),
  'fieldTest.explainTitle': L10nText(
    uz: 'Joylashuvga ruxsat',
    ru: 'Доступ к местоположению',
    en: 'Location access',
  ),
  'fieldTest.explainBody': L10nText(
    uz: "Sinov davomida ilova joylashuvingizni o'qiydi, ekran o'chiq yoki ilova yopiq bo'lsa ham. Bildirishnomada doim ko'rinib turadi. Sinovda joylashuv hech qayerga yuborilmaydi: faqat vaqt va aniqlik hisoblanadi. Keyingi oynada “Aniq” va “Ilova ishlatilayotganda”ni tanlang (“Faqat bu safar” emas).",
    ru: 'Во время теста приложение читает ваше местоположение, даже при выключенном экране или закрытом приложении. Это всегда видно в уведомлении. В тесте местоположение никуда не отправляется: считаются только время и точность. В следующем окне выберите «Точное» и «При использовании приложения» (не «Только в этот раз»).',
    en: 'During the test the app reads your location, also with the screen off or the app closed. A notification shows it all the time. In the test the location is not sent anywhere: only time and accuracy are counted. In the next dialog choose “Precise” and “While using the app” (not “Only this time”).',
  ),
  'fieldTest.continue': L10nText(
    uz: 'Davom etish',
    ru: 'Продолжить',
    en: 'Continue',
  ),
  'fieldTest.state.running': L10nText(
    uz: "O'lchanmoqda · {minutes} daqiqa · manba: {source}",
    ru: 'Идёт измерение · {minutes} мин · источник: {source}',
    en: 'Measuring · {minutes} min · source: {source}',
  ),
  'fieldTest.state.killed': L10nText(
    uz: "Servis to'xtatilgan (tizim o'ldirgan). Ilova ochilganda qayta ishga tushadi.",
    ru: 'Служба остановлена (её завершила система). Она запустится снова при открытии приложения.',
    en: 'The service is gone (the system killed it). It starts again when the app is opened.',
  ),
  'fieldTest.state.expired': L10nText(
    uz: "Sinov 6 soatdan keyin o'zi to'xtadi.",
    ru: 'Тест сам остановился через 6 часов.',
    en: 'The test stopped by itself after 6 hours.',
  ),
  'fieldTest.state.idle': L10nText(
    uz: "Sinov ishlamayapti",
    ru: 'Тест не запущен',
    en: 'The test is not running',
  ),
  'fieldTest.result.pass': L10nText(uz: "O'tdi", ru: 'Пройден', en: 'Passed'),
  'fieldTest.result.fail': L10nText(
    uz: "O'tmadi",
    ru: 'Не пройден',
    en: 'Failed',
  ),
  'fieldTest.result.pending': L10nText(
    uz: 'Davom etmoqda',
    ru: 'Продолжается',
    en: 'In progress',
  ),
  'fieldTest.row.swiped': L10nText(
    uz: 'Ilova surib tashlandi, servis ishlashda davom etdi',
    ru: 'Приложение смахнули, служба продолжила работу',
    en: 'The app was swiped away and the service went on',
  ),
  'fieldTest.row.screenOff': L10nText(
    uz: "Ekran o'chiq turgan vaqt",
    ru: 'Время с выключенным экраном',
    en: 'Time with the screen off',
  ),
  'fieldTest.row.duration': L10nText(
    uz: 'Davomiyligi',
    ru: 'Длительность',
    en: 'Duration',
  ),
  'fieldTest.row.share': L10nText(
    uz: 'Joylashuv olingan vaqt ulushi',
    ru: 'Доля времени с местоположением',
    en: 'Share of the time with a location',
  ),
  'fieldTest.row.gap': L10nText(
    uz: 'Eng uzun uzilish',
    ru: 'Самый долгий разрыв',
    en: 'Longest gap',
  ),
  'fieldTest.row.https': L10nText(
    uz: "HTTPS so'rovlari muvaffaqiyati",
    ru: 'Успешность HTTPS-запросов',
    en: 'HTTPS request success',
  ),
  'fieldTest.row.successGap': L10nText(
    uz: "Muvaffaqiyatli so'rovlar orasi",
    ru: 'Интервал между успешными запросами',
    en: 'Gap between successful requests',
  ),
  'fieldTest.row.recovery': L10nText(
    uz: 'Qayta ochilgach joylashuv tiklanishi',
    ru: 'Восстановление после открытия',
    en: 'Recovery after reopening',
  ),
  'fieldTest.row.battery': L10nText(
    uz: 'Batareya sarfi',
    ru: 'Расход батареи',
    en: 'Battery drain',
  ),
  'fieldTest.row.memory': L10nText(
    uz: 'Xotira (ilova + servis)',
    ru: 'Память (приложение + служба)',
    en: 'Memory (app + service)',
  ),
  'fieldTest.row.notCharging': L10nText(
    uz: 'Quvvatga ulanmagan',
    ru: 'Без зарядки',
    en: 'Not charging',
  ),
  'fieldTest.row.saverOn': L10nText(
    uz: 'Batareya tejash rejimi yoqiq',
    ru: 'Энергосбережение включено',
    en: 'Battery saver on',
  ),
  'fieldTest.problem.permission': L10nText(
    uz: "Joylashuvga ruxsat yo'q. “Boshlash”ni bosib, “Ilova ishlatilayotganda”ni tanlang (“Faqat bu safar” emas).",
    ru: 'Нет доступа к местоположению. Нажмите «Начать» и выберите «При использовании приложения» (не «Только в этот раз»).',
    en: 'No location permission. Tap “Start” and choose “While using the app” (not “Only this time”).',
  ),
  'fieldTest.problem.permissionBlocked': L10nText(
    uz: "Joylashuvga ruxsat yopilgan. Ilova sozlamalarida yoqing.",
    ru: 'Доступ к местоположению запрещён. Включите его в настройках приложения.',
    en: 'Location permission is blocked. Allow it in the app settings.',
  ),
  'fieldTest.problem.permissionCoarse': L10nText(
    uz: "Faqat “Taxminiy” joylashuvga ruxsat berilgan. Ilova sozlamalarida “Aniq joylashuv”ni yoqing.",
    ru: 'Выдано только «Приблизительное» местоположение. Включите «Точное местоположение» в настройках приложения.',
    en: 'Only “Approximate” location is allowed. Turn “Precise location” on in the app settings.',
  ),
  'fieldTest.problem.config': L10nText(
    uz: "Bu yig'ilish sinov uchun emas: unda server manzili yo'q. “field-test” nomli APK'ni o'rnating.",
    ru: 'Эта сборка не для теста: в ней нет адреса сервера. Установите APK с именем «field-test».',
    en: 'This build is not for testing: it has no server address. Install the APK named “field-test”.',
  ),
  'fieldTest.problem.locationOff': L10nText(
    uz: "Telefonda joylashuv o'chiq. Yoqing va qayta urinib ko'ring.",
    ru: 'Местоположение на телефоне выключено. Включите и попробуйте снова.',
    en: 'Location is switched off on the phone. Turn it on and try again.',
  ),
  'fieldTest.problem.notAllowed': L10nText(
    uz: "Tizim servisni ishga tushirishga ruxsat bermadi. Qayta urinib ko'ring.",
    ru: 'Система не позволила запустить службу. Попробуйте ещё раз.',
    en: 'The system did not let the service start. Try again.',
  ),
  'fieldTest.problem.unsupported': L10nText(
    uz: "Bu qurilmada joylashuv servisi yo'q.",
    ru: 'На этом устройстве нет службы местоположения.',
    en: 'This device has no location service.',
  ),
  'fieldTest.shareFailed': L10nText(
    uz: "Ulashib bo'lmadi.",
    ru: 'Не удалось поделиться.',
    en: 'Could not share.',
  ),
};
