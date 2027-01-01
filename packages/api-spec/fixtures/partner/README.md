# Hamkor ilovasi: shartnoma fiksturalari (Phase 8, H0–H2)

`docs/PHASE8_PLAN.md` 6.2 va 6.3 ning H0, H1 va H2 to'lqinlari uchun **muzlatilgan shartnoma**: yangi buyurtma signali, ilova boshlanishi, bekor qilish, pauza, "Bugun", signal SMS'i. Har javob,
har rad sababi, har hodisa va har push uchun bitta JSON fayl. Backend (H0-S1), hamkor ilovasi (Dart va Kotlin), panel
va kassa shu fayllarga qarshi quriladi. Shartnomani faqat S0 qatori o'zgartiradi. Telefon aslida nima yuborishi va nimani kutishi: `partner/mobile/ALERT_NOTES.md`, "Server contract"; reja
bilan farq qilgan joyda o'sha fayl ustun.

## Fayl nomi

`<soha>.<amal>[.<holat>][.<status>.<sabab>].json`

- `alerts.*`: `/api/v1/staff/alerts*`. `pos_alerts.*`: `/api/v1/pos/order-alerts/*`. `subscriptions.*`, `away.*`:
  `/api/v1/me/order-alert-*`.
- `app.*`: `/api/v1/staff/app/bootstrap`. `orders.cancel_preview.*`: `/api/v1/staff/orders/{uuid}/cancel-preview`.
  `orders.status.409.stale`: mavjud `POST /api/v1/staff/orders/{uuid}/status` ning ixtiyoriy `expect_status` maydoni;
  `orders.status.409.stale_refund`: ixtiyoriy `refund` va `paid_amount` maydonlari.
- H2: `pause.start.*`, `pause.end*`: `POST` va `DELETE /api/v1/owner/branches/{id}/pause`; `branches.list`: mavjud
  `GET /api/v1/owner/branches` ning yangi `pause` maydoni; `stop_list.list`: mavjud `GET /api/v1/owner/stop-list` ning yangi `closes` maydoni. `today*`: `/api/v1/partner/today`. `day_story*`: mavjud
  `GET /api/v1/owner/reports/day-story` ("Kechagi kun"; `partner_app` bayrog'iga bog'liq emas). `alert_settings.*`, `sms_phones.*`:
  `/api/v1/partner/alert-settings*`.
- `error.*`: har yo'lga tegishli umumiy radlar (401, bayroq o'chiq, PIN sessiyasi, ruxsat yo'q, 422, 429).
- `event.*`: Reverb hodisalari. `push.*`: FCM `data`.
- Statussiz nom = 200.

## Fayl ichi

API: `{name, request: {method, path, query, headers, body}, status, response, note}`; `response` butun konvert. Hodisa:
`{name, channels[], event, data, note}`. Push: `{name, android: {priority, ttl_s}, data, note}` (`data` qiymatlari satr).

**Radlar uchun yagona manba shu fayllar**: `openapi.json` da rad tanalari umumiy `ErrorResponse` ga yig'iladi.

## Qoidalar

1. **Yo'q maydon yo'q**: bo'lmasligi mumkin bo'lgan maydon doim bor va `null`. Kalit to'plami o'zgarmaydi.
2. **Vaqt** ISO 8601, UTC, millisekund bilan: `"2027-01-15T08:00:15.250Z"`. So'rovda har qanday mintaqa bo'ladi, lekin
   mintaqasiz vaqt 422. Push'dagi `sent_at` faqat o'lchov uchun: telefon uni o'z soati bilan solishtirmaydi.
3. `alert_id` butun son, hech qachon qayta ishlatilmaydi; push'da u satr. Buyurtma va qurilma UUID.
4. `ring` ning `seq` i signal umri davomida qat'iy o'sadi (1 dan) va hamma telefonda bir xil. `test` ning `seq` i epoch
   millisekund; unda `alert_id` yo'q, undan keyin `stop` kelmaydi, qabul jurnali ham yuborilmaydi.
