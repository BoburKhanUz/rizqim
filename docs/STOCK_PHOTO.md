# Omborga kirimni qog'oz rasmidan kiritish

Odam nakladnoyni yoki bozordan yozib kelingan ro'yxatni rasmga oladi, tizim undan masalliqlar ro'yxatini tuzadi, odam uni ko'rib
chiqib «Omborga kirim qilish»ni bosadi. Rasmni Claude API o'qiydi. **Oxirgi bosishgacha omborga hech narsa tushmaydi.** Sukut
bo'yicha o'chiq.

Rasmning hayoti (yuborish, navbat, qayta olish, almashtirish, 30 kunda o'chish, maxfiylik), AI kaliti va nosozliklar jadvali menyudagi
bilan **bir xil**: [MENU_PHOTO.md](MENU_PHOTO.md). Bu yerda faqat farqi. Kirimning o'zi: [STOCK.md](STOCK.md), 6-bo'lim.

Kod: `backend/app/Domain/StockPhoto`, umumiy qismi `backend/app/Domain/PhotoImport`; `App\Jobs\ReadStockPhoto`,
`StockImportController`; sozlamalar `backend/config/stock.php` → `photo`.

## 1. Qanday ishlaydi

1. `POST /owner/stock/imports`: **bitta** qog'ozning 1–4 ta rasmi, bitta filialga. Filialda har odamning bittadan ochiq
   ro'yxati bo'ladi: yangisini boshlasa faqat o'ziniki bekor bo'ladi, hamkasbiniki turaveradi.
2. O'quvchi qog'ozda **yozilganini ko'chiradi, hech narsa hisoblamaydi**: nom, soni, birligi, o'rami, narxi, summasi, qo'lda
   tuzatilgani. Bazada faqat shu turadi (`stock_import_photos.paper`).
3. Qatorlar har so'rovda yangidan hisoblanadi (`Printed\Sheet`, `LineNumbers`): o'sha paytdagi masalliqlar, narxlar va **qarayotgan
   odamning huquqi** bo'yicha. Nimadir taxmin qilingan bo'lsa qator sariq (`marks`), tizim topa olmagan bitta narsa so'raladi (`ask`).

   | `marks` | Ma'nosi |
   |---|---|
   | `corrected` | son qo'lda o'zgartirilgan: yangisi olingan, ikkalasi `options` da |
   | `pack_from_price` | qop yoki quti og'irligi oxirgi narxdan topilgan |
   | `pack_differs` | eslab qolingan og'irlik oxirgi narxga to'g'ri kelmaydi: ikkalasi `options` da |
   | `sum` | soni × narxi qog'ozdagi summaga teng emas: qog'ozdagi summa olingan |
   | `price` | narxi oldingisidan 3 baravardan ko'p farq qiladi |
   | `first_price` | bu masalliqning birinchi narxi, miqdorini esa tizim topgan |
   | `unsure` | masalliq, raqam, birlik yoki uchta nol aniq emas, yoki miqdor yozuvining bir qismi tushunilmagan |
   | `repeated` | ketma-ket ikki rasmning chetida bir xil qatorlar: qog'ozning bir joyi ikki marta olingan bo'lishi mumkin |

   **Miqdor qoidasi:** son faqat yozuvning **hammasi** tushunilganda belgisiz olinadi («2 kg 500 gr», «25 кг x 2», «2 yarim»). Biror
   narsa ortib qolsa qator sariq bo'ladi yoki miqdor so'raladi. Qoida bitta joyda: `Printed\PrintedQuantity`.
   Ikki xil o'qiladigani ham sariq: «Кола 0,5л х12» yonida 24 dona, nomida 25 kg, ustunida 50 kg, birligi yo'q son va eslab qolingan qop.
   «1,4-1,6 кг», «200/300 г», «до 1,5 кг» og'irlik emas: ikki son orasida yoki son oldida qanday notanish belgi tursa ham, qancha kelgani
   so'raladi. Uch xonali kasr yoki bir grammdan kam gramm (ml) har doim sariq. «250 гр» yonidagi narx 1 kg niki deb olinadi: buni oxirgi
   narx tasdiqlamasa, ikkala summa ko'rsatiladi. Birligi yo'q son faqat oxirgi narx tasdiqlasa kilogramm deb qabul qilinadi. Oddiy qog'oz esa oq qolishi shart (`QuietPaperTest`).

   Ba'zi qatorlar kirimga o'zi qo'shilmaydi (`leave_out`): `return` — qaytarilgan (minus yoki «Возврат»), `nothing` — soni 0, kelmagan,
   `free` — narxi 0. Bepul kelgan narsa faqat odam shuni belgilaganda (`free: true`) kiritiladi.

4. Masalliq qaysi: shu restoran o'tgan safar aytgani → nomi bir xil (arxivdagisi qaytadi) → o'quvchi ro'yxatimizdan tanlagani → yangi.
   Qop og'irligi: qog'ozda yozilgani → eslab qolingani → oxirgi narx bo'yicha odatdagi o'lchov (12% ichida) → so'raladi.
   Eslab qolingani faqat **o'sha o'ram** uchun (yashik 20 kg bo'lsa, bu «upak» haqida hech narsa demaydi). Faqat qog'ozda yozilgani va
   odam tasdiqlagani eslab qolinadi, narxdan qilingan taxmin emas.
5. `POST …/apply`: bitta tranzaksiya, ombor daftarining qulfi ostida. Yangi masalliqlar qo'shiladi (faqat nom va birlik), kirim
   `StockReceipts::create` orqali yoziladi, bosma nomlar eslab qolinadi (`stock_paper_names`). Bittasi yozilmasa hech biri yozilmaydi.
   Ekran har qatorda odam ko'rgan miqdorni ham yuboradi (`stock_quantity`, masalliqning o'z birligida): serverniki undan 0,5% dan ko'p
   farq qilsa 422, hech narsa yozilmaydi.
   Ikki odam birga bossa ham kirim bitta: ikkinchisi birinchisining natijasini `already: true` bilan oladi.
   Bitta qog'ozni ikki kishi alohida rasmga olgan bo'lsa, keyin bosgani bir marta to'xtatiladi: 409 `same_paper`, qaysi kirim ekani
   `data.same_as` da. Uning `uuid` sini `seen_same_as` da yuborsa, yozilaveradi. Qog'oz raqami va sanasi yoki aynan bir rasm
   bo'yicha taniladi (sanasi boshqa yoki o'qilmagan bo'lsa, summasi ham teng bo'lishi kerak). Ikkisidan birida raqam bo'lmasa, shu filialda oxirgi
   24 soatda rasmdan qilingan kirim bilan solishtiriladi: summasi va qatorlar soni teng yoki qatorlarning yarmidan ko'pi bir xil.

