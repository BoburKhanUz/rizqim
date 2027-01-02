# Tariflar va oylik obuna (hisob-fakturalar)

Rizqim hamkordan ikki xil daromad oladi: **onlayn buyurtmadan komissiya** va **POS obunasi** (har bir terminal uchun
oylik to'lov). Qaysi biri va qancha ekanini do'konga biriktirilgan **tarif rejasi** belgilaydi. Tarif har bir hamkor
uchun boshqaruv markazida tanlanadi (POS va obunalar → Obunalar).

## Billing v2 (P4-21, egasi qarorlari 24–28.10.2026)

Bu bo'lim amaldagi qoidalar. Quyidagi 1–8-bo'limlar eski (P1-23) tariflar uchun saqlanadi: ular tarixda qoladi va
`billing:migrate-plans` ishga tushgunicha ularda turgan do'konlar uchun amal qiladi. O'zgargan joylar u yerda belgilangan.

### Tariflar katalogi

| Kod | Oylik | Yillik (12 oy = 10 oy) | Kassa | KDS | Funksiyalar (asosiylardan tashqari) |
|---|---|---|---|---|---|
| `start` | 149 000 | 1 490 000 | 1 | 0 | — |
| `asosiy` | 249 000 | 2 490 000 | 1 | 1 | bron, bo'nak, nasiya, KDS, xizmat haqi |
| `pro` | 449 000 | 4 490 000 | 2 | 1 | + filiallar hisoboti, Yandex/Uzum buyurtmalari, banket |

- Qo'shimcha kassa 59 000, qo'shimcha oshxona ekrani (KDS) 29 000 so'm/oy; ofitsiant telefonlari
  cheklanmagan va bepul (4-bo'lim, "Ofitsiant telefoni"). Sinov 14 kun (faqat do'konning birinchi obunasi).
- "2 terminal" Asosiyda 1 kassa + 1 KDS, "3 terminal" Pro'da 2 kassa + 1 KDS deb olindi (egasi boshqacha desa, admin
  katalogda `included_pos` / `included_kds` ni o'zgartiradi).
- Katalog boshlang'ich qiymatlari `config/billing.php` (`catalog`) da; migratsiya `2026_11_04_100100` ularni `tariff_plans`
  ga `version = 2` qatorlar sifatida yozadi. Keyin narxlar admin API orqali o'zgaradi (`PUT /admin/billing/plans/{code}`,
  `system.manage` + qayta tasdiq + sabab, jurnal bilan). Narx o'zgarsa — keyingi hisob-fakturalardan; chiqqanlari o'zgarmaydi.
- Eski tariflar (`commission`, `pos`, `mixed`) `version = 1` bo'lib qoladi: o'qish mumkin, P1-23 formulasi bilan hisoblanadi.

### Funksiyalar va cheklovlar (Entitlements)

Bitta ro'yxat: `App\Enums\PlanFeature`. **Asosiy** (har tarifda, hech qachon yopilmaydi): `hall` (zal), `room_fee`
(xona puli), `guest_items` (choy-non), `shifts` (smena, Z), `rizqim_orders`. **Yopiq** (tarifga qarab): `bookings`,
`deposits`, `customer_accounts` (nasiya), `kds`, `service_charge`, `multi_branch_reports`, `aggregator_orders`, `banquet`.

Hamma tekshiruv `App\Services\Finance\Billing\Entitlements` orqali:

- v2 tarifdagi do'kon (sinov ham) — asosiylar va tarifniki; eski P1-23 tarifdagi do'kon — hammasi; hech qachon v2 tarifda
  bo'lmagan do'kon (migratsiyadan oldingi hamma do'kon, faqat marketpleysdagilar) — hammasi
  (`billing.unsubscribed_keeps_all_features`, hamma POS do'kon v2 tarifga o'tgach `false` qilinadi); v2 obunasi tugagan
  do'kon — faqat asosiylar.
- Backend yopiq **yozuvlarni** rad etadi (403 `plan_feature_missing`, `feature`, `required_plan` — shu funksiya bor eng
  arzon tarif): yangi bron, yangi bo'nak, yangi nasiya hisobi, xizmat haqi > 0, KDS ulash. Mavjud bron va bo'naklar, nasiyani
  to'lash, hisobni nasiyaga yozib to'lash ishlayveradi.
- **Hech qachon cheklanmaydi**: to'lov olish, schyot yaratish va yopish, chek va fiskal chek, smena, qaytarish, oflayn sinxron.
  Bu yo'llarda Entitlements chaqirilmaydi (testda route'lar tekshiriladi).
- `filiallar hisoboti`, `agregator`, `banket` hozircha faqat ro'yxatda (ekranlar keyin); backend ularni hali tekshirmaydi.
- Ega, xodimlar va terminallar uchun: `GET /owner/billing/entitlements` va `GET /pos/bootstrap` → `entitlements`
  ([API.md](API.md), "Billing v2"). Hamkor paneli va ilovalar "Asosiy tarifda bor" ni shundan ko'rsatadi.

### Davr: oylik va yillik

- **Oylik** — avvalgidek: oy tugagach, keyingi oyning 1-sanasida hisob-faktura chiqadi (Toshkent oyi, proratsiyasiz, sinov
  tekkan oy bepul).
- **Yillik** — 12 billing oyi **oldindan**: yillik muddat birinchi to'lanadigan oydan (sinov tekmagan) boshlanadi va
  12 oy davom etadi (birinchi oy qisman bo'lsa ham to'liq oy hisoblanadi). Hisob-faktura muddat boshlanganda chiqadi
  (`OBY-YYYYMM-<id>`, to'lov muddati chiqqandan 10 kun), summa — tarifning `yearly_fee` (standart 10 × oylik).
  Muddat tugaganda keyingisi avtomatik chiqadi.
- Yillik obuna darhol bekor qilinib, **o'sha oyda** yana yillik olinsa (masalan Start → bekor → Pro), yangi muddat o'z
  hisob-fakturasini oladi: `OBY-YYYYMM-<id>-2` (keyingi tartib raqami). Shu 12 oy uchun avval chiqqan va bekor
  qilinmagan yillik va `OBU` hisob-fakturalar summasi kredit qatori (`yearly_credit`) bilan ayiriladi (Pro 4 490 000 −
  Start 1 490 000 = 3 000 000); bekor qilingan (`void`) hisob-faktura kredit bermaydi va yangi muddatga hech qachon
  qaytarilmaydi. Kredit narxdan katta yoki teng bo'lsa (o'sha yoki arzonroq tarif) yangi hisob-faktura chiqmaydi.
- **Qo'shimcha qurilmalar yillik obunada ham har oy** (oy tugagach) alohida oylik hisob-fakturada (`OB-...`, faqat
  qo'shimcha qurilma qatorlari) hisoblanadi: qurilmalar soni yil davomida o'zgaradi, oldindan bilib bo'lmaydi.