5. Rad javobida `data` doim obyekt: sababsiz radda (`error.403.forbidden`, `error.429.*`) bo'sh obyekt `{}`.
6. `Idempotency-Key` ilova yo'llarida yo'q: har so'rovni takrorlash zararsiz. Faqat `/pos/order-alerts/*` uni qabul qiladi
   (ixtiyoriy, hamma `/pos` o'zgarishlaridek).
7. Mijozning ismi, raqami, manzili hech bir javobda, hodisada, pushda yo'q. Push matnida buyurtma kodi, do'kon yoki
   filial nomi va javob bergan **xodimning** ismi bo'ladi. **Summa hech qaysi push matnida yo'q** (Google orqali o'tadi va
   qulf ekranida ko'rinadi). `reasons` dagi `customer_request` sabab kodi, shaxsiy ma'lumot emas.
8. `device_mismatch`: `device_uuid` chaqiruvchining hamkor ilovasi o'rnatilgan faol telefoni emas (`alerts.mute.403.*`
   fayli `mute`, `test/confirm`, `receipts` uchun bir xil).
9. **Filialning eshituvchisi**: bloklanmagan, shu filialda `orders.manage` bor, rejimi `ring` yoki `escalation`, "ishda
   emasman" emas va push tokeni bor kamida bitta faol hamkor telefoni bor **ega yoki menejer**. `away` ham, `PUT subscriptions` ham
   chaqiruvchini filialning oxirgi eshituvchisi bo'lishdan chiqarsa, 409 `last_listener` (hech narsa o'zgarmaydi).
   O'zgarishdan oldin ham hech kim eshitmayotgan filial saqlashga to'sqinlik qilmaydi.
10. **Ochiq ilova** `phone_ring_at` da chaladi, `server_time` bo'yicha (o'z soati bo'yicha emas), va faqat `ring` `true`
   bo'lsa. `ring`: shu odamning ochiq ilovasi shu signalda ovoz chiqarsinmi, pushlar bilan bitta qoida (obuna, "ishda
   emasman", eskalatsiya qadami, shu telefonda o'chirilgani). `false` signalni yashirmaydi: karta ko'rinib turadi, faqat
   ovozsiz. Maydon yo'q bo'lsa `true`. Shu signal uchun `ring` pushi kelsa ilova chaladi va ro'yxatni qayta o'qiydi.
   `alert.opened` bir necha marta keladi: signal ochilganda, telefonlar navbati kelganda (`tier` 0 dan 1 ga) va
   2-pog'onada.
11. **Bekor qilish**: ilova pulni o'zi hisoblamaydi, `text` ni ko'rsatadi. `refund` = do'kondan eng ko'p ish talab
   qiladigan yo'l (`none`, `balance`, `provider_auto`, `manual`, `store_own`), `refunds` = hamma yo'l summasi bilan;
   notanish qiymat `manual` deb olinadi. `hold_required`: tugma bosib turiladi. Javobdagi `status` keyingi so'rovda
   `expect_status` bo'lib ketadi, `refund` va `paid_amount` o'z nomi bilan, o'zgartirilmasdan. `allowed: false`: `text`
   sababini aytadi, tugma ko'rsatilmaydi.
12. **`expect_status`** mos kelmasa 409 `stale`, hech narsa o'zgarmaydi. Buyurtma so'ralgan holatda bo'lsa, `expect_status`
   nima bo'lishidan qat'i nazar 200 (takror zararsiz): kim qabul qilgani javobdagi `accepted_by` da. Bekor qilishda pul
   `refund` / `paid_amount` dagidek bo'lmasa ham 409 `stale`: `data.preview` (faqat shu holda bor) yangi oldindan
   ko'rish, uni ko'rsatib qayta tasdiqlatiladi. `POST /orders/{uuid}/assign-courier` ham `expect_status` ni oladi (rad
   shakli bir xil, muvaffaqiyatli javobi avvalgi `Order`).
13. `app.min_build` dan eski ilova faqat o'z ekranlarini yopadi: server hech bir yo'lda versiya uchun rad etmaydi.
14. **Tugmalar**: `GET /staff/orders/{uuid}` (va `.../status` javobi) dagi `next_statuses`: shu odam hozir qo'ya oladigan
   holatlar. `courier_assigned` `assign-courier` bilan, qolgani `.../status` bilan qo'yiladi. Bo'sh ro'yxat: tugma yo'q.
   Notanish qiymat ko'rsatilmaydi.
