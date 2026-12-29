import '../../l10n/l10n.dart';

/// Texts of the `field_test` feature (wave H0-A, docs/PHASE8_PLAN.md 4.8). Keys start with `fieldTest.`.
const L10nTable fieldTestL10n = <String, L10nText>{
  'fieldTest.title': L10nText(
    uz: 'Signal sinovi',
    ru: 'Полевая проверка сигнала',
    en: 'Alarm field test',
  ),
  'fieldTest.homeHint': L10nText(
    uz: 'Telefon yopiq ilovada ham chalishini tekshirish',
    ru: 'Проверить, что телефон звонит и при закрытом приложении',
    en: 'Check that the phone rings with the app closed too',
  ),
  'fieldTest.build': L10nText(
    uz: "Yig'ilish: {build}",
    ru: 'Сборка: {build}',
    en: 'Build: {build}',
  ),
  'fieldTest.serverFake': L10nText(
    uz: "Server yo'q: javoblar telefonning o'zida yasaladi. Bu yerdagi signallar yetkazish o'lchovi emas.",
    ru: 'Сервера нет: ответы создаются на самом телефоне. Сигналы отсюда не считаются доставкой.',
    en: 'No server: answers are made up on the phone. Alarms from here are not a delivery measurement.',
  ),
  'fieldTest.serverReal': L10nText(
    uz: 'Server ulangan',
    ru: 'Сервер подключён',
    en: 'Connected to the server',
  ),
  'fieldTest.pushOn': L10nText(
    uz: 'Push yoqilgan',
    ru: 'Push включён',
    en: 'Push is on',
  ),
  'fieldTest.pushOff': L10nText(
    uz: "Push o'chiq: bu yig'ilishda Firebase sozlamalari yo'q",
    ru: 'Push выключен: в этой сборке нет настроек Firebase',
    en: 'Push is off: this build has no Firebase settings',
  ),
  'fieldTest.token': L10nText(
    uz: 'Token: {token}',
    ru: 'Токен: {token}',
    en: 'Token: {token}',
  ),
  'fieldTest.tokenNone': L10nText(
    uz: 'Token olinmadi',
    ru: 'Токен не получен',
    en: 'No token yet',
  ),
  'fieldTest.tokenSent': L10nText(
    uz: 'serverga yuborilgan',
    ru: 'отправлен на сервер',
    en: 'sent to the server',
  ),
  'fieldTest.tokenNotSent': L10nText(
    uz: 'serverga yuborilmagan',
    ru: 'на сервер не отправлен',
    en: 'not sent to the server',
  ),
  'fieldTest.tokenShare': L10nText(
    uz: 'Tokenni ulashish',
    ru: 'Поделиться токеном',
    en: 'Share the token',
  ),
  'fieldTest.signIn': L10nText(uz: 'Kirish', ru: 'Вход', en: 'Sign in'),
  'fieldTest.phone': L10nText(
    uz: 'Telefon raqami',
    ru: 'Номер телефона',
    en: 'Phone number',
  ),
  'fieldTest.sendCode': L10nText(
    uz: 'Kod yuborish',
    ru: 'Отправить код',
    en: 'Send the code',
  ),
  'fieldTest.code': L10nText(uz: 'SMS kod', ru: 'Код из SMS', en: 'SMS code'),
  'fieldTest.verify': L10nText(uz: 'Kirish', ru: 'Войти', en: 'Sign in'),
  'fieldTest.signOut': L10nText(uz: 'Chiqish', ru: 'Выйти', en: 'Sign out'),
  'fieldTest.signedInAs': L10nText(
    uz: '{name} · {store}',
    ru: '{name} · {store}',
    en: '{name} · {store}',
  ),
  'fieldTest.signedInKept': L10nText(
    uz: 'Kirilgan',
    ru: 'Вход выполнен',
    en: 'Signed in',
  ),
  'fieldTest.deviceUuid': L10nText(
    uz: 'Qurilma: {uuid}',
    ru: 'Устройство: {uuid}',
    en: 'Device: {uuid}',
  ),
  'fieldTest.fakeCodeHint': L10nText(
    uz: 'Soxta server: har qanday +998 raqam, kod {code}',
    ru: 'Тестовый сервер: любой номер +998, код {code}',
    en: 'Made-up server: any +998 number, the code is {code}',
  ),
  'fieldTest.phoneState': L10nText(
    uz: 'Telefon holati',
    ru: 'Состояние телефона',
    en: 'Phone state',
  ),
  'fieldTest.stateUnknown': L10nText(
    uz: "Telefon holatini o'qib bo'lmadi",
    ru: 'Не удалось прочитать состояние телефона',
    en: 'The phone state could not be read',
  ),
  'fieldTest.notificationsOn': L10nText(
    uz: 'Bildirishnomalar yoqilgan',
    ru: 'Уведомления включены',
    en: 'Notifications are on',
  ),
  'fieldTest.notificationsOff': L10nText(
    uz: "Bildirishnomalar o'chiq: signal ko'rinmaydi ham, chalmaydi ham",
    ru: 'Уведомления выключены: сигнал не будет ни виден, ни слышен',
    en: 'Notifications are off: the alarm will be neither seen nor heard',
  ),
  'fieldTest.allow': L10nText(
    uz: 'Ruxsat berish',
    ru: 'Разрешить',
    en: 'Allow',
  ),
  'fieldTest.channelOk': L10nText(
    uz: 'Signal kanali: ovozli (muhimlik {importance})',
    ru: 'Канал сигнала: со звуком (важность {importance})',
    en: 'Alarm channel: audible (importance {importance})',
  ),
  'fieldTest.channelQuiet': L10nText(
    uz: "Signal kanali o'zgartirilgan: ovoz chiqmaydi (muhimlik {importance})",
    ru: 'Канал сигнала изменён: звука не будет (важность {importance})',
    en: 'The alarm channel was changed: no sound (importance {importance})',
  ),
  'fieldTest.channelOtherSound': L10nText(
    uz: 'Signal kanalida boshqa ovoz tanlangan',
    ru: 'В канале сигнала выбран другой звук',
    en: 'Another sound is chosen for the alarm channel',
  ),
  'fieldTest.channelSettings': L10nText(
    uz: 'Kanal sozlamalari',
    ru: 'Настройки канала',
    en: 'Channel settings',
  ),
  'fieldTest.dndOn': L10nText(
    uz: '"Bezovta qilinmasin" yoqiq (filtr {filter}): signal ovozsiz ko\'rsatiladi',
    ru: '«Не беспокоить» включён (фильтр {filter}): сигнал показывается без звука',
    en: 'Do Not Disturb is on (filter {filter}): the alarm is shown without sound',
  ),
  'fieldTest.dndOff': L10nText(
    uz: '"Bezovta qilinmasin" o\'chiq',
    ru: '«Не беспокоить» выключен',
    en: 'Do Not Disturb is off',
  ),
  'fieldTest.alarmVolume': L10nText(
    uz: 'Budilnik ovozi: {volume}/{max}',
    ru: 'Громкость будильника: {volume}/{max}',
    en: 'Alarm volume: {volume}/{max}',
  ),
  'fieldTest.alarmVolumeZero': L10nText(
    uz: "Budilnik ovozi nolda: signal eshitilmaydi",
    ru: 'Громкость будильника на нуле: сигнал не будет слышен',
    en: 'The alarm volume is zero: the alarm will not be heard',
  ),
  'fieldTest.batteryFree': L10nText(
    uz: 'Batareya: cheklovsiz',
    ru: 'Батарея: без ограничений',
    en: 'Battery: unrestricted',
  ),
  'fieldTest.batteryLimited': L10nText(
    uz: 'Batareya: tizim ilovani cheklashi mumkin',
    ru: 'Батарея: система может ограничивать приложение',
    en: 'Battery: the system may restrict the app',
  ),
  'fieldTest.batterySettings': L10nText(
    uz: 'Batareya sozlamalari',
    ru: 'Настройки батареи',
    en: 'Battery settings',
  ),
  'fieldTest.powerSave': L10nText(
    uz: 'Batareya tejash rejimi yoqiq',
    ru: 'Включён режим энергосбережения',
    en: 'Battery saver is on',
  ),
  'fieldTest.phoneModel': L10nText(
    uz: '{model} · Android {release}',
    ru: '{model} · Android {release}',
    en: '{model} · Android {release}',
  ),
  'fieldTest.mode': L10nText(
    uz: 'Sinov rejimi',
    ru: 'Режим проверки',
    en: 'Test mode',
  ),
  'fieldTest.pathAlarm': L10nText(
    uz: "Budilnik yo'li",
    ru: 'Как будильник',
    en: 'Alarm path',
  ),
  'fieldTest.pathPlain': L10nText(
    uz: 'Oddiy bildirishnoma',
    ru: 'Обычное уведомление',
    en: 'Ordinary notification',
  ),
  'fieldTest.v1': L10nText(
    uz: 'V1 (kanal)',
    ru: 'V1 (канал)',
    en: 'V1 (channel)',
  ),
  'fieldTest.v2': L10nText(
    uz: 'V2 (xizmat)',
    ru: 'V2 (сервис)',
    en: 'V2 (service)',
  ),
  'fieldTest.vAuto': L10nText(
    uz: "Model bo'yicha",
    ru: 'По модели',
    en: 'By model',
  ),
  'fieldTest.dndCheck': L10nText(
    uz: 'Ilovaning "Bezovta qilinmasin" tekshiruvi',
    ru: 'Собственная проверка «Не беспокоить»',
    en: "The app's own Do Not Disturb check",
  ),
  'fieldTest.dndCheckHint': L10nText(
    uz: "O'chirilsa, tizimning o'zi nima qilishi yoziladi (faqat sinov uchun)",
    ru: 'Если выключить, записывается поведение самой системы (только для проверки)',
    en: 'When off, what the system does by itself is recorded (testing only)',
  ),
  'fieldTest.actions': L10nText(uz: 'Signal', ru: 'Сигнал', en: 'Alarm'),
  'fieldTest.localRing': L10nText(
    uz: '10 soniyadan keyin chalish (telefonda)',
    ru: 'Позвонить через 10 секунд (на телефоне)',
    en: 'Ring in 10 seconds (on the phone)',
  ),
  'fieldTest.localStop': L10nText(
    uz: "To'xtatish (telefonda)",
    ru: 'Остановить (на телефоне)',
    en: 'Stop (on the phone)',
  ),
  'fieldTest.serverTest': L10nText(
    uz: "Serverdan sinov signali so'rash",
    ru: 'Запросить проверочный сигнал с сервера',
    en: 'Ask the server for a test alarm',
  ),
  'fieldTest.heard': L10nText(uz: 'Eshitdim', ru: 'Услышал', en: 'I heard it'),
  'fieldTest.localRingTitle': L10nText(
    uz: 'Sinov: yangi buyurtma',
    ru: 'Проверка: новый заказ',
    en: 'Test: new order',
  ),
  'fieldTest.localRingBody': L10nText(
    uz: 'Bu haqiqiy buyurtma emas',
    ru: 'Это не настоящий заказ',
    en: 'This is not a real order',
  ),
  'fieldTest.localStopTitle': L10nText(
    uz: "Sinov: signal to'xtatildi",
    ru: 'Проверка: сигнал остановлен',
    en: 'Test: alarm stopped',
  ),
  'fieldTest.localStopBody': L10nText(
    uz: 'Sinov signaliga javob berildi',
    ru: 'На проверочный сигнал ответили',
    en: 'The test alarm was answered',
  ),
  'fieldTest.notice.codeSent': L10nText(
    uz: 'Kod yuborildi',
    ru: 'Код отправлен',
    en: 'The code was sent',
  ),
  'fieldTest.notice.signedIn': L10nText(
    uz: 'Kirildi',
    ru: 'Вход выполнен',
    en: 'Signed in',
  ),
  'fieldTest.notice.localRing': L10nText(
    uz: "Ekranni o'chiring yoki ilovani yoping: signal 10 soniyadan keyin chaladi. Ilova butunlay to'xtatilsa, telefondagi signal kelmaydi",
    ru: 'Погасите экран или сверните приложение: сигнал прозвучит через 10 секунд. Если приложение остановить полностью, сигнал с телефона не придёт',
    en: 'Turn the screen off or leave the app: the alarm rings in 10 seconds. If the app is stopped completely, the on-phone alarm does not come',
  ),
  'fieldTest.notice.localStop': L10nText(
    uz: "To'xtatish yuborildi: ovoz tinishi va ovozsiz xabar chiqishi kerak",
    ru: 'Остановка отправлена: звук должен стихнуть, и появится уведомление без звука',
    en: 'The stop was sent: the sound must end and a silent notice appear',
  ),
  'fieldTest.notice.fakeTest': L10nText(
    uz: "Soxta server: sinov signali 15 soniyadan keyin telefonning o'zida chalinadi",
    ru: 'Тестовый сервер: проверочный сигнал прозвучит через 15 секунд на самом телефоне',
    en: 'Made-up server: the test alarm is played on the phone itself in 15 seconds',
  ),
  'fieldTest.notice.testAsked': L10nText(
    uz: "So'raldi: sinov signali 15 soniya ichida keladi",
    ru: 'Запрошено: проверочный сигнал придёт в течение 15 секунд',
    en: 'Asked: the test alarm arrives within 15 seconds',
  ),
  'fieldTest.notice.confirmed': L10nText(
    uz: 'Tasdiqlandi',
    ru: 'Подтверждено',
    en: 'Confirmed',
  ),
  'fieldTest.notice.receiptsSent': L10nText(
    uz: 'Jurnal serverga yuborildi',
    ru: 'Журнал отправлен на сервер',
    en: 'The journal was sent to the server',
  ),
  'fieldTest.error.phone': L10nText(
    uz: "Raqamni +998 bilan to'liq kiriting",
    ru: 'Введите номер полностью, с +998',
    en: 'Enter the full number, with +998',
  ),
  'fieldTest.error.code': L10nText(
    uz: 'Kodni kiriting',
    ru: 'Введите код',
    en: 'Enter the code',
  ),
  'fieldTest.counters': L10nText(
    uz: 'Hisob (qabul jurnali)',
    ru: 'Счёт (журнал приёма)',
    en: 'Counters (receipt journal)',
  ),
  'fieldTest.countersHint': L10nText(
    uz: "Har bir son: push kelganda telefon yozgan satrlar. Ovoz eshitilganini odam o'zi yozib boradi",
    ru: 'Каждое число: строки, записанные телефоном при получении push. Был ли слышен звук, записывает человек',
    en: 'Every number counts lines the phone wrote when a push arrived. Whether the sound was heard is noted by a person',
  ),
  'fieldTest.stat.rings': L10nText(
    uz: 'Kelgan signallar',
    ru: 'Получено сигналов',
    en: 'Alarms received',
  ),
  'fieldTest.stat.rang': L10nText(uz: 'Chaldi', ru: 'Прозвенело', en: 'Rang'),
  'fieldTest.stat.silent': L10nText(
    uz: 'Ovozsiz (DND / ilova ochiq)',
    ru: 'Без звука (DND / приложение открыто)',
    en: 'Silent (DND / app open)',
  ),
  'fieldTest.stat.dropped': L10nText(
    uz: "Tashlangan (takror / to'xtatilgan)",
    ru: 'Отброшено (повтор / остановлен)',
    en: 'Dropped (duplicate / stopped)',
  ),
  'fieldTest.stat.stops': L10nText(
    uz: "To'xtatish xabarlari",
    ru: 'Сообщения об остановке',
    en: 'Stop messages',
  ),
  'fieldTest.stat.notShown': L10nText(
    uz: "Ko'rsatilmagan (bildirishnoma o'chiq)",
    ru: 'Не показано (уведомления выключены)',
    en: 'Not shown (notifications off)',
  ),
  'fieldTest.stat.priority': L10nText(
    uz: 'Ustuvorlik: yuqori / past / pasaytirilgan',
    ru: 'Приоритет: высокий / иной / понижен',
    en: 'Priority: high / other / downgraded',
  ),
  'fieldTest.stat.timing': L10nText(
    uz: '10 s / 15 s / 30 s ichida ({timed} tadan)',
    ru: 'За 10 с / 15 с / 30 с (из {timed})',
    en: 'Within 10 s / 15 s / 30 s (of {timed})',
  ),
  'fieldTest.stat.missing': L10nText(
    uz: 'Yetib kelmagan takrorlar',
    ru: 'Не дошедшие повторы',
    en: 'Repeats that never arrived',
  ),
  'fieldTest.stat.engine': L10nText(
    uz: 'Flutter dvigatelisiz / dvigatel bilan',
    ru: 'Без движка Flutter / с движком',
    en: 'Without the Flutter engine / with it',
  ),
  'fieldTest.stat.v2': L10nText(
    uz: "V2: ishga tushdi / chaldi / rad etildi / xato / qo'lda o'chirildi",
    ru: 'V2: запущен / звучал / отклонён / ошибка / выключен вручную',
    en: 'V2: started / played / refused / failed / silenced by hand',
  ),
  'fieldTest.stat.errors': L10nText(
    uz: "O'qilmagan xabarlar va xatolar",
    ru: 'Нечитаемые сообщения и ошибки',
    en: 'Unreadable messages and errors',
  ),
  'fieldTest.stat.local': L10nText(
    uz: 'Telefondagi sinovlar (hisobga kirmaydi)',
    ru: 'Проверки на телефоне (в счёт не входят)',
    en: 'On-phone tests (not counted)',
  ),
  'fieldTest.refresh': L10nText(uz: 'Yangilash', ru: 'Обновить', en: 'Refresh'),
  'fieldTest.scenario': L10nText(
    uz: "O'lchov",
    ru: 'Измерение',
    en: 'Measurement',
  ),
  'fieldTest.run1': L10nText(
    uz: 'Zavod sozlamalari',
    ru: 'Заводские настройки',
    en: 'Factory settings',
  ),
  'fieldTest.run2': L10nText(
    uz: "Yo'riqnomadan keyin",
    ru: 'После инструкции',
    en: 'After the guide',
  ),
  'fieldTest.newRun': L10nText(
    uz: 'Yangi yugurish',
    ru: 'Новый прогон',
    en: 'New run',
  ),
  'fieldTest.newRunAsk': L10nText(
    uz: "Jurnal tozalanadi va hisob noldan boshlanadi. Avval natijani ulashdingizmi?",
    ru: 'Журнал будет очищен, счёт начнётся с нуля. Вы уже поделились результатом?',
    en: 'The journal is cleared and the counters start from zero. Have you shared the result?',
  ),
  'fieldTest.newRunDo': L10nText(uz: 'Tozalash', ru: 'Очистить', en: 'Clear'),
  'fieldTest.share': L10nText(
    uz: 'Natijani ulashish',
    ru: 'Поделиться результатом',
    en: 'Share the result',
  ),
  'fieldTest.shareFailed': L10nText(
    uz: "Ulashib bo'lmadi",
    ru: 'Не удалось поделиться',
    en: 'Could not share',
  ),
  'fieldTest.sendReceipts': L10nText(
    uz: 'Jurnalni serverga yuborish',
    ru: 'Отправить журнал на сервер',
    en: 'Send the journal to the server',
  ),
  'fieldTest.scenario.screen_off': L10nText(
    uz: "Ekran o'chiq, ilova fonda (2 soat, 30 signal)",
    ru: 'Экран выключен, приложение в фоне (2 часа, 30 сигналов)',
    en: 'Screen off, app in the background (2 hours, 30 alarms)',
  ),
  'fieldTest.scenario.swiped': L10nText(
    uz: "Ilova so'nggi ilovalardan surib tashlangan (2 soat, 30 signal)",
    ru: 'Приложение смахнуто из недавних (2 часа, 30 сигналов)',
    en: 'App swiped away from recents (2 hours, 30 alarms)',
  ),
  'fieldTest.scenario.night': L10nText(
    uz: 'Telefon 8 soat qimirlamagan, keyin 5 signal',
    ru: 'Телефон 8 часов без движения, затем 5 сигналов',
    en: 'Phone still for 8 hours, then 5 alarms',
  ),
  'fieldTest.scenario.silent': L10nText(
    uz: 'Jim rejim va tebranish rejimi',
    ru: 'Беззвучный режим и режим вибрации',
    en: 'Silent mode and vibrate mode',
  ),
  'fieldTest.scenario.dnd': L10nText(
    uz: '"Bezovta qilinmasin" yoqiq',
    ru: '«Не беспокоить» включён',
    en: 'Do Not Disturb on',
  ),
  'fieldTest.scenario.repeat': L10nText(
    uz: 'Takror: javobsiz 3 daqiqa',
    ru: 'Повтор: 3 минуты без ответа',
    en: 'Repeat: 3 minutes unanswered',
  ),
  'fieldTest.scenario.stop_doze': L10nText(
    uz: "To'xtatish: boshqa telefondan qabul, telefon uyquda",
    ru: 'Остановка: принято с другого телефона, телефон спит',
    en: 'Stop: accepted on another phone, this phone dozing',
  ),
  'fieldTest.scenario.late_ring': L10nText(
    uz: "Kechikkan signal to'xtatishdan keyin keladi",
    ru: 'Запоздавший сигнал приходит после остановки',
    en: 'A late alarm arrives after the stop',
  ),
  'fieldTest.scenario.clock': L10nText(
    uz: 'Telefon soati 1 soat oldinga va orqaga surilgan',
    ru: 'Часы телефона переведены на час вперёд и назад',
    en: 'Phone clock moved an hour forward and back',
  ),
  'fieldTest.scenario.standby_rare': L10nText(
    uz: 'Android 12 va eskisi: ilova "kam ishlatiladigan" guruhida',
    ru: 'Android 12 и старше: приложение в группе «редко используемые»',
    en: 'Android 12 and older: app in the "rare" standby bucket',
  ),
  'fieldTest.scenario.battery_saver': L10nText(
    uz: 'Batareya tejash rejimi',
    ru: 'Режим энергосбережения',
    en: 'Battery saver',
  ),
  'fieldTest.scenario.reboot': L10nText(
    uz: 'Telefon qayta yoqilgan, ilova ochilmagan',
    ru: 'Телефон перезагружен, приложение не открывали',
    en: 'Phone restarted, app not opened',
  ),
  'fieldTest.scenario.lock_screen': L10nText(
    uz: "Qulf ekranida ko'rinishi",
    ru: 'Вид на экране блокировки',
    en: 'How it looks on the lock screen',
  ),
  'fieldTest.scenario.cold_engine': L10nText(
    uz: 'Sovuq jarayon: Flutter dvigatelisiz',
    ru: 'Холодный процесс: без движка Flutter',
    en: 'Cold process: no Flutter engine',
  ),
  'fieldTest.scenario.two_orders': L10nText(
    uz: "Bir vaqtda ikki buyurtma (V1): birini to'xtatish ikkinchisini o'chiradimi",
    ru: 'Два заказа сразу (V1): глушит ли остановка одного второй',
    en: 'Two orders at once (V1): does stopping one silence the other',
  ),
  'fieldTest.scenario.keys': L10nText(
    uz: 'Signal paytida quvvat yoki ovoz tugmasi',
    ru: 'Кнопка питания или громкости во время сигнала',
    en: 'Power or volume key during an alarm',
  ),
  'fieldTest.scenario.in_call': L10nText(
    uz: "Telefon qo'ng'irog'i paytida signal",
    ru: 'Сигнал во время телефонного звонка',
    en: 'Alarm during a phone call',
  ),
  'fieldTest.scenario.reboot_locked': L10nText(
    uz: 'Qayta yoqilgan: birinchi qulf ochishdan oldin va keyin',
    ru: 'После перезагрузки: до первой разблокировки и после неё',
    en: 'After a restart: before the first unlock and after it',
  ),
  'fieldTest.scenario.v2_doze': L10nText(
    uz: 'V2: chuqur uyqudan (Doze)',
    ru: 'V2: из глубокого сна (Doze)',
    en: 'V2: from deep Doze',
  ),
  'fieldTest.scenario.v2_silence': L10nText(
    uz: "V2: ovozni qo'lda o'chirish (bosish, surish, ilovani ochish)",
    ru: 'V2: выключение звука вручную (нажатие, смахивание, открытие)',
    en: 'V2: silencing by hand (tap, swipe, opening the app)',
  ),
  'fieldTest.scenario.channel_lowered': L10nText(
    uz: 'Kanal pasaytirilgan yoki ovoz 0: jurnal bilan solishtirish',
    ru: 'Канал понижен или громкость 0: сверка с журналом',
    en: 'Channel lowered or volume 0: compare with the journal',
  ),
  'fieldTest.scenario.app_update': L10nText(
    uz: 'Mavjud kanal ustidan ilova yangilanishi',
    ru: 'Обновление приложения поверх существующего канала',
    en: 'App update over an existing channel',
  ),
  'fieldTest.scenario.headphones': L10nText(
    uz: 'Quloqchin va Bluetooth',
    ru: 'Наушники и Bluetooth',
    en: 'Headphones and Bluetooth',
  ),
  'fieldTest.scenario.clock_20s': L10nText(
    uz: 'Telefon soati 20 soniyaga xato',
    ru: 'Часы телефона ошибаются на 20 секунд',
    en: 'Phone clock 20 seconds off',
  ),
  'fieldTest.scenario.permission_v2': L10nText(
    uz: 'V2 yoqiq, bildirishnomaga ruxsat berilmagan',
    ru: 'V2 включён, уведомления не разрешены',
    en: 'V2 on, notifications not allowed',
  ),
  'fieldTest.scenario.token_rotated': L10nText(
    uz: 'Push token almashgan',
    ru: 'Push-токен сменился',
    en: 'Push token rotated',
  ),
  'fieldTest.stat.inaudible': L10nText(
    uz: "Eshitilmaydigan (kanal past / ovoz 0) / to'silgan",
    ru: 'Не слышно (канал понижен / громкость 0) / заблокировано',
    en: 'Inaudible (channel lowered / volume 0) / blocked',
  ),
  'fieldTest.stat.clock': L10nText(
    uz: 'Soat: server bilan farq (ms) / shubhali vaqtlar',
    ru: 'Часы: разница с сервером (мс) / сомнительные времена',
    en: 'Clock: offset to the server (ms) / suspect times',
  ),
};
