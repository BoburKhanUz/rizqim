# H to'lqini: egaga hisobotlar — loyiha

Holat: loyiha (kod yozilmagan). Asos: `docs/LAUNCH_PLAN.md` H qatori, egasi qarorlari 10.12.2026 va 20.12.2026
(`INVENTORY_ANALYSIS.md` 5-bo'lim C varianti, 7-bo'lim 1-qator). Yo'llar `backend/` ichidan, boshqasi aniq yozilgan.

Hajm uch qism: (1) har kecha Telegramga kunlik hisobot; (2) hamkor panelida soatlik savdo va eng gavjum soat;
(3) buxgalterga Excel eksporti (sotuv taom va MXIK bo'yicha, kassadan chiqimlar, qozon hosili).

## 1. Nima bor, nima yo'q

| Mavjud | Qayerda | H uchun |
|---|---|---|
| Smena X/Z hisoboti: tushum, to'lov turi, ofitsiant, chegirma, o'chirilgan taom, qaytarish, kassa | `app/Domain/Pos/Shifts/ShiftReport.php:57-250`; yopilganda `pos_shifts.summary` da muzlatiladi | **Pul raqamlarining yagona manbai.** Kunlik hisobot shu natijalarni qo'shadi, qayta hisoblamaydi |
| Smena yopilganda egaga qisqa Z xabari | `Shifts/ShiftOwnerSummary.php:33,59-85,90` | Matn uslubi (oddiy matn, `so'm`), qabul qiluvchini tanlash qoidasi qayta ishlatiladi; xabar o'zi qoladi |
| Biznes kun (filial `business_day_starts_at`, standart 05:00) | `Shifts/BusinessDay.php:17`, `pos_shifts.business_date`, `orders.business_date` (`OrderStamp.php:34-39`) | Kun chegarasi shu |
| Panel savdo hisoboti va CSV (buyurtmalar, davr, taomlar) | `app/Services/Order/SalesReportService.php:56,103,139,185,200`; `routes/api_management.php:19-22`; `ReportController` | Onlayn buyurtmalar qismi va CSV yozish naqshi (BOM, formula himoyasi `:259-264`) |
| Yig'indilar: `ordersBetween`, `topProductRows`, `series` | `app/Services/Order/OwnerAnalyticsService.php:126,232,307` | `topProductRows` boshqa buyurtmalar to'plami bilan qayta ishlatiladi |
| Biznes kunlar hisoboti (24/7 filial) | `app/Domain/Pos/Takeaway/RoundTheClock.php:97` | Faqat `round_the_clock` moduli; buyurtma `total_price` asosida — pul manbai emas |
| Qozon hosili | `app/Domain/Pos/Menu/BatchYieldReport.php:39` (93 kungacha), `/owner/batch-yield` | Eksportning bir varag'i, o'zgarishsiz |
| Kassadan chiqimlar | `cash_movements` (`type` purchase/cash_out/wage, `category`: bazaar, meat, bread, supplies, other — `Shifts/CashMovementType.php:44`) | Eksportning bir varag'i |
| MXIK | `products.mxik_code`, `package_code`, `vat_rate` (`app/Models/Product.php:23-25`); sotilgandagi nusxa faqat `fiscal_receipts.lines` da (`Domain/Fiscal/FiscalSnapshot.php:22`) | Eksport ustuni |
| Haqiqiy Excel (xlsx) | `openspout/openspout ^4.32` o'rnatilgan; `Domain/Pos/Brands/ChannelRevenueExport.php`, `Vouchers/VoucherExport.php` | **Yangi kutubxona kerak emas** |
| Telegram navbati, qayta urinish | `app/Jobs/SendTelegramRequest.php:27,42,85-110`, `Services/Telegram/TelegramMessenger.php:29,44,63` | Yuborish |
| Alohida `reports` navbati va ishchisi | `config/orders.php:39-45`, `docker-compose.yml:299` (`queue-reports`), `Jobs/SendOrderReport.php:32` | Hisobot ishlari shu navbatda |
| Do'kon chati | `stores.telegram_admin_chat_id` (bitta, do'kon bo'yicha); bog'lash `Services/Telegram/TelegramMessageHandler.php:136-165` | Qabul qiluvchi |
| Ruxsat `reports.view` | ega va menejer (`app/Services/Auth/RolePermissions.php:22-26`); kassirda yo'q | Soatlik savdo va eksport |
| Panel "Hisobotlar" ekrani | `partner/web/src/components/reports/` (`ReportsView.tsx`, `RevenueChart.tsx` — kutubxonasiz ustunlar, `ExportButton.tsx`, `PeriodPicker.tsx`) | Yangi bo'limlar shu yerga |

**Yo'q (yangi):** do'kon bo'yicha yuborish vaqti va sozlamalari; rejalashtiruvchi va "ikki marta yuborilmaydi" yozuvi;
kun bo'yicha yig'uvchi; soat bo'yicha kesim; MXIK ustuni, chiqimlar va hosilni bitta faylga yig'ish.

**Topilgan nomuvofiqliklar (muhim):**
1. Panelning bugungi "tushum"i va smena hisoboti **ikki xil ta'rif**: panel — buyurtma yaratilgan kalendar kun va
   `delivered` holati (`SalesReportService.php:12-16`, `basis: created_at`); smena — to'lovlar `shift_id` bo'yicha. Ular
   mos kelmaydi (tunda yopilgan xona, qaytarish, chegirma). Qabul sharti "kassa smena hisobotiga mos" — demak H smena asosida.
2. Eski "Telegramga CSV" (`OrderReportService.php:28-31,130-134`) mijoz **ismi va telefonini** yozadi va foydalanuvchida
   Telegram bo'lmasa do'kon guruhiga yuboradi; davr `updated_at` bo'yicha; izohda "XLSX" deyilgan, aslida CSV (`:211`);
   kategoriya topilmasa "cola/suv → Drinks, aks holda Burgers" (`:166-172`). Kunlik hisobot uni **ishlatmaydi**; B bosqichda tuzatiladi.
3. Internetsiz olingan to'lov smena yopilgandan keyin kelsa `shift_id = NULL` bilan yoziladi
   (`Domain/Pos/Sync/PosSyncApplier.php:1253-1258`) — hech bir Z ga kirmaydi. 3-bo'limda alohida qator.
4. `PlanFeature::MULTI_BRANCH_REPORTS` bor (`app/Enums/PlanFeature.php:28`), lekin kodda hech narsa unga bog'lanmagan.

## 2. Bitta hisob: `DayReport`

Yangi `App\Domain\Pos\Reports\DayReport` (parallel hisobot mexanizmi emas, **`ShiftReport` natijalarini qo'shuvchi**):

```
DayReport::build(Store $store, list<Branch> $branches, string $businessDate): array
```

- **Kassa qismi.** Har filial uchun `pos_shifts` dan `business_date = D` smenalar (indeks `(branch_id, business_date)`).
  Yopiq smena — muzlatilgan `summary` (bitta satr o'qish); ochiq smena — `ShiftReport::build()` (X). Qo'shiladi:
  `sales.{bills, received, refunded, net, bills_total, discount, service_charge, ...}`, `by_tender`, `by_waiter`
  (`waiter_id` bo'yicha), `discounts` (jumladan `offline`), `voids`, `refunds`, `cash.{purchases, cash_out, wages}`,
  `batch_writeoffs`. Naqd pul hisobi (`cash.drawer`) — yig'indi emas: bitta kassada smenadan smenaga o'tgan pul bir marta sanaladi
  (`DrawerLedger::ofDay`). Eski Z da yo'q kalitlar nol deb olinadi (`ShiftReport.php:186,189` izohlari).
  Natija: **kun tushumi = shu kun Z hisobotlari yig'indisi, ta'rif bo'yicha** (test buni tiyingacha tekshiradi).
- **Cheklar va o'rtacha chek:** `bills` yig'indisi va `bills_total ÷ bills` (tiyinda butun bo'lish, `ShiftReport.php:173-175` kabi).
  Xabarda "chek" deyiladi, "buyurtma" emas — Z bilan bir xil sanaladi.
- **Kassa/kassir bo'yicha:** har smena bitta satr (kassa nomi, ochgan xodim, tushum); ofitsiantlar — `by_waiter`.
- **Onlayn qism (kassadan o'tmagan pul).** POS bo'lmagan kanal, `delivered`, biznes kun oralig'ida yaratilgan va
  **smenaga tushgan to'lovi yo'q** buyurtmalar (`OwnerAnalyticsService::ordersBetween` naqshi, indeks
  `(store_id, created_at, id)`); kassada to'langan yetkazish buyurtmasi ikki marta sanalmaydi. Alohida qator, umumiy jami alohida.
- **Smenadan tashqari to'lovlar** (1-bo'lim, 3-band): D kunning buyurtmalari (`orders (branch_id, business_date, …)`)
  → `payments` (`payments_order_id_index`) `shift_id IS NULL AND device_id IS NOT NULL`. Alohida qator: "Smenaga
  tushmagan to'lovlar: 2 ta, 180 000 so'm (menejer tekshirsin)". Tushumga qo'shilmaydi — Z bilan tenglik saqlanadi.
- **Eng ko'p sotilganlar:** `topProductRows()` ga boshqa to'plam beriladi: shu smenalarda to'langan schyotlarning
  buyurtmalari (`order_bills (shift_id, status)`) + onlayn qism. Tekshirilsin: `topProductRows` `voided_at` bo'yicha
  filtrlamaydi (`deleted_at` bo'yicha) va `delivered` talab qiladi — POS yopilgan buyurtma holati va o'chirilgan qator testda aniqlanadi.
- **Solishtirish:** `DayReport::totals()` D−1 va D−7 uchun (hammasi yopiq smena — arzon). Foiz tiyinda butun sonlarda;
  oldingi qiymat nol bo'lsa "—". Solishtirish har doim **qayta hisoblangan** raqam bilan, yuborilgan nusxa bilan emas.
- **Kun chegarasi:** filial biznes kuni, vaqt mintaqasi `StoreTimezone::of()` (standart Asia/Tashkent); oraliq mahalliy
  kun boshidan UTC ga o'girilib solishtiriladi (`BatchYieldReport.php:44-47` dagi tuzatilgan naqsh). Pul — `Money`, tashqariga o'nlik satr; float yo'q.

Uch iste'molchi bitta massivni o'qiydi: Telegram matni (`DayReportText`), panel `GET /owner/reports/day`, va test
(`DayReport` ↔ `ShiftReport`). Soatlik kesim ham shu smenalar to'plamidan (5-bo'lim), shuning uchun yig'indisi mos.

**Kech kelgan savdolar.** Hisobot yuborilgach ochiq smenaga internetsiz savdo kelsa yoki smena keyin yopilsa, kun
raqami o'zgaradi. Qoida: yuborilganda `owner_report_runs.totals` ga `net`, `bills` va smenalar holati yoziladi. Ertasi
biznes kun boshlanganidan 1 soat keyin bir marta qayta hisoblanadi; `net` farq qilsa **bitta** qisqa "Tuzatish" xabari:
"18.12 hisoboti yuborilgandan keyin 3 ta chek qo'shildi: tushum 4 250 000 → 4 395 000 so'm". Undan keyingi
o'zgarishlar xabar bermaydi (panelda ko'rinadi). Yuborilganda smena ochiq bo'lsa matnda "Smena hali ochiq — raqamlar yakuniy emas".

## 3. Rejalashtirish va yuborish

**Jadvallar** (ikkalasida `store_id NOT NULL`, `BelongsToStore`):
- `owner_report_settings` — `store_id` (unique), `enabled` (standart true), `send_time` (standart `23:30`), `recipients`
  (`store_chat` | `owners`), `branch_ids` jsonb (null = hammasi), `per_branch` bool, `next_due_at` (UTC, indeks),
  `last_error`, `updated_by`. Pul yo'q — `TenantRls::TABLES` ga kirmaydi, sababi `TenantRlsInventoryTest` ga yoziladi.
- `owner_report_runs` — `store_id`, `business_date`, `status` (`pending|sent|failed|unknown|skipped_empty|skipped_no_chat|
  skipped_paused|missed`), `due_at`, `sent_at`, `totals` jsonb, `corrected_at`, `error`; **unique `(store_id, business_date)`**.
  Pul nusxasi bor — `TenantRls::TABLES` ga qo'shiladi (`app/Support/Tenancy/TenantRls.php:41-46`), siyosat `tenant`.

**Qaysi kun.** `D = (yuborish lahzasi − 12 soat)` ning mahalliy kalendar sanasi. 23:30 → bugun; 01:00 → kecha;
06:00 → kecha. Filial kun boshiga bog'liq emas; panelda vaqt 20:00–11:00 oralig'idan, yarim soatlik qadam bilan tanlanadi.

**Rejalashtiruvchi.** `routes/console.php` ga `reports:dispatch-daily`, har daqiqa, `withoutOverlapping(5)`:
1. `enabled AND next_due_at <= now()` satrlarni 500 tadan oladi;
2. har do'kon uchun bitta tranzaksiyada: `owner_report_runs` ga `insertOrIgnore` (noyob kalit — **ikki marta yuborilmaydi**),
   satr qo'shilgan bo'lsa `SendOwnerDailyReport(runId)` ni `reports` navbatiga kechikish bilan qo'yadi, `next_due_at` ni ertangi kunga suradi;
3. `reports:ensure-settings` (soatda bir, bitta `INSERT … SELECT`) sozlamasi yo'q faol do'konlarga standart satr ochadi —
   kassa yo'liga (smena ochish, sotuv) hech narsa qo'shilmaydi.

**O'tkazib yuborilgan ishga tushish.** Rejalashtiruvchi to'xtab tursa `next_due_at` o'tmishda qoladi va keyingi daqiqada
olinadi; D sarlavhada aniq yoziladi. 2 kundan eski kunlar yuborilmaydi (`missed`), keyingisiga o'tiladi.

**Yuk (minglab do'kon bir daqiqada).** Hisob dispatch paytida emas, **ishchi yuborayotganda** quriladi. Kechikish =
navbatdagi o'rni ÷ `config('reports.daily.rate_per_second', 5)` — ommaviy e'lon bilan bir xil tezlik (`config/admin.php:63-66`;
Telegram bot uchun ~30 xabar/soniya, buyurtma xabarlari shu limitni bo'lishadi). 3 000 do'kon ≈ 10 daqiqa. Bitta do'kon:
1 filial, 2 smena ≈ 30–50 o'qish so'rovi (yopiq smena — bitta satr). Faqat o'qish, qulf yo'q, hammasi mavjud indekslarda:
`pos_shifts (branch_id, business_date)`, `payments (shift_id, provider)`, `order_bills (shift_id, status)`,
`pos_refunds (shift_id, method)`, `cash_movements (shift_id, type)`. **Yangi indeks kerak emas.**

**Ish:** `SendOwnerDailyReport extends SendTelegramRequest` (`SendOrderReport` naqshi): `send()` ichida `DayReport` quriladi
va matn yuboriladi; `record()` natijani `owner_report_runs` ga yozadi. Telegram qabul qilmagan (429, tarmoq) — qayta
urinadi (5 marta, `SendTelegramRequest.php:27,42`). Natija noma'lum (vaqt tugadi) — `unknown`, **qayta yuborilmaydi**; panelda
"Qayta yuborish" tugmasi. Har so'rovga `statement_timeout` 10 s.

| Holat | Xulq |
|---|---|
| Ko'p filial | Bitta umumiy xabar: jami va har filial bir qatordan. `per_branch` yoqilsa — tanlangan har filialga alohida xabar, ketma-ket (`sendMessagesInOrder`) |
| Shu kuni savdo yo'q | Kecha savdo bo'lgan bo'lsa bitta qator: "Bugun savdo bo'lmadi". Ketma-ket bo'sh kunlar — jim (`skipped_empty`) |
| Do'kon faol emas (`StoreStatus` ≠ `active`) yoki obuna `locked`/`cancelled` | Yuborilmaydi (`skipped_paused`). `past_due` va sinov davrida yuboriladi. Kassa ishlashiga ta'siri yo'q |
| Chat bog'lanmagan | `store_chat` → Telegrami bor egalarga shaxsiy (`ShiftOwnerSummary.php:72-76` qoidasi); ular ham yo'q — `skipped_no_chat`, panelda ogohlantirish |
| Bot bloklangan, guruh o'chirilgan | Telegram rad etadi, qayta urinilmaydi: `failed`, `last_error`; panel: "Telegram guruhi uzilgan — qayta bog'lang". Avtomatik o'chirilmaydi |

## 4. Kim oladi, sozlash, maxfiylik

- **Standart:** yoqilgan, 23:30, Z xabari boradigan joyga (do'kon chati, bo'lmasa egalar). Tanlov: `owners` — faqat
  egalarning shaxsiy chati (do'kon guruhida xodimlar bo'lsa tushumni ko'rmasligi uchun).
- **API:** `GET/PUT /owner/reports/daily-settings` (`settings.manage`, `not-staff-session`; o'chirish obuna qulfida ham
  ishlaydi — `billing.unlocked` qo'yilmaydi); `POST /owner/reports/daily-settings/test` — oxirgi biznes kun hisobotini
  hozir yuboradi (`throttle`), run yozuviga tegmaydi. Menejer filialga bog'langan bo'lsa sozlamani ko'rmaydi.
- **Audit:** har o'zgarish `AuditLogger::record('reports.daily_settings.updated', before, after)`; "Qayta yuborish" va sinov ham yoziladi.
- **Shaxsiy ma'lumot:** xabarda mijoz ismi, telefoni, nasiya egasi, qaytarish sababi matni **yo'q**. Xodimlar ismi
  bor (kassir, ofitsiant) — Z xabarida ham bor. Fayl biriktirilmaydi (keyingi band).

**Xabar.** Oddiy matn, `parse_mode` yo'q (taom yoki ism ichidagi `*`, `_` Markdownni buzadi; `ShiftOwnerSummary` ham
shunday). Chegara 4096; matn 3 500 belgidan oshsa ro'yxatlar qisqaradi: avval ofitsiantlar (5 ta), keyin taomlar (5 ta),
keyin filial qatorlari "va yana N ta". Nol qatorlar chiqmaydi. Namuna:

```
Kunlik hisobot — 19.12.2026, shanba
Osh markazi "Chorsu" (2 filial)
Tushum: 14 380 000 so'm
  kechagiga nisbatan +8%, o'tgan shanbaga −3%
Cheklar: 212 ta, o'rtacha chek 67 800 so'm

Naqd 8 950 000 · Karta 4 210 000 · QR 1 020 000 · Nasiya 200 000
Onlayn (RIZQIM): 9 ta buyurtma, 640 000 so'm
Jami (kassa + onlayn): 15 020 000 so'm
Qaytarish: 1 ta, 85 000
Chegirma: 14 ta, 312 000 (internetsiz: 2 ta, 40 000)
O'chirilgan taomlar: 6 ta, 174 000
Kassadan chiqim: 1 960 000 (bozorlik 1 500 000, ish haqi 460 000)

Eng ko'p sotilgan:
  1. To'y oshi — 318 porsiya, 9 540 000
  2. Achchiq-chuchuk — 140 ta, 1 120 000
Filiallar: Chorsu 9 100 000 (131 chek) · Yunusobod 5 280 000 (81 chek)
Xodimlar:
  Dilnoza (kassa 1): 9 100 000
  Jasur (ofitsiant): 3 420 000, xizmat haqi 342 000

Smena hali ochiq: Yunusobod, kassa 2 — raqamlar yakuniy emas.
```

**Fayl biriktirish:** tavsiya — **yo'q**: buxgalterga davr bo'yicha fayl kerak va u panelda (6-bo'lim). Oylik faylni
Telegramga avtomatik yuborish — buxgalter namunasi kelgach alohida qaror.

## 5. Soatlik savdo (hamkor paneli)

- **Hisob:** tanlangan filial(lar) va biznes kunlar smenalari → `payments.shift_id IN (…)`, `status IN (paid, refunded)`
  (`ShiftReport.php:62-64` bilan bir xil filtr), soat = `coalesce(offline_paid_at, paid_at)` do'kon vaqt mintaqasida
  (internetsiz to'lov haqiqiy vaqtida ko'rinadi). Plyus onlayn qism yaratilgan soati bo'yicha, alohida ustun.
  **Soatlar yig'indisi = `sales.received`** (test). Qaytarishlar soatdan ayirilmaydi, jami qatorda alohida.
- **Narxi:** 93 kun × 3 kassa × ~300 to'lov ≈ 84 000 satr, `(shift_id, provider)` indeksi bo'yicha bitta guruhlangan
  so'rov. **Jamlanma jadval kerak emas**, jonli so'rov + 60 s kesh (`OwnerAnalyticsService::CACHE_SECONDS` kabi). Davr chegarasi 93 kun.
- **API:** `GET /owner/reports/hourly?from&to&branch_id` →
  `{period: {from, to, days, timezone, basis: "paid_at"}, branch_id, hours: [{hour: 0..23, payments, bills, revenue, online_orders, online_revenue, average_per_day}], peak: {hour, revenue, payments} | null, totals: {received, refunded, bills}}`.
  Soatlar biznes kun tartibida (05, 06, … 04). `GET /owner/reports/day?date&branch_id` → `DayReport` massivi.
- **Ruxsat:** `reports.view` (ega, menejer; filialga bog'langan menejer faqat o'z filiali — `ReportController::scope`);
  kassir va ofitsiant ko'rmaydi; `not-staff-session` (kassa PIN sessiyasidan emas); `throttle:api`.
- **Ekran:** `ReportsView` ga "Soatlik" bo'limi: 24 ustun (`RevenueChart` naqshi — kutubxonasiz, jadval ko'rinishi bilan),
  eng gavjum soat ajratilgan va yozuv bilan ("Eng gavjum: 13:00–14:00, o'rtacha 1 240 000 so'm"), bitta kun yoki davr
  (davrda — kunlik o'rtacha), filial tanlovi. "Kunlik" bo'limi: `DayReport` kartasi va Telegram sozlamalari.

## 6. C: buxgalterga Excel

**Format:** bitta **xlsx** ish kitobi, `openspout` bilan (`ChannelRevenueExport` naqshi: matn — string katak, summa — son;
vaqtinchalik faylga yozib oqim bilan beriladi). CSV ko'p varaqni ko'tarmaydi; mavjud uchta CSV o'z joyida qoladi.
`GET /owner/reports/accounting-export?from&to&branch_id`, `reports.view`, `throttle:report-csv`, 93 kungacha, audit
`reports.accounting_exported`. Fayl: `rizqim_buxgalteriya_YYYYMMDD_YYYYMMDD.xlsx`. Kun — biznes kun, asos — smenalar (2-bo'lim).

| Varaq | Ustunlar | Manba |
|---|---|---|
| Kunlar | Sana, Filial, Cheklar, Tushum, Naqd, Karta, QR, Nasiya, Avansdan, Sertifikatdan, Qaytarish, Chegirma, Xizmat haqi, Onlayn tushum | `DayReport` |
| Sotuv (taom va MXIK) | Filial, Taom, Variant, MXIK kodi, Qadoq kodi, Birlik, Miqdor, Summa, QQS stavkasi; ostida: Taomlar jami, Chegirmalar, Xizmat haqi, Xona puli, Qadoq, Jami (= `bills_total`) | To'langan schyot qatorlari (`order_bill_items` → `order_items`, o'chirilmagan), `products` |
| Chiqimlar | Sana, Vaqt, Filial, Z №, Turi, Kategoriya, Summa, Izoh, Kim kiritdi, Kim tasdiqladi, Kimga (ish haqi); ostida kategoriya bo'yicha jami | `cash_movements` (smenalar bo'yicha) |
| Qozon hosili | Sana, Filial, Taom, Birlik, Sotildi, Hisobdan chiqarildi, Qoldi (faqat ochiq qozon) | `BatchYieldReport::build()` |
| Hisobdan chiqarish | Sana, Filial, Taom, Miqdor, Sabab, Kim | `BatchYieldReport` `write_offs` |
| Ma'lumot | Do'kon, STIR, davr, yaratilgan vaqt, "kun = biznes kun", cheklovlar | — |

Hosil varaqlari faqat `batches` moduli yoqilgan filialda; yo'q bo'lsa varaq chiqmaydi.

**Cheklovlar (faylning "Ma'lumot" varag'ida ham yoziladi):**
- MXIK, qadoq kodi, QQS stavkasi — **buyurtma vaqtidagi** qiymat (T1 to'lqini: `order_items.mxik_code`, `package_code`, `vat_rate`, qator yaratilganda yoziladi); chekdagi kod to'lov paytida olinadi, oraliqda o'zgartirilgan bo'lsa farq qilishi mumkin. Kodsiz sotilgan taomda `mxik_code = ''` (kodsiz ko'rsatiladi, taomning keyingi kodi olinmaydi); `NULL` — nusxa joriy etilishidan oldingi eski qator, u taomning bugungi qiymatini oladi. Nusxa bor qatorda (`mxik_code` NULL emas) qadoq kodi va QQS ham nusxadan. Fiskal chek bu ustunlarni o'qimaydi.
- Chegirma schyot darajasida, taom qatoriga taqsimlanmagan — shuning uchun jami blokida alohida.
- Chiqimlar faqat **kassadan naqd** chiqqani, miqdorsiz (summa va izoh); kartadan yoki o'tkazma bilan xarid tizimda yo'q.
- **Noma'lum:** 1C import formati, QQS kesimi, har chek ro'yxati kerakmi — pilot buxgalteridan namuna fayl kerak.

## 7. Tarif

Tavsiya: **hamma tarifda, modulsiz.** Kunlik hisobot va soatlik savdo — asosiy foyda, raqobatchilarda eng arzon tarifda
bor; eksport bo'yicha egasi qarori bor (tannarx va ombor hamma tarifda). `PosModule` qo'shilmaydi, `pos.module`
middleware qo'yilmaydi. Kassasi yo'q (faqat market) do'kon ham oladi — faqat onlayn qism bilan.
`MULTI_BRANCH_REPORTS` ga hozir tegilmaydi (egaga savol 4).

## 8. Qat'iy qoida: kassa sekinlashmaydi

- Sotuv, to'lov, yopish, chek, smena, qaytarish yo'llariga **bitta ham qator qo'shilmaydi**: tinglovchi yo'q, trigger
  yo'q, kassa jadvallariga ustun yo'q. Hisobot faqat o'qiydi, alohida `queue-reports` ishchisida (php-fpm va asosiy navbatdan tashqarida).
- O'lchov: `POST /pos/orders` p95 ≈ 152 ms, to'lov p95 ≈ 239 ms, yopish p95 ≈ 69 ms (`docs/scale/RESULTS_M4.md:61-66`).
  Qabul: 3 000 do'konli hisobot to'lqini paytida shu p95 lar shovqin chegarasida qoladi (M4 dagi A/B usuli);
  hisobot so'rovlari `statement_timeout` 10 s, qulf olmaydi.
- Standart 23:30 gavjum paytdan tashqarida; panel so'rovlari 60 s keshda. Hisobot xatosi kassaga qaytmaydi: faqat
  `owner_report_runs.status` va monitoring.

## 9. Bosqichlar (bitta PR)

**A bosqich — backend va hamkor paneli**

| # | Ish | Fayllar | Kim |
|---|---|---|---|
| A1 | `DayReport`, `DayReportText`; `GET /owner/reports/day` | yangi `app/Domain/Pos/Reports/{DayReport,DayReportText,ReportShifts}.php`; `ReportController`, `routes/api_management.php` | **Fable** (pul, Z bilan tenglik) |
| A2 | Jadvallar, rejalashtiruvchi, ish, sozlamalar API, audit | migratsiya `create_owner_report_tables` (RLS siyosati bilan); `app/Models/{OwnerReportSetting,OwnerReportRun}.php`; `app/Domain/Pos/Reports/OwnerDailyReports.php`; `app/Jobs/SendOwnerDailyReport.php`; `routes/console.php`; `config/reports.php`; `TenantRls::TABLES`, `TenantRlsInventoryTest` | **Fable** (ijaralar chegarasi, takrorlanmaslik) |
| A3 | Soatlik kesim va API | `app/Domain/Pos/Reports/HourlySales.php`; `ReportController::hourly` | Sonnet, so'rovni Fable ko'radi |
| A4 | Buxgalteriya eksporti | `app/Domain/Pos/Reports/AccountingExport.php`; `ReportController::accountingExport` | Sonnet; jami bloki tengligi — Fable |
| A5 | Panel: "Kunlik", "Soatlik", "Buxgalteriya" bo'limlari, sozlamalar kartasi | `partner/web/src/components/reports/{DayReportCard,HourlyChart,DailySettingsCard,AccountingExport}.tsx`, `ReportsView.tsx`, `packages/ts` (`@rizqim/staff` turlari, i18n kalitlari) | Sonnet |

Testlar (A): `DayReportTest` — kun = Z yig'indisi (naqd/karta/QR, qaytarish, chegirma, tun yarmidan o'tgan smena, ikki
filial, ochiq + yopiq smena, smenasiz to'lov alohida, kassada to'langan onlayn buyurtma bir marta); `OwnerDailyReportsTest`
— vaqt mintaqasi, D qoidasi (23:30, 01:00, 06:00), ikki marta ishga tushsa bitta yozuv, o'tkazib yuborilgan kun, bo'sh kun,
faol emas do'kon, chat yo'q, bot bloklangan, tuzatish xabari bir marta, 4096 chegarasi, matnda telefon yo'q;
`HourlySalesTest` — soatlar yig'indisi = `received`, internetsiz to'lov o'z soatida, boshqa do'kon ko'rinmaydi, kassir 403;
`AccountingExportTest` — varaqlar, jami = `bills_total`, formula himoyasi; `TenantRlsInventoryTest`; panel testlari
(`ReportsView.test.tsx` naqshi). Endpointlar: 2- va 4–6-bo'limlarda sanalgan 6 tasi.

**B bosqich — qolgani**

| # | Ish | Kim |
|---|---|---|
| B1 | Eski Telegram CSV (`OrderReportService`): guruhga ketganda ism/telefon ustunlari chiqmaydi, izohdagi "XLSX" tuzatiladi | Sonnet, Fable ko'radi (shaxsiy ma'lumot) |
| B2 | Monitoring: `failed`/`unknown` yozuvlar ko'payishi va `next_due_at` 15 daqiqadan ortiq kechikishi (`EvaluateAlertsJob` tekshiruvi); boshqaruv markazida do'kon kartasida "oxirgi hisobot" | Sonnet |
| B3 | Yuk o'lchovi: 3 000 do'konli to'lqin, kassa p95 (8-bo'lim qabul sharti), natija `docs/scale/` ga | Sonnet, xulosa Fable |
| B4 | Hujjatlar: `docs/API.md`, `POS_SPEC.md` (hisobotlar), `OPERATIONS.md` (`queue-reports`, buyruqlar), `LAUNCH_PLAN.md` holati, eksport yo'riqnomasi `docs/guides/` | Sonnet |

Flutter kassa ilovalariga o'zgarish yo'q.

## 10. Xavflar

1. **Ikki xil "tushum".** Eski savdo hisoboti (buyurtma kuni) va kunlik hisobot (smena) bir kunda turli raqam beradi.
   Ekranda asos yoziladi; eski hisobotni smena asosiga ko'chirish — alohida ish.
2. **Yuborilgandan keyin o'zgargan raqam** — bitta tuzatish xabari; smena ochiq bo'lsa matnda "yakuniy emas".
3. **Do'kon guruhi**da xodimlar bo'lishi mumkin (u yerga buyurtmalar ham keladi). Alohida "hisobot guruhi" hozir yo'q, faqat `owners` tanlovi.
4. **Guruh superguruhga aylansa** chat raqami o'zgaradi; kod buni kuzatmaydi — `failed` ko'rinadi, ega qayta bog'laydi.
5. **`topProductRows` filtrlari** POS buyurtmalariga mos kelmasligi mumkin (2-bo'lim) — A1 da test bilan aniqlanadi.
6. **Buxgalter formati noma'lum** — namuna kelgach ustunlar o'zgarishi mumkin.

## 11. Egaga savollar

1. Hisobot standart holatda **qayerga** borsin: do'kon guruhiga (xodimlar ham ko'radi) yoki faqat egalarning shaxsiy chatiga?
2. Standart vaqt **23:30** to'g'rimi? (Ega panelda o'zgartira oladi.)
3. Hisobot hamma do'konda **o'zi yoqilgan** bo'lsinmi yoki ega o'zi yoqsinmi? (Tavsiya: yoqilgan.)
4. Hisobotlar **hamma tarifda** bo'lsinmi? Ko'p filialli umumiy hisobot ham bepulmi? (Tavsiya: ha, hammasi.)
5. Obunasi qulflangan do'konga kunlik hisobot **to'xtasinmi**? (Tavsiya: to'xtasin, kassa ishlayveradi.)
6. Pilot buxgalteridan **namuna fayl** olib bera olasizmi (hozir qo'lda nima teradi, 1C ga nima kerak)?

### Egasining javoblari (20.12.2026)

1. Standart joy — **egalarning shaxsiy chati** (`owners`). Ega panelda do'kon guruhini tanlashi mumkin. 4-bo'limdagi "Z xabari boradigan joy" standarti shunga almashadi.
2. Standart vaqt — **23:30**.
3. Hisobot hamma do'konda **o'zi yoqilgan**, ega o'chira oladi.
4. Hisobotlar, ko'p filialli umumiy hisobot bilan birga, **hamma tarifda**.
5. Obunasi qulflangan do'konga kunlik hisobot **kelmaydi**, kassa ishlayveradi.
6. Buxgalter namunasi — hali yo'q. Eksport 6-bo'limdagi ustunlar bilan qilinadi, namuna kelgach moslanadi.

## Amalga oshirishdagi farqlar (20.12.2026)

Yuqoridagi dizayndan amalga oshirishda chetga chiqilgan joylar (qolgani o'zgarmagan):

- **`correction_due_at` ustuni** (`owner_report_runs`): tuzatish xabarining vaqti run qatorida saqlanadi, `reports.daily.correction_after_minutes` (60) dan hisoblanadi.
- **Qayta yuborish** alohida tugma/endpoint emas: `POST /owner/reports/daily-settings/test` ga `date` beriladi (ko'pi bilan 7 kun oldin); run qatoriga tegmaydi.
- **"Tushum" = `received`** (qaytarishdan oldingi olingan pul); qaytarish alohida qator, `net` — undan keyin.
- **Bekor qilingan (voided) qatorlar** "Eng ko'p sotilgan" ro'yxatidan chiqarilgan.
- **Bitta ish bir nechta chatga** yuboradi; qaysi xabar ketganini `totals.delivered` bilan yuritadi va qayta urinishda ketganini takrorlamaydi.
- **Tuzatish** faqat hisobot yuborilgan filiallarni solishtiradi (keyin qo'shilgan filial hisobga kirmaydi).
- **Bloklangan egalar** (hisobi bloklangan foydalanuvchi) shaxsiy chat ro'yxatiga kirmaydi: ularga hech narsa yuborilmaydi, boshqa egalarga ketaveradi.
- **Eskirgan `pending`** 30 daqiqadan keyin qayta navbatga qo'yiladi; buning uchun `(status, updated_at)` indeksi qo'shilgan.
- **Run bo'yicha `Cache::lock`**: bir qatorni ikki ishchi yubormaydi; kesh ishchilar orasida umumiy (Redis) bo'lishi shart (OPERATIONS.md 33).
- **Eksport smenalarni bir marta o'qiydi** (`DayReport::days`): kunlar varag'i va jami bloki bir manbadan.
- **"Filialsiz" qatori**: filialsiz onlayn buyurtmalar eksportda alohida qator.
- **`next_due_at` o'chirilganda `null`** qilinadi (o'chirilgan hisobot kechikkan hisoblanmaydi).
- **Runlar 400 kundan keyin** `model:prune` bilan o'chadi.
- **B1** (eski CSV hisobot, `OrderReportService`): mijoz ismi va telefoni ustunlari faqat so'ragan xodimning shaxsiy chatiga boradigan faylda qoladi; do'kon guruhiga ketadigan faylda yo'q (`SendOrderReport::$withCustomer`, standart `false`). Izohdagi "XLSX" — "CSV"; kategoriyasi yo'q qator "Drinks/Burgers" deb taxmin qilinmaydi.
- **B2**: monitoring qoidasi `owner_reports` (chegaralar qoidada: 60 daqiqada 3 ta `failed`/`unknown`, `next_due_at` 15 daqiqa kechikishi); do'kon kartasida `daily_report` bloki.
- **A1 (tannarx kartasi):** foyda xabari — kunlik hisobotdan keyin egalarning va (23.12.2026 qarori) tannarx huquqi bor menejerlarning shaxsiy chatiga boradigan **alohida** xabar (standart o'chiq), hisobot matniga qo'shilmagan ([COSTING.md](COSTING.md) §6).
