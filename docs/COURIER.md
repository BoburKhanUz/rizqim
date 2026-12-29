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
- **Ilova amalni avval telefonga yozadi**, keyin `POST /courier/sync` ga yuboradi. Har amal o'z `op_id` si bilan bir marta qo'llanadi.
- **Jurnal kuryerga bog'liq.** Sessiya tugasa (401) mijoz ma'lumoti o'chadi, yuborilmagan amallar qoladi va faqat o'sha kuryer
  qayta kirganda ketadi.
- **Jonli kanal faqat "qayta o'qi" deydi.** Kanal bo'lmasa ham hammasi ishlaydi, faqat 15 soniyagacha kech.
- **Kod** faqat uni ko'ra oladigan mijozdan so'raladi (`DeliveryConfirmation::modeFor`), saqlanmaydi, kuryerga yuborilmaydi.
- **Yo'qolgan yangilash javobi**: kuryer telefoni eski refresh tokenni 3 kun ichida, ko'pi bilan 10 marta takrorlay oladi, agar
  yangi juftlikning hech biri ishlatilmagan bo'lsa ([AUTH.md](AUTH.md)). Soxta server ham shu qoidada.
- **Smena telefondagi oxirgi sessiya bilan tugaydi** (chiqish, sessiyani yopish, muddat): `CourierSignOut::session()`, so'rovsiz
  tugaganini `courier:shifts-sweep` topadi. Xodimning ishisiz tugagan sessiya kuryerdan faqat javobsiz taklifni oladi: qabul
  qilingan yoki yo'ldagi buyurtma bo'lsa smena `needs_reassign` bo'lib kutadi. Xodimning ishi (blok, barcha sessiyalarni yopish,
  qurilmani bekor qilish) qabul qilinganini ham qaytaradi. Soxta server ham shunday (`FakeCourierServer._signOut`).
- **To'xtab turgan smena o'sha telefonda davom etadi**: kuryer qayta kirib «Smenani davom ettirish»ni bosadi, bu odatdagi
  `shift/start` (belgi olinadi, yangi takliflar keladi). Blokni bu chetlab o'tmaydi: bloklangan hisob kira olmaydi (403
  `account_blocked`), eski tokeni 401. Qurilmasi bekor qilingan telefon server uchun yangi: smena `takeover` bilan ko'chadi.
- **Xodim izohi `audit_logs` ga yozilmaydi**: u yerdan hech narsa o'chmaydi. Joyi: muammo qatori yoki yetkazish jurnali (`note`).
- **Hisob o'chirilganda** mijozning joyi, xabari va izohlari yetkazish qatorlaridan ketadi, navbatchilik va pul qatorlari qoladi
  (`App\Domain\Account\Deletion\ErasureInventory`). Yangi ustun shu ro'yxatga yozilmasa test yiqiladi.
- **Hisob yopilmaguncha** (balans nol emas, topshirilgan, lekin hali yozilmagan naqd ham balansda sanaladi; yoki qo'lida mahsulot bor) kuryer xodimlardan chiqarilmaydi: 409
  `courier_has_cash`, bayroq o'chiq bo'lsa ham. Qo'lida mahsulot bo'lsa avval u nima bo'lgani belgilanadi (qaytdi yoki yo'qoldi), keyin
  hisob yopiladi. Ilova o'chiq do'konda eski usulda tugagan buyurtma o'chirish paytida o'zi tenglashadi (`StoreSwitchedOff::catchUp`). Bloklash mumkin. Hisobini o'chirishni so'rasa: do'kon qarz bo'lsa to'languncha,
  kuryer qarz bo'lsa do'kon egasiga xabardan 30 kun kutiladi (`App\Domain\Courier\Staff\OpenCash`, `AccountEraser`).
- **Topshirish paytida yozilmay qolgan pul va daromadni** `courier:cash-retry` (10 daqiqada) keyin yozadi. Daromad olib ketish paytidagi
  qoida va topshirilgan kun bilan, bir marta. Pul ham, daromad ham kuryer **topshirgan paytda kim bo'lgani** bo'yicha yoziladi: keyin menejer qilingan
  kuryerning qarzi va haqi, kuryer qilingan menejerniki o'zgarmaydi (belgi jurnalning `delivered` qatorida). Smena hali ochiq bo'lsa uning yig'indisiga ham qo'shiladi; tugagan smenaning yig'indisi
  o'zgarmaydi, daromad yetkazishda va «Daromad»ning o'sha kunida ko'rinadi (`RetryCourierEarnings`).

## Kuryer puli (do'kon xodimlari uchun)

Naqd buyurtmaning puli kuryer orqali keladi, shuning uchun har kuryerning do'kon oldida hisobi bor. Panelda: «Kuryerlar» → «Pul».

**Hisobda nima turadi**

| Ko'rinishi | Ma'nosi |
|---|---|
| Do'konga qarzi 85 000 | mijozdan naqd oldi, hali topshirmadi |
| Do'kon unga 85 000 berishi kerak | buyurtma pulini oldindan to'lagan (ovqat hali yo'lda yoki qaytgan) yoki yetkazish haqi |
| Qo'lidagi buyurtmalar puli | ovqat yo'lda; topshirilgach qarziga yoziladi |

**Limit** — kuryer do'konning qancha pulini topshirmasdan olib yura oladi: qarzi bilan qo'lidagi naqd buyurtmalar birga.

- **0 (standart)**: kuryer buyurtma pulini avval to'laydi, keyin ovqatni oladi. Mijozdan olgan puli o'zida qoladi, hisob nol bo'ladi.
- **Summa yozilgan**: shu summagacha to'lamasdan olib ketadi, pulni keyin topshiradi. Oshsa, ilova qancha to'lash kerakligini aytadi.
- Do'kon limiti: «Kuryerlar» → «Sozlamalar». Bitta kuryerga alohida: «Pul» → «Limitni o'zgartirish» (faqat ega yoki xodimlarni boshqarish ruxsati bor xodim).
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

- **Ovqat qaytdi**: «Do'konga qaytdi». Kuryer pulini oldindan to'lagan bo'lsa, qaytarib bering («Pul berish», kassada «Qaytarish»).
  Buyurtma ochiq qoladi: «Yana jo'natish» bilan o'sha ovqatning o'zi yana chiqadi (kuryer avvalgisi ham bo'ladi) yoki buyurtmani bekor qiling. Ombor o'zi
  o'zgarmaydi: o'rniga yangi ovqat pishirilgan bo'lsa, eskisini «Ombor» → «Chiqit»da qo'lda hisobdan chiqaring.