Claude API'ga faqat **rasm va masalliq nomlari** ketadi (1500 tagacha; tayyorlanadiganlari va arxivdagilari ketmaydi). Narx va
miqdorlar yuborilmaydi (qog'ozning o'zida yozilgani bundan mustasno).

## 2. Yoqish va o'chirish

AI kaliti va modeli bitta, menyudagi bilan umumiy (`AI_API_KEY`, `AI_MODEL`). Ustiga:

| O'zgaruvchi | Standart | Ma'nosi |
|---|---|---|
| `STOCK_PHOTO_ENABLED` | `0` | umumiy kalit |
| `STOCK_PHOTO_EFFORT` | `medium` | o'qish chuqurligi; kattasi sekinroq va qimmatroq |
| `STOCK_PHOTO_STORE_PER_DAY` | 10 | bitta restoran bir kunda necha marta boshlay oladi |
| `STOCK_PHOTO_PLATFORM_PER_DAY` | 100 | hamma restoran birga |

So'ng `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`. Bitta haqiqiy qog'oz bilan
sinash (bitta o'qish puli ketadi, hech narsa saqlanmaydi):

```bash
docker compose cp qogoz.jpg queue-photos:/tmp/qogoz.jpg
docker compose exec -u www-data queue-photos php artisan stock-photo:check /tmp/qogoz.jpg
```

Keyin restoranga **Funksiyalar** da `stock_photo`. O'chirish: `STOCK_PHOTO_ENABLED=0` yoki restoranning bayrog'i; yozilgan kirimlar
qoladi, navbatda turgan rasm hech qayerga yuborilmaydi.

## 3. Kim ishlata oladi va nimani ko'radi

- `stock.manage` ruxsati bor odam, kirimdagi filial qoidalari bilan. Filialga biriktirilgan odamga boshqa filialning ro'yxati 404.
- Tannarx huquqi yo'q odam faqat **o'zi boshlagan** ro'yxatni ko'radi (omborga kiritilgandan keyin ham), boshqanikiga 404. Huquqi
  bor odam hamkasbinikini ham ochib kirim qila oladi, lekin bekor qila olmaydi: 403 `stock_import_not_yours`
  (uni boshlagan odam endi bu yerda ishlamasa, bekor qila oladi).
- **Qog'ozning o'zidagi** narx va summani rasmga olgan odam ko'radi. Oldingi narx (`last_price`) faqat tannarx huquqi borga. Huquqi
  yo'q odamga qop og'irligi va narx farqi faqat **o'zlari** kiritgan kirimlardan hisoblanadi: egasi qo'ygan narx taxminning o'zidan
  ham bilinmasin.
- **Yangi masalliq qo'shish** odatda alohida ruxsat. Bu yerda `stock.manage` yetadi, faqat nom va birlik bilan; kim nima
  qo'shgani jurnalda (`stock_import.applied`, `meta.new_ingredients`).
- Obunasi cheklangan restoranda **yangi rasm o'qilmaydi**: 403 `subscription_locked`, menyudagi kabi. O'qib bo'lingan ro'yxatni omborga
  kiritish va qo'lda kirim qilish ochiq qoladi.

## 4. Chegaralar

- Bitta kiritishda 4 tagacha rasm, qayta olinganlari bilan 12 ta o'qish. Kunlik chegaradan oshsa 429 `stock_photo_limit`. Bir odam bir
  daqiqada 10 martagacha rasm yuboradi (oddiy 429).
- Bitta rasmdan 100 tagacha qator, bitta kirimda ham 100 tagacha (qo'lda kiritish oynasida avvalgidek 50). Rasmda ko'p bo'lsa,
  olinmagan qatorlar soni `lines_cut` da aytiladi.
- Bitta rasm bir kiritishga ikki marta qo'shilmaydi (422). Qog'ozning sanasi 400 kundan eski yoki ertadan keyin bo'lsa olinmaydi.
- Rasm qayta olinsa qatorlarining kaliti (`key`) ham yangi: eski sahifadan yuborilgan ro'yxat 422 oladi va hech narsa yozilmaydi.
- Rasmlar 30 kunda o'chadi: `stock-photo:sweep`, har kuni 03:55 (Toshkent). Filial o'chirilsa kirim bo'lmagan ro'yxatlari ham ketadi.
- **Navbat menyu bilan bitta** (`photos`, ishchisi `queue-photos`), rasmlar birin-ketin o'qiladi. Kirim esa kuniga bir necha marta va
  odam kutib turganda kiritiladi: sakkiz rasmli menyu undan oldin tursa, kirim ikkita ishchi bilan ham bir necha daqiqa kutadi.
  Ko'p restoranga yoqilganda kerak bo'lsa ishchini oshiring: ildizdagi `.env` da `QUEUE_PHOTOS_WORKERS` (standart 2).
  Kutayotgan rasmdan faqat navbat to'xtaganda voz kechiladi: 10 daqiqa davomida platformada bironta rasm (menyuniki ham, kirimniki
  ham) boshlanmasa, yoki rasmning o'zi 60 daqiqa kutsa.

## 5. Sarf

`stock_import_photos.usage` va jurnaldagi `Stock photo read` / `Stock photo not read`. Hisoblash so'rovi menyudagi bilan bir xil, jadval
nomi `stock_import_photos`.

## 6. Dasturchilar uchun

- Hamma son `Printed\` dagi toza sinflarda, har qoidaning sinovi `tests/Unit/StockPhoto` da (miqdor yozuvlari jadvali: `PrintedQuantityTest`). Yangi yozilish turi
  chiqsa avval o'sha yerga qator qo'shiladi.
- Boshqa xizmatga o'tish: `Reader\StockReader` ning yangi sinfi; javob shakli `ClaudeStockReader::schema()`, uni `Printed\Paper` tekshiradi.
- Mahalliy sinov va e2e: `STOCK_PHOTO_ENABLED=1`, `STOCK_PHOTO_READER=fake` (production'da ishlamaydi): tik rasm — № 418 nakladnoy (7 qator),
  yotiq rasm — bozor ro'yxati (5 qator, ko'katning miqdori yozilmagan), eni 300 px dan tor rasm — o'qilmaydi.

## 7. Telefondagi ilova

Hamkor ilovasidagi «Ombor» bo'limi (`partner/mobile/lib/src/features/stock`) shu API bilan ishlaydi, qoidalari va so'zlari paneldagi
bilan bir xil (faqat paneldagi «Kirim» sahifasi, bekor qilish va qo'lda kiritish haqidagi gaplari boshqa; hali kirimga aylanmagan
qog'ozning qatori faqat ilovada bor).
Bo'lim faqat `stock.manage` huquqi bor odamga va `GET /features` da `stock_photo` yoqiq restoranda ko'rinadi.

- **Ruxsat so'ralmaydi.** Rasmni telefonning o'z kamera ilovasi oladi, galereyadan tizimning rasm tanlash oynasi beradi
  (`image_picker_android`): `CAMERA`, xotira va media ruxsatlari manifestda yo'q va qo'shilmasin: `CAMERA` e'lon qilinsa, Android uni
  so'rashga majbur qiladi. Play'dagi Data safety shaklida «Photos» bor ([PLAY_CONSOLE.md](PLAY_CONSOLE.md), 5-bo'lim).
- Rasm yuborilishidan oldin telefonda kichraytiriladi, GPS va boshqa belgilari olib tashlanadi (paneldagi o'lchamlar).
- **Telefonda nima qoladi:** yuborilmagan rasmlar va ro'yxatga kiritilgan tuzatishlar faqat ilovaning yopiq papkasida, ilova yopilib
  qolsa ham davom etish uchun.
- **Bir filialda bir vaqtda bitta qog'oz.** Server ham bir odamga bir filialda bitta ochiq kirim beradi. Kirimga aylanmagan qog'oz
  (rasmlari tanlanyapti, yo'lda yoki o'tmagan) sahifadan chiqilsa ham, ilova yopilsa ham 15 daqiqa saqlanadi. «Ombor» da rasmga olish
  tugmalari o'rnida uning qatori turadi: «Rasmlar yuborilmoqda», «Rasmlar yuborilmadi» yoki «yetib borgani noma'lum». Bosilsa
  rasmlari ochiladi; yo'lda bo'lmasa, voz kechish mumkin. «Hamma filiallar» da filial qatorida shu so'z yoziladi.
- Javobi yo'qolgan rasmlar o'sha kalit bilan qayta ketadi. Kirimi shu orada boshqa joyda bekor qilingan bo'lsa, rasmlar yangi kalit
  bilan yuboriladi. Ularning kirimi ochiq yoki omborga kirgan bo'lsa, qator yo'qoladi.
- Rasmlar yetib borishi, tashlanishi yoki 15 daqiqa o'tishi bilan, ular va tuzatishlar hisobdan chiqilganda yoki ustiga boshqa odam
  kirganda o'chadi. Bayroq yoki huquq olinsa, rasmlar o'chadi. Ilova yopiq turganda muddati o'tganlari keyingi ochilishda, server
  javob berishi bilan o'chadi.

**Haqiqiy telefonda qo'lda tekshiriladi** (sinovlar buni ko'rmaydi), Samsung va Xiaomi'da:

1. «Rasmga olish»: kamera darhol ochiladi, rasm olingach sahifada tik turadi; telefon galereyasida nusxasi qolmaydi.
2. «Galereyadan tanlash»: ruxsat so'ralmaydi; Telegram'dan saqlangan rasm va HEIC ochiladi.
3. Telefonning rasm tanlash oynasi o'chirib qo'yilsa: «Ilovani yopib, qaytadan oching» deb aytiladi, yoqib ilova qayta ochilgach ishlaydi.
4. Kamera ochiq turganda ilova o'ldirilsa (Developer options → «Don't keep activities»), qaytganda rasm joyida.
   Xuddi shu sekin aloqada, rasmlar yuborilayotganda: qaytganda «Ombor» da qatori turadi, qayta yuborilsa kirim bitta.
5. Kamera ochiqligida va ro'yxat tekshirilayotganda buyurtma keladi: signal chaladi, javob berilgach yozilgan sonlar turibdi.
6. Sonlar klaviaturasida vergul bor, «Omborga kirim qilish» klaviatura ustida turadi.
7. Ro'yxat to'ldirilayotganda ilova yopib ochiladi: yozilganlari turibdi. Aloqa o'chirilib «Omborga kirim qilish» bosiladi, yoqilib yana
   bosiladi: kirim bitta.
