# Kuryer ilovasi: shartnoma fiksturalari (Phase 7, K1 va K2)

`docs/PHASE7_PLAN.md` 7.1–7.4 (K1) va `docs/PHASE7_K2_PLAN.md` 2 (K2: naqd pul va daromad) uchun **muzlatilgan shartnoma**. Har javob va har rad sababi uchun
bitta JSON fayl. Backend (K1-S1, K1-S2), kuryer ilovasi (Dart modellari va soxta server), panel va Mini App shu
fayllarga qarshi quriladi. Fayllar qo'lda tahrirlanmaydi: shartnomani faqat S0 qatori o'zgartiradi (K3-S0
o'z fayllarini qo'shadi).

## Fayl nomi

`<soha>.<amal>[.<holat>][.<status>.<sabab>].json`

- `courier.*`: `/api/v1/courier/*` (kuryerning o'zi). `dispatch.*`: `/api/v1/dispatch/*` (xodim).
- `pos.*`: `/api/v1/pos/courier-cash*` va `/pos/shifts/{uuid}/courier-cash` (kassa). `order.*`: buyurtmaning umumiy holat yo'li.
- `error.*`: har yo'lga tegishli umumiy radlar (401, bayroq o'chiq, `not_courier`, ruxsat yo'q, noto'g'ri yo'l 404,
  kalit yo'q, 422, 426, 429, 501). `dispatch.delivery.409.version_conflict`: yetkazish ustidagi har xodim yozuviga.
- `event.*`: Reverb hodisalari. `push.*`: FCM `data`.
- Statussiz nom = 200. `courier.sync.result.rejected.<sabab>`: 200 javob ichidagi bitta rad etilgan amal.

## Fayl ichi

API fiksturasi:

```json
{"name": "...", "request": {"method", "path", "query", "headers", "body"}, "status": 200, "response": {...}, "note": "..."}
```

`response` butun konvert: `{success, message, data}`. Rad: `{success: false, message, data: {reason, ...}}`.
**Rad javobida `data` doim obyekt**: ruxsat yo'q 403 va 429 da sababsiz `{}`, hech qachon `[]` (`courier.envelope`).
Bugungi API bilan bir xil qolgani: 401 konvertsiz (`{message}`), 422 da `errors` yuqori darajada ham takrorlanadi.
Kassaning PIN sessiyasi ikkala guruhda ham 403 `staff_session_not_allowed` (ilova bunday tokenga ega bo'lmaydi, shuning
uchun fiksturasi yo'q). `sync` tanasi 64 KB dan oshsa nginx 413 `payload_too_large` beradi: ilova to'plamni bo'lib yuboradi.

**Radlar uchun yagona manba shu fayllar.** `openapi.json` da rad tanalari bitta umumiy `ErrorResponse` sxemasiga
yig'iladi (`reason` ro'yxati va qo'shimcha maydonlar unda yo'q), shuning uchun har rad sababining nomi, statusi va
`data` maydonlari faqat shu papkada muzlatilgan; mijozlar (Dart, TS) radlarni shu fayllardan o'qib modellashtiradi.

Hodisa: `{name, channels[], event, data}`. Push: `{name, channel_id, ttl_s, data}` (`data` qiymatlari satr).

## Qoidalar (har javob uchun)

1. **Yo'q maydon yo'q**: bo'lmasligi mumkin bo'lgan maydon doim bor va `null` (`ingest`, `gps`, `cash`, `fail`,
   `earning`, `customer`, `dropoff`, `handover`, `offer_expires_at`, ...). Kalit to'plami o'zgarmaydi.
2. **Pul** o'nlik satr: `"85000.00"`. **Vaqt** ISO 8601, UTC, mikrosoniya bilan: `"2027-01-15T09:00:00.000000Z"`.
   Kunlar (`from`, `to`) restoran vaqt mintaqasida `YYYY-MM-DD`.
3. Odam id'si butun son; yetkazish, buyurtma, smena, muammo UUID. `order_code` buyurtmaning qisqa kodi.
4. Tasdiqlash kodi hech bir javobda, hodisada, pushda yo'q.
5. `Delivery` hamma joyda bir xil shakl (`courier.delivery`). Xodim javoblarida unga `courier {id, name} | null` va
   `last_contact_s | null` qo'shiladi (`dispatch.deliveries`); xodim mijoz va manzilni doim ko'radi. Kuryerga:
   - taklifda (`offered`) `customer: null`, manzil va pul ko'rinadi (masofani ilova nuqtalardan hisoblaydi);
   - ovqat yo'qolgan deb belgilansa `food_lost_at` (`times.returned_at` qaytganda ham, yo'qolganda ham yoziladi) va shu kuryer hisobiga
     yozilgan bo'lsa `food_lost_charged` (`courier.delivery.food_lost`); xodim javobida `food_lost_charged` doim `null`;
   - bekor qilingach darhol, topshirilgach `times.ended_at` dan 2 soat keyin va tarixda `customer` ham `dropoff` ham `null`.
