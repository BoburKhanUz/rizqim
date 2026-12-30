# Kuryer ilovasi: qisqa yo'l-yo'riq

Dasturchi va jamoa uchun. Yoqish, kundalik ish, o'chirish — [OPERATIONS.md](OPERATIONS.md), 49. Yo'llar — [API.md](API.md),
"Kuryer ilovasi". Qarorlar va sabablari — [PHASE7_PLAN.md](PHASE7_PLAN.md). Yig'ish — [courier/README.md](../courier/README.md).
Telefon sinovi — [COURIER_FIELD_TEST.md](COURIER_FIELD_TEST.md).

## Qismlar

| Qism | Joy |
|---|---|
| Server | `backend/app/Domain/Courier`, yo'llar `routes/api_courier.php` (kuryer), `routes/api_dispatch.php` (xodim) |
| Ilova | `courier/`; ma'lumot qatlami `courier/packages/courier_data` (Flutter'siz) |
| Xodim ekranlari | `partner/web` «Kuryerlar», Mini App `StaffOrderDetail` va `CourierDashboard`; umumiy kod `packages/ts/staff` |
| Shartnoma | `packages/api-spec/fixtures/courier/*.json`: server testlari ham, ilovaning soxta serveri ham shundan o'qiydi |

## Yodda tutiladigan qoidalar

- **Buyurtma birinchi.** `deliveries` qatori `OrderStatusService` ga ergashadi, o'zi buyurtmani haydamaydi. Mini App, kassa va
  Telegram'dan qilingan o'zgarish ham shu yo'ldan o'tadi.
- **Ilova har bosilgan ishni avval telefonga yozadi**, keyin `POST /courier/sync` ga yuboradi. Har yozuv o'z `op_id` si bilan bir marta qo'llanadi.
- **Jurnal kuryerga bog'liq.** Kirish vaqti tugasa (401) mijoz ma'lumoti o'chadi, yuborilmagan yozuvlar qoladi va faqat o'sha kuryer
  qayta kirganda ketadi.
- **Jonli kanal faqat "qayta o'qi" deydi.** Kanal bo'lmasa ham hammasi ishlaydi, faqat 15 soniyagacha kech.
- **Kod** faqat uni ko'ra oladigan mijozdan so'raladi (`DeliveryConfirmation::modeFor`), saqlanmaydi, kuryerga yuborilmaydi.
- **Yo'qolgan yangilash javobi**: kuryer telefoni eski refresh tokenni 3 kun ichida, ko'pi bilan 10 marta takrorlay oladi, agar
  yangi juftlikning hech biri ishlatilmagan bo'lsa ([AUTH.md](AUTH.md)). Soxta server ham shu qoidada.
- **Smena telefondagi oxirgi kirish bilan tugaydi** (chiqish, kirishni yopish, muddat): `CourierSignOut::session()`, so'rovsiz
  tugaganini `courier:shifts-sweep` topadi. Xodimning ishisiz tugagan kirish kuryerdan faqat javobsiz taklifni oladi: qabul
  qilingan yoki yo'ldagi buyurtma bo'lsa smena `needs_reassign` bo'lib kutadi (xodim kirish telefonini almashtirganda ham). Xodimning ishi (blok, barcha kirishlarni yopish,
  qurilmani bekor qilish) qabul qilinganini ham qaytaradi. Soxta server ham shunday (`FakeCourierServer._signOut`).
- **To'xtab turgan smena o'sha telefonda davom etadi**: kuryer qayta kirib «Smenani davom ettirish»ni bosadi, bu odatdagi
  `shift/start` (belgi olinadi, yangi takliflar keladi; 16 soatdan oshgan smenaga kelmaydi). Blokni bu chetlab o'tmaydi: bloklangan hisob kira olmaydi (403
  `account_blocked`), eski tokeni 401. Qurilmasi bekor qilingan telefon server uchun yangi: smena `takeover` bilan ko'chadi.