15. **Rol**: hamkor ilovasidan kirgan kassir va ofitsiant `GET /staff/alerts` da ham `app.bootstrap.403.role_not_supported`
   dagi javobni oladi (panel va Mini App'da ro'yxatni avvalgidek o'qiydi). `PUT /me/order-alert-subscriptions` da `ring`
   yoki `escalation` so'ragan kassir va ofitsiantga ham shu javob, qayerdan kirgan bo'lsa ham.
16. **Pauza**: `pause` bor = pauzada, `status` `temporarily_closed`; `pause` `null` va `temporarily_closed` = qo'lda yopilgan, unda "ochish"
   tugmasi yo'q (`pause.end.not_paused`). Qolgan vaqt `pause.until` − `server_time`; nolga yetsa "hozir ochiladi" (bir daqiqagacha) va qayta
   o'qiladi. `branches.list` da `pause` kaliti umuman yo'q bo'lsa do'konda ilova yoqilmagan: tugma ko'rsatilmaydi (1-qoidadan yagona istisno:
   eski yo'l; 21-qoidadagi `closes` ham shunday). `until_close` `working_hours.all_day` filialda taklif qilinmaydi.
   `PATCH /owner/branches/{id}` da `status` yuborilsa, uni odam tanlagan bo'ladi: pauza tugaydi va holat qoladi, `temporarily_closed` ham.
   Shuning uchun shakl `status` ni faqat odam uni tanlaganda yuboradi.
   **Ish vaqti**: `working_hours` filial amalda ishlaydigan vaqt (o'ziniki, bo'lmasa do'konniki), mijoz buyurtmasi faqat shu vaqtda
   olinadi. Kecha-yu kunduz `00:00`–`00:00` bilan yuboriladi; ikkalasi `null` = do'kon vaqti.
17. **`pause.start.404.not_found`** filial aytiladigan hamma H2 yo'lida bir xil (`today`, `alert_settings`, `sms_phones` ham).
18. **"Bugun"** raqamlari `GET /owner/reports/sales` ning shu kungi `summary` si. Notanish `by_status[].status` `label` bilan ko'rsatiladi.
   `median_seconds` `null` = hali javob yo'q (0 emas).
19. **Qo'shimcha raqam** to'liq holda faqat so'rovda; javobda doim yashirilgan (`+99890*****67`), egaga ham. Birinchi qadamda raqam
   saqlanmaydi: ilova uni ikkinchi qadamga o'zi olib boradi. 409 `phone_limit` ikkinchi qadamda ham bo'ladi.
20. **429** (`error.429.too_many_requests` shakli) `sms_phones.*` da ham: kodni qayta so'rash `resend_in` dan keyin; kutish vaqti `Retry-After`
   da (do'konning kunlik chegarasida soatlar), matndagi songa emas, shunga qaraladi.
21. **Stop-list**: `closes.products` = shu yozuv sababli sotib bo'lmaydigan taomlar (id), kassa va checkout qoidasi bilan: to'xtatilgan masalliqsiz
   qilinmaydigan taom, majburiy tanlovining oxirgi imkoni to'xtatilgan taom, ulardan tuzilgan kompleks va kombo. Bunday taomning o'z yozuvi
   bo'lmasligi mumkin: ilova uni "sotilmaydi" deb, sababi (`name`) bilan ko'rsatadi, yoqib qo'yadigan tugma bermaydi. Hamma o'lchami bilan yopiq.
   Bir taomni bir necha yozuv yopishi mumkin; yozuv o'z taomini aytmaydi. `closes.variants`: yolg'iz yopilgan o'lchamlar (bugun doim bo'sh).
   `closes` kaliti faqat `partner_app` yoqiq do'konda bor (`POST` javobida ham).
22. **"Kechagi kun"**: `reasons` yig'indisi + `other` = `difference`, tiyingacha. Notanish `kind`, `channel` yoki `unit` li sabab alohida
   ko'rsatilmaydi, summasi "Boshqa sabablar" ga qo'shiladi; notanish `state` da faqat `value` ko'rsatiladi. `date` yuborilmaydi: kechagi
   kunni server tanlaydi (filialning ish kuni boshlanadigan soati bilan). Bu eski yo'l: muvaffaqiyatda `message` bo'sh, radlarda `reason` yo'q.

## Shaklni solishtirish (testlar)

`fixtures/courier/README.md` dagi qoida. PHP: `Tests\Support\PartnerContract::assertMatches('alerts.list',
$response->json())`. Fayllarning o'zi: `tests/Feature/Partner/ContractFixturesTest`; `openapi.json` bilan:
`ContractSpecTest`; hodisa va push: `ContractEventsTest`.