- 50% chegirma faqat oylik asosiy narxga; yillik narx allaqachon chegirmali.
- Oylik → yillik: keyingi oydan (o'sha kuni yillik hisob-faktura chiqadi). Yillik → oylik: to'langan muddat tugagach.
  Sinov davrida (muddat hali boshlanmagan) ikkalasi ham darhol.

### Tarifni o'zgartirish (proratsiya)

- **Yuqoriga (upgrade), darhol:** oylik obunada joriy oy yangi tarif bilan hisoblanadi, oy boshidan o'zgarishgacha bo'lgan
  kunlar uchun kredit qatori: `−(yangi − eski) × kunlar / oy kunlari` (masalan 11-oktyabrda Start → Asosiy:
  249 000 − 100 000 × 10/31 = 216 741,94). Bir oyda ikki marta oshirilsa, ikkinchisi faqat bevosita oldingi tarifga nisbatan
  hisoblanadi. O'sha oyda 50% chegirma bo'lsa, kredit ham chegirmali narxdan: `× (1 − 50%)` (masalan 11-noyabrda
  Start → Asosiy, 30 kunli oy: 249 000 − 124 500 − 100 000 × 10/30 × 50% = 107 833,33 = 149 000 × 10/30 × 50% +
  249 000 × 20/30 × 50%; egasi uchun adolatli, chegirmasiz oyda o'zgarish yo'q). Yillik obunada darhol
  `OBU-YYYYMM-<id>-<n>` hisob-faktura: `(yangi yillik − eski yillik) × qolgan oylar / 12`
  (joriy oy ham qolgan oyga kiradi); muddat tugashi o'zgarmaydi.
- **Yuqoriga, keyingi davrdan:** oylikda oy oxirida, yillikda muddat oxirida.
- **Pastga (downgrade):** har doim davr oxirida (oylik — oy, yillik — to'langan muddat), "darhol" so'ralsa ham.
- **Bekor qilish:** darhol (joriy oy hisoblanmaydi, yillik to'lov qaytarilmaydi — kerak bo'lsa moliya hisob-fakturani
  bekor qiladi yoki tuzatadi) yoki davr oxirida (yillikda — muddat oxirida).
- Eski ↔ yangi tarif o'rtasida o'zgarish P1-23 qoidasi bilan (darhol bo'lsa butun oy yangi tarif bilan, kreditsiz).
- Sinov: admin sinovdagi obunaning sinovini uzaytirishi mumkin (ko'pi bilan bugundan 90 kun; tekkan oylar bepul).

### Oylik hisob-faktura qatorlari (v2)

```
base       = tarifning oylik narxi (yillik muddat ichidagi oyda — yo'q)
discount   = −base × 50%, agar oldingi oyda komissiya > 1 000 000 so'm bo'lsa
proration  = darhol oshirilgan oyda: −(yangi − eski) × kunlar/oy kunlari
extra_pos  = max(0, kassalar − tarifdagi) × 59 000
extra_kds  = max(0, KDS − tarifdagi) × 29 000
price_lock = migratsiyadan keyingi birinchi oy eski narxdan qimmat bo'lmasin (farq minus qilinadi)
```

- `price_lock` faqat migratsiya tanlagan tarif (yoki undan pastroq) uchun: admin darhol yuqoriroq tarifga o'tkazsa,
  narx qulfi tushadi va oy yangi tarif narxida (proratsiya bilan) hisoblanadi.

- Kassa va KDS **turi bo'yicha alohida**: oy davomida bir vaqtda faol bo'lgan eng ko'p soni (`TerminalCounter`).
- Chegirma: "oldingi oy" — hisob-faktura oyidan oldingi Toshkent oyi; **ledger'dan**: o'sha oyda yozilgan barcha `COMMISSION`
  yozuvlari (qarzga va hamyondan), shu buyurtmalar bo'yicha keyinchalik qaytarilgan komissiya ayiriladi (to'liq
  qaytarishda — hammasi, qisman qaytarishda — faqat qaytarilgan ulushi, buyurtma butunlay chiqarilmaydi); referal
  mukofoti komissiya emas (eski, restoran to'lagan `commission` + izohli yozuv ham; yangilari `referral_bonus` turida —
  RIZQIM to'laydi, buyurtma to'liq yoki komissiyasining hammasi qaytarilsa −5 000 yozuv bilan qaytarib olinadi, faqat komissiyasi bonusdan kam
  bo'lmagan buyurtma uchun beriladi; OPERATIONS.md 31-bo'lim).
  Aynan 1 000 000 — chegirma yo'q, 1 000 000,01 — bor. Faqat asosiy narxga (qo'shimcha qurilmalarga emas).
- Sinov = hisob-faktura yo'q; summa 0 bo'lsa ham chiqmaydi.

### RIZQIM agentlarining ulushi

RIZQIM agenti ulagan restoranda yetkazilgan buyurtmaning komissiyasidan agentga foiz yoziladi (`AGENTS_ENABLED` yoqilgan bo'lsa,
[AGENTS.md](AGENTS.md)). Bu **RIZQIM'ning o'z xarajati**: restoranning komissiyasi, qarzi, hamyoni va hisob-fakturasi o'zgarmaydi,
restoran ledger'iga hech narsa yozilmaydi.

- Asos: RIZQIM'da qolgan komissiya, ya'ni yozilgani minus qaytarilgani. Restoran qarzini hali to'lamagan bo'lsa ham hisoblanadi.
- Komissiyasi 0 bo'lgan kanal va buyurtmadan ulush yo'q. Keshbek, taklif mukofoti, obuna va yetkazib berish daromadi kirmaydi.
- Keyin qaytarilgan komissiyaning ulushi agentdan keyingi to'lovda ayiriladi. To'langan oy o'zgarmaydi.
- Foiz va boshqa qiymatlar boshqaruv markazida kiritiladi, kodda va hujjatlarda yozilmaydi.

### Komissiya kanal bo'yicha

| Kanal (`orders.commission_channel`) | Standart |
|---|---|
| `rizqim_courier` — RIZQIM kuryeri yetkazadi | 10% |
| `own_delivery` — ovqatxona o'zi yetkazadi | 10% |
| `pickup` — olib ketish | 10% |
| `pos` — zal va kassadagi olib ketish | 0% |
| `aggregator` — Yandex, Uzum (o'z komissiyasini oladi) | 0% |

- Egasi qarori, 22.11.2026: olib ketish (`pickup`) komissiyasi 5% dan 10% ga, RIZQIM kuryeri (`rizqim_courier`) komissiyasi 15% dan 10% ga o'zgartirildi; o'z yetkazishi 10%, zal 0%, agregator 0% o'zgarmadi. Standart `config/billing.php` da; ochiq buyurtmalar snapshot'ini saqlaydi, do'kon stavkasi (`commission_overrides`) o'zgarmaydi, migratsiya kerak emas.
- Egasi qarori, 30.12.2026: bozor bilan solishtirilgach (yiriklar 20–30%, [tahlil](research/reports/Agregatorlar%20komissiyasi.md)) 10% o'zgarmay qoldi.
- Egasi qarori, 22.11.2026 (yetkazish haqi; kodi pastda, "RIZQIM kuryeri: yetkazish haqi va qaytarish", kalit o'chiq): RIZQIM kuryeri yetkazganda mijoz alohida yetkazish haqini to'laydi; u RIZQIM'ga tushadi (keyin kuryerga beriladi) va **aralash usulda** narxlanadi: asosiy narx + har kilometr uchun qo'shimcha + gavjum vaqtlarda kichik ustama. Bu kuryer ilovasi bilan birga quriladi (ROADMAP, 7-bosqich). Do'konning o'z kuryeri yetkazsa, do'konning o'z yetkazish narxi hozirgidek qoladi.

**Komissiya asosi** (egasi qarori, 30.12.2026): komissiya faqat **taomdan** olinadi, yetkazish haqidan **hech qachon** —
do'kon kuryeri yetkazsa ham, RIZQIM kuryeri yetkazsa ham.

```
asos      = max(0, total_price − delivery_price)
komissiya = asos × stavka        (tiyingacha, yarmi yuqoriga)
```

- Misol: taom 100 000 + yetkazish 12 000 → komissiya **10 000** (avval 11 200 edi: haq ham asosga kirardi).
- Chegirma, promo-kod va qadoq avvalgidek: asos — chegirmadan **keyingi** summa, qadoq ichida. Promo-kod hamma taomni
  yopsa, mijoz faqat yetkazish haqini to'laydi va komissiya 0. Bepul yetkazishda (haq 0) asos — butun summa.
  Olib ketish, kassa va agregator buyurtmalarida yetkazish haqi yo'q: ularda hech narsa o'zgarmadi.
- Bitta joyda: `CommissionPolicy::baseOf()` / `amountOf()`. Checkout shuni ishlatadi; yetkazilganda ledger qayta
  hisoblamaydi, buyurtmadagi `commission_amount` ni oladi.
- **Faqat yangi buyurtmalar.** Qarordan oldin berilgan buyurtma (keyin yetkazilsa ham, qaytarilsa ham) o'zining eski
  `commission_amount` i bilan qoladi; orqaga qayta hisoblash (backfill) yo'q.
- Mijoz to'lagan pul avvalgidek to'liq do'kon hisobiga o'tadi: do'kon ulushi + komissiya = to'langan summa, tiyinigacha.
- **Qisman qaytarish** pul nima uchunligiga qarab (`order_refund_requests.kind`, faqat yetkazilgan buyurtmada):
  - `goods` (taom; hech narsa aytilmasa ham shu): komissiyaning `taomdan qaytgan / (to'langan − yetkazish haqi)` ulushi
    qaytadi: 100 000 + 12 000 dan 50 000 → 5 000. Hisob-kitobdan esa roppa-rosa qaytgan summa olinadi.
  - `delivery_fee` (faqat haq): komissiya **tegilmaydi** (undan olinmagan), do'kondan 12 000 qaytadi. Keyin 100 000 taom
    qaytsa, 10 000 komissiya to'liq qaytadi.
  - Haqdan ko'pi bilan `min(delivery_price, total_price)`, taomdan ko'pi bilan qolgani. Taomdan ko'p summa faqat **qolganning
    hammasi** bo'lsa qabul qilinadi (haq bilan birga); oradagi summa rad etiladi: qanchasi haq ekani noma'lum.
  - **Eski buyurtma** (komissiya jamidan olingan, haq ham ichida) olinganini aynan qaytaradi: 12 000 haq → 1 200. Qaysi qoida
    ekanini sana emas, buyurtmaning o'z yozuvi hal qiladi: `commission_amount` = `baseOf()` × `commission_rate` bo'lsa yangi
    qoida, aks holda eski (`CommissionPolicy::feeIsInside`).
  - **Eski so'rov** (`kind` = null) o'z ma'nosida qoladi: jamidan ulush. U bo'yicha yozilgan pul hech qachon qayta hisoblanmaydi.
  - Hamma pul qaytsa, komissiya to'liq va bir marta qaytadi.
- 1 000 000 so'mlik chegirma chegarasi va kredit limiti qoidasi o'zgarmadi (ular komissiyaning o'zini sanaydi); komissiya
  kamaygani uchun chegaraga biroz kechroq yetiladi. Do'st taklifi bonusi ham o'sha qoida bilan (komissiya ≥ 5 000):
  10% da **taomning o'zi** kamida 50 000 bo'lishi kerak (OPERATIONS.md 31-bo'lim).
- Hisobotda komissiyani GMV ga bo'lib stavka chiqarilmaydi: GMV ichida yetkazish haqi bor.

- Buyurtma yaratilganda (`CreateOrderAction`) kanal, foiz va summa buyurtmaga yoziladi (`commission_channel`,
  `commission_rate`, `commission_amount`); yetkazilganda ledger aynan shu summani oladi. Ochiq buyurtmalar o'z
  snapshot'ini saqlaydi, stavka o'zgarishi faqat yangi buyurtmalarga.
- Yetkazishda kim yetkazishi buyurtma yaratilganda noma'lum, shuning uchun do'kon sozlamasi `stores.delivery_courier`
  (`own` | `fleet`, admin o'rnatadi) hal qiladi: `fleet` — 10%, `own` — 10%.
- Qaysi foiz (birinchi mos kelgani): 1) do'konning shu kanal uchun o'z stavkasi (`stores.commission_overrides`, admin,
  jurnal bilan); 2) onlayn kanallarda eski qoida: joriy P1-23 tarifning `commission_percent`, bo'lmasa do'konning
  yagona foizi `stores.commission_rate` (bo'sh bo'lmasa); 3) `config/billing.php` → `commission`.
- `stores.commission_rate` endi bo'sh bo'lishi mumkin: bo'sh — kanal stavkalari; qiymat — barcha onlayn kanallar uchun
  yagona foiz (oldingi tartib). Mavjud do'konlarda u 10 bo'lib turibdi, shuning uchun migratsiyagacha hech narsa
  o'zgarmaydi. Yangi do'kon (`StoreProvisioner`, arizadan yaratish) foizsiz yaratiladi — kanal stavkalari ishlaydi;
  yagona foiz kerak bo'lsa admin API'da `flat_rate` beriladi.
- `Store::commissionRate()` (eski ekranlar uchun bitta foiz) — `own_delivery` stavkasi.

### RIZQIM kuryeri: yetkazish haqi va qaytarish (8-bosqich, 2B1)

`fleet.enabled` (`FLEET_ENABLED`, standart o'chiq) ostida. O'chiq bo'lsa hech narsa o'zgarmaydi; o'chirilgan paytda yo'lda
bo'lgan buyurtma boshlanganidek tugaydi (`orders.delivery_by` — buyurtma berilgandagi yozuv, kalit emas).

- **Narx**: do'kon "Kim yetkazadi: RIZQIM" ni tanlagan bo'lsa (`stores.delivery_by = rizqim`), haq — RIZQIM tarifi
  (`fleet_tariffs`, [ZONES.md](ZONES.md)). Kim yetkazmasin mijoz shu haqni to'laydi. Haq hech qachon bepul emas.
- **Kim yetkazdi**: `deliveries.courier_kind`. `fleet` — haq RIZQIMniki; `own` (yoki yozuv yo'q) — hammasi pastdagi
  qoidalarsiz, avvalgidek: haq do'konniki.
- RIZQIM kuryeri faqat **oldindan to'langan** va RIZQIM narxida berilgan buyurtmani oladi (409 `fleet_prepaid_only`,
  `fleet_not_chosen`); naqd buyurtmani restoran o'zi yetkazadi. Kuryer topilmasa yoki kech qolsa ham restoran yetkazadi: haq
  uniki, `delivery_service` yozilmaydi. Mijoz to'lagani = restoran + kuryer + RIZQIM, har ikkala yo'lda ham.
- **Qarz chegarasi**: pulni o'z hisobiga oladigan restoran qarz sababli to'xtatilgan bo'lsa (`is_order_locked`), qidiruv
  boshlanmaydi, buyurtmani o'zi yetkazadi. Puli RIZQIMga tushadigan restoranga bu qoida yo'q: haq to'langan puldan olinadi.
- **Ledger**: yetkazilganda `delivery_service` ("RIZQIM yetkazish xizmati") yozuvi, buyurtmaga bir marta (qisman unikal
  indeks). RIZQIM yig'gan pul: hisob-kitob to'liq kiradi, haq hamyondan darhol chiqadi. Do'kon o'z Click/Payme hisobiga olgan
  pul: haq do'kon qarziga yoziladi (kredit limiti komissiyadagidek). Netting do'kon qarzini faqat taom puli bilan yopadi.
- **Kuryer haqi**: to'liq tarifning (`delivery_price`) buyurtmadagi ulushi (standart 85%), tiyingacha, yarmi yuqoriga
  (`deliveries.courier_pay`). `platform_part` = mijoz haqqa to'lagani − kuryer haqi: ayirma, alohida yaxlitlanmaydi. Kuryerning puli `fleet_entries` da (faqat qo'shiladi, `op_id` bir marta)
  va **hech qachon qaytarib olinmaydi**.
- Do'kondan olinadigan haq — mijoz **haqiqatda to'lagani**: `min(delivery_price, total_price)`. Chegirma haqni ham yesa, kuryer
  baribir to'liq tarifdan oladi, farqni RIZQIM ko'taradi: `platform_part` manfiy bo'lishi mumkin (jami 7 000: 0 / 10 200 / −3 200).
- **Kuryer aybi** (`order_refund_requests.fault = courier`): qaytgan pulni RIZQIM ko'taradi, do'kon hisobi tegilmaydi,
  komissiya joyida. Faqat RIZQIM kuryeri yetkazgan buyurtmada (422 `not_by_fleet_courier`), hisob-kitobi yozilgandan keyin
  (409 `settlement_pending`).

Misol: taom 100 000 + haq 12 000 = 112 000, komissiya 10%, kuryer ulushi 85%. Har qatorda uchtasining yig'indisi =
mijozda qolgan to'lov (to'lagani − qaytgani):

| Holat | Do'kon | Kuryer | RIZQIM | Mijozga qaytdi |
|---|---|---|---|---|
| RIZQIM kuryeri yetkazdi | 90 000 | 10 200 | 11 800 | — |
| Do'kon o'zi yetkazdi | 102 000 | — | 10 000 | — |
| Kuryer olib ketgach bekor qilindi (eshikda olinmadi yoki boshqa sabab) | 0 | 10 200 | −10 200 | 112 000 |
| RIZQIM kuryeri qaytarib keldi, keyin do'kon o'zi yetkazdi | 102 000 | 10 200 | −200 | — |
| Do'kon yetkazdi, eshikda olinmadi | 0 | — | 0 | 112 000 |
| Hammasi qaytarildi (taom yomon) | 0 | 10 200 | −10 200 | 112 000 |
| Taomning yarmi qaytarildi | 45 000 | 10 200 | 6 800 | 50 000 |
| Taom to'liq qaytarildi, haq qoldi | 0 | 10 200 | 1 800 | 100 000 |
| Faqat haq qaytarildi | 90 000 | 10 200 | −200 | 12 000 |
| Hammasi, kuryer aybi | 90 000 | 10 200 | −100 200 | 112 000 |
| Taomning yarmi, kuryer aybi | 90 000 | 10 200 | −38 200 | 50 000 |
| Do'kon yetkazdi, faqat haq qaytarildi | 90 000 | — | 10 000 | 12 000 |

- Do'kon pulni **o'z hisobiga** olgan bo'lsa natija aynan shu; u 112 000 ni o'zida ushlab, 22 000 qarzdor bo'ladi
  (haq + komissiya). Qaytarganda mijozga pulni o'zi beradi, RIZQIM ko'targan qismi qarzidan yechiladi (manfiy
  `delivery_service` yozuvi).
- Olib ketilgandan keyin (`picked_up_at` bor) bekor qilingan buyurtma ledger'ga tushmaydi, `delivery_service` yozuvi ham yo'q;
  sababi nima bo'lsa ham kuryer yo'lni bosgan: haqi `failed_trip` bo'lib yoziladi, RIZQIM hisobidan. Olib ketilmagan bo'lsa haq yo'q.
- Olib ketilgan buyurtmani do'kon o'ziga ololmaydi (409 `fleet_courier`), ovqat do'konga qaytgunicha. Qaytgach do'kon o'zi
  yetkazsa, haq do'konniki, birinchi kuryerga `failed_trip`. Do'konda kuryer ilovasi yoqilgan-yoqilmagani farq qilmaydi.
- To'lov tizimining (Click, Payme) o'z ushlanmasi bu hisoblarda yo'q: hech bir ledger uni bilmaydi.
- Qaytarishlarda RIZQIM ko'targani — `order_ledger_reversals.components.platform`; to'liq qaytarishda joyida qolgan
  komissiya — `commission_kept`. Oylik hisobotdagi `delivery` bloki (haqlar, kuryerlar haqi, `platform_part`, `refunded`,
  `commission_kept`, `net` = `platform_part` − `refunded` + `commission_kept`) shulardan yig'iladi va `totals.net` ga kiradi.
- Do'konning kanal hisoboti (`/owner/reports/channel-revenue`): RIZQIM yetkazgan buyurtmada haq `gross` ga kirmaydi, RIZQIM
  ko'targan qaytarish `refunds` ga kirmaydi: `net` 90 000, kuryer aybi bilan qaytganda ham.
- Akt: `wallet_delivery_service`, `debt_delivery_service`, `debt_delivery_service_returned` qatorlari va xulosadagi
  `delivery_service` faqat yozuvi bor do'konda chiqadi. "Yetkazib berish haqi" (ma'lumot bloki) RIZQIM yetkazganlarini ham sanaydi.
- **Kuryerga to'lov** (`App\Domain\Fleet\Payouts\FleetPayouts`; markazda Yetkazish → To'lovlar). Haftada bir ro'yxat: o'tgan dushanba–yakshanba
  (Toshkent kunlari) oxirigacha yozilgan va hali hech bir ro'yxatda bo'lmagan `fleet_entries`, har kuryerga bitta summa. Bir hafta uchun bitta
  jonli ro'yxat (qisman unikal indeks). Kech yozilgan haq keyingi ro'yxatga tushadi; summasi 0 yoki manfiy kuryer ro'yxatga kirmaydi, haqi
  keyingisiga o'tadi. Yozuv **bitta** to'lovda bo'ladi (`fleet_payout_entries`, `released_at` bo'sh qatorlar bo'yicha qisman unikal
  indeks); rad etilgan ro'yxat yozuvlarini bo'shatadi, tasdiqlangani esa yo'q (trigger).
  - Ro'yxatni bir odam tuzadi, **boshqasi** tasdiqlaydi (superadmin ham istisno emas), so'ng har kuryer bitta-bitta "to'landi" deb belgilanadi:
    yo'li (`card` | `bank`) va o'tkazma raqami. Pulni odam bankda o'zi o'tkazadi, tizim hech narsa o'tkazmaydi. Belgi keyin o'zgarmaydi.
  - Restoran ledger'iga hech narsa yozilmaydi: kuryer haqi `platform_part` da allaqachon ayirilgan.
  - `FLEET_ENABLED` o'chiq bo'lsa ham `fleet_entries` da yozuv bor ekan To'lovlar ochiq turadi (qarz to'lanib bo'lsin). Shuning uchun o'chiq
    paytda `GET /admin/me` va Bugun ro'yxati bittadan `EXISTS (fleet_entries)` so'raydi.