- **Xodim izohi `audit_logs` ga yozilmaydi**: u yerdan hech narsa o'chmaydi. Joyi: muammo qatori yoki yetkazish jurnali (`note`).
- **Hisob o'chirilganda** mijozning joyi, xabari va izohlari yetkazish qatorlaridan ketadi, navbatchilik va pul qatorlari qoladi
  (`App\Domain\Account\Deletion\ErasureInventory`). Yangi ustun shu ro'yxatga yozilmasa test yiqiladi.
- **Hisob yopilmaguncha** (balans nol emas, topshirilgan, lekin hali yozilmagan naqd ham balansda sanaladi; yoki qo'lida mahsulot bor) kuryer xodimlardan chiqarilmaydi: 409
  `courier_has_cash`, bayroq o'chiq bo'lsa ham. Qo'lida mahsulot bo'lsa avval u nima bo'lgani belgilanadi (qaytdi yoki yo'qoldi), keyin
  hisob yopiladi. Ilova o'chiq restoranda eski usulda tugagan buyurtma o'chirish paytida o'zi tenglashadi (`StoreSwitchedOff::catchUp`). Bloklash mumkin. Hisobini o'chirishni so'rasa: restoran qarz bo'lsa to'languncha,
  kuryer qarz bo'lsa restoran egasiga xabardan 30 kun kutiladi (`App\Domain\Courier\Staff\OpenCash`, `AccountEraser`).
- **Topshirish paytida yozilmay qolgan pul va daromadni** `courier:cash-retry` (10 daqiqada) keyin yozadi. Daromad olib ketish paytidagi
  qoida va topshirilgan kun bilan, bir marta. Pul ham, daromad ham kuryer **topshirgan paytda kim bo'lgani** bo'yicha yoziladi: keyin menejer qilingan
  kuryerning qarzi va haqi, kuryer qilingan menejerniki o'zgarmaydi (belgi jurnalning `delivered` qatorida). Smena hali ochiq bo'lsa uning yig'indisiga ham qo'shiladi; tugagan smenaning yig'indisi
  o'zgarmaydi, daromad yetkazishda va «Daromad»ning o'sha kunida ko'rinadi (`RetryCourierEarnings`).

## Kuryer joylashuvi (K3)

Kelishuv: [PHASE7_PLAN.md](PHASE7_PLAN.md), «K3-S0 da aniqlangan». Server `gps` va `ingest` bermasa ilova bularning birortasini qilmaydi va
hech narsa so'ramaydi.

