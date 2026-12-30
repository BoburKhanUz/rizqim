# RIZQIM kuryeri: server shartnomasi

2-bosqich, 2A ([reja](PHASE8_COURIERS_PLAN.md), 5 va 9). Kuryer ilovasi (2C), qidiruv (2B2) va boshqaruv markazi (2D) uchun.
Kodda `fleet`, odamga "RIZQIM kuryeri".

**Kalit.** `FLEET_ENABLED` (sukut bo'yicha o'chiq). O'chiq bo'lsa `/v1/fleet/*` 404 `not_found` beradi va qolgan hamma narsa bugungidek.
`TENANT_RLS=1` siz yoqilmaydi (`app:check-production`).

**Boshlangani tugaydi.** Kalit o'chganda yoki kuryer bloklanganda ovqati qo'lida bo'lgan kuryer (`picked_up`, `at_customer`, qaytarilmagan
`failed`, qaytarilishi kerak `canceled`) shu bitta yetkazishni tugatadi. Unga ochiq: `GET me`, `GET deliveries`, `GET deliveries/{uuid}`,
`POST sync`, `POST shift/end` (ovqat qo'lida ekan 409 `active_deliveries`), chiqish, push va `/auth/refresh`. Qolgan yo'llari 404 `not_found`:
bu chiqarib yuborish emas. Faqat shu yetkazish ko'rinadi, boshqasi va tarix yo'q. Oxirgi amaldan keyin 404 (kalit o'chiq) yoki 401 (bloklangan):
ilova navbatini bo'shatib chiqadi. Kimdadir ovqat bor ekan, kalit o'chiq bo'lsa ham boshqalar 404 o'rniga 401 yoki 403 `not_courier` oladi.

## Kirish

Bugungi yo'l: `POST /auth/phone/send-code`, keyin `POST /auth/phone/verify`. Yangi maydon bitta:

```json
{"phone": "+998…", "code": "…", "account": "staff", "fleet": true, "device": {"type": "courier", "uuid": "…", "name": "…", "platform": "android"}}
```

- `fleet: true` faqat `device.type: courier` bilan ishlaydi. Yubormagan (eski) ilova RIZQIM hisobini ko'rmaydi: 403 `staff_account_not_found`.
- Javobda `user.role: "fleet_courier"`, `store: null`, `device.store_id: null`. Ilova yo'lni shunga qarab tanlaydi: `/courier/*` yoki `/fleet/courier/*`.
- Restoranda ham ishlasa: 409 `account_selection_required`. Ro'yxatda RIZQIM hisobi `role: "fleet_courier"`, `role_label: "RIZQIM kuryeri"`,
  **`store: null`** (bugungi ilova `store` ni majburiy deb o'qiydi). Tanlash `POST /auth/phone/select-account`, yana `device.type: courier`.
- Yangilash (`/auth/refresh`), chiqish (`/auth/logout`, `/logout-all`) va push (`PUT`, `DELETE /devices/{uuid}/push-token`) bugungidek.
  Boshqa har qanday yo'l bu tokenga 401 beradi, jonli kanallar ham.
- Bloklangan kuryer: hamma tokeni o'chadi (401), qayta kirolmaydi: to'g'ri koddan keyin 403 `account_blocked` (kod noto'g'ri bo'lsa odatdagi 422, eski ilovaga `staff_account_not_found`). Ovqati qo'lida bo'lsa tokeni u topshirilguncha
  yoki qaytarilguncha yashaydi (yuqorida); `GET me` da `courier.state: "blocked"`. Chiqib ketsa qayta kirolmaydi.
- **Bloklanguncha yuborilmagan "Oldim".** Bloklanganda qabul qilgan buyurtmasi bo'lsa u darhol restoranga o'tadi, sessiya esa (oxirgi qabul qilgani sal oldin o'tgan bo'lsa ham) restoranga
  o'tganidan keyin yana 60 daqiqa (`fleet.shift.blocked_word_min`) o'sha bir necha yo'l bilan ochiq turadi: telefon internetsiz bosilgan "Oldim" ni yubora oladi
  (hal qilish qoidasi pastda, "Buyurtma restoranga o'tgan"). Bloklanganidan 60 daqiqa o'tsa (buyurtma restoranga o'tolmay qolgan bo'lsa ham) va ovqat qo'lida bo'lmasa `fleet:tick` chiqaradi;
  shu orada `shift/end` qilsa tokenlari o'sha zahoti o'chadi. Ovqat bloklangan kuryerda bo'lsa, topshirilguncha boshqaruv markazining "Diqqat talab qiladi" ro'yxatida turadi (`fleet_blocked_food`). Ma'lum chegara: telefon bundan uzoq aloqasiz qolsa, "Oldim" yetib kelmaydi.

## Yo'llar

Hammasi `/v1/fleet/courier/` ostida. So'rov, javob, `ETag`/304 va `Idempotency-Key` `/courier/*` niki bilan bir xil; farqi jadvalda.

| Yo'l | `/courier/*` dan farqi |
|---|---|
| `GET me` | `courier.store`, `courier.branch`, `ingest`, `gps`, `cash` = `null`; `courier.kind: "fleet"`, `courier.state: "new"\|"approved"`; `settings.confirmation: "none"` (kodni har yetkazishning o'z `confirmation` i aytadi) |
| `POST shift/start` | `ingest`, `gps` = `null`; joylashuv so'ralmaydi |
| `POST shift/end` | naqd yo'q: `cash_in_hand` chiqmaydi. Qabul qilingan, olinmagan buyurtma restoranga qaytadi |
| `GET deliveries` (`scope`, `from`, `to`, `cursor`) | har yetkazishda `store: {"name": "…"}`. Hamma restoranniki bitta ro'yxatda; tarix kunlari Toshkent vaqtida |
| `GET deliveries/{uuid}` | `store`. O'ziniki bo'lmagani 404 `not_found` |
| `POST deliveries/{uuid}/accept`, `/decline` | bir xil. Rad etilgan yoki javobsiz qolgan buyurtma shu kuryerga qayta taklif qilinmaydi |
| `GET earnings` (`from`, `to`) | hamma restoranniki birga, kunlar Toshkent vaqtida; pastda |
| `POST sync` | bitta to'plamda bir necha restoran bo'lishi mumkin; `results[].delivery.store` |

**`earning`** (ro'yxat, bitta yetkazish, `sync` javobi): `"10200.00"`, so'm, satr. Taklifdayoq bor: yo'l keltiradigan haq; topshirilgach yoki
olib ketilgandan keyin bekor bo'lsa yozilgan haq (o'sha summa). `null`: olib ketilmasdan bekor qilingan yoki kuryerniki bo'lmay qolgan.

**`GET earnings`**: `from`, `to` = `YYYY-MM-DD` (ikkalasi ham kiradi; bo'lmasa oxirgi 30 kun; ko'pi 90 kun, oshsa 422). `ETag` yo'q.

```json
{"success": true, "message": "OK", "data": {"total": "30600.00", "paid": "0.00", "unpaid": "30600.00", "deliveries": 2, "cash_collected": "0.00",
 "days": [{"date": "2027-03-01", "deliveries": 1, "amount": "10200.00"}, {"date": "2027-03-02", "deliveries": 1, "amount": "20400.00"}]}}
```

`deliveries` faqat topshirilganlari; `total` va `amount` da olib ketilib, topshirilmagan yo'l haqi ham bor (shu misolda 2-mart). Haq
yozilmagan kun ro'yxatda yo'q, eskisi birinchi. `cash_collected` doim `"0.00"`. `paid` — shu kunlar haqidan RIZQIM o'tkazib bo'lgani (haftalik to'lov ro'yxatida
"to'landi" deb belgilangan), `unpaid` = `total` − `paid`.

`payment.cash_to_collect` doim `"0.00"`: naqd buyurtma RIZQIM kuryeriga berilmaydi.
Bir vaqtda bitta buyurtma; muddatlar RIZQIM niki (`config/fleet.php`): taklif 40 s, eshikda kutish 600 s, qaytarish 1200 s.

Yo'q: `/cash`, joylashuv yuborish (`/courier/locations`), jonli kanal. Taklif push bilan keladi (`offer`), ilova smenada
ro'yxatni `ETag` bilan 15 soniyada bir so'raydi. Joylashuv yo'q ekan, mijoz kartada kuryer nuqtasini ko'rmaydi (`no_signal`).

## Kodlar (yangilari)

| `data.reason` | HTTP | Matn |
|---|---|---|
| `fleet_not_approved` | 403 | Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz. (faqat `GET me` ochiq) |
| `return_not_confirmed` | 409 | Avval ovqat qaytganini tasdiqlang. (kuryer ovqatni qaytardi, restoran tasdiqlamay turib o'z kuryeriga bersa) |
| `payment_canceled` | 409 | Buyurtma to'lovi bekor bo'lgan. Olib ketmang. (restoran kuryer nomidan "Oldi" ni bossa) |
| `store_shift_open` | 409 | Restorandagi smenangiz ochiq. Avval uni tugating. |
| `fleet_shift_open` | 409 | RIZQIM kuryeri smenangiz ochiq. Avval uni tugating. (`POST /courier/shift/start` da) |
| `fleet_courier` | 409 | Buyurtmani RIZQIM kuryeri olib ketadi. (restoran qabul qilingan yoki olib ketilgan buyurtmani boshqaga bersa yoki olib qo'ysa; ovqat restoranga qaytgach mumkin) |

Qolgani `/courier/*` niki: `not_courier`, `not_found`, `not_assigned`, `offer_expired`, `already_picked_up`, `active_deliveries`,
`shift_on_other_device`, `device_mismatch`, `device_invalid`, `notifications_required`, `app_outdated`. `sync` da begona yoki yo'q `uuid`:
`rejected`, `not_assigned`, `delivery: null`.

**To'lov qaytgan** (qabul bilan olish orasida Payme yoki Paylov to'lovni bekor qildi): `picked_up` ga `rejected`, `not_assigned`, `delivery: null` va
`data: {cause: "payment_canceled", message: "Buyurtma to'lovi bekor bo'lgan. Olib ketmang."}`: ilova shu gapni ko'rsatadi (boshqa tilda `cause` bo'yicha). Buyurtma restoranga qaytadi, kuryer bo'sh. Bosmasa ham
bir daqiqada `fleet:tick` oladi (push `released`). Oflayn bosilgan `picked_up` o'tadi: ovqat ketib bo'lgan.

**Buyurtma restoranga o'tgan** (kuryer kech qoldi yoki buyurtma olib qo'yildi): `picked_up` ga `rejected`, `not_assigned`, `delivery: null` va
`data.message: "Bu buyurtma endi sizda emas. Ovqatni olmang."`. Internetsiz bosilgan bo'lsa ovqat allaqachon unda:
`"Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling."`.
Bitta istisno: "Oldim" **internetsiz**, buyurtma restoranga o'tishidan **oldin** bosilgan bo'lsa ovqat kuryerda, op `applied`: buyurtma yana uniki, haq ham.
Shart: restoran uni hali o'zi olib chiqmagan (`on_the_way` emas), bekor qilinmagan; kuryer uni rad etmagan va bu orada boshqa buyurtmani qabul qilmagan.
To'lovi qaytarilgan buyurtma ham shunday: ovqat kuryerda, op `applied` (yopilgan yoki bekor qilingan buyurtmada emas).
Vaqtga boshqa internetsiz oplarga qancha ishonilsa shuncha ishoniladi (`sent_at` farqi, qabuldan oldin va kelajakda bo'lmaydi, 72 soatlik chegara). Boshqa
buyurtma faqat taklif qilingan bo'lsa u keyingi kuryerga o'tadi. Menejer va egaga bitta xabar: "RIZQIM kuryeri ovqatni oldi, o'zingiz yetkazmang."

**"Tayyor" dan oldin.** Kuryer qabul qilgan, lekin ovqat tayyor deyilmagan bo'lsa buyurtma holati o'zgarmaydi (`preparing`, `courier_id` yo'q):
oshxona "Tayyor" ni bosa oladi. Kuryer buyurtmaga "Tayyor" bilan yoziladi (`courier_assigned`). "Oldim" undan oldin ham o'tadi.

## Qidiruv (2B2)

Bir buyurtmaga bitta qidiruv: restoran "RIZQIM yetkazadi" ni tanlagan, buyurtma oldindan to'langan bo'lsa qabul qilingan zahoti; keyin
to'lansa to'langan zahoti. Naqd buyurtmani boshidan restoran yetkazadi.

- Nomzod: tasdiqlangan, smenada, `fleet_couriers.zone_id` buyurtma filiali hududida, bo'sh, shu buyurtmani rad etmagan. Eng uzoq kutgani birinchi
  (qabul qilib kelmagani ham navbat oxiriga o'tadi).
  Bittasi so'raladi, 40 s; hammasi 180 s. Nomzod yo'q: kutilmaydi, darhol restoranga. Qidiruv ketayotganda smenaga chiqqan yoki bo'shagan ham hisobda.
- Ketma-ket 2 taklifga javob bermagan kuryerga taklif bormaydi, ilovasi serverga murojaat qilguncha.
- Restoranga **bir marta va butunlay** o'tadi (`deliveries.current_provider: store`, `provider_reason`): `nobody` (topilmadi), `gone` (kuryer olishdan
  oldin tushib qoldi), `late` ("Tayyor" va "qabul + 15 daqiqa" ning keyingisidan 5 daqiqa o'tdi; restoran "Tayyor" ni umuman bosmasa qabuldan 60 daqiqa keyin), `debt` (o'z hisobiga pul oladigan restoran qarz
  chegarasida: qidiruv boshlanmaydi), `own` ("Kim yetkazadi" o'zgartirildi:
  xabar yo'q); restoranning o'zi olgan bo'lsa bo'sh.
- Restoran xodimi qidiruv paytida "Yo'lga chiqdi" ni bossa buyurtma uniki, taklif qaytarib olinadi.

**Restoran ko'radi.** `GET /staff/orders`, `/staff/orders/{uuid}` va kassadagi onlayn buyurtmada `fleet` (boshqa buyurtmada kalitning o'zi yo'q):

| `state` | `text` | `name`, `phone` |
|---|---|---|
| `searching` | RIZQIM kuryeri qidirilmoqda | `null` |
| `found` | RIZQIM kuryeri: Ism, telefon | kuryerniki (mijoz telefonini ko'rmaydigan xodimga `null`) |
| `yours` | Kuryer topilmadi, o'zingiz yetkazing | `null` |

Botning buyurtma kartasi yuborilgach o'zi yangilanmaydi: unda qidiruv paytida "RIZQIM kuryeri chaqirildi" turadi (kuryer topilgach ham to'g'ri).

`yours` bo'lganda menejer va egaga bitta xabar (Telegram, push) boradi: manzil va telefon bilan. **Mijoz ko'radi** (o'z buyurtmasida, ovqat chiqquncha):
`fleet: {state, text}`: `searching` "Kuryer qidirilmoqda", `found` "Kuryer kelmoqda", `store` "Buyurtmani restoran o'zi yetkazadi". Narx o'zgarmaydi.

**Mijoz ma'lumoti** topshirilgandan 2 soat keyin yopiladi; `failed` da ovqat qaytarilgan vaqtdan (`times.returned_at`), restoran hal qilmagan bo'lsa ham.

## Server ichida (2B2, 2D uchun)

`App\Domain\Fleet\FleetAssignments`; hammasi buyurtma qulfi ostida (tartib: buyurtma, yetkazish, `fleet_assignments`, smena, kuryer):

- `offer(Order, User, int $seconds): FleetOffer`: `OFFERED`, `ORDER_REFUSED` (buyurtma bunga yaramaydi: naqd, to'lanmagan, restoran o'zi
  olib boradi, band) yoki `COURIER_REFUSED` (boshqasini so'rang: smenada emas, band, bloklangan, rad etgan). Buyurtmada
  `orders.delivery_by = 'rizqim'` bo'lishi shart.
- `release(Order, …, ?int $courierId): bool`: hali qabul qilinmagan taklifni oladi. `drop(Order, ?int $courierId): bool`: qabul qilinganini ham,
  olib ketilgunicha.
- `Events\FleetCourierGone`: buyurtma kuryersiz qoldi (qidiruvda keyingisi so'raladi, qabul qilingan bo'lsa restoranga o'tadi).
- `Chain\DeliveryChain`: kim yetkazishi, navbat bilan (`RizqimCouriers`, `StoreItself`). Noor yoki Yandex `Chain\DeliveryProvider` ni bajaradigan yangi
  klass va `PROVIDERS` dagi bitta qator bo'ladi. Haqiqat `deliveries` qatorida; aniq vaqtda `LookAtDeliveryChain` ishi qaraydi, u yo'qolsa `fleet:tick`.
- `fleet:tick` (har daqiqa; kalit o'chiq bo'lsa oxirgi buyurtma va smena tugaguncha): muddati o'tgan takliflar, to'lovi qaytgan buyurtmalar va
  yopilmagan smenalar. Kalit o'chiq bo'lsa olinmaganini restoranga qaytaradi, smenalarni yopadi. Aniq soniyada qaytarish kerak bo'lsa qidiruv o'zi `release` qiladi.
- `FleetCouriers::register(name, phone, consentVersion)` (telefonni SMS bilan tekshirish chaqiruvchining ishi), `approve`, `block`. `block` ovqati qo'lida
  bo'lganni o'sha zahoti chiqarmaydi, qabul qilgan buyurtmasi bo'lganni bir soatdan keyin chiqaradi; telefon begona qo'lda bo'lsa ustiga `TokenService::revokeAllForUser`.
