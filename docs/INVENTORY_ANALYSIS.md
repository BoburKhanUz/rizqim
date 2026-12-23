# Ombor, kirim, tannarx, inventarizatsiya va retsept — tahlil

> Holat: tahlil tugadi (10.12.2026), egasining qarori kutilmoqda. Faqat tahlil — kod o'zgartirilmagan. Yo'nalish: faqat ovqatlanish (retail emas).

## 0. Egasining qarori (20.12.2026)

- 7-bo'limdagi tartib qabul qilindi. Hozir 1-bosqich (C, Excel) H to'lqini ichida qilinadi; 2-bosqich (A1) pilotdan keyin boshlanadi.
- Tannarx va ombor hamma tariflarda bo'ladi (2-savol).
- Pilot hamma formatlarda o'tadi (4-savol). A2 qozon orqali chiqimni ham, qozonsiz retseptni ham qamrashi kerak.

- A1 (tannarx kartasi) 22.12.2026 da boshlandi va shu kuni bajarildi (PR 81) (egasi tanlovi, pilotdan oldin). Qarorlar: tannarxni faqat ega ko'radi (menejerga ruxsat bilan); retseptgacha bo'lgan sotuvlar "retseptsiz" va qamrov foizi bilan; Telegram'dagi foyda qatori sukutda o'chiq va faqat egalarning shaxsiy chatiga; osh kalkulyatori qoladi, retseptga nusxa tugmasi.

## 1. Qisqa xulosa

- **Tavsiya: A varianti, lekin pilotdan keyin va uch bo'lakda.** Avval "tannarx kartasi" (har taom qanchaga tushadi va qancha foyda beradi — ombor yuritmasdan), keyin ombor daftari (kirim va avtomatik chiqim), keyin kam qoldi va sanash. B (to'liq ombor) hozir qilinmaydi; C (buxgalterga Excel) arzon qo'shimcha sifatida pilot davomida qilinadi.
- **Nega pilotdan oldin emas.** Tadqiqotimizda ombor "keyinroq" deb turibdi, egalar omborni bugun qanday yuritishi haqida dalil yo'q — bu intervyu savoli. Pilotga hali server, fiskal provayder va M5 kerak; ombor ularni kechiktiradi.
- **Nega baribir kerak.** Har bir raqobatchida ombor va retsept bor, OPOS, Poster va iiko'da eng arzon tarifdan. Sotuvda "sizda ombor yo'qmi?" savoli keladi.
- **Nega to'liq ombor emas.** Bizning mijoz — dasturi yo'q choyxona, osh markazi, somsaxona. Ular bozordan naqd, hujjatsiz xarid qiladi (xaridlarning 54% i hujjatli). Kirimni har kuni kiritmasa, to'liq ombor yolg'on raqam ko'rsatadi. Egaga eng kerakli narsa — taom bo'yicha foyda, u A'ning birinchi bo'lagidayoq chiqadi.
- **Bizning ustunligimiz saqlanadi.** Qozon hosili va partiya nazorati bizda bor, raqobatchilarda yo'q. A'da osh masallig'i porsiya sotilganda emas, qozon ochilganda chiqim qilinadi — milliy oshxonaga mos.
- **Hajm.** A — 3 to'lqin (PR), B — yana 5 (jami 8), C — 1.
- **Qat'iy qoida buzilmaydi.** Ombor hech qachon sotuvni to'smaydi: qoldiq minusga tushsa faqat ogohlantiramiz; chiqim kassadan tashqarida, serverda fon ishida qilinadi, tushlikda kassa sekinlashmaydi.
- **Shoshilinch topilma (ombordan qat'i nazar).** Bugungi kodda qozonsiz taom qoldig'i 999 dan boshlanadi va uni oshiradigan yo'l topilmadi; 999 marta sotilgach onlayn kassa "yetarli emas" deb rad etishi mumkin. Pilotdan oldin tekshirib yopish kerak (4-bo'lim).
- **Keyingi qadam.** Pilot do'konda 8-bo'limdagi savollar bilan 30 daqiqalik suhbat; javoblar A'ning ikkinchi va uchinchi bo'lagini tasdiqlaydi yoki bekor qiladi.

## 2. Egalar aslida nimaga muhtoj

Belgilar: **[T]** — mavjud tadqiqotdan (`docs/research/reports/`), **[F]** — bizning fikr, intervyuda tekshiriladi.

**Umumiy manzara [T].** Korxonalarning 64% i asosiy mahsulotni bozordan, 57% i go'shtni bozor yoki qassobdan oladi; xaridlarning faqat 54% i hujjatli, oziq-ovqat xaridining 58% i naqd (BMTTD 2026; "Ovqatlanish tarmoqlari uchun POS talablari.md" 4-bo'lim, "POS bozori narxlar va fiskal terminallar.md"). Faqat 36% ida boshqaruv dasturi bor; 62% ida shtatda buxgalter bor; buxgalteriya asosan 1C'da. Go'sht narxi bir oyda 8% gacha o'zgaradi ("Choyxona ishlashi va POS talablari.md"). Tadqiqotning o'z tavsiyasi: birinchi versiyada **kassadan chiqim (bozorlik) kategoriya bilan**; tex-karta, food cost, inventarizatsiya va 1C eksporti — **keyinroq**. Formatlar matritsasida "Tex-karta va food cost" faqat osh markazida "majburiy", qolgan sakkiz formatda "foydali, qo'shimcha".

**Muhim bo'shliq.** "Omborni kim va qanday yuritadi (daftar, Excel, 1C)" degan savolga tadqiqotda **to'g'ridan-to'g'ri javob yo'q** — u intervyu savoli sifatida ochiq turibdi (choyxona hisoboti, E24). Quyidagi "kim yuritadi" ustuni shu sababli asosan [F].