- **Kuryer joylashuvsiz ham ishlaydi.** Buyurtma, pul va smenani yopish joylashuvni kutmaydi. Faqat egasi `tracking_required` ni yoqqan (odatda o'chiq) restoranda smena
  joylashuvsiz **boshlanmaydi** (422 `tracking_required`), boshlangani esa davom etadi.
- **Avval tushuntirish, keyin tizim so'rovi.** `/onboarding/location` sahifasi nima olinishini, kimga ko'rinishini va qachon to'xtashini aytadi.
  «Roziman» bosilmaguncha ruxsat bor bo'lsa ham hech narsa olinmaydi. Orqaga qaytish rozilik emas. Rozilik telefonda, har kuryer uchun alohida saqlanadi.
- **Servis smena bilan yuradi** (`courier/lib/src/platform/location_shift.dart`): smena boshlansa yoqiladi; smena tugasa, hisobdan chiqilsa yoki smena
  boshqa telefonga o'tsa o'chadi va tokenni telefondan o'chiradi. 401 yoki `ended` kelsa servis to'xtaydi, ilova `/courier/me` ni so'raydi: smena ochiq bo'lsa
  yangi token bilan davom etadi. 5 daqiqada ikkinchi marta rad etilsa o'zi urinmaydi, kartada «Qayta yoqish» chiqadi.
- **Token** faqat `Authorization` sarlavhasida ketadi; logda, xato matnida va URL'da yo'q. Koordinata ham.
- **Rejimlar** sof Kotlin'da (`courier/android/.../track/TrackRules.kt`, `TrackMachine.kt`), sonlar serverdan (`gps`) keladi. Bufer 50 nuqta, `max_age_s` dan eskisi
  yuborilmaydi.
- **`rev` o'zgarsa** ilova qayta o'qiydi; ilova ekranda bo'lmasa «Buyurtmalarda yangilik bor» bildirishnomasi chiqadi.
- **«Joylashuv yo'qoldi»** kartasi smena sahifasida, bitta tugma bilan: ruxsat, aniq joylashuv, telefondagi joylashuv tugmasi yoki servisni qayta yoqish.
  Telefon ilovani o'ldirgan bo'lsa «Telefonni sozlash» sahifasi (`/onboarding/phone`: Xiaomi, Samsung, Tecno/Infinix, Huawei).
- Smena paytida ruxsat olib qo'yilsa Android ilovani o'ldiradi. Servis ilova ochilib, ruxsat qaytarilgach tiklanadi.

### Joylashuv: restoran xodimi va ega uchun

Joylashuvni boshqaruv markazi yoqadi (har restoran alohida); restoranda alohida tugma yo'q. Odatda: ruxsat bermagan
kuryer smenani boshlay olmaydi (`tracking_required`), buyurtmasiz paytda joy olinmaydi (`track_idle` o'chiq). Bu ikkisi uchun panelda hali tugma yo'q, faqat `PUT /dispatch/settings`.

| Kim | Nimani ko'radi |
|---|---|
| Xodim | «Hozir» ro'yxatida kuryer aloqadami va oxirgi aloqa qachon bo'lgani; panelda xarita. Joy smenadagi kuryerniki, oxirgi 3 daqiqadagisi (server telefonlarni sekinlatgan paytda 12 gacha). Yurgan yo'li saqlanmaydi, o'tgan kunni ko'rib bo'lmaydi |
| Mijoz | Faqat o'z buyurtmasi yo'lda va navbat unikida: kuryer ismi, xaritadagi joyi, taxminiy vaqt. Kuryer avval boshqa mijozga borsa faqat shu aytiladi. Topshirilgach darhol yo'qoladi. Familiya va telefon raqami ko'rinmaydi |
| Kuryer | O'z telefonida doimiy bildirishnoma: joylashuv hozir yuborilyapti. Smena tugasa to'xtaydi |

- **«Aloqa yo'q»**: telefon jim (internet yo'q, batareya tugagan, ilova yopilgan). Qo'ng'iroq qiling. Buyurtma, pul va topshirish joylashuvsiz ham ishlayveradi.
- **Smena o'zi yopilishi**: birorta buyurtmasi yo'q kuryer 30 daqiqa jim tursa smenasi yopiladi. Buyurtma qabul qilgan yoki yo'lda ovqati bori hech qachon yopilmaydi: restoran xabar oladi va
  olib ketilmaganini o'zi boshqa kuryerga beradi. Boshqa kuryerga o'tgan yoki bekor bo'lgan buyurtmaning ovqati hali unda bo'lsa ham yopilmaydi.
  Restoran puli kuryerda qolgan bo'lsa Telegram'da xabar keladi (summasiz); hisob o'zgarmaydi, pul odatdagidek topshiriladi.
- **16 soatdan oshgan smena**: tugallanmagan buyurtmasi bo'lmasa o'zi yopiladi. Bo'lsa buyurtma kuryerda qoladi, unga yangi taklif bormaydi (o'zingiz qo'lda bera olasiz), restoran bir marta xabar
  oladi, oxirgi buyurtma tugashi bilan smena yopiladi. Kuryer yangisini odatdagidek boshlaydi.
- **«Soxta joylashuv yoqilgan»**: telefonda joyni o'zgartiradigan ilova ishlayapti. Bunday nuqta hech kimga ko'rsatilmaydi. Tizim hech kimni jazolamaydi.

Telefonda nimalar o'lchanishi: [COURIER_FIELD_TEST.md](COURIER_FIELD_TEST.md), «K3 o'lchovlari». Google Play talablari va manbalari:
`courier/lib/src/platform/PLATFORM_NOTES.md`.

## Kuryer puli (restoran xodimlari uchun)

Naqd buyurtmaning puli kuryer orqali keladi, shuning uchun har kuryerning restoran oldida hisobi bor. Panelda: «Kuryerlar» → «Pul».

**Hisobda nima turadi**

| Ko'rinishi | Ma'nosi |
|---|---|
| Restoranga qarzi 85 000 | mijozdan naqd oldi, hali topshirmadi |
| Restoran unga 85 000 berishi kerak | buyurtma pulini oldindan to'lagan (ovqat hali yo'lda yoki qaytgan) yoki yetkazish haqi |
| Qo'lidagi buyurtmalar puli | ovqat yo'lda; topshirilgach qarziga yoziladi |