- **Yo'qoldi yoki buzildi**: naqd buyurtma puli kuryerning qarziga yoziladi, nima bo'lgani yoziladi. Onlayn to'langan bo'lsa undan hech narsa undirilmaydi, zararni
  do'kon ko'taradi; undirmoqchi bo'lsangiz «Qarz yozish», sababi bilan.
- **Mijoz naqd emas, o'tkazma qilgan**: «Pul» → kuryer → «Tarix» → «Naqd emas, o'tkazma ekan». Avval pul kelganini tekshiring; buyurtmaga bir marta.
- **Bekor qilingan yoki noaniq tugagan buyurtma pulini kuryer olgan**: «Muammolar»da qaror bering.
  - «Pul kuryerda: hisobiga yozish» — pul hali kuryerda: u do'konga qarz bo'ladi. Pulni olgan bo'lsangiz buni **bosmang**.
  - «Kuryer pulni bergan» — pul sizda: hisobiga hech narsa yozilmaydi.
  - «Pul mijozga qaytarildi» — hech kimning hisobida qolmaydi. Avval pulni qaytaring, keyin bosing.
  - Oxirgi qaror amal qiladi: pul boshqa kuryerga yozilgan bo'lsa, undan olinadi.
- **Yo'qolgan ovqat qayta pishirildi**: «Yana jo'natish», kuryerni tanlang (avvalgisi ham bo'ladi). U yangi ovqatni do'kondan oladi, limit yana so'raladi.
  Birinchisi yo'qotgan kuryerning qarzi, ikkinchisining puli uni mijozga topshirgan kuryerda.
- **Yo'qolgan ovqat topildi**:
  - kuryer uni mijozga topshirsa, qarz o'zi olib tashlanadi, o'rniga mijozning puli yoziladi. «Muammolar»da savol chiqadi: «Yo'qolgan ovqat topilgan» yoki «Boshqa
    ovqat olib borgan». Kuryerdan so'rang. Boshqasi bo'lsa yo'qolgani yana qarzga yoziladi;
  - do'konga olib kelsa: «Qarzdan kechish», sababi «topildi»;
  - o'rniga yangi ovqat boshqa kuryer bilan yo'lda bo'lsa, unga qo'ng'iroq qiling: ovqatini qaytarsin. Buyurtma ro'yxat boshida turadi, ovqat kelgach «Ovqat qaytdi»,
    kelmasa «Yo'qoldi» bosing.
- **Pul kam chiqdi va do'kon kechmoqchi**: «Qarzdan kechish», sababi bilan. Orqaga qaytmaydi.

**Daromad.** «Sozlamalar» → «Kuryerning yetkazish haqi»:

- «Ilovada hisoblanmaydi» (standart): kuryer bilan o'zingiz kelishasiz;
- «Har yetkazishga bir xil summa»: ilova hisoblab boradi, pulni do'kon beradi;
- «Mijoz to'lagan yetkazish puli»: naqd buyurtmada kuryer uni o'zida qoldiradi, qarzidan ayriladi; onlayn to'langanida do'kon «Pul berish» bilan beradi.

O'zgarish keyingi olib ketishdan ishlaydi. Kuryer o'z pulini va daromadini ilovada ko'radi.

**Smena oxiri va ketish.** Qarzi bor kuryer smenani tugatsa ogohlantiriladi; «Avval pulni topshiradi» tanlansa, pul olinmaguncha o'zi tugata olmaydi. Hisobi
yopilmagan kuryer xodimlardan chiqarilmaydi va ilova o'chirilmaydi.

## Tekshiruvlar

| Buyruq | Nima |
|---|---|
| `php artisan test tests/Feature/Courier` | server |
| `(cd courier && flutter test)`, `(cd courier/packages/courier_data && dart test)` | ilova va ma'lumot qatlami |
| `courier/tool/server-check.sh` | har senariy haqiqiy va soxta serverda: javoblar bir xil bo'lishi shart |
| `scripts/courier-e2e.sh` | `e2e/courier`: mijoz, do'kon, ilova, Reverb va Mini App bitta kunda; kuryer puli kassa (`pos_data`, X va Z), panel va Telegram tugmasi bilan (`courier_cash_test.dart`; Telegram soxta, `courier/tool/fake_telegram.php`) |
| `scripts/partner-e2e.sh` | hamkor ilovasi `cash_limit` ni oladi, kassa pulni olgach davom etadi (`courier_pays_first_test.dart`) |

Server javobi o'zgarsa: fikstura, `FakeCourierServer` va `server_scenarios.dart` birga o'zgaradi.

## O'chirish tartibi

Yangi biriktirishni to'xtatish → yo'ldagilarni tugatish → kuryerlar hisobini yopish → bayroqni o'chirish → `courier:reconcile` (avval ko'rish, keyin `--apply`).
To'liq: [OPERATIONS.md](OPERATIONS.md), 49.4.