- Sinov: `tests/Feature/Fleet/FleetPayoutsTest.php`, `FleetPayoutConcurrencyTest.php` (ikki ro'yxat, ikki tasdiq, ikki to'lov bir paytda);
  `tests/Feature/Fleet/FleetMoneyPropertyTest.php` — kim yetkazgani × pul kimda × narx × qaytarish, tiyinigacha.

### Qarzning ikki qismi (kredit limiti faqat komissiya qarzi)

`debt_balance` — egasi ko'radigan va to'laydigan bitta qarz hisobi (o'zgarmagan). Uning ichida
`stores.subscription_debt` — to'lanmagan obuna hisob-fakturalari (`amount − paid_amount`, bekor qilinmaganlari).
Qolgani — **komissiya qarzi** (`debt_balance − subscription_debt`); Mini App buyurtmalarini to'xtatadigan kredit limiti
(`Store::exceedsCreditLimit`, `is_order_locked`, `CreateOrderAction`, `LedgerService` bloklash/ochish) **faqat shuni**
hisoblaydi. Obuna hisob-fakturasi do'konni hech qachon bloklamaydi — uning o'rniga eslatma va cheklov tartibi.

- **To'lov eng eski hisob-fakturalarni birinchi yopadi** (to'lov muddati, keyin oy bo'yicha), qolgani komissiya qarziga:
  online va qo'lda to'ldirish (`reduceDebt`, `creditTopup`), RIZQIM yig'gan buyurtma puli (keshbek, Click, Payme) va
  payoutdan ushlash (P4-23, "Netting") ham shu yo'ldan. To'liq yopilgan hisob-faktura darhol `paid`, obuna `past_due` / `locked` dan chiqadi.
- Hisob-faktura chiqqanda do'konda kredit (manfiy qarz) bo'lsa, u darhol hisob-fakturani yopadi.
- Obuna qismi qarzdan oshmaydi: komissiya qaytarilganda hosil bo'lgan kredit eng eski hisob-fakturalarni yopadi. To'langan
  yoki qisman to'langan hisob-faktura endi bekor qilinmaydi (review W2, quyida "Netting" 6-band); oldin shunday bekor
  qilinganlarning to'langan qismi kreditga aylangan.
- "To'landi" (qo'lda belgi, ledger o'zgarmaydi) eslatmani to'xtatadi; ledger to'lamagan qismi `subscription_debt` da qoladi
  va keyingi to'ldirish uni yopadi.
- P4-23: RIZQIM yig'gan pul (keshbek, Click, Payme) yoki payout bilan yopilgan qarz keyin qaytarilsa (buyurtma
  qaytarilganda), u yopgan **hisob-faktura qayta ochiladi** (`paid` → `issued`, obuna holati qayta hisoblanadi); bekor
  qilingan hisob-faktura ochilmaydi. Batafsil — quyida "Netting".
  - Qayta ochilgan hisob-faktura `issued` ga faqat uni ledger to'liq to'lagan bo'lsa qaytadi (`paid_amount ≥ amount`).
    Qo'lda "To'landi" belgilangani `paid` bo'lib qoladi: faqat `paid_amount` kamayadi va qolgani `subscription_debt` da.
  - Pul yopgan hisob-faktura keyin bekor qilingan bo'lsa (uning to'langan puli kreditga aylanib, boshqa hisob-fakturalarni
    yopgan), o'rniga bekor qilinganidan keyin to'langan hisob-fakturalar (eng oxirgisi birinchi) qayta ochiladi — qarz
    obuna qismidan ortiq bo'lgan miqdorgacha. Shunday qilib bu ulush komissiya qarziga (kredit limitiga) o'tmaydi.