**Limit** — kuryer restoranning qancha pulini topshirmasdan olib yura oladi: qarzi bilan qo'lidagi naqd buyurtmalar birga.

- **0 (odatdagi)**: kuryer buyurtma pulini avval to'laydi, keyin ovqatni oladi. Mijozdan olgan puli o'zida qoladi, hisob nol bo'ladi.
- **Summa yozilgan**: shu summagacha to'lamasdan olib ketadi, pulni keyin topshiradi. Oshsa, ilova qancha to'lash kerakligini aytadi.
- Restoran limiti: «Kuryerlar» → «Sozlamalar». Bitta kuryerga alohida: «Pul» → «Limitni o'zgartirish» (faqat ega yoki xodimlarni boshqarish ruxsati bor xodim).
- Onlayn to'langan buyurtma limitga kirmaydi.
- Shoshilinch bo'lsa menejer «Pul olmasdan beraman» deb limitdan oshirib beradi; bu yozib qo'yiladi. Yo'lda bir kuryerdan boshqasiga berishda bu tugma yo'q:
  pulni oling yoki limitini oshiring.
- Internetsiz olib ketilgan buyurtma to'xtatilmaydi. Limitdan oshgan bo'lsa «Muammolar»da ko'rinadi.

**Pulni kim oladi**

- **Kassada**: smena ochiq bo'lsin, «Smena» → «Kuryerlar puli» → «Qabul qilish». Pul smena naqdiga qo'shiladi, X va Z da alohida qatorda turadi. Bu pulni **sotuv deb urmang**.
- **Kassasiz**: panel yoki Mini App, «Pul olish». Bu pul kassa smenasiga qo'shilmaydi. Pulni kassaga qo'yadigan bo'lsangiz, kassaning o'zida qabul qiling.
- **Telegram'da**: limit kuryerni to'xtatganda pul olish ruxsati bor xodimga «Pulni oldim: 50 000 so'm» tugmasi boradi. Avval pulni sanab oling, keyin bosing:
  tugmadagi summa yoziladi, ikki marta bossa ham bir marta. Bu ham kassasiz qabul.
- **Tugma yo'q bo'lsa kassa ochiq**: xabarda «Kassa ochiq: pulni kassada qabul qiling» deb yoziladi, aks holda pul kassaga tushib, hisobotda ko'rinmay qolardi.
  Smena yopilgach tugma o'zi qaytadi.
- **«Kuryer to'lagan»** faqat puli kutayotgan hamma buyurtmasiga yetganda yoziladi; yetmasa xabar yana qancha to'lashini aytadi.
  Xabar ovqat olib ketilguncha o'zi yangilanadi: «to'laydi» deb turgan bo'lsa ovqatni bermang.