6. Sabab ro'yxatlari (`decline_reasons`, `fail_reasons`) kod; matn ilovada (uz/ru/en).
7. Yozuvchi har so'rov (sync'dan tashqari) `Idempotency-Key` bilan; sync'da har amalning o'z `op_id` si.
8. Sync javobida yuqori darajada `server_time`: ilova soat farqini o'zi hisoblaydi, `clock_skew` holati yo'q. Takror
   `op_id` saqlangan natijani `data` si bilan qaytaradi (`courier.sync.result.repeated`). `me.server_time` 304 da kelmaydi:
   ilova oxirgisini saqlaydi, farqni doim `sync` javobidan oladi. Boshqa kuryer ishlatgan `op_id`: `not_assigned`, uning
   natijasi hech qachon qaytmaydi.
9. `shift/start`: `notifications_enabled` ixtiyoriy; `notifications_required` faqat u aniq `false` va restoran `offer`
   rejimida bo'lganda. `tracking_required` faqat `location_enabled` aniq `false`
   bo'lsa, restoran kuryerlarini kuzatsa va joylashuv majburiy bo'lsa.

10. **Faol ro'yxat**: yakunlanmagan va bo'shatilmagan yetkazishlar, bekor qilingan-u ovqati qaytmagani
    (`return_pending`) va tasdiqlanmagan topshirishdagi eski kuryerniki. Tarix `times.ended_at` kunlari bo'yicha.
11. **`handover`** (`flags.handover_pending` paytida, aks holda `null`): topshirishdagi boshqa kuryer. `role: from` = ovqatni
    undan oling (`courier.delivery.handover_pending`, yangi kuryer), `role: to` = unga bering
    (`courier.delivery.handover_from`, eski kuryer: mijoz va manzil `null`, amallari `not_assigned`).
    `handover_pending: true` va `handover: null` (holat `picked_up`): oldingi ovqat yo'qolgan yoki qaytgan, kuryer (o'shaning o'zi ham) keyingisini filialdan oladi: ilova `accepted` dagi
    kabi "Filialdan oling" deydi, `picked_up` yuboriladi va limit yana so'raladi (rad etish yo'q).
12. **Qurilma**: `shift.this_device: false` = smena boshqa telefonda (`courier.me.other_device`), `takeover: true` taklif
    qilinadi. Sync'da 403 `device_mismatch` (o'sha holat, `takeover: true`) va `device_invalid` (qayta kirish): ikkalasida
    ham hech narsa qo'llanmaydi, **navbat saqlanadi**. Sync uchun ochiq smena shart emas.
