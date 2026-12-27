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
  'fieldTest.hint.walk60': L10nText(
    uz: "Boshlang, ekranni o'chiring va 60 daqiqa yuring. Keyin shu ekranga qaytib, to'xtating.",
    ru: 'Начните, выключите экран и идите 60 минут. Затем вернитесь на этот экран и остановите.',
    en: 'Start, switch the screen off and walk for 60 minutes. Then come back to this screen and stop.',
  ),
  'fieldTest.hint.swiped30': L10nText(
    uz: "Boshlang, ilovani so'nggi ilovalardan surib tashlang va 30 daqiqa yuring. Keyin ilovani oching.",
    ru: 'Начните, смахните приложение из недавних и идите 30 минут. Затем откройте приложение.',
    en: 'Start, swipe the app away from recent apps and walk for 30 minutes. Then open the app.',
  ),
  'fieldTest.hint.navigator30': L10nText(
    uz: "Boshlang, Yandex Navigator'da yo'nalish quring va 30 daqiqa yuring. Keyin shu ekranga qayting.",
    ru: 'Начните, постройте маршрут в Яндекс Навигаторе и двигайтесь 30 минут. Затем вернитесь сюда.',
    en: 'Start, set a route in Yandex Navigator and move for 30 minutes. Then come back here.',
  ),
  'fieldTest.hint.still90': L10nText(
    uz: "Quvvatdan uzing, boshlang, ekranni o'chiring va telefonni 90 daqiqa qimirlatmang.",
    ru: 'Отключите зарядку, начните, выключите экран и не трогайте телефон 90 минут.',
    en: 'Unplug the charger, start, switch the screen off and leave the phone still for 90 minutes.',
  ),
  'fieldTest.hint.stillSaver90': L10nText(
    uz: "Batareya tejash rejimini yoqing, quvvatdan uzing, boshlang va telefonni 90 daqiqa qimirlatmang.",
    ru: 'Включите энергосбережение, отключите зарядку, начните и не трогайте телефон 90 минут.',
    en: 'Turn battery saver on, unplug the charger, start and leave the phone still for 90 minutes.',
  ),
  'fieldTest.hint.reopen': L10nText(
    uz: "Boshlang, so'nggi ilovalarda “Hammasini tozalash”ni bosing, keyin ilovani oching va shu ekranga kiring. Boshqa hech narsa bosmang.",
    ru: 'Начните, нажмите «Очистить все» в недавних, затем откройте приложение и этот экран. Больше ничего не нажимайте.',
    en: 'Start, tap “Clear all” in recent apps, then open the app and this screen. Tap nothing else.',
  ),
  'fieldTest.run': L10nText(uz: 'Yugurish', ru: 'Прогон', en: 'Run'),
  'fieldTest.run.1': L10nText(
    uz: '1: zavod sozlamalari',
    ru: '1: заводские настройки',
    en: '1: factory settings',
  ),
  'fieldTest.run.2': L10nText(
    uz: "2: yo'riqnomadan keyin",
    ru: '2: после инструкции',
    en: '2: after the instructions',
  ),
  'fieldTest.run2Hint': L10nText(
    uz: "2-yugurishdan oldin: avtostartni yoqing, batareyani “cheklovsiz” qiling, ilovani so'nggi ilovalarda qulflang.",
    ru: 'Перед 2-м прогоном: включите автозапуск, батарею «без ограничений», закрепите приложение в недавних.',
    en: 'Before run 2: allow autostart, set the battery to “unrestricted”, lock the app in recent apps.',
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
    uz: "Sinov davomida ilova joylashuvingizni o'qiydi, ekran o'chiq yoki ilova yopiq bo'lsa ham. Bildirishnomada doim ko'rinib turadi. Sinovda joylashuv hech qayerga yuborilmaydi: faqat vaqt va aniqlik hisoblanadi. Keyingi oynada “Ilova ishlatilayotganda”ni tanlang.",
    ru: 'Во время теста приложение читает ваше местоположение, даже при выключенном экране или закрытом приложении. Это всегда видно в уведомлении. В тесте местоположение никуда не отправляется: считаются только время и точность. В следующем окне выберите «При использовании приложения».',
    en: 'During the test the app reads your location, also with the screen off or the app closed. A notification shows it all the time. In the test the location is not sent anywhere: only time and accuracy are counted. In the next dialog choose “While using the app”.',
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
  'fieldTest.row.duration': L10nText(
    uz: 'Davomiyligi',
    ru: 'Длительность',
    en: 'Duration',
  ),
  'fieldTest.row.share': L10nText(
    uz: 'Kutilgan nuqtalar ulushi',
    ru: 'Доля ожидаемых точек',
    en: 'Share of expected points',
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
    uz: 'Joylashuvga ruxsat berilmadi.',
    ru: 'Доступ к местоположению не выдан.',
    en: 'Location permission was not granted.',
  ),
  'fieldTest.problem.permissionBlocked': L10nText(
    uz: "Joylashuvga ruxsat yopilgan. Ilova sozlamalarida yoqing.",
    ru: 'Доступ к местоположению запрещён. Включите его в настройках приложения.',
    en: 'Location permission is blocked. Allow it in the app settings.',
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
