import '../../l10n/l10n.dart';

/// Texts of the `onboarding` feature: the checks of the alarm on this phone, its test and the guides of the phones'
/// makers. Keys start with `onboarding.`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable onboardingL10n = <String, L10nText>{
  'onboarding.title': L10nText(
    uz: 'Signalni tekshirish',
    ru: 'Проверка сигнала',
    en: 'Alarm check',
  ),
  'onboarding.intro': L10nText(
    uz: "Yangi buyurtma signali shu telefonda eshitilishi uchun quyidagilar joyida bo'lishi kerak.",
    ru: 'Чтобы сигнал о новом заказе был слышен на этом телефоне, должно быть в порядке следующее.',
    en: 'For a new order to be heard on this phone, the following has to be in order.',
  ),
  'onboarding.tone.good': L10nText(uz: 'Joyida', ru: 'В порядке', en: 'Fine'),
  'onboarding.tone.warning': L10nText(
    uz: "E'tibor bering",
    ru: 'Обратите внимание',
    en: 'Attention',
  ),
  'onboarding.tone.bad': L10nText(
    uz: "Tuzatish kerak",
    ru: 'Нужно исправить',
    en: 'Has to be fixed',
  ),
  'onboarding.openSettings': L10nText(
    uz: 'Sozlamani ochish',
    ru: 'Открыть настройку',
    en: 'Open the setting',
  ),
  'onboarding.turnOn': L10nText(
    uz: 'Signalni yoqish',
    ru: 'Включить сигнал',
    en: 'Turn the alarm on',
  ),
  'onboarding.notice': L10nText(
    uz: "Bu telefonda signal hali sinab ko'rilmagan. Yangi buyurtma eshitilishiga ishonch hosil qiling.",
    ru: 'На этом телефоне сигнал ещё не проверен. Убедитесь, что новый заказ будет слышен.',
    en: 'The alarm was not tested on this phone yet. Make sure that a new order will be heard.',
  ),
  'onboarding.notice.off': L10nText(
    uz: "Signal o'chiq: yangi buyurtma kelsa, ilova yopiq turganda bu telefon chalmaydi.",
    ru: 'Сигнал выключен: когда приложение закрыто, этот телефон не зазвонит о новом заказе.',
    en: 'The alarm is off: with the app closed, this phone will not ring for a new order.',
  ),
  'onboarding.notice.dnd': L10nText(
    uz: "Telefonda «Bezovta qilmang» yoqiq: yangi buyurtma ovoz chiqarmaydi. Ish vaqtida uni o'chiring.",
    ru: 'На телефоне включён режим «Не беспокоить»: новый заказ не прозвучит. Выключайте его на время работы.',
    en: 'Do Not Disturb is on: a new order makes no sound. Turn it off while you work.',
  ),
  'onboarding.notice.volume': L10nText(
    uz: "Budilnik ovozi nolda: yangi buyurtma eshitilmaydi. Ovozni ko'taring.",
    ru: 'Громкость будильника на нуле: нового заказа не будет слышно. Прибавьте звук.',
    en: 'The alarm volume is at zero: a new order cannot be heard. Turn it up.',
  ),

  // --- the blocking page
  'onboarding.blocked.title': L10nText(
    uz: "Signal o'chiq",
    ru: 'Сигнал выключен',
    en: 'The alarm is off',
  ),
  'onboarding.blocked.permission': L10nText(
    uz: "Ilovaga bildirishnoma ko'rsatishga ruxsat berilmagan. Yangi buyurtma kelsa, ilova yopiq turganda bu telefon chalmaydi.",
    ru: 'Приложению не разрешены уведомления. Когда приложение закрыто, этот телефон не зазвонит о новом заказе.',
    en: 'The app may not show notifications. With the app closed, this phone will not ring for a new order.',
  ),
  'onboarding.blocked.channel': L10nText(
    uz: "Telefon sozlamalarida buyurtma signali o'chirilgan yoki ovozi olib tashlangan. Yangi buyurtma kelsa, ilova yopiq turganda ovoz chiqmaydi.",
    ru: 'В настройках телефона сигнал о заказах выключен или остался без звука. Когда приложение закрыто, новый заказ не будет слышен.',
    en: 'In the phone settings the order alarm is switched off or has no sound. With the app closed, a new order will not be heard.',
  ),
  'onboarding.blocked.goOn': L10nText(
    uz: 'Signalsiz davom etish',
    ru: 'Продолжить без сигнала',
    en: 'Go on without the alarm',
  ),

  // --- the list
  'onboarding.notifications': L10nText(
    uz: 'Bildirishnoma va signal ovozi',
    ru: 'Уведомления и звук сигнала',
    en: 'Notifications and the alarm sound',
  ),
  'onboarding.notifications.good': L10nText(
    uz: 'Yoqilgan. Signal telefon jim yoki tebranish rejimida ham chaladi.',
    ru: 'Включены. Сигнал звучит и в беззвучном режиме, и в режиме вибрации.',
    en: 'On. The alarm also sounds in silent and vibrate mode.',
  ),
  'onboarding.notifications.untested': L10nText(
    uz: "Yoqilgan. Signal telefon jim yoki tebranish rejimida ham chalishi kerak: buni sinov ko'rsatadi.",
    ru: 'Включены. Сигнал должен звучать и в беззвучном режиме, и в режиме вибрации: это покажет проверка.',
    en: 'On. The alarm should also sound in silent and vibrate mode: the test will show it.',
  ),
  'onboarding.push': L10nText(
    uz: 'Server bilan bog\'lanish',
    ru: 'Связь с сервером',
    en: 'Connection to the server',
  ),
  'onboarding.push.good': L10nText(
    uz: 'Server bu telefonga signal yubora oladi.',
    ru: 'Сервер может отправлять сигнал на этот телефон.',
    en: 'The server can send alarms to this phone.',
  ),
  'onboarding.push.sending': L10nText(
    uz: "Telefon serverda ro'yxatdan o'tkazilmoqda…",
    ru: 'Телефон регистрируется на сервере…',
    en: 'The phone is being registered at the server…',
  ),
  'onboarding.push.unsent': L10nText(
    uz: "Telefon serverda hali ro'yxatdan o'tmagan: ilova yopiq turganda signal kelmaydi. Internetni tekshiring.",
    ru: 'Телефон ещё не зарегистрирован на сервере: при закрытом приложении сигнала не будет. Проверьте интернет.',
    en: 'The phone is not registered at the server yet: with the app closed no alarm comes. Check the internet.',
  ),
  'onboarding.push.none': L10nText(
    uz: "Telefon Google xizmatidan signal manzilini olmagan: ilova yopiq turganda signal kelmaydi. Internetni va Google Play xizmatlarini tekshiring.",
    ru: 'Телефон не получил адрес для сигналов от Google: при закрытом приложении сигнала не будет. Проверьте интернет и сервисы Google Play.',
    en: 'The phone got no address for alarms from Google: with the app closed no alarm comes. Check the internet and Google Play services.',
  ),
  'onboarding.push.again': L10nText(
    uz: 'Qayta urinish',
    ru: 'Повторить',
    en: 'Try again',
  ),
  'onboarding.volume': L10nText(
    uz: 'Budilnik ovozi',
    ru: 'Громкость будильника',
    en: 'Alarm volume',
  ),
  'onboarding.volume.good': L10nText(
    uz: 'Ovoz yetarli. Signal budilnik ovozi balandligida chaladi.',
    ru: 'Громкость достаточная. Сигнал звучит с громкостью будильника.',
    en: 'Loud enough. The alarm sounds at the volume of the alarm clock.',
  ),
  'onboarding.volume.low': L10nText(
    uz: "Budilnik ovozi past: shovqinda signal eshitilmasligi mumkin. Ovozni ko'taring.",
    ru: 'Громкость будильника низкая: в шуме сигнал можно не услышать. Прибавьте звук.',
    en: 'The alarm volume is low: in a noisy place the alarm may not be heard. Turn it up.',
  ),
  'onboarding.volume.off': L10nText(
    uz: "Budilnik ovozi nolda: signal eshitilmaydi. Ovozni ko'taring.",
    ru: 'Громкость будильника на нуле: сигнала не будет слышно. Прибавьте звук.',
    en: 'The alarm volume is at zero: the alarm cannot be heard. Turn it up.',
  ),
  'onboarding.dnd': L10nText(
    uz: '«Bezovta qilmang» rejimi',
    ru: 'Режим «Не беспокоить»',
    en: 'Do Not Disturb',
  ),
  'onboarding.dnd.off': L10nText(
    uz: "O'chiq. Bu rejim yoqilganda signal ovoz chiqarmaydi, faqat bildirishnoma ko'rinadi.",
    ru: 'Выключен. Когда он включён, сигнал не звучит, видно только уведомление.',
    en: 'Off. While it is on, the alarm makes no sound and only a notification is shown.',
  ),
  'onboarding.dnd.on': L10nText(
    uz: "Yoqilgan: signal ovoz chiqarmaydi, faqat bildirishnoma ko'rinadi. Ish vaqtida uni o'chiring.",
    ru: 'Включён: сигнал не звучит, видно только уведомление. Выключайте его на время работы.',
    en: 'On: the alarm makes no sound, only a notification is shown. Turn it off while you work.',
  ),
  'onboarding.call': L10nText(
    uz: "Telefonda suhbat",
    ru: 'Разговор по телефону',
    en: 'Phone calls',
  ),
  'onboarding.call.off': L10nText(
    uz: "Suhbat paytida signal ovoz chiqarmaydi: bildirishnoma ko'rinadi. Suhbat tugagach, javobsiz buyurtma yana chaladi.",
    ru: 'Во время разговора сигнал не звучит: видно уведомление. После разговора заказ без ответа зазвонит снова.',
    en: 'During a call the alarm makes no sound: a notification is shown. After the call an unanswered order rings again.',
  ),
  'onboarding.call.on': L10nText(
    uz: "Hozir suhbat ketmoqda: signal ovoz chiqarmaydi. Suhbat tugagach, javobsiz buyurtma yana chaladi.",
    ru: 'Сейчас идёт разговор: сигнал не звучит. После разговора заказ без ответа зазвонит снова.',
    en: 'A call is on now: the alarm makes no sound. After the call an unanswered order rings again.',
  ),
  'onboarding.battery': L10nText(
    uz: 'Batareya cheklovi',
    ru: 'Ограничение батареи',
    en: 'Battery restriction',
  ),
  'onboarding.battery.good': L10nText(
    uz: "Ilova uchun batareya cheklovi yo'q.",
    ru: 'Для приложения нет ограничений батареи.',
    en: 'The battery does not restrict the app.',
  ),
  'onboarding.battery.untested': L10nText(
    uz: "Android bu ilovani cheklamayapti. Telefonning o'z cheklovi ham bo'lishi mumkin: buni sinov ko'rsatadi.",
    ru: 'Android не ограничивает приложение. У телефона могут быть и свои ограничения: это покажет проверка.',
    en: 'Android does not restrict the app. The phone may have limits of its own: the test will show it.',
  ),
  'onboarding.battery.limited': L10nText(
    uz: "Telefon batareyani tejash uchun ilovani cheklashi va signal kechikishi mumkin. Ro'yxatda «Rizqim Hamkor» ni toping va cheklovni olib tashlang.",
    ru: 'Телефон может ограничивать приложение ради батареи, и сигнал может запаздывать. Найдите в списке «Rizqim Партнёр» и снимите ограничение.',
    en: 'To save the battery the phone may restrict the app, and the alarm may come late. Find “Rizqim Partner” in the list and lift the restriction.',
  ),
  'onboarding.battery.saver': L10nText(
    uz: "Batareya tejash rejimi yoqilgan: signal kechikishi mumkin. Ish vaqtida uni o'chiring yoki telefonni quvvatga ulang.",
    ru: 'Включён режим энергосбережения: сигнал может запаздывать. На время работы выключите его или поставьте телефон на зарядку.',
    en: 'Battery saver is on: the alarm may come late. While you work, turn it off or keep the phone on the charger.',
  ),

  // --- the test
  'onboarding.test': L10nText(
    uz: 'Signalni sinash',
    ru: 'Проверить сигнал',
    en: 'Test the alarm',
  ),
  'onboarding.test.good': L10nText(
    uz: 'Signal shu telefonda eshitilgan.',
    ru: 'Сигнал на этом телефоне был услышан.',
    en: 'The alarm was heard on this phone.',
  ),
  'onboarding.test.needed': L10nText(
    uz: "Signal shu telefonda hali eshitilmagan. Ekran qulflangan holda sinab ko'ring.",
    ru: 'Сигнал на этом телефоне ещё не был услышан. Проверьте его с заблокированным экраном.',
    en: 'The alarm was not heard on this phone yet. Test it with the screen locked.',
  ),
  'onboarding.test.start': L10nText(
    uz: 'Sinashni boshlash',
    ru: 'Начать проверку',
    en: 'Start the test',
  ),
  'onboarding.test.again': L10nText(
    uz: 'Qayta sinash',
    ru: 'Проверить ещё раз',
    en: 'Test again',
  ),
  'onboarding.test.step1': L10nText(
    uz: '«Sinashni boshlash» ni bosing.',
    ru: 'Нажмите «Начать проверку».',
    en: 'Press “Start the test”.',
  ),
  'onboarding.test.step2': L10nText(
    uz: 'Darhol telefon ekranini qulflang. 15 soniyadan keyin signal chaladi.',
    ru: 'Сразу заблокируйте экран. Через 15 секунд прозвучит сигнал.',
    en: 'Lock the screen at once. The alarm sounds 15 seconds later.',
  ),
  'onboarding.test.step3': L10nText(
    uz: "Signalni eshitgach, ilovani oching va natijani ko'ring.",
    ru: 'Услышав сигнал, откройте приложение и посмотрите результат.',
    en: 'When you hear it, open the app and see the result.',
  ),
  'onboarding.test.lockNow': L10nText(
    uz: 'Hozir telefonni qulflang va kuting',
    ru: 'Сейчас заблокируйте телефон и ждите',
    en: 'Lock the phone now and wait',
  ),
  'onboarding.test.in': L10nText(
    uz: 'Signal yuborilishiga {time} qoldi',
    ru: 'До отправки сигнала {time}',
    en: 'The alarm is sent in {time}',
  ),
  'onboarding.test.coming': L10nText(
    uz: 'Signal yuborildi, kutilmoqda…',
    ru: 'Сигнал отправлен, ждём…',
    en: 'The alarm was sent, waiting…',
  ),
  'onboarding.test.off': L10nText(
    uz: 'Avval signalni yoqing: hozir bu telefonda u chala olmaydi.',
    ru: 'Сначала включите сигнал: сейчас он не может прозвучать на этом телефоне.',
    en: 'Turn the alarm on first: it cannot sound on this phone now.',
  ),
  'onboarding.test.noDevice': L10nText(
    uz: "Server bu telefonga signal yubora olmaydi: telefon hali ro'yxatdan o'tmagan. Internetni tekshiring, ilovani yopib qayta oching. Google xizmatlarisiz telefonga signal kelmaydi.",
    ru: 'Сервер не может отправить сигнал на этот телефон: он ещё не зарегистрирован. Проверьте интернет, закройте и снова откройте приложение. На телефон без сервисов Google сигнал не приходит.',
    en: 'The server cannot send an alarm to this phone: it is not registered yet. Check the internet, close the app and open it again. A phone without Google services gets no alarm.',
  ),
  'onboarding.test.late': L10nText(
    uz: "Signal kelmadi. Internetni tekshiring, telefon bo'yicha yo'riqnomani bajaring va qayta sinang.",
    ru: 'Сигнал не пришёл. Проверьте интернет, выполните шаги для вашего телефона и повторите проверку.',
    en: 'The alarm did not come. Check the internet, follow the steps for your phone and test again.',
  ),
  'onboarding.test.heard': L10nText(
    uz: 'Eshitdim',
    ru: 'Слышу',
    en: 'I heard it',
  ),
  'onboarding.test.notHeard': L10nText(
    uz: 'Eshitmadim, qayta sinash',
    ru: 'Не слышно, проверить ещё раз',
    en: 'I did not hear it, test again',
  ),
  'onboarding.test.heardUnlocked': L10nText(
    uz: "Telefonimda ekran qulfi yo'q, eshitdim",
    ru: 'На моём телефоне нет блокировки, слышу',
    en: 'My phone has no lock screen, I heard it',
  ),
  'onboarding.test.done': L10nText(
    uz: 'Tayyor: server bu telefonda signal eshitilganini yozib oldi.',
    ru: 'Готово: сервер записал, что на этом телефоне сигнал слышен.',
    en: 'Done: the server noted that the alarm is heard on this phone.',
  ),
  'onboarding.test.doneAt': L10nText(
    uz: 'Tayyor: server bu telefonda signal eshitilganini yozib oldi ({time}).',
    ru: 'Готово: сервер записал, что на этом телефоне сигнал слышен ({time}).',
    en: 'Done: the server noted that the alarm is heard on this phone ({time}).',
  ),
  'onboarding.result.rang': L10nText(
    uz: 'Signal qulflangan ekranda chalindi. Uni eshitdingizmi?',
    ru: 'Сигнал был подан на заблокированном экране. Вы его слышали?',
    en: 'The alarm was played on the locked screen. Did you hear it?',
  ),
  'onboarding.result.rangUnlocked': L10nText(
    uz: "Signal chalindi, lekin ekran qulflanmagan edi. Ekranni qulflab, qayta sinang.",
    ru: 'Сигнал был подан, но экран не был заблокирован. Заблокируйте экран и проверьте ещё раз.',
    en: 'The alarm was played, but the screen was not locked. Lock it and test again.',
  ),
  'onboarding.result.inaudible': L10nText(
    uz: "Signal keldi, lekin ovozi chiqmadi: budilnik ovozi nolda yoki signal ovozi o'chirilgan. Tuzatib, qayta sinang.",
    ru: 'Сигнал пришёл, но без звука: громкость будильника на нуле или звук сигнала выключен. Исправьте и проверьте ещё раз.',
    en: 'The alarm came without a sound: the alarm volume is at zero or its sound is switched off. Fix it and test again.',
  ),
  'onboarding.result.blocked': L10nText(
    uz: "Signal keldi, lekin telefon uni ko'rsatmadi: bildirishnomalar o'chirilgan. Yoqib, qayta sinang.",
    ru: 'Сигнал пришёл, но телефон его не показал: уведомления выключены. Включите их и проверьте ещё раз.',
    en: 'The alarm came, but the phone did not show it: notifications are off. Turn them on and test again.',
  ),
  'onboarding.result.dnd': L10nText(
    uz: "Signal keldi, lekin «Bezovta qilmang» rejimi yoqilgani uchun ovoz chiqmadi. Rejimni o'chirib, qayta sinang.",
    ru: 'Сигнал пришёл, но без звука: включён режим «Не беспокоить». Выключите его и проверьте ещё раз.',
    en: 'The alarm came without a sound because Do Not Disturb is on. Turn it off and test again.',
  ),
  'onboarding.result.front': L10nText(
    uz: 'Signal keldi, lekin ilova ochiq edi. Ekranni qulflab, qayta sinang.',
    ru: 'Сигнал пришёл, но приложение было открыто. Заблокируйте экран и проверьте ещё раз.',
    en: 'The alarm came while the app was open. Lock the screen and test again.',
  ),
  'onboarding.result.call': L10nText(
    uz: 'Signal suhbat paytida keldi, shuning uchun ovoz chiqmadi. Suhbatdan keyin qayta sinang.',
    ru: 'Сигнал пришёл во время разговора, поэтому звука не было. Проверьте ещё раз после разговора.',
    en: 'The alarm came during a call, so there was no sound. Test again after the call.',
  ),
  'onboarding.result.unsure': L10nText(
    uz: "Signal keldi, lekin telefon uning chalingan-chalinmaganini ayta olmadi. Qayta sinang.",
    ru: 'Сигнал пришёл, но телефон не смог сообщить, прозвучал ли он. Проверьте ещё раз.',
    en: 'The alarm came, but the phone could not tell whether it sounded. Test again.',
  ),

  // --- the makers' phones (sources: ALERT_NOTES.md, "Maker guides")
  'onboarding.guide.why': L10nText(
    uz: "Ba'zi telefonlar yopiq ilovalarni to'xtatib qo'yadi, shunda signal kechikadi yoki kelmaydi. Buning oldini olish uchun:",
    ru: 'Некоторые телефоны останавливают закрытые приложения, и сигнал запаздывает или не приходит. Чтобы этого избежать:',
    en: 'Some phones stop closed apps, and then the alarm comes late or not at all. To prevent this:',
  ),
  'onboarding.guide.names': L10nText(
    uz: "Sozlama nomlari model va versiyaga qarab boshqacha bo'lishi mumkin. Bu qadamlar yordam beradi, lekin kafolat bermaydi: oxirida signalni sinang.",
    ru: 'Названия настроек зависят от модели и версии. Эти шаги помогают, но не дают гарантии: в конце проверьте сигнал.',
    en: 'The names of the settings differ by model and version. These steps help but guarantee nothing: test the alarm at the end.',
  ),
  'onboarding.guide.open': L10nText(
    uz: 'Ilova sozlamalarini ochish',
    ru: 'Открыть настройки приложения',
    en: 'Open the app settings',
  ),
  'onboarding.guide.done': L10nText(uz: 'Bajardim', ru: 'Сделано', en: 'Done'),
  'onboarding.guide.undo': L10nText(
    uz: 'Hali bajarmadim',
    ru: 'Ещё не сделано',
    en: 'Not done yet',
  ),
  'onboarding.guide.xiaomi': L10nText(
    uz: 'Xiaomi, Redmi, POCO telefonlari',
    ru: 'Телефоны Xiaomi, Redmi, POCO',
    en: 'Xiaomi, Redmi and POCO phones',
  ),
  'onboarding.guide.xiaomi.1': L10nText(
    uz: 'Ilova sozlamalarida «Fonda avtomatik ishga tushish» (Background autostart) ni yoqing.',
    ru: 'В настройках приложения включите «Автозапуск в фоне» (Background autostart).',
    en: 'In the app settings turn on “Background autostart”.',
  ),
  'onboarding.guide.xiaomi.2': L10nText(
    uz: "Shu yerda «Batareya tejash» (Battery saver) ni oching va «Cheklovlarsiz» (No restrictions) ni tanlang.",
    ru: 'Там же откройте «Контроль активности» (Battery saver) и выберите «Нет ограничений» (No restrictions).',
    en: 'There, open “Battery saver” and choose “No restrictions”.',
  ),
  'onboarding.guide.xiaomi.3': L10nText(
    uz: "«Bildirishnomalar» da «Ovoz» va «Qulflangan ekranda ko'rsatish» kalitlari yoqilganini tekshiring. Ilova ularni o'zi ko'ra olmaydi.",
    ru: 'В «Уведомлениях» проверьте, что включены «Звук» и показ на экране блокировки. Само приложение этого не видит.',
    en: 'Under “Notifications” check that sound and showing on the lock screen are on. The app cannot see these itself.',
  ),
  'onboarding.guide.xiaomi.4': L10nText(
    uz: "So'nggi ilovalar oynasida Rizqim Hamkor ustiga bosib turing va qulf belgisini bosing.",
    ru: 'В списке недавних приложений удерживайте Rizqim Партнёр и нажмите значок замка.',
    en: 'In the recent apps, press and hold Rizqim Partner and tap the padlock.',
  ),
  'onboarding.guide.samsung': L10nText(
    uz: 'Samsung telefonlari',
    ru: 'Телефоны Samsung',
    en: 'Samsung phones',
  ),
  'onboarding.guide.samsung.1': L10nText(
    uz: "Telefon sozlamalarida «Batareya va qurilmaga xizmat» > «Batareya» > «Fonda ishlatish chegaralari» (Background usage limits) ni oching.",
    ru: 'В настройках телефона откройте «Обслуживание устройства» > «Батарея» > «Ограничения использования в фоне» (Background usage limits).',
    en: 'In the phone settings open “Battery and device care” > “Battery” > “Background usage limits”.',
  ),
  'onboarding.guide.samsung.2': L10nText(
    uz: "«Hech qachon uxlamaydigan ilovalar» (Never sleeping apps) ni oching, «+» ni bosing va Rizqim Hamkor ni qo'shing.",
    ru: 'Откройте «Приложения, которые никогда не переходят в спящий режим» (Never sleeping apps), нажмите «+» и добавьте Rizqim Партнёр.',
    en: 'Open “Never sleeping apps”, tap “+” and add Rizqim Partner.',
  ),
  'onboarding.guide.samsung.3': L10nText(
    uz: "Rizqim Hamkor «Uxlayotgan ilovalar» (Sleeping apps) ro'yxatida yo'qligini tekshiring.",
    ru: 'Проверьте, что Rizqim Партнёр нет в списке «Приложения в спящем режиме» (Sleeping apps).',
    en: 'Check that Rizqim Partner is not in the list “Sleeping apps”.',
  ),
  'onboarding.guide.oppo': L10nText(
    uz: 'OPPO va realme telefonlari',
    ru: 'Телефоны OPPO и realme',
    en: 'OPPO and realme phones',
  ),
  'onboarding.guide.oppo.1': L10nText(
    uz: "Ilova sozlamalarida «Batareya sarfi» (Battery usage) ni oching.",
    ru: 'В настройках приложения откройте «Расход заряда» (Battery usage).',
    en: 'In the app settings open “Battery usage”.',
  ),
  'onboarding.guide.oppo.2': L10nText(
    uz: "«Fonda ishlashga ruxsat» (Allow background activity) ni yoqing.",
    ru: 'Включите «Разрешить работу в фоне» (Allow background activity).',
    en: 'Turn on “Allow background activity”.',
  ),
  'onboarding.guide.oppo.3': L10nText(
    uz: "«Avtomatik ishga tushirishga ruxsat» (Allow auto launch) bo'lsa, uni ham yoqing.",
    ru: 'Если есть «Разрешить автозапуск» (Allow auto launch), включите и его.',
    en: 'If there is “Allow auto launch”, turn it on too.',
  ),
  'onboarding.guide.vivo': L10nText(
    uz: 'vivo va iQOO telefonlari',
    ru: 'Телефоны vivo и iQOO',
    en: 'vivo and iQOO phones',
  ),
  'onboarding.guide.vivo.1': L10nText(
    uz: "iManager ilovasida «Avtomatik ishga tushish» (Autostart) ni oching va Rizqim Hamkor ni yoqing.",
    ru: 'В приложении iManager откройте «Автозапуск» (Autostart) и включите Rizqim Партнёр.',
    en: 'In the iManager app open “Autostart” and turn Rizqim Partner on.',
  ),
  'onboarding.guide.vivo.2': L10nText(
    uz: "Telefon sozlamalarida «Batareya» > «Fonda yuqori quvvat sarfi» (High background power consumption) ni oching va Rizqim Hamkor ni yoqing.",
    ru: 'В настройках телефона откройте «Батарея» > «Высокое потребление в фоне» (High background power consumption) и включите Rizqim Партнёр.',
    en: 'In the phone settings open “Battery” > “High background power consumption” and turn Rizqim Partner on.',
  ),
  'onboarding.guide.vivo.3': L10nText(
    uz: "So'nggi ilovalar oynasida Rizqim Hamkor dagi qulf belgisini bosing.",
    ru: 'В списке недавних приложений нажмите значок замка у Rizqim Партнёр.',
    en: 'In the recent apps tap the padlock of Rizqim Partner.',
  ),
  'onboarding.guide.huawei': L10nText(
    uz: 'Huawei va Honor telefonlari',
    ru: 'Телефоны Huawei и Honor',
    en: 'Huawei and Honor phones',
  ),
  'onboarding.guide.huawei.1': L10nText(
    uz: "Telefon sozlamalarida qidiruvga «App launch» («Ilovalarni ishga tushirish») deb yozing va oching.",
    ru: 'В настройках телефона найдите поиском «Запуск приложений» (App launch) и откройте.',
    en: 'In the phone settings search for “App launch” and open it.',
  ),
  'onboarding.guide.huawei.2': L10nText(
    uz: "Rizqim Hamkor uchun avtomatik boshqarishni (Manage automatically) o'chiring.",
    ru: 'Для Rizqim Партнёр выключите автоматическое управление (Manage automatically).',
    en: 'Turn off “Manage automatically” for Rizqim Partner.',
  ),
  'onboarding.guide.huawei.3': L10nText(
    uz: "Chiqqan oynada «Avtomatik ishga tushish» (Auto-launch) va «Fonda ishlash» (Run in background) ni yoqing.",
    ru: 'В открывшемся окне включите «Автозапуск» (Auto-launch) и «Работа в фоне» (Run in background).',
    en: 'In the window that opens turn on “Auto-launch” and “Run in background”.',
  ),
  'onboarding.guide.tecno': L10nText(
    uz: 'Tecno va Infinix telefonlari',
    ru: 'Телефоны Tecno и Infinix',
    en: 'Tecno and Infinix phones',
  ),
  'onboarding.guide.tecno.1': L10nText(
    uz: "Phone Master ilovasida «Toolbox» > «Auto-start management» ni oching va Rizqim Hamkor ga ruxsat bering.",
    ru: 'В приложении Phone Master откройте «Toolbox» > «Auto-start management» и разрешите Rizqim Партнёр.',
    en: 'In the Phone Master app open “Toolbox” > “Auto-start management” and allow Rizqim Partner.',
  ),
  'onboarding.guide.tecno.2': L10nText(
    uz: "Telefon sozlamalarida batareya bo'limini (Battery Lab) oching va ilovalar uchun quvvat tejashni o'chiring.",
    ru: 'В настройках телефона откройте раздел батареи (Battery Lab) и выключите энергосбережение для приложений.',
    en: 'In the phone settings open the battery section (Battery Lab) and turn off power saving for apps.',
  ),
  'onboarding.guide.tecno.3': L10nText(
    uz: "So'nggi ilovalar oynasida Rizqim Hamkor ni qulf belgisi bilan mahkamlang.",
    ru: 'В списке недавних приложений закрепите Rizqim Партнёр значком замка.',
    en: 'In the recent apps lock Rizqim Partner with the padlock.',
  ),
  'onboarding.guide.other': L10nText(
    uz: 'Telefon sozlamalari',
    ru: 'Настройки телефона',
    en: 'Phone settings',
  ),
  'onboarding.guide.other.1': L10nText(
    uz: "Ilova sozlamalarida batareya bo'limini oching va cheklovsiz ishlashni tanlang.",
    ru: 'В настройках приложения откройте раздел батареи и выберите работу без ограничений.',
    en: 'In the app settings open the battery section and choose no restriction.',
  ),
  'onboarding.guide.other.2': L10nText(
    uz: "Avtomatik ishga tushish (autostart) sozlamasi bo'lsa, uni yoqing.",
    ru: 'Если есть настройка автозапуска, включите её.',
    en: 'If there is an autostart setting, turn it on.',
  ),
};