- **Buyurtma pulining bir qismi olinsa** shu summa yoziladi, qolgani kutiladi: limitdan oshib turgan kuryer hali olib keta olmaydi, ilova va xabar yana qancha
  kerakligini ko'rsatadi.
- Bo'lib topshirsa ham bo'ladi. Qarzidan ko'p olib bo'lmaydi. O'z pulini o'zi qabul qila olmaydi.
- Javob kelmasa o'sha tugmani yana bosing: pul ikki marta yozilmaydi. Ikki xodim birga bossa, bittasi o'tadi.

**Buyurtma yetib bormasa**

- **Ovqat qaytdi**: «Restoranga qaytdi». Kuryer pulini oldindan to'lagan bo'lsa, qaytarib bering («Pul berish», kassada «Qaytarish»).
  Buyurtma ochiq qoladi: «Yana jo'natish» bilan o'sha ovqatning o'zi yana chiqadi (kuryer avvalgisi ham bo'ladi) yoki buyurtmani bekor qiling. Ombor o'zi
  o'zgarmaydi: o'rniga yangi ovqat pishirilgan bo'lsa, eskisini «Ombor» → «Hisobdan chiqarildi»da qo'lda hisobdan chiqaring.
- **Yo'qoldi yoki buzildi**: naqd buyurtma puli kuryerning qarziga yoziladi, nima bo'lgani yoziladi. Onlayn to'langan bo'lsa undan hech narsa undirilmaydi, zararni
  restoran ko'taradi; undirmoqchi bo'lsangiz «Qarz yozish», sababi bilan. Kuryer ilovasida (buyurtma sahifasi va «Tarix») ovqat yo'qolgan deb belgilangani va hisobiga
  yozilgan summa ko'rinadi.
- **Mijoz naqd emas, o'tkazma qilgan**: «Pul» → kuryer → «Tarix» → «Naqd emas, o'tkazma ekan». Avval pul kelganini tekshiring; buyurtmaga bir marta.
- **Bekor qilingan yoki noaniq tugagan buyurtma pulini kuryer olgan**: «Muammolar»da qaror bering.
  - «Pul kuryerda: hisobiga yozish» — pul hali kuryerda: u restoranga qarz bo'ladi. Pulni olgan bo'lsangiz buni **bosmang**.
  - «Kuryer pulni bergan» — pul sizda: hisobiga hech narsa yozilmaydi.
  - «Pul mijozga qaytarildi» — hech kimning hisobida qolmaydi. Avval pulni qaytaring, keyin bosing.
  - Oxirgi qaror amal qiladi: pul boshqa kuryerga yozilgan bo'lsa, undan olinadi.
