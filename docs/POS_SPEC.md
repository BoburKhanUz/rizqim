# POS spetsifikatsiyasi

> **Holati: tasdiqlangan (21.10.2026) — 3-bosqich shu hujjat asosida boradi.** Birinchi format — **choyxona** (egasi
> qarori); osh markazi uning ichki rejimi bo'lib qoladi. Ishlar tartibi va kodlari (`P3-11` va h.k.):
> [PHASE3_PLAN.md](PHASE3_PLAN.md). Hujjatda: umumiy yadro (2-bo'lim), fiskal qatlam (4), choyxona profili (6), keyingi
> formatlar profillari (7–8), ma'lumotlar modeli (10) va egasiga ochiq savollar (14). Qaror o'zgarsa, avval shu yerda
> yangilanadi.

Bog'liq hujjatlar: [PHASE3_PLAN.md](PHASE3_PLAN.md), [ROADMAP.md](ROADMAP.md) (3-bosqich),
[ARCHITECTURE.md](ARCHITECTURE.md), [API.md](API.md), [AUTH.md](AUTH.md) (terminal, PIN, ruxsatlar),
[MENU.md](MENU.md) (modifikator, kg, qozon, stop-list, xizmat haqi), [BILLING.md](BILLING.md) (terminal obunasi).
Tadqiqotlar:
[Choyxona ishlashi va POS talablari](research/reports/Choyxona%20ishlashi%20va%20POS%20talablari.md) (R1–R32 talablari,
T1–T9 tekshiruv nuqtalari),
[Ovqatlanish formatlari POS talablari](research/reports/Ovqatlanish%20formatlari%20POS%20talablari.md) (VM 393 va fiskal),
[Ovqatlanish tarmoqlari uchun POS talablari](research/reports/Ovqatlanish%20tarmoqlari%20uchun%20POS%20talablari.md).

## 0. Qabul qilingan qarorlar (qayta ko'rilmaydi)

| Mavzu | Qaror |
|---|---|
| Birinchi format | **Choyxona** (egasi qarori, 21.10.2026): bronsiz stol yoki tapchan, xona sessiyasi va oldindan buyurtma — uchta rejim bitta ekranda (6-bo'lim). Osh markazi choyxona ichidagi rejim |
| Fiskal chek | **v1 dan integratsiyalangan fiskal chek.** Rizqim POS chekni o'zi chiqaradi (fiskal qatlam orqali), restoranning alohida kassasiga tayanmaydi. Chek turlari: **sotuv, qaytarish, bo'nak** (avans) va **kredit** (nasiya). Fiskal yo'l — provayder orqali (B) yoki Rizqimning o'z virtual kassasi (A) — keyin tanlanadi; kod ikkalasiga ham tayyor. Provayder tanlanguncha **sandbox drayver** ishlaydi. Fiskalsiz drayver (`NullFiscalGateway`) faqat demo uchun. Rizqim chek chiqaradigan joyda eski kassa o'sha sotuvga chek chiqarmaydi (**ikki marta hisoblashdan himoya**). Batafsil 4-bo'lim |
| Yuridik xavf | VM 393-son qarori umumiy ovqatlanishda soliq organlari tizimi bilan integratsiya qilinmagan hisob va buyurtma dasturlarini taqiqlaydi; **22.10.2026 dan kuchda**. Jarima — oxirgi chorak sof tushumining 2%, takrorlansa 20%. "Integratsiya" ta'rifi va provayder orqali ulanish yetarliligi rasman tushuntirilmagan (T8). Egasi yozma so'rov yubormaslikka qaror qildi. Shuning uchun **real tushum bilan pilot faqat haqiqiy fiskal drayver bilan** (P3-32); sandbox drayverda faqat sinov ma'lumoti |
| To'lov va chek turlari | Har bir POS to'lovi chekdagi to'lov shakliga bog'lanadi: naqd, karta, QR yoki aralash. POS to'lov turlari (`PosTender`): `cash`, `card`, `qr`, `prepayment` (bron avansini ayirish), `account` (nasiyaga yopish). Karta to'lovida karta turi va tranzaksiya raqami majburiy |
| P2P o'tkazma | Shaxsiy kartaga o'tkazma (P2P) **to'lov turi emas** (soliq xavfi). Kassir ekranida uning o'rniga QR taklif qilinadi; dinamik UzQR provayderga bog'liq |
| Mini App to'lovlari | Payme yoki Click bilan to'langan Mini App buyurtmasining chekini to'lov tizimi chiqaradi, restoran STIRi komitent sifatida (P3-14). Natija `fiscal_receipts` ga yoziladi |
| Internetsiz ishlash | To'liq offline yo'q. Faqat **qisqa uzilishga chidaydigan cheklangan rejim** (5-bo'lim). Offlayn cheklar navbatda turadi; 48 soatlik chegaradan ancha oldin ogohlantirish |
| Bitta buyurtma modeli | POS buyurtmasi ham oddiy `orders` qatori (`channel = pos_hall` yoki `pos_takeaway`); oshxona, stop-list, hisobot va fiskal hamma kanal va rejim uchun bitta. Bron va oldindan buyurtma ham oxirida oddiy buyurtma bo'ladi |
| Stek | Flutter (bitta kod: Windows, Android planshet, Android POS terminal; iPad keyin), umumiy paketlar `pos/packages/*`, API klienti `packages/dart/rizqim_api` |
| Biznes mantiq | Faqat backend'da. Ilova narx, chegirma, xizmat haqi, xona puli va chek summasini o'zi hisoblamaydi (offline rejimdagi istisno 5-bo'limda). Fiskal qism alohida va kam o'zgaradigan modul: UI va menyu o'zgarishi unga tegmaydi |

## 1. Hozir kodda nima bor va nima yo'q

**Bor (1-bosqichda qurilgan):**

- Terminalni 8 belgili kod bilan ulash, terminal tokeni, xodimning PIN bilan kirishi va 12 soatlik sessiya, PIN
  bloklash ([AUTH.md](AUTH.md), 4–5-bo'lim). Oshxona ekrani skeleti (`pos/apps/kds`: ulash ekrani).
- Rollar `cashier`, `waiter`, `cook` va ruxsatlar, jumladan `pos.open_shift`, `pos.close_shift`, `pos.cash_in_out`,
  `pos.take_payment`, `pos.reprint_bill`, `tables.manage`, `kitchen.manage`, `orders.void_item`, `orders.discount`.
- `orders.channel` (`pos_hall`, `pos_takeaway`), `external_id`, `guests_count`, `hall_ref`, `table_ref`,
  `service_charge_amount`, `place_fee_amount`; `order_type = dine_in`.
- Menyu: modifikatorlar, kg/l va kasr miqdor, qozon/partiya qoldig'i, filial stop-listi va uning real-time tarqalishi,
  kanal narxi, xizmat haqi va joy narxi sozlamalari ([MENU.md](MENU.md)).
- `Idempotency-Key`, harakatlar jurnali (terminal bilan), terminal bo'yicha oylik obuna.

**Yo'q (shu spetsifikatsiya bo'yicha quriladi):**

- POS buyurtma endpointlari: hozir `POST /orders` faqat mijoz kanallari (`telegram`, `mobile`) uchun. ~~Kassir,
  ofitsiant, oshpaz buyurtmani ko'ra olmaydi~~ — **yopildi (P2-11)**, pastda 1.1.
- ~~Terminal va kassir/ofitsiant/oshpaz uchun real-time kanal~~ — **yopildi (P2-11)**, pastda 1.1.
- Zal va stollar, smena va kassa qutisi, schyot va hisobni bo'lish, POS to'lov turlari, printerlar va oshxona
  sexlari, qaytarish, offline navbat — jadvallar ham, API ham yo'q; 3-bosqichda quriladi (1.2, 10-bo'lim).
- Ilovalar: `pos/apps/cashier`, `waiter`, `customer_display` va `pos/packages/*` hali bo'sh (keyingi bosqichlarda to'ldirilgan: bu bo'lim 2-bosqich holati).

### 1.1. 2-bosqichda yopilgan bo'shliqlar (P2-11)

- **Xodimlar buyurtmani ko'radi va oshxona ishini qiladi.** `GET /staff/orders` (filtrlar, kursor), `GET
  /staff/orders/{uuid}`, `POST /staff/orders/{uuid}/status` (rolga qarab), `GET /staff/kitchen/tickets`, taom qatorini
  "tayyor" deb belgilash va qaytarish (`order_items.kitchen_status`, `ready_at`). Oddiy kirish va terminaldagi PIN
  sessiyasi bilan ishlaydi; filial bo'yicha ajratilgan. Batafsil: [API.md](API.md), 9.1-bo'lim. Yangi buyurtma holati
  qo'shilmadi; 3-bo'limdagi qoida bajariladi (zal buyurtmasi hamma qator tayyor bo'lsa ham `preparing` da qoladi).
  12.1 dagi `/pos/*` endpointlari (buyurtma ochish, schyot, to'lov, smena) 3-bosqichda.
- **Filial real-time kanali.** `private-pos-branch.{branchId}` (12.2 dagi taklif): shu filialda `orders.view` bor xodim
  va shu filialning terminali (terminal tokeni bilan, `/api/broadcasting/auth` `auth:device` ni ham qabul qiladi).
  Hodisalar: `order.created`, `order.status_changed` (bekor qilish ham), `order.assigned`,
  `kitchen.item_status_changed`, `menu.availability_changed`; mazmuni faqat id va holat. `order.items_changed` va
  `shift.changed` 3-bosqichda.

2-bosqichda yopilgan bu ikki bo'shliq 3-bosqichda ham o'zgarmaydi: `/staff/*` endpointlari va javob shakllari qoladi
(Mini App, hamkor web va KDS ularga tayanadi), yangi POS endpointlari ular yonida qo'shiladi.

### 1.2. 3-bosqich nima qo'shadi

Ishlar va kodlari [PHASE3_PLAN.md](PHASE3_PLAN.md) da. Qisqacha:

- **Kontraktlar (P3-10, kodda bor).** `App\Domain\Fiscal`: `FiscalIssuer` (`issue`, `recordExternal`, `hasPending`),
  `FiscalLineBuilder` (`forOrderItem`, `forCharge`), `FiscalDocument`, `FiscalLine`, `FiscalPayment`,
  `FiscalReceiptType` (`sale`, `refund`, `advance`, `credit`), `FiscalPaymentForm` (`cash`, `card`, `qr`, `mixed`),
  `FiscalIssueResult`. `App\Domain\Pos\Contracts`: `PosTender`, `PosOrderOpener`, `KitchenStationResolver`,
  `AdvanceLedger`, `CustomerAccountLedger`, `ManagerApprovals`. Har bir ish shu nomlarga tayanadi.
- **Fiskal qatlam (P3-11):** to'rt chek turi, MXIK, birlik va QQS, `fiscal_receipts`, sandbox va null drayverlar,
  qayta yuborish navbati (4-bo'lim). Mini App to'lovlarida fiskal chek (P3-14).
- **Zal va xona hisobi (P3-12):** zallar va zonalar, xona, tapchan, stol; xona holatlari; bosqichma-bosqich buyurtma;
  xona puli, minimal summa, choy-non qoidasi; ko'chirish va birlashtirish.
- **POS sozlamalari (P3-13):** sexlar va yo'naltirish, printerlar, filial POS sozlamalari, `GET /pos/bootstrap`, POS
  katalogi.
- **Bron va nasiya (P3-17):** bron daftari, oldindan buyurtma, avans (bo'nak cheki bilan), mijoz hisoblari (nasiya,
  kredit cheklari).
- **Schyot va smena (P3-18):** schyot, bo'lish, to'lov, fiskal chek bilan yopish, qaytarish, smena, X/Z, menejer
  tasdig'i.
- **Ilovalar (to'lqin 2):** kassa (`pos/apps/cashier`), ofitsiant (`pos/apps/waiter`), KDS sexlari, web paneldagi POS
  sozlamalari; umumiy paketlar `pos_core`, `pos_hardware`, `pos_ui` (P3-15).
- **To'lqin 3:** internetsiz cheklangan rejim (`pos_sync`, P3-31), haqiqiy fiskal drayver (P3-32), e2e va pilot.

## 2. Umumiy yadro (barcha formatlar uchun)

### 2.1. Ilovalar

| Ilova | Kim | Qurilma | Vazifasi |
|---|---|---|---|
| **Kassa** (`cashier`) | kassir, menejer, ega | Windows monoblok, Android planshet, Sunmi turidagi terminal (iPad keyin) | zal xaritasi (xonalar), xona hisobi, buyurtma olish, barcha kanallar navbati, bron taqvimi, avans, schyot, to'lov, fiskal chek, nasiya, smena, kassa qutisi, hisobotlar |
| **Ofitsiant** (`waiter`) | ofitsiant | Android telefon (yoki planshet, qo'l terminali) | o'z xonalari va stollari, bosqich qo'shish, oshxonaga yuborish, schyot so'rash. Choyxonada **majburiy** (v1) |
| **Oshxona ekrani** (`kds`) | oshpaz, mangalchi | Android planshet yoki monitorli kompyuter | sex bo'yicha taomlar (osh, mangal, salat va bar, choy), oldindan buyurtmalar vaqt navbati, "tayyor" belgilash, qozon qoldig'i |
| **Mijoz ekrani** (`customer_display`) | — (xodimsiz, PIN yo'q) | kassaning ikkinchi ekrani (Windows ikkinchi monitor, planshet) yoki alohida planshet/televizor; Sunmi D2 ikkinchi ekrani keyin (2.14a) | joriy chek, jami, to'lov QR'i, "Rahmat"; "Tayyorlanmoqda / Tayyor" raqamlar (P6-14). **Bepul: qurilmalar soniga kirmaydi** |

Kassa va ofitsiant bitta Flutter ilovasining ikki rejimi bo'lishi mumkin (umumiy kod `pos_core`, `pos_ui`); bu
texnik qaror, egasi uchun farqi yo'q.

### 2.2. Kirish va xodim almashtirish

1. Terminal bir marta ulanadi (panelda kod → terminalda kiritish). Terminal tokeni qurilmada xavfsiz saqlanadi.
2. Ish boshida xodim PIN (yoki `staff_code` + PIN) kiritadi. Ekran X daqiqa harakatsiz qolsa qulflanadi (sozlanadi),
   PIN bilan ochiladi. Boshqa xodim kirsa, oldingisining sessiyasi yopiladi.
3. Xavfli amalni (yuborilgandan keyin o'chirish, chegirma, qayta schyot va h.k.) huquqi yo'q xodim boshlasa, ilova
   **menejer PIN'ini** so'raydi: shu terminalda menejer o'z PIN'ini kiritadi, server bir martalik tasdiq beradi, jurnalga
   ikkalasi ham yoziladi (kim so'radi, kim tasdiqladi).

### 2.3. Smena va kassa qutisi

- **Smena** — bitta kassa (terminal) uchun ish davri. Ochishda boshlang'ich naqd kiritiladi (`pos.open_shift`).
  L to'lqini (9-topilma): ochish oynasi shu kassa (terminal, filial) **oxirgi yopishda sanalgan** summani ko'rsatadi. Summa farq
  qilsa kassir sababini tanlaydi (`opening_reason`: `owner` egasiga berildi, `change` maydalash puli keltirildi, `other` boshqa +
  izoh); farq **hech qachon rad etilmaydi**, sababsiz ham ochiladi (eski kassa sababni yubormaydi). Farq va sabab smenada
  (`opening_check`), X/Z da, Z xabarida, kechki hisobotda va panelda; kutilgan naqd kiritilgan summadan boshlanadi. Xato
  yozilgan summa smena ochiq ekan tuzatiladi (`PUT /pos/shifts/{uuid}/opening`): `orders.cancel` yoki menejer tasdig'i bilan,
  jurnalda eski va yangi summa. Server javob bermasa (yoki eski bo'lsa) kassa o'zi eslab qolgan oxirgi sanoqni ko'rsatadi va
  shuni aytadi; smena avvalgidek faqat internet bilan ochiladi (5.4).
- Smena davomida: naqd sotuv, qaytarish, **kassaga kirim/chiqim** (`pos.cash_in_out`) kategoriya va izoh bilan.
  P3-37: kassir kirim va chiqimni menejersiz qiladi; bitta chiqim (chiqim, ish haqi, bozorlik) filial sozlamasidagi
  `alerts.cash_out_amount` (standart 500 000 so'm) dan kam bo'lmasa, egaga xabar boradi.
  Choyxona kategoriyalari: bozorlik, ish haqi, xodimga berilgan pul (avans). Xodimga berilgan pul xodimga bog'lanadi
  (kassa kamomadi "ish haqi" deb tushuntirilmasligi uchun).
- **Mijozga qaytariladigan pul** (L to'lqini): naqd to'langan marketplace buyurtmasining tasdiqlangan qaytarishi ochiq smenadan
  beriladi — `order_refund` toifali chiqim, buyurtma raqami bilan (`/pos/order-refunds`, `pos.cash_in_out`). Bir buyurtma bir
  marta; qo'lda chiqim qilinmaydi. Faqat onlayn; ro'yxatni bilmaydigan eski serverda karta ko'rinmaydi. Kassasi yo'q filial buni
  hamkor panelida belgilaydi. Kassa pulini olgan, keyin bekor qilingan onlayn olib ketish buyurtmasi ham shu ro'yxatda turadi (LR
  ko'rigi, E1), olgan smena yopilgan bo'lsa ham: «Schyotni ochish» faqat schyotini ochadi, pul «Pulni qaytarish» bilan, menejer
  tasdig'i bilan, bugungi smenadan qaytadi. Qaytmaguncha RIZQIM «Bugun» ida turadi va mijoz hisobi o'chirilmaydi. Kassa olgan pul faqat
  kassadan va bir marta qaytadi: RIZQIM so'rovi ham, qo'lda belgi ham rad etiladi (`till_money`).
- **X-hisobot** — smenani yopmasdan oraliq hisobot: to'lov turlari bo'yicha, kanal bo'yicha, chegirma, o'chirish,
  qaytarish, kirim/chiqim, kutilayotgan naqd. Avans ofseti (`prepayment`) va nasiyaga yopilgan summa (`account`)
  **alohida** qatorda: ular bugun kassaga tushgan pul emas.
- **Naqd pul hisobi (L to'lqini, 6-topilma).** Z xabari, kechki hisobot, smena sahifasi, X/Z (ekran, chek) va paneldagi kun
  hisoboti kassani qatorma-qator ko'rsatadi: boshlang'ich + kirganlari (naqd sotuv, qarz to'lovi, bron avansi, sertifikat, tadbir,
  choy puli, kuryer puli, boshqa kirim) − chiqqanlari (qaytarishlar, xarajatlar, choy puli, kuryerga, egaga, inkassatsiya) =
  kutilgan naqd. Qaytarilgan qarz va olingan bron avansi — olingan pul, lekin **tushum emas**: o'z qatorida. Egaga berilgan
  (`cash_out` / `owner`) va yig'ib olingan (`collection`) pul **xarajat emas**: xarajatlardan alohida. Bo'linish `movements`
  dan o'qiladi (`DrawerLedger`), shuning uchun avval yopilgan Z larda ham bor.
- **Yopish (Z)** (`pos.close_shift`): kassir naqdni kupyura bo'yicha sanaydi, tizim kutilgan summa bilan solishtiradi,
  farq yoziladi. Ochiq buyurtma (xona, stol) qolsa smena yopilmaydi; menejer ularni boshqa smenaga o'tkazishi yoki
  majburan yopishi mumkin (sabab bilan). **Fiskal kutayotgan chek** (4.5) yoki offline'da kutib turgan amallar bo'lsa
  ham yopilmaydi (5-bo'lim). Istisno — chekdan chiqish yo'llari yoqilganda (4.5): pul olingan, faqat cheki yo'q sotuv
  smenani ham, xonani ham ushlamaydi.
- **Naqd nasiya to'lovi faqat ochiq smenada** (X to'lqini, audit F1): naqd pul kassa qutisiga tushadi, shuning
  uchun mijoz qarzini **naqd** to'lasa, to'lov smenasi ochiq kassa terminalida qabul qilinadi va o'sha smenaga
  yoziladi (`customer_account_entries.shift_id`; smena qatori pul amali uchun qulflanadi, Z uni o'tkazib yubormaydi).
  Ochiq smena bo'lmasa (yoki oddiy kirishda, terminalsiz) — 409 `repayment_needs_shift` "Naqd qarz to'lovini kassada
  oling: naqd pul ochiq smenali kassada qabul qilinadi". Karta va QR bilan to'lash avvalgidek (smena shart emas). Bu
  sotuv to'lovi emas: mehmonning schyoti hech qachon shu sababli to'xtamaydi. X/Z nasiya to'lovlarini smena bo'yicha
  sanaydi (eski yozuvlar va karta/QR — terminal va vaqt bo'yicha, avvalgidek).
- **Smena yopilgandan keyin tasdiqlangan QR qaytarish** (X to'lqini, audit F3). Provayder javob bermagan QR
  qaytarishni (2.10) har daqiqalik ish smena yopilgandan keyin tasdiqlasa, yopilgan smenaning Z-hisoboti
  **o'zgarmaydi**: qaytarish o'sha kassaning hozir ochiq smenasiga yoziladi (`pos_refunds.shift_id`), qaysi smenadan
  kelgani saqlanadi (`origin_shift_id`); ochiq smena bo'lmasa qaytarish smenasiz, "kechikkan" deb yoziladi va kassa
  keyingi smenasini ochganda o'sha smenaga o'tadi. X/Z uni `refunds.late` (soni, summasi) da alohida ko'rsatadi;
  kun hisoboti, buxgalter fayli, soatlik sotuv va ish haqi hisobi — hammasi qaytarishni bir marta, bitta smenada
  ko'radi. Naqd emas: kassa qutisiga ta'sir qilmaydi.
- **Yopilgan smenada sotilgan schyotni qaytarish** (L ko'rigi, egasining qarori). Pul hozir ochiq smenadan chiqadi:
  qaytarish shu smenaga yoziladi (`pos_refunds.shift_id`), `origin_shift_id` — to'lovni olgan smena. Yopilgan smena,
  uning Z si va kun hisoboti **o'zgarmaydi**. Bugungi X, Z, kun va foyda hisoboti uni alohida qatorda, schyot raqami va
  sotilgan kuni bilan ko'rsatadi: `refunds.late.items[] = {number, sale_date, amount, method}` (foyda hisobotida
  `refunds.earlier`; qaytarilgan pul foydadan ayirilmaydi, faqat aytiladi). Qaytarilib yana to'langan onlayn buyurtma
  (`order_bills.reopened_at`) hisobotlarda bitta sotuv: kanal hisoboti bunday qaytarishni ayirmaydi, foyda hisoboti uni davr
  ichida qayta to'langan bo'lsagina aytmaydi (keyingi kuni to'langan bo'lsa, qaytarish yopilgan kunida qoladi, qayta olingan
  kun esa `refunds.taken_again` da aytadi). Schyot bo'lingan bo'lsa ham qoida bitta (`SoldOnce`): har to'lovdan keyin do'konda turgan
  ulush oldingi eng ko'pidan qancha oshsa, o'sha schyot shuncha sotgan, qolgani oldin sotilganning takrori. Foyda (tushum, tannarx,
  chegirma), buxgalter faylidagi tannarx va kun hisobotidagi taomlar shu qoidadan; pul ustunlari hamma to'lov va qaytarishni sanaydi.
- **Javobsiz QR qaytarish haqida ogohlantirish.** X va Z da `refunds.pending_qr` (soni, summasi): shu smenada
  so'ralgan, provayder hali javob bermagan QR qaytarishlar. Bu **ogohlantirish**, smenani yopishga to'sqinlik
  qilmaydi (pul qaytgan bo'lsa qaytarish keyin o'zi yoziladi, yuqoridagi qoida bo'yicha).
- **Savdo kuni** — kalendar kunidan alohida (standart 05:00 dan 05:00 gacha, `branches.business_day_starts_at`),
  yarim tundan o'tadigan smenalar uchun. Hisobotlar va navbat raqami biznes kun bo'yicha.
- Z-hisobot egaga Telegram'ga (va push'ga) qisqa xulosa bilan yuboriladi.

### 2.4. Zallar va stollar

- Filialda bir nechta **zal** yoki **zona** (ichki zal, hovli, yozgi zona, VIP). Mavsumiy zona (yozgi, suv bo'yidagi
  so'rilar) mavsum tugaganda o'chiriladi (`is_active`) va xaritadan yo'qoladi, tarixi saqlanadi.
- Zalda **stol**lar: nomi/raqami, o'rinlar soni, turi (`table` — stol, `room` — xona yoki kabinka, `tapchan`),
  xaritadagi joyi.
- **Holatlar** (xaritada rang bilan): bo'sh; band (ochiq buyurtma bor); bron kutilmoqda (yaqin vaqtga bron bor);
  schyot chiqdi; N soatdan uzoq ochiq (chegara sozlanadi). To'langan stol darhol bo'shaydi.
- **Xona tarifi.** Xonaga yoki xona turiga (oddiy, katta, billiard xona) tarif bog'lanadi: kun turi bo'yicha narx
  (hafta ichi, dam olish, bayram), nol ham bo'lishi mumkin (`room_tariffs`, 2.7). Xonada minimal summa ham bo'lishi
  mumkin.
- Stolda bir yoki bir nechta ochiq buyurtma bo'lishi mumkin. Stolni yoki xonani **ko'chirish** va **birlashtirish**
  (`tables.manage`); stolni boshqa ofitsiantga o'tkazish — menejer. Bronda bir nechta xona banket uchun birlashtiriladi.
  Birlashtirishda qo'shilib ketgan buyurtmaning hali chop etilmagan ochiq schyotlari bekor bo'ladi (`void`; X to'lqini,
  audit): qatorlari endi qabul qiluvchi buyurtmada va o'sha yerda hisoblanadi. Uning chegirmasi va olib tashlangan
  xizmat haqi **o'tmaydi**: tasdiqlashdan oldin kassa yo'qoladigan summalarni va yangi jamini aytadi (L to'lqini,
  `merge-preview`); jurnalda `source_discount`, `source_waived` qoladi.
- **Bitta taomni boshqa stolga** (L ko'rigi, ega qarori; `tables.manage`, `POST /pos/orders/{uuid}/items/{item}/move`): qator
  yoki uning bir qismi boshqa ochiq zal buyurtmasiga yoki bo'sh stoldagi yangi hisobga ko'chadi. Oshxona holati, vaqtlari,
  kursi, izohi, qo'shimchalari, narxi va tannarxi bilan ketadi; oshxonaga qayta yuborilmaydi, ombordan qayta chiqmaydi (kombo
  tarkibi bilan). Mehmon raqami olib tashlanadi, bosqich — yangi hisobning keyingisi. Ikki buyurtmadan birining schyoti
  chop etilguncha erkin, keyin qatorni o'chirishdagi qoida: `orders.void_item` yoki menejer tasdig'i; boshqa ofitsiant qoidasi
  ikkala buyurtmaga ham (bitta tasdiq yetadi). Taom to'lanayotgan schyotda bo'lsa — 409 `paid_bill_affected`. Foizli chegirma va
  xizmat haqi ikkalasida qayta hisoblanadi, summali chegirma ko'chmaydi. Bo'shagan buyurtma jimgina yopiladi (birlashtirishdagidek),
  bron, to'lov, xona puli yoki minimal summa bo'lsa ochiq qoladi; yagona taom bo'sh stolga ketsa butun buyurtma ko'chadi.
  Hisobning bir qismi to'langan bo'lib, to'lanmagan qoldig'i ko'chsa yoki o'chirilsa, to'lanmagan schyotlar `void` bo'ladi va buyurtma
  odatdagidek to'langan bo'lib yopiladi (`OrderCloser`; chek kutilayotgan bo'lsa — chek kelgach). Oflayn o'chirilganda — kassaning
  navbati bo'shagach.
  Bo'shab yopilgan hisobning chegirmasi (foizlisi ham) va olib tashlangan haqlari yangi hisobga o'tmaydi: birlashtirishdagidek
  kassa va ofitsiant ilovasi buni yangi jami bilan oldin aytadi (`ask_lost`, 409 `move_loses`), jurnalda `lost_discount`,
  `lost_waived` qoladi.
  Jurnal: `pos.item_moved_out` va `pos.item_moved_in`. Faqat onlayn (LAN'da ham yo'q): ikkinchi hisobning holatini faqat server biladi.
- Zal yoki zona xizmat haqi va joy narxini o'zgartira oladi (masalan, VIP yoki kabinkada boshqa foiz, o'z-o'ziga xizmat
  zonasida 0%; `service_fee_settings.hall_id`).
- Stolsiz rejim (choyxonaning bronsiz kassasi, osh markazi, fast food) uchun zal ishlatilmaydi, buyurtma "olib ketish"
  yoki "zalda, stolsiz" bo'ladi.

### 2.5. Barcha kanallardan bitta navbat

Kassa ekranida bitta ro'yxat: POS buyurtmalari, Telegram Mini App, mobil ilova va (keyinchalik) agregatorlar. Har
birida kanal belgisi, turi (zal, olib ketish, yetkazish), holati va vaqti.

- Telegram/mobil buyurtma `new` holatda kelsa, kassir uni **qabul qiladi** yoki **rad etadi** (`orders.manage`;
  rad etish va bekor qilish `orders.cancel`). Click/Payme bilan to'langan buyurtma server tomonidan avtomatik
  `accepted` bo'ladi.
- Qabul qilingan onlayn buyurtma KDS'da paydo bo'ladi, oshxona markasi esa filialning "chop etuvchi" kassasidan (2.8,
  2.11) chiqadi — kassada, panelda, Telegram'da, hamkor ilovasida yoki o'zi qabul qilinganidan qat'i nazar. Qabul
  qilgan kassirga faqat bo'ladigan narsa aytiladi: marka qaysi kassadan chiqadi, ekranda ko'rinadi yoki hech qayerdan
  bilinmaydi.
- Yangi onlayn buyurtma kelganda ovoz (har buyurtmaga bir marta; onlayn to'langani darhol ochiq buyurtmalarga tushadi, unga ham) va belgi. To'lovi kutilayotgan onlayn buyurtma kassaga chiqmaydi va qabul qilinmaydi. Qabul qilinmagan buyurtma N daqiqadan oshsa, ogohlantirish.
- Agregator buyurtmasini qo'lda kiritish: kanal `aggregator`, tashqi raqam (`external_id`) majburiy.
- **Onlayn naqd olib ketish kassada to'lanadi** (L ko'rigi, 2-topilma). Telegram yoki mobil ilovaning `pickup` + `cash` buyurtmasi qabul qilingach
  kassada "Pulni olish" bilan bitta schyotga olinadi: naqd, karta, QR, aralash. Pul ochiq smenaga, kassa qutisiga, X va Z ga tushadi; X/Z da alohida
  qator "Onlayn buyurtma puli" (`online_orders`, tushum **ichida**). Sotuv cheki va fiskal chek kassadan (do'kon sotdi, pulni do'kon oldi;
  **buxgalter shuni tasdiqlasin**). Buyurtma `payment_status = paid`, `closed_at` bo'ladi, holati o'zgarmaydi: topshirish alohida qadam.
  Marketplace komissiyasi (10%) o'zgarmaydi. Savdo bir marta sanaladi (kun hisoboti, foyda, ko'chirma, ombor). Keyin bekor qilinsa pul kassadan
  qaytariladi: mijozga Telegram, push, bildirishnomalar va "Buyurtmalarim" da pulni ovqatxona qaytarishi (naqd yoki o'z hisobidan) aytiladi, "qaytardi"
  faqat kassa qaytargach; kassa ro'yxatida "Pul qaytarilmagan". Hali topshirilmagan buyurtmaning puli to'liq qaytarilsa (xato to'lov turi), schyot bekor bo'ladi va pul qaytadan olinadi (`payment_status =
  pending`, `closed_at` yo'q). Pulni olgan smena yopilgan bo'lsa, schyot bekor bo'lmaydi (`order_bills.reopened_at`): yopilgan kunning hisoboti,
  foydasi va ish haqi o'zgarmaydi, qaytarish va yangi to'lov bugun yoziladi, taom ikkinchi marta sotilmaydi va tannarxi ikkinchi marta olinmaydi. Buyurtma keyin bekor qilinsa ham yopilgan kunda sotilgan taom shu kunning sotuvi va tannarxi bo'lib qoladi
  (`order_items.voided_at` yozilmaydi; porsiya qoldiqqa qaytadi, oshxonaga "O'CHIRILDI" boradi). Pul olinmasdan topshirish **to'xtatilmaydi**: smenasi ochiq filialda kassa, panel, Mini App, hamkor ilovasi va Telegram buni aytadi, buyurtma
  topshirilgan biznes kuni "Bugun yopilgan" da pulini olish uchun turadi (qachon buyurtma qilingani farqsiz; kun almashganda filialning hamma ochiq
  smenasi o'sha kunniki bo'lsa, ular yopilguncha). Hisobotning onlayn qismi ham naqd olib ketishni topshirilgan kunga yozadi (`HandOver`), boshqasini
  buyurtma berilgan kunga: yuborilgan kun hisoboti keyin o'zgarmaydi. Yetkazish buyurtmasining naqdi kuryer yo'li (PHASE7 K2). **Offlayn olinmaydi**:
  server buyurtmani shu orada bekor qilgan yoki boshqa kassa pulini olgan bo'lishi mumkin; kassa buni aytadi va navbatga hech narsa yozmaydi.
- **Bugun yopilgan buyurtmalar** (L ko'rigi, 8-topilma). Navbatda va Tez kassa ekranida (tepadagi tugma) bir xil ro'yxat: hammasi aylantirib
  ko'riladi, tepada raqam maydoni (talon raqami, buyurtma kodi, offlayn raqam; aynan mos kelgani birinchi). Shu yerdan chek nusxasi, qaytarish,
  bekor qilish. Server bir so'rovda 300 ta beradi; ko'p bo'lsa raqam serverdan qidiriladi (`GET /pos/orders?scope=closed&q=`, butun biznes kun).
  Offlayn: oxirgi o'qilgan ro'yxat (vaqti yoziladi), shu kassada keyin to'langanlar va offlayn yopilganlar, oxirgi 24 soat; mijoz ma'lumoti
  saqlanmaydi. Chek nusxasi schyoti kassada bor buyurtmaga; boshqa kassa yopgani offlayn ochilmaydi (kassadagi eski schyoti "to'lanmagan" bo'lishi mumkin).

### 2.6. Buyurtma tuzish

- Menyu: kategoriyalar, katta tugmalar, qidiruv, "tez-tez sotiladigan" panel. Narxlar **kanal narxi** bo'yicha
  (`channel_prices`: `pos_hall`, `pos_takeaway` uchun alohida narx yoki yashirish).
- **Modifikatorlar:** majburiy/ixtiyoriy guruhlar, min/max, narx qo'shimchasi — mavjud qoidalar
  ([MENU.md](MENU.md), 1-bo'lim).
- **Vazn va kasr:** kg/l taomlar uchun raqam klaviaturasi (`0.5`, `1.2`), qadam va minimal miqdor; donali taom butun.
  Kasr porsiya (1 / 0.75 / 0.7 / 0.5 / 2) — alohida variantlar, qozondan `batch_consumption` bo'yicha oladi. Tarozi
  integratsiyasi — keyinroq.
- **Birlik yorlig'i.** Choyxonada "1 kg osh" ko'pincha 1 kg guruchdan pishgan osh, osh markazida esa tayyor oshning
  og'irligi. Shuning uchun variantda yorliq bor: "kg (guruch)" yoki "kg (tayyor)" (`product_variants.unit_label`); u
  ekranda, schyotda va chekda ko'rinadi. Sifat darajalari (lazer, devzira; oddiy, birga-bir, sergo'sht), N kishilik set
  va lagan — variantlar.
- **"Xizmat" turidagi mahsulot** (`products.kind = service`): oshpaz xizmati, osh damlash (mijoz mahsulotidan), qozon
  yoki oshxona ijarasi, banket zali. Zaxiradan va qozondan ayirmaydi, oshxonaga marka chiqarmaydi (sozlanadi), MXIK
  xizmat guruhidan (4.3). Mijozning o'z mahsuloti chekka kirmaydi.
- **Choy va non** markasiz beriladi va ko'pincha hisobsiz qoladi. Shuning uchun: ekranda choy va non uchun **tez
  tugmalar**; yoki filial sozlasa, mehmon soniga qarab **avtomatik "choy-non" qatori** (`auto_guest_items`, 2.7).
- **Bosqichlar.** Xona hisobiga taom bir necha marta qo'shiladi (choy → salat va six → osh → yana choy). Har bir
  qo'shish — bosqich (`round_no`), vaqti va kim qo'shgani bilan.
- **Qozon/partiya:** qozon bo'yicha sotiladigan taomda qolgan porsiya katta raqam bilan ko'rinadi; 0 bo'lsa taom
  Telegram menyusida darhol yopiladi, kassa va ofitsiant esa "Tugadi" bosilguncha sotaveradi ([MENU.md](MENU.md) §4).
- **Stop-list:** "tugadi" belgisi va sababi ko'rinadi; tanlab bo'lmaydi.
- **Fiskal rejimda** MXIK kodi yo'q taom yoki xizmat sotilmaydi (4.3).
- Har bir qatorga izoh ("piyozsiz"), mehmon raqami (hisobni bo'lish uchun), **"hozir yuborish" yoki "ushlab turish"**
  (kurs: keyinroq yuborish; oldindan buyurtma qatori muddati bilan ushlab turiladi).
- Mehmonlar soni (xona puli yoki minimal summa "kishi boshiga" bo'lsa, choy-non avtomatik qatori bo'lsa majburiy).

### 2.7. Xona puli, minimal summa, xizmat haqi va joy narxi

- Mavjud sozlamalar (`service_fee_settings`): xizmat haqi foizi (0–30) va joy narxi (kishi boshiga yoki stol uchun),
  kanallar bo'yicha (standart faqat `pos_hall`). Telegram buyurtmalariga hech qachon qo'llanmaydi. 3-bosqichda zal
  bo'yicha almashtirish qo'shiladi (`hall_id`).
- **Xona puli** xona tarifidan olinadi (`room_tariffs`: xona yoki xona turi × kun turi — hafta ichi, dam olish,
  bayram). Nol bo'lishi mumkin; kishi boshiga model ham qoladi (mavjud `per_person`). Xona hisobi ochilganda **avtomatik
  qator** bo'lib qo'shiladi (`orders.room_fee_amount`). Soatbay xona tarifi va taymer — keyin (R5).
- **Minimal summa** ("obyazalovka") — xona uchun yoki kishi boshiga (`dining_tables.min_spend`, `min_spend_mode`).
  Brondan ochilgan buyurtmada (`orders.booking_id`, birlashtirishdan keyin ham) bronda mehmon bilan kelishilgan
  `bookings.min_spend` amal qiladi (butun bron uchun; xonanikidan katta yoki kichik bo'lsa ham), bronda yo'q bo'lsa —
  xonaniki. Bron tasdig'idagi "Minimal summa" bilan bitta qoida (`DiningFeeCalculator::minimumSpend`). Taomlar
  yetmasa, schyotda **farq qatori** chiqadi (`orders.min_spend_topup_amount`). Uni olib tashlash faqat menejer
  PIN'i bilan.
- **Choy-non kishi boshiga.** Filial sozlasa, mehmon soniga qarab avtomatik qator (`auto_guest_items`): masalan, har
  mehmonga choy va non. Mehmon soni o'zgarsa qator ham o'zgaradi.
  Mehmon soni o'zgarganda faqat **yetishmayotgani** qo'shiladi (X to'lqini, audit): buyurtmadagi avtomatik choy-non
  qatorlari (o'chirilganlari ham — mehmon bir marta rad etgan) hisobga olinadi, shuning uchun 4 → 2 → 4 mehmon
  ikkinchi marta choy-non qo'shmaydi; 4 → 2 → 6 faqat ikki kishilikni qo'shadi. Mehmon kamaysa hech narsa olinmaydi.
  Oshxonaga yuborilgan va o'chirilgan qatorlar, internetsiz ochilgan buyurtma, ikki qurilmadan ketma-ket o'zgartirish
  (eskirgan `version` — 409) va bir xil Idempotency-Key bilan takror uchun ham shunday (`PosGuestLinesTest`). Mehmon
  soni internetsiz o'zgartirilmaydi (bunday sinxron amali yo'q; soni faqat buyurtma ochilganda yoziladi).
- **Oldindan e'lon qilinadi.** Xizmat haqi, xona puli va minimal summa menyuda, e'londa va **bron tasdig'i matnida**
  aniq summasi yoki foizi bilan aytiladi (Raqobat qo'mitasi talabi: oldindan e'lon qilish, majburlamaslik, ko'rsatilmagan
  xizmat uchun pul olmaslik).
- **Bron tasdig'i (P3-38).** Mehmonga bitta matn boradi: joy va manzil, sana va vaqt, xona va mehmonlar soni,
  **xona puli** (xona tarifi bron kunining turi bo'yicha — hafta ichi, dam olish, bayram; bayramlar filial
  sozlamasidan; buyurtma keyin xuddi shu qoida bilan hisoblaydi), minimal buyurtma (bronniki, bo'lmasa xonaniki;
  buyurtma ham shu summani oladi),
  xizmat haqi foizi va joy narxi (xona zalining sozlamasi; `service_charge_rules` moduli yoqilgan bo'lsa — bron
  mehmonlari soni bilan zal buyurtmasi qoidalari bo'yicha, 18.1: zal foizi, katta guruh foizi "20% (8 va undan ko'p
  mehmon)", joy narxi o'rniga "Joy puli (kishi boshiga)", stolovaya 0%), oldindan buyurtma, olingan bo'nak (qaytarilgani ayirilib),
  filialning bekor qilish qoidasi, filial telefoni va bron raqami. Xona hali belgilanmagan bo'lsa "Xona: keyin
  belgilanadi", xona puli aytilmaydi. Yuborish: mehmon do'kon botida bo'lsa Telegram, bo'lmasa filial yoqqan bo'lsa SMS
  (pulli, standart o'chiq), aks holda kassir matnni nusxalab o'zi yuboradi yoki chop etadi. Bron tasdiqlanganda o'zi
  ketadi (filial sozlamasi `booking_confirmation.auto_send`, standart yoqilgan); keyin bron o'zgarsa qayta o'zi
  ketmaydi — kassir qo'lda qayta yuboradi. Bronda oxirgi yuborilgan vaqt va yo'l ko'rinadi. API: docs/API.md
  "Bron tasdig'i".
- Schyotda va chekda har biri **alohida qator**, chekda o'z MXIK kodi bilan (4.3); schyot pastida "Xizmat haqi X%"
  yozuvi.
- Mehmon e'tiroz bildirsa, xizmat haqi yoki xona puli sabab bilan olib tashlanadi (`orders.discount`, jurnalga
  yoziladi, egaga ogohlantirish).
- Choy puli (ofitsiantga) — tushum emas, xizmat haqidan **alohida** maydon (ofitsiant hisobotida ko'rinadi, 2.13).

### 2.8. Oshxonaga yuborish, KDS, marka

- "Yuborish" bosilganda yuborilmagan qatorlar **sexlar** bo'yicha (oshxona, bar, osh tarqatish va h.k.) bo'linadi:
  har bir sexning **printeriga marka** chiqadi va/yoki **KDS ekraniga** tushadi. Qaysi taom qaysi sexga —
  kategoriya yoki taom bo'yicha sozlanadi.
- Markada: buyurtma/stol raqami, ofitsiant, vaqt, taomlar, modifikatorlar, izohlar, kurs.
- Yuborilgan taom o'chirilsa — o'sha sexga **"O'CHIRILDI"** markasi chiqadi va KDS'da qizil belgi.
- **Marka hamma yo'ldan chiqadi, har biri bir marta** (L sharhi). Kassaning o'zi yuborgan yoki o'chirgan taom markasini
  o'sha kassa chiqaradi. Qolgan hammasi — ofitsiant ilovasi yoki vebdan yuborilgan taom va kurs, onlayn buyurtma,
  vaqti kelgan oldindan buyurtma, boshqa joydan bekor qilingan taom va buyurtma, boshqa stolga ko'chirilgan yoki
  birlashtirilgan buyurtma (**"STOL O'ZGARDI"**, "Qaytadan tayyorlamang!"), kassa printeri yetmaydigan sex — serverda
  **so'rov** bo'lib saqlanadi (`pos_kitchen_ticket_requests`), bitta kassa uni oladi va chiqaradi: printer ulangan
  kassa, u bo'lmasa "chop etuvchi" kassa, u ham bo'lmasa lokal tarmoq markazi. Marka olingan paytdagi holat bilan
  chiqadi: hali chiqmagan taom o'chirilsa, u markadan tushadi; stol o'zgarsa, yangi stol yoziladi; buyurtma bekor
  bo'lsa, marka chiqmaydi.
- **Bitta taom boshqa stolga ko'chsa** (2.1), markasi qog'ozda bo'lgan har bir sexga bitta qisqa marka: **"KO'CHIRILDI"**,
  "Qaytadan tayyorlamang!", taom va ko'chgan miqdor, qaysi stoldan qaysi stolga; komboda faqat shu sexning tarkibi. Taomni
  ko'chirgan kassaning o'zi chiqaradi (printeri yetsa), telefondan ko'chirilganini — so'rovni oladigan kassa. Markasi hali
  chiqmagan taom yangi stolga oddiy marka bo'lib chiqadi. Yuborilmagan va berilgan taomga marka chiqmaydi; tayyor, lekin
  hali berilmaganiga chiqadi. Yangilanmagan kassa shu markani "STOL O'ZGARDI" sarlavhasi bilan chiqaradi. Oxirgi taom bo'sh
  stolga ko'chsa, butun buyurtma ko'chadi: "STOL O'ZGARDI".
- **Vaqt chegarasi.** So'rov **20 daqiqadan** eski bo'lsa o'zi chiqmaydi (kassa o'chiq turgan bo'lsa, berib bo'lingan
  taomlar markasi yog'ilib ketmaydi). Vaqtiga buyurtmada bu vaqt taom kerak bo'lgan paytdan sanaladi: 9:00 ga olib ketish
  oshxona vaqti (8:20) da so'raladi, kassa 8:45 da yoqilsa ham marka o'zi chiqadi. Kassa **2 daqiqa** ichida olmasa, filialning boshqa kassalari biladi. Olib, bir daqiqa
  ichida "chiqdi" demasa (o'chdi, sekin) yoki uzib qo'yilgan bo'lsa, boshqalar ko'pi bilan 2 daqiqada biladi: «Kassa 1» olgan,
  chiqqani noma'lum. Bunday marka boshqa kassadan faqat kassir **Chiqarish** ni bosganda chiqadi. Chiqmagan
  marka kassada "Oshxona cheki chiqmadi" lentasida turadi (3 soatgacha): kassir **Chiqarish** yoki **Yopish** ni bosadi.
- Marka 2 daqiqadan beri hech bir kassadan chiqmasa (yoki uni olgan kassa jim tursa), ofitsiant ilovasi, brauzerdagi
  ofitsiant sahifasi va panel ham bir qator bilan aytadi: "Oshxona cheki chiqmayapti: kassani tekshiring" (bir necha filialni
  ko'radigan odamga — filial nomi bilan). Marka chiqsa yoki kassir uni yopsa, qator bir daqiqa ichida o'zi yo'qoladi.
- Internet uzilganda ofitsiant LAN orqali yuborgan taom markasini markaz kassa darhol chiqaradi va navbatga shunday deb
  yozadi (`printed_on_lan`): server uni qayta so'ramaydi. Uzilish boshida markaz 8 soniya serverni kutadi (yo'ldagi
  yuborish tugashini ham); keyin o'zi chiqarsa, navbat bilan birga aytadi (`printed_tickets`) va chop etuvchi kassa boshqa
  kassa bo'lsa ham marka bir marta chiqadi. Ofitsiant javobi kelmagan so'rovni qayta yuborsa (internet yoki LAN orqali),
  oldin chiqqan marka qayta chiqmaydi. Bitta holat qoladi: server so'rovni oldi, javobi yo'qoldi, chop etuvchi **boshqa**
  kassa markani chiqarib bo'ldi va internet shu soniyalarda uzildi — markaz buni bila olmaydi va markani ikkinchi marta
  chiqaradi (taom umuman pishmay qolganidan ko'ra).
  Oshxonaga yuborilgan taom internetsiz o'chirilmaydi (kassada ham, LAN orqali ham rad etiladi: menejer tasdig'i kerak),
  shuning uchun uzilish paytida "O'CHIRILDI" markasi bo'lmaydi; internet tiklangach o'chirilsa, odatdagidek chiqadi.
- **Kombo** qatorining o'z sexi yo'q: marka uning tarkibi pishadigan har sexdan chiqadi, har birida faqat o'sha sexning
  tarkibi. **Sexsiz taom** umumiy oshxona printeridan chiqadi; u yo'q, lekin har faol sexning o'z printeri bor filialda —
  birinchi sex printeridan. Hech biri bo'lmasa, panel va kassa "sexsiz taomlar hech qayerda chiqmaydi" deb aytadi.
- Sexda faol printer bo'lmasa, so'rov ochilmaydi. Printersiz filialda hech narsa o'zgarmaydi.
- KDS: har bir qator `yuborildi → tayyor → berildi`; oshpaz "tayyor"ni qator yoki butun buyurtma bo'yicha bosadi
  (`kitchen.manage`); xato bosilgan "tayyor"ni qaytarish (recall). Kutish vaqti rang bilan (sariq/qizil chegaralar
  sozlanadi). Qozon qoldig'i paneli (`batches.manage`).
- **Oldindan to'langan stol** (X to'lqini). Zal buyurtmasi taomlari hali pishayotgan paytda to'lansa (buyurtma
  yopiladi, stol bo'shaydi), pishayotgan qatorlar KDS'dan **yo'qolmaydi**: holati o'zgarmaydi (`sent`), chipta stol
  nomi va "To'langan" belgisi bilan qoladi, kutish soati to'xtamaydi; oshpaz odatdagidek "tayyor" bosadi yoki xatosini
  qaytaradi (yopilgan buyurtmada ham ishlaydi), o'chirilgan qator chiqib ketadi. To'lov paytida allaqachon tayyor
  bo'lgan qatorlarga tegilmaydi. KDS qayta ochilganda ham, internetsiz to'lanib keyin sinxronlangan buyurtmada ham
  shunday (sinxronlash to'lovni yozganda qatorlarni "tayyor" qilmaydi; lokal ko'prikdan kelgan `kitchen.bump` yopilgan
  buyurtmaga ham qo'llanadi). To'lov va smenani yopish bunga bog'liq emas va hech qachon to'xtamaydi.
  **Qator umrining oxiri:** bosilmagan qator to'lovdan keyin `ORDERS_KDS_CLOSED_COUNTER_MINUTES` (240 daqiqa)
  ko'rinadi — yopilgan kassa raqami bilan bir xil oyna. Shundan keyin u ekrandan chiqadi va "tayyor" bosib
  bo'lmaydi (422); qator bazada `sent` holatida qoladi (hisobotda "berilmagan" bo'lib ko'rinadi), hech narsa
  o'chirilmaydi. Lokal ko'prikdagi KDS doskasi ham to'langan chiptani shu oynadan keyin olib tashlaydi.
  **Internetsiz to'lov:** oyna va kutish vaqti to'lovning o'z vaqtidan (kassa vaqti, `payments.offline_paid_at`;
  internetsiz ochilgan buyurtmada kutish — `offline_created_at` dan) sanaladi, navbat serverga yetgan paytdan emas.
  To'lov serverga 60 daqiqadan kech yetsa (mehmonlar allaqachon ketgan), qatorlar avvalgidek to'lov bilan "tayyor"
  bo'ladi va chipta qayta chiqmaydi. Yopilishidan 2 kundan oldin ochilgan buyurtma ham saqlanmaydi (so'rov u
  yoqqa qaramaydi). To'langan buyurtma qaytarilib bekor qilinsa, chipta boshqa bekor qilingan buyurtma kabi ketadi.
  **Ro'yxat chegarasi (200):** avval hali ochiq buyurtmalar olinadi, to'langan stol chiptalari keyin — unutilgan
  chiptalar jonli buyurtmani ro'yxatdan siqib chiqarmaydi; ekranda tartib avvalgidek vaqt bo'yicha. So'rov narxi:
  filial + ochilgan vaqt bo'yicha mavjud indeks bilan chegaralangan, yangi indeks yoki jadval yo'q (`payments` ga
  buyurtma bo'yicha indeks bilan qaraladi). Yig'ish (expo) ekrani zal stol buyurtmalarini ilgari ham olmagan —
  o'zgarmadi. Ofitsiantning "berildi" belgisi yopilgan buyurtmada qo'yilmaydi (422 `order_closed`, har qanday
  yopilgan buyurtmadagidek): erta to'langan stolning qatori `ready` da qoladi.
- Barcha kanallardan kelgan buyurtmalar (Telegram ham) KDS'da bitta oqimda, kanal belgisi bilan.
- Muddatli qatorlar (oldindan buyurtma, `due_at`) oshxonaga mehmon kelganda emas, muddatidan oldin, KDS'dagi alohida
  vaqt navbatida chiqadi (6.4).

### 2.9. Schyot, hisobni bo'lish, to'lov

- **Schyot (pre-check)**: mehmonga beriladigan, fiskal bo'lmagan oldindan hisob. Unda taomlar, xona puli, minimal
  summa farqi, xizmat haqi va joy narxi alohida qatorlarda, chegirma, olingan avans, to'lanadigan qoldiq, jami,
  **kishi boshiga summa** (jami ÷ mehmonlar soni). Qog'ozda sarlavha o'rnida **"Hisob #21"**; "Bu fiskal chek emas" yozuvi
   egasining qarori bilan olib tashlangan (01.01.2027).
- **Qog'ozdagi raqam**: buyurtmaning kunlik raqami ("#21", `queue.number`) hisobda, sotuv va oshxona chekida turadi;
  sotuv va qaytarish chekida buyurtma kodi ham ("Buyurtma: POSK7M2QX") mayda yoziladi. Kunlik raqamsiz buyurtmada
  (internetsiz ochilgan, onlayn) uning o'rnida kod turadi.
- Birinchi schyot chiqqandan keyin buyurtma **qulflanadi**: taom qo'shish mumkin (yangi schyot kerak bo'ladi), lekin
  o'chirish va chegirma faqat menejer tasdig'i bilan (kassirning o'z chegirma chegarasi ham endi ishlamaydi).
  Schyotni qayta chiqarish — `pos.reprint_bill`, "NUSXA" belgisi bilan (P3-37: kassir ham, menejersiz). Buyurtma
  schyotdan keyin o'zgargan bo'lsa (taom, chegirma), eski schyot ham, uning nusxasi ham chiqmaydi (`order_changed`):
  schyot qayta tuziladi.
- **Chegirma** (P3-37, `POST /pos/orders/{uuid}/discount`): butun buyurtmaning taomlariga, foiz yoki summa, sabab bilan.
  Foiz foizligicha qoladi: taom qo'shilsa yoki o'chirilsa, qayta hisoblanadi; summa taomlar summasidan oshmaydi.
  Chegirma butun so'mgacha yaxlitlanadi; xizmat haqi chegirmadan keyingi summadan olinadi. Schyotlarga taomlar
  summasiga proporsional bo'linadi, fiskal chekda har bir taom qatori chegirmadan keyingi summada, chek jami schyot
  jamiga teng; X va Z hisobotida "Chegirma" (chegirmali schyotlar soni va summasi). Qiymat 0 — chegirmani olib
  tashlash. Internetsiz rejimda chegirma: 5.2 (M5 S2, menejer PIN'isiz, hamma uchun kassir chegarasigacha).
- **Hisobni bo'lish:** (a) taom bo'yicha (qatorlarni bir nechta schyotga taqsimlash, kasr miqdor ham), (b) mehmon
  bo'yicha (qatordagi mehmon raqami), (c) teng N ulushga: har ulush filial qadamining (`split_step`,
  standart 100 so'm) butun soni, qoldiq birinchi schyotda; ulush qadamdan kichik bo'lsa — so'mgacha (juda kichik summada
  tiyingacha). Schyotlar yig'indisi doim buyurtma summasiga teng. Xona puli, xizmat haqi va
  joy narxi schyotlar orasida proporsional bo'linadi. Har bir schyot alohida to'lanadi va **har biri alohida sotuv
  cheki** oladi.
- **To'lov** (`pos.take_payment`): bitta schyotga bir nechta to'lov turi (aralash; chekda to'lov shakli "aralash"):
  - **naqd** (`cash`) — berilgan summa va qaytim hisoblanadi;
  - **karta** (`card`) — bankning **alohida** terminali, kassir summani o'zi teradi va "to'landi"ni tasdiqlaydi. Karta
    turi va terminal tranzaksiya raqami **majburiy** (chek rekvizitlari talabi);
  - **QR** (`qr`) — P6-41/P6-42 (modul `qr_payments`, har tarifda): **dinamik QR** schyot qarziga (yoki aralash
    to'lovning QR qismiga) — Click (do'konning o'z Click hisobi, SHOP API Prepare/Complete), Payme (do'konning o'z
    kassasi, Merchant API) yoki **UzQR** (`UzQrGateway` drayveri, `fiscal_settings.uzqr.driver`: Wave P `uzqr_operator`
    — UzQR operatori API'si, **har kassaning o'z API kaliti** bilan (restoran uzqr.uz da har kassaga dinamik QR va kalit
    yaratadi, egasi panelda kiritadi) va do'kon STIRi; kalitsiz kassa UzQR'ni taklif qilmaydi va so'rasa oddiy xabar
    oladi, boshqa usullar ishlayveradi; operator javob bermasa ham shunday; sinov stendida `sandbox`). UzQR to'lovi
    chekda **bank kartasi** to'lovi (RRN bilan), sotuv cheki fiskallashgach uning havolasi UzQR'ga yuboriladi (navbatda,
    sotuvni kutdirmaydi). Kassir QR'ni schyotga chop etadi va mijoz ekraniga yuboradi; mijoz
    to'lagach provayder o'zi tasdiqlaydi (kassir hech narsa bosmaydi): schyot `qr` to'lovini oladi (`reference` —
    provayder tranzaksiyasi), bir marta (takroriy callback — hech narsa), QR yaratilgan smenaga (yopilgan bo'lsa —
    kassaning ochiq smenasiga, yo'q bo'lsa rad). Summa tiyinigacha mos bo'lishi shart. Schyotga bitta kutilayotgan QR:
    yangisi eskisini, schyot o'zgarishi (qayta tuzish, bo'lish, boshqa to'lov, chegirma) uni bekor qiladi; vaqti
    (filial sozlamasi, 1–30 daqiqa, standart 5) o'tsa `expired` — provayder to'lashni boshlagan QR yana 10 daqiqa kutadi
    (Payme tranzaksiyasi yaratilgan bo'lsa — Payme'ning o'z kutish oynasi, 12 soat: kech tasdiq qabul qilinadi, kassada
    "Mijoz to'lamoqda"; Click Complete xato bilan kelsa ushlanish bo'shaydi; UzQR muddat tugashidan oldin shlyuzdan
    so'raladi, kech "to'langan" qabul qilinadi yoki schyot ololmasa solishtirish uchun belgilanadi — `paid_unmatched`;
    review P6W4 C5, C9, C10). Wave P review 11: bizda yopilgan UzQR (muddati o'tgan, kassir bekor qilgan, yangi QR bilan
    almashgan) operator uni hal qilmaguncha — bekor qilishni tasdiqlab, muddati o'tib — server tomonidan so'rab
    turiladi (operator javob bermasa ham, kamayib boruvchi tezlikda, to'xtamay); "to'langan" kelsa muddati o'tgani
    vaqt chegarasisiz schyotga yoziladi, bekor qilingani `paid_unmatched` bo'ladi va egasiga xabar boradi (kassa uchun
    o'zgarish yo'q: kassa yopilgan QR uchun hech narsa qilmaydi, to'lov kelsa schyot realtime/so'rovda yangilanadi).
    Kassa kaliti almashtirilsa yoki o'chirilsa, avval yaratilgan QR o'z kaliti bilan tugaydi. UzQR to'lovi smart-kassa
    bank terminali solishtiruvida bank terminali puli hisoblanmaydi. UzQR `sandbox` shlyuzi faqat sinov stendida
    (`QR_PAYMENTS_SANDBOX` yoki `QR_PAYMENTS_SIMULATE_DRIVERS=uzqr`) tanlanadi (S3).
    Bekor qilingan, eskirgan yoki schyot qabul qila olmaydigan QR uchun callback provayder xato kodi bilan rad etiladi —
    pul olinmaydi (Click Complete xatosida to'lovni qaytaradi, Payme tranzaksiyani o'z vaqti tugagach bekor qiladi).
    **Fiskal chekni Rizqim chiqaradi**: Click fiskal ma'lumoti (`SubmitClickFiscalData`) yuborilmaydi, Payme
    `CheckPerformTransaction` `detail` siz javob oladi va `SetFiscalData` yozilmaydi (4-bo'lim, ikki marta chek yo'q).
    Internetsiz dinamik QR yo'q — oddiy xabar, **statik QR** kassir qo'lda tasdiqlaydi (avvalgidek). Qaytarish — 2.10;
  - **avans** (`prepayment`) — bron avansidan ayirish (`AdvanceLedger`). Yopishda avtomatik taklif qilinadi. Sotuv cheki
    baribir **to'liq summaga** chiqadi, avans qismi unda "oldindan to'langan" deb belgilanadi (4.4);
  - **nasiyaga yopish** (`account`) — telefon bilan aniqlangan mijoz yoki guruh hisobiga, limit ichida, har doim
    menejer tasdig'i bilan (`CustomerAccountLedger`). Kassaga pul tushmaydi. Sotuv cheki to'liq summaga chiqadi, qarz
    to'langanda kredit cheki (4.4).
    **Korxona hisobi** (P6-44, modul `corporate_accounts`, Asosiy+; stolovaya profilida yoqiq): hisob turi `corporate`,
    xodimlari **talon** — xodimning kodi (QR chop etilgan kartochka yoki beydj; kassada skanerlanadi yoki teriladi) yoki
    telefoni bilan topiladi. Xodimning **kunlik limiti** (summa) va/yoki **kuniga ovqat soni** (abonement), korxonaning
    **oylik limiti** va kredit limiti filialning **biznes kuni** bo'yicha (Asia/Tashkent, kun `business_day_starts_at` dan,
    standart 05:00) serverda, hisob qulfi ostida tekshiriladi; kassaga kunda qancha qolgani ko'rsatiladi. Korxona hisobida
    menejer tasdig'i ega yoqsagina so'raladi (standart — kassir o'zi yozadi). Sotuv cheki to'liq summaga, korxona qismi
    kredit (nasiyadek); qaytarish xodimning kunini qaytaradi. Kuniga ovqat soni **buyurtma** bo'yicha (bo'lingan
    buyurtmaning schyotlari — bitta ovqat; ovqat buyurtma to'liq qaytarilgandagina qaytadi). Qaytarish hech qachon "qarz
    to'langan" deb rad etilmaydi (nasiyada ham): qoldiq manfiy bo'ladi — **ortiqcha to'lov**, keyingi yozuvlardan ayiriladi.
    Talon ishlatilib tugamaydi — yo'qolsa ega yangi kod beradi. Kassada xodimni topish modul o'chirilsa ham ishlaydi (mavjud
    hisobga yozish to'xtamaydi); telefon bilan topilganda talon kodi niqoblangan. Internetsiz korxona hisobiga yozilmaydi
    (limitlar serverda) — oddiy xabar, naqd/karta qoladi. Oy oxirida "xodim × kun" hisoboti, Excel va hisob-faktura
    qisqachasi (panel, `reports.view`; `customer_accounts.manage` siz — talon kodlari, STIR va telefon niqoblangan;
    filialga bog'langan o'quvchi do'kon bo'yicha hisobning faqat o'z filiali yozuvlarini ko'radi);
  - **sovg'a sertifikati** (`voucher`, P6-43) — kod (`XXXX-XXXX-XXXX` yoki QR) bo'yicha, ko'pi bilan sertifikat qoldig'i;
    bitta sertifikat bitta schyotda bir marta, qoldiq sertifikat qatori qulfi ostida kamayadi (ikki kassa birdan — biri
    o'tadi). Bloklangan, to'liq ishlatilgan yoki muddati (oxirgi biznes kuni `valid_until`) o'tgan sertifikat to'lamaydi.
    Sotuv cheki **to'liq summaga**, sertifikat qismi "oldindan to'langan" (`prepayment`, sertifikat sotilgandagi shaklda) —
    bron avansidek. Bunday schyotni qaytarish pulni **sertifikatga** qaytaradi, naqd emas: muddati o'tgan sertifikat
    qaytarish kunidan 30 kunga uzaytiriladi, bloklangani bloklangan qoladi (summa unda, menejer hal qiladi);
  - **P2P o'tkazma to'lov turi emas** (0-bo'lim); kassir ekranida o'rniga QR taklif qilinadi.
  Bank terminaliga summani avtomatik yuborish — keyingi bosqich (ochiq protokol yo'q).
- **Sovg'a sertifikatini sotish** (P6-43, modul `vouchers`, Asosiy+): menyudan tashqari sotuv — qiymat (butun so'm), naqd,
  karta yoki QR, ixtiyoriy xaridor (ism, telefon — ro'yxatlarda niqoblangan) va muddat (standart 1 yil). Pul terminalning
  ochiq smenasiga tushadi; **bo'nak (ADVANCE) cheki** chiqadi (`deposit` xizmati MXIK'i, qator nomi "Sovg'a sertifikati
  (avans)") — bu tushum emas: X/Z da sotuvdan alohida ("Sertifikatlar: sotildi"), naqdi kutilgan naqdga qo'shiladi.
  Sertifikat kodi va QR bosiladi (do'kon, kod, qiymat, muddat). Chegirma vaucheri — do'konning **promo-kodi** buyurtmaga
  (`POST /pos/orders/{uuid}/promo`): chegirma sababi `promo:<KOD>`, kassir limiti ishlamaydi, bitta buyurtmaga bitta kod,
  ishlatish onlayn buyurtmalardek sanaladi; chegirma har qator o'zgarishida koddan qayta hisoblanadi (qiymat yoki foiz, kod
  chegarasi, ko'pi bilan taomlar), taomlar kod minimumidan tushsa kod olib tashlanadi (audit, kassada oddiy izoh); kod
  kiritish xodim va terminal bo'yicha daqiqasiga 10 marta. Sertifikat va promo-kod **faqat onlayn** (internetsiz — oddiy
  xabar, naqd/karta qoladi). Bo'nak cheki chiqmasa, u 3 kun davomida soatma-soat o'sha chek sifatida qayta yuboriladi. Ega:
  "Sertifikatlar" sahifasi — ro'yxat, tarix, bloklash (`vouchers.manage`, audit), davr hisoboti (sotildi, ishlatildi,
  qolgan majburiyat — biznes kun bo'yicha) va Excel; `vouchers.manage` siz (faqat hisobot) kodlar niqoblangan.
- **Chek chiqmaguncha sotuv yopilmaydi.** Schyot to'langach backend sotuv chekini so'raydi (`FiscalIssuer`). Provayder
  javob bermasa, buyurtma **"fiskal kutmoqda"** holatida qoladi, chek navbatda qayta yuboriladi (4.5).
- Hamma schyot to'langan va cheklari chiqqan bo'lsa, buyurtma **yopiladi**: holati `delivered`, `payment_status =
  paid`, stol bo'shaydi.
- POS to'lovlari doim do'konga tushadi (`payment_owner = STORE`); platforma hisob-kitobi (settlement) yo'q.
  POS kanallaridan komissiya olinmaydi (tarif obuna orqali) — egasi tasdiqlaydi (14-bo'lim).

### 2.10. Bekor qilish, o'chirish, chegirma, qaytarish

| Amal | Shart | Ruxsat |
|---|---|---|
| Oshxonaga **yuborilmagan** qatorni o'chirish | — | `orders.manage` |
| **Yuborilgan** qatorni o'chirish | sabab majburiy, "O'CHIRILDI" markasi. "Taom pishmagan: qoldiqqa qaytarish" (`restock: true`) faqat hali pishayotgan (`sent`) qator uchun ishlaydi: oshxona **tayyor** (`ready`) yoki **berildi** (`served`) qilgan qatorda bu belgi e'tiborga olinmaydi (o'chirish rad etilmaydi, taom pishgan isrof sifatida yoziladi; S to'lqini). Kombo: bitta qismi tayyor bo'lsa ham butun kombo pishgan hisoblanadi (hamma yuborilgan qismi isrofga yoziladi). Raqami "Tayyor", to'lanmagan peshtaxta buyurtmasidan ham o'chiriladi; banket tadbirining yakuniy hisob uchun qayta ochilgan buyurtmasidan emas (422 `order_closed`) | `orders.void_item` (yo'q bo'lsa menejer PIN) |
| Butun buyurtmani bekor qilish | sabab majburiy; to'lov bo'lsa avval qaytarish | `orders.cancel` |
| Chegirma (summa yoki %) | sabab majburiy; to'lovi olingan schyot bo'lsa rad etiladi (409 `paid_bill_affected`) | `orders.discount` — har qanday; kassir (`pos.take_payment`) — filialning `cashier_discount_max_percent` gacha (standart 10%, summa — taomlarga nisbatan foizi), schyot chiqmaguncha; undan ko'pi — menejer PIN (P3-37) |
| Chegirmani olib tashlash (qiymat 0) | — | `orders.manage` |
| **Internetsiz chegirma** (M5 S2; kassa oflayn, 5.2) | o'sha qoidalar; sabab majburiy; faqat schyot tuzilguncha | **hamma uchun** (menejer va `orders.discount` egasi ham) filialning `cashier_discount_max_percent` igacha — yozilgan qiymat bo'yicha, kassir qoidasi bilan (ega qarori 20.11.2026); chegara belgilanmagan bo'lsa internetsiz chegirma yo'q; kattarog'i faqat onlayn. **Menejer PIN'i yo'q**. PIN'siz davom etayotgan xodim, bloklangan xodim va shu kassada PIN bilan kirganiga (server qabul qilgan paytda) 36 soatdan oshgan xodim bera olmaydi |
| Xizmat haqini olib tashlash | sabab majburiy | `orders.discount` (yo'q bo'lsa menejer PIN) |
| Xona puli yoki minimal summa farqini olib tashlash | sabab majburiy | `orders.discount` (yo'q bo'lsa menejer PIN) |
| Schyotni qayta chiqarish | "NUSXA" belgisi | `pos.reprint_bill` (kassirda ham bor, P3-37) |
| Kassaga kirim / chiqim | kategoriya; "boshqa" bo'lsa izoh; chiqim kassadagidan ko'p emas | `pos.cash_in_out` (kassirda ham bor, P3-37); katta chiqim — egaga xabar |
| Yopilgan buyurtma bo'yicha pul qaytarish (naqd, karta yoki QR; to'lov **yopilgan smenaniki ham** bo'lishi mumkin) | sabab, qaysi to'lovdan; **qaytarish cheki** asl sotuv chekiga bog'lanadi. Pul bugungi ochiq smenadan chiqadi, yopilgan smena va Z o'zgarmaydi (2.3). To'lovni olgan smena hali **boshqa kassada ochiq** bo'lsa — 409 `refund_outside_shift`: o'sha kassada qaytariladi. Karta va qo'lda tasdiqlangan QR to'lovi **naqd** ham qaytariladi (`method: "cash"`; bank terminalida hech narsa qilinmaydi), avans, nasiya, sertifikat va provayder tasdiqlagan QR — yo'q (422 `refund_method_invalid`). Kassada hisob bo'yicha naqd yetmasa — ogohlantirish, taqiq emas (409 `not_enough_cash` `expected_cash` bilan, `cash_short_ok: true` bilan yoziladi). Eski chek raqami bo'yicha serverdan topiladi (`GET /pos/orders?scope=by_number&q=`); boshqa filialniki shu filialda qaytarilmaydi. Internet kerak | **yangi** `pos.refund` (P3-18) |
| **To'lov turini o'zgartirish** (L ko'rigi, ega qarori: "Naqd" bosilgan, mijoz kartadan to'lagan) | sabab (kamida 3 belgi); faqat **to'langan** schyotda va faqat to'lovni olgan smena **o'sha kassada ochiq** ekan (yopilgan bo'lsa 409 `tender_change_shift_closed`, Z o'zgarmaydi; boshqa kassaniki — 409 `tender_change_other_till`). Faqat kassir qo'lda kiritadigan turlar orasida: naqd, karta (karta turi va terminal raqami bilan), QR yoki o'tkazma; provayder tasdiqlagan QR (422 `tender_change_provider`), avans, nasiya, keshbek va sertifikat (422 `tender_change_unsupported`) — yo'q: pul qaytariladi va qayta olinadi. Aralash to'lovning bitta qismi ham o'zgaradi. Faqat to'lov turi o'zgaradi: buyurtma, ombor, tannarx, summa va schyot emas; X, Z, kutilgan naqd, karta jami va shu to'lov bilan olingan choy puli yangi tur bilan hisoblanadi. Boshqa odam shu orada o'zgartirgan bo'lsa 409 `tender_already_changed`. Bir qismi naqd qaytarilgan to'lov o'zgaradi (qaytgan naqd kassadan chiqqanicha qoladi), o'z yo'li bilan qaytarilgani — yo'q (409 `payment_partly_refunded`); choy puli kassadan berib bo'lingan bo'lsa — yo'q (409 `tips_paid_out`). **Sotuv cheki tuzatilmaydi**: fiskal qatlamda yuborilgan chekni tuzatish yo'q (faqat sotuv, qaytarish, bo'nak, kredit). Chek egasining cheklar ro'yxatida **hisobchi uchun belgilanadi**, keyingi qaytarish cheki sotuv cheki yuborilgan turda chiqadi; hisobchi nima qilishi — ochiq savol. Mijoz cheki to'g'ri tur bilan qayta chiqariladi (ostida fiskal chekdagi tur yoziladi). Jurnalda `pos.payment_tender_changed` (kim, kim tasdiqladi, qaysi turdan qaysi turga, summa, sabab). Internet kerak: navbatga qo'yilmaydi | `pos.refund` (yo'q bo'lsa menejer PIN) |
| Provayder tasdiqlagan QR to'lovni qaytarish (P6-41) | sabab; pul **provayder orqali** qaytadi (Click — to'lovni bekor qilish (reversal), Payme — `receipts.cancel`, UzQR — shlyuz); Click va Payme faqat **to'liq** (422 `qr_partial_refund_unsupported`); provayder rad etsa qaytarish **qilinmaydi** (409 `qr_refund_failed`, oddiy xabar) — QR to'lovi hech qachon jimgina naqd qaytarilmaydi; javob bermasa (timeout) — 409 `qr_refund_unknown` "To'lov tizimi javob bermadi — holat tekshirilmoqda": urinish yozilgan, qayta urinish va har daqiqalik ish provayder holatini so'raydi, qaytarilgan bo'lsa qaytarish o'zi yoziladi; provayder so'ralayotganda smena qulflanmaydi (to'lovlar, Z kutmaydi; review P6W4 C2); qaytarish cheki avvalgidek. Statik (qo'lda tasdiqlangan) QR — avvalgidek | `pos.refund` |
| Schyotning avans yoki nasiya qismini qaytarish (P3-35) | sabab; kassadan pul chiqmaydi: avans qismi bron avansiga qaytadi (keyin qaytariladi yoki ushlab qolinadi), nasiya qismi mijoz qarzidan ayiriladi (qarz to'langan bo'lsa — menejer qo'lda); **qaytarish cheki** asl sotuv chekiga bog'lanadi (4.4) | `pos.refund` |
| Bitta taomni boshqa stolga ko'chirish, ikki buyurtmadan birining schyoti chop etilgandan keyin | jurnalda kim, kim tasdiqladi, qayerdan, qayerga, miqdor (2.1) | `orders.void_item` yoki menejer PIN |
| To'lovi olingan schyotga tegadigan o'zgarish (qatorni o'chirish yoki boshqa stolga berish, mehmon soni, ko'chirish, xizmat haqini olib tashlash) | rad etiladi (409 `paid_bill_affected`): avval to'lovni qaytarish (P3-35) | — |
| **To'liq to'lanmagan schyotdagi to'lovni qaytarish** (X to'lqini, audit M1: mijoz qisman to'lab ketdi yoki xato to'lov turi) | o'sha so'rov (`POST /pos/refunds`), sabab; faqat to'lovning **hammasi** (422 `reversal_must_be_full`); pul to'lov turi bo'yicha qaytadi (naqd — kassadan, karta va QR — provayder orqali, avans / nasiya / sertifikat — o'z joyiga); **fiskal qaytarish cheki chiqmaydi** (sotuv cheki hali yo'q; `fiscal.status` = `not_required`); jurnalda `pos.payment_reversed`. To'lovsiz qolgan schyot bekor bo'ladi (`void`), buyurtma yana "to'lanmagan": uni qayta hisoblash, o'zgartirish yoki bekor qilish odatdagidek ishlaydi. To'liq to'langan, cheki kutilayotgan schyot ("fiskal kutmoqda") — avvalgidek 409 `bill_not_fiscalized` (chek provayderda bo'lishi mumkin) | `pos.refund` (yo'q bo'lsa menejer PIN) |
| **100% chegirmali (nol summali) schyotni yopish** (X to'lqini, audit M2) | schyot summasi 0 bo'lsa kassir uni **to'lovsiz** yopadi (`POST /pos/bills/{uuid}/payments`, `tenders: []`): to'lov yozilmaydi, **fiskal chek chiqmaydi** (4.5), schyot `paid`, buyurtma yopiladi; ochiq smena kerak (X/Z da chegirma sifatida, `discounts.complimentary`); jurnalda `pos.bill_complimentary`. Nol schyotga to'lov turi yuborilsa 422 `nothing_to_pay`; summasi bor schyotga `tenders: []` — 422 `tenders_required` | `pos.take_payment` (chegirmaning o'zi — `orders.discount`) |
| To'langan buyurtmani bekor qilish | faqat qaytarish cheki bilan: avval har bir to'lov to'liq qaytariladi, keyin yopilgan buyurtma bekor qilinadi (faqat o'sha smena ochiq bo'lsa: yopilgan smena va kunning sotuvi o'zgarmaydi, 409 `sale_shift_closed`; P3-37: holati `canceled`, `closed_at` qoladi, yangi chek chiqmaydi); qisman qaytarilgan yoki qaytarilmagan yopiq buyurtma — 422 `order_closed` | `orders.cancel` (yo'q bo'lsa menejer PIN) + `pos.refund` |
| Bron avansini qaytarish (bron bekor) | sabab; hujjatlar: ariza, shaxsni tasdiqlovchi hujjat nusxasi, qaytarish dalolatnomasi, naqd bo'lsa chiqim orderi, asl bo'nak cheki. Chek chiqmaydi (4.4) | `bookings.manage` |
| Bron avansini ushlab qolish (mehmon kelmadi yoki kech bekor qildi) | sabab; menejer tasdig'i; chek turi buxgalter bilan tekshiriladi (T3) | `bookings.manage` + menejer tasdig'i |
| Onlayn to'langan / yetkazilgan buyurtmani platforma hisobida qaytarish | mavjud tartib | `orders.refund` (faqat superadmin, o'zgarmaydi) |

**Cheki chiqmagan sotuv (ega qarorlari, 30.12.2026).** Amal qilishi uchun `FISCAL_REFUSED_WAYS_OUT` yoqilgan bo'lishi
kerak (standart o'chiq).

1. Puli olingan, cheki chiqmagan sotuv bo'lsa ham smena **menejersiz** yopiladi: kassir ogohlantirishni ko'radi, sotuv
   Z'da turadi.
2. Soliqqa umuman tushmagan sotuvning puli **to'liq** qaytarilsa, sotuv cheki ham, qaytarish cheki ham chiqarilmaydi
   (haqiqiy provayderdan oldin **buxgalter tasdiqlashi kerak**).
   Qaytarishda uch holat: hammasi qaytdi va soliqqa tushmagani aniq — ikkala chek ham bekor (`withdrawn`), ochiq
   buyurtma qayta schyot qilinadi yoki bekor qilinadi; bir qismi qaytdi yoki javob yo'qolgan — qaytarish cheki sotuv
   chekidan keyin o'zi ketadi (`waiting_sale`); chek boshqa kassada chiqqan — qaytarish cheki ham o'sha kassada
   chiqarilib, qo'lda belgilanadi. Smenasi yopilgan sotuv o'sha kunning sotuvi bo'lib qoladi: buyurtma bekor
   qilinmaydi (`sale_shift_closed`). X/Z: «Qo'lda belgilangan», «Chek chiqmasdan qaytarilgan».
3. Boshqa kassada chiqarilgan chekni qo'lda belgilashda chek rasmi **ixtiyoriy** (raqam va sabab majburiy).
4. Qo'lda belgilashni egadan tashqari do'kon **menejeri** ham qila oladi (`pos.refund`; kassada menejer PIN'i bilan
   kassir ham).

Hammasi harakatlar jurnaliga (kim, qaysi terminal, kim tasdiqladi, sabab, summa). Egaga Telegram/push ogohlantirishi:
yuborilgandan keyingi o'chirish, `alerts.discount_percent` (standart 10%) dan kam bo'lmagan chegirma, `alerts.cash_out_amount`
dan kam bo'lmagan kassadan chiqim (P3-37), buyurtmani bekor qilish, qaytarish, avansni ushlab qolish,
nasiyaga yopish, xona puli yoki xizmat haqini olib tashlash, choy va nonsiz yopilgan xona, N soatdan ko'p ochiq xona
yoki stol (chegaralar sozlanadi).

Internetsiz berilgan chegirma (M5 S2, ega qarori 19.11.2026): har biri uchun alohida xabar yuborilmaydi; aloqa
tiklangach egaga har kassa va har uzilish uchun **bitta yig'ma xabar** boradi (nechta, jami summa, kim bergan; server
rad etgan chegirmalar ham: "Rad etilgan: N ta — schyotlarda S so'm kam to'langan, menejer tekshirsin"), va bu
chegirmalar hisobotlarda alohida ko'rinadi (X/Z: `discounts.offline`, Z xabarida "Internetsiz chegirma" qatori;
jurnalda `pos.offline_discount`). Xabar kassa navbati bo'shaganda, eng kechi birinchi chegirma serverga yetganidan
30 daqiqa o'tgach yuboriladi — kassa qayta sinxronlamasa ham (har 10 daqiqalik jadval buyrug'i
`pos:offline-discount-summaries`); keshga bog'liq emas.

### 2.11. Chop etish

- Printerlar: 80 mm (yoki 58 mm) ESC/POS — LAN (Wi-Fi/Ethernet), USB (Windows), Sunmi ichki printeri.
- Hujjatlar: oshxona/bar/mangal markasi (mangalda six soni va turi), "O'CHIRILDI" markasi, schyot, **fiskal chek**
  (sotuv va qaytarish chekida fiskal belgi va QR; bo'nak va kredit cheklarida ular yo'q), smena X/Z hisoboti, navbat
  raqami talonchasi (fast food). Chek qog'ozi eni kamida 55 mm (58 yoki 80 mm printer mos), chek matni asosan davlat
  tilida.
- To'lovdan keyin chop etiladigan chek — fiskal chekning o'zi; alohida fiskal bo'lmagan to'lov kvitansiyasi chiqmaydi.
- **Qog'ozlar ko'rinishi** (egasining qarori, 01.01.2027; kassaning o'zida: Sozlamalar → Cheklar ko'rinishi). Schyot
  bitta ko'rinishda. Sotuv cheki "Sodda" (standart) yoki "To'liq"; qaytarish, bo'nak va kredit cheklari ham shu tanlov
  bilan, sarlavhasi doim qoladi. Fiskal rejim yoqiq bo'lsa tanlovdan qat'i nazar "To'liq"; o'chiq bo'lsa hech bir
  ko'rinishda fiskal haqida so'z yo'q. Oshxona cheki "To'liq" (standart: sex nomi va "1-yuborish") yoki "Sodda": unda
  ikkinchi va keyingi yuborish baribir yoziladi, sex nomi esa buyurtma bir necha sexga ketganda yoziladi. Harflar
  "Chiroyli" (qog'oz rasm bo'lib chiqadi) yoki "Oddiy" (printerning o'z harflari: eski va sekin printerlar uchun).
- **Chop etishni qurilmaning o'zi bajaradi** (LAN yoki USB orqali), server emas: shunda internet uzilganda ham
  marka chiqadi.
- Har bir filialda bitta kassa **"chop etuvchi"** deb belgilanadi: u ofitsiantlar va onlayn kanallar buyurtmalarining
  markasini chiqaradi (USB yoki ichki printerga — o'sha printer ulangan kassa). U o'chiq bo'lsa, 2 daqiqadan keyin
  boshqa kassalarda ogohlantirish chiqadi va markani o'sha yerdan chiqarish mumkin; KDS'da buyurtma baribir ko'rinadi.
- **Sex buyurtmani qayerdan biladi** (`kitchen_output`): ekran, printer, ikkalasi yoki hech biri. Hech biri bo'lmagan sex
  haqida panel (Sexlar) va kassa ogohlantiradi; hech bir ekran u yerga marka chiqishini va'da qilmaydi. Kassa lentasi
  faqat boshqa sexida ekran yoki printer bor filialda chiqadi.
- Kassa qutisi printer orqali ochiladi (naqd to'lov va kirim/chiqimda).
- "Oddiy" harflarda matn kodlash muammosi bo'lsa (printer shriftlari), matn rasm sifatida chop etiladi. Rasm
  chizilmasa yoki 3 soniyadan uzoq chizilsa, qog'oz bir marta printerning o'z harflarida chiqadi.

### 2.12. Qurilmalar

| Qurilma | Nima bilan ishlaydi | Eslatma |
|---|---|---|
| Windows monoblok | USB va LAN printer, printer orqali kassa qutisi, ikkinchi monitor — mijoz ekrani | bozorda eng ko'p; elektr o'chsa UPS kerak |
| Android planshet | LAN (va Bluetooth) printer | batareya bilan uzilishga chidamli; ofitsiant va KDS uchun ham |
| Sunmi turidagi Android terminal (Sunmi, PAX, iMin) | ichki printer (ishlab chiqaruvchi SDK), D2 turida ikkinchi ekran | qo'l terminali ofitsiantga ham mos |
| iPad | faqat LAN printer (USB yo'q) | eng past ustuvorlik; v1 ga kirmaydi |

Uskunaga bog'liq kod faqat `pos_hardware` paketida (drayverlar: ESC/POS LAN, ESC/POS USB Windows, Sunmi). Tarozi —
keyinroq.

**Native drayverlar (P6 uskunalar to'lqini).** Android kassada: Bluetooth (klassik SPP, juftlangan printer, server
printerida `connection: bluetooth`, `address` — MAC) va USB OTG printer (`connection: usb` Android'da — birinchi ulangan
USB printer; Windows'da avvalgidek spooler); kassa qutisi har printer orqali. Skaner: klaviatura sifatida ulangan 2D
skaner (har platformada, tez yozilgan belgilar + Enter) va Sunmi ichki skaneri (broadcast); kod kassada bitta oqimga
tushadi va Sozlamalar → "Skaner" kartasida ko'rinadi. POS katalogida hozircha shtrix-kod yo'q (backendda variant `sku`
bor, lekin `GET /pos/catalog` uni bermaydi), shuning uchun taom kod bo'yicha qo'shilmaydi — oqim va ilgak tayyor.
Sunmi D2 turidagi ikkinchi ekran: kassa ilovasi ikkinchi ekranda o'z mijoz ekranini (mijoz ekrani ilovasi bilan bir xil
ko'rinish, `pos_ui/customer_display.dart`) serversiz, qurilma ichida ko'rsatadi. Sozlamalar → "Printerni qidirish":
tarmoq (9100 port), Bluetooth, USB va ichki printerlar ro'yxati, "Sinov cheki" va "Pul qutisini ochish"; printer
serverga panelda qo'shiladi (ekran manzilni ko'rsatadi). Native kod CI'ning `android-build` jobida kompilyatsiya
qilinadi; qurilmada tekshirish — `docs/HARDWARE_TEST.md`. Pilot uchun tavsiya: Android planshet yoki Sunmi + bitta LAN printer (arzon, batareyali) va ofitsiantlar uchun 1–2
Android telefon.

**Schyotni avtomatik chiqarish (P6, egasining 03.11.2026 qarori).** Filial sozlamasi `pos_settings.auto_print_bill`
(standart yoqiq) va `bill_printer` (filialning faol chek printeri; bo'sh — chop etuvchi kassaning chek printeri). Ofitsiant
"Schyot so'rash"ni bosganda server schyotni o'zi tuzadi (bitta schyot; kerak bo'lsa eskirganini qayta tuzadi, to'lanayotgan yoki
bo'lingan buyurtmaga tegmaydi) va `pos-branch.{id}` ga `bill.print_requested` yuboradi: faqat nomlangan kassa (`target_device`:
printer biriktirilgan qurilma, yoki chop etuvchi kassa, u ham bo'lmasa lokal ko'prik markazi (5.5); filialda bunday kassa yo'q
bo'lsagina — hamma kassa) schyotni pre-check sifatida
chop etadi, bir `request_id` bir marta. Bu schyotni mehmonga **topshirish emas**: nusxa hisobi ham, buyurtma qulfi ham, `version` ham
o'zgarmaydi; chop etilmasa kassada oddiy "Chop etilmadi" banneri. Qayta chiqarish — `POST /pos/bills/{uuid}/print-request`
(`pos.reprint_bill` yoki menejer tasdig'i, `pos.bill_reprinted` jurnali so'ragan xodim bilan); buyurtma schyotdan keyin o'zgargan
bo'lsa eski summa chiqmaydi — joriy schyot tuziladi va chiqadi (kassa bo'lgan schyot — 409 `bill_stale`), va ofitsiant "Schyot
so'rash"ni qayta yuborsa yangi pre-check chiqadi. Hodisa tashishdan mustaqil
(`BillPrintRequest`, `pos_data`): keyingi bosqichda markaz kassa shu so'rovni lokal ko'prik (5.5) orqali ham uzatadi. Hech qachon fiskal emas.
Review C2: so'rovlarni server saqlaydi; kassa ularni ekrani qulflangan paytda ham chiqaradi (printer sozlamalari qulfda
o'chmaydi), hodisani o'tkazib yuborsa — ishga tushganda, qayta ulanganda, qulfdan ochilganda va har daqiqada
`GET /pos/bill-print-requests` dan oladi va chiqarishdan oldin serverda "oladi" (`.../printed`): filialda bir so'rov —
bitta qog'oz. LAN orqali (5.5): markaz chiqarish va `printed_on_lan` ni bir qadamda hal qiladi, uzilish boshida javobsiz
qolgan so'rovni ham o'zi chiqaradi (review C6).

### 2.13. Hisobotlar (v1)

- Smena X/Z (2.3); kunlik xulosa egaga Telegram'ga: tushum to'lov turi va kanal bo'yicha, o'rtacha chek, chegirma,
  o'chirish, qaytarish, kassa farqi, avans va nasiya alohida.
- **Ofitsiant bo'yicha sotuv**: har bir qator va hisob ofitsiantga biriktiriladi; hisobotda "sotuv × foiz" va "garant"
  (kafolatlangan summa) — ofitsiantlarga o'z sotuvidan foiz to'lanadigan joylar uchun; choy puli alohida.
- **Nasiya qarzdorlari**: mijoz yoki guruh, qarz, oxirgi to'lov, limit.
- **Avans qoldiqlari**: olingan, lekin hali ayirilmagan, qaytarilmagan yoki ushlab qolinmagan avanslar.
- **Choy va non nisbati**: sotilgan choynak va non soni mehmonlar soniga nisbatan (hisobsiz berilganini ko'rish uchun).
- Fiskal cheklar: chek turi va holati bo'yicha, "fiskal kutmoqda" va xatolar.
- Istisnolar jurnali (o'chirish, chegirma, bekor qilish, xona puli va xizmat haqini olib tashlash); qozon bo'yicha
  sotilgan porsiya.
- Mavjud ega analitikasi (`GET /owner/analytics`) kanal bo'yicha (`by_channel`) POS'ni ham ko'rsatadi.

**Kunlik hisobot (H to'lqini, [H_DESIGN.md](H_DESIGN.md)).** Egaga har kuni 23:30 da (do'kon vaqti; panelda o'zgaradi, standart
hamma do'konda yoqiq) Telegram'ga keladi; xuddi shu raqamlar `GET /owner/reports/day` da. **Asos — smenalar yig'indisi**: yopilgan
smena — Z, ochiq smena — X (hisobotda "Smena hali ochiq ... raqamlar yakuniy emas"), shuning uchun "Tushum" (`received`) kunning Z
hisobotlari bilan tiyingacha teng; buyurtma kuni emas (eski ega analitikasi buyurtma kuni bo'yicha — ikkisi bir kunda har xil
raqam berishi mumkin, ekranda asos yoziladi). "Tushum" — yopilgan schyotlarning hamma to'lov turi bilan summasi, nasiya, avans va
sertifikat ham (qaytarishgacha); qaytarilgan qarz va olingan avans unga kirmaydi, o'z qatorlarida. Qaytarish alohida qatorda, `net` — undan
keyin. Onlayn (RIZQIM) buyurtmalar alohida: "Jami (kassa + onlayn)". Smenaga tushmagan to'lovlar "Smenaga tushmagan to'lovlar:
... (menejer tekshirsin)" qatorida chiqadi va tushumga kirmaydi.

**Kech kelgan internetsiz to'lovlar.** Internetsiz olingan to'lov hisobot yuborilgandan keyin serverga kelishi mumkin. Hisobot
yuborilganda saqlangan jami (`totals`) keyingi biznes kunning 60-daqiqasida qayta o'qiladi va, farq bo'lsa, **bitta** tuzatish
xabari ketadi: "Tuzatish: 20.12 hisoboti yuborilgandan keyin N ta chek qo'shildi: tushum A → B" (qaytarish bo'lsa "sof tushum").
Tuzatish faqat hisobot yuborilgan filiallarni solishtiradi; bir hisobotga bitta tuzatish. Soatlik kesimda internetsiz to'lov
o'zi olingan soatda turadi. Buxgalterga — `GET /owner/reports/accounting-export` (xlsx; qo'llanma:
[kunlik-hisobot.md](guides/kunlik-hisobot.md)).

### 2.14. Buyurtma raqami va chaqiruv (P6-13)

Tez kassa formatlari (osh markazi, lag'monxona, kafe, fast food, qahvaxona...) uchun: mijoz talon oladi, buyurtma
tayyor bo'lganda raqami ekranda chiqadi va chaqiriladi. Ikki modul (format profili, P6-11): `queue_numbers` (raqam va
talon) va `queue_calling` (tayyor raqamni chaqirish, "Tayyorlanmoqda / Tayyor" taxtasi). Choyxonada ikkalasi o'chiq:
uning raqamlash tartibi o'zgarmaydi (P3-18: kun ichida keyingi raqam).

**Tez kassada ochish xatosi va savat.** "To'lash" buyurtmani bitta `external_id` va `Idempotency-Key` bilan ochadi. Server rad
etsa (4xx) hech narsa ochilmagan: keyingi urinish yangi `external_id` va kalit bilan ketadi, savatni o'zgartirish mumkin. Javob
kelmasa (tarmoq, 5xx) buyurtma serverda shu savat bilan ochilgan bo'lishi mumkin: savat **qulflanadi** (taom qo'shib/olib bo'lmaydi),
«To'lash» aynan o'sha so'rovni takrorlaydi va server mavjud buyurtmani qaytaradi — kassir hech qachon ekrandagi savatdan boshqa
savat uchun pul olmaydi. «Tozalash» qulfni olib yangi sotuvni boshlaydi (ochiq buyurtmalar ro'yxatini tekshirish eslatiladi).

**Tez kassada chek kechiksa.** Pul to'liq olingan-u, fiskal chek hali chiqmagan bo'lsa (2.9, 4.5), kassir uchun sotuv tugagan:
raqam, talon va qaytim ko'rsatiladi, «Fiskal chek kutilmoqda» deb yoziladi va keyingi mijozga darhol xizmat qilinadi. Buyurtma
serverda ochiq qoladi, «Navbat»dagi «Fiskal kutmoqda» ro'yxatida talon raqami bilan turadi; chek chiqqanda server uni yopadi.
Sotuv faqat buyurtmaning **hamma** puli olinganda tugaydi: boshqa kassa bo'lgan schyotning bir qismi to'langan bo'lsa yoki
schyotga kirmagan taom qolgan bo'lsa, qolgan summa shu ekranda «To'lov kutilmoqda» bo'lib turadi. Provayder chekni rad etsa, yozuv «Fiskal chek chiqmadi» bo'ladi va
«Navbat»dagi «Qayta urinish»ga yo'llaydi. O'zi kechikib chiqqan chek avtomatik chop etilmaydi: nusxasi «Bugun yopilgan»dan.

**Raqam qayerdan olinadi (internetsiz ham takrorlanmaydi).**

- Raqamlar filial va biznes kun bo'yicha (2.3): har kuni 1 dan, har filialda alohida. Har bir kassa serverdan
  **blok** oladi (100 ta raqam: birinchi kassa 1–100, ikkinchisi 101–200, ...; `pos_queue_blocks`). Bloklar filial va
  kun qulfi ostida ketma-ket kesiladi, hech qachon ustma-ust tushmaydi: server ikki kassaga bitta blokni bermaydi.
- Kassa raqamni o'z blokidan oladi va talonni darhol chop etadi — onlayn ham (`POST /pos/orders` da `queue_number`),
  internetsiz ham (`order.open` amalida `queue_number`). Ishlatilgan raqam qurilma jurnaliga yoziladi (`pos_sync`):
  ilova qayta ochilsa ham, elektr o'chsa ham shu kunda qayta berilmaydi.
- Server kassa yuborgan raqamni qabul qiladi, agar u shu kassaning bugungi blokida bo'lsa va kunda boshqa buyurtmada
  bo'lmasa (`orders.queue_number` filial va kun bo'yicha yagona). Aks holda buyurtmaga keyingi raqam beriladi va
  internetsiz amal "Tekshiriladigan yozuvlar"ga `queue_number_taken` bilan tushadi (talondagi raqam boshqacha: mijozga
  yangisini ayting). `queue_numbers` o'chiq filialda kassa taklif qilgan raqam e'tiborga olinmaydi: buyurtma kunning
  keyingi raqamini oladi (blok ham, talon ham yo'q).
- Internetsiz ochilgan buyurtma **olingan biznes kunida** qoladi: `order.open` amalining `occurred_at` vaqti bo'yicha
  kun (2.3) belgilanadi va raqam o'sha kunning bloklari bilan tekshiriladi. 04:30 da (kun 05:00 da boshlanadi)
  sotilib, 06:00 da sinxronlangan buyurtma kechagi kunda va talondagi raqami bilan qoladi.
- `orders.queue_number` yagona indeksi yaratilishidan oldin (migratsiya `2026_11_10_200200`) kunda takrorlangan
  raqamlar qayta raqamlanadi: eng eski buyurtma raqamini saqlaydi, keyingilariga o'sha kunning navbatdagi raqami
  beriladi (logga yoziladi).
- Raqam kam qolsa (20 tadan kam), kassa aloqa borida keyingi blokni oladi (`GET /pos/bootstrap` yoki
  `POST /pos/queue/blocks`). Bloklar tugasa, internetsiz buyurtma raqamsiz ochiladi, raqamni sinxronlashda server beradi.
- Kassasiz ochilgan buyurtma (ofitsiant telefoni) va Telegram/mobil **olib ketish** buyurtmasi filialning o'z blokidan
  raqam oladi; onlayn buyurtma raqamni **qabul qilinganda** oladi. Mini App buyurtma kartasida "Raqamingiz: N" ko'rinadi.

**Olib ketish navbati: tayyorlanmoqda → tayyor → berildi** (`orders.pickup_status`).

- Qaysi buyurtmalar: olib ketish (`pos_takeaway`), stolsiz zal buyurtmasi (`pos_hall`, stol yo'q) va onlayn olib
  ketish buyurtmasi. **POS kassa buyurtmasining holati har qanday formatda yuritiladi** (taomlari oshxonaga
  yuborilgandan boshlab; dark kitchen, chaqiruvsiz kafe, choyxonaning kassa buyurtmasi ham): avval to'langan buyurtma
  oshxonadan yo'qolmasin. Onlayn buyurtma — faqat raqami bor va filialda `queue_calling` yoqilgan bo'lsa.
  `queue_calling` faqat mijoz ko'radigan va eshitadigan qismni boshqaradi: taxta (`GET /pos/queue`, mijoz ekrani),
  `queue.*` hodisalari (kassa ovozi), qayta chaqirish va mijozga xabar. Modul o'chiq filialda raqam chaqirilmaydi:
  yopilgan (to'langan) buyurtmaning oshxonasi tugashi bilan u darhol `handed` bo'ladi (taomni oshxona o'zi beradi),
  tayyor bo'lgan ochiq buyurtma to'langanda ham `handed`. Choyxonaning stol/xona buyurtmalari bu navbatda emas
  (o'zgarmagan).
- POS buyurtma: taomlar oshxonaga yuborilganda — `preparing`; KDS'da oxirgi taom "tayyor" bosilganda — `ready` (raqam
  chaqiriladi); taom qaytarilsa (recall) — yana `preparing`; KDS'siz kassada "Tayyor" tugmasi
  (`POST /pos/orders/{uuid}/ready`); mijoz olganda — `handed` (`.../handed`, taomlar `served`). Schyot va to'lovga
  tegmaydi.
- **Avval to'lov, keyin oshxona:** to'langan buyurtma yopiladi (`delivered`), lekin raqami `preparing` bo'lsa
  oshxonada qoladi: taomlari to'lov bilan "tayyor" bo'lib qolmaydi, KDS uni ko'rsatadi va "tayyor" bosiladi.
  P6-19: to'lov va oshpazning "tayyor"i bir buyurtmaga bir vaqtda kelishi odatiy (to'lov paytida oshxona allaqachon
  pishiradi). Pul yozuvlari (to'lov, qaytarish, kirim-chiqim, Z) smena qatorini `FOR NO KEY UPDATE` bilan qulflaydi
  (`PosShift::lockForMoney`): ular bir-birini kutadi, lekin buyurtma yangilanishining tashqi kalit tekshiruvi
  (`FOR KEY SHARE`) to'xtamaydi — `FOR UPDATE` bilan ikki kassa va oshpaz yuklamasida deadlock bo'lardi (e2e "osh
  markazi tushligi").
- Onlayn olib ketish buyurtmasi o'z holatiga ergashadi: qabul qilindi / tayyorlanmoqda → `preparing`, `ready` →
  `ready`, `delivered` → `handed`. Mijozga "Buyurtmangiz tayyor, raqam N" xabari boradi.
- **Qayta chaqirish** (`POST /pos/orders/{uuid}/call`): tayyor raqam yana e'lon qilinadi (`call_count`), onlayn mijozga
  xabar faqat dastlabki 3 chaqiruvda qayta boradi (keyingilari faqat taxtada). Oxirgi chaqiruvdan 15 soniya o'tmasdan
  qayta chaqirib bo'lmaydi: 422 `call_too_soon`, `data.retry_in` (soniya). Bekor qilingan buyurtma (to'liq qaytarilib
  bekor qilingani ham) taxtadan chiqadi (`queue.canceled`), oshxonada qolgan taomlari o'chiriladi ("O'CHIRILDI").
- `ready` va `handed` navbatdagi raqamni **`queue_calling` keyin o'chirilgan bo'lsa ham** yakunlaydi; navbatda bo'lmagan
  buyurtma uchun modul o'chiq bo'lsa 403 `module_disabled`. `call` va taxta modulsiz ishlamaydi. Tayyor va berildi
  amallari onlayn buyurtmada ham audit qilinadi (`pos.queue_ready`, `pos.queue_handed`).
- Mijozning holat xabari (Telegram) navbat ishchisi kechiksa ham tushib qolmaydi va e'lon qilingan bosqich matni bilan
  boradi; bitta tranzaksiyadagi ikki o'tishdan (masalan, kassada qabul qilindi → tayyorlanmoqda → tayyor) faqat
  oxirgisi yuboriladi.
- Hodisalar `pos-branch.{id}` kanalida: `queue.preparing`, `queue.ready` (qayta chaqiruvda `called: true`),
  `queue.handed`, `queue.canceled` — kassa ovozi, KDS va mijoz ekrani (P6-14) uchun; taxta `GET /pos/queue`.
- **Talon:** chek va schyot javobida `ticket` (raqam, "Olib ketish" / "Zalda", matn) — `queue_numbers` yoqilgan
  filialdagi kassa buyurtmasida; kassa uni `pos_core` `QueueSlip` shablonida chop etadi.

Hech biri to'lov, schyot, chek, smena yoki qaytarishni to'smaydi (P4-21 qoidasi).

### 2.14a. Mijoz ekrani (P6-14)

`pos/apps/customer_display` — alohida Flutter ilovasi (Android planshet, Windows, Linux; televizorga ulangan kompyuter).
Ikki rejim, ikkalasi ham xodimsiz ishlaydi: hech kim PIN bilan kirmaydi.

**1. Kassaning ikkinchi ekrani** (`customer_display` moduli): mijozga joriy chek (taom, miqdor yoki og'irlik,
modifikatorlar, qator summasi), chegirma, **jami**; to'lov paytida to'lash kerak bo'lgan summa, usul (naqd, karta, QR),
naqdda berilgan summa va qaytim, kassa ko'rsatsa **to'lov QR'i** (Click, Payme; ekran havola matnini QR qilib chizadi,
tashqi paketsiz); to'langach **"Rahmat!"** (qaytim va navbat raqami bilan, 8 soniya turadi yoki kassa "Keyingi mijoz"ni
bosganda); chek yo'q paytda do'kon nomi bilan salomlashish. Ekran kassa bilan **filial real-time kanali orqali** gaplashadi
(kassada Sunmi D2 kabi mahalliy ulanish keyingi bosqichga qoldi: u uskuna va Android "Presentation" API'sini talab qiladi;
real-time yo'l hamma qurilmada ishlaydi, qo'shimcha simsiz sozlash kerak emas).

- **Kassa tomoni.** Kassa chekni `DisplayFeed.publish(PosDisplayCart)` (`pos_data`) bilan yuboradi: kutmaydi, xatodan
  yiqilmaydi, ketma-ket bosishlarni birlashtiradi (150 ms), `payment`, `paid` va `idle` zudlik bilan ketadi, bir xil
  chekni takrorlamaydi, modul o'chiq bo'lsa (`enabled = false`) hech narsa yubormaydi. Server chekni 6 soat saqlaydi va
  `display.cart` ishorasini yuboradi (API.md, "Mijoz ekrani (P6-14)"); chek maxfiy emas (mijoz ekranda o'zi ko'radi),
  lekin xodimlar kanaliga taom nomi va narx **chiqmaydi**: kanalda faqat ishora, ekran uni API'dan o'qiydi.
- **Qaysi kassa.** Ulash kodida kassa tanlanadi (`till_uuid`): ekran faqat shu kassani ko'rsatadi. Tanlanmasa — filialning
  oxirgi cheki (bitta kassa uchun). Boshqa kassaning ishorasi e'tiborga olinmaydi.
- **Eskirgan chek.** Kassa o'chib qolsa yoki chekni tugatmasa, 30 daqiqadan keyin (server soati bilan) ekran
  salomlashishga qaytadi; kech kelgan eski yuborish (`seq`) tashlanadi.

**2. "Tayyorlanmoqda / Tayyor" taxtasi** (`queue_calling` moduli, 2.14): chapda pishayotgan raqamlar (o'sish tartibida),
o'ngda tayyorlar (eng yangisi birinchi), **yirik raqamlar** (ekran kengligiga qarab kattalashadi), qorong'i mavzu
(sozlamada yorug'). Raqam tayyor bo'lganda: **ovoz** ("ding-dong"), tepada "17 raqam tayyor!" yo'li va raqamning ajralib
turishi 8 soniya; kassa **"Qayta chaqirish"** bossa — "17 raqam, buyurtmangizni oling!" va ovoz yana. Sig'maydigan ro'yxat
o'zi sekin pastga suriladi, oxirida to'xtab boshiga qaytadi. Taxta `queue.*` hodisasida darhol yangilanadi.

**Rejim tanlash.** Sozlama (qurilmada, ekranning pastki chap burchagini 2 soniya bosib turish; mijoz tasodifan ochmasin):
*Avto* (chek bor paytda chek, qolgan paytda raqamlar; formatda bittasi yoqilgan bo'lsa shu), *Ikkinchi ekran*, *Raqamlar
taxtasi*; ovoz, mavzu, shrift (100/125/150%). Modul yoqilmagan bo'lsa ekran sababini yozadi ("Egasi hamkor panelida
Sozlamalar → Format sahifasidan yoqadi"), bo'sh qolmaydi.

**Tezlik va aloqa.** Maqsad: hodisadan keyin ekran 2 soniyadan tez yangilanadi. Ekran hodisani oladi va **kutmasdan** qayta
o'qiydi (so'rov kechikishi ~100 ms; testda 400 ms ichida), tayyor raqam ovozi esa hodisaning o'zidan. Real-time
sozlanmagan yoki uzilgan bo'lsa har 5 soniyada so'raydi (jonli bo'lsa ham ehtiyot uchun 30 soniyada); obuna qayta
tasdiqlanganda darhol to'liq yangilaydi. Aloqa uzilsa oxirgi chek va raqamlar turadi, burchakda "Aloqa yo'q"; tiklanganda o'zi
yangilanadi. Panelda qurilma o'chirilsa, ekran o'zi ulash ekraniga qaytadi.

**Qurilma turi va tarif.** Qurilma turi `display` (boshqa terminallar kabi kod bilan ulanadi, ulashda filial
**majburiy**). U **bepul**: tarifdagi kassa va KDS soniga kirmaydi, qo'shimcha to'lov va MRR'ga qo'shilmaydi (A3, egasi qarori
29.10.2026), tarif yoki to'lanmagan hisob-faktura ulashni to'smaydi. Ulash uchun filialda `customer_display` yoki
`queue_calling` moduli yoqilgan bo'lishi kerak. Xodim kirishi yo'q: `GET /terminal/staff` va PIN sessiyasi 403
`display_has_no_staff`.

**Oshxona ekrani.** Avval to'lov, keyin oshxona (A4): to'langan kassa buyurtmasi yopiladi (`delivered`), lekin
raqami `preparing` ekan KDS uni **oddiy chipta** sifatida ko'rsatadi: chiptaning sarlavhasida yirik **№ raqam** (buyurtma
kodi pastki qatorda), "To'langan" belgisi, kutish soati to'lov paytida to'xtamay, raqam tayyor bo'lguncha ketadi. Chiptada
**"Raqam N tayyor"** (yig'ish, expo) tugmasi: u qolgan pishayotgan qatorlarni ham tayyor qiladi va raqamni e'lon qiladi
(`POST /pos/orders/{uuid}/ready`); oxirgi qator "tayyor" bosilsa ham raqam o'zi tayyor bo'ladi. Ko'rish huquqi bor
xodimda tugma yo'q. Xizmat ko'rsatish: `kitchen.manage` yetarli.

### 2.15. Format profili (P6-11)

Bitta sozlama — filialning **formati** — kassani shu joyning ish tartibiga moslaydi (docs/PHASE6_PLAN.md, 6-bo'lim).
Profil tayyor to'plam, qulf emas: ega har bir modulni alohida yoqib-o'chira oladi (qonun qulfidan tashqari).

**Saqlanishi.** `branches.pos_settings.profile` (14 ta: `choyxona`, `osh_markazi`, `lagmonxona`, `somsaxona`,
`tamaddixona`, `stolovaya`, `kafe`, `restoran`, `kabobxona`, `baliqxona`, `fast_food`, `qahvaxona`, `toyxona`,
`dark_kitchen`) va `pos_settings.modules` — egasining profildan farq qiladigan o'zgarishlari (`{modul: true|false}`,
faqat farqlari saqlanadi). Mavjud filiallar `choyxona` (migratsiya `2026_11_10_100100`): 3-bosqich oqimi o'zgarmaydi.
Yangi do'kon ariza formasidagi formatdan (P4-22) profil oladi; do'konning keyingi filiali birinchi filialining profilini
oladi. Profil va modullarni faqat `PUT /owner/pos/format` yozadi (POS sozlamalari endpointi ularni ko'rsatmaydi va
qabul qilmaydi, lekin saqlab qoladi).

**Samarali modullar** = profil modullari + ega o'zgarishlari − qonun qulfi − tarifda yo'qlari (P4-21,
`Entitlements`; 2-to'lqin modullari yangi tarif funksiyasi qo'shmaydi — mavjud Asosiy funksiyalariga bog'langan:
`courses` → `kds`, `hostess` va `table_booking` → `bookings`, `guest_split`, `service_charge_rules`, `tips`, `staff_pay` →
`service_charge`; qolganlari Start'da). Bitta PHP API: `app(PosModules::class)->enabled($branch, PosModule::X)`. `GET /pos/bootstrap` ularni
`format` da beradi: `{profile, profile_label, mode, first_screen, modules: [...], locks: {service_charge_zero}}`. Kassa,
ofitsiant, KDS va mijoz ekrani ekran va tugmalarni **faqat shu ro'yxatga qarab** ko'rsatadi (`pos_data`: `PosFormat`,
`PosModules`, `bootstrap.modules.has(PosModule.queueNumbers)`); eski server (`format` yo'q) — choyxona.

| Modul | Nima | Tarif |
|---|---|---|
| `quick_counter` | Tez kassa: menyu panjarasi, "To'lash", "Keyingi mijoz" | hamma |
| `phone_mode` | Telefon joylashuvi, ega o'zi kassir | hamma |
| `queue_numbers`, `queue_calling` | Buyurtma raqami va talon; tayyor raqamni chaqirish (2.14) | hamma |
| `customer_display` | Mijoz ekrani / "Tayyor" raqamlar ekrani (qurilmalar soniga kirmaydi) | hamma |
| `daily_menu`, `combo_meal` | Bugungi menyu, kompleks (P6-15) | hamma |
| `batches`, `batch_writeoff` | Qozon, "keyingi partiya", hisobdan chiqarish va hosil (P6-15) | hamma |
| `terminal_card_flow` | Bank terminali oqimi, kun oxiri solishtiruvi (P6-16) | hamma |
| `rooms`, `room_fee`, `guest_items` | Xona va tapchanlar, xona puli, choy-non | hamma |
| `bookings` | Bron va oldindan buyurtma | Asosiy |
| `customer_accounts` | Nasiya | Asosiy |
| `service_charge` | Xizmat haqi | Asosiy |
| `kds` | Oshxona ekrani | Asosiy |
| `courses` | Kurslar: keyingi kurs ushlab turiladi, "N-kursni yuborish", KDS'da kurs belgisi, "kurs tayyor" (16-bo'lim) | Asosiy (KDS bilan) |
| `skewer_buttons` | Six va dona taomning ×2…×10 tez tugmalari, mangal kutish vaqti (16-bo'lim) | hamma |
| `weight_later` | Og'irlikni keyin kiritish: tortilmaguncha schyot yo'q, schyotda haqiqiy kg (16-bo'lim) | hamma |
| `table_service` | Kafe "stolga olib kelish": kassada to'lab, stol tablichkasi raqami bilan (16-bo'lim) | hamma |
| `waiter_transfer` | Ochiq stolni boshqa ofitsiantga o'tkazish (menejer) | hamma |
| `guest_split` | Schyotni mehmon (o'rin) bo'yicha bo'lish | Asosiy (xizmat haqi bilan) |
| `hostess`, `table_booking` | Hostes (bron, stol holati, kutish ro'yxati), stol broni | Asosiy (bron bilan) |
| `service_charge_rules`, `tips`, `staff_pay` | Xizmat haqi variantlari, choy puli, ofitsiant ish haqi qoidalari | Asosiy (xizmat haqi bilan) |

| Profil | Rejim, birinchi ekran | Yoqilgan modullar (`terminal_card_flow` hammasida) |
|---|---|---|
| `choyxona` | `hybrid`, zal xaritasi | quick_counter, batches, rooms, room_fee, guest_items, bookings, customer_accounts, service_charge, kds |
| `osh_markazi` | `counter`, tez kassa | quick_counter, queue_numbers, queue_calling, batches, batch_writeoff, service_charge |
| `lagmonxona` | `hybrid`, tez kassa | quick_counter, queue_numbers, queue_calling, service_charge, kds |
| `somsaxona` | `counter`, tez kassa | quick_counter, phone_mode, batches, batch_writeoff, bookings |
| `tamaddixona` | `counter`, tez kassa | quick_counter, phone_mode, batches, batch_writeoff |
| `stolovaya` | `counter`, tez kassa | quick_counter, daily_menu, combo_meal, customer_accounts, customer_display; **xizmat haqi 0%, qulf** |
| `kafe` | `hybrid`, tez kassa | quick_counter, queue_numbers, queue_calling, customer_display, service_charge, kds, table_service, service_charge_rules, waiter_transfer |
| `restoran` | `table`, zal xaritasi | bookings, service_charge, kds, customer_accounts, courses, tips, staff_pay, guest_split, waiter_transfer, hostess, table_booking, service_charge_rules |
| `kabobxona` | `table`, zal xaritasi | service_charge, kds, bookings, skewer_buttons, combo_meal (assorti), waiter_transfer |
| `baliqxona` | `table`, zal xaritasi | service_charge, kds, weight_later, waiter_transfer |
| `fast_food` | `counter`, tez kassa | quick_counter, queue_numbers, queue_calling, customer_display, combo_meal, kds |
| `qahvaxona` | `counter`, tez kassa | quick_counter, queue_numbers, queue_calling, customer_display, kds |
| `toyxona` | `table`, tadbirlar taqvimi | bookings, rooms, customer_accounts |
| `dark_kitchen` | `counter`, buyurtmalar navbati | quick_counter, kds |

**Rejim va birinchi ekran** (`first_screen`: `hall_map`, `quick_counter`, `booking_calendar`, `online_orders`). Yangi
profil o'z rejimini qo'yadi (`pos_settings.mode`), ega boshqasini tanlashi mumkin: `table` rejimida tez kassa profili
zal xaritasidan, `counter` rejimida zal profili tez kassadan boshlanadi. `pos_settings.queue_numbers` (P3-13 bayrog'i)
`queue_numbers` moduliga ergashadi.

**Ariza formati → profil** (P4-22, `FormatProfile::fromStoreFormat`): restaurant → `restoran`, cafe → `kafe`,
fast_food → `fast_food`, canteen ("Oshxona") → `stolovaya`, coffee_shop → `qahvaxona`, bakery → `somsaxona`,
teahouse → `choyxona`, catering → `toyxona`, other → `kafe`; format yo'q — `choyxona`.

**Backend tekshiruvi.** Route middleware `pos.module:<key>` (bir nechta kalit — hammasi kerak): avval tarif (403
`plan_feature_missing`, qaysi tarifda borligi bilan), keyin format (403 `module_disabled`, `data.module`). Filial
(review P6 S#2): bitta filialda ishlovchi chaqiruvchi — terminalning o'z tokeni, filialga bog'langan xodim, PIN
sessiya — doim o'z filiali bo'yicha tekshiriladi, boshqa filialni nomlasa (route'dagi `branch`, so'rovdagi
`branch_id`) — 403 `branch_forbidden`; do'kon bo'yicha ishlovchi (ega) nomlagan filial bo'yicha: `branch_id` musbat son
bo'lmasa 422, boshqa do'konniki yoki yo'q bo'lsa 404. Hech qaysi filial nomlanmasa va chaqiruvchi do'kon bo'yicha
ishlasa — do'konning kamida bitta filialida yoqilgan bo'lsa o'tadi (yozuv id bo'yicha bo'lsa, kerak joyda controller
yozuvning filialini tekshiradi). Mavjud choyxona endpointlari ham
modulga qaraydi: yangi xona yoki tapchan (`rooms`), xona tarifi yaratish/o'zgartirish (`room_fee`), choy-non qatori
(`guest_items`), yangi bron (`bookings`), yangi nasiya hisobi (`customer_accounts`), musbat xizmat haqi
(`service_charge`), KDS ulash kodi (`kds`). O'qish, o'chirish, mavjud bronning bo'nagi va nasiya to'lovi — hech qachon.
**Modul hech qachon to'lov, schyot yopish, chek, smena va qaytarishni to'xtatmaydi** — faqat sozlash va yangi oqimlarni.

**Stolovaya qulfi (VM 75).** Xizmat haqi 0% va oshirilmaydi: `service_charge` modulini yoqish — 422
`service_charge_locked`; filial yoki uning zali uchun musbat xizmat haqi — 422 `service_charge_locked`; do'kon bo'yicha
(`branch_id` yo'q) xizmat haqi stolovaya filialida 0% bo'lib o'qiladi (`DiningFeeCalculator`; joy narxi qoladi).

**Shablonlar (B10).** `POST /owner/pos/format/template` profilning namunaviy sexlarini filialga va taomlarini
do'kon menyusiga qo'shadi, **bor narsani hech qachon o'zgartirmaydi**: shu nomdagi sex (yoki osh/mangal/salat bar/choy
turidagi sex) va shu nomdagi mahsulot o'tkazib yuboriladi; taomlar o'chirilgan va 0 narx bilan qo'shiladi (ega narxini
kiritib yoqadi), kategoriya nomi bo'yicha topiladi yoki yaratiladi; MXIK bo'sh (fiskal tayyorlik so'raydi). Qayta
bosilsa hech narsa qo'shilmaydi. Har o'zgarish audit jurnalida: `settings.pos_format_changed` (profil o'zgarishi
`profile_from` / `profile_to` bilan), `settings.pos_template_applied`.

## 3. Buyurtma holatlari POS'da

Yangi holat qo'shilmaydi, mavjud `OrderStatus` ishlatiladi. Oshxona bosqichlari **qator darajasida** (yangi maydon,
10-bo'lim) kuzatiladi.

| Holat | POS'da ma'nosi |
|---|---|
| `accepted` | xodim buyurtma ochdi (POS buyurtmasi qabul qilish bosqichisiz shu holatda yaratiladi) |
| `preparing` | kamida bitta qator oshxonaga yuborilgan; zal stoli yopilguncha shu holatda qoladi (yangi qatorlar qo'shilsa ham) |
| `ready` | olib ketish/fast food: hamma qator tayyor, mijoz chaqiriladi. To'lanmagan bo'lsa: schyot, to'lov, bekor qilish va **qatorni o'chirish** (yuborilgan qator qoidasi: sabab, `orders.void_item` yoki menejer tasdig'i) ishlaydi; boshqa o'zgarish (yangi qator, chegirma, mehmonlar soni) 422 `order_closed` |
| `delivered` | hammasi to'langan va buyurtma yopilgan (stol bo'shadi / mijoz oldi) |
| `canceled` | bekor qilindi (sabab bilan) |

```mermaid
stateDiagram-v2
    [*] --> accepted: kassir/ofitsiant ochdi
    accepted --> preparing: birinchi "Yuborish"
    preparing --> ready: olib ketish, hammasi tayyor
    preparing --> delivered: zal, to'landi va yopildi
    ready --> delivered: mijoz oldi
    accepted --> canceled
    preparing --> canceled: orders.cancel
    ready --> canceled
```

Onlayn buyurtmalar (Telegram, mobil) avvalgidek `new` dan boshlanadi.

- **"Fiskal kutmoqda"** yangi `OrderStatus` emas. Bu — to'langan, lekin sotuv cheki hali tasdiqlanmagan buyurtma:
  u `delivered` ga o'tmaydi, kassada alohida ro'yxatda turadi va chek chiqqach yopiladi (4.5).
- **Bron** o'z holatlariga ega (6.1) va buyurtma emas. "Keldi" bosilganda oddiy POS buyurtmasi `accepted` holatida
  ochiladi (`PosOrderOpener`), oldindan buyurtma qatorlari "ushlab turish"da va muddati bilan qo'shiladi.

## 4. Fiskal: v1 dan, provayderga bog'liq bo'lmagan qatlam

### 4.1. Nega v1 dan

- **VM 393** (943-son qarorga o'zgartirish) **22.10.2026 dan** umumiy ovqatlanishda soliq organlari tizimi bilan
  integratsiya qilinmagan hisob va buyurtma dasturlarini taqiqlaydi. Avvalgi "fiskalsiz v1" qarori (POS buyurtmani
  yuritadi, chekni restoranning alohida kassasi chiqaradi) aynan shu taqiqlangan holat. Jarimani restoran to'laydi:
  oxirgi chorak sof tushumining 2%, takrorlansa 20%.
- Choyxonaga sotuv chekidan tashqari **bo'nak** (bron avansi) va **kredit** (nasiya) cheklari kerak. 943-son qaror
  chekdagi to'lov turlarini sanaydi: sotuv, qaytarish, bo'nak, bo'lib to'lash, kredit. To'lov shakli: naqd, bank
  kartasi, QR yoki aralash. Chekda MXIK, birlik, miqdor, narx, QQS stavkasi va summasi, karta turi, to'lov shakli va
  to'lov turi bo'ladi.
- Shuning uchun fiskal qatlam v1 ning bir qismi. Qaysi yo'l bilan ulanishi (4.8) hali tanlanmagan, lekin kod ikkala
  yo'lga bir xil tayyorlanadi.

### 4.2. Qatlam tuzilishi

Backend'dagi hamma joy chekni bitta kirish nuqtasi orqali so'raydi — `App\Domain\Fiscal\FiscalIssuer`. Provayder bilan
to'g'ridan-to'g'ri hech kim gaplashmaydi.

```mermaid
flowchart LR
    BIL[Pos/Billing<br/>schyot yopish, qaytarish] --> FI
    BOOK[Pos/Booking<br/>bron avansi] --> FI
    ACC[Pos/Accounts<br/>nasiya to'lovi] --> FI
    PAY[Payme / Click webhook<br/>Mini App to'lovi] -- recordExternal --> FI
    FI[FiscalIssuer] --> FR[(fiscal_receipts)]
    FI --> GW{FiscalGateway}
    GW --> SB[SandboxFiscalGateway<br/>pilotgacha]
    GW --> NL[NullFiscalGateway<br/>faqat demo]
    GW --> PR[provayder drayveri<br/>B yo'li, P3-32]
    GW -.-> VK[Rizqimning o'z virtual kassasi<br/>A yo'li, keyin]
```

| Qism | Vazifasi |
|---|---|
| `FiscalIssuer` | Yagona kirish nuqtasi. `issue(FiscalDocument)` — chekni ro'yxatdan o'tkazadi yoki shu idempotentlik kaliti bilan avval chiqqan chekni qaytaradi. `recordExternal(...)` — to'lov tizimi o'zi chiqargan chekni yozadi (Payme `SetFiscalData`, Click fiskal ma'lumoti). `hasPending(...)` — chek hali provayder javobini kutyaptimi (smena yopilishini to'xtatadi) |
| `FiscalLineBuilder` | POS qatoridan chek qatorini quradi: `forOrderItem` (taom yoki uning bo'lingan ulushi), `forCharge` (`room_fee`, `place_fee`, `min_spend_topup`, `service_charge`, `deposit`, `booking_fee`, `credit`, `delivery`). MXIK, birlik va QQS menyudan va do'kon soliq rejimidan olinadi. Fiskal rejim o'chiq do'konda MXIK'siz qator ham quriladi (chek `non_fiscal`), fiskal rejimda MXIK majburiy |
| `FiscalDocument` | Provayderdan mustaqil chek: tur (`FiscalReceiptType`: `sale`, `refund`, `advance`, `credit`), do'kon, filial, terminal, qatorlar, to'lovlar, jami, idempotentlik kaliti, asl chek (qaytarish uchun), mavzu (buyurtma, schyot, bron to'lovi, nasiya yozuvi) |
| `FiscalLine` | Chek qatori: nom, MXIK, qadoq kodi, birlik, miqdor, narx, summa, QQS stavkasi va summasi, komitent STIRi, markirovka kodi |
| `FiscalPayment` | To'lov: shakl (`FiscalPaymentForm`: `cash`, `card`, `qr`, `mixed`), summa, karta turi, tranzaksiya raqami; `prepayment` belgisi — avval bo'nak cheki bilan olingan avans qismi (bugun olingan pul emas); `credit` belgisi — nasiyaga sotilgan qism (pul keyin kredit cheklari bilan keladi). Ikkalasi ham faqat sotuv chekida va bitta to'lovda bittasi |
| `FiscalIssueResult` | Natija: chek `uuid`'i, holat (`issued` yoki kutilmoqda), fiskal belgi, QR havola, xato |
| `FiscalGateway` (drayver) | Provayderga xos qism. `SandboxFiscalGateway` provayderga o'xshab ishlaydi (fiskal belgi, QR, xato va kechikishlar ham) — pilotgacha shu. `NullFiscalGateway` — faqat demo. Haqiqiy provayder drayveri — P3-32. Qaysi drayver ishlashi do'kon sozlamasida (`stores.fiscal_settings`) |

Fiskal qism **alohida va kam o'zgaradi**: virtual kassada fiskal qismdagi har o'zgarish qayta ekspertiza talab qiladi.
UI, menyu va POS oqimidagi o'zgarishlar `App\Domain\Fiscal` ga tegmasligi kerak.

### 4.3. Fiskal ma'lumot: MXIK, birlik, QQS, soliq rejimi

- **Mahsulotda** (P3-11): `kind` (`dish` yoki `service`), `mxik_code`, `package_code`, `vat_rate` (bo'sh bo'lsa do'kon
  standarti); variantda `unit_label`. Chekdagi nom menyudagi nom bilan bir xil bo'ladi.
- **Do'konda**: `tin` (STIR), `tax_regime` — `vat` (QQS 12%), `vat_simplified` (soddalashtirilgan, QQS 6%; ixtiyoriy,
  2030-yil 1-yanvargacha), `turnover` (aylanma soliq — chekda QQS yo'q). Rejim oy boshidan almashadi.
  `fiscal_settings`: drayver, yoqilganmi, menyuda bo'lmagan qatorlar (xona puli, joy narxi, minimal summa farqi, xizmat
  haqi, avans) uchun MXIK kodlari va birliklar.
- **QQS narx ichida**: QQS = summa × stavka / (100 + stavka), tiyingacha yaxlitlanadi. Misol: 4 480 000 so'mlik chekda
  12% QQS — 480 000.
- **Fiskal rejimda MXIK'siz taom yoki xizmat sotilmaydi.** Web panelda MXIK, birlik va QQS ommaviy tahrirlanadi
  (P3-23).
- Taklif qilingan MXIK bog'lanishi (tadqiqotdan; go-live'dan oldin tasnif.soliq.uz va buxgalter bilan tekshiriladi, T1):

| Tushum qatori | Guruh yoki kod |
|---|---|
| Choy, non, osh, shashlik va boshqa taomlar | 10202001 (taomnoma) guruhidagi sinflar |
| N kishilik set | 10202001002000000, birlik "dona (to'plam)" — tekshiriladi |
| Bron xizmati (alohida haq olinsa), ushlab qolingan avans | 10202002003000002 "boshqa bron va joy band qilish xizmatlari" |
| Avans | bo'nak cheki; qator kodi 10202002004000001 (majburiy depozit uchun oldindan to'lov) yoki bron kodi |
| Xona puli, joy narxi, xizmat haqi | 10202002 guruhi, aniq kod noma'lum |
| Oshpaz xizmati, qozon yoki oshxona ijarasi, banket | 10202002 yoki 10202003, aniq kod noma'lum |

### 4.4. Chek turlari va ketma-ketliklar

| Chek | `FiscalReceiptType` | Qachon | Qaysi qism chaqiradi | QR va fiskal belgi |
|---|---|---|---|---|
| Sotuv | `sale` | schyot to'langanda — har bir bo'lingan schyotga alohida; nasiyaga yopilgan schyot ham **to'liq summaga** | `Pos/Billing` (P3-18) | bor |
| Qaytarish | `refund` | pul qaytarilganda (yopilgan smenaning to'lovi bo'lsa ham); asl sotuv chekiga bog'lanadi | `Pos/Billing` | bor |
| Bo'nak | `advance` | bron avansi olinganda | `Pos/Booking` (P3-17) | yo'q |
| Kredit | `credit` | nasiya qarzi to'langanda, har bir to'lovga alohida | `Pos/Accounts` (P3-17) | yo'q |

**Bron avansi: bo'nak → sotuv.** Avans olinganda olingan summaga bo'nak cheki chiqadi (u soliq hisobotiga tushmaydi).
Yopishda **to'liq summaga** sotuv cheki chiqadi, avans uning to'lov qismida "oldindan to'langan" bo'ladi. Shuning uchun
ikki marta hisoblanish yo'q. Misol: 12 kishilik guruh payshanbaga kabinka band qiladi va 1 000 000 so'm avansni Click
orqali to'laydi. Payshanba hisobi: taomlar 3 800 000, xona puli 300 000, xizmat haqi 10% (taomlardan) 380 000, jami
**4 480 000 so'm**.

| Qadam | Chek | Summa | Qatorlar | To'lov |
|---|---|---|---|---|
| Bron kuni | **Bo'nak** | 1 000 000 | 1 qator: "Zaklad (bron)" | QR |
| Payshanba, yopish | **Sotuv** | **4 480 000** (to'liq) | taomlar 10202001 kodlari bilan; xona puli va xizmat haqi 10202002 qatorlari; QQS 12% bo'lsa ichida 480 000 | 1 000 000 avans hisobidan + 3 480 000 bugun (naqd va karta bo'lsa "aralash") |
| Bron bekor, avans qaytarildi | chek yo'q (buxgalter.uz tavsiyasi) | −1 000 000 | — | hujjatlar: ariza, shaxsni tasdiqlovchi hujjat nusxasi, qaytarish dalolatnomasi, naqd bo'lsa chiqim orderi, asl bo'nak cheki |
| Mehmon kelmadi, avans ushlab qolindi | ehtimol **sotuv** (bron xizmati), T3 | 1 000 000 | 10202002003000002 | — |
| Yopilgan schyot avans qismi bilan qaytarildi (P3-35) | **qaytarish** (asl sotuv chekiga bog'langan) | qaytarilgan summa | sotuv chekining qatorlari ulushi bilan | avans olingan shaklda, `prepayment: true`: pul mehmonga emas, avansga qaytadi; avans yana bron daftarida (`booking_payments`) va keyin yuqoridagi qatorlardek qaytariladi yoki ushlab qolinadi |

**Tadbir to'lov jadvali: bir nechta bo'nak → bitta sotuv (P6-53).** To'y yoki banketning zaklad, oraliq va yakuniy
to'lovlari jadval qatorlari (`banquet_payments`). Kassada olingan har bir to'lov (naqd, karta, statik QR; qatorning bir qismi
ham bo'ladi — qolgani yangi qator) darhol **bo'nak** cheki (bitta qator "Tadbir zakladi (zaklad)" / "oraliq to'lov", MXIK
`banquet_settings.advance_mxik`, bo'lmasa `deposit`); pul smenaga tushadi (X/Z `banquets` bo'limi, savdoga kirmaydi). Bank
o'tkazmasini menejer panelda yozadi: smenasiz, cheksiz (hisob-faktura/ESF tizimdan tashqarida — egasi tasdiqlaydi), lekin
to'langan summaga kiradi va yakuniy sotuv chekida avanslar kabi `prepayment` bo'ladi (buxgalter tasdiqlaydi, T10). Yakuniy
hisob (P6-54) — tadbirning **to'liq summasiga bitta sotuv cheki**, barcha avanslar `prepayment` qismida. Bekor qilishda
qoida jadvali (tadbirgacha kunlar → to'langanning ushlab qolinadigan %, menejer sabab bilan o'zgartira oladi) qismlarni
hisoblaydi: qaytariladigan qism — har bir bo'nak chekiga bog'langan **qaytarish** cheki (naqd ochiq smena kassasidan),
ushlab qolingan qism — "Bekor qilish haqi" xizmat qatorining **sotuv** cheki, to'lovi `prepayment` (bo'nak olingan shaklda;
MXIK `cancellation_mxik`, bo'lmasa `booking_fee`; T3, T11). Bank o'tkazmasi qismiga chek yo'q (qaytarish — "o'tkazma bilan
qaytariladi" belgisi). Yangi `FiscalReceiptType` yo'q.

**Tadbirning yakuniy hisobi: bitta sotuv cheki (P6-54).** Tadbir kuni buyurtma (stolsiz zal buyurtmasi, tadbirga bog'langan)
ochiladi; ichimlik va qo'shimcha taomlar — uning oddiy qatorlari. Yakuniy hisobda paket × max(kelgan, kafolatlangan, minimal
mehmon) — hech qachon kafolatlangandan kam emas —, har zal ijarasi va qo'shimchalar (har mehmonga — shu son bilan) buyurtmaning
`banquet` qatoriga yoziladi (chekda har biri o'z qatori, MXIK `banquet_ops_settings`: paket, zal, qo'shimcha — buxgalter
tasdiqlaydi, T12); xizmat haqi faqat tadbir kuni buyurtma qatorlariga (filial qoidasi), joy narxi olinmaydi. Buyurtma bitta
schyot bo'ladi, to'langan barcha avanslar (kassa va bank o'tkazmasi) `prepayment` bilan ayiriladi (bo'nak olingan shakllarda,
eng eskisidan; o'tkazma — karta shaklida, T10), qolgani kassada istalgan usulda. Schyot yopilganda **to'liq summaga bitta sotuv
cheki**: `prepayment` qismlari + kassadagi to'lov = chek summasi. Avanslar summadan ko'p bo'lsa schyot avansdan to'liq to'lanadi,
ortig'i eng yangi avansdan uning bo'nak chekiga bog'langan **qaytarish** cheki bilan qaytariladi (naqd — ochiq smenadan, menejer
tasdig'i bilan). Yakuniy schyotni bo'lish bu bosqichda yo'q. Tadbir davomida uning buyurtmasi faqat yakuniy hisob orqali
schyot qilinadi va to'lanadi (oddiy schyot va to'lov — 409 `banquet_settle_first`), shuning uchun avans har doim shu bitta
chekda ayiriladi. Yakuniy hisob cheki chiqqandan keyin qo'shilgan buyurtma — o'z schyoti va o'z sotuv cheki (bitta yakuniy
hisob — bitta chek). Bu qoidadan oldin buyurtmasi alohida to'lanib yopilgan tadbirda yakuniy hisob banket summasini avanslar
bilan alohida schyotda oladi (ikki sotuv cheki).

**Nasiya: sotuv → kredit.** Xizmat ko'rsatilgan kuni to'liq summaga sotuv cheki chiqadi (to'lovgacha kechiktirilmaydi).
Qarzning har bir to'lovida kredit cheki chiqadi. Misol: hisob 850 000 so'm, mijoz 350 000 ni naqd to'laydi, 500 000 ni
keyingi haftaga qoldiradi.

| Qadam | Chek | Summa | Izoh |
|---|---|---|---|
| Xizmat ko'rsatilgan kun | **Sotuv** | **850 000** (to'liq) | fiskal, QR bilan; 350 000 naqd, 500 000 nasiyaga (to'lov qismida `credit` belgisi; mijoz hisobida qarz) |
| Bir hafta o'tib | **Kredit** | 500 000 | QR va fiskal belgisiz; qarz yopiladi |
| Bo'lib to'lansa | **Kredit** (har biri) | 200 000 + 300 000 | har bir to'lovga alohida chek |
| Schyotning nasiya qismi qaytarildi (P3-35) | **Qaytarish** (asl sotuv chekiga bog'langan) | qaytarilgan summa | to'lov qismida `credit: true` (pul qaytmaydi), qarz `customer_account_entries` da tuzatish bilan kamayadi. Mijoz qarzni to'lab bo'lgan bo'lsa qaytarish rad etiladi: to'langan qismi kredit cheki bilan chiqqan, uni menejer qo'lda hal qiladi |

Bo'nak va kredit cheklari fiskal belgisiz, shuning uchun avans qoldig'i va nasiya qarzi POS ichidagi daftarda yashaydi
(`booking_payments`, `customer_account_entries`). Bu daftar Rizqim ichida, chek oqimi bilan bitta tizimda yuritiladi.
Sotuv chekida avans qismi qanday ko'rsatilishi (T2) va to'liq to'lanmagan sotuv chekida to'lov shakli (T4) provayder
bilan aniqlanadi.

### 4.5. Qayta yuborish va "fiskal kutmoqda"

- Har bir chek idempotentlik kaliti bilan so'raladi: qayta so'rov yangi chek yaratmaydi, avvalgisini qaytaradi.
- Provayder javob bermasa yoki xato bersa, chek `fiscal_receipts` da kutilmoqda holatida qoladi va navbat uni qayta
  yuboradi. Sotuv yo'qolmaydi.
- Provayder rad etgan (`failed`) chekni kassadagi "Qayta yuborish", buyurtmani yopish va smenani yopish **o'sha chek
  sifatida qayta yuboradi** (P3-35, `FiscalIssuer::reissue`). Chekni yuborayotgan urinish ijara (`lease_token`) ushlaydi:
  qo'lda qayta yuborish boshqa urinish ketayotgan chekni ikkinchi marta yubormaydi, kech kelgan "rad etildi" javobi
  chiqqan chekni buzmaydi.
- Chek chiqmaguncha buyurtma yopilmaydi: kassada **"fiskal kutmoqda"** ro'yxati ko'rinadi.
- **Rad etilgan yoki javobsiz chekdan chiqish yo'llari** (`FISCAL_REFUSED_WAYS_OUT`; o'chiq bo'lsa hammasi avvalgidek).
  - Kassada rad etilgan chek: **«Chek rad etildi: {sabab}. Pul olingan, mijozdan qayta so'ramang. Menejerga ayting.»**
    Javobsiz qolganida avvalgi so'zlar.
  - **Tuzatib qayta yuborish:** menyuda MXIK yoki QQS tuzatiladi, o'sha chek yangi ma'lumot bilan ketadi. Summa,
    miqdor, narx, to'lov va sotuv vaqti hech qachon o'zgarmaydi; avvalgi ma'lumot tarixda qoladi. Provayderda bo'lishi
    mumkin bo'lgan chek, u «yo'q» demaguncha, o'sha eski ma'lumot bilan ketadi (ikki chek chiqmasin).
  - Qayta yuborilgan chek **sotuv kunidagi soliq rejimi va QQS** bilan ketadi (buxgalter tasdiqlaydi). Bugungi rejim —
    faqat egasi (yoki RIZQIM) ataylab tanlasa; qaytarish cheki har doim sotuvniki.
  - **Smena va xona:** pul to'liq olingan, faqat cheki yo'q buyurtma smenani yopishga, stolga va xonaga to'sqinlik
    qilmaydi. Kassir **«N ta sotuvning cheki chiqmagan, jami X so'm. Pul smenaga kirgan. Chek keyin chiqariladi.»** ni
    ko'rib, «Smenani yopish» yoki «Navbatga o'tish» ni tanlaydi. Sotuv pulni olgan smenaniki bo'lib qoladi (X/Z
    «Cheki chiqmagan sotuvlar»), chek kelganda ikkinchi marta sanalmaydi. Bo'lingan schyotning to'lanmagan qismi yoki
    schyotga kirmagan taom buyurtmani avvalgidek ushlaydi.
  - Cheki umuman yozilmagan schyot va qaytarish (MXIK yo'q) har 3 soatda qayta so'raladi; bir kundan oshsa RIZQIM
    xabardor bo'ladi (OPERATIONS.md §54).
- **Nol summali sotuv cheki chiqarilmaydi** (X to'lqini, audit M2). Summasi 0 bo'lgan chek fiskal hujjat sifatida
  yaroqsiz ("Chek summasi noldan katta bo'lishi kerak", `FiscalDocumentValidator`; provayderlar ham rad etadi),
  shuning uchun 100% chegirmali schyot **cheksiz** yopiladi: `fiscal_status` = `not_required`, "fiskal kutmoqda"
  ro'yxatiga tushmaydi, smenani yopishga to'sqinlik qilmaydi. Sotuv bo'lmagani uchun aylanma va QQSga ham kirmaydi;
  chegirma X/Z da ko'rinadi (`discounts.complimentary`). Xuddi shunday, sotuv cheki hali chiqmagan (to'liq
  to'lanmagan) schyotdagi to'lov qaytarilganda **qaytarish cheki chiqmaydi** (`not_required`, 2.10): bog'lanadigan
  sotuv cheki yo'q.
- **Bepul (100% chegirmali) buyurtma hisobotlarda** (X to'lqini 2-bosqich). Bitta qoida hamma joyda: u **buyurtma va
  schyot** (sanaladi), **tushumi yo'q**; taomlari ro'yxat narxida sotilgan, butun summasi — chegirma. Shunga ko'ra:
  X/Z va kun hisobotida `sales.bills` ga kiradi, `sales.average_bill` = `bills_total / bills` uni ham bo'ladi (ega
  analitikasidagi `average_check` = tushum / yetkazilgan buyurtmalar bilan bir xil); `by_channel[].orders` va
  `by_waiter[].orders` da sanaladi (summasi 0; faqat bepul schyoti bor ofitsiantning ham qatori bor — ilgari to'lov
  qatori bo'lmagani uchun bu sanoqlardan tushib qolar edi); kun hisoboti `discounts.complimentary {count, amount}` ni
  beradi va kechki Telegram hisoboti "Chegirma: ... (100% bepul: N ta, ...)" deb yozadi; buxgalter faylida "Cheklar"
  va "Sotuv" ga kiradi (taomlar ro'yxat narxida, "Chegirmalar" qatori uni ayiradi, "Jami" = schyotlar jami); foyda
  hisobotida tushum chegirmadan oldin, bepul schyot to'liq `discount` da, `profit_after_discount` tannarxi ma'lum
  qatorlar chegirmasini bir marta ayiradi (food cost % ro'yxat narxiga nisbatan, har qanday chegirmali sotuv kabi).
- Kutayotgan chek bor bo'lsa **smena yopilmaydi** (`FiscalIssuer::hasPending`; yuqoridagi yo'llar yoqilganda kassir
  ogohlantirishni tasdiqlab yopadi).
- Xato chek (MXIK, birlik, miqdor, summa yoki QQS) tuzatish cheki bilan to'g'rilanadi — nomuvofiqlik topilgan oy uchun
  soliq hisoboti muddatigacha. Uni qanday chiqarish provayder tanlangach aniqlanadi.

### 4.6. Internet uzilishi va 48 soat

Virtual kassa talabi: 48 soat offlayndan keyin kassa avtomatik bloklanadi; real vaqtda yuborib bo'lmagan birinchi
offlayn chek operatorga 48 soat ichida yetishi kerak. Choyxonada hisob 5–6 soat ochiq turadi, shuning uchun qisqa
uzilish bu chegaraga yetmaydi. Lekin ochiq xona hisoblari qurilmada saqlanadi, offlayn cheklar navbatda turadi va kassa
48 soatdan **ancha oldin** ogohlantiradi (5-bo'lim). Bulutli provayder offlaynda chek chiqara oladimi — provayder bilan
tekshiriladi.

### 4.7. Ikki marta hisoblashdan himoya

Agar bitta korxona cheklarni ham Rizqim'dan, ham alohida onlayn-NKMdan chiqarsa, aylanma va QQS hisobotida sotuv ikki
marta hisoblanadi. Shuning uchun Rizqim chek chiqaradigan joyda eski kassa **o'sha sotuvga** chek chiqarmaydi. Bu
o'rnatish yo'riqnomasiga va ega qo'llanmasiga yoziladi (P3-34). Mini App'ning Payme/Click cheki ham bitta marta:
to'lov tizimi chiqargan chek `recordExternal` bilan yoziladi, POS u buyurtmaga qayta chek chiqarmaydi.

**Boshqa kassada chiqarilgan chek** (provayder ishlamadi, chek zaxira kassadan berildi) Rizqim'da qo'lda belgilanadi:
kassa raqami, chek raqami, vaqti, summa (sotuvnikiga teng), sabab; rasm ixtiyoriy. Rizqim u chekni boshqa hech qachon
yubormaydi. Ikki chekdan himoya: provayder avval so'raladi; bizniki ketgan bo'lishi mumkin bo'lsa ikkinchi tasdiq
so'raladi; bitta kassa + raqam bitta sotuvga (`FISCAL_REFUSED_WAYS_OUT`, 4.5).

### 4.8. Fiskal yo'l: B yoki A

| Yo'l | Mazmuni | Holat |
|---|---|---|
| **B. Provayder orqali** | Reyestrdagi virtual kassa provayderi (masalan, Rahmat/Multikassa, REGOS, E-POS) Rizqim buyurtmasidan API orqali chek chiqaradi | Provayder hali tanlanmagan. Asosiy shart: **bo'nak va kredit cheklarini API orqali qo'llashi** (T7). Hujjat va sinov kalitlari kelsa — P3-32. Xavf: 943-son qarorning 16¹ va 25-bandlari "QR chek chiqarish uchun ulangan ikkilamchi tizim"ni nishonga oladi (T8) |
| **A. Rizqimning o'z virtual kassasi** | OFD bilan shartnoma, OFD va Kiberxavfsizlik markazi xulosalari, davlat reyestri, hamkor TXKM | Keyinroq qaror. Real muddat taxminan 3–6 oy; fiskal qismdagi har o'zgarish qayta xulosa talab qiladi |

Provayder tanlanguncha sandbox drayver ishlaydi va **real tushum bilan pilot boshlanmaydi**. Egasi Soliq qo'mitasi va
OFD'ga yozma so'rov yubormaslikka qaror qildi; shuning uchun integratsiya yetarliligi provayderning hujjati va
kafolatiga tayanadi.

### 4.9. Buxgalter va provayder bilan tekshiriladigan nuqtalar

| # | Nima | Nega muhim | Kim yopadi |
|---|---|---|---|
| T1 | Choy, non, asosiy taomlar, xizmat haqi, joy puli, kabinka ijarasi, oshpaz xizmati, qozon ijarasi uchun aniq 17 xonali MXIK kodlari va birliklar | Fiskal rejimda MXIK'siz sotib bo'lmaydi | Buxgalter, tasnif.soliq.uz, provayder |
| T2 | Sotuv chekida avans qismi qanday ko'rsatiladi (alohida maydonmi yoki to'lov shakli ichidami) | Avans ofseti chekda to'g'ri chiqishi | Provayder |
| T3 | Ushlab qolingan avansga qanday chek chiqadi | Kelmagan bron | Soliq maslahatchisi |
| T4 | To'liq to'lanmagan (nasiya) sotuv chekida to'lov shakli | Nasiya oqimi | Provayder |
| T5 | Ovqatsiz xona yoki hovli ijarasi ovqatlanish xizmatimi yoki mulk ijarasimi | Kod va soliq tartibi o'zgarishi mumkin | Soliq maslahatchisi |
| T6 | Aylanma soliq chegarasi: 1 mlrd so'm (Soliq kodeksi) yoki 12 000 BHM (PF-100) | Rejim va QQS sozlamasi | Buxgalter |
| T7 | Tanlangan provayder bo'nak va kredit cheklarini API orqali qo'llaydimi | v1 ning asosiy talabi | Provayder (P3-32) |
| T8 | VM 393 bo'yicha "integratsiya" ta'rifi va provayder orqali ulanish yetarliligi | Butun POS ning qonuniyligi | Provayderning yozma kafolati (egasi rasmiy so'rov yubormaydi) |
| T9 | Markirovkali ichimliklar ovqatlanishda stolda skanerlanadimi (PF-175) | Suv va ichimlik sotuvi | Provayder, buxgalter |
| T10 | Tadbir uchun bank o'tkazmasi (hisob-faktura/ESF tizimdan tashqarida) yakuniy sotuv chekida `prepayment` sifatida ko'rsatiladimi | Banket hisobi, P6-53 | Buxgalter |
| T11 | Bekor qilingan tadbirning ushlab qolingan zakladi: "Bekor qilish haqi" xizmati sotuvi va uning MXIK kodi; qaytarilgan zaklad — qaytarish cheki | Banket bekor qilish, P6-53 | Buxgalter, soliq maslahatchisi |
| T12 | Yakuniy tadbir chekida banket paketi, zal ijarasi va qo'shimchalar MXIK kodlari (ovqatlanish xizmati yoki ijara), paketni bitta qator "kishi" birligida ko'rsatish | Banket yakuniy hisobi, P6-54 | Buxgalter |

### 4.10. Fiskal terminal oqimlari (P6-16, D5)

Egasi: joylarda karta va naqdga chek chiqaradigan fiskal terminal bor. 22.10.2026 dan summani unga qayta terish ham
(VM 393, 14(a)), Rizqim'ni unga chek uchun ulash ham (VM 943 25-band: TXKM reyestrdan chiqariladi) mumkin emas.
Shuning uchun **chekni doim Rizqim chiqaradi**, terminal faqat kartani oladi yoki Rizqim'ning o'zi smart-kassada
ishlaydi. Hammasi `terminal_card_flow` moduli ortida (barcha profillarda yoqilgan); to'lov, chek va smena yopilishi
modulga bog'liq emas.

| Filial rejimi (`card_mode`) | Karta qayerda | Chek | Kassir nima qiladi |
|---|---|---|---|
| `terminal_only` | Bankning alohida terminali, TXKM "faqat terminal" rejimiga o'tkazgan | Rizqim (provayder virtual kassasi), to'lov shakli **karta** | Terminal chekidagi tranzaksiya (RRN) raqamini teradi (majburiy), kartaning oxirgi 4 raqamini ham (ixtiyoriy) — ikkalasi Rizqim chekida |
| `smart_kassa` | Android smart-kassaning o'zi (Sunmi P2/P3) | Provayderning shu qurilmaga bog'langan virtual kassasi (`devices.smart_kassa`, `fiscal_kassa_id`, `fiscal_settings.smart_kassa_driver`) | Hech narsa qo'shimcha: RRN qurilmadan keladi (B bosqichi) |

- **Smart-kassa raqami (review P6 S#4).** `fiscal_kassa_id` — 6–32 belgi (lotin harflari, raqamlar, `-`; katta harf
  bilan saqlanadi), do'konning boshqa faol qurilmasida va istalgan do'konning faol smart-kassasida takrorlanmaydi
  (bazada qisman unique indekslar). Saqlashdan oldin va har bir chek yoki karta jamini yo'naltirishdan oldin provayder
  so'raladi: `SmartKassaGateway::kassaBelongsTo(kassa, STIR)` — kassa do'kon STIRiga tegishlimi (`SmartKassaRouting`).
  Tegishli bo'lmasa chek oddiy kassa kabi `driver` ga ketadi, provayder jami so'ralmaydi. Sandbox qoidasi (sodda):
  kassa raqami do'kon STIRi bilan boshlansa yoki platformaning `config('fiscal.sandbox.kassas')` jadvali (kassa →
  STIR; ega qo'sha olmaydi) uni shu STIR ostida bilsa — tegishli.
| `none` | — | Rizqim | Faqat naqd va QR |

- **O'rnatish ro'yxati** (filial bo'yicha, ega belgilaydi; kim va qachon yoziladi): eski kassa Rizqim sotuvlariga
  chek chiqarmaydi (4.7); bank terminali rejimi sozlangan; har kassada 2D skaner bor. Ro'yxat to'liq bo'lmasa ham
  hech narsa bloklanmaydi — panel va kassa "o'rnatish tugallanmagan" deb ko'rsatadi.
- **Kun oxiri.** Smena yopilayotganda (yoki undan keyin) kassir bank terminalining kunlik jamini kiritadi, terminal
  hisobotining tranzaksiyalarini import qiladi yoki smart-kassa provayderining o'z jamini oladi. Rizqim tomoni —
  smenadagi karta to'lovlari, shu kassada kartada olingan bron avanslari va nasiya to'lovlari, karta qaytarishlari
  ayirilgan. Farq filialning chegarasidan (standart 0) katta bo'lsa egaga ogohlantirish boradi va Z da qator chiqadi;
  import qilingan tranzaksiyalar RRN bo'yicha juftlanadi, mos kelmaganlari ko'rsatiladi.
- **Umumiy bank terminali (review P6 C#M2).** Standartda bitta hisobot — bitta smena (har kassaning o'z terminali,
  har Z da yopiladi). Filial sozlamasi `shared_terminal` (kassalar bitta terminalni bo'lishadi yoki kassada kuniga
  bir necha smena): terminal kuniga bir marta yopiladi deb olinadi — filial va biznes kun bo'yicha **bitta** hisobot
  (`shared`), uning Rizqim tomoni shu kunning o'z hisoboti yo'q barcha smenalarining karta puli yig'indisi (`shifts`).
  Kunlik jamni istalgan Z kiritishi mumkin, oxirgi kiritilgani (odatda kunning oxirgi Z i) kunniki. Bir filialda bir
  necha bank terminali, ba'zi kassalar umumiy — modellanmagan (u yerda har smena o'z hisoboti bilan).
- **Qachon hisoblanadi (review P6 S#5).** Hisobot qamragan smenalardan biri ochiq ekan solishtirish dastlabki:
  ogohlantirish yo'q, finance.manage'siz chaqiruvchiga (kassa, kassir, menejer) Rizqim tomoni, chegara va farq
  ko'rsatilmaydi (`final` = false, maydonlar `null`) — jami chekdan teriladi, Rizqim raqamiga moslanmaydi; chegara
  kassaga bootstrap'da ham yuborilmaydi. Hammasi yopilgach (`final`) farq chegaradan katta bo'lsa egaga bir marta
  xabar boradi (shu farq uchun qayta emas). Ogohlantirish yopishqoq: `over_threshold` qaytib `false` bo'lmaydi,
  tuzatish oldingi yozuvni `history` ga (va audit jurnaliga) qo'shadi. Smena Z idan keyin hisobotni faqat
  `finance.manage` tuzatadi (403 `bank_report_locked`); smenani yopish so'rovi o'zi uni hali kiritishi mumkin. Bu ikki marta hisoblashni
  (bank terminali o'zi ham chek chiqarib qo'ygan sotuv) va yo'qolgan karta to'lovini ushlaydi (2-bo'lim, "Fiskal"
  o'lchovi).
- **Interfeys tayyor, provayder yo'q.** `SmartKassaGateway` (`kassaBelongsTo`, `kassaStatus`, `cardTotals`) — hozir faqat sandbox;
  haqiqiy provayder (P3-32) shu interfeysni amalga oshiradi. Ochiq savol (tadqiqot §4): alohida terminalda olingan
  karta to'lovi virtual kassa chekiga qanday bog'lanadi — provayder javob beradi.
- API: [API.md](API.md) "Fiskal terminal oqimlari (P6-16)".

## 5. Internetsiz ishlash: cheklangan rejim

Egasi to'liq offline'ni "fantastika" deb atagan. Shuning uchun maqsad oddiy: **qisqa uzilishda (bir necha daqiqadan
1–2 soatgacha) kassa savdoni to'xtatmasin va hech narsa yo'qolmasin**. Bu to'liq offline tizim emas.

### 5.1. Nima ishlab turadi

Shart: qurilma va LAN (router, printer) elektr bilan ishlayapti, faqat internet (yoki server) yo'q.

| Ilova | Uzilishda nima qila oladi |
|---|---|
| **Kassa** | O'zi ochgan va uzilishdan oldin yuklangan buyurtmalar bilan ishlash; **ochiq xona hisoblari qurilmada saqlanadi** (uzilishdan oldingi oxirgi holat), ularga bosqich qo'shish mumkin; yangi buyurtma (olib ketish, zal); LAN printerga marka va schyot chiqarish; **naqd** va **alohida karta terminali** orqali to'lov. To'langan buyurtmaning fiskal cheki **navbatga** yoziladi va aloqa qaytgach chiqadi; ungacha buyurtma "fiskal kutmoqda" (4.5). Hammasi lokal navbatga yoziladi |
| **Ofitsiant** | Faqat ko'rish (oxirgi holat), "Aloqa yo'q" belgisi. Yangi taomni kassada kiritadi (P3-25 qarori) |
| **KDS** | Oxirgi holatni ko'rsatadi, "Aloqa yo'q" belgisi. Yangi taomlar oshxonaga **printer markasi** orqali boradi |
| **Mijoz ekrani** | Kassadan lokal (bir qurilmaning ikkinchi ekrani) ishlayveradi |

Uzilish paytida ishlamaydi: Telegram, mobil va agregator buyurtmalari (ular serverga kelmaydi yoki kelib server
navbatida kutadi), Click/Payme/UzQR onlayn tasdig'i, stop-list va qozon qoldig'ining boshqa qurilmalar bilan
almashinuvi, yangi xodimning kirishi, smenani yopish va Z-hisobot.

### 5.2. Qanday ishlaydi

- Har bir qurilmada lokal navbat (`pos_sync` paketi): faqat qo'shib boriladigan jurnal fayli (har qator JSON +
  CRC32, har yozuvdan keyin diskka `flush`), oxirgi holat nusxalari alohida fayllarda (vaqtinchalik fayl + nomini
  almashtirish). Har bir yozuv amali (buyurtma ochish, bosqich, yuborish, taomni o'chirish, "berildi", schyot, to'lov,
  yopish) **amal** sifatida navbatga yoziladi: `op_id` (UUID), qurilma, ketma-ket raqam (`seq`), vaqt, xodim,
  mazmuni. Elektr to'satdan o'chsa ham navbat diskda qoladi (yarim yozilgan oxirgi qator tashlab yuboriladi); ilova
  qayta ochilganda davom etadi. SQLite o'rniga jurnal tanlandi: qo'shimcha native kutubxona kerak emas, amallar soni
  kichik (≤ 500 buyurtma).
- Offline yaratilgan buyurtma o'z UUID'si bilan (`external_id`) yaratiladi va mijozga **lokal raqam** beriladi:
  qurilma prefiksi bilan (`K1-017`). Prefiksni server bootstrap'da bir marta beradi (`offline.device_prefix`), keyingi
  raqam ham serverdan (`next_local_number`). Server shu raqamni saqlaydi, takror bo'lmaydi.
- Narx: qurilmadagi oxirgi menyu nusxasi (snapshot) bo'yicha. Ilova offline'da faqat oddiy narx qoidalarini qo'llaydi:
  qator narxi, modifikatorlar, xizmat haqi, joy narxi, xona puli, minimal summa va choy-non (bootstrap'ning `offline`
  qismidan). P6-22: xizmat haqi qoidalari ham (18.1: buyurtma turi, katta guruh, kuver, stolovaya qulfi) — kassa ularni
  PosChargesCalculator bilan bir xil qo'llaydi (`OfflinePricing.serviceCharge`), shuning uchun oflayn schyot
  `amount_mismatch` bilan qaytmaydi. Offline schyotni bo'lish, qaytarish, mehmon sonini o'zgartirish, ko'chirish (bitta taomni ham),
  birlashtirish va bekor qilish **yo'q** (sababi bilan o'chirilgan tugma). Server sinxronlashda narxni o'zi hisoblaydi.
- **Chegirma oflaynda** (M5 S2): bootstrap `offline.discount: true` desa kassa chegirma beradi (foiz yoki summa,
  sabab majburiy, faqat schyot tuzilguncha) — menejer PIN'isiz va **hamma uchun** (menejer ham) bootstrap'dagi
  `cashier_discount_max_percent` gacha (ega qarori 20.11.2026; chegara yo'q bo'lsa internetsiz chegirma yo'q;
  kattarog'i internet qaytgach beriladi). Server ham shuni tekshiradi (`offline_limit`), shuningdek: PIN'siz davom
  etayotgan xodim (`staff_continued`), bloklangan xodim (`staff_invalid`) va shu kassada PIN bilan kirganiga server
  amalni qabul qilgan paytda 36 soatdan oshgan xodim (`staff_not_signed_in`) chegirmasi rad etiladi. Navbatga
  `order.discount` amali yoziladi (markaz orqali uzatilmaydi). Kassa summani server bilan bir xil hisoblaydi (foiz:
  taomlar × foiz / 100, butun so'mgacha, yarmi yuqoriga; har qator o'zgarishida qayta; umumiy vektorlar
  `backend/tests/Fixtures/offline_discount_vectors.json`), shuning uchun schyot summasi server bilan tiyingacha mos
  keladi. Server amalni onlayn qoidaning o'zi bilan qo'llaydi va ikkinchi audit yozuvini (`pos.offline_discount`)
  qo'shadi; rad etsa (chegaradan yuqori, chegara shu orada pasaytirilgan, huquq olib qo'yilgan) amal "Tekshiriladigan yozuvlar"ga
  `discount_not_allowed` bilan tushadi, schyot to'liq narxda tuziladi, to'lov baribir yoziladi va buyurtma chegirma
  summasiga "kam to'langan" bo'ladi (egaga yig'ma xabarda aytiladi). Buyurtmadagi chegirma promo-kodniki ekanini
  kassa sabab matnidan emas, buyurtma JSON'idagi `discount_promo` dan biladi. Promokod, vaucher, xizmat haqi yoki xona pulini olib tashlash oflaynda yo'q.
- Internet qaytgach navbat **tartib bilan** `POST /pos/sync` ga yuboriladi (bir paketda ko'pi bilan 50 amal, kassa
  terminal tokeni bilan). Har bir amal idempotent (`op_id`): ikki marta yuborilsa ham bir marta qo'llanadi. Oflaynda
  kassa serverni 15–60 soniyada bir `GET /pos/sync/status` bilan tekshiradi. Amal turlari va javoblar — docs/API.md,
  "Internetsiz rejim (P3-31)".
- **Chop etish.** Oflaynda marka va schyot (pre-chek) LAN printerga chiqadi. Fiskal bo'lmagan "to'lov cheki"
  chiqarilmaydi (2.11): sotuv cheki sinxronlashda ro'yxatdan o'tadi va kassa uni avtomatik chop etadi.
- **Fiskal navbat.** Offline yopilgan sotuvlarning cheklari serverga yetgach `FiscalIssuer` orqali chiqadi (idempotentlik
  kaliti — schyot, odatdagi `BillFiscalizer`), sotuv vaqti sifatida oflayn to'lov vaqti (`fiscal_receipts.sold_at`)
  bilan. Virtual kassa 48 soat offlayndan keyin bloklanadi va birinchi offlayn chek operatorga 48 soat ichida yetishi
  kerak (4.6). Shuning uchun kassa serverga yetmagan eng eski to'lovning yoshini ko'rsatadi: 24 soatda ogohlantirish,
  40 soatda qizil, 48 soatda chegara.

### 5.3. To'qnashuvlarni hal qilish

Asosiy qoida: **server haqiqat manbai, lekin bo'lib o'tgan sotuv va olingan pul hech qachon rad etilmaydi.**

| Holat | Qaror |
|---|---|
| Offline buyurtma ikki marta keldi | `op_id` va `external_id` bo'yicha bitta bo'ladi |
| Offline narx serverdagi joriy narxdan farq qiladi | Taom (yoki qo'shimcha) menyu nusxasi olingandan beri shu narxda bo'lgan bo'lsa offline narx qabul qilinadi (mijoz shuni to'lagan), buyurtma "offline narx" belgisi bilan. Bunday narx hech qachon bo'lmagan bo'lsa (P3-35: narxlar tarixi `menu_price_history`) — server narxi qo'yiladi, amal `offline_price_mismatch` to'qnashuvi sifatida menejerga tushadi, narx past bo'lsa egaga xabar boradi. Menyu nusxasi 24 soatdan eski bo'lsa — menejer ko'rib chiqishi uchun belgilanadi |
| Qozon yopilgan yoki zaxira yetmadi (ochiq qozonning soni yetmasa — oddiy sotuv; boshqa kanal sotib bo'lgan; zaxira — faqat ega qoldiq hisobini yoqqan variantda, `stock: null` variant hisobsiz sotiladi) | Sotuv qabul qilinadi, qoldiq 0 ga tushadi, yetmagan miqdor "ortiqcha sotilgan" sifatida jurnalga yoziladi va menejerga ko'rsatiladi |
| Buyurtma serverda shu orada o'zgargan (masalan, onlayn buyurtmani mijoz bekor qilgan) | Server holati ustun. Amal **mazmunan** sig'masa (buyurtma yopilgan yoki bekor qilingan, o'chirilayotgan taom shu orada oshxonaga ketgan) rad etiladi va **"Tekshiriladigan yozuvlar"** ro'yxatiga tushadi (kassa sozlamalari, `orders.cancel` huquqi), menejer qo'lda hal qiladi. Versiya zanjiri solishtirilmaydi: oshxonaning "tayyor"i ham versiyani oshiradi va zararsiz bosqichni rad ettirardi |
| Raqami «Tayyor» bo'lgan, hali to'lanmagan kassa (olib ketish) buyurtmasi (V to'lqini) | Yopilgan ham, bekor qilingan ham emas, shuning uchun onlayndagi qoidalar bilan qabul qilinadi: oshxonaga yuborilmagan qatorni o'chirish (`order.void`) qo'llanadi va qoldig'i qaytadi; schyot (`bill.create`), to'lov va yopish odatdagidek. Ilgari ikkalasi `order_closed` bilan rad etilar, to'lov esa "taqsimlanmagan to'lov" bo'lib qolar edi. Oshxonaga ketgan (demak pishgan ham) qator oflaynda o'chirilmaydi (`line_sent`: menejer tasdig'i server orqali), ya'ni sinxron orqali pishgan taomning qoldig'i hech qachon qaytarilmaydi. Bunday buyurtmaning boshqa o'zgarishlari (bosqich, yuborish, chegirma) va zaldagi `ready` buyurtma (tadbir hisob-kitobi uchun qayta ochilgan) `order_closed` bo'lib qoladi. Oxirgi qator oflaynda o'chirilsa kassa bekor qilishni so'ramaydi (bekor qilish navbatga yozilmaydi), "internet tiklangach bekor qiling" deydi |
| Offline ochilgan stol yoki xona serverda band | Mehmonlar xizmat olgan: buyurtma joysiz ochiladi va menejer uchun belgilanadi |
| Offline to'lov bekor qilingan buyurtmaga tushdi | To'lov baribir yoziladi, buyurtma "qaytarish kerak" belgisini oladi; schyot shu orada to'langan bo'lsa — "taqsimlanmagan to'lov" |
| Schyot serverda boshqa summa | To'lov yoziladi; kam to'langan yoki ortiqcha olingan — menejer uchun belgi (naqd ortig'i schyotga sig'diriladi) |
| Bir buyurtmani ikki qurilma o'zgartirdi | Onlayn rejimda buyurtma versiyasi (`version`) tekshiriladi: eskisi 409 oladi, ilova qayta yuklab qayta qo'llaydi. Offline'da faqat buyurtmani ochgan qurilma uni o'zgartiradi |
| Qurilma soati noto'g'ri | Server o'z vaqtini (`synced_at`) ham yozadi va paketning `sent_at` idan farqni hisoblaydi; 5 daqiqadan katta bo'lsa ogohlantirish. P3-35: amal vaqti shu farq bilan tuzatiladi va 48 soatdan eski yoki kelajakdagi vaqt chegaraga suriladi (to'lov — smena ochilgandan oldin emas), `device_time_clamped` belgisi; chekning sotuv vaqti shu |
| Amalning o'z ma'lumoti saqlanmaydi (ustunga sig'maydigan qiymat, noto'g'ri sana) | P3-35: amal "Tekshiriladigan yozuvlar"ga `invalid_payload` bilan tushadi (pul amali — taqsimlanmagan to'lov sifatida yoziladi), navbat to'xtamaydi. Navbat faqat bazaning vaqtinchalik xatosida to'xtaydi |
| Buyurtma kodi (`short_code`) boshqa buyurtmanikiga to'g'ri keldi (X to'lqini, audit au1 F2) | Kod (`POS` + 6 belgi, market buyurtmasida `ORD-` + 6 belgi) band bo'lsa qayta tanlanadi (10 urinishdan keyin 8 belgi). Ikki buyurtma bir lahzada bir xil kod tanlab, noyob indeksga urilsa, bu amalning mazmuni emas: vaqtinchalik xato deb olinadi, amal navbatda qoladi va keyingi urinishda boshqa kod bilan o'tadi. Ilgari `order.open` `invalid_payload` bilan butunlay rad etilar va butun offlayn savdo (pul bilan) yo'qolar edi |
| Amal qo'llanayotgan lahzada buyurtmani boshqa qurilma o'zgartirdi (X to'lqini, audit au3 H2) | Sinxron buyurtmani **qator qulfi bilan** o'qiydi va shu versiyani xizmatlarga beradi, shuning uchun orada boshqa o'zgarish sig'maydi. Ilgari versiya qulfsiz o'qilar, orada kelgan o'zgarish amalni `version_conflict` bilan butunlay rad ettirar, rad etilgan `bill.create` esa to'lovni "taqsimlanmagan" qilib qo'yar edi. Qulf tartibi: bu amallarda buyurtma birinchi qulf (keyin qatorlar, schyotlar, qoldiq); pul yo'lida smena → buyurtma → schyot (`bill.pay` buyurtmani qulfsiz o'qiydi, qulfni `PaymentService` oladi) |
| Bosqich "Keyinroq" (`hold`) bilan qo'shilgan (X to'lqini, audit au5 F1) | `order.round` va `order.open` dagi bosqich darajasidagi `fire_mode` — o'z rejimi yozilmagan qatorlar uchun standart (onlayndagi `POST /pos/orders/{uuid}/rounds` kabi). Ilgari o'qilmas va ushlab turilgan bosqich sinxronda oshxonaga ketib qolar edi |
| "Taqsimlanmagan to'lov" (schyotga tushmagan offlayn pul) | Pul yozilgan, lekin hech bir schyotda emas — buyurtma shu sabab yopilmaydi. Menejer "Tekshiriladigan yozuvlar"dan hal qiladi (quyida "Taqsimlanmagan to'lovni hal qilish") |
| Offlayn to'lov smenasi yopilgandan keyin keldi (navbat hali kassada ekan, smena majburan yopilgan) | Pul baribir yoziladi; kassada ochiq smena bo'lmasa to'lov smenasiz, `late_sync` belgisi bilan turadi va **shu kassaning keyingi smenasi ochilganda o'sha smenaga o'tadi**. X to'lqini 2-bosqich: u yangi smenaning **savdosiga ham, kutilgan naqdiga ham kirmaydi** — X/Z da alohida qator `late_payments {count, amount, cash}`, kassa harakatlarida qator yo'q. Quyida batafsil |
| Javob yo'qoldi (paket serverga yetdi, javob qaytmadi) | Qayta yuborilgan amallar saqlangan natija bilan qaytadi (`duplicate`). Uzilishdan oldingi onlayn so'rov qayta navbatga tushgan bo'lsa — `Idempotency-Key` bo'yicha bir marta |

#### Taqsimlanmagan to'lovni hal qilish (X to'lqini, audit au3 H1)

Schyotga tushmagan offlayn to'lov (`payments.bill_id` bo'sh; xato sababi `payment_unallocated`, `staff_unverified`,
`payment_unverified` yoki `refund_needed`) ilgari boshi berk ko'cha edi: uni qaytarib bo'lmasdi (`POST /pos/refunds`
faqat schyot to'lovini oladi), buyurtmani bekor qilib bo'lmasdi (409 `has_payments`), hech bir schyot uni bilmasdi —
buyurtma abadiy ochiq qolardi. Endi menejer ikki yo'ldan birini tanlaydi (`GET /pos/sync/errors` har bir xatoda
`unallocated_payments` ro'yxatini beradi: to'lov `uuid`, turi, summasi, holati, schyotdami, `late_sync`):

- **Schyotga qo'yish** — `POST /pos/sync/payments/{uuid}/attach` (`orders.cancel`; `Idempotency-Key` majburiy;
  ixtiyoriy `bill_uuid`). To'lov buyurtmaning schyotiga qo'yiladi: ko'rsatilgan ochiq schyot, bo'lmasa yagona ochiq
  schyot, u ham bo'lmasa yangi bitta schyot ochiladi (kassadagi "Hisob" kabi; hech kim to'lamagan eskirgan schyot
  qayta tuziladi). Schyot qoplansa fiskal chek chiqadi va buyurtma odatdagi yo'l bilan yopiladi; to'lov kam bo'lsa
  qoldig'i kassada to'lanadi; ko'p bo'lsa to'lov ikkiga bo'linadi — schyot qismi schyotda, ortig'i yangi
  taqsimlanmagan to'lov (`remainder`) bo'lib qoladi va mijozga qaytariladi. Kassa naqdi qimirlamaydi (pul to'lov
  yozilganda sanalgan; bo'linganda kassa qatorlari ham shu nisbatda bo'linadi, jami o'zgarmaydi). Bir nechta ochiq
  schyot bo'lsa 422 `bill_required` (`bills` bilan); buyurtma yopilgan yoki bekor qilingan bo'lsa 409 `order_closed`
  (faqat qaytarish).
- **Mijozga qaytarish** — `POST /pos/sync/payments/{uuid}/refund` (`pos.refund`; `Idempotency-Key` majburiy;
  `reason`, ixtiyoriy `shift_uuid`). To'lov to'liq qaytadi: naqd — ochiq smena kassasidan (`shift_uuid`, bo'lmasa
  menejer kassasining smenasi, bo'lmasa pulni olgan kassaning smenasi; kassa harakatlarida `refund` qatori; ochiq smena
  yo'q — 409 `shift_not_open`, naqd yetmasa 409 `not_enough_cash`), karta — bank terminalida. Fiskal qaytarish cheki
  chiqmaydi: bu pul uchun sotuv cheki chiqmagan. To'lov `refunded` bo'ladi; boshqa to'lovi qolmagan buyurtmani
  odatdagidek **bekor qilish mumkin** (`POST /pos/orders/{uuid}/cancel`).

Ikkalasi ham pul yo'lining qulf tartibida ishlaydi (smena → buyurtma → schyot → to'lov), takrorlansa hech narsa
o'zgarmaydi (schyotdagi to'lov — o'sha schyot, qaytarilgan to'lov — o'sha qaytarish), auditga yoziladi
(`pos.unallocated_payment_attached`, `pos.unallocated_payment_refunded`) va shu to'lovni yozgan sinxron xatosini
"hal qilindi" deb belgilaydi (bo'lingan to'lovning ortig'i hal bo'lmaguncha xato ochiq turadi).

Pul tekshiruvidan keyin (X to'lqini 2-bosqich): taqsimlanmagan pulni qaytarish **fiskal chek kutmaydi**
(`pos_refunds.fiscal_status = not_required`; ilgari holatsiz yozilar va smena Z si "kutilayotgan chek" deb yopilmas
edi; eski yozuvlar yopishda shu holatga o'tkaziladi). **Yopilgan smenaning to'lovi schyotni qoplamasa** (schyotga
qo'yildi, lekin kam): u endi boshi berk emas — `POST /pos/refunds` uni **hozirgi ochiq smenada to'liq qaytaradi**
(to'lanmagan schyotdagi to'lovni bekor qilish: faqat to'liq summa, chek chiqmaydi; naqd bugungi kassadan chiqadi va
kutilgan naqdni kamaytiradi; `origin_shift_id` — yopilgan smena, X/Z da `refunds.late`). To'langan schyotning
yopilgan smenadagi to'lovi ham ochiq smenada qaytariladi, qisman ham (2.3 va 2.10; L ko'rigi). Smena ochilishidagi qabul (`adoptLate`) pul
yo'lining qulf tartibida ishlaydi (avval buyurtmalar, id bo'yicha, keyin to'lovlar) va o'z savepoint'i ostida: xato
yoki deadlock smena ochilishini buzmaydi.

**Smena yopilgandan keyin kelgan pul** (X to'lqini; 2-bosqichda qayta ko'rilgan). Kassa navbati hali kassada ekan
smena majburan yopilsa, undagi offlayn to'lovlar sinxronda ochiq smena topmaydi. Ular rad etilmaydi: smenasiz yoziladi
(`payments.payload.late_sync.pending`, xatoda `late_sync` belgisi), va **shu kassaning keyingi smenasi ochilgan zahoti
o'sha smenaga o'tadi** (smena ochish tranzaksiyasi ichida; xato bo'lsa smena baribir ochiladi, to'lovlar keyingisini
kutadi; audit `pos.late_sync_payments_adopted`) — to'lov smenasiz qolmaydi. Yopilgan smenaning Z hisoboti o'zgarmaydi.

**Bu pul yangi smenaning kassasiga kirmaydi.** Pul jismonan yopilgan smena vaqtida olingan: naqd o'sha yopilishda
sanalgan yoki yangi smenaning boshlang'ich naqdi ichida turibdi, karta cheki esa bank terminalining oldingi kunlik
yig'indisida. Shuning uchun (ilgari yangi smenaga `sale` kassa qatori yozilar va Z aynan shu summaga soxta kamomad
ko'rsatar edi):

- kassa harakatlarida qator **yozilmaydi**; `cash.sales`, `cash.expected` o'zgarmaydi — kamomad chiqmaydi;
- `sales.received`, `sales.net`, `by_tender`, `cards`, `by_channel`, `by_waiter` ga **kirmaydi**; bank terminali
  solishtiruvi (`ShiftCardTotals`) va soatlik sotuv (`HourlySales`) ham uni hisoblamaydi;
- X/Z da o'z qatori: **`late_payments {count, amount, cash, tips?}`** (`amount` — jami, `cash` — shundan naqd; pul satr).
  L to'lqini: kechikkan to'lov bilan berilgan **naqd choy puli** ham shu qatorda (`tips`) turadi va yangi smenaning
  kutilgan naqdini oshirmaydi (`cash.tips` ga kirmaydi): pul oldingi smena kassasida edi. Uni xodimga berish mumkin.
  Z xabarida "Kechikkan to'lovlar: N ta, ... (oldingi smenada olingan ...)";
- **Qaysi biznes kunning daromadi.** Barcha kassa hisobotlari pulni smenasi bo'yicha sanaydi (`basis: shifts`),
  yopilgan smenaning Z si muzlatilgan (kun hisoboti allaqachon yuborilgan bo'lishi mumkin). Shuning uchun kechikkan pul
  **uni qabul qilgan (keyingi) smenaning biznes kuni** daromadi: kun hisobotida `late_payments` qatori va
  `grand_total` = `sales.received` + `online.revenue` + `late_payments.amount` (bir marta); kechki Telegram hisobotida
  "Kechikkan to'lovlar", buxgalter faylining "Kunlar" varag'ida "Kechikkan to'lov" ustuni ("Tushum", "Naqd", "Karta"
  ga kirmaydi). Smena qabul qilguncha u kun hisobotining `unassigned_payments` qatorida turadi (hech bir jamiga kirmaydi);
- u to'lagan **schyot** qabul qilgan smenaning schyoti (`sales.bills`, `sales.bills_total`, "Sotuv" varag'i: nima
  sotilgani) — schyot va uning puli bir kunda;
- **schyotga qo'yish** (`attach`) kassa naqdini qimirlatmaydi; ortig'i bo'linsa ikkala qism ham kechikkan bo'lib qoladi;
- **qaytarish** — pul rostdan ochiq kassadan chiqadi: naqd qaytarish (`POST /pos/sync/payments/{uuid}/refund` yoki
  schyotga qo'yilgach `POST /pos/refunds`) kassa harakatlariga `refund` qatori yozadi va **kutilgan naqdni kamaytiradi**;
  qaytarish o'sha smenaning `refunds` va `sales.refunded` ida.

**Navbat keyingi smena ochilgandan keyin kelsa** (2-bosqich tekshiruvi). Pul A smenada olingan, A majburan
yopilgan, kassada B smena **navbat yetib kelishidan oldin** ochilgan. `bill.pay` dagi `shift_uuid` shu kassaning yopiq
smenasini ko'rsatsa, to'lov B ga xuddi qabul qilingan kechikkan to'lov kabi yoziladi: `late_sync` (`pending: false`,
`shift` — B, `closed_shift` — A), kassa harakatiga `sale` qatori **yozilmaydi**, X/Z da `late_payments` qatorida;
B ning `sales`, `by_tender` va kutilgan naqdiga kirmaydi. Schyot bo'lsa u odatdagidek to'lanadi (schyot B ning sotuvi),
schyotsiz pul ham xuddi shunday belgilanadi. Shunday qilib voqealar tartibi (avval navbat yoki avval smena) hisobotni
o'zgartirmaydi. Vaqt B ochilishiga surilmaydi (pul olingan vaqt saqlanadi). Sinxron orqali faqat `bill.pay` pul
yozadi: naqd qaytarish, kassaga kirim/chiqim va qarz to'lovi offlayn navbatga tushmaydi (ular faqat onlayn, ochiq
smenada bajariladi), shuning uchun yopiq smena uchun kechikib keladigan bunday amal yo'q. Offlayn to'lovdagi naqd choy
puli (agar bo'lsa) B smenaning choy pullariga yoziladi.

**Yopiq smena pulini schyotga qo'yish** (`attach`, 2-bosqich tekshiruvi). Taqsimlanmagan pul A smenada (ochiq
paytida) yozilgan, keyin A yopilgan. Menejer uni schyotga qo'ysa, schyot A ga emas (uning Z si muzlatilgan — schyot
hech bir hisobotda bo'lmas edi), **pul olingan kassaning ochiq smenasiga** (bo'lmasa menejer ishlayotgan kassaning
ochiq smenasiga) yoziladi; ochiq smena yo'q bo'lsa schyot smenasiz qoladi va shu kassaning keyingi smenasi ochilganda
bir marta o'sha smenaga o'tadi (audit `pos.late_bills_adopted`). Pulning o'zi sanalgan smenasida (A) qoladi.

**Qoldiqni yana bo'lish.** `attach` ajratgan qoldiq yana kattaroq bo'lib boshqa schyotga qo'yilsa, yangi qoldiqning
`split_from` i ham **birinchi (amal yozgan) to'lovni** ko'rsatadi: xato ro'yxati hamma qismlarni ko'rsatadi va xato
oxirgi qism hal bo'lmaguncha yopilmaydi. Ro'yxatdagi har bir to'lovda `remainder` belgisi bor (kassa qayta ishga
tushgandan keyin ham "Qoldiq" deb ko'rsatadi).

**Smenasiz qaytarishlar.** Ochiq smena yo'q paytda berilgan qaytarish (taqsimlanmagan karta to'lovi bank terminalida
qaytarildi; naqd uchun ochiq kassa shart) smenasiz yoziladi, pul qaysi yopiq smenada bo'lgani saqlanadi
(`origin_shift_id`, agar bo'lsa), va **shu kassaning keyingi smenasi ochilganda o'sha smenaga o'tadi** — kechikkan QR
qaytarish (2.3) kabi: bir marta, o'sha smenaning `refunds` va `refunds.late` ida (audit `pos.late_refunds_adopted`).

### 5.4. Chegaralar

- **24 soatlik chegara faqat YANGI buyurtmani to'xtatadi** (M5 S1). Yangi buyurtma ochish uchun terminal so'nggi
  24 soat ichida server bilan bog'langan va menyu nusxasi 24 soatdan yangi bo'lishi kerak; aks holda kassa "Internet
  kerak: yangi buyurtma ochilmaydi" deydi. Ochiq buyurtmaga bu chegara ta'sir qilmaydi: bosqich qo'shish, oshxonaga
  yuborish, schyot tuzish va chop etish, naqd yoki karta to'lovi va buyurtmani yopish chegaradan keyin ham ishlaydi.
  **To'lov hech qachon to'xtamaydi.** Chegaradan keyingi bosqichni server odatdagidek narxlaydi (`offline_price`,
  `stale_menu` belgilari).
- Faqat uzilishdan oldin kirgan xodim(lar) ishlaydi; yangi xodim PIN bilan kira olmaydi (PIN tekshiruvi serverda).
  Shu sababli cheklangan rejimda ekran avtomatik qulflanmaydi. Ilova oflaynda qayta ochilsa PIN bilan hech kim kira
  olmaydi, navbat saqlanadi va aloqa qaytgach terminal tokeni bilan yuboriladi. M5 S6-a: shu kassada oxirgi marta PIN
  bilan kirgan xodim PIN bilan kirganidan keyin 12 soat ichida "Davom etish: (ism)" tugmasi bilan PIN'siz davom
  etadi — faqat ochiq buyurtmaga schyot, to'lov va yopish (yangi buyurtma, taom qo'shish yoki o'chirish, chegirma,
  qaytarish, smena va kassani uzish yo'q); server birinchi javob berishi bilan bu rejim tugaydi va PIN so'raladi
  (M5 S6: yozuv saqlanadi — PIN bilan kirilmasdan aloqa yana uzilsa "Davom etish" yana taklif qilinadi; aloqa yo'q
  paytda ekran qulflansa ham yozuv qoladi; qurilma soati orqaga surilsa rejim to'xtaydi). Egasining Q1 qarori
  (21.11.2026): 12 soat o'tgach, hali internet yo'q bo'lsa, xodim chiqarilmaydi — endi faqat to'lov olish va ochiq
  buyurtmani yopish mumkin (shu uchun kerak bo'lsa schyot ham), qolgan hamma amal sababi aytilib rad etiladi; lenta
  shuni yozadi. Bu amallar `staff_window_over: true` bilan yoziladi, server to'lovni menejer uchun `staff_unverified`
  ziddiyati qilib yozadi (hech qachon rad etilmaydi). Qurilma soati orqaga surilsa rejim baribir to'xtaydi.
  Amallar `staff_continued: true, staff_resumed: true` bilan yoziladi va hisobotda "PIN'siz davom etilgan" deb
  ko'rinadi (docs/API.md). Kassada faqat xodim id'si, ismi, ruxsatlari va PIN bilan kirgan vaqti saqlanadi (PIN,
  uning xeshi yoki token emas).
- **PIN'siz davom etish** (M5 S1). Xodimning PIN sessiyasi (12 soat) aloqa yo'q paytda tugasa, kassa uni chiqarib
  yubormaydi: xodim "PIN'siz davom etmoqda" (lentada ismi bilan yoziladi), amallari navbatga `staff_continued: true`
  belgisi bilan tushadi.
  - Nima mumkin: yangi buyurtma ochilmaydi. PIN bilan kirilganiga 12 soat to'lguncha ochiq buyurtmani yakunlash
    (bosqich, yuborish, schyot, to'lov, yopish) mumkin; 12 soatdan keyin faqat schyot, to'lov va buyurtmani yopish
    (yangi bosqich yo'q, taom o'chirilmaydi). To'lov hech qachon to'xtamaydi. (Serverdagi PIN sessiyasi ham 12 soat,
    shuning uchun amalda PIN'siz davom etish darhol shu tor qoida bilan boshlanadi.)
  - Qachon tugaydi: faqat PIN bilan kirish **muvaffaqiyatli bo'lganda**. Aloqa bir lahzaga qaytishi (sinxronlash,
    tekshiruv so'rovi) hech narsani tugatmaydi. Server eskirgan xodim tokenini rad etsa (401), PIN klaviaturasi
    chiqadi; lekin PIN bilan kirish tarmoq xatosi bilan tugasa yoki kassa aloqa yana yo'qolganini bilsa, o'sha xodim
    PIN'siz davom etadi (uzilib-ulanib turgan aloqa kassani hech kim o'ta olmaydigan klaviaturada qoldirmaydi).
    Server PIN'ni rad etsa (noto'g'ri PIN) — davom ettirilmaydi.
- Server har amalda xodimning shu kassada 36 soat ichida PIN bilan kirganini va huquqini tekshiradi. Tekshiruvdan
  o'tmagan **to'lov rad etilmaydi**: ochiq schyot bo'lsa odatdagi yo'l bilan unga tushadi (schyot to'lanadi, undan
  keyingi `order.close` qabul qilinadi), `staff_unverified` belgisi bilan menejer ro'yxatiga va jurnalga yoziladi;
  ochiq schyot bo'lmasa (buyurtma bekor qilingan, schyot to'langan yoki noma'lum) pul schyotsiz yoziladi. Pul faqat
  shu kassada PIN bilan kirgani ma'lum xodim nomiga yoziladi. Tekshiruvdan o'tmagan boshqa amallar rad etiladi.
- Navbat faqat o'z ulanishiniki (M5 S1). Kassa serverdan uzilsa (401) yoki qayta ulansa, yuborilmagan amallar
  o'chirilmaydi: diskda alohida saqlanadi va yangi token bilan yuborilmaydi. Ilova ochilganda jurnal qaysi qurilma
  nomidan yig'ilgani saqlangan terminal bilan solishtiriladi: boshqa qurilmaniki bo'lsa — yuborishdan oldin chetga
  olinadi; terminal yo'q bo'lsa yoki chetga olib bo'lmagan bo'lsa (disk xatosi; bu holat diskda saqlanadi) — hech
  narsa yuborilmaydi va o'chirilmaydi.
- Jurnal yo'qolsa yoki buzilsa, ulanish esa saqlansa, kassa raqamlashni (`seq`) boshidan boshlaydi va server
  409 `seq_reused` qaytaradi. Kassa serverdagi `last_seq` ni (`GET /pos/sync/status`) qabul qiladi: yangi amallar
  `last_seq + 1` dan raqamlanadi, serverga hali yetmagan (javob olmagan) amallar qayta raqamlanadi; `op_id` va
  Idempotency-Key o'zgarmaydi.
- Ogohlantirishlar: 15 daqiqa — sariq belgi; 2 soat — qizil, menejerga eslatma. Navbatda 500 tadan ortiq buyurtma
  bo'lsa yangi buyurtma bloklanadi (ma'lumotlar jimgina to'planib qolmasligi uchun).
- Navbat bo'sh bo'lmaguncha va "fiskal kutmoqda" cheklar qolguncha smena yopilmaydi va Z-hisobot chiqmaydi (kassada
  tugma o'chiq; serverda 409 `shift_has_unsynced_ops`, ko'rib chiqilmagan rad etilgan amallar bo'lsa
  `shift_has_sync_errors`; ikkalasini menejer `force` bilan o'tkazadi). Oflaynda kassa harakatlari (kirim/chiqim) ham
  yo'q.
- Offlayn chek navbati 48 soatlik chegaraga yaqinlashsa — qizil ogohlantirish, menejer va egaga xabar (fiskal
  bloklanishdan oldin).
- Qurilmalar orasida LAN orqali sinxronlash **yo'q**: har bir qurilma faqat o'z navbatini saqlaydi. P6: lokal ko'prik
  (5.5) — ofitsiant va KDS amallari asosiy kassaning navbatiga tushadi.
- Barcha chegaralar bootstrap'ning `offline.limits` qismida keladi (qurilmada standart qiymatlar ham bor).
- **Kassa soati** (audit F9, X to'lqini). Planshet soati noto'g'ri (soatlab oldinda yoki orqada) yoki smena o'rtasida
  o'zgarishi mumkin. Kassa qurilma soatiga to'g'ridan-to'g'ri ishonmaydi (`TillClock`, `pos_sync`):
  - **Server vaqti o'rganiladi va saqlanadi.** Serverning har bir javobidagi vaqt (`Date` sarlavhasi; keshdan
    kelgan yoki serverniki bo'lmagan javob hisobga olinmaydi) bilan qurilma soati orasidagi farq jurnal bilan birga
    diskda saqlanadi va aloqa yo'q paytda ham, ilova qayta ochilganda ham qo'shiladi. Offlayn amallar vaqti
    (`occurred_at`), "aloqa qachondan beri yo'q", 24 soatlik chegara, menyu nusxasining yoshi, offlayn chekdagi vaqt va
    navbat raqamining ish kuni — hammasi shu soat bo'yicha.
  - **Soat orqaga surilsa.** Qurilma soati jarayonning monoton soatidan 2 daqiqadan ko'p orqada qolsa: (a) soat
    oldinda ekani ma'lum bo'lib, endi kassa vaqtini ko'rsatayotgan bo'lsa — qo'lda to'g'rilangan, kassa vaqti
    o'zgarmaydi; (b) bundan oldin shu kattalikdagi (±5 daqiqa) oldinga sakrash eslab qolingan bo'lsa va yangi
    ko'rsatkich (qurilma soati + server oxirgi tasdiqlagan farq) serverning oxirgi javobi vaqtidan oldin bo'lmasa —
    yangi ko'rsatkich qabul qilinadi (oradagi bo'lak noto'g'ri edi: soat bir kun oldinga surilib, keyin
    qaytarilgan); (c) boshqa har qanday orqaga surish qabul qilinmaydi: kassa vaqtni uzmasdan davom ettiradi va
    kassir ogohlantiriladi. Ya'ni vaqtning quyi chegarasi — server chegarasi va kassa bergan oxirgi vaqtdan kattasi:
    orqaga surilgan soat 24 soatlik chegarani yashirmaydi (uyqudan keyin ham — monoton soat uyquda to'xtaydi).
  - **Ilova yopiq paytda o'zgargan soat.** Kassa bergan oxirgi vaqt diskda saqlanadi: amallarning o'z vaqti, oxirgi
    aloqa va soat yozuvi (`_clock`: `seen_ms`) bilan birga; ilova ochiq turib hech narsa yozilmasa, soat yozuvi
    ko'pi bilan 15 daqiqada bir yangilanadi (har o'qishda emas). Soat yozuvi yozilishidan oldin sanalangan amal
    (`seen_seq` gacha) qayta ochilganda chegarani qayta ko'tarmaydi: bir oy oldinga ketgan soatda sanalangan, keyin
    tuzatilgan va serverga yetgan amal har oflayn qayta ochilishda kassani o'sha noto'g'ri vaqtga qaytarmaydi.
    (Avvalgi versiyaning `seen_ms` siz yozuvida amallarning vaqti avvalgidek hisobga olinadi.) Soat yozuvi yoki
    jurnal yonidagi boshqa yozuv o'qib bo'lmaydigan bo'lsa (noto'g'ri tur, imkonsiz son) — u yo'q deb olinadi,
    kassa baribir ochiladi. Qayta ochilganda soat undan orqada bo'lsa: eslab qolingan
    oldinga sakrash bu qadamdan kichik bo'lmasa (va qadamning ikki baravaridan katta bo'lmasa — ilova qancha yopiq
    turgani noma'lum, shuning uchun aniq tenglik talab qilinmaydi) — yangi ko'rsatkich qabul qilinadi, paket
    sakrash joyida bo'linadi va noto'g'ri bo'lak **sakrashning o'z kattaligiga** tuzatiladi (sakrashdan oldingi
    to'g'ri sotuv o'z vaqtida qoladi). Aks holda (b)-(c) dagidek qabul qilinmaydi: 25 soat aloqasiz turgan kassada
    soat 20 soat orqaga surilib qayta ochilsa, chegara va ogohlantirish joyida qoladi, yangi amal avvalgisidan oldin
    sanalanmaydi. To'lov, yopish va chek bu holatlarning hech birida to'xtamaydi.
  - **Ma'lum cheklovlar (24 soatlik chegarani nima aylanib o'tadi).** Uyqu va oldinga surilgan soat kassa uchun bir
    xil ko'rinadi (monoton soat uyquda to'xtaydi), noto'g'ri bo'lakdagi sotuvni to'g'ri vaqtga qaytarish esa aynan
    shu "oldinga sakrash + orqaga qadam" juftiga tayanadi. Shuning uchun quyidagilar ataylab qoldirilgan — haqiqiy
    sotuvga noto'g'ri vaqt yozilishi uzoqroq oflayn chegaradan yomonroq:
    (1) **Uyqu + shu ishga tushirishda aynan uyqu muddatiga (±5 daqiqa) orqaga surish** — "sakrash tuzatildi" deb
    olinadi: kassa vaqti uyqu muddatiga orqaga ketadi, chegara shuncha kech ishlaydi, uyqudan keyingi amallar
    serverga uyqu muddatiga erta vaqt bilan yetadi. (Uyqudan keyin amal bo'lmagan holatni ham rad etmaymiz: bu
    kassir noto'g'ri soatni birinchi sotuvdan oldin to'g'rilagan holat bilan bir xil, uni rad etsak kassa noto'g'ri
    vaqtda qolib yangi buyurtmani to'xtatardi.)
    (2) **Uyqu, keyin sotuv, ilova yopiladi, soat uyqu muddatining yarmidan ko'p, lekin undan oshmaydigan qadamga
    orqaga suriladi** (masalan 22 soat uyqu, 20 soat orqaga) — xuddi shunday qabul qilinadi, oqibati (1) dagidek.
    Bu "bir kun oldinga, sotuv, yopildi, to'g'rilandi" holatidan farq qilmaydi.
    (3) **Planshet ma'lum orqada qolish farqi qadar (±5 daqiqa) uxlasa** — qo'lda to'g'rilash deb olinadi: kassa
    vaqti shu muddatga orqada qoladi.
    (4) **O'chiq (yoki ilova yopiq) turgan planshet**: o'sha vaqt ichida hech narsa yozilmaydi, shuning uchun qayta
    yoqilganda soat orqaga surilgan bo'lsa-yu, oxirgi yozilgan vaqtdan (ilova ochiq bo'lganda ko'pi bilan 15 daqiqa
    eski) oldinga tushmasa, bu aniqlanmaydi: kassa o'chiq turgan vaqtni hisobga olmaydi.
    (5) Oldinga surilgan soat ilova sakrashning yarmidan uzoqroq yopiq turgandan keyin to'g'rilansa, "tuzatish" deb
    tanilmaydi: kassa server javobigacha eski vaqtda davom etadi (ogohlantirish bilan), noto'g'ri bo'lakdagi amallar
    o'z vaqtida qoladi.
    Bularning hammasi serverning birinchi javobida tugaydi (soat o'rganiladi, server vaqtlarni paket farqi bo'yicha
    tuzatadi va 48 soat ichiga qisadi); hech biri to'lov, yopish yoki chekni to'xtatmaydi.
  - **Oldinga sakrash** aloqa yo'q paytda uxlab turgan planshetdan farq qilmaydi (monoton soat uyquda to'xtaydi),
    shuning uchun vaqt qurilma soatiga ergashadi va joyi eslab qolinadi. Bitta holat darhol ajratiladi: orqada ekani
    ma'lum soat kassa vaqtiga sakrasa — qo'lda to'g'rilangan, kassa vaqti o'zgarmaydi (3 soat orqadagi planshetni
    kassir internetsiz to'g'rilasa, kassa 3 soat oldinga ketib qolmaydi). Boshqa sakrash keyingi tuzatishda (soat
    qaytarilganda yoki server javobida) aniqlanadi; ungacha 24 soatlik chegara ertaroq ishga tushishi mumkin (faqat
    YANGI buyurtma to'xtaydi, to'lov emas).
  - **Noto'g'ri bo'lak to'g'risini sudramaydi.** Kassa vaqti sakragan har joyda (server vaqti o'rganildi, tuzatilgan
    ko'rsatkich qabul qilindi, noto'g'ri bo'lak aniqlandi) yuborish paketi bo'linadi: noto'g'ri bo'lakda sanalangan
    amallar o'z soati bo'yicha `sent_at` bilan alohida ketadi (server faqat ularni tuzatadi), to'g'ri sanalanganlar
    o'zgarmaydi.
  - **Sekin javob hisobga olinmaydi:** 10 soniyadan uzoq kutilgan javobning `Date` sarlavhasi soatni o'zgartirmaydi.
  - **Planshetning haqiqiy farqi serverga ma'lum bo'lib qoladi:** kassa paketda `clock_offset_seconds` (`sent_at`
    minus planshet soati) yuboradi; server qurilma qatoriga planshetning haqiqiy farqini yozadi (panel va
    administrator avvalgidek ko'radi), `clock_warning` ham shu bo'yicha.
  - **Kassa chop etadigan vaqt** ("Chop etildi", X/Z, yorliq, talon, ekrandagi "N daqiqa oldin") ham kassa soati
    bo'yicha, planshet soati bo'yicha emas. Chop etiladigan har bir vaqt (X/Z hisobot, chek va schyot, talon, sinov
    sahifasi, yorliq, oshxona cheki, banket va bron varaqasi, internetsiz qisqa hisobot) **do'kon mintaqasida**
    yoziladi (bootstrap'dagi filial `timezone`; bo'lmasa yoki kassa bilmaydigan mintaqa bo'lsa — Asia/Tashkent),
    planshet mintaqasida emas: UTC'da qoldirilib vaqti qo'lda terilgan planshet ham to'g'ri soatni chop etadi.
    Kassada mintaqa bazasi yo'q: yozgi vaqti bo'lmagan mintaqalar uchun doimiy farq jadvali (`storeWallTime`).
    Kassa ekranidagi soatlar ham do'kon mintaqasida (smena, X, zal, navbat, yopilgan buyurtmalar, aloqa, zaxira).
    Ofitsiant ilovasi va oshxona ekranida ham shunday (bron, chaqirilgan vaqt, choy puli, buyurtma ochilgan vaqt;
    doska soati, qabul qilingan vaqt, muddat, qozon), telefon yoki ekran mintaqasidan qat'i nazar (`storeHm`);
    "Masalliq tugadi — Bugun oxirigacha" do'kon soati bo'yicha yarim tunda ochiladi (kassada ham). Hozirgi vaqt server soatidan olinadi
    (oshxona ekrani — doska javobining `Date` sarlavhasi, chipta vaqtlaridan emas, kassa — `services.now()`, ofitsiant bron yozganda — oxirgi
    javobning `Date` sarlavhasi): planshet soati noto'g'ri terilgan bo'lsa ham muddat va bron vaqti surilmaydi.
    Kassada **tanlanadigan** kun va vaqt ham do'kon vaqti: bronlar va tadbirlar taqvimi (kun 05:00 dan 05:00 gacha),
    bron shakli, bron kartasi, oldindan buyurtmaning tayyor bo'lish vaqti va tadbir kuni. Kassa tanlangan vaqtni
    do'kon mintaqasidan aniq lahzaga aylantirib yuboradi (`storeInstant`); Asia/Tashkent'ga sozlangan planshetda
    ekran ham, yuboriladigan qiymat ham o'zgarmagan.
  - **Eski versiyaga qaytish.** Oldingi versiya `_clock` yozuvini o'qimaydi va yana planshet soati bilan ishlaydi:
    yangi amallar planshet vaqti bilan sanalanadi, server ularni avvalgidek paket farqi bo'yicha tuzatadi; navbatda
    qolgan (server vaqti bilan sanalangan) amallar shu paketga tushsa, ular ham farq miqdoriga suriladi (48 soat
    ichiga qisiladi, `device_time_clamped`). Pul va amallar tartibi (`seq`) o'zgarmaydi. Yangi versiya eski jurnalni
    (soat yozuvisiz) ochsa, undagi amallar planshet soati bo'yicha alohida paketda ketadi.
  - **Server o'zgarmadi va hakam bo'lib qoladi:** paket vaqtlarini `sent_at` bilan o'z soati orasidagi farqqa
    tuzatadi (5 daqiqadan ko'p bo'lsa), [hozir − 48 soat, hozir] oralig'iga qisadi (`device_time_clamped`) va amallarni
    `seq` tartibida qo'llaydi. Kassa `sent_at` ni paketdagi amallar sanalangan soat bo'yicha yuboradi; server vaqti
    navbat o'rtasida o'rganilgan bo'lsa, paket o'sha joyda bo'linadi (bitta paket — bitta soat).
  - **Kassirga ogohlantirish.** Farq 5 daqiqadan oshsa, soat orqaga surilgan yoki aloqasiz paytda o'zgargan bo'lsa,
    yuqoridagi lentada sariq xabar chiqadi (onlayn va navbat bo'sh bo'lsa ham): "Qurilma soati noto'g'ri: serverdan
    farqi (N) ...", "Qurilma soati orqaga surilgan (N) ...", "Qurilma soati aloqa yo'q paytida o'zgargan (N) ...".
    Bu **faqat xabar**: sotish, to'lov, chek, smena va qaytarish soat sababli hech qachon to'xtamaydi. Onlayn
    paytda xabar "Planshet soatini to'g'rilang" deydi (to'g'rilangach keyingi server javobida yo'qoladi); aloqa yo'q
    paytda esa soatni o'zgartirishni **so'ramaydi**: "Internet qaytganda vaqt o'zi to'g'rilanadi — planshet soatini
    hozir o'zgartirmang".
  - "Davom etish" (PIN'siz, yuqorida) qurilma soatining o'zi bilan tekshiriladi; kassa ko'rgan oxirgi vaqt shu
    tekshiruvga server oxirgi marta tasdiqlagan farq bilan qurilma soatiga o'tkazib beriladi: server biladigan
    doimiy farq uni to'xtatmaydi, oxirgi javobdan keyin orqaga surilgan soat esa avvalgidek to'xtatadi.

### 5.5. Lokal ko'prik (P6, "Uskunalar va lokal tarmoq")

Egasining 03.11.2026 qarori (PHASE6_PLAN 13-bo'lim, 14-band): internet uzilsa, lekin Wi-Fi ishlasa, zal to'xtamaydi.
**Asosiy kassa — markaz (hub)**: ofitsiant telefonlari, KDS va mijoz ekrani unga lokal tarmoq orqali ulanadi.
Shartnomaning to'liq matni (kadr, kalitlar, xabarlar) — [`pos/packages/pos_lan/README.md`](../pos/packages/pos_lan/README.md).

- **Holatlar:** `cloud` (server bor, ko'prik bo'sh turadi), `lan` (server yo'q, markaz bor), `alone` (ikkalasi ham
  yo'q: 5.1 dagi kabi faqat ko'rish). `lan` dan `cloud` ga faqat markaz navbati serverga yetgach qaytiladi.
- **Markaz:** filialda bitta kassa (ega tanlaydi; tanlanmasa "chop etuvchi" kassa, u ham bo'lmasa birinchi ulangan
  kassa). Ilovasi ochiq turguncha `dart:io` HTTP + WebSocket serverini (port 18480) va har 2 soniyada UDP beacon
  yuritadi; zaxira — sozlamalarda IP yoki QR.
- **Nima ishlaydi:** ofitsiant buyurtma ochadi, bosqich qo'shadi, oshxonaga yuboradi (kurs ham), yuborilmagan qatorni
  o'chiradi, og'irlik kiritadi, "berildi" belgilaydi, schyot so'raydi; KDS taomni oladi, "tayyor"/qaytarish va yig'ishni
  belgilaydi; mijoz ekrani savat va raqamlarni ko'rsatadi. Markaz har amalni o'zining 5.2 qoidalari bilan qo'llaydi (narx
  markazdagi menyu nusxasidan) va serverdagi huquqlar bilan: xodim huquqi, filial modullari, ofitsiant qoidasi (boshqa
  ofitsiantning buyurtmasi — internetsiz menejer tasdig'i yo'q).
- **To'lov, schyot tuzish, yopish, qaytarish, chegirma — faqat kassaning o'zida.** Masofadan to'lov yo'q.
- **Mijoz ilovalari (P6 B):** ofitsiant, KDS va mijoz ekrani bitta `LanLink` bilan ishlaydi — server javob bermasa
  markazni topadi (qo'lda manzil, beacon — Android'da Wi-Fi multicast qulfi bilan, Windows'da `127.0.0.1`), belgi
  "Ichki Wi-Fi" / "Internet yo'q"; server qaytib, markaz navbati yetgach o'zi odatdagi rejimga o'tadi. **Schyotni
  qayta chiqarish internetsiz yo'q** (menejer PIN'i va nusxa jurnali serverda): ofitsiant ilovasi buni oddiy aytadi.
  Tafsilot — `pos_lan` README 9.
- **Markaz kassa (P6 B):** markaz — ega tanlagan kassa, aks holda chop etuvchi kassa, u ham bo'lmasa hozirgi markaz
  (yangi kassa ulansa markaz jim ko'chmaydi), u ham bo'lmasa kassa ilovasi (ilovalar ulanishda `app` ni, har so'rovda
  `X-Rizqim-App` ni aytadi: `cashier`, `waiter`, `kds`, `customer_display`); ofitsiant telefoni hech qachon markaz
  bo'lmaydi. Ilovasi noma'lum eski terminal faqat smena ochilgan bo'lsa (yoki ega tanlasa) markaz bo'ladi; o'zini kassa
  emas deb aytgan ilovaga markaz siri berilmaydi. Sir ko'chishi auditda, uzilish/kalit/markaz o'zgarishi
  `pos.lan_changed` bilan darhol filial terminallariga aytiladi. Ega boshqaruv panelida (Kassa sozlamalari → Ichki Wi-Fi) markazni, portni tanlaydi va kalitni
  almashtiradi (tasdiq bilan). Kassa o'z chekini (`cart.display`) va navbat amallarini (`queue.*`) LAN qurilmalariga
  ham yuboradi; internetsiz paytda LAN orqali so'ralgan schyotni (avtomatik chop etish yoqilgan bo'lsa) o'z printerida
  bir marta chiqaradi va amalni `printed_on_lan` bilan belgilaydi — server keyin qayta chiqarmaydi. Kassa
  sozlamalarida "Ichki Wi-Fi" bo'limi: holat, IP, port, ulangan qurilmalar, qo'lda ulanish uchun QR.
- **Xavfsizlik:** server har filialga sir saqlaydi (ega yangilaydi, audit). Har qurilma o'z kalitini (siridan hosil
  qilingan) faqat o'z bootstrap'ida oladi — oddiy xodim yoki ega web sessiyasida emas; sirning o'zi faqat markazda. Har
  xabar shifrlanadi va HMAC-SHA256 bilan imzolanadi; vaqt oynasi (±2 daqiqa) va `(qurilma, seq)` bo'yicha qayta
  yuborishdan himoya. Xodim kimligi oflaynda — server imzolagan grant (qurilmadagi PIN sessiyasi, huquqlari, PIN kirishdan
  36 soat; server relay'ni ham amal vaqtiga nisbatan shu 36 soat bilan tekshiradi). Markaz kalitsiz kishidan himoyalangan
  (review P6): kadr uzunligi WebSocket buferidan oldin tekshiriladi (`hello` gacha 64 KB, keyin 4 MB), siqish
  kelishilmaydi, `hello` aytmagan ulanishlar alohida kichik hovuzda (manzil bo'yicha cheklangan, 3 soniya) va haqiqiy
  qurilmani to'smaydi; `hello` markazning shu ulanishga bergan `challenge` ini olib keladi (ushlangan `hello` qayta
  ishlamaydi); beacon faqat markazning o'z manzilini imzolaydi, qurilma eshitgan har beacon manzilini sinaydi;
  grantsiz qurilma buyurtmalarni ko'rmaydi (mijoz ekrani — savat va navbat raqamlari).
- **Sinxronlash:** LAN amallari markaz navbatiga (`pos_sync`) kelib chiqqan qurilma va xodim bilan yoziladi va internet
  qaytgach tartib bilan `POST /pos/sync` ga ketadi (`op_id` idempotent; `op_id` — qurilma so'rovining
  `Idempotency-Key` i ham: javobi yo'qolgan onlayn so'rov LAN orqali takrorlansa server uni ikki marta bajarmaydi,
  onlayn ochilgan buyurtma ikkinchi marta ochilmaydi). Server faqat shu filial markazining relay'ini
  qabul qiladi, xodimni kelib chiqqan qurilmadagi PIN kirishi va huquqi bo'yicha tekshiradi; qolgani — "Sinxronlash
  xatolari".

### 5.6. Doiradan tashqarida (v1 da qilinmaydi)

- Restorandagi alohida lokal server (markaz — kassaning o'zi, 5.5) va qurilmalar orasida server holatini to'liq
  ko'chirish.
- Kunlab yoki bir smenadan uzoq offline ishlash.
- Offline onlayn to'lovlar (QR, Click, Payme), offline'da bank terminaliga summa yuborish.
- Offline'da yangi xodim kirishi, menyu va narxlarni tahrirlash, stop-list va qozon qoldig'ini boshqa qurilmalarga
  tarqatish.
- Offline'da Telegram/agregator buyurtmalarini qabul qilish.
- Elektr uzilishiga dasturiy yechim: buning uchun UPS (router, printer, Windows kassa) va batareyali qurilmalar
  tavsiya etiladi.

## 6. Choyxona (birinchi format)

Bugungi choyxona — oldindan band qilinadigan xona va kilogramm bilan buyuriladigan osh. Savdo birligi — **xona yoki
tapchan va guruh**. Pul formulasi: **xona puli + kg taomlar + choy, non va salat** (+ xizmat haqi) **− avans**. Xona
hisobi kechqurun 4–6 soat ochiq turadi, taom bosqichma-bosqich qo'shiladi (choy → salat va six → osh → yana choy).
Pilot nishoni: Toshkentdagi xonali choyxona, 8–20 xona.

### 6.1. Uch buyurtma rejimi

Bitta choyxonada uchta rejim birga yashaydi. POS hammasini bitta ekranda ko'taradi; har biri oxirida oddiy `orders`
qatori bo'ladi, shuning uchun oshxona, stop-list, hisobot va fiskal hamma rejim uchun bir xil.

| | **1. Bronsiz stol yoki tapchan** | **2. Xona (kabinka) sessiyasi** | **3. Oldindan buyurtma** |
|---|---|---|---|
| Qachon | Kunduz va kechqurun, yozda ochiq zona; payshanba oshi | Kechqurun 4–6 soat; payshanba–shanba to'la | Bir yoki bir necha kun oldin; nahor oshi, ma'raka, guruh oshi |
| Nima sotiladi | Porsiya osh qozondan, choy, non, salat, six | Xona puli + kg taomlar + bosqichma-bosqich choy, non, salat, six | N kg osh, qozon kabob, N kishilik set, lagan |
| Hisob | Qisqa; odatda xona pulisiz; xizmat haqi zona bo'yicha | Uzoq ochiq hisob, xona puli avtomatik, minimal summa, avans ayiriladi; ko'pincha teng bo'linadi yoki bitta odam to'laydi | Muddat bilan, avans bilan; kelganda xona hisobiga yoki olib ketishga o'tadi |
| Oshxona | Qozondan tarqatish, mangal markasi | Har bosqich sexlarga; osh xonaning qozonidan belgilangan vaqtda | KDS'da vaqt bo'yicha alohida navbat |
| Fiskal | Yopishda sotuv cheki | Bronda bo'nak cheki → yopishda to'liq sotuv cheki | Avansga bo'nak cheki → topshirishda sotuv cheki |
| Rizqim'da | `orders` (`pos_hall`, stolsiz yoki `table_id` = tapchan), `menu_batches` | `orders` (`pos_hall`, `table_id` = xona, `guests_count`, `booking_id`), `order_bills`, `payments` | `bookings`, `booking_items`; olib ketishda `orders` (`pos_takeaway`, `due_at`) |

1. **Stol yoki tapchan.** Kassir yoki ofitsiant xaritadan stolni bosadi, buyurtma darhol ochiladi. Xona puli
   qo'llanmaydi (ega tapchanga alohida joy puli qo'ymagan bo'lsa). Porsiya osh ochiq qozondan ayiriladi.
2. **Xona sessiyasi.** Bron bo'lsa, mehmon kelganda kassir **"Keldi"**ni bosadi: buyurtma ochiladi, xona `table_id`
   bo'ladi, mehmon soni ko'chadi, oldindan buyurtma qatorlari "ushlab turish"da va muddati bilan qo'shiladi, avans
   buyurtmaga bog'lanadi. Xona puli qatori tarif bo'yicha avtomatik qo'shiladi. Bronsiz kelgan guruh uchun xuddi shu
   oqim bronsiz boshlanadi. Har bir qo'shimcha buyurtma — vaqti va ofitsianti bilan alohida bosqich.
3. **Oldindan buyurtma.** Bron yoki olib ketish buyurtmasi kelajakdagi muddat bilan yaratiladi. Oshxona uni muddatidan
   oldin o'z navbatida ko'radi. Olib ketish bo'lsa, muddat kelganda oddiy `pos_takeaway` buyurtma sifatida yopiladi.

**Bron holatlari:**

```mermaid
stateDiagram-v2
    [*] --> sorov: telefon / Telegram
    sorov --> tasdiqlandi: xona va vaqt band
    tasdiqlandi --> avans_olindi: bo'nak cheki
    tasdiqlandi --> keldi
    avans_olindi --> keldi: buyurtma ochiladi, avans bog'lanadi
    keldi --> yopildi: to'liq sotuv cheki
    tasdiqlandi --> bekor
    avans_olindi --> bekor: qaytarish (hujjat bilan) yoki ushlab qolish (menejer)
    avans_olindi --> kelmadi: ushlab qolish yoki qaytarish (menejer)
```

**Bron daftari:** xona × sana × vaqt, to'qnashuv taqiqlanadi, telefon bo'yicha qidirish, tadbir turi, mehmonlar soni,
aloqa, manba, minimal summa. Standart slot **4–6 soat** (sozlanadi). Banket uchun bir nechta xona birlashtiriladi. Bron
tasdig'i matnida xona puli, minimal summa va xizmat haqi foizi aytiladi (2.7).

### 6.2. Xona puli modellari

| Model | Mazmuni | v1 |
|---|---|---|
| Qat'iy xona puli | Xona yoki xona turi (oddiy, katta, billiard xona) uchun; hafta ichi, dam olish va bayram kunlari uchun alohida narx (dam olish kuni ko'pincha ikki barobar) | ha (`room_tariffs`) |
| Minimal summa | Xona uchun yoki kishi boshiga; taomlar yetmasa farq qatori | ha (oddiy qoida) |
| Kishi boshiga | Mehmon soniga qarab joy narxi | ha (mavjud `per_person`) |
| Nol | Xona puli yo'q | ha |
| Soatbay | Start/stop taymer, yaxlitlash qadami, minimal davomiylik | keyin (R5) |

### 6.3. Osh uch xil sotiladi

| Rejim | Mazmuni | POS qatori |
|---|---|---|
| Choyxona oshi | Porsiya, kg (guruch), lagan yoki N kishilik; sifat darajalari | Taom; qozon yoki variant bo'yicha zaxiradan ayiriladi |
| "Mahsulot bizdan emas" | Guruh go'sht, guruch va sabzini olib keladi, oshpaz haq evaziga pishiradi | Xizmat qatori "osh damlash xizmati", miqdori kg guruch; mijoz mahsuloti chekka kirmaydi |
| "O'zi pishiradi" | Guruh qozon, o'choq yoki oshxonani ijaraga oladi (ko'pincha xona bilan birga) | Xizmat qatori "qozon yoki oshxona ijarasi"; choy, non, salat va ichimlik alohida sotiladi |

### 6.4. Oshxona va oldindan buyurtma vaqti

- **Sexlar:** osh va qozon, mangal, salat va bar, choy. Har biriga marka printeri yoki KDS (P3-13, P3-24).
- **Mangal sexi:** markada six soni va turi. Kun oxirida mangal sanog'ini schyotdagi sixlar bilan solishtirish —
  keyin.
- **Xona qozoni:** osh ko'pincha bitta xona uchun alohida qozonda, belgilangan vaqtga pishiriladi.
- **Oldindan buyurtma vaqti:** qator "pishib bo'lish vaqti" (`due_at`) bilan saqlanadi. Oshxona uni darhol emas,
  muddatidan oldin (masalan, osh uchun 2 soat oldin) KDS'dagi vaqt navbatida ko'radi. "Keldi" bosilganda qatorlar
  ushlab turilgan holda xona hisobiga o'tadi.
- **"Keldi" hech qachon rad etilmaydi** (X to'lqini, audit H3). Oldindan buyurtma qilingan taomni mehmon kelgan
  paytda olib bo'lmasa (qozon yopilgan, stop-list, qoldiq yo'q, filialda yashirilgan, fiskal
  rejimda MXIK yo'q) — hisob baribir ochiladi: bunday qator ham **ushlab turilgan** holda, bugungi narxda qo'shiladi,
  lekin qoldiq va qozondan **hech narsa ayirilmaydi** va qatorda sabab turadi (`unavailable_reason`, masalan
  "'Osh' tugadi."): xodim uni ko'radi. Olib bo'ladigan qatorlar odatdagidek qo'shiladi
  (qoldiq va qozon ayiriladi). Belgilangan qator **yuborilganda** har qanday qator kabi qayta tekshiriladi: mavjud
  bo'lsa narxi, qoldig'i va qozon ulushi o'sha paytda olinadi va belgi o'chadi; hali ham mavjud bo'lmasa yuborish
  422 `item_unavailable` (sabab bilan), hech narsa ayirilmaydi — xodim qatorni o'chiradi yoki almashtiradi.
  **Offlayn navbatda** (`order.send`, X to'lqini 2-bosqich) kassada javobni o'qiydigan odam yo'q, shuning uchun
  yuborish butunlay yo'qolmaydi: qolgan qatorlar oshxonaga ketadi, mavjud bo'lmagan qator ushlab turilgan holicha
  (sababi bilan) qoladi va amal **ko'rinadigan sinxron xatosi** bo'ladi (`conflict`, sabab `item_unavailable`,
  `flags[]` da `item_id`, `line`, `name`, `message`; `sent` — ketgan qatorlar). Hamma so'ralgan qator rad etilsa ham
  amal `conflict` (rad etilgan emas), hech narsa yuborilmaydi.
  Belgilangan qator o'chirilsa qoldiqqa hech narsa qaytmaydi (u hech narsa olmagan).
  **Oshxona belgilangan qatorni oldindan "tayyor" qilsa** (ushlab turilgan, vaqti bor oldindan buyurtma — KDS
  `heldEarly`, 2-bosqich tekshiruvi): qator shu yerda hisoblanadigan bo'ladi, shuning uchun u yuborishdagi kabi
  olinadi (qoldiq/qozon, belgi o'chadi; hisobda hali ham yetmasa — taom oshpaz qo'lida, qator belgisi bilan baribir
  hisoblanadi) va buyurtma jami **qayta hisoblanadi**. Schyot tuzish ham himoyalangan: belgili, lekin oshxonaga
  yetgan qatori bor buyurtmada schyotdan oldin jami qayta olinadi (eskirgan xizmat haqi schyotga tushmaydi).
  **Bo'nak jamidan katta bo'lsa** (belgilangan qator tushib qolgach): schyot bo'nakdan faqat o'z summasini oladi
  (ko'pi 422), qolgani mijozniki bo'lib qoladi va buyurtma yopilgach odatdagi bo'nak qaytarishi bilan qaytariladi.
  **Birlashtirish**: belgilangan qator boshqa buyurtmaga ko'chsa ham belgisi bilan ko'chadi, jamiga kirmaydi va schyot
  tuzilganda o'chiriladi. POS buyurtmasini umumiy "qayta ochish" yo'q (faqat banket yakuniy hisobi, u yerda
  oldindan buyurtma qatori bo'lmaydi). **Kassa offlayn nusxasi** ham shu qoidada: offlayn jami, chegirma asosi va
  offlayn schyot bunday qatorsiz hisoblanadi, schyot tuzilganda nusxada ham qator o'chirilgan deb ko'rsatiladi.
  **Belgilangan qator mijozga hisoblanmaydi** (pul tekshiruvi, X to'lqini 2-bosqich). U hech narsa olmagan va
  pishirilmagan, shuning uchun yuborilmaguncha buyurtma **jamiga 0 bo'lib kiradi**: taomlar summasi, xizmat haqi,
  chegirma (foizli chegirma shu summadan), minimal summa to'ldirishi va schyotlar (yagona, teng bo'lish, mehmon yoki
  taom bo'yicha, schyot holati `unbilled_amount`) — hammasi usiz hisoblanadi; qatorning o'z narxi (`total_price`)
  ko'rinib turadi. Yuborish uni olsa (belgi o'chadi) — jami qaytadan uni ham hisoblaydi. **Schyot tuzilganda** (kassa
  "Hisob", avtomatik schyot, offlayn `bill.create`) bunday qator **tizim tomonidan o'chiriladi**: sabab "Mavjud emas,
  schyotga kiritilmadi (avtomatik): ...", `voided_by` bo'sh, qoldiq/qozon harakati va hisobdan chiqarish yo'q, audit
  `pos.item_auto_voided`; X/Z va kun hisobotidagi "O'chirilgan taomlar" ga kirmaydi (xodim o'chirmagan). To'lov hech
  qachon shu sabab rad etilmaydi: taom bo'yicha bo'lishda shu qator ko'rsatilgan bo'lsa ham schyot usiz tuziladi;
  MXIK kodi yo'qligi sabab belgilangan qator chekka tushmaydi, chek chiqadi. Avans (depozit) odatdagidek schyot
  summasigacha qo'llanadi.

### 6.5. Profil

| Nima | Qanday |
|---|---|
| Asosiy ekran | Kassa: **zal xaritasi** (xona holatlari, bron belgisi, necha soat ochiq). Tez kassa (bronsiz stol, porsiya osh) — ikkinchi rejim |
| Zal | Zallar va zonalar (ichki, hovli, yozgi — mavsumda yopiladi); xona, tapchan, stol; o'rin soni (2.4) |
| Xona puli | 6.2 dagi modellar; avtomatik qator; oldindan e'lon qilinadi (2.7) |
| Menyu | Kg taomlar birlik yorlig'i bilan ("kg (guruch)" / "kg (tayyor)"), sifat darajalari, N kishilik set, lagan, qo'shimchalar (qazi, go'sht, bedana tuxumi), xizmat qatorlari (2.6) |
| Choy va non | Tez tugmalar yoki kishi boshiga avtomatik qator; choy-nonsiz yopilgan xona haqida ogohlantirish |
| Bron | Bron daftari va taqvim (6.1), oldindan buyurtma, avans bo'nak cheki bilan |
| Hisobni bo'lish | Teng N va taom bo'yicha; schyotda kishi boshiga summa; har bo'lingan schyot — alohida sotuv cheki |
| To'lov | Naqd, karta, QR, aralash; avans ofseti; **nasiya v1 da** — kredit cheki bilan mijoz hisobi; **P2P to'lov turi emas**, o'rniga QR |
| Ofitsiant | **Majburiy** (telefonda): o'z xonalari, bosqich qo'shish, yuborish, schyot so'rash; offlaynda faqat ko'rish |
| Nazorat | PIN, menejer tasdig'i, harakatlar jurnali; egaga ogohlantirishlar (2.10) |
| Smena | Chiqim kategoriyalari (bozorlik, ish haqi, xodimga berilgan pul), X/Z; ofitsiant bo'yicha sotuv va foiz (2.13) |

### 6.6. Osh markazi — choyxona ichidagi rejim

Osh markazi alohida format sifatida keyin keladi (9-bo'lim), lekin uning oqimi choyxonaning 1-rejimida allaqachon bor:
mijoz kassada buyurtma beradi va **oldindan to'laydi**, keyin zalda o'tiradi yoki olib ketadi; ba'zan ofitsiant
schyot olib keladi, mijoz markaziy kassada to'laydi (gibrid). Osh tushgacha tugaydi, cho'qqi 3–4 soat.

| Nima | Qanday |
|---|---|
| Ekran | Tez kassa: katta tugmalar, 1–3 bosishda buyurtma, **qozon hisoblagichlari** ekranning yuqorisida (qozon raqami, qolgan porsiya) |
| Qozon | Mavjud `menu_batches`: qozon ochiladi (porsiya soni), har sotuv ulushga qarab kamaytiradi (1 / 0.75 / 0.7 / 0.5 / 2), nolda Telegram menyusida "tugadi", kassa va ofitsiant "Tugadi" bosilguncha sotadi. Kg bilan olib ketish ham qozondan kamayadi |
| Stol | Ixtiyoriy: stolsiz ("zalda") yoki oddiy stol raqami |
| Xizmat haqi, joy narxi | Odatda yo'q, ba'zan bor |
| Biznes kun | Osh tongda tayyor bo'ladi: biznes kun erta boshlanishi mumkin (masalan, 04:00) |
| Onlayn | Telegram olib ketish va yetkazish; qozon tugasa Telegram'da ham yopiladi |

## 7. Format profili: restoran (zal + ofitsiant) — keyingi format

Choyxona uchun qurilgan zal, ofitsiant rejimi, schyot va bo'lish shu yerda qayta ishlatiladi (tartib 9-bo'limda).

Savdo birligi — stol, zal, VIP kabina. Oqim: ofitsiant buyurtma oladi → sexlarga marka → schyot → kassir yoki ofitsiant
yopadi.

| Nima | Qanday |
|---|---|
| Ofitsiant ilovasi | **Majburiy**: o'z stollari, buyurtma, kurslar ("ushlab turish", keyin yuborish), schyot so'rash |
| Zallar | Bir nechta zal, stol xaritasi, holatlar, ko'chirish, birlashtirish, boshqa ofitsiantga o'tkazish |
| Sexlar | Oshxona va bar alohida printer/KDS |
| Schyot | Qulflash, qayta chiqarish faqat menejer, hisobni taom/mehmon/teng bo'yicha bo'lish |
| O'g'irlikka qarshi | Yuborilgandan keyin o'chirish — menejer PIN va sabab, "O'CHIRILDI" markasi; chegirma faqat menejer; ochiq stol bilan smena yopilmaydi; egaga ogohlantirishlar |
| Xizmat haqi | 10–15% alohida qator, olib tashlash sabab bilan |
| To'lov | Aralash; ofitsiant to'lov qabul qiladimi — 14-bo'limdagi savol |
| Offline | Eng sezgir format: ko'p qurilma, ofitsiantlar bir vaqtda ishlaydi. v1 cheklangan rejimida ofitsiant uzilishda faqat ko'radi (5-bo'lim) |

## 8. Format profili: fast food (kassa + KDS + navbat raqami) — keyingi format

Savdo birligi — buyurtma raqami. Oqim: kassa → oldindan to'lov → KDS sexlari → mijoz ekranida "tayyor" raqami →
mijoz oladi. Telegram va agregatorlardan katta oqim.

| Nima | Qanday |
|---|---|
| Kassa | Tez kassa rejimi, stol yo'q, oldindan to'lov |
| Navbat raqami | Biznes kun bo'yicha qayta boshlanadi; talonchada va mijoz ekranida |
| KDS | **Majburiy**, sexlar (grill, fritur, ichimlik), tayyorlash vaqti va rang chegaralari |
| Mijoz ekrani | "Tayyorlanmoqda" / "Tayyor" raqamlar ro'yxati |
| Kombo | Hozirgi menyu modelida yo'q. Vaqtincha: taom + majburiy modifikator guruhlari ("ichimlik tanlang", narx qo'shimchasi bilan). To'liq kombo konstruktori — keyin |
| Qadoq | Olib ketish va yetkazishda qadoqni avtomatik qo'shish — keyin |
| Smena | 24/7 nuqtalar uchun yarim tundan o'tadigan smena, biznes kun |
| Kanallar | Telegram + agregator buyurtmalari bitta navbatda; stop-list hamma kanalga darhol |
| Xizmat haqi | Yo'q |

## 9. Qaror: choyxona birinchi

**Choyxona birinchi format** (egasi qarori, 21.10.2026). Avvalgi qoralamada tavsiya osh markazi edi; egasi choyxonani
tanladi, osh markazi esa uning ichki rejimi bo'lib qoladi (6.6). Hech narsa tashlanmaydi: qozon, stop-list, smena,
sexlar va internetsiz rejim choyxonada ham kerak.

Nega choyxona (tadqiqotdan):

1. **Bozorda bo'sh joy.** Choyxona pul formulasini (xona puli + taomlar + xizmat haqi − avans, 4–6 soat ochiq guruh
   hisobi) tayyor holda sotadigan dastur topilmadi; mahalliy POS'larda u "maxsus taom" yoki qo'lda chegirma bilan
   aylanib o'tiladi.
2. **Farqlovchi to'plam.** Xona obyekti (sig'im, kun turi bo'yicha tarif, minimal summa), avansni bo'nak cheki bilan
   olish va avtomatik ayirish, kg va daraja bo'yicha osh, nasiya kredit cheki bilan.
3. **Segment katta.** Respublikada taxminan 8–15 ming choyxona va osh markazi tipidagi nuqta; Toshkentdan boshlash
   mantiqli (chek yuqori, karta va QR ko'p).
4. **Mavjud qismlar ishlatiladi.** Qozon qoldig'i, kasr porsiya, stop-list va Telegram menyusiga real-time — osh
   markazi rejimi uchun tayyor.

**Xavflar** (ochiq yoziladi):

- **Fiskal oqim murakkabroq:** sotuvdan tashqari bo'nak va kredit cheklari; provayder ularni API orqali qo'llashi
  shart (T7). Xizmat qatorlari uchun MXIK kodlari hali tekshirilmagan (T1).
- **Bir nechta qurilma bir vaqtda:** kassa va 2+ ofitsiant telefoni bitta xona hisobini o'zgartiradi (`version`, 409),
  shuning uchun internetsiz rejim osh markazidagidan sezgirroq.
- **v1 kattaroq:** zal xaritasi, ofitsiant ilovasi, bron, hisobni bo'lish, nasiya — osh markazi rejasida keyinga
  qoldirilgan qismlar v1 ga o'tdi.
- **Dalil eski:** xona puli, avans va nasiya amaliyoti bo'yicha manbalarning ko'pi 2019–2023 yillardan; pilotdan oldin
  2–3 choyxona egasi bilan suhbat va bitta payshanba oqshomi kuzatuvi kerak.
- Nasiya va internetsiz ishlash raqobatchida (Biznex) allaqachon e'lon qilingan — bu "gigiyena" darajasidagi talab.

**Keyingi formatlar tartibi** (pilot natijasiga qarab, har biri alohida reja bilan, [PHASE3_PLAN.md](PHASE3_PLAN.md)):

1. Choyxona v1.1: doimiy guruhlar, Mini App'da xona broni va avans to'lash, nasiya eslatmalari, soatbay xona taymeri,
   ertangi xarid ro'yxati.
2. Osh markazi, somsaxona, tamaddixona: tez kassa yadrosi, navbat raqami, mijoz ekrani.
3. Restoran va kafe (kabobxona va baliqxona bilan): kurslar, tarozi, mijoz ekrani (7-bo'lim).
4. Fast food: kombo, Yandex Eats va Uzum Tezkor API (8-bo'lim).
5. Stolovaya va qahvaxona, keyin to'yxona va banket.
6. Rizqimning o'z virtual kassasi (A yo'li), agar tanlansa.

## 10. Ma'lumotlar modeli: nima qo'shiladi

Mavjud jadvallarga bog'langan holda. Hammasi qo'shimcha (mavjud ustunlar va javoblar o'zgarmaydi; yangi ustunlar
nullable yoki standart qiymatli). Pul — `decimal(12,2)` va `Money`; miqdor — `decimal(12,3)` va `Quantity`.

Jadval va ustun **nomlari** to'lqin 1 da qat'iy (har birining egasi — "Kim" ustunida, faqat egasi yaratadi yoki
o'zgartiradi). "Asosiy ustunlar" — taklif; aniq ko'rinishi migratsiyalarda va [API.md](API.md) da.

### 10.1. Mavjudlari va qanday ishlatiladi

| Jadval / ustun | POS'da |
|---|---|
| `orders.channel` = `pos_hall` / `pos_takeaway` / `aggregator` | POS buyurtmasi kanali |
| `orders.order_type` = `dine_in` / `pickup` | zal / olib ketish |
| `orders.external_id` | qurilma yaratgan UUID (offline ham), do'kon + kanal ichida yagona |
| `orders.guests_count`, `hall_ref`, `table_ref` | mehmonlar soni; zal va stol nomi **snapshot** sifatida (yangi FK yonida qoladi) |
| `orders.service_charge_amount`, `place_fee_amount`, `discount` | jami summalar (schyotlar yig'indisi) |
| `order_items` (snapshot, `unit`, `modifiers`, `quantity` kasr, `batch_id`, `kitchen_status`, `ready_at`) | buyurtma qatori; `kitchen_status` va `ready_at` 2-bosqichda qo'shilgan (P2-11) |
| `payments` (`provider`, `amount`, `status`) | POS to'lovlari ham shu yerda, yangi ustunlar bilan |
| `service_fee_settings` | xizmat haqi va joy narxi; zal bo'yicha almashtirish qo'shiladi |
| `menu_batches`, `stop_list_entries`, `channel_prices` | qozon, stop-list, POS kanal narxi |
| `devices` (`pos`, `kds`) | terminallar |
| `users.pin_hash`, `staff_code` | PIN kirish |
| `audit_logs` (`device_id`) | barcha xavfli amallar |
| `idempotency_keys` | POS o'zgartiruvchi so'rovlari |

### 10.2. Yangi jadvallar

| Jadval | Kim | Asosiy ustunlar | Vazifasi |
|---|---|---|---|
| `fiscal_receipts` | P3-11 | `uuid`, `store_id`, `branch_id`, `device_id`, tur (`sale`/`refund`/`advance`/`credit`), mavzu (buyurtma, schyot, bron to'lovi, nasiya yozuvi, onlayn to'lov), to'lov shakli, jami, drayver yoki provayder, holat (kutilmoqda, chiqdi, xato), fiskal belgi, QR havola, xato, urinishlar soni, asl chek (qaytarish uchun), idempotentlik kaliti | barcha cheklar va qayta yuborish navbati (4-bo'lim) |
| `halls` | P3-12 | `store_id`, `branch_id`, `name`, `sort_order`, `is_active` (mavsumiy zona ham) | zallar va zonalar |
| `dining_tables` | P3-12 | `branch_id`, `hall_id`, `name`, `seats`, `kind` (`table`/`room`/`tapchan`), xarita joyi (`x`, `y`, `w`, `h`), `is_active`, `min_spend`, `min_spend_mode` (xona uchun yoki kishi boshiga) | stollar, xonalar, tapchanlar |
| `room_tariffs` | P3-12 | xona (`table_id`) yoki xona turi, kun turi (hafta ichi, dam olish, bayram), narx, amal qilish sanalari | xona puli (2.7, 6.2) |
| `auto_guest_items` | P3-12 | filial yoki zal, variant (choy, non), mehmon boshiga miqdor, yoqilganmi | kishi boshiga avtomatik choy-non qatori |
| `kitchen_stations` | P3-13 | `branch_id`, `name`, `sort_order` | sexlar (osh va qozon, mangal, salat va bar, choy) |
| `kitchen_station_routes` | P3-13 | `station_id`, `category_id` yoki `product_id` | qaysi taom qaysi sexga |
| `printers` | P3-13 | `branch_id`, `name`, `purpose` (`receipt`, `kitchen`, `label`), `connection` (`lan`, `usb`, `builtin`, `bluetooth`), `address`, `paper_width` (58/80), `station_id`, `device_id` (USB/ichki printer qaysi terminalda) | printerlar sozlamasi (terminal almashsa ham saqlanadi) |
| `bookings` | P3-17 | `uuid`, `branch_id`, `table_id`, `starts_at`, `ends_at`, `guests_planned`, `event_type`, `contact_name`, `contact_phone`, `source`, `status`, `min_spend`, `order_id`, `note` | bron daftari (6.1) |
| `booking_items` | P3-17 | bron, variant, miqdor, modifikatorlar, izoh, `due_at` | oldindan buyurtma qatorlari |
| `booking_payments` | P3-17 | bron, summa, usul, `fiscal_receipt_id` (bo'nak cheki), holat: olingan, ayirilgan, qaytarilgan, ushlab qolingan | avans va uning taqdiri |
| `customer_accounts` | P3-17 | telefon, ism, guruh nomi, limit, qarz, holat | nasiya hisobi (mijoz yoki guruh) |
| `customer_account_entries` | P3-17 | hisob, tur (qarz, to'lov), summa, schyot, `fiscal_receipt_id` (kredit cheki), kim tasdiqladi | nasiya daftari |
| `order_bills` | P3-18 | `uuid`, `order_id`, `number`, `status` (`open`, `printed`, `paid`, `void`), `subtotal`, `discount`, `service_charge_amount`, `place_fee_amount`, `total`, `printed_count`, `printed_at`, `paid_at` | schyotlar (bo'lingan hisob — bir nechta) |
| `order_bill_items` | P3-18 | `bill_id`, `order_item_id`, `quantity` | qaysi qator qaysi schyotda (kasr ulush ham) |
| `pos_shifts` | P3-18 | `uuid`, `store_id`, `branch_id`, `device_id`, `business_date`, `opened_by`, `opened_at`, `opening_cash`, `closed_by`, `closed_at`, `expected_cash`, `counted_cash`, `counted_breakdown` (jsonb, kupyuralar), `difference`, `status`, `z_number` | smena va Z-hisobot |
| `cash_movements` | P3-18 | `uuid`, `shift_id`, `type` (`opening`, `sale`, `refund`, `cash_in`, `cash_out`), `amount`, `category` (bozorlik, ish haqi, xodimga berilgan pul va h.k.), `note`, `payment_id`, `user_id`, xodim (kimga berilgan), `device_id`, `approved_by` | kassa qutisi harakatlari |
| `pos_refunds` | P3-18 | `uuid`, `order_id`, `payment_id`, `shift_id`, `amount`, `method`, `reason`, `user_id`, `approved_by`, qaytarish cheki, `origin_shift_id` (to'lovni olgan yopilgan smena) | kassadagi qaytarishlar: `shift_id` — pul chiqqan smena |
| `pos_approvals` | P3-18 | token, ruxsat, terminal, so'ragan va tasdiqlagan xodim, muddati, ishlatilganmi | menejer PIN'i bilan bir martalik tasdiq (`ManagerApprovals`) |
| `pos_sync_operations` | P3-31 | `device_id`, `op_id` (yagona), `seq` (qurilma ichida yagona), `type`, `staff_id`, `occurred_at`, `payload`, `status` (`applied`, `rejected`, `conflict`), `reason`, `error`, `result`, `order_id`, `clock_skew_seconds`, `received_at`, `applied_at`, `resolved_at`, `resolved_by`, `resolution` | offline navbatdan kelgan amallar jurnali va "Tekshiriladigan yozuvlar" |

Keyin (v1.1): `regular_groups` (doimiy guruh: jo'ra boshi, odatiy kun, xona va menyu, takrorlanuvchi bron).

### 10.3. Mavjud jadvallarga yangi ustunlar

| Jadval | Ustunlar | Kim | Nima uchun |
|---|---|---|---|
| `products` | `kind` (`dish`/`service`, standart `dish`), `mxik_code`, `package_code`, `vat_rate` (bo'sh = do'kon standarti) | P3-11 | fiskal ma'lumot, xizmat turidagi mahsulot |
| `product_variants` | `unit_label` ("kg (guruch)") | P3-11 | birlik yorlig'i |
| `stores` | `tin`, `tax_regime` (`vat`/`vat_simplified`/`turnover`), `fiscal_settings` (jsonb: drayver, yoqilganmi, xona puli, joy narxi, minimal summa farqi, xizmat haqi va avans uchun MXIK, birliklar) | P3-11 | STIR, soliq rejimi, fiskal sozlamalar |
| `orders` | `hall_id`, `table_id` (FK, nullable), `waiter_id`, `device_id` (qaysi terminal ochgan), `version` (optimistik qulf), `room_fee_amount`, `min_spend_topup_amount` | P3-12 | zal va xona, ofitsiant, xona puli, minimal summa |
| `orders` | `booking_id`, `due_at` | P3-17 | bron va oldindan buyurtma |
| `orders` | `shift_id`, `business_date`, `queue_number`, `bill_locked_at`, `closed_at` | P3-18 | smena, biznes kun, schyot qulfi |
| `order_items` | `round_no`, `fire_mode` (`now`/`hold`), `station_id`, `sent_at`, `due_at`, `added_by`, `voided_at`, `voided_by`, `void_reason`, `seat_no`; `kitchen_status` ga yangi qiymatlar `sent`, `served`, `void` (mavjud `pending` va `ready` ma'nosi o'zgarmaydi) | P3-12 | bosqichlar, kurslar, sexlar, o'chirish, hisobni bo'lish |
| `order_items` | `course_no`, `weight_status` (`awaiting`/`weighed`), `weight_basis` (`raw`/`cooked`), `weighed_by`, `weighed_at` | P6-21, P6-25 | kurslar, og'irlikni keyin kiritish (16-bo'lim) |
| `orders` | `table_label` | P6-25 | kafe "stolga olib kelish": stol tablichkasi raqami |
| `products` | `quick_multipliers` (jsonb, ×N), `wait_minutes`, `weight_mode` (`raw`/`cooked`) | P6-25 | six tugmalari, mangal vaqti, og'irlik qoidasi |
| `payments` | `bill_id`, `shift_id`, `device_id`, `received_by`, `tendered_amount`, `change_amount`, `card_type`, `transaction_id`, `reference`. `provider` ga POS qiymatlari — `PosTender`: `cash`, `card` (alohida terminal), `qr`, `prepayment` (avans ofseti), `account` (nasiya). `p2p` qiymati **yo'q** | P3-18 | aralash va bo'lingan to'lov, chek rekvizitlari |
| `service_fee_settings` | `hall_id` (nullable) | P3-12 | zal yoki zona bo'yicha boshqa foiz |
| `branches` | `business_day_starts_at` (vaqt, standart 05:00), `pos_settings` (jsonb: rejim, navbat raqami, "chop etuvchi" kassa, ekran qulfi vaqti, ogohlantirish chegaralari) | P3-13 | filial POS sozlamalari |
| `orders` | `discount_kind` (`percent`/`amount`/bo'sh), `discount_value` (kiritilgan qiymat), `discount_reason`, `discount_by`; `discount` — hisoblangan summa | P3-37 | kassadagi chegirma |
| `branches.pos_settings` | `cashier_discount_max_percent` (standart "10.00"), `alerts.cash_out_amount` (standart "500000.00") | P3-37 | kassir chegirmasi chegarasi, katta chiqim ogohlantirishi |
| `orders`, `order_items`, `payments`, `menu_batches`, `devices`, `fiscal_receipts` | `local_number` (offline `K1-017`), `offline_created_at`, `synced_at`, `sync_flags`; `client_line_id`, `price_source` (`offline_snapshot`); `offline_paid_at`, `synced_at`; `oversold_quantity`; `sync_prefix`, `sync_last_seq`, `sync_pending_ops`, `sync_oldest_op_at`, `sync_reported_at`, `sync_clock_skew_seconds`; `sold_at` | P3-31 | internetsiz rejim |

`DeviceType` ga yangi tur qo'shish shart emas: mijoz ekrani odatda kassaning ikkinchi ekrani. Alohida planshet bo'lsa —
14-bo'limdagi savol (u obunada terminal hisoblanadimi).

## 11. Rollar bo'yicha ruxsatlar

Mavjud `App\Enums\Permission` nomlari va standart jadval (`RolePermissions`). Ega har birini do'kon bo'yicha
o'zgartira oladi. Huquqi yo'q xodim menejer PIN'i bilan tasdiq so'raydi (`POST /pos/approvals`, `ManagerApprovals`).
3-bosqichda uchta yangi ruxsat qo'shiladi: `bookings.manage`, `customer_accounts.manage` (P3-17) va `pos.refund`
(P3-18); standart rollari pastdagi jadvaldagidek (`RolePermissions`, [AUTH.md](AUTH.md)). P3-37 (egasining 24.10.2026
qarori): kassir schyot nusxasini chiqaradi va kassaga kirim/chiqim qiladi menejersiz; qaytarish va bekor qilish menejer
PIN bilan qoladi. Ega har bir rolni do'kon bo'yicha hamkor panelidagi "Ruxsatlar" sahifasida o'zgartiradi.

| Amal | Ruxsat | Ega | Menejer | Kassir | Ofitsiant | Oshpaz |
|---|---|:-:|:-:|:-:|:-:|:-:|
| Buyurtmalarni ko'rish (navbat, stollar, KDS) | `orders.view` | ✓ | ✓ | ✓ | ✓ | ✓ |
| Buyurtma ochish, qator qo'shish, yuborish, birinchi schyot, onlayn buyurtmani qabul qilish | `orders.manage` | ✓ | ✓ | ✓ | ✓ |  |
| Stol tanlash, ko'chirish, birlashtirish | `tables.manage` | ✓ | ✓ | ✓ | ✓ |  |
| Yuborilgan qatorni o'chirish | `orders.void_item` | ✓ | ✓ |  |  |  |
| Buyurtmani bekor qilish, onlayn buyurtmani rad etish | `orders.cancel` | ✓ | ✓ |  |  |  |
| Har qanday chegirma; xizmat haqi, xona puli yoki minimal summa farqini olib tashlash | `orders.discount` | ✓ | ✓ |  |  |  |
| Chegirma filialning `cashier_discount_max_percent` igacha (P3-37; schyot chiqmaguncha) | `pos.take_payment` | ✓ | ✓ | ✓ |  |  |
| Schyotni qayta chiqarish | `pos.reprint_bill` | ✓ | ✓ | ✓ |  |  |
| To'lov qabul qilish, hisobni bo'lish | `pos.take_payment` | ✓ | ✓ | ✓ |  |  |
| Smenani ochish | `pos.open_shift` | ✓ | ✓ | ✓ |  |  |
| Smenani yopish, X/Z hisobot | `pos.close_shift` | ✓ | ✓ | ✓ |  |  |
| Kassaga kirim/chiqim | `pos.cash_in_out` | ✓ | ✓ | ✓ |  |  |
| Nasiyaga yopish (`account` to'lov turi) | `pos.take_payment` + har doim menejer tasdig'i | ✓ | ✓ | ✓ |  |  |
| Smena ichida pul qaytarish (qaytarish cheki bilan) | **`pos.refund` (yangi)** | ✓ | ✓ |  |  |  |
| Bron yaratish, o'zgartirish, "Keldi", avans olish va qaytarish; oldindan buyurtma | **`bookings.manage` (yangi)** | ✓ | ✓ | ✓ |  |  |
| Zakladni ushlab qolish | `bookings.manage` + menejer tasdig'i | ✓ | ✓ |  |  |  |
| Nasiya hisoblari: ochish, limit, qarz to'lovini qabul qilish (kredit cheki), qarzdorlar | **`customer_accounts.manage` (yangi)** | ✓ | ✓ |  |  |  |
| KDS: "tayyor", qaytarish | `kitchen.manage` | ✓ | ✓ |  |  | ✓ |
| Qozon ochish, sanash, "Tugadi" | `batches.manage` | ✓ | ✓ |  |  | ✓ |
| Stop-list | `stoplist.manage` | ✓ | ✓ |  |  |  |
| Kuryer biriktirish (yetkazish buyurtmasi) | `orders.assign_courier` | ✓ | ✓ |  |  |  |
| Menyuni ko'rish | `menu.view` | ✓ | ✓ | ✓ | ✓ | ✓ |
| Hisobotlar (kunlik, ofitsiantlar, qarzdorlar, avans qoldiqlari, fiskal cheklar) | `reports.view` | ✓ | ✓ |  |  |  |
| Menyuning fiskal maydonlari (MXIK, birlik, QQS, "xizmat" turi) | `menu.manage` | ✓ | ✓ |  |  |  |
| POS sozlamalari web panelda (zallar va xonalar, xona tariflari, sexlar, printerlar, STIR va soliq rejimi) | mavjud ruxsatlar (`settings.manage`, `tables.manage`, `kitchen.manage`); aniq bo'linishi [API.md](API.md) da | ✓ | ✓ |  |  |  |

Qo'shimcha qoidalar:

- Ofitsiant standart bo'yicha faqat **o'z** xona va stollarini o'zgartiradi; boshqasinikini — menejer tasdig'i bilan
  (ega yoki menejerning `orders.manage` uchun bir martalik tasdig'i). Ofitsianti yo'q buyurtma uning birinchi
  o'zgarishida unga o'tadi ([API.md](API.md), "Zal va xona hisobi").
- Zal xaritasini (zal, stol, xona, tapchan, joylashuv) web panelda faqat ega va menejer o'zgartiradi: `tables.manage`
  kassir va ofitsiantda ham bor (POS'da stol tanlash, ko'chirish, birlashtirish), shuning uchun boshqaruv endpointlari
  yana ega yoki menejer rolini talab qiladi.
- Terminaldagi PIN sessiyasi moliya, sozlamalar, xodimlar va qurilmalarga kira olmaydi (mavjud qoida).
- Filialga biriktirilgan xodim faqat o'z filiali terminalida ishlaydi (mavjud qoida).
- `orders.refund` (platforma hisobidagi qaytarish) o'zgarmaydi: faqat superadmin.

## 12. API, real-time va sinxronlash qoidalari

### 12.1. Yangi endpointlar (resurslar bo'yicha qisqacha)

Bu bo'lim faqat umumiy rasm. Har bir endpoint, so'rov va javob shakli, ruxsati va xatolari [API.md](API.md) da (har
bir ish o'z bo'limini qo'shadi).

Umumiy qoidalar: POS endpointlari `/api/v1/pos/*` ostida, terminaldagi xodim PIN sessiyasi bilan ham, oddiy xodim
kirishi bilan ham ishlaydi (`/staff/*` kabi), filial bo'yicha ajratilgan (terminal sessiyasi faqat o'z filiali).
O'zgartiruvchi so'rovlar `Idempotency-Key` bilan; buyurtmani o'zgartirish `version` bilan (eskisi 409). Web panel uchun
boshqaruv endpointlari mavjud `/owner/*` prefiksida. Mavjud javob shakllari o'zgarmaydi.

| Resurs | Nima | Ish |
|---|---|---|
| Bootstrap va katalog | `GET /pos/bootstrap` (filial, zallar va xonalar, sexlar, printerlar, POS sozlamalari, xodimlar, joriy smena, `menu_version`); `GET /catalog?channel=pos_hall` (yoki `pos_takeaway`) | P3-13 |
| Zallar, xonalar, tariflar (boshqaruv) | zallar va zonalar, stollar, xonalar va tapchanlar, xona tariflari, zal bo'yicha xizmat haqi, choy-non qoidasi — `/owner/*` | P3-12, P3-13 |
| Sexlar va printerlar (boshqaruv) | sexlar, yo'naltirish, printerlar, filial POS sozlamalari — `/owner/*` | P3-13 |
| POS buyurtmalari | ochish (stol, xona yoki stolsiz), ochiq buyurtmalar ro'yxati, bosqich qo'shish, yuborish va "ushlab turish", qatorni o'chirish, ko'chirish va birlashtirish, onlayn buyurtmani qabul qilish yoki rad etish, chegirma (P3-37) va xizmat haqini olib tashlash | P3-12, P3-37 |
| Bronlar | bron daftari va taqvim, to'qnashuv tekshiruvi, oldindan buyurtma qatorlari, avans (bo'nak cheki), qaytarish va ushlab qolish, "Keldi" → buyurtma | P3-17 |
| Mijoz hisoblari (nasiya) | hisoblar, limit, qarz va to'lovlar (kredit cheki), qarzdorlar | P3-17 |
| Schyotlar va to'lovlar | schyot yaratish va bo'lish, chiqarish (qulflash), to'lov (aralash, avans ofseti, nasiyaga yopish), yopish fiskal chek orqali, bekor qilish, qaytarish | P3-18 |
| Smena | ochish, joriy smena, kassaga kirim/chiqim, X-hisobot, yopish (Z) | P3-18 |
| Menejer tasdig'i | `POST /pos/approvals` — menejer PIN'i bilan bir martalik tasdiq (bitta ruxsat va bitta terminal uchun, qisqa muddatli) | P3-18 |
| Fiskal cheklar | chek holati va "fiskal kutmoqda" ro'yxati, qayta yuborish; web panelda cheklar va xatolar | P3-11 |
| KDS | sex bo'yicha taomlar, oldindan buyurtmalar vaqt navbati, "tayyor", qaytarish (mavjud `/staff/kitchen/*` asosida) | P3-12, P3-24 |
| Sinxronlash | `POST /pos/sync` — offline navbatdan amallar paketi | P3-31 |

### 12.2. Real-time

- Private kanal `pos-branch.{branchId}` 2-bosqichda qo'shilgan (1.1): shu filial terminal tokeni va shu filialda
  `orders.view` huquqi bor xodim sessiyasi.
- Hodisalar: mavjud `order.created`, `order.status_changed`, `order.assigned`, `kitchen.item_status_changed`,
  `menu.availability_changed` + 3-bosqichda `order.items_changed` (P3-12) va `shift.changed` (P3-18); P6-13:
  `queue.preparing`, `queue.ready`, `queue.handed`, `queue.canceled` (2.14). Mazmuni avvalgidek faqat id va holat.
  Boshqa yangi hodisalar bo'lsa — [API.md](API.md), 8-bo'lim.

### 12.3. Sinxronlash qoidalari (onlayn rejim)

1. Har bir yozuv amali — API so'rovi; server javobi haqiqat. Ilova natijani javobdan oladi, o'zi hisoblamaydi.
2. Har bir o'zgartiruvchi so'rovda `Idempotency-Key` (= amalning `op_id`): uzilish va qayta yuborish dublikat
   yaratmaydi.
3. Buyurtmani o'zgartirish `version` bilan; 409 bo'lsa ilova buyurtmani qayta yuklaydi, amalni yangi holatga qo'llaydi
   yoki xodimga ko'rsatadi.
4. Real-time hodisa kelsa — tegishli buyurtmani qayta so'rash. WebSocket yo'q bo'lsa — har 10 soniyada ochiq
   buyurtmalarni so'rash. Qayta ulanganda — to'liq qayta yuklash.
5. Menyu: ishga tushganda va `menu_version` o'zgarganda to'liq; `menu.availability_changed` da faqat mavjudlik.
6. Aloqa yo'qolsa — 5-bo'limdagi cheklangan rejim, qaytganda avval `POST /pos/sync`, keyin to'liq qayta yuklash.

## 13. Ekranlar ro'yxati

**Kassa**

1. Ekranni ulash (kod) — mavjud KDS ekraniga o'xshash.
2. PIN klaviaturasi va ekran qulfi; menejer tasdig'i oynasi.
3. Smenani ochish (boshlang'ich naqd).
4. Asosiy ekran: zal xaritasi (xona holatlari, bron belgisi, necha soat ochiq); tez kassa (bronsiz stol) — ikkinchi
   rejim.
5. Barcha kanallar navbati (yangi onlayn buyurtmalar, qabul/rad etish).
6. Buyurtma muharriri: menyu panjarasi, qidiruv, modifikator oynasi, kg/kasr klaviaturasi, qozon qoldig'i va "tugadi"
   belgilari, choy-non tez tugmalari, izoh, mehmon raqami, "hozir yuborish / ushlab turish"; bosqichlar ro'yxati.
7. Schyot va hisobni bo'lish (taom, mehmon, teng ulush; kishi boshiga summa).
8. To'lov (aralash turlar, qaytim, karta turi va tranzaksiya raqami, QR, avans ofseti, nasiyaga yopish) va fiskal chek.
9. Chegirma va xizmat haqini olib tashlash (sabab).
10. Qaytarish.
11. Kassaga kirim/chiqim.
12. X-hisobot va smenani yopish (kupyura bo'yicha sanash, farq).
13. Qozon va stop-list tez paneli.
14. Offline holat va navbat; "Tekshiriladigan yozuvlar"; "fiskal kutmoqda" ro'yxati.
15. Bron taqvimi (xona × vaqt), bron yaratish, avans olish, "Keldi".
16. Nasiya hisoblari va qarz to'lovi.
17. Sozlamalar: printerlar (sinov chop etish), ovoz.

**Ofitsiant**: PIN; mening xonalarim va stollarim; buyurtma va bosqich qo'shish (muharrir 6-banddagi kabi); oshxonaga
yuborish; schyot so'rash; offline belgisi (offlaynda faqat ko'rish).

**KDS**: ulash (mavjud); PIN (oshpaz); sex tanlash (mangal sexida six soni va turi); oldindan buyurtmalar vaqt
navbati; buyurtmalar taxtasi (yangi, tayyorlanmoqda, kechikkan — rang bilan);
qator/buyurtma "tayyor", qaytarish; "O'CHIRILDI" belgilari; qozon qoldig'i paneli; offline belgisi.

**Mijoz ekrani** (v1 ga kirmaydi): joriy chek va summa (kassa bilan bir vaqtda); to'lov holati; fast food'da "tayyorlanmoqda / tayyor"
raqamlar.

## 14. Egasi uchun ochiq savollar

Javob olganlari olib tashlandi: birinchi format (choyxona), yuridik javob (yozma so'rov yuborilmaydi, real tushum faqat
haqiqiy fiskal drayver bilan), "fiskal chekni kassangizdan chiqaring" eslatmasi (fiskal v1 dan, kerak emas), P2P (to'lov
turi emas), nasiya (v1 da, kredit cheki bilan), joy narxi choyxonada (xona yoki xona turi × kun turi, 6.2), ofitsiant
uzilishda (faqat ko'radi), iPad (v1 da yo'q).

**Fiskal va soliq**

1. **Fiskal provayder:** qaysi provayder (masalan, Rahmat/Multikassa, REGOS, E-POS)? Asosiy shart — bo'nak va kredit
   cheklarini API orqali qo'llashi (T7); API hujjati va sinov kalitlari kerak (to'lqin 3, P3-32). Provayderdan
   "Rizqim + provayder = soliq tizimi bilan integratsiya qilingan" degan yozma kafolat olinadimi (T8)?
2. **A yo'li:** Rizqimning o'z virtual kassasi bo'yicha qaror — qachon, kim mas'ul, qanday byudjet? Ungacha B yo'li.
3. **Pilot choyxona:** qaysi (Toshkent, 8–20 xona), uning soliq rejimi (QQS 12%, 6% yoki aylanma soliq), hozirgi
   kassasi va uskunasi (Windows monoblok, Android, Sunmi), printerlar soni? Rizqim chek chiqarganda eski kassa o'sha
   sotuvga chek chiqarmasligini kim nazorat qiladi?
4. **Xizmatlar uchun MXIK kodlari** (T1, T5): xona puli, joy narxi, xizmat haqi, minimal summa farqi, oshpaz xizmati,
   qozon yoki oshxona ijarasi — buxgalter tasnif.soliq.uz bo'yicha tasdiqlaydi.
5. **Ushlab qolingan avans cheki** (T3): mehmon kelmasa, ushlab qolingan avansga sotuv cheki (bron xizmati) chiqadimi?
   Zaklad qaytarilganda chek chiqmaydi (tavsiya) — buxgalter tasdiqlaydimi?

**Choyxona amaliyoti** (suhbat va payshanba oqshomi kuzatuvida aniqlanadi)

6. **Avans qoidasi:** standart miqdor (kishi boshiga yoki jami), bekor qilish va kelmaslik qoidasi, bron tasdig'i
   matni.
7. **Choy va non:** tez tugma yoki kishi boshiga avtomatik qator — qaysi biri standart? Choy xona puliga kiradimi?
8. **Xizmat haqi:** standart foiz, qaysi zal yoki zonalarda, kim olib tashlay oladi (faqat menejer — taklif)?
9. **Ofitsiant to'lov qabul qiladimi** (`pos.take_payment` ofitsiantga)? Hisobni kim ochadi va kim yopadi?
10. **QR turlari:** statik QR qaysilari (UzQR, Click, Payme, Uzum QR) — dinamik UzQR provayder orqali kelguncha?

**Umumiy**

11. **Printer majburiymi:** uzilishda oshxonaga marka faqat printer orqali boradi. Har bir sexda printer bo'lishi
    shartmi yoki KDS yetarlimi?
12. **Komissiya:** POS orqali o'tgan buyurtmalardan komissiya olinmaydi, faqat terminal obunasi — tasdiqlaysizmi?
    Qo'lda kiritilgan agregator buyurtmalari-chi?
13. **Teng bo'lishda qoldiq** — hal qilingan: ulushlar 100 so'mlik qadamda (filial sozlamasi), qoldiq birinchi schyotga.
14. **Navbat raqami:** har biznes kunida 1 dan; bir nechta kassa bo'lsa har biriga oraliq (masalan 1–499, 500–999)?
15. **Savdo kuni boshlanishi:** soat nechada (taklif 05:00)?
16. **Egaga ogohlantirish chegaralari:** necha so'mdan katta o'chirish, necha foizdan katta chegirma, necha soat ochiq
    xona?
17. **Mijoz ekrani** (v1 dan keyin): faqat kassaning ikkinchi ekrani yoki alohida planshet ham? Alohida bo'lsa obunada
    terminal hisoblanadimi?
18. **KDS obunada:** hozir KDS ham terminal sifatida to'lanadi ([BILLING.md](BILLING.md)). Shunday qoladimi? Ofitsiant
    telefoni-chi?
19. **Interfeys tillari:** o'zbek lotin va rus yetarlimi, kirill ham kerakmi? (Fiskal chek matni asosan davlat tilida.)


## 15. Bugungi menyu, kompleks va partiya hisobi (P6-15)

Stolovaya, osh markazi, somsaxona va tamaddixona uchun (modullar `daily_menu`, `combo_meal`, `batches`, `batch_writeoff`). Qoidalar,
jadvallar va endpointlar: [MENU.md](MENU.md) §12, [API.md](API.md) "Bugungi menyu, kompleks va partiya hisobi". Qisqasi:

1. **Menyusi belgilanmagan kun to'xtatmaydi.** Kunlik taom faqat shu kun menyusida bo'lsa sotiladi; menyu qo'yilmagan kunda hamma narsa sotiladi.
2. **Kompleks — bitta qator.** Narx va fiskal qator mahsulotniki, oshxona esa `set_parts` ni ko'radi; qatorda tarkib sotuv paytidagidek qoladi.
3. **Keyingisi qachon tayyor bo'ladi va hisobdan chiqarish.** "Tugadi" yonida "keyingi partiya HH:MM"; hisobdan chiqarish sabab bilan yoziladi va smenaning Z hisobotida chiqadi.
4. **Qozondan qancha chiqdi.** Qozondan nechta porsiya chiqqani (sotilgan + hisobdan chiqarilgan). Ochilishda yozilgan son taxmin: farq ham, foiz ham ko'rsatilmaydi.
5. **Kassa uchun (2-bosqich).** Kassir ekrani bootstrapdagi `daily_menu`, `next_batches`, `meal_sets` va katalogdagi `next_batch`/`set_parts`
   dan chizadi; hisobdan chiqarish `POST /owner/batches/{id}/write-off` (PIN sessiya bilan ishlaydi, Idempotency-Key bilan).
6. **Menejer PIN'i bilan hisobdan chiqarish (P6-19, egasi tavsiyani tanladi).** `batches.manage` menejer tasdig'i bilan
   beriladigan ruxsatlar qatorida (2.2): kassirda u yo'q bo'lsa, kassadagi "Hisobdan chiqarish" oynasi taom, miqdor va
   sababni oladi, server 403 `approval_required` deydi va kassa o'sha joyda menejer PIN oynasini ochadi; menejer PIN'ini
   teradi va chiqarish bir martalik token bilan yoziladi (kassirning smenasiga, Z hisobotida; jurnalda `approved_by`).
   Token bir marta, 60 soniya, faqat shu terminal va shu filial partiyasi uchun; qoldiqdan ko'p kabi rad etilgan
   chiqarish tokenni sarflamaydi. Panelda (terminalsiz) tasdiq yo'q: ruxsatning o'zi kerak.

## 16. Restoran va kafe: kurslar, six, og'irlik, stolga olib kelish (P6-21, P6-25)

Modullar `courses`, `skewer_buttons`, `weight_later`, `table_service` (2.15). Endpointlar: [API.md](API.md) "Kurslar,
og'irlik, stolga olib kelish". Modul faqat **yangi** oqimni yopadi: kursli buyurtma kursini, og'irlik kutayotgan qator
og'irligini modul o'chirilgandan keyin ham oxiriga yetkazadi; to'lov, chek, smena va qaytarish hech qachon to'xtamaydi.

1. **Kurslar (B5).** Qator kursi `course_no` (1–9; yo'q — oddiy qator). Oshxonadagi oxirgi kursdan keyingi kurs
   (`course_no` > oshxonaga chiqqan eng katta kurs, kamida 1) avtomatik `fire_mode = hold`: oddiy "Oshxonaga yuborish"
   (`now` qatorlar) uni erta chiqarmaydi. "N-kursni yuborish" — `POST /pos/orders/{uuid}/courses/{n}/send` (kassa va
   ofitsiant, ofitsiant qoidasi bilan): kursning ushlab turilgan qatorlari sexlarga chiqadi; kurs oshxonaga chiqqandan
   keyin unga qo'shilgan qator keyingi oddiy yuborish bilan ketadi. Buyurtmada `courses[]`: har kurs `held` / `sent` /
   `ready` / `served`. KDS chiptasida har POS qatorida `course_no`. Kursning oshxonaga chiqqan oxirgi taomi "tayyor"
   bo'lganda (`KitchenService` → `CourseTracker`) — `order.course_ready` (`course_no`, `item_ids`, `table_id`,
   `waiter_id`; pos-branch kanalida): ofitsiant telefoni `waiter_id` o'zi bo'lsa "2-kurs tayyor: 7-stol" deydi.
   Kursning hali pishayotgan oxirgi qatori o'chirilsa va qolgani tayyor bo'lsa ham shu hodisa bir marta keladi
   (`PosOrderService::void` → `PosCourses::lineVoided`); tayyor yoki berilgan qatorni o'chirish qayta e'lon qilmaydi.
   Kurslar modulisiz `course_no` — 403 `module_disabled`; internetsiz amalda kurs tashlab yuboriladi (sotuv rad etilmaydi).
2. **Six va dona tez miqdor (B4).** Mahsulot ma'lumoti (`PATCH /owner/products/{id}/pos-service`): `quick_multipliers`
   (×2…×10, masalan `[2, 3, 5, 10]`) va `wait_minutes` (mangal kutish vaqti, 0–240) — POS katalogida va KDS
   chiptasida (`wait_minutes`). Assorti — kompleks (`combo_meal`, P6-15, 15-bo'lim): bitta qator, tarkibi mangalga;
   kabobxona profilida `combo_meal` yoqilgan.
3. **Og'irlikni keyin kiritish (B3).** Mahsulotning `weight_mode` (`raw` — xom, tortib pishiriladi; `cooked` — pishgan)
   bo'lsa, kg/l taomi (qozon partiyasidan sotilmaydigan) qo'shilganda qator `weight_status = awaiting` bo'ladi
   (`awaiting_weight: true|false` bilan qatorda aniq aytish mumkin; dona yoki qozon taomida aniq so'rov — 422). Miqdor —
   taxmin (qoldiq shunga yechiladi). **Og'irlik kiritilmaguncha schyot tuzilmaydi va chop etilmaydi** (409
   `weight_pending`, qatorlar ro'yxati bilan); qator o'chirilsa schyot ochiladi. Og'irlik —
   `POST /pos/orders/{uuid}/items/{item}/weight` (`quantity`, 3 kasrgacha): narx qatorning o'z kg narxi bo'yicha qayta
   hisoblanadi, qoldiq farqi bilan to'g'rilanadi (yetmasa bori olinadi — taom tortilgan, sotuv to'xtamaydi), `weighed_by`
   va `weighed_at` yoziladi, audit `pos.item_weighed` (avval/keyin miqdor). Tortilgan qatorni qayta tortish —
   `orders.void_item` yoki menejer tasdig'i (mehmonga aytilgan narx o'zgaradi). Schyot va chekda haqiqiy kg:
   "Sazan (Mangal) 1.35 kg × 245 000". Tarozi ulanishi — keyin (11-bo'lim, PHASE6_PLAN). POS katalogida `weight_mode`
   faqat filialda `weight_later` moduli yoqiq bo'lsa keladi (o'chiq — `null`); internetsiz kassa ham qatorni faqat
   bootstrap modullarida `weight_later` bo'lsa "tortiladi" qiladi (eski katalog nusxasi qoidani aytsa ham).
4. **Stolga olib kelish (C7, kafe).** Kassa buyurtmasi (odatda `pos_takeaway`, kassada oldindan to'lanadi) stol
   tablichkasi raqami bilan: `table_label` (20 belgigacha, erkin matn — zal xaritasidagi stol emas) ochishda yoki
   `POST /pos/orders/{uuid}/table-label` bilan. Buyurtmada, ochiq buyurtmalar ro'yxatida va KDS chiptasida
   `table_label`: yetkazuvchi taomni shu raqamli stolga olib boradi. Xizmat haqi zona bo'yicha (ofitsiantli yoki
   o'z-o'ziga xizmat) — xizmat haqi qoidalari (P6-22) buyurtma turi bo'yicha. Tablichka qo'yilsa yoki olib tashlansa
   buyurtma summalari qayta hisoblanadi (`table_service` ↔ `takeaway` foizi).
5. **Internetsiz.** `order.open` / `order.round` qatorlari `course_no` va `awaiting_weight` ni olib keladi, `order.open` —
   `table_label`; yangi amallar `order.course_send` (`{order, course_no}`; yuboriladigani qolmagan bo'lsa — qo'llandi,
   hech narsa qilinmaydi) va `order.weight` (`{order, line, quantity}`; serverda shu orada tortilgan bo'lsa — rad,
   `line_weighed`). Kassa o'z ko'rinishida ham keyingi kursni ushlab turadi va og'irlik kutayotgan qator bilan schyot
   tuzmaydi (`weight_pending`).

## 17. Ish haqi qoidalari va ish vaqti (P6-23)

Egasining qarori (29.10.2026): ofitsiant va xodimlar ish haqi filial sozlamasidan, moslashuvchan. Kadrlar hisobi emas (tabel,
soliq, ijtimoiy to'lov yo'q) — faqat ofitsiant va xodim pul hisobi. Modul `staff_pay` (restoran profilida standart; Asosiy+,
`service_charge` tarif funksiyasi bilan). Kod: `backend/app/Domain/Pos/StaffPay`.

1. **Qoida.** Bitta xodimga (`user_id`) yoki rolga (menejer, kassir, ofitsiant, oshpaz, hostes, kuryer) beriladi; xodimning o'z
   qoidasi roldagidan ustun. Har o'zgarish — yangi versiya, `effective_from` (biznes kun) dan keyingi versiyagacha kuchda.
   Komponentlari bo'sh versiya — shu kundan ish haqi yo'q. Qoida bir yoki bir nechta qismdan iborat, qismlar qo'shiladi:
   - `shift_rate` — har ishlagan smena uchun summa;
   - `hourly_rate` — ish vaqti soatiga (daqiqasigacha);
   - `sales_percent` — o'z sotuvidan %;
   - `service_charge_percent` — o'z schyotlaridagi xizmat haqidan %;
   - `guarantee` — garant: har smena yoki butun davr uchun, foiz bilan "max(garant, %)" yoki "garant + %"; foiz sotuvdan yoki
     xizmat haqidan;
   - `event_rate` — xodim xizmat qilgan har tadbir (yopilgan bron, tanlangan turlar; tanlanmasa "Boshqa"dan tashqari hammasi);
   - `tips` — xodimning davrdagi choy puli (P6-22: shaxsiy choy puli va umumiy choy pulidan ulushi). Choy puli standart bo'yicha
     ish haqiga kirmaydi: faqat ega shu qismni qo'shsa.
2. **Davr.** Filial sozlamasi: kun, hafta (dushanba–yakshanba), yarim oy (1–15, 16–oxiri), oy — biznes kunlari, do'konning vaqt
   mintaqasida (Asia/Tashkent). Hisob-kitob davr bo'yicha tuziladi; filialning davrlari ustma-ust tushmaydi.
3. **Nima hisobga olinadi** (filial va biznes kun bo'yicha):
   - *Ishlagan smena* — shu biznes kunda xodim ishga kelganini belgilagan, kassa smenasini ochgan yoki unga to'langan schyot
     yozilgan kun.
   - *Ish vaqti* — yopilgan ish vaqtlari (pastda) va xodim ochgan kassa smenasining vaqti, ustma-ust qismi bir marta, har biri
     ko'pi bilan 24 soat.
   - *Sotuv* — xodimga yozilgan to'langan schyotlar: ofitsiantning, ofitsianti yo'q buyurtmada schyotni tuzgan xodimning;
     schyot to'langan smenaning biznes kuni (02:15 da to'langan schyot — oldingi kunniki). Sotuv = qatorlar − chegirma
     (xizmat haqi, xona puli, joy puli, choy puli kirmaydi). Davrdagi qaytarish qaytarilgan schyot kimga yozilgan bo'lsa,
     o'shandan, schyot nisbatida sotuvdan va xizmat haqidan ayriladi.
   - *Stol boshqa ofitsiantga o'tkazilsa* (P6-24; egasining qarori 30.10.2026, moslashuvchan): filial sozlamasi
     `sales_attribution`. `at_payment` (standart, choy puli kabi) — schyot to'langan paytdagi ofitsiantniki: to'lovlar
     schyotni qoplaganda buyurtmaning ofitsianti schyotga yoziladi (`order_bills.waiter_id`), o'tkazishdan oldin to'langan
     schyotlar birinchi ofitsiantda qoladi, keyingilari yangisiga. `current_waiter` — buyurtmaning hamma schyoti hisoblash
     paytidagi (oxirgi) ofitsiantga, o'tkazishdan oldin to'langanlari ham. Sozlama o'zgarsa qoralama keyingi hisoblashda
     yangisini oladi, yopilgan hisob-kitob o'zgarmaydi. Umumiy choy pulini bo'lishdagi "sotuv ulushi" qoidasi va X/Z ning
     `by_waiter` bo'limi (schyot va uning to'lovlari schyotning shu ofitsiantiga) ham shu sozlamaga amal qiladi.
   - *Tadbir* — filialning yopilgan broni, buyurtmasining ofitsianti shu xodim, bron boshlangan biznes kun.
   - *Avans* — davrda filial kassasidan xodimga berilgan `wage` chiqimi (`advance`, `daily_wage`): to'lanadigan summadan
     ayriladi. `bonus` — qo'shimcha, ayrilmaydi; hisob-kitob to'lovi (`payroll`) avans emas. `payroll` faqat hisob-kitob
     qatorini kassadan to'lash bilan yoziladi — qo'lda kassa chiqimida 422 `movement_category_reserved`; hech bir qatorga
     bog'lanmagan eski `payroll` chiqimi avans hisoblanadi.
   - *Kassadan berilgan choy puli* (`tips_paid`) — davrda filial kassasidan xodimga berilgan `wage` chiqimi, kategoriya
     `tips` ("Choy pulini berish"). Qoidasida `tips` qismi bor qatorda to'lanadigan summadan alohida ayriladi (choy puli
     hisoblanganga kirgan, bir marta to'lanadi); `tips` qismi yo'q qatorda ayrilmaydi (0): u mehmonning choy puli edi, ish haqi
     emas.
4. **Hisoblash.** Har biznes kunning qoidasi o'sha kun kuchdagi versiya; bir versiya ostidagi kunlar bir qism bo'ladi va har
   qismning komponentlari o'z kunlari bo'yicha hisoblanadi (davr ichida qoida o'zgarsa, eskisi o'zgarishgacha, yangisi
   undan keyin). Davr garantiyasi qism kunlari ulushida: garant × qism kunlari / davr kunlari; ishlagan smenalar soniga
   bog'liq emas, lekin xodim xodimlar ro'yxatida bo'lmagan kunlar (ketgandan keyin, qaytguncha) hisoblanmaydi: 30 kunlik davrning
   birinchi kunida ketganga garantning 1/30 i. Shu kunlarda tushgani (keyin to'langan schyot, qaytarish) foizga kiradi. Smena garantiyasi har ishlagan kun alohida taqqoslanadi. Har qism summasi bir marta so'mgacha
   yaxlitlanadi (0,5 yuqoriga); foiz aniq hisoblanib to'g'ridan-to'g'ri so'mgacha yaxlitlanadi, avval tiyingacha emas
   (10 089,90 × 5% = 504,495 → 504; smena garantiyasida har smenaning foizi shunday). To'lanadigan = hisoblangan − avans −
   kassadan berilgan choy puli + tuzatish.
   **Davr ichida rol o'zgarsa** (egasining qarori, 29.12.2026) har kun o'sha kungi rolning qoidasi bilan hisoblanadi
   (`staff_departures.changed_to`, `StoreWorker::stintsOn`, `RoleParts`); qator bitta, `detail` rol va kunlar bilan boshlanadi. O'zgargan
   kun daqiqasida bo'linadi: sotuv va xizmat haqi `paid_at`, soat ish vaqti, bron `starts_at` bo'yicha. Kunda bitta bo'ladigani bir marta,
   qoidasi uni to'laydigan rolga: smena (o'sha kuni ishlaganlaridan; teng huquqlida ko'proq daqiqa, keyin schyot, keyin yangi rol), davr
   garantiyasining kuni, choy puli, banket. Smenasi boshqa rolga o'tgan kunda smena garantiyasi faqat foizini beradi. Qaytarish — schyot
   sotilgan paytdagi rol qoidasidan. Ikki o'zgarish orasida bir soatdan kam turgan rol xato hisoblanadi va sanalmaydi. Choy puli faqat
   ayrim kunlar qoidasida bo'lsa, `tips_paid` = kassadan berilgani − ish haqiga kirmagan kunlarning choy puli (0 dan kam emas). Bu
   relizdan oldingi o'zgarishlar yozilmagan: davr hozirgi rol bo'yicha.
5. **Hisob-kitob holatlari.** `draft` (qoralama: istalgancha qayta hisoblanadi, qatorga sabab bilan tuzatish — jarima yoki
   mukofot — qayta hisoblashda saqlanadi) → `closed` (oxirgi marta hisoblanib muzlatiladi: qism va ko'rsatkichlar nusxasi
   saqlanadi, qoida keyin o'zgarsa ham yopilgan hisob o'zgarmaydi) → `paid` (pulli hamma qator to'langanda). Yopilgan
   hisob-kitob to'langan qatori yo'q ekan sabab bilan qayta ochiladi. Qoralama o'chiriladi.
   Ogohlantirishlar: qoidasiz ishlagan xodim (`no_rule`, hisoblanmaydi), yopilmagan ish vaqti (`open_sessions`, hisobga
   kirmaydi). Bitta odamga bitta qator: chiqarilib,
   qayta taklif qilingan xodimning yangi hisobi eskisi bilan birga sanaladi (`FormerStaff::returned`: shu do'konning xodimlari orasida, bir
   xil Telegram hisobi yoki ikkala hisobda SMS kod bilan tasdiqlangan raqam; ism va birov yozgan raqam dalil emas; o'chirilgan hisob
   tanilmaydi). Hech ishlamagan, sotmagan xodim (davr garantiyasi bo'lsa ham) qatorga chiqmaydi.
6. **To'lash.** Yopilgan qator bir marta to'lanadi: kassadan — filialning ochiq smenasida `wage` chiqimi (kategoriya
   `payroll`, xodim, izoh "Ish haqi 01.11–30.11.2026"), kassadagi naqddan ko'p bo'lmaydi, X/Z dagi `wages` qatoriga kiradi,
   P3-37 bo'yicha katta chiqim egaga xabar; yoki boshqa yo'l bilan (karta, o'tkazma) — faqat belgilanadi. `Idempotency-Key`
   majburiy. Chiqim mavjud kassa harakati orqali (ShiftService), alohida pul yo'li yo'q.
7. **Ish vaqti (minimal clock-in/out).** Rizqimda ish vaqti yo'q edi: PIN sessiyasi shu terminalga boshqa xodim kirishi bilan
   tugaydi va kim ishdaligini aytmaydi. Endi xodim o'z PIN sessiyasidan (kassa yoki ofitsiant terminali) "Ishga keldim" /
   "Ishdan ketdim" bosadi (`POST /pos/clock/in`, `/out`). Ish vaqti boshlangan biznes kunniki; bir xodimda bitta ochiq ish
   vaqti. Oldingi biznes kunda ochiq qolgani keyingi kelishda chetga olinadi (`abandoned`) va menejer oxirini kiritguncha
   hisobga kirmaydi; 24 soatdan uzuni ham. Xodim xodimlar ro'yxatidan chiqarilsa, uning shu kungi ochiq ish vaqti o'sha
   daqiqada tugaydi (oldingi biznes kundan qolgani chetga olinadi); u ochgan, keyin boshqasi yopgan kassa smenasi ham u
   ketgan vaqtgacha hisoblanadi (ish haqi soati va umumiy choy pulini bo'lishda). Menejer panelda ish vaqtini qo'shadi, tuzatadi, o'chiradi — sabab bilan, jurnalga
   (ko'pi bilan 24 soat, boshqasi bilan ustma-ust emas, kelajakda emas). Bootstrap'da `staff_pay {clock, session}`.
   Internetsiz belgilash (sinxronlash amali) hozircha yo'q.
8. **Ruxsatlar.** `staff_pay.view` (ega, menejer: qoidalar, ish vaqti, hisob-kitobni ko'rish) va `staff_pay.manage` (ega;
   boshqa rolga berish mumkin: qoidalar, davr, ish vaqtini tuzatish, hisob-kitob, to'lash). Kassadan to'lash `pos.cash_in_out`
   ni ham tekshiradi. Egasining tomoni PIN sessiyasidan ochilmaydi. Har o'zgarish auditda (`staff_pay.*`).

## 18. Xizmat haqi variantlari va choy puli (P6-22)

Egasining qarori (29.10.2026): choy puli va ofitsiant puli moslashuvchan, filial sozlamasidan. Modullar
`service_charge_rules` (kafe va restoran profilida standart) va `tips` (restoran); ikkalasi Asosiy+ (`service_charge` tarif
funksiyasi). Modul faqat sozlashni va yangi oqimni yopadi: to'lov, yopish, chek, smena, qaytarish hech qachon. Kod:
`backend/app/Domain/Pos/Billing/ServiceChargeRules.php`, `backend/app/Domain/Pos/Tips`.

### 18.1. Xizmat haqi variantlari (C1)

Mavjud xizmat haqi qatori (`service_fee_settings`: do'kon, filial yoki zal qatori, foiz va kanallar) ustiga
`service_charge_rules` (jsonb) va `service_charge_notice`:

1. **Buyurtma turi bo'yicha** (`by_order_type`): `hall` — zal, ofitsiant (`pos_hall`); `table_service` — kassada to'lab, stol
   raqami tablichkasi bilan (P6-25, `orders.table_label`); `takeaway` — boshqa kassa buyurtmasi. Turga foiz berilsa, shu tur
   uchun qatorning o'z foizi va kanallari o'rniga ishlaydi ("0" — olinmaydi); berilmagan tur qatorning o'zinikini oladi.
2. **Katta guruh qoidasi**: `large_group_min_guests` (2–500) va undan ko'p mehmonli zal yoki stolga olib kelish buyurtmasi
   `large_group_percent` oladi (butun buyurtmaga bitta foiz; boshqasiga qo'shilmaydi). Olib ketishga tegmaydi.
3. **Restoran kuveri** (`cover_amount`): zal va stolga olib kelishda har mehmon (kamida 1) uchun summa — joy narxi qatori
   o'rniga (alohida qator emas: chekdagi nomi do'konning fiskal `place_fee` nomi; schyot va buyurtmada `place_fee_kind: cover`).
4. **E'lon matni**: egasining o'z matni (300 belgigacha), bo'lmasa qoidalardan avtomatik ("Xizmat haqi: zalda 15%, stolga olib
   kelishda 12,5%. 8 va undan ko'p mehmonli stolga xizmat haqi 18%. Joy puli: 5 000 so'm har bir mehmon uchun."). Buyurtma
   `charges.service_charge_notice` da va schyotda (`service_charge_notice` — xizmat haqi yoki kuver bo'lsa) ko'rinadi.
   Avtomatik matn faqat `service_charge_rules` moduli yoqiq bo'lsa; modulsiz filialda (choyxona, osh markazi) faqat
   egasining o'z matni, bo'lmasa e'lon qatori yo'q (`null`, internetsiz bootstrap `fees[].service_charge_notice` ham).
5. **Stolovaya qulfi** (VM 75): profil stolovaya bo'lsa hamma foiz 0 — qoidalarda nima yozilgan bo'lsa ham; musbat foizli
   qoidani saqlash 422 `service_charge_locked`.
6. Hisob PosChargesCalculator da (P3-12 formulasi o'zgarmaydi): qoidalar qatorning nusxasini hal qiladi, summa
   DiningFeeCalculator::apply bilan (butun so'm, 0,5 yuqoriga). `charges.service_charge_rule`: `base`, `order_type`,
   `large_group`, `none`. Modul o'chsa qoidalar qo'llanmaydi (qatorning o'z foizi), saqlangani qoladi.

### 18.2. Choy puli (C2)

1. **Olish.** To'lovda: naqd, karta yoki QR to'lov turiga `tip_amount` (schyotdan tashqari, ustiga) yoki naqdda
   `tip_from_change` (qaytim yoki uning `tip_amount` qismi choy puliga qoladi). Naqdda berilgan pul to'lov + choy pulini
   qoplashi kerak; qaytim = berilgan − to'lov − choy puli. `tip_staff_id` — kassir tanlagan xodim (shaxsiy rejimda; bo'lmasa
   buyurtma ofitsianti). Buyurtma ofitsiantidan boshqa xodim faqat filialning choy puli rollaridan (`roles`, standart —
   ofitsiantlar; aks holda 422 `tip_staff_not_eligible`) va `tips.manage` yoki menejer tasdig'i bilan (`tip_approval_token`,
   bir marta; yo'q bo'lsa 403 `approval_required`, `permission: tips.manage`) — hammasi pul olinmasdan. Umumiy choy puli rejimida tanlov
   ahamiyatsiz. Kassa ilovasi bunday tanlovda menejer PIN'ini so'raydi; bootstrap `tips.roles` tanlovni cheklaydi. Har choy
   puli — `pos_tips` qatori (to'lov, schyot, smena, biznes kun, usul `cash|card|qr`, manba `tender|change`, rejim, xodim,
   tasdiqlagan menejer). Onlayn to'lovda modul yo'q bo'lsa 403 `module_disabled` (pul olinmasdan); internetsiz olingan
   choy puli sinxronlashda har doim yoziladi (pul olingan): internetsiz tasdiq yo'q, shuning uchun noma'lum, roli mos
   bo'lmagan yoki (to'lovni olgan xodimda `tips.manage` bo'lmasa) boshqa xodim tanlovi buyurtma ofitsiantiga o'tadi.
   Internetsiz to'lovda "buyurtma ofitsianti" — kassa pulni olganda ko'rgan ofitsiant (`bill.pay` ning `waiter_id`): schyot
   (sotuv, P6-23) va shaxsiy choy puli unga yoziladi, stol sinxronlashdan oldin boshqa ofitsiantga o'tgan bo'lsa ham; yo'q
   yoki filial xodimi bo'lmasa — hozirgi ofitsiant.
2. **Tushum emas.** Choy puli to'lov emas: fiskal chekda yo'q (chek = schyot jami), `sales`, `by_tender` va savdo
   hisobotlariga kirmaydi. **Mijoz bergan jami = chek jami + choy puli.** Qaytarish choy puliga hech qachon tegmaydi (menejer
   sabab bilan tuzatadi).
3. **X/Z.** `tips` bo'limi: soni, jami, usul bo'yicha, shaxsiy, umumiy, biriktirilmagan, xodim bo'yicha, tuzatishlar. Naqd
   choy puli kassada turadi: `cash.tips` (olingan holicha; tuzatish kassadagi naqdni o'zgartirmaydi) kutilgan naqdga
   qo'shiladi; xodimga berilgani — `wage` chiqimi, kategoriya `tips` (`cash.tip_payouts`, `cash.wages` ga kirmaydi).
   **Choy pulini berish:** `tips.manage` yoki menejer tasdig'i (token bir marta ishlatiladi va `pos.cash_in_out` o'rniga ham
   o'tadi); summa smenaning naqd choy pulidan shu smenadan berilganini ayirganidan oshmaydi (409 `tip_payout_exceeds_tips`,
   `available`) va xodimga smenaning biznes kunida naqd tegishlisidan oshmaydi (409 `tip_payout_exceeds_owed`, `owed`):
   filialdagi shu kungi shaxsiy naqd choy puli (tuzatishlar bilan) + shu kunning umumiy pulning **yopilgan** bo'linishidagi ulushi −
   shu kun filial kassalaridan unga berilgan choy puli. Umumiy puldan kassadan berilmagan ulush ish haqi hisob-kitobi bilan
   to'lanadi (17-bo'lim: berilgani u yerda ayriladi). Karta choy puli bank terminalida schyot bilan birga o'tadi: karta
   tranzaksiyasi = to'lov + choy puli (P6-16 solishtirish, `breakdown.tips`). Egaga Z xabarida "Choy puli" qatori.
4. **Sozlama** (`pos_tip_settings`, filialga bitta, egasi o'zgartiradi, audit `settings.tips_changed`): `mode` `personal` yoki
   `pool`; `pool_rule` — `equal` (ishlaganlarga teng), `hours` (ishlagan daqiqasiga), `sales` (xizmat qilgan buyurtmalarining
   to'langan schyotlari), `role_weights` (rol ulushi, 0,01–100, standart 1); `pool_period` — `day` (biznes kun) yoki `shift`;
   `roles` — umumiy puldan ulush oladigan rollar (ega emas; standart — ofitsiantlar). Har choy puli olingandagi rejimini saqlaydi.
5. **Umumiy pulni bo'lish** (`pos_tip_distributions` + qatorlar): davrdagi `pool` choy pullari (tuzatishlar bilan). Kimlar:
   sozlamadagi rollardan davrda ishlaganlar, keyin ishdan ketganlar ham, o'sha kungi roli bilan (`staff_departures`; o'sha kuni roli o'zgargan bo'lsa bitta ulush, `roles` dagi rollarda ishlagan daqiqalari bilan) — P6-23 ish vaqtlari (ochig'i hozirgacha), ular ochgan kassa smenalari, ikkalasi
   ham bo'lmasa xizmat qilgan buyurtmalari yoki olgan to'lovlarining birinchi va oxirgisi oralig'i (davrga qirqilib, ustma-ust
   qismi bir marta); yoki menejerning o'z ro'yxati (`participants`, ixtiyoriy daqiqalar bilan): faqat shu filial (yoki butun
   do'kon) xodimlari va roli sozlamadagi `roles` dan bo'lganlar (aks holda 422 `staff_not_found` / `staff_not_in_pool`);
   hisoblayotgan menejer o'zini ro'yxatga qo'sha olmaydi (403 `tips_pool_self`; egasi qo'sha oladi, menejer roli bo'linishda
   bo'lsa). Audit `pos.tips_distribution_computed` ro'yxat va har ulushni saqlaydi. **Davr majburiy:** `pool_period: day` —
   biznes kun bo'yicha (smena berilsa 422 `tips_pool_period_day`), `shift` — smena bo'yicha (smenasiz 422
   `tips_pool_period_shift`; panel kunning yopilgan smenalarini taklif qiladi). Bir sanada kunlik bo'linish va smena
   bo'linishlari birga bo'lmaydi (qaysi biri avval bo'lsa, ikkinchisi 409 `tips_pool_period_conflict`) — choy puli ikki
   marta sanalmaydi. Bir vaqtda ikki birinchi hisob: ikkinchisi 409 `tips_distribution_busy`. Hamma asos 0 bo'lsa — teng
   (saqlangan `rule: equal`). **Yaxlitlash (qoldiq qoidasi):** umumiy pulning butun so'mi nisbatda bo'linadi, har ulush pastga
   yaxlitlanadi; ortgan so'mlar (odamlar sonidan kam) bittadan eng katta qoldiqlarga (teng bo'lsa — kattaroq asos, keyin kichik
   xodim id) beriladi; so'mdan kichik tiyin qoldig'i eng katta ulushga. Qatorlar yig'indisi har doim umumiy pulga teng. Hisob
   saqlanadi, yopilguncha qayta hisoblanadi; yopilganda muzlaydi (umumiy pul hisoblangandan keyin o'zgargan bo'lsa yopish 409
   `tips_distribution_stale`; umumiy pul musbat, lekin uni oladigan xodim yo'q — 409 `tips_distribution_unassigned`), shu kun
   yoki smena choy pullari endi tuzatilmaydi.
6. **Tuzatish** (`tips.manage`; kassada — menejer PIN tasdig'i): choy puli endi `amount` bo'lib `mode`/`staff_id` ga
   boradi, sabab majburiy. Asl qator qoladi; tuzatish ishorali qator(lar) (`kind: correction`, `corrects_id`): summa farqi,
   yoki eski egadan − va yangisiga +. Shu sababli xodim va rejim bo'yicha yig'indilar doim aniq. Tuzatilgan jami 0 dan olingan
   summagacha (har usulda; ko'p bo'lsa 422 `tip_correction_too_high`): tuzatish xatoni to'g'irlaydi yoki choy pulini boshqaga
   o'tkazadi, pul o'ylab topmaydi; kassaning kutilgan naqdini o'zgartirmaydi. Tuzatish choy pulini qamrab olgan bo'linishlarni
   avval qulflaydi (bir vaqtdagi yopish kutadi va umumiy pul o'zgarganini ko'radi). Audit `pos.tip_corrected`.
7. **P6-23 bilan.** Ish haqining `tips` qismi shu daftarni o'qiydi (shaxsiy choy puli va **yopilgan** umumiy
   bo'linishlarining ulushlari, `PosTipsStaffTips`: ochiq bo'linish hali qayta hisoblanishi mumkin, shuning uchun ish haqi
   umumiy puldan ulushni bo'linish yopilgandan keyin ko'radi); choy puli ega qo'shmasa ish haqiga kirmaydi.
8. **Ruxsatlar.** `tips.manage` (menejer standart; ega): tuzatish, umumiy pulni bo'lish va yopish; o'qish — `reports.view`; sozlama —
   `settings.manage`. Kassada `GET /pos/tips`: `tips.manage`, `pos.close_shift` yoki `reports.view` bo'lmasa (ofitsiant) faqat
   o'ziniki va faqat o'z ulushi: `amount` va `original_amount` — ulushi, `staff` — o'zi, `holders` va `corrections` faqat
   o'ziniki (kim qilgani ko'rsatilmaydi), `recorded_by` yo'q.

## 19. Restoran va kafe: mehmon bo'yicha bo'lish, ofitsiantni almashtirish, hostes, stol broni (P6-24, P6-26)

Choyxona oqimi o'zgarmaydi: bu qismlar `guest_split`, `waiter_transfer`, `hostess` va `table_booking` modullari bilan
yoqiladi (restoran profilida standart yoqilgan, Asosiy tarif; choyxonada o'chiq). To'lov, yopish, chek, smena va qaytarish
modulga qaramaydi. Endpointlar: [API.md](API.md), "Hostes, ofitsiantni almashtirish va stol broni".

### 19.1. Mehmon bo'yicha bo'lish

- Buyurtma qatorida `seat_no` (1–500) — qator qaysi mehmonniki. Ofitsiant telefoni uni qator qo'shganda yoki keyin
  (`POST /pos/orders/{uuid}/items/{item}/seat`) qo'yadi; `null` — hech kimniki emas (umumiy: non, choy, salat).
- Schyot turi `by_guest`: **har mehmonga bitta schyot**, mehmon raqami kichigidan boshlab; schyotda `seat_no`,
  `guests_share: 1` ("kishi boshiga" = shu schyot). Mehmonning o'z qatorlari uning schyotiga to'liq tushadi.
- **Mehmonsiz qatorlar qoidasi:** schyoti bor hamma mehmonga **teng bo'linadi**: miqdor mingdan bir ulushda
  (`Allocation::equal`), qoldiq **birinchi mehmonning** schyotiga (3 mehmonga 1 dona non: 0,334 / 0,333 / 0,333); qatorning
  summasi va chegirmasi miqdor ulushiga mutanosib (tiyingacha aniq, `Allocation::proportional`).
- Xizmat haqi, xona puli va boshqa qatorlar (`charges`) va buyurtma chegirmasi har schyotning sof summasiga mutanosib
  taqsimlanadi (xuddi `items` turidagidek): schyotlar yig'indisi buyurtmaga **tiyingacha teng**.
- To'lov boshlangan schyotlar o'z holicha qoladi; qolganlari qayta tuziladi: to'langan mehmonning qatorlari qolmaydi, uning
  mehmonsiz qatordagi ulushi to'langan hisoblanadi, qolgan mehmonlar qolganini teng bo'ladi. Qolgan qatorlarda mehmon
  raqami yo'q bo'lsa — 422 `no_seat_lines`.
- Bo'lish `pos.take_payment` talab qiladi (ofitsiant bo'lolmaydi); `by_guest` — 403 `module_disabled` (modul o'chiq).

### 19.2. Ofitsiantni almashtirish

- `POST /pos/orders/{uuid}/transfer`: ochiq stol boshqa ofitsiantga o'tadi. `orders.transfer` (ega, menejer) **yoki**
  menejerning shu ruxsat uchun bir martalik PIN tasdig'i (kassir yoki ofitsiant so'rasa; 403 `approval_required`). Ofitsiant
  qoidasi so'ralmaydi: qaror menejerniki. `orders.transfer` yolg'iz o'zi yetadi (`orders.manage` shart emas: ega bu
  ruxsatni masalan hostesga bersa, u stolni o'tkaza oladi).
- Yangi ofitsiant — shu filialning faol (`blocked_at` yo'q) `waiter` roli; boshqasi 404 `waiter_not_found`, o'zi — 422
  `same_waiter`. Audit `pos.order_transferred` (kimdan, kimga, sabab, tasdiqlagan menejer).
- Eski va yangi ofitsiantga xabar: `order.transferred` hodisasi `pos-branch.{id}` va ikkala `user.{id}` kanaliga ketadi
  (ilova `from_waiter_id`/`to_waiter_id` bo'yicha "stol 5 boshqa ofitsiantga o'tkazildi" / "stol 5 sizga berildi" deydi);
  zal `order.items_changed` (`waiter_changed`) bilan qayta o'qiladi.
- **Keyingi daromad yangi ofitsiantga:** buyurtmaning ofitsianti `orders.waiter_id`; choy puli (shaxsiy rejim) va ish haqi
  uchun sotuv shundan o'qiydi, shuning uchun o'tkazishdan keyingi to'lov yangi ofitsiantga yoziladi. Allaqachon to'langan
  schyotlarning yozuvlari o'zgarmaydi (kim kimga o'tkazgani audit jurnalida). Schyot to'langan paytdagi ofitsiant
  `order_bills.waiter_id` da saqlanadi; ish haqi sotuvi uni filial sozlamasi `sales_attribution` bo'yicha o'qiydi (17.3).

### 19.3. Hostes

- `hostess` roli (`UserRole::HOSTESS`, "Hostes"): terminalda PIN bilan kiradi; standart ruxsatlari `orders.view`,
  `tables.manage`, `menu.view`, `bookings.manage`, `hostess.manage`. To'lov, buyurtma ochish va chegirma yo'q; ega
  "Ruxsatlar" sahifasida o'zgartira oladi.
- **Bo'nakni hostes olmaydi:** bo'nak — to'lov. `POST /pos/bookings/{uuid}/deposits` `pos.take_payment` yoki menejerning
  shu ruxsat uchun PIN tasdig'ini (`approval_token`) so'raydi (403 `approval_required`). Naqd bo'nak kassaga tushadi: u
  faqat shu filialda smenasi ochiq terminalda olinadi (smenaning X/Z hisobotida naqd bo'nak), aks holda 409
  `deposit_needs_shift` ("Bo'nakni kassada oling"); karta va QR bo'nak avvalgidek yoziladi. Hostes ekrani bo'nak
  yetmasa "Zaklad kassada olinadi" deydi va pul olish tugmasi yo'q.
- **Kutish ro'yxati** (`pos_waitlist_entries`): mehmon ismi, telefon (+998…), necha kishi, aytilgan kutish (daqiqa), izoh,
  holat (`waiting` → `seated` | `canceled` | `no_show`). Yozuv filialning biznes kuniga tegishli (Asia/Tashkent). Navbat
  tartibi — yozilgan vaqt bo'yicha (`position`). Joylashtirish ixtiyoriy ravishda buyurtmani ham ochadi. Hostes mehmon
  raqamini ko'radi (qo'ng'iroq qiladi); egaga ko'rinishda va audit jurnalida raqam yashirilgan (`+99890*****67`).
- **Stol holati:** `dining_tables.service_state` = `cleaning` ("tozalanmoqda"). Zal xaritasida `status` o'zgarmaydi,
  alohida `service_state` kaliti bor; belgi stolda ochiq buyurtma yo'q va belgidan keyin buyurtma ochilmagan bo'lsagina
  ko'rinadi. Joylashtirishga va buyurtma ochishga hech qachon to'sqinlik qilmaydi.

### 19.4. Stol broni

Bron daftari o'sha (P3-17): xona, tapchan va stol bir xil `bookings`. Filialning qoidalari `branch_booking_rules`da
(ega: `GET/PUT /owner/branches/{id}/booking-rules`, modul `table_booking`); qator yo'q yoki modul o'chiq — qoidalar yo'q va
choyxona avvalgidek (tugash vaqtisiz bron 5 soat, oldindan vaqt cheklovi yo'q).

| Qoida | Standart | Ma'nosi |
|---|---|---|
| `table_slot_minutes` | 120 | tugash vaqtisiz stol broni ushlab turadigan muddat (30–480) |
| `room_slot_minutes`, `tapchan_slot_minutes` | `null` | `null` — filialning `booking_slot_minutes` i (5 soat) |
| `*_min_advance_minutes` (stol, xona, tapchan) | 0 | bron boshlanishigacha eng kamida shuncha vaqt (0–1440); choyxonada xona uchun 180 = "kamida 3 soat". Bir necha joyli bronda eng qattiq qoida. Buzilsa 422 `booking_too_soon` (`data.earliest_at`). Ega yoki menejer `skip_lead_time: true` bilan "yo'lda kelayotgan" mehmonni yozadi |
| `max_advance_days` | `null` | eng ko'pi bilan necha kun oldin (1–365); 422 `booking_too_far` |
| `deposit_mode`, `deposit_amount`, `deposit_from_guests` | `off`, 0, 1 | bo'nak: yo'q / bron uchun bir xil / har mehmon uchun; faqat **stol** broniga, rejalashtirilgan mehmon `deposit_from_guests` dan kam bo'lmasa. Pul — mavjud bron bo'nagi (`bookings/{uuid}/deposits`) va bo'nak cheki |
| `deposit_required_to_confirm` | `false` | `true`: bron "so'rov"da qoladi, bo'nak yetguncha tasdiqlab bo'lmaydi (409 `deposit_required`, `data.deposit_missing`); bo'nak qismlab olinsa yetgan paytda o'zi tasdiqlanadi |

Bron tafsiloti (`GET /pos/bookings/{uuid}`) `deposit_required` va `deposit_missing` ni qaytaradi. Bootstrap `booking_rules`
(modul yo'q — `null`) kassa va hostes ekraniga muddatni oldindan to'ldirishga yetarli.

### 19.5. Ma'lumotlar

`order_bills.seat_no`, `dining_tables.service_state/_at/_by`, `pos_waitlist_entries`, `branch_booking_rules` (migratsiyalar
`2026_11_12_4001xx`–`4004xx`). Ruxsatlar: `orders.transfer` (ega, menejer; kassir/ofitsiant PIN tasdig'i bilan),
`hostess.manage` (ega, menejer, hostes). Menejer PIN tasdig'i bilan beriladigan ruxsatlar ro'yxatiga `orders.transfer`
qo'shildi.

## KDS v2: universal sexlar, vaqt maqsadi, yig'ish ekrani (P6-33)

Fast food oqimi: kassa → sexlar (grill, fritur, ichimlik) → yig'ish → "tayyor" raqam. API — [API.md](API.md), "KDS v2".

- **Sex turlari:** `grill`, `fryer`, `drinks`, `barista`, `expo` choyxonaning `osh`, `mangal`, `salad_bar`, `tea` va `kitchen`,
  `other` turlariga qo'shildi. Format shabloni: fast food — Grill, Fritur, Ichimliklar, Yig'ish; qahvaxona — Barista.
  Yig'ish (`expo`) sexi taom pishirmaydi: unga taom biriktirilmaydi.
- **Vaqt maqsadi** (modul `kds_expo`): sexning standart vaqti (soniya) va taomning o'z vaqti (sexnikidan ustun, do'kon bo'yicha).
  KDS chiptasi har qatorda `target_seconds` va `late` ni beradi: "kechikdi" = hozir − oshxonaga kelgan vaqt > maqsad (tayyor
  qatorda — tayyor bo'lgan vaqt). Maqsadsiz qator kechikmaydi. Expo sexining maqsadi — yig'ish vaqti.
- **Yig'ish ekrani** (modul `kds_expo` va faol `expo` sexi): mijoz yoki kuryer kutadigan buyurtma (olib ketish, yetkazish,
  onlayn olib ketish, stolsiz zal buyurtmasi) oxirgi sex tayyor bo'lganda ekspoda kutadi; ekspo ekrani qaysi sex tayyorligini
  ko'rsatadi. Ekspo "yig'ildi" bosganda buyurtma `ready` (onlayn mijozga xabar), raqam `ready` — raqamlar ekrani va mijoz
  ekraniga chiqadi. Qator qaytarilsa yoki yig'ilgandan keyin yangi qator tayyor bo'lsa yig'ish bekor bo'ladi. Expo'siz yoki
  modulsiz — avvalgidek: hamma sex tayyor → `ready`. Kassirning "Tayyor" tugmasi doim ishlaydi; to'lov, schyot va yopish hech
  qachon yig'ishni kutmaydi (avval to'langan kassa buyurtmasi ham: raqami yig'ilgandan keyin chaqiriladi).
- **Qaysi buyurtma yig'iladi** (egasi qarori 03.11.2026, filial sozlamasi `expo_scope`, `branches.pos_settings`): `all` —
  **har bir buyurtma**, bitta sexli ham (standart); `multi_station` — faqat ikki va undan ko'p sexda tayyorlangani (bitta sexli
  oxirgi bump bilan `ready`, avvalgi qoida). Panel: "POS sozlamalari → Sexlar → Yig'ish ekrani"; API —
  `PUT /owner/kds/expo-scope` (`settings.manage`, auditda `kds.expo_scope_changed`). `multi_station` ga o'tilganda yig'ishni
  kutayotgan bitta sexli buyurtma darhol `ready` (qolib ketmaydi). Sozlama POS sozlamalari va format o'zgarishida saqlanadi.
- **Tayyorlash vaqti hisoboti** (modul `kds`): sex, taom va soat bo'yicha soni, mediana, 90-persentil, maqsaddan oshganlar soni
  va ulushi; buyurtma bo'yicha (birinchi taom kelgandan yig'ilguncha yoki oxirgi taom tayyor bo'lguncha — "90% buyurtma 9
  daqiqada" ko'rsatkichi) va yig'ish vaqti. Haqiqiy vaqtlardan: `sent_at` (onlayn — qabul qilingan), `ready_at`, `assembled_at`.
  Biznes kunlari Toshkent vaqti bilan, filial kun boshidan; ko'pi bilan 31 kun. Hamkor panelida "Tayyorlash vaqti" sahifasi.
- **Ma'lumotlar:** `kitchen_stations.target_seconds`, `products.kds_target_seconds`, `orders.assembled_at`, `orders.assembled_by`
  (migratsiya `2026_11_14_200100`). Real-time: `kitchen.order_assembled` (`{order, assembled, assembled_at, queue_number}`).
- **KDS ilovasi (pos/apps/kds, 3-bosqich B):** yangi sex turlari o'z ikonkasi va nomi bilan; har qatorda maqsadga nisbatan taymer
  (maqsadning 80 foizidan sariq, o'tgach qizil "Kechikdi +m:ss", chipta ham shu rangda; server `late` bayrog'i darhol qizil);
  yig'ish (`expo`) sexi tanlansa **Yig'ish** bo'limi: `assembly` li buyurtma kartochkasi (har sexning taomlari va tayyorligi,
  yig'ish vaqti yig'ish sexi maqsadiga qarab) va **Yig'ildi** tugmasi (`POST /staff/orders/{uuid}/assembled`), `kitchen.order_assembled`
  bilan jonli yangilanadi; kombo qismlari "Kombo: Lavash kombo ×2" sarlavhasi ostida; barista/ichimlik sexlari ixcham doskada.
  Mijoz ekrani o'zgarmadi: yig'ilgan raqam `queue.ready` bilan "Tayyor"ga tushadi, oldindan buyurtma yuborilguncha taxtada yo'q.

Fast food e2e (P6-39) topgani: Telegram buyurtmasining qatorlari ham sex ekranida (chiptada `station_id`), keyinroq vaqtga
olingan buyurtma oshxona vaqtidan sanaladi (qabul qilingandan emas: darhol "kechikdi" bo'lmaydi), daqiqalik ishdan oldin
berilgan buyurtma raqami taxtaga qaytmaydi. API — [API.md](API.md), "P6-39 tuzatishlari".

3-to'lqin tekshiruvi tuzatishlari (KDS): (1) KDS soati keyinroq vaqtga olingan buyurtmada ham to'g'ri: ilova server soatini
chiptadagi `waiting_seconds` dan **serverning o'zi sanaydigan boshlanish** bo'yicha topadi (`KitchenTicket.waitingStart`: qabul
yoki, `pickup.kitchen_fire_at` kechroq bo'lsa, oshxona vaqti), shuning uchun qabul qilinganidan soatlar o'tib oshxonaga tushgan
buyurtma qator taymerini, "O'CHIRILDI" yangiligini va bekor qilish muddatini buzmaydi. Oshxonaga hali tushmagan (`pickup.waiting`)
buyurtmadan soat ofseti olinmaydi (u HTTP `Date` sarlavhasiga yoki boshqa chiptaga tayanadi). Server javobi o'zgarmadi
(`pickup` allaqachon chiptada). (2) Yorliq matnidagi boshqaruv belgilari (mijoz ismi, izoh: CR, LF, ESC, TAB) TSPL buyrug'ini
kirita olmaydi: `tsplAscii`/`TsplBuilder.text` ularni bo'shliqqa almashtiradi, `LabelWriter` matnni bir qatorga keltiradi
(`PRINT 1,500` kabi qator chiqmaydi); `POST /user/profile` ham ismdagi boshqaruv belgilarini bo'shliqqa almashtiradi.
(3) Taomning vaqt maqsadi do'kon bo'yicha, shuning uchun `PUT /owner/kds/targets/products` ni bitta filialga bog'langan
foydalanuvchi o'zgartira olmaydi (403 `store_wide_only`); egasi va butun do'kon menejeri uchun avvalgidek.

## Qadoq, 24/7 va olib ketish vaqti (P6-34)

Uch modul (format profili, 2.15): `packaging` (fast food, qahvaxona, dark kitchen, lag'monxona, somsaxona, tamaddixona),
`scheduled_pickup` (fast food, qahvaxona) va `round_the_clock` (hech bir profilda standart emas, ega yoqadi). Hammasi
Start tarifida. Hech biri to'lov, schyot, chek, smena yoki qaytarishni to'smaydi.

**Qadoq (B8).** Filialning qoidalari (`branch_packaging_rules`, panel: "POS sozlamalari → Qadoq qoidalari"): har qoida —
bitta idish o'z nomi, narxi, MXIK va qadoq kodi bilan (MXIK bo'sh bo'lsa — do'kon fiskal sozlamasidagi `packaging` kodi).
- `basis = order` — buyurtmaga `quantity` dona (har olib ketishga bitta paket); `basis = item` — bitta kategoriya yoki bitta
  taomning har porsiyasiga `quantity` dona (dona qator miqdori yuqoriga yaxlitlanadi: 1,5 porsiya — 2 idish; kg/l qator — 1).
- **Kombo** (egasi qarori 03.11.2026): kombo qatori o'zi bitta taom (kombo mahsuloti va kategoriyasi: "kombo qutisi" qoidasi
  uni sanaydi) va **har tarkibi ham o'z taomi** — kombo ichidagi ichimlik "stakan" qoidasida sanaladi. Tarkib porsiyasi =
  bitta komboda nechta dona (`combo_parts[].quantity`) × kombo qatori soni (tortiladigan tarkib — 1). Tarkib kombo qatorining
  nusxasidan (`combo_parts[].product_id`) o'qiladi, oshxona qatorlari sanalmaydi — hech narsa ikki marta sanalmaydi. Masalan
  2 × Lavash kombo (Pepsi bilan) + 1 Pepsi = 3 stakan. Kassada, Telegram buyurtmasida, internetsiz (`OfflinePackaging`,
  kassa savatidagi taxminiy qadoq ham) bir xil.
- Buyurtma turlari (`order_types`): `takeaway` (kassada olib ketish), `pickup` va `delivery` (Telegram, Mini App, mobil).
  Zal buyurtmasi va stolga olib boriladigan kassa buyurtmasi (`table_label`) hech qachon qadoq olmaydi.
- Qadoq — buyurtmaning qatori: `orders.packaging_amount` (jami) va `orders.packaging_lines` (qoida, nom, MXIK, soni, narx,
  summa, olib tashlangani). Chegirmadan keyin qo'shiladi va chegirma olmaydi:
  `jami = max(0, taomlar − chegirma) + xizmat haqi + joy narxi + xona puli + minimal summa farqi + qadoq`.
- Schyot va chekda har qadoq alohida qator o'z MXIK'i bilan; bo'lingan schyot qadoq ulushini oladi (qatorlar bo'yicha
  proporsional, qoldiq tiyin eng katta kasrga — `Allocation`), chek yig'indisi har doim schyot summasiga teng.
- Mijoz o'z paketini olib kelsa, kassir qatorni sabab bilan olib tashlaydi (`POST /pos/orders/{uuid}/packaging/{rule}/remove`,
  orders.manage, auditda `pos.packaging_removed`); qaytarish — `.../restore`. Schyot chop etilgandan keyin (schyot qulfi,
  2.9) olib tashlash — chop etilgandan keyingi chegirma kabi: `orders.discount` yoki menejer tasdig'i (403 `approval_required`,
  kassa PIN oynasini ochib qayta yuboradi), egaga xabar ("✂️ ... olib tashlandi"); ofitsiant faqat o'z buyurtmasida (11).
  Schyoti to'lanayotgan buyurtmada rad etiladi (409 `paid_bill_affected`).
- Buyurtmaning biror schyoti to'lana boshlagach qadoq qatorlari schyotdagidek qoladi: qayta hisoblashda qator o'sishi mumkin
  (taom qo'shildi, qoida qimmatladi), kamaymaydi va yo'qolmaydi (taom o'chirildi, qoida arzonladi yoki o'chirildi) — to'langan
  schyot har qatorning ulushini olib bo'lgan. Shunda to'lanmagan schyotdagi taomni o'chirish ishlaydi (idishi buyurtmada
  qoladi; olib tashlash uchun to'langan schyotni qaytaring).
- Telegram buyurtmasida qadoq CreateOrderAction'da (pickup — `pickup`, yetkazish — `delivery` qoidalari), buyurtma kartasida
  va onlayn to'lov chekida alohida qatorlar.
- Internetsiz: bootstrap `takeaway.packaging` qoidalari bilan kassa narxni serverdek hisoblaydi (`pos_data`
  `OfflinePackaging`); qator taom va kategoriyasini o'zi bilan olib yuradi.
- Modul o'chirilsa, yangi buyurtmalar qadoqsiz; qadoqli ochiq buyurtma o'z qatorlarini (saqlanganidek) saqlaydi.

**24/7 (`round_the_clock`).** Qoida hamma filial uchun bir — biznes kun (2.3); 24/7 uni ochiq qiladi:
- biznes kun filialning `business_day_starts_at` (standart 05:00, filial sozlamasida) dan keyingisigacha: 23:59, 00:00 va
  04:59 — oldingi kun, 05:00 — yangi kun;
- **smena va Z** smena ochilgan biznes kunga tegishli (20:00 da ochilib ertalab 08:00 da yopilgan smena — kechagi kun);
- **buyurtma raqami** biznes kun bo'yicha (qaror: smena bo'yicha emas): har biznes kun boshida 1 dan, smena o'rtasida ham;
  talon bir biznes kunda takrorlanmaydi (`orders.queue_number` filial va kun bo'yicha yagona). Kassa eski kun blokidagi raqamni
  taklif qilsa, server yangi kun blokidan beradi; kassa `takeaway.business_day.next_starts_at` da bloklarni yangilaydi;
- hisobot biznes kun bo'yicha: `GET /owner/branches/{id}/business-days` (buyurtmalar, tushum, qadoq, yarim tundan keyingi
  buyurtmalar, o'sha kunda ochilgan smenalar va Z raqami);
- 24/7 yoqilgan filialda olib ketish vaqti ish vaqtiga qaramaydi.

**Olib ketish vaqti (`scheduled_pickup`).** Kassadagi olib ketish (`POST /pos/orders` da `pickup_at` yoki
`PUT /pos/orders/{uuid}/pickup-time`) yoki Telegram olib ketish buyurtmasi (`POST /orders` da `pickup_at`):
- vaqt kamida `pickup_min_lead_minutes` (20) keyin (422 `pickup_too_soon`), ko'pi bilan `pickup_max_days_ahead` biznes kun
  ichida (0 — faqat bugun; 422 `pickup_too_far`), do'kon ish vaqtida (`open_time`–`close_time`; teng yoki yo'q bo'lsa yoki 24/7
  — har vaqt; 422 `pickup_closed`). Onlayn buyurtmada filialning o'z ish vaqti bo'lsa, o'sha (H2-F; kassada avvalgidek). Vaqtlar ro'yxati — `pickup_slot_minutes` qadamida (`GET /pos/pickup-slots`, Mini App
  `GET /stores/{store}/branches/{branch}/pickup-slots`);
- oshxona buyurtmani `kitchen_fire_at = pickup_at − tayyorlash vaqti` da oladi (taomlarning eng katta `wait_minutes`, kamida
  filialning `pickup_prep_minutes` 15). Ungacha kassa buyurtmasining qatorlari ushlab turiladi (`fire_mode = hold`, `due_at`
  yo'q: "Oshxonaga yuborish" ularni jo'natmaydi), onlayn buyurtma KDS va raqam taxtasida ko'rinmaydi;
- har daqiqa `pos:fire-scheduled-pickups`: vaqti kelgan buyurtmalarning qatorlari sexlarga ketadi, raqam `preparing`
  (taxtada ko'rinadi), `order.items_changed` (`sent`), auditda `pos.pickup_fired`; `kitchen_fired_at` qachonligini aytadi.
  Avval to'langan (yopilgan) buyurtma ham shu payt oshxonaga chiqadi;
- vaqtni oshxonaga chiqqunicha o'zgartirish yoki olib tashlash mumkin (olib tashlansa — darhol oshxonaga); keyin 409
  `already_in_kitchen`; ofitsiant faqat o'z buyurtmasida (11). Kombo tarkibining oshxona qatorlari ham ushlab turiladi.
  Internetsiz vaqt tanlanmaydi (buyurtma "hozir" bo'ladi);
- kutayotgan buyurtmaga yangi tur qo'shilsa jadval qayta hisoblanadi: sekinroq taom oshxona vaqtini oldinga suradi, vaqti
  o'tib ketgan bo'lsa buyurtma darhol oshxonaga chiqadi;
- **raqam va biznes kun**: keyingi biznes kunga (kun boshi, 05:00 dan keyin) olingan buyurtma o'sha kunga tegishli —
  `business_date` va navbat raqami o'sha kunniki (kassa buyurtmasi — o'sha kunning kassa bloki, onlayn — filial bloki),
  raqam taxtasida o'sha kuni chiqadi, biznes kun hisobotida o'sha kunda; to'lovi uni olgan smenada qoladi. Shu sabab bir
  biznes kunda bir raqam ikki marta berilmaydi (o'sha kunning bloklari bu raqamdan yuqorida kesiladi). Vaqt boshqa biznes
  kunga o'zgartirilsa (yoki olib tashlansa — bugunga) buyurtma o'sha kunning keyingi raqamini oladi (talonni qayta chop
  eting). Internetsiz raqamlash qoidalari o'zgarmagan (internetsiz vaqt tanlanmaydi);
- Mini App vaqtlari (`GET /stores/{store}/branches/{branch}/pickup-slots`) bir necha so'rov bilan hisoblanadi, filial
  bo'yicha shu daqiqaga keshlanadi (sozlama keyingi daqiqadan ko'rinadi), manzil bo'yicha daqiqasiga 30 ta; savdo qilmaydigan
  (faol bo'lmagan: moliyaviy blok, to'lov kerak, to'xtatilgan) do'kon — 404. Tayyorlash vaqti hisobotida (`PrepTimeReport`)
  bir necha kun oldin berilgan onlayn buyurtma oshxona vaqti tushgan kunda hisoblanadi;
- onlayn buyurtmaning olinadigan va oshxona vaqti qabul qilishdan oldin ham panel, Mini App, hamkor ilovasi va Telegram
  kartasida ko'rinadi (`pickup`); qabul qilingach kutish va RIZQIM'dagi kechikish oshxona vaqtidan sanaladi.

## Kombo (P6-31)

Modul `combo`. Qoidalar, jadvallar va endpointlar: [MENU.md](MENU.md) §13, [API.md](API.md) "Kombo". Qisqasi:

1. **Kombo — bitta narxli qator.** Narx = kombo mahsuloti + tanlov farqlari (+ qo'shilgan modifikatorlar); `unit_price` +
   `modifiers_total`, shuning uchun schyot, bo'lish, chegirma va xizmat haqi o'zgarishsiz ishlaydi. Server tanlovni POS va
   Telegram'da bir xil tekshiradi (majburiy slot — standart tanlov, min/max, eskirgan tanlov 422 `combo_option_unavailable`).
2. **Oshxona — tarkib bo'yicha.** Har tarkib nol narxli oshxona qatori (`combo_parent_id`) bo'lib o'z sexiga boradi va KDS'da
   kombo nomi bilan "tayyor" qilinadi; kombo qatori hamma tarkibi tayyor bo'lganda tayyor. Bu qatorlar boshqa hamma joydan
   yashirin (global scope). Kombo bir butun o'chiriladi va qaytariladi.
3. **Chek.** Mijoz chekida bitta qator va tagida tarkib narxsiz; fiskal chekda bitta qator kombo MXIK'i bilan (`single`) yoki
   sozlamada `split` — tarkib bo'yicha, ulushlar yig'indisi = kombo narxi (eng katta qoldiq, tiyinda).
4. **Yopilish.** Majburiy slotida sotiladigan tanlov qolmasa kombo stop-listga tushadi; sotilmaydigan tanlov ko'rsatilmaydi.
5. **Internetsiz.** Kassa komboni o'zi narxlaydi (`PosComboPricing`, server bilan bir xil) va `combo` + `combo_delta` bilan
   navbatga qo'yadi; server tanlovni saqlaydi, farqni o'zi hisoblaydi (`offline_price_mismatch`). Egasi komboni tahrirlasa
   o'zgarmagan slot va tanlovlar `uuid` ini saqlaydi; olib tashlangani yumshoq o'chiriladi — internetsiz sotuvi baribir
   sinxronlanadi, keyin o'chirilgan kombo ham (tanlovlar bilan kelsa); narx serverning hozirgi qoidasi bilan. Boshqa kombo
   tanlovi rad etiladi. Kombo o'zgarishi `menu_version` ni siljitadi (MENU.md §13).
6. **Kassir ekrani (stage B).** Kombo tugmasi slot oynasini ochadi: majburiy slotlarda standart tanlov belgilangan, slotda
   bitta bosish tanlovni almashtiradi, farq tugmada (+5 000), sotilmaydigan tanlov ko'rsatilmaydi; standart kombo — 2 bosish
   (kombo, "Qo'shish"). Savat qatorida tarkib narxsiz; qatorni bosish tanlovni va sonini o'zgartiradi. Kassa tanlovni doim
   aniq yuboradi (har slot uchun `combo[]`). Mijoz chekida kombo qatori ostida `combo_parts[].label` narxsiz (qog'ozda tire
   "—" oddiy "-" bilan: bitta belgi uchun chek rasm rejimiga o'tmaydi); fiskal qator nomi bo'yicha schyot qatoriga bog'lanadi,
   `split` rejimining tarkib qatorlariga hech narsa qo'shilmaydi. Sex markasida tarkib "- ..." qatorlari bilan.

### Kassada fast food (P6 3-to'lqin, stage B)

- **Tez qo'shimchalar** (`display_mode`): `size` — menyu tugmasida hajmlar (0,3 / 0,5 / 0,7), bitta bosish taomni shu hajm
  bilan qo'shadi; savat qatorida hajm va `inline` variantlar ("Muzsiz") tugmalari, bitta bosishda. Standart variantlar
  oldindan belgilanadi (oynada ham); tez guruh standart bilan to'lsa oyna ochilmaydi; buyurtma variantlarni doim aniq yuboradi.
- **Stiker va paket yorlig'i** (`labels`): avval to'lov kassasida to'lovdan keyin, zal/buyurtma ekranida oshxonaga
  yuborilganda, Telegram olib ketish buyurtmasi qabul qilinganda: `labels.appliesTo(kategoriya)` × `stickersFor(soni)`
  stakan stikeri (kombo ichidagi ichimlik ham, kombo nomi `[Lavash kombo]` bilan), olib ketishda `bag_label` bo'lsa paket
  yorlig'i (mahsulotlar soni — kombo tarkibi donada, olib ketish vaqti). Printer — bootstrapdagi birinchi `purpose: label`
  printeri; uning tili maqsaddan (`label` → TSPL, boshqasi ESC/POS; serverda alohida maydon yo'q). Navbatga qo'yiladi (qayta
  urinish bilan), chiqmasa "Stiker chop etilmadi" banneri — to'lovni hech qachon to'smaydi. "Stikerlar" tugmasi (to'langan
  ekranda) ko'rinish va qayta chop etish; printer sozlamalarida "Sinov" yorliq printeriga namuna stiker chiqaradi.
- **Qadoq**: savatda filial qoidalari bo'yicha taxminiy qadoq qatori (`OfflinePackaging`), "Olib tashlash" (sabab oynasi) —
  savatda eslab qolinadi va buyurtma ochilishi bilan serverda olib tashlanadi; ochilgan buyurtmada "Olib tashlash" va
  "Qaytarish" (yangi schyot tuziladi). Buyurtma ekranining jami panelida ham. Internetsiz — qatorlar ko'rinadi, tugmalar
  o'chiq: "Internet yo'q: qadoqni olib tashlab bo'lmaydi."
- **Olib ketish vaqti**: olib ketishda (stol raqamisiz, aloqa borida) "Vaqtga" — `GET /pos/pickup-slots` vaqtlari, bitta
  bosishda; savatda — `POST /pos/orders` `pickup_at` bilan, ochilgandan keyin (oshxonaga chiqqunicha) — `PUT .../pickup-time`,
  "Hozir" vaqtni olib tashlaydi. Talonda "Olib ketish: 13:30" (teskari rangda). "Navbat" bo'limida "Vaqtga" ro'yxati (eng
  yaqini birinchi; kassa ro'yxati qatorida `pickup`, Telegram kartasida ham).
- **24/7 navbat**: `takeaway.business_day.next_starts_at` o'tgach kassa keyingi raqamdan oldin yangi kun bloklarini oladi
  (`POST /pos/queue/blocks`), talon raqami yangi kunda 1 dan; internetsiz — eski blokdan, server yangi kun raqamini beradi.
- **Z hisobot**: `sales.packaging` — "Shu jumladan qadoq" (X ekranida ham).

## Ilova xatolari hisoboti (ANALYTICS_PLAN 4.7, 8-qadam)

Kassa, ofitsiant, KDS va mijoz ekrani o'z xatolarini **o'z serverimizga** yuboradi (`POST /api/v1/pos/client-errors`,
qurilma tokeni, [API.md](API.md) "Ilova xatolari"); yangi kutubxona yo'q. Kod: `pos_data/lib/src/errors/`
(`ClientErrorReporter`, `ClientErrorQueue`, tozalash), Flutter ulanishi `pos_ui` dagi `PosErrorCapture`
(`FlutterError.onError`, `PlatformDispatcher.instance.onError`, `runZonedGuarded`), har ilovaning `main()` i uni chaqiradi.
Ushlangan xato konsolga ham chiqadi (`FlutterError.presentError`). Disk navbati `main()` boshida (mijoz hali yo'q paytda)
ochiladi, `capture.attach(client)` esa `RizqimClient` qurilgan zahoti, qolgan `await` lardan oldin chaqiriladi — shuning
uchun ishga tushish xatolari (`SyncStore.open`, xavfsiz saqlash) ham navbatga tushadi va yuboriladi. Ilova papkasi
ochilmasa, yuboruvchi baribir ishlaydi (navbat faqat xotirada). Kassaning ikkinchi ekran dvigateli (`customerScreenMain`)
ham o'raladi, lekin mijozi yo'q: xatolar faqat konsolga chiqadi va xotirada qoladi, yuborilmaydi.

- **Nima yuboriladi**: `app` (`pos_cashier`, `pos_waiter`, `pos_kds`, `pos_display`), xato turi, qisqa matn (500 belgi),
  stek (kesilgan), `release` (ilova versiyasi), `platform` (OS nomi) va kichik `context` (`screen`, `online`).
- **Nima hech qachon yuborilmaydi**: mijoz ismi, telefon, manzil, chek mazmuni, tokenlar, `?...`/`#...` li URL; server
  javobi va `DioException`/`PosException` matni (faqat tur, status va sabab kodi). `context` faqat ruxsat etilgan tekis kalitlardan (`screen`, `online`, ...); `platform` — `android`, `ios`, `windows`, `linux`, `macos`, `sunmi`, `unknown`; `release` faqat versiya ko'rinishida. Matn mahalliy ham tozalanadi (URL,
  e-mail, `Bearer`, 7+ raqamli son, uzun tokenlar; stekdagi `package:`/`dart:` manzillari o'zgarmaydi, `file:` yo'li
  olib tashlanadi) va faylga yozilishidan oldin; kalit nomi shaxsiy bo'lgan
  (`phone`, `name`, `address`, `token`, ...) `context` qiymatlari tashlanadi.
- **Navbat**: qurilma papkasidagi `client_errors.json`, ko'pi bilan 50 ta (eng eskisi o'chadi; reja va API.md
  bilan bir xil), bitta yozuv 8 KB gacha, bir xil xato (barmoq izi) 60 soniyada bir marta. Diskka yozish jamlanadi (~500 ms da bitta yozuv). Paketga
  belgilangan (`Idempotency-Key` li) yozuvlar hech qachon siqib chiqarilmaydi: avval eng eski belgilanmaganlari o'chadi,
  shuning uchun qayta urinish aynan shu tanani yuboradi.
- **Yuborish**: fonda, 30 soniyada bir marta; faqat qurilma ulangan (paired) va aloqa bor bo'lsa; 10 tagacha paket,
  har paketga o'z `Idempotency-Key` (qayta urinishda shu kalit). `429`, `5xx` va tarmoq xatosida kechikish
  30 s dan 15 daqiqagacha ikki baravar o'sadi; `2xx` paketni o'chiradi; boshqa `4xx` paketni jimgina tashlaydi.
- **Savdo yo'liga tegmaydi**: hech qaysi UI yoki to'lov kodi uni kutmaydi (`await` yo'q), u hech qachon xato tashlamaydi
  va o'z xatolarini yubormaydi.
- **O'chirish**: ilovani `--dart-define=CLIENT_ERRORS=off` bilan yig'ish (hech narsa navbatga olinmaydi va yuborilmaydi);
  serverda `CLIENT_ERRORS_ENABLED=0` (endpoint `202` qaytaradi, hech narsa saqlamaydi).
