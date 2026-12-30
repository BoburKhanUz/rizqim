import '../../l10n/l10n.dart';

/// Texts of the `onboarding` feature (wave K1-A4; location: K3-A6, consent: K4-3). Keys start with `onboarding.`; a
/// refusal code of the server goes under `reason.<code>`. Every text is written in the three languages
/// (test/l10n_test.dart checks it).
///
/// Also here: the names of the notification channels, the app's own words for a push that came without any
/// (`onboarding.push.<event>`), the offer-sound problems (`onboarding.signal.<problem>`) and the navigator sheet.
const L10nTable onboardingL10n = <String, L10nText>{
  'onboarding.title': L10nText(
    uz: 'Ruxsatlar',
    ru: 'Разрешения',
    en: 'Permissions',
  ),
  'onboarding.intro': L10nText(
    uz: "Buyurtmani o'z vaqtida olishingiz uchun uchta narsa kerak. Birortasini bermasangiz ham davom etasiz: nima ishlamasligi har birida yozilgan.",
    ru: 'Чтобы вовремя получать заказы, нужны три вещи. Можно продолжить и без них: у каждой написано, что не будет работать.',
    en: 'Three things help you get orders in time. You can go on without any of them: each one says what will not work.',
  ),
  // RIZQIM's own courier: the location is not among them
  'onboarding.intro.fleet': L10nText(
    uz: "Buyurtmani o'z vaqtida olishingiz uchun ikkita narsa kerak. Birortasini bermasangiz ham davom etasiz: nima ishlamasligi har birida yozilgan.",
    ru: 'Чтобы вовремя получать заказы, нужны две вещи. Можно продолжить и без них: у каждой написано, что не будет работать.',
    en: 'Two things help you get orders in time. You can go on without any of them: each one says what will not work.',
  ),
  'onboarding.done': L10nText(
    uz: 'Davom etish',
    ru: 'Продолжить',
    en: 'Continue',
  ),
  'onboarding.ask': L10nText(uz: 'Ruxsat berish', ru: 'Разрешить', en: 'Allow'),
  'onboarding.settings': L10nText(
    uz: 'Sozlamalarni ochish',
    ru: 'Открыть настройки',
    en: 'Open settings',
  ),
  'onboarding.settingsFailed': L10nText(
    uz: 'Sozlamalar ochilmadi. Telefon sozlamalarida "Rizqim Kuryer" ilovasini o\'zingiz toping.',
    ru: 'Настройки не открылись. Найдите приложение «Rizqim Kuryer» в настройках телефона сами.',
    en: 'The settings did not open. Find the "Rizqim Kuryer" app in the phone settings yourself.',
  ),
  'onboarding.phase.notAsked': L10nText(
    uz: "Hali so'ralmagan",
    ru: 'Ещё не запрошено',
    en: 'Not asked yet',
  ),
  'onboarding.phase.refused': L10nText(
    uz: 'Rad etilgan',
    ru: 'Отклонено',
    en: 'Refused',
  ),
  'onboarding.phase.blocked': L10nText(
    uz: "Sozlamalarda o'chiq",
    ru: 'Выключено в настройках',
    en: 'Off in the settings',
  ),
  'onboarding.phase.granted': L10nText(
    uz: 'Ruxsat berilgan',
    ru: 'Разрешено',
    en: 'Allowed',
  ),
  'onboarding.phase.revoked': L10nText(
    uz: "Ruxsat olib qo'yilgan",
    ru: 'Разрешение отозвано',
    en: 'Permission taken back',
  ),
  'onboarding.phase.approximate': L10nText(
    uz: 'Taxminiy, aniq emas',
    ru: 'Примерно, не точно',
    en: 'Approximate, not precise',
  ),
  'onboarding.phase.limited': L10nText(
    uz: 'Cheklangan',
    ru: 'Ограничено',
    en: 'Restricted',
  ),
  'onboarding.phase.unlimited': L10nText(
    uz: 'Cheklanmagan',
    ru: 'Без ограничений',
    en: 'Not restricted',
  ),
  'onboarding.notifications.title': L10nText(
    uz: 'Bildirishnomalar',
    ru: 'Уведомления',
    en: 'Notifications',
  ),
  'onboarding.notifications.why': L10nText(
    uz: "Yangi buyurtma kelganda telefon qo'ng'iroq qiladi, ekran o'chiq bo'lsa ham. Qulf ekranida mijozning telefoni va manzili ko'rinmaydi.",
    ru: 'Когда приходит новый заказ, телефон звонит, даже если экран выключен. Телефон и адрес клиента на экране блокировки не видны.',
    en: "When a new order comes, the phone rings, even with the screen off. The customer's phone and address are not shown on the lock screen.",
  ),
  'onboarding.notifications.without': L10nText(
    uz: "Ruxsatsiz: yangi buyurtmani faqat ilova ochiq turganda ko'rasiz. Restoran buyurtmani avval taklif qilsa, smena boshlanmaydi.",
    ru: 'Без разрешения: новый заказ виден только при открытом приложении. Если заведение сначала предлагает заказ, смена не начнётся.',
    en: 'Without it: you see a new order only while the app is open. If the store offers orders first, the shift does not start.',
  ),
  'onboarding.notifications.without.fleet': L10nText(
    uz: "Ruxsatsiz: yangi buyurtma eshitilmaydi, shuning uchun smena boshlanmaydi.",
    ru: 'Без разрешения: нового заказа не будет слышно, поэтому смена не начнётся.',
    en: 'Without it: a new order would not be heard, so the shift does not start.',
  ),
  'onboarding.notifications.how': L10nText(
    uz: 'Ochilgan sahifada bildirishnomalarni yoqing va ilovaga qayting.',
    ru: 'На открывшейся странице включите уведомления и вернитесь в приложение.',
    en: 'Switch notifications on on the page that opens, then come back to the app.',
  ),
  'onboarding.location.title': L10nText(
    uz: 'Joylashuv',
    ru: 'Местоположение',
    en: 'Location',
  ),
  'onboarding.location.why': L10nText(
    uz: 'Smena ochiq paytda restoran buyurtma qayerdaligini ko\'radi. Doimiy ruxsat so\'ralmaydi: ekran o\'chiq bo\'lsa ham ish smena bildirishnomasi bilan davom etadi.',
    ru: 'Пока смена открыта, заведение видит, где заказ. Постоянный доступ не запрашивается: при выключенном экране работа продолжается с уведомлением о смене.',
    en: 'While your shift is open, the store sees where the order is. Access all the time is not asked for: with the screen off, it goes on with the shift notification.',
  ),
  'onboarding.location.without': L10nText(
    uz: "Ruxsatsiz: buyurtmani olish, yo'lni ochish va yetkazish ishlaydi, lekin restoran sizni xaritada ko'rmaydi. Restoran joylashuvni talab qilsa, smena boshlanmaydi.",
    ru: 'Без разрешения: взять заказ, открыть маршрут и доставить можно, но заведение не видит вас на карте. Если заведение требует отслеживание, смена не начнётся.',
    en: 'Without it: taking an order, opening the route and delivering work, but the store does not see you on the map. If the store requires tracking, the shift does not start.',
  ),
  'onboarding.location.dialog': L10nText(
    uz: 'Tizim oynasida "Aniq" va "Ilovadan foydalanilganda" ni tanlang.',
    ru: 'В окне системы выберите «Точно» и «При использовании приложения».',
    en: 'In the system dialog choose "Precise" and "While using the app".',
  ),
  'onboarding.location.how': L10nText(
    uz: 'Ochilgan sahifada: Ruxsatlar, Joylashuv, so\'ng "Aniq joylashuv" ni ham yoqing.',
    ru: 'На открывшейся странице: Разрешения, Местоположение, затем включите и «Точное местоположение».',
    en: 'On the page that opens: Permissions, Location, then switch on "Use precise location" too.',
  ),
  // The page Google Play asks for (location_page.dart). "Even when the app is closed or not in use" has to stay
  'onboarding.consent.title': L10nText(
    uz: 'Joylashuvingiz',
    ru: 'Геолокация',
    en: 'Your location',
  ),
  'onboarding.consent.main': L10nText(
    uz: "Smena ochiq paytda Rizqim Kuryer joylashuvingizni oladi: restoran va mijoz buyurtma qayerdaligini ko'rishi uchun. Ilova yopiq yoki ekran o'chiq bo'lsa ham.",
    ru: 'Пока смена открыта, Rizqim Kuryer получает данные о вашем местоположении, чтобы заведение и клиент видели, где заказ. Даже когда приложение закрыто или не используется.',
    en: 'While your shift is open, Rizqim Kuryer collects your location so that the store and the customer can see where the order is, even when the app is closed or not in use.',
  ),
  'onboarding.consent.store': L10nText(
    uz: "Restoran xodimlari sizni xaritada ko'radi: buyurtma qayerdaligi va kim yaqinroq ekani bilinadi.",
    ru: 'Сотрудники заведения видят вас на карте: где заказ и кто ближе.',
    en: "The store's staff see you on the map: where the order is and who is closer.",
  ),
  'onboarding.consent.customer': L10nText(
    uz: "Mijoz sizni faqat uning buyurtmasini olib ketayotganingizda ko'radi, ismingiz bilan.",
    ru: 'Клиент видит вас и ваше имя, только пока вы везёте его заказ.',
    en: 'The customer sees you and your first name only while you are bringing their order.',
  ),
  'onboarding.consent.when': L10nText(
    uz: "Smena yopilganda yoki hisobdan chiqqaningizda to'xtaydi. Yoqilganini doim bildirishnoma ko'rsatib turadi.",
    ru: 'Останавливается, когда смена закрыта или вы вышли из аккаунта. Пока включено, это видно в уведомлении.',
    en: 'It stops when the shift ends or you sign out. A notification always shows when it is on.',
  ),
  'onboarding.consent.kept': L10nText(
    uz: "Yurgan yo'lingiz saqlanmaydi: faqat oxirgi joyingiz, bir necha daqiqaga. Eshikdagi va topshirgandagi joy 30 kun turadi.",
    ru: 'Ваш маршрут не хранится: только последнее место, несколько минут. Место у двери и при вручении хранится 30 дней.',
    en: 'Your route is not kept: only your last place, for a few minutes. The place at the door and at the handover is kept for 30 days.',
  ),
  'onboarding.consent.required': L10nText(
    uz: "Bu restoran joylashuvsiz smena ochmaydi.",
    ru: 'Это заведение не открывает смену без местоположения.',
    en: 'This store does not start a shift without a location.',
  ),
  'onboarding.consent.without': L10nText(
    uz: "Rozi bo'lmasangiz ham ishlayverasiz: smena, buyurtmalar va pul hisobi o'zgarmaydi.",
    ru: 'Без согласия тоже можно работать: смена, заказы и расчёты не меняются.',
    en: 'You can work without it too: the shift, the orders and the cash stay the same.',
  ),
  'onboarding.consent.agree': L10nText(
    uz: 'Roziman',
    ru: 'Даю согласие',
    en: 'I agree',
  ),
  'onboarding.consent.later': L10nText(
    uz: 'Hozir emas',
    ru: 'Не сейчас',
    en: 'Not now',
  ),
  'onboarding.phone.title': L10nText(
    uz: 'Telefonni sozlash',
    ru: 'Настройка телефона',
    en: 'Phone setup',
  ),
  'onboarding.phone.why': L10nText(
    uz: "Ayrim telefonlar batareyani tejash uchun ilovani smena o'rtasida to'xtatadi. Shunda restoran sizni ko'rmaydi va yangi buyurtma kechikadi. Bir marta sozlab qo'ying.",
    ru: 'Некоторые телефоны ради батареи останавливают приложение посреди смены. Тогда заведение вас не видит, а новый заказ опаздывает. Настройте один раз.',
    en: 'Some phones stop the app in the middle of a shift to save the battery. Then the store does not see you and a new order comes late. Set it up once.',
  ),
  'onboarding.phone.any': L10nText(
    uz: 'Sizning telefoningiz',
    ru: 'Ваш телефон',
    en: 'Your phone',
  ),
  'onboarding.phone.names': L10nText(
    uz: 'Menyu nomlari telefonda biroz boshqacha bo\'lishi mumkin. Topa olmasangiz, sozlamalar qidiruviga "batareya" yoki "avtostart" deb yozing.',
    ru: 'Названия в меню могут немного отличаться. Если не нашли, наберите в поиске настроек «батарея» или «автозапуск».',
    en: 'Menu names may differ a little on your phone. If you cannot find one, search the settings for "battery" or "autostart".',
  ),
  'onboarding.phone.openBattery': L10nText(
    uz: 'Batareya sozlamalari',
    ru: 'Настройки батареи',
    en: 'Battery settings',
  ),
  'onboarding.phone.openAutostart': L10nText(
    uz: 'Avtostart sozlamalari',
    ru: 'Настройки автозапуска',
    en: 'Autostart settings',
  ),
  'onboarding.phone.xiaomi': L10nText(
    uz: 'Xiaomi, Redmi, POCO',
    ru: 'Xiaomi, Redmi, POCO',
    en: 'Xiaomi, Redmi, POCO',
  ),
  'onboarding.phone.xiaomi.1': L10nText(
    uz: 'Sozlamalar, Ilovalar, Ilovalarni boshqarish, Rizqim Kuryer: "Avtostart"ni yoqing.',
    ru: 'Настройки, Приложения, Управление приложениями, Rizqim Kuryer: включите «Автозапуск».',
    en: 'Settings, Apps, Manage apps, Rizqim Kuryer: turn on "Autostart".',
  ),
  'onboarding.phone.xiaomi.2': L10nText(
    uz: 'O\'sha sahifada: Batareyani tejash, "Cheklovlarsiz".',
    ru: 'На той же странице: Экономия батареи, «Нет ограничений».',
    en: 'On the same page: Battery saver, "No restrictions".',
  ),
  'onboarding.phone.xiaomi.3': L10nText(
    uz: "So'nggi ilovalar ro'yxatida Rizqim Kuryer'ni bosib turing va qulf belgisini bosing.",
    ru: 'В списке недавних приложений удерживайте Rizqim Kuryer и нажмите значок замка.',
    en: 'In the list of recent apps hold Rizqim Kuryer and tap the lock.',
  ),
  'onboarding.phone.samsung': L10nText(
    uz: 'Samsung',
    ru: 'Samsung',
    en: 'Samsung',
  ),
  'onboarding.phone.samsung.1': L10nText(
    uz: 'Sozlamalar, Ilovalar, Rizqim Kuryer, Batareya: "Cheklanmagan"ni tanlang.',
    ru: 'Настройки, Приложения, Rizqim Kuryer, Батарея: выберите «Не ограничено».',
    en: 'Settings, Apps, Rizqim Kuryer, Battery: choose "Unrestricted".',
  ),
  'onboarding.phone.samsung.2': L10nText(
    uz: 'Sozlamalar, Batareya, Fonda foydalanish chegaralari: "Hech qachon uxlamaydigan ilovalar"ga Rizqim Kuryer\'ni qo\'shing.',
    ru: 'Настройки, Батарея, Ограничения в фоне: добавьте Rizqim Kuryer в «Приложения, которые никогда не спят».',
    en: 'Settings, Battery, Background usage limits: add Rizqim Kuryer to "Never sleeping apps".',
  ),
  'onboarding.phone.tecno': L10nText(
    uz: 'Tecno, Infinix, itel',
    ru: 'Tecno, Infinix, itel',
    en: 'Tecno, Infinix, itel',
  ),
  'onboarding.phone.tecno.1': L10nText(
    uz: '"Phone Master" ilovasi, Ilovalarni boshqarish, Avtomatik ishga tushirish: Rizqim Kuryer\'ni yoqing.',
    ru: 'Приложение «Phone Master», Управление приложениями, Автозапуск: включите Rizqim Kuryer.',
    en: 'The "Phone Master" app, App management, Auto-start: turn Rizqim Kuryer on.',
  ),
  'onboarding.phone.tecno.2': L10nText(
    uz: 'Sozlamalar, Batareya: Rizqim Kuryer uchun fonda ishlashga ruxsat bering.',
    ru: 'Настройки, Батарея: разрешите Rizqim Kuryer работу в фоне.',
    en: 'Settings, Battery: allow Rizqim Kuryer to run in the background.',
  ),
  'onboarding.phone.tecno.3': L10nText(
    uz: "So'nggi ilovalar ro'yxatida Rizqim Kuryer'ni qulflang.",
    ru: 'В списке недавних приложений закрепите Rizqim Kuryer замком.',
    en: 'In the list of recent apps lock Rizqim Kuryer.',
  ),
  'onboarding.phone.huawei': L10nText(
    uz: 'Huawei, Honor',
    ru: 'Huawei, Honor',
    en: 'Huawei, Honor',
  ),
  'onboarding.phone.huawei.1': L10nText(
    uz: "Sozlamalar, Batareya, Ilovalarni ishga tushirish: Rizqim Kuryer'da avtomatik boshqaruvni o'chiring.",
    ru: 'Настройки, Батарея, Запуск приложений: у Rizqim Kuryer выключите автоматическое управление.',
    en: 'Settings, Battery, App launch: turn off automatic management for Rizqim Kuryer.',
  ),
  'onboarding.phone.huawei.2': L10nText(
    uz: 'Chiqqan oynada uchalasini ham yoqing: avtostart, bilvosita ishga tushirish, fonda ishlash.',
    ru: 'В открывшемся окне включите все три: автозапуск, косвенный запуск, работа в фоне.',
    en: 'In the window that opens turn on all three: auto-launch, secondary launch, run in background.',
  ),
  'onboarding.phone.huawei.3': L10nText(
    uz: "So'nggi ilovalar ro'yxatida Rizqim Kuryer'ni pastga suring: qulf belgisi chiqadi.",
    ru: 'В списке недавних приложений потяните Rizqim Kuryer вниз: появится замок.',
    en: 'In the list of recent apps pull Rizqim Kuryer down: a lock appears.',
  ),
  'onboarding.battery.title': L10nText(
    uz: 'Batareya cheklovi',
    ru: 'Ограничение батареи',
    en: 'Battery limit',
  ),
  'onboarding.battery.why': L10nText(
    uz: "Telefon batareyani tejash uchun ilovani to'xtatib qo'yishi mumkin, shunda buyurtma haqidagi xabar kechikadi.",
    ru: 'Чтобы сберечь батарею, телефон может останавливать приложение, и сообщение о заказе опоздает.',
    en: 'To save the battery the phone may stop the app, and the message about an order comes late.',
  ),
  'onboarding.battery.without': L10nText(
    uz: "Cheklov qolsa: ilova ishlaydi, lekin ekran o'chiq paytda xabar kechikishi mumkin. Ilovani tez-tez ochib turing.",
    ru: 'Если ограничение останется: приложение работает, но при выключенном экране сообщение может опоздать. Открывайте приложение почаще.',
    en: 'If the limit stays: the app works, but with the screen off a message may be late. Open the app often.',
  ),
  'onboarding.battery.how': L10nText(
    uz: 'Ochilgan ro\'yxatda barcha ilovalarni ko\'rsating, "Rizqim Kuryer" ni toping va optimallashtirishni o\'chiring.',
    ru: 'В открывшемся списке покажите все приложения, найдите «Rizqim Kuryer» и отключите оптимизацию.',
    en: 'In the list that opens show all apps, find "Rizqim Kuryer" and switch the optimisation off.',
  ),
  'onboarding.signal.title': L10nText(
    uz: 'Taklif ovozi',
    ru: 'Звук предложения',
    en: 'Offer sound',
  ),
  'onboarding.signal.fix': L10nText(
    uz: 'Bildirishnoma sozlamalari',
    ru: 'Настройки канала',
    en: 'Channel settings',
  ),
  'onboarding.signal.notificationsOff': L10nText(
    uz: "Bildirishnomalar o'chiq: yangi buyurtma jiringlamaydi.",
    ru: 'Уведомления выключены: новый заказ не зазвонит.',
    en: 'Notifications are off: a new order will not ring.',
  ),
  'onboarding.signal.channelMissing': L10nText(
    uz: 'Taklif bildirishnomasi yaratilmadi. Ilovani yopib, qayta oching.',
    ru: 'Канал предложений не создан. Закройте приложение и откройте снова.',
    en: 'The offers channel was not created. Close the app and open it again.',
  ),
  'onboarding.signal.channelOff': L10nText(
    uz: '"Yangi buyurtmalar" bildirishnomasi o\'chirilgan: taklif jiringlamaydi.',
    ru: 'Канал «Новые заказы» выключен: предложение не зазвонит.',
    en: 'The "New orders" channel is off: an offer will not ring.',
  ),
  'onboarding.signal.channelQuiet': L10nText(
    uz: '"Yangi buyurtmalar" bildirishnomasi ovozsiz qilib qo\'yilgan. Muhimligini oshiring.',
    ru: 'Канал «Новые заказы» сделан беззвучным. Повысьте его важность.',
    en: 'The "New orders" channel was made silent. Raise its importance.',
  ),
  'onboarding.signal.channelSilent': L10nText(
    uz: '"Yangi buyurtmalar" bildirishnomasidan ovoz olib tashlangan. Ovozni qayta tanlang.',
    ru: 'У канала «Новые заказы» убран звук. Выберите звук снова.',
    en: 'The "New orders" channel has no sound. Choose a sound again.',
  ),
  'onboarding.signal.doNotDisturb': L10nText(
    uz: '"Bezovta qilinmasin" rejimi yoqiq: taklif jiringlamasligi mumkin.',
    ru: 'Включён режим «Не беспокоить»: предложение может не зазвонить.',
    en: 'Do Not Disturb is on: an offer may not ring.',
  ),
  'onboarding.signal.alarmVolumeZero': L10nText(
    uz: "Budilnik ovozi nolda. Taklif shu ovozda jiringlaydi: uni ko'taring.",
    ru: 'Громкость будильника на нуле. Предложение звонит на ней: прибавьте её.',
    en: 'The alarm volume is at zero. Offers ring at that volume: turn it up.',
  ),
  'onboarding.signal.pushOff': L10nText(
    uz: 'Bu telefonga bildirishnoma kelmaydi: takliflar faqat ilova ochiq turganda keladi.',
    ru: 'На этом телефоне push не работает: предложения приходят только при открытом приложении.',
    en: 'Push does not work on this phone: offers come only while the app is open.',
  ),
  'onboarding.channel.offers': L10nText(
    uz: 'Yangi buyurtmalar',
    ru: 'Новые заказы',
    en: 'New orders',
  ),
  'onboarding.channel.offers.about': L10nText(
    uz: "Buyurtma takliflari va biriktirilgan buyurtmalar, qo'ng'iroq bilan",
    ru: 'Предложения и назначенные заказы, со звонком',
    en: 'Order offers and assigned orders, with the ring',
  ),
  'onboarding.channel.orders': L10nText(
    uz: 'Boshqa xabarlar',
    ru: 'Другие сообщения',
    en: 'Other messages',
  ),
  'onboarding.channel.orders.about': L10nText(
    uz: 'Bekor qilish, naqd pul va smena haqida',
    ru: 'Об отмене, наличных и смене',
    en: 'About cancellations, cash and the shift',
  ),
  'onboarding.push.offer.title': L10nText(
    uz: 'Yangi buyurtma taklifi',
    ru: 'Новое предложение заказа',
    en: 'New order offer',
  ),
  'onboarding.push.offer.body': L10nText(
    uz: "Ko'rish uchun oching.",
    ru: 'Откройте, чтобы посмотреть.',
    en: 'Open to see it.',
  ),
  'onboarding.push.assigned.title': L10nText(
    uz: 'Sizga buyurtma biriktirildi',
    ru: 'Вам назначен заказ',
    en: 'An order was assigned to you',
  ),
  'onboarding.push.assigned.body': L10nText(
    uz: "Ko'rish uchun oching.",
    ru: 'Откройте, чтобы посмотреть.',
    en: 'Open to see it.',
  ),
  'onboarding.push.released.title': L10nText(
    uz: 'Buyurtma endi sizda emas',
    ru: 'Заказ больше не у вас',
    en: 'The order is no longer yours',
  ),
  'onboarding.push.released.body': L10nText(
    uz: "Ro'yxat yangilandi.",
    ru: 'Список обновлён.',
    en: 'The list was updated.',
  ),
  'onboarding.push.canceled.title': L10nText(
    uz: 'Buyurtma bekor qilindi',
    ru: 'Заказ отменён',
    en: 'The order was canceled',
  ),
  'onboarding.push.canceled.body': L10nText(
    uz: "Ovqatni nima qilish kerakligini ilovada ko'ring.",
    ru: 'Что делать с едой, смотрите в приложении.',
    en: 'See in the app what to do with the food.',
  ),
  'onboarding.push.reassigned.title': L10nText(
    uz: 'Buyurtma boshqa kuryerga berildi',
    ru: 'Заказ передан другому курьеру',
    en: 'The order went to another courier',
  ),
  'onboarding.push.reassigned.body': L10nText(
    uz: "Ro'yxat yangilandi.",
    ru: 'Список обновлён.',
    en: 'The list was updated.',
  ),
  'onboarding.push.return_food.title': L10nText(
    uz: "Ovqatni restoranga qaytaring",
    ru: 'Верните еду в заведение',
    en: 'Bring the food back to the store',
  ),
  'onboarding.push.return_food.body': L10nText(
    uz: 'Tafsilotlar ilovada.',
    ru: 'Подробности в приложении.',
    en: 'Details are in the app.',
  ),
  'onboarding.push.cash_received.title': L10nText(
    uz: "Restoran naqd pulni qabul qildi",
    ru: 'Заведение приняло наличные',
    en: 'The store received the cash',
  ),
  'onboarding.push.cash_received.body': L10nText(
    uz: "Hisobingizni ilovada ko'ring.",
    ru: 'Ваш расчёт в приложении.',
    en: 'See your balance in the app.',
  ),
  'onboarding.push.cash_paid_out.title': L10nText(
    uz: "Restoran sizga pul qaytardi",
    ru: 'Заведение вернуло вам деньги',
    en: 'The store paid money back to you',
  ),
  'onboarding.push.cash_paid_out.body': L10nText(
    uz: "Hisobingizni ilovada ko'ring.",
    ru: 'Ваш расчёт в приложении.',
    en: 'See your balance in the app.',
  ),
  'onboarding.push.shift_ended.title': L10nText(
    uz: 'Smena tugatildi',
    ru: 'Смена завершена',
    en: 'The shift was ended',
  ),
  'onboarding.push.shift_ended.body': L10nText(
    uz: 'Davom etish uchun yangi smena oching.',
    ru: 'Чтобы продолжить, откройте новую смену.',
    en: 'Start a new shift to go on.',
  ),
  'onboarding.push.location_lost.title': L10nText(
    uz: "Joylashuv yo'qoldi",
    ru: 'Местоположение потеряно',
    en: 'Location was lost',
  ),
  'onboarding.push.location_lost.body': L10nText(
    uz: 'Ilovani oching va joylashuvni tekshiring.',
    ru: 'Откройте приложение и проверьте местоположение.',
    en: 'Open the app and check the location.',
  ),
  'onboarding.push.session_revoked.title': L10nText(
    uz: 'Ilovadan chiqarildingiz',
    ru: 'Вы вышли из приложения',
    en: 'You were signed out',
  ),
  'onboarding.push.session_revoked.body': L10nText(
    uz: 'Qayta kiring.',
    ru: 'Войдите снова.',
    en: 'Sign in again.',
  ),
  'onboarding.push.other.title': L10nText(
    uz: 'Rizqim Kuryer',
    ru: 'Rizqim Kuryer',
    en: 'Rizqim Kuryer',
  ),
  'onboarding.push.other.body': L10nText(
    uz: 'Yangi xabar bor. Ilovani oching.',
    ru: 'Есть новое сообщение. Откройте приложение.',
    en: 'There is a new message. Open the app.',
  ),
  'onboarding.nav.title': L10nText(
    uz: 'Qaysi ilovada ochilsin?',
    ru: 'В каком приложении открыть?',
    en: 'Open in which app?',
  ),
  'onboarding.nav.remembered': L10nText(
    uz: 'Tanlovingiz eslab qolinadi.',
    ru: 'Ваш выбор запомнится.',
    en: 'Your choice is remembered.',
  ),
  'onboarding.nav.noPoint': L10nText(
    uz: "Buyurtmada xaritadagi nuqta yo'q: manzil matni bo'yicha qidiriladi.",
    ru: 'В заказе нет точки на карте: поиск пойдёт по тексту адреса.',
    en: 'The order has no point on the map: the address text is searched.',
  ),
  'onboarding.nav.none': L10nText(
    uz: "Yo'lni ochadigan ilova topilmadi",
    ru: 'Нет приложения, чтобы открыть маршрут',
    en: 'No app can open the route',
  ),
  'onboarding.nav.failed': L10nText(
    uz: 'Ilova ochilmadi',
    ru: 'Приложение не открылось',
    en: 'The app did not open',
  ),
  'onboarding.nav.noAddress': L10nText(
    uz: "Buyurtmada manzil ko'rsatilmagan.",
    ru: 'В заказе не указан адрес.',
    en: 'The order has no address.',
  ),
  'onboarding.nav.app.yandexNavi': L10nText(
    uz: 'Yandex Navigator',
    ru: 'Яндекс Навигатор',
    en: 'Yandex Navigator',
  ),
  'onboarding.nav.app.yandexMaps': L10nText(
    uz: 'Yandex Xaritalar',
    ru: 'Яндекс Карты',
    en: 'Yandex Maps',
  ),
  'onboarding.nav.app.dgis': L10nText(uz: '2GIS', ru: '2ГИС', en: '2GIS'),
  'onboarding.nav.app.googleMaps': L10nText(
    uz: 'Google Maps',
    ru: 'Google Карты',
    en: 'Google Maps',
  ),
  'onboarding.nav.app.otherMap': L10nText(
    uz: 'Boshqa xarita ilovasi',
    ru: 'Другое приложение с картой',
    en: 'Another map app',
  ),
  'onboarding.nav.app.browser': L10nText(
    uz: 'Brauzerda (Google Maps)',
    ru: 'В браузере (Google Карты)',
    en: 'In the browser (Google Maps)',
  ),
  'onboarding.call.failed': L10nText(
    uz: 'Telefon ilovasi ochilmadi',
    ru: 'Приложение для звонков не открылось',
    en: 'The phone app did not open',
  ),
  'onboarding.call.noNumber': L10nText(
    uz: "Buyurtmada to'g'ri telefon raqami yo'q.",
    ru: 'В заказе нет правильного номера телефона.',
    en: 'The order has no valid phone number.',
  ),
  'onboarding.copy': L10nText(uz: 'Nusxa olish', ru: 'Скопировать', en: 'Copy'),
  'onboarding.copied': L10nText(
    uz: 'Nusxa olindi',
    ru: 'Скопировано',
    en: 'Copied',
  ),
};