- **Yo'qolgan ovqat qayta pishirildi**: «Yana jo'natish», kuryerni tanlang (avvalgisi ham bo'ladi). U yangi ovqatni restorandan oladi, limit yana so'raladi.
  Birinchisi yo'qotgan kuryerning qarzi, ikkinchisining puli uni mijozga topshirgan kuryerda.
- **Yo'qolgan ovqat topildi**:
  - kuryer uni mijozga topshirsa, qarz o'zi olib tashlanadi, o'rniga mijozning puli yoziladi. «Muammolar»da savol chiqadi: «Yo'qolgan ovqat topilgan» yoki «Boshqa
    ovqat olib borgan». Kuryerdan so'rang. Boshqasi bo'lsa yo'qolgani yana qarzga yoziladi;
  - restoranga olib kelsa: «Qarzdan kechish», sababi «topildi»;
  - o'rniga yangi ovqat boshqa kuryer bilan yo'lda bo'lsa, unga qo'ng'iroq qiling: ovqatini qaytarsin. Buyurtma ro'yxat boshida turadi, ovqat kelgach «Ovqat qaytdi»,
    kelmasa «Yo'qoldi» bosing.
- **Pul kam chiqdi va restoran kechmoqchi**: «Qarzdan kechish», sababi bilan. Orqaga qaytmaydi.

**Daromad.** «Sozlamalar» → «Kuryerning yetkazish haqi»:

- «Ilovada hisoblanmaydi» (odatdagi): kuryer bilan o'zingiz kelishasiz;
- «Har yetkazishga bir xil summa»: ilova hisoblab boradi, pulni restoran beradi;
- «Mijoz to'lagan yetkazish puli»: naqd buyurtmada kuryer uni o'zida qoldiradi, qarzidan ayriladi; onlayn to'langanida restoran «Pul berish» bilan beradi.

O'zgarish keyingi olib ketishdan ishlaydi. Kuryer o'z pulini va daromadini ilovada ko'radi.

**Haqini to'lash.** Panel → «Kuryerlar» → «Pul» → «Kuryerlar haqi» (Mini Appda «Kuryerlar puli» sahifasining oxirida). Kunlarni tanlang (ko'pi bilan 90 kun): har
kuryerning yetkazishlari va haqi chiqadi, kuryer ilovasidagi raqamning o'zi. Pulni bering, keyin «To'landi deb belgilash» bosing. Bu faqat belgi: pul kassadan
yozilmaydi. Bir yetkazish haqi ikki marta to'langan bo'lib qolmaydi. **Adashib belgilansa**, shu kuryer kartasidagi «Belgini bekor
qilish»ni bosib, sababini yozing: haq yana «to'lanmagan» bo'ladi va bir marta qayta belgilanadi; kim, qachon va nega bekor qilgani jurnalda qoladi (o'z haqining belgisini
hech kim o'zi bekor qilmaydi). Kassa bunda o'zgarmaydi. Pul kassadan «Chiqim» (ish haqi) qilib berilgan va qaytib olingan bo'lsa, uni hozir ochiq smenaga «Kirim»
qiling; yopilgan smenaning Z hisoboti o'zgarmaydi. «Mijoz to'lagan yetkazish puli» tanlangan bo'lsa, haq kuryerning
pul hisobida hisoblashilgan bo'ladi va bu yerda qayta to'lanmaydi. Ishdan ketgan kuryer haqi to'languncha ro'yxatda turadi.
Haqi 0 bo'lgan kuryer ham ro'yxatda turadi va sababi yoziladi: shu kunlardagi yetkazishlardan nechtasiga haq yozilmagani (haq belgilanmagan, yetkazish bepul yoki uni ega yoki
menejer yetkazgan) va nechta buyurtma kuryer ilovasi o'chiq paytda yetkazilgani. **Ilova o'chiq paytdagi yetkazishlarga haq yozilmaydi**, keyin yoqilsa ham: ular uchun kuryer bilan
o'zingiz hisoblashing. Hozir haq belgilanmagan bo'lsa, ro'yxat tepasida shu aytiladi.

**Smena oxiri va ketish.** Qarzi bor kuryer smenani tugatsa ogohlantiriladi; «Avval pulni topshiradi» tanlansa, pul olinmaguncha o'zi tugata olmaydi. Hisobi
yopilmagan kuryer xodimlardan chiqarilmaydi va ilova o'chirilmaydi. Boshqa rolga o'tkazish qo'lida taom bo'lsa rad etiladi (`courier_has_deliveries`), o'tganda
smenasi tugaydi; qarzi pul sahifasida qoladi.

## Tekshiruvlar

| Buyruq | Nima |
|---|---|
| `php artisan test tests/Feature/Courier` | server |
| `(cd courier && flutter test)`, `(cd courier/packages/courier_data && dart test)` | ilova va ma'lumot qatlami |
| `courier/tool/server-check.sh` | har senariy haqiqiy va soxta serverda: javoblar bir xil bo'lishi shart |
| `scripts/courier-e2e.sh` | `e2e/courier`: mijoz, restoran, ilova, Reverb va Mini App bitta kunda; kuryer puli kassa (`pos_data`, X va Z), panel va Telegram tugmasi bilan (`courier_cash_test.dart`; Telegram soxta, `courier/tool/fake_telegram.php`); joylashuv haqiqiy `redis-geo` bilan (`courier_location_test.dart`); RIZQIM kuryerining bir kuni (`courier_fleet_test.dart`); telefon servisining to'plamlari (`test/support/location.dart`, `IngestCodec.kt` ning nusxasi: biri o'zgarsa ikkinchisi ham), mijoz sahifasining o'z kodi (`tool/order_page.mjs`), jim qolgan telefon |
| `scripts/scale-test/m2.sh <nom> k3-geo` | yuk: chegaradan 2,4 barobar ko'p to'plam, 100 kuzatuvchi, kassa va buyurtma oqimi ([scale-test/README.md](../scripts/scale-test/README.md)) |
| `scripts/partner-e2e.sh` | hamkor ilovasi `cash_limit` ni oladi, kassa pulni olgach davom etadi (`courier_pays_first_test.dart`) |