13. **Xodimning yetkazish ustidagi yozuvi** faqat `{uuid, state, version}` qaytaradi (mijoz ma'lumotisiz); sahifa ro'yxatni
    qayta o'qiydi. So'rovda ixtiyoriy `version`; eskirgan bo'lsa 409 `version_conflict` hozirgi `version` va `state` bilan.
14. **Oflayn kodsiz topshirish** qo'llanadi va belgilanadi (`courier.sync.offline_no_code`, `flags.disputed`); onlayn
    `confirmation_required`.

### Naqd pul (K2)

15. **Balans ishorasi**: musbat = kuryer restoranga qarz, manfiy = restoran kuryerga qarz (oldindan to'lagan yoki haqi). `held` =
    qo'lidagi, puli hali yozilmagan mahsulot. `limit` = hozir amal qiladigan limit, `limit_own: true` = kuryerning o'ziniki.
16. **`entries[].amount` ishorali**, `balance_after = oldingi balance_after + amount`. Yozuv o'chmaydi va o'zgarmaydi. `type` ro'yxati
    o'sishi mumkin: ilova noma'lum turni yiqilmay ko'rsatadi (summa va vaqt bilan); muammo `reason` va `decision` ham shunday.
17. **Summa so'rovda ham o'nlik satr**, musbat, tiyingacha. Ko'p summa radida `max` = hozir mumkin bo'lgan eng katta summa
    (`exceeds_due`, `exceeds_credit`, `exceeds_balance`); `not_enough_cash` da `expected_cash` = kassadagi naqd.
18. **`busy` (409)**: hisob band, hech narsa yozilmagan; **o'sha kalit** bilan qayta yuboriladi. `sync` da bu `retry`.
19. **`cash_limit` (409)**: `due` = avval to'lanadigan summa. `assign_first: true` = buyurtma kuryerga hali biriktirilmagan (rad butun amalni
    qaytardi): avval biriktiring, pulni oling, keyin olib ketish. Umumiy holat yo'lida ham shu maydonlar (`order.status.409.cash_limit`).
    **`delivery_uuid` `null` bo'lishi mumkin**: yetkazish shu amalning o'zida yaratilgan va u bilan qaytarilgan. Mijoz buyurtma va
    `courier_id` bo'yicha davom etadi, `delivery_uuid` ga tayanmaydi.
20. `couriers_live[].cash_balance` **1-qoidadan istisno**: kalit faqat pul hisobi yuritilganda va so'ragan xodimda
    `courier_cash.manage` bo'lsa bor (`dispatch.couriers_live.cash`).
21. **Kassa yo'llari kassa konvertida**: kalitsiz yozuv 428 `idempotency_key_required`, menejer PIN tasdig'i `approval_token`. Kassa
    bootstrap'ida `features.courier_app`: `false` bo'lsa ilova bu yo'llarni so'ramaydi.
22. `/pos/shifts/{uuid}/courier-cash` X/Z hisobotidan **alohida**: hisobot uni kutmaydi, u yiqilsa smena baribir yopiladi.
23. **`charge`** (qo'lda qarz): `order_uuid` ixtiyoriy; buyurtma bilan bir marta, keyin 409 `already_charged` (`non-cash` bo'lgan buyurtma ham).
    Xato qarz `shortage` bilan yopiladi. Yo'qolgan ovqat topilsa uning qarzi ham `adjustment` bilan (manfiy) qaytariladi. `non-cash` va `charge` uchun buyurtma `entries[].order_uuid` da (`order_code` bilan birga `null`).
24. **Bitta hikoya**: K7M2QX namunalari `delivery_fee` rejimida, limit 0: naqd 85000, haqi 10000, olishdan oldin 75000. Jurnal, `due` va
    balanslar shu formuladan (`docs/PHASE7_PLAN.md` 5.4); yangi namuna ham shunga mos bo'lsin.
25. **Joylashuv** (`courier.locations*`): sessiya emas, `ingest.token`; `Idempotency-Key` yo'q. Yaroqsiz nuqta rad emas, `accepted` ga kirmaydi; ilova har 200 da to'plamni unutadi.
    nginx'ning 429 va 503 ida `data` yo'q, `error` bor: ilova bu yo'lda faqat holat kodiga qaraydi. `still: true` = oxirgi nuqta hozir ham to'g'ri.
26. **Kuzatuv** (`order.tracking.*`): ekran `state` ga qarab chiziladi, har holatga bitta fayl. `position` faqat `delivering` va `arrived` da, u yerda ham `null` bo'lishi mumkin
    (`*.withheld`: kuryer boshqa mijozning eshigi yaqinida; bu "signal yo'q" emas, sahifa so'zlarni xaritasiz yozadi); `pickup` = buyurtma chiqqan filial joyi, faqat `position` bilan birga
    (filialning joyi kiritilmagan bo'lsa u paytda ham `null`): sahifa xarita uchun `/catalog` ni o'qimaydi. Noma'lum `state` = `unavailable` dek.
    `position.visible_s`: yoshi shundan oshgan nuqtani sahifa o'zi yashiradi (odatda 120; server telefonlarni sekinlatsa kattaroq). ETag `age_s` dan boshqa hammasini va bosim darajasini qamraydi.
27. `couriers_live[].mock_location`: 1-qoidadan ikkinchi istisno, kalit faqat `true` bo'lganda bor (`dispatch.couriers_live.tracking`).
28. `/dispatch/settings` dagi `courier_gps`: 1-qoidadan uchinchi istisno, kalit faqat `true` bo'lganda bor (`dispatch.settings.tracking`); faqat o'qiladi. Panel `tracking_required` va
    `track_idle` ni shunda taklif qiladi. `tracking_required` standart `false`.

25. **Buyurtmaning ikkinchi ovqati**: yo'qolgan ovqat o'rniga yangisi chiqqan, keyin birinchisi topshirilgan bo'lishi mumkin. Ikkinchisi turgan kuryerga yetkazish
    `canceled` + `return_pending` bo'lib keladi (faol ro'yxatda, `returned` amali bilan); xodimga `delivered`, `held=1` ro'yxatida, `handover` = kimda turgani.
26. **`lost_then_delivered`** qarorlari savolga javob: `dismiss` = yo'qolgani topilgan, `cash_kept` = boshqa ovqat edi. Mijozning puli qaytarilgan bo'lsa `cash_kept` o'rnida
    `cash_returned` keladi. Matnni `reason` bilan birga tanlang.

## Shaklni solishtirish (testlar)

Ikki JSON qiymat bir xil shaklda, agar rekursiv: obyektlarning kalitlari aynan bir xil; ro'yxat elementlari
fiksturaning birinchi elementi shaklida (bo'sh ro'yxat har ro'yxatga mos); skalyarlar bir xil JSON turida (butun va
kasr son bitta tur). `null` har narsaga mos (kalit baribir solishtiriladi).

- PHP: `Tests\Support\CourierContract::assertMatches('courier.me', $response->json())`.
- Spetsifikatsiya: `tests/Feature/Courier/ContractSpecTest` `openapi.json` dagi javob sxemalarini shu fayllarga
  solishtiradi; `ContractFixturesTest` fayllarning o'zini (har rad sababi, har enum qiymati, `Delivery` shakli).
- Dart: `courier/packages/courier_data` modellarining `fromJson` testlari shu fayllarni o'qiydi.

## Nima bor, nima yo'q

K1: `me`, smena, ro'yxat, tafsilot, `accept`, `decline`, `sync`; `/dispatch/*` ning jonli ro'yxati, smenani yopish,
yetkazishlar, qayta biriktirish, olib ketish, bo'shatish, muvaffaqiyatsiz yetkazish, kodsiz topshirish, qaytish,
muammolar, sozlamalar. `courier.me.tracking` K2 (`cash`) va K3 (`ingest`, `gps`) maydonlarining to'ldirilgan shakli.

K2: `/courier/cash`, `/courier/earnings`, `/dispatch/cash/*`, `/dispatch/earnings` (kuryerlar haqi, "to'landi" belgisi va uni bekor qilish), `/pos/courier-cash/*`, `/pos/shifts/{uuid}/courier-cash`, `courier.cash_changed`,
`cash_received` va `cash_paid_out` pushlari, uch muammo sababi (`over_limit`, `cash_unsettled`, `lost_then_delivered`) va `cash_settled` qarori.
**Qurilmagan yo'l 501 `not_implemented` qaytaradi** (`error.501.not_implemented`; ro'yxati `ContractRoutesTest::NOT_BUILT` va
`CashTillContractTest::NOT_BUILT`). K2-S3 gacha K1 yo'llarida hech narsa o'zgarmaydi: `me.cash` `null`, `due_at_pickup` 0, `returned` ning
`result: lost` qiymati 422 `decision_not_allowed`, `override_limit` e'tiborga olinmaydi, `cash_limit` va `cash_in_hand` qaytmaydi.

K3 (S0, shakl muzlatilgan): `/courier/locations`, `/orders/{uuid}/tracking`, `push.location_lost`, `mock_location`, `shift/start` da `location_enabled`. Ikkala
yo'l K3-S5 da qurildi. Kuzatuv o'chiq (server yoki restoran) bo'lsa `ingest` va `gps` `null`, joylashuv 401 `ingest_invalid`, mijozga `unavailable`.