| Format | Bugun kim, qanday | Foydali minimum | Ortiqcha |
|---|---|---|---|
| **Choyxona** | Xaridni ega yoki qarindoshi qiladi [T]; bozorlik naqd, cheksiz; hisob daftarda yoki yodda [F]. Yirik "The Choyxona" har kuni qoldiq va pulni "xolis" buxgalter bilan solishtiradi va o'g'irlikni tan oladi [T, 2023] | Osh va shashlik tannarxi (guruch, go'sht, yog' — 5–8 masalliq); go'sht narxi jurnali; qozon hosili va six soni nazorati (bor: `menu_batches`); ertangi bozorlik ro'yxati | Har bir ziravor grammi, yetkazib beruvchi hujjatlari, filiallararo ko'chirish |
| **Osh markazi** | Osh ustasi qozonga masalliqni o'zi o'lchaydi; ega qozon soni va tushumni solishtiradi [F]. Plov Center: 5 qozon, har biri 360 kg gacha [T] | Qozonga solingan masalliq → qozon tannarxi → porsiya tannarxi va foydasi; qozon hosili (bor) | Porsiya sotilganda har masalliqni alohida chiqim qilish (qozon allaqachon pishgan) |
| **Kafe / restoran** | Menyu keng (50–150 taom); buxgalter yoki omborchi 1C/Excel'da, shef zayavka beradi [F]. Dasturi borlar (36% [T]) omborni o'sha dasturda yuritsa kerak [F] | To'liq tex-karta, kirim, inventarizatsiya, yarim tayyor (sous, xamir) — bu formatda **B varianti kerak** | — (bu format eng talabchan) |
| **Fast food** | Menyu tor (Oqtepa: ~50 pozitsiya, lavash cheklarning 65–70% i [T]); tarmoqlarda markaziy ombor [F] | Retsept + avtomatik chiqim, kam qoldi ogohlantirishi, kunlik sanash (non, go'sht, sous); kombo tarkibi bo'yicha chiqim | Kichik bitta nuqtada yetkazib beruvchi hujjatlari |
| **Somsaxona / non** | Ega o'zi kassir [T]; un qoplab, go'sht kunlik olinadi; hisob "bir qop undan nechta chiqdi" [F] | Tandir partiyasi (bor) + sotilmaganni hisobdan chiqarish (bor: `menu_batch_writeoffs`); partiya tannarxi (un, go'sht, yog') | Sotuvda masalliq chiqimi, inventarizatsiya hujjati |
| **Kabobxona** | Mangalchi ertalab six tayyorlaydi; nazorat — six soni [T: L5] | Kg go'shtdan nechta six (hosil); six tannarxi; go'sht narxi jurnali | Ko'mir, ziravor hisobi |
| **Qahvaxona** | Barista/menejer; sut, don, siroplar; modifikator ko'p [T] | Retsept modifikator bilan (sut turi, shot), kam qoldi (sut, stakan), isrof yozuvi | Yarim tayyor, ko'chirish (bitta nuqtada) |
| **To'yxona / banket** | Xarid tadbir bo'yicha: mehmon soni × me'yor; oshpaz ro'yxat beradi [F]. Bizda bor: osh kalkulyatori va bozorlik ro'yxati (`OshCalculator`) | Tadbir smetasi: reja tannarxi va haqiqiy xarid farqi | Kundalik ombor qoldig'i (mahsulot tadbirga olinadi va sarflanadi) |
| **Faqat yetkazish** | Dalil juda kam [T]. Ko'p brend bitta oshxonada [T] | Ingredient stop-listi (bor), retsept + chiqim, agregator komissiyasidan keyingi **sof foyda** | — |

**Xulosa [F].** (1) Egaga eng ko'p ko'rinadigan foyda — "bu taomdan qancha qolyapti" (tannarx va foyda), ombor qoldig'i emas. (2) Milliy formatlarda nazorat **chiqish tomondan** (qozon hosili, six, partiya) ishlaydi va bu bizda bor; raqobatchilar buni sotmaydi. (3) Ombor qoldig'i faqat kirim muntazam kiritilsa to'g'ri bo'ladi; bozordan naqd, hujjatsiz xarid qiladigan joyda bu intizom eng katta to'siq. (4) To'liq ombor (B) haqiqatan kerak bo'lgan format — kafe/restoran va tarmoqlar; ular bizning birinchi maqsadli guruh emas (maqsad: dasturi yo'q ~64% korxona [T]).

## 3. Raqobatchilarda nima bor

Narxlar mavjud tadqiqotdan ("POS bozori narxlar va fiskal terminallar.md", "Alipos va agregator POS modeli.md", "Ovqatlanish formatlari POS talablari.md"); 10.12.2026 da uchta sahifa qayta ochib ko'rildi (havolalar jadvalda). Topilmagan joyda "ma'lum emas" yozilgan.

| Tizim | Ombor va retsept bo'yicha nima sotadi | Qaysi tarifda | Narx |
|---|---|---|---|
| **iiko** | Tex-karta, "нормы закладок", tannarx; kirim nakladnoyi, chiqim dalolatnomasi, inventarizatsiya, yetkazib beruvchiga qaytarish; yuqori tariflarda yetkazib beruvchi prays-listlari, avtomatik zayavka, qayta ishlash dalolatnomasi, mobil inventarizatsiya | Rossiya sahifasida **hamma to'rt tarifda** (eng arzonida asosiy to'plam) — [iiko.ru/pricing](https://iiko.ru/pricing/), 10.12.2026 | O'zbekistonda integratorlar: 54 / 81 / 108 $ har kassa uchun oyiga, joriy etish alohida [T]. O'zbekiston tariflarida ombor qaysi pog'onada — **ma'lum emas** |
| **R-Keeper** | Ombor alohida modul (StoreHouse) sifatida sotilishi ma'lum [F, tekshirilmagan] | Ma'lum emas | E'lon qilinmagan [T] |
| **Poster** | "Inventory management with auto/manual deductions", inventarizatsiya ("inventory checks"), foyda-zarar hisoboti; Pro'da go'sht bo'laklash ("butchery") | **Eng arzon Mini'dan**; retseptlar soni cheklangan: 100 / 300 / 1 500 — [joinposter.com/en/pricing](https://joinposter.com/en/pricing), 10.12.2026 | Global: Mini 29 $, Business 49 $, Pro 69 $ [T]. O'zbekiston narxi — **ma'lum emas** [T] |
| **Jowi** | Ma'lum emas (saytlari 2026-yil oktabrda ochilmagan [T]) | Ma'lum emas | 2019-yilda 29,99 $ dan [T, eski] |
| **Alipos** | Ombor; inventarizatsiya va tex-karta; choyxona sahifasida "palov va shashlik tannarxi", guruch, go'sht, yog' hisobi [T] | Ombor **hamma tarifda**; tex-karta va inventarizatsiya **Standard'dan** [T] | Start 25 $, Standard 39 $, Pro 59 $, Enterprise 89 $ dan (nuqta uchun oyiga) [T] |
| **OPOS** | Egasi keltirgan reklama matni: "Retsept bo'yicha ombordan avtomatik chiqim", "Kirim, qoldiq, tannarx, inventarizatsiya, kam qolgan tovarlar haqida ogohlantirish", taom bo'yicha foyda | Egasi ma'lumotiga ko'ra **hamma tarifda** | 99 / 299 / 549 ming so'm oyiga (egasi ma'lumoti). Biz tarif jadvalini mustaqil o'qiy olmadik: [opos.uz](https://opos.uz) bosh sahifasi 10.12.2026 da faqat "do'kon va supermarketlar uchun savdo tizimi" sarlavhasini qaytardi |

**Xulosa [F].**
- Ombor va tex-karta bozorda **standart**: har bir raqobatchida bor, uchtasida (iiko, Poster, OPOS) eng arzon tarifdan. Bu farqlovchi emas, sotuvdagi "sizda ombor bormi?" savoliga javob.
- OPOS bosh sahifasi o'zini do'kon va supermarket tizimi deb ataydi. Uning ombori ehtimol chakana savdo (tovar sotib olib, o'zini sotish) atrofida qurilgan; oshxona uchun qiyin qism — retsept, qozon, yarim tayyor, pishganda yo'qotish. Demoda aynan shuni tekshirish kerak (8-bo'lim).
- Hech bir raqobatchi sahifasida **qozon hosili** va "sotilgan porsiya bilan solishtirish" yo'q [T]. Bu bizda bor va milliy formatlarda ombor o'rnini qisman bosadi.
- "Hamma tarifda bor" degani "hamma ishlatadi" degani emas: kirim kiritilmasa qoldiq noto'g'ri bo'ladi. Qancha mijoz haqiqatan ishlatishi haqida ma'lumot yo'q.

## 4. Bizda bugun nima bor

Yo'llar `backend/` ichida. Bugun bizda **taom qoldig'i** va **qozon** bor; **masalliq ombori, retsept miqdori va tannarx yo'q** (`docs/PHASE4_PLAN.md:448` — "Ombor va taom tannarxi" keyinga qoldirilgan).

| Nima bor | Qayerda | Qayta ishlatish | Zid kelishi |
|---|---|---|---|
| Variant qoldig'i `product_variants.stock`, kasr (kg/l), birlik `unit`, `quantity_step`, `batch_consumption` | `database/migrations/2026_10_22_100100_add_sale_units_to_product_variants_table.php:18-27` | Sotuv birliklari (dona/kg/litr) va `App\Support\Quantity` (kasr, float'siz) retseptga tayyor | Qoldiq **do'kon bo'yicha bitta**, filial bo'yicha emas (`2026_05_28_121634_create_product_variants_table.php:21`) |
| `stock >= 0` tekshiruvi (bazada) | `2026_10_18_090200_add_non_negative_stock_check_to_product_variants_table.php:23` | — | "Ombor minusga tushishi mumkin" qoidasiga zid: masalliq qoldig'i uchun bu ustunni ishlatib bo'lmaydi |
| Sotuvda ayirish va **rad etish** | Kassa (onlayn): `app/Domain/Pos/Orders/PosLineBuilder.php:186-190` (422 "yetarli emas"), `:232-238`; Mini App: `app/Actions/Order/CreateOrderAction.php:263-264`, `:487-490` | Qulf tartibi `app/Services/Catalog/StockLocks.php` | Pastdagi "999 tuzog'i"ga qarang |
| Offline sotuv hech qachon rad etilmaydi: bor qoldiq olinadi, yetmagani `stock_short` / `oversold` belgisi bilan yoziladi | `PosLineBuilder.php:254-259`, `:418-425`; `app/Domain/Pos/Sync/PosSyncApplier.php:61-62`; `docs/POS_SPEC.md` 5.3 | "Sotuv qabul qilinadi, menejerga ko'rsatiladi" naqshi — ombor uchun ham aynan shu kerak | — |
| Qozon/partiya: `menu_batches` (filial bo'yicha, `quantity_produced`, `quantity_left`, `oversold_quantity`), reja, hisobdan chiqarish, hosil hisoboti | `2026_10_22_100200_create_menu_batches_table.php:17-41`; `2026_11_10_400200_create_menu_batch_writeoffs_table.php`; `app/Services/Catalog/BatchService.php:34,95,175,254,294`; `app/Domain/Pos/Menu/BatchYieldReport.php:38` | Qozon ochish = **ishlab chiqarish dalolatnomasi**: masalliq chiqimini shu yerga bog'lash mumkin (yarim tayyorning sodda shakli). Hisobdan chiqarish sabablari tayyor | `quantity_left >= 0` tekshiruvi bor (`:40`) — qozon uchun to'g'ri, masalliqqa ko'chirilmaydi |
| Ingredient lug'ati va stop-list: `ingredients` (nom, ixtiyoriy birlik), `product_ingredients` (taom ↔ ingredient, `is_critical`) | `2026_11_21_400200_create_ingredients_tables.php:8,20-40`; `app/Domain/Pos/Ingredients/IngredientService.php`; modul `ingredient_stoplist` (`app/Domain/Pos/Setup/PosModule.php:68`, Pro tarifida `:200`); hamkor web: `partner/web/src/components/menu/StockTabs.tsx:10` | Lug'at va "qaysi taomda bor" bog'lanishi tayyor; ekran joyi tayyor | Migratsiya o'zi "not recipes" deydi: **miqdor yo'q**, bog'lanish variantga emas taomga, filial qoldig'i va narx yo'q, `unit` erkin matn |
| Modifikatorlar; sotilgan qatorda nusxa (`order_items.modifiers` jsonb) | `2026_10_22_100000_create_modifier_groups_tables.php:40` — `modifiers.product_variant_id` "kept for ingredient stock later"; `2026_10_22_100500_add_menu_snapshot_to_order_items_table.php:24` | Modifikator retsepti uchun joy oldindan qoldirilgan | Bugun modifikator hech qanday qoldiqni kamaytirmaydi |
| Kombo va kompleks: tarkib qatorda nusxalanadi | `app/Domain/Pos/Menu/MealSets.php:18-23` | — | Kompleks sotilganda qismlarining qoldig'i **kamaymaydi** (ochiq masala deb yozilgan) — retsept chiqimida buni hal qilish kerak |
| Vazni keyin aniqlanadigan taom: `weight_status`, `weight_basis` (raw/cooked) | `2026_11_12_100100_add_course_and_weight_columns_to_order_items_table.php:20-24`; farq bo'yicha qoldiqni tuzatish `PosLineBuilder.php:545-563` | "Taxmin → haqiqiy vazn, farqni tuzat" mantiqi tayyor | `cooked` asosda xom masalliqqa o'tkazish koeffitsiyenti yo'q |
| Bekor qilish: qator o'chirilsa qaytarish (`restock`), buyurtma bekor bo'lsa qaytarish | `app/Domain/Pos/Orders/PosOrderService.php:347-400` (`$returned = $restock ?? !$sent`); `PosLineBuilder.php:596-604`; `app/Services/Order/OrderStatusService.php:425-450` | "Pishmagan bo'lsa qaytadi, pishgan bo'lsa qaytmaydi" qoidasi tayyor va auditga yoziladi | — |
| Pul qaytarish (`pos_refunds`) | `app/Domain/Pos/Billing/RefundService.php`; `2026_10_25_800300_create_pos_refunds_and_approvals_tables.php:16-36` | — | Faqat pul bo'yicha (summa, to'lov); taom qatori va qoldiqqa tegmaydi. Ombor uchun: qaytarish chiqimni **o'zi qaytarmaydi** (ovqat yeyilgan) |
| Kassadan chiqim kategoriyalari: `bazaar` (bozorlik), `meat`, `bread` | `app/Domain/Pos/Shifts/ShiftService.php:52-56` | Bozorlik yozuvi → kirim hujjatining boshlanishi (pul allaqachon yozilgan) | Hozir miqdor va narx yo'q, faqat summa |
| Osh kalkulyatori va banket bozorlik ro'yxati | `app/Domain/Pos/Banquet/Ops/OshCalculator.php:9-16,36-46`; `BanquetProduction.php:18` | Aslida birinchi "retsept": 1 kg oshga me'yorlar. Umumiy retseptga ko'chiriladi | Sozlamada saqlanadi, ingredient lug'atiga bog'lanmagan |
| Hisobotlar va CSV eksport (buyurtmalar, sotuv, taomlar) | `app/Services/Order/SalesReportService.php:103,139,185,200` | C varianti va "taom bo'yicha foyda" ustuni shu yerga qo'shiladi | Tannarx ustuni yo'q |
| Format profillari (14 ta) va modullar | `app/Domain/Pos/Setup/FormatProfile.php:15-28`; `PosModule.php:18-68`; `docs/POS_SPEC.md:636` | Yangi `inventory` moduli format bo'yicha yoqiladi va tarifga bog'lanadi | — |
| Offline sinxron | `app/Domain/Pos/Sync/PosSyncService.php`, `PosSyncApplier.php`; kassa menyu nusxasida qoldiq yo'q (`app/Domain/Pos/Setup/MenuVersion.php:51`) | Chiqim serverda qilinsa, kassa ilovalari deyarli o'zgarmaydi | Kassa offline paytda ombor qoldig'ini bilmaydi (kerak ham emas: faqat ogohlantiramiz) |
| Filiallar | `app/Models/Branch.php:23`; `branch_product_variants` (faqat yoqiq/o'chiq, qoldiqsiz) | Ombor jadvali `branch_id` bilan | Variant qoldig'i filialsiz — eski model bilan aralashtirmaslik kerak |
| Do'konlar orasidagi himoya (RLS) | `app/Support/Tenancy/TenantRls.php:40-48`; `2026_11_28_100000_enable_tenant_row_level_security.php`; `docs/scale/M4_DESIGN.md` 4.3; `tests/Feature/Tenancy/TenantRlsInventoryTest.php:72,78` | Naqsh tayyor: `store_id NOT NULL` + `tenant` siyosati | Test har bir yangi do'kon jadvali uchun qaror talab qiladi; navbat ishchilari siyosatni chetlab o'tadi (`TenantRls.php:19-20`) — fon ishida do'kon filtri qo'lda yoziladi |

**"Manfiy bo'lmasin" tekshiruvi bugun sotuvni to'sadimi? Ha, bilvosita — bu alohida topilma.**
- Bazadagi `CHECK (stock >= 0)` o'zi hech qachon ishga tushmaydi: kod shartli ayiradi (`where stock >= miqdor`). Lekin shu shart tufayli **onlayn kassa** qoldiq yetmasa butun raundni 422 bilan rad etadi (`PosLineBuilder.php:186-190`, `:236-238`), Mini App ham (`CreateOrderAction.php:263`).
- Yangi variant qoldig'i ko'rsatilmasa **999** bilan ochiladi (`app/Http/Controllers/Api/V1/Store/OwnerCatalogController.php:410-416`), shablondan ham (`FormatProfileTemplateApplier.php:111`). Qoldiqni keyin **o'zgartiradigan yo'l topilmadi**: tahrirlashda "stock is not changed here (orders move it)" (`OwnerCatalogController.php:190-191`), hamkor webda "Qoldiq bu yerda o'zgartirilmaydi" (`partner/web/src/i18n/sections/menu.ts:106`). Kodda qoldiqni oshiradigan joylar faqat bekor qilish va vazn tuzatish.
- Demak qozonsiz sotiladigan taom (choy, non, somsa, lavash) **999 marta sotilgach onlayn kassada "yetarli emas (qoldiq: 0)" bo'lib qoladi**. Kuniga 300 dona sotadigan somsaxonada bu 4-kuni. Offline yo'l bundan xoli (`PosLineBuilder.php:418-425`). Bu kodni o'qib chiqarilgan xulosa, test bilan tasdiqlanmagan; "sotuvni hech qachon to'sma" qoidasiga zid va **pilotdan oldin, ombor qaroridan qat'i nazar** tekshirib yopilishi kerak (7-bo'lim, 0-bosqich).

## 5. Variantlar

Hajm "to'lqin kattaligidagi PR" bilan o'lchanadi (M1–M4 kabi: kod, testlar, ikki mustaqil tekshiruv). Bu taxminiy baho, loyiha hujjati yozilgach aniqlanadi.

### A varianti — minimal: retsept, avtomatik chiqim, o'rtacha tannarx, foyda, kam qoldi

- **Ega nima oladi.** Har taom (variant, qo'shimcha) uchun retsept; masalliq qoldig'i filial bo'yicha; sodda kirim ("bugun 20 kg guruch, 14 000 dan"); sotuvda avtomatik chiqim; taom bo'yicha tannarx va foyda hisoboti; "guruch 5 kg dan kam qoldi" xabari Telegramga; sanab to'g'rilash (bitta raqamni tuzatish).
- **Hajm: 3 PR.** A1 — retsept va tannarx kartasi (omborsiz: masalliq narxi × me'yor → taom tannarxi va foyda). A2 — ombor daftari: kirim, sotuvda va qozon ochilganda chiqim, bekor qilishda qaytarish. A3 — kam qoldi, sanab to'g'rilash, hisobotlar, kassadagi kichik ko'rinishlar.
- **Xavflar.** (1) Kirim kiritilmasa qoldiq yolg'on bo'ladi va ega raqamga ishonmay qo'yadi — texnik emas, odat xavfi; A1 shu sababli omborsiz foyda beradi. (2) Retseptni to'ldirish mehnati: 60 taom × 6 masalliq; shablon va "o'xshashidan nusxa" kerak. (3) Tushlik paytidagi yuk (6-bo'lim, 5-band). (4) Yarim tayyorsiz kafe/restoran retsepti noaniq chiqadi (sous, xamir, marinad).
- **Pilot do'kondan nima kerak.** 10–15 eng ko'p sotiladigan taomning haqiqiy me'yori; 2 hafta davomida har kungi bozorlik (miqdor va narx bilan); kim kiritishini kelishish (ega, oshpaz yoki kassir); haftada bir marta 5–8 asosiy masalliqni sanash.

### B varianti — to'liq ombor

- **Ega nima oladi.** A + yetkazib beruvchilar va kirim hujjatlari (qarz bilan); filiallar orasida ko'chirish; inventarizatsiya hujjati va farq hisoboti (me'yor bo'yicha qancha ketishi kerak edi — aslida qancha ketdi); isrof va buzilishni sabab bilan chiqarish; yarim tayyor mahsulotlar (osh zirvagi, xamir, sous) va pishganda yo'qotish foizi; birliklar (kg ↔ g, qop, quti).
- **Hajm: A ustiga yana 5 PR** (jami 8): B1 yetkazib beruvchi va kirim hujjati; B2 inventarizatsiya va farq; B3 yarim tayyor va chiqish foizi; B4 filiallararo ko'chirish; B5 qadoq birliklari, e-faktura importi va 1C eksporti. Flutter va hamkor webda ko'p yangi ekran.
- **Xavflar.** (1) Eng katta: maqsadli mijoz (dasturi yo'q choyxona, osh markazi, somsaxona) buni ishlatmaydi; ishlatadigan mijoz (restoran, tarmoq) iiko bilan solishtiradi va biz o'n yillik mahsulotga yetib olishimiz kerak bo'ladi. (2) Ochiq ishga tushirishni 2–3 oyga suradi. (3) Buxgalteriya talablari (dalolatnoma shakllari, QQS, 90% chegarasi [T]) tadqiq qilinmagan. (4) Qo'llab-quvvatlash yuki: "qoldiq noto'g'ri" shikoyatlari doimiy bo'ladi.
- **Pilotdan nima kerak.** Buxgalter bilan suhbat (qaysi hujjatlar, 1C'ga nima kerak); omborchi yoki mas'ul shaxs borligi; oyiga kamida bir marta to'liq sanash; yetkazib beruvchilar ro'yxati va qarzlari.

### C varianti — to'liq ombor o'rniga buxgalterga eksport

- **Ega nima oladi.** Sotuv taom va MXIK bo'yicha, kassadan chiqimlar (bozorlik, go'sht, non) kategoriya bo'yicha, qozon hosili va hisobdan chiqarishlar — bitta Excel faylda, davr bo'yicha. Buxgalter omborni o'zining 1C yoki Excel'ida yuritadi.
- **Hajm: 1 PR** (CSV eksport allaqachon bor: `SalesReportService.php:139-200`). 1C uchun maxsus format — **ma'lum emas**, buxgalterdan namuna kerak.
- **Xavflar.** "Ombor bormi?" savoliga javob bo'lmaydi; taom bo'yicha foyda chiqmaydi; buxgalteri yo'q joyga (kichik choyxona, somsaxona) foydasiz.
- **Pilotdan nima kerak.** Buxgalter bugun nimani qo'lda teradi va qaysi ustunlar kerakligi (namuna fayl).

### Solishtirish

| | A | B | C |
|---|---|---|---|
| Hajm | 3 PR | 8 PR (A ichida) | 1 PR |
| "Sizda ombor bormi?" | Ha (asosiysi) | Ha (to'liq) | Yo'q |
| Taom bo'yicha foyda | Ha | Ha, aniqroq | Yo'q |
| Xodimdan talab | Kirim + haftalik sanash | Omborchi darajasida intizom | Hech narsa |
| Kimga mos | Choyxona, osh markazi, fast food, somsa, qahva | Kafe/restoran, tarmoq | Buxgalteri bor har qanday joy |

## 6. Qat'iy qoidalar va texnik xavflar

1. **Sotuv, to'lov, yopish, chek, smena va qaytarish hech qachon to'silmaydi.** Masalliq qoldig'i **manfiy bo'lishi mumkin**: yangi jadvalda `>= 0` tekshiruvi qo'yilmaydi, kassada faqat ogohlantirish chiqadi ("guruch qoldig'i minusda — kirim kiritilmaganmi?"). Bu mavjud `product_variants.stock` modeliga zid (4-bo'lim), shuning uchun masalliq ombori **alohida jadvallarda** bo'ladi; ombor xatosi (retsept yo'q, masalliq o'chirilgan) sotuvni emas, faqat chiqim yozuvini "tekshirish kerak" holatiga o'tkazadi.
2. **Offline sotuv.** Chiqim **faqat serverda** qilinadi; kassa ilovasi omborni bilmaydi (bugun ham menyu nusxasida qoldiq yo'q: `MenuVersion.php:51`). Offline sotuv sinxron bo'lganda chiqim yoziladi: harakat sanasi — sotuv vaqti (`sold_at`), yozilgan vaqti alohida. Oqibat: uzilish paytida qoldiq va "kam qoldi" xabari kechikadi — qabul qilinadi. Bir amal ikki marta kelsa ikki marta chiqim bo'lmasligi uchun har harakatda noyob kalit (buyurtma qatori + tur).
3. **Bekor qilishlar.** Mavjud qoidaga ulanadi (`PosOrderService.php:385`): oshxonaga yuborilmagan qator o'chirilsa — chiqim qaytadi; yuborilgan (pishgan) bo'lsa — qaytmaydi va **isrof** sifatida ko'rinadi (menejer `restock` bilan qaytarishi mumkin). Buyurtma bekor bo'lsa `OrderStatusService::restoreStock` (`:425`) bilan bir joyda. **Pul qaytarish** (`pos_refunds`) omborga tegmaydi: ovqat berilgan. Qaytarish har doim **teskari yozuv** bilan, eski yozuvni o'chirish yoki tahrirlash bilan emas.
4. **Qo'shimchalar, porsiya, vazn.** Retsept variantga bog'lanadi (0,7 porsiya — alohida variant yoki ko'paytuvchi, `batch_consumption` kabi); qo'shimcha (modifikator) o'z retseptiga ega ("qo'shimcha go'sht +50 g"), "…siz" qo'shimchasi masalliqni ayiradi. Kg bilan sotiladigan taom (shashlik, baliq): retsept 1 kg sotuv birligiga yoziladi; vazni keyin aniqlansa farq qo'shimcha yozuv bilan tuzatiladi (`PosLineBuilder.php:545-563` naqshi). Narx pishgan vazn uchun bo'lsa (`weight_basis = cooked`), xom masalliqqa o'tish uchun **chiqish foizi** kerak — A'da retsept qatorida bitta sodda maydon, to'liq yechim B3. Kombo va kompleks tarkibi bo'yicha yoyiladi (bugun qismlar qoldig'i kamaymaydi: `MealSets.php:22`).
5. **Qozonli taomlar.** Osh porsiyasi sotilganda guruch chiqim qilinmaydi: masalliq **qozon ochilganda** (va qo'shilganda) chiqadi (`BatchService::open`, `adjust`), porsiya tannarxi = qozon tannarxi ÷ hosil. Sotilmagan qoldiq mavjud `menu_batch_writeoffs` orqali isrofga o'tadi. Shu tufayli A'da umumiy "yarim tayyor" tushunchasisiz ham milliy formatlar to'g'ri hisoblanadi.
6. **Tushlik paytidagi yuk.** Bugun `POST /pos/orders` p95 ≈ 150 ms, to'lov ≈ 240 ms (`docs/scale/RESULTS_M4.md:61-66`). Chiqimni sotuv tranzaksiyasi ichida qilish (5 qator × 8 masalliq = 40 ta yozuv va filialdagi hamma kassa bitta "guruch" satrini qulflashi) kassani sekinlatadi va ilgari uchragan o'zaro qulflanish xavfini qaytaradi (`StockLocks.php:8`). **Tavsiya:** sotuv tranzaksiyasi omborga umuman tegmaydi; tranzaksiya tugagach **navbatdagi fon ishi** buyurtma bo'yicha harakatlarni yozadi (faqat qo'shish, noyob kalit bilan qayta ishga tushsa takrorlanmaydi). Qoldiq = oxirgi sanash + harakatlar yig'indisi, jamlanma satr fon ishida yangilanadi. Kechikish bir necha soniya; navbat to'xtasa sotuv davom etadi, monitoring ogohlantiradi (M3 ogohlantirishlari bor).
7. **Tannarx usuli: o'rtacha tortilgan narx (filial × masalliq bo'yicha), FIFO emas.** Sabablar: (a) bozordan hujjatsiz xaridda partiyalarni ajratib yuritib bo'lmaydi; (b) FIFO har kirimni alohida qatlam qilib saqlashni va har chiqimda qatlamlarni yeyishni talab qiladi — sekinroq va manfiy qoldiqda buziladi; (c) ega "go'sht o'rtacha qanchaga tushyapti" deb o'ylaydi. Qoida: har kirimda `yangi o'rtacha = (qoldiq × eski o'rtacha + kirim summasi) ÷ (qoldiq + kirim)`; qoldiq nol yoki manfiy bo'lsa — yangi o'rtacha = kirim narxi. Kirim hali kiritilmagan bo'lsa tannarx oxirgi ma'lum narxdan olinadi va "taxminiy" deb belgilanadi.
8. **Tarix qayta yozilmaydi.** Retsept **versiyali**: tahrir yangi versiya ochadi. Sotilgan qatorga sotuv paytidagi tannarx va retsept versiyasi **nusxalanadi** (narx va qo'shimchalar bugun ham shunday: `order_items.modifiers`). Kechagi foyda hisoboti bugungi retsept yoki narx o'zgarishidan o'zgarmaydi. Kechikib kiritilgan kirim o'tgan sotuvlar tannarxini qayta hisoblamaydi (A'da); xohlagan ega uchun davrni qayta hisoblash — B.
9. **Yangi jadvallar.** Har birida `store_id NOT NULL` va `branch_id`; harakatlar daftari (pul qiymati bor) `TenantRls::TABLES` ga qo'shiladi va `tenant` siyosatini oladi; lug'at jadvallari uchun qaror `TenantRlsInventoryTest` da yoziladi. Fon ishi RLS'siz rolda ishlaydi — do'kon filtri kodda majburiy. Miqdor — `decimal(12,3)` (`Quantity`), pul — `decimal(12,2)` (`Money`), birlik narxi — `decimal(14,4)`; float ishlatilmaydi. Jadvallar jonli yangilanish xaritasiga (`RevisionMap`) kiritiladi. Harakatlar daftari tez o'sadi (kuniga 500 qator × 6 masalliq ≈ 3 000 yozuv bitta filialda) — M3 dagi kabi oylar bo'yicha bo'lish rejalashtiriladi.
10. **Ko'p filial.** Qoldiq, o'rtacha narx va kam qoldi chegarasi **filial bo'yicha**; retsept va masalliq lug'ati do'kon bo'yicha umumiy (filialda me'yor farq qilsa — B). Filiallararo ko'chirish A'da yo'q: bir filialda chiqim, ikkinchisida kirim sifatida qo'lda kiritiladi.
11. **Fiskal cheklar bilan aloqa: yo'q.** Chekda taom, MXIK, birlik, miqdor, narx va QQS bo'ladi; masalliq va tannarx chekka ham, soliq tizimiga ham chiqmaydi. Ombor ichki boshqaruv hisobi. Chegaradosh mavzular faqat B'da: e-faktura importi va bozordan xarid dalolatnomasi [T] — bular buxgalteriya hujjatlari, fiskal chek emas. Chiqim fiskal chek holatiga bog'lanmaydi (chek kechiksa ham ovqat berilgan).
12. **Rollar va audit.** Kirim, sanab to'g'rilash va retsept tahriri alohida ruxsat bilan va audit jurnaliga yoziladi (o'g'irlikni yashirishning eng oson yo'li — qoldiqni "to'g'rilash").

## 7. Bosqichlar taklifi

Egasi "ha" desa, tartib shunday. Har bosqich alohida PR, o'zi mustaqil foyda beradi va keyingisiga majburlamaydi.

| # | Bosqich | Do'kon egasi nima oladi | Qachon |
|---|---|---|---|
| 0 | **999 tuzog'ini tekshirish va yopish** (4-bo'lim oxiri): qozonsiz taom qoldig'i sotuvni to'smasin | Kassa "yetarli emas" deb to'xtab qolmaydi | **Hozir, pilotdan oldin** (kichik tuzatish, M5 yoki P ichida) |
| 0b | Pilot do'konda 8-bo'limdagi savollar bilan suhbat | — (bizga dalil) | Pilot boshida |
| 1 | **C: buxgalterga Excel** — sotuv taom va MXIK bo'yicha, bozorlik chiqimlari, qozon hosili | Buxgalter qo'lda termaydi | Pilot davomida (H to'lqini bilan birga qilinsa arzon) |
| 2 | **A1: tannarx kartasi** — masalliq narxi, retsept (versiyali), taom tannarxi va foydasi; osh kalkulyatori me'yorlari shu yerga ko'chadi | "Qaysi taom foyda beryapti, qaysi biri zararda" — ombor yuritmasdan; go'sht narxi o'zgarsa foyda qanday o'zgarishi | Pilotdan keyin birinchi. **Jarayonda** (A1 to'lqini, 22.12.2026) |
| 3 | **A2: ombor daftari** — filial bo'yicha qoldiq, sodda kirim (bozorlik chiqimidan bir bosishda), sotuvda va qozon ochilganda avtomatik chiqim, bekor qilishda qaytarish, o'rtacha narx | "Omborda nima qoldi"; haqiqiy xarid narxidagi tannarx | A1 ishlatilayotgani ko'ringach. **Bajarildi** (PR 82, 23.12.2026) |
| 4 | **A3: nazorat** — kam qoldi xabari (kunlik Telegram hisobotida), sanab to'g'rilash va farq, isrof sabablari, "retseptsiz sotilgan taomlar" ro'yxati | "Guruch tugayapti"; "me'yor bo'yicha 40 kg go'sht ketishi kerak edi, 46 kg ketdi" | A2 dan keyin. **Jarayonda (A3 to'lqini, 23.12.2026)** |
| — | **Qaror nuqtasi:** pilot va birinchi mijozlar A'ni haqiqatan ishlatyaptimi? Restoran/tarmoq mijozlari B so'rayaptimi? | | |
| 5+ | **B qismlari talabga qarab, alohida-alohida:** B1 yetkazib beruvchi va kirim hujjati (qarz bilan) → B2 inventarizatsiya hujjati → B3 yarim tayyor va chiqish foizi → B4 filiallararo ko'chirish → B5 qadoq birliklari, e-faktura importi, 1C | Restoran darajasidagi ombor | Faqat to'laydigan mijoz so'rasa |

**A2 uchun eslatma (A1 xavfsizlik tekshiruvi, S4):** `recipes` va `recipe_lines` do'kon sozlamasi bo'lib qoladi (RLS siyosati ostida emas; `ingredient_prices` va `order_item_costs` siyosat ostida). Retseptning `store_id` si u ko'rsatgan taom, variant, modifikator yoki masalliqning do'koni bilan bir xilligini hozir faqat ilova tekshiradi; A2 da buni baza darajasida mahkamlash kerak (kompozit tashqi kalit yoki trigger). **Bajarildi (PR 82):** kompozit kalitlar va `recipes_target_store` trigger.

Tarif masalasi ochiq (8-bo'lim): OPOS va Poster eng arzon tarifda beradi, Alipos tex-kartani ikkinchi pog'onadan. Texnik jihatdan yangi `inventory` moduli tarifga mavjud `PosModule` → `PlanFeature` orqali bog'lanadi.

## 8. Savollar

### Egaga (qaror uchun)

1. Maqsad qaysi biri: sotuvda "ombor bor" deya olish, yoki pilot do'kon haqiqatan har kuni ishlatadigan narsa? (Birinchisi uchun A yetadi; ikkinchisi intervyudan keyin ma'lum bo'ladi.)
2. Ombor va tannarx qaysi tarifda bo'lsin: hammasida (OPOS kabi), yoki tannarx kartasi Start'da, ombor Asosiy'dan?
3. Ochiq ishga tushirish sanasi muhimroqmi yoki ombor? A taxminan 3 to'lqin, B yana 5 to'lqin.
4. Pilot do'kon qaysi formatda? (Osh markazi yoki choyxona bo'lsa A2 qozon orqali ishlaydi; restoran bo'lsa B3 siz qiyin.)
5. OPOS demosini ko'rish imkoni bormi? Ko'rilsa: osh qozonini qanday yuritadi; kg bilan sotiladigan shashlikda chiqim qanday; qoldiq minusga tushganda sotuvni to'sadimi; internetsiz sotuvda chiqim qachon bo'ladi.
6. Kirimni kim kiritishini biz belgilaymizmi (masalan, bozorlik uchun kassadan pul olgan xodim), yoki har do'kon o'zi hal qiladi?

### Pilot do'kon egasiga

1. Bugun bozorlikni kim qiladi? Har kunimi, haftada necha marta? Pul kassadan olinadimi?
2. Nima olingani va qanchaga olingani qayerga yoziladi: daftar, telefon, Excel, hech qayerga?
3. Go'sht, guruch, yog' qanchaga tushayotganini qayerdan bilasiz? Oxirgi marta narx oshganini qachon sezdingiz va menyu narxini qanday o'zgartirdingiz?
4. Bir porsiya (yoki bir kg) osh sizga qanchaga tushishini bilasizmi? Qanday hisoblagansiz?
5. Qaysi taom eng ko'p foyda beradi deb o'ylaysiz? Qaysi biri zarar? Buni qayerdan bilasiz?
6. Mahsulot yo'qolishi yoki o'g'irlik bo'lganmi? Qanday bilib qoldingiz?
7. Omborni (muzlatkich, ombor xonasi) kim va qachon sanaydi? Oxirgi marta qachon sanalgan?
8. Agar dastur "bugun 12 kg go'sht ketishi kerak edi, 15 kg ketdi" desa — bu sizga kerakmi? Buning uchun har kuni kirimni kiritishga tayyormisiz, kim kiritadi?
9. Avval ombori bor dastur ishlatganmisiz (iiko, R-Keeper, Alipos, 1C)? Nimasi yoqmadi, nega tashladingiz?
10. Ombor bo'lmasa bizning kassani olmasmidingiz? Buning uchun oyiga qo'shimcha to'larmidingiz?

### Oshpaz yoki osh ustasiga

1. Bir qozon oshga nima va qancha solasiz? Har doim bir xilmi yoki ko'z bilan?
2. Bir kg go'shtdan nechta six chiqadi? Bir qop undan nechta somsa yoki non?
3. Oldindan tayyorlab qo'yiladigan narsalar bormi (zirvak, xamir, sous, marinad)? Necha kunga yetadi?
4. Kun oxirida ortgan ovqat va masalliq nima bo'ladi? Kimdir yozadimi?
5. Ertaga nima olish kerakligini kim va qanday aniqlaydi?
6. Retseptni planshetga bir marta kiritib berishga vaqtingiz bormi? Kim yordam beradi?

### Kassirga

1. Bozorlik uchun kassadan pul berganda nimani yozasiz? Qaytimi va cheki qaytib keladimi?
2. Tushlik paytida ekranda "guruch kam qoldi" degan xabar chiqsa — xalaqit beradimi?
3. Taom tugaganini hozir qanday bilasiz va mijozga qanday aytasiz?

### Buxgalterga (bo'lsa)

1. Omborni yuritasizmi? Qayerda (1C, Excel)? Qaysi hujjatlar bilan (kirim, chiqim dalolatnomasi, kalkulyatsiya kartasi)?
2. Kassadan har oy nimani qo'lda ko'chirasiz? Qaysi ustunlar kerak — namuna fayl bera olasizmi?
3. Bozordan naqd xarid qanday rasmiylashtiriladi (xarid dalolatnomasi)? Yetkazib beruvchilardan e-faktura keladimi, qancha?
4. Soliq uchun tannarx hisobi kerakmi yoki faqat ega uchunmi?
5. 1C'ga fayl yuklash imkoningiz bormi, qaysi formatda?