Server javobi o'zgarsa: fikstura, `FakeCourierServer` va `server_scenarios.dart` birga o'zgaradi.

## RIZQIM kuryeri

Ilova bitta. Kirishda `fleet: true` yuboradi, `user.role` `fleet_courier` bo'lsa `/fleet/courier/*` yo'llariga o'tadi
([FLEET_API.md](FLEET_API.md)). Rol kirish bilan saqlanadi; telefondagi ma'lumot, yuborilmagan yozuvlar va xabarlar hisobga bog'liq
(`CourierOwner`, restoran o'rnida 0). Joylashuv, naqd pul va jonli kanal yo'q: ro'yxat smenada 15 soniyada bir so'raladi. Namunalar
`packages/api-spec/fixtures/fleet` da, soxta serverda `addFleetCourier`, bir kunlik sinov `e2e/courier/test/courier_fleet_test.dart`.

- **Kech qolgan «Ovqatni oldim»**: buyurtma restoranga qaytgan bo'lsa server rad etadi va sababini `data.message` da aytadi, ilova shuni
  ko'rsatadi (ru va en da to'lov sababi `data.cause` dan). Internetsiz bosilib rad etilsa «Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling» deyiladi. Internetsiz, buyurtma qaytishidan oldin bosilgan bo'lsa qabul qilinadi va buyurtma ro'yxatga qaytadi.
- **Bloklangan** (`courier.state: blocked`): qo'lida ovqat bo'lsa avval shuni yetkazadi, keyin faqat «Hisobingiz bloklangan» sahifasi
  chiqadi. Qabul qilgan, olinmagan buyurtmasi bo'lsa u restoranga o'tadi, telefon esa 60 daqiqa davomida yuborilmagan «Ovqatni oldim» ni yubora oladi;
  yozuvlar yuborilguncha ilovadan chiqishga ruxsat yo'q (RIZQIM kuryerlari o'chirilib server 404 bersa, odatdagi ikkinchi savoldan keyin chiqadi), rad etilgani sahifadan oldin ko'rsatiladi. Ikkalasi ham bo'lmasa server darhol 401 beradi: ilova sababini bilmaydi, «Kirish vaqti tugadi» deydi. Qayta
  kirsa, to'g'ri koddan keyin 403 `account_blocked`: «Hisobingiz bloklangan. RIZQIM yordamiga murojaat qiling.»
- **Daromadda** «To'langan» va «To'lanmagan» (`paid`, `unpaid`): RIZQIM o'tkazgan va hali o'tkazmagan pul. Server yubormasa ko'rinmaydi.

Kuryer uchun qo'llanma — [guides/kuryer.md](guides/kuryer.md).

## O'chirish tartibi

Yangi biriktirishni to'xtatish → yo'ldagilarni tugatish → kuryerlar hisobini yopish → bayroqni o'chirish → `courier:reconcile` (avval ko'rish, keyin `--apply`).
To'liq: [OPERATIONS.md](OPERATIONS.md), 49.4.