- Migratsiyagacha `subscription_debt = 0` (eskicha: butun qarz limitga kiradi); `billing:migrate-plans` har do'konning
  qarzini ikkiga ajratadi va faqat hisob-faktura tufayli bloklangan do'konni ochadi. Deploydan keyin chiqqan yangi
  hisob-fakturalar darhol ajratiladi.

### Netting: qarz avval ushlanadi (P4-23, egasi qarori 28.10.2026)

RIZQIM ovqatxona uchun yig'gan pul ovqatxonaga yetishidan oldin uning qarzini yopadi (`App\Services\Finance\Netting\NettingService`):

1. **Tartib:** avval eng eski obuna hisob-fakturalari (to'lov muddati, keyin oy — `SubscriptionDebt` qoidasi), keyin
   komissiya qarzi. Qarzdan ortig'i ovqatxonaga.
2. **Qachon:** payout tasdiqlanganda (kartaga faqat qolgani o'tadi; kartada "Hisoblangan — Ushlangan qarz — O'tkaziladi")
   va Click, Payme yoki keshbek bilan to'langan buyurtma puli hamyonga yozilayotganda (avval faqat keshbek qarzni yopardi).
3. **Ledger:** har yopilgan hisob-faktura va komissiya qismi qarz ledger'ida alohida `topup` yozuvi; hisob-faktura yozuvida
   `subscription_invoice_id`, payout yozuvlarida `payout_request_id`. Hamyonda payout ikki `payout` yozuvi (ushlangan va
   kartaga).
4. **Qaytarish:** buyurtma to'liq yoki qisman qaytarilsa, o'sha ulushda qarzga qaytadi va tegishli hisob-faktura qayta ochiladi.
   Qisman qaytarish (qaytarish so'rovlari) hisob-kitobni qaytgan summada, komissiyani taom ulushida qaytaradi ("Komissiya asosi"), har so'rov bir marta
   (`order_ledger_reversals`). Yetkazilgan buyurtmaning hisob-kitobi yozilmay qolgan paytda (`settlement_failed_at`)
   tasdiqlangan qism ledger'da qaytaradigan narsa topmaydi (`execution.ledger_reversal_deferred`): hisob-kitobni yozgan
   qayta urinish (`SettlementRecoveryService`) o'sha zahoti shunday har qismni qaytaradi — jamlanib, har so'rov bir marta,
   go'yo u hisob-kitobdan keyin tasdiqlangandek (`execution.ledger_reversal_caught_up_at`, `ledger_reversal_catch_up_reason`:
   `retry`, `late_payment`, `replay` yoki `manual` — belgisiz buyurtmani `orders:retry-settlements --confirm-unbooked` yozdi;
   faqat belgili buyurtmaning qayta urinishida yoki biror qism birinchi marta yozilganda; P4-23 dan oldingi so'rovlar hech
   qachon — docs/OPERATIONS.md). Hisob-kitobning bir qismi
   (masalan, kechikkan to'lovning hisob-kitobi) turgan paytda tasdiqlangan qism keyin yozilgan qismdan (komissiya) ham
   o'z ulushini qaytaradi: har qism bo'yicha qolgani (`LedgerService::reverseOutstandingShare`, docs/OPERATIONS.md).
   Wave P: ovqatxonaning **o'z kassasi** orqali kelgan qaytarish (o'z kaliti bilan imzolangan Payme `CancelTransaction`,
   yetkazilgan buyurtma) komissiyani o'zi qaytarmaydi: to'lov «qaytarilgan», ledger o'zgarmaydi, komissiya faqat **ikki
   xil** xodim Boshqaruv markazida tasdiqlasa (`POST /admin/orders/{uuid}/store-refund-review/approve`: birinchisi taklif,
   boshqasi tasdiq → buyurtmaning odatdagi qaytarish yo'li) qaytariladi; bitta xodim rad etsa qoladi. Bunday buyurtma
   qayta to'lanmaydi (Payme `-31051`, Click `-9`), tekshiruv qayta ko'tarilmaydi (docs/API.md «Ovqatxona kassasidan
   qaytarish»).
5. **Qo'lda to'lov** (hisob raqami, naqd) — Moliya → Qo'lda tuzatish → "To'lov qabul qilindi": xuddi shu tartibda yopadi.
   1 000 000 so'm va undan katta tuzatish yoki payoutni ikki xil xodim tasdiqlaydi. Bo'lib yuborish yordam bermaydi: oxirgi
   24 soatda bitta xodim tasdig'i bilan qo'llangan tuzatishlar (shu xodimniki — istalgan do'konda, shu do'konniki —
   istalgan xodimdan) yangisi bilan qo'shib sanaladi.
6. **Hisob-fakturani bekor qilish** pulni bir xodim so'zi bilan siljitmaydi: to'langan yoki qisman to'langan (yoki
   "To'landi" belgili) hisob-faktura bekor qilinmaydi (422 `invoice_paid`) — aks holda to'langan pul kreditga aylanardi;
   pul qaytarilsa — Qo'lda tuzatish orqali. To'lanmagan 1 000 000 so'm va undan kattasini ikki xil xodim bekor qiladi
   (birinchisi so'rov, ikkinchisi bekor qiladi).

API va ekranlar: [API.md](API.md), "Moliya (P4-23)".

### Davr akti (T2)

Ovqatxona egasi (va RIZQIM moliyasi) bitta savolga javob oladi: **davr boshida qancha edi, nima uchun o'zgardi, davr
oxirida qancha**. Akt faqat o'qiydi — ikki ledger'dan (`store_wallet_transactions` — hamyon, `store_transactions` — qarz)
har so'rovda qayta hisoblanadi; yozuv, qoldiq yoki to'lov yo'liga tegmaydi, hech narsa saqlamaydi.

- **Davr**: `from` kunining 00:00 idan `to` kunining oxirigacha, do'kon vaqtida. Yozuv davrga o'zining `created_at` i
  bo'yicha kiradi (buyurtma kuni emas): shuning uchun ketma-ket davrlar bir-biriga ulanadi — birining yakuniy qoldig'i
  keyingisining boshlang'ich qoldig'i, ikki davr qatorlari yig'indisi = birlashgan davr. `from` do'kon vaqtidagi
  bugundan keyin bo'lolmaydi (422).
- **Davr chegarasi — yozuv ID si** (review, L5): davr har yozuvni alohida sanasiga qarab emas, **ID bo'yicha kesiladi** —
  davrga boshlanishidan oldin sanalgan oxirgi yozuvdan keyingi yozuvdan tortib, tugashidan oldin sanalgan oxirgi
  yozuvgacha bo'lgan uzluksiz qism kiradi. Bir do'kon yozuvlari bitta qulf ostida ID tartibida yoziladi, shuning uchun
  davr doim zanjirning uzilmagan bo'lagi; yarim tunda ikki server soati bir-ikki soniya farq qilsa, yozuv qo'shni kunga
  o'tadi, lekin ikki kunning zanjiri hech qachon uzilmaydi. Yozuv o'z o'rnidan 5 daqiqa va undan ko'proq uzoq sanalgan
  (yoki sanasi yo'q) bo'lsa akt uni indamay boshqa kunga qo'ymaydi — rad etadi (`chronology`).
- **Ochiq davr**: `is_open` davrning oxirgi kuni tugaganidan keyin yana **10 daqiqa** rost turadi (23:59:59 da sanalgan
  yozuv hali yozilayotgan bo'lishi mumkin).
- **Qatorlar**: har ledger yozuvi aniq bitta qatorga tushadi (`StatementLine::classify` — yagona joy). Summa —
  `balance_after − balance_before` (yozuvning `amount` i emas: platforma to'lagan do'st bonusi qoldiqni o'zgartirmaydi).
  Komissiya qatori — buyurtmada yozilgan komissiya: taomdan, yetkazish haqisiz (30.12.2026 gacha berilgan buyurtmalarda
  haq ham asosda edi). Platforma yig'gan pul qatori esa to'liq summa (`total_price`), yetkazish haqi bilan.
- **Aktda yo'q narsalar**: ledger'da yo'q pul uchun qator yo'q (naqd pulni ovqatxona o'zi olgan — u faqat "Ma'lumot
  uchun" blokida). "Ma'lumot uchun" bloki yetkazilgan buyurtmalarni yetkazilgan kuni bo'yicha sanaydi va qoldiqlarga
  qo'shilmaydi: buyurtma va uning ledger yozuvi turli davrga tushishi mumkin.
- **Pul yechish**: "Restoranga o'tkazilgan pul" (`wallet_payouts`) va qarzga ushlangan qismi (`wallet_payout_netting` =
  −`debt_payout_netting`; sof qoldiqqa ta'siri 0).
- **Tekshiruvlar** (har so'rovda; bittasi buzilsa akt ko'rsatilmaydi): (1) boshlang'ich + qatorlar = yakuniy, har ikki
  hisobda; (2) har yozuv bitta qatorda, noma'lum turdagi yozuv yo'q; (3) zanjir uzilmagan — har yozuvning
  `balance_before` i oldingisining `balance_after` i, davr boshida ham; (4) `amount` = harakat (bonus yozuvidan tashqari);
  (5) har pul yechishning hamyondagi ushlanmasi = qarzdagi kamayishi; (6) davrdan keyin yozuv bo'lmasa yakuniy qoldiq =
  `stores` dagi jonli qoldiq; (7) xulosa qatorlari yig'indisi = sof qoldiq o'zgarishi; (8) `pre_ledger_balance` —
  hisobning **eng birinchi** yozuvi noldan boshlanadi (ledger'dan eski qoldiqni hech narsa isbotlamaydi: birinchi
  yozuvni o'z ichiga olgan yoki undan oldingi davr rad etiladi, keyingi davrlar ko'rsatiladi); (9) `chronology` — hech
  bir yozuv o'z o'rnidan uzoq sanalmagan (yuqorida). Hammasi bitta SQL so'rovida — bitta lahzadagi holat.
- **Tasniflash nimaga tayanadi**: "RIZQIM orqali kelgan puldan yopilgan qarz" (`debt_collected_netting`) — yozuvning
  `order_id` si; buyurtma qatori o'chirilgan bo'lsa (tashqi kalit `ON DELETE SET NULL` — `order_id` bo'shaydi) yozuv
  izohidagi `LedgerService::ORDER_PAYMENT_NOTE` ("… payment for order #…", yozuvchi doim yozadi) bo'yicha — o'chirilgan
  buyurtma pulni "restoran o'zi to'lagan" ga ko'chirmaydi. Pul yechishning qarzga ushlangan qismi
  (`wallet_payout_netting`) — `payout_requests.netted_amount` / `transferred_amount` bo'yicha; izoh
  (`PayoutService::NETTED_NOTE`) faqat so'rov o'chirilgan, yakunlanmagan yoki ikki qismi teng bo'lganda hal qiladi. Ikki
  izoh matni testda qotirilgan — ularni o'zgartirmang.
- **Buzilgan akt**: egaga 409 `statement_unbalanced`, raqamsiz ("Akt vaqtincha tayyor emas"); RIZQIM jamoasiga Monitoring
  ogohlantirishi `statement_unbalanced` (kritik), admin ekranida `diagnostics`. Buzilgan yozuvni o'z ichiga olgan davr
  ega uchun **rad etilganicha qoladi**: Qo'lda tuzatish yangi yozuv qo'shadi, tarixdagi uzilgan zanjirni yoki noto'g'ri
  summani tuzatmaydi (ledger yozuvlari o'zgartirilmaydi). Chora — tekshiruv (nima bo'lgan, pul joyidami), admin
  `diagnostics` ni ko'radi; buzilgan yozuvdan keyingi davrlar ko'rsatilaveradi ([OPERATIONS.md](OPERATIONS.md),
  35-bo'lim).
- **Ochiq masalalar (T2 dan keyin)**:
  - *"Tan olingan uzilish"* (acknowledged break): moliya tekshirib, izoh va ikki kishilik tasdiq bilan tarixdagi bitta
    uzilishni tan olgach, o'sha davr yana ko'rsatiladigan (uzilish aktda alohida qator bilan) mexanizm. T2 da yo'q:
    hozir bunday davr butunlay rad etiladi.
  - `store_transactions.order_id` / `store_wallet_transactions.order_id` tashqi kaliti `ON DELETE SET NULL`; T5
    to'lqinida `RESTRICT` ga o'tkaziladi (pul yozuvi bor buyurtma o'chirilmaydi). Ungacha tasniflash izohga tayanadi.
- **Maqomi**: ma'lumot uchun; rasmiy solishtirma dalolatnoma emas (imzo va raqamlash yo'q). Ochiq davr (oxirgi kun hali
  tugamagan yoki tugaganiga 10 daqiqa bo'lmagan) "yopilmagan" deb belgilanadi.
- **Fayl chegaralari**: CSV — 200 000 yozuvgacha, XLSX — 100 000 yozuvgacha (undan ko'pi 422 `too_many_rows`); eksport
  so'rovi 120 soniyagacha ishlaydi; yozuvlar 5 000 tadan ID bo'yicha o'qiladi.
- **Kim ko'radi**: `finance.view` — ega va ega ruxsat bergan, filialga biriktirilmagan menejer (ledger'da filial yo'q);
  admin — `finance.view`, fayl uchun yana `export`.
- Indekslar: `store_transactions (store_id, created_at, id)` va `store_wallet_transactions (store_id, created_at, id)`.

API: [API.md](API.md), "Davr akti (T2)".

### Eslatmalar va cheklov (dunning)

`SendBillingRemindersJob` har kuni 10:05 (Toshkent), `App\Services\Finance\Billing\DunningService`:

- to'lov muddatidan keyin **1, 3 va 7-kuni** eslatma: do'konning admin chatiga va egalarga Telegram (navbat orqali), hamkor
  paneli uchun `entitlements.notice` (jonli hisoblanadi; hisob-faktura raqami va summasi faqat `finance.view` li a'zoga,
  boshqa xodimlar va terminallar faqat darajani, kunlarni va cheklov sanasini ko'radi);
- **8-kundan** (muddat + 7 kundan keyingi kunning 00:00 i, Toshkent) v2 obuna `locked`: yangi sozlamalar va tarifdan
  ortiq imkoniyatlar yopiladi, egaga bir marta xabar. Masalan, muddat 11.11 — eslatmalar 12, 14, 18.11, cheklov 19.11 dan.
  Eski P1-23 tarif faqat `past_due` bo'ladi (eslatmalar bor, cheklov yo'q). Cheklovni faqat **v2 tarif bo'yicha chiqqan**
  hisob-faktura beradi: migratsiyadan oldingi P1-23 hisob-faktura to'lanmay qolsa, do'kon v2 tarifga o'tgan bo'lsa ham
  faqat `past_due` (eslatma bor, `lock_at` yo'q).
- Cheklangan do'konda rad etiladi (403 `subscription_locked`): xizmat haqi va joy puli, zal va stollar, xona narxlari,
  choy-non sozlamalari, sexlar; tarifdagidan ortiq yangi terminal (403 `device_limit`; eskisini o'chirib o'rniga ulash
  mumkin — buzilgan kassa almashtiriladi). **Ochiq qoladi:** to'lov, schyot, chek, smena, qaytarish, printerlar,
  filialning POS sozlamalari, menyu, stop-list, xodimlar. Menyudan bitta istisno: rasmdan kiritish (`/owner/menu-imports`, har rasm
  RIZQIM'ga pul turadi); taomni qo'lda qo'shish ochiq.
- **To'lov darhol ochadi**: to'lov hisob-fakturani yopishi bilan obuna holati qayta hisoblanadi (`subscription.unlocked`
  jurnalda), Entitlements esa holatni jonli hisoblaydi — ish kutilmaydi.
- Har bir qadam hisob-faktura bo'yicha bir marta (`subscription_dunning_events`, yagona); qayta ishga tushirish hech narsani
  ikki marta yubormaydi; kunlar o'tkazib yuborilsa faqat oxirgi qadam yuboriladi, oldingilari xabarsiz yoziladi.
- Obuna holatlari: `trialing`, `active`, `past_due`, `locked`, `cancelled` (`locked_at` — qachon cheklangan).

### Mavjud do'konlarni o'tkazish: `php artisan billing:migrate-plans [--dry-run] [--store=ID]`

Avval `--dry-run`: u xuddi haqiqiy ishni tranzaksiya ichida qilib, oxirida bekor qiladi — hisobot aynan haqiqiy ish
qiladigani. Har do'kon uchun:

1. Pullik P1-23 tarif (`pos`, `mixed`, ...) → v2 tarif **keyingi oydan**: do'kon bron, nasiya, KDS yoki xizmat haqi
   ishlatsa — Asosiy, aks holda Start (hech kimning ishlatayotgan funksiyasi yopilmaydi). Joriy oy eski narxda; yangi
   tarifdagi **birinchi oy eski narxdan qimmat emas** (`price_lock` qatori). Hisobotda eski narx, yangi narx va birinchi oy.
2. Faqat komissiya tarifi (`commission`) → darhol tugaydi (u hech narsa hisoblamagan).
3. Komissiya: eski foiz 10% (eski standart) bo'lsa — kanal stavkalariga (o'z yetkazishi 10%, olib ketish 10%); boshqa foiz
   (tarifniki yoki do'konniki) — do'konning yagona foizi sifatida saqlanadi (keyin admin o'zgartiradi).
4. Qarz ikkiga ajratiladi; faqat obuna qarzi tufayli bloklangan do'kon ochiladi.
5. Terminali bor, tarifi yo'q do'kon — hisobotda (`terminals_without_plan`), tarifni admin biriktiradi.

Har o'zgarish `billing.migrated` bilan jurnalga yoziladi. Qayta ishga tushirish hech narsani o'zgartirmaydi.

### Admin API

`routes/api_admin_billing.php` (`/api/v1/admin/billing/...`): katalog, obunalar ro'yxati, do'kon billing kartasi, tarif
biriktirish, davr, bekor qilish, sinovni uzaytirish, komissiya — [API.md](API.md), "Billing v2".

## 1. Tarif rejasi

`tariff_plans` jadvali. Har bir reja:

| Maydon | Ma'nosi |
|---|---|
| `name`, `code` | Nomi va ichki kodi (kod yagona, masalan `pos`) |
| `is_active` | O'chirilgan tarifni yangi do'konga biriktirib bo'lmaydi (eskilari ishlashda davom etadi) |
| `commission_percent` | Onlayn buyurtmadan komissiya, %. **Bo'sh** — do'kon sozlamasidagi foiz (`stores.commission_rate`) olinadi. **0** — komissiya yo'q |
| `monthly_base_fee` | Oylik asosiy to'lov, UZS. Bo'sh yoki 0 — yo'q |
| `monthly_fee_per_terminal` | Bir terminal uchun oylik narx, UZS. Bo'sh yoki 0 — yo'q |
| `included_terminals` | Asosiy to'lovga kirgan terminallar soni (ular uchun alohida to'lanmaydi) |
| `trial_days` | Sinov davri, kun |
| `description` | Tavsif (ega ham ko'radi) |

Shunday qilib reja **faqat komissiya**, **faqat obuna** (komissiya 0 va oylik to'lov) yoki **ikkalasi** bo'lishi mumkin.

### Boshlang'ich tariflar

Migratsiya uchta tarif qo'shadi. **Narxlar vaqtinchalik** — haqiqiy narxlarni ega boshqaruv markazida qo'yadi (POS va obunalar → Tariflar).

| Kod | Nomi | Komissiya | Asosiy to'lov | Qo'shimcha qurilma narxi | Kirgan terminal | Sinov |
|---|---|---|---|---|---|---|
| `commission` | Faqat komissiya | do'kon foizi (hozirgi tartib, standart 10%) | — | — | 0 | 0 kun |
| `pos` | POS obuna | 0% | — | 150 000 UZS | 0 | 14 kun |
| `mixed` | Aralash | 5% | 100 000 UZS | 100 000 UZS | 1 | 14 kun |

Mavjud do'konlarga hech qanday tarif avtomatik biriktirilmaydi: tarifsiz do'kon avvalgidek o'z komissiya foizi bilan
ishlaydi, oylik to'lov yo'q.

## 2. Komissiya qaysi foizdan olinadi

```
komissiya foizi = joriy tarifning commission_percent (agar belgilangan bo'lsa)
                  aks holda do'konning commission_rate (bo'sh bo'lsa 10)
```

P4-21: endi kanal bo'yicha (yuqoridagi "Komissiya kanal bo'yicha"); eski tarif va do'konning yagona foizi onlayn kanallarda
avvalgidek amal qiladi. Kodda: `App\Services\Finance\Billing\CommissionPolicy` (`Store::commissionRate()` — o'z yetkazishi stavkasi). Buyurtma yaratilganda (`CreateOrderAction`) komissiya shu foizdan
(asosi — taom, yetkazish haqisiz: yuqoridagi "Komissiya asosi") hisoblanib buyurtmaga yoziladi (`orders.commission_amount`), yetkazilganda `LedgerService` aynan shu summani oladi.
Ya'ni tarif yoki foiz o'zgarsa, faqat **yangi** buyurtmalarga ta'sir qiladi. Sinov davrida ham tarif komissiyasi
amal qiladi (sinov faqat oylik to'lovni bekor qiladi). Tarifsiz do'kon uchun hech narsa o'zgarmagan.

## 3. Obuna

`store_subscriptions` jadvali: do'kon qaysi tarifda va qachondan. Do'konda bir vaqtda bitta joriy obuna bo'ladi
(holati `cancelled` bo'lmagan qator); tugaganlari tarix sifatida qoladi.

Holatlar: `trialing` (sinov davri), `active` (faol), `past_due` (to'lov muddati o'tgan hisob-faktura bor), `cancelled`
(tugagan).

- **Birinchi biriktirish** — darhol boshlanadi. Sinov davri faqat do'konning **birinchi** obunasiga beriladi.
- **Tarifni o'zgartirish** (superadmin tanlaydi):
  - *Keyingi oydan* (standart): joriy oy eski tarif bilan hisoblanadi, 1-sanadan yangi tarif boshlanadi (yangi qator).
  - *Darhol*: eski qator hozir tugaydi, yangi tarif oy oxirigacha davom etadi va **butun oy faqat yangi tarif bilan**
    hisoblanadi (bir oyga bitta hisob-faktura). Qolgan sinov kunlari yangi tarifga o'tadi, yangi sinov berilmaydi.
  - Joriy tarifni qayta tanlash kutilayotgan o'zgarish yoki bekor qilishni olib tashlaydi.
- **Bekor qilish**: *oy oxirida* — shu oy hisoblanadi, keyin obuna tugaydi; *darhol* — obuna hozir tugaydi va shu oy
  uchun hisob-faktura chiqmaydi.
- **Tugagan oy avval hisoblanadi.** Tarifni o'zgartirish yoki bekor qilish oy tugagandan keyin, lekin kunlik ish (00:15)
  hali ishlamaganida qilinsa (masalan 1-noyabr 00:05 da), avval tugagan oy(lar) odatdagidek, o'sha oyda amalda bo'lgan
  tarif bilan hisoblanadi, keyin o'zgarish qo'llanadi. Shu sababli hech bir oy yo'qolmaydi va davr hech qachon boshlanishidan
  oldin tugamaydi (`current_period_end > current_period_start` — kodda tekshiriladi, buzilsa xato).
- **Do'kon o'chirilsa** (superadmin "O'chirish", soft delete): uning tugagan oylari hisoblanadi (qarz hisobiga yoziladi),
  keyin obuna darhol tugaydi; o'chirish paytidagi joriy oy hisoblanmaydi. Biror sababga ko'ra ochiq qolgan bo'lsa, kunlik
  ish uni xuddi shunday yopadi (o'chirishdan oldin tugagan oylar hisoblanadi), har kuni xato bermaydi.

## 4. Oylik hisob-faktura qanday hisoblanadi

**Davr** — Toshkent vaqti bo'yicha kalendar oy (`config/billing.php`, `timezone`). Obunaning birinchi davri u
boshlangan paytdan oy oxirigacha. Hisob-faktura oy tugagandan keyin (keyingi oyning 1-sanasida) chiqadi.

```
terminallar = davr ichida bir vaqtda faol bo'lgan POS/KDS terminallarining eng ko'p soni
qo'shimcha  = max(0, terminallar − included_terminals)
summa       = monthly_base_fee + qo'shimcha × monthly_fee_per_terminal
```

Barcha hisob `App\Support\Money` bilan, tiyingacha aniq (float ishlatilmaydi).

- **Proratsiya yo'q.** Davr to'liq hisoblanadi, hatto oy o'rtasida boshlangan bo'lsa ham. Kerak bo'lsa superadmin
  hisob-fakturani bekor qilishi mumkin.
- **Sinov davri:** sinov davri oyning biror qismiga to'g'ri kelsa, o'sha oy uchun hisob-faktura **chiqmaydi**.
  Masalan, 25-oktyabrda 14 kunlik sinov bilan boshlangan obuna: oktyabr va noyabr (sinov 8-noyabrgacha) bepul,
  birinchi hisob-faktura dekabr uchun (1-yanvarda).
- Summa 0 bo'lsa (masalan "Faqat komissiya" tarifi) hisob-faktura chiqmaydi.
- Har bir do'kon va oy uchun bitta hisob-faktura (`subscription_invoices`, `store_id + period` yagona).
  Raqami: `OB-YYYYMM-<do'kon id 6 xonali>`, masalan `OB-202610-000042`.
- Qatorlar (`lines`): asosiy to'lov va terminallar (soni, tarifga kirgani, narxi). To'lov muddati — oy tugaganidan
  keyin 10 kun (`invoice_due_days`).

### Qaysi qurilma "terminal" hisoblanadi

`devices` jadvalidagi do'konga ulangan `pos` (kassa) va `kds` (oshxona ekrani) turidagi qurilmalar. Xodimlarning
shaxsiy ilovalari (kuryer, hamkor, mijoz ilovasi, brauzer) hisoblanmaydi.

**Ofitsiant telefoni** ham "Kassa (POS)" kodi bilan ulanadi (`type = pos`, `app = waiter`), lekin kassa hisoblanmaydi va
bepul: hisob-faktura, "tarifdan ortiq" soni, MRR, paneldagi va boshqaruv markazidagi kassalar soni, cheklangan do'kondagi
qurilma chegarasi, do'kon salomatligi va oflayn ogohlantirish — hammasi bitta qoida bilan (`Device::scopeBillable`).

- Ilova turini terminalning o'zi aytadi, shuning uchun u yolg'iz yetarli emas. Terminalda birinchi marta **kassa ishi**
  qilinsa — smena ochilsa, to'lov yoki qaytarish olinsa, kassaga pul kirsa yoki chiqsa — server vaqtini `devices.till_since`
  ga yozadi (`App\Services\Finance\TillWork`) va terminal **shu paytdan** kassa hisoblanadi (o'chirilguncha). Ish hech qachon
  rad etilmaydi. Haqiqiy ofitsiant ilovasida bu ishlar yo'q.
- Ilovasi yozilmagan eski terminal (`app = null`) kassa hisoblanadi, toki `GET /pos/bootstrap` da ofitsiant ilovasi ekanini
  aytguncha (smena ochilgani aytsa ham kassa bo'lib qoladi).
- Ilova almashsa, qurilma qayta ulanadi: yangi ulanish yangi ilova bo'yicha hisoblanadi. Eski **kassa** ulanishi o'chirilguncha
  hisoblanadi — uni panelda o'chiring.
- Cheklangan (`locked`) do'konda kassalar soni to'lgan bo'lsa, POS kodi berilmaydi: kod kassa uchunmi yoki ofitsiant
  uchunmi, server hali bilmaydi. Shuning uchun bunday do'kon to'lagunicha yangi ofitsiant telefonini ham ulay olmaydi.

Terminal ulangan paytdan (`created_at`) o'chirilgan paytgacha (`revoked_at`) faol. Hisobga **davr ichida bir vaqtning
o'zida faol bo'lgan terminallarning eng ko'p soni** olinadi (`App\Services\Finance\TerminalCounter`):

- eski terminal o'chirilib, o'rniga yangisi ulansa — bitta hisoblanadi;
- oy oxirida o'chirilgan terminal o'sha oy uchun baribir hisoblanadi (oy oxiridagi holat emas, shuning uchun oy
  oxirida o'chirib, 1-sanada qayta ulash to'lovni kamaytirmaydi);
- davrdan oldin o'chirilgan yoki davr tugaganidan keyin ulangan terminal hisoblanmaydi.

## 5. Ledger (qarz hisobi)

Chiqqan hisob-faktura do'konning qarz hisobiga (`debt_balance`) yoziladi: `store_transactions` jadvalida
`type = subscription`, musbat summa, `reference_id` = hisob-faktura `uuid`. Hamyondan (`wallet_balance`) olinmaydi.
Ega uni moliya sahifasida va `GET /owner/finance` da boshqa yozuvlar bilan birga ko'radi va odatdagidek (Click/Payme
orqali to'ldirish) to'laydi. ~~Qarz kredit limitidan oshsa, komissiyadagi kabi do'kon bloklanadi (`payment_required`).~~ P4-21: obuna qarzi
endi bloklamaydi — kredit limiti faqat komissiya qarzini hisoblaydi ("Qarzning ikki qismi").

- **Bekor qilish (void):** teskari yozuv — `type = subscription`, manfiy summa; qarz kamayadi, limit ichiga qaytsa
  do'kon blokdan chiqadi. Ikki marta bekor qilib bo'lmaydi. Bekor qilingan hisob-faktura daromadga kirmaydi.
- **To'langan:** do'konning qarzi 0 yoki undan kam bo'lsa, uning barcha to'lanmagan hisob-fakturalari avtomatik
  "to'langan" bo'ladi (P4-21: bundan tashqari har bir to'lov eng eski hisob-fakturalarni darhol yopadi). Superadmin qo'lda ham belgilashi mumkin (bu faqat belgi, balans o'zgarmaydi).
- **Muddati o'tgan:** to'lov muddati o'tgan to'lanmagan hisob-faktura bo'lsa, obuna holati `past_due` bo'ladi.

## 6. Avtomatik ishga tushish

`App\Jobs\BillSubscriptionsJob` har kuni 00:15 da (Toshkent vaqti) scheduler orqali ishlaydi:

- 1-sanada o'tgan oy uchun hisob-fakturalar chiqadi;
- boshqa kunlarda faqat o'tkazib yuborilgan ishga tushishlarni to'ldiradi (bir necha oy o'tkazib yuborilgan bo'lsa,
  har oy alohida) va "to'langan" / "muddati o'tgan" holatlarini yangilaydi;
- qayta ishga tushirish hech narsa o'zgartirmaydi (idempotent).

Qo'lda: `php artisan billing:run`.

## 7. Boshqaruv markazi ("POS va obunalar" bo'limi)

Ekranlar va amallar: [guides/boshqaruv-markazi.md](guides/boshqaruv-markazi.md), «POS va obunalar»; API: [API.md](API.md)
«Admin API» (P4-21, P4-24). Qisqacha:

- **Tariflar** — katalog egasi tasdiqlagan (6-bo'lim, PHASE4_PLAN.md): tarifni tahrirlash (`PUT /admin/billing/plans/{code}`,
  "Tizim sozlamalari" ruxsati); yangi tarif yaratish va o'chirish yo'q. Narx o'zgarsa, shu tarifdagi barcha
  do'konlarning **keyingi** hisob-fakturalaridan amal qiladi; komissiya o'zgarsa — yangi buyurtmalardan.
- **Obunalar** — tarif biriktirish, o'zgartirish, bekor qilish, komissiya stavkalari; har o'zgarish sabab va 6 xonali
  kod bilan, jurnalga yoziladi.
- **Hisob-fakturalar** — barcha do'konlar bo'yicha ro'yxat, "To'landi" va "Bekor qilish" (sabab bilan; katta summani
  ikki xodim, 5-band).
- **Rizqim daromadi** — Moliya → Oylik hisobot: oylar bo'yicha komissiya va obuna daromadi hamda tanlangan oy uchun
  restoranlar bo'yicha. Komissiya: oyda yetkazilgan va qaytarilmagan buyurtmalarning `commission_amount` yig'indisi
  (yetkazilgan vaqt — birinchi `delivered` holat yozuvi). Obuna: shu oy uchun chiqqan, bekor qilinmagan hisob-fakturalar.
- **Keshbek majburiyati** — Moliya → Oylik hisobot → "Keshbek" bo'limi (`GET /admin/finance/reports/keshbek`, Excel
  ham; ta'riflar — API.md "Keshbek hisoboti"). Mijozlar qo'lidagi keshbek (`users.balance` musbat qismi) — RIZQIM
  majburiyati: keshbek bilan to'langan buyurtma pulini RIZQIM ovqatxonaga haqiqiy pul bilan o'tkazadi. Oy bo'yicha:
  berilgan bonuslar (RIZQIM), qaytarib olinganlari, eski bonuslar (ovqatxona to'lagan, alohida), buyurtmalarga
  ishlatilgan va qaytarishda balansga qaytgan keshbek. **Solishtirish**: boshlang'ich qoldiq + berilgan − qaytarib
  olingan + eski − ishlatilgan + qaytgan = yakuniy qoldiq (harakatlardan); u + oydan keyingi harakatlar hozirgi
  `SUM(users.balance)` ga teng bo'lishi kerak. Farq 0 bo'lmasa (ekranda qizil) — balans yozuvsiz o'zgargan (bazada qo'lda
  tahrir yoki keshbek to'lovi yozuvi yo'q eski keshbek buyurtmasi: u turganda farq −summa; bekor qilinsa yoki
  qaytarilsa, yo'q yozuv yaratiladi — buyurtma vaqtida ishlatilgan, qaytarish vaqtida qaytgan deb sanaladi — va farq 0 ga
  qaytadi): sababini topish kerak, raqamni yashirmaymiz. «Taklif hisobidan ko'chirilgan» — qabul qilinmagan xodim taklifi
  qatoridagi balans uni qabul qilgan hisobga o'tkazilgani (yozuv bilan): bir hisobdan boshqasiga, jamiga ta'sir qilmaydi. Farq yonida o'qib bo'lmagan to'lov qiymatlari soni ham ko'rsatiladi. Musbat/manfiy balanslar — hozirgi holat, oy oxiri emas.
- **Keshbek kunma-kun va "Restoranlarga to'langan"** (T4, 18-qadam) — shu bo'limda: har kecha 00:07 da (Toshkent;
  06:07 da yana bir marta — tungi ish yiqilgan bo'lsa kun o'sha ertalab o'lchanadi, faqat mijozlar soni noma'lum
  qoladi) kechagi kun oxiridagi balanslar jami (`SUM(users.balance)`, qarzlar bilan) va balansi bor mijozlar soni
  `keshbek_daily_snapshots` ga yoziladi, kun harakatlari oylik hisobotning o'z qatorlaridan olinadi — oy kunlari
  yig'indisi oylik hisobotga teng. Kunlik tekshiruv: oldingi kun jami + berilgan − qaytarib olingan + eski − ishlatilgan
  + qaytgan = shu kun jami; farq (`unexplained`) 0 bo'lmasa — o'sha kuni balans yozuvsiz o'zgargan. Ish boshlanishidan
  oldingi kunlar ledgerdan orqaga hisoblab to'ldiriladi (`backfilled`; ularda tekshiruv farqni ko'rsata olmaydi).
  "Restoranlarga to'langan" (`paid_to_stores`) — keshbek buyurtmalari (`orders.payment_method = keshbek`; to'lov
  yozuvi yo'q eski buyurtmalar ham) uchun restoranlarga oyda haqiqiy pul bilan yozilgan summa. **Yalpi: komissiya va
  qaytarishlar ayirilmagan; hamyon + qarzni yopish** (hamyonga yozilgani va restoran qarzini yopgan qism birga — kartaga
  o'tkazilgan pul emas). Yonida "Shundan qaytarib olingan" (`reversed`) — shu buyurtmalar qaytarilganda restoranlardan
  oyda qaytarib olingani (hamyondan + qarzga qaytarilgani; komissiya qaytarilishi kirmaydi), qaytarish sanasi bo'yicha:
  oktyabrda to'langan va noyabrda qaytarilgan buyurtma oktyabrning birinchi raqamida, noyabrning ikkinchisida. Yopilgan
  oyning `paid_to_stores` i keyin o'zgarmaydi. Ikkalasi ham solishtirishga kirmaydi. Ta'riflar — API.md "Keshbek
  hisoboti"; ishga tushirish — OPERATIONS.md 41-bo'lim.
- **Promo-kod chegirmasi** — restoran xarajati (buyurtma summasi kamayadi), RIZQIM uni qoplamaydi; Marketing →
  Promo-kodlardagi "yangi mijozlar" va "30 kunda qaytdi" sonlari faqat samaradorlikni ko'rsatadi.

### Narxni qanday o'zgartirish kerak

1. Boshqaruv markazi → POS va obunalar → Tariflar → kerakli tarifni oching.
2. Komissiya, asosiy to'lov, terminal narxi, tarifga kirgan terminallar va sinov kunlarini kiriting, sabab yozing va saqlang.
3. Yangi narxlar keyingi oy hisob-fakturalaridan, yangi komissiya yangi buyurtmalardan amal qiladi.

## 8. Ega uchun

- `GET /api/v1/owner/subscription` — joriy tarif, holat, davr, sinov tugashi, keyingi oydan tarif, amaldagi komissiya
  foizi, terminallar (hozir faol va shu davrda hisoblangan) va joriy davr uchun taxminiy hisob-faktura. Tarifsiz
  do'kon uchun `subscription: null`.
- `GET /api/v1/owner/invoices?status=&period=YYYY-MM&per_page=` — hisob-fakturalar (yangi oy birinchi).
- Ikkalasi ham `finance.view` ruxsatini talab qiladi (standart bo'yicha faqat ega; ega menejerga ham berishi mumkin),
  terminaldagi xodim PIN sessiyasi bilan ishlamaydi, faqat o'z do'koni ko'rinadi.
- Hamkor panelida "Tarif va hisob-fakturalar" sahifasi (`/billing`, faqat ko'rish uchun).
- P2-12 (hamkor web paneli): qarz hisobi va hamyon tarixi sahifalab — `GET /api/v1/owner/finance/ledger?type=&from=&to=`
  (bu yerdagi `subscription` yozuvlari va ularning bekor qilinishi shu ro'yxatda), `GET /api/v1/owner/finance/wallet`,
  pul yechish so'rovlari `GET /api/v1/owner/payouts` (karta raqami niqoblangan) va mijozlarning onlayn to'lovlari
  `GET /api/v1/owner/payments`. Hammasi `finance.view` bilan, faqat o'qish uchun, pul — ikki xonali satr, `from`/`to` —
  do'kon vaqt mintaqasidagi kunlar ([API.md](API.md), 12-bo'lim).
- `GET /api/v1/owner/finance` dagi `commission_rate` endi amalda olinadigan foizni ko'rsatadi (tarif yoki do'kon foizi).
- P2-30: `GET /api/v1/owner/finance` ham `finance.view` bilan (avval faqat ega roli; ega menejerga berishi mumkin),
  terminal PIN sessiyasidan emas. Pul yechish (`POST /owner/payouts`) va to'ldirish avvalgidek faqat ega.
- P2-30 (xavfsizlik): karta raqami hech qaysi javobda to'liq qaytmaydi. `POST /owner/payouts` javobi va
  `GET /owner/finance` dagi `payout_requests` — `GET /owner/payouts` shakli (`card`: `"8600 **** **** 9012"`; eski
  mijozlar uchun `card_number` ham bor, lekin u ham niqoblangan), hamyon va qarz yozuvlari izohidagi karta raqamlari ham
  niqoblanadi. To'liq raqam faqat bazada qoladi (superadmin pulni o'tkazishi uchun).
- `GET /owner/invoices`, `/owner/finance/ledger`, `/owner/finance/wallet`, `/owner/payouts`, `/owner/payments` da `page`
  (Laravel sahifasi) OpenAPI'da ham yozilgan (P2-30). Pul summalari bu yangi endpointlarda ikki xonali satr; eski
  `GET /owner/finance` balanslari va hisob-faktura summalari (`/owner/invoices`, `/owner/subscription`) v1 qoidasiga ko'ra
  son bo'lib qoladi.
