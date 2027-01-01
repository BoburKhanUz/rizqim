import '../../l10n/l10n.dart';

/// Texts of the `stock` feature ("Ombor"). Every key starts with `stock.`, every text has all three languages.
///
/// After the app's own ones come the panel's, word for word (partner/web/src/i18n/sections): `stock.x` is its `sph_x`,
/// `stock.photo.x` its `ph_x`, `stock.receipt.x` its `rcpt_x`. test/stock_l10n_test.dart compares them,
/// and names the few that differ: they speak of a page or an action that only the panel has.
const L10nTable stockL10n = <String, L10nText>{
  'stock.tab': L10nText(uz: 'Ombor', ru: 'Склад', en: 'Stock'),
  'stock.title': L10nText(
    uz: 'Omborga kirim',
    ru: 'Приход на склад',
    en: 'Stock-in',
  ),
  'stock.take': L10nText(
    uz: 'Rasmga olish',
    ru: 'Сфотографировать',
    en: 'Take a photo',
  ),
  'stock.choose': L10nText(
    uz: 'Galereyadan tanlash',
    ru: 'Выбрать из галереи',
    en: 'Choose from the gallery',
  ),
  'stock.which': L10nText(
    uz: 'Qaysi filialning omboriga?',
    ru: 'На склад какого филиала?',
    en: "Into which branch's stock?",
  ),
  'stock.papers': L10nText(
    uz: "Qog'oz rasmlari",
    ru: 'Фото бумаги',
    en: 'Photos of the paper',
  ),
  'stock.papersText': L10nText(
    uz: "Bir necha bet bo'lsa, hammasini qo'shing.",
    ru: 'Если страниц несколько, добавьте все.',
    en: 'If it has several pages, add them all.',
  ),
  'stock.pickStuck': L10nText(
    uz: 'Telefon rasm oynasini ochmadi. Ilovani yopib, qaytadan oching.',
    ru: 'Телефон не открыл окно с фото. Закройте приложение и откройте снова.',
    en: 'The phone did not open the photo window. Close the app and open it again.',
  ),
  'stock.sending': L10nText(
    uz: 'Rasmlar yuborilmoqda.',
    ru: 'Фото отправляются.',
    en: 'The photos are being sent.',
  ),
  'stock.sendingOn': L10nText(
    uz: 'Orqaga qaytsangiz ham yuborish davom etadi.',
    ru: 'Можно вернуться назад, отправка продолжится.',
    en: 'You can go back, it goes on.',
  ),
  'stock.notSent': L10nText(
    uz: 'Rasmlar yuborilmadi.',
    ru: 'Фото не отправлены.',
    en: 'The photos were not sent.',
  ),
  'stock.unsure': L10nText(
    uz: "Rasmlar yetib borgani noma'lum.",
    ru: 'Неизвестно, дошли ли фото.',
    en: 'It is not known whether the photos arrived.',
  ),
  'stock.noCamera': L10nText(
    uz: 'Kamera ochilmadi. Rasmni galereyadan tanlang.',
    ru: 'Камера не открылась. Выберите фото из галереи.',
    en: 'The camera did not open. Choose a photo from the gallery.',
  ),
  'stock.photoName': L10nText(uz: 'Rasm', ru: 'фото', en: 'The photo'),
  'stock.byHand': L10nText(
    uz: "Qo'lda kirim Hamkor panelida yoziladi.",
    ru: 'Вручную приход вводят в панели партнёра.',
    en: 'A stock-in is entered by hand in the partner panel.',
  ),

  'stock.back': L10nText(
    uz: 'Omborga qaytish',
    ru: 'Вернуться в «Склад»',
    en: 'Back to Stock',
  ),
  'stock.offTitle': L10nText(
    uz: 'Kirimni rasmdan kiritish hozircha ochilmagan',
    ru: 'Ввод прихода с фото пока не включён',
    en: 'Entering a stock-in from a photo is not switched on yet',
  ),
  'stock.lineReady': L10nText(
    uz: '{n} ta masalliq omborga kirishni kutmoqda',
    ru: 'Ждут прихода на склад, продуктов: {n}',
    en: 'Waiting to go into stock, ingredients: {n}',
  ),
  'stock.done': L10nText(
    uz: '{n} ta masalliq omborga kirdi',
    ru: 'Принято на склад, продуктов: {n}',
    en: 'Ingredients taken into stock: {n}',
  ),
  'stock.doneTotal': L10nText(
    uz: 'Jami {sum}',
    ru: 'Итого {sum}',
    en: 'Total {sum}',
  ),
  'stock.receipts': L10nText(
    uz: 'Oxirgi kirimlar',
    ru: 'Последние приходы',
    en: 'Latest stock-ins',
  ),
  'stock.count': L10nText(
    uz: '{n} ta masalliq',
    ru: 'Продуктов: {n}',
    en: 'Ingredients: {n}',
  ),
  'stock.today': L10nText(
    uz: 'Bugun, {time}',
    ru: 'Сегодня, {time}',
    en: 'Today, {time}',
  ),
  'stock.paperNumber': L10nText(
    uz: '№ {number}',
    ru: '№ {number}',
    en: 'No. {number}',
  ),

  'stock.photoAlt': L10nText(
    uz: "Qog'ozning {n}-rasmi",
    ru: 'Фото бумаги {n}',
    en: 'Photo {n} of the paper',
  ),
  'stock.otherText': L10nText(
    uz: "Siz ilgari rasmga olgan qog'oz hali omborga kiritilmagan. Yangisini o'qishni boshlasangiz, u bekor bo'ladi.",
    ru: 'Бумагу, которую вы сфотографировали раньше, ещё не приняли на склад. Если начать чтение новой, прежняя отменится.',
    en: 'The paper you photographed earlier is not in stock yet. If you start reading a new one, that one is dropped.',
  ),
  'stock.readingTitle': L10nText(
    uz: "Qog'oz o'qilmoqda",
    ru: 'Бумага читается',
    en: 'The paper is being read',
  ),
  'stock.readingText': L10nText(
    uz: "Kutib turish shart emas. Tayyor bo'lganda Ombor bo'limida ko'rinadi.",
    ru: 'Ждать не обязательно. Когда всё будет готово, это появится в разделе «Склад».',
    en: 'You do not have to wait. When it is ready, the Stock section will show it.',
  ),
  'stock.photoDone': L10nText(
    uz: "{n} ta masalliq o'qildi",
    ru: 'Прочитано продуктов: {n}',
    en: 'Ingredients read: {n}',
  ),
  'stock.failedUnreadable': L10nText(
    uz: "Yozuvlar xira chiqqan yoki rasmda masalliqlar ro'yxati yo'q.",
    ru: 'Надписи получились нечёткими, или на фото нет списка продуктов.',
    en: 'The words came out blurred, or there is no list of ingredients on it.',
  ),
  'stock.failedKept': L10nText(
    uz: '{photo}-\u2060rasmdagi {n} ta masalliq tayyor, ular saqlanib turibdi.',
    ru: 'Продукты с фото {photo} готовы и сохранены: {n}.',
    en: 'The ingredients of photo {photo} are ready and kept: {n}.',
  ),
  'stock.failedKeptRest': L10nText(
    uz: 'Qolgan rasmlardagi {n} ta masalliq tayyor, ular saqlanib turibdi.',
    ru: 'Продукты с остальных фото готовы и сохранены: {n}.',
    en: 'The ingredients of the other photos are ready and kept: {n}.',
  ),

  'stock.checkTitle': L10nText(
    uz: 'Kirimni tekshirish',
    ru: 'Проверка прихода',
    en: 'Check the stock-in',
  ),
  'stock.found': L10nText(
    uz: "{n} ta masalliq o'qildi",
    ru: 'Прочитано продуктов: {n}',
    en: 'Ingredients read: {n}',
  ),
  'stock.look': L10nText(
    uz: "Sariq qatorlarni bir ko'rib qo'ying.",
    ru: 'Взгляните на жёлтые строки.',
    en: 'Have a look at the yellow lines.',
  ),
  'stock.fillOne': L10nText(
    uz: "Bitta joyini to'ldiring.",
    ru: 'Заполните одно место.',
    en: 'Fill in one place.',
  ),
  'stock.fill': L10nText(
    uz: "{n} ta joyini to'ldiring.",
    ru: 'Заполните пустые места: {n}.',
    en: 'Places to fill in: {n}.',
  ),
  'stock.clear': L10nText(
    uz: "Hamma qator aniq o'qildi.",
    ru: 'Все строки прочитаны чётко.',
    en: 'Every line was read clearly.',
  ),
  'stock.photo': L10nText(uz: 'Rasm', ru: 'Фото', en: 'Photo'),
  'stock.noneTitle': L10nText(
    uz: 'Rasmda masalliq topilmadi',
    ru: 'На фото не нашлось продуктов',
    en: 'No ingredients were found on the photo',
  ),
  'stock.noneText': L10nText(
    uz: 'Masalliq nomi va miqdori yozilgan betni rasmga oling.',
    ru: 'Сфотографируйте страницу, где написаны продукты и количество.',
    en: 'Take a photo of the page with the ingredients and their quantities.',
  ),
  'stock.sameAs': L10nText(
    uz: "Shunga o'xshash kirim bor: {when}.",
    ru: 'Похожий приход уже есть: {when}.',
    en: 'There is a similar stock-in already: {when}.',
  ),
  'stock.sameTwice': L10nText(
    uz: "Ikki marta kiritib qo'ymang.",
    ru: 'Не введите его дважды.',
    en: 'Do not enter it twice.',
  ),
  'stock.sameAgain': L10nText(
    uz: "Baribir kirim qilish kerak bo'lsa, tugmani yana bosing.",
    ru: 'Если всё равно нужно принять, нажмите кнопку ещё раз.',
    en: 'If it is to be entered all the same, press the button again.',
  ),

  'stock.new': L10nText(uz: 'yangi', ru: 'новый', en: 'new'),
  'stock.newNote': L10nText(
    uz: "Yangi masalliq bo'lib qo'shiladi",
    ru: 'Добавится как новый продукт',
    en: 'Will be added as a new ingredient',
  ),
  'stock.atPrice': L10nText(
    uz: '{price}dan',
    ru: 'по {price}',
    en: 'at {price}',
  ),
  'stock.movedKg': L10nText(
    uz: 'Kilosi {now}, avval {before}',
    ru: 'Килограмм {now}, раньше {before}',
    en: '{now} a kilo, before {before}',
  ),
  'stock.movedL': L10nText(
    uz: 'Litri {now}, avval {before}',
    ru: 'Литр {now}, раньше {before}',
    en: '{now} a litre, before {before}',
  ),
  'stock.movedPiece': L10nText(
    uz: 'Donasi {now}, avval {before}',
    ru: 'Штука {now}, раньше {before}',
    en: '{now} each, before {before}',
  ),
  'stock.movedBunch': L10nText(
    uz: "Bog'lami {now}, avval {before}",
    ru: 'Пучок {now}, раньше {before}',
    en: '{now} a bunch, before {before}',
  ),
  'stock.markCorrected': L10nText(
    uz: "Qo'lda {now} ga tuzatilgan",
    ru: 'Исправлено от руки на {now}',
    en: 'Corrected by hand to {now}',
  ),
  'stock.markPack': L10nText(
    uz: 'Narxiga qarab {pack} = {each}',
    ru: 'Судя по цене, {pack} = {each}',
    en: 'Going by the price, {pack} = {each}',
  ),
  'stock.markSum': L10nText(
    uz: "Soni va narxidan {counted} chiqadi, qog'ozda {paper}",
    ru: 'По количеству и цене выходит {counted}, на бумаге {paper}',
    en: 'Count and price make {counted}, the paper says {paper}',
  ),
  'stock.markSumPlain': L10nText(
    uz: "Soni va narxi summasiga to'g'ri kelmaydi",
    ru: 'Количество и цена не сходятся с суммой',
    en: 'Count and price do not make the sum',
  ),
  'stock.markPrice': L10nText(
    uz: "{moved}. To'g'rimi?",
    ru: '{moved}. Верно?',
    en: '{moved}. Is that right?',
  ),
  'stock.markPricePlain': L10nText(
    uz: "Narxi odatdagidan juda farq qiladi. To'g'rimi?",
    ru: 'Цена сильно отличается от обычной. Верно?',
    en: 'The price is far from the usual one. Is that right?',
  ),
  'stock.markFirstPrice': L10nText(
    uz: "Avvalgi narxi yo'q, miqdorini bir ko'ring",
    ru: 'Прежней цены нет, взгляните на количество',
    en: 'No earlier price, have a look at the quantity',
  ),
  'stock.markRepeated': L10nText(
    uz: 'Oldingi rasmda ham bor, ikki marta kirmasin',
    ru: 'Есть и на предыдущем фото, не введите дважды',
    en: 'Also on the photo before, do not enter it twice',
  ),
  'stock.markPackDiffers': L10nText(
    uz: 'Avval {pack} {each} edi, narxiga qarab {other}',
    ru: 'Раньше {pack} = {each}, по цене {other}',
    en: '{pack} was {each} before, by the price {other}',
  ),
  'stock.markPackUsual': L10nText(
    uz: "Avval {pack} {each} edi, narxi to'g'ri kelmayapti",
    ru: 'Раньше {pack} = {each}, цена с этим не сходится',
    en: '{pack} was {each} before, the price does not fit',
  ),
  'stock.markUnsure': L10nText(
    uz: "Aniq o'qilmadi, bir ko'ring",
    ru: 'Прочитано нечётко, взгляните',
    en: 'Not read clearly, have a look',
  ),

  'stock.askQuantity': L10nText(
    uz: 'Qancha keldi?',
    ru: 'Сколько пришло?',
    en: 'How much came?',
  ),
  'stock.askKg': L10nText(
    uz: '{pack} necha kilo?',
    ru: '{pack}: сколько килограммов?',
    en: '{pack}: how many kilos?',
  ),
  'stock.askL': L10nText(
    uz: '{pack} necha litr?',
    ru: '{pack}: сколько литров?',
    en: '{pack}: how many litres?',
  ),
  'stock.askPiece': L10nText(
    uz: '{pack}da necha dona?',
    ru: '{pack}: сколько штук?',
    en: '{pack}: how many pieces?',
  ),
  'stock.askGram': L10nText(
    uz: '{pack} necha gramm?',
    ru: '{pack}: сколько граммов?',
    en: '{pack}: how many grams?',
  ),
  'stock.unit': L10nText(uz: "O'lchovi", ru: 'Единица', en: 'Unit'),
  'stock.uKg': L10nText(uz: 'kg', ru: 'кг', en: 'kg'),
  'stock.uL': L10nText(uz: 'l', ru: 'л', en: 'l'),
  'stock.uPiece': L10nText(uz: 'dona', ru: 'шт', en: 'pcs'),
  'stock.uBunch': L10nText(uz: "bog'lam", ru: 'пучок', en: 'bunch'),
  'stock.oneSack': L10nText(uz: '1 qop', ru: '1 мешок', en: '1 sack'),
  'stock.oneBox': L10nText(uz: '1 quti', ru: '1 коробка', en: '1 box'),
  'stock.onePack': L10nText(uz: '1 upakovka', ru: '1 упаковка', en: '1 pack'),
  'stock.oneBottle': L10nText(
    uz: '1 idish',
    ru: '1 ёмкость',
    en: '1 container',
  ),
  'stock.oneBunch': L10nText(uz: "1 bog'lam", ru: '1 пучок', en: '1 bunch'),
  'stock.onePiece': L10nText(uz: '1 dona', ru: '1 шт', en: '1 piece'),
  'stock.oneKg': L10nText(uz: '1 kilo', ru: '1 килограмм', en: '1 kilogram'),
  'stock.oneL': L10nText(uz: '1 litr', ru: '1 литр', en: '1 litre'),

  'stock.other': L10nText(uz: 'Boshqa', ru: 'Другое', en: 'Other'),
  'stock.edit': L10nText(
    uz: 'Qatorni tuzatish',
    ru: 'Исправить строку',
    en: 'Correct the line',
  ),
  'stock.ingredient': L10nText(uz: 'Masalliq', ru: 'Продукт', en: 'Ingredient'),
  'stock.ingredientNeeded': L10nText(
    uz: 'Masalliq nomini yozing',
    ru: 'Напишите название продукта',
    en: 'Write the name of the ingredient',
  ),
  'stock.ingredientChoose': L10nText(
    uz: "Ro'yxatdan tanlang yoki yangi masalliq qilib qo'shing",
    ru: 'Выберите из списка или добавьте как новый продукт',
    en: 'Choose from the list or add it as a new ingredient',
  ),
  'stock.ingredientNew': L10nText(
    uz: 'Yangi masalliq: {name}',
    ru: 'Новый продукт: {name}',
    en: 'New ingredient: {name}',
  ),
  'stock.quantity': L10nText(uz: 'Miqdori', ru: 'Количество', en: 'Quantity'),
  'stock.quantityNeeded': L10nText(
    uz: 'Miqdorini yozing',
    ru: 'Напишите количество',
    en: 'Write the quantity',
  ),
  'stock.amount': L10nText(
    uz: "Summasi, so'm",
    ru: 'Сумма, сум',
    en: "Sum, so'm",
  ),
  'stock.skip': L10nText(
    uz: 'Bu qatorni kiritmaslik',
    ru: 'Не вводить эту строку',
    en: 'Do not enter this line',
  ),
  'stock.skipped': L10nText(
    uz: 'Kiritilmaydi',
    ru: 'Не вводится',
    en: 'Not entered',
  ),
  'stock.otherQuantity': L10nText(
    uz: "{name}: miqdori ekrandagidan boshqacha chiqdi. Ro'yxat yangilandi, shu qatorni yana bir ko'rib chiqing.",
    ru: '{name}: количество получилось не таким, как на экране. Список обновлён, просмотрите эту строку ещё раз.',
    en: '{name}: the quantity came out different from the one on the screen. The list is up to date now, look at this line once more.',
  ),
  'stock.inStock': L10nText(
    uz: 'Omborga {quantity} kiradi',
    ru: 'На склад поступит {quantity}',
    en: '{quantity} goes into stock',
  ),
  'stock.takeIn': L10nText(uz: 'Kiritish', ru: 'Ввести', en: 'Enter'),
  'stock.outReturn': L10nText(
    uz: "Qog'ozda qaytarilgan deb yozilgan",
    ru: 'На бумаге указан возврат',
    en: 'The paper says it went back',
  ),
  'stock.outNothing': L10nText(
    uz: "Qog'ozga ko'ra kelmagan",
    ru: 'По бумаге не пришло',
    en: 'By the paper none of it came',
  ),
  'stock.outFree': L10nText(
    uz: "Qog'ozda narxi 0",
    ru: 'На бумаге цена 0',
    en: 'The price on the paper is 0',
  ),
  'stock.free': L10nText(
    uz: 'Tekin kelgan deb kiritiladi',
    ru: 'Запишется как полученное бесплатно',
    en: 'Entered as received for free',
  ),
  'stock.linesCut': L10nText(
    uz: "Qog'ozda yana {n} ta qator bor, ular sig'madi. Qolganini alohida rasmga oling yoki Hamkor panelida kiriting.",
    ru: 'На бумаге есть ещё строки ({n}), они не поместились. Сфотографируйте их отдельно или введите в панели партнёра.',
    en: 'The paper has more lines ({n}) that did not fit. Take a separate photo of them or enter them in the partner panel.',
  ),

  'stock.total': L10nText(uz: 'Jami', ru: 'Итого', en: 'Total'),
  'stock.paperSame': L10nText(
    uz: "Qog'ozdagi jami bilan bir xil.",
    ru: 'Совпадает с итогом на бумаге.',
    en: 'The same as the total on the paper.',
  ),
  'stock.paperTotal': L10nText(
    uz: "Qog'ozda {sum}.",
    ru: 'На бумаге {sum}.',
    en: 'The paper says {sum}.',
  ),
  'stock.diffLess': L10nText(
    uz: '{name} {quantity} kam kelgan',
    ru: '{name}: пришло на {quantity} меньше',
    en: '{name}: {quantity} less came',
  ),
  'stock.diffMore': L10nText(
    uz: "{name} {quantity} ko'p kelgan",
    ru: '{name}: пришло на {quantity} больше',
    en: '{name}: {quantity} more came',
  ),
  'stock.diffSkipped': L10nText(
    uz: '{name} kiritilmaydi',
    ru: '{name}: не вводится',
    en: '{name}: not entered',
  ),
  'stock.diffAmount': L10nText(
    uz: "{name} summasi o'zgartirilgan",
    ru: '{name}: сумма изменена',
    en: '{name}: the sum was changed',
  ),
  'stock.diffPlain': L10nText(
    uz: 'Farqi {sum}',
    ru: 'Разница {sum}',
    en: 'Difference {sum}',
  ),
  'stock.left': L10nText(
    uz: 'Yana {n} ta joy qoldi',
    ru: 'Осталось заполнить: {n}',
    en: 'Places left: {n}',
  ),
  'stock.enter': L10nText(
    uz: 'Omborga kirim qilish',
    ru: 'Принять на склад',
    en: 'Take into stock',
  ),
  'stock.nothing': L10nText(uz: 'Yakunlash', ru: 'Завершить', en: 'Finish'),
  'stock.jump': L10nText(
    uz: "Narxi keskin o'zgargan qatorlar sariq bo'ldi. To'g'ri bo'lsa, tugmani yana bosing.",
    ru: 'Строки, где цена резко изменилась, стали жёлтыми. Если всё верно, нажмите кнопку ещё раз.',
    en: 'Lines whose price changed sharply turned yellow. If they are right, press the button again.',
  ),
  'stock.answerLost': L10nText(
    uz: 'Javob kelmadi. Internetni tekshirib, tugmani yana bosing: kirim ikki marta yozilmaydi.',
    ru: 'Ответ не пришёл. Проверьте интернет и нажмите ещё раз: приход не запишется дважды.',
    en: 'No answer came. Check the internet and press again: the stock-in is not written twice.',
  ),
  'stock.answerBroken': L10nText(
    uz: 'Server javob bermadi. Tugmani yana bosing: kirim ikki marta yozilmaydi.',
    ru: 'Сервер не ответил. Нажмите ещё раз: приход не запишется дважды.',
    en: 'The server did not answer. Press again: the stock-in is not written twice.',
  ),
  'stock.tooManyLines': L10nText(
    uz: "Bir kirimda ko'pi bilan {n} ta qator bo'ladi. Ortiqchasini kiritmaslikka o'tkazing.",
    ru: 'В одном приходе не больше {n} строк. Отметьте лишние, чтобы их не вводить.',
    en: 'One stock-in has at most {n} lines. Mark the ones you do not need as not entered.',
  ),
  'stock.discardText': L10nText(
    uz: "O'qilgan qatorlar va tuzatishlaringiz o'chadi. Omborga hech narsa kirmaydi.",
    ru: 'Прочитанные строки и ваши исправления удалятся. На склад ничего не поступит.',
    en: 'The lines that were read and your corrections are deleted. Nothing goes into stock.',
  ),
  'stock.appliedTitle': L10nText(
    uz: 'Bu kirim allaqachon omborga yozilgan',
    ru: 'Этот приход уже записан на склад',
    en: 'This stock-in is written down already',
  ),
  'stock.appliedText': L10nText(
    uz: "Qayta kiritish kerak emas. Uni Ombor bo'limida ko'rasiz.",
    ru: 'Вводить ещё раз не нужно. Он есть в разделе «Склад».',
    en: 'There is no need to enter it again. You will find it in the Stock section.',
  ),
  'stock.appliedOther': L10nText(
    uz: "Lekin omborga yozilgan raqamlar sizning ro'yxatingizdagidan farq qiladi. Ombor bo'limida tekshiring: noto'g'ri bo'lsa, Hamkor panelida bekor qilib, qaytadan kiriting.",
    ru: 'Но на склад записаны другие числа, не те, что в вашем списке. Проверьте в разделе «Склад»: если они неверны, отмените приход в панели партнёра и введите заново.',
    en: 'But the numbers written down are not those of your list. Check them in the Stock section: if they are wrong, void it in the partner panel and enter it again.',
  ),

  'stock.photo.lineReading': L10nText(
    uz: "Rasmlar o'qilmoqda",
    ru: 'Фото читаются',
    en: 'The photos are being read',
  ),
  'stock.photo.lineFailed': L10nText(
    uz: "Rasmni o'qib bo'lmadi",
    ru: 'Фото не удалось прочитать',
    en: 'A photo could not be read',
  ),
  'stock.photo.morePhoto': L10nText(
    uz: 'Yana rasm',
    ru: 'Ещё фото',
    en: 'Another photo',
  ),
  'stock.photo.photoN': L10nText(
    uz: '{n}-rasm',
    ru: 'Фото {n}',
    en: 'Photo {n}',
  ),
  'stock.photo.removePhoto': L10nText(
    uz: '{n}-rasmni olib tashlash',
    ru: 'Убрать фото {n}',
    en: 'Remove photo {n}',
  ),
  'stock.photo.photoSmall': L10nText(
    uz: "Rasm kichik. Yozuvlari yaxshi o'qilmasligi mumkin.",
    ru: 'Фото маленькое. Надписи могут прочитаться плохо.',
    en: 'The photo is small. Its words may be hard to read.',
  ),
  'stock.photo.fileBad': L10nText(
    uz: '{name} ochilmadi. Uni qayta rasmga oling yoki boshqasini tanlang.',
    ru: 'Не удалось открыть {name}. Сфотографируйте заново или выберите другое фото.',
    en: '{name} could not be opened. Take the photo again or choose another one.',
  ),
  'stock.photo.tooMany': L10nText(
    uz: "Bir martada ko'pi bilan {n} ta rasm o'qiladi. Qolganlari olinmadi.",
    ru: 'За один раз читается не больше {n} фото. Остальные не добавлены.',
    en: 'At most {n} photos are read at a time. The others were not added.',
  ),
  'stock.photo.preparing': L10nText(
    uz: 'Rasm tayyorlanmoqda',
    ru: 'Фото готовится',
    en: 'Preparing the photo',
  ),
  'stock.photo.read': L10nText(
    uz: "O'qishni boshlash",
    ru: 'Начать чтение',
    en: 'Start reading',
  ),
  'stock.photo.otherTitle': L10nText(
    uz: 'Tekshirilmagan rasmlar bor',
    ru: 'Есть непроверенные фото',
    en: 'There are photos nobody has checked',
  ),
  'stock.photo.otherOpen': L10nText(
    uz: "Oldingilarini ko'rish",
    ru: 'Открыть прежние',
    en: 'Open the earlier ones',
  ),
  'stock.photo.otherNew': L10nText(
    uz: 'Yangilarini boshlash',
    ru: 'Начать новые',
    en: 'Start the new ones',
  ),
  'stock.photo.photoReading': L10nText(
    uz: "O'qilmoqda",
    ru: 'Читается',
    en: 'Being read',
  ),
  'stock.photo.readingLost': L10nText(
    uz: "Internet yo'q. Rasmlar baribir o'qilyapti, ulanish tiklansa, natija shu yerda ko'rinadi.",
    ru: 'Нет интернета. Фото всё равно читаются, результат появится здесь, когда связь вернётся.',
    en: 'No internet. The photos are still being read; the result appears here once you are connected.',
  ),

  'stock.photo.failedTitle': L10nText(
    uz: "{n}-rasmni o'qib bo'lmadi",
    ru: 'Фото {n} не удалось прочитать',
    en: 'Photo {n} could not be read',
  ),
  'stock.photo.failedTitleMany': L10nText(
    uz: "{first} va {last}-rasmlarni o'qib bo'lmadi",
    ru: 'Фото {first} и {last} не удалось прочитать',
    en: 'Photos {first} and {last} could not be read',
  ),
  'stock.photo.photoNth': L10nText(uz: '{n}-', ru: '{n}', en: '{n}'),
  'stock.photo.failedUnavailable': L10nText(
    uz: "O'qish xizmati javob bermadi. Rasmni qayta olish shart emas.",
    ru: 'Сервис чтения не ответил. Фотографировать заново не нужно.',
    en: 'The reading service did not answer. You do not have to take the photo again.',
  ),
  'stock.photo.failedHint': L10nText(
    uz: "Yorug'roq joyda, telefonni qimirlatmasdan oling.",
    ru: 'Снимайте там, где светлее, и не двигайте телефон.',
    en: 'Take it where there is more light and hold the phone still.',
  ),
  'stock.photo.retake': L10nText(
    uz: 'Qayta rasmga olish',
    ru: 'Сфотографировать заново',
    en: 'Take the photo again',
  ),
  'stock.photo.readAgain': L10nText(
    uz: "Qayta o'qish",
    ru: 'Прочитать ещё раз',
    en: 'Read it again',
  ),
  'stock.photo.goOnWith': L10nText(
    uz: '{n}-rasm bilan davom etish',
    ru: 'Продолжить с фото {n}',
    en: 'Go on with photo {n}',
  ),
  'stock.photo.goOnRest': L10nText(
    uz: "O'qilgan rasmlar bilan davom etish",
    ru: 'Продолжить с прочитанными фото',
    en: 'Go on with the photos that were read',
  ),
  'stock.photo.otherPhotos': L10nText(
    uz: 'Boshqa rasmlarni tanlash',
    ru: 'Выбрать другие фото',
    en: 'Choose other photos',
  ),
  'stock.photo.save': L10nText(uz: 'Saqlash', ru: 'Сохранить', en: 'Save'),
  'stock.photo.bringBack': L10nText(
    uz: 'Qaytarish',
    ru: 'Вернуть',
    en: 'Bring back',
  ),
  'stock.photo.bringBackName': L10nText(
    uz: '{name}: qaytarish',
    ru: '{name}: вернуть',
    en: '{name}: bring back',
  ),
  'stock.photo.photosFailed': L10nText(
    uz: 'Rasmlar yuklanmadi',
    ru: 'Фото не загрузились',
    en: 'The photos did not load',
  ),
  'stock.photo.listChanged': L10nText(
    uz: "Rasm qayta o'qilgan, ro'yxat yangilandi. Uni yana bir ko'rib chiqing.",
    ru: 'Фото прочитали заново, список обновился. Просмотрите его ещё раз.',
    en: 'A photo was read again and the list is new. Look through it once more.',
  ),
  'stock.photo.photosRetry': L10nText(
    uz: "Ro'yxat bilan ishlayverishingiz mumkin.",
    ru: 'Со списком можно работать и без них.',
    en: 'You can go on with the list without them.',
  ),
  'stock.photo.discard': L10nText(
    uz: 'Bu rasmlardan voz kechish',
    ru: 'Отказаться от этих фото',
    en: 'Drop these photos',
  ),
  'stock.photo.discardTitle': L10nText(
    uz: 'Rasmlardan voz kechasizmi?',
    ru: 'Отказаться от фото?',
    en: 'Drop the photos?',
  ),
  'stock.photo.discardYes': L10nText(
    uz: 'Voz kechish',
    ru: 'Отказаться',
    en: 'Drop them',
  ),
  'stock.photo.discardNo': L10nText(
    uz: "Yo'q, qolsin",
    ru: 'Нет, оставить',
    en: 'No, keep them',
  ),
  'stock.photo.cancel': L10nText(
    uz: 'Bekor qilish',
    ru: 'Отмена',
    en: 'Cancel',
  ),
  'stock.photo.goneTitle': L10nText(
    uz: 'Bu rasmlar endi ochiq emas',
    ru: 'Эти фото больше не открыты',
    en: 'These photos are no longer open',
  ),
  'stock.photo.goneText': L10nText(
    uz: "Kimdir ulardan voz kechgan yoki yangi rasmlar qo'shgan.",
    ru: 'Кто-то отказался от них или добавил новые.',
    en: 'Somebody dropped them or added new ones.',
  ),
  'stock.photo.startOver': L10nText(
    uz: 'Yangi rasm tanlash',
    ru: 'Выбрать новые фото',
    en: 'Choose new photos',
  ),

  'stock.receipt.formBranch': L10nText(
    uz: 'Filial: {name}',
    ru: 'Филиал: {name}',
    en: 'Branch: {name}',
  ),
  'stock.receipt.uG': L10nText(uz: 'g', ru: 'г', en: 'g'),
  'stock.receipt.uKg': L10nText(uz: 'kg', ru: 'кг', en: 'kg'),
  'stock.receipt.uMl': L10nText(uz: 'ml', ru: 'мл', en: 'ml'),
  'stock.receipt.uL': L10nText(uz: 'l', ru: 'л', en: 'l'),
  'stock.receipt.uPiece': L10nText(uz: 'dona', ru: 'шт', en: 'pcs'),
  'stock.receipt.listEmpty': L10nText(
    uz: "Hali kirim yo'q",
    ru: 'Приходов пока нет',
    en: 'No stock-ins yet',
  ),
  'stock.receipt.fromExpense': L10nText(
    uz: 'Bozorlikdan',
    ru: 'Из закупа',
    en: 'From an expense',
  ),
  'stock.receipt.more': L10nText(
    uz: "Yana ko'rsatish",
    ru: 'Показать ещё',
    en: 'Show more',
  ),
  'stock.receipt.voided': L10nText(
    uz: 'Bekor qilingan',
    ru: 'Отменён',
    en: 'Voided',
  ),
};
