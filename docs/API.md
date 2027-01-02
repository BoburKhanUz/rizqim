# Rizqim API: qanday foydalanish

Bu hujjat ilova yozuvchi uchun: API'ga qanday kirish, ruxsatlar qanday ishlashi, xatolar qanday keladi, takroriy
so'rov, sahifalash, cheklovlar va real-time. Har bir endpoint'ning to'liq tavsifi OpenAPI spetsifikatsiyasida
(10-bo'lim). Umumiy arxitektura: [ARCHITECTURE.md](ARCHITECTURE.md).

## 1. Asosiy qoidalar

- **Manzil:** `https://<domen>/api/v1/...`. Mini App o'z domenidagi `/api/` orqali (same-origin), hamkor paneli va
  boshqa ilovalar backend domeniga to'g'ridan-to'g'ri (CORS: `CORS_ALLOWED_ORIGINS`).
- **Versiya:** hamma narsa `/api/v1` ostida. v1 ichida faqat **qo'shimcha** o'zgarishlar qilinadi: yangi endpoint,
  yangi ixtiyoriy parametr, javobga yangi maydon. Mavjud maydonni o'chirish, nomini yoki turini o'zgartirish mumkin
  emas (Mini App va yaratilgan TS/Dart klientlar shunga tayanadi). Mos kelmaydigan o'zgarish kerak bo'lsa — `/api/v2`.
  Ilova javobdagi notanish maydonlarni e'tiborsiz qoldirishi kerak.
- **Format:** JSON. So'rovda `Accept: application/json`. Rasm yuklash — `multipart/form-data`.
- **Pul:** javoblarda ikki xonali satr (`"12000.00"`) yoki son; ilova uni float bilan hisoblamasligi kerak
  (Dart: `rizqim_core` `Money`, TS: `@rizqim/ui` formatlash). Narx va summani har doim server hisoblaydi. Yangi va
  P2-12 dan keyingi javoblarda — doim satr; eski javoblardagi son maydonlar (masalan `GET /owner/finance` balanslari)
  v1 qoidasiga ko'ra son bo'lib qoladi, OpenAPI'da aniq turi yozilgan (P2-30).
- **Karta raqami hech qachon qaytmaydi (P2-30):** pul yechish so'rovi qaysi javobda bo'lmasin (`POST /owner/payouts`,
  `GET /owner/payouts`, `GET /owner/finance`) karta niqoblangan (`card`: `"8600 **** **** 9012"`), izohlardagi karta
  raqamlari ham. To'liq raqam faqat bazada (platforma pulni o'tkazishi uchun).
- **Miqdor:** donali taomda butun son (`2`), kg/l da kasr (`1.5`, ko'pi bilan 3 xona).
- **Vaqt:** ISO 8601 (`2026-10-20T14:05:00+05:00`). Do'kon vaqt mintaqasi standart `Asia/Tashkent`. P2-33: sana
  filtrlari, hisobotlar, `GET /owner/analytics` va filial ish vaqti bir xil o'qiydi (`App\Support\StoreTimezone`):
  noma'lum mintaqa yozilgan bo'lsa — `Asia/Tashkent` (500 emas). Mini App analitikasi ham do'kon mintaqasidagi kunlarni
  sanaydi (`period.timezone`), shuning uchun `/owner/reports/sales` bilan bir xil raqam.
- **Identifikatorlar:** buyurtma, qurilma, do'kon — tashqi ilovalar uchun `uuid`; ichki obyektlar (filial, mahsulot,
  partiya) — raqamli `id`.
- **So'rov raqami:** har bir javobda `X-Request-Id` sarlavhasi. Xato haqida xabar berganda shu raqamni yuboring: u
  bo'yicha serverdagi barcha log qatorlari topiladi.

## 2. Kirish turlari

Hammasi `Authorization: Bearer <token>`. Tafsilotlar va barcha muddatlar: [AUTH.md](AUTH.md).

| Kim | Qanday | Endpoint | Token |
|---|---|---|---|
| Telegram Mini App | Telegram `initData` (HMAC tekshiriladi, `auth_date` 10 daqiqadan eski emas) | `POST /auth/telegram {initData, bot_username, start_param?}` | bitta token, 30 kun; 401 bo'lsa qayta `initData` bilan kiradi |
| Mobil ilova, hamkor web | Telegram yoki telefon + SMS kod, **`device` obyekti bilan** | `POST /auth/telegram` yoki `POST /auth/phone/send-code` → `POST /auth/phone/verify {phone, code, device}` | access token (15 daqiqa) + refresh token (30 kun) |
| Tokenni yangilash | refresh token | `POST /auth/refresh {refresh_token, device_uuid}` | yangi juftlik; eskisi sarflanadi |
| POS/KDS terminal | 8 belgili ulash kodi (egasi panelda oladi) | `POST /devices/pair {code, name?, platform?, app_version?, app?}` (`app` — P6 B: `cashier`, `waiter`, `kds`, `customer_display`) | terminal tokeni (365 kun yoki o'chirilguncha) |
| Terminaldagi xodim | PIN yoki `staff_code` + PIN, terminal tokeni bilan | `POST /devices/{uuid}/staff-session {user_id \| staff_code, pin}` | xodim sessiyasi (12 soat), terminalga bog'langan |
| RIZQIM jamoasi (P4-11, Boshqaruv markazi) | email + parol, keyin TOTP kod (2FA) | `POST /admin/auth/login` → `POST /admin/auth/2fa/verify` (birinchi marta `2fa/setup` → `2fa/confirm`) | admin sessiyasi: 12 soat, 60 daqiqa harakatsizlikda tugaydi; faqat `/admin/*` uchun ("Admin API" bo'limi) |

Muhim qoidalar:

- **Refresh bir vaqtda faqat bitta.** Ilova refresh so'rovini bir marta yuborishi kerak (single-flight). Sarflangan
  refresh token qayta kelsa, shu kirishdan boshlangan hamma tokenlar bekor bo'ladi (401, `refresh_reused`).
- **Terminal tokeni foydalanuvchi emas.** U faqat terminal endpointlariga (`GET /terminal`, `GET /terminal/staff`,
  `staff-session`) kiradi. Buyurtma va menyu bilan ishlash — xodim PIN sessiyasi tokeni bilan.
- **Xodim sessiyasi cheklangan.** U buyurtma va kassa ishi uchun: moliya, sozlamalar, xodimlar, ruxsatlar, PIN va
  rollar, qurilmalar, harakatlar jurnali, profil va telefon endpointlari uni 403 bilan rad etadi
  (`data.reason = staff_session_not_allowed`).
- **Asosiy bot do'konsiz ham kiradi (Wave P).** `POST /auth/telegram` asosiy marketplace boti (`bot_username` =
  `TELEGRAM_BOT_USERNAME`) orqali mijozni do'kon bo'lmasa ham kiritadi: faol do'kon umuman yo'q, `start_param` yo'q yoki
  `store_<uuid>` faol bo'lmagan / noma'lum do'konga tegishli — javob 200, `store: null` (do'kon bor-yo'qligi
  aytilmaydi). Mijoz hech qachon do'konga biriktirilmaydi (`users.store_id` bo'sh qoladi). Avvalgi "birinchi faol
  do'kon" o'rniga ham endi `store: null` keladi; faol `store_<uuid>` havolasida o'sha do'kon, xodimga o'z do'koni
  qaytadi. O'zgarmagan: do'kon botlari faol do'konisiz 404, faol bo'lmagan do'kon xodimi 404, taklif havolalari,
  `platform_account`/`account_blocked` 403. Faol bo'lmagan (`stores.is_active = false`) do'kon xodimi qaysi botdan va
  qaysi `store_<uuid>` havolasidan kirmasin 404 oladi: rad etish shu kirish qaytaradigan hisob bo'yicha hal qilinadi (bir
  Telegram id'da mijoz va ega hisobi bo'lsa, ustuvor ega hisobi). Bu faqat Telegram kirishiga tegishli: SMS kod
  (`account=staff`), refresh token va kassa to'xtatilgan do'konda ham ishlayveradi ("Kassa to'xtamaydi", P4-22).
  Mini App: manzil tanlangan va unga xizmat qiladigan do'kon yo'q bo'lsa "Bu manzilga hozircha yetkazib beradigan
  oshxona yo'q" va "Manzilni o'zgartirish"; manzil yo'q va ro'yxat bo'sh bo'lsa "Hozircha oshxonalar yo'q".
- **Chiqish:** `POST /auth/logout` (joriy sessiya), `POST /auth/logout-all` (hamma qurilmalar).
- **Mijozning telefon orqali kirishi mijoz ilovasi bilan birga yopiladi.** `CUSTOMER_APP_ENABLED=false` (standart)
  bo'lsa `POST /auth/phone/verify` ning mijoz tarmog'i (`account=staff` siz) yopiq: `customer_mobile` qurilmasi bilan 403
  `customer_app_off`, qurilmasiz 422 `device_required`; hech bir mijoz telefon orqali kirmaydi. Mini App (Telegram),
  `account=staff` va kassa PIN kodi o'zgarmaydi.
- **Xodimlar (P1-36):** `POST /auth/phone/verify` da `account=staff` faqat tasdiqlangan login telefoni bor xodim
  hisoblarini topadi; bir odam bir nechta do'konda bo'lsa `POST /auth/phone/select-account` bilan tanlaydi.
  Batafsil: [AUTH.md](AUTH.md).
- Backend'da veb-panel yo'q (P4-33): hamkor paneli va boshqaruv markazi shu API'ning klientlari.

## 3. Ruxsatlar

Ikki qatlam:

1. **Rol** (`users.role`): `super_admin`, `owner`, `manager`, `cashier`, `waiter`, `cook`, `courier`, `customer`.
   Ba'zi marshrutlar hali rolni tekshiradi (`role:owner`, `role:owner,manager`): pul yechish va to'ldirish, sozlamalar,
   `/owner/employees`, filial variantlari. P2-30 dan menyu (`/owner/products*`, `GET /owner/categories`: `menu.view` —
   o'qish, `menu.manage` — o'zgartirish), kuryerlar (`GET /couriers` — har qatorda `role`: `courier`, `manager`, `owner`; `POST /orders/{uuid}/assign-courier`:
   `orders.assign_courier`) va `GET /owner/finance` (`finance.view`) rol emas, ruxsat bo'yicha.
2. **Ruxsat** (`App\Enums\Permission`, masalan `orders.cancel`, `menu.manage`, `pos.take_payment`): har bir rolning
   standart to'plami bor, ega uni do'kon bo'yicha o'zgartira oladi (`PUT /owner/permissions`). Ba'zi ruxsatlarni
   boshqa rolga berib bo'lmaydi (`orders.refund`, `finance.manage`, `settings.manage`, `zones.manage`,
   `staff.manage`, `audit.view`, `permissions.manage`). To'liq jadval: [AUTH.md](AUTH.md), 6-bo'lim.

Qo'shimcha cheklovlar:

- **Do'kon:** xodim faqat o'z do'koni ma'lumotini ko'radi; do'konsiz xodim hamma joyda 403 (`staff.store`).
- **Filial:** filialga biriktirilgan xodim (egadan boshqa) faqat o'z filialining buyurtma, qurilma, stop-list va
  partiyalari bilan ishlaydi. Begona yozuv 404 bo'ladi (403 emas: mavjudligi ham oshkor qilinmaydi). P2-33: filialga
  ulangan terminaldagi PIN sessiyasi (ega va filialsiz xodim ham) hamma endpointda terminal filiali bilan ishlaydi —
  eski `/orders/*`, hisobotlar, CSV va analitika ham; terminali topilmaydigan sessiya hech narsa qila olmaydi
  ([AUTH.md](AUTH.md), 5-bo'lim).
- **Ilova uchun:** `GET /me/permissions` → `{role, store_id, branch_id, branch_scoped, permissions[], device_uuid}`.
  Ilova faqat ishlaydigan tugmalarni ko'rsatadi, lekin server baribir har bir amalni o'zi tekshiradi.
- **Xodimlar uchun buyurtmalar (P2-11):** `/orders/*` avvalgidek ega, menejer, kuryer va mijoz uchun (ma'nosi va javob
  shakli o'zgarmagan). Ega, menejer, kassir, ofitsiant va oshpaz filial buyurtmalari bilan `/staff/orders*` va
  `/staff/kitchen/tickets` orqali ishlaydi (9-bo'lim, "Xodim buyurtmalari"). Kuryer va mijoz bu yo'llarga kira olmaydi
  (403). POS'ning buyurtma ochish, schyot va to'lov endpointlari 3-bosqichda ([POS_SPEC.md](POS_SPEC.md)).

## 4. Javob va xato formati

Muvaffaqiyatli javob:

```json
{"success": true, "message": "", "data": { ... }}
```

Xato (`ApiResponse::error`):

```json
{"success": false, "message": "O'zbekcha, foydalanuvchiga ko'rsatsa bo'ladigan matn", "data": {"reason": "pin_locked", "retry_after": 120}}
```

| HTTP | Qachon | Tanasi |
|---|---|---|
| 400 | noto'g'ri so'rov | `success: false`, `message` |
| 401 | token yo'q, eskirgan yoki bekor qilingan | Laravel: `{"message": "Unauthenticated."}`; auth endpointlarida `success: false` va `data.reason` |
| 403 | ruxsat yo'q | `{"success": false, "message": "Ruxsat etilmagan", "data": []}` yoki `data.reason` bilan |
| 404 | topilmadi yoki boshqa do'kon/filialniki | `success: false`, `message` |
| 409 | to'qnashuv (idempotency, hisoblarni birlashtirish) | `success: false`, `message`, ba'zan `data.reason` |
| 422 | validatsiya | `{"success": false, "message": "...", "errors": {"items.0.modifiers": ["..."]}, "data": {"reason": "validation", "errors": {...}}}` — xabarlar o'zbekcha (pastda). P3-26 gacha faqat `message` va `errors` edi; ular o'z joyida qoldi |
| 422 | biznes qoida (holat o'tishi, ulash kodi va h.k.) | `success: false`, `message`, ba'zan `data.reason` |
| 429 | juda ko'p so'rov | `success: false`, `message` ("... so'ng qayta urinib ko'ring"), `Retry-After` sarlavhasi |
| 503 | tashqi xizmat ishlamayapti (geokodlash) | `success: false`, `message` |

**Validatsiya xabarlari o'zbekcha (P2-30).** API so'rovlarida Laravel'ning qoida xabarlari ham (`required`, `max`,
`image`...) `backend/lang/uz` dan keladi: `{"message": "Nomi majburiy. (va yana 1 ta xato)", "errors": {"name":
["Nomi majburiy."]}}`. Maydon nomlari `lang/uz/validation.php` dagi `attributes` dan (`category_id` → "Kategoriya").
Endpointning o'z xabari bo'lsa, o'shanisi. Bu `APP_LOCALE` ga bog'liq emas:
`API_LOCALE` (standart `uz`, `App\Http\Middleware\SetApiLocale`). 401 `{"message": "Unauthenticated."}` o'zgarmagan.
Ilova xabarni ko'rsatishi mumkin, qaror esa `data.reason` va HTTP kod bo'yicha.

**Query'dagi mantiqiy qiymatlar (P4-01).** GET so'rovida `boolean` parametr (`include_revoked`, `include_canceled`,
`debtors`, `include_closed`...) `1` yoki `0` bilan yuboriladi. `true`/`false` matni 422 beradi (Laravel `boolean` qoidasi
faqat `1`, `0`, `"1"`, `"0"` va JSON `true`/`false` ni qabul qiladi). `@rizqim/api-client` mantiqiy qiymatni o'zi `1`/`0`
ga aylantiradi; boshqa klientlar (Dart) ham shunday qilishi kerak.

**Mashina uchun sabablar (`data.reason`).** Ilova `message` matniga emas, shu kodga qarab qaror qiladi:

| `reason` | HTTP | Qayerda | Ma'nosi |
|---|---|---|---|
| `refresh_reused` | 401 | `/auth/refresh` | sarflangan refresh token qayta keldi, hamma sessiyalar bekor — qaytadan kirish |
| `refresh_invalid` | 401 | `/auth/refresh` | token noma'lum, chiqishda bekor qilingan yoki boshqa qurilma uuid'i bilan keldi (oxirgi holatda butun oila ham bekor) |
| `refresh_expired` | 401 | `/auth/refresh` | muddati tugagan |
| `code_invalid`, `code_expired` | 422 | `/auth/phone/verify` (faqat mijoz ilovasi) | kod mos emas; kod endi yaramaydi (5 daqiqa o'tgan yoki urinishlari tugagan) — yangi kod so'rash kerak. `account: staff` da sabab yo'q |
| `new_account_limit` | 429 | `/auth/phone/approval/decline`, `/auth/phone/claim` | bu raqamda yaqinda ko'p yangi hisob ochilgan; necha kundan keyin — `data.retry_after_days` (butun son) va `Retry-After` (soniya) |
| `pairing_invalid` | 422 | `/devices/pair` | kod noto'g'ri, ishlatilgan yoki eskirgan (hammasiga bir xil javob) |
| `pairing_limit` | 429 | `/owner/devices/pairing-codes` | bir vaqtdagi faol kodlar chegarasi (do'konda 5 ta) |
| `pin_invalid` | 422 | `staff-session` | xodim yoki PIN noto'g'ri (kim borligi oshkor qilinmaydi) |
| `pin_locked` | 429 | `staff-session` | ko'p xato; `data.retry_after` soniya va `Retry-After` |
| `staff_session_not_allowed` | 403 | moliya, sozlamalar, xodimlar va boshq. | terminaldagi xodim sessiyasi bilan mumkin emas |
| `store_required` | 403 | `/owner/permissions`, menyu xodim endpointlari | do'konsiz hisob (masalan superadmin) |
| `phone_linked_to_another_account` | 409 | `/phone/verify-code` | raqam boshqa mijozga tegishli, birlashtirib bo'lmaydi |
| `phone_linked_to_several_accounts` | 409 | `/auth/phone/verify` | bir raqamda bir nechta mijoz |
| `platform_account` | 403 | `/auth/telegram`, `/auth/phone/verify` | Telegram id yoki raqam faqat superadmin/RIZQIM jamoasi hisobida: token berilmaydi, "Boshqaruv markazidan kiring" (P4-25) |
| `outside_zone` | 422 | `/delivery/quote` | nuqta hech qaysi hududda emas |
| `zones_not_configured` | 422 | `/delivery/quote` | do'konda faol hudud yo'q (yoki ega bitta narxni tanlagan): narx — do'konning `delivery_fee` i |
| `branch_closed` | 422 | `/delivery/quote` | hududga xizmat qiladigan filial yopiq; faqat ish vaqti tufayli bo'lsa `data.hours` (`"09:00–18:00"`). Do'konning birorta filiali ishlamasa `data.store_closed: true`: manzildan qat'i nazar, `POST /orders` va `/orders/preview` da ham |
| `branch_in_use` | 422 | `DELETE /owner/branches/{id}` | filialda buyurtmalar bor yoki u do'konning yagona filiali (P2-12); P2-33: filialga xodim, faol qurilma yoki hudud bog'langan (`data.staff`, `data.devices`, `data.zones` — soni) |
| `too_many_rows` | 422 | `/owner/reports/export` | davrda CSV uchun buyurtmalar juda ko'p (`data.limit`), qisqaroq davr tanlang (P2-12) |
| `kitchen_status` | 422 | `/staff/orders/{uuid}/items/{id}/ready`, `.../recall` | buyurtma oshxonada emas (P2-11): yangi, yo'lda, topshirilgan yoki bekor qilingan (P2-33: kuryer biriktirilgan buyurtmada qatorlar bilan ishlash mumkin) |
| `courier_required` | 422 | `POST /staff/orders/{uuid}/status` (`on_the_way`) | buyurtmaga hali kuryer biriktirilmagan (P2-30) |
| `pos_order` | 422 | `POST /staff/orders/{uuid}/status`, `POST /orders/{uuid}/status`, `/orders/{uuid}/assign-courier`, `/orders/{uuid}/complete` | POS buyurtmasi (`pos_hall`, `pos_takeaway`) bu yerda faqat oshxona bo'ylab siljiydi (`accepted`, `preparing`, `ready`); u faqat kassada tugaydi: `POST /pos/orders/{uuid}/close` yoki `/cancel` (U to'lqini) |
| `menu_photo_off` | 403 | `/owner/menu-imports*` | menyuni rasmdan kiritish serverda yoki shu restoranda o'chiq ([MENU_PHOTO.md](MENU_PHOTO.md)) |
| `menu_photo_limit` | 429 | `POST /owner/menu-imports`, `.../photos/{n}` | kunlik chegara (restoran yoki hammasi) yoki bitta kiritishdagi 16 ta o'qish tugagan |
| `menu_import_closed` | 409 | `/owner/menu-imports/{id}*` | ro'yxat menyuga qo'shilgan yoki bekor qilingan |
| `menu_import_reading` | 409 | `.../apply` | rasmlardan biri hali o'qilmoqda: kuting yoki uni olib tashlang |
| `menu_import_last_photo` | 409 | `DELETE .../photos/{n}` | oxirgi rasm: almashtiring yoki ro'yxatni bekor qiling |
| `price_changed` | 409 | `/owner/menu-imports/{id}/apply` | narx odam ko'rganidan (`was`) keyin o'zgargan: hozirgisi `data.prices[]` da (`variant_id`, `price`), hech narsa saqlanmadi |
| `stock_photo_off` | 403 | `/owner/stock/imports*` | kirimni rasmdan kiritish serverda yoki shu restoranda o'chiq ([STOCK_PHOTO.md](STOCK_PHOTO.md)) |
| `stock_photo_limit` | 429 | `POST /owner/stock/imports`, `.../photos/{n}` | kunlik chegara (restoran yoki hammasi) yoki bitta kiritishdagi 12 ta o'qish tugagan |
| `stock_import_closed` | 409 | `/owner/stock/imports/{id}*` | ro'yxat omborga kiritilgan yoki bekor qilingan |
| `stock_import_reading` | 409 | `.../apply` | rasmlardan biri hali o'qilmoqda: kuting yoki uni olib tashlang |
| `stock_import_not_yours` | 403 | `DELETE /owner/stock/imports/{id}` | ro'yxatni hamkasbi boshlagan, faqat o'zi bekor qila oladi |
| `same_paper` | 409 | `/owner/stock/imports/{id}/apply` | bu qog'oz omborga kirim qilib bo'lingan (`data.same_as`: `uuid`, `received_at`, `created_by`); baribir kirim qilish uchun `uuid` `seen_same_as` da yuboriladi |
| `stock_import_last_photo` | 409 | `DELETE .../photos/{n}` | oxirgi rasm: almashtiring yoki ro'yxatni bekor qiling |
| `validation` | 422 | `/api/*` dagi har qanday so'rov | P3-26: maydon xatosi; `data.errors` (va yuqoridagi `errors`) — maydon → xabarlar |

`outside_zone` va boshqa hudud sabablari `POST /orders` da ham qaytadi (P1-32), narx taklifi bilan bir xil.

## 5. Takroriy so'rov (Idempotency-Key)

Tarmoq uzilib, ilova bir so'rovni qayta yuborsa ikkinchi buyurtma yaratilmasligi uchun:

- `POST /orders` `Idempotency-Key: <1–255 ta ko'rinadigan belgi>` sarlavhasini qabul qiladi. Mijoz mobil ilovasidan
  (`mobile`) kelganda u majburiy va UUID (400 `idempotency_key_required`). `GET /checkout/attempts/{key}` (Mini App ham)
  o'sha kalitning natijasini aytadi: `placed`, `in_progress` yoki 404 `not_found`; 404 dan keyin kalit o'ladi, kech kelgan
  `POST /orders` 409 `attempt_abandoned` oladi. Har bir checkout urinishi
  uchun yangi UUID yarating va qayta yuborishda **o'shasini** ishlating.
  - 404 faqat va'da: "bu kalit bilan buyurtma yo'q va bo'lmaydi". Kalit buyurtma joylagan, lekin buyurtma endi bu odamda
    topilmasa (hisoblar birlashgan, buyurtma o'chirilgan), javob `{state: "placed"}` **yolg'iz**: `order_uuid`,
    `order_number`, `status` siz. Ilova urinishni yopadi va buyurtma raqamisiz "qabul qilindi" ni ko'rsatadi.
  - Avvalgi reliz yozgan, buyurtmaga ishorasi yo'q qator: faqat aniq bo'lsa `placed` (odamning o'sha qator ochiq turgan
    paytdagi yagona buyurtmasi va u boshqa kalitniki emas), aks holda `in_progress`.
  - Bir odam 24 soatda ko'pi bilan **50** ta kalitni o'ldiradi (`IdempotencyService::ABANDONED_A_DAY`). Undan keyin hech
    narsa joylamagan kalit ham `in_progress` oladi: qator yozilmaydi va hech narsa va'da qilinmaydi.
  - Chegara: odamga daqiqada 60, o'z hisoblagichi (`throttle:checkout-attempts`), boshqa yo'llar uni kamaytirmaydi.
  - `payment_expires_at` shakli `POST /orders` va `payment-link` niki bilan bir xil: `2027-01-15T10:15:00+00:00`.
- Bir foydalanuvchi (yoki terminal) shu kalit va shu tana bilan 24 soat ichida qayta yuborsa — birinchi javob aynan
  qaytadi, sarlavha `Idempotent-Replayed: true`.
- Shu kalit **boshqa tana** bilan — 409. Bir vaqtda kelgan dublikat birinchisini kutadi (10 soniyadan oshsa 409).
- Muvaffaqiyatsiz so'rov (masalan 422) kalitni bo'shatadi: tuzatib, shu kalit bilan qayta yuborish mumkin.
- Kalit buyurtma bilan bitta tranzaksiyada belgilanadi: buyurtma saqlanib, javob yozilmay qolgan bo'lsa ham qayta
  yuborish ikkinchi buyurtma yaratmaydi (409; ilova buyurtmalar ro'yxatini yangilaydi).
- Boshqa endpointga ulash (backend): `->middleware(EnsureIdempotency::class . ':scope')`. POS'ning barcha o'zgartiruvchi
  so'rovlari shunday bo'ladi ([POS_SPEC.md](POS_SPEC.md)).
- Qo'shimcha himoya: `orders.external_id` do'kon va kanal ichida yagona (agregator yoki POS'ning o'z raqami).
- **Pul yechish so'rovi (au4).** `POST /owner/payouts` ham `Idempotency-Key` ni qabul qiladi (doira
  `owner.payouts.store`, ixtiyoriy): shu kalit va shu tana bilan qayta yuborilgan so'rov birinchi javobni qaytaradi va
  ikkinchi pul yechish so'rovi yaratilmaydi. Ilova (`@rizqim/staff` `useRequestPayout`) har bir forma urinishiga bitta
  kalit beradi: javob noma'lum qolsa (tarmoq, 5xx, 409) o'sha kalit saqlanadi, javob kelsa yoki forma o'zgarsa — yangisi.
- **OpenAPI (P3-26).** `EnsureIdempotency` ortidagi har bir endpointda `Idempotency-Key` sarlavhasi spetsifikatsiyada
  bor (`App\OpenApi\IdempotencyKeyHeader`), shuning uchun TypeScript va Dart klientlari uni beradi. `pos.*` doirali
  endpointlarda u **majburiy** (yo'q bo'lsa 428 `idempotency_key_required`), `EnsureIdempotency:pos.x,optional` bo'lsa
  ixtiyoriy (`POST /pos/approvals`, `POST /pos/bills/{uuid}/fiscal-retry`), qolganlarida ixtiyoriy (yuborilsa
  hisobga olinadi). Doiralar: avans olish `pos.bookings.deposit`, qarz to'lovi `pos.accounts.repay`.
- **Majburiy kalit (7-bosqich, K0).** `idempotency.required[:doira]` middleware'i (`RequireIdempotencyKey`) ortidagi
  yozuvchi yo'lda kalitsiz so'rov **400** `data.reason = "idempotency_key_required"` oladi (`EnsureIdempotency` kalitsiz
  so'rovni himoyasiz o'tkazadi). Kalit bilan qoidalar yuqoridagidek (takror: birinchi javob, boshqa tana: 409), ya'ni
  yo'lga shu middleware'ning o'zi yetarli. Spetsifikatsiyada sarlavha majburiy deb yoziladi. Kuryer va dispetcher
  yo'llari (K1 dan) shu bilan chiqadi; K0 da bironta yo'l uni ishlatmaydi. POS yo'llari avvalgidek 428 qaytaradi.
  Middleware yo'lda qayerda yozilgan bo'lmasin **oxirida** ishlaydi (middleware ustuvorligi): auth va `tenant` dan
  keyin (kalit chaqiruvchiga bog'liq), `feature:<bayroq>` va `role` tekshiruvlaridan ham keyin. Shuning uchun bayroq
  o'chiq do'kon kalitsiz so'rovga ham 403 `courier_app_off` oladi (400 emas), saqlangan javob esa bayroq, rol va ruxsat
  tekshiruvlaridan o'tmagan so'rovga qaytarilmaydi. Auth'siz yo'lda **401** qaytaradi (himoyasiz o'tkazmaydi).

Batafsil: [MENU.md](MENU.md), 8-bo'lim.

## 6. Sahifalash

Hozir uchta usul bor (endpointga qarab):

| Endpoint | Usul | Parametrlar va javob |
|---|---|---|
| `GET /orders?scope=history` | kursor (keyset) | `per_page` (1–50), `cursor`; javobda `meta.next_cursor` — `null` bo'lguncha qaytarib yuboring |
| `GET /orders?scope=active` | sahifasiz, eng ko'pi 200 | `meta.truncated: true` — yana bor |
| `GET /orders` (scope'siz) | sahifasiz, to'liq ro'yxat | eski ilova versiyalari uchun saqlangan; yangi ilovalar `scope` ishlatsin |
| `GET /staff/orders` (P2-11) | kursor (keyset) | `per_page` (1–100, standart 30), `cursor`; `meta.next_cursor`. Filtrlarni har sahifada bir xil yuboring |
| `GET /staff/kitchen/tickets` | sahifasiz, eng ko'pi 200 | `meta.truncated: true` — yana bor |
| `GET /owner/audit-logs`, `GET /owner/invoices` | Laravel sahifalari | `page`, `per_page` (1–100); `data` ichida `current_page`, `data`, `last_page`, `total`... |
| `GET /owner/finance/ledger`, `/owner/finance/wallet`, `/owner/payouts`, `/owner/payments` (P2-12) | Laravel sahifalari | xuddi shu, `per_page` standart 25; `page` OpenAPI'da ham bor (P2-30) |
| `GET /notifications` | Laravel sahifalari | 20 tadan |

Yangi ro'yxat endpointlari uchun tavsiya: o'sib boradigan ro'yxatda kursor (`meta.next_cursor`), kichik ro'yxatda
sahifasiz.

**Kuryer nimani ko'radi (X to'lqini, X8).** Kuryer tokeni bilan `GET /orders` (barcha scope'lar),
`POST /orders/{uuid}/status` va `POST /orders/{uuid}/complete` javobidagi buyurtma to'liq `Order` emas, faqat yetkazish
ekraniga kerakli maydonlar (nomlari o'zgarmagan): `id`, `uuid`, `short_code`, `status`, `payment_status`,
`payment_method`, `order_type`, `type`, `currency`, `total_price`, `delivery_price`, `notes`, `address`,
`shipping_address` (`address`, `latitude`, `longitude`, `apartment`, `floor`), `branch_id`, `courier_id`, `created_at`,
`updated_at`, `items` (`id`, `product_name`, `variant_name`, `quantity`, `unit`; kassada bekor qilingan qatorlar
yo'q), `user` (faqat `name`, `phone`) va `branch` (`id`, `name`, `address`, `phone`, `latitude`, `longitude` — olib
ketish joyi). Komissiya, hisob-kitob (settlement), chegirma, promokod, mijozning Telegram ma'lumotlari, keshbek balansi
va boshqa ichki maydonlar kuryerga berilmaydi. Buyurtma yakunlangach (`delivered`, `canceled`, `rejected`, `refunded`)
`user.phone`, `address`, `shipping_address` va `notes` — `null` (imtiyoz muddati yo'q: "topshirildi" javobining o'zi
shunday keladi; topshirilgandan keyingi savol do'kon orqali hal qilinadi). Ism, kod, vaqtlar va summalar qoladi —
"bugun topshirilganlar" ro'yxati va jami uchun.

**Mijoz nimani ko'radi (X to'lqini 2-bosqich, R4).** Mijoz tokeni bilan `GET /orders` (barcha scope'lar) va
`POST /orders/{uuid}/cancel` javobidagi buyurtma to'liq `Order` emas, ruxsat etilgan maydonlar ro'yxati
(`CustomerOrderResource`, OpenAPI'da shu nomli sxema; nomlar o'zgarmagan): `id`, `uuid`, `short_code`, `store_id`,
`branch_id`, `store_name`, `branch_name`, `store_phone` (filialniki, bo'lmasa do'konniki; ikkalasi ham bo'sh bo'lsa `null`),
`status`, `payment_status`, `payment_method`, `order_type`, `type`, `currency`, `subtotal`, `discount`,
`delivery_price`, `packaging_amount`, `packaging_lines` (`rule_id`, `name`, `quantity`, `unit`, `unit_price`, `amount`,
`removed`), `total_price`, `notes`, `cancel_reason`, `cancel_note`, `address`, `shipping_address` (`address`,
`latitude`, `longitude`, `apartment`, `floor`), `queue_number`, `pickup_status`, `pickup_at`,
`payment_expires_at`, `created_at`, `updated_at`, `items` (`id`, `product_name`, `variant_name`, `quantity`, `unit`, `unit_price`, `modifiers`,
`modifiers_total`, `total_price`, `combo_parts` — narxsiz: `slot_name`, `name`, `variant_name`, `quantity`, `label`;
kassada bekor qilingan qatorlar yo'q), `seller`, `receipts`, `refund` (pastda, "Buyurtma cheklari"). Komissiya
(`commission_*`), hisob-kitob (`settlement_*`), `payment_owner`, `manager_id`, `courier_id`, `sync_flags`, kassa va
smena ustunlari, shuningdek qator ortidagi menyu yozuvlari (`items.*.variant`, `.product`: qoldiq, SKU) mijozga
berilmaydi — qator o'z nusxasi (snapshot) bilan keladi. `POST /orders` javobi avvaldan kichik (`order_uuid`,
`order_number`, `status`, `payment_url`, `payment_expires_at`); idempotent takror javob ham shu.

**Ega va menejer javobidagi odamlar (R4).** `GET /orders`, `POST /orders/{uuid}/status`, `/assign-courier` va
`/complete` javobida `user` va `courier` — faqat `{id, name, phone}`, `manager` — `{id, name}` (to'liq `users` qatori
emas: Telegram id va username, balans, e-mail, xodim kodi, taklif qilgan odam berilmaydi). Buyurtmaning o'z ustunlari
o'zgarmagan. Zal xodimlari (kassir, ofitsiant) ro'yxati avvalgidek.

**Kuryerlarga Telegram xabarlari (R4).** Tayyor, lekin kuryer biriktirilmagan buyurtma filialning barcha kuryerlariga
e'lon qilinadi; bu xabarda endi manzil, xarita tugmasi, mijoz ismi va telefoni yo'q — faqat hudud (yetkazish zonasi
nomi va filialdan taxminiy masofa, 0,5 km gacha yaxlitlangan). To'liq manzilni biriktirilgan kuryer oladi
("biriktirildi" xabari va ilova). Kuryer "Yetkazildi" tugmasini bosib yakunlagan xabar buyurtma kodi, summa va natija
bilan almashtiriladi (mijoz, manzil, izoh qolmaydi).

**Telegram xabaridagi odam yozgan matn.** Ism, izoh, manzil, taom nomi xabarda qanday yozilgan bo'lsa, shunday chiqadi
(`_`, `*`, `[` ham): belgilash (Markdown, HTML) faqat `App\Services\Telegram\TelegramText` da — matn o'zgarmas andaza,
qiymatlar `{joy}` orqali beriladi; qo'lda `parse_mode` qo'yilgan xabarni `TelegramTextGuardTest` o'tkazmaydi. Telegram
shunda ham «can't parse entities» (400) desa, xabar o'sha zahoti belgisiz, tugmalari bilan bir marta yana yuboriladi.

**Mijozga holat xabarlari.** Telegram, push va `GET /notifications` bir xil so'z aytadi: olib ketishda `ready` — «tayyor,
olib ketishingiz mumkin» (manzil bilan), `delivered` — «topshirildi» (manzilsiz); yetkazishda `ready` — «tayyor, uni
kuryer olib chiqadi», `courier_assigned` — «Kuryer biriktirildi». Holatning inglizcha kodi hech qaysi xabarda chiqmaydi.
`GET /notifications` turlariga `telegram_customer_ready` va `telegram_customer_courier_assigned` qo'shildi. Mini App olib
ketish va zaldagi buyurtmaning `delivered` holatini «Topshirildi» / «Выдан» / «Handed over» deb ko'rsatadi.

**Telegramdagi buyurtma kartasi (tugmalar).** Olib ketish ikki bosqich: «Olib ketishga tayyor» (`ready`) buyurtmani
`ready` qiladi, keyin «Mijozga topshirildi» (`handover`, faqat `ready` dan) `delivered` qiladi. `ready` yetkazish
buyurtmasida «Yetkazishga berish» bor. Avval yuborilgan kartalardagi eski tugma (`complete`) yetkazishda `delivered`,
olib ketishda — yozuvi aytganidek — `ready` qiladi.
Buyurtmaga boshqa joyda (kassa, panel, boshqa telefon) javob berilgan yoki tugmaning 24 soati o'tgan bo'lsa, bosish hech
narsani o'zgartirmaydi, lekin karta bugungi holati va tugmalari bilan qayta chiziladi (faqat shu buyurtmani ko'ra oladigan
xodimga). Bir nechta filiali bor do'konda kartada filial nomi yoziladi.

**Xabarlardagi vaqt.** Karta, kechikkan kuryer ogohlantirishi, kuryerning yakunlangan xabari va buyurtmalar hisoboti
(CSV, «Sana») vaqtni do'konning vaqt mintaqasida yozadi (`StoreTimezone`), server vaqtida (UTC) emas.

## 7. So'rovlar cheklovi (rate limit)

Umumiy: kirgan foydalanuvchiga daqiqasiga 300 ta (`api`). Oshsa 429 va `Retry-After`. Maxsus cheklovlar:

| Nima | Chegara |
|---|---|
| `POST /auth/telegram` | IP bo'yicha 300/daq, Telegram foydalanuvchi + IP bo'yicha 10/daq |
| SMS kod yuborish | raqam va foydalanuvchi bo'yicha 1/daq va 5/soat |
| SMS kodni tekshirish | 10/daq (foydalanuvchi, tokensiz — IP bo'yicha); mijoz ilovasi bilan kirishda (`/auth/phone/verify`, `ref` li `select-account`) raqam yoki tanlash tokeni bo'yicha 10/daq, IP bo'yicha 60/daq; bitta raqamga sutkasiga 30 urinish |
| `POST /auth/refresh`; access tokensiz `POST /auth/logout` | refresh token bo'yicha 10/daq, IP bo'yicha 600/daq (operator NAT ortida ko'p telefon; IPv6 — /64) |
| `GET /app/config` | IP bo'yicha 600/daq |
| `POST /devices/pair` | IP bo'yicha 10/daq, tarmoq (/24, /64) bo'yicha 30/daq |
| Ulash kodi yaratish | 5/daq, 30/soat |
| Terminal endpointlari | terminal bo'yicha 120/daq |
| PIN bilan kirish | terminal bo'yicha 10/daq, IP bo'yicha 60/daq, ustiga PIN bloklash ([AUTH.md](AUTH.md), 5-bo'lim) |
| `POST /orders` | 10/daq |
| `POST /orders/preview` (savat jami, au4) | foydalanuvchi bo'yicha 60/daq; boshqa `promo_code` olib kelgan so'rov "Promo-kod" chegarasidan ham bitta sanaladi |
| `POST /orders/{uuid}/payment-link` (au4) | foydalanuvchi bo'yicha 20/daq |
| Buyurtmani bekor qilish (mijoz) | 5/daq |
| Promo-kod | 20/daq |
| Shikoyat | 5/daq; baho — 10/daq |
| Hisobot eksporti | 3/daq, 20/kun |
| CSV yuklab olish (`GET /owner/reports/export`, P2-12) | 6/daq, 100/kun (`report-csv`) |
| Geokodlash | 30/daq |
| Hududlar / narx so'rovi (ochiq) | IP bo'yicha 120/daq / 60/daq |
| Real-time obuna (`/broadcasting/auth`) | 60/daq |
| Mini App statistikasi (`POST /analytics/events`, umumiy `api` limitidan tashqari) | foydalanuvchi va sessiya bo'yicha 20/daq, IP bo'yicha 600/daq, sutkasiga 3 000 hodisa va 50 ta yangi sessiya; oldida nginx limiti ("Analitika hodisalari" bo'limi) |
| Sayt sahifa ko'rishlari (`POST /landing/visits`, umumiy `api` limitidan tashqari) | IP bo'yicha 120/daq (kalit — IP'ning HMAC'i, IP saqlanmaydi; operator NAT ortida ko'p tashrif); oldida nginx: `analytics` puli ulanish limitlari, o'z zonasi (IP bo'yicha 120/daq, `NGINX_LANDING_RATE`) va tana ≤ 2 KB |
| Ilova xatolari (`POST /client-errors`, `POST /pos/client-errors`, umumiy `api` limitidan tashqari) | kirgan foydalanuvchi 30/daq va 300/kun; tokensiz IP bo'yicha (IPv6 — /64 bo'yicha) 10/daq va 300/kun; kassa qurilmasi 60/daq; ularning oldida nginx'ning `analytics` puli limitlari; saqlash chegaralari alohida ("Ilova xatolari" bo'limi) |
| Qurilmalar, xodim PIN/rol, jurnal | 60/daq, 30/daq, 60/daq |
| Sinov signali (`POST /staff/alerts/test`, 8-bosqich) | foydalanuvchi bo'yicha 6/soat |
| Signal SMS'i uchun qo'shimcha raqamga kod (`POST /partner/alert-settings/sms-phones`, 8-bosqich) | SMS kodlari kabi: odam va raqam bo'yicha 1/daq va 5/soat; tasdiqlash 10/daq |

`/health` va webhooklar cheklovsiz.

### 7.1. Shartli so'rovlar (ETag, M2 to'lqini)

Tez-tez so'raladigan (polling) GET'lar `200` javobida `ETag` va `Cache-Control: private, no-cache` beradi. Klient
keyingi so'rovda oxirgi `ETag`ni `If-None-Match` sarlavhasida yuboradi; hech narsa o'zgarmagan bo'lsa server
`304 Not Modified` (bo'sh tana, o'sha `ETag`) qaytaradi va asosiy jadvallarni o'qimaydi. Javob tanasi va OpenAPI
sxemasi o'zgarmagan; `If-None-Match` yubormagan klient avvalgidek har safar `200` oladi.

- `ETag` kimga, qaysi so'rovga berilgan bo'lsa, faqat o'shanga ishlaydi: yo'l, query, til, foydalanuvchi (roli, do'koni,
  filiali, terminal filiali, ruxsatlari, tokeni) yoki qurilma (filiali, turi, nomi, ulangan kassasi) imzoga kiradi.
  Boshqa foydalanuvchi, boshqa filtr yoki eski deploy bilan doim `200`.
- Autentifikatsiya, rate limit, ruxsat va modul tekshiruvi `304` dan oldin ham ishlaydi: bekor qilingan token `401`,
  olib qo'yilgan ruxsat `403` oladi, `304` emas. `304` rate limitda oddiy so'rov kabi bitta hisoblanadi.
- `ETag` filial / do'kon / mijozning o'zgarish tokeniga (`ChangeRevision`) bog'langan: shu doiradagi ekran ko'rsatadigan
  har qanday yozuv tokenni almashtiradi, keyingi so'rov `200`. Oddiy sotuv faqat sotgan filialni (va mijozni) o'zgartiradi:
  boshqa filiallar o'zgarmaydi, do'kon tokeni (menyu) faqat qoldiq yoki qozon 20 va undan kam bo'lganda (tugash ham) yoki
  qarz qulfi almashganda o'zgaradi ([OPERATIONS.md](OPERATIONS.md), 6-bo'lim). Vaqt bilan o'zgaradigan maydonlar uchun `ETag` ning yashash muddati bor
  (pastdagi jadval): undan keyin `200`.
- Zaif `W/"..."` (nginx gzip) qabul qilinadi; `If-None-Match` dagi faqat **birinchi ikki** teg ko'riladi (klient bittasini
  yuborsin), 1 500 baytdan uzun teg e'tiborsiz. `ETag` klient uchun shaffof emas (ichini o'qimang): uning ikki imzosi bor,
  birinchisi (so'rov, aktor, muddat va doiralar nomi) Redis'ga murojaatdan oldin tekshiriladi, shuning uchun soxta yoki
  boshqa so'rovning tegi Redis'ga yetmaydi va hech qanday kalit yaratmaydi; mavjud bo'lmagan token "o'zgargan" degani.
- Bitta doirali javob (masalan filial) `X-Revision: <token>` va `X-Revision-Scope: branch:12` (`store:N`, `user:N`) ham beradi:
  bu token real-time hodisalarining `rev` maydoni bilan bir xil. Do'kon bo'ylab ro'yxatda (bir nechta filial) bu sarlavhalar yo'q.
  Sarlavha faqat shu doirani kuzatishga haqli aktorga beriladi: filial tokeni o'sha filial qurilmasiga va do'kon
  xodimiga, do'kon tokeni o'sha do'kon xodimi/qurilmasiga, `user:N` faqat N ning o'ziga. Mijoz hech qachon do'kon tokenini
  olmaydi (`/catalog/availability`, `/catalog?store_id`, `/stores`, lenta: `ETag` bor, `X-Revision` yo'q).
- Boshqa domendagi klient (partner web) uchun `ETag`, `X-Revision`, `X-Revision-Scope` CORS `Access-Control-Expose-Headers`
  da ochiq (`Content-Disposition`, `Retry-After` bilan birga); preflight (`OPTIONS`) javobi brauzerda 2 soat saqlanadi
  (`Access-Control-Max-Age: 7200`), har polldan oldin qayta so'ralmaydi.
- `304` kelganda klient oxirgi tanani VA uni olgan vaqtini saqlaydi: `waiting_seconds`, `open_minutes`, `server_time`
  kabi taymerlar o'sha vaqtdan sanaladi (vaqtni qayta boshlamang).
- Brauzer `fetch` (standart `cache` rejimi) `If-None-Match` ni o'zi yuboradi va `304` ni eski tana bilan `200` qilib
  beradi.

| Endpoint | `ETag` qaysi tokenlarga bog'liq | Vaqt bo'yicha eng ko'p kechikish |
|---|---|---|
| `GET /pos/floor`, `GET /pos/orders`, `GET /pos/queue` | so'rov filiali (`branch_id` yoki terminal/xodim filiali) | darhol: `overdue`, "bron yaqin" (kirishi va chiqishi), ish kuni almashishi (navbat, `scope=closed`), `pickup.waiting` tugashi; qolgani 120 s |
| `GET /pos/orders/{uuid}`, `GET /pos/orders/{uuid}/bills` | buyurtma filiali | darhol: `pickup.waiting` tugashi; qolgani 120 s |
| `GET /pos/display/state`, `GET /pos/display/queue` | qurilma filiali + qurilmaning o'zi | navbat: ish kuni almashishida darhol; qolgani 120 s |
| `GET /staff/kitchen/tickets` | filial (filialsiz egada: do'kon + barcha filiallar) | darhol: qator `late` bo'lishi (`sent_at` + maqsad), keyinga olingan buyurtma oshxona vaqti, yopilgan kassa raqamining `ORDERS_KDS_CLOSED_COUNTER_MINUTES` oynasi tugashi, to'langan stol buyurtmasining hali pishayotgan qatorlari to'lovdan keyin shu oyna tugashi bilan chiqishi (POS_SPEC 2.8), `canceled_within` dan chiqishi; qolgani 120 s |
| `GET /staff/orders`, `GET /staff/orders/{uuid}` | filial yoki do'kon + barcha filiallar / buyurtma filiali | 120 s |
| `GET /owner/ingredients` | filial yoki do'kon + barcha filiallar | darhol: stop `until` tugashi; qolgani 120 s |
| `GET /orders` | mijoz: o'zi; ega/menejer: filial yoki do'kon; kuryer: o'zi + do'kon | 300 s (taom nomi kabi menyu o'zgarishlari tarixda) |
| `GET /notifications` | foydalanuvchining o'zi | 300 s |
| `GET /staff/alerts` (8-bosqich) | filial yoki do'kon + barcha filiallar (`order_alerts`, obuna, qurilma tayyorligi) | darhol: `ring` ni o'zgartiradigan vaqt (2-pog'ona, «ishda emasman» tugashi); qolgani 120 s |

Shartli emas (har safar to'liq javob): `GET /pos/sync/status` (yurak urishi: navbat hajmini yozadi, `server_time`),
`GET /pos/bills/{uuid}/qr` (provayderdan holatni yangilaydi), egasining moliya va analitika sahifalari.

O'chirish: `CONDITIONAL_GET_ENABLED=false` (hech qanday `ETag`, avvalgidek). Redis ishlamasa tokenlar har safar yangi:
`304` bo'lmaydi, eski ekran ham bo'lmaydi.

## 8. Real-time kanallar va hodisalar

WebSocket: Laravel Reverb (Pusher protokoli). Ulanish: `wss://<domen>/app/<REVERB_APP_KEY>` (Pusher/Echo klient).
Private kanalga obuna `POST /api/broadcasting/auth` (Bearer token) bilan imzolanadi: mehmonga 401, ruxsatsizga 403.
Bu endpoint foydalanuvchi tokenidan tashqari **ulangan terminalning o'z tokenini** ham qabul qiladi (P2-11), lekin
terminal faqat `private-pos-branch.{branchId}` kanaliga qo'shila oladi (boshqa kanallarga 403).

| Kanal | Kim qo'shiladi | Hodisalar |
|---|---|---|
| `private-store.{storeId}` | ega, filialsiz menejer | `order.created`, `order.status_changed`, `order.assigned`, `menu.availability_changed`, `alert.opened`, `alert.closed` (8-bosqich) |
| `private-branch.{branchId}` | shu filial menejeri, ega | xuddi shu |
| `private-pos-branch.{branchId}` (P2-11) | filialda ishlaydigan hamma: shu filialda `orders.view` huquqi bor xodim (ega va filialsiz xodim — do'konning istalgan filiali; filialga biriktirilgan menejer, kassir, ofitsiant, oshpaz — o'z filiali; terminaldagi PIN sessiyasi — faqat terminal filiali) va shu filialning ulangan POS/KDS terminali (terminal tokeni bilan; filialsiz ulangan terminal — do'konning har bir filiali) | `order.created`, `order.status_changed`, `order.assigned`, `kitchen.item_status_changed`, `menu.availability_changed`; POS hodisalari (P3-12, P3-17, P3-18), P3-26 `order.bill_requested`, P6 `bill.print_requested`, P6-21 `order.course_ready` va P6-13 `queue.preparing`, `queue.ready`, `queue.handed`, `queue.canceled`, P6-41 `qr.paid`, `qr.cancelled`, `qr.expired` |
| `private-courier.{userId}` | kuryerning o'zi (o'rnini bosgan ega/menejer ham) | `order.status_changed`, `order.assigned`; kuryer ilovasi hodisalari, K2 dan `courier.cash_changed` (`{courier_id}`; `private-store.{id}` ga va do'konning har filiali `private-pos-branch.{id}` siga ham) |
| `private-user.{userId}` | mijozning o'zi | `order.status_changed` |
| `menu.{storeId}` | ochiq, obunasiz | `menu.availability_changed` |
| `private-platform.ops` (P4-11) | RIZQIM jamoasi: `admin.today.view` ruxsati bor a'zo, faqat **admin tokeni** bilan | `ops.ping` (sinov); 2-bosqichda yangi buyurtmalar, muammolar, ogohlantirishlar |

Hodisa tanalari:

```json
// order.created, order.status_changed, order.assigned
{"order": {"uuid": "...", "status": "preparing", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."}}

// kitchen.item_status_changed (P2-11): oshpaz taom qatorini "tayyor" deb belgiladi yoki qaytardi
{"order": {"uuid": "...", "status": "preparing", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."},
 "item": {"id": 812, "kitchen_status": "ready", "ready_at": "..."}, "items_total": 3, "items_ready": 2}

// order.bill_requested (P3-26): ofitsiant kassadan schyot so'radi (POST /pos/orders/{uuid}/request-bill)
{"order": {"uuid": "...", "status": "preparing", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."},
 "version": 7, "table_id": 12, "bill_requested_at": "...", "requested_by": 41}

// bill.print_requested (P6, faqat pos-branch): schyotni pre-check sifatida chiqarish so'rovi (fiskal emas). Ofitsiant
// "Schyot so'rash"ni bosdi va filialda auto_print_bill yoqiq (reprint: false), yoki "Schyotni qayta chiqarish"
// (POST /pos/bills/{uuid}/print-request, reprint: true). printer_id null — kassaning o'z chek printeri; target_device
// (qurilma uuid): printer biriktirilgan kassa, chop etuvchi kassa, u ham bo'lmasa filialning lokal ko'prik markazi (review
// C3: ikki kassa bitta pre-check'ni ikki marta chiqarmaydi); null — filialda shunday kassa yo'q: hamma kassa chiqaradi.
// Kassa request_id bo'yicha bir marta chiqaradi. Review C2: server so'rovni saqlaydi — hodisani o'tkazib yuborgan kassa
// (internetsiz bir lahza, qayta ishga tushdi, ekrani qulflangan) uni GET /pos/bill-print-requests dan oladi va chiqarishdan
// oldin POST /pos/bill-print-requests/{request_id}/printed bilan "oladi" (filialda bir so'rov — bitta qog'oz).

// kitchen.ticket_requested (L sharhi, faqat pos-branch): hech bir kassa o'zi chiqarmagan oshxona markasi kutmoqda.
{"order": {"uuid": "...", "status": "preparing", "store_id": 1, "branch_id": 3, "courier_id": null, "updated_at": "..."},
 "kind": "sent", "targets": ["<kassa uuid>"]}
// kind: sent | void | moved; targets — chiqaradigan kassalar (bo'sh: nomlanmagan, hammasi qaraydi). Marka tarkibi hodisada
// yo'q: kassa GET /pos/kitchen-tickets ni o'qiydi.

// pos.lan_changed (P6 review S5, faqat pos-branch): lokal ko'prik o'zgardi — reason: device_revoked (terminal uzildi,
// device — uning uuid'si), key_rotated, hub_changed (device — yangi markaz), port_changed. Faqat id'lar, kalit yo'q:
// terminallar GET /pos/lan ni qayta o'qiydi (markaz — qurilmalar ro'yxati va kalitlarni)
{"branch_id": 5, "reason": "device_revoked", "device": "...", "changed_at": "..."}
{"order": {"uuid": "...", "status": "preparing", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."},
 "bill": {"uuid": "..."}, "request_id": "...", "reprint": false, "printer_id": 7, "target_device": "...", "requested_by": 41}

// order.course_ready (P6-21, store/branch/pos-branch): kursning oshxonaga chiqqan hamma taomi tayyor; ofitsiant telefoni
// waiter_id o'zi (yoki null) bo'lsa "2-kurs tayyor" ko'rsatadi
{"order": {"uuid": "...", "status": "preparing", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."},
 "version": 9, "course_no": 2, "item_ids": [812, 813], "table_id": 12, "waiter_id": 41}

// queue.preparing, queue.ready, queue.handed, queue.canceled (P6-13, faqat pos-branch): navbat raqami taxtada siljidi;
// queue.ready qayta chaqiruvda (POST /pos/orders/{uuid}/call) "called": true bilan yana keladi
{"order": {"uuid": "...", "status": "delivered", "store_id": 3, "branch_id": 5, "courier_id": null, "updated_at": "..."},
 "queue": {"number": 57, "business_date": "2026-10-22", "status": "ready", "channel": "pos_takeaway", "ready_at": "...",
           "called_at": null, "call_count": 0, "handed_at": null, "called": false}}

// alert.opened, alert.closed (8-bosqich, store/branch; filialsiz buyurtma faqat store): yangi buyurtma signali. Faqat ishora:
// ilova GET /staff/alerts ni qayta o'qiydi. alert.opened bir signal uchun bir necha marta keladi (9.3-bo'lim)
{"alert_id": 5012, "order_uuid": "...", "state": "ringing", "version": 1}

// menu.availability_changed
{"store_id": 3, "branch_id": 5, "reason": "stop_list", "items": [{"type": "variant", "id": 41, "available": false}], "changed_at": "..."}
```

Buyurtma bekor qilinishi yoki rad etilishi alohida hodisa emas: `order.status_changed` (`status`: `canceled` yoki
`rejected`). Buyurtma hodisalari `branch_id` bor bo'lsa `store`, `branch` va `pos-branch` kanallariga, `branch_id`
siz eski buyurtmalar faqat `store` kanaliga boradi. Oshxona hodisasi ham xuddi shu kanallarga.

Qoidalar:

- Hodisada shaxsiy ma'lumot yo'q. Ilova hodisani olgach buyurtmani (`GET /orders?scope=active`) yoki mavjudlikni
  (`GET /catalog/availability`) **API'dan qayta so'raydi**.
- Real-time kafolat emas: Reverb o'chiq bo'lishi yoki hodisa yo'qolishi mumkin. Ilova har doim so'rov (polling) bilan
  ham yangilanadi va qayta ulanganda ro'yxatni to'liq qayta yuklaydi.
- Kassir, ofitsiant, oshpaz va terminallar `private-pos-branch.{branchId}` ga qo'shiladi (P2-11); `store`, `branch`,
  `courier`, `user` kanallari avvalgidek. Hodisada kim ko'rishidan qat'i nazar shaxsiy ma'lumot (ism, telefon, manzil,
  narx) yo'q: ilova `GET /staff/orders/{uuid}` yoki `GET /staff/kitchen/tickets` ni qayta so'raydi va server rolga qarab
  javob beradi (oshpaz telefon va manzilni ko'rmaydi).

**M2: `rev`, heartbeat, holat.**

- Har hodisa tanasida `rev`: hodisa borgan har kanalning joriy o'zgarish tokeni, kanal nomi bo'yicha
  (`"rev": {"pos-branch.5": "4711", "store.3": "90210"}`). Token o'nlik raqam satri, har commit +1. Klient o'z kanalining
  oxirgi tokenini N saqlaydi: hodisada `N+1` — hodisani qo'llaydi va N+1 ni saqlaydi; `N` — e'tiborsiz; boshqa qiymat —
  biror narsa o'tkazib yuborilgan: ekranni to'liq qayta o'qiydi. Tokenlarni faqat tenglik va "+1" bilan solishtiring
  (boshlang'ich qiymat tasodifiy, Redis tozalansa boshqa qiymatga sakraydi).
- `realtime.heartbeat` (`pos-branch`, `branch`, `store` kanallariga, har 30 s): `{"at": "...", "interval": 30,
  "rev": {"pos-branch.5": "4711"}}` (boshqa hodisalar kabi obyekt; M2 tuzatishigacha ikki marta kodlangan satr edi, ikkalasini
  ham qabul qilish zarar qilmaydi). `rev` saqlangan tokendan farq qilsa — qayta o'qish. `silence_seconds` (90) davomida
  kanalda hech qanday hodisa yoki heartbeat bo'lmasa real-time ishlamayapti deb hisoblang va tez so'rovga o'ting.
- `GET /api/v1/realtime` (ochiq, tokensiz, bazasiz, 5 s kesh): `{"status": "ok|degraded|off", "live": true,
  "heartbeat_seconds": 30, "silence_seconds": 90, "poll_seconds": {"live": 60, "fallback": 15},
  "reverb": {"key": "...", "host": null, "port": null, "scheme": null}}`. `reverb` real-time o'chiq bo'lsa `null`; `host`
  null — API hostining `/app/` yo'li. Ilova ishga tushganda va har qayta ulanishda o'qiydi, har so'rovda emas.
- `POST /api/broadcasting/auth`: bir token bir kanalga 60 s ichida qayta obuna bo'lsa keshdan imzolanadi (javob va 429
  cheklovi o'zgarmaydi; token yoki kirish huquqi o'zgarsa kesh darhol bekor bo'ladi; [OPERATIONS.md](OPERATIONS.md), 6-bo'lim).

Sozlash: [DEPLOY.md](DEPLOY.md), 9-bo'lim.

## 9. Endpoint guruhlari

Barchasi `/api/v1` ostida. To'liq ro'yxat, parametrlar va javob shakllari — OpenAPI'da.

| Guruh | Endpointlar | Nima uchun |
|---|---|---|
| Kirish | `POST /auth/telegram`, `/auth/phone/send-code`, `/auth/phone/verify`, `/auth/refresh`, `/auth/logout`, `/auth/logout-all` | token olish, yangilash, chiqish |
| Profil | `GET /user`, `POST /user/profile`, `POST /phone/send-code`, `/phone/verify-code`, `GET /me/permissions` | joriy foydalanuvchi, telefonni tasdiqlash, ruxsatlar |
| Qurilmalar | `GET/POST /devices`, `DELETE /devices/{uuid}`, `PUT/DELETE /devices/{uuid}/push-token` | shaxsiy ilovani ro'yxatga olish, push token |
| Terminal | `POST /devices/pair`, `GET /terminal`, `GET /terminal/staff`, `POST/DELETE /devices/{uuid}/staff-session`, `DELETE /terminal`, `POST /terminal/sync-key` (M5 S3: navbat imzo kaliti, "Imzolangan navbat") | POS/KDS ulash va xodim PIN kirishi; `GET /terminal` da `branches` — terminal obuna bo'la oladigan filiallar, `GET /terminal/staff?role=cook,manager` — rol bo'yicha (P2-30); `DELETE /terminal` — terminal o'z tokeni bilan o'zini uzadi (P2-33, [AUTH.md](AUTH.md) 4-bo'lim) |
| Xabar sozlamalari | `GET/PUT /me/notification-preferences`, `GET /notifications`, `POST /notifications/read` | qaysi xabar qaysi kanaldan, ilova ichidagi xabarlar |
| Do'konlar va katalog | `GET /stores`, `GET /catalog`, `GET /catalog/availability`, `POST /stores/{id}/rate` | mijoz uchun do'konlar, menyu (kanal narxi bilan), mavjudlik, baho |
| Manzil va xarita | `GET/POST/PUT/DELETE /addresses`, `GET /locations`, `GET /geocode/reverse`, `/geocode/search` | mijoz manzillari (`latitude` −90…90, `longitude` −180…180, `POST /orders` dagidek; boshqasi 422), viloyat/tuman, geokodlash proksisi |
| Yetkazish hududlari | `GET /stores/{store}/zones`, `GET /delivery/quote` | ochiq: hududlar va yetkazish narxi |
| Buyurtmalar | `GET/POST /orders`, `POST /orders/{uuid}/status`, `/cancel`, `/complete`, `/assign-courier`, `GET /couriers` | yaratish (Idempotency-Key), ro'yxat, holat o'zgartirish, kuryer |
| Xodim buyurtmalari (P2-11) | `GET /staff/orders`, `GET /staff/orders/{uuid}`, `POST /staff/orders/{uuid}/status` | filial doskasi (filtrlar, kursor), tafsilot, rolga qarab holat o'zgartirish |
| Hamkor ilovasi (8-bosqich) | `GET /staff/app/bootstrap`, `GET /staff/alerts` (+ `/{id}/ack`, `/{id}/mute`, `/test`, `/test/confirm`, `/receipts`), `GET/PUT /me/order-alert-subscriptions`, `PUT /me/order-alert-away`, `GET /staff/orders/{uuid}/cancel-preview`, `POST /pos/order-alerts/{order_uuid}/ack`; H2: `POST/DELETE /owner/branches/{id}/pause`, `GET /partner/today`, `GET/PUT /partner/alert-settings` (+ `/sms-phones`, `/sms-phones/confirm`, `/sms-phones/{n}`) | yangi buyurtma signali, ilova boshlanishi, bekor qilishdan oldin pulni ko'rish, pauza, «Bugun», signal SMS'i (9.3-bo'lim) |
| Oshxona ekrani (P2-11) | `GET /staff/kitchen/tickets`, `POST /staff/orders/{uuid}/items/{id}/ready`, `.../recall` | oshxona chiptalari, taom qatorini "tayyor" deb belgilash va qaytarish |
| Buyurtma raqami (P6-13) | `GET /pos/queue`, `POST /pos/queue/blocks`, `POST /pos/orders/{uuid}/ready`, `.../call`, `.../handed` | navbat raqami bloklari, "Tayyorlanmoqda / Tayyor" taxtasi, chaqirish ("Buyurtma raqami va chaqiruv (P6-13)" bo'limi) |
| Mijoz ekrani (P6-14) | `GET /pos/display/state`, `GET /pos/display/queue`, `POST /pos/display/cart` | mijoz ekrani qurilmasi (`display`, terminal tokeni): joriy chek, "Tayyorlanmoqda / Tayyor" taxtasi; kassa chekni ikkinchi ekranga yuboradi ("Mijoz ekrani (P6-14)" bo'limi) |
| Promo, shikoyat | `POST /promo/validate`, `GET/POST /complaints`, `/complaints/{id}/reply`, `/escalate` | promo-kodni oldindan ko'rish, shikoyatlar |
| Ega: menyu | `/owner/categories`, `/owner/products`, `DELETE /owner/products/{id}/image`, `/owner/modifier-groups`, `/owner/products/{id}/modifier-groups`, `/owner/products/{id}/channel-prices`, `/owner/branch-variants` | menyu, rasm, modifikatorlar, kanal narxlari, filial mavjudligi |
| Ega: menyuni rasmdan kiritish | `POST /owner/menu-imports`, `GET /owner/menu-imports/open`, `GET/DELETE /owner/menu-imports/{id}`, `GET/POST/DELETE .../photos/{n}`, `POST .../apply` | rasmlarni yuborish, ro'yxatni kuzatish va tekshirish, menyuga qo'shish ([MENU_PHOTO.md](MENU_PHOTO.md)) |
| Ega: oshxona va stop-list | `/owner/batches` (+ `/adjust`, `/close {empty?}`, `/reopen`), `/owner/stop-list` | qozonlar (bir taomda bir nechta), `last_yields`, stop-list |
| Ega: xodimlar va kirish | `/owner/employees` (+ `invite`, `transfer`), `/owner/staff/{id}/pin`, `/owner/staff/{id}/role`, `/owner/permissions`, `/owner/devices` (+ `pairing-codes`, `revoke`), `/owner/audit-logs` | xodimlar, PIN, rollar, ruxsatlar, terminallar, jurnal |
| Ega: moliya va sozlamalar | `/owner/finance`, `/owner/finance/top-up`, `/owner/payouts`, `/owner/settings` (+ `upload`), `/owner/service-fees`, `/owner/subscription`, `/owner/invoices` | balans, to'ldirish, pul yechish, sozlamalar, xizmat haqi, tarif |
| Ega: hisobot | `GET /owner/analytics`, `POST /reports/export` | ko'rsatkichlar, CSV hisobot (Telegram'ga) |
| Ega: boshqaruv (P2-12) | `/owner/branches`, `/owner/delivery-zones`, `/owner/staff`, `/owner/reports/sales`, `/owner/reports/top-products`, `/owner/reports/export`, `/owner/finance/ledger`, `/owner/finance/wallet`, `GET /owner/payouts`, `GET /owner/payments` | web panel uchun filiallar, hududlar, xodimlar, hisobotlar, moliya tarixi (12-bo'lim) |
| POS sozlamalari (P3-13) | `GET /pos/bootstrap`, `GET /catalog?channel=pos_hall\|pos_takeaway`, `/owner/kitchen-stations`, `/owner/kitchen-station-routes`, `/owner/printers`, `/owner/branches/{id}/pos-settings` | terminal ishga tushishi, POS menyusi, sexlar va yo'naltirish, printerlar, filial POS sozlamalari ("POS sozlamalari (P3-13)" bo'limi) |
| Ega: fiskal (P3-11) | `/owner/fiscal/settings`, `GET /owner/fiscal/readiness`, `GET /owner/fiscal/receipts`, `/owner/fiscal/receipts/{uuid}` (+ `retry`, `rebuild-preview`, `manual`, `manual/photo`) | STIR, soliq rejimi, fiskal drayver, MXIK tayyorligi, cheklar va qayta yuborish ("Fiskal cheklar" bo'limi) |
| POS: bron va nasiya (P3-17) | `/pos/bookings` (+ `calendar`, `{uuid}/confirm`, `/cancel`, `/no-show`, `/arrive`, `/items`, `/deposits`, `.../refund`, `.../retain`), `/pos/customer-accounts` (+ `debtors`, `{uuid}/statement`, `/repayments`, `/adjustments`, `/reminder`) | bron taqvimi va to'qnashuv, oldindan buyurtma, avans (bo'nak cheki), "Keldi", nasiya hisoblari va qarz to'lovi (kredit cheki) ("Bron, avans va nasiya (P3-17)" bo'limi) |
| POS: schyot, to'lov va smena (P3-18) | `/pos/orders/{uuid}/bills`, `/pos/bills/{uuid}/print`, `/pos/bills/{uuid}/payments`, `/pos/bills/{uuid}/fiscal-retry`, `/pos/bills/{uuid}/fiscal-manual`, `POST /pos/orders/{uuid}/close`, `POST /pos/refunds`, `/pos/shifts` (+ `current`, `{uuid}`, `/x-report`, `/cash-movements`, `/close`), `POST /pos/approvals` | schyot va bo'lish, aralash to'lov, sotuv cheki, smena ichida qaytarish, smena, X va Z, menejer PIN tasdig'i ("Schyot, to'lov va smena (P3-18)" bo'limi) |
| Feature flag'lar | `GET /features` | do'kon bo'yicha yoqilgan imkoniyatlar |
| Webhooklar | `POST /payments/click/webhook`, `/payments/payme/webhook`, `/payments/paylov/webhook`, `/telegram/webhook` | serverdan serverga, imzo bilan (Paylov: faqat Basic Auth, "Paylov webhook'i" bo'limi). Payme xatosida `message` — `{uz, ru, en}` obyekti (SetFiscalData xatolari bundan mustasno), tizim xatosi `-32400`, JSON emas `-32700`, noma'lum metod `-32601` (`data` = metod nomi); Click'da majburiy maydon yo'q bo'lsa `-8`. Ishga tushirish: [PAYMENTS_GO_LIVE.md](PAYMENTS_GO_LIVE.md) |
| Xizmat | `GET /health` (va `/api/v1/health`), `POST /api/broadcasting/auth` | monitoring, real-time obuna |

### 9.1. Xodim buyurtmalari va oshxona ekrani (P2-11)

Hamkor paneli doskasi, Mini App xodim ekranlari va oshxona ekrani (KDS) uchun. Oddiy xodim kirishi (Mini App,
ilova, panel) yoki terminaldagi xodim PIN sessiyasi tokeni bilan ishlaydi; terminalning o'z tokeni bu endpointlarga
kirmaydi (401). Kim nimani ko'radi:

| Kim | Qaysi buyurtmalar |
|---|---|
| Ega | do'konning barcha filiallari |
| Menejer, kassir, ofitsiant, oshpaz (filialga biriktirilgan) | faqat o'z filiali |
| Filialsiz xodim | do'konning barcha filiallari |
| Filialga ulangan terminaldagi PIN sessiyasi | faqat shu terminal filiali (masalan, filialsiz oshpaz A filial KDS'ida faqat A ni ko'radi) |
| Kuryer, mijoz | kira olmaydi (403); `GET /orders` avvalgidek |

Boshqa do'kon yoki boshqa filial buyurtmasi — 404 (mavjudligi oshkor qilinmaydi). Filtrda (`branch_id`) o'zi ishlamaydigan
filial — 403, boshqa do'kon filiali — 404.

**`GET /staff/orders`** (`orders.view`) — yangidan eskiga, kursor bilan. Filtrlar: `branch_id`, `scope`
(`active` — jarayonda, `history` — yakunlangan, bekor qilingan, rad etilgan, qaytarilgan), `status` (vergul bilan:
`new,accepted`), `type` (`delivery`, `pickup`, `dine_in`), `channel`, `date` yoki `from`/`to` (do'kon vaqt
mintaqasidagi kunlar, `Y-m-d`, ko'pi bilan 93 kun), `q` (buyurtma raqamining boshi, odam ko'rgandek:
`ORD-` bilan yoki usiz, chiziqchali yoki chiziqchasiz, katta-kichik harf farqsiz; 1–20 belgi: harf, raqam, bitta
chiziqcha, boshida `#` bo'lishi mumkin; to'liq raqam yozilsa o'sha buyurtma birinchi sahifaning boshida, keyin shu bilan
boshlanadigan uzunroqlari), `per_page`, `cursor`. Noto'g'ri qiymat — 422.

**`GET /staff/orders/{uuid}`** (`orders.view`) — tafsilot: taomlar (modifikatorlar, miqdor va birlik — `quantity`,
`unit`, `quantity_label`: `"1.5 kg"`; narxlar; `kitchen_status`, `ready_at`), izoh, `customer`, `delivery`, `courier`,
summalar, vaqtlar (`created_at`, `accepted_at`, `preparing_at`, `ready_at`, `closed_at`) va `status_history`.
Ro'yxat elementida ham xuddi shu maydonlar bor (`status_history` va `refund_by` dan tashqari). Phase 8: hamkor
ilovasi yoqiq do'konda tafsilotda yana `accepted_by` (`{id, name}` yoki `null`) va `next_statuses` (shu xodim hozir qo'ya
oladigan holatlar; `courier_assigned` — `POST /orders/{uuid}/assign-courier` bilan). Egasining 4-qarori:
`refund_by` — `store_own_account`, agar ovqatxonaning o'z to'lov hisobiga (Click, Payme, Uzum, Paynet; Paylov — RIZQIM
qaytara olmagan bo'lsa) tushgan pulni qaytarish yozilgan bo'lsa (pulni ovqatxona o'z kabinetidan qaytaradi, RIZQIM'da u
pul yo'q), aks holda `null` (OPERATIONS.md, 31-bo'lim); `refund_returned` — o'sha qaytarish tugaganmi (provayderning
bekor qilishi kelgan yoki RIZQIM xodimi «Restoran pulni qaytardi» deb belgilagan: panel «Pulni ovqatxona o'z hisobidan
qaytardi» deydi, qaytarish ko'rsatmasini emas), qaytarish bo'lmasa `null`. **Naqd buyurtma** (L to'lqini): `refund_by:
"store_cash"` — pul ovqatxona kassasida, uni restoran naqd qaytaradi; `refund_due` — hali qaytarilmagan summa (qaytarish
bo'lmasa `null`), `can_mark_cash_refunded` — shu xodim qaytarilganini panelda belgilay oladi (kassasi yo'q filial). P2-30: `waiting_seconds` — oshxona
chiptasidagi qoida bilan (qabul qilingandan, qabul qilinmagan bo'lsa yaratilgandan; yangi va oshxonadagi buyurtmada
hozirgacha, keyin tayyor bo'lgunicha, tayyor bo'lmay yopilgan bo'lsa yopilgunicha). Doska ishlayotgan soatni
`accepted_at` (yoki `created_at`) dan o'zi sanaydi, to'xtaganini serverdan oladi.

Summalar qo'shilib jamini beradi: `subtotal` − `discount` + `delivery_price` + `service_charge_amount` + `place_fee_amount` +
`packaging_amount` = `total_price` (stolga xona to'lovi, eng kam summa yoki banket yozilgan bo'lsa, ular faqat kassadagi hisobda).

**Keyinroq olib ketish.** `pickup` — oshxona chiptasidagi shakl (`pickup_at`, `kitchen_fire_at`, `kitchen_fired_at`, `waiting`,
`local_time` "29.12 17:00") yoki `null` (hozirga buyurtma): qabul qilishdan oldin ham bor. Qabul qilingan bunday buyurtmaning
kutishi va SLA `prepare` `kitchen_fire_at` dan sanaladi. Telegram kartasida "Keyinroq olib ketadi: bugun 17:00 ga" va tayyorlashni
qachon boshlash; mijozga "tez orada" emas, "bugun 17:00 ga tayyorlaymiz" deyiladi (`ScheduledPickup::say`).

**To'lovi kutilayotgan onlayn buyurtma** (`new`, usuli `config/orders.php` → `online_payment_methods`, to'lanmagan) hali
ovqatxonaning ishi emas: `awaits_payment: true`. Uni `accepted` qilish — 422 `awaiting_payment` (panel, Mini App, hamkor
ilovasi, Telegram tugmasi, kassa — hammasida; rad etish va bekor qilish ishlaydi), `next_statuses` da `accepted` yo'q. Do'konga
xabar (Telegram kartasi, push, signal, bildirishnoma, `order.created`) checkout'da emas, **to'langanda bir marta** boradi
(`StoreOrderNews`), kartada "To'langan (Click)". Muddati o'tsa yoki mijoz to'lamay bekor qilsa, faqat mijozga aytiladi.
Mijoz buyurtmasidagi `can_cancel` — hozir o'zi bekor qila oladimi. Avvalroq to'lovsiz qabul qilingan buyurtmani mijoz pishirish boshlanguncha bekor qila oladi; to'lovi keyin kelsa, do'konga
"#... to'landi" deb aytiladi.

**`POST /staff/orders/{uuid}/cash-refunded`** (`pos.refund`; PIN sessiyada yo'q) — kassasi yo'q ovqatxona naqd buyurtma
pulini mijozga berganini belgilaydi: bir marta, `refund_due` ning hammasiga; mijozga xabar boradi, javob — buyurtma
tafsiloti. 409 `use_till` (filialda kassa bor: pul undan beriladi), `already_returned`, `nothing_to_return`, `till_money`.

**Kassa olgan pul — bitta yo'l (LR ko'rigi, E1, E2).** Kassa pulini olgan onlayn olib ketish buyurtmasining puli faqat kassada, o'z
schyotidan qaytariladi (`POST /pos/refunds`; olgan smena yopilgan bo'lsa ham — bugungi smenadan). Qolgan summa: to'lov − `pos_refunds` −
oldin qo'lda belgilangani (`TillMoney`), hamma yo'l uni buyurtma qulfi ostida o'qiydi. RIZQIM so'rovi va tasdig'i (422), qo'lda belgi
(422, panelda 409) va `POST /pos/order-refunds/{uuid}/pay` (409) `till_money` bilan rad etiladi, gap hammaga bir xil: «Bu buyurtmaning
puli kassada olingan: uni ovqatxona kassadan qaytaradi.» `GET /staff/orders/{uuid}` va `GET /admin/orders/{uuid}` da
`till_refund_due`: kassa yana qancha qaytarishi (`"0.00"` — hammasi qaytgan, `null` — bunday pul yo'q); hammasi naqd olingan bo'lsa
`refund_by: store_cash`, `refund_returned` ham to'ladi, karta, QR va aralashda `refund_by` `null`.

**Kassadan qaytarish (`pos.cash_in_out`, L to'lqini).** `GET /pos/order-refunds` — xodim filiallarining qaytarilishi hal
qilingan, hali qaytarilmagan naqd marketplace buyurtmalari: `{order_uuid, short_code, amount, order_total, order_type,
customer_name, decided_at, bill_refund?}`. `bill_refund: true` (LR ko'rigi, E1) — kassa pulini olgan, keyin bekor qilingan onlayn olib
ketish buyurtmasi (olgan smena ochiq yoki yopiq): ro'yxat uni faqat ko'rsatadi, pul schyotidan qaytariladi, `pay` — 409 `till_money`. `POST /pos/order-refunds/{uuid}/pay` `{shift_uuid, amount, approval_token?}` (`Idempotency-Key`
majburiy, 428) — pul ochiq smenadan chiqadi: `cash_out`, `order_refund` toifasi, izohda buyurtma raqami; to'lovga
qaytarilgan summa yoziladi, mijozga xabar boradi. Qaysi kalit bilan kelsa ham bir marta: 409 `already_returned`,
`amount_changed` (`data.amount`), `nothing_to_return`, `not_enough_cash` (`data.expected_cash`), `shift_closed`, `till_money`. Internetsiz
yo'q. Komissiya va hisob-kitobga tegmaydi: ular qaytarish tasdiqlanganda bir marta hal qilingan.

**Kim nimani ko'radi (maydonlar).** Mijozning ismi va telefoni (`customer`), yetkazish manzili (`delivery`) va kuryer
(`courier`) faqat `orders.manage` huquqi borlarga (standart: ega, menejer, kassir, ofitsiant). Oshpazga (`orders.view` +
`kitchen.manage`) bu maydonlar `null`, izohdagi telefon raqami niqoblanadi (`+99890*****67`).

**`fleet`** (`GET /staff/orders`, `/staff/orders/{uuid}`, `GET /pos/orders` dagi onlayn buyurtma): faqat "RIZQIM yetkazadi" ni tanlagan restoranning
buyurtmasida: `{state: searching|found|yours, text, name, phone}`; boshqasida kalit yo'q. Mijozning o'z buyurtmasida `fleet: {state:
searching|found|store, text}`. Ma'nosi va matnlari: [FLEET_API.md](FLEET_API.md), "Qidiruv".

**`POST /staff/orders/{uuid}/status`** `{status, reason?, note?, expect_status?, refund?, paid_amount?}` — `status`:
`accepted`, `preparing`, `ready`, `on_the_way` (P2-30), `delivered`, `canceled`, `rejected`. Phase 8 (ixtiyoriy, yo'q
bo'lsa solishtirilmaydi): `expect_status` — odam ko'rgan holat; `refund` va `paid_amount` — bekor qilishda
`cancel-preview` da ko'rsatilgan qiymatlar. Mos kelmasa 409 `stale` (`status`, `status_label`, pul o'zgargan bo'lsa
`preview`), hech narsa o'zgarmaydi. `POST /orders/{uuid}/assign-courier` ham `expect_status` ni oladi. Yangi holat qo'shilmagan, mavjud `OrderStatus` va uning o'tish
qoidalari ishlatiladi.
POS buyurtmasi (`channel`: `pos_hall`, `pos_takeaway`) uchun faqat `accepted`, `preparing`, `ready` qabul qilinadi:
`delivered`, `canceled`, `rejected`, `on_the_way` — 422 `pos_order` (to'lanmagan buyurtma kassadan yo'qolib, stol
bo'shab qolmasligi uchun). POS buyurtmasi `POST /pos/orders/{uuid}/close` yoki `/cancel` bilan tugaydi.
Kim nima qila oladi:

| Kim | O'tishlar |
|---|---|
| `orders.manage` (ega, menejer, kassir, ofitsiant) | qabul qilish, tayyorlash, tayyor, topshirish (olib ketish va zal: `delivered`). P2-33: yetkazish buyurtmasini `delivered` qilish — faqat biriktirilgan kuryer yoki `orders.assign_courier` (ega, menejer) bilan; kassir va ofitsiantga 403 |
| `kitchen.manage` (oshpaz; ega va menejerda ham bor) | faqat `accepted → preparing` va `preparing → ready` |
| `orders.cancel` (ega, menejer) | bekor qilish va rad etish (`reason` majburiy, `POST /orders/{uuid}/status` dagidek) |
| `orders.assign_courier` (ega, menejer) | P2-30: biriktirilgan kuryer buyurtmani olib ketdi — `courier_assigned → on_the_way`. Kuryer biriktirilmagan buyurtma — 422 `courier_required` (avval `POST /orders/{uuid}/assign-courier`) |
| `orders.manage`, do'konda `self_delivery` yoqiq | Yetkazish 1A: `ready` va kuryersiz buyurtma → `on_the_way`: so'ragan odamning o'zi yetkazadi (`courier` u bo'ladi), `delivered` ni ham u bosadi. Tugma `can_send_out` bo'yicha chiziladi (flag o'chiq do'konda bu kalit yo'q). Boshqasi olib ketgan bo'lsa o'zgarmagan 200, `message` da ismi; shu orada kuryer biriktirilgan bo'lsa 409 `stale`. `GET /owner/settings` da `payment_settings.delivery_by` (`store`\|`none`) — `delivery_enabled` ning o'zi, POST ikkalasini ham tushunadi (`rizqim` hozircha 422). X/Z hisobotda `self_delivery_cash` (o'qish uchun, hech bir jamiga kirmaydi): eshikda olingan to'liq naqd, keyin pul qaytarilsa ham o'zgarmaydi. Har bir yetkazish ko'pi bilan bitta Z da turadi: olib borgan odamning shu filialda bugungi ish kunidagi o'z ochiq smenasi bo'lsa o'shaniki, bo'lmasa filialda birinchi yopilgan Z niki; yopilguncha har bir ochiq smenaning X ida ko'rinadi. Smena ochilishidan 3 kundan ko'proq oldin yetkazilgani kirmaydi, smena ochiq paytdagisi doim kiradi; hali smena ochmagan filialda yozilmaydi. Flag yo'lda o'chirilsa ham bu buyurtma o'zi yetkazilgan bo'lib qoladi (qator, do'kon raqami, qarz yo'q). Kuryersiz `ready`/`preparing` buyurtmani kuryer nomlamasdan biriktirish endi egani tanlamaydi: 422 (kuryer topilmadi) |

Ruxsat yo'q — 403, holat mashinasi ruxsat bermasa — 422, xuddi shu holat — 200 (o'zgarishsiz). P2-33: buyurtma
oshxonadan chiqsa (`on_the_way`, `delivery`, `delivered`) uning hali `pending` qatorlari ham `ready` bo'ladi (taom
kuryer yoki mijoz bilan ketdi), doskadagi `items_ready` to'g'ri qoladi. Kuryer biriktirish —
avvalgidek `POST /orders/{uuid}/assign-courier` (P2-30 dan `orders.assign_courier` ruxsati bilan, rol emas). Doska
endi `on_the_way` ni ham shu endpoint orqali yuboradi; eski `POST /orders/{uuid}/status` ishlashda davom etadi. Buyurtma `ready` bo'lganda (qaysi yo'l bilan bo'lmasin: KDS, panel,
Telegram tugmasi) uning hamma qatorlari ham `ready` bo'ladi. Har o'zgarish holat tarixiga va harakatlar jurnaliga
(PIN sessiyasida terminal bilan) yoziladi, mijozga avvalgidek xabar boradi.

**`GET /staff/kitchen/tickets`** (`kitchen.manage` yoki `orders.view`) — oshxona chiptalari: `accepted` va
`preparing` buyurtmalar (`include_ready=1` bilan `ready` ham; P3-35 dan `true`/`false` ham qabul qilinadi), eskisidan yangisiga, eng ko'pi 200. **P2-33: oshxona
qatorlar holatiga qarab ishlaydi.** Dispetcher taom hali pishayotganda kuryer biriktirsa (`preparing →
courier_assigned`), buyurtma chiptalarda qoladi — toki hech bo'lmasa bitta qatori `pending` ekan; `include_ready=1` bilan
har qanday `courier_assigned` buyurtma ham (kuryer hali olib ketmagan). `on_the_way` va undan keyingilari chiptada
yo'q: buyurtma yo'lga chiqqanda qolgan qatorlari yopiladi (`ready`), chunki taom kuryer bilan ketgan. `branch_id` ixtiyoriy.
Chiptada: buyurtma raqami, turi, kanali, stol (`hall_ref`, `table_ref`), mehmonlar soni, izoh (telefon niqoblangan),
taomlar (modifikatorlar, miqdor/vazn, `kitchen_status`, `ready_at`; narxsiz), `items_total`, `items_ready`,
`created_at`, `accepted_at`, `preparing_at`, `ready_at` va `waiting_seconds` (qabul qilingandan — qabul qilinmagan
bo'lsa yaratilgandan — hozirgacha yoki tayyor bo'lgunicha). Mijoz ma'lumoti yo'q. Ekran vaqtni `accepted_at` dan o'zi
sanab turadi.

**P3-26: bekor qilingan chiptalar.** `canceled_within` (daqiqa, 1–60) berilsa, shu vaqt ichida bekor qilingan yoki rad
etilgan va oshxonaga yetib borgan (qatori yuborilgan yoki onlayn buyurtma qabul qilingan) buyurtmalar ham jonli
chiptalardan keyin keladi: `status` (`canceled`/`rejected`), `canceled_at` va qatorlari o'z holicha (o'chirilganlari
`voided_at` bilan) — ekran ularni yo'qotmasdan ustidan chizadi. Jonli chiptada `canceled_at: null`. Jami 200 tadan
oshsa `meta.truncated: true`.

**`POST /staff/orders/{uuid}/items/{id}/ready`** (`kitchen.manage`) — taom qatori tayyor ("bump"). Faqat buyurtma
`accepted` yoki `preparing` bo'lganda (aks holda 422, `data.reason = kitchen_status`). **P3-26:** ushlab turilgan
(`fire_mode = hold`) va `due_at` vaqti bor oldindan buyurtma qatori (osh soatlab oldin pishiriladi) kassa yubormasdan
ham "tayyor" bo'la oladi: tayyor — yuborilgan degani, qator shu payt `sent_at` va sexini oladi, buyurtma `version` i
oshadi. `due_at` siz ushlab turilgan qator — avvalgidek 422 `kitchen_status`. Qabul qilingan buyurtmada birinchi
"tayyor" uni `preparing` ga o'tkazadi. **Oxirgi qator tayyor bo'lganda buyurtma o'zi `ready` bo'ladi** — faqat
yetkazish va olib ketish buyurtmalarida (mijoz yoki kuryer kutyapti). Zal buyurtmasi (`dine_in`) stol yopilguncha
`preparing` da qoladi ([POS_SPEC.md](POS_SPEC.md), 3-bo'lim); uni oshpaz xohlasa `status = ready` bilan o'zi belgilaydi.
Qayta yuborilsa — 200, o'zgarishsiz. **P2-33:** `courier_assigned` buyurtmada ham "tayyor" va qaytarish ishlaydi,
lekin holat o'zgarmaydi (oxirgi qator tayyor bo'lsa ham buyurtma `courier_assigned` da qoladi: kuryer kutyapti;
qaytarish ham `preparing` ga o'tkazmaydi). **`.../recall`** — xato bosilgan "tayyor"ni qaytarish (qator yana `pending`),
buyurtma `accepted`/`preparing` bo'lganda. **P2-30:** oxirgi "tayyor" buyurtmani o'zi `ready` qilgan bo'lsa ham
qaytarish mumkin (`kitchen.manage`), toki buyurtmaga kuryer biriktirilmagan, u yo'lga chiqmagan va topshirilmagan
ekan: qator `pending`, buyurtma yana `preparing` (holat tarixi, jurnal, `order.status_changed`); keyingi oxirgi
"tayyor" uni yana `ready` qiladi. `ready → preparing` faqat shu yo'l bilan: holat endpointlari uni qabul qilmaydi (422).
Yo'lda yoki yakunlangan buyurtma — 422 `kitchen_status` (P2-33 gacha kuryer biriktirilgani ham).

**Xabarlar (P2-33).** Buyurtma `ready` bo'lganda kuryerlarga (biriktirilgan kuryerga yoki filial kuryerlariga, ular
bo'lmasa menejer/egaga) xabar faqat **yetkazish** buyurtmasida boradi; olib ketish va zal buyurtmasida kuryer
chaqirilmaydi (mijozga avvalgidek xabar boradi). Oshxonaning o'z tuzatishi xabar emas: `ready` buyurtmadan qatorni
qaytarish (`ready → preparing`) va undan keyingi qayta `ready` (oxirgi "tayyor" yoki status tugmasi) mijozga ham,
kuryerga ham qayta xabar yubormaydi — ular "tayyor" ni bir marta eshitgan. Holat tarixi, jurnal va real-time hodisalar
(`order.status_changed`, `kitchen.item_status_changed`) avvalgidek; buyurtma topshirilgani (`delivered`) yana xabar. Ikkalasi ham chiptani qaytaradi va
`kitchen.item_status_changed` hodisasini yuboradi. Boshqa buyurtma qatori — 404.

### 9.2. Kuryer ilovasi poydevori (7-bosqich, K0)

Reja: [PHASE7_PLAN.md](PHASE7_PLAN.md). K0 da **yangi yo'l yo'q**; quyidagilar K1 quradigan narsalarning serverdagi
tayanchi. `courier_app` bayrog'i o'chiq do'konda (standart) hech bir javob va buyurtma harakati o'zgarmaydi.

- **Bayroq.** `Features::COURIER_APP` (`courier_app`, Pennant, do'kon bo'yicha, standart o'chiq; Boshqaruv markazi >
  Feature flaglar). `GET /features` javobida **ko'rinmaydi** (`client: false`): o'chiq do'konning hech bir javobi
  o'zgarmasin. Server uni `Features::enabledFor()` bilan o'qiydi: faqat o'qiydi, `features` jadvaliga hech narsa
  yozmaydi (Pennant'ning o'z tekshiruvi birinchi o'qishda qator qo'shadi, bu buyurtma tranzaksiyasi ichida xavfli).
- **`feature:<bayroq>` middleware'i** (`EnsureFeature`, auth'dan keyin): chaqiruvchining do'konida bayroq o'chiq bo'lsa
  403 `{success: false, message, data: {reason: "<bayroq>_off"}}`, ya'ni `feature:courier_app` → `courier_app_off`.
  Do'kon `BindTenant` bog'laydigan do'kon: xodimniki yoki terminalniki. Do'konsiz chaqiruvchi (mijoz, qatorida eski
  `store_id` qolgan bo'lsa ham; platforma xodimi) bayroqning standart qiymatini oladi.
- **`idempotency.required`**: 5-bo'lim.
- **`DeliveryTracker`** (`App\Domain\Courier\Contracts`): `OrderStatusService::transition` bayroq yoqiq do'konning har
  haqiqiy harakatida bog'langan kuzatuvchini chaqiradi, o'sha tranzaksiyada va buyurtma qatori qulfi ostida:
  `guard(DeliveryMove)` hech narsa yozilmasidan oldin (rad eta oladi: `OrderTransitionException`), `record(DeliveryMove)`
  buyurtma, biriktirish va tarix yozilgach. Takror so'rov (yo'q-amal) chaqirmaydi. K0 da hech narsa bog'lanmagan: bayroq
  o'qilmaydi ham. K1 o'z amalga oshirishini bog'laydi (`deliveries` qatori), K2 pulni.
  - **Rad etish**: `new OrderTransitionException(message, 409, reason, data)`. Buyurtma yo'llari
    (`PUT /orders/{uuid}/status`, `POST /staff/orders/{uuid}/status`, `POST /orders/{uuid}/assign-courier`, `POST /orders/{uuid}/complete`) 409 ni
    `{success: false, message, data: {reason, ...data}}` bilan qaytaradi (masalan `not_ready`; `cash_limit` limit va
    balans bilan). Boshqa kodlar (422, 403) avvalgidek bo'sh `data` bilan; bayroqsiz do'konda 409 yo'q.
  - **Holatni o'zgartirmaydigan o'tishlar** (qabul, yetib keldi, yetkaza olmadi, qaytardi) `transition` uchun yo'q-amal
    va kuzatuvchiga kelmaydi: egasi ularni `OrderStatusService::locked($order, fn (Order $locked) => ...)` ichida
    bajaradi (tranzaksiya, o'sha buyurtma qatori qulfi; ichida `transition` chaqirish mumkin).
  - `DeliveryMove::courierAutoPicked`: kuryerni chaqiruvchi aytmagan, `transition` filialning eng kam yuklisini olgan
    (smena va taklifni bilmaydi); K1 `guard()` da rad etadi.
  - `DeliveryMove::withholdRestock()` (`guard()` da, bekor qilishda): ombor tiklanmaydi va isrof yoziladi, sabab
    qanday bo'lmasin (yetkazishi `failed` bo'lgan buyurtmani Mini App, Telegram yoki paneldan bekor qilish).
- **Kuryerni bo'shatish**: `OrderStatusService::releaseCourier($order, $actor)`. Buyurtma `courier_assigned` dan
  **oldingi holatiga** (tarixdan: `preparing` yoki `ready`; tarix aytmasa `ready`) qaytadi, `courier_id` bo'shaydi, joriy
  biriktirish yopiladi. Jim: mijozga xabar yo'q, `result->quiet`, **oshxona qatorlariga tegilmaydi** (oddiy `ready`
  hamma qatorni tayyor qiladi). Bo'shatilgan kuryer `order.status_changed` ni o'z kanalida oladi. Huquq
  (`OrderPolicy::releaseCourier`): `orders.assign_courier` egasi yoki buyurtma biriktirilgan xodimning o'zi; `null`
  aktyor: tizim. Yo'ldagi buyurtma: 409 `already_picked_up`; kuryer kutmayotgan buyurtma: yo'q-amal.
  - **Oshxona qatorlari tuzatadi** (kuryer kutganda oshxona ishlagan, holat o'zgarmagan): `preparing` dan biriktirilgan
    va pishirilayotgan qator qolmagan bo'lsa buyurtma **`ready`** ga o'tadi va bu bo'shatish **jim emas**: "tayyor"
    ni hali hech kim eshitmagan, mijoz bir marta eshitadi, `result->quiet = false` (chaqiruvchi xodimlarga
    `OrderAlertService::statusChanged($order, 'ready')` yuboradi). Avval `ready` bo'lgan buyurtmada jim. `ready` dan
    biriktirilgan va qator oshpazga qaytarilgan bo'lsa buyurtma `preparing` ga qaytadi (jim), oxirgi bosish uni yana
    `ready` qiladi.
  - Bo'shatish yozgan tarix qatori (`from_status = courier_assigned`) "tayyor bo'ldi"/"pishirish boshlandi" vaqti
    sifatida o'qilmaydi (xodim taxtasidagi vaqtlar, boshqaruv markazining "tayyor, kuryer yo'q" soati, ega hisobotidagi
    tayyorlash vaqti), faqat buyurtmaning yagona `ready` qatori bo'lsa o'qiladi.
  - K1: bo'shatishda buyurtmaning ochiq Telegram "olaman" tugmalari bekor qilinadi.
- **Yo'lda qayta biriktirish**: `transition($order, <o'z holati: on_the_way yoki delivery>, $actor, ['courier_id' => N,
  'reassign_on_the_way' => true])`. Buyurtma yo'lda qoladi, kuryer almashadi, **bitta** joriy `order_assignments`
  qatori qoladi, ikkala kuryer ham hodisa oladi. Bu variant so'rov maydoni emas: bugungi `POST /orders/{uuid}/status` va
  `/assign-courier` yo'ldagi buyurtmada avvalgidek 422 beradi. **Mijozga jim**: "yo'lga chiqdi" xabari (Telegram, push,
  lenta) qayta yuborilmaydi, `result->quiet = true` (xodimlarga ham xabar yo'q); yangi kuryer Telegram'da "Buyurtma
  yo'lda!" kartasini o'z "Yetkazildi" tugmasi bilan oladi (`OrderStatusUpdated::customerQuiet`). K1: mijozga qisqa
  "Kuryeringiz almashdi: ism, telefon" xabari va eski kuryerga `reassigned` pushi.
- **Bekor qilish sabablari**: `delivery_failed_absent`, `delivery_failed_refused`, `delivery_failed_address`
  (`CancelReason`). Faqat **yo'ldagi yetkazish buyurtmasi** uchun va faqat bayroq yoqiq do'konda (aks holda 422
  `reason`). Xodim tanlaydigan ro'yxatlarda (`staffValues`, Telegram tugmalari, panel) **yo'q**, shuning uchun mavjud
  holat yo'llari ularni qabul qilmaydi (422); K1 ning `resolve-failure` yo'li beradi. Bunday bekor qilish **omborni
  tiklamaydi** (`CancelReason::restocks()`): ovqat oshxonadan chiqib ketgan. K2-FM2: ovqat kuryer bilan do'kondan chiqqan bo'lsa, **boshqa sabablarda ham** tiklanmaydi. Isrof yozuvi: holat tarixida "Ovqat omborga
  qaytarilmadi (isrof): …" va `order.cancelled` jurnal yozuvida `no_restock: true`, `wasted_items: [{product_variant_id,
  product_name, quantity}]`. Komissiya yozilmaydi (u faqat `delivered` da); keshbek va to'lov qaytarimi har qanday bekor
  qilishdagidek. Bekor qilingan (`void`) qator isrofga kirmaydi; qozon porsiyasi ham tiklanmaydi. **Masalliq daftari**
  (K2-S6): retseptli do'konda bu ovqatning masalliqlarini 5 daqiqalik supurish `waste` harakati bilan bir marta yozadi
  (bekor qilish vaqti bilan, isrof hisobotida `voided_cooked`; [STOCK.md](STOCK.md) 10-bo'lim); bekor qilishning o'zi
  daftarga tegmaydi. Hisobotlar: bu uch sabab do'konning bekor qilish ulushiga kirmasligi kerak (K4-6; bugun kiradi).
- **Ilova turlari**: `DeviceApp::COURIER` (`courier`, `X-Rizqim-App: courier`; shaxsiy qurilma, juftlash kodi bilan
  terminalga yozilmaydi) va `ClientErrorApp::COURIER` (`courier`): kuryer ilovasi xatolarini foydalanuvchi tokeni bilan
  `POST /client-errors` ga yuboradi (`/pos/client-errors` terminallar uchun).
- **Kuryerning `GET /orders` javobi** X to'lqinida qisqartirilgan (`CourierOrderPresenter`): komissiya, mijoz balansi,
  Telegram id yo'q. Ekran o'qiydigan maydonlar ro'yxati `tests/Feature/Courier/HooksCourierOrderShapeTest.php` da.

### 9.3. Hamkor ilovasi: yangi buyurtma signali (8-bosqich, H0–H2)

Reja: [PHASE8_PLAN.md](PHASE8_PLAN.md); yoqish, nosozlik va pilot: [PARTNER_APP.md](PARTNER_APP.md). Har javob, rad, hodisa va
pushning **to'liq namunasi**: `packages/api-spec/fixtures/partner/` (qoidalari `README.md` da). Quyida faqat ma'nosi.

**Umumiy.** Hammasi `partner_app` bayrog'i yoqiq do'kon xodimi uchun (standart o'chiq, `GET /features` da ko'rinmaydi).
Rad tanasi doim `{success: false, message, data: {reason}}`:

| Kod, `reason` | Qachon |
|---|---|
| 401 | token yo'q yoki bekor qilingan |
| 403 `partner_app_off` | do'konda ilova yoqilmagan |
| 403 `staff_session_not_allowed` | terminaldagi PIN sessiyasi (`/pos/order-alerts` dan boshqa hamma yo'lda) |
| 403 `role_not_supported` | ega yoki menejer emas: `bootstrap` da doim, `GET /staff/alerts` da ilovadan kirganda, obunada `ring`/`escalation` so'raganda |
| 403 `device_mismatch` | `device_uuid` chaqiruvchining hamkor ilovasi o'rnatilgan faol telefoni emas |
| 403, `data: {}` | ruxsat yo'q (`orders.manage`, `orders.cancel`) |
| 404 `not_found` | signal, buyurtma yoki filial chaqiruvchining do'koni va filialida yo'q |
| 409 `last_listener` | shu odamdan keyin filial signalini eshitadigan hech kim qolmaydi (`data.branches`); hech narsa o'zgarmaydi |
| 409 `stale` | buyurtma yoki uning puli odam ko'rganidan o'zgargan (pastda) |
| 422 `decision_required` | «Ko'rdim» emas, qabul yoki rad qilish kerak |
| 422 `validation` | noto'g'ri maydon (`data.errors`) |
| 429, `data: {}` | chegara; `Retry-After` |

Ilova yo'llarida `Idempotency-Key` yo'q: har so'rovni takrorlash zararsiz. Vaqtlar ISO 8601, UTC, millisekund bilan;
so'rovdagi vaqtda mintaqa shart. Mijozning ismi, raqami, manzili va buyurtma summasi signal javoblari, hodisalari va
pushlarida yo'q. Server ilova versiyasi uchun hech qaysi yo'lda rad etmaydi.

**`GET /staff/app/bootstrap`** — kirgandan keyin va ilovaga har qaytishda birinchi so'rov: `user`, `store`, `branches[]`
(`alert_ready`: `false` bo'lsa u yerda yangi buyurtma aniq chaladigan telefon yo'q), `linked_stores[]` (signali shu telefonda ham
chaladigan boshqa do'konlar), `permissions`, `features.courier_app`, `alert` (`ready`: shu telefon; `away_until`), `app`
(`min_build`, `latest_build`, `update_url`: `min_build` dan eski ilova signaldan boshqa ekranlarini yopadi), `server_time`.

**`GET /staff/alerts`** `?branch_id=` (`orders.manage`; shartli so'rov, 7.1) — hozir chalinayotgan signallar, eskisi birinchi:
`{alerts: [{id, order_uuid, short_code, store_id, branch_id, kind, state, started_at, phone_ring_at, ring_until, tier, ring,
type, paid, version}], server_time}`.

- `kind`: `accept` — buyurtma qaror kutmoqda (`POST /staff/orders/{uuid}/status`); `seen` — onlayn to'langan, kimdir ko'rishi
  kerak (`ack`).
- `phone_ring_at`: telefonlar shu paytdan chaladi (kassasi ishlab turgan filialda birinchi 15 soniya kassaniki). Ilova
  buni `server_time` bo'yicha sanaydi, o'z soati bo'yicha emas.
- `tier`: bajarilgan oxirgi pog'ona (0 hali, 1 telefonlar, 2 eskalatsiya va Telegram guruhi, 3 SMS, 4 markaz).
- `ring`: **shu odamning ochiq ilovasi shu signalda ovoz chiqarsinmi**, pushlar bilan bitta qoida. `false`: filial uchun `off`,
  `escalation` va 2-pog'ona hali kelmagan, «Ishda emasman», yoki shu telefonda ovozi o'chirilgan. Boshqa hech kimning telefoni
  chala olmasa, tanlovi qanday bo'lmasin `true` (yagona eshituvchi hech qachon jim qilinmaydi; faqat o'zi shu signal
  ovozini o'chirgan telefon jim). `false` signalni **yashirmaydi**: karta ko'rinib turadi, faqat ovozsiz. Maydon yo'q
  bo'lsa `true` deb oling. Shu signal uchun `ring` pushi kelsa ilova chaladi va ro'yxatni qayta o'qiydi.

**`POST /staff/alerts/{id}/ack`** (`orders.manage`, tanasiz) — «Ko'rdim»: `{id, order_uuid, state, acked_at, acked_by, ack_via,
ack_reason, version}`, hamma telefon jim. Allaqachon javob berilgan bo'lsa 200 va kim birinchi bo'lgani. `expired` da kech
javob yoziladi, holat o'zgarmaydi. `accept` turida 422 `decision_required`.

**`POST /staff/alerts/{id}/mute`** `{device_uuid}` — shu signal shu telefonda boshqa chalmaydi; qolgan telefonlar va
eskalatsiya davom etadi.

**`POST /staff/alerts/test`** (tanasiz) — 15 soniyadan keyin chaqiruvchining telefonlariga sinov signali: `{send_at, devices}`
(`devices: 0` — push tokeni bor telefon yo'q). **`POST /staff/alerts/test/confirm`** `{device_uuid}` — «Eshitdim»: telefon
endi tayyor (`alert_ready_at`).

**`POST /staff/alerts/receipts`** `{device_uuid, channel_enabled, items: [{alert_id, seq, received_at, clock, shown, priority,
dnd}]}` — telefon qaysi takrorlarni olgani (o'lchov uchun), ko'pi 50 ta, bo'sh ro'yxat ham mumkin. `channel_enabled: false`
telefonni tayyor emas deb belgilaydi, `true` belgini oladi. Notanish yozuv o'tkazib yuboriladi. Javob `{server_time}`.

**`GET` va `PUT /me/order-alert-subscriptions`** `{subscriptions: [{branch_id, mode}]}` — qaysi filial signali qanday
keladi: `ring`, `escalation` (90 soniyada hech kim javob bermasa), `off`, `null` (odatdagidek: menejer `ring`; ega, filialda
ilovasi bor menejer bo'lsa `escalation`, bo'lmasa `ring`). `branch_id: null` — qolgan hamma filial. `PUT` butun ro'yxatni
almashtiradi. Ega va menejerdan boshqa xodim faqat `off`/`null` yoza oladi.

**`PUT /me/order-alert-away`** `{minutes}` yoki `{until}` (bittasi, ko'pi 7 kun; `until: null` — ishga qaytdim) — «Ishda
emasman». Ikkalasi ham oxirgi eshituvchiga 409 `last_listener` beradi.

**`GET /staff/orders/{uuid}/cancel-preview`** (`orders.cancel`) — hech narsa yozmaydi: bekor qilinsa pul nima bo'lishi.
`{status, allowed, reasons[], paid_amount, refund, refunds[], text, hold_required}`. Ilova pulni o'zi hisoblamaydi, `text` ni
ko'rsatadi; `hold_required` da tugma bosib turiladi. `refund`: `none`, `balance`, `provider_auto`, `manual`, `store_own`
(notanish qiymat `manual`). Keyin `POST /staff/orders/{uuid}/status` ga `status` → `expect_status`, `refund` va `paid_amount`
o'zgartirilmasdan yuboriladi (9.1): orada o'zgargan bo'lsa 409 `stale`, pul o'zgarganida yangi `data.preview` bilan.
Buyurtma allaqachon so'ralgan holatda bo'lsa 200: kim qabul qilgani tafsilotdagi `accepted_by` da.

**Boshqaruv (H2).** Shartnoma muzlatilgan, yo'llar hali qurilmagan: 501 `not_implemented` (ruxsat va tana tekshiruvidan keyin).
Boshqa filial yoki do'konniki 404 `not_found`. Qoidalar: [PHASE8_PLAN.md](PHASE8_PLAN.md) 6.8.

- **`POST /owner/branches/{id}/pause`** `{minutes: 15|30|60|120}` yoki `{until_close: true}` (`branches.manage`) — filial marketpleys uchun
  vaqtincha yopiladi va o'zi ochiladi: `{branch_id, status, is_open_now, pause: {until} | null, server_time}`. Takror so'rov muddatni
  almashtiradi. 409 `branch_not_open` (qo'lda yopilgan), 422 `no_closing_time`, `outside_hours`. **`DELETE`** — hozir ochish; pauza bo'lmasa ham 200.
- **`GET /partner/today`** `?branch_id=` (`reports.view`) — bugungi buyurtmalar, tushum (`GET /owner/reports/sales` bilan bir xil
  raqamlar) va signal: `alarm {answered_count, missed_count, median_seconds}`. Ko'pi bilan bir daqiqa eski (`computed_at`).
- **`GET /partner/alert-settings`** `?branch_id=` (`orders.manage`), **`PUT`** `{branch_id, sms_enabled}` (`settings.manage`) —
  `{branch_id, sms_enabled, sms_phones: [{n, phone, verified_at}], max_sms_phones}`; `phone` doim yashirilgan (`+99890*****67`).
- **`POST …/sms-phones`** `{branch_id, phone}` kod yuboradi: `{phone, expires_in, resend_in}`; **`POST …/sms-phones/confirm`**
  `{branch_id, phone, code}` raqamni saqlaydi; **`DELETE …/sms-phones/{n}?branch_id=`** o'chiradi (hammasi `settings.manage`). 409 `phone_limit`,
  `phone_exists`; 422 `code_invalid`, `code_expired`; 429; 503 `sms_failed`. Bu kod bilan hisobga kirib bo'lmaydi.

**`POST /pos/order-alerts/{order_uuid}/ack`** (`orders.manage` yoki `kitchen.manage`; PIN sessiyasi ham, `Idempotency-Key`
ixtiyoriy) — kassa yoki oshxona ekranidan «Ko'rdim», buyurtma `uuid` si bo'yicha; `ack_via: pos`.

**Hodisalar** (8-bo'lim): `alert.opened`, `alert.closed` — `private-store` va `private-branch` da, faqat ishora. `alert.opened`
signal ochilganda, telefonlar navbati kelganda va 2-pog'onada keladi. Bayroq o'chiq do'konda umuman yo'q.

**Push** (FCM, faqat `data`, qiymatlari satr, `android.priority: HIGH`): `type: order_alert` va `event`:

| `event` | Maydonlar | Yashash |
|---|---|---|
| `ring` | `alert_id`, `seq` (signal umri davomida o'sadi, hamma telefonda bir xil), `order_uuid`, `short_code`, `store_id`, `branch_id`, `kind`, `title`, `body`, `sent_at` | 30 s |
| `stop` | `alert_id`, `reason` (`accepted`, `rejected`, `seen`, `canceled`, `expired`), `title`, `body` | 60 s |
| `test` | `seq` (epoch ms), `title`, `body`, `sent_at` | 30 s |

`stop` dan keyin kelgan yoki `seq` i eski `ring` chalmaydi. Signal aniq chaladigan odamning hamkor va kuryer ilovasiga
oddiy `staff_new_order` pushi yuborilmaydi (bir telefonda ikki ovoz bo'lmasin); Telegram va veb o'zgarmaydi.

## 10. OpenAPI spetsifikatsiyasi va klientlar

- Fayl: `packages/api-spec/openapi.json` (OpenAPI 3.1). Qo'lda tahrirlanmaydi: Scramble uni koddan (marshrutlar,
  validatsiya, modellar, controllerlardagi `#[...]` izohlar) yaratadi.
- Brauzerda: backend'da `/docs/api` (JSON: `/docs/api.json`). `local`/`testing` da ochiq, boshqa muhitda faqat
  superadmin (`API_DOCS_PUBLIC=true` hammaga ochadi).
- Klientlar: `packages/ts/api-client` (`@rizqim/api-client`: `openapi-typescript` turlari + `openapi-fetch`),
  `packages/dart/rizqim_api` (`swagger_parser` + Retrofit; kirish qatlami — terminal ulash, PIN, refresh — qo'lda
  yozilgan).

API o'zgarganda (backend'da), shu tartibda:

```bash
cd backend
php artisan migrate                      # model sxemalari jadval ustunlaridan olinadi
php artisan api-spec:export              # packages/api-spec/openapi.json
cd ../packages/ts/api-client && npm run generate
cd ../../.. && PATH=/opt/flutter/bin:$PATH PUB_CACHE=/opt/pub-cache bash packages/dart/rizqim_api/tool/generate.sh
```

(`PATH`/`PUB_CACHE` — Flutter shu yo'lda o'rnatilgan muhit uchun; o'z kompyuteringizda `flutter` PATH'da bo'lsa kerak
emas.) Uchala natijani ham commit qiling. CI `api-spec:export --check`, `npm run check:generated` va Dart klient
farqini tekshiradi: biri orqada qolsa, job yiqiladi.

Yangi endpoint yozganda: javob shaklini `#[ApiDocResponse(...)]`, so'rov parametrlarini `#[QueryParameter(...)]` bilan
izohlang, aks holda klientda tur `unknown` bo'lib qoladi.

## 11. Yangi endpoint uchun nazorat ro'yxati

- `/api/v1` ichida, mavjud javob shakllarini o'zgartirmasdan.
- `auth:sanctum` + `staff.store` + kerakli `permission:...`; pul, sozlama, xodim bo'lsa `not-staff-session`.
- Do'kon va filial bo'yicha ajratish controller'da, boshqa do'kon yozuvi uchun test (404).
- Pul — `App\Support\Money`; miqdor — `App\Support\Quantity`.
- O'zgartiruvchi va qayta yuborilishi mumkin bo'lgan so'rovda — `EnsureIdempotency`.
- Kerak bo'lsa alohida rate limiter (`AppServiceProvider` yoki `AccessServiceProvider`).
- Muhim harakat — `AuditLogger` orqali jurnalga.
- Oxirida spetsifikatsiya va ikkala klientni qayta yarating (10-bo'lim).

## 12. Boshqaruv API xaritasi (P2-12)

Hamkor web paneli (`partner/web`, 2-bosqich, to'lqin 2) ega va menejer eski do'kon panelida (P4-33 da olib tashlangan) va
Mini App'ning ega ekranlarida qiladigan hamma ishni API orqali qiladi. Quyida har bir imkoniyat qaysi endpointga to'g'ri
kelishi. "Yangi" — P2-12 da qo'shilgan; "bor" — oldin ham bor edi; API'ga chiqmaganlari va sababi pastda. Eski
panellarning to'liq xaritasi: [PHASE4_PLAN.md](PHASE4_PLAN.md), 8-bo'lim.
Hamma yangi endpointlar: `auth:sanctum` + `staff.store` + ruxsat, do'kon va filial bo'yicha ajratilgan (boshqa do'konniki
— 404, o'z do'konidagi begona filial — 403), id'lar 18 xonagacha (`RowId`), xato xabarlari o'zbekcha, pul — ikki xonali
satr (`"12000.00"`), sanalar do'kon vaqt mintaqasida (`stores.timezone`, standart `Asia/Tashkent`).

### Xarita

| Ekran (eski do'kon paneli / Mini App) | Imkoniyat | API | Ruxsat | Holat |
|---|---|---|---|---|
| Buyurtmalar / Mini App menejer ekrani | ro'yxat, tafsilot, holat, bekor qilish, kuryer | `GET /orders`, `/staff/orders*` (P2-11), `POST /orders/{uuid}/status`, `/cancel`, `/assign-courier`, `GET /couriers` | `orders.*` (kuryer — `orders.assign_courier`, P2-30) | bor (P2-11) |
| Buyurtmalar | pulni qaytarish | boshqaruv markazi: `/admin/orders/{uuid}/refund-requests`, `/admin/refund-requests/*` | `admin.orders.refund_request`, `admin.orders.refund_approve` (jamoa, ikki kishi) | hamkor paneliga chiqmaydi |
| Mahsulotlar / Mini App menyu | taom, variant, vazn, rasm, faol/nofaol | `GET/POST /owner/products`, `POST/DELETE /owner/products/{id}`, `DELETE /owner/products/{id}/image` (P2-30) | `menu.view` (o'qish), `menu.manage` (o'zgartirish; P2-30 gacha — faqat ega roli) | bor; menyudagi o'rni (`sort_order`) — yangi; `modifier_group_links`, yangi variant qoldig'i (`stock`), rasmni o'chirish — P2-30 |
| Mahsulotlar | kategoriyalar | `GET /owner/categories` (yaratish — superadmin) | `menu.view` | bor |
| Qo'shimchalar guruhlari | guruh, modifikator, taomga ulash | `/owner/modifier-groups*`, `PUT /owner/products/{id}/modifier-groups` | `menu.manage` | bor |
| Mahsulotlar | menyuni rasmdan kiritish | `/owner/menu-imports*` (`GET /features` da `menu_photo: true` bo'lsa; kalit yo'q = o'chiq) | `menu.manage` | yangi |
| Mahsulotlar | kanal narxlari | `GET/PUT /owner/products/{id}/channel-prices` | `menu.manage` | bor |
| Stop-list | qo'shish, olib tashlash | `/owner/stop-list*` | `stoplist.manage` | bor |
| Qozon qoldig'i | ochish, sanash, "Tugadi" | `/owner/batches*` | `batches.manage` | bor |
| Filiallar | ro'yxat | `GET /owner/branches`, `GET /owner/branches/{id}` | buyurtma, menyu, xodim yoki hisobot ruxsati | yangi |
| Filiallar | faol emas qilishdan oldin: unga nima bog'langan `{staff, devices, zones, open_orders}` | `GET /owner/branches/{id}/attached` | `branches.manage` (ega, menejer — o'z filiali) | yangi |
| Filiallar | yaratish, o'chirish | `POST /owner/branches`, `DELETE /owner/branches/{id}` | `settings.manage` (ega) | yangi |
| Filiallar | manzil, joylashuv, radius, ish vaqti, ochiq/yopiq | `PATCH /owner/branches/{id}` | `branches.manage` (ega, menejer — o'z filiali) | yangi |
| Yetkazib berish hududlari | ro'yxat, yaratish, tahrirlash, o'chirish | `GET/POST /owner/delivery-zones`, `GET/PATCH/DELETE /owner/delivery-zones/{id}` | `zones.manage` (faqat ega) | yangi |
| Xodimlar / Mini App xodimlar | ro'yxat | `GET /owner/staff` (ega va menejer) ; `GET /owner/employees` (ega, eski shakl) | `staff.view` | yangi / bor |
| Xodimlar | qo'shish (kirish telefoni bilan) | `POST /owner/staff`; taklif havolasi `POST /owner/employees/invite` | `staff.view` + rol darajasi | yangi / bor |
| Xodimlar | ism, filial, kirish telefoni | `PATCH /owner/staff/{id}` | `staff.view` + rol darajasi | yangi |
| Xodimlar | o'chirishdan oldin: to'lanmagan ish haqi `{statements, not_counted_from, courier_earnings}` | `GET /owner/employees/{id}/unpaid` | ega | yangi |
| Xodimlar | filialga o'tkazish, o'chirish | `POST /owner/employees/{id}/transfer`, `DELETE /owner/employees/{id}` | ega | bor |
| Xodimlar | rol, PIN, "Mening PIN kodim" | `PUT /owner/staff/{id}/role`, `PUT/DELETE /owner/staff/{id}/pin` | `staff.manage`, `staff.pin` | bor |
| Ruxsatlar | jadval, o'zgartirish | `GET/PUT /owner/permissions` | `permissions.manage` | bor |
| Qurilmalar | ro'yxat, nom, o'chirish, ulash kodi | `/owner/devices*` | `devices.view`, `devices.manage` | bor |
| Harakatlar jurnali | o'qish, filtrlar | `GET /owner/audit-logs` | `audit.view` (ega) | bor; id chegarasi, `DeliveryZone` filtri, javob hujjatlandi |
| Analitika / Mini App analitika | qisqa ko'rsatkichlar | `GET /owner/analytics` | `reports.view` | bor |
| Analitika | davr bo'yicha savdo, kanal, filial, to'lov usuli, kunlik/haftalik/oylik qator | `GET /owner/reports/sales` | `reports.view` | yangi |
| Analitika | eng ko'p sotilgan taomlar | `GET /owner/reports/top-products` | `reports.view` | yangi |
| Mini App hisobotlar | CSV Telegram'ga | `POST /reports/export` | ega, menejer + `reports.view` (audit S5) | bor |
| — | CSV yuklab olish (buyurtmalar, savdo, taomlar) | `GET /owner/reports/export` | `reports.view` | yangi |
| To'lovlar | mijozlarning onlayn to'lovlari | `GET /owner/payments` | `finance.view` | yangi |
| Moliya / Mini App to'lovlar | balans, oxirgi 20 ta yozuv | `GET /owner/finance` | `finance.view` (P2-30 gacha — ega roli) | bor; pul yechish so'rovlari va izohlardagi karta niqoblangan |
| Moliya | qarz hisobi, hamyon tarixi (sahifalab) | `GET /owner/finance/ledger`, `GET /owner/finance/wallet` | `finance.view` | yangi |
| Moliya | pul yechish so'rovlari tarixi | `GET /owner/payouts` | `finance.view` | yangi |
| Moliya | pul yechish, balansni to'ldirish | `POST /owner/payouts`, `POST /owner/finance/top-up` | ega | bor; `POST /owner/payouts` javobi — `GET /owner/payouts` shakli, karta niqoblangan (P2-30) |
| Tarif va hisob-fakturalar | tarif, hisob-fakturalar | `GET /owner/subscription`, `GET /owner/invoices` | `finance.view` | bor |
| Sozlamalar / Mini App sozlamalar | logo, banner, tavsif, manzil, telefon, ochiq/yopiq, minimal summa, ish vaqti, to'lov usullari, yetkazish/olib ketish | `GET/POST /owner/settings`, `POST /owner/settings/upload` | ega | bor; do'kon nomi (`name`) va vaqt mintaqasi (`timezone`) — yangi. `logo` / `banner` — faqat `upload` qaytargan `path` (`store_assets/<fayl>`) yoki uning shu serverdagi `url`i, yoki `STORE_IMAGE_HOSTS` dagi xostda https havola; boshqa havola 422 (audit S7; saqlangan qiymat o'zgarmay qaytsa to'sqinlik qilmaydi) |
| Sozlamalar | xizmat haqi va joy narxi | `GET/PUT /owner/service-fees` | `settings.manage` | bor |

### Hamkor paneliga chiqmaganlar va sababi

- **Pulni qaytarish (refund), kategoriya yaratish, kuryer turi `fleet`** — platforma ishi (Rizqim kuryerlarini platforma
  biriktiradi), hamkor paneliga kerak emas. Qaytarish va kategoriyalar — boshqaruv markazida; `fleet` ni beradigan ekran
  P4-33 dan beri yo'q (RIZQIM kuryer tarmog'i bilan qaytadi).
- **`telegram_admin_chat_id` (buyurtmalar guruhi)** — guruh botdagi `?start=store_<uuid>` havolasi bilan ulanadi
  (`GET /owner/settings` → `telegram.group_link`). Raqamni qo'lda yozish yo'q: API'da ochilsa, begona chatga buyurtma
  yuborish xavfi bor.
- **Eski dashboard vidjetlari** (soatlik grafiklar, "war room", jonli lenta), **Inventar** va **Staff** sahifalari —
  biznes qoidasi yo'q edi; P4-33 da panel bilan birga olib tashlandi. Web panel ko'rsatkichlarni `/owner/reports/*` va
  `/staff/orders` dan oladi; haqiqiy qoldiq — variant `stock` va `/owner/batches`.
- **Buyurtmasi bor filialni o'chirish** — API rad etadi (`branch_in_use`): buyurtmalar va hisobotlar filialsiz qolmasin.
  Bunday filial "faol emas" qilinadi. P2-33: xodim, faol qurilma yoki hudud bog'langan filial ham rad etiladi
  (`BranchService::referencesRefusal`).

### Yangi endpointlar qisqacha

**Yetkazib berish hududlari** (`zones.manage`, terminal PIN sessiyasidan emas). Qoidalar panel tahrirlovchisi bilan bir
xil ([ZONES.md](ZONES.md)): `polygon` — GeoJSON `Polygon`/`MultiPolygon` (yoki `Feature`, bitta hududli
`FeatureCollection`, obyekt yoki JSON satr), ko'pi bilan 20 ko'pburchak va 500 nuqta, yopiq halqa, maydoni noldan katta.
Saqlashda tozalanadi, chegara to'rtburchagi (`bbox`) va maydon (`area_km2`) qayta hisoblanadi. `branch_id` — do'konning
faol filiali yoki `null`. Narxlar 0–99 999 999, ko'pi bilan 2 kasr; `priority` −1000..1000; `eta_minutes` 1–600. Har
o'zgarish jurnalga (`delivery_zone.created/updated/deleted`; shakl o'zgarsa `polygon_changed`). Ro'yxat qisqa — sahifasiz.

**Yetkazib berish narxi usuli** (`GET` / `PUT /owner/delivery-pricing`, `GET /owner/delivery-pricing/table`; `zones.manage`,
terminal PIN sessiyasidan emas; `delivery_by_distance` bayrog'i, o'chiq bo'lsa 403 `delivery_by_distance_off`). `mode`:
`single`, `zones`, `distance`; har filialga to'rt raqam: `base_fee`, `included_km`, `per_km_fee`, `max_fee`; har filialning
1, 3, 5, 10 km jadvali. `distance` tanlansa-yu, hech bir filialda raqam bo'lmasa — 422 `tariff_required`. O'z raqami
yo'q filial (`own: false`) narxini olgan filialiga ergashadi: javobdagi hamma filialni qayta chizing. Qoidalar, maydonlar
va formula: [ZONES.md](ZONES.md), «Km bo'yicha narx».

**Filiallar.** Maydonlar: `name`, `phone`, `address`, `region_id`, `district_id` (shu viloyatniki), `latitude`,
`longitude`, `radius_km` (0–100), `open_time`/`close_time` (`"HH:MM"`, ikkalasi birga yoki ikkalasi ham bo'sh),
`status` (`active`, `inactive`, `temporarily_closed`), `is_active`. Ish vaqti — kunda bitta oraliq (panel va
`ZoneResolver` kabi): vaqt yo'q — do'kon ish vaqti; teng — sutka bo'yi; yopilish ochilishdan oldin — tungi. Mijoz buyurtmasi
faqat shu vaqtda olinadi (H2-F). Javobda `working_hours {open, close, all_day, overnight, timezone}` — filial amalda ishlaydigan
vaqt (o'ziniki, bo'lmasa do'konniki) va `is_open_now` (checkout hozir shu filialni ochiq deb biladimi).
`partner_app` yoqiq do'konda yana `pause`: `{until}` (pauzada, `status` shunda `temporarily_closed`) yoki `null` (9.3-bo'lim).
O'chirish rad etiladi (422, `branch_in_use`): filialda buyurtma bo'lsa yoki do'konning yagona filiali bo'lsa. P2-33:
filialga xodim, bekor qilinmagan qurilma (terminal) yoki yetkazib berish hududi bog'langan bo'lsa ham (aks holda ular
`branch_id = null` bo'lib, butun do'konga tegishli bo'lib qolardi): xabarda va `data` da soni — `{"reason":
"branch_in_use", "staff": 2, "devices": 1, "zones": 0}`. Avval xodimlarni boshqa filialga o'tkazing, qurilmalarni
bekor qiling, hududlarni boshqa filialga biriktiring yoki o'chiring.
Jurnal: `branch.created/updated/deleted`.

**Hisobotlar** (`reports.view`). `from`, `to` — `YYYY-MM-DD`, ikkalasi kiradi, do'kon vaqt mintaqasidagi kunlar,
ko'pi bilan 366 kun. Buyurtma joylashtirilgan kuni hisoblanadi; tushum — yetkazilgan buyurtmalar summasi (Mini App
analitikasi bilan bir xil raqam). Filialga biriktirilgan menejer doim o'z filialini oladi.
- `GET /owner/reports/sales?from&to&branch_id&group_by=day|week|month` → `summary`, `series`, `by_channel`,
  `by_branch`, `by_payment_method`, `by_order_type`, `by_status`. Qo'shimcha (reja 4.4, 9-qadam), asos o'sha `created_at`:
  `include=weekdays,heatmap,hours` — `hours` (reja 4.4/A.6: 24 qator, `hour` 0–23 do'kon vaqt mintaqasida (Asia/Tashkent), `orders`,
  `delivered`, `revenue`; `basis: "created_at"` — buyurtma joylashtirilgan soat, issiqlik xaritasi bilan bir xil; **kassa** soatlari
  emas, ular `/owner/reports/hourly`); `weekdays` (7 qator, Dushanba birinchi: `weekday` 1–7, `label`, `days` — davrdagi shu kunlar soni,
  `orders`, `delivered`, `revenue`) va `heatmap` (`rows[{weekday, hours[24]}]` — buyurtma joylashtirilgan soat bo'yicha
  buyurtmalar soni, do'kon vaqt mintaqasida; `max`, `total`); ikkalasining yig'indisi `summary` ga teng.
  `compare=previous_period|previous_year` — `previous` (oldingi davr, xuddi shu shakl va xuddi shu `include`) va `delta`
  (har `summary` kaliti uchun `{absolute, percent}`; pul — satr; `percent` — butun foiz, oldingi davrda 0 bo'lsa `null`, ekranda
  "—"). `previous_period` — oldingi shuncha kun; `previous_year` — o'tgan yilning shu sanalari, butun haftalar soniga teng davr (7, 14,
  28 … kun) uchun 364 kun orqaga (hafta kunlari mos kelishi uchun). 29 fevral o'tgan yilda yo'q: 28 fevralga o'tadi (martga
  o'tib ketmaydi); 29 fevralni o'z ichiga olgan boshqa davrlar ham shu qoida bilan o'tgan yilning 28 fevralidan boshlanadi. Soatlik **kassa** puli — boshqa asos: `/owner/reports/hourly` (pastda); u bilan
  aralashtirilmaydi.
- `GET /owner/reports/branches?from&to&branch_id&compare=previous_period|previous_year` (`reports.view`) — filiallar yonma-yon:
  har filial (buyurtmasi yo'q filial ham, nollar bilan) va filialsiz buyurtmalar uchun `orders_count`, `delivered_count`,
  `canceled_count` (bekor + rad), `cancel_rate` (%, bir xonali satr, buyurtma yo'q bo'lsa `null`), `revenue`, `average_check`,
  `average_prep_seconds` (qabul → tayyorlash boshlandi) va `average_delivery_seconds` (yo'lga chiqdi → yetkazildi) — Mini App
  analitikasidagi `times` qoidasi; `totals` qatori `sales` jamisiga teng. `compare` bilan har qatorda `delta`
  (`orders_count`, `delivered_count`, `revenue`, `average_check`, `cancel_rate_points` — foiz punkti). Filialga biriktirilgan
  menejer — bitta qator. 60 soniya keshlanadi.
- `GET /owner/reports/cancellations?from&to&branch_id` (`reports.view`) — bekor qilishlar (buyurtma kuni bo'yicha;
  `canceled_count` = `sales` dagi bilan bir xil): `summary` (`orders_count`, `canceled_count`, `cancel_rate`, `lost_revenue`),
  `by_reason` (`CancelReason` qiymati; eski bekorlar — `unspecified`), `by_actor` (har doim 5 qator: `customer`, `store`,
  `platform`, `system`, `unknown` — `orders.cancelled_by` dan), `unpaid_expired` (to'lanmay o'zi bekor bo'lgan onlayn
  buyurtmalar — umumiy sonning bir qismi, qo'shimcha emas), `refunds` (`basis: "decided_at"` — tasdiqlangan qisman
  qaytarishlar `partial_count`/`partial_amount`, tushumdan ayirilmaydi; `refunded_orders` — davrda joylashtirilgan qaytarilgan
  buyurtmalar soni, asosi alohida maydonda: `refunded_orders_basis: "created_at"`). `by_actor`: avval xodim roli (do'kon xodimi —
  `store`, platforma — `platform`), keyin `cancelled_by` = buyurtma egasi (`customer`): kassir o'z POS buyurtmasini bekor qilsa
  — `store`. Mijoz ma'lumoti yo'q.
- `GET /owner/reports/customers?from&to&branch_id` (`reports.view`; T4, 14-qadam) — davrning yangi va qaytgan mijozlari
  (`CustomerReportService`). Terminaldagi xodim PIN sessiyasida **mavjud emas** (403 `staff_session_not_allowed`,
  `/owner/reports/day` kabi); noto'g'ri davr yoki `from[]=` — 422, begona filial — 404. Asos `created_at` (`period.basis`), do'kon vaqt zonasi, ko'pi bilan 366 kun; faqat
  **yetkazilgan** buyurtmalar. **Mijoz buyurtmasi** — mijozning o'zi bergan buyurtma (`channel` = `telegram`, `mobile`);
  kassa (`pos_*`: `user_id` — kassir) va agregator buyurtmalarida mijoz yo'q — ular `anonymous {orders, revenue}`.
  Shuning uchun `summary.revenue + anonymous.revenue` = shu so'rovdagi `GET /owner/reports/sales` `summary.revenue`
  (test bilan qotirilgan). `summary`: `new` (do'kondagi birinchi yetkazilgan buyurtmasi davr ichida), `returning` (birinchi
  buyurtmasi davrdan oldin), `active` = ikkalasi, `repeat_rate` = returning ÷ active (%, bir xonali satr), `delivered_orders`,
  `frequency` = buyurtmalar ÷ active (ikki xonali satr; mijoz bo'lmasa ikkalasi `null`), `revenue`, `new_revenue`,
  `returning_revenue` (yig'indisi = `revenue`), `partially_refunded` (davrda tasdiqlangan qisman qaytarishlar — faqat
  **mijoz buyurtmalariniki** (kassa va agregator buyurtmalarining qaytarishlari kirmaydi, ularning tushumi ham
  `summary`da emas), `decided_at` asosida; tushumdan ayirilmaydi). `months[]`: `month` (YYYY-MM), `new`, `returning`, `active`, `returned_30d` (shu oyning
  yangi mijozlaridan birinchi buyurtmadan keyin 30 kundan **kam** vaqt ichida yana buyurtma berganlar ulushi, % (roppa-rosa
  30 kun o'tib berilgan buyurtma sanalmaydi — platforma hisobotlaridagi qoida); oyning oxirgi kuni + 30 kun
  o'tmaguncha `null` va `complete: false`; yangi mijoz bo'lmasa ham `null`). Davr oyning bir qismini qamrasa — o'sha
  kunlarigina; yangi mijoz davrdagi birinchi oyida `new`, shuning uchun Σ `months.new` = `summary.new`. `histogram[]`:
  `bucket` (`1`, `2`, `3-4`, `5-9`, `10+` — `CustomerOrdersBucket`), `customers` — davrdagi buyurtmalar soni bo'yicha.
  `top[]` — **doimiy mijozlar**, barcha davr bo'yicha, butun do'kon (egasining Q3 qarori): eng ko'p yetkazilgan
  buyurtmali 20 mijoz, kamida 2 buyurtma; do'konning o'z xodimlari (`users.store_id` = do'kon), RIZQIM jamoasi
  (`role` = `super_admin` / `platform` yoki `platform_role` bor) va o'chirilgan hisoblar kirmaydi. Har qator: `key`
  (12 belgili kod: `c` + `HMAC-SHA256("customer-key|{store_id}|{user_id}", APP_KEY)` ning 11 ta hex belgisi — shu
  do'konda o'zgarmaydi, boshqa do'konda boshqa, ya'ni ikki do'kon mijozlarini solishtira olmaydi; harf bilan boshlanadi,
  jadval dasturi uni songa aylantirmaydi), `name` (qisqartirilgan: "Aziz R.";
  raqam yoki `@` bor ism — "Mijoz"), `phone` (niqoblangan `+998 90 *** ** 67` yoki `null`), `orders`, `revenue`,
  `last_order_on`. **Hech qachon**: `user_id`, `telegram_id`, manzil, to'liq ism, to'liq telefon. `branch_id` berilsa
  davr sonlari shu filialniki, yangi/qaytgan baribir do'kon bo'yicha (istalgan filialdagi birinchi buyurtma), `top` esa
  `null` (ro'yxat butun do'konniki). **Filialga biriktirilgan xodim** (menejer; doim o'z filiali) butun do'konga oid
  sonlarni olmaydi: `summary.new`, `returning`, `repeat_rate`, `new_revenue`, `returning_revenue` va `months[].new`,
  `returning`, `returned_30d` — `null` (ular mijozning boshqa filiallardagi buyurtmalarini oshkor qilardi); `active`,
  `delivered_orders`, `frequency`, `revenue`, `histogram`, `anonymous` — o'z filialiniki. Egasi `branch_id` bilan
  so'rasa bu maydonlar to'ldiriladi. Birinchi buyurtmalar tungi jamlanmadan (`store_customer_stats`,
  `computed_at`); tungi hisobdan keyin birinchi marta buyurtma bergan mijoz davrdagi eng erta buyurtmasi bo'yicha sanaladi.
  **`computed_at: null`** (jamlanma hali bir marta ham yozilmagan) va `collecting: true` bo'lsa o'sha maydonlar
  (`new`, `returning`, `repeat_rate`, `new_revenue`, `returning_revenue`, `months[].new/returning/returned_30d`) `null`:
  "hali hisoblanmagan" (aks holda hamma mijoz yangi bo'lib ko'rinardi); `top: []`.
  `collecting: false` — mijoz statistikasi o'chiq (`ANALYTICS_CUSTOMERS_ENABLED`): o'sha shakl, hammasi nol, `top: []`,
  hech narsa o'qilmaydi. Javob 120 soniya keshda (do'kon, filial, davr va chaqiruvchi turi bo'yicha): sonlar ko'pi bilan
  2 daqiqa eskirgan bo'lishi mumkin.
- `GET /owner/reports/cohorts?months=12` (`reports.view`; 6…24; T4, 14-qadam) — kogorta jadvali, tungi jamlanmadan
  (`store_cohort_stats`; so'rov buyurtmalarni o'qimaydi). **Butun do'kon bo'yicha**: filialga biriktirilgan xodim — 403
  `store_wide_report`; terminaldagi PIN sessiya — 403 `staff_session_not_allowed`. Bo'sh `months=` — standart 12;
  6…24 dan tashqari yoki `months[]=` — 422. `timezone`, `months`, `collecting`, `computed_at`, `basis: "created_at"`, `cohorts[]` — oxirgi
  `months` oy (joriy oy oxirgisi), eskisi birinchi: `cohort` (YYYY-MM — do'kondagi birinchi yetkazilgan buyurtma oyi),
  `customers`, va uzunligi `months` bo'lgan to'rt ro'yxat, indeks = kogorta oyidan beri o'tgan oylar: `retention` (shu oyda
  buyurtma bergan kogorta mijozlari, %; 0-oy — `100.0`), `orders`, `revenue`, `ltv` (0..k oylar tushumi ÷ kogorta mijozlari).
  Hali boshlanmagan oy — `null`; yangi mijozsiz oyda `customers: 0`, `retention`/`ltv` — `null`. Faqat son va summalar.
- `GET /owner/reports/export?report=customers&from&to&branch_id&format=csv|xlsx` va `?report=cohorts&months&format=` —
  shu ikki javobning o'zi fayl ko'rinishida. Terminaldagi PIN sessiyada bu ikki hisobot berilmaydi (403
  `staff_session_not_allowed`; `sales` va boshqalar avvalgidek). `customers`: "Mijozlar" (ko'rsatkichlar), "Oylar",
  "Buyurtmalar soni" (qatorlar matn bilan: `1 ta`, `2 ta`, `3–4 ta`, `5–9 ta`, `10 va undan ko'p` — `3-4` ni jadval
  dasturi sana deb o'qiydi), "Doimiy mijozlar" (mijoz kodi, qisqa ism, buyurtmalar, tushum, oxirgi buyurtma — **telefon
  ustuni yo'q**, niqoblangani ham; filial bo'yicha so'rovda bu varaq yo'q). API'da `null` bo'lgan son (filialga
  biriktirilgan xodim, hali hisoblanmagan) faylda bo'sh katak. `customers` — mijoz ma'lumoti bor yagona fayl (qisqa ism).
  `cohorts`: qaytish (%), buyurtmalar, tushum, bir mijozga tushum (403 `store_wide_report`). Har yuklab olish fayl
  **tayyor bo'lgach** audit jurnaliga yoziladi (tuzilmagan fayl yozilmaydi): `reports.customers_exported` — `report`,
  `format`, davr (`from`, `to`, `branch_id`) yoki amaldagi `months`; yozuvning `branch_id` ustuni ham to'ldiriladi.
  `report[]=` yoki `from[]=` — 422 (avval 500 edi; `/owner/reports/sales` va boshqa davrli hisobotlarda ham).
- `GET /owner/reports/funnel?from&to` (`reports.view`; T4, 16-qadam) — restoranning Mini App voronkasi, tungi jamlanmadan
  (`analytics_funnel_daily`; so'rov xom hodisalarni o'qimaydi). **Butun do'kon bo'yicha**: filialga biriktirilgan xodim —
  403 `store_wide_report`. `from`..`to` (ko'pi bilan 366 kun) **butun ISO haftalarga** kengaytiriladi (do'kon vaqt zonasida
  dushanba–yakshanba; kengaytirilgach ko'pi bilan 53 hafta, ko'pi 422): `period {from, to, weeks, timezone}`.
  **Faqat tugagan hafta.** Hafta do'kon vaqt zonasida tugagan bo'lsa (`week_start` + 7 kun ≤ bugun) **va** qatori hafta
  tugagandan keyin hisoblangan bo'lsa ko'rsatiladi. Davom etayotgan hafta hech qachon, qisman ham ko'rsatilmaydi
  (`shown: false`, `reason: "not_finished"`): seshanba va chorshanba javoblari bir xil, ularni ayirib bir kunni topib
  bo'lmaydi. **Eng kichik guruh qoidasi** (`min_group` = 5, egasining Q2 qarori): tugagan hafta faqat unda restoranga
  kamida 5 xil mijoz kirgan bo'lsa ko'rsatiladi; aks holda `shown: false`, `reason: "below_minimum"` (kam tashrif, tashrif
  yo'q yoki hafta bir necha soat oldin tugab, hali tunda hisoblanmagan) va hamma son `null`; bunday hafta `steps` ga ham
  qo'shilmaydi. `suppressed_weeks` — ko'rsatilmagan haftalar soni (ikkala sabab). Hafta yakshanbadan keyingi tunda (00:37)
  va ertasi tunda yana hisoblanadi; shundan keyin uning sonlari **o'zgarmaydi** (mijoz statistikasini o'chirtirsa ham).
  Hech narsa yaxlitlanmaydi; javobdagi har son kamida 5 mijozli butun haftani qamraydi.
  `steps[]` (`step`: `store_view` → `add_to_cart` → `checkout_start` → `order_placed` → `confirmed` → `delivered`;
  `sessions`, `of_previous`, `of_first` — foiz, bir xonali satr, asos 0 bo'lsa `null`): `store_view` — restoranda biror
  harakati bo'lgan sessiyalar. Qadamlar **jamlanuvchi**: keyingi qadamni qilgan sessiya oldingilarini ham qilgan deb
  sanaladi (kechagi savatdan buyurtma bergan sessiya "savatga qo'shildi" da ham bor; yetkazilgan buyurtma — tasdiqlangan),
  shuning uchun hech bir qadam oldingisidan katta emas. `confirmed` to'lov usuliga bog'liq: **onlayn** to'lovda — to'langan
  (restoran nima qilganidan qat'i nazar), **boshqa** usulda (naqd, joyida karta) — restoran qabul qilgan (to'langan-
  to'lanmaganidan qat'i nazar); oxirgi ikki qadam buyurtmaning **hozirgi** holatidan. Bir mijoz haftada har songa ko'pi
  bilan 3 sessiya qo'shadi. `weeks[]`: `week_start`, `shown`, `reason` (`null` | `not_finished` | `below_minimum`),
  `sessions`, `add_to_cart_sessions`, `checkout_sessions`, `order_sessions`, `confirmed_sessions`, `delivered_sessions`,
  `orders_without_session` (hodisasi kelmagan **Mini App va mobil ilova** mijoz buyurtmalari — kanal `telegram` / `mobile`;
  xodim hisoblarining buyurtmalari kirmaydi; savdo hisobotida bor, qadamlarda yo'q). `data_since` — do'konning birinchi
  ko'rsatilgan haftasi, so'ralgan davrdan qat'i nazar; `collecting: false` — statistika o'chiq (`ANALYTICS_ENABLED`),
  hammasi bo'sh. Mijoz ma'lumoti yo'q (faqat sonlar); xodim hisoblari sanalmaydi.
- `GET /owner/reports/menu-conversion?from&to&limit=50` (`reports.view`; 1…100) — menyu konversiyasi
  (`analytics_product_daily`), o'sha haftalar va o'sha qoidalar bilan: faqat ko'rsatilgan (tugagan, kamida 5 mijozli)
  haftalarning kunlari qo'shiladi. `products[]`: `product_id`, `name` (menyudan o'chirilgan taom — "O'chirilgan taom"),
  `view_sessions`, `add_to_cart_sessions`, `ordered_quantity` (shu kunlarda berilgan, yetkazilgan Mini App buyurtmalaridagi
  miqdor; kombo — kombo sifatida), `cart_rate` (savat ÷ ko'rish, %; taom menyudan to'g'ridan-to'g'ri ham qo'shiladi,
  shuning uchun 100 dan oshishi mumkin). Shu haftalarda **2 tadan kam** sessiya ko'rgan taom ro'yxatga kirmaydi (bitta
  ko'rish — bitta mijozning qarashi). Kunlar qo'shiladi: boshqa kuni qaytgan mijoz yana sanaladi. Ko'p ko'rilgani
  birinchi. Filialga biriktirilgan xodim — 403 `store_wide_report`.
- `GET /owner/reports/export?report=funnel|menu_conversion&from&to&format=csv|xlsx` — shu ikki javobning o'zi fayl
  ko'rinishida (ko'rsatilmagan hafta: sanasi va "kam tashrif: ko'rsatilmaydi" yoki "hafta tugamagan: ko'rsatilmaydi",
  sonsiz); o'sha 403 `store_wide_report`.
- `GET /owner/reports/quality?from&to&branch_id` (`reports.view`) — xizmat sifati, platformaning do'kon sifati tekshiruvi
  (`StoreQualityService`) qoidalari bilan, faqat Telegram va mobil buyurtmalar: `orders`, `accepted`, `acceptance_rate`,
  `canceled`, `cancel_rate` (%), `avg_accept_seconds` (to'lov onlayn bo'lmagan buyurtmalarda), `avg_prep_seconds` (qabul →
  tayyor; filiallar jadvalidagi `average_prep_seconds` dan farqli), `ratings` (`count`, `average`, `distribution[1..5 yulduz]`,
  haftalik `series`; izoh matni va muallif yo'q), `closed_minutes` — restoran **ish vaqti ichida** buyurtma qabul qila olmagan daqiqalar, mavjudlik jurnalidan
  (`store_availability_events`, 5-qadam): egasining «ochiq/yopiq» tugmasi (`is_open`), do'kon holati faol emasligi
  (to'xtatish, qarz bloki, moderatsiya), `branch_id` berilsa — shu filialning pauzasi ham (filialsiz so'rovda filiallar
  pauzasi hisoblanmaydi). Ish vaqti — do'konning `open_time` / `close_time` i; filial bilan va filialning o'z ikkala vaqti
  berilgan bo'lsa — **faqat filialniki** (checkout'dagi qoida: do'kon vaqtidan kech ishlasa ham), do'kon vaqt zonasida: berilmagan yoki teng = kecha-kunduz, yopilish ochilishdan oldin = tundan o'tadi;
  butun davr uchun **bugungi** ish vaqti olinadi (tarixi saqlanmaydi). Hozirgi paytgacha kesiladi; ustma-ust sabablar bir
  marta sanaladi. `closed_minutes_by: {owner, platform}` — shu daqiqalarning bo'linishi: `platform` — do'kon holati faol
  bo'lmagan vaqt (admin, qarz bloki, tizim) va RIZQIM xodimi o'chirgan tugma, `owner` — qolgani (egasining tugmasi,
  filial pauzasi); ikkalasi bir vaqtda bo'lsa daqiqa `platform` ga yoziladi; `owner + platform = closed_minutes`.
  `closed_minutes_from` — davr jurnal boshlanishidan (joriy etilgan kun yoki do'kon yaratilgan kun; ko'pi bilan 13 oy
  orqaga) oldin boshlansa, hisob boshlangan kun (`YYYY-MM-DD`), aks holda `null`. Davr jurnal boshlanishidan oldin
  tugasa uchala maydon ham `null`. Hali bir marta ham ishlamagan do'kon (moderatsiyada yaratilgan, rad etilgan) uchun
  jurnal birinchi faollashuvdan boshlanadi: moderatsiya vaqti `platform` ga yozilmaydi, faollashguncha uchala maydon `null`. Eksport (`report=quality`) da ham shu uch qiymat bor. Hali qaror qilinmagan yangi buyurtma hisobga kirmaydi (platforma tekshiruvidagidek).
- `GET /owner/reports/top-products?from&to&branch_id&limit=1..50&sort=quantity|revenue`.
- `GET /owner/reports/export?report=orders|sales|products|weekdays|heatmap|hours|branches|cancellations|quality&from&to&...` —
  `text/csv; charset=UTF-8` (BOM bilan), oqim bilan yuboriladi. `orders` — ko'pi bilan 93 kun va 50 000 buyurtma (oshsa 422,
  `too_many_rows`); qolganlari — 366 kun. `format=xlsx` (standart `csv`) tahlil jadvallari (`weekdays`, `heatmap`, `hours` [buyurtmalar soatlari, `created_at`], `branches`
  [`compare` bilan], `cancellations`, `quality`) uchun: har jadval alohida qisqa, qat'iy nomli varaq (openspout; pul — son); har varaq va CSV
  jadvalining birinchi qatori — sarlavha: davr (`from — to`), vaqt mintaqasi va asos (`created_at`); `orders`, `sales`,
  `products` faqat CSV (xlsx so'ralsa 422). JSON hisobotlar bilan bir xil raqamlar. Formula sifatida o'qilishi mumkin bo'lgan katak (`=`, `+`, `-`, `@` bilan boshlanadi) oldiga `'`
  qo'yiladi. Mijoz telefoni CSV'ga yozilmaydi.

**Kunlik, soatlik hisobot va buxgalter eksporti** (H to'lqini, [H_DESIGN.md](H_DESIGN.md)). Asos — kassa smenalari (yopilgan
smena — Z, ochiq smena — X), buyurtma kuni emas; "biznes kun" — do'kon vaqt mintaqasidagi kun. Pul — ikki xonali satr. Terminal
PIN sessiyasidan emas (`not-staff-session`); filialga biriktirilgan menejer doim o'z filialini oladi.
- `GET /owner/reports/day?date&branch_id` (`reports.view`) — bir biznes kun (Telegram hisobotidagi raqamlar). `date` —
  `YYYY-MM-DD`, 2020-01-01 dan keyin, standart: bugungi kun. `sales` = kunning smenalari yig'indisi (Z bilan tiyingacha teng),
  `basis: "shifts"`, `final: false` — ochiq smena bor. `online` — kassada to'lanmagan, yetkazilgan onlayn buyurtmalar;
  `grand_total` = `sales.received` + `online.revenue` + `late_payments.amount`. `unassigned_payments` — smenaga tushmagan
  to'lovlar (tushumga kirmaydi). X to'lqini 2-bosqich (R1): `late_payments {count, amount, cash, tips?}` — kassa internetsiz olgan,
  serverga smenasi yopilgandan keyin kelgan va shu kunning smenasi qabul qilgan pul (`sales` va `by_tender` ga kirmaydi, shu
  kunning daromadi; smena qabul qilguncha `unassigned_payments` da); `discounts.complimentary {count, amount}` — 100%
  chegirmali (bepul) schyotlar.
  L to'lqini (qo'shimcha maydonlar): `repayments {count, amount, cash}` — qaytarilgan qarzlar, `deposits {taken, refunded}` (har biri
  `{count, amount, cash}`) — bron avanslari: olingan pul, tushum emas. `cash.drawer` — kun kassalari qatorma-qator:
  `opening` + (`sales`, `repayments`, `deposits`, `vouchers`, `banquets`, `tips`, `couriers_in`, `cash_in`, `count_over`, `between_in`) − (`refunds`,
  `deposit_refunds`, `banquet_refunds`, `tip_payouts`, `expenses`, `couriers_out`, `owner`, `collection`,
  `count_short`, `between_out`) = `expected`. Bitta kassada ketma-ket smenalar bir pulni bir-biriga topshiradi, u bir marta
  sanaladi: `opening` — har kassaning kundagi birinchi smenasi, `expected` — oxirgisi; oradagi farq — `count_over`/`count_short`
  (keyingi smena ochilgan yopilishdagi sanoq farqi) va `between_in`/`between_out` (yopilish va keyingi ochilish orasida qo'yilgan yoki
  olingan pul). `cash.tills` — nechta kassa qo'shilgan. `expenses` —
  haqiqiy xarajat (egaga berilgan va inkassatsiya kirmaydi); `cash.cash_out`, `cash.total` avvalgidek hammasi.
  `compare.previous_day|previous_week.percent` — o'zgarish, o'sha kunda tushum bo'lmasa `null`. `top_products` — kun smenalarida to'langan
  schyotlardagi taomlar (buyurtmaning keyingi holatidan qat'i nazar; ikki kunga bo'lib to'langan taom har kunda o'z ulushida, qayta to'langani
  birinchi kunida) va topshirilgan onlayn buyurtmalar, bekor qilingan qatorlarsiz. Javob 60 soniya keshlanadi.
- `GET /owner/reports/day-story?date&branch_id` (`reports.view`; ruxsat va filial qoidalari `/owner/reports/day` niki) — **"Kechagi
  kun"**: tugagan biznes kun (standart: kecha) nega ko'p yoki kam bo'lgani, aniq so'mda. Solishtiriladigan kun `base_date` — bir hafta
  oldingi shu hafta kuni. Bayram, sotuvsiz, ochiq smenali yoki odatdagidan juda past (to'rt haftadagi shu kunlar medianasining 30 % idan
  kam) kun o'tkazib yuboriladi: 2, 3, 4 hafta oldingisi olinadi.
  `state`: `compared`; `no_base` — solishtiradigan kun yo'q, `base_open` — bor, lekin smenasi yopilmagan (`base_date` da sanasi): faqat `value`
  bor; `no_sales` — sotuv bo'lmagan; `open` — kun tugamagan, `future` — hali kelmagan: raqamlar yo'q. `holiday` — so'ralgan kun sotgan hamma filialda bayram bo'lgan.
  `mode`: `profit` — `value` foyda hisobotining `profit_after_discount` iga tiyingacha teng (tannarxni ko'ra oladigan foydalanuvchi va ikkala
  kunda qamrov `reports.daily.profit_min_coverage_percent` dan past emas); aks holda `revenue` — chegirmadan keyingi taomlar tushumi, javobda
  tannarx va foydadan hech qanday iz yo'q. `coverage_percent` — `value` sotuvning bir qismi foydasi bo'lsa, qaysi qismi (hammasi bo'lsa `null`).
  `refunded` — shu kuni qaytarilgan pul, bu raqamlarning hech biridan ayirilmagan (bo'lmasa `null`).
  `compared_value` — retsepti oradagi kunlarda yozilgan, o'zgartirilgan yoki yetishmaydigan taom (va qo'shimcha) farqni buzadigan bo'lsa, u
  solishtirilmaydi: `compared_value`, `base_value` va `difference` qolganlarniki (hammasi solishtirilgan bo'lsa `null`). Qolganlar bir kunning
  sotuvida o'sha chegaradan kam bo'lsa yoki chetda qolganlarning tushumi asos kun tushumining 5 % idan ko'proq o'zgargan bo'lsa, `revenue`. `direction`: `up`, `down`, `same` (farq asosning 2 % idan va 50 000 so'mdan kam: sabablarsiz), `none`.
  `reasons` — ko'pi bilan 4 ta, kattasidan boshlab, har biri farqning 5 % idan va 10 000 so'mdan kam emas (filial qatorlari har doim va birinchi);
  `amount` ishorali va yonidagi raqamlar tushuntiradigan puldan ortiq bo'lmaydi. **`reasons` yig'indisi + `other` = `difference` tiyingacha**, bir
  so'm ikki sababda turmaydi. Sabab maydonlari hammasida bir xil, tegishli bo'lmagani `null`:
  | `kind` | Ma'nosi | Maydonlari |
  |---|---|---|
  | `branch_closed`, `branch_opened` | filial ikki kunning faqat birida sotgan: butun puli | `name` (filial) |
  | `sold_at_loss` | shu kuni tannarxidan arzon sotilgan (shu kuni sotilmagan bo'lsa, asos kuni) taom ko'p yoki kam sotilgan (faqat `profit`; quyidagilardan oldin turadi, puli buyurtma va o'rtacha chekka kirmaydi) | `name`, `quantity`, `base_quantity`, `unit`, `price` (har biridan zarar); faqat bitta joyda zarar bo'lsa `channel`, `branch` |
  | `sold_out` | taom `at` da tugagan va kun oxirigacha qaytmagan (stop-list tarixi yoki qozon), filial undan keyin kamida bir soat sotgan | `name`, `branch` (sotgan filial bittadan ko'p bo'lsa), `at`, `base_quantity` (o'sha kuni shu soatdan keyin sotilgani), `unit` |
  | `taken_off` | xuddi shunday, lekin tugagani uchun emas: stop-listdagi sabab boshqa | o'sha |
  | `not_on_sale` | taom kun bo'yi sotuvda bo'lmagan | o'sha, `at` siz |
  | `dish_quantity` | bitta taom hamma kanalda ko'p yoki kam sotilgan | `name`, `quantity`, `base_quantity`, `unit` |
  | `channel_orders` | bitta kanalda (`hall`, `takeaway`, `aggregator`, `online`) buyurtma ko'p yoki kam, har biri asos kunining o'rtachasida | `channel`, `count`, `base_count` |
  | `average_bill` | bitta kanalda o'rtacha chek kattalashgan yoki kichraygan | `channel`, `count` (buyurtma), `price`, `base_price` (o'rtacha chek) |
  | `additions` | qo'shimchalar ko'p yoki kam bergan (`profit` da o'z tannarxi ayirilgan) | `price`, `base_price` (ikki kundagi summa) |
  | `discount` | chegirma ko'p yoki kam berilgan | `price`, `base_price` (ikki kundagi summa) |
  | `menu_price` | menyudagi narx o'zgargan (`menu_price_history`) | `name`, `price`, `base_price`, `quantity` (o'zgargandan keyin sotilgani), `unit` |
  | `ingredient_price` | masalliq narxi o'zgargan (ombor daftari isbotlagan) | `name`, `price`, `base_price`, `quantity` (ishlatilgani), `unit` |
  | `dish_cost` | masalliq narxi sabab taomlar tannarxi o'zgargan, qaysi masalliq ekani isbotlanmagan | — |

  Tugagan kun javobi bir daqiqa saqlanadi.
- `GET /owner/reports/hourly?from&to&branch_id` (`reports.view`) — soatlar bo'yicha savdo; `from`, `to` biznes kunlar, ko'pi
  bilan 93 kun. `hours` — 24 ta (05, 06 … 04): `payments`, `bills`, `revenue`, `online_orders`, `online_revenue`,
  `average_per_day`; soatlar yig'indisi smenalarning `received` iga teng, qaytarishlar `totals` da. Internetsiz olingan to'lov —
  haqiqiy soatida. `peak` — tushum bo'yicha eng gavjum soat (kassa pul olmagan bo'lsa `null`). 60 soniya keshlanadi.
- `GET /owner/reports/hourly/export?from&to&branch_id&format=csv|xlsx` (`reports.view`, `report-csv`; terminal PIN sessiyasidan
  emas) — yuqoridagi soatlik jadval fayl ko'rinishida (soatlar + "Jami" va "Qaytarilgan" (`totals.refunded`) qatorlari), ko'pi bilan 93 kun.
- `GET /owner/reports/accounting-export?from&to&branch_id` (`reports.view`, `report-csv` limiti: 6/daq, 100/kun) — buxgalter uchun
  `.xlsx` (openspout), ko'pi bilan 93 kun. Varaqlar: "Kunlar" (filial va kun bo'yicha; filialsiz to'lovlar "Filialsiz" qatorida),
  "Sotuv" (taomlar buyurtma vaqtidagi MXIK, qadoq kodi va QQS stavkasi bilan — `order_items` dagi nusxa; chekdagi kod
  to'lov paytida olinadi, oraliqda o'zgargan bo'lsa farq qilishi mumkin; kodsiz sotilgan qator `mxik_code = ''` — kodsiz; nusxasi
  yo'q (NULL) eski qatorlarda taomning bugungi kodi — va chek jami bilan tugaydigan jami bloki), "Chiqimlar", "Qozondan qancha chiqdi", "Hisobdan chiqarish",
  "Ma'lumot" (do'kon, davr, cheklovlar). Matn katakchalari formula sifatida o'qilmaydi. Audit: `reports.accounting_exported`.
- `GET /owner/reports/daily-settings` (`settings.manage`) — kechki Telegram hisobot sozlamalari: `enabled`, `send_time` (standart
  `23:30`), `recipients` (`owners` — egalarning shaxsiy chati, `store_chat` — do'kon guruhi), `branch_ids` (`null` — hamma
  filial), `per_branch`, `next_due_at`, `send_times` (tanlash mumkin bo'lgan vaqtlar), `paused` (yoqiq bo'lsa ham hisobot
  ketmasligi sababi: `store_inactive`, `subscription_locked`, `subscription_ended`), `last_error` (`no_chat`, `chat_unreachable`,
  `telegram_failed`), `last_run` (`status`: `pending`, `sent`, `failed`, `unknown`, `skipped_empty`, `skipped_no_chat`,
  `skipped_paused`, `missed`). Sozlama saqlanmagan do'kon uchun standart qiymatlar qaytadi. Butun do'kon uchun: bitta filialga
  biriktirilgan chaqiruvchi 403 (`store_wide_only`) oladi.
- `PUT /owner/reports/daily-settings` (`settings.manage`) — `enabled`, `send_time` (20:00–11:00, yarim soatlik qadam),
  `recipients`, `branch_ids`, `per_branch`, `include_low_stock` (A3, standart yoqiq: hisobotdan keyin so'msiz ombor xabari,
  [Ombor nazorati](#ombor-nazorati-a3)). Obuna qulflangan bo'lsa ham ishlaydi (hisobotni o'chirish mumkin). Har o'zgarish
  auditga yoziladi: `reports.daily_settings.updated`. Hisobot yuborilayotgan kun — yuborish lahzasidan 12 soat oldingi kun
  (23:30 — bugun, 06:00 — kecha).
- `POST /owner/reports/daily-settings/test` (`settings.manage`, soatiga 6 ta) — hisobotni hozir yuborish: `{date?}` (ko'pi bilan 7 kun
  oldin, kelajak emas; standart — oxirgi biznes kun). Bo'sh kun uchun ham yuboriladi, `owner_report_runs` yozilmaydi va
  o'zgarmaydi. 200: `{queued: true, business_date, chats}`. 422 `reason`: **`paused`** (do'kon faol emas yoki obuna
  to'xtatilgan: unga hisobot test bilan ham yuborilmaydi), `no_chat` (yuboradigan chat yo'q), `telegram_not_configured`.
  Audit: `reports.daily_report.test_sent`. Ketmay qolgan (`unknown`) hisobotni qayta yuborish yo'li shu.

**Moliya tarixi** (`finance.view`, terminal PIN sessiyasidan emas; Laravel sahifalari, `per_page` 1–100, standart 25;
`from`/`to` do'kon vaqtida):
- `GET /owner/finance/ledger?type=` — qarz hisobi (`store_transactions`), musbat summa qarzni oshiradi. Platforma
  to'lagan do'st taklifi bonusi (`referral_bonus`, egasining 3-qarori) ovqatxona hisobi emas — chiqmaydi
  (`type=referral_bonus` — 422); `GET /owner/finance` ning `ledger_transactions` ida ham. Undan oldin ovqatxonadan olingan
  bonus (`commission`, izohi `Referral cashback reward cost …`) avvalgidek ko'rinadi.
- `GET /owner/finance/wallet?type=` — hamyon (`store_wallet_transactions`).
  Ikkalasida ham `rizqim_delivery: true` — RIZQIM kuryerlari yoqilgan yoki `delivery_service` yozuvi bor; bo'lmasa kalit yo'q (panel filtrda
  "RIZQIM yetkazish xizmati" ni faqat shunda ko'rsatadi).
- `GET /owner/payouts?status=pending|completed|rejected` — karta raqami niqoblangan (`8600 **** **** 9012`), izohlardagi
  karta raqamlari ham.
- `GET /owner/payments?status=&provider=&branch_id=` — onlayn to'lovlar (provayder tranzaksiya raqami bilan, xom
  payload'siz). Filialga biriktirilgan xodim — faqat o'z filiali. P3-14: har qatorda `fiscal` (fiskal chek holati) va
  `?fiscal_status=` filtri — "Onlayn to'lov fiskal cheki (P3-14)" bo'limiga qarang.

**Davr akti (T2)** — ovqatxonaning ikki qoldig'i (hamyon — RIZQIM ovqatxonaga beradigan pul; qarz — ovqatxona RIZQIM'ga
beradigan pul) davr boshida qancha edi, davrda nima sababdan qancha o'zgardi, davr oxirida qancha. Faqat o'qiydi: har
so'rovda ikki ledger'dan hisoblanadi, hech narsa saqlanmaydi va keshlanmaydi. To'liq tavsif: [BILLING.md](BILLING.md),
"Davr akti".
- `GET /owner/finance/statement?from=YYYY-MM-DD&to=YYYY-MM-DD` — `finance.view` (ega; ega ruxsat bergan menejer), terminal
  PIN sessiyasidan emas. `from`/`to` do'kon vaqtida, ikkalasi ham kiradi, ko'pi bilan 366 kun (aks holda 422). Javob:
  `store {id, name, legal_name, tax_number}`, `period {from, to, timezone, is_open, generated_at}`,
  `accounts.wallet` / `accounts.debt` = `{opening, closing, movement, rows_count, lines[{key, label, amount, count}]}`
  (`lines` da hamma qator doim bor, nol bo'lsa ham; `opening` + qatorlar yig'indisi = `closing`, tiyinigacha),
  `summary[{key, label, amount, net_effect}]` (o'sha harakatlar ma'nosi bo'yicha; `net_effect` larning yig'indisi =
  `net.change`; `payout_netting` ikkala qoldiqni teng kamaytiradi — `net_effect` 0), `net {opening, closing, change}`
  (hamyon − qarz), `info` (ma'lumot uchun: davrda yetkazilgan buyurtmalar — `delivered_count, revenue,
  platform_collected, store_collected, by_method[{method, collected_by, count, amount}], discounts, delivery_fees,
  partially_refunded`; qoldiq hisobiga kirmaydi), `checks {balanced: true}`. Summalar — ikki xonali o'nlik satr.
  `period.is_open` — oxirgi kun hali tugamagan yoki tugaganiga 10 daqiqa bo'lmagan ("yopilmagan"), yakuniy qoldiq —
  hozirgi qoldiq. 422 — `from`/`to` satr emas yoki noto'g'ri, `to` < `from`, 366 kundan ko'p, yoki `from` do'kon
  vaqtidagi bugundan keyin. `format` bu yerda o'qilmaydi. Cheklov: foydalanuvchiga daqiqasiga 30 so'rov
  (`throttle:statement-view`).
- Hamyon qatorlari (`key`): `wallet_collected, wallet_commission, wallet_commission_returned, wallet_refund_clawback,
  wallet_payout_netting, wallet_payouts, wallet_adjustments`. Qarz qatorlari: `debt_commission, debt_referral_legacy,
  debt_commission_returned, debt_refund_clawback, debt_collected_netting, debt_payout_netting, debt_store_topups,
  debt_subscriptions, debt_subscription_voids, debt_adjustments`. Musbat summa o'z qoldig'ini oshiradi. Platforma
  to'lagan do'st taklifi bonusi (`referral_bonus`) ovqatxona puli emas — aktda yo'q.
- 403 `store_wide_report` — filialga biriktirilgan xodim (ledger'da filial yo'q, akt butun ovqatxona bo'yicha);
  parametrlar tekshirilishidan **oldin** qaytadi (bunday xodim doim 403 oladi, 422 emas).
  409 `statement_unbalanced` — yozuvlar o'zini isbotlamadi: **hech qanday summa qaytmaydi**, RIZQIM jamoasiga
  ogohlantirish ketadi (Monitoring `statement_unbalanced`). Ekranda: "Akt vaqtincha tayyor emas".
- `GET /owner/finance/statement/export?from&to&format=csv|xlsx` (`throttle:report-csv`) — o'sha akt fayl ko'rinishida:
  XLSX — "Akt", "Hamyon yozuvlari", "Qarz yozuvlari" varaqlari; CSV — o'sha jadvallar ketma-ket (UTF-8, BOM). Yozuvlar
  varaqlarida: ID, mahalliy vaqt, qator, tur, summa, oldingi/keyingi qoldiq, buyurtma kodi, hisob-faktura raqami, pul
  yechish so'rovi, izoh (karta raqamlari niqoblangan). Summalar — matn, ekrandagi bilan belgima-belgi bir xil (fayl
  ularni son sifatida yig'maydi). 422 `too_many_rows` — davrda fayl sig'diradiganidan ko'p yozuv: **CSV — 200 000,
  XLSX — 100 000**. 403 / 409 / 422 — akt bilan bir xil; `format` (`StatementFormat`: `csv` | `xlsx`) faqat shu yerda
  tekshiriladi. So'rov 120 soniyagacha ishlashi mumkin; xato bo'lsa vaqtinchalik fayl o'chiriladi va audit yozuvisiz fayl
  chiqmaydi. Har eksport do'kon audit jurnaliga
  yoziladi: `finance.statement_exported` (`from, to, format, rows`). Fayl oxirida: "Ma'lumot uchun; rasmiy solishtirma
  dalolatnoma emas."

**Xodimlar** (`staff.view`, terminal PIN sessiyasidan emas). Kim kimni boshqaradi — panelning xodimlar ekrani bilan bir
xil (`StaffAccountService`): ega — hamma xodimni, menejer — o'z filialidagi o'zidan past rollarni.
- `GET /owner/staff` — `login_phone_enabled`, `login_phone_proof` (P2-30: `sms` — xodimning o'zi kod bilan tasdiqlagan,
  formada o'zgartirib bo'lmaydi; `vouched` — ega, menejer yoki superadmin yozgan; kirish raqami bo'lmasa `null`),
  `has_pin`, `staff_code`, `telegram_linked`, `invite_pending`, `can_edit`.
- `POST /owner/staff {name, role, branch_id, phone?}` — `phone` (`+998XXXXXXXXX`) kirish raqami bo'ladi (ega yoki
  menejer kafolati, [AUTH.md](AUTH.md)); javobda `invite_link`.
- `PATCH /owner/staff/{id} {name?, branch_id?, phone?}` — xodimning o'zi SMS bilan tasdiqlagan raqamni almashtirib yoki
  o'chirib bo'lmaydi (422).

**Sozlamalar.** `POST /owner/settings` ixtiyoriy `name` va `timezone` (masalan `Asia/Tashkent`) qabul qiladi; yuborilmasa
o'zgarmaydi. `GET /owner/settings` javobida `timezone`. `payment_settings` — obyekt (provayder bo'yicha, yetkazish
narxi va kalitlari, ish vaqti), OpenAPI'da shunday yozilgan (P2-30).

**P4-32 (eski `/admin` panelidan).** `GET /owner/settings` javobida `telegram: {group_link, group_linked}` — buyurtmalar va
bildirishnomalar keladigan Telegram guruhini ulash havolasi (`https://t.me/<bot>?start=store_<uuid>`; bot nomi sozlanmagan
bo'lsa `null`) va guruh ulanganmi (chat ID'ning o'zi qaytmaydi). Taklif qilinmaydigan to'lov tizimi
`{enabled: false, available: false, unavailable_reason}`: `not_integrated` (Uzum, Paynet) yoki `switched_off` (RIZQIM
vaqtincha o'chirgan); `POST` uni yoqishga urinsa 422. `own_account` ovqatxona Click (`service_id`, `merchant_id`,
`secret_key`), Payme (`merchant_id`, `secret_key`) va Paylov (`merchant_id`, `consumer_key`, `consumer_secret`, `username`,
`password`, `callback_login`, `callback_password` — yettalasi ham kerak) kalitlarini `payment_settings.<tizim>` ichida
yuboradi; maxfiy kalit hech qachon qaytmaydi (`has_secret_key`, Paylov'da `has_consumer_key`, `has_consumer_secret`,
`has_username`, `has_password`, `has_callback_login`, `has_callback_password`), bo'sh yoki yulduzchali qiymat saqlanganini
qoldiradi. Paylov `callback_password` (webhook paroli) kamida 16 belgi — qisqasi 422
(`payment_settings.paylov.callback_password`: «Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak.»).
**Platforma kaliti — do'konniki emas (egasining 1-qarori).** O'z hisobi kalitlaridan biri RIZQIM platformasining shu
tizimdagi o'sha kalitiga teng bo'lsa (Tizim → To'lov tizimlari'dagi qiymat, bo'lmasa `.env`; doimiy vaqtda solishtiriladi)
— 422, `code` va `data.reason`: `platform_credential`, `data.fields` — rad etilgan maydonlar
(`payment_settings.payme.secret_key`...), har birida o'zbekcha xabar; qiymatning o'zi javobda ham, logda ham yo'q (log:
faqat `store_id` va maydon nomlari), hech narsa saqlanmaydi. Tekshiriladigan maydonlar: Payme `merchant_id`, `secret_key`;
Click `service_id`, `merchant_id`, `secret_key`; Paylov `merchant_id`, `consumer_key`, `consumer_secret`, `password`,
`callback_password`; Uzum `merchant_id` (platformaning `merchant_id` yoki `terminal_id` siga), `secret_key`; Paynet
`merchant_id`, `secret_key`. Past entropiyali loginlar (Paylov `username`, `callback_login`, Click `merchant_user_id`)
yolg'iz o'zi rad etish sababi emas. Identifikatorlar (`merchant_id`, `service_id`, `terminal_id`, `consumer_key`) har
qanday Unicode bo'sh joy, nol kenglikdagi va boshqaruv belgilarisiz, katta-kichik harf farqisiz, faqat raqamli bo'lsa
boshidagi nollarsiz solishtiriladi; maxfiy kalitlar aniq (faqat chetidagi bo'sh joy olib tashlanadi). Bitta do'kon 24 soatda
5 marta `platform_credential` olgach, oyna o'tguncha kalitni o'zgartiradigan har saqlash — **429**, `code` va `data.reason`:
`platform_credential_limited`, `data.retry_after` (soniya), `Retry-After` sarlavhasi; kalitga tegmaydigan saqlash
cheklanmaydi. **Identifikator formati:** yangi yuborilgan `merchant_id`, `service_id` yoki `consumer_key` da bo'sh joy,
boshqaruv yoki ko'rinmas belgi yoki `& ; = ? # /` bo'lsa — oddiy 422 validatsiya xatosi shu maydonda (`data.reason:
validation`); boshqa format talab qilinmaydi, saqlangan va o'zgarmay qayta yuborilgan qiymat tekshirilmaydi. Hamkor paneli
o'zi ko'rsatmaydigan maydon xatosini (masalan Click `merchant_user_id`) va 429 ni «Saqlash» tugmasi ustida aytadi. Qoida `Store` modelida (`PlatformCredentialGuard`):
do'kon sozlamasini yozadigan har qanday yo'l (shu endpoint, admin vositalari, `StoreProvisioner`, seeder, import)
undan o'tolmaydi. Faqat **hozir yuborilgan yangi** qiymat tekshiriladi: avval saqlangan va qayta yuborilmagan (bo'sh,
yulduzchali yoki o'zgarmagan) qiymat saqlashni to'xtatmaydi va o'zgartirilmaydi — bunday do'konlarni
`payments:own-credentials-check` ko'rsatadi (OPERATIONS.md, 30-bo'lim). Hamkor paneli xabarni maydon ostida o'z tilida
(uz/ru/en) ko'rsatadi. Paylov mijozga (do'kon ro'yxati, `payment_settings.paylov`) faqat RIZQIM yoqqan **va** to'lov tushadigan hisobning
(do'konning o'zi yoki platforma) yetti kaliti to'liq bo'lsa ko'rsatiladi, aks holda `{enabled: false, available: false}`. Hamkor panelida: «Sozlamalar»
(Telegram guruhi, o'z kassa kalitlari), «Harakatlar jurnali» (`/audit`, `GET /owner/audit-logs`), «Xodimlar» → «Mening PIN
kodim» (`PUT /owner/staff/{o'z id}/pin`).

**Do'kon vaqt mintaqasi xodimlar uchun (P2-30).** `GET /me/permissions` javobida `timezone` — do'konning vaqt mintaqasi
(`orders.view` yoki `reports.view` ruxsati bor xodimga; boshqalarga `null`). Doska "bugun"ni, hisobotlar kunlarni shu
bo'yicha sanaydi.

### P2-30: 2-to'lqinda topilgan kamchiliklar

Hammasi qo'shimcha (mavjud maydonlar o'chirilmagan, turi o'zgarmagan): yuqoridagi bo'limlarda belgilangan. Qisqacha:
karta raqami hech qaysi moliya javobida yo'q; menyu, kuryerlar va `GET /owner/finance` ruxsat bo'yicha; xodim
ro'yxatida `login_phone_proof`; buyurtma ro'yxatida `waiting_seconds`; `/me/permissions` da `timezone`;
`GET /owner/products` da `modifier_group_links` (va bog'lash ro'yxatini qoidalarsiz saqlash ularni o'chirmaydi);
`/owner/branch-variants` da `batch_tracked` (audit S5: o'qish `menu.view` / `stoplist.manage` / `menu.manage`, yozish
`stoplist.manage` yoki `menu.manage`; filialsiz menejer egasi kabi `branch_id` yuboradi, filial menejeri doim o'z filialida); stop-listda `created_by_name` (`stoplist.manage` bilan);
`DELETE /owner/products/{id}/image`; xodim holat endpointida `on_the_way`; tayyor buyurtmadan taomni qaytarish;
`/terminal/staff?role=`, `GET /terminal` da `branches`; yangi variant `stock`i; validatsiya xabarlari o'zbekcha;
OpenAPI'dagi xatolar tuzatildi (`/owner/employees`, `/superadmin/*`, `/owner/settings`, `toggle_active`, payout
`status` enum, `page`, `/owner/modifier-groups` tanasi).

## POS sozlamalari (P3-13)

Choyxona kassasi, ofitsiant telefoni va oshxona ekrani ishga tushganda kerak bo'ladigan sozlamalar: sexlar, printerlar,
filial POS sozlamalari va POS menyusi ([POS_SPEC.md](POS_SPEC.md) 2.8, 2.11, 2.12, 10, 12). Hamma endpoint `auth:sanctum` +
`staff.store` + ruxsat, do'kon va filial bo'yicha ajratilgan (boshqa do'konniki — 404; filialga biriktirilgan xodim yoki
terminal sessiyasi boshqa filialni so'rasa — 403), id'lar 18 xonagacha, xato xabarlari o'zbekcha, pul — ikki xonali satr.
Qurilma ochiq API'da **uuid** bilan ko'rsatiladi (`device_id`, `printing_device_id`): raqamli id hech qachon chiqmaydi.

### Boshqaruv endpointlari (web panel)

`settings.manage` (faqat ega) va `not-staff-session`: terminaldagi PIN sessiyasi bularga kira olmaydi (403
`staff_session_not_allowed`). Filial `branch_id` bilan beriladi (filialga biriktirilgan chaqiruvchida — o'zinik).

| Endpoint | Vazifasi |
|---|---|
| `GET /owner/kitchen-stations?branch_id=` | sexlar (nofaollari ham) va `kinds` ro'yxati |
| `POST /owner/kitchen-stations` | sex qo'shish: `branch_id`, `name` (filialda yagona), `kind` (`osh`, `mangal`, `salad_bar`, `tea`, `kitchen`, `other`), `sort_order`, `is_active`, `show_on_kds` |
| `PATCH /owner/kitchen-stations/{id}` | tahrirlash (filial o'zgarmaydi). Nofaol sex terminalga berilmaydi, uning yo'naltirishlari hisobga olinmaydi |
| `DELETE /owner/kitchen-stations/{id}` | o'chirish: yo'naltirishlari o'chadi, printerlari sexsiz qoladi. Unga buyurtma qatori yuborilgan bo'lsa — 422 `station_in_use` (faolsizlantiring) |
| `GET /owner/kitchen-station-routes?branch_id=` | filialning yo'naltirishlari: `category_id` yoki `product_id`, `station_id`, nomi |
| `PUT /owner/kitchen-station-routes` | ommaviy biriktirish: `branch_id`, `station_id`, `category_ids[]` (≤200), `product_ids[]` (≤500). Boshqa sexga biriktirilgan bo'lsa — ko'chadi. `station_id: null` — ko'rsatilganlarning yo'naltirishini olib tashlaydi. Javob — filialning yo'naltirishlari |
| `DELETE /owner/kitchen-station-routes/{id}` | bitta yo'naltirishni olib tashlash |
| `GET/POST /owner/printers`, `PATCH/DELETE /owner/printers/{id}` | printerlar (quyida) |
| `GET/PUT /owner/branches/{id}/pos-settings` | biznes kun boshlanishi va `pos_settings` (quyida) |
| `GET/PUT /owner/pos/format`, `POST /owner/pos/format/template` | P6-11: filial formati, modullar, namunaviy sexlar va menyu (quyida) |

**Yo'naltirish qoidasi.** Taom qatori sexga shunday tushadi: **taomning o'z yo'naltirishi** → **kategoriyasining
yo'naltirishi** → sexsiz (`null`: standart marka printeri). Bir filialda taom va kategoriya bittadan ortiq sexga
biriktirilmaydi. Nofaol sex yoki boshqa filialning sexi hisobga olinmaydi. Buyurtma qatorining sexini serverdagi
`KitchenStationResolver` aniqlaydi (`App\Domain\Pos\Setup\KitchenStationRouter`); terminal oflayn rejimda uni
`GET /pos/bootstrap` dagi `station_routes` dan o'zi hisoblaydi.

**Printer.** `name` (filialda yagona), `purpose` (`receipt`, `kitchen`, `label`), `connection`, `paper_width` (58 yoki 80),
`encoding` (printer shrifti talab qilsa, masalan `cp866`; `null` — UTF-8), `print_as_image` (matnni rasm sifatida chop
etish), `is_active`, `station_id` (shu filial sexi; faqat `kitchen` va `label` uchun). Ulanish turiga qarab:
- `lan` — `address` (IP yoki nom) majburiy, `port` (standart 9100); har bir terminal manzil bo'yicha ulanadi, `device_id` yo'q;
- `bluetooth` — `address` majburiy;
- `usb`, `builtin` (Sunmi ichki printeri) — `device_id` majburiy: shu filialniki (yoki butun do'konga ulangan) faol POS
  terminalining uuid'si; manzil saqlanmaydi. Terminal almashsa, printer sozlamasi qoladi — faqat `device_id` o'zgaradi.
Chop etishni server emas, terminalning o'zi bajaradi ([POS_SPEC.md](POS_SPEC.md) 2.11).

**Filial POS sozlamalari.** `PUT /owner/branches/{id}/pos-settings` faqat yuborilganini o'zgartiradi:
- `business_day_starts_at` — `"SS:DD"`, 00:00 dan 11:59 gacha (standart `05:00`; erta ochiladigan filial `04:00` qo'yishi
  mumkin). Do'kon vaqt mintaqasida: shu vaqtgacha bo'lgan savdo avvalgi biznes kunga kiradi.
- `pos_settings.mode` — `counter` (tez kassa), `table` (stol/xona), `hybrid` (standart).
- `pos_settings.printing_device_id` — "chop etuvchi" kassaning uuid'si (shu filialning POS terminali; filialsiz ulangani —
  422: undan marka so'ralmaydi) yoki `null`. U ofitsiant va onlayn buyurtmalar markasini chiqaradi ([POS_SPEC.md](POS_SPEC.md) 2.8, 2.11).
- Javobdagi `kitchen_output` (faqat o'qiladi; `GET /pos/bootstrap` da ham bor): `stations[]` — `station_id` (`null`: sexsiz
  taomlar), `name`, `screen` (KDS'da ko'rinadi), `printer` (nomi yoki `null`), `printer_id` (uning id'si; `null` qatorida kassa
  o'zining sexsiz taomlarini ham shu printerga chiqaradi), `till` (`{uuid, name}`: markani chiqaradigan
  kassa yoki `null`). Ekran ham, printer va kassa ham yo'q — sex buyurtmani hech qayerdan bilmaydi. `null` qatori faol sex
  yo'q bo'lsa, sexsiz taomning printeri bo'lsa yoki menyuda hech qaysi sexga biriktirilmagan taom bo'lsa bor.
- `pos_settings.screen_lock_minutes` — 0–240 (0 = qulflanmaydi; standart 5).
- `pos_settings.queue_numbers` — navbat raqami (standart `false`).
- `pos_settings.alerts` — kalit bo'yicha qo'shiladi, `null` shu ogohlantirishni o'chiradi: `open_room_hours` (1–72, standart 6),
  `void_amount` (0–100 000 000, standart `"200000.00"`), `discount_percent` (0–100, standart `"10.00"`),
  `unaccepted_online_minutes` (1–120, standart 3), `cash_out_amount` (P3-37: bitta kassadan chiqim — `cash_out`,
  `wage`, `purchase` — shu summadan kam bo'lmasa egaga xabar; 0–100 000 000, standart `"500000.00"`).
- `pos_settings.cashier_discount_max_percent` (P3-37) — kassir (`pos.take_payment`, `orders.discount` siz) o'zi bera
  oladigan chegirma foizi: 0–100, 2 xonagacha (son yoki satr), javobda satr (`"10.00"`, standart); `null` yoki `0` —
  kassir har doim menejer PIN bilan. `GET /pos/bootstrap` da ham shu kalit.
- `pos_settings.holidays` — `YYYY-MM-DD` sanalar (≤400), butun ro'yxat almashtiriladi. P3-26: filialning **yagona**
  bayramlar ro'yxati — `GET/PUT /owner/room-tariffs/calendar` dagi `holidays` ham shu ro'yxat (u yerdan yozilsa shu
  yerda ko'rinadi). Migratsiya `2026_10_27_100300` eski kalendar bayramlarini shu yerga qo'shib, kalendar ustunini
  bo'shatdi (`down` qaytarib ko'chiradi).
- `pos_settings.booking_slot_minutes` — tugash vaqtisiz bron xonani qancha ushlab turadi: 30–1440 daqiqa yoki `null` (serverning standarti, 300).
- `pos_settings.booking_confirmation` (P3-38) — mehmonga boradigan bron tasdig'i, kalit bo'yicha qo'shiladi:
  `auto_send` (standart `true`: bron tasdiqlanganda o'zi yuboriladi), `sms` (standart `false`: SMS pulli — yoqilsa,
  Telegrami yo'q mehmonga SMS ketadi), `cancel_policy` (bekor qilish qoidasi matni, ≤300 belgi, yoki `null`). Boshqa
  kalit — 422. `GET /pos/bootstrap` da ham shu blok.
- `pos_settings.auto_print_bill` (P6, standart `true`) va `pos_settings.bill_printer` (printer `id` yoki `null`) —
  ofitsiant "Schyot so'rash"ni bosganda schyot avtomatik tuziladi va kassada chiqadi (pre-check, fiskal emas;
  `POST /pos/orders/{uuid}/request-bill` va `bill.print_requested`, "POS: zal va buyurtmalar" bo'limi). `bill_printer` —
  shu filialning faol `receipt` printeri, aks holda 422; `null` — chop etuvchi kassaning chek printeri. `GET /pos/bootstrap`
  da ham shu kalitlar.
- `pos_settings.debt_reminders` (U-1) — qarzdorga Telegram orqali nasiya eslatmasi ("Nasiya eslatmasi" bo'limi), kalit
  bo'yicha qo'shiladi: `enabled` (standart `false`: ega yoqadi), `cooldown_days` (bitta hisobga necha kunda bir marta,
  1–30, standart 3). Boshqa kalit — 422. `GET /pos/bootstrap` da ham shu blok.
- `pos_settings.split_step` — schyotni teng bo'lish qadami, so'm: `1`, `100` (standart), `500` yoki `1000`. Har schyot shu
  qadamning butun soni, qoldiq birinchi schyotda. `GET /pos/bootstrap` da ham shu kalit.
Noma'lum kalit — 422 (saqlanmaydi). Javob: `branch_id`, `timezone`, `business_day_starts_at`, to'liq `pos_settings`
(saqlanmaganlari standart qiymat bilan).

### Filial turi (P6-11)

Filialning format profili ([POS_SPEC.md](POS_SPEC.md) 2.15): kassa rejimi va birinchi ekran, profil modullari ustidan
egasining yoqish va o'chirishlari, tarif va qonun qulflari, namunaviy sexlar va menyu. `settings.manage` (ega) va
`not-staff-session`; filial `branch_id` bilan (filialga biriktirilgan chaqiruvchida — o'ziniki; boshqa do'konniki — 404).
Yozuvlar to'lanmagan hisob-faktura qulfida — 403 `subscription_locked`. Har o'zgarish audit jurnalida.

- **`GET /owner/pos/format?branch_id=`** — `branch_id`, `profile`, `profile_label`, `mode`, `first_screen`
  (`hall_map` | `quick_counter` | `booking_calendar` | `online_orders`), `modules` (samarali modullar, bootstrap'dagidek),
  `locks.service_charge_zero`; `module_rows[]` — har modul: `key`, `label`, `description`, `default` (profilda bormi),
  `override` (egasiniki, `null` — yo'q), `configured`, `plan_allows`, `required_plan`, `required_plan_name`, `locked`
  (`law` — qonun, yoqib bo'lmaydi; `plan` — tarifda yo'q; `null`), `enabled`; `profiles[]` — tanlash uchun 14 profil
  (`key`, `label`, `description`, `mode`, `first_screen`, `modules[]`, `locks_service_charge`, `recommended_plan`,
  `stations[]`, `dishes` — namunaviy taomlar soni); `template` — filial profilining namunaviy `stations[]` (`name`,
  `kind`, `kind_label`, `exists`) va `dishes[]` (`category`, `name`, `variants[]`, `exists`).
- **`PUT /owner/pos/format`** — `branch_id`, ixtiyoriy `profile`, `mode` (`counter` | `table` | `hybrid`), `modules`
  (`{modul: true | false | null}`). Yangi profil o'z rejimi va modullaridan boshlaydi: avvalgi qo'lda o'zgarishlar
  tashlanadi (shu so'rovdagi `modules` qoladi), `mode` yuborilmasa profilniki. `null` — profilnikiga qaytarish; profil
  bilan bir xil o'zgarish saqlanmaydi. Noma'lum modul yoki profil — 422; tarifda yo'q modulni yoqish — 403
  `plan_feature_missing` (`required_plan`); stolovayada `service_charge` ni yoqish — 422 `service_charge_locked`.
  `pos_settings.queue_numbers` `queue_numbers` moduliga ergashadi. Javob — `GET` dagidek. Audit:
  `settings.pos_format_changed` (oldin/keyin `profile`, `mode`, `modules`; profil o'zgarsa `profile_from`, `profile_to`).
- **`POST /owner/pos/format/template`** — `branch_id`, ixtiyoriy `profile` (standart: filialniki), `stations` (standart
  `true`), `menu` (standart `true`; `menu.manage` ham kerak). Bor narsa o'zgarmaydi: shu nomdagi sex yoki shu turdagi
  (osh, mangal, salat bar, choy) sex, shu nomdagi mahsulot o'tkazib yuboriladi; taomlar **o'chirilgan, 0 narx** bilan
  (`unit` bilan, MXIK bo'sh) nomi bo'yicha topilgan yoki yaratilgan kategoriyaga qo'shiladi. Qayta chaqirilsa hech narsa
  qo'shilmaydi. Javob: `stations_created[]`, `stations_skipped[]`, `categories_created[]`, `dishes_created[]`,
  `dishes_skipped[]`, `format` (GET javobi). Audit: `settings.pos_template_applied`.

**Modul tekshiruvi.** Yopiq modulning endpointi 403 `{success: false, message, code: "module_disabled", module,
data: {reason: "module_disabled", module, module_label, profile}}` qaytaradi (tarifda yo'q bo'lsa avval
`plan_feature_missing`). Route middleware `pos.module:<key>` (`App\Http\Middleware\EnsurePosModule`). Filial (review P6
S#2): terminal tokeni, filialga bog'langan xodim va PIN sessiya — doim o'z filiali (boshqa filialni route `branch` yoki
`branch_id` da nomlasa 403 `{data: {reason: "branch_forbidden"}}`); do'kon bo'yicha ishlovchi (ega) — nomlagan filiali:
`branch_id` musbat son emas — 422 (`errors.branch_id`), boshqa do'konniki yoki yo'q — 404 `branch_not_found`; hech
narsa nomlamasa — do'konning biror filialida yoqilgani yetadi. Mavjud endpointlarda:
`POST /pos/bookings` (`bookings`), `POST /pos/customer-accounts` (`customer_accounts`), `POST`/`PATCH
/owner/room-tariffs` (`room_fee`), `POST`/`PATCH /owner/auto-guest-items` (`guest_items`), `POST`/`PATCH
/owner/dining-tables` xona yoki tapchan (`rooms`), `PUT /owner/service-fees` musbat foiz (`service_charge`; stolovaya
filiali yoki zali — 422 `service_charge_locked`), `POST /owner/devices/pairing-codes` `type: kds` (`kds`). To'lov,
schyot, chek, smena, qaytarish, bo'nak va nasiya to'lovi hech qachon modulga qaramaydi.

### `GET /pos/bootstrap` — terminal ishga tushishi

Terminaldagi xodim PIN sessiyasi (terminal filiali) yoki oddiy xodim kirishi (xodimning filiali) bilan, `orders.view`.
Filialga biriktirilmagan chaqiruvchi (ega, butun do'konga ulangan terminal) `?branch_id=` beradi (bo'lmasa 422).
Javob (`data`):

| Kalit | Mazmuni |
|---|---|
| `server_time` | server vaqti (ISO 8601): terminal soat farqini shundan hisoblaydi |
| `menu_version` | menyu versiyasi (12 belgi). Narx, nom, birlik, kategoriya, modifikator, kanal narxi o'zgarsa o'zgaradi; qoldiq, stop-list va qozonda **o'zgarmaydi** (ular uchun `menu.availability_changed`). O'zgarsa — `GET /catalog?channel=pos_*` ni qayta oling |
| `store` | `id`, `name`, `timezone` |
| `branch` | `id`, `name`, `address`, `phone`, `timezone`, `business_day_starts_at`, `business_date` (hozir qaysi biznes kun), `pos_settings` |
| `device` | terminal: `uuid`, `type`, `name`, `is_printing_device` (u "chop etuvchi" kassami); terminalsiz kirishda `null` |
| `user` | `id`, `name`, `role`, `permissions[]` |
| `stations` | faol sexlar (`sort_order` bo'yicha) |
| `station_routes` | `categories[]` va `products[]`: `{category_id\|product_id, station_id}` (faol sexlar) |
| `printers` | filialning faol printerlari, **shu terminal ishlata oladiganlari**: LAN va Bluetooth hammaga, USB va ichki — faqat o'zi ulangan terminalga |
| `kitchen_output` | har sex buyurtmani qayerdan bilishi (L sharhi): `stations[]` = `station_id`, `name`, `screen`, `printer`, `till` — `PUT /owner/branches/{id}/pos-settings` javobidagidek |
| `receipt` | sotuv chekida nima yoziladi: `fiscal` — shu kassada hozir yopilgan sotuv huquqiy kuchga ega fiskal chek oladimi (fiskal rejim o'chiq yoki drayver `sandbox`/`null` bo'lsa `false`; javobni chek boradigan drayverning o'zi beradi, smart kassada — smart kassa drayveri); `legal_name` — do'konning yuridik nomi; `tin` — STIR (9 raqam: `stores.tin`, bo'lmasa eski `tax_number`). Yakka tadbirkorning 14 raqamli JShShIR i hech qachon berilmaydi (`null`). Filialning alohida yuridik ma'lumoti yo'q |
| `staff` | filial va butun do'kon xodimlari: `id`, `name`, `role`, `photo_url` (ofitsiant tanlash uchun; PIN va kodlar yo'q — PIN klaviatura `GET /terminal/staff` dan) |
| `halls`, `tables` | filialning ochiq zallari (`id`, `name`, `sort_order`) va ulardagi faol joylar: stol, xona, tapchan (`id`, `hall_id`, `name`, `kind`, `seats`, `layout` {x,y,w,h}, `sort_order`, `min_spend`, `min_spend_mode`). O'chirilgan mavsumiy zal va uning joylari yo'q. Xona bandligi bu yerda emas — buyurtma endpointlarida |
| `shift` | **shu terminalda** ochiq smena: `uuid`, `status`, `business_date`, `opened_at`, `opened_by`, `opening_cash`, `device_id`; terminalsiz kirishda yoki smena ochiq bo'lmasa `null` (to'liq smena — smena endpointlarida) |
| `format` | P6-11: filial formati — `profile`, `profile_label`, `mode`, `first_screen`, `modules[]` (samarali modullar: profil + ega o'zgarishi − qonun qulfi − tarifda yo'qlari), `locks.service_charge_zero`. Ilovalar ekran va tugmalarni faqat shunga qarab ko'rsatadi (yuqorida "Filial turi") |
| `features` | K2: `{courier_app: bool}` — do'konda kuryer ilovasi yoqiqmi; `false` bo'lsa kassa `/pos/courier-cash*` ni so'ramaydi (403 `courier_app_off`) |
| `quick_items` | P3-26: kassa va ofitsiantning bir bosishli tugmalari ("choy, non"), ko'pi bilan 24: avval menyuda `quick_add` belgilangan faol taomlar (birinchi faol varianti, `source: "quick_add"`), keyin filialning faol "choy-non" (mehmon boshiga) taomlari (`source: "auto_guest"`, `hall_id`, `quantity_per_guest`). Har birida `product_id`, `variant_id`, `variant_uuid`, `name`, `variant_name`, `sort_order`. Narx va mavjudlik — POS menyusidan |

**Yangilanish.** Terminal bu javobni xodim PIN bilan kirganda (ekran qulfidan keyin ham) oladi; ish paytida sozlama
o'zgarganini bildiradigan umumiy versiya yoki hodisa yo'q (`menu_version` faqat menyu uchun). Shuning uchun fiskal rejim, STIR yoki
yuridik nom o'zgarsa, `receipt` kassaga keyingi kirishda yetadi.

Spetsifikatsiyada `halls`, `tables`, `shift` va `quick_items` turlangan (P3-26). `tables[].layout` — zal xaritasi
to'ridagi katakchalar (`x`, `y` — chap yuqori burchak, `w`, `h` — eni va bo'yi, katakda; web panel muharriri 40×24 to'r
ishlatadi; o'nlik satr yoki `null`), piksel emas: ilova uni o'z ekraniga moslab cho'zadi.

`halls`, `tables`, `shift` va `quick_items` `PosBootstrapContributor` orqali qo'shiladi (`PosBootstrap::CONTRIBUTORS` tegi): boshqa modul o'z bo'limini shu tegga ulab, bu javobni o'zgartirmasdan kengaytiradi.

### `GET /catalog?channel=pos_hall|pos_takeaway` — POS menyusi

P3-26: xuddi shu menyu **`GET /pos/catalog?channel=pos_hall|pos_takeaway&branch_id&store_id`** da ham (standart kanal
`pos_hall`; boshqa kanal — 422). U OpenAPI'da to'liq turlangan (generatsiya qilingan klientlar shuni ishlatadi);
`GET /catalog?channel=pos_*` o'zgarmasdan ishlayveradi. Mahsulotda `batch_tracked` (qozon bo'yicha sotiladi) va
`quick_add` (tezkor tugma) ham bor. Ega uni web paneldagi taom formasida belgilaydi: `POST /owner/products[/{id}]`
dagi `quick_add` (`1`/`0`; yangilashda yuborilmasa o'zgarmaydi), migratsiya `2026_10_27_100200`.

Mijoz menyusining (`GET /catalog`) o'sha endpointi, lekin `channel` POS kanali bo'lsa so'rov `PosCatalogController`ga
beriladi: javob **boshqa shaklda** (do'kon menyusi emas, bitta filial menyusi). Shu sababli POS kanallari mijoz
katalogiga aralashmaydi: mijoz yoki boshqa do'kon xodimi so'rasa — 403/404; `telegram`, `mobile` va kanalsiz javoblar
o'zgarmagan (boshqa qiymatlar avvalgidek `telegram` ga tushadi).
- Ruxsat: `menu.view` (kassir, ofitsiant, oshpaz, menejer, ega). Filial: xodimning/terminalning filiali; ega `?branch_id=`
  beradi. `store_id` ixtiyoriy va faqat o'z do'koniniki bo'lishi mumkin.
- `data`: `channel`, `menu_version`, `branch`, `categories`, `products`, `availability`.
- Mahsulot va variantlarda mijoz katalogidagi maydonlar (kanal narxi `price`, variantning o'z narxi `base_price`,
  `unit` `piece|kg|l`, `quantity_step`, `min_quantity`, `modifier_groups` bilan `modifiers`) + qo'shimcha:
  `station_id` (sexi: taomning yo'naltirishi, bo'lmasa kategoriyasiniki, bo'lmasa `null`), `is_available` va
  `unavailable_reason` (`stopped` — stop-listda; `sold_out` — qozon/partiya tugagan; mahsulotda: stop-list yoki
  barcha variantlari tugagan; modifikatorda faqat `stopped`).
- Shu kanalda yashirilgan taom/variant (`channel_prices.is_hidden`) ro'yxatda yo'q.
- `availability` — shu filialning stop-listi, tugagan variantlar va ochiq qozonlari (`GET /catalog/availability` ning `branch_id` li
  javobi: 0 dagi ochiq qozonli taom xodimga sotuvda qoladi, qozon yopilgach `sold_out`).

### Test va tekshiruv

`PosStationsPrintersApiTest`, `PosBranchSettingsApiTest`, `PosBootstrapTest`, `PosCatalogTest`, `KitchenStationRouterTest`:
ruxsat, boshqa do'kon va filial izolyatsiyasi, yo'naltirish ustuvorligi, sozlamalar validatsiyasi, terminal va oddiy
kirish uchun bootstrap shakli, POS kanal narxi va ko'rinishi, mijoz katalogi o'zgarmagani.

## Paylov webhook'i (wave P)

`POST /payments/paylov/webhook` (`throttle:payment-webhooks`) — Paylov Checkout API callback'lari va bekor qilish webhook'i,
JSON-RPC 2.0. Rasmiy hujjat: [paylov-payment-gateway](https://developer.paylov.uz/merchants/paylov-payment-gateway),
[transaction-check](https://developer.paylov.uz/merchants/transaction-check),
[transaction-perform](https://developer.paylov.uz/merchants/transaction-perform),
[statuses](https://developer.paylov.uz/merchants/statuses),
[cancel-webhook](https://developer.paylov.uz/subscribe/payment/cancel-webhook). Ishga tushirish:
[PAYMENTS_GO_LIVE.md, 11-bo'lim](PAYMENTS_GO_LIVE.md#11-paylov).

- **Havola** (`POST /orders` javobidagi `payment_url`): `https://my.paylov.uz/checkout/create/<base64(merchant_id=…&amount=<tiyin>&currency_id=860&return_url=…&amount_in_tiyin=True&account.order_id=<buyurtma uuid>)>`.
  Summa aniq tiyin (float emas). Kalitlardan biri yo'q bo'lsa buyurtma 422 `payment_provider_unconfigured` (hech narsa
  yaratilmaydi).
- **Kirish**: `Authorization: Basic base64(callback_login:callback_password)` — buyurtma to'lanadigan hisobniki
  (`payment_owner`: platforma yoki do'konning o'z `payment_settings.paylov`), ikkalasi ham doimiy vaqtda solishtiriladi.
  Noto'g'ri yoki sozlanmagan — **HTTP 401**, body `{"result": {"status": "+1", "statusText": "unauthorized"}}` (hujjatda
  bu javob yozilmagan).
- **Javob**: `{"jsonrpc": "2.0", "id": <so'rov id>, "result": {"status": "<kod>", "statusText": "<matn>"}}`. Kodlar
  hujjatdagidek satr: `0` OK, `3` `Maintenance is in process` (bizda tizim xatosi, hech narsa yozilmagan), `5` `Invalid
  amount`, `303` `Order not found`, `+1` — `statusText` da sabab: `order_already_paid`, `order_not_payable` (bekor qilingan,
  rad etilgan, qaytarilgan), `unsupported_currency` (`currency ≠ 860`), `transaction_id_required`, `invalid_transaction_id`
  (UUID emas), `transaction_belongs_to_another_order`, `transaction_cancelled`, `method_not_found`, `parse_error`.
- `transaction.check {account.order_id, amount, amount_tiyin, currency}` — buyurtma Paylov usulida, `amount_tiyin` aniq
  butun son va buyurtma summasiga teng (kasr, yo'q yoki faqat so'mdagi `amount` — `5`), buyurtma to'lanishi mumkin.
- `transaction.perform {transaction_id, ...}` — xuddi shu tekshiruvlar, buyurtma qatori qulfi ostida to'lov `pending`,
  `payload.paylov.state = unconfirmed` bilan yoziladi va darhol `0` qaytadi. Webhook imzolanmagani uchun to'lov faqat
  `GET BASE_URL/merchant/getTransactions/?id=` (Bearer token, [transaction-status](https://developer.paylov.uz/subscribe/payment/transaction-status))
  `status = payed`, `amount_in_tiyin` teng va `account.order_id` shu buyurtmaning uuid'i deganda **bir marta** `paid`
  bo'ladi (buyurtma `paid`, `PaymentPaid`, chek). Boshqa buyurtmaning `account.order_id` si — to'lov `failed`
  (`rejected`, `rejected_reason: transaction_of_another_order`, `critical` log, qaytarilmaydi); `account` yo'q —
  hisoblanmaydi, `unconfirmed` qoladi. `failed`/`cancel`/`refunded` — to'lov yopiladi (`rejected`); javob yo'q, xato, bo'sh ro'yxat yoki
  `created`/`transfer`/`pending`/`waiting` — `unconfirmed` qoladi va `payments:paylov-reconcile` (har 5 daqiqa) qayta
  tekshiradi; bunday buyurtma to'lanmagan deb bekor qilinmaydi, 1 soatdan keyin `critical` log. Boshqa summa —
  `mismatch`: buyurtmaga hech qachon hisoblanmaydi, to'lov `paid` (faqat to'lovda, `refused: amount_mismatch`) va
  `payment/cancel` bilan to'liq qaytariladi (`refunded`), `critical` log; takroriy perform `0` oladi. Takroriy perform o'sha javobni oladi (to'langan bo'lsa `PaymentPaid` qayta
  yuboriladi, ikki marta hisoblanmaydi). To'langan yoki bekor qilingan buyurtmaga perform `+1` oladi, lekin to'lov baribir
  yoziladi: Paylov `payed` desa pul `payment/cancel` bilan to'liq qaytariladi, buyurtmaga hisoblanmaydi.
- `transaction.cancel {transaction_id, status, account, amount, amount_in_tiyin, cancel_time}` (id'siz notification,
  3 martagacha takrorlanadi) — har doim 2xx. Faqat Basic Auth bilan keladi (o'z hisobli do'kon egasi uni biladi), shuning
  uchun **Paylov'dan tekshiriladi**: buyurtma to'langan hisob bilan `getTransactions` `cancel`/`refunded` desagina
  qo'llanadi; `payed` (yoki boshqa holat) — e'tiborsiz, ogohlantirish logi; Paylov javob bermasa — to'lovda
  `payload.paylov.cancel_reported_at`, `payments:paylov-reconcile` qayta so'raydi (1 soatdan keyin bir marta `critical`).
  Tasdiqlangani bir marta yoziladi: `unconfirmed` to'lov `cancelled`, to'langan — `refunded`;
  yetkazilgan buyurtma `refunded` (komissiya va hisob-kitob qaytadi, "qo'lda qaytarish" yo'q) — **egasining 2-qarori:**
  ovqatxonaning o'z Paylov hisobiga to'langan (`payment_owner: STORE`) yetkazilgan buyurtma uchun, agar bu qaytarishni
  RIZQIM o'zi so'ramagan bo'lsa (`payload.paylov.refund` da `requested`/`retrying`/`failed` yo'q, `manual_refund_required`
  yo'q), u Payme'dagidek **tekshiruvga qo'yiladi** («Restoran kassasidan qaytarish» bo'limi): to'lov `refunded`,
  buyurtmaning `payment_status` — `refunded`, buyurtma `delivered` qoladi, komissiya va ledger menejer qaroriga qadar
  o'zgarmaydi (`store_refund_review.provider: paylov`, `reason_code: null`); qaytarish cheki (agar sotuv cheki Paylov
  orqali yozilgan bo'lsa) darhol so'raladi — pul haqiqatan qaytgan (Payme'da ham qaytarish chekini Payme o'zi yozadi,
  tekshiruvdan qat'i nazar). RIZQIM'ning o'z `payment/cancel` i, platforma yig'gan buyurtma va hali yetkazilmagan buyurtma
  avvalgidek; bekor qilingan/qaytarilgan
  buyurtmaning `payment_status` — `refunded`, jarayondagi buyurtma yana `pending` (Payme `CancelTransaction` kabi).
  Noma'lum tranzaksiya — 2xx, hech narsa yozilmaydi. Yozib bo'lmasa — HTTP 500 (Paylov qayta yuboradi).
- Rejim: Tizim → To'lov tizimlari → Paylov `test` faqat `APP_ENV` production bo'lmagan serverda — soxta drayver (Paylov
  API'siga so'rov ketmaydi, o'z hisobli do'konlar to'lovlari uchun ham); productionda `test` ga o'tkazib bo'lmaydi (422
  `test_mode_not_allowed`), bazada qolgan `test` ham haqiqiy Paylov bilan ishlaydi. Soxta drayver tranzaksiyani doim
  `payed` deydi: Sinov rejimida `transaction.cancel` qo'llanmaydi.
- Log va saqlash: Basic Auth tekshiruvidan oldingi log maydonlari (metod, id, transaction_id, order_id) 64 belgigacha
  qisqartiriladi; `payload.perform_params` da faqat hujjatdagi maydonlar (`transaction_id`, `account.order_id`, `amount`,
  `amount_tiyin`, `currency`), har biri 64 belgigacha.

## Onlayn to'lov fiskal cheki (P3-14)

Mini App buyurtmasi Payme yoki Click orqali to'langanda fiskal chekni **to'lov tizimining o'zi** ro'yxatdan o'tkazadi,
restoran STIRi chekda **komitent** sifatida turadi. Natija `fiscal_receipts` ga `external` chek bo'lib yoziladi
(`FiscalIssuer::recordExternal`, provayder `payme` yoki `click`, `subject_type = order`). Bu faqat do'konda fiskal rejim
yoqilgan bo'lsa (`stores.fiscal_settings.enabled`) ishlaydi; o'chiq bo'lsa webhook javoblari avvalgidek, bayt-bayt bir xil.

**Payme** ([CheckPerformTransaction](https://developer.help.paycom.uz/metody-merchant-api/checkperformtransaction),
[SetFiscalData](https://developer.help.paycom.uz/metody-merchant-api/setfiscaldata)):
- `CheckPerformTransaction` javobida `allow: true` bilan birga `detail`: `receipt_type: 0`, `items[]` (`title`, `price`
  tiyinda, `count`, `code` — MXIK, `package_code`, `vat_percent`, kerak bo'lsa `discount` va raqamli `units`) va
  yetkazish bo'lsa `shipping {title: "Yetkazib berish", price}`. Summa aniq: `Σ(price × count − discount) +
  shipping.price` = to'lov summasi (tiyin). Promo-chegirma qatorlarga summaga mutanosib taqsimlanadi (eng katta qoldiq
  usuli, bir xil buyurtma doim bir xil natija); butun bo'lmagan miqdor (1.5 kg) `count: 1` va qator summasi bilan,
  miqdor nomda ("Somsa (1.5)"). Xizmat haqi va joy narxi — alohida qator (do'konning shu xizmatlar uchun MXIK'i bilan).
- `detail` faqat **do'konning o'z Payme kassasi** (`payment_owner = STORE`) uchun yuboriladi: Merchant API'da chek
  bo'yicha komitent maydoni yo'q, platforma kassasi orqali chek platformaning o'z savdosi bo'lib qoladi. Platforma
  kassasidagi to'lov `payme_platform_cashbox` belgisi bilan qayd etiladi.
- `SetFiscalData` (yangi metod, o'sha Basic auth — to'lovning o'z kaliti): `{id, type: PERFORM|CANCEL, fiscal_data:
  {receipt_id, status_code, message, terminal_id, fiscal_sign, qr_code_url, date}}` → `{"result": {"success": true}}`.
  `PERFORM` — sotuv cheki, `CANCEL` — alohida qaytarish cheki (asl sotuv chekiga bog'lanadi). Takroriy chaqiruv hech
  narsani o'zgartirmaydi (birinchi qabul qilingan chek saqlanadi). Xatolar: `-32001` (bunday chek yo'q; `PERFORM`
  bajarilmagan, `CANCEL` bajarilib bekor qilinmagan tranzaksiyaga ham), `-32602`
  (noto'g'ri parametr, `message` da nomi: `Invalid parameter: type`), `-32504` (kalit noto'g'ri). `status_code ≠ 0`
  (OFD rad etgan) — to'lovda `failed` / `payme_ofd_rejected` deb belgilanadi, keyingi muvaffaqiyatli chaqiruv yoziladi.

**Click** ([Фискализация данных](https://docs.click.uz/merchant-api/fiscalization)):
- `Complete` muvaffaqiyatli bo'lgach navbatga `SubmitClickFiscalData` qo'yiladi; Click callback'i javobi uni kutmaydi va
  o'zgarmaydi. Ish `POST https://api.click.uz/v2/merchant/payment/ofd_data/submit_items` ga `{service_id, payment_id
  (= click_trans_id), items[], received_ecash: 0, received_cash: 0, received_card}` yuboradi. `items[]`: `Name` (63
  belgi), `SPIC` (MXIK), `PackageCode`, `Price` (qator summasi, tiyin), `Amount` (miqdor mingdan birlarda: 1000 = 1
  dona, 1500 = 1.5 kg), `VAT` (tiyin), `VATPercent`, `CommissionInfo {TIN}` (yakka tadbirkorda `{PINFL}`), kerak
  bo'lsa `GoodPrice`, `Units`. Yetkazish — do'konning `delivery` xizmati MXIK'i bilan alohida qator.
- So'ng `GET .../ofd_data/{service_id}/{payment_id}` dan `qrCodeURL` olinadi; havoladagi `t`, `r`, `c`, `s` —
  terminal, chek raqami, sana, fiskal belgi. Click uzilishi va chek hali tayyor bo'lmasa qayta urinish (60 s, 5, 15,
  30 daqiqa, 1, 2, 4 soat; jami 8 marta; `error_code ≠ 0` ham qayta uriniladi), mahsulotlar qayta yuborilmaydi.
  Click so'rovni rad etsa (HTTP 4xx) yoki urinishlar tugasa — `failed`.
- Kirish sarlavhasi: `Auth: merchant_user_id:sha1(timestamp + secret_key):timestamp`. Platforma kassasi uchun
  `CLICK_MERCHANT_USER_ID` (yoki superadmin'dagi Click provayderi `credentials.merchant_user_id`), do'konning o'z
  hisobi uchun `payment_settings.click.merchant_user_id`.

**Chek chiqmasa to'lov to'xtamaydi.** Fiskal rejim yoqilgan, lekin chek tuzib bo'lmasa (taomda MXIK yoki qadoq kodi
yo'q, do'kon STIRi yo'q, Click kalitlari yo'q, platforma Payme kassasi) — to'lov odatdagidek o'tadi (provayder hujjati
bo'yicha `detail`/`items` shunchaki yuborilmaydi), serverda `Online fiscal receipt not sent` ogohlantirishi (buyurtma,
do'kon, muammo kodlari, taom nomlari) yoziladi va to'lovda belgi qoladi. Belgi `GET /owner/payments` qatorida:

```json
"fiscal": {"status": "blocked", "problems": ["mxik_missing"]}
```

`status`: `blocked` (ega tuzatishi kerak), `pending` (Click'ga yuborildi, chek kutilmoqda), `failed` (provayder yoki
OFD rad etdi, urinishlar tugadi), `recorded` (chek `fiscal_receipts` da); fiskal rejim o'chiq yoki naqd to'lovda
`null`. Filtr: `GET /owner/payments?fiscal_status=blocked|pending|failed|recorded` (`finance.view`). Muammo kodlari:
`mxik_missing`, `package_code_missing`, `store_tin_missing`, `charge_mxik_missing` (xizmat haqi yoki joy narxi),
`delivery_mxik_missing`, `items_missing`, `sum_mismatch`, `fiscal_unavailable`, `payme_platform_cashbox`,
`payme_ofd_rejected`, `click_credentials_missing`, `click_submit_failed`, `click_qr_missing`, Paylov'da
`paylov_credentials_missing`, `paylov_vat_not_whole` va `paylov_<Paylov xato kodi>` (masalan
`paylov_ofd_commitent_or_subcommission_not_active`, `paylov_invalid_amount`). Qaytarish cheki holati Paylov'da alohida:
`refund_status` (`recorded` | `failed`), `refund_problems`. Xom provayder ma'lumoti hech qachon qaytarilmaydi.

**Paylov** (wave P; [fiscalization/register](https://developer.paylov.uz/subscribe/ofd/register),
[status](https://developer.paylov.uz/subscribe/ofd/get-receipt), [refund](https://developer.paylov.uz/subscribe/ofd/refund-receipt)):
- To'lov **tasdiqlangandan keyin** (getTransactions `payed`, perform'ning o'zi emas) navbatga `RegisterPaylovFiscalReceipt`:
  `POST BASE_URL/merchant/fiscalization/register/ {transactionId, items[]}`, `items[]`: `title`, `price` (birlik narxi,
  tiyin), `discount`, `count`, `code` (MXIK), `vat_percent` (butun son), `package_code`, `tin` (9 raqam) yoki `pinfl` (14
  raqam, ikkalasi emas). Payme `detail` qoidasi bilan: `Σ(price × count − discount)` = tranzaksiya summasi, butun bo'lmagan
  miqdor `count: 1`. Paylov'da `shipping` yo'q: yetkazish — `delivery` MXIK'i bilan alohida qator (Click kabi).
  Javob `ofd {receiptUrl, terminalId, receiptId, fiscalSign}` `fiscal_receipts` ga yoziladi. `ofd_check_already_generated`
  bo'lsa chek `fiscalization/status?refunded=false&transactionId=` dan o'qiladi. Uzilish va o'tkinchi xatolar qayta
  uriniladi (Click jadvali bilan), qolgan rad javoblari — `failed`.
- To'liq qaytarishda (`payment/cancel` chekni ham bekor qiladi) qaytarish cheki avval
  `fiscalization/status?refunded=true` dan o'qiladi, bo'lmasa `POST fiscalization/refund {receiptId}` bilan so'raladi;
  sotuv chekiga bog'lanib yoziladi.

Testlar: `tests/Feature/OnlineFiscal/*` — hujjatdagi so'rov va javob namunalari, summalar va yaxlitlash, SetFiscalData
idempotentligi va auth, Click ishining muvaffaqiyati, xatosi va qayta urinishi, MXIK va STIR yo'qligi, haqiqiy fiskal
yadro bilan to'liq sikl.

## Mijozga chek va sotuvchi ma'lumoti (wave P)

Iste'molchilar qonuni 28-1-modda (sotuvchi nomi, manzili, shikoyat tartibi shartnomadan oldin), O'RQ-792 23-modda va VM
943 1a-ilova 8-band (elektron chek havolasi xaridorga, "shaxsiy kabinet"ga). Tadqiqot:
`docs/research/reports/Mijozga chek va sotuvchi ma'lumoti.md`. PDF va e-pochta bu bosqichda yo'q.

**Sotuvchi (`seller`).** Faqat shu maydonlar: `{legal_name, tin, legal_address, phone, complaint_contact}`
(`App\Domain\Receipts\SellerDetails`). `legal_name` RIZQIM kiritadi (ariza tekshiruvi), `tin` — `stores.tin`, bo'lmasa
`tax_number` (faqat 9 raqamli STIR; 14 raqamli JShShIR — YaTT shaxsiy raqami — hech qachon chiqmaydi, `null`),
`legal_address` va `complaint_contact` — ega kiritadi, `phone` — do'kon telefoni, bo'lmasa filialniki. Bo'sh maydon `null`, Mini App uni ko'rsatmaydi.
- `GET /catalog?store_id=` (mijoz menyusi): `store.seller`. Xom ustunlar (`legal_name`, `tax_number`, `legal_address`,
  `complaint_contact`, `bank_account`) do'kon JSON'ida yo'q (`Store::INTERNAL_ATTRIBUTES`).
- `orders.seller_snapshot` (jsonb): buyurtma berilganda (`CreateOrderAction`) sotuvchi nusxasi. Tarixda o'sha paytdagi
  sotuvchi ko'rinadi; nusxasi yo'q eski buyurtmada do'konning hozirgi ma'lumoti. Ustun JSON'da yashirin.
- `GET/POST /owner/settings` (ega): `legal_name` (faqat o'qiladi), `legal_address` (≤ 500), `complaint_contact` (≤ 255).
  Yuborilmagan maydon saqlanadi, bo'sh — tozalanadi. O'zgarish jurnalga `store.seller_details_updated` (telefon
  niqoblanadi). Hamkor panelida: Sozlamalar → Do'kon → "Sotuvchi ma'lumotlari".

**Qaytarish shartlari (Q1 to'lqini, O'RQ-1173 16-modda).** Do'kon sahifasidagi `store.seller` da yana ikki maydon bor
(`SellerDetails::forStorePage`; buyurtma nusxasi `seller_snapshot` ga kirmaydi):
- `return_policy` (string): do'konning o'z matni (`stores.return_policy`), bo'sh bo'lsa platformaning namunaviy matni
  (`config('marketplace.default_return_policy')`; yurist tasdig'ini kutmoqda);
- `return_policy_is_default` (bool): namunaviy matn ko'rsatilayotgani.

`GET /owner/settings`: `return_policy` (do'kon matni yoki `null`) va `default_return_policy` (namunaviy matn).
`POST /owner/settings`: `return_policy` (≤ 2000 belgi; yuborilmasa saqlanadi, bo'sh — tozalanadi). Faqat ega (boshqalarga
403); o'zgarish jurnalga `store.seller_details_updated`.

**Sharhlar saqlanadi (Q1 to'lqini, O'RQ-1173 13-modda).** Sharh (`store_ratings`) hech qachon tahrirlanmaydi va
o'chirilmaydi:
- muallif hisobi o'chsa, sharh qoladi (`user_id` → `null`); `store.ratings[].user` = `{id: null, name: "O'chirilgan foydalanuvchi"}`;
- do'kon faqat soft-delete qilinadi; sharhi bor do'kon qatorini bazadan o'chirishni baza rad etadi (`ON DELETE RESTRICT`);
- qonuniy asosda admin sharhni yashiradi (quyida "Sharhlarni moderatsiya qilish"): yashirilgan sharh `store.ratings` da,
  `stores.rating` va `review_count` da hisobga olinmaydi. Do'kon egasida bunday endpoint yo'q.

**Ovqatxona qaytaradigan pul (`refund`, egasining 4-qarori).** `GET /orders` mijozning o'z buyurtmalarida `refund`:
`{refund_by: "store_own_account", returned: bool}` — buyurtma puli ovqatxonaning o'z to'lov hisobiga tushgan va uni
qaytarish yozilgan (bekor qilingan to'langan buyurtma, tasdiqlangan qaytarish so'rovi, ovqatxona kabinetidagi qaytarish);
`returned` — to'lov provayderda qaytgan (`refunded`/`cancelled`) yoki RIZQIM xodimi «Restoran pulni qaytardi» deb
belgilagan bo'lsa (`POST /admin/orders/{uuid}/store-own-refund/returned`) `true`. Naqd buyurtmada `refund_by: "store_cash"`
(pulni restoran naqd qaytaradi). Boshqa hollarda `null`. `returned: false`
bo'lsa Mini App «Pulni restoran o'z hisobidan qaytaradi» yoki «Pulni restoran naqd qaytaradi» deb yozadi; Telegram xabari va ilova push'i ham «qaytarildi»
demaydi.

**Bekor qilingan to'langan buyurtma va qisman qaytarish.** Onlayn yoki keshbek bilan to'langan buyurtma `canceled` yoki
`rejected` bo'lsa, mijozga Telegram, push va «Buyurtmalarim»da puli haqida ham aytiladi (`CustomerRefundWords`):
«To'lovingiz qaytariladi», keshbekda «Pul keshbek balansingizga qaytarildi», ovqatxona hisobidagi pulda «Pulni ovqatxona
o'z hisobidan qaytaradi». Muddat va'da qilinmaydi; «qaytarildi» faqat pul qaytgach aytiladi. Naqd va to'lanmagan buyurtmada pul
haqida gap yo'q. Qaytarish so'rovi **qisman** (yoki yetkazilmagan buyurtma bo'yicha) tasdiqlansa, mijozga summasi bilan bitta
xabar boradi (`RefundNotices`: kim, qancha va qanday qaytaradi; lentada `refund_promised`, keshbek balansiga qaytgan qismda `refund_to_balance`; butun qaytarish ham lentada bitta qator qoldiradi), `GET /orders` esa `refund_amount: string|null` — shunday tasdiqlangan
summalar jami — qaytaradi. Yetkazilgan buyurtmaning to'liq qaytarilishi `refunded` holatining o'zi, `refund_amount` unda `null`.
`refund_due` (hali yo'lda) va `refund_returned` (mijozga qaytgan: provayder, keshbek balansi, ovqatxona yoki RIZQIM belgisi) —
qaytarish hal qilingan har bir buyurtmada, aks holda `null`: Mini App «qaytarildi»ni faqat `refund_due` 0 bo'lib, `refund_returned` bor bo'lganda aytadi.

**Buyurtma cheklari (`receipts`).** `GET /orders` (barcha scope'lar) mijozning **o'z** buyurtmalarida `seller` va
`receipts` qaytaradi (`App\Domain\Receipts\CustomerOrderReceipts`), faqat `customer` roli uchun; xodim ro'yxatlarida
(kassir, ofitsiant, oshpaz, hostes o'zi urgan kassa buyurtmalari ham) ular yo'q.

```json
"receipts": [
  {"uuid": "…", "type": "sale", "status": "ready", "provider": "payme", "url": "https://ofd.soliq.uz/epi?t=…", "issued_at": "2026-11-24T12:00:00+05:00"},
  {"uuid": null, "type": "refund", "status": "unavailable", "provider": "paylov", "url": null, "issued_at": null}
]
```

- Manba: `fiscal_receipts` — `subject_type = order` (Payme, Click, Paylov), buyurtma hisoblari (`order_bill`, kassa) va
  ularning `pos_refund` qaytarishlari (`original_receipt_id` orqali). Faqat `sale` va `refund`, `non_fiscal = false`,
  faqat buyurtma do'konining cheklari. Chek hali yozilmagan onlayn to'lov `payload.fiscal` holatidan (`pending` → `pending`,
  `blocked`/`failed` → `unavailable`; Paylov `refund_status`, Payme rad etilgan `cancel_data`).
- `status`: `ready` (`url` bor), `pending` ("Chek tayyorlanmoqda"), `unavailable` ("Chekni restorandan so'rang").
  Ichki sabab, muammo kodi, provayder javobi hech qachon chiqmaydi.
- `url` faqat `https` va `qr_payments.uzqr.receipt_hosts` (`UZQR_RECEIPT_HOSTS`, standart `ofd.soliq.uz`) xostida, login,
  port va bo'sh joysiz (`SendUzQrReceiptLink::allowedLink`). Boshqa havola tashlab yuboriladi, chek `unavailable`.
- So'rovlar soni buyurtmalar soniga bog'liq emas (do'konlar, cheklar, kassa qaytarishlari, to'lovlar: bittadan; scope'siz
  uzun ro'yxatda har 1 000 buyurtmaga bittadan).
- Mini App havolani o'zi ham faqat `ofd.soliq.uz` xostida ochadi (xost unda qattiq yozilgan): server ro'yxatiga yangi
  xost qo'shilsa, Mini App yangilanmaguncha bunday chekni tugma emas, "Chekni restorandan so'rang" deb ko'rsatadi
  (xavfsiz tomonga).

**Telegram xabari.** Sotuv yoki qaytarish cheki `issued` bo'lganda (`FiscalReceipt` saqlanishi,
`CustomerReceiptsServiceProvider`) commit'dan keyin `SendCustomerReceiptNotice` navbatga qo'yiladi. Navbatga qo'yish
xatosi (Redis ishlamayapti) faqat `report()` qilinadi va chaqiruvchiga (masalan Payme SetFiscalData) hech qachon
chiqmaydi; bunda `customer_notified_at` belgilanmaydi, xabar yo'qoladi, chek Mini App tarixida baribir ko'rinadi:
- sotuv chekida `orders.fiscalized_by` bo'sh bo'lsa to'ldiriladi: `payment_provider` (Payme/Click/Paylov) yoki
  `venue_pos` (kassa); bu yozuv eng yaxshi urinish (xabar ishi yo'qolsa yoki yiqilsa bo'sh qoladi);
- buyurtma mijoziga (faqat `telegram`/`mobile` kanal; POS buyurtmasining `user_id` — kassir) bitta xabar: "Buyurtma
  #… fiskal cheki tayyor" yoki "qaytarish cheki", "🧾 Chekni ochish" URL tugmasi va Mini App tugmasi. Telegram'i yo'q,
  bloklangan yoki "Buyurtma holati" Telegram xabarini o'chirgan mijozga yuborilmaydi; havola ruxsat etilgan xostda
  bo'lmasa ham yuborilmaydi.
- Ikki marta yuborilmaydi: `fiscal_receipts.customer_notified_at` xabar navbatga qo'yilishidan oldin atomik band
  qilinadi (takroriy SetFiscalData, qayta ishlangan ish, qayta saqlash).

Testlar: `tests/Feature/CustomerReceipts/*`. Mini App: `src/lib/receipts.test.ts`, `Orders.receipts.test.tsx`,
`StoreDetail.seller.test.tsx`, `Cart.seller.test.tsx`, `e2e/customer-receipts.spec.ts`. Hamkor paneli:
`SettingsView.seller.test.tsx`, `e2e/settings.spec.ts`.

## Bron, avans va nasiya (P3-17)

Kassa va web panel uchun bron daftari, oldindan buyurtma, avans (bo'nak) va nasiya hisoblari (tadqiqot hisoboti
R14–R18, POS_SPEC 2.9–2.10). Hammasi `/api/v1/pos/*` ostida: terminaldagi xodim PIN sessiyasi yoki oddiy xodim kirishi
(web panel ham shu endpointlardan foydalanadi). Do'kon va filial bo'yicha ajratilgan: boshqa do'kon yoki o'zi
ishlamaydigan filial yozuvi — 404; filialga biriktirilgan xodim va terminal sessiyasi faqat o'z (terminal) filialida
ishlaydi; terminali bekor qilingan sessiya hech narsa qila olmaydi. Pul — `"12000.00"` satr, vaqt — UTC ISO 8601
(so'rovda zonasiz vaqt do'kon vaqt mintaqasida o'qiladi), id'lar 18 xonagacha. Xatolar standart shaklda,
`data.reason` — barqaror kod.

### Bron (`bookings.manage`: ega, menejer, kassir)

| Endpoint | Vazifasi |
|---|---|
| `GET /pos/bookings/calendar?branch_id&from&to&include_canceled` | filial xonalari (zal tartibida), har birida o'sha kunlardagi bronlar; xonasiz bronlar `unassigned` da; ko'pi bilan 31 kun |
| `GET /pos/bookings?branch_id&from&to&status` | kunlar bo'yicha ro'yxat |
| `GET /pos/bookings?phone=901234567` | telefon bo'yicha qidiruv (kamida 4 raqam, istalgan ko'rinishda): mijoz yoki guruh tarixi, yangisi birinchi |
| `POST /pos/bookings` | yaratish: `dining_table_id`, banket uchun `extra_table_ids` (birlashtirilgan xonalar), `starts_at`, `ends_at` (yo'q bo'lsa filial sloti, standart 5 soat), `guests_planned`, `event_type` (`gap`, `ziyofat`, `tugilgan_kun`, `nahor_oshi`, `korporativ`, `other`), `contact_name`, `contact_phone` (+998XXXXXXXXX ga keltiriladi), `source` (`phone`, `telegram`, `instagram`, `walk_in`, `other`), `min_spend`, `note`, `confirm` |
| `GET /pos/bookings/{uuid}` | bron, oldindan buyurtma qatorlari (`items`) va avanslar (`payments`) bilan |
| `PATCH /pos/bookings/{uuid}` | faqat yuborilgan maydonlar; vaqt yoki xona o'zgarsa to'qnashuv qayta tekshiriladi |
| `POST /pos/bookings/{uuid}/confirm`, `/cancel` (`reason` majburiy), `/no-show` | holatni o'zgartirish |
| `POST /pos/bookings/{uuid}/arrive` | "Keldi": buyurtma ochiladi (`guests`, boshqa xonaga — `dining_table_id`). Xonada ochiq buyurtma bo'lsa 422 `table_occupied`, zona yoki joy yopiq bo'lsa 422 `table_inactive`: bron o'zgarmaydi |
| `GET /pos/bookings/{uuid}/confirmation` | P3-38: mehmonga boradigan tasdiq matni (`text`, `lines`, `room_fee`, `channels`) — "Bron tasdig'i" bo'limi |
| `POST /pos/bookings/{uuid}/confirmation/send` | P3-38: tasdiqni yuborish (`channel`: `auto`, `telegram`, `sms`; `Idempotency-Key`) |
| `POST/PATCH/DELETE /pos/bookings/{uuid}/items[/{id}]` | oldindan buyurtma: `product_variant_id` yoki P3-26 `product_variant_uuid` (POS buyurtma qatorlaridagi kabi uuid; javobda ikkalasi ham), `quantity` (kg qadam bilan), `modifiers` `[{modifier_id, quantity}]`, `note`, `due_at` (tayyor bo'lish vaqti; standart — bron boshlanishi) |
| `POST /pos/bookings/{uuid}/deposits` | avans olish (`amount` butun so'mda; `Idempotency-Key` majburiy, doira `pos.bookings.deposit`) |
| `POST /pos/bookings/{uuid}/deposits/{payment}/refund` | avansni qaytarish (`reason`, kerak bo'lsa `approval_token`, `cash_short_ok?`). `cash_short_ok: false` yuborilsa va ochiq smenaning kassa hisobida naqd qaytariladigan avansdan kam bo'lsa — 409 `not_enough_cash` (`expected_cash`), hech narsa yozilmaydi; `true` bilan qayta yuborilsa qaytariladi (audit `cash_short`, `expected_cash`); maydonsiz (eski kassa, panel) so'ralmaydi |
| `POST /pos/bookings/{uuid}/deposits/{payment}/retain` | avansni ushlab qolish (`reason`, kerak bo'lsa `approval_token`) |

**Holatlar.** `requested` (so'rov) → `confirmed` → `arrived` (buyurtma ochiq) → `completed` (buyurtma yopildi yoki
bekor qilindi — avtomatik); `requested`/`confirmed` → `canceled`; `confirmed` → `no_show` (faqat bron boshlanish
vaqtidan keyin); kelib qolgan mehmon uchun `requested` → `arrived` ham mumkin. Avans olinganda `requested` bron
`confirmed` bo'ladi (hisobotdagi "avans olindi" — `confirmed` + `deposit_available > 0`). Noto'g'ri o'tish — 422
`invalid_transition`. O'zgartiruvchi so'rovlarda ixtiyoriy `version`: boshqa qurilma o'zgartirib ulgurgan bo'lsa 409
`stale_version`.

**To'qnashuv.** Bir xona bir vaqtda ikki marta band qilinmaydi: `requested`, `confirmed`, `arrived` bronlar o'z
xonalarini (banketda — birlashtirilgan hamma xonani) `[starts_at, ends_at)` oralig'ida band qiladi. 18:00 da tugagan
va 18:00 da boshlangan bronlar to'qnashmaydi. To'qnashuvda 409 `booking_conflict`, `data.conflicts` — band qilgan
bronlar (`uuid`, `status`, vaqtlar, `table_ids`). Bekor qilingan yoki "kelmadi" bron xonani bo'shatadi. Tekshiruv va
yozish filial qatori qulfi ostida: ikki kassir bir xonani bir vaqtda band qila olmaydi. Standart slot
`POS_BOOKING_SLOT_MINUTES` (300) yoki filialning `pos_settings.booking_slot_minutes`.

**"Keldi".** `PosOrderOpener` (P3-12) orqali `pos_hall` buyurtma ochiladi: xona, mehmonlar soni, `orders.booking_id`;
oldindan buyurtma qatorlari "ushlab turish" holatida, har biri o'z `due_at` vaqti bilan (oshxona ularni vaqtida
ko'radi). Bronning avanslari shu buyurtmaga bog'lanadi va yopishda ayiriladi (`AdvanceLedger`, P3-18). Ikkinchi marta —
409 `booking_already_arrived`, `data.order_uuid`. Javob: `{booking, order: {uuid, status}}`.

**Avans (bo'nak).** `amount`, `tender` (`cash`, `card`, `qr`; P2P yo'q), `card_type`, `transaction_id`,
`approval_token`. Avans — to'lov: `pos.take_payment` kerak, bo'lmasa menejerning shu ruxsat uchun bir martalik
`approval_token` i (`POST /pos/approvals`; masalan hostes ekrani), aks holda 403 `approval_required`. **Naqd** avans
kassaga tushadi: faqat bron filialida smenasi ochiq terminalda olinadi (smenaning X/Z `deposits.taken.cash` va kutilgan
naqdida), aks holda (smenasiz terminal, web panel yoki oddiy kirish) 409 `deposit_needs_shift` — "Bo'nakni kassada
oling"; karta va QR avans smenasiz ham yoziladi. Avans
yozilgach **bo'nak (ADVANCE) cheki** chiqariladi: bitta "avans" qatori (do'konning `deposit` xizmati MXIK'i, standart
10202002004000001), to'lov shakli avans usuli bo'yicha. Javobda `payment.fiscal_receipt_uuid` va `fiscal_status`.
Takroriy so'rov (bir xil `Idempotency-Key`) o'sha avansni qaytaradi, ikkinchi chek chiqmaydi. Fiskal sozlama xatosi
(masalan avans uchun MXIK yo'q) avansni yozmasdan 422 `mxik_missing` beradi; provayder xatosida avans saqlanadi,
`fiscal_status: "error"`. Bo'nak cheki soliq hisobotiga tushmaydi: kechqurun yopishda **to'liq** summaga sotuv cheki
chiqadi, avans undagi oldindan to'lov qismi bo'ladi (P3-18).

**Qaytarish va ushlab qolish.** Avansning ishlatilmagan qoldig'i bilan, sabab majburiy, menejer tasdig'i bilan:
qaytarish — `pos.refund`, ushlab qolish — `orders.cancel`. Shu huquqi bor xodim (menejer, ega) o'zi tasdiqlaydi;
kassir menejerning bir martalik `approval_token` ini yuboradi (`POST /pos/approvals`, P3-18). Tasdiqsiz — 403
`approval_required`, yaroqsiz token — 403 `approval_invalid`. Qaytarish mehmonlar o'tirgan paytda (`arrived`) mumkin
emas; ushlab qolish faqat `canceled`, `no_show` yoki `completed` (hisobdan ortgan qoldiq) bronda. Egaga xabar
boradi (`pos_alerts`, egasining xabar sozlamalari bo'yicha), harakatlar jurnaliga yoziladi.

**Qaytarish qaysi kassadan (P3 integratsiya tuzatishi).** Terminalda qaytarilsa, avansda terminal va undagi ochiq
smena yoziladi (`booking_payments.refunded_device_id`, `refunded_shift_id`): shu smenaning X/Z hisobotida
`deposits.refunded` ko'rinadi, **naqd** avans esa shu kassadan chiqqan hisoblanadi — `cash.deposit_refunds` va
kutilgan naqddan ayiriladi. Web paneldan (terminalsiz) yoki smenasi ochiq bo'lmagan terminalda qaytarilgan avans
hech qaysi smenaga tushmaydi (pul boshqa joydan berilgan). Avans pulining yagona yozuvi — `booking_payments`:
`cash_movements` ga nusxa olinmaydi, shuning uchun ikki marta hisoblanmaydi.

> **Tekshirilmagan fiskal qoidalar (buxgalter bilan tasdiqlash kerak, tadqiqot T3).** Qaytarishda standart bo'yicha
> chek **chiqmaydi** (buxgalter.uz tavsiyasi: ariza, qaytarish dalolatnomasi, asl bo'nak cheki); do'kon
> `fiscal_settings.deposit_refund_receipt: true` bilan asl bo'nak chekiga bog'langan qaytarish (REFUND) chekini
> yoqishi mumkin. Ushlab qolingan avansga standart bo'yicha **sotuv (SALE) cheki** chiqadi: "bron xizmati" qatori
> (`booking_fee`, standart MXIK 10202002003000002), to'lov — oldindan to'langan (avans hisobidan); do'kon
> `fiscal_settings.retained_deposit_receipt: false` bilan o'chira oladi. Ikkalasining standarti:
> `POS_DEPOSIT_REFUND_RECEIPT`, `POS_RETAINED_DEPOSIT_RECEIPT` (`config/pos_bookings.php`).

### Bron tasdig'i (P3-38)

Kassa yoki web panelda yozilgan bron haqida mehmonga **bitta matn** boradi: Telegram, SMS yoki kassir nusxalab o'zi
yuboradi (yoki chekdek chop etadi). Web panel bronlarni shu `/pos/*` endpointlari orqali (ega yoki menejer kirishi
bilan) o'qiydi, shuning uchun alohida `/owner/...` nusxasi yo'q. Ruxsat — bronni o'qish bilan bir xil
(`bookings.manage`), terminal PIN sessiyasi ham; boshqa do'kon yoki filial broni — 404.

```
Bron tasdiqlandi ✅
Bahor choyxonasi, Chilonzor 9-kvartal
📅 Shanba, 31-oktabr, 19:00–23:00
🚪 Xona: "Katta xona" (20 kishilik) · 12 kishi
💵 Xona puli: 300 000 so'm (dam olish kuni narxi)
💵 Minimal summa: 1 500 000 so'm
💵 Xizmat haqi: 10%
💵 Joy narxi: 5 000 so'm kishi boshiga (jami 60 000 so'm)
🍽 Oldindan buyurtma: Osh 3 kg, Qozon kabob 2 kg
💳 Bo'nak olindi: 500 000 so'm
ℹ️ Bekor qilish: 24 soat oldin ayting.
📞 +998712000000 · Bron raqami: 3F9A2C
```

**`GET /pos/bookings/{uuid}/confirmation`** → `{text, lines, room_fee, channels}`:
- `text` — tayyor xabar (Telegram'ga shu ketadi). Sarlavha holatga qarab: `confirmed`/`arrived`/`completed` — "Bron
  tasdiqlandi ✅", `requested` — "Bron qabul qilindi 📝", bekor qilingan/kelmagan — "Bron bekor qilindi ❌".
- `lines` — `[{kind, label, value}]`, tartibi matndagidek. `kind`: `header`, `place`, `time`, `room`, `room_fee`,
  `min_spend`, `service_charge`, `place_fee`, `pre_order`, `deposit`, `cancel_policy`, `contact`. `label` bo'sh
  bo'lishi mumkin (`header`, `place`, `time`, `cancel_policy`, `contact`); matndagi qator — `label: value` (yoki faqat
  `value`) va oldida belgi (emoji). Chop etishda belgilarsiz `lines` dan foydalaning. Bir nechta xonali banketda
  `room` qatorining `label` i "Xonalar".
- `room_fee` — `{amount: "300000.00", day_type: "weekday"|"weekend"|"holiday", tariff_id}` yoki `null` (xona hali
  belgilanmagan yoki tarif yo'q). Tarif narxi 0 bo'lsa obyekt bor, matnda qator yo'q.
- `channels` — `{telegram, sms}`: "Yuborish" hozir qaysi yo'l bilan keta oladi.

**Summalar buyurtma hisobining o'z qoidalari bilan** (`PosChargesCalculator`, "Xona puli, minimal summa va xizmat
haqi" bo'limi):
- **Xona puli** — bronning asosiy xonasi tarifi (`RoomTariffResolver`: xonaning o'zi → zal ichidagi turi → filialdagi
  turi) bron boshlanadigan **biznes kun**ning turi bo'yicha (`BusinessCalendar`: filial bayramlari
  `pos_settings.holidays`, dam olish kunlari; kun boshlanishi 05:00 — shanba 01:00 dagi bron jumaniki). Bayramga o'z
  tarifi bo'lmasa dam olish, u ham bo'lmasa hafta ichi narxi; `day_type` va qavsdagi so'z — **kunning** turi.
  Xona belgilanmagan bo'lsa: "Xona: keyin belgilanadi", xona puli qatori va `room_fee` yo'q.
- **Minimal summa** — bronning o'z `min_spend` i (mehmon bilan kelishilgan), bo'lmasa xonaniki
  (`dining_tables.min_spend`; `per_person` — "kishi boshiga (jami …)", `guests_planned` ga ko'paytirilib). Buyurtma
  ham xuddi shu qoida bilan hisoblaydi ("Xona puli, minimal summa va xizmat haqi"): bronning summasi buyurtmaga tushadi.
- **Xizmat haqi** va **joy narxi** — xona zalining sozlamasi, bo'lmasa filial yoki do'konniki
  (`service_fee_settings`), faqat `pos_hall` kanaliga qo'llansa. Joy narxi `per_person` — "kishi boshiga (jami …)",
  `per_table` — summa. P6-22: filialda `service_charge_rules` moduli bo'lsa, qatorning qoidalari (`ServiceChargeRules`)
  bronning `guests_planned` mehmonli zal buyurtmasiga qo'llanadi — buyurtma hisobi bilan bir xil: zal turi foizi, katta
  guruh foizi ("Xizmat haqi: 20% (8 va undan ko'p mehmon)"), kuver joy narxi o'rniga ("Kuver: 10 000 so'm kishi boshiga
  (jami …)"), stolovaya — 0% (qator yo'q).
- **Oldindan buyurtma** — bron qatorlari: "Nom (variant) 3 kg", "Somsa 10 dona".
- **Zaklad olindi** — bron avanslari yig'indisi, qaytarilganlari ayirilgan (`amount − refunded_amount`); 0 bo'lsa
  qator yo'q.
- **Bekor qilish qoidasi** — filialning `pos_settings.booking_confirmation.cancel_policy`.
- **Aloqa** — filial telefoni (yo'q bo'lsa do'konniki) va **bron raqami**: bron `uuid` ining oxirgi 6 belgisi, katta
  harflarda.

**`POST /pos/bookings/{uuid}/confirmation/send`** — tana `{channel?: "auto"|"telegram"|"sms"}` (standart `auto`),
`Idempotency-Key` sarlavhasi (bir xil kalit javobni qaytaradi, ikkinchi marta yubormaydi; har yangi yuborish — yangi
kalit). Javob `{channel: "telegram"|"sms", queued: true}`:
- `telegram` — `contact_phone` shu do'kon mijozi (`role: customer`, `store_id` shu do'kon yoki bo'sh; telefon
  tasdiqlangani birinchi) ning raqami, uning Telegram akkaunti bor, bot sozlangan va mijoz "Buyurtma holati" xabarlarini
  Telegram'da o'chirmagan. Xabar mijozning buyurtma xabarlari bilan bir yo'ldan ketadi (`TelegramMessenger`, navbat).
- `sms` — filial `booking_confirmation.sms: true` qilgan va telefon bor. SMS matni xuddi shu, faqat belgilarsiz
  (emoji SMS ni qimmatlashtiradi).
- `auto` — Telegram bo'lsa Telegram, bo'lmasa SMS (yoqilgan bo'lsa), aks holda **422 `no_channel`** ("matnni nusxalab
  o'zingiz yuboring"). Aniq `telegram` yoki `sms` so'ralib, u yo'l bo'lmasa ham 422 `no_channel`.
- Faqat `requested` yoki `confirmed` bron: boshqa holatda 422 `booking_not_editable`.
- Yuborish navbatga qo'yiladi (`SendBookingConfirmation`), bronda `confirmation_sent_at` va `confirmation_channel`
  yoziladi (bron `version` i o'zgarmaydi), jurnalga `booking.confirmation_sent` (`channel`, `auto`), `booking.changed`
  hodisasi. Qayta yuborish mumkin.

**O'zi yuborish.** Bron tasdiqlanganda — `POST .../confirm`, `confirm: true` bilan yaratilganda yoki birinchi avans
`requested` bronni tasdiqlaganda — filialda `auto_send: true` bo'lsa tasdiq `auto` yo'l bilan o'zi ketadi (jurnalda
`auto: true`). Yo'l yo'q yoki xato bo'lsa faqat logga yoziladi, bron baribir tasdiqlanadi. Keyin vaqt, xona yoki
mehmonlar soni o'zgarsa **qayta o'zi yuborilmaydi** — kassir qo'lda qayta yuboradi.

**Bron JSON** (ro'yxat, taqvim, bitta bron): `confirmation_sent_at` (UTC ISO 8601 yoki `null`) va
`confirmation_channel` (`telegram`, `sms` yoki `null`) — oxirgi yuborilgan tasdiq. Migratsiya
`2026_10_31_100000_add_confirmation_to_bookings_table`.

Testlar: `tests/Feature/PosBooking/PosBookingConfirmationTest.php`.

### Nasiya hisoblari

| Endpoint | Ruxsat | Vazifasi |
|---|---|---|
| `GET /pos/customer-accounts?q&debtors&per_page` | `customer_accounts.manage` yoki `pos.take_payment` | qidiruv (ism, guruh, telefon raqamlari), sahifalangan |
| `GET /pos/customer-accounts/debtors` | xuddi shu | qarzdorlar (eng katta qarz birinchi) va jami qarz |
| `GET /pos/customer-accounts/{uuid}` | xuddi shu | hisob va oxirgi 20 yozuv |
| `GET /pos/customer-accounts/{uuid}/statement?from&to` | xuddi shu | ko'chirma: boshlang'ich va yakuniy qarz, tur bo'yicha jami, yozuvlar |
| `POST /pos/customer-accounts/{uuid}/repayments` | xuddi shu | qarz to'lovi: `amount` (qarzdan ko'p emas), `tender`, `card_type`, `transaction_id`, `note`; `Idempotency-Key` majburiy |
| `POST /pos/customer-accounts` | `customer_accounts.manage` (ega, menejer); P3-26: kassir (`pos.take_payment`) menejerning bir martalik `approval_token` i bilan (tasdiqsiz — 403 `approval_required`) | ochish: `name`, `phone` (do'konda yagona), `group_name`, `credit_limit` (`null` — cheksiz, `0` — nasiya yo'q), `note`, `branch_id` |
| `PATCH /pos/customer-accounts/{uuid}` | xuddi shu (tasdiq bilan kassir ham) | o'zgartirish, `is_blocked` (yangi nasiya to'xtaydi, to'lov qabul qilinaveradi) |
| `POST /pos/customer-accounts/{uuid}/adjustments` | xuddi shu | tuzatish: `amount` (+ qarzga qo'shadi, − kechadi), `note` majburiy; qarz manfiy bo'lmaydi |
| `GET /pos/customer-accounts/{uuid}/reminder?branch_id` | `customer_accounts.manage` (ega, menejer; kassir — faqat ega "Ruxsatlar" sahifasida bergan bo'lsa) | U-1: qarz eslatmasi matni va uni hozir yuborish mumkinligi — "Nasiya eslatmasi" bo'limi |
| `POST /pos/customer-accounts/{uuid}/reminder` | xuddi shu | U-1: eslatmani mijozning Telegramiga yuborish; `Idempotency-Key` majburiy |

P3-26: avans va qarz to'lovi javobidagi `fiscal.receipt` — chop etish uchun to'liq chek ("Fiskal cheklar" bo'limi);
schyotlar ro'yxati (`GET /pos/orders/{uuid}/bills`) buyurtmasida `booking_uuid` va `deposit_available` — kassa bron
avansini shundan topadi. OpenAPI'da avans qaytarish/ushlab qolish (`reason`, `approval_token`) va tasdiqlash
(`version`) tanalari bor.

Hisob do'kon bo'yicha (`branch_id: null`) yoki bitta filialniki; filialga biriktirilgan menejer ochgan hisob uning
filialiniki. Filial xodimi va terminal sessiyasi do'kon hisoblarini va o'z filiali hisoblarini ko'radi.

Qarz faqat yozuvlar orqali o'zgaradi (`charge` +, `repayment` −, `adjustment` ±; har birida `balance_after`), hisob
qatori qulfi ostida. **Nasiyaga yopish** P3-18 dagi schyot to'lovi (`PosTender::ACCOUNT`, menejer tasdig'i bilan)
`CustomerAccountLedger::charge` ni chaqiradi: noma'lum, bloklangan, boshqa do'kon yoki (tasdiqlagan menejer uchun)
boshqa filial hisobi, limitdan oshish — rad etiladi; bitta schyot bitta marta yoziladi. Taom berilgan kuni **to'liq
sotuv cheki** chiqadi (P3-18), har bir qarz to'loviga esa **kredit (CREDIT) cheki** (QR va fiskal belgisiz; do'konning
`credit` xizmati qatori, to'lov shakli to'lov usuli bo'yicha). Egaga Telegram xabari: chegaradan
(`POS_CREDIT_ALERT_THRESHOLD`, standart 500 000 so'm) katta har bir yangi nasiya va har bir qarz to'lovi.

### Nasiya eslatmasi (U-1)

Ega yoki menejer qarzdor mijozga **qo'lda**, bittalab, Telegram orqali eslatma yuboradi ("Eslatma yuborish").
Avtomatik yuborish, SMS va muddat (due date) yo'q. `DebtReminderService`, navbat ishi `SendDebtReminder`.

**Kimga boradi.** Faqat `kind: customer` hisob, qarzi bor (`balance > 0`), telefoni bor va shu raqam botga kirgan
mijozniki bo'lsa (bron tasdig'i bilan bir xil qoida, `CustomerTelegramLookup`: shu do'konning yoki hali do'konsiz
mijozi, haqiqiy Telegram, bloklanmagan, `debt_reminders` turini o'chirmagan). Korxona hisobiga yuborilmaydi. Telegrami
topilmagan qarzdorga **hech narsa yuborilmaydi**: `text` nusxalanadi va ega o'zi yuboradi.

**Matn** (oddiy matn, Markdown yo'q): do'kon nomi, qarz (butun so'm), filial telefoni (bo'lmasa do'konniki; u ham
bo'lmasa shu gap tushib qoladi). **Mijozning ismi, telefoni va xaridlari matnda yo'q** — kassir raqamda adashsa ham
begona odam hech kimning ismini ko'rmaydi.

```
🧾 {Do'kon nomi}
Hurmatli mijoz, nasiya hisobingizda 12 500 so'm qarz bor.
To'lovni kassada qilishingiz mumkin. Savollar uchun: {filial telefoni}.
Rahmat!
```

**Sozlama.** `pos_settings.debt_reminders = {enabled: false, cooldown_days: 3}` filial bo'yicha, mavjud
`PUT /owner/branches/{id}/pos-settings` orqali (kalitma-kalit birlashadi, `cooldown_days` 1-30; o'zgarish
`settings.pos_settings_changed` bilan auditga yoziladi). **Standart holatda o'chiq.** Kassa uni bootstrap'dagi
`pos_settings` dan o'qiydi. Qaysi filial sozlamasi: hisobning o'z filiali; hisob do'kon bo'yicha bo'lsa — so'rovchi
ishlayotgan filial (filial menejeri, kassa); ega do'kon bo'yicha so'rasa — `branch_id`, berilmasa eslatma yoqilgan
birinchi filial.

**`GET .../reminder`** → `{text, channels: {telegram}, enabled, cooldown_days, can_send, reason, reason_text,
last_reminded_at, next_allowed_at}`. `text` — nusxa olish uchun (faqat korxona hisobi yoki qarzsiz hisobda `null`).
`reason` (`DebtReminderRefusal`) — hozir yuborishga nima to'sqinlik qilayotgani, `reason_text` — ekranga chiqadigan
gap. Mijoz eslatmani o'zi o'chirgan bo'lsa ham `no_telegram` qaytadi: do'konga sababi aytilmaydi.

**`POST .../reminder`** → `{channel: "telegram", last_reminded_at, next_allowed_at}`. Rad etish (`data.reason`):

| Kod | Holat | Sabab |
|---|---|---|
| `debt_reminders_disabled` | 403 | filialda yoqilmagan |
| `corporate_account`, `no_debt`, `no_phone` | 422 | korxona hisobi, qarz yo'q, telefon yo'q |
| `no_telegram` | 422 | bu raqam bilan botda mijoz yo'q yoki u eslatmalarni o'chirgan |
| `quiet_hours` | 422 | do'kon vaqti bilan 09:00-21:00 dan tashqari. So'rov **navbatga qo'yilmaydi**, keyinroq o'zi ketmaydi |
| `reminder_cooldown` | 422 | shu hisobga `cooldown_days` ichida yuborilgan; `data.next_allowed_at` |
| `reminder_daily_limit` | 422 | do'kon bir kalendar kunda (do'kon vaqti) 50 tadan ko'p yubora olmaydi |

Oraliq `customer_accounts.last_reminded_at` ustunida bitta shartli `UPDATE` bilan band qilinadi: bir vaqtdagi ikki
bosish bitta xabar yuboradi. Kunlik chegara audit yozuvlaridan, do'konning advisory lock'i ostida sanaladi. Audit:
`customer_account.reminder_sent` (kim, qaysi hisob, `channel`, `amount`; telefon, chat va matn yozilmaydi).
`last_reminded_at` hisob javoblarida ham bor. Xabar commit'dan keyin navbatga qo'yiladi, bir marta uriniladi, xato
faqat logga yoziladi.

**Mijozning o'z ixtiyori.** Yangi xabar turi `debt_reminders` (`NotificationType::DEBT_REMINDERS`, faqat mijozlar,
faqat Telegram, standart yoqiq) `GET/PUT /me/notification-preferences` da ko'rinadi. Har bir eslatma ostida
"🔕 Eslatmalarni o'chirish" tugmasi bor: bosgan odamning (shu Telegram akkauntining barcha mijoz yozuvlari uchun)
turini o'chiradi va "🔔 Eslatmalarni qayta yoqish" tugmasiga almashadi.

**To'lovga tegmaydi.** Nasiyaga yozish, qarz to'lovi, tuzatish va schyot to'lovi yo'llari o'zgarmagan va eslatmaga
qaramaydi; eslatma qarzni o'zgartirmaydi.

### Korxona hisobi va talon (P6-44)

Hisob turi (`kind`): `customer` (nasiya, yuqoridagidek) yoki `corporate` — korxona, uning xodimlari talon bilan ovqatlanadi.
Korxona hisobi — oddiy mijoz hisobi (`/pos/customer-accounts`, qarz, ko'chirma, qarz to'lovi kredit cheki bilan) va qo'shimcha
maydonlar: `company_name`, `inn` (STIR 9 yoki JShShIR 14 raqam; ro'yxatlarda `30*****67` ko'rinishida), `contact_name`,
`contact_phone`, `invoice_email`, `monthly_limit` (`null` — yo'q), `charge_approval` (korxona uchun standart `false`: kassir
tushlikni o'zi yozadi; nasiya — doim tasdiq bilan), `talon_mode` (`TalonMode`: `none` — korxona bo'yicha, xodim ixtiyoriy;
`daily_limit` — har to'lovda xodim, kunlik summa; `subscription` — abonement, kuniga ovqat soni), `members_count` (faol
xodimlar). Korxona qilish (`kind: corporate` POST/PATCH) `corporate_accounts` modulini so'raydi (403 `module_disabled`;
stolovaya profilida yoqiq; tarifda `customer_accounts` bilan); xodimi bor hisobni nasiyaga qaytarib bo'lmaydi (422
`account_has_members`). `GET /pos/customer-accounts?kind=corporate|customer`.

| Endpoint | Ruxsat | Vazifasi |
|---|---|---|
| `GET /pos/customer-accounts/{uuid}/members?q&active` | `customer_accounts.manage` | `{members[], active_count}` (faollar birinchi): `uuid, name, phone, code, daily_limit, meals_per_day, is_active, note`. Nasiya hisobi — 422 `account_not_corporate` |
| `POST /pos/customer-accounts/{uuid}/members` | xuddi shu + modul `corporate_accounts` | `name`, `phone` (do'kon xodimlari orasida yagona), `code` (talon: 4–32 lotin harf, raqam, `-`; bo'sh — 10 xonali tasodifiy raqam; do'konda yagona), `daily_limit` (biznes kunga summa), `meals_per_day` (1–20), `note`. Audit `customer_account.member_created` |
| `PATCH /pos/customer-accounts/{uuid}/members/{member}` | xuddi shu | faqat yuborilgani; `is_active: false` — talon to'xtaydi; `regenerate_code: true` — yangi kod (eski talon ishlamaydi). Audit `customer_account.member_updated` |
| `POST /pos/customer-accounts/{uuid}/members/bulk` | xuddi shu | `lines` — qatoriga "Ism;telefon" (uchinchi ustun — o'z kodi), `daily_limit`, `meals_per_day` hammasiga; 500 qatorgacha; hammasi yoki hech biri: xato qator bo'lsa 422 `bulk_invalid`, `data.lines[{line, reason, message}]` (`name_required`, `phone_invalid`, `phone_duplicate`, `phone_taken`, `code_invalid`, `code_duplicate`, `code_taken`). Audit `customer_account.members_imported` |
| `GET /pos/customer-accounts/members/lookup?code|phone` | `customer_accounts.manage` yoki `pos.take_payment` (modulsiz: modul o'chirilsa ham mavjud korxona hisobiga kassada yoziladi) | kassada: `{account{uuid, name, company_name, talon_mode, charge_approval, is_blocked, credit_limit, balance}, member{..., phone niqoblangan, code — `phone` bilan topilsa niqoblangan (`55******11`), `code` bilan — o'zi}, usage{business_date, member{amount, meals, daily_limit, daily_available, meals_per_day, meals_left}, month{amount, monthly_limit, available}, credit_available}}`. Boshqa do'kon yoki boshqa filial hisobi xodimi — 404 `member_not_found` |
| `GET /pos/customer-accounts/{uuid}/corporate-statement?month=YYYY-MM` | `reports.view` | oylik hisobot (standart — joriy oy): `{account, month, from, to, days[], rows[{member\|null, cells[{date, amount, meals}], amount, meals}], day_totals[], total, meals, repaid_total, monthly_limit, balance, branch_id, masked}` — xodim × biznes kun, qaytarilganlar ayirilgan (`meals` — to'liq qaytarilmagan buyurtmalar: bo'lingan buyurtmaning schyotlari bitta ovqat), xodimsiz yozuvlar `member: null` qatorida, `repaid_total` — oy ichida olingan qarz to'lovlari; `balance` manfiy — korxonaning ortiqcha to'lovi. `customer_accounts.manage` (shu hisob uchun) yo'q o'quvchiga talon kodlari (`48******42`), `inn` (`30*****67`) va `contact_phone` niqoblangan, `masked: true`. Filialga bog'langan o'quvchi do'kon bo'yicha (filialsiz) hisobni ham ochadi — faqat o'z filiali yozuvlari va to'lovlari bilan (`branch_id` — o'sha filial; `null` — hammasi), qarz (`balance`) — hisobning o'zi |
| `GET /pos/customer-accounts/{uuid}/corporate-statement/export?month` | `reports.view` | `.xlsx` (openspout): "Hisobot" (Xodim, Talon kodi, 1..31-kun, Jami, Ovqatlar; oxirgi qator Jami) va "Hisob-faktura" (korxona, STIR, mas'ul, e-pochta, oy, filial — faqat filial bo'yicha bo'lsa, yozilgan, ovqatlar, to'langan, oylik limit, hozirgi qarz yoki "Ortiqcha to'lov"); niqoblash va filial — JSON dagidek. Audit `customer_account.statement_exported` |

**Kassada yozish.** Mavjud `POST /pos/bills/{uuid}/payments` `account` tenderi: `account_uuid` va `member_code` (talon) yoki
`member_phone`. Qoidalar `CustomerAccountService::charge` da, hisob qatori qulfi ostida (ikki kassa bir xodimning oxirgi
ovqatini ololmaydi), schyot filialining **biznes kuni** bo'yicha (Asia/Tashkent, kun `business_day_starts_at` dan, standart
05:00: 04:59 dagi tushlik — kechagi kun): 422 `member_required` (talon rejimida xodim yo'q), `member_inactive`,
`member_daily_limit` (`data.daily_limit, used, available, business_date`), `member_meals_used`, `account_monthly_limit`
(kalendar oyi, biznes kunlar; `data.monthly_limit, used, available`), `account_credit_limit` (korxonaning `credit_limit` i),
`account_blocked`; 404 `member_not_found`. `charge_approval: false` — menejer tasdig'i so'ralmaydi (`approved_by` — kassir);
`true` — nasiyadek (403 `approval_required`). Yozuv `member_id` va `business_date` bilan; to'lov `payload` ga `member_code`.
Sotuv cheki schyotning to'liq summasiga, korxona qismi `credit` (nasiyadek). Kassadagi qaytarish (`POST /pos/refunds`)
xodimning o'sha kunini qaytaradi (yozuv o'sha `member_id` va `business_date` bilan); `meals_per_day` buyurtma bo'yicha
sanaladi (bitta buyurtmaning bo'lingan schyotlari — bitta ovqat; ovqat buyurtmaning hamma schyotlari to'liq qaytarilganda
qaytadi). Qaytarish hech qachon "qarz to'langan" deb rad etilmaydi: korxona (nasiya mijozi) hisob-fakturani to'lagan bo'lsa,
qoldiq manfiy bo'ladi — ortiqcha to'lov (hisobot va hisob kartasida "Ortiqcha to'lov"), keyingi yozuvlar undan ayiriladi;
menejer tuzatishi (`adjustments`) qarzni oshirishi har doim mumkin, kamaytirishi qarzni noldan pastga tushirmaydi. Korxona tushligi uchun egaga Telegram
xabari yuborilmaydi (oylik hisobot bor). **Internetsiz** korxona hisobiga yozib bo'lmaydi (limitlar serverda; `POST /pos/sync`
faqat naqd va karta) — kassa oddiy xabar beradi, naqd/karta qoladi. Talon — xodimning kodi (QR/beydj; `pos_core`
`layoutCorporateTalon`); u "ishlatilib" tugamaydi, limitlar serverda sanaladi; abonement = `meals_per_day` + oylik hisobotdagi
ovqatlar soni. Migratsiya `2026_11_19_300000` (`customer_accounts` ustunlari, `customer_account_members`,
`customer_account_entries.member_id, business_date`). Testlar: `tests/Feature/PosCorporate/*`.

### Real-time

`private-pos-branch.{branchId}` kanalida `booking.changed`: bron yaratildi, o'zgardi, holati yoki avansi o'zgardi.
Tanasi faqat id, holat va vaqtlar — ilova `GET /pos/bookings/{uuid}` ni qayta so'raydi:

```json
{"booking": {"uuid": "...", "status": "confirmed", "branch_id": 5, "version": 3, "starts_at": "...", "ends_at": "..."}}
```

Testlar: `tests/Feature/PosBooking/*` — to'qnashuv (birlashtirilgan xonalar, chegaraviy vaqtlar, bir vaqtdagi ikki
so'rov), holatlar, bo'nak cheki va idempotentlik, tasdiq bilan qaytarish va ushlab qolish, "Keldi" va ushlab turilgan
qatorlar, avans ofseti (bir vaqtdagi ikki schyot), nasiya limiti va kredit cheki, ruxsat va izolyatsiya.

## Fiskal cheklar (P3-11)

22.10.2026 dan ovqatlanish korxonasi faqat soliq tizimi bilan integratsiya qilingan buyurtma dasturidan foydalana oladi
(VM 393). Shuning uchun Rizqim'da har bir sotuv, qaytarish, bo'nak (avans) va kredit (nasiya to'lovi) cheki
`fiscal_receipts` jadvaliga yoziladi va provayderga (virtual kassa) yuboriladi. Provayder hali tanlanmagan: hozir
ikki drayver bor — `sandbox` (soxta, lekin haqiqiyga o'xshash javob) va `null` (fiskal emas). Ikkalasining cheki ham
`non_fiscal: true` — qog'ozda fiskal ma'lumot ham, u haqda so'z ham bo'lmaydi. Buni drayverning o'zi aytadi
(`FiscalGateway::hasLegalForce`); kassa sotuvdan oldin uni `GET /pos/bootstrap` dagi `receipt.fiscal` dan biladi.
Chiqarilgan chekning o'z belgisi ustun. Haqiqiy drayver P3-32 da qo'shiladi.

**Chek turlari** (VM 943, 1-ilova, 7-band): `sale` (sotuv), `refund` (qaytarish — asl sotuv yoki bo'nak chekiga
bog'lanadi), `advance` (bo'nak: bron avansi; bitta "avans" qatori, fiskal belgi va QR yo'q), `credit` (nasiya
to'lovi; bitta "qarz to'lovi" qatori, fiskal belgi va QR yo'q). Avansli bron: avval `advance` cheki, keyin **to'liq
summaga** `sale` cheki, avans qismi `prepayment: true` to'lov bo'lib ko'rsatiladi. Nasiya: xizmat kuni to'liq `sale`
cheki, nasiyaga qolgan qismi `credit: true` to'lov bo'lib ko'rsatiladi, har bir qarz to'loviga `credit` cheki.
`prepayment` va `credit` faqat sotuv chekida va bitta to'lovda bittasi (aks holda 422 `invalid_document`); nasiya
qismining shakli (`cash`) — provayder aniqlaguncha belgi (T4). **To'lov shakli** (`payment_form`): `cash`, `card`,
`qr` yoki bir nechta usulda olinsa `mixed` (avans va nasiya qismi hisobga olinmaydi). Chek javobidagi har to'lovda
`prepayment` va `credit` (oldin yozilgan cheklarda `credit: false`); sandbox javobida `prepaid` va `credit` summalari.

**Chek qatori:** nom (menyudagi nom va variant), MXIK (17 raqam), qadoq kodi, o'lchov birligi (variantning
`unit_label` i yoki "dona", "kg", "l"), miqdor, birlik narxi, summa (chegirmadan keyin), QQS stavkasi va summasi,
kerak bo'lsa komitent STIRi va markirovka kodi. QQS narx ichida: `QQS = summa × stavka / (100 + stavka)`, har qator
alohida tiyingacha yaxlitlanadi (chekning QQS jami — qatorlar yig'indisi). Stavka do'konning soliq rejimidan:
`vat` — 12% (taomning o'z `vat_rate` i bo'lsa — o'sha), `vat_simplified` — 6%, `turnover` (aylanma solig'i) — QQSsiz
(stavka `"0"`, qatorda `no_vat: true`). Rejim tanlanmagan bo'lsa — `vat`.

**"MXIK'siz sotilmaydi".** Fiskal rejim yoqilgan do'konda MXIK kodi yo'q taom yoki xizmatni POS buyurtmasiga qo'shib
bo'lmaydi, xizmatlar (xona puli, xizmat haqi...) ham sozlamada MXIK kodisiz chekka tushmaydi. Fiskal rejim **o'chiq**
do'konda MXIK talab qilinmaydi: chek qatori MXIK'siz (bo'sh) quriladi va chek `null` drayveri bilan `non_fiscal`
chiqadi — kodlari kiritilmagan menyu bilan ham to'lov, avans va qarz to'lovi qabul qilinadi (kiritilgan kod baribir
17 raqam bo'lishi kerak). Fiskal rejimdagi javob — 422:

```json
{"success": false, "message": "\"Osh\" uchun MXIK kodi kiritilmagan. Fiskal rejimda MXIK'siz taom yoki xizmat sotilmaydi: menyuda MXIK kodini kiriting.", "data": {"reason": "mxik_missing", "product_id": 12, "name": "Osh"}}
```

Boshqa sabablar (`data.reason`): `invalid_document` (qatorlar, to'lovlar va jami mos emas, chek turi qoidasi
buzilgan), `idempotency_conflict` (shu kalit bilan boshqa chek bor), `original_receipt_invalid` (qaytarishda asl chek
yo'q, ro'yxatdan o'tmagan yoki summa oshib ketdi), `unknown_charge`.

**Kutish va qayta yuborish.** Chek avval `pending` bo'lib yoziladi, keyin provayderga yuboriladi: tasdiqlansa
`issued`, provayder javob bermasa `pending` qoladi ("fiskal kutmoqda") va navbatdagi ish 30 s, 1, 2, 5, 10, 30 daqiqa,
keyin har soat qayta urinadi (`config/fiscal.php`, ko'pi bilan 12 marta); har daqiqada `fiscal:retry-pending`
yo'qolgan urinishlarni ham yig'ib oladi. Provayder rad etsa yoki urinishlar tugasa — `failed`; ega panelda "Qayta
yuborish" bosadi. Sotuv hech qachon yo'qolmaydi: chek qatori provayderdan oldin saqlanadi. Bitta `Idempotency` kaliti
(do'kon ichida) — bitta chek.

**Real-time:** `fiscal.receipt_updated` — chek `issued` yoki `failed` bo'lganda `private-pos-branch.{branchId}` (chekda
filial bo'lsa) va `private-store.{storeId}` kanallariga: `{"receipt": {"uuid", "type", "status", "store_id",
"branch_id", "subject_type", "subject_id"}}`. Ilova chekni API'dan qayta so'raydi.

### Endpointlar

Hammasi `auth:sanctum` + `staff.store` + ruxsat, do'kon va filial bo'yicha ajratilgan (boshqa do'konniki — 404,
filialga biriktirilgan xodim yoki terminal sessiyasi uchun boshqa filialniki — 403), xatolar o'zbekcha, pul — ikki
xonali satr.

| Endpoint | Ruxsat | Vazifasi |
|---|---|---|
| `GET /owner/fiscal/settings` | `settings.manage`, terminal sessiyasidan emas | STIR, soliq rejimi, fiskal sozlamalar (standart qiymatlar bilan), drayverlar va rejimlar ro'yxati |
| `PUT /owner/fiscal/settings` | `settings.manage`, terminal sessiyasidan emas | `tin` (9 raqam), `tax_regime` (`vat`, `vat_simplified`, `turnover`), `fiscal_settings` (qisman; yuborilmagani o'zgarmaydi) |
| `GET /owner/fiscal/readiness` | `menu.view` yoki `settings.manage` | MXIK'siz taomlar va xizmatlar ro'yxati, STIR bormi |
| `GET /owner/fiscal/receipts` | `finance.view` yoki `reports.view` | cheklar ro'yxati (yangisi birinchi, sahifalab): `status`, `type`, `payment_form`, `branch_id`, `subject_type` + `subject_id`, `from`/`to` (do'kon vaqti), `tender_changed` (to'lov turi keyin o'zgartirilganlari), `per_page` 1–100 |
| `GET /owner/fiscal/receipts/{uuid}` | `finance.view` yoki `reports.view` | bitta chek: qatorlar, to'lovlar, fiskal belgi, QR, xato, urinishlar |
| `POST /owner/fiscal/receipts/{uuid}/retry` | `settings.manage`, terminal sessiyasidan emas | `pending` yoki `failed` chekni darhol qayta yuborish (`issued` yoki Payme/Click cheki — 422 `already_issued`); «Rad etilgan yoki javobsiz chekdan chiqish yo'llari» yoqilganda `accept_regime_change?` |
| `GET /pos/fiscal-receipts/{uuid}` | `pos.take_payment` (chek filialida; terminal sessiyasi — terminal filiali) | P3-26: kassada chop etish uchun chek: `fiscal_sign`, `receipt_number`, `qr_url`, `terminal_id` (fiskal modul), `non_fiscal`, `issued_at`, `type`, `payment_form`, `total`, `vat_total`, `lines`, `payments`, `original_receipt_uuid`. Boshqa do'kon yoki filial cheki — 404 |
| `PATCH /owner/products/{id}/fiscal` | `menu.manage` | P3-26: faqat taomning fiskal maydonlari (pastda) |

**Chek kassaga (P3-26).** Schyot to'lovi, qaytarish, avans va qarz to'lovi javoblaridagi `fiscal` obyekti endi
`{status, receipt_uuid, error, receipt}`: `receipt` — chek yozilgan bo'lsa yuqoridagi `GET /pos/fiscal-receipts/{uuid}`
obyekti, aks holda `null`. Kassa fiskal belgi va QR'ni shundan chop etadi (avval faqat holat bor edi). Zaklad
va kredit cheklarida fiskal belgi va QR yo'q (`null`) — bu provayder qoidasi.

`fiscal_settings` (`stores.fiscal_settings`):

```json
{
  "enabled": true,
  "driver": "sandbox",
  "charges": {
    "room_fee": {"mxik": "10202002…", "package_code": null, "unit": "xizmat", "name": "Xona puli"},
    "deposit": {"name": "Bron zakladi"}
  },
  "sandbox": {"latency_ms": 0, "fail_attempts": 0, "failure_rate": 0, "reject": false},
  "deposit_refund_receipt": null,
  "retained_deposit_receipt": null
}
```

- `enabled` — fiskal rejim; yoqish uchun STIR va soliq rejimi kerak. O'chiq bo'lsa cheklar `null` drayveri bilan
  "fiskal emas" bo'lib yoziladi. `driver` — `sandbox` yoki `null` (bo'sh — `FISCAL_DRIVER`, standart `sandbox`);
  javobdagi `active_driver` — hozir cheklar qayerga ketadi.
- `charges` — menyuda yo'q xizmatlar qatori: `room_fee` (xona puli), `place_fee` (joy puli), `min_spend_topup`
  (minimal summaga qo'shimcha), `service_charge` (xizmat haqi), `deposit` (avans, standart MXIK `10202002004000001`),
  `booking_fee` (bron xizmati, `10202002003000002`), `credit` (qarz to'lovi, `10202002004000001`), `delivery`
  (yetkazib berish). Xona puli, joy puli, minimal summa, xizmat haqi va yetkazish uchun rasmiy kod topilmagan: ega
  tasnif.soliq.uz da tekshirib kiritadi. Maydonni `null` yuborish standart qiymatga qaytaradi.
- `sandbox` — faqat sinov drayveri uchun: `latency_ms` (0–3000) kechikish, `fail_attempts` — har chekning birinchi N
  urinishi "javob yo'q", `failure_rate` — urinishlarning shuncha foizi (uuid bo'yicha takrorlanadigan), `reject` —
  hamma chek rad etiladi.
- `deposit_refund_receipt`, `retained_deposit_receipt` — bron avansi qaytarilganda yoki ushlab qolinganda chek
  chiqarilsinmi (P3-17; `null` — standart).

`GET/POST /owner/settings` ham `tin`, `tax_regime`, `fiscal_settings` ni qaytaradi va qabul qiladi (ixtiyoriy).

**Menyu.** `POST /owner/products` va `POST /owner/products/{id}` ixtiyoriy `kind` (`dish` — taom, `service` —
xizmat: oshpaz xizmati, qozon ijarasi), `mxik_code` (17 raqam), `package_code` (faqat raqamlar, ko'pi bilan 20),
`vat_rate` (0–100, bo'sh — rejim bo'yicha) qabul qiladi; variantlar JSON'ida `unit_label` (chekdagi birlik, masalan
"kg (guruch)"). Yangilashda yuborilmagan maydon o'zgarmaydi, bo'sh qiymat tozalaydi. `GET /owner/products` ularni
qaytaradi.

**Faqat fiskal maydonlar (P3-26).** `PATCH /owner/products/{id}/fiscal` (JSON, `menu.manage`): `kind`, `mxik_code`,
`package_code`, `vat_rate`, `variants: [{id, unit_label}]` — boshqa hech narsa (nom, narx, variantlar, rasm) yuborilmaydi
va o'zgarmaydi. Yuborilmagan maydon saqlanadi, `null` yoki `""` tozalaydi; boshqa taomning varianti — 422
`variants.N.id`; boshqa do'kon taomi — 404. Javob — to'liq taom (`GET /owner/products` shaklida). Web paneldagi
"Fiskal tayyorlik" jadvali shuni ishlatadi (avval butun taomni qayta yuborardi).

Testlar: `tests/Feature/FiscalIssuerTest.php` (to'rt chek turi, idempotentlik, validatsiya, kutish → qayta urinish →
`issued`, rad etish, tashqi chek, qaytarish bog'lanishi), `FiscalLineBuilderTest.php` (QQS va yaxlitlash rejim
bo'yicha, MXIK tayyorligi), `FiscalApiTest.php` (ruxsatlar va izolyatsiya).

### Rad etilgan yoki javobsiz chekdan chiqish yo'llari

Hammasi `FISCAL_REFUSED_WAYS_OUT` (`config('fiscal.refused_ways_out')`) yoqilganda (OPERATIONS.md §54). O'chiq
(standart): yangi yo'llar 404, yangi maydonlar va parametrlar yo'q, javoblar avvalgidek.

**Chek kartalaridagi yangi maydonlar.**

| Qayerda | Maydonlar |
|---|---|
| Panel va boshqaruv markazi (ro'yxat qatori ham, bitta chek ham) | `failure_kind` (`refused` — provayder rad etdi, `unanswered` — javob kelmadi, `internal` — o'zimizning sabab bilan yuborilmadi, `null`), `may_be_registered` (provayderda bo'lishi mumkin), `can_rebuild`, `revisions[] {revision, lines, vat_total, tax_regime, driver, failure_kind, error, attempts, replaced_by {id, name}, by_rizqim, replaced_at}` (RIZQIM xodimi: `replaced_by: null`, `by_rizqim: true`) (eskisi birinchi, `0` — avval yuborilgani), `manual_mark {terminal, number, issued_at, sign, reason, has_photo, may_be_registered, marked_by, approved_by, by_rizqim, created_at}` yoki `null` |
| Kassaning `fiscal.receipt` obyekti | faqat `failure_kind`, `may_be_registered`, `provider` (`manual` — qo'lda belgilangan) |

Qo'lda belgilangan chek: `status: issued`, `driver: external`, `provider: manual`. Yangi holat `withdrawn` (hech qachon
yuborilmaydi, qayta yuborilmaydi) ro'yxat filtrlarida ham qabul qilinadi.
`withdrawn` va `waiting_sale` puli qaytarilganda qo'yiladi («Schyot, to'lov va smena» → «Cheki chiqmagan sotuvning puli»).

**Tuzatib qayta yuborish.** Mavjud qayta yuborish yo'llarining o'zi (`POST /pos/bills/{uuid}/fiscal-retry`,
`POST /owner/fiscal/receipts/{uuid}/retry`, `POST /admin/pos/fiscal-receipts/{uuid}/retry`, buyurtma va smenani yopish):
rad etilgan schyot va qaytarish cheki bugungi menyudagi MXIK, qadoq kodi, birlik, nom va taomning QQS stavkasi bilan
ketadi, soliq rejimi esa **sotuv kunidagi** bo'lib qoladi (qaytarishda — sotuv chekiniki); schyot chekining
qatorlari menyudan, qaytarishniki ro'yxatdan o'tgan sotuv chekidan olinadi. Summa, miqdor, narx, to'lovlar va sotuv
vaqti o'zgarmaydi; `uuid` va kalit o'sha. Provayder chekni ushlab turgan bo'lishi mumkin bo'lib, «yo'q» demasa —
**o'sha eski qatorlar** ketadi (rad etilmagan, faqat javobsiz qolgan chek ham); topsa — eski qatorlar bilan `issued`. Yangi qatorlarni tuzib bo'lmasa (MXIK yo'q) ham
eskisi ketadi va `message` sababni aytadi.

- 409 `sale_changed` — schyot jami chekdagidan boshqa: hech narsa yuborilmaydi.
- `accept_regime_change: true` (faqat panel va boshqaruv markazi): sotuv cheki do'konning **bugungi** rejimida ketadi;
  qaytarish chekida e'tiborga olinmaydi. Rejim o'zgargani uchun 409 yo'q.

`GET /owner/fiscal/receipts/{uuid}/rebuild-preview` (`settings.manage`, terminal sessiyasidan emas; hech narsa
yubormaydi va o'zgartirmaydi): `{receipt, can_rebuild, blocked_reason, blocked_message, tax_regime {stored, current},
total, vat_total {old, new}, current_regime_vat_total, old_lines[], new_lines[] | null}`; `new_lines` qatorida qo'shimcha `product_id` (taomni
ochib kodini tuzatish uchun; xizmat va qaytarishda `null`). `blocked_reason`: `already_issued`, `receipt_withdrawn`,
`platform_receipt`, `receipt_busy`, `may_be_registered`, `sale_changed`, `mxik_missing`, `invalid_document`,
`original_receipt_invalid`, `not_rebuildable` (bo'nak, qarz to'lovi kabi cheklar: avvalgi qatorlari bilan ketadi),
`only_unanswered` (provayder rad etmagan, faqat javob bermagan). `new_lines` va `vat_total.new` sotuv kuni rejimida;
`current_regime_vat_total` — `accept_regime_change: true` bilan bo'ladigan QQS (`null`: tanlov yo'q).

**Chek boshqa kassada chiqarilgan (qo'lda belgilash).** Uchala yo'lda `Idempotency-Key` majburiy.

| Endpoint | Ruxsat | Javob |
|---|---|---|
| `POST /pos/bills/{uuid}/fiscal-manual` | `pos.refund`, yoki `pos.take_payment` + `approval_token` | `{bill, order}` |
| `POST /owner/fiscal/receipts/{uuid}/manual` | `pos.refund`: ega va (o'z filialida) menejer; terminal sessiyasidan emas | chek kartasi |
| `POST /admin/pos/fiscal-receipts/{uuid}/manual` | `stores.manage` + step-up + `reason` | chek kartasi |
| `GET /owner/fiscal/receipts/{uuid}/manual/photo`, `GET /admin/pos/fiscal-receipts/{uuid}/manual/photo` | belgilash ruxsati (admin: `stores.manage`) | rasm; yo'q bo'lsa 404 |

Tana: `terminal`, `number` (ko'pi bilan 64), `issued_at` (ISO 8601, vaqt mintaqasi bilan), `amount` (musbat o'nlik
satr, sotuv summasiga teng), `reason` (3–500), `sign?`, `photo?` (JPG/PNG/WEBP, 10 MB; bunda `multipart`),
`confirm_may_be_registered?`. Kassadagi tasdiq: `POST /pos/approvals {permission: "pos.refund", action:
"pos.fiscal_manual_mark", bill_uuid, ...}` — token faqat shu schyotni belgilashga yaraydi (`bill_uuid` siz 422) va
belgilash rad etilsa ishlatilmay qoladi. Schyot chekisiz bo'lsa ham (MXIK yo'qligidan yozilmagan) belgilanadi.
Provayder avval so'raladi. Belgilangach schyot `paid`, buyurtma yopiladi, chek hech qachon yuborilmaydi.

Rad javoblari (`data.reason`; boshqaruv markazida `code` ham):

| Status | Sabab |
|---|---|
| 403 | `approval_required`, `approval_invalid`; `owner_only` (menejerlarga belgilash o'chirilgan bo'lsa) |
| 409 | `already_issued` (provayderda bor ekan: yozib olindi), `may_be_registered` (`confirm_may_be_registered: true` va **yangi** kalit bilan qayta), `receipt_already_used` (`data.receipt_uuid`: bu kassa va raqam boshqa sotuvniki), `receipt_withdrawn`, `receipt_busy`, `bill_void`, `bill_not_covered` |
| 422 | `amount_mismatch` (`data.expected`), `issued_at_invalid` (kelajakda yoki pul olinishidan oldin), `original_receipt_invalid` (qaytarish cheki sotuvnikidan oldin belgilanmaydi), `idempotency_conflict` |
| 500 | `photo_failed` (rasm saqlanmadi, belgi ham yozilmadi) |

Panel va boshqaruv markazining qayta yuborishida `already_issued` va `receipt_withdrawn` 422 bo'lib keladi.

**Sinov (sandbox)** `fiscal_settings.sandbox` ga qo'shimcha: `reject_mxik` (shu MXIKli qator bor chek rad etiladi),
`lose_answer` (`registered` | `not_registered` — javob yo'qoladi), `lose_answer_attempts` (1–50), `status_down`
(holat so'roviga javob bermaydi).

## Schyot, to'lov va smena (P3-18)

Kassa uchun: schyot (pre-check), hisobni bo'lish, to'lov, fiskal sotuv cheki, pul qaytarish, smena, X va
Z, menejer PIN tasdig'i ([POS_SPEC.md](POS_SPEC.md) 2.2, 2.3, 2.9, 2.10). Oddiy xodim kirishi yoki terminaldagi PIN
sessiyasi; filial — xodimniki (PIN sessiyasida terminalniki), boshqa filial yoki do'kon buyurtmasi, schyoti, smenasi
— 404. Har o'zgartiruvchi so'rovda `Idempotency-Key` majburiy (yo'q bo'lsa 428 `idempotency_key_required`), takror
so'rov birinchi javobni qaytaradi. Buyurtmani o'zgartirishda `version` (eskisi — 409 `version_conflict`, javobda
joriy `version`). Rad javoblari `data.reason` bilan.

### Menejer tasdig'i

`POST /pos/approvals {permission, user_id | staff_code, pin, action?}` — terminaldagi xodimda ruxsat yo'q bo'lsa, menejer
shu terminalda o'z PIN'ini teradi. Javob: bir martalik `token` — faqat shu `permission` va shu terminal uchun,
**60 soniya**. Amal so'rovida `approval_token` sifatida yuboriladi. PIN tekshiruvi va bloklash xodim kirishi bilan bir
xil (noto'g'ri — 422 `pin_invalid`, bloklangan — 429 `pin_locked`); menejerda ruxsat bo'lmasa 403
`approver_not_allowed`; terminal sessiyasidan tashqari — 422 `terminal_required`. Tasdiqlanadigan ruxsatlar:
`orders.manage`, `orders.cancel`, `orders.discount`, `orders.void_item`, `tables.manage`, `pos.*`, `bookings.manage`,
`customer_accounts.manage`, `batches.manage` (P6-19: kassada qozonni hisobdan chiqarish). Token yo'q bo'lsa amal 403 `approval_required` (`data.permission`), muddati o'tgan,
ishlatilgan, boshqa terminal yoki boshqa ruxsat uchun bo'lsa 403 `approval_expired` / `approval_used` /
`approval_wrong_device` / `approval_wrong_permission`; menejer PIN'dan keyin bloklangan yoki huquqini yo'qotgan bo'lsa
`approver_not_allowed`. Jurnalda ikkalasi: `pos.approval_granted` (kim tasdiqladi,
kim so'radi), `pos.approval_used`. L to'lqini: ruxsat nomi chalg'itadigan amalda kassa `action` ni ham yuboradi (hozircha
`pos.shift_opening_corrected` — boshlang'ich naqdni tuzatish, ruxsati `orders.cancel`): oyna sarlavhasi va jurnalning ikkala
qatori (`action`) amalni o'z nomi bilan aytadi; tekshiriladigan ruxsat o'zgarmaydi, notanish qiymat tashlab ketiladi.
`pos.fiscal_manual_mark` esa tokenni bitta schyotga bog'laydi (`bill_uuid`; «Fiskal cheklar»).

### Schyot va bo'lish

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /pos/orders/{uuid}/bills` | `orders.view` | buyurtmaning hisob holati va schyotlari (`all=1` — bekor qilinganlari bilan), qaytarishlar |
| `POST /pos/orders/{uuid}/bills {version, mode, parts?, bills?, approval_token?}` | bitta schyot — `orders.manage` yoki `pos.take_payment`; bo'lish — `pos.take_payment`; ofitsiant — faqat o'z buyurtmasi (boshqasiniki — menejer tasdig'i, `orders.manage`) | schyot tuzish yoki bo'lish |
| `POST /pos/bills/{uuid}/print {version?, approval_token?}` | `orders.manage` yoki `pos.take_payment`; nusxa — `pos.reprint_bill` (yoki tasdiq) | schyotni chiqarish |
| `POST /pos/bills/{uuid}/print-request {approval_token?}` | `orders.manage` yoki `pos.take_payment`; `pos.reprint_bill` yoki menejer tasdig'i (403 `approval_required`); ofitsiant qoidasi | P6: ofitsiant ilovasining "Schyotni qayta chiqarish"i. Kassaga `bill.print_requested` (`reprint: true`) boradi; schyotning nusxa hisobi o'zgarmaydi, `pos.bill_reprinted` jurnali so'ragan xodim bilan. Javob `{request_id, printer_id, target_device}`. Bekor qilingan schyot — 409 `bill_void`. Review C4: buyurtma schyotdan keyin o'zgargan (yangi bosqich; schyotga to'lov yo'q) — eski summa chiqmaydi: buyurtma qayta schyotlanadi va joriy schyot pre-check sifatida chiqadi (`reprint: false`); kassa schyotni bo'lgan bo'lsa — 409 `bill_stale` (yangi schyotlarni kassir tuzadi) |
| `GET /pos/bill-print-requests` | kassaning **o'z tokeni** (`auth:device`, POS terminal; boshqa terminal — 403 `till_required`) | Review P6 C2: shu kassa hali chiqarmagan `bill.print_requested` so'rovlari (shu kassaga yoki hech kimga nomlangan, oxirgi 60 daqiqa, ochiq buyurtma, bekor qilinmagan va to'lanmagan schyot; eng eskisidan, ko'pi bilan 20): `{requests: [{request_id, reprint, printer_id, target_device, requested_by, requested_at, bill: {uuid}, order (GET /pos/orders/{uuid} shakli), billing (GET /pos/orders/{uuid}/bills shakli)}]}` — ekrani qulflangan (xodim sessiyasi yo'q) kassa ham chiqaradi. Kassa ishga tushganda, real-time qayta ulanganda, qulfdan ochilganda, har daqiqada va qulflangan paytda hodisa kelganda o'qiydi. Filialsiz terminal — bo'sh ro'yxat |
| `POST /pos/bill-print-requests/{request_id}/printed` | kassaning o'z tokeni | Review P6 C2: kassa so'rovni chiqarishdan **oldin** oladi: `{request_id, claimed}` — `true`: shu kassa chiqaradi (birinchi bo'lib oldi yoki oldin o'zi olgan), `false`: boshqa kassa oldi (chiqarmaydi). Olingan so'rov hech kimning ro'yxatida qolmaydi. Filialda yo'q so'rov — 404 `request_not_found` (kassa baribir chiqaradi). Aloqa bo'lmasa kassa baribir chiqaradi — schyot jim yo'qolmaydi |
| `GET /pos/kitchen-tickets` | kassaning **o'z tokeni** (`auth:device`, POS terminal; boshqa terminal — 403 `till_required`) | L sharhi: hech bir kassa o'zi chiqarmagan oshxona markalari (har sexga bitta): `requests` — shu kassa hozir chiqaradi (20 daqiqadan yangi yoki taomi hali kerak: `pickup_at` yoki qatorning `due_at` idan 20 daqiqa o'tmagan; o'zi olib, hali `printed` demagani ham), `missed` — o'zi chiqmagan (20 daqiqadan eski yoki kassasi 2 daqiqa olmagan; yoki boshqa kassa olib, bir daqiqadan beri `printed` demagan yoki endi ulanmagan — `taken_device`, `taken_name`: chiqqani noma'lum; 3 soatgacha), kassir qaror qiladi. Har birida ko'pi bilan 20 ta: `{request_id, kind (sent, void, moved), station_id, printer_id, target_device, target_name, taken_device, taken_name, source_key, requested_at, note, order_label, order_note, item_ids, order (GET /pos/orders/{uuid} shakli)}`. `moved` — stol o'zgardi, birlashtirildi yoki bitta taom ko'chirildi, `note` — oldingi joy; markadagi hamma qatorda `moved_from` bo'lsa, kassa "KO'CHIRILDI" deb, aks holda "STOL O'ZGARDI" deb chiqaradi. Kassa ishga tushganda, qayta ulanganda, qulfdan ochilganda, hodisada va har daqiqada o'qiydi |
| `GET /pos/kitchen-tickets/silent` | xodim sessiyasi yoki panel (`auth:sanctum`), `orders.view` | Marka chiqmayaptimi: `{silent, branches: [{id, name, since}]}` — filialda marka 2 daqiqadan beri kutmoqda va uni hech bir kassa olmagan, yoki olgan kassa jim (3 soatgacha; chiqsa yoki yopilsa ro'yxatdan tushadi). `branch_id?` — standart: odamning (terminalning) filiali, hamma filialda ishlaydigan odamga — do'konning hammasi. Ofitsiant ilovasi, brauzerdagi ofitsiant va panel har daqiqada o'qiydi. Shartli emas (vaqt o'tishi bilan o'zgaradi, `ETag` yo'q) |
| `POST /pos/kitchen-tickets/{request_id}/claim` | kassaning o'z tokeni | Chiqarishdan **oldin**: `{request_id, claimed, ticket}`. Tana: `take_over?` (kassir "Chiqarish"ni bosdi: boshqa kassa olib, bir daqiqadan beri jim turgan marka ham olinadi; busiz — 20 daqiqadan keyin). `claimed: false` — chiqarilmaydi (boshqa kassa oldi, buyurtma bekor bo'ldi, taom qolmadi, printer yetmaydi). `ticket` — hozirgi tarkibi. Javob kelmasa kassa chiqarmaydi va qayta so'raydi. Yo'q so'rov — 404 `request_not_found` |
| `POST /pos/kitchen-tickets/{request_id}/printed` | kassaning o'z tokeni | Marka qog'ozda; takrorlasa bo'ladi. Shungacha marka shu kassaning ro'yxatida turadi |
| `POST /pos/kitchen-tickets/{request_id}/dismiss` | kassaning o'z tokeni | Kassir markasiz yopdi (oshxonaga aytildi) |

- `mode`: `single` — bitta schyot; `equal` + `parts` (2–30) — filial qadamining (`split_step`, standart 100 so'm)
  butun sonidagi teng schyotlar, **qoldiq birinchi schyotda** (ulush qadamdan kichik bo'lsa so'mgacha, juda kichik summada
  tiyingacha); `items` + `bills: [{items: [{order_item_id, quantity}], guests?}]` — taom bo'yicha, kasr miqdor ham
  (1,5 kg oshdan 0,5 va 1). Qolgan har bir qator to'liq taqsimlanishi kerak (422 `items_not_covered`).
- Chegirma va xizmatlar (xona puli, minimal summaga qo'shimcha, xizmat haqi, joy puli) schyotlar orasida summasiga
  proporsional bo'linadi; hammasi tiyingacha aniq: schyotlar yig'indisi buyurtmaga, har qator va xizmat ulushlari o'ziga
  teng. Teng bo'lishda har qator ham ulushlarga bo'linadi — har schyot alohida sotuv cheki oladi.
- Schyot buyurtmaning **hali schyotga tushmagan qismidan** tuziladi: to'lov boshlangan yoki to'langan schyotlar
  qoladi, qolgan ochiq yoki chiqarilgan schyotlar bekor qilinib qayta tuziladi. Schyotdan keyin yangi bosqich
  qo'shilsa — shunchaki qayta schyot tuziladi. Ochiq schyot tuzilgandan keyin buyurtma o'zgargan bo'lsa, uni chiqarish
  yoki to'lash 409 `order_changed` (ro'yxatda `bills_out_of_date: true`).
- Schyot javobida: `subtotal`, `discount`, xizmat qatorlari, `total`, `paid_amount`, `due_amount`, `guests_share` va
  `per_guest_amount` ("kishi boshiga", butun so'mga yuqoriga yaxlitlangan), qatorlar ulushi, to'lovlar, `fiscal`
  (`status`, `receipt_uuid`, `error`). Buyurtma holatida `billed_amount`, `paid_amount`, `unbilled_amount`,
  `fiscal_pending` ("fiskal kutmoqda"), `queue_number`, `business_date`, `bill_locked_at`, `closed_at`.
- POS buyurtmalari (`pos_hall`, `pos_takeaway`) va onlayn **naqd olib ketish** (`telegram`, `mobile` + `pickup` + `cash`; L ko'rigi): qabul
  qilinmagan bo'lsa 409 `order_not_accepted`, puli olingan yoki bekor qilingan bo'lsa 409 `order_closed`, boshqasi (yetkazish, onlayn to'langan)
  409 `not_pos_order`. To'liq to'langach `payment_status = paid`, `closed_at` qo'yiladi, `status` o'zgarmaydi (jurnal
  `pos.online_order_paid`). Topshirilgan, puli olinmaganidan ham shu biznes kuni pul olish mumkin. Onlayn to'lovda (Payme, Click)
  fiskal cheki chiqqan buyurtma kassada qayta hisoblanmaydi — 409 `order_receipted_online` (ikkinchi sotuv cheki yo'q).
- Birinchi chiqarish buyurtmani **qulflaydi** (`bill_locked_at`): shundan keyin o'chirish va chegirma menejer tasdig'i
  bilan (P3-12). Qayta chiqarish — `copy: true`, chekda "NUSXA".

### To'lov va yopish

`POST /pos/bills/{uuid}/payments {tenders: [...], approval_token?, shift_uuid?, version?}` (`pos.take_payment`).
Bitta so'rovda bir nechta to'lov turi (aralash), yoki bir necha so'rovda qismlab; jami schyot qoldig'idan oshmaydi
(422 `overpayment`, `data.due`).

| `tender` | Maydonlar | Izoh |
|---|---|---|
| `cash` | `amount`, `tendered_amount?` | qaytim hisoblanadi (`change_amount`); naqd smena kassasiga tushadi |
| `card` | `amount`, `card_type`, `transaction_id`, `card_last4?` | alohida bank terminali; karta turi (`uzcard`, `humo`, `visa`, `mastercard`, `unionpay`, `mir`, `other`) va tranzaksiya raqami **majburiy** (422 `card_type_required`, `transaction_id_required`). P6-16: "faqat terminal" rejimida `transaction_id` — terminal chekidagi RRN; `card_last4` — kartaning oxirgi 4 raqami, ixtiyoriy (4 raqam bo'lmasa 422 `card_last4_invalid`); ikkalasi ham chekning karta to'lovida |
| `qr` | `amount`, `reference?` | statik yoki dinamik QR, kassir tasdiqlaydi |
| `prepayment` | `amount` | bron avansidan ayirish (P3-17 `AdvanceLedger`), mavjudidan ko'p emas (422 `advance_insufficient`), schyotga bir marta |
| `account` | `amount`, `account_uuid` | nasiya (P3-17 `CustomerAccountLedger`); `customer_accounts.manage` yoki menejer tasdig'i; schyotga bir marta |

- To'lov kassaning ochiq smenasiga yoziladi (terminal smenasi yoki `shift_uuid`; yo'q bo'lsa 409 `shift_not_open`).
  P3-35: smena qatori qulf ostida qayta o'qiladi — shu orada Z bilan yopilgan bo'lsa 409 `shift_closed` (pul
  olinmaydi), shuning uchun Z hech qachon bir vaqtdagi to'lovni o'tkazib yubormaydi.
- Schyot to'liq qoplanganda **sotuv cheki** so'raladi (to'liq summaga). Schyot `paid` bo'ladi faqat chek `issued`
  bo'lganda; hamma schyot to'langach buyurtma **yopiladi**: `delivered`, `payment_status = paid`, `closed_at`, stol
  bo'shaydi (real-time `order.status_changed`). Chek kutilayotgan yoki xato bo'lsa schyot "fiskal kutmoqda"
  (`fiscal.status`: `pending` / `failed`), pul saqlanadi; `POST /pos/bills/{uuid}/fiscal-retry` o'sha chekni qayta
  so'raydi (yangi chek chiqmaydi). P3-35: provayder rad etgan (`failed`) chek ham **qayta yuboriladi** (o'sha chek,
  `FiscalIssuer::reissue`) — tugma, `POST /pos/orders/{uuid}/close` va smenani yopish (kutilayotgan cheklar) shunday
  qiladi; boshqa urinish hozir yuborayotgan chekka tegilmaydi (ijara, `fiscal_receipts.lease_token`/`leased_until`). Provayder keyinroq tasdiqlasa (`fiscal.receipt_updated`) schyot o'zi yopiladi.
- MXIK'siz qator — 422 `mxik_missing`, pul olinmasdan oldin.
- `POST /pos/orders/{uuid}/close` — uzilib qolgan yopishni yakunlash (kutilayotgan cheklarni qayta so'raydi);
  to'lanmagan bo'lsa 409 `order_not_settled`.

**Sotuv chekidagi to'lovlar (P3-11 `FiscalPayment`):** naqd, karta (`card_type`, `transaction_id`, P6-16: `card_last4`), QR — o'z shakli
bilan; avans qismi — `prepayment: true`, avans olingan shaklda (bo'nak → sotuv, tadqiqot 5-bo'lim); **nasiya qismi —
`credit: true`** (hozir olingan pul emas): chek to'liq summaga chiqadi, qarz to'langanda kredit cheklari (P3-17).
Nasiya qismining to'lov shakli provayder aniqlaguncha `cash` (tadqiqotdagi T4).

### Qaytarish

`POST /pos/refunds {payment_uuid, amount, reason, approval_token?, shift_uuid?, method?: "cash", cash_short_ok?}` — `pos.refund` (yangi ruxsat: ega,
menejer) yoki menejer tasdig'i. Schyotga tegishli to'lov (422 `refund_tender_invalid`); uni olgan smena yopilgan bo'lsa,
pul ochiq smenadan chiqadi (`origin_shift_id`, X/Z/kun hisobotida `refunds.late.items`), hali boshqa kassada ochiq
bo'lsa — 409 `refund_outside_shift`. `method: "cash"` — karta yoki qo'lda tasdiqlangan QR to'lovini naqd qaytarish
(boshqasi 422 `refund_method_invalid`), to'lovdan qolganidan ko'p emas (422 `refund_exceeds_payment`), schyotning sotuv cheki
chiqqan bo'lsa (409 `bill_not_fiscalized`; «Cheki chiqmagan sotuvning puli» bundan mustasno), smena shu orada yopilmagan (409 `shift_closed`, P3-35), naqd
kassadagidan ko'p bo'lsa — 409 `not_enough_cash` + `data.expected_cash` (smena qulfi ostida), `cash_short_ok: true`
bilan qayta yuborilsa yoziladi (tasdiq tokeni kuymaydi); jurnalda `cash_short: true` va `expected_cash` (kassada bo'lishi
kerak bo'lgan naqd). Naqd kassadan chiqadi, karta va QR
o'z yo'li bilan qaytadi, asl sotuv chekiga bog'langan **qaytarish cheki** so'raladi, egaga Telegram xabari boradi.
To'lov to'liq qaytsa `refunded`, buyurtmaning hamma to'lovi qaytsa buyurtma `payment_status = refunded` (va uni
`POST /pos/orders/{uuid}/cancel` bilan bekor qilish mumkin).

P3-35: **avans va nasiya qismlari ham qaytariladi** (`method`: `prepayment`, `account`), kassadan pul chiqmaydi:

| To'lov | Nima bo'ladi | Qaytarish chekidagi to'lov |
|---|---|---|
| `prepayment` | summa bron avansiga qaytadi (`booking_payments.applied_amount` kamayadi, `applications` ga manfiy yozuv, avans yana `taken`): keyin boshqa schyotga ayiriladi, qaytariladi yoki ushlab qolinadi (bron bo'limi); schyot olgandan ko'pi — 409 `reverse_exceeds_applied` | avans olingan shaklda, `prepayment: true` |
| `account` | mijoz qarzidan ayiriladi: `adjustment` yozuvi (manfiy, izoh "Kassada qaytarildi", `idempotency_key` = `bill-reversal:{bill}:{refund}`), egaga xabar; schyot nasiyaga yozilgandan ko'pi — 409 `reverse_exceeds_charge`; mijoz qarzni to'lab bo'lgan bo'lsa ham rad etilmaydi — qoldiq manfiy (ortiqcha to'lov, keyingi nasiyadan ayiriladi) | `credit: true` (`cash` shaklida, sotuv chekidagidek) |

### To'lov turini o'zgartirish (L ko'rigi)

`POST /pos/payments/{uuid}/tender {from, to: cash|card|qr, card_type?, transaction_id?, card_last4?, reference?, reason, approval_token?, shift_uuid?}`
(`Idempotency-Key` bilan) — `pos.refund` yoki menejer tasdig'i. To'langan schyotdagi to'lov xato turda kiritilgan bo'lsa,
uni olgan smena shu terminalda ochiq ekan to'g'ri turga o'tkazadi; javob — `{bill}`. `from` — kassa ko'rib turgan tur
(boshqa odam o'zgartirgan bo'lsa 409 `tender_already_changed`, `data.tender` — hozirgisi). Kartada `card_type` va
`transaction_id` majburiy. Rad etish sabablari: 409 `tender_change_shift_closed`, `tender_change_other_till`,
`bill_not_fiscalized`, `payment_refunded`, `payment_partly_refunded`, `tips_paid_out`, `tips_period_closed`; 422
`tender_change_unsupported`, `tender_change_provider`, `tender_same`. Yangi maydonlar (faqat qo'shimcha):

- schyot to'lovida `registered_tender` — sotuv cheki boshqa tur bilan yuborilgan bo'lsa o'sha tur, aks holda `null`;
- X/Z da `tender_changes: {count, amount}` — turi chekdagidan farq qiladigan to'lovlar (`by_tender` da ular yangi turda);
- `GET /owner/fiscal/receipts` da `tender_marks: [{payment_uuid, registered, paid, amount}]` va `tender_changed=1` filtri:
  hisobchi ko'rishi kerak bo'lgan cheklar. Yuborilgan chek o'zi o'zgarmaydi.

### Smena, kassa, X va Z

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `POST /pos/shifts {opening_cash, note?, opening_reason?}` | `pos.open_shift` | shu terminalda smena ochish (faqat PIN sessiyasi; terminalda bitta ochiq smena — 409 `shift_already_open`). L to'lqini: `opening_reason` (`owner`, `change`, `other`; noma'lumi — `other`) — oxirgi yopishdagi sanoqdan farqning sababi; farq rad etilmaydi. Smena javoblarida `opening_check: {previous_close, difference, reason, note}` (`null` — kassaning birinchi smenasi), X/Z da `cash.opening_check`, kun hisobotida `shifts[].opening_check` |
| `PUT /pos/shifts/{uuid}/opening {opening_cash, opening_reason?, note?, approval_token?}` | `pos.open_shift` va `orders.cancel` yoki tasdiq | L to'lqini: xato yozilgan boshlang'ich naqdni tuzatish, smena ochiq ekan (409 `shift_closed`); audit `pos.shift_opening_corrected` (`from`, `to`, `approved_by`) |
| `GET /pos/shifts/current?branch_id` | `pos.open_shift`, `pos.close_shift`, `pos.take_payment` yoki (P3-35, faqat o'qish) `reports.view` | terminal: o'z ochiq smenasi va X hisobot, L to'lqini: `last_close: {shift_uuid, z_number, counted_cash, closed_at, closed_by}` — shu kassa oxirgi yopilgandagi sanoq (`null` — hali yo'q). P3-26: oddiy kirish (ega, menejer — web panel, Mini App) — filialning ochiq smenalari: `branch_id` (standart — o'z filiali; filialsiz ega bermasa — ko'radigan hamma filial). Javob `{shift, report, shifts: [{shift, report}]}`: `shift`/`report` — eng oxirgi ochilgani, `shifts` — hammasi (terminalda — faqat o'ziniki). Boshqa do'kon filiali — 404, o'zi ishlamaydigan filial — 403 |
| `GET /pos/shifts?branch_id&status&from&to&limit` | `pos.close_shift` yoki `reports.view` | smenalar ro'yxati (web panel uchun ham) |
| `GET /pos/shifts/{uuid}` | xuddi shu | smena va Z hisobot (`summary`) |
| `POST /pos/refunds` (X to'lqini 2-bosqich, R1) | `pos.refund` yoki tasdiq | to'lanmagan schyotdagi to'lovning smenasi yopilgan bo'lsa, u **ochiq smenada to'liq qaytariladi** (`reversal_must_be_full`, `fiscal.status: not_required`, `refunds.late`); to'langan schyot to'lovi yopilgan smenaniki bo'lsa ham ochiq smenada qaytariladi (L ko'rigi). `POST /pos/sync/payments/{uuid}/refund` qaytarishi ham `not_required` (Z ni to'smaydi). `POST /pos/orders/{uuid}/bills`: "Keldi"da belgilangan (`unavailable_reason`), yuborilmagan qator buyurtma jamiga kirmaydi va schyot tuzilganda tizim tomonidan o'chiriladi (`voided_by: null`). `POST /orders/{uuid}/payment-link`: do'kon hisobiga berilgan (`payment_owner: STORE`) buyurtma, do'kon endi o'zi qabul qilmasa — 422 `payment_unavailable` |
| `POST /pos/bills/{uuid}/payments` — 422 `nothing_to_pay` | `pos.take_payment` | schyotda to'lanadigan summa yo'q (100% chegirma) va so'rovda tender bor: schyot to'lovsiz yopiladi (`tenders: []`); to'lanadigan summasi bor schyotda bo'sh `tenders` — `tenders_required` |
| `POST /pos/refunds` — 422 `reversal_must_be_full` | `pos.refund` yoki tasdiq | to'lanmagan (hali to'liq yopilmagan) schyotdagi to'lov faqat to'liq qaytariladi; `data.left` — qaytarilishi kerak bo'lgan summa (satr) |
| `POST /pos/sync/payments/{uuid}/attach` — 422 `bill_required` | menejer, `orders.cancel` | buyurtmada bir nechta ochiq schyot bor: `bill_uuid` bilan biri tanlanadi; `data.bills[]` — ochiq schyotlar |
| `POST /pos/orders/{uuid}/send` — 422 `item_unavailable` | `orders.manage` | "Keldi"da belgilangan (`unavailable_reason`) oldindan buyurtma qatori hali ham mavjud emas: hech narsa yuborilmaydi, `data.item_id` — qator, xabar — sabab. Offlayn `order.send` da shu holat `conflict` / `item_unavailable` (qolgan qatorlar ketadi, pastda sinxronlash jadvali) |
| `POST /pos/customer-accounts/{uuid}/repayments` — 409 `repayment_needs_shift` | xuddi to'lov kabi | naqd qarz to'lovi faqat ochiq smenali kassada olinadi (X/Z ga kiradi); karta va QR to'loviga smena kerak emas |
| `GET /pos/sync/errors` `unallocated_payments[]` (X to'lqini 2-bosqich, R1) | `orders.view` | amal yozgan to'lovlar **va ulardan `attach` ajratgan qoldiq** (`allocated: false`): ilova qayta ishga tushgandan keyin ham qoldiqni qaytarish mumkin |
| To'lov obyekti (`unallocated_payments[]`, `attach` / sync `refund` javobidagi `payment`, `remainder`) — yangi kalit `remainder` (bool) | — | `true`: bu to'lov kattaroq to'lovdan `attach` ajratgan qoldiq (`split_from` doim amal yozgan birinchi to'lov). Eski server kalitni bermaydi — `false` deb o'qiladi |
| `POST /pos/sync/payments/{uuid}/attach` — schyot smenasi (2-bosqich tekshiruvi) | menejer, `orders.cancel` | to'lovning smenasi yopilgan bo'lsa, to'langan schyot pul olingan kassaning **ochiq** smenasiga yoziladi; ochiq smena yo'q — schyot smenasiz qoladi va shu kassaning keyingi smenasiga bir marta o'tadi (`pos.late_bills_adopted`) |
| sync `bill.pay` — `shift_uuid` yopiq smena, kassada keyingi smena ochiq (2-bosqich tekshiruvi) | — | to'lov ochiq smenaga **kechikkan** bo'lib yoziladi (`late_sync.pending: false`, `closed_shift`), `sale` kassa qatori yo'q, X/Z `late_payments`; javob shakli o'zgarmaydi |
| `GET /pos/shifts/{uuid}/x-report` | xuddi shu | X hisobot. X to'lqini 2-bosqich (R1): X/Z da ixtiyoriy `late_payments: {count: int, amount: string, cash: string, tips?: string}` (`tips` — L to'lqini: ular bilan berilgan naqd choy puli, faqat bor bo'lsa; `cash.tips` va `cash.expected` ga kirmaydi) — kassa internetsiz olgan, serverga smenasi yopilgandan keyin yetib kelgan pul; kassaning keyingi smenasi uni qabul qiladi, lekin u `sales`, `by_tender`, `cards`, `by_channel`, `by_waiter` va `cash.expected` ga **kirmaydi** (kassa harakati yozilmaydi; eski Z da bu kalit yo'q). `refunds.late` endi ochiq smena yo'qligida berilgan (taqsimlanmagan karta) qaytarishlarni ham o'z ichiga oladi. `by_channel[].orders` va `by_waiter[]` bepul (100% chegirmali) buyurtmalarni ham sanaydi (summasi 0). L ko'rigi: `online_orders: {count, amount, cash}` — onlayn naqd olib ketish buyurtmalaridan shu smenada olingan pul; `sales`, `by_tender` va `cash` ning **ichida** (eski Z da kalit yo'q) |
| `POST /pos/shifts/{uuid}/cash-movements {type, category, amount, note?, employee_id?, approval_token?}` | `pos.cash_in_out` yoki tasdiq | kassaga kirim/chiqim |
| `POST /pos/shifts/{uuid}/close {counted_breakdown, force?, reason?, approval_token?, accept_unreceipted?, accepted_count?}` | `pos.close_shift` | Z: smenani yopish |

- **Savdo kuni** — do'kon vaqt zonasida, filialning `business_day_starts_at` (standart 05:00) dan: 02:00 dagi sotuv
  oldingi kunniki. Smena, hisobot va **navbat raqami** (`orders.queue_number`, har biznes kun 1 dan, filial bo'yicha)
  biznes kun bo'yicha. Yangi POS buyurtmasi biznes kun, navbat raqami va terminalning ochiq smenasini o'zi oladi.
- Kassa harakatlari: `cash_in` (`change_fund`, `owner`, `other`), `cash_out` (`collection`, `owner`, `supplies`,
  `utilities`, `other`), `wage` — xodimga berilgan pul (`daily_wage`, `advance`, `bonus`; `employee_id` majburiy),
  `purchase` — bozorlik (`bazaar`, `meat`, `bread`, `supplies`, `other`). `other` izohsiz bo'lmaydi; chiqim kassadagi
  naqddan oshmaydi (409 `not_enough_cash`). P3-26: javobdagi harakatda (`movement`) id'lar bilan birga X hisobotdagi
  kabi `employee`, `user`, `approver` — `{id, name}` yoki `null`.
- **OpenAPI (P3-26).** X va Z hisobot (`report`, smena tafsilotidagi `summary`) to'liq turlangan; `summary` smena ochiq
  bo'lsa `null`.
- **X hisobot:** to'lov turlari (`by_tender`) va karta turlari (`cards`), kanallar (`by_channel`), ofitsiantlar
  (`by_waiter`: tushum va xizmat haqi; schyot va uning to'lovlari ish haqidagi kabi `sales_attribution` bo'yicha — standart
  schyot to'langan paytdagi ofitsiantga, `current_waiter` da buyurtmaning hozirgi ofitsiantiga), chegirma, o'chirilgan taomlar, qaytarishlar, avans (olingan — shu terminalda;
  ayirilgan; qaytarilgan — shu smenada, `cash` qismi bilan), nasiya savdosi va qarz to'lovlari (musbat summa), kassa
  harakatlari va **kutilgan naqd** (boshlang'ich + naqd sotuv + kirim + naqd avans va qarz to'lovi − qaytarish − naqd
  avans qaytarish (`cash.deposit_refunds`) − chiqim, ish haqi, bozorlik). P3 integratsiya tuzatishi: qarz to'lovlari
  avval manfiy qo'shilardi (nasiya yozuvida to'lov manfiy) — endi to'lov summasi bilan.
- **Z:** `counted_breakdown` — kupyura va soni (`{"100000": 2, "50000": 1}`; 200000 dan 100 gacha), sanalgan naqd va
  farq (`difference` = sanalgan − kutilgan) yoziladi, `z_number` filial bo'yicha ketma-ket, Z hisobot `summary` da
  saqlanadi va egaga Telegram'ga qisqa xulosa boradi. Ochiq POS buyurtmalari (shu smenada ochilgan; filialning oxirgi
  ochiq smenasi bo'lsa — filialning hammasi) bo'lsa 409 `shift_has_open_orders`, cheki kutilayotgan to'lov bo'lsa 409
  `shift_has_pending_receipts`. `force: true` + `reason` — `orders.cancel` (menejer) yoki uning tasdig'i bilan
  majburan yopish; ochiq buyurtmalar keyingi smenaga o'tadi.

**Cheksiz sotuv smenani ushlamaydi** (`FISCAL_REFUSED_WAYS_OUT`). Pul to'liq olingan va faqat cheki kutilayotgan
buyurtma `open_orders` ga, zal xaritasiga va xona bandligiga kirmaydi (holati o'zgarmaydi, chek kelsa o'zi yopiladi;
stol yoki zalni o'chirishdagi 422 `table_in_use` / `hall_in_use` xabari shu buyurtma raqamini aytadi). Faqat cheklar
yetishmayotgan bo'lsa 409 `shift_has_pending_receipts` da `can_accept: true` va
`unreceipted: {sales: {count, amount}, refunds: {count, amount}}` (`sales.amount` — **shu smena olgan** pul). Kassir
`accept_unreceipted: true` bilan menejersiz, sababsiz yopadi; `accepted_count` (unga ko'rsatilgan sotuv va
qaytarishlar soni) yuborilsa va hozir undan ko'p bo'lsa, 409 qayta keladi. Ochiq buyurtma va sinxron xatolari
avvalgidek ushlaydi.

**X/Z `unreceipted`** (`{sales: {count, amount}, refunds: {count, amount}}`; o'chiq holatda va eski Z da kalit yo'q).
Cheki kutilayotgan schyot — pulni olgan smenaning sotuvi (`sales.bills`, `discounts`, `by_waiter`, soatlik sotuv,
buxgalter fayli, ish haqi, choy puli jamg'armasi); chek keyin kelsa ikkinchi marta sanalmaydi.
`manual_receipts` (`{count, amount}`) — cheki boshqa kassada chiqib qo'lda belgilangan schyotlar;
`refunded_without_receipt` — soliqqa hech narsa tushmasdan to'liq qaytarilgan sotuvlar (bayroq yoqilganda; egaga
xulosada ham qator).

**Cheki chiqmagan sotuvning puli** (`FISCAL_REFUSED_WAYS_OUT`). Puli olingan, cheki kutilayotgan schyotdan
`POST /pos/refunds` rad etilmaydi (o'chiq holatda 409 `bill_not_fiscalized`). Javobdagi `data.fiscal.status`:

| Holat | `fiscal.status` | Keyin |
|---|---|---|
| Hamma to'lov qaytdi va sotuv provayderda aniq yo'q | `withdrawn` | sotuv cheki ham, qaytarishlar ham hech qachon yuborilmaydi. Buyurtma ochiq va sotuv shu smenaniki bo'lsa schyot `void` (qayta schyot yoki bekor qilish mumkin), aks holda `paid` bo'lib yopiladi |
| Bir qismi qaytdi, yoki javob yo'qolgan | `waiting_sale` | sotuv cheki ketadi, keyin qaytarish cheki o'zi. Javob yo'qolgan bo'lib, provayder «yo'q» desa — `withdrawn`; «bor» desa — sotuv ham, qaytarish cheki ham chiqadi, buyurtma ochiq qoladi va bekor qilinadi |
| Sotuv cheki qo'lda belgilangan | `failed` (`failure_kind: internal`) | bizdan yuborilmaydi: o'sha kassada chiqarib, qaytarish cheki qo'lda belgilanadi |

Qaytarishdan keyin ham schyot `paid_amount` = jami, `due_amount` = 0 (qayta to'lov 409 `bill_awaiting_fiscal`).
Javobsiz qolgan va «bormi» so'rovini bilmaydigan provayderga ikkala chek yuboriladi;
`config('fiscal.full_refund_without_receipts') = false` da ham (buxgalter shuni talab qilsa). Kassaning
`GET /pos/orders/{uuid}/bills` schyotida (faqat cheki kutilayotganida) `ways_out: {mark, refund}`. Hammasi qaytib,
sotuv cheki haqida provayderdan aniq javob olib bo'lmasa (`waiting_sale` da qolgan, schyoti `void`), chek qo'lda belgilanadi
(`ways_out: {mark: true, refund: false}`; odatda `confirm_may_be_registered` so'raladi): schyot `void` ligicha qoladi, pul va
smena o'zgarmaydi, qaytarish cheki esa o'sha kassada chiqarilib alohida belgilanadi. Cheksiz sotilib
smenasi yopilgan buyurtma bekor qilinmaydi: 409 `sale_shift_closed`, `cancel_after_refund: false`.


### Real-time

`private-pos-branch.{branchId}` (va `branch`, `store`): `order.bill_changed` — schyot tuzildi, chiqarildi, to'landi,
chek holati o'zgardi (`{order: {...}, bill: {uuid, status, fiscal_status} | null, change}`); `shift.changed`
(`pos-branch` va `branch`) — smena ochildi, kassa harakati, yopildi (`{shift: {uuid, status, store_id, branch_id,
device_uuid, business_date, z_number}, change, changed_at}`). Faqat id va holat: ilova API'dan qayta so'raydi.

### Jurnal

`pos.approval_granted`, `pos.approval_used`, `pos.bills_created`, `pos.bill_printed`, `pos.bill_reprinted`,
`pos.payment`, `pos.order_closed`, `pos.refund`, `pos.shift_opened`, `pos.shift_opening_corrected`, `pos.cash_movement`, `pos.shift_closed`.

Testlar: `tests/Feature/PosBilling/*` (bo'lish matematikasi, to'lov turlari, chek chiqdi / kutilmoqda, yopish,
qaytarish, smena va Z, biznes kun, navbat raqami, tasdiqlar, izolyatsiya, idempotentlik, versiya; P3-11 sandbox bilan
integratsiya), `tests/Unit/PosBillingAllocationTest.php`.

## Fiskal terminal oqimlari (P6-16)

22.10.2026 dan summani fiskal terminalga qayta terish ham, Rizqim'ni unga chek uchun ulash ham mumkin emas (VM 393,
VM 943 25-band; [POS_SPEC.md](POS_SPEC.md) 4.10). Filial kartani uch yo'l bilan oladi (`card_mode`): `terminal_only` —
bank terminali TXKM tomonidan "faqat terminal" rejimiga o'tkazilgan, kassir chekdagi RRN'ni Rizqim'ga teradi, chekni
Rizqim chiqaradi; `smart_kassa` — Rizqim Android smart-kassada (Sunmi P2/P3), karta qurilmaning o'zida, chek
provayderning shu qurilmaga bog'langan virtual kassasi orqali; `none` — karta yo'q. Hammasi `pos.module:terminal_card_flow`
ortida (barcha profillarda standart yoqilgan; o'chiq bo'lsa 403 `module_disabled`). To'lov olish, schyot yopish, chek va
smenani yopish **hech qachon** to'xtamaydi: modul faqat sozlash va yangi oqimlarni yopadi.

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /owner/fiscal/terminal-flow?branch_id` | `settings.manage` | filiallar: `module_enabled`, `setup` (`card_mode`, `checklist`, `checklist_complete`, `difference_threshold`, `ask_bank_total`, `shared_terminal`), POS kassalari (`smart_kassa`, `fiscal_kassa_id`); `fiscal` (`enabled`, `active_driver`, `smart_kassa_driver`) |
| `PUT /owner/branches/{branch}/terminal-flow {card_mode?, checklist?, difference_threshold?, ask_bank_total?, shared_terminal?}` | `settings.manage` | filial sozlamasi; `checklist` — `{old_kassa_unused, bank_terminal_mode, scanner_2d: bool}` (belgilaganda kim va qachon yoziladi, olib tashlaganda tozalanadi; noma'lum band — 422); `shared_terminal` — kassalar bitta bank terminalini bo'lishadi, kuniga bir marta yopiladi (pastda). Jurnal: `settings.terminal_flow_changed` |
| `PUT /owner/fiscal/devices/{uuid} {smart_kassa?, fiscal_kassa_id?}` | `settings.manage` | POS kassasi smart-kassa; `fiscal_kassa_id` — provayderdagi kassa raqami: 6–32 belgi (lotin harf, raqam, `-`; katta harf bilan saqlanadi), do'konning boshqa faol qurilmasida va istalgan do'konning faol smart-kassasida band bo'lmasin; smart-kassada provayder uni do'kon STIRiga tegishli desin (`kassaBelongsTo`; STIR kiritilmagan bo'lsa ham 422) — aks holda 422 `errors.fiscal_kassa_id`. Javobda `kassa_status` (drayver aytsa). KDS va boshqa qurilma — 404. Jurnal: `devices.smart_kassa_changed` |
| `PUT /pos/shifts/{uuid}/bank-report` | `pos.close_shift` + `Idempotency-Key` | kassada bank terminali kunlik jami (pastda) |
| `GET /owner/fiscal/bank-reports?branch_id&from&to&over_threshold&limit` | `finance.view` yoki `reports.view` | hisobotlar, yangi biznes kun birinchi; `over_threshold=1` — faqat farqlilar |
| `PUT /owner/fiscal/bank-reports/{shift uuid}` | ochiq smena: `finance.manage` yoki `pos.close_shift`; yopilgan: faqat `finance.manage` | paneldan kiritish yoki tuzatish, tana kassadagidek; Z dan keyin `finance.manage` siz — 403 `bank_report_locked` |

Hammasi terminal PIN sessiyasidan emas (`not-staff-session`), kassadagi `bank-report` dan tashqari.

### Karta to'lovi va chek

`card` to'lovida `transaction_id` (RRN) majburiy, `card_last4` ixtiyoriy; ikkalasi `payments` ustunlarida, schyot
javobidagi `payments[]` da va sotuv/qaytarish chekining karta to'lovida (`fiscal_receipts.payments[].card_last4`,
`GET /pos/fiscal-receipts/{uuid}`). Offlayn to'lovda (`POST /pos/sync`, `bill.pay`) noto'g'ri `card_last4` tashlab
yuboriladi, pul rad etilmaydi.

### Smart-kassa va fiskal yo'naltirish

`stores.fiscal_settings.smart_kassa_driver` (`PUT /owner/fiscal/settings`; `null` — `driver` bilan bir xil): fiskal
rejimda `smart_kassa: true` kassaning cheklari shu drayverga ketadi, qolganlari `driver` ga (`FiscalSettings::driverFor`).
Drayver `App\Domain\Fiscal\Gateways\SmartKassaGateway` ni amalga oshirsa: `kassaStatus` (provayder kassani biladimi) va
`cardTotals` (shu kassaning davr bo'yicha karta summasi — kun oxiri solishtiruvi uchun), `kassaBelongsTo(kassa, STIR)`
(review P6 S#4: kassa do'kon STIRiga tegishlimi — saqlashda va har yo'naltirishdan oldin so'raladi; tegishli bo'lmasa
chek `driver` ga ketadi, provayder jami so'ralmaydi — 409 `provider_report_unavailable`). Hozir faqat sandbox: kassa
raqami do'kon STIRi bilan boshlansa yoki `config('fiscal.sandbox.kassas')` (platforma jadvali, kassa → STIR) uni shu
STIR ostida bilsa — tegishli; smart-kassa cheki `terminal_id` sifatida kassaning `fiscal_kassa_id` sini oladi; `cardTotals` — shu kassaning sandbox
orqali chiqqan sotuv, avans va kredit cheklaridagi karta qismlari, qaytarishlar ayirilgan.

### Kun oxiri: bank terminali va Z

`PUT /pos/shifts/{uuid}/bank-report {source?, bank_total?, bank_count?, transactions?, terminal_ref?, note?}`:

| `source` | Nima yuboriladi |
|---|---|
| `manual` (standart) | `bank_total` — terminalning kunlik (settlement) jami, `bank_count?` (yo'q — 422 `bank_total_required`) |
| `import` | `transactions: [{rrn?, amount}]` (2000 tagacha): jami — yig'indi; har biri Rizqim karta to'lovlari bilan RRN bo'yicha juftlanadi (boshidagi nollar e'tiborga olinmaydi). Bo'sh — 422 `bank_transactions_required`, noto'g'ri summa — 422 `bank_transaction_invalid` |
| `provider` | smart-kassa: provayderning o'z karta jami (`SmartKassaGateway::cardTotals`); smart-kassa emas, kassa do'konniki emas, umumiy terminal yoki provayder bermasa — 409 `provider_report_unavailable` |

Rizqim tomoni (`rizqim_total`, `rizqim_breakdown`): smenadagi schyotlarning karta to'lovlari + shu kassada smena
davomida kartada olingan bron avanslari va nasiya to'lovlari − smenadagi karta qaytarishlari − kartadagi avans
qaytarishlari. `difference` = bank − Rizqim; `|difference|` filialning `difference_threshold` (standart 0 — har
qanday farq) dan katta bo'lsa `over_threshold: true`, egaga ogohlantirish (`PosOwnerAlerts`, Telegram va push, bir xil
farq uchun bir marta). `unmatched.bank` / `unmatched.rizqim` — RRN bo'yicha juftlanmaganlar (`import` va `provider`).
Ochiq smenada ham kiritiladi va Z da qayta hisoblanadi; Z dan keyin faqat `finance.manage` kiritadi yoki tuzatadi (aks
holda 403 `bank_report_locked`; yopish so'rovidagi `bank_terminal` bundan mustasno). Har biri jurnalda
`pos.bank_terminal_report`; yangisi almashtiradi, oldingisi `history: [{source, bank_total, bank_count, difference,
over_threshold, entered_by, entered_at}]` da qoladi.

Review P6 (C#M2, S#5) qo'shimchalari: `shared`, `final`, `shifts: [{uuid, z_number, status}]`, `history`.
- **Qamrov.** Standartda hisobot — bitta smena. Filialda `shared_terminal` yoqilgan bo'lsa filial va biznes kun bo'yicha
  bitta hisobot (`shared: true`) shu kunning o'z hisoboti yo'q barcha smenalarini qamraydi: Rizqim tomoni — ularning
  karta puli yig'indisi. Istalgan Z kiritishi mumkin, oxirgi kiritilgani kunniki (kunlik jamni oxirgi Z da kiriting).
- **Yakun.** `final` — qamralgan barcha smenalar yopilgan. Ungacha ogohlantirish yo'q va `finance.manage` siz
  chaqiruvchiga (kassa, `GET /pos/shifts/{uuid}`, paneldan `pos.close_shift` bilan kiritish) `rizqim_total`,
  `rizqim_count`, `rizqim_breakdown`, `difference`, `threshold`, `over_threshold`, `unmatched`, `alerted_at` va
  `transactions[].matched` — `null`. Hisobotlar ro'yxati (`finance.view` / `reports.view`) hammasini ko'radi.
- **Ogohlantirish.** Faqat `final` da, chegaradan katta farq uchun, bir xil farq uchun bir marta; keyin
  `over_threshold` qaytib `false` bo'lmaydi (tuzatish farqni o'zgartiradi, ogohlantirish qoladi).

`POST /pos/shifts/{uuid}/close` ixtiyoriy `bank_terminal: {total, count?, terminal_ref?, note?}` oladi: Z yozilgandan
keyin solishtiriladi, smena yopilishini **hech qachon** to'xtatmaydi (modul o'chiq bo'lsa e'tiborga olinmaydi).
`GET /pos/shifts/{uuid}` va yopish javobida `bank_terminal` (`null` — kiritilmagan), egaga Telegram Z xulosasida
"Bank terminali: ..., Rizqim (karta): ..., farq ..." qatori.

**Bootstrap:** `GET /pos/bootstrap` → `terminal_flow` (`null` — modul o'chiq): `card_mode`, `smart_kassa` (shu kassa),
`fiscal_kassa_id`, `ask_bank_total`, `shared_terminal`, `checklist_complete`. Review P6 S#5: `difference_threshold`
endi kassaga yuborilmaydi (farqni server Z dan keyin ko'rsatadi).

## Zal va xona hisobi (P3-12)

Choyxonaning uchta rejimi bitta `orders` qatorida: bronsiz stol yoki tapchan (qisqa hisob), xona (kabinka) sessiyasi
(4–6 soatlik ochiq hisob, bosqichlar, xona puli, minimal summa, zal bo'yicha xizmat haqi) va oldindan buyurtma (bron
"Keldi" bo'lganda P3-17 `PosOrderOpener` orqali ochadi) ([POS_SPEC.md](POS_SPEC.md) 2.4–2.10; tadqiqot R1–R4, R6,
R11, R26). Narx, xizmat haqi va xona pulini **faqat server** hisoblaydi: ilova javobdagi summalarni ko'rsatadi.

### Boshqaruv endpointlari (web panel)

Terminaldagi PIN sessiyasidan kirilmaydi (403). Filialga biriktirilgan xodim faqat o'z filiali (boshqa filial —
403), boshqa do'kon yozuvi — 404. **Zal xaritasini o'zgartirish faqat ega va menejerga** (P3 integratsiya tuzatishi):
`tables.manage` kassir va ofitsiantda ham bor (POS'da stol tanlash, ko'chirish, birlashtirish uchun), shuning uchun
zal va stollarni yaratish, o'zgartirish, o'chirish va xaritani saqlash `tables.manage` **va** ega yoki menejer rolini
talab qiladi (boshqasiga 403). Ega `tables.manage` ni har doim ushlaydi; menejerdan ega uni olib qo'ysa, menejer ham
o'zgartira olmaydi. Ro'yxatlarni (`GET`) `tables.manage` bilan hamma ko'radi.

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /owner/halls?branch_id` | `tables.manage` | zallar (tartib bilan), har birida o'z xizmat haqi (`service_fee`, yo'q bo'lsa `null` — filialniki) va stollari |
| `POST /owner/halls`, `PATCH /owner/halls/{id}`, `DELETE /owner/halls/{id}` | `tables.manage` + ega yoki menejer | zal yoki zona; `is_active: false` — mavsumiy zona yopiq (xaritadan chiqadi, ochiq buyurtmalar qoladi); ochiq buyurtmali zal o'chmaydi (422 `hall_in_use`) |
| `GET /owner/dining-tables?branch_id&hall_id` | `tables.manage` | stol, xona, tapchanlar |
| `POST /owner/dining-tables`, `PATCH .../{id}`, `DELETE .../{id}` | `tables.manage` + ega yoki menejer | `kind` (`table`, `room`, `tapchan`), `seats`, `layout {x, y, w, h}`, `sort_order`, `is_active`, `min_spend` va `min_spend_mode` (`per_table` yoki `per_person`); nom filialda yagona; ochiq buyurtmali joy o'chmaydi (422 `table_in_use`) |
| `PUT /owner/dining-tables/layout {branch_id, tables: [{id, hall_id?, sort_order?, layout}]}` | `tables.manage` + ega yoki menejer | zal xaritasini bir martada saqlash; boshqa filial stoli bo'lsa hech narsa saqlanmaydi (422) |
| `GET /owner/room-tariffs?branch_id` | `settings.manage` | xona tariflari va filial kalendari (`weekend_days`, `holidays`; P3-26: `holidays` — `pos_settings.holidays` ning o'zi) |
| `POST /owner/room-tariffs`, `PATCH .../{id}`, `DELETE .../{id}` | `settings.manage` | xona puli: `dining_table_id` (bitta xona) yoki `table_kind` (+ ixtiyoriy `hall_id`), `day_type` (`weekday`, `weekend`, `holiday`), `price` (0 — tekin), `valid_from`/`valid_to` |
| `PUT /owner/room-tariffs/calendar {branch_id, weekend_days, holidays}` | `settings.manage` | dam olish kunlari (ISO: 1 — dushanba … 7 — yakshanba; standart 6 va 7) va bayramlar (`Y-m-d`; P3-26: filialning `pos_settings.holidays` iga yoziladi, boshqa sozlamalar o'zgarmaydi) |
| `GET /owner/auto-guest-items?branch_id`, `POST`, `PATCH .../{id}`, `DELETE .../{id}` | `settings.manage` | "choy-non" qoidasi: `product_variant_id`, `quantity_per_guest`, `hall_id` (ixtiyoriy), `is_active` |
| `PUT /owner/service-fees` + `hall_id` | `settings.manage` | zalning o'z xizmat haqi va joy narxi (VIP 15%, o'z-o'ziga xizmat zonasi 0%) |
| `DELETE /owner/service-fees/halls/{id}` | `settings.manage` | zal sozlamasini olib tashlash (filialniki qo'llanadi) |

### POS endpointlari (kassa va ofitsiant)

Oddiy xodim kirishi yoki terminaldagi PIN sessiyasi; filial — xodimniki (PIN sessiyasida terminalniki). Boshqa do'kon
yoki filial buyurtmasi — 404, boshqa filialda ochish — 403. Har o'zgartiruvchi so'rovda `Idempotency-Key` **majburiy**
(yo'q bo'lsa 428 `idempotency_key_required`); takror so'rov birinchi javobni qaytaradi. Buyurtmani o'zgartirishda
`version` (javobdagi oxirgi qiymat): boshqa qurilma o'zgartirib ulgurgan bo'lsa 409 `version_conflict` va
`data.version` — ilova buyurtmani qayta yuklaydi. Har javob — buyurtmaning to'liq ko'rinishi (pastda).

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /pos/floor?branch_id` | `orders.view` | zal xaritasi: zallar → joylar, har birida `status` va ochiq buyurtmalar (`queue_number` — qog'ozlardagi kunlik raqam); `untabled_orders` — stolsiz va olib ketish |
| `GET /pos/orders?scope=open&branch_id` | `orders.view` | ochiq buyurtmalar navbati — barcha kanallar (pastda) |
| `GET /pos/orders?scope=incoming&branch_id` | `orders.view` | P3-26: qabul qilinishini kutayotgan onlayn buyurtmalar (`new`; Telegram, ilova, agregator), eskisi birinchi. To'lovi hali kelmagan onlayn buyurtma bu yerda yo'q |
| `GET /pos/orders?scope=by_number&q&branch_id` | `orders.view` | L ko'rigi: istalgan kunda kassada to'langan (schyoti `paid`) buyurtma chekdagi raqami bo'yicha, kanali va holatidan qat'i nazar: buyurtma raqami yoki boshi (`#`, `-1` bo'lsa ham), fiskal chek raqami, oxirgi 60 kun navbat raqami; ko'pi bilan 50. Topilmasa va chek boshqa filialniki bo'lsa — bo'sh ro'yxat va `message` |
| `GET /pos/orders?scope=closed&business_date&branch_id&q` | `orders.view` | P3-26: bir biznes kunda yopilgan (to'langan) POS buyurtmalari, yangisi birinchi, ko'pi bilan 300 — qaytarish uchun ro'yxat (standart — filialning hozirgi biznes kuni). `q` (L ko'rigi, ko'pi bilan 32 belgi): qog'ozdagi raqam — `short_code` ning qismi (`#` bilan yoki usiz), `queue_number` (aynan) yoki `local_number` ning qismi — 300 tadan emas, butun kundan qidiriladi, aynan mos kelgani birinchi. Element `local_number` ni faqat offlayn raqam olgan buyurtmada beradi |
| `POST /pos/orders/{uuid}/accept {version?}` | `orders.manage` | P3-26: onlayn buyurtmani qabul qilish (`new` → `accepted`; mijozga xabar, oshxonaga tushadi). Qabul qilingan — 200 o'zgarishsiz; POS buyurtmasi — 422 `not_online_order` |
| `POST /pos/orders/{uuid}/reject {reason, cancel_reason?, approval_token?, version?}` | `orders.cancel` yoki `orders.manage` + menejer tasdig'i | P3-26: onlayn buyurtmani rad etish (`new` → `rejected`). `reason` — mijoz va ega o'qiydigan matn; `cancel_reason`: `customer_request`, `out_of_stock`, `store_closed`, `courier_unavailable`, `other` (standart). Tasdiqsiz — 403 `approval_required` |
| `POST /pos/orders/{uuid}/request-bill {version?, approval_token?}` | `orders.manage` (+ ofitsiant qoidasi) | P3-26: ofitsiantning "Schyot so'rash": `bill_requested_at`/`bill_requested_by`, `order.bill_requested` hodisasi. P6: filialda `pos_settings.auto_print_bill` yoqiq bo'lsa (standart) server schyotni o'zi tuzadi (bitta schyot; kerak bo'lsa eskirganini qayta tuzadi; buyurtma `version`i o'zgarmaydi, schyot "chiqarilgan" hisoblanmaydi va buyurtma qulflanmaydi) va `bill.print_requested` yuboradi; to'lanayotgan yoki bo'lingan buyurtmaga tegmaydi, schyot tuzib bo'lmasa (bo'sh, og'irlik kutilmoqda) so'rov baribir qabul qilinadi. Takroriy — 200 o'zgarishsiz, qayta chiqarilmaydi |
| `GET /pos/orders/{uuid}` | `orders.view` | bitta POS buyurtma |
| `POST /pos/orders {branch_id?, channel, table_id?, guests_count, waiter_id?, external_id?, note?, items?, send?}` | `orders.manage` | buyurtma ochish: `pos_hall` (stol, xona, tapchan yoki stolsiz) yoki `pos_takeaway` |
| `POST /pos/orders/{uuid}/rounds {version, items, fire_mode?, send?}` | `orders.manage` | yangi bosqich (`round_no`, kim qo'shdi, qachon) |
| `POST /pos/orders/{uuid}/send {version, item_ids?}` | `orders.manage` | oshxonaga yuborish |
| `POST /pos/orders/{uuid}/items/{id}/void {version, reason?, approval_token?, restock?}` | `orders.manage` (+ pastdagi qoida) | qatorni o'chirish ("O'CHIRILDI") |
| `POST /pos/orders/{uuid}/guests {version, guests_count}` | `orders.manage` | mehmonlar soni |
| `POST /pos/orders/{uuid}/move {version, table_id}` | `tables.manage` | boshqa stol yoki xonaga ko'chirish |
| `GET /pos/orders/{uuid}/merge-preview?source_uuid=` | `tables.manage` | L to'lqini: birlashtirishda nima yo'qoladi: `lost: {discount, discount_reason, waived[]: {charge, label, amount}}`, qabul qiluvchining o'z chegirmasi `discount: {before, after}`, `total_before`, `total_after`. Hech narsani o'zgartirmaydi |
| `POST /pos/orders/{uuid}/merge {version, source_uuid, source_version}` | `tables.manage` | ikkinchi buyurtmani shu buyurtmaga qo'shish; uning chegirmasi va olib tashlangan qatorlari o'tmaydi |
| `POST /pos/orders/{uuid}/items/{item}/move {version, quantity?, to_order_uuid \| to_table_id, guests_count?, approval_token?, ask_lost?}` | `tables.manage`; schyot chop etilgach + `orders.void_item` yoki tasdiq | L ko'rigi: bitta qator (yoki `quantity` qismi) boshqa ochiq zal buyurtmasiga yoki bo'sh stoldagi yangi hisobga; oshxonaga qayta yuborilmaydi, markasi qog'ozda bo'lgan sexlarga `moved` marka so'raladi (`GET /pos/kitchen-tickets`; ko'chirgan kassa printerga yetsa, u boshidan shu kassada: `taken_device`), chiqmagan marka taom bilan ko'chadi. `data`: `{source, target, item_id, source_closed, lost_discount, lost_waived[]}`: bo'shab yopilgan hisobning chegirmasi (foizlisi ham) va olib tashlangan haqlari (`{charge, label, amount}`) — yangi hisobga o'tmaydi, `pos.item_moved_out` jurnalida ham. `ask_lost: true` bo'lsa va shunday narsa yo'qoladigan bo'lsa hech narsa o'zgarmaydi: 409 `move_loses` + `merge-preview` javobi (`lost`, `discount`, `total_before`, `total_after`); rozi bo'lingach shu maydonsiz, yangi `Idempotency-Key` bilan qayta yuboriladi (tasdiq tokeni kuymaydi). `source_closed`: bo'shagan hisob yopildi yoki qolgani to'langan edi va hisob to'langan bo'lib yopildi (`source.status = delivered`; qator o'chirilganda ham shunday). Qatorda `moved_from` (oshxona chiptasida `split_from_id` ham). 409: `version_conflict`, `table_has_order`, `target_closed`, `paid_bill_affected`; 422: `quantity_invalid` (`available`), `weight_pending`, `not_divisible`, `same_order`, `same_table`, `table_occupied`, `table_inactive`, `already_void`, `banquet_order`, `move_not_allowed` |
| `POST /pos/orders/{uuid}/charges/{charge}/waive {version, reason, approval_token?}` | `orders.manage` + `orders.discount` yoki tasdiq | `service_charge`, `place_fee`, `room_fee` yoki `min_spend_topup` ni sabab bilan olib tashlash |
| `POST /pos/orders/{uuid}/charges/{charge}/restore {version}` | `orders.manage` | olib tashlangan qatorni qaytarish |
| `POST /pos/orders/{uuid}/items/{id}/served {version}` | `orders.manage` | taom mehmonga berildi (`ready` → `served`) |
| `POST /pos/orders/{uuid}/cancel {version, reason, approval_token?}` | `orders.cancel` yoki `orders.manage` + menejer tasdig'i | butun buyurtmani bekor qilish (pastda); P3-37: to'liq qaytarilgan yopiq buyurtmani ham |
| `POST /pos/orders/{uuid}/discount {version, kind, value, reason?, approval_token?}` | `orders.discount`, yoki `orders.manage` (kassir — o'z chegarasigacha, qolgani menejer tasdig'i bilan) | chegirma berish yoki olib tashlash (P3-37, pastda "Kassadagi chegirma va kassir huquqlari") |

O'zgartiruvchi har POS endpointi ixtiyoriy `approval_token` ham qabul qiladi (ofitsiant qoidasi, pastda).

**Ochish.** Xonada bir vaqtda bitta ochiq buyurtma (ikkinchisi 422 `table_occupied` — birlashtiring); stol va
tapchanda bir nechta. Yopiq zona yoki faol bo'lmagan joy — 422 `table_inactive`. `guests_count` zalda kamida 1.
`waiter_id` berilmasa, ochgan xodim ofitsiant bo'lsa — u. `external_id` — qurilmaning o'z raqami: shu raqam bilan
qayta yuborilsa o'sha buyurtma qaytadi. POS buyurtmasi `accepted` holatda ochiladi (`order_type`: zal — `dine_in`,
olib ketish — `pickup`); `user_id` — ochgan xodim (POS buyurtmasida mijoz akkaunti yo'q, unga Telegram xabari
bormaydi). Komissiya olinmaydi.

**Qatorlar** (`items[]`): `variant_id` (uuid), `quantity` (kg va kasr — menyu qadami va eng kam miqdori bilan,
[MENU.md](MENU.md)), `modifiers`, `note`, `seat_no`, `fire_mode` (`now` — keyingi yuborishda, `hold` — faqat id bilan
yuborilganda), `due_at` (oldindan buyurtma vaqti). Narx — kanal narxi (`pos_hall` / `pos_takeaway`). Stop-list,
filialda yashirilgan taom, qoldiq (faqat qoldiq hisobi yoqilgan variant; `stock: null` — hisobsiz, hech qachon rad
etilmaydi, [MENU.md](MENU.md)), qozon (`menu_batches`: ochiq qozondan `batch_consumption` bo'yicha ayiriladi,
soni yetmasa ham sotiladi, ochiq qozon bo'lmasa "tugadi") — 422. Fiskal rejimda MXIK'siz taom — 422 `mxik_missing` (P3-11).

**Choy-non.** Zal buyurtmasi ochilganda va mehmon qo'shilganda har mehmonga `quantity_per_guest` (donali taomda
yuqoriga yaxlitlanadi: 0.5 choynak × 3 mehmon = 2) avtomatik qator bo'lib qo'shiladi (ochishda 1-bosqichda,
keyin yangi bosqich sifatida). Zalning qoidasi filialning shu taom qoidasini almashtiradi. Mehmon kamaysa hech narsa
olib tashlanmaydi. Sotib bo'lmaydigan taom (stop-list, tugagan) jim o'tkazib yuboriladi.

**Oshxonaga yuborish.** `item_ids` siz — yuborilmagan hamma `now` qator; `item_ids` bilan — aynan shular (`hold`
qatorlar ham). P3-35: qator qo'shilganda (ushlab turilgan oldindan buyurtma ham) sexini oladi (`station_id`, P3-13
marshruti) — sex ekrani oldindan buyurtmani yuborilmasdan ko'radi; yuborishda sex qayta aniqlanadi va `sent_at`; birinchi yuborish buyurtmani
`preparing` qiladi. Yangi qator yo'q — 422 `nothing_to_send`. Oshxona ekrani (`GET /staff/kitchen/tickets`) POS
qatorini faqat yuborilgandan keyin (o'chirilgani ham — `void`) yoki `hold` + `due_at` bo'lsa (oldindan buyurtma
navbati) ko'radi; yuborilmagan qatorni "tayyor" deb bo'lmaydi (422 `kitchen_status`). POS qatorini qaytarish
(`recall`) uni `sent` ga qaytaradi.

**Qator holati** (`kitchen_status`): POS qatori `pending` (faqat buyurtmada) → `sent` → `ready` → `served`; `void` —
o'chirilgan. Onlayn buyurtma qatorlari avvalgidek `pending` → `ready`. Xodim buyurtmasi va oshxona chiptasida POS
qatorida qo'shimcha `round_no`, `fire_mode`, `station_id`, `sent_at`, `due_at`, `seat_no`, `note`, `voided_at`,
`void_reason` va (P3-35) `product_id`, `category_id` — taomning mahsuloti va kategoriyasi (o'chirilgan bo'lsa ham):
sexi yo'q qatorni ekran bootstrap'ning `station_routes` bo'yicha yo'naltiradi (onlayn qator shakli o'zgarmagan).

**O'chirish.** Oshxonaga yuborilmagan qator — `orders.manage`, sabab ixtiyoriy, qoldiq va qozon ulushi qaytadi.
Yuborilgan qator yoki schyot chiqarilgan (`bill_locked_at`, P3-18) buyurtma — `reason` majburiy va `orders.void_item`
yoki menejer tasdig'i (`approval_token`, `POST /pos/approvals`); yo'q bo'lsa 403 `approval_required`, yaroqsiz bo'lsa
403 `approval_invalid` (yoki P3-18 sababi: `approval_expired`, `approval_used`, ...). Yuborilgan qatorning ulushi
faqat `restock: true` bo'lsa qaytadi (pishmagan bo'lsa). Allaqachon o'chirilgan — 422 `already_void`.

**To'lovi boshlangan schyot** (P3-35). O'chirish, mehmon soni, ko'chirish, birlashtirish yoki xizmat qatorini olib
tashlash to'langan (yoki to'lovi olingan) schyotdagi qatorni yoki xizmat haqi ulushini kamaytirsa — 409
`paid_bill_affected` (`data.bills_reason`: `bills_out_of_date` yoki `discount_exceeds_lines`), hech narsa
o'zgarmaydi: avval o'sha to'lovni qaytaring (`POST /pos/refunds`). Shu tufayli buyurtma "to'lab ham, bekor qilib ham
bo'lmaydigan" holatga tushmaydi.

**Ko'chirish va birlashtirish.** Ko'chirishda yangi zalning xizmat haqi, yangi joyning xona puli va minimal summasi
qo'llanadi (kun turi — buyurtma ochilgan biznes kun bo'yicha); band xonaga — 422 `table_occupied`, o'sha stolga — 422
`same_table`, olib ketish — 422 `not_hall_order`. Birlashtirishda `source_uuid` qatorlari bosqichlari bilan (targetdan
keyin) ko'chadi, mehmonlar qo'shiladi, manba buyurtma `canceled` bo'ladi (izoh: "#… buyurtmasiga qo'shildi", stok
qaytmaydi — qatorlar yashashda davom etadi). Ikkalasi bitta filialning ochiq zal buyurtmasi, schyot chiqmagan
(422 `bill_locked`), to'lovsiz (422 `has_payments`); boshqa filial — 422 `merge_not_allowed`. P3-35: manba bronning
buyurtmasi bo'lsa **bron va avans targetga o'tadi** (`orders.booking_id`, `bookings.order_id`,
`booking_payments.order_id`; audit `booking.order_merged`, `booking.changed`): targetning schyoti avansni oladi, bron
target yopilganda yakunlanadi. Ikkalasi boshqa-boshqa bronniki — 422 `merge_bookings_conflict`. L to'lqini: manbaning
chegirmasi va olib tashlangan qatorlari o'tmaydi (audit `pos.orders_merged`: `source_discount`, `source_waived`).

Yopilgan yoki bekor qilingan buyurtma — 422 `order_closed`; Telegram yoki mobil buyurtma — 422 `not_pos_order`.

**Ochiq buyurtmalar navbati** (P3 integratsiya tuzatishi; POS_SPEC 2.5). `GET /pos/orders?scope=open` — filialning
(standart: xodimniki, PIN sessiyasida terminalniki; `branch_id` bilan boshqasi, ruxsat bo'lsa) hamma ochiq
buyurtmasi, eskisi birinchi, ko'pi bilan 300: POS buyurtmalari (`accepted`, `preparing`, `ready`, yopilmagan —
to'langan, lekin cheki kutilayotgani ham) va qabul qilingan onlayn buyurtmalar (Telegram, mobil, agregator:
`accepted`, `preparing`, `ready`; `new` holatdagilar emas). Har birida `uuid`, `short_code`, `status`, `channel`,
`type`, `version`, `hall`, `table` (`{id, name, kind}`), `hall_ref`, `table_ref`, `guests_count`, `waiter`,
`items_count` (o'chirilmagan qatorlar), `subtotal`, `total_price`, `payment_status`, `bill_locked`,
`fiscal_pending` (schyot to'langan, cheki `pending`/`failed` — "fiskal kutmoqda"), `booking_id`, `opened_at`,
`updated_at`. `scope` hozircha faqat `open` (boshqasi 422).
`awaits_seen: true` (Phase 8, faqat `open` da) — onlayn to'langan buyurtmaning hamkor ilovasidagi signalini hali hech kim ko'rmagan
(`kind: seen`, holati `ringing` yoki `expired`, javobsiz): kassa "Ko'rdim" tugmasini shu paytda ko'rsatadi
(`POST /pos/order-alerts/{order_uuid}/ack`). Boshqa hamma holatda bu kalit **yo'q**.
`till_payable: true` (L ko'rigi) — onlayn naqd olib ketish buyurtmasi, puli kassada olinadi: kassa "Pulni olish" ni ko'rsatadi. Boshqa holatda
kalit yo'q. Topshirilgan buyurtmada kalit topshirilgan biznes kuni (`orders.pickup_handed_at`) turadi. Puli olingan, faqat fiskal cheki kutilayotgan buyurtmada ham kalit yo'q (`fiscal_pending: true`).
`till_refund_due: "226000.00"` (faqat onlayn naqd olib ketish) — kassa pulini olgan buyurtma bekor qilingan, rad etilgan yoki qaytarilgan, shuncha puli
hali mijozga qaytarilmagan; boshqa holatda kalit yo'q. Mijozning `GET /orders` ida shu payt `refund: {refund_by, returned}`: `store_cash` (naqd olingan)
yoki `store_own_account` (karta, QR, aralash), `returned` hammasi qaytgach `true`. `GET /pos/queue`, `.../ready`, `.../handed` da va `GET /staff/orders*` da `till_unpaid: true` — shunday buyurtmaning puli hali
olinmagan **va** filialda ochiq smena bor (faqat aytiladi, hech bir amalni to'smaydi; mijoz ekranida yo'q). Kim, qayerdan ko'rmasin, ro'yxatning `ETag` i o'zgaradi.

**Berildi.** `POST /pos/orders/{uuid}/items/{id}/served` — oshxona "tayyor" degan qator (`ready`) yoki ekransiz sexga
yuborilgan qator (`sent`, masalan choy) `served` bo'ladi; `kitchen.item_status_changed` yuboriladi. Yuborilmagan yoki
o'chirilgan qator — 422 `item_not_ready`, ikkinchi marta — 422 `already_served`.

**Butun buyurtmani bekor qilish.** `POST /pos/orders/{uuid}/cancel {version, reason, approval_token?}` — `reason`
majburiy; `orders.cancel` (ega, menejer) yoki menejerning `orders.cancel` uchun bir martalik tasdig'i (yo'q bo'lsa 403
`approval_required`). Buyurtmada to'lov bo'lsa — **409 `has_payments`** (`data.paid_amount`): avval to'lovni
qaytaring (`POST /pos/refunds`, qaytarish cheki bilan). Bekor qilishda: buyurtmadagi har qator `void` bo'ladi (sabab
— bekor qilish sababi) — oshxonaga yuborilganlari uchun sexga "O'CHIRILDI" (`kitchen.item_status_changed`, ulushi
qaytmaydi — pishgan), yuborilmaganlarining qoldig'i va qozon ulushi qaytadi; ochiq yoki chiqarilgan schyotlar `void`;
buyurtma `canceled` (stol yoki xona bo'shaydi), `cancelled_by` — xodim; bron buyurtmasi bo'lsa bron `completed`
bo'ladi, avanslari `taken` qoladi — keyin qaytariladi yoki ushlab qolinadi (P3-17). Jurnal `pos.order_cancelled`
(summa, sabab, kim tasdiqladi, nechta qator), egaga xabar. `ready` holatdagi olib ketish buyurtmasini ham bekor qilish
mumkin. P3-37: **yopilgan** buyurtma faqat har bir to'lovi to'liq qaytarilgan bo'lsa (`payment_status = refunded`,
`paid` to'lov qolmagan) bekor qilinadi — o'sha ruxsat va tasdiq bilan; holati `canceled`, `closed_at` qoladi, qatorlari
va to'langan schyotlari o'zgarmaydi, yangi chek chiqmaydi (qaytarish cheklari bor), jurnalda `after_refund: true`. To'lovi olingan smena yopilgan bo'lsa — 409
`sale_shift_closed`: yopilgan kun o'zgarmaydi, buyurtma `refunded` bo'lib qoladi; `GET /pos/orders/{uuid}/bills` da `order.cancel_after_refund: false`
(shu holatda; boshqa payt `true`), kassa tugmani ko'rsatmaydi. Ochiq buyurtma bekor qilinsa, kecha to'langan qatorlari kechagi foyda
va top taomlarda qoladi (smena yopilgandan keyin `voided_at`).
Boshqa har qanday yopiq yoki bekor qilingan buyurtma — 422 `order_closed`.

**Ofitsiant qoidasi** (POS_SPEC 11). Roli ofitsiant bo'lgan xodim faqat **o'z** buyurtmasini o'zgartiradi
(`waiter_id` — u). Ofitsianti yo'q buyurtma uning birinchi o'zgarishida (odatda bosqich qo'shishda) unga o'tadi.
Boshqa ofitsiantning buyurtmasi — ega yoki menejerning `orders.manage` uchun bir martalik tasdig'i bilan
(`approval_token`); yo'q bo'lsa 403 `approval_required` (`data.permission: "orders.manage"`, `data.waiter_id`),
kassir yoki boshqa ofitsiant tasdiqlasa — 403 `approver_not_allowed`. O'z ruxsati uchun tasdiq talab qiladigan amal
(yuborilgandan keyin o'chirish, xizmat qatorini olib tashlash, bekor qilish) menejer tasdig'i bilan bo'lsa, ikkinchi
tasdiq kerak emas. Qoida bosqich, yuborish, o'chirish, mehmonlar, ko'chirish, birlashtirish (ikkala buyurtma),
xizmat qatorlari, "berildi", bekor qilish va schyot (tuzish, chiqarish) uchun. Ega, menejer va kassirga ta'sir qilmaydi.

**Egaga ogohlantirishlar (R20).** Do'konning admin chatiga va har egaga — xabar turi `pos_alerts` (Telegram va push,
egasining `/me/notification-preferences` sozlamasi bo'yicha, [PUSH.md](PUSH.md)), o'zgarish saqlangandan keyin.
Chegaralar filialning `pos_settings.alerts` da (P3-13; `null` — o'chiq): oshxonaga yuborilgan qator `void_amount` dan
qimmat o'chirilsa; xizmat qatori (xona puli, minimal summa farqi, xizmat haqi, joy narxi) olib tashlansa — har doim;
buyurtma bekor qilinsa — har doim (bron avansi qolgan bo'lsa, u ham yoziladi); zal buyurtmasi `open_room_hours` dan
uzoq ochiq bo'lsa — har buyurtmaga **bir marta** (`pos:alert-long-open`, har 10 daqiqada; `orders.long_open_alerted_at`).
`discount_percent` — chegirma endpointi qo'shilganda (hozir POS'da chegirma endpointi yo'q). Avans qaytarish va ushlab
qolish, nasiya xabarlari P3-17 dan (xuddi shu kanal bilan).

### Xona puli, minimal summa va xizmat haqi

Har qator, mehmon, stol yoki chegirma o'zgarishida qayta hisoblanadi va buyurtmaga yoziladi
(`App\Domain\Pos\Orders\PosChargesCalculator`):

```
taomlar           = o'chirilmagan qatorlar yig'indisi                       (subtotal)
chegirmadan keyin = max(0, taomlar − discount)
xizmat haqi       = chegirmadan keyin × foiz, butun so'm      (service_charge_amount; zal → filial → do'kon foizi)
joy narxi         = mavjud sozlama: kishi boshiga × mehmon yoki stol uchun              (place_fee_amount)
xona puli         = joyning tarifi, buyurtma ochilgan biznes kun turi bo'yicha           (room_fee_amount)
minimal summa     = bronning min_spend i (buyurtma brondan: orders.booking_id), bo'lmasa joyning min_spend i
                    (per_person bo'lsa × mehmon)
qo'shimcha        = max(0, minimal summa − chegirmadan keyin), butun so'm                 (min_spend_topup_amount)
jami              = chegirmadan keyin + xizmat haqi + joy narxi + xona puli + qo'shimcha  (total_price)
```

- **Savdo kuni** — do'kon vaqt zonasida, filialning `business_day_starts_at` (standart 05:00) dan: yakshanba 03:30
  shanba kuniga tegishli. **Kun turi:** bayram (filialning yagona ro'yxati `pos_settings.holidays`, P3-26), dam olish kuni
  (`weekend_days`), aks holda hafta ichi.
- **Tarif tanlash:** eng aniqi — joyning o'zi, keyin zaldagi joy turi, keyin filialdagi joy turi; har darajada
  bayramning o'z narxi bo'lmasa — dam olish kuni narxi, u ham bo'lmasa — hafta ichi narxi. Tarif yo'q — xona puli 0.
- **Minimal summa** — buyurtma brondan ochilgan bo'lsa (`orders.booking_id`: "Keldi", yoki birlashtirishda bron shu
  buyurtmaga o'tgan), mehmon bilan kelishilgan **bronning o'z `min_spend` i** (butun bron uchun, mehmonga
  ko'paytirilmaydi) — joyniki undan katta yoki kichik bo'lsa ham. Bronda yo'q (yoki 0) bo'lsa — joyniki
  (`dining_tables.min_spend`, `per_person` bo'lsa × buyurtmadagi mehmon). Bu bron tasdig'idagi "Minimal summa"
  bilan bitta qoida (`DiningFeeCalculator::minimumSpend`): mehmonga aytilgani hisobga tushadi. `charges.min_spend` —
  amaldagi summa; farq qatori fiskal chekda "Minimal summaga qo'shimcha" bo'lib chiqadi.
- Xona puli va joyning minimal summasi faqat `pos_hall` va stol bilan (bronning minimal summasi `pos_hall` da stolsiz
  ham); xizmat haqi va joy narxi sozlamadagi kanallar bo'yicha (standart faqat `pos_hall`). Telegram va mobil
  buyurtmaga hech qachon qo'llanmaydi.
- Olib tashlangan qator 0 bo'ladi; `charges.waived` va `charges.waivers` (kim, sabab, kim tasdiqladi) ko'rsatadi.

**Javob shakli** (har POS endpointi): `uuid`, `short_code`, `status`, `channel`, `type`, `version`, `hall`, `table`
(`{id, name, kind}`), `guests_count`, `waiter`, `opened_by`, `device_id`, `booking_id`, `bill_locked`, `opened_at`,
summalar (`subtotal`, `discount`, `service_charge_amount`, `place_fee_amount`, `room_fee_amount`,
`min_spend_topup_amount`, `total_price`), `charges` (`service_charge_percent`, `room_tariff_id`, `business_date`,
`day_type`, `min_spend`, `waived`, `waivers`, `total`), `rounds` va `items` (har qator: `round_no`, `added_by`,
`added_at`, `fire_mode`, `due_at`, `seat_no`, `note`, `kitchen_status`, `station_id`, `sent_at`, `ready_at`,
`voided_at`, `voided_by`, `void_reason`, narxlar).

### Zal xaritasi holatlari

`free` — bo'sh; `reserved_soon` — bo'sh, bron bir soat ichida boshlanadi (`reservation`); `occupied` — ochiq buyurtma;
`overdue` — buyurtma filial chegarasidan uzoq ochiq (`pos_settings.alerts.open_room_hours`, standart 6 soat);
`bill_printed` — schyot chiqarilgan (mehmonlar to'lamoqda). Har buyurtmada `opened_at`, `open_minutes`,
`guests_count`, `waiter`, `total_price`, `items_count`, `unsent_count`, `version`. Yopiq zona va faol bo'lmagan joy
ochiq buyurtmasi bo'lmasa ko'rinmaydi.

P3-26: buyurtmada `ready_count` (oshxona tayyor degan, hali berilmagan qatorlar), `unsent_count` (oshxonaga
yuborilmagan qatorlar), `bill_requested` va `bill_requested_at`; joyda `bill_requested` (biror buyurtmasi schyot
so'ragan va schyoti hali chiqarilmagan — holat qiymatlari o'zgarmagan, bu alohida belgi). `reservation` da
`contact_name` va `contact_phone` — faqat `orders.manage` yoki `bookings.manage` huquqi borlarga (boshqalarga `null`).
`layout` — to'r katakchalari (bootstrap'dagi kabi, web panel 40×24).

`GET /pos/orders` qatorlarida P3-26 dan `bill_requested` va `online`: onlayn buyurtmaning doska kartochkasi
(`GET /staff/orders/{uuid}` shaklida: taomlar, to'lov; mijoz va manzil — `orders.manage` bilan), POS buyurtmasida `null`.
`GET /pos/orders/{uuid}` da `bill_requested_at`, `booking_uuid` va `deposit_available` (bronning ishlatilmagan avansi).

### Real-time

`private-pos-branch.{branchId}` (va `branch`, `store`): **`order.items_changed`** — bosqich qo'shildi, yuborildi,
o'chirildi, mehmonlar, ko'chirish, birlashtirish, xizmat qatori o'zgardi:
`{order: {...}, version, table_id, change, item_ids}` (`change`: `round_added`, `sent`, `voided`, `guests_changed`,
`moved`, `merged`, `item_moved` (ikkala buyurtmada), `charges_changed`, `served`, `cancelled`). P3-35: `send: true` bilan qo'shilgan bosqich ikki xabar
beradi: avval `round_added` (bosqichning hamma qatorlari), keyin `sent` (yuborilganlari), ikkalasi bitta `version` bilan
(oflayn sinxronlangan bosqich ham). P3-26: **`order.bill_requested`** — ofitsiant schyot
so'radi (`{order, version, table_id, bill_requested_at, requested_by}`). Ochishda `order.created`, birinchi yuborishda va birlashtirilgan manba
buyurtmada `order.status_changed`, yuborilgan qator o'chirilganda `kitchen.item_status_changed` (`void`). Faqat id va
holat: ilova buyurtmani (`GET /pos/orders/{uuid}`) yoki xaritani qayta so'raydi.

### Jurnal

`pos.order_opened`, `pos.round_added`, `pos.items_sent`, `pos.item_voided` (sabab, summa, kim tasdiqladi),
`pos.guests_changed`, `pos.order_moved`, `pos.orders_merged`, `pos.item_moved_out`, `pos.item_moved_in`, `pos.charge_waived`, `pos.charge_restored`,
`pos.item_served`, `pos.order_cancelled`, `pos.bill_requested` (P3-26);
boshqaruv: `pos.hall_*`, `pos.table_*`, `pos.layout_saved`, `pos.room_tariff_*`, `pos.room_calendar_changed`,
`pos.auto_guest_item_*`. Terminal (qurilma) har yozuvda.

Testlar: `tests/Feature/PosOrderFlowTest.php`, `PosChargesTest.php`, `PosHallManagementTest.php`,
`PosHallIsolationTest.php`, `PosOrderIntegrationFixesTest.php` (bekor qilish, navbat, "berildi", ofitsiant qoidasi,
ogohlantirishlar, zal xaritasi huquqi, prune), `PosChoyxonaEveningEndToEndTest.php` (hamma haqiqiy amalga oshirish
bilan to'liq kechqurun: bron → avans → keldi → bosqichlar → bo'lingan schyot → sotuv cheklari → nasiya → X → Z;
fiskal rejim o'chiq, MXIK'siz menyu bilan ham).

## 2-to'lqinda topilgan POS kamchiliklari (P3-26)

Kassa, ofitsiant, KDS, web panel va Mini App ishlaganda topilgan backend bo'shliqlari yopildi va mijozlardagi
aylanma yo'llar olib tashlandi. Tafsilotlar tegishli bo'limlarda ("P3-26" belgisi bilan):

- **Fiskal chek kassaga** — `fiscal.receipt` (to'lov, qaytarish, avans, qarz to'lovi) va `GET /pos/fiscal-receipts/{uuid}`.
- **Buyurtmalar** — `scope=incoming|closed`, `POST /pos/orders/{uuid}/accept|reject|request-bill`, `order.bill_requested`,
  `booking_uuid`/`deposit_available`, zal xaritasida `ready_count`, `unsent_count`, `bill_requested`, bron kontakti.
- **Oshxona** — `due_at` li ushlab turilgan qatorni oldindan "tayyor"; `GET /staff/kitchen/tickets?canceled_within=`.
- **Sozlash** — `products.quick_add`, bootstrap `quick_items`, turlangan `GET /pos/catalog`, `PATCH /owner/products/{id}/fiscal`,
  yagona bayramlar ro'yxati (`pos_settings.holidays`).
- **Smena** — ega/menejer uchun `GET /pos/shifts/current?branch_id`, kassa harakatida `{id, name}`.
- **Nasiya** — kassir hisob ochish/o'zgartirishda menejer `approval_token` i.
- **Umumiy** — 422 da `data.reason = "validation"`, OpenAPI'da hamma `Idempotency-Key` sarlavhalari va POS shakllari
  (bootstrap, katalog, X/Z hisobot, sex/printer/yo'naltirish tanalari, avans qaytarish va bron tasdiqlash tanalari),
  bron qatorida `product_variant_uuid`.

Migratsiyalar (qo'shimcha, qaytariladigan): `2026_10_27_100100_add_bill_requested_to_orders_table`,
`2026_10_27_100200_add_quick_add_to_products_table`, `2026_10_27_100300_move_room_calendar_holidays_to_pos_settings`.

Keyinga qoldirildi: tez-tez sotiladigan taomlar ("Tez-tez") — hozircha qurilmaning o'z hisobi.

Testlar: `tests/Feature/PosBackendGapsOrdersTest.php`, `PosBackendGapsKitchenTest.php`, `PosBackendGapsSetupTest.php`,
`PosBilling/PosFiscalSnapshotTest.php`, `PosBilling/PosBackendGapsShiftsTest.php`,
`PosBooking/PosBookingFiscalSnapshotTest.php`, `ApiDocsSpecTest`.

## Internetsiz rejim (P3-31)

Kassa internet yo'qligida cheklangan rejimda ishlaydi (POS_SPEC §5): amallar qurilmadagi navbatga yoziladi va aloqa
tiklanganda `POST /pos/sync` bilan tartib bo'yicha yuboriladi. Server haqiqat manbai, lekin bo'lib o'tgan sotuv va
olingan pul hech qachon rad etilmaydi.

| Metod | Yo'l | Kim | Vazifasi |
|---|---|---|---|
| POST | `/pos/sync` | kassa terminali (`auth:device`) | navbatdagi amallar to'plami (≤ 50) |
| GET | `/pos/sync/status` | kassa terminali | aloqa tekshiruvi, navbat hisoboti, shu kassaning xatolari |
| GET | `/pos/sync/errors` | xodim, `orders.view` | "Tekshiriladigan yozuvlar" ro'yxati |
| POST | `/pos/sync/errors/{opId}/resolve` | xodim, `orders.cancel` | xatoni "hal qilindi" yoki "yopildi" deb belgilash |

Terminal so'rovlari `throttle:pos-sync` (qurilmaga daqiqada 120) bilan. Faqat POS turidagi terminal tokeni sinxronlaydi,
aks holda 403 `terminal_required`.

### POST /pos/sync

`Idempotency-Key` ixtiyoriy (har amal o'z `op_id` si bilan baribir idempotent).

```json
{
  "sent_at": "2026-10-22T18:00:05Z",
  "queue": {"size": 12, "oldest_at": "2026-10-22T16:41:00Z"},
  "operations": [
    {"op_id": "uuid", "seq": 41, "type": "order.open", "occurred_at": "2026-10-22T16:41:00Z",
     "staff_id": 7, "payload": {"order": "uuid", "local_number": "K1-0041", "channel": "pos_hall", "table_id": 3,
     "guests_count": 4, "items": [...], "send": true, "menu_taken_at": "2026-10-22T08:00:00Z"}}
  ]
}
```

- `operations` — 1…50 ta; `op_id` (UUID) va `seq` to'plam ichida takrorlanmaydi. Server ularni `seq` bo'yicha
  tartiblab birma-bir qo'llaydi, har biri o'z tranzaksiyasida.
- `staff_id` — amalni bajargan xodim: shu do'kon/filialda kassa roli, shu kassada 36 soat ichida PIN bilan kirgani
  (`staff.session_started` auditi) va amal uchun huquq tekshiriladi. Bo'lmasa amal `rejected`
  (`staff_invalid`, `staff_not_signed_in`, `permission_denied`). **Bloklangan foydalanuvchi** (`users.blocked_at`)
  sinxronlash orqali hech narsa qila olmaydi: pul bo'lmagan har bir amali `rejected` `staff_invalid` (M5 S2); u olgan
  to'lov (`bill.pay`) pastdagi `staff_unverified` yo'li bilan baribir yoziladi. 36 soat amalning o'z vaqtidan
  o'lchanadi, `order.discount` da esa server qabul qilgan vaqtdan.
- `sent_at` — qurilma soati; server farqni hisoblaydi (`clock_skew_seconds`), 300 soniyadan oshsa `clock_warning`.
- `clock_offset_seconds` (ixtiyoriy, butun son; audit F9) — kassa `sent_at` ni olish uchun planshet soatiga qo'shgan
  farq (`sent_at` minus planshet soati). O'rgangan server vaqti bilan ishlaydigan kassa yuboradi: javobdagi
  `clock_skew_seconds` va amal vaqtlarini tuzatish `sent_at` bo'yicha qoladi, `clock_warning` va qurilmaning
  `device.clock_skew_seconds` i (panel, administrator) esa planshetning haqiqiy farqi (farq + `clock_offset_seconds`).
  Maydon bo'lmasa — avvalgidek.
- `queue` — qurilmadagi navbat holati: menejer paneli uchun `devices.sync_pending_ops`, `sync_oldest_op_at`.

Amal turlari va `payload`:

| Tur | Huquq | Payload |
|---|---|---|
| `order.open` | `orders.manage` | `order` (qurilma UUID'si → `external_id`), `local_number`, `channel` (`pos_hall`/`pos_takeaway`), `table_id?`, `guests_count?`, `waiter_id?`, `note?`, `items?`, `send?`, `menu_taken_at?` |
| `order.round` | `orders.manage` | `order`, `items`, `send?`, `menu_taken_at?` |
| `order.send` | `orders.manage` | `order`, `lines?` (qator id'lari; bo'lmasa hamma yuborilmagan "hozir" qatorlar). X to'lqini 2-bosqich (R1): "Keldi"da belgilangan (`unavailable_reason`) qator hali ham mavjud bo'lmasa yuborish yo'qolmaydi — qolgan qatorlar oshxonaga ketadi, amal `conflict` / `item_unavailable` (`refs.flags[]`: `flag`, `item_id`, `line`, `name`, `message`; `refs.sent` — ketgan qator id'lari). Shu orada boshqa stolga ko'chirilgan va u yerda ham hali yuborilmagan taom "bajarildi" deyilmaydi: hech narsa ketmagan bo'lsa `rejected` / `line_moved`, qolganlari ketgan bo'lsa `conflict` / `line_moved` (`refs.flags[]`, xabarda yangi stoli). Qatorning **bir qismi** ko'chgan bo'lsa ham shunday (`flags[].part: true`, xabarda nechtasi); qurilma ko'chirishdan xabardor bo'lsa (`base_version` undan keyingi) aytilmaydi. Ko'chib, yana shu stolga qaytgan taom shu yerda yuboriladi va aytilmaydi (qaytgan qism qatori nomi bilan so'ralganda ham u bilan ketadi, qatorning qolgani boshqa stolda turgan bo'lsa ham) |
| `order.void` | `orders.manage` | `order`, `line`, `reason?`. Qatorning bir qismi shu orada boshqa stolga ko'chirilgan (va u yerda hali yuborilmagan) bo'lsa, bu yerda qolgani o'chadi, amal `conflict` / `line_moved` (`refs.flags[]`: `part: true`, `voided: true`; xabarda qismning yangi stoli). Qurilma bilmagan holda (`base_version`) ko'chib, shu buyurtmaga alohida qator bo'lib qaytgan qism qator bilan birga o'chadi (qatorning o'zi boshqa stolda qolgan bo'lsa ham: u xabarda aytiladi); qaytgan qism oshxonaga yuborilgan yoki puli olingan bo'lsa o'chmaydi (qatorning qolgani o'chadi), `line_moved` bilan aytiladi |
| `order.served` | `orders.manage` | `order`, `line` |
| `bill.create` | `orders.manage` + `pos.take_payment` | `order`, `bill` (qurilma UUID'si), `expected_total?` |
| `bill.pay` | `pos.take_payment` | `order`, `bill`, `shift_uuid?`, `tenders`: `[{tender: cash\|card, amount, tendered_amount?, card_type?, transaction_id?}]` |
| `order.close` | `pos.take_payment` | `order` |
| `order.course_send` (P6-21) | `orders.manage` | `order`, `course_no` — kursning ushlab turilgan qatorlari; yuboriladigani qolmagan — `applied`, `refs.sent: []`. Kursning shu orada boshqa stolga ko'chirilgan, u yerda hali yuborilmagan taomi (yoki qismi) `order.send` dagidek aytiladi: qolganlari ketgan bo'lsa `conflict` / `line_moved`, bu yerda hech narsa qolmagan bo'lsa `rejected` / `line_moved` |
| `order.weight` (P6-25) | `orders.manage` | `order`, `line`, `quantity` — haqiqiy og'irlik; serverda shu orada tortilgan — `rejected` `line_weighed` |
| `order.discount` (M5 S2) | `orders.discount` yoki `orders.manage` (onlayn yo'ldagidek; qolganini chegirma qoidasi hal qiladi) | `order`, `kind` (`percent`/`amount`), `value` (`"10"`, `"50000.00"`; `"0"` — chegirmani olib tashlash), `reason` (majburiy, `value` 0 dan tashqari), `expected_discount?` (kassa hisoblagan summa), `staff_continued?` (`true` — rad etiladi) — "Internetsiz chegirma" bo'limiga qarang |

`order` va `bill` — qurilma bergan UUID yoki serverdagi UUID (onlayn ochilgan buyurtma). `items[]` — onlayn
buyurtmadagi kabi qator, qo'shimcha: `line_id` (qurilma UUID'si → `order_items.client_line_id`), `unit_price`
(qurilma ko'rgan narx), `modifiers[].price_delta`. Har amalda ixtiyoriy `idempotency_key` — uzilishdan oldin yuborilgan
onlayn so'rovning kaliti: server o'sha so'rovni bajargan bo'lsa amal qayta qo'llanmaydi, o'sha natija qaytadi.

Javob (200):

```json
{"server_time": "...", "clock_skew_seconds": 4, "clock_warning": false, "stopped_at": null,
 "results": [{"op_id": "uuid", "seq": 41, "type": "order.open", "status": "applied", "reason": null,
   "message": null, "duplicate": false,
   "refs": {"order_uuid": "...", "order_version": 3, "local_number": "K1-0041", "items": {"<line_id>": 812}}}],
 "device": {"uuid": "...", "name": "Kassa 1", "prefix": "K1", "last_seq": 41, "pending_ops": 0, "oldest_op_at": null,
   "reported_at": "...", "clock_skew_seconds": 4, "clock_warning": false}}
```

- `status`: `applied`, `conflict` (qo'llandi, lekin menejer ko'rishi kerak — `refs.flags`), `rejected` (qo'llanmadi,
  "Tekshiriladigan yozuvlar"ga tushadi; `reason` va o'zbekcha `message`).
- Bir `op_id` ikkinchi marta kelsa — saqlangan natija `duplicate: true` bilan (javob yo'qolgan holat).
- `refs`: `order_uuid`, `order_version`, `local_number`, `items` (qator id → server id), `bill_uuid`, `bill_total`,
  `payments`, `fiscal_status`, `sent`, `closed`, `flags`.
- `stopped_at` — bazaning vaqtinchalik xatosi (deadlock, serializatsiya, ulanish uzilishi, qulf kutish) tufayli
  to'xtagan `seq`: shu va keyingi amallar javobda yo'q, navbatda qoladi. P3-35: amalning o'z mazmuni sabab bo'lgan xato
  (ustunga sig'maydigan qiymat va h.k.) navbatni to'xtatmaydi — amal `rejected` `invalid_payload` (pul amali —
  `payment_unallocated` sifatida yoziladi, u ham bo'lmasa `rejected`); noto'g'ri sana (`menu_taken_at`,
  `queue.oldest_at`) e'tiborsiz qoldiriladi, qatorning noto'g'ri `due_at` i — `rejected` `invalid`.
- P3-35: karta to'lovida `transaction_id` 64 belgigacha qisqartiriladi, noma'lum `card_type` — `other`; summa ko'pi
  bilan 9 999 999 999.99 (aks holda `amount_invalid`).
- 409: `sync_in_progress` (shu kassaning boshqa so'rovi ketyapti), `op_id_conflict` (amal raqami boshqa qurilmaniki),
  `seq_reused` (shu `seq` boshqa amalga berilgan).

Rad etish sabablari (`reason`): `order_not_found`, `order_closed`, `line_not_found`, `line_moved` (taom shu orada boshqa
hisobga ko'chirilgan: xabarda stoli; oshxonaning "tayyor"i esa taom ortidan boradi), `line_sent` (o'chirilayotgan qator
shu orada oshxonaga ketgan), `bill_not_found`, `bill_paid`, `bill_void`, `items_required`, `tenders_required`,
`tender_not_offline` (oflayn faqat naqd va karta), `amount_invalid`, `channel_invalid`, `type_unknown`,
`terminal_without_branch`, `variant_not_found`, `modifier_not_found` (P3-35: qo'shimcha bu do'konniki emas),
`invalid_payload` (P3-35), `discount_not_allowed` (M5 S2), xodim sabablari.

### Ziddiyat qoidalari

- **Bir amal ikki marta** (`op_id`) yoki **bir buyurtma ikki marta** (`external_id`) — bir marta qo'llanadi.
- **Buyurtma versiyasi** solishtirilmaydi (oshxona "tayyor"i ham versiyani oshiradi): amal mazmunan sig'masa rad
  etiladi — buyurtma yopilgan/bekor qilingan, qator shu orada yuborilgan yoki o'chirilgan.
- **Joy band** (`table_occupied`, `table_inactive`, `table_missing`) — mehmonlar xizmat olgan: buyurtma joysiz
  ochiladi, `conflict`.
- **Narx** (P3-35) — qurilma narxi (taomniki va qo'shimchaniki) faqat taom yoki qo'shimcha **menyu nusxasi olingan
  paytdan (`menu_taken_at`; bo'lmasa 24 soat oldindan) hozirgacha** shu narxda bo'lgan bo'lsa saqlanadi
  (`order_items.price_source = offline_snapshot`, joriy narxdan farq qilsa `offline_price` belgisi — ma'lumot uchun).
  Narxlar tarixi `menu_price_history` da (POS kanallari bo'yicha samarali narx, qo'shimchaning `price_delta` si).
  Bunday narx bo'lmagan bo'lsa **server narxi qo'yiladi** (`price_source = online`), `offline_price_mismatch` belgisi
  (`device_price`, `server_price`, `name`, `line_id`) — `conflict` ("Tekshiriladigan yozuvlar"da menejer ko'radi);
  qurilma narxi past bo'lsa egaga xabar boradi. Menyu nusxasi 24 soatdan eski bo'lsa `stale_menu` — `conflict`.
  Serverda sotuvdan olingan taom — `sold_while_unavailable`.
- **Qurilma soati** (P3-35) — `occurred_at` paketning soat farqi (`clock_skew_seconds`, 300 soniyadan katta bo'lsa)
  bilan tuzatiladi va `[hozir − 48 soat, hozir]` oralig'ida ushlanadi; to'lov vaqti smena ochilganidan oldin bo'lmaydi.
  Vaqt 300 soniyadan ko'p surilsa — `device_time_clamped` belgisi (`device_time`, `used_time`; ma'lumot uchun). Shu
  vaqt `offline_created_at`, `payments.offline_paid_at` va `fiscal_receipts.sold_at` ga yoziladi;
  `pos_sync_operations.occurred_at` — qurilma aytgan vaqt.
- **Qozon/qoldiq yetmadi** (qoldiq — faqat hisobi yoqilgan variantda) — sotuv saqlanadi, qoldiq 0 dan pastga tushmaydi. Ochiq
  qozon sonidan oshgani oddiy sotuv (`applied`); ochiq qozon qolmagan bo'lsa miqdor `menu_batches.oversold_quantity` ga
  yoziladi, qator oxirgi yopilgan qozonniki bo'ladi va hosiliga kiradi (`oversold`) — `conflict`; qoldiq yetmasa `stock_short` — `conflict`.
- **Pul** hech qachon rad etilmaydi: schyot shu orada to'langan yoki buyurtma bekor qilingan bo'lsa to'lov baribir
  yoziladi va buyurtma `refund_needed` (bekor qilingan) yoki `payment_unallocated` deb belgilanadi (audit
  `pos.offline_payment_unallocated`). Server hisobidan kam to'langan — `underpaid`, ko'p — `overpaid` (naqd ortig'i
  schyotga sig'diriladi). `bill.create` dagi `expected_total` farqi — `amount_mismatch` (ma'lumot uchun).
- **To'lov va xodim tekshiruvi** (M5 S1) — `bill.pay` ning xodimi tekshiruvdan o'tmasa (PIN bilan kirgani to'lovdan
  36 soatdan oldin — `staff_not_signed_in`; ruxsati olib qo'yilgan — `permission_denied`; `staff_id` shu kassa xodimi
  emas yoki bloklangan — `staff_invalid`) to'lov **rad etilmaydi**, natija `conflict`, `reason: staff_unverified`, `refs.flags[0]` =
  `{flag: "staff_unverified", amount, reason, message}` (`reason` — yuqoridagi uchtadan biri), audit
  `pos.offline_payment_staff_unverified`, menejer "Tekshiriladigan yozuvlar"da ko'radi:
  - **schyot ochiq bo'lsa** to'lov oddiy to'lov yo'li bilan schyotga yoziladi: schyot to'lanadi (`refs.bill_uuid`,
    `refs.payments`, `refs.fiscal_status`; `underpaid` / `overpaid` belgilari `refs.flags` da keyin keladi), chek
    chiqqach buyurtma yopiladi, smena yopiladi, schyotni onlayn qayta to'lash `409` bilan rad etiladi (`bill_paid`);
  - **ochiq schyot bo'lmasa** (buyurtma bekor qilingan yoki yopilgan, schyot to'langan / bekor qilingan / topilmagan,
    smena yopiq, to'lov qabul qilinmagan) pul buyurtmaga schyotsiz yoziladi (kassa smenasiga, naqd — kassa hisobiga);
    bekor qilingan buyurtmada yoniga `refund_needed` belgisi ham qo'yiladi;
  - **takror** — amalda `idempotency_key` bo'lsa va server shu so'rovni onlayn (`POST /pos/bills/{uuid}/payments`,
    o'sha `Idempotency-Key`, o'sha xodim) allaqachon bajargan bo'lsa: `applied`, `refs.replayed: true`,
    `refs.staff_unverified` = sabab; yangi to'lov, belgi va audit yozilmaydi;
  - **kimga yoziladi** — amaldagi `staff_id` faqat da'vo. `received_by`, naqd harakati va xatolar ro'yxatidagi `staff`
    faqat shu do'kon, terminal roli va shu filial xodimi bo'lib, **shu kassada kamida bir marta PIN bilan kirgan**
    odamga qo'yiladi; aks holda `received_by` va `staff` bo'sh, naqd harakati smenani ochgan xodimga yoziladi, xabarda
    ism ko'rsatilmaydi. Audit (`pos.offline_payment_staff_unverified`, `pos.payment` ham) foydalanuvchisiz, faqat
    qurilma bilan yoziladi; da'vo qilingan id — `payload.claimed_staff_id`.
  Shunday to'lov (yoki shunday takror) dan keyin buyurtma to'liq to'langan bo'lsa, shu kassaning keyingi `order.close` amali ham xodim tekshiruvidan
  o'tmasa-da qo'llanadi: `applied`, `refs.closed`, `refs.flags[0]` = `{flag: "staff_unverified", reason}`, audit
  `pos.offline_close_staff_unverified` (`claimed_staff_id`). To'liq to'lanmagan buyurtmaning `order.close` i va pul
  bo'lmagan boshqa amallar avvalgidek `rejected`.
- `local_number` band bo'lsa — `local_number_taken` (ma'lumot uchun), buyurtma raqamsiz ochiladi.
- **Internetsiz chegirma** (M5 S2) — pastdagi alohida bo'lim: `order.discount` rad etilsa (`discount_not_allowed`)
  keyingi `bill.create` to'liq narxda qo'llanadi (`amount_mismatch`), `bill.pay` yoziladi va buyurtma rad etilgan
  chegirma summasiga `underpaid` bo'ladi.

Belgilar buyurtmaning `sync_flags` ida ham saqlanadi va buyurtma JSON'ida `offline` blokida ko'rinadi:
`{"local_number": "K1-0041", "created_at": "...", "synced_at": "...", "flags": [...]}` (oflayn ochilmagan buyurtmada
`null`).

**Fiskal chek** sinxronlashda, tranzaksiyadan keyin ro'yxatdan o'tadi; sotuv vaqti sifatida oflayn to'lov vaqti
(`payments.offline_paid_at` → `fiscal_receipts.sold_at`) yuboriladi. Provayder javob bermasa chek odatdagidek
"fiskal kutmoqda" navbatida qoladi.

### Internetsiz chegirma (M5 S2)

Kassa internetsiz chegirma beradi va uni navbatga `order.discount` amali sifatida yozadi (docs/scale/M5_DESIGN.md §3).
Kassa bu amalni **faqat** `GET /pos/bootstrap` javobida `offline.discount: true` bo'lsa taklif qiladi (server amalni
bilmasa butun paket 422 bo'ladi). Amal faqat kassaning o'zidan keladi: markaz (hub) orqali uzatilmaydi
(`relay_not_allowed`); pul amali emas.

```json
{"op_id": "uuid", "seq": 43, "type": "order.discount", "occurred_at": "2026-10-22T17:05:00Z", "staff_id": 7,
 "payload": {"order": "uuid", "kind": "percent", "value": "10", "reason": "Doimiy mijoz", "expected_discount": "4100.00"}}
```

- **Internetsiz chegara (ega qarori, 20.11.2026)**: sinxronlash orqali kelgan har qanday chegirma — **kim bergan
  bo'lishidan qat'i nazar** (menejer va `orders.discount` egasi ham) — filialning **hozirgi**
  `cashier_discount_max_percent` idan oshmaydi. Kassir qoidasi bilan, **yozilgan qiymat bo'yicha**: foiz ≤ chegara;
  summa × 100 ≤ taomlar × chegara (yaxlitlashdan oldin). Chegara belgilanmagan (`null` yoki 0) — internetsiz chegirma
  yo'q. Yuqorisi: `rejected` `discount_not_allowed`, `refs.cause: "offline_limit"`. Kattaroq chegirma faqat onlayn
  beriladi. Chegirmani olib tashlash (`value: "0"`) chegaraga bog'liq emas.
- Shundan keyin server amalni onlayn chegirma bilan **bir xil qoida** orqali qo'llaydi (`PosOrderService::discount`):
  `orders.discount` — chegara ichida har qanday; kassir (`pos.take_payment`) — schyot chiqmaguncha; `value: "0"` — olib
  tashlash (`orders.manage`); sabab majburiy; to'lovi olinayotgan schyot bo'lsa mumkin emas; ofitsiant qoidasi.
  **Menejer tasdig'i (approval token) oflaynda yo'q.**
- **Kim bera oladi (xodim tekshiruvi)**: xodim shu kassada PIN bilan server amalni **qabul qilgan vaqtdan** oldingi
  36 soat ichida kirgan bo'lishi kerak (boshqa amallarda 36 soat amalning o'z vaqtidan o'lchanadi; chegirmada
  `occurred_at` bu oynani uzaytira olmaydi) — aks holda `cause: "staff_not_signed_in"`. Bloklangan foydalanuvchi —
  `cause: "staff_invalid"`. `payload.staff_continued: true` (PIN'siz davom etayotgan xodim) —
  `cause: "staff_continued"`.
- Qo'llandi: `status: applied`, `refs.discount` (server hisoblagan summa), `refs.discount_kind`,
  `refs.discount_value` (olib tashlanganda ikkalasi `null`), `refs.flags`: `{flag: "offline_discount", amount, kind,
  value, staff_id}` (ma'lumot uchun; buyurtmaning `sync_flags` iga ham yoziladi, buyurtmaning avvalgi shunday belgisi
  almashtiriladi) va `expected_discount` serverdagi summadan farq qilsa `{flag: "discount_mismatch", device_discount,
  server_discount}` (ma'lumot uchun, `conflict` emas).
- Rad etildi: `status: rejected`, `reason: discount_not_allowed`, `refs.cause` — qoidaning o'z sababi
  (`offline_limit` — internetsiz chegaradan yuqori yoki chegara belgilanmagan, `approval_required` — huquq yetmaydi
  yoki schyot chiqqan, `permission_denied` — huquq olib qo'yilgan, `staff_invalid` — xodim topilmadi yoki bloklangan,
  `staff_not_signed_in` — PIN bilan kirganiga 36 soatdan oshgan, `staff_continued` — PIN'siz davom etayotgan xodim,
  `paid_bill_affected`, `order_closed`, `order_not_found`, `value_invalid`, `invalid` — sabab yozilmagan yoki tur
  noto'g'ri, `waiter_...` ofitsiant qoidasi), `refs.kind`, `refs.value`, `refs.expected_discount`. Boshqa hech narsa
  o'zgarmaydi: keyingi `bill.create` to'liq narxda (`amount_mismatch`), `bill.pay` yoziladi, buyurtma chegirma
  summasiga `underpaid` (`conflict`). Menejer chegirmani onlayn beradi yoki farqni kassir bilan hal qiladi.
  Rad etilgan amal qatori buyurtmaga bog'lanadi ("Tekshiriladigan yozuvlar" da `order` ko'rinadi).
- Foiz chegirma keyingi har bir qator o'zgarishida qayta hisoblanadi (keyingi `order.round` dan keyin ham).
  Hisob: foiz — `taomlar × foiz / 100`, butun so'mgacha, yarmi yuqoriga; summa — butun so'mgacha, yarmi yuqoriga;
  taomlar summasidan oshmaydi. Kassa va server uchun umumiy vektorlar:
  `backend/tests/Fixtures/offline_discount_vectors.json` (`amounts`, `limits`, `sequences`; PHP testi —
  `OfflineDiscountVectorsTest`, Dart testi shu faylni o'qiydi).
- **Audit**: qoidaning o'z yozuvi `pos.order.discount` (eski va yangi qiymat) va ikkinchisi `pos.offline_discount`
  (`offline: true`, `op_id`, `device` (uuid), `device_time` — qurilma aytgan vaqt, `used_time` — tuzatilgan vaqt,
  `kind`, `value`, `expected_discount`, `applied_discount`, olib tashlanganda `removed: true`; kassa
  `staff_continued` yuborgan bo'lsa — shu qiymat (`true` bo'lsa amal rad etiladi, shuning uchun bu yerda `false`)).
- **Hisobotdagi belgi**: buyurtma chegirmasi "internetsiz" hisoblanadi, agar audit jurnalida shu buyurtma bo'yicha
  oxirgi chegirma qarori (`pos.order.discount`, `pos.order.promo`, `pos.offline_discount`) `pos.offline_discount`
  bo'lsa (keyin onlayn o'zgartirilgan chegirma oddiy chegirma). X/Z hisobotda `discounts.offline: {count, amount}` —
  smenada to'langan schyotlarning shunday chegirmalari (`discounts.count/amount` ichida ham bor; M5 S2 dan oldin
  saqlangan Z hisobotda bu kalit yo'q). Egaga boradigan Z xabarida alohida qator: "Internetsiz chegirma: N ta, S so'm".
- **Egaga xabar**: sinxronlash orqali kelgan chegirma uchun alohida "Chegirma berildi" xabari **yuborilmaydi**.
  Buning o'rniga har bir kassa va har bir uzilish uchun **bitta** yig'ma xabar (`pos_alerts`, do'konning admin chati
  va egalar): nechta buyurtmaga, jami qancha, kim bergan, va server **rad etgan** internetsiz chegirmalar: nechta va
  ular schyotlarda qancha kam to'lov qoldirgani (o'sha buyurtmalarning `underpaid` belgilari; hali to'lanmagan
  buyurtmada summa yo'q). Faqat rad etilganlar bo'lsa ham xabar boradi (sarlavha: "Internetsiz berilgan chegirmalar
  serverda rad etildi"). Qoida: kassaning oxirgi yig'ma xabaridan keyingi `order.discount` amallari — har safar
  `pos_sync_operations` dan o'qiladi (keshda hech narsa saqlanmaydi: deploy yoki Redis qayta ishga tushishi xabarni
  yo'qotmaydi); qo'llanganlari buyurtmaga bittadan — oxirgisi (uzilish ichida olib tashlangan chegirma aytilmaydi;
  summa — buyurtmadagi hozirgi chegirma). Xabar kassa navbati bo'shagan paket oxirida yuboriladi (`queue.size` −
  paketdagi amallar = 0; kassa `queue` yubormasa — har paket oxirida), navbat hali bo'shamagan bo'lsa kutadi, lekin
  birinchi chegirma serverga yetganidan 30 daqiqadan ko'p emas: shunda keyingi paket yuboradi, kassa **boshqa
  sinxronlamasa ham** jadval buyrug'i `pos:offline-discount-summaries` (har 10 daqiqada) yuboradi. Ikkala yo'l ham
  kassaning sinxronlash qulfi ostida ishlaydi — bitta to'plam uchun bitta xabar. Audit yozuvi xabar yuboruvchiga
  topshirilgandan **keyin** yoziladi (yuboruvchi xato bersa yozuv yo'q — keyingi paket yoki buyruq qayta urinadi;
  Telegram/push yetkazish xatosi yuboruvchining o'zida yutiladi va logga yoziladi — bunday xabar takrorlanmaydi).
  `alerts.discount_percent` chegarasi yig'ma xabarga qo'llanmaydi. Audit: `pos.offline_discount_summary` (`count`,
  `amount`, `through_op`, `ops`, `by_staff`, `refused`, `refused_underpaid`, `refused_ops`). Matn:

```
🏷 Internetsiz berilgan chegirmalar: 3 ta, jami 9 100 so'm
Filial: Chilonzor
Kassa: Kassa 1
Vaqti: 22.10.2026 17:35 – 17:52
Kim berdi:
• Aziza — 2 ta, 6 100 so'm
• Dilshod — 1 ta, 3 000 so'm
Rad etilgan: 2 ta — schyotlarda 20 500 so'm kam to'langan, menejer tekshirsin ("Tekshiriladigan yozuvlar").
Bu chegirmalar kassa internetsiz ishlagan vaqtda berilgan va aloqa tiklangach serverga yozildi. Batafsil: smena hisobotidagi "Internetsiz chegirma" qatori.
```

### GET /pos/sync/status

Aloqa tekshiruvi (kassa oflaynda har 15–60 soniyada chaqiradi). `queue_size`, `oldest_at` query parametrlari —
navbat hisoboti. Javob: `server_time`, `device` (yuqoridagi kabi), `errors` (shu kassaning ko'rib chiqilmagan
`conflict`/`rejected` amallari, 100 tagacha) va `errors_count`. `device.last_seq` — server shu kassadan qabul qilgan
eng katta `seq` (M5 S1: yarmida 409 bilan to'xtagan paketning qo'llangan amallari ham hisobda); kassa hozircha uni
o'qimaydi. `device.pending_ops` — kassa oxirgi marta aytgan navbat hajmi.

**Navbati bo'sh bo'lmagan kassani uzish** (M5 S1). `POST /owner/devices/{uuid}/revoke` va
`POST /admin/pos/devices/{uuid}/revoke`: kassa oxirgi hisobotida yuborilmagan amallar bo'lsa (`pending_ops > 0`),
javob **409** `{"reason": "pending_ops", "pending_ops": 5, "oldest_op_at": "..."}` va ogohlantirish matni ("Bu kassada
serverga yuborilmagan 5 ta amal bor..."); admin javobida `code: "pending_ops"` ham. Baribir uzish uchun so'rov
`confirm_pending: true` bilan qayta yuboriladi. Uzilgandan keyin amallar kassada qoladi, lekin serverga o'zi kelmaydi.
Audit: `device.revoked` da `pending_ops` va `pending_confirmed: true`; admin jurnalida (`admin.pos.device_revoked`)
`pending_ops`. Kassa o'zini uzganda (`DELETE /terminal`) tasdiq so'ralmaydi, `pending_ops` auditga yoziladi. Uzoq vaqt
aloqasiz kassada haqiqiy navbat serverdagi sondan katta bo'lishi mumkin.

### Imzolangan navbat (M5 S3)

Kassaning jurnali oddiy fayl: qatorni qo'lda o'zgartirish yoki o'chirish mumkin. Imzo buni **serverda sezdiradi**
(kalit qurilmaning himoyalangan xotirasida bo'lsa). Sxema (`docs/scale/M5_DESIGN.md` 4-bo'lim, egasi qarori 2):
qurilmaga bitta maxfiy kalit, HMAC-SHA256, yangi kutubxonasiz. Server avval chiqadi: kassa faqat `GET /pos/bootstrap`
`offline.signing: true` desa imzolaydi; eski (imzosiz) ko'rinish o'z holicha qabul qilinadi.

**Kalit.** 32 tasodifiy bayt, serverda yaratiladi va kassaga **bir marta** beriladi (base64):

| Qayerda | Javob |
|---|---|
| `POST /devices/pair` (POS terminali) | `data.sync_key: {"key": "<base64>", "kid": 1}`; KDS va mijoz ekraniga `null` |
| `POST /terminal/sync-key` (terminal tokeni, faqat POS; boshqasiga 403 `terminal_required`; daqiqada 6) | `data: {"key": "<base64>", "kid": n}` |

`POST /terminal/sync-key`: kaliti yo'q kassaga (imzodan oldin ulangan) birinchi kalit (`kid: 1`); qayta chaqirilsa
**almashtiradi** — yangi kalit, `kid + 1`, eskisi serverda `sync_key_prev` da qoladi (undan oldingisi o'chadi), shuning
uchun eski kalit bilan navbatga yozilgan amallar hali tekshiriladi. Kassa navbati bo'sh bo'lmaguncha kalitni
almashtirmaydi; **server ham rad etadi**: kassaning oxirgi xabar qilgan navbati bo'sh bo'lmasa
(`devices.sync_pending_ops > 0` yoki `sync_oldest_op_at` bor — `POST /pos/sync` dagi `queue` va
`GET /pos/sync/status?queue_size=` dan) — **409** `{"reason": "queue_not_empty", "pending_ops": n}`, kalit
o'zgarmaydi. Kassa navbatni yuboradi yoki bo'shligini xabar qiladi (`GET /pos/sync/status?queue_size=0`) va qayta
so'raydi. Kaliti yo'q kassaga birinchi kalit navbatidan qat'i nazar beriladi. Server faqat kassa o'zi aytganini
biladi: oflayn kassa yangi yozganini xabar qila olmaydi, shuning uchun terminal tokenini qo'lga kiritgan odam kalitni
ikki marta almashtirib, navbatdagi amallarni `bad` qilib qo'yishi mumkin (imzo jurnal faylini himoya qiladi, o'g'irlangan
tokendan emas — `docs/scale/M5_DESIGN.md` 4-bo'lim); buni RIZQIM ogohlantirishi ko'rsatadi (quyida: bir kunda bittadan
ko'p almashtirish).
Bu yo'lda `Idempotency-Key` ataylab yo'q: takror uchun saqlangan javob kalitni saqlab qo'ygan bo'lardi; javob
yo'qolsa qayta chaqiriladi. Kalit serverda shifrlangan (`devices.sync_key`, Laravel `encrypted`), hech qayerda qayta
ko'rsatilmaydi, logga va auditga yozilmaydi. Audit: `device.sync_key_issued`, `device.sync_key_rotated`
(`{kid, by: "terminal"}`); ulashda berilgan kalit uchun alohida yozuv yo'q (`device.paired` yetarli). Uzilgan qurilmaning kaliti
`revoked_at` dan keyin 30 kun saqlanadi (kassadan eksport qilingan faylni tekshirish uchun), keyin
`pos:erase-sync-keys` (har kuni) o'chiradi.

**Imzo.** Kassa amalni navbatga yozganda uni **bir marta** JSON matniga aylantiradi (`raw`) va shu baytlarni imzolaydi:

```
first_prev = HMAC-SHA256(key, "rizqim-sync/v1/" + qurilma uuid (kichik harflarda))
mac        = HMAC-SHA256(key, prev (32 bayt) || raw (UTF-8))      prev = oldingi amalning mac'i
```

`mac` va `prev` simda 64 ta kichik hex belgi. Yangi kalit ostidagi birinchi amal shu kalitning `first_prev` idan
boshlaydi. `POST /pos/sync` da imzolangan amal:

```json
{"signed": "{\"op_id\":\"uuid\",\"seq\":41,\"type\":\"order.open\",\"occurred_at\":\"...\",\"staff_id\":7,\"payload\":{...}}",
 "mac": "<64 hex>", "prev": "<64 hex>", "kid": 1}
```

Server **kelgan baytlar** ustidan MAC ni tekshiradi, keyin `signed` ni ochib, amal sifatida aynan shuni ishlatadi
(ikki tomon JSON'ni bir xil yozishi shart emas; `signed` yonidagi boshqa maydonlar e'tiborga olinmaydi). Ochilgan amal
imzosiz amal bilan bir xil tekshiriladi (bo'sh satr → `null`, chetdagi bo'shliqlar olib tashlanadi). `mac`, `prev`, `kid`
qanday bo'lmasin (yo'q, noto'g'ri tur) to'plam **hech qachon** rad etilmaydi: o'sha amal `bad` bo'ladi (`kid` matn
ko'rinishidagi son bo'lsa ham qabul qilinadi: `"2"` = `2`). Bitta to'plamda imzoli va imzosiz amallar aralash kelishi
mumkin.

**Yaroqsiz imzoli qator to'plamni to'xtatmaydi** (S3 tekshiruvidan keyin). `signed` matni yaroqli amal bo'lmasa (kassa
diskidagi jurnal qatori buzilgan yoki qo'lda o'zgartirilgan; yangiroq ilovaning server bilmaydigan turi) — 422 **emas**
(aks holda kassa navbati shu qator ortida abadiy to'xtab qolardi), to'plam 200:

- qator o'zini taniyapti (`op_id` — uuid, `seq` — musbat butun son, ikkalasi ham band emas): amal **yoziladi**,
  `results[]` da `status: rejected`, `reason: invalid_payload` (`type` noma'lum bo'lsa `type_unknown`), "Sinxronlash
  xatolari"da ko'rinadi. `sig_status` odatdagidek hisoblanadi: qo'lda buzilgan qator `bad`; kassaning o'zi imzolagan
  (masalan noma'lum turli) qator `ok` va zanjir undan keyin davom etadi. Qayta yuborilsa `duplicate`;
- qator o'zini tanimaydi (JSON obyekti emas, `op_id`/`seq` o'qilmaydi yoki ular boshqa amalga tegishli): hech narsa
  yozilmaydi (`op_id_conflict` / `seq_reused` ham bo'lmaydi), javobda
  `data.unreadable: [{index, op_id, seq, reason: "invalid_payload", message}]` — `index` to'plamdagi o'rni (0 dan).
  Kassa shu qatorni navbatidan oladi (`queue.size` dan ham ayiriladi).

Imzosiz ko'rinishdagi buzuq amal avvalgidek 422. Imzoli ko'rinish **JSON tanani** talab qiladi
(`Content-Type: application/json`): boshqa tanada server imzolangan baytlarga ega emas (so'rov middleware'i satrlarni
o'zgartiradi), amal o'qiladi va qo'llanadi, lekin `sig_status: bad` bo'ladi (to'plam rad etilmaydi). Javobga
`data.unreadable` qo'shildi, qolgani o'zgarmagan.

**Natija** har yangi amalda `pos_sync_operations.sig_status` ga yoziladi (`mac` — kelgan MAC; imzodan oldingi
qatorlarda ikkalasi `null`):

| `sig_status` | Ma'nosi |
|---|---|
| `ok` | MAC to'g'ri va amal server ushlab turgan oxirgisidan keyin keladi |
| `missing` | imzosiz ko'rinishda keldi (eski ilova, kaliti yo'q kassa yoki imzo olib tashlangan) |
| `bad` | MAC shu qurilma kalitiniki emas: qator o'zgartirilgan, `kid` noma'lum yoki serverda kalit yo'q |
| `chain_gap` | MAC to'g'ri, lekin zanjir uzilgan (`prev` server ushlab turgan boshga teng emas) yoki `seq` oxirgisidan keyingi son emas: orada qator yo'qolgan |

**Rejimlar** (egasi qarori 4; `App\Domain\Pos\Sync\SignaturePolicy`). Standart — **kuzatuv**; do'kon egasi
**qat'iy rejim**ni o'zi yoqadi (`stores.pos_sync_enforce_signatures`, quyida). Ikkala rejimda ham to'plam imzo sababli
**hech qachon** rad etilmaydi (har amal 200 javobning bitta natijasi) va to'lov hech qachon tashlanmaydi.
**Qat'iy rejim sotuvni hech qachon tashlamaydi** (S3 tekshiruvidan keyingi qaror): sotuvni tashkil qiladigan amallar
imzosidan qat'i nazar **qo'llanadi** va menejerga `conflict` sifatida ko'rsatiladi; faqat **yon berishlar** rad
etiladi.

| Rejim | `missing` / `bad`, yon berish (`order.discount`, `order.void`) | `missing` / `bad`, sotuvning o'zi (qolgan hamma tur) | `missing` / `bad`, `bill.pay` | `chain_gap` |
|---|---|---|---|---|
| kuzatuv (standart) | qo'llanadi, holat yoziladi | qo'llanadi, holat yoziladi | qo'llanadi, holat yoziladi | qo'llanadi, holat yoziladi |
| qat'iy | **rad etiladi**: `order.void` — `rejected`, `reason: signature_invalid`; `order.discount` — `rejected`, `reason: discount_not_allowed`, `refs.cause: signature_invalid` | **qo'llanadi**, `conflict`, `reason: signature_invalid` ("Tekshiriladigan yozuvlar") | **yoziladi**, `conflict`, `reason: payment_unverified` | qo'llanadi, `conflict`, `reason: chain_gap` |

- "Sotuvning o'zi": `order.open`, `order.round`, `order.send`, `order.served`, `order.course_send`, `order.weight`,
  `bill.create`, `bill.request`, `order.close`, `kitchen.bump`, `kitchen.recall`, `kitchen.assembled`. Ular rad
  etilsa butun sotuv yo'qolardi (to'lov tushadigan buyurtma bo'lmaydi) va smena yopilmay qolardi. `conflict` smena
  yopilishini to'xtatmaydi (faqat hal qilinmagan `rejected` to'xtatadi). Amal o'z sababi bilan `conflict` yoki
  `rejected` bo'lsa, o'sha sababi qoladi (`sig_status` baribir imzo holatini aytadi).
- Yon berishlar — mehmon kamroq to'lashiga olib keladigan amallar; sinxron amallari orasida boshqasi yo'q (buyurtmani
  bekor qilish, to'lovdan voz kechish va qaytarish oflayn qilinmaydi). Rad etilgan `order.void` dan keyin taom
  buyurtmada qoladi, schyot to'liq summada tuziladi; farqni menejer onlayn hal qiladi. Rad etilgan amal hal
  qilinmaguncha (`resolve`) kassa smenasi yopilmaydi (yoki menejer majburan yopadi) — rad etilgan chegirma kabi.
- Favqulodda o'chirgich: `POS_SYNC_SIGNING=false` (`config/pos.php` `pos.sync_signing`, standart `true`) —
  `GET /pos/bootstrap` `offline.signing: false`, `signing_kid: null` (kassalar imzolamaydi, kalit so'ramaydi) va hech
  bir do'kon qat'iy rejimda hisoblanmaydi (aks holda har sotuv `signature_invalid` bo'lardi); imzoli kelgan amal
  baribir tekshiriladi va `sig_status` yoziladi.

- `payment_unverified` M5 S1 dagi `staff_unverified` yo'lidan boradi: schyot ochiq bo'lsa to'lov odatdagi yo'l bilan
  **schyotga** tushadi (schyot to'lanadi, buyurtma va smena yopiladi), aks holda buyurtmaga bog'lanmagan holda yoziladi
  (bekor qilingan buyurtmada `refund_needed` ham). Amaldagi xodim ham tasdiqlanmagan hisoblanadi: to'lov faqat shu
  kassada ishlaydigan va unda PIN bilan kirgan xodim nomiga yoziladi, aks holda hech kimga; audit
  `pos.offline_payment_unverified` (`sig_status`, `claimed_staff_id`, `amount`, `payments`; aktor — qurilma).
  Qat'iy rejim `order.open` va `bill.create` ni rad etmagani uchun buyurtma va schyot serverda bor: to'liq imzosiz
  sotuvda ham pul o'z schyotiga tushadi va buyurtma yopiladi. (Buyurtma boshqa sabab bilan serverda yo'q bo'lsa,
  to'lov amali boshqa har qanday shunday to'lov kabi `rejected` bo'lib, tenderlari bilan menejerga qoladi.)
- Qat'iy rejimda imzosiz yoki imzosi noto'g'ri `order.discount` boshqa har qanday rad etilgan chegirma kabi yoziladi:
  `rejected`, `reason: discount_not_allowed`, `refs.cause: signature_invalid` (schyot to'liq narxda).
- Qat'iy rejimda `chain_gap` amali o'z sababi bilan `conflict` yoki `rejected` bo'lsa, o'sha sababi qoladi
  (`sig_status` baribir `chain_gap`).
- `sig_status` endi `POST /pos/sync` natijalarida (`results[].sig_status`) va "Tekshiriladigan yozuvlar"da
  (`GET /pos/sync/status` `errors[]`, `GET /pos/sync/errors`) ham qaytadi (`null` — imzodan oldingi qator).
- `GET /pos/bootstrap` → `offline.signing_kid`: server shu kassa uchun ushlab turgan kalit raqami (`null` — kalit
  yo'q). Kassaning o'z kaliti raqami kichik bo'lsa (yoki kaliti yo'q bo'lsa), u onlayn va navbati bo'sh paytda
  `POST /terminal/sync-key` bilan yangisini oladi.

**Egasi sozlamasi** (`settings.manage`, faqat veb-panel: PIN sessiyadan 403; butun do'kon uchun — bitta filialga
biriktirilgan xodimga 403 `store_wide_only`):

| Yo'l | Tavsif |
|---|---|
| `GET /owner/pos/sync-signing` | `{enforce, signing_tills, unsigned_tills: [{uuid, name, branch_id, has_key, last_sig_status}]}`. `unsigned_tills` — imzolashi hali **isbotlanmagan** ulangan kassalar. Kassa imzolaydi deb faqat shunda hisoblanadi: server undan **hozirgi kaliti** ostida imzosi to'g'ri amal olgan (`devices.sync_chain` boshi shu `kid` da) va oxirgi kelgan amali imzosiz emas. Serverda kalit borligi hech narsani isbotlamaydi (ulashda har bir kassaga, eski ilovaga ham, kalit beriladi): serverga hali hech narsa yubormagan kassa (`last_sig_status: null`), oxirgi amali `missing` bo'lgan kassa va kaliti almashtirilgach yangi kalit bilan hali imzolamagan kassa ro'yxatda turadi |
| `PUT /owner/pos/sync-signing` | `{enforce: bool, confirm_unsigned?: bool}`. Yoqishda `unsigned_tills` bo'sh bo'lmasa — **409** `{"reason": "tills_not_signing", "unsigned_tills": [...]}`; `confirm_unsigned: true` bilan baribir yoqiladi. O'chirish tasdiq so'ramaydi. Takrori hech narsani o'zgartirmaydi. Audit `settings.pos_sync_signatures_changed` (`before/after: {enforce}`, `unsigned_tills` uuid lari) |

Kalit bu javoblarda ham, auditda ham yo'q. **Egasi tomonidan "Kalitni yangilash" amali M5 da yo'q** (ataylab): server
faqat bitta oldingi kalitni saqlaydi, kassa bilmagan almashtirish navbatdagi amallarni `bad` qilib qo'yishi mumkin.
Kalitni faqat kassaning o'zi almashtiradi (`POST /terminal/sync-key`, navbati bo'sh paytda); qayta ulashda yangi
qurilma qatori va yangi kalit beriladi.

**Ogohlantirishlar** (ikkala rejimda):

- **RIZQIM** — monitoring qoidasi `pos_sync_signature` ("Kassa yozuvlari imzosi", diqqat): kassa `window_minutes`
  (standart 1440) ichida `threshold` (standart 1) va undan ko'p `bad` yoki `chain_gap` amal yuborgan bo'lsa, shu
  kassaga bitta ogohlantirish (`subject_key` — qurilma uuid; `details`: `bad`, `chain_gap`, `key_rotations`,
  `stopped_signing`, `enforce`, `store`, `branch`, `last_at`); oynada sabab qolmagach o'zi yopiladi. Shu
  ogohlantirishning yana ikki sababi (audit jurnalidan o'qiladi, `threshold` ga bog'liq emas):
  - kassaning kaliti oynada **bittadan ko'p** almashtirilgan (`device.sync_key_rotated` ≥ 2): buzuq ilova yoki
    terminal tokeni begona qo'lda (ikkinchi almashtirish navbatdagi amallar kalitini o'chiradi);
  - **imzolab turgan kassa imzosiz amal yubordi**: hozirgi kaliti ostida imzosi to'g'ri amal yuborgan kassadan
    `missing` amal keldi (imzo olib tashlangan yoki ilova eski versiyaga qaytarilgan). To'plam oxirida audit
    `device.sync_signature_missing` (`{kid, operations, first_seq}`; aktor — qurilma), har kassaga kuniga ko'pi
    bilan bitta; o'chirgich (`POS_SYNC_SIGNING=false`) paytida yozilmaydi.
  Hech qachon imzolamagan kassaning `missing` amallari ogohlantirish emas.
- **Egasi** — `chain_gap` da Telegram/push (`pos_alerts`), har kassaga ko'pi bilan 60 daqiqada bitta, **egaga oxirgi
  xabar yuborilgan vaqtdan** hisoblanadi (har 50 daqiqada qator yo'qotadigan kassa haqida xabar har ikkinchi safar
  ketadi, bir marta emas; xabar yuborib bo'lmagan bo'lsa keyingisi to'xtatilmaydi; vaqt keshda emas, auditda —
  `pos.sync_chain_gap_alerted` `{operations, first_seq}`, aktor — qurilma): "«Kassa 1»: kassa
  navbatidan amal yo'qolgan. ..." (qaysi `seq` dan oldin yozuv yetishmayotgani bilan). `bad` va `missing` haqida
  egaga xabar yuborilmaydi.
- Boshqaruv markazi → Qurilmalar: `sync.signatures` (quyida, `GET /admin/pos/devices`).

Zanjir boshi `devices.sync_chain` da (`kid:mac`) — imzosi **to'g'ri** (`ok` yoki `chain_gap`) oxirgi amal. Qoidalar,
shu tartibda:

1. Boshdagidan **eskiroq** kalit bilan kelgan amal — `chain_gap`, `prev` i nima bo'lishidan qat'i nazar (almashtirishdan
   keyin oldingi kalit egasi yangi kalitning amalidan so'ng `ok` amal imzolay olmaydi).
2. `seq` tekshiruvi: server shu qurilmadan hech narsa olmagan bo'lsa istalgan sondan boshlash mumkin (qayta ulangan
   kassa sanashda davom etadi), keyin har amal `oxirgi + 1`, aks holda `chain_gap`.
3. Boshdagi kalit ostidagi amalning `prev` i boshdagi `mac` ga teng bo'lishi kerak.
4. Yangiroq kalitning birinchi amali o'z `first_prev` idan boshlaydi (almashtirishda zanjir tozalanmaydi).

- `bad` amal boshni **hech qachon surmaydi**. Uning raqami o'z o'rnida bo'lsa (`seq = oxirgi + 1`), u da'vo qilgan
  `mac` keyingi amalning `prev` i sifatida boshdagi `mac` bilan **birga** qabul qilinadi: o'z o'rnida qo'lda
  o'zgartirilgan bitta qator — bitta `bad`, keyingisi `ok`; o'z buzuq qatorini tashlab ketgan kassa ham `ok`. Raqami
  o'z o'rnida bo'lmagan `bad` qator hech narsaga kafil emas: undan oldin olib tashlangan qatorlar keyingi imzoli
  amalda `chain_gap` bo'lib chiqadi (egaga xabar ketadi). Chegara: o'sha raqam, o'sha `mac` va `prev` bilan boshqa
  matn qo'yilgan qator server uchun qo'lda o'zgartirilgan qatorning o'zi — bitta `bad` (RIZQIM ogohlantirishi; qat'iy
  rejimda menejerga `conflict`).
- Imzosiz amal zanjirga tegmaydi (undan keyingi imzoli amal `chain_gap`), bitta istisno: **imzolamaydigan versiyaga
  qaytarilib, yana yangilangan kassa** zanjirini yo'qotadi (eski versiya jurnalni qayta yozadi) va `first_prev` dan
  qayta boshlaydi. Bu faqat shunda `ok`: amal qurilmaning **hozirgi** kaliti ostida, undan bevosita oldingi raqamli
  amal imzosiz (`missing`) kelgan. Boshqa har qanday holatda `first_prev` dan qayta boshlangan zanjir — `chain_gap`.
- Takror (`duplicate`) amal birinchi safargi holatini saqlaydi va zanjirni surmaydi.
- Qurilma qatori yozilmay qolgan bo'lsa (jarayon amal qatori bilan qurilma qatori orasida to'xtagan), bosh shu
  qurilmaning oxirgi 50 ta amali ichidagi imzosi to'g'ri oxirgi qatordan olinadi (undan keyingi imzosiz qatorlar
  xalaqit bermaydi); kalit raqami qatorda yo'q, shuning uchun bu faqat kalit o'zgarmagan joyda ishlaydi.

**`seq_reused` dan keyin** (M5 S1, `SyncStore.adoptServerSeq`): 409 javobli to'plamda ziddiyatdan keyingi hech narsa
qo'llanmagan; kassa `GET /pos/sync/status` dan `device.last_seq` ni oladi, kutayotgan amallarni undan keyin qayta
raqamlaydi, **qayta imzolaydi va qayta zanjirlaydi** (raqam `raw` ichida), so'ng qayta yuboradi. Server ularni qabul
qiladi: sonlar ketma-ket; kassa serverdagi zanjir boshini bilmasa (jurnal yo'qolgan) birinchisi `chain_gap`, qolganlari
`ok`.

Umumiy vektorlar (PHP va Dart testlari bir faylni o'qiydi): `backend/tests/Fixtures/sync_signature_vectors.json`
(kalit faylda yo'q, test uni urug'dan hosil qiladi). Migratsiya (qo'shimcha, qaytariladigan):
`2026_11_30_100000_add_sync_signature_columns` (devices: `sync_key`, `sync_key_id`, `sync_key_prev`, `sync_chain`;
pos_sync_operations: `sig_status`, `mac`). Kod: `App\Domain\Pos\Sync\SyncSignature`, `SyncChain`,
`SyncSignatureStatus`, `SignaturePolicy`. Testlar: `tests/Unit/PosSync/SyncSignatureVectorsTest.php`,
`tests/Feature/PosSync/PosSyncSignatureTest.php`, `PosSyncSignatureEnforceTest.php`,
`PosSyncSignatureReviewTest.php` (ikki mustaqil tekshiruvdan keyingi tuzatishlar), `SyncKeyTest.php`,
`SyncSigningSettingTest.php`, `tests/Feature/Admin/Monitoring/PosSyncSignatureCheckTest.php`.

### Navbat faylidan tiklash (M5 S4)

Kassa buzilsa, o'g'irlansa yoki uzoq vaqt internetsiz qolsa, uning yuborilmagan navbati yo'qolmasin: kassa navbatni
faylga yozadi («Navbatni faylga saqlash», `.rzq`), egasi yoki menejer uni veb-panelda yuklaydi (RIZQIM — boshqaruv
markazida), server amallarni **o'sha kassa nomidan**, jonli sinxron bilan aynan bir yo'ldan qo'llaydi. Fayl formati —
`docs/scale/M5_DESIGN.md` 5-bo'lim ("As built: the export file"), umumiy test vektorlari
`backend/tests/Fixtures/sync_export_vectors.json` (PHP va Dart testlari o'qiydi; faylda kalit yo'q).

**Fayl** (1-versiya): UTF-8 matn, har qator bitta JSON obyekt va LF bilan tugaydi.

```
{"format":"rizqim-sync-export","version":1,"device":"<uuid>","kid":2,"kids":[1,2],"first_seq":41,"last_seq":97,"count":57,"created_at":"2026-11-21T09:30:00.000Z"}
{"signed":"{\"op_id\":...}","mac":"<64 hex>","prev":"<64 hex>","kid":2}
{"op_id":"uuid","seq":12,"type":"order.served","occurred_at":"...","staff_id":7,"payload":{...},"dev":"<oldingi ulanish uuid>"}
...
{"file_mac":"<64 hex>"}
```

- Sarlavha: `device` — faylni yozgan kassa; `kid` — fayl imzosi qaysi kalit bilan; `kids`, `first_seq`, `last_seq`,
  `count`, `created_at` — odamlar va fayl nomi uchun (server tanani o'zi sanaydi). Server bilmagan kalitlar e'tiborga
  olinmaydi.
- Tana: amallar `POST /pos/sync` qabul qiladigan ko'rinishda — imzolangan `{signed, mac, prev, kid}` jurnaldagidek
  (fayl uchun qayta imzolanmaydi) yoki imzosiz amalning o'zi. Boshqa ulanishda (S1 dagi chetga olingan navbat)
  yozilgan amal oxirgi kalit sifatida `dev` (o'sha qurilma uuid) oladi va o'sha qurilma nomidan, uning kaliti bilan
  tekshiriladi. `dev` faqat sarlavhadagi kassa filialidagi **uzilgan** kassa bo'lishi va qator o'sha kassaning o'z
  kaliti bilan imzolangan bo'lishi kerak (`sig_status` `ok` yoki `chain_gap`); aks holda qator o'tkazib yuboriladi
  (pastda).
- Oxirgi qator: `file_mac = HMAC-SHA256(kalit, "rizqim-sync-export/v1\n" + oxirgi qatordan oldingi hamma bayt)`,
  kalit — sarlavhadagi kassaning `kid` raqamli kaliti. Fayldagi biror bayt o'zgarsa, qator qo'shilsa yoki o'chirilsa
  (CRLF ga aylantirish ham) imzo buziladi.
- Chegaralar: **8 MB** va **10 000** amal (kassa undan ko'pini bir nechta faylga yozadi, har biri alohida yuklanadi).

**Yo'llar** (ikkalasi `multipart/form-data`, maydon `file`; `Idempotency-Key` kerak emas: har amal `op_id` bilan bir
marta qo'llanadi):

| Yo'l | Kim | Nima |
|---|---|---|
| `POST /owner/pos/sync/import` | xodim, `devices.manage`; terminal PIN sessiyasidan 403 (`not-staff-session`); bitta filialga biriktirilgan menejer faqat o'z filiali kassasini | o'z do'koni kassasining fayli |
| `POST /admin/pos/sync-import` | boshqaruv markazi, `stores.manage` + step-up + `reason` | istalgan do'kon kassasining fayli |

**Butun fayl rad etiladi** (hech narsa qo'llanmaydi), javob `data.reason` va o'zbekcha `message` bilan (boshqaruv
markazida `code` ham shu). Sarlavha o'qilgandan keyingi rad etish (`device_not_found`, `not_a_till`, `key_unavailable`,
`file_mac_invalid`) urinish qilgan do'kon jurnaliga `pos.sync_import_refused` bo'lib yoziladi (`reason`, sarlavhadagi
`device`, `kid`, `count`; aktor — yuklagan odam; `device_not_found` da qurilma bog'lanmaydi):

| Holat | `data.reason` | Qachon |
|---|---|---|
| 404 | `device_not_found` | sarlavhadagi kassa chaqiruvchining do'konida (filialida) yo'q — boshqa do'kon kassasi ham |
| 422 | `not_export_file` | bu format emas, oxirgi qator yo'q yoki sarlavha buzuq |
| 422 | `version_unsupported` | `version` 1 emas («Fayl versiyasi (2) bu serverga noma'lum ...») |
| 422 | `file_too_large` | 8 MB yoki 10 000 amaldan ko'p |
| 422 | `not_a_till` | qurilma POS kassasi emas |
| 422 | `key_unavailable` | serverda `kid` raqamli kalit yo'q: kassa uzilganiga 30 kundan oshgan (kalit o'chirilgan) yoki kalit ikki marta almashtirilgan |
| 422 | `file_mac_invalid` | fayl imzosi noto'g'ri: o'zgartirilgan, to'liq emas yoki boshqa kassaning kaliti bilan |

Kassa **uzilgan** yoki tokeni eskirgan bo'lishi mumkin: token ishlatilmaydi, kalit `revoked_at` dan keyin 30 kun
saqlanadi.

**Fayl imzosi to'g'ri bo'lgach hech narsa butun faylni rad etmaydi**: har qator o'zi javob oladi. Amallar
`PosSyncService::sync()` orqali o'z kassasi nomidan, kassaning o'z qulfi ostida, `seq` tartibida 50 tadan qo'llanadi:
`op_id` idempotentligi (fayl ikki marta yoki kassa bir qismini yuborgandan keyin yuklansa hech narsa o'zgarmaydi —
`duplicate: true`), imzo va zanjir tekshiruvi (`sig_status`), do'kon rejimi (kuzatuv/qat'iy: qat'iy rejimda imzosi
yo'q yoki buzuq to'lov ham **yoziladi**, `conflict`, `payment_unverified`), egaga xabarlar — jonli sinxrondagidek.
To'lov hech qachon tashlanmaydi.

- Kassa uzilganidan (`revoked_at`) **keyin** sanalgan amal (kassa soati bo'yicha; vaqti o'qilmasa ham) — qat'iy
  rejim imzosiz amalni qanday qabul qilsa, shunday: sotuv (buyurtma, bosqich, schyot, yopish...) **qo'llanadi** va
  `conflict`, `reason: device_revoked` bo'ladi ("Tekshiriladigan yozuvlar"da menejerga); **chegirma** (`order.discount`) va
  **o'chirish** (`order.void`) qo'llanmaydi — `rejected` (chegirma `discount_not_allowed`, `refs.cause:
  device_revoked`; o'chirish `device_revoked`), schyot to'liq narxda; **to'lov** baribir yoziladi (`conflict`; S1 dagi
  `staff_unverified` yo'li: schyot ochiq bo'lsa unga, aks holda bog'lanmagan holda; `refs` da `device_revoked`). Sotuv
  hech qachon tashlanmaydi. Boshqa terminal nomidan (`origin_device`) kelgan amal jonli sinxrondagidek hal qilinadi
  (to'lov releyda qabul qilinmaydi: `relay_not_allowed`), hech qachon markaz kassa nomiga yozilmaydi.
- **12 oydan eski** amal (kassa soati bo'yicha; `pos_sync_operations` 12 oydan keyin tozalanadi, qatori yo'qolgan
  bo'lishi mumkin — ikkinchi marta jimgina qo'llanmasin): xuddi shunday, sababi `operation_too_old`.
- Amal sifatida o'qilmaydigan qator — `skipped` da `invalid_payload`; o'zini taniydigan (`op_id`, `seq` bor) buzuq qator
  sinxron endpointidagidek `rejected` `invalid_payload` bo'lib yoziladi.
- `dev` sarlavhadagi kassa filialining uzilgan POS kassasi bo'lmasa (ishlab turgan kassa, boshqa filial, boshqa
  do'kon) — `skipped`, `device_unknown`; qator o'sha kassaning o'z kaliti bilan imzolanmagan (imzosiz, imzo buzuq,
  kalit o'chirilgan) — `skipped`, `signature_invalid`; `op_id` boshqa qurilmaniki — `skipped`, `op_id_conflict`;
  faylda bir `op_id` ikki marta — `skipped`, `repeated_line`.
- `seq` raqami serverda shu kassaning boshqa amaliga tegishli bo'lsa (kassa jurnalini yo'qotib, serverdagi
  `last_seq` dan davom etgan va keyin eski fayl yuklangan): jonli kassa `seq_reused` olib qayta raqamlardi; bu yerda
  kassa yo'q, shuning uchun o'sha amal va undan keyingi amallar keyingi bo'sh raqamlarni oladi (`renumbered_from` — fayldagi
  raqami). MAC o'z matni ustidan tekshiriladi, zanjirdagi o'rni kassaniki emas (`chain_gap` bo'lishi mumkin).
- Bitta so'rov taxminan **20 soniya** ishlaydi; qolgani `totals.pending`, `complete: false`,
  `stopped_reason: time_budget` — **shu faylni yana yuklang** (qo'llangani `duplicate` bo'lib qaytadi). Kassaning o'zi
  aynan shu paytda sinxronlayotgan bo'lsa (kassa qulfi 10 soniyada bo'shamasa) — `stopped_reason: sync_in_progress`,
  hech qachon 500 emas; baza xatosi — `database`. Kutilmagan xato (500) bo'lsa ham shu paytgacha qo'llangani auditga
  yoziladi (`stopped_reason: error`).
- Importdan keyin **sarlavhadagi** kassaning oxirgi xabar qilgan navbati (`devices.sync_pending_ops`) yozilgan amallar
  soniga kamaytiriladi (0 bo'lsa `sync_oldest_op_at` ham tozalanadi): qutqarilgan kassa smenasi yopila oladi. Boshqa
  qurilma (`dev`) navbatiga tegilmaydi. Import kassaning «oxirgi xabari» emas: `devices.sync_reported_at` o'zgarmaydi
  (jim kassa monitoringi uni jim deb ko'rishda davom etadi); `sync_last_seq` hech qachon kamaymaydi.
- Fayl raqamlari serverda yo'q raqamlardan keyin boshlansa (masalan ikki fayldan ikkinchisi birinchi yuklandi):
  fayl baribir qo'llanadi va `warnings[]` da `earlier_numbers_missing` qaytadi (`device`, `first_seq`,
  `server_last_seq` — serverdagi `first_seq` dan oldingi eng katta raqam, `message`). 1 dan boshlangan fayl hech
  qachon ogohlantirmaydi. Kassa yangi ulanishda raqamlashni davom ettirgan bo'lsa ham shu ogohlantirish chiqishi
  mumkin: boshqa fayl bo'lmasa menejer kassa sotuvlarini tekshiradi.

**Javob** 200 (`message` — bir qatorli xulosa, masalan «Fayl o'qildi: 57 ta amal yozildi, 0 tasi avval kelgan.»):

```json
{"success": true, "message": "...", "data": {
  "server_time": "2026-11-21T10:00:00.000000Z",
  "complete": true,
  "stopped_reason": null,
  "file": {"version": 1, "device": "<uuid>", "kid": 2, "created_at": "...", "count": 57, "first_seq": 41, "last_seq": 97},
  "device": {"uuid": "<uuid>", "name": "Kassa 1", "prefix": "K1", "last_seq": 97, "pending_ops": 0, "oldest_op_at": null,
             "reported_at": "...", "clock_skew_seconds": null, "clock_warning": false, "revoked_at": null},
  "totals": {"operations": 57, "applied": 55, "conflict": 1, "rejected": 1, "duplicate": 0, "skipped": 0, "pending": 0, "renumbered": 0},
  "results": [{"op_id": "uuid", "seq": 41, "type": "order.open", "status": "applied", "reason": null, "message": null,
               "duplicate": false, "sig_status": "ok", "refs": {}, "line": 2, "device": "<uuid>", "renumbered_from": null}],
  "skipped": [{"line": 9, "op_id": null, "seq": null, "device": null, "reason": "invalid_payload", "message": "..."}],
  "warnings": []
}}
```

`results[]` — serverda qatori bor har amal (`POST /pos/sync` natijasi kabi) va qo'shimcha `line` (fayldagi qator, 1 —
sarlavha), `device` (qaysi qurilma nomidan qo'llangan), `renumbered_from`. `skipped[]` — hech narsa yozilmagan
qatorlar. `file.first_seq`/`last_seq` — sarlavhadagi kassaning o'z amallari bo'yicha, tanadan hisoblangan. `totals`
da `applied`/`conflict`/`rejected` faqat yangi yozilganlar, `duplicate` — avval bor bo'lganlar.

**Audit**: `pos.sync_imported` (qurilma ustida; aktor — yuklagan odam; `kid`, `file_created_at`, `first_seq`,
`last_seq`, `totals`, `complete`, `stopped_reason`, `revoked`, `other_devices` — `dev` qurilmalar uuid lari,
`warnings` — ogohlantirishlar soni); rad etilgan fayl — `pos.sync_import_refused` (yuqorida);
boshqaruv markazida qo'shimcha `admin.pos.sync_imported` (`reason`, `device`, `first_seq`, `last_seq`, `totals`,
`complete`). Kalit, `mac` va amallar mazmuni hech qayerda (javob, audit, log) yo'q.

**Bootstrap**: `GET /pos/bootstrap` → `offline.export` (bool) — `true` bo'lsa server bunday faylni qabul qiladi va
kassa «Navbatni faylga saqlash» hamda nusxadan tiklashni taklif qiladi; `pos.sync_signing` o'chirgichi bilan `false`
(imzosiz fayl hech narsaga yaramaydi).

**Ma'lum cheklov** (jonli sinxrondagi bilan bir xil): xodim tekshiruvi PIN kirishini amal vaqtiga nisbatan o'lchaydi
(oxirgi 48 soat ichida saqlangan vaqt, sessiya oynasi 36 soat). Kassir shu kassaga oxirgi kirganidan **taxminan 3,5
kundan** keyin yuklangan faylning sotuvlari `staff_not_signed_in` bilan rad etiladi, to'lovlari `staff_unverified`
bo'lib yoziladi: faylni **3 kun ichida** yuklang (`docs/OPERATIONS.md`, «Internetsiz sotuvlarni fayldan tiklash»).

Kod: `App\Domain\Pos\Sync\PosSyncImport`, `SyncExportFile`, `SyncSignature::fileMac()`/`verifiesFile()`,
`Management\SyncImportController`, `Admin\AdminPosSyncImportController`. Testlar:
`tests/Unit/PosSync/SyncExportVectorsTest.php`, `tests/Feature/PosSync/PosSyncImportTest.php`,
`PosSyncImportAdminTest.php`.

### Ilova versiyalari va yangilash xabari (M5 S5)

Reyestr: `pos_app_releases` (`app`: `cashier`, `waiter`, `kds`, `customer_display`; `platform`: `android`, `windows`;
`version`, `build`, `file_url`, `sha256`, `size_bytes`, `notes`, `released_at`, `is_minimum`, `minimum_from`,
`withdrawn_at`). "Latest" = olib tashlanmagan eng yuqori versiya (versiya, keyin build), "minimum" = `is_minimum` li
eng yuqori qator. **Hech narsa sotuvni to'xtatmaydi:** smena, buyurtma, hisob, to'lov, chek, qaytarish, offlayn navbat va
sinxronlash versiyaga bog'liq emas (`tests/Feature/PosReleases/PosReleaseRouteInventoryTest.php` marshrutlarda versiya
tekshiruvi yo'qligini isbotlaydi: router hal qilgan middleware (`api` guruhi bilan) va global middleware nomi hamda
manba kodi bo'yicha, va xatti-harakat bo'yicha — minimum allaqachon amalda, ilova `0.0.1+0`: terminalning har bir
marshruti hech qachon 426 qaytarmaydi, smena ochish, buyurtma, hisob, to'lov, qaytarish, sinxronlash, smena yopish
to'liq o'tadi).

**Terminal versiyasi.** Ilovalar har so'rovda `X-Rizqim-App-Version: <version>+<build>` (masalan `1.4.0+7`) yuboradi.
`DeviceTokenGuard` uni `devices.app_version` ga mavjud yurak urishi saqlashi (daqiqada ko'pi bilan bir marta) ichida va
faqat o'zgarganda yozadi: qo'shimcha yozuv yo'q (o'zgarish ko'pi bilan bir daqiqada ko'rinadi). Tushunarsiz qiymat
yoki 32 belgidan uzuni e'tiborga olinmaydi; versiya hech qachon so'rovni (autentifikatsiya, `last_seen_at`) buzmaydi.

**`GET /v1/terminal`** (terminal tokeni) javobiga `data.app_release` qo'shildi:
`{current, latest, minimum, state, url, notes, minimum_from}` yoki `null`.
- `current` — terminal yuborgan versiya (`1.4.0+7`, hali yubormagan bo'lsa `null`). Shu so'rovning
  `X-Rizqim-App-Version` sarlavhasi o'qilsa `current` va `state` undan hisoblanadi (yangilangan ilova bir daqiqa ichida
  eski versiya deb ko'rilmaydi), aks holda saqlangan versiyadan; `latest`, `minimum` — `1.4.0+7`
  ko'rinishida (`minimum`: minimum e'lon qilinmagan bo'lsa `null`); `url` — eng yangi build faylining havolasi;
  `notes` — o'zbekcha izoh; `minimum_from` — ISO vaqt (minimum bo'lmasa `null`).
- `state`: `ok` (eng yangisi yoki versiya noma'lum); `update_available` (yangisi bor, yoki minimumdan past lekin
  `minimum_from` hali kelmagan); `update_required` (minimumdan past **va** `minimum_from` o'tgan: qizil xabar).
  `minimum_from` — minimum e'lon qilingan kundan 14 kun keyin (ega javobi 8), xodim boshqa kun tanlamasa.
  Keyinga e'lon qilingan yangi minimum kuchdagisini bekor qilmaydi: undan past terminalda `minimum` va `minimum_from`
  kuchdagisiniki, `state` `update_required` bo'lib qoladi; undan yuqorisiga yangisi jim xabar bilan aytiladi.
- `null`: terminalning ilovasi va platformasi uchun reyestrda reliz yo'q (yoki terminal platformasini aytmagan): ilova
  hech qanday xabar ko'rsatmaydi. Ilova `app` ni qurilmadagi yozuvdan, bo'lmasa `X-Rizqim-App` dan, bo'lmasa terminal
  turidan oladi.

**`POST /v1/devices/pair`** — `app`, `platform` va `app_version` (yoki `X-Rizqim-App-Version`) berilgan, reyestrda shu
ilova va platforma uchun minimum bor, versiya undan past **va** `minimum_from` o'tgan bo'lsa (`GET /terminal` holati
`update_required` bo'ladigan holat) **426** va kod **sarflanmaydi**. Ixtiyoriy `pending_operations` (butun son, >= 0):
terminalda hali yuborilmagan amallar soni (yetim navbatlar bilan). `> 0` bo'lsa 426 **hech qachon** qaytmaydi: terminal
ulanadi, navbatni yuboradi, keyin qizil xabar ko'rsatadi. Imtiyoz davrida (`minimum_from` dan oldin) ham ulanadi:
`{success: false, message, data: {reason: "app_outdated", current, minimum, url}}` (`url` — eng yangi build). Ma'lumot
yetishmasa yoki minimum bo'lmasa ulash avvalgidek ishlaydi (ulash — sozlash, pul yo'li emas).

**`GET /v1/pos/releases`** (ochiq, tokensiz; pos.rizqim.uz sahifasi o'qiydi): 5 daqiqa keshlanadi
(`Cache-Control: public, max-age=300`; reyestr o'zgarsa kesh darhol tozalanadi), manzil bo'yicha daqiqada 30 ta
(`POS_RELEASE_MANIFEST_PER_MINUTE`, undan keyin 429). Javob: `{success: true, data: {releases: [{app, platform, version,
build, file_url, sha256, size_bytes, notes, released_at, is_minimum, minimum_from, is_latest}]}}` — olib tashlanmaganlari,
ichki id siz, ilova, platforma, keyin eng yangisi birinchi. Reyestr bo'sh bo'lsa `releases: []`.

**Boshqaruv markazi** (`/api/v1/admin/pos/releases`, faqat RIZQIM jamoasi; o'qish `admin.devices.view`, yozish
`admin.stores.manage` + step-up + `reason`; har bir yozuv `admin.pos.release_*` nomi bilan jurnalga yoziladi, qatorning
oldingi va keyingi maydonlari bilan):
- `GET /pos/releases?app=&platform=&withdrawn=` -> `data: {data: [qator]}` (olib tashlanganlari ham, `withdrawn_at`).
  Qator: `{uuid, app, platform, version, build, label, file_url, sha256, size_bytes, notes, released_at, is_minimum,
  minimum_from, withdrawn_at, is_latest, created_at}`. `GET /pos/releases/{uuid}` — bitta qator, 404 `not_found`.
- `POST /pos/releases` `{app, platform, version, build?, file_url (https), sha256, size_bytes, notes?, released_at?,
  is_minimum?, minimum_from?, reason}` -> 201 qator (`admin.pos.release_created`); bir xil (app, platform, version, build)
  ikkinchi marta (bir vaqtda ikki so'rov bo'lsa ham): 409 `release_exists`. `is_minimum` va `minimum_from` bo'lmasa: hozirdan 14 kun keyin.
- `PATCH /pos/releases/{uuid}` `{notes?, file_url?, sha256?, size_bytes?, released_at?, is_minimum?, minimum_from?,
  reason}` (`admin.pos.release_updated`); app, platform, versiya va build o'zgarmaydi. `is_minimum: false` `minimum_from`
  ni tozalaydi.
- `POST /pos/releases/{uuid}/withdraw` va `/restore` `{reason}` (`admin.pos.release_withdrawn`, `release_restored`):
  olib tashlangan reliz "latest"/"minimum" emas va manifestdan chiqadi; qaytadan qilsa o'zgarish ham, jurnal yozuvi ham yo'q.
- `DELETE /pos/releases/{uuid}` `{reason}` -> `{uuid}` (`admin.pos.release_deleted`): xato qo'shilgan qator uchun.
- `GET /pos/devices`: `latest_version`, `outdated`, `counts.outdated` endi reyestrdan (ilova va platforma bo'yicha);
  `latest_versions` kaliti `<app>/<platform>` (`cashier/android`), qiymati `1.4.0+7`. Reyestr bo'sh bo'lsa hech kim
  "eskirgan" emas.

**Ega xabari.** `php artisan pos:notify-outdated-apps` (har kuni 05:11 UTC): minimumdan past versiyada ishlayotgan
va `minimum_from` o'tgan terminallar haqida do'konning admin chatiga va har bir egaga **bitta** xabar (terminal nomlari,
filial, versiya -> minimum, yuklab olish havolasi). Har terminal uchun har bir minimum e'lonida bir marta
(`devices.app_outdated_notified_release_id`); yuqoriroq yangi minimum yangi davr. 30 kundan beri ko'rinmagan,
bekor qilingan terminallar tilga olinmaydi. Terminal hech qachon to'xtatilmaydi. Terminal faqat xabar muvaffaqiyatli
jo'natilgandan keyin "xabar berilgan" deb belgilanadi (jo'natib bo'lmasa keyingi ishga tushishda yana urinadi); bitta
do'kondagi xato boshqa do'konlarga xabar yuborishni to'xtatmaydi.

Kod: `App\Domain\Pos\Releases\PosAppReleases`, `AppVersion`, `AppReleaseState`, `PosAppOutdatedNotice`;
`App\Models\PosAppRelease`; `Admin\AdminPosReleaseController`; `Device\PosReleaseManifestController`. Testlar:
`tests/Feature/PosReleases/*`.

### GET /pos/sync/errors va resolve

`GET /pos/sync/errors?branch_id=&device=&all=&page=` — yangisi birinchi, sahifada 50 ta; `all=1` hal qilinganlarini
ham. Har qator: `op_id`, `seq`, `type`, `type_label`, `status`, `reason`, `message`, `staff`, `device`, `occurred_at`,
`received_at`, `applied_at`, `clock_skew_seconds`, `order` (`uuid`, `local_number`, `short_code`, `table_ref`,
`status`), `payload`, `refs`, `resolved_at`, `resolved_by`, `resolution`, `resolution_note`.

`POST /pos/sync/errors/{opId}/resolve` `{"resolution": "resolved"|"dismissed", "note": "..."}` — audit
`pos.sync_error_resolved` / `pos.sync_error_dismissed`. `Idempotency-Key` ixtiyoriy.

### Bootstrap `offline` qismi

`GET /pos/bootstrap` da `offline`: `device_prefix` (kassaga bir marta beriladi: `K1`, `K2`…), `next_local_number`,
`business_date`, `day_type`, `service_charge_locked` (P6-22: stolovaya qulfi — xizmat haqi qoidalaridagi har foiz 0),
`fees[]` (`hall_id`, `channel`, `service_charge_percent`, `place_fee_amount`, `place_fee_mode`; P6-22: `rules` — shu
qatorning xizmat haqi qoidalari `{by_order_type, large_group_min_guests, large_group_percent, cover_amount}`, faqat
`service_charge_rules` moduli bilan, aks holda `null`; `service_charge_notice` — schyotdagi e'lon), `places[]` (`table_id`, `hall_id`, `room_fee`, `min_spend`, `min_spend_mode`), `guest_items[]`
(`hall_id`, `variant_uuid`, `quantity_per_guest`, `sort_order`) va `limits` (`batch_size` 50, `warn_after_minutes` 15,
`alert_after_minutes` 120, `max_queued_orders` 500, `menu_max_age_hours` 24, `contact_max_age_hours` 24,
`fiscal_warn_hours` [24, 40], `fiscal_limit_hours` 48, `clock_skew_warn_seconds` 300). M5 S2: `discount` (bool) —
`true` bo'lsa server `order.discount` amalini qabul qiladi va kassa internetsiz chegirma taklif qilishi mumkin; kalit
yo'q yoki `false` bo'lsa kassa oflaynda chegirma bermaydi (eski server). M5 S3: `signing`, `signing_kid`
("Imzolangan navbat"). M5 S4: `export` (bool) — server kassaning navbat faylini qabul qiladi ("Navbat faylidan
tiklash"); `pos.sync_signing` o'chiq bo'lsa `false`.
M5 S6-a: `staff_resume` (bool, doim `true`) — server PIN'siz davom etgan xodim belgisini yozadi (pastda): faqat shunda
kassa ilova internetsiz qayta ishga tushganda "Davom etish: (ism)" taklif qiladi. Egasining Q1 qarori (21.11.2026):
`staff_window_over` (bool, doim `true`) — server 12 soatdan keyingi belgini yozadi (pastda): faqat shunda davom ettirilgan
xodim PIN bilan kirganidan 12 soat o'tgach ham (hali internetsiz) to'lov olib, ochiq buyurtmani yopa oladi; kalit yo'q
bo'lsa (eski server) kassa 12 soatda xodimni chiqaradi.

**PIN'siz davom etilgan amallar (M5 S6-a).** Kassa PIN'siz davom etayotgan xodim navbatga qo'ygan har amal
`payload` iga `staff_continued: true` qo'yadi (M5 S1: PIN sessiyasi uzilish paytida tugagan; S6-a: ilova internetsiz
qayta ishga tushgan va oxirgi xodim kassaning maxfiy xotirasidan davom ettirilgan — shunda `staff_resumed: true` ham;
buni kassa faqat bootstrap `offline.staff_resume: true` aytgan serverga yuboradi). Serverning xodim tekshiruvi
o'zgarmaydi (36 soatlik PIN oynasi; chegirma baribir rad etiladi, `cause: "staff_continued"`). Server belgini yozadi:
amal qatorining `payload` i (o'zgarmagan holda), buyurtmaning `sync_flags` ida `{flag: "staff_continued", resumed,
staff_id, op_id, at}` (ma'lumot uchun, `conflict` emas; buyurtmaga bir marta, har `bill.pay` uchun yana bittadan —
`payments`: shu amal olgan to'lovlar uuid'lari), X/Z hisobotda `continued: {count, amount}` — smenadagi shunday
to'lovlar (S6 dan oldin saqlangan Z hisobotda bu kalit yo'q), "Tekshiriladigan yozuvlar" (`GET /pos/sync/errors`,
`/pos/sync/errors/{op_id}`, `GET /pos/sync/status` `errors[]`, admin `GET /admin/pos/sync-errors`) qatorida
`staff_continued: bool`. Belgilangan to'lov xodim tekshiruvidan o'tmay (`staff_unverified`, `payment_unverified`, qutqaruv
fayli `suspect`) schyotga yoki schyotsiz yozilganda ham buyurtma `staff_continued` belgisini `payments` bilan oladi va
`continued` ga kiradi (qaytarilgan to'lov oldingidek sanaladi).

**12 soatdan keyin (egasining Q1 qarori, 21.11.2026).** Davom ettirilgan xodim PIN bilan kirganidan 12 soat o'tgach (hali
internetsiz) kassa faqat `bill.create` (to'lanadigan ochiq buyurtmaning schyoti), `bill.pay` va `order.close` ni navbatga
qo'yadi, ularga `staff_window_over: true` ham qo'shib (faqat bootstrap `offline.staff_window_over: true` aytgan serverga).
Server belgilangan `bill.pay` ni xodim tekshiruvidan o'tsa ham xodim tekshiruvidan o'tmagan to'lov kabi yozadi: ochiq
schyotga (bo'lmasa schyotsiz), `status: "conflict"`, `reason: "staff_unverified"`, belgidagi `reason:
"staff_window_over"`, audit `pos.offline_payment_staff_unverified` — hech qachon rad etilmaydi va tashlanmaydi.
`bill.create` va `order.close` odatdagidek qo'llanadi. Buyurtma `staff_continued` belgisini (`window_over: true` va
`payments` bilan) oladi, to'lov X/Z `continued` ga kiradi.

### Smenani yopish

`POST /pos/shifts/{uuid}/close` yangi 409 sabablari (ikkalasi ham `force` bilan o'tkaziladi):

- `shift_has_unsynced_ops` — kassa navbatida serverga yetmagan amallar bor (`devices.sync_pending_ops > 0`); boshqa
  tekshiruvlardan oldin.
- `shift_has_sync_errors` — smena ochilgandan beri ko'rib chiqilmagan rad etilgan amallar bor.

Migratsiyalar (qo'shimcha, qaytariladigan): `2026_10_28_100000_create_pos_sync_operations_table`,
`2026_10_28_100100_add_offline_columns_to_orders_tables` (orders: `local_number`, `offline_created_at`, `synced_at`,
`sync_flags`; order_items: `client_line_id`, `price_source`; payments: `offline_paid_at`, `synced_at`; menu_batches:
`oversold_quantity`; devices: `sync_*`; fiscal_receipts: `sold_at`).

P3-35 migratsiyalari (qo'shimcha, qaytariladigan): `2026_10_29_100000_add_lease_to_fiscal_receipts_table`
(`lease_token`, `leased_until`), `2026_10_29_100100_create_menu_price_history_table` (bugungi narxlar bilan
to'ldiriladi).

Testlar: `tests/Feature/PosSync/PosSyncFlowTest.php`, `PosSyncConflictsTest.php`, `PosSyncAccessTest.php`,
`PosSyncReviewFixesTest.php` (P3-35).

## Lokal ko'prik (P6, "Uskunalar va lokal tarmoq")

Internet uzilsa asosiy kassa (markaz) Wi-Fi orqali ofitsiant, KDS va mijoz ekraniga xizmat qiladi
([POS_SPEC.md](POS_SPEC.md) 5.5). Qurilmalar orasidagi shartnoma (kadr, shifr va imzo, beacon, xabarlar) —
[`pos/packages/pos_lan/README.md`](../pos/packages/pos_lan/README.md). Server tomoni:

| Metod | Yo'l | Kim | Vazifasi |
|---|---|---|---|
| GET | `/pos/bootstrap` → `lan` | terminaldagi PIN sessiyasi | shu terminalning LAN kalitlari va oflayn granti (pastda) |
| GET | `/pos/lan` | terminal tokeni (`auth:device`) | xuddi shu bo'lim, grantsiz (xodimsiz mijoz ekrani uchun); do'kon bo'yicha ulangan terminalga `data: null` |
| GET | `/owner/pos/lan?branch_id=` | ega, `settings.manage`, PIN sessiyasidan emas | markaz kassa (`hub.device`, `name`, `chosen`), `candidates` (filialning faol kassalari: `uuid`, `name`, `platform`, `app`, `last_seen_at`; ofitsiant telefoni hech qachon), `port`, `key_id`, `rotated_at` |
| PUT | `/owner/pos/lan` | ega | `branch_id`, `hub_device_id` (filialning faol kassasi uuid'si yoki `null` — standart), `port` (1024–65535); audit `settings.pos_lan_changed` |
| POST | `/owner/pos/lan/rotate` | ega | yangi filial siri (`key_id` + 1); audit `pos.lan_key_rotated` (kalitning o'zi hech qayerda yo'q) |

**Markaz:** egasi tanlagan faol kassa; tanlanmagan bo'lsa — filialning "chop etuvchi" kassasi
(`pos_settings.printing_device_id`), u ham bo'lmasa markaz siri oxirgi berilgan kassa (hali faol bo'lsa: yangi kassa
ulansa markaz jim ko'chmaydi — review C5), u ham bo'lmasa filialning birinchi ulangan kassa ilovasi
(`devices.app = cashier`), u ham bo'lmasa ilovasi noma'lum (B bosqichidan oldin ulangan), **smena ochilgan** birinchi
faol POS terminali (review S4: ofitsiant telefoni smena ochmaydi; smenasiz noma'lum terminalni faqat ega tanlay oladi).
Ofitsiant telefoni (`app = waiter`) hech qachon markaz bo'lmaydi va `candidates` da yo'q. Bitta filialda bitta. Sir
boshqa qurilmaga o'tsa — audit `pos.lan_hub_changed` (`before.device` / `after.device`, kalitsiz). Terminal uzilsa, kalit
almashsa yoki markaz/port o'zgarsa — `pos-branch.{id}` ga `pos.lan_changed`.

**Ilova turi (P6 B).** Ilovalar ulanishda `POST /devices/pair` ga `app` yuboradi (`cashier`, `waiter`, `kds`,
`customer_display`; boshqa qiymat — 422). Kod turiga mos kelsa (`cashier`/`waiter` — `pos`, `kds` — `kds`,
`customer_display` — `display`) `devices.app` ga yoziladi, mos kelmasa tashlab yuboriladi (ulash buzilmaydi); eski
qurilmalarda `null`. Review S4: ilovalar har so'rovda `X-Rizqim-App` sarlavhasini ham yuboradi (`RizqimClient(app:)`);
`GET /pos/bootstrap` va `GET /pos/lan` uni ilovasi yozilmagan terminalga yozadi (kod turiga mos bo'lsa; yozilgani
o'zgarmaydi). O'zini `waiter`, `kds` yoki `customer_display` deb aytgan so'rov hech qachon `role: hub` va `hub_secret`
olmaydi (ega tanlagan bo'lsa ham).

**Bootstrap `lan`** (oddiy xodim yoki ega web kirishida, boshqa filial yoki do'kon bo'yicha ulangan terminalda — `null`):
`v` (1), `branch_id`, `key_id`, `role` (`hub` | `client`), `device` (shu terminal), `device_key` (base64,
`HMAC-SHA256(S, "rizqim-lan/v1/device/" + uuid)`), `beacon_key` (`HMAC(S, "rizqim-lan/v1/beacon")`), `hub` (`device`,
`name`, `port`), `hub_secret` (filial siri `S` — faqat `role: hub`), `devices` (markaz qabul qiladigan terminallar:
filialning faol POS, KDS va mijoz ekranlari — faqat markazga), `grant` (PIN sessiyasining imzoli oflayn granti:
`base64url(json).base64url(HMAC(K_G, ...))`, `K_G = HMAC(S, "rizqim-lan/v1/grant")`; payload `v`, `kid`, `branch_id`,
`device`, `staff_id`, `name`, `role`, `permissions[]`, `session`, `iat`, `exp` = PIN kirish vaqti + 36 soat — review C8),
`clock_window_seconds`
(120). Sir serverda shifrlangan (`branch_lan_settings.secret`). Kassa kalitlarni xavfsiz xotirada saqlaydi, oflayn
nusxaga yozmaydi.

**Relay (`POST /pos/sync`).** Markaz LAN orqali olgan amalni `operations[].origin_device` (o'sha terminal uuid'si),
mijoz bergan `op_id` va o'z `seq` i bilan yuboradi. Server uni kelib chiqqan terminalniki sifatida qo'llaydi (xodim —
o'sha terminalda amal vaqtidan (`occurred_at`, 48 soat oynasida) oldingi 36 soat ichida PIN bilan kirgan va huquqi bor
— review C8: uzoq uzilishdan keyin ham; buyurtmaning `device_id` si — o'sha terminal;
`pos_sync_operations.origin_device_id`). Qabul qilinmaydi (`rejected`, "Tekshiriladigan yozuvlar"da `origin_device` bilan):
yuboruvchi filial markazi emas — `relay_not_hub` (markaz almashgan bo'lsa, eski markazning almashishdan oldingi
amallari 48 soat qabul qilinadi — u hali markaz bo'la oladigan kassa bo'lsa); `origin_device` noma'lum yoki boshqa do'konniki — `origin_unknown`; boshqa filialniki —
`origin_wrong_branch`; uzilgan — `origin_revoked`; `bill.create`, `bill.pay`, `order.close` — `relay_not_allowed`.
Review P6 C1: relay amalida `payload.idempotency_key` bo'lmasa uning `op_id` si kalit hisoblanadi (ofitsiant ilovasi
javobi yo'qolgan onlayn so'rovni markazga xuddi shu `Idempotency-Key` bilan `op_id` qilib yuboradi): server shu xodim
shu kalit bilan onlayn bajargan amalni qayta qo'llamaydi (`applied`, `refs.replayed: true`); `order.open` da onlayn
ochilgan o'sha buyurtma qaytadi (`refs.order_uuid`) va relay'dagi `order` id'si unga `external_id` bo'lib yoziladi
(bo'sh bo'lsa) — keyingi relay amallari uni shu id bilan topadi. Kassaning o'z oflayn `order.open` i ham
`idempotency_key` bilan shunday ishlaydi.
Yangi amal turlari (kassaning o'zi ham yuborishi mumkin): `kitchen.bump` / `kitchen.recall` (`order`, `line`;
`kitchen.manage`; KDS onlayndagi qoidalar), `kitchen.assembled` (`order`; yig'ish shart bo'lmasa — `applied`,
`refs.changed: false`), `bill.request` (`order`, `printed_on_lan?`; `orders.manage`, ofitsiant qoidasi).
Taom yuboradigan amallarda ham (`order.open`, `order.round`, `order.send`, `order.course_send`) relay
`printed_on_lan: true` bo'lishi mumkin (L sharhi): markaz sex markalarini o'zi chiqargan, server ularni so'ramaydi (markaz
printeri yetmaydigan sexdan tashqari). Belgi bo'lmasa marka kassadan so'raladi, so'rovning `source_key` i — amalning `op_id` si (onlayn so'rovda — uning `Idempotency-Key` i).
Markaz amalni navbatga yozgandan **keyin** chiqargan markalar to'plam bilan aytiladi (LR sharhi C2): so'rov tanasidagi ixtiyoriy
`printed_tickets: [{op_id, stations: [station_id | null]}]` (`null` — sexsiz taomlar; imzoga kirmaydi). Server bu sexlarni
hech bir kassadan so'ramaydi, oldin so'ragan bo'lsa (takroriy amal ham) chiqqan deb yopadi. O'qib bo'lmagan yozuv tashlab
ketiladi va navbatni to'xtatmaydi.
`printed_on_lan: true` (P6 B) — markaz so'rovni internetsiz LAN orqali olib, pre-check'ni o'z printerida chiqargan:
server navbat yetganda filialning avtomatik schyot chop etishini (`bill.print_requested`) **qayta qilmaydi**.
Review P6 C6: markaz pre-check'ni navbatga yozishdan **oldin** chiqaradi va `printed_on_lan` haqiqiy natijani aytadi;
uzilish boshida (kassa hali "internet bor" deb biladi, so'rov navbatda 8 soniyadan ko'p javobsiz turdi) markaz uni o'zi
chiqaradi — server keyin bu so'rovni e'lon qilsa, `request_id` amalning kaliti (`idempotency_key`, relay'da `op_id`)
bo'ladi va markaz uni qayta chiqarmaydi (kassada LAN orqali chiqarilganlar ro'yxati diskda).

Migratsiyalar (qo'shimcha, qaytariladigan): `2026_11_16_200100_create_branch_lan_settings_table`,
`2026_11_16_200200_add_origin_device_to_pos_sync_operations_table`, `2026_11_17_100100_add_app_to_devices_table` (P6 B),
`2026_11_18_150100_create_pos_bill_print_requests_table` (review C2: saqlangan schyot chop etish so'rovlari, 2 kun).
Testlar: `tests/Feature/PosLan/PosLanKeysTest.php`, `PosLanRelayTest.php`, `PosLanHubAppTest.php` (P6 B),
`PosLanHubTrustTest.php` (review: S4, C5, S5, S8, C8), `PosBillPrintInboxTest.php` (C2, C6),
`tests/Feature/PosBilling/PosBillPrintRoutingTest.php` (C3, C4),
`tests/Unit/PosLan/LanKeysTest.php` (Dart bilan bir xil kalit vektorlari).

## Kassadagi chegirma va kassir huquqlari (P3-37)

Egasining 24.10.2026 qarori ([POS_SPEC.md](POS_SPEC.md) 2.9, 2.10, 11): kassir schyot nusxasini chiqaradi va kassaga
pul kiritadi/chiqaradi menejersiz; chegirmani o'z chegarasigacha o'zi beradi; qaytarish va bekor qilish menejer PIN
bilan qoladi. Har bir rol huquqini ega do'kon bo'yicha o'zgartiradi (`GET/PUT /owner/permissions`, pastda).

### `POST /pos/orders/{uuid}/discount`

Boshqa POS buyurtma amallari kabi: oddiy xodim kirishi yoki terminaldagi PIN sessiyasi, `Idempotency-Key` majburiy
(yo'q — 428), `version` (eskisi — 409 `version_conflict`). Marshrut `permission:orders.discount,orders.manage`.

So'rov:

| Maydon | Tur | Ma'nosi |
|---|---|---|
| `version` | int | buyurtmaning terminaldagi versiyasi |
| `kind` | `"percent"` \| `"amount"` | foiz yoki summa |
| `value` | son yoki satr, 2 xonagacha | `percent`: 0 < v ≤ 100; `amount`: 0 < v ≤ taomlar summasi (`charges.items_subtotal`). `0` — chegirmani olib tashlash |
| `reason` | string ≤255 | majburiy (`value` 0 bo'lsa — yo'q) |
| `approval_token` | string? | menejerning `orders.discount` uchun bir martalik tasdig'i (`POST /pos/approvals`) |

Qoidalar:

- Chegirma butun buyurtmaning **taomlariga** (xizmat haqi, xona puli va boshqa qatorlardan oldin); xizmat haqi va
  minimal summa farqi chegirmadan keyingi summadan hisoblanadi.
- `orders.discount` — buyurtmaning hisoblangan chegirma summasi, butun so'mgacha (half-up). Foiz **foizligicha
  qoladi**: taom qo'shilsa yoki o'chirilsa qayta hisoblanadi. Summa taomlardan oshmaydi (taomlar kamaysa, chegirma ham
  taomlar summasigacha tushadi; yana ko'paysa — to'liq qaytadi).
- Kim: `orders.discount` (ega, menejer) — har qanday; kassir (`pos.take_payment`) — filialning
  `pos_settings.cashier_discount_max_percent` gacha (summa — taomlarga nisbatan foizi bo'yicha), faqat schyot
  chiqmaguncha (schyot chiqqach buyurtma qulflangan: chegirma faqat menejer bilan); qolgan hollarda 403
  `approval_required` (`data.permission = orders.discount`) — menejer PIN tasdig'i bilan qayta yuboriladi (noto'g'ri
  token — 403 `approval_invalid` va h.k.). Chegirmani olib tashlash (`value` 0) — `orders.manage` yetarli. Ofitsiant
  qoidasi amal qiladi.
- Rad etiladi: buyurtma yopilgan yoki bekor qilingan — 422 `order_closed`; schyotida to'lov bor yoki to'langan — 409
  `paid_bill_affected` (avval to'lovni qaytaring); noto'g'ri qiymat — 422 (`errors.value`, `errors.reason`,
  `errors.kind`). Chiqarilgan (lekin to'lanmagan) schyot buyurtmaga mos kelmay qoladi: uni va nusxasini chop etish
  409 `order_changed`, schyot qayta tuziladi (`POST /pos/orders/{uuid}/bills`).
- Javob — buyurtma (`GET /pos/orders/{uuid}` shakli) yangi maydonlar bilan: `discount_kind` (`percent`|`amount`|`null`),
  `discount_value` (kiritilgan qiymat, `"10.00"` yoki `"50000.00"`; `null`), `discount_reason`, `discount_by` (xodim
  id), `discount` (summa), `discount_promo` (M5 S2: `true` — chegirma promo-kodniki (`POST .../promo`), `false` — qo'lda
  berilgan yoki yo'q; kassa promo-kodni sabab matnidan emas, shu maydondan biladi; qo'lda berilgan chegirma — onlayn
  yoki `order.discount` orqali — uni `false` qiladi).
- Jurnal `pos.order.discount` (`before`/`after`: `kind`, `value`, `amount`, `reason`; `payload`: `items_subtotal`,
  `percent`, `approved_by`, `removed`). Chegirma taomlarning `pos_settings.alerts.discount_percent` foizidan kam
  bo'lmasa — egaga xabar (olib tashlash xabar bermaydi). Real-time: `order.items_changed` (`change: charges_changed`).
- Internetsiz rejim (M5 S2): `order.discount` sinxronlash amali, hamma uchun filialning kassir chegarasigacha —
  "Internetsiz chegirma" bo'limi.

Pul oqimi: schyotlar chegirmani taomlar summasiga proporsional bo'ladi (`order_bill_items.discount_amount`,
`order_bills.discount`); fiskal chekda har bir taom qatori chegirmadan keyingi summada, chek jami — schyot jami; X/Z
hisobotida `discounts` — chegirmali schyotlar soni va chegirma summasi, `sales.discount` — summa.

### Kassir huquqlari va kassadan chiqim

- Kassirning standart huquqlariga `pos.reprint_bill` (schyot nusxasi, "NUSXA") va `pos.cash_in_out` (kirim, chiqim, ish
  haqi, bozorlik) qo'shildi ([AUTH.md](AUTH.md)). Ega ularni do'kon bo'yicha olib qo'ysa, avvalgidek menejer PIN
  tasdig'i so'raladi.
- Bitta chiqim harakati (`cash_out`, `wage`, `purchase`) `pos_settings.alerts.cash_out_amount` dan kam bo'lmasa (standart
  500 000 so'm, `null` — o'chiq), egaga xabar boradi (summa, sabab — kategoriya va izoh, xodim, kim). Kirim xabar
  bermaydi.
- Schyot nusxasi ham, birinchi chop etish kabi, buyurtma schyotdan keyin o'zgargan bo'lsa (to'lanmagan schyot)
  chiqmaydi: 409 `order_changed`.

### `GET/PUT /owner/permissions` (rol huquqlari sahifasi)

`permissions.manage` (ega), `not-staff-session`; do'konsiz hisob — 403 `store_required`.

`GET /owner/permissions` javobi (`data`):

```json
{
  "roles": [{"role": "owner", "label": "Biznes egasi", "editable": false}, {"role": "cashier", "label": "Kassir", "editable": true}],
  "permissions": [{"key": "orders.discount", "label": "Chegirma berish", "grantable": true}],
  "matrix":   {"cashier": {"orders.discount": false, "pos.reprint_bill": true}},
  "defaults": {"cashier": {"orders.discount": false, "pos.reprint_bill": true}}
}
```

- `roles` — `owner` (o'zgarmaydi), `manager`, `cashier`, `waiter`, `cook`, `courier` tartibida.
- `permissions` — hamma ruxsat kaliti va o'zbekcha nomi; `grantable: false` (orders.refund, finance.manage,
  settings.manage, zones.manage, staff.manage, audit.view, permissions.manage) boshqa rolga berilmaydi, faqat olib
  qo'yiladi.
- `matrix` — do'konning amaldagi jadvali: rol → ruxsat kaliti → `true|false` (har rol va har kalit bor). `defaults` —
  xuddi shu shaklda standart jadval; farq qiladigan katak — shu do'konning o'zgartirishi.

`PUT /owner/permissions {role, permission, allowed}`: `role` — `manager|cashier|waiter|cook|courier` (ega — 422),
`permission` — kalit, `allowed` — `true` (berish), `false` (olib qo'yish), `null` (standartga qaytarish; standart
qiymatning o'zi yuborilsa ham shunday). Berib bo'lmaydigan ruxsatni berish — 422. Javob: `{role, permission, allowed}`
(amaldagi qiymat). O'zgarsa jurnal `permissions.changed`; shu roldagi hamma xodimga darhol ta'sir qiladi (terminal PIN
sessiyalari ham).

Migratsiya (qo'shimcha, qaytariladigan): `2026_10_30_100000_add_discount_details_to_orders_table` (orders:
`discount_kind`, `discount_value`, `discount_reason`, `discount_by`).

Testlar: `tests/Feature/PosDiscountTest.php`, `tests/Feature/PosDiscountEndToEndTest.php` (chegirma → ikki schyot →
to'lov → cheklar → X/Z), `tests/Feature/PosBilling/PosCashierPermissionsTest.php` (katta chiqim xabari, to'liq
qaytarilgan buyurtmani bekor qilish), `PosBranchSettingsApiTest`, `PermissionMatrixTest`.

## Admin API (P4-11)

Boshqaruv markazi (`platform/admin`) uchun: RIZQIM jamoasining kirishi, 2FA, jamoa, rollar, harakatlar jurnali,
qidiruv. Hammasi `/api/v1/admin` ostida, OpenAPI'da **Admin** guruhi. Kod: `routes/api_admin.php`,
`app/Http/Controllers/Api/V1/Admin`, `app/Services/Admin`.

### Kim kiradi

- Jamoa a'zosi — kamida bitta platforma roli bor foydalanuvchi: `superadmin`, `operator`, `support` (Yordam),
  `finance` (Moliya), `sales` (Savdo va ulash), `viewer` (Faqat ko'rish).
- **Bir nechta rol (Wave P).** A'zo bir nechta rolga ega bo'lishi mumkin (masalan `operator` + `sales`): ruxsatlari —
  rollari ruxsatlarining birlashmasi (har bir rol o'z o'zgartirishlari bilan); orasida `superadmin` bo'lsa — hammasi.
  Saqlanishi: `users.platform_roles` (jsonb ro'yxat, `PlatformRole` tartibida: superadmin, operator, support, finance,
  sales, viewer). `users.platform_role` qoldirildi — **asosiy rol** (ro'yxatning birinchisi, superadmin bo'lsa doim
  u): eski ilovalar va SQL filtrlari ("jamoa a'zosimi", "superadminmi") uchun. Ikkalasini `User` modeli birga yozadi;
  bazadagi CHECK cheklovi ularning ajralishiga yo'l qo'ymaydi. Ruxsat va jamoa qoidalari faqat ro'yxatni o'qiydi.
  `users.role`: ro'yxatda `superadmin` bo'lsa `super_admin`, aks holda `platform`. CHECK buni ham ushlaydi: ro'yxatda
  faqat ma'lum rollar, har biri bir marta; `super_admin` faqat `superadmin` bilan; do'kon darajasidagi rol (`owner`,
  `cashier`, `customer`...) bilan platforma roli bo'lmaydi.
- Eski `super_admin` lar avtomatik `superadmin` bo'ldi (P4-25 dan beri faqat boshqaruv markaziga kiradi; eski Filament
  panellari P4-33 da olib tashlandi). 2FA'ni ular `php artisan rizqim:admin:invite <email>` havolasi (yoki boshqa superadmin "2FA ni tiklash")
  orqali o'rnatadi: faqat parol bilan o'rnatib bo'lmaydi (pastda, `setup_not_allowed`; docs/OPERATIONS.md, 10-bo'lim).
- Boshqa rollar uchun yangi `users.role = platform`: do'kon huquqi ham, mijoz imkoniyati ham yo'q; hamkor paneli,
  Mini App va POS ga kira olmaydi.

### Token: alohida `admin` turi

- Sessiya — Sanctum token qatori, nomi va yagona huquqi `admin` (`App\Auth\AdminTokenGuard`, guard `auth:admin`).
  Har kirish — bitta qator; "Sessiyalarim"da ko'rinadi va bekor qilinadi.
- Muddat: kirishdan 12 soat (`ADMIN_SESSION_LIFETIME`), so'rovsiz 60 daqiqa (`ADMIN_SESSION_IDLE`) o'tsa tugaydi —
  keyin 401.
- **Ikki tomonlama devor:** admin tokeni do'kon, mijoz va terminal endpointlarida 401 oladi (superadmin'niki ham);
  do'kon, mijoz, xodim va terminal tokenlari `/admin/*` da 401 oladi. `platform` rolidagi a'zoning boshqa tokenlari
  umuman ishlamaydi; o'chirilgan a'zoniki ham.

### Kirish ketma-ketligi (`/admin/auth`, cheklangan)

1. `POST /admin/auth/login {email, password}` → `data: {status: "otp_required" | "setup_required", challenge_token,
   expires_at}`. Challenge 5 daqiqa, bir marta ishlatiladi. Noma'lum email va noto'g'ri parol — bir xil 422
   `invalid_credentials`. O'chirilgan a'zo (faqat to'g'ri paroldan keyin) — 403 `member_disabled`.
   `setup_required` faqat **o'rnatish oynasi** ichida: taklifni qabul qilgandan yoki 2FA tiklangandan keyin 24 soat
   (`users.two_factor_setup_allowed_until`, 2FA yoqilganda yopiladi). 2FA'siz a'zo oynadan tashqarida to'g'ri parol
   bilan 403 `setup_not_allowed` oladi (challenge berilmaydi): parolni topgan odam o'z ilovasini ulay olmaydi. Yo'l —
   yangi taklif (`rizqim:admin:invite`) yoki 2FA'ni tiklash.
2. `POST /admin/auth/2fa/setup {challenge_token}` (faqat `setup_required`) → `{secret, otpauth_uri, qr_svg}` (issuer
   `RIZQIM`, label — email; QR serverda chiziladi, SVG matn). Shu challenge bilan qayta so'ralsa — o'sha kalit.
   2FA yoqilgan bo'lsa — 409 `two_factor_already_enabled`.
3. `POST /admin/auth/2fa/confirm {challenge_token, code}` → sessiya `{token, expires_at, member}` va
   `recovery_codes` (10 ta, faqat shu javobda; bazada xeshlangan).
4. `POST /admin/auth/2fa/verify {challenge_token, code | recovery_code}` → sessiya `{token, expires_at, member}`.
   Zaxira kodi bir marta ishlaydi. Qabul qilingan kod (yoki undan eskisi) qayta ishlamaydi — 30 soniyalik oyna
   ichida ham.
5. `POST /admin/auth/invite/accept {token, password}` (taklif havolasidan; parol kamida 12 belgi, email emas) →
   `setup_required` challenge (keyin 2- va 3-qadam; o'rnatish oynasi 24 soatga ochiladi). 2FA'si bor a'zoga
   (`rizqim:admin:invite` bilan unutilgan parol) — `otp_required`. Hisobi bor a'zoning barcha sessiyalari yopiladi.
   Eskirgan, ishlatilgan yoki qayta berilgan havola — 422 `invite_invalid`.

Qulflash: bitta hisob + bitta IP manzildan (IPv6 — butun `/64` tarmoq) 5 ta noto'g'ri parol yoki 5 ta noto'g'ri kod
(2FA, zaxira, step-up) — 15 daqiqaga 429 `locked` (`data.retry_after`, `Retry-After` sarlavhasi). Hisob bo'yicha
barcha manzillardan jami 15 ta noto'g'ri parol (alohida 15 ta kod) — hisob hamma joydan 15 daqiqaga bloklanadi (to'g'ri
parol bilan ham). Noma'lum email ham xuddi shunday bloklanadi (farqi bilinmasin). Jamoa hisobiga har bir urinish jurnalga yoziladi (parol, kod, tokenlarsiz); jamoa a'zosiga
tegishli bo'lmagan email bilan urinishlar jurnalga emas, ilova logiga (daqiqasiga ko'pi bilan 30 qator, emailsiz).

### Sessiya bilan

| Endpoint | Nima |
|---|---|
| `GET /admin/me` (yoki `GET /admin/auth/me`) | `{member, platform_roles, platform_role, permissions, two_factor_enabled, recovery_codes_left, last_login_at, session}`; `member` da ham `platform_roles`, `platform_role_labels` va asosiy rol `platform_role` / `platform_role_label`; `permissions` — barcha rollarning birlashmasi. Yuqori darajadagi `delivery: "all"\|"payouts"` (`member` ichida emas) — Yetkazish bo'limi ochiq (`payouts`: RIZQIM kuryerlari o'chiq, faqat to'lovlar); yo'q bo'lsa bo'lim ko'rinmaydi |
| `POST /admin/auth/logout` | joriy sessiyani yopadi |
| `GET /admin/auth/sessions` | mening jonli sessiyalarim (`current` — shu sessiya) |
| `DELETE /admin/auth/sessions/{id}` | sessiyani yopadi; boshqasini yopish uchun step-up kerak |
| `POST /admin/auth/confirm {code}` | **step-up**: joriy sessiya 10 daqiqa "tasdiqlangan" bo'ladi |
| `POST /admin/auth/2fa/recovery-codes` | yangi 10 ta zaxira kodi (step-up) |

**Step-up (`admin.recent`):** muhim amal oldidan yangi TOTP kod so'raladi. Tasdiqsiz bo'lsa javob 403
`{code: "reauth_required"}` — ilova kodni so'raydi, `POST /admin/auth/confirm` qiladi va so'rovni bir marta qayta
yuboradi. Hozir: jamoa va rollar o'zgarishi, 2FA tiklash, zaxira kodlari, boshqa sessiyani yopish; 2-bosqichda pul
va buyurtmaga aralashish amallari.

### Jamoa va rollar (`admin.team.manage`)

| Endpoint | Nima |
|---|---|
| `GET /admin/team`, `GET /admin/team/{id}` | a'zolar: rollar (`platform_roles`, `platform_role_labels`; asosiy rol `platform_role`), `status` (`invited`, `active`, `disabled`), 2FA, oxirgi kirish, jonli sessiyalar |
| `POST /admin/team {name, email, platform_roles}` | taklif (step-up): `platform_roles` — bir yoki bir nechta takrorlanmas rol (eski `platform_role` ham qabul qilinadi, bitta rol degani; ikkalasi birga — 422); a'zo yaratiladi, `invite_url` (72 soat) faqat shu javobda; qabul qilgach 24 soat ichida 2FA o'rnatiladi |
| `POST /admin/team/{id}/invite` | taklifni qayta berish (step-up); eski havola ishlamay qoladi |
| `PATCH /admin/team/{id} {platform_roles?, disabled?}` | rollarni o'zgartirish (yangi to'plam butunligicha, kamida bitta rol; eski `platform_role` to'plamni shu bitta rol bilan almashtiradi), o'chirish/yoqish (step-up); o'chirish barcha sessiyalarni yopadi |
| `POST /admin/team/{id}/reset-2fa` | 2FA ni o'chirish (step-up): a'zo 24 soat ichida kirib qayta o'rnatadi (keyin `setup_not_allowed` — qayta tiklang) |
| `GET /admin/roles` | `{roles: [{key, label, editable}], permissions: [{key, label, group}], grants: {rol: [ruxsat…]}, defaults: {rol: [ruxsat…]}}` — `defaults` o'zgartirishlarsiz standart jadval ("O'zgartirilgan" belgisi uchun) |
| `PUT /admin/roles {role, permission, allowed}` | `allowed`: `true`, `false`, `null` (standartga qaytarish) (step-up); **faqat superadmin** (boshqalarga 403 `superadmin_only`) |

Qoidalar (rollar to'plami bilan): o'zingizning rollaringizni o'zgartira (bitta rol qo'shish yoki olish ham),
o'zingizni o'chira yoki 2FA'ingizni tiklay olmaysiz (`cannot_change_self`); kirish mumkin bo'lgan (faol, paroli va
2FA'si bor) oxirgi superadmin o'z to'plamida `superadmin` ni saqlaydi va o'chirilmaydi (`last_superadmin`: qabul
qilinmagan taklif yoki 2FA'siz eski superadmin hisobga olinmaydi; boshqa rollari bo'lgan superadmin hisobga olinadi);
rollari orasida superadmin bor a'zoga va `superadmin` li to'plam berishga faqat superadmin tegadi (`superadmin_only`);
kamida bitta rol shart (422). Jurnal `admin.team.updated` / `admin.team.invited` da `platform_roles` — to'plam oldin va
keyin. To'rt ko'z qoidalari (pul qaytarish so'rovi, payout, tuzatish, hisob-faktura bekor qilish, ovqatxona qaytarish
tekshiruvi) rollarni emas, **odamlarni** solishtiradi: ham so'rovchi, ham tasdiqlovchi roli bor bitta a'zo o'z so'rovini
tasdiqlay olmaydi. Superadmin roli o'zgarmaydi
(`role_not_editable`). Rollar jadvalini (`PUT /admin/roles`) faqat superadmin o'zgartiradi. **Imtiyozli ruxsatlar**
(`team.manage`, `pii.view`, `system.manage`, `orders.refund_approve`, `payouts.approve`;
`AdminPermissionService::PRIVILEGED`): `team.manage` li superadmin bo'lmagan a'zo bunday ruxsati bor rolni (boshqa
oddiy rollar yonida ham) o'z ichiga olgan to'plam bilan taklif qila, a'zoga shunday rol qo'sha, rollaridan biri shunday
bo'lgan a'zoning taklifini qayta bera, rollarini o'zgartira (shu rolni olib tashlash ham), o'chira yoki 2FA'sini tiklay
olmaydi (403 `superadmin_only`); qolgan rollar bilan avvalgidek ishlaydi.

Ruxsatlar (`App\Enums\AdminPermission`, `admin.*`): `today.view`, `orders.view`, `orders.intervene`,
`orders.refund_request`, `orders.refund_approve`, `stores.view`, `stores.manage`, `stores.impersonate`,
`reviews.moderate` (Q1: sharhni qonuniy asosda yashirish; standart: faqat superadmin),
`finance.view`, `finance.manage`, `payouts.approve`, `subscriptions.manage`, `devices.view`, `monitoring.view`,
`monitoring.manage`, `support.view`, `support.manage`, `users.view`, `marketing.manage`, `integrations.view`,
`integrations.manage`, `system.manage`, `team.manage`, `audit.view`, `pii.view`, `export`, `marketing.view`. Standart jadval:
`App\Services\Admin\PlatformRolePermissions` (Faqat ko'rish — hamma `*.view`, `pii.view` va `export` siz).

### Harakatlar jurnali (`admin.audit.view`)

`GET /admin/audit-logs` — butun platforma (jamoa va hamma do'konlar yozuvlari), eng yangisi birinchi, kursor bilan
(`cursor` ← `next_cursor`, `per_page` 1–100). Filtrlar: `actor_id`, `action` (prefiks: `admin.team` yoki
`admin.team.*`), `store_id`, `subject_type` + `subject_id`, `from`/`to`, `q`. Har yozuvda `actor`, `store`,
`subject_type/id`, `before`, `after`, `meta`, `reason`, `ip`, `user_agent`.

- Har bir admin o'zgartirishi avtomatik yoziladi (`App\Http\Middleware\RecordAdminAudit`): amal nomi — route nomi
  (`admin.team.updated`, `admin.roles.updated`...), aktyor, obyekt, oldin/keyin, sabab, IP, brauzer.
- Jurnal **o'zgarmaydi**: model ham, PostgreSQL trigger ham yozuvni yangilash va o'chirishni rad etadi.
- IP va brauzer so'rovdan olinadi: admin ilovasining server proksisi (ichki tarmoq manzili) yuborgan
  `X-Forwarded-For` ning oxirgi bo'g'ini va brauzer `User-Agent` i (ishonchli proksilar: `bootstrap/app.php`
  `trustProxies`, faqat xususiy tarmoqlar). Taklif havolalari `ADMIN_APP_URL` ga olib boradi.
- Sabab talab qiladigan amallar (2-bosqich) `reason` (3–500 belgi) oladi: `App\Http\Requests\Admin\AdminRules::reason()`.

### Qidiruv

`GET /admin/search?q=` (kamida 2 belgi) → `[{type, id, title, subtitle, href}]`: `store` (nomi, STIR, telefon;
`stores.view`), `order` (kod yoki uuid boshi; `orders.view`), `user` (telefon, ism; `users.view`), `member` (jamoa;
`team.manage`), har turdan ko'pi bilan 5 ta. `href` — admin ilovadagi yo'l (`/stores/{id}`, `/orders/{uuid}`,
`/users/{id}`, `/team/{id}`). Telefon bo'yicha: `admin.pii.view` bor a'zoda raqamning istalgan 4+ raqami; yo'q a'zoda
faqat **to'liq raqam** (`+998901234567`, `90 123 45 67`, `+998 (90) 123-45-67` — bir xil), aks holda niqoblangan
raqamni bo'lak-bo'lak qidirib ochib olish mumkin edi.

**Shaxsiy ma'lumot:** telefon `+998 90 *** ** 67`, karta `8600 **** **** 1234` ko'rinishida (`App\Support\PiiMask`,
`App\Services\Admin\AdminPii`). `admin.pii.view` bor a'zoga to'liq ko'rsatiladi va har ochilish jurnalga
`admin.pii.revealed` bo'lib yoziladi.

### Xato formati

`{success: false, message, code, data: {reason, ...}}` — `code` va `data.reason` bir xil: `invalid_credentials`,
`member_disabled`, `locked`, `challenge_invalid`, `invalid_code`, `invalid_recovery_code`, `setup_required`,
`setup_not_started`, `setup_not_allowed`, `two_factor_already_enabled`, `invite_invalid`, `invite_already_accepted`, `email_taken`,
`reauth_required`, `forbidden`, `superadmin_only`, `cannot_change_self`, `last_superadmin`, `role_not_editable`,
`not_found`. Validatsiya — odatdagidek 422 `errors`.

### 2FA saqlanishi

Kalit `users.app_authentication_secret` (`encrypted` cast), zaxira kodlarining bcrypt xeshlari
`users.app_authentication_recovery_codes` (`encrypted:array`). Bu ustun va formatlar eski Filament panellari yozgani
bilan bir xil: P4-33 da panellar olib tashlangach ham ilgari 2FA o'rnatgan a'zolar o'sha kalit va kodlar bilan kiradi
(`tests/Feature/UserTwoFactorStorageTest.php`).

Admin ilovasi sessiya cookie'si: `__Host-rz_admin` (httpOnly, Secure, `Path=/`, domensiz, `SameSite=Strict`); faqat
`SESSION_COOKIE_SECURE=false` (http:// orqali sinov) da `rz_admin`.

### 2-bosqich uchun ulash joylari

- Bo'lim route fayllari: `routes/api_admin_today.php`, `api_admin_orders.php`, `api_admin_monitoring.php` —
  `routes/api_admin.php` oxiridagi izoh joyiga `require` qilinadi (imzolangan guruh ichida, jurnal avtomatik).
- Real-time: `App\Events\Broadcast\PlatformOpsBroadcast` dan meros oling (kanal `platform.ops`).
- Migratsiyalar (qaytariladigan): `2026_11_01_100100` … `2026_11_01_100600` (users jamoa ustunlari,
  `platform_role_permissions`, `admin_login_challenges`, `platform_invites`, token sessiya ustunlari, jurnal triggeri),
  `2026_11_03_100100` (`users.two_factor_setup_allowed_until`, 2FA o'rnatish oynasi).

Testlar: `tests/Feature/AdminAuthLoginTest.php`, `AdminSessionTest.php`, `AdminTeamTest.php`, `AdminAuditTest.php`,
`AdminSearchTest.php`, `AdminOpsChannelTest.php`, `AdminAccessHardeningTest.php` (xavfsizlik tekshiruvi: rollar,
parol tanlash, 2FA oynasi, qidiruv), `UserTwoFactorStorageTest.php`.

## Bugun (P4-13)

Boshqaruv markazining bosh sahifasi: bugungi raqamlar va "Diqqat talab qiladi". Ikkalasi ham `admin.today.view`
(superadmin, operator, faqat ko'rish), faqat o'qiladi. Kod: `routes/api_admin_today.php`,
`App\Http\Controllers\Api\V1\Admin\AdminTodayController`, `App\Services\Admin\Today`,
`App\Services\Admin\Attention\AttentionCollector`.

### Nima hisoblanadi

| Ko'rsatkich | Ta'rif |
|---|---|
| Kun | **Toshkent vaqti** (Asia/Tashkent) bo'yicha kalendar kun, 00:00 dan 24:00 gacha. Buyurtma yaratilgan vaqti (`created_at`) bo'yicha kunga va soatga tushadi |
| Marketpleys buyurtmasi | kanal `telegram` yoki `mobile` (RIZQIM boti, Mini App, ilova). Kassa (`pos_hall`, `pos_takeaway`) va tashqi agregator (`aggregator`) buyurtmalari GMV ga kirmaydi, faqat kanallar bo'linmasida ko'rinadi |
| Hisoblanadigan buyurtma | o'chirilmagan, holati `canceled`, `rejected`, `refunded` emas va **to'lovini kutayotgan onlayn buyurtma emas** (holati `new`, to'lov usuli `config/orders.php` → `online_payment_methods` — click, payme, uzum, paynet — dan biri, `payment_status` esa `paid` emas: mijoz hali to'lamagan, ovqatxona uni ko'rmagan; to'lanmasa `CancelUnpaidOnlineOrdersJob` uni bekor qiladi). Jarayondagi (qabul qilinishi kerak bo'lgan yangi, tayyorlanayotgan, yo'ldagi) buyurtmalar kiradi; keyin to'lansa, bekor qilinsa yoki pul qaytarilsa, keyingi yangilanishda kiradi yoki chiqib ketadi (pastga qarang) |
| **GMV** | hisoblanadigan marketpleys buyurtmalarining `total_price` yig'indisi — mijoz to'laydigan summa (chegirmadan keyingi taom + yetkazish + xizmat haqi va joy puli) |
| **Buyurtmalar** | shu buyurtmalar soni |
| **Komissiya** | shu buyurtmalarning `commission_amount` yig'indisi — checkout paytida yozilgan va yetkazilganda ledger aynan shu summani oladigan komissiya: taomdan, yetkazish haqisiz (BILLING.md «Komissiya asosi»), shuning uchun GMV × stavkadan kichik bo'lishi mumkin. Ya'ni bugungi buyurtmalar olib keladigan komissiya; "Rizqim daromadi" oylik hisoboti esa uni **yetkazilgan kuni** bo'yicha yozadi, shuning uchun kun chegarasida ikkisi biroz farq qilishi mumkin |
| **Obuna daromadi** | holati `paid` bo'lgan obuna hisob-fakturalarining `amount` yig'indisi, to'langan vaqti (`paid_at`) bo'yicha |
| Bekor qilinganlar | `canceled` va `rejected` marketpleys buyurtmalari soni (qo'shimcha ko'rsatkich) |

Pul summalari — o'nlik satr (`"120000.00"`), float emas.

### `GET /admin/today`

```
data: {
  date: "2026-11-10", timezone: "Asia/Tashkent",
  generated_at, stats_computed_at, live_from,
  kpis: { gmv, orders, commission, subscription_revenue, canceled_orders },
  channels: [{channel, label, marketplace, orders, gmv}],
  regions:  [{region_id, name, orders, gmv, active_stores}]
}
```

- Har bir `kpis.*`: `value` (bugun hozirgacha), `yesterday_same_time` va `last_week_same_time` (kecha va o'tgan haftaning
  shu kuni, **xuddi shu soat-daqiqagacha**), `yesterday` va `last_week` (butun kun), `vs_yesterday` va `vs_last_week`:
  `{direction: "up" | "down" | "same", percent}` — `percent` oldingi qiymatga nisbatan, bir xona aniqlikda; oldingi qiymat
  0 bo'lsa `null`. Solishtirma "shu vaqtgacha" bilan qilinadi: tushdagi bugunni kechaning butun kuni bilan solishtirish
  noto'g'ri bo'lardi.
- `channels`: bugun hamma kanallar (marketpleys birinchi, `marketplace: true`).
- `regions`: buyurtma filialining viloyati bo'yicha bugungi marketpleys buyurtmalari va GMV; `active_stores` — holati
  `active`, o'chirilmagan, shu viloyatda faol filiali bor ovqatxonalar. Viloyati yo'q filial — `region_id: null`,
  "Viloyat ko'rsatilmagan". Eng ko'p buyurtmali viloyat birinchi.
- `stats_computed_at` — yig'ma jadvallar bugun uchun oxirgi marta qachon yangilangani (null: hali yangilanmagan);
  `live_from` — shu vaqtdan boshlab raqamlar to'g'ridan-to'g'ri buyurtmalardan sanaladi.

### Yig'ma jadvallar va yangilanish

Sahifa hamma buyurtmalarni har so'rovda qayta sanamaydi:

- `platform_hourly_stats` (sana, soat, viloyat, kanal) va `platform_daily_stats` (sana, viloyat, kanal): buyurtmalar
  soni, GMV, komissiya, bekor qilingan va qaytarilganlar soni; `channel = subscriptions` qatorlarida to'langan
  hisob-fakturalar soni va obuna daromadi (viloyat 0). Viloyat 0 — filialda viloyat yo'q.
- `platform_stats_days`: qaysi kun hisoblangan va uning soatlik qatorlari qaysi vaqtgacha yakuniy (`complete_through`):
  bugun uchun — oxirgi yangilanishdagi joriy soat boshi, o'tgan kun uchun — kun oxiri.
- `App\Jobs\RefreshPlatformStatsJob`: har **5 daqiqada** bugun va kechani, har kecha **00:20** (Toshkent) oxirgi 8 kunni
  noldan qayta hisoblaydi (keyin bekor qilingan yoki qaytarilgan buyurtmalar va "o'tgan hafta" solishtirmasi uchun).
  Qayta ishga tushirish xavfsiz; bir kunni bir vaqtda ikki jarayon yozmaydi (advisory lock).
- `GET /admin/today` yakuniy soatlarni jadvaldan, qolganini (odatda joriy soat) indeksli tor so'rov bilan jonli sanaydi.
  Shuning uchun raqamlar har doim shu daqiqagacha to'g'ri; yangilanish to'xtab qolsa, sahifa sekinlashadi, lekin
  xato ko'rsatmaydi.
- **Soat chegarasi va o'z-o'zidan tuzalish:** tugagan soatlar — oxirgi yangilanishdagi holat (surat). Shu soatdagi
  buyurtma keyin o'zgarsa (bekor qilinsa, pul qaytarilsa, to'lanmagan onlayn buyurtma to'lansa yoki job uni bekor
  qilsa), raqam keyingi yangilanishda, ya'ni **ko'pi bilan 5 daqiqada** to'g'rilanadi; joriy soat esa har doim jonli.
  Soat almashgandan keyin keyingi yangilanishgacha (≤5 daqiqa) o'tgan soat ham jonli sanaladi (`live_from` o'sha
  soat boshida qoladi), shuning uchun soat chegarasida raqam yo'qolmaydi va ikki marta sanalmaydi.
- O'tgan kunlarni to'ldirish (birinchi deploydan keyin yoki qo'lda tuzatish):
  `php artisan admin:stats-backfill --from=2026-10-01 --to=2026-11-01` (yoki `--days=35`, standart). Hisoblanmagan
  kun so'ralsa, u jonli sanaladi (to'g'ri, lekin sekinroq).

### `GET /admin/today/attention?limit=`

```
data: { groups: [{kind, label, count, severity, items: [{kind, severity, title, subtitle, href, since, store_id}]}], generated_at }
```

- Har bir bo'lim o'z manbalarini (`App\Services\Admin\Attention\AttentionSource`, `admin.attention` tegi) o'z service
  provider'ida ro'yxatdan o'tkazadi; endpoint a'zo ruxsati yetadigan barcha manbalarni so'raydi.
- Bitta guruh — bitta muammo turi: `count` — hammasi, `items` — ko'pi bilan `limit` ta (1–20, standart 5), eng
  muhimi birinchi. Guruhlar: avval `critical`, keyin `warning`, keyin `info`; bir xil darajada soni ko'pi birinchi.
  Hech narsa bo'lmasa `groups: []` (sahifada "Hammasi joyida").
- `href` — admin ilovadagi karta yo'li; `since` — muammo qachondan beri (ISO 8601, Toshkent vaqti).
- Bir manba xato bersa, u Sentry/logga yoziladi va ro'yxatdan tushib qoladi; qolganlari ko'rinadi.
- Manba guruh nomini o'zi bermasa (`DescribesAttention`), nom `kind` bo'yicha jadvaldan olinadi.

Bugun bo'limining manbalari (`App\Services\Admin\Today\Attention`, `App\Providers\AdminTodayServiceProvider`):

| `kind` | Nima | Ruxsat | Daraja | `href` |
|---|---|---|---|---|
| `settlement_failed` | yetkazilgan, lekin ledger yozuvi yiqilgan buyurtmalar (`settlement_failed_at`) | `finance.view` | avtomatik urinishlar tugagan bo'lsa `critical`, aks holda `warning` | `/orders/{uuid}` |
| `settlement_unbooked` | review H1: yetkazilgan, platforma yig'gan, to'langan, lekin hisob-kitob qatori ham, qayta urinish belgisi ham yo'q buyurtmalar (to'lovi — `payments.paid_at` — 15 daqiqadan oldin, 30 kundan keyin tushgan; `SettlementRecoveryService::unbookedLatePayments`; `since` — to'lov vaqti). `subtitle` admin «qayta urinish»i buni yozmasligini va nima qilishni aytadi: avval do'konning moliya tuzatishlarini tekshirish (pul qo'lda yozilgan bo'lishi mumkin, tuzatishda `order_id` yo'q), so'ng serverda `php artisan orders:retry-settlements {id} --confirm-unbooked` (docs/OPERATIONS.md) | `finance.view` | `critical` | `/orders/{uuid}` |
| `fiscal_failed` | oxirgi 7 kunda yiqilgan fiskal cheklar (`status = failed`) | `devices.view` | `critical` | `/pos?fiscal={uuid}` |
| `device_offline` | faol ovqatxonaning POS/KDS terminali 10 daqiqadan beri aloqa qilmagan, filial esa hozir ish vaqtida (filial ish soatlari; filialsiz yoki soati belgilanmagan filial — ovqatxona soatlari; `pos_device_offline` ogohlantirishi bilan bir xil qoida, Monitoring bo'limiga qarang; ovqatxona "yopiq" qilingan bo'lsa — yo'q). 3 kundan ko'p ko'rinmagan terminallar bu yerda emas | `devices.view` | `warning` | `/pos?device={uuid}` |
| `invoice_overdue` | to'lov muddati (Toshkent sanasi) o'tgan, to'lanmagan obuna hisob-fakturalari | `finance.view` | `warning` | `/pos?invoice={uuid}` |
| `payout_pending` | tasdiq kutayotgan pul yechish so'rovlari (karta raqami ko'rsatilmaydi) | `finance.view` | `warning` | `/finance?payout={id}` |
| `topup_pending` | 30 daqiqadan beri to'lanmagan balans to'ldirishlari (Click/Payme), oxirgi 3 kun | `finance.view` | `info` | `/finance?topup={uuid}` |
| `store_refund_review` | Wave P: ovqatxonaning o'z kassasi orqali qaytarilgan yetkazilgan buyurtmalar — komissiya menejer qaroriga qadar saqlanmoqda (`store_refund_review_at`; quyida «Restoran kassasidan qaytarish») | `finance.view` | `critical` | `/orders/{uuid}` |
| `refund_owed` | L to'lqini: puli qo'lda qaytarilishi kerak marketplace buyurtmalari (`StoreOwnRefund::openByHand`): to'langan, lekin bekor qilingan yoki rad etilgan, va yetkazilgandan keyin butun yoki qisman qaytarish tasdiqlangan — qaytarilgani yozilmaguncha; va kassa pulini olgan, keyin bekor qilingan olib ketish buyurtmalari — kassa qaytarmaguncha (`TillMoney::owedOrders`); `subtitle` da hali qaytarilmagan summa va kim qaytarishi | `orders.view` | `critical` | `/orders/{uuid}` |

Boshqa bo'limlarniki: buyurtmalar (P4-14 — qabul qilinmagan, kechikkan, kuryersiz), monitoring (P4-15 — ochiq
ogohlantirishlar). `/pos?…` va `/finance?…` havolalari shu bo'limlar o'z kartalarini qo'shguncha bo'lim sahifasini ochadi.

Indekslar (`2026_11_02_100100`): `orders(created_at)`, `subscription_invoices(paid_at)`, `(status, due_date)`,
`payout_requests(status, created_at)`, `store_topup_requests(status, created_at)`, `fiscal_receipts(status, created_at)`,
`devices(last_seen_at)` (faqat ulangan, bekor qilinmagan). Migratsiyalar: `2026_11_02_100000` (jadvallar), `2026_11_02_100100`.

Testlar: `tests/Feature/AdminTodayStatsTest.php`, `AdminTodayApiTest.php`, `AdminTodayAttentionTest.php`.

## Buyurtmalar (P4-14)

Boshqaruv markazining **Buyurtmalar** bo'limi: hamma ovqatxonalarning marketpleys buyurtmalari, kechikish (SLA), buyurtma
kartasi, aralashish va pulni qaytarish. Kod: `routes/api_admin_orders.php`, `App\Http\Controllers\Api\V1\Admin\AdminOrder*`,
`AdminRefundRequestController`, `App\Services\Admin\Orders`.

**Qaysi buyurtmalar:** kanal `telegram` yoki `mobile` (RIZQIM boti, Mini App, ilova) — "Bugun"dagi GMV bilan bir xil.
Kassa (`pos_hall`, `pos_takeaway`) va agregator buyurtmalari bu yerda ko'rinmaydi (karta ham 404).

### Ruxsatlar

| Endpoint | Ruxsat | Step-up | `reason` |
|---|---|---|---|
| `GET /admin/orders`, `GET /admin/orders/{uuid}`, `GET /admin/orders/sla`, `GET /admin/orders/store-quality`, `GET /admin/refund-requests` | `orders.view` | — | — |
| `PUT /admin/orders/sla` | `system.manage` | ha | ha |
| `POST /admin/orders/{uuid}/cancel`, `/status`, `/message` | `orders.intervene` | ha | ha |
| `POST /admin/orders/{uuid}/refund-requests` | `orders.refund_request` | ha | ha |
| `POST /admin/refund-requests/{id}/approve`, `/reject` | `orders.refund_approve` | ha | ha |

Har bir amal jurnalga yoziladi (amal nomi — route nomi: `admin.orders.cancelled`, `admin.orders.status_fixed`,
`admin.orders.messaged`, `admin.orders.refund_requested`, `admin.refund_requests.approved`, `admin.refund_requests.rejected`,
`admin.orders.sla.updated`), obyekt — buyurtma, oldin/keyin holati va sabab bilan. Shuning uchun buyurtma kartasining
"Jurnal" qismida ovqatxonaning o'z yozuvlari ham, jamoa yozuvlari ham bor.

### SLA (kechikish chegaralari)

Uch bosqich, daqiqada (`settings` jadvali: `orders.sla.accept_minutes`, `orders.sla.prepare_minutes`,
`orders.sla.deliver_minutes`):

| Bosqich | Qachondan | Qachongacha | Standart |
|---|---|---|---|
| `accept` (qabul qilish) | buyurtma kelgan vaqt. Faqat ovqatxona qabul qilishi kerak bo'lgan yangi buyurtma: naqd yoki keshbek, onlayn to'lov bo'lsa — to'langan. To'lanmagan onlayn buyurtma mijozni kutadi, unga SLA yo'q. Do'kon yopiq payt to'langani — do'kon ochilgandan | qabul qilindi / rad etildi / bekor qilindi | 5 |
| `prepare` (tayyorlash) | tarixdagi birinchi `accepted`; keyinroq olib ketiladigan buyurtmada — oshxona vaqti (`kitchen_fire_at`), agar u keyinroq bo'lsa | `ready` (yoki undan keyingi holat) | 30 |
| `deliver` (yetkazish) | tarixdagi birinchi `on_the_way` / `delivery` (faqat yetkazib berish) | `delivered` | 45 |

`ready` va `courier_assigned` holatida bosqich yurmaydi (kuryersiz tayyor buyurtma — alohida "Diqqat talab qiladi" qatori).
Holat: `ok`; chegaraning **80%** idan `warning`; chegaradan `late` va `late_by_minutes` (butun daqiqa). Har bir ro'yxat
qatori va kartada `sla`:

```
sla: {stage, stage_label, state: "ok"|"warning"|"late", limit_minutes, started_at, warning_at, due_at,
      late_by_minutes, minutes_left} | null
```

`GET /admin/orders/sla` → `{limits: {accept, prepare, deliver}, defaults, bounds, warning_ratio: 0.8}`.
`PUT /admin/orders/sla {accept?, prepare?, deliver?, reason}` — chegaralar: accept 1–120, prepare 5–300, deliver 5–300.
O'zgarish darhol ishlaydi (ro'yxat, "Diqqat" qatorlari, kuzatuvchi).

**Kuzatuvchi (har daqiqa, `WatchOrderSlaJob`, scheduler):** bosqichi `warning` yoki `late` bo'lgan buyurtmalarni topadi va
har bir o'tishni **bir marta** `order_sla_events` ga yozadi (buyurtma + bosqich + holat yagona). Yangi o'tish
`platform.ops` kanaliga `ops.order.updated` (`change: "sla"`) bo'lib boradi. Ikki ishga tushish orasida to'g'ridan-to'g'ri
`late` ga o'tgan buyurtmaga `warning` ham yoziladi, lekin faqat `late` e'lon qilinadi. Bir ishda ko'pi bilan 500 ta,
faqat yozilishi kerak bo'lgan o'tishi bor buyurtmalar (`late` — `late` yozuvisiz, `warning` oralig'ida — `warning`
yozuvisiz): o'z oralig'ida allaqachon yozilgan buyurtmalar qancha bo'lmasin, yangi o'tishni keyingi ishga surib qo'ymaydi.

### `GET /admin/orders` — ro'yxat

Eng yangisi birinchi, kursor bilan (`cursor` ← `next_cursor`, `per_page` 1–100, standart 30). Filtrlar:

- `status` — guruh (eski superadmin panelidagi tablar kabi): `active` (yakunlanmagan), `new`, `kitchen` (accepted,
  preparing, ready), `en_route` (courier_assigned, on_the_way, delivery), `done` (delivered, refunded), `canceled`
  (canceled, rejected);
- `sla` — `late` yoki `warning`; `channel` — `telegram`, `mobile`; `store_id`; `region_id` (filial viloyati);
- `from` / `to` — `Y-m-d`, **Toshkent kuni** (ikkala chet kiradi);
- `q` — qisqa kod (`#` bilan ham), uuid boshi yoki mijoz telefoni: `pii.view` bilan telefonning istalgan 4+ raqami,
  `pii.view` siz faqat **to'liq raqam** (`+998` va 9 raqam yoki faqat 9 raqam; bo'shliq, chiziqcha, qavs e'tiborga
  olinmaydi) — niqoblangan telefonni raqamma-raqam taxmin qilib bo'lmaydi. `counts` ham shu qoida bilan.

Javob: `{data: [qator], next_cursor, per_page, counts: {active, new, kitchen, en_route, done, canceled}, sla_limits,
server_time}`. `counts` — o'sha filtrlar bilan (guruhdan tashqari); `done` va `canceled` sana berilmasa faqat
**bugungi** (Toshkent). Qatorda telefon yo'q: `uuid, short_code, status, status_label, status_group, type, channel,
channel_label, store {id, name}, branch, region, customer_name, total, payment_method, payment_status, courier {id, name},
sla, refund_pending, manual_refund_required, created_at, updated_at`. `manual_refund_required` — bekor qilingan, rad
etilgan yoki qaytarilgan buyurtmada hali qaytarilishi kerak pul bor (kartadagi `refunds.refundable` > 0): qisman
tasdiqdan keyin ham qolgani uchun `true` bo'lib qoladi.

### `GET /admin/orders/{uuid}` — karta

Qator maydonlari va: `customer {id, name, phone, has_telegram}`, `courier {id, name, phone}`, `store {id, name, phone}`
(telefonlar `pii.view` siz niqoblangan, ochilsa `admin.pii.revealed` yoziladi), `branch {id, name, address}`,
`delivery_address`, `notes`, `items[]`, `totals` (subtotal, discount, delivery_price, service_charge, place_fee, total,
commission, payment_owner), `cancel {reason, reason_label, note}`, `payments[]` (provider, amount, status, paid_at,
`manual_refund_required` — belgilangan, to'langan va hali hammasi qo'lda qaytarishga tasdiqlanmagan,
`manual_refund_approved[]` — shu to'lovga tushgan tasdiqlar va summalari; wave P, faqat Paylov'da, boshqalarda `null`:
`confirmation` — `unconfirmed` | `confirmed` | `rejected` | `mismatch` | `cancelled`, `provider_refund` — Paylov orqali
to'liq qaytarish: `requested` | `retrying` | `done` | `failed`), `refunds {paid, refunded, refundable,
goods_refundable, delivery_fee_refundable, requests[]}` (oxirgi ikkitasi — taomdan va yetkazish haqidan qaytarish mumkin
bo'lgani; haq `0.00` bo'lsa tanlaydigan narsa yo'q: haqsiz, yetkazilmagan yoki Paylov buyurtmasi), `history[]`
(holat, vaqt, `actor {id, name, role, team}` — `team: true` RIZQIM jamoasi a'zosi, null — tizim, `notes`),
`sla_timeline[]` (bosqich, boshlanishi, tugashi, necha daqiqa, kechikdimi), `sla_events[]`, `fiscal_receipts[]`,
`audit[]` (oxirgi 50) va `actions` — shu a'zo hozir nima qila oladi: `can_cancel`, `cancel_reasons[]`, `transitions[]`,
`message_store`, `message_customer`, `can_request_refund`, `can_approve_refund`.

### Aralashish

Holatni hech qachon to'g'ridan-to'g'ri yozmaydi: hammasi `OrderStatusService::transition` orqali (holat mashinasi,
`OrderPolicy`, ombor, keshbek, qaytarish belgisi, hisob-kitob, mijoz xabarlari, ovqatxona real-time hodisalari). A'zo
o'z nomidan ishlaydi: `OrderPolicy` `platform` rolidagi a'zoga `orders.intervene` bilan buyurtmani o'zgartirishga,
`orders.refund_approve` bilan qaytarishga ruxsat beradi; tarixda va ovqatxona jurnalida a'zo ko'rinadi.

- `POST .../cancel {cancel_reason, note?, reason}` — ovqatxona sabablari (`customer_request`, `no_show` — faqat qabul
  qilingan olib ketish, `out_of_stock`, `store_closed`, `courier_unavailable`, `other`); `note` mijozga ko'rinadi,
  `reason` — jamoaniki (jurnal va tarix). Pul: keshbek balansga qaytadi, Click/Payme yoki yig'ilgan naqd —
  "qo'lda qaytarilishi kerak" belgisi (keyin qaytarish so'rovi). Ovqatxona chatiga xabar boradi. Javob — karta.
  Yakunlangan buyurtma: 422 `illegal`.
- `POST .../status {status, courier_id?, reason}` — faqat hayot siklida joriy holatdan ruxsat etilgan keyingi holat
  (`actions.transitions`). Bekor qilish (`use_cancel`) va qaytarish (`use_refund_request`) bu yerda emas. **Majburiy
  o'tkazish ro'yxati yo'q**: boshqasi 422 `illegal`. Kuryerga o'tishda `courier_id` ovqatxona kuryeri bo'lishi kerak
  (422 `courier`), berilmasa eng bo'sh kuryer tanlanadi. Ovqatxona chatiga xabar boradi.
- `POST .../message {to: "store"|"customer", text, reason}` — Telegram (navbat orqali, oddiy matn): `store` —
  ovqatxonaning buyurtma chati va buyurtma kartasi boradigan menejerlar (yangi buyurtma kartasi bilan bir xil
  qabul qiluvchilar), `customer` — RIZQIM boti. 422 `no_recipient`, bot sozlanmagan — 503 `telegram_not_configured`.
  Javob `{recipients}`.

### Pulni qaytarish: so'rov va ikki kishilik tasdiq

1. `POST /admin/orders/{uuid}/refund-requests {amount, reason, kind?}` (`Idempotency-Key` ixtiyoriy) — faqat yakunlangan
   buyurtma (`delivered`, `canceled`, `rejected`, `refunded`; aks holda 422 `order_active`), summa 0 dan katta va
   **to'langan − qaytarilgan** dan oshmaydi (422 `amount_exceeds_refundable`, `data.refundable`), bir buyurtmada bir vaqtda
   bitta kutilayotgan so'rov (409 `refund_request_pending`). Holat `pending` ("Tasdiq kutilmoqda").
   `kind` — yetkazilgan buyurtmada pul nima uchun: `goods` (taom; yuborilmasa ham shu) yoki `delivery_fee` (faqat yetkazish
   haqi: komissiya qaytmaydi). Har biri o'zidan qolganidan oshmaydi, `goods` esa qolganning **hammasiga** ham teng bo'lishi
   mumkin (haq bilan birga); aks holda 422 `amount_exceeds_kind` (`data.kind`, `refundable`, `goods_refundable`,
   `delivery_fee_refundable`), tasdiqda ham qayta tekshiriladi. Faqat haq qolgan va hammasi so'ralsa, `kind` o'zi
   `delivery_fee` bo'ladi. Javobdagi `kind` yetkazilmagan buyurtmada va eski so'rovlarda null. `food_only` (kartada,
   navbatda va qarorda) — buyurtmada yetkazish haqi bor, bu summa esa faqat taom uchun.
2. `POST /admin/refund-requests/{id}/approve {reason}` yoki `/reject {reason}` — **so'ragan a'zo emas** (403
   `four_eyes`, superadmin ham). `Idempotency-Key` yuboring: takror so'rov o'sha javobni qaytaradi va hech narsa ikki marta
   bajarilmaydi (jurnal ham ikki marta yozilmaydi). Bir xil qaror qayta yuborilsa ham shunday; boshqa qaror — 409
   `refund_request_decided`.
3. `GET /admin/refund-requests?status=pending|approved|rejected|all&store_id=` — tasdiq navbati.

**Tasdiq nima qiladi** (`execution`):

| Holat | `mode` | Nima bo'ladi |
|---|---|---|
| Yetkazilgan buyurtma, summa = yetkazishda to'langan hammasi va **yetkazilgandan keyin hech narsa qaytarilmagan** (yetkazilmasdan oldin bekor qilingan to'lovlar hisobga kirmaydi) | `order_refunded` | `OrderStatusService::refund`: buyurtma `refunded`, ovqatxona komissiyasi va o'tkazilgan pul qaytariladi (`LedgerService::reverseDeliveredOrder`), keshbek mijoz balansiga qaytadi, Click/Payme yoki naqd to'lovga "qo'lda qaytarish" belgisi |
| Qolgan hamma holat: yetkazilgan buyurtmaning bir qismi (oldingi qismdan keyingi qoldiq ham), bekor qilingan / rad etilgan / qaytarilgan buyurtma | `balance` yoki `manual` | buyurtma holati o'zgarmaydi. Summa hali to'langan to'lovlarga, eng eskisidan boshlab, har biriga hali tasdiqlanmagan qismigacha bo'linadi (`allocations`). **Keshbek** to'lovning ulushi darhol mijoz balansiga aynan shu summada qaytadi (`OrderStatusService::refundKeshbek` kabi; to'lov `payload.refunded_to_balance_parts`; hammasi qaytgach to'lov `refunded`, boshqa to'langan to'lov qolmasa buyurtmaning `payment_status` ham `refunded` — keyingi qaytarish yo'li uni yana qaytarmaydi). Boshqa to'lovlarning ulushi — qo'lda qaytarish, to'lovga `manual_refund_approved` (o'z ulushi bilan) yoziladi. Hammasi balansga ketgan bo'lsa `balance`, aks holda `manual` |

`automatic_amount` — o'zi qaytgan qism (keshbek balansga, Paylov orqali), `manual_amount` — tasdiqlovchi to'lov tizimi
kabinetida (Payme, Click) qaytaradigan qism, naqd buyurtmada — ovqatxona kassasidan qaytaradigan qism (`provider_refund: "manual"`, Paylov o'zi qaytarsa `"paylov"`, 0
bo'lsa `"none"`), `allocations[]` — `{payment_id, provider, amount, kind: "balance"|"manual"|"provider"}`. Faqat tasdiq
tegishli to'lovlar `payload.refund_request_ids` oladi; tasdiqdan oldin qaytarilgan to'lov hech qachon belgilanmaydi.
**Click/Payme orqali avtomatik qaytarish yo'q**: kodda Payme qaytarishi faqat Payme'ning `CancelTransaction` webhook'i
sifatida keladi (kabinetdan qilinganda), Click qaytarish API (`payment/reversal`) va Uzum ulanmagan.

**Restoranning o'z hisobidagi pul (egasining 4-qarori, OPERATIONS.md 31-bo'lim).** Buyurtma puli ovqatxonaning o'z
Click/Payme/Uzum/Paynet hisobiga tushgan bo'lsa (Paylov — RIZQIM'ning `payment/cancel` i bajarilmay qolsa), qo'lda
qaytariladigan ulush tasdiqlovchiniki emas: `execution.refund_by: "store_own_account"`, so'rovning o'zida ham `refund_by`
(kutilayotgan so'rovda — hozir to'langan pul ovqatxona hisobida bo'lsa), javob xabari «… ni mijozga ovqatxona o'z
hisobidan qaytaradi: ovqatxonaga va mijozga xabar yuborildi.». Naqd buyurtma puli ovqatxona kassasida (L to'lqini):
`execution.refund_by: "store_cash"`, «… restoran naqd qaytaradi: …». Yetkazilgan naqd buyurtmaning `pending` to'lovi
qaytarish tasdiqlanganda `paid` (`paid_at` — yetkazilgan vaqt) bo'ladi. Tasdiqda ovqatxona (buyurtmalar chati, menejerlar,
hamkor ilovasi) va mijoz pulni kim qaytarishini biladi. Buyurtma kartasida `refund_by` (buyurtma) va `payments[].refund_by`;
review 5: `refund_returned` (buyurtma; `payments[].refund_returned`) — qaytarish tugaganmi, `payments[].refunded_manually`
— `{by: {id, name, role, team}, at, amount, via}` qo'lda qaytarilgani yozilgan bo'lsa (`via`: `till` — kassadan berildi,
`store` — ovqatxona belgiladi, `platform` — RIZQIM xodimi), aks holda `null`; `payments[].refund_due` — hali qaytarilmagan
summa; `actions.can_mark_store_refunded`.
So'ragan xodim akkaunti o'chirilgan so'rovni (`requested_by` NULL) yetkazilgan shunday buyurtma uchun tasdiqlab
bo'lmaydi: 422 `requester_missing` (yangi so'rov yarating).

**`POST /admin/orders/{uuid}/store-own-refund/returned`** (`orders.refund_approve`, step-up, `reason`, `Idempotency-Key`)
— «Restoran pulni qaytardi»: ovqatxona o'z hisobidan yoki naqd qaytaradigan pul (yuqorida) provayder tasdig'isiz (Click, Uzum,
Paynet; Paylov — `manual_refund_required` dan keyin) qaytarilganini bitta xodim belgilaydi. Qaytarishi hal qilingan
(tasdiqlangan so'rov ulushi yoki bekor qilingan/qaytarilgan buyurtmadagi qo'lda qaytarish belgisi), hali qaytmagan har
bir shunday to'lovga `payload.refunded_manually_by` / `refunded_manually_at` / `refunded_manually_covers` yoziladi —
to'lov `status` i o'zgarmaydi (provayder tasdig'i emas). Ledger va komissiyaga tegmaydi. Javob — buyurtma kartasi, xabar
«Belgilandi: restoran pulni mijozga qaytardi.»; qayta yuborilsa hech narsa o'zgarmaydi («Allaqachon belgilangan …»,
200). Mijozga «pul qaytarildi» xabari boradi. 422 `not_store_own_refund` (kassa buyurtmasi), 422 `till_money` (pulni kassa olgan:
`data.amount` — qaytariladigan summa, amaldagi buyurtmada kassada turgani; xabar ovqatxona nima qilishini aytadi, so'rov kerak emas), 422 `no_approved_refund`, 404 `not_found`. Jurnal: `admin.orders.store_own_refund.returned` (xodim, vaqt, `payment_ids`,
`refund_by`, `amount`, `reason`). RIZQIM yig'gan pul (`refund_by: null`) ham shu yo'l bilan belgilanadi: «RIZQIM pulni
qaytardi». Belgilangan summa qayta so'ralmaydi va mijoz hisobini o'chirishni ushlab turmaydi. Ovqatxona tomonida faqat naqd pulniki bor (kassa va `cash-refunded`, yuqorida).

**`GET /admin/orders/refunds-owed`** (`orders.view`; `per_page` 1–100, `cursor`) — «Bugun»dagi `refund_owed` buyurtmalari, eng
eskisi birinchi: `data[]` (`uuid`, `short_code`, `status`, `status_label`, `payment_method`, `store`, `amount` — hali
qaytarilmagan summa, `refund_by`, `since`, `created_at`), `count` (hammasi), `next_cursor`. Mijoz ma'lumoti yo'q. Pulini kassa olgan
buyurtmalar bu ro'yxatda yo'q: ularni faqat kassa qaytaradi, belgi qo'yilmaydi.

**`POST /admin/orders/refunds-owed/settled-earlier`** (`orders.refund_approve`, step-up, `Idempotency-Key`) — puli ancha avval
qaytarilgan buyurtmalarni birdan belgilash: `reason`, `orders[]` (1–100 ta: `uuid`, `amount` — xodim ko'rgan qoldiq). Belgi
yuqoridagining o'zi, lekin **mijozga xabar bormaydi**. Javob: `marked[]`, `skipped[]` (`uuid`, `reason`: `already`,
`amount_changed`, `no_approved_refund`, `not_store_own_refund`, `till_money`, `not_found`), `amount`. Jurnal: har bir belgilangan buyurtmaga bitta
`admin.orders.store_own_refund.settled_earlier` (`payment_ids`, `refund_by`, `amount`, `reason`, `customer_not_told`).

Boshqa hollarda `refund_by` `null`. **Yetkazilgan shunday buyurtmaning komissiyasi faqat ikki kishilik tekshiruvdan keyin
qaytariladi**: shu so'rov (biri so'raydi, boshqasi tasdiqlaydi) yoki «Restoran kassasidan qaytarish» (taklif + boshqa
xodim tasdig'i). `OrderStatusService::refund` ni bitta xodim (superadmin ham) to'g'ridan-to'g'ri chaqirsa — 422
`two_person_check` («… Boshqaruv markazida pulni qaytarish so'rovini yarating — uni boshqa xodim tasdiqlaydi.»); nomlangan
tekshiruv (`refund_request:<id>`, `store_refund_review`) haqiqatan o'tganini qulf ostida tekshiradi (so'rov shu buyurtmaniki,
kutilmoqda, so'ragan boshqa odam). Naqd buyurtma va platforma yig'gan buyurtma o'zgarmagan.

**Restoran kassasidan qaytarish (wave P; Paylov — egasining 2-qarori).** Quyidagi Payme uchun yozilgan; ovqatxonaning o'z
Paylov kabinetida qilingan va Paylov tasdiqlagan qaytarish (`transaction.cancel`, «Paylov» bo'limi) ham xuddi shunday
tekshiruvga qo'yiladi va xuddi shu endpointlar bilan hal qilinadi (`provider: paylov`, `reason` yo'q, Paylov'ga javob
odatdagidek `0`). Paylov tekshiruvida kartaning `store_refund_review` (va `store_refund_reviews[]`) qo'shimcha maydonlari:
`reported_amount` (webhook `amount_in_tiyin`, so'mda, yo'q bo'lsa `null`), `paylov_amount` (Paylov'dan o'qilgan
`amount_in_tiyin`, so'mda), `amount_mismatch` (ulardan biri to'lov summasidan farq qiladi — kartada ogohlantirish;
tasdiqlash baribir to'liq qaytaradi), `reported_before_delivery` (bekor qilish birinchi marta buyurtma yetkazilishidan oldin
xabar qilingan, Paylov keyin tasdiqlagan). Payme tekshiruvida ular `null`/`false`. Ovqatxona o'z Payme kassasiga pul yig'sa (`payment_owner: STORE`), Payme
Merchant API chaqiruvlarini tasdiqlaydigan kalitni restoranning o'zi biladi (u kalitni hamkor panelida kiritgan), Payme
Merchant API'da esa tranzaksiyani qayta tekshirish usuli yo'q. Shuning uchun yetkazilgan (komissiyasi yozilgan) buyurtmaning
bajarilgan tranzaksiyasiga kelgan `CancelTransaction` — haqiqiy kabinet qaytarishimi yoki restoranning o'zi yuborgan
soxta so'rovmi — ajratib bo'lmaydi. Bunday qaytarish:
- Payme'ga odatdagidek javob oladi (`result.state: -2`, `cancel_time`; qayta yuborilsa — xuddi shu javob), Payme
  tomoni izchil qoladi va qayta urinmaydi;
- mijoz va ovqatxonaga ko'rinadi: to'lov `refunded`, buyurtmaning `payment_status` — `refunded`, buyurtma holati
  `delivered` qoladi (taom berilgan);
- RIZQIM pulini o'zgartirmaydi: komissiya qaytarilmaydi, ledger'ga yozuv tushmaydi; to'lovda
  `payload.store_refund_review {status: pending, provider, reason, reported_at}`, buyurtmada `store_refund_review_at`
  (ichki maydon: mijoz, ovqatxona va POS buyurtma JSON'ida yo'q — faqat admin kartasida), jurnalda
  `order.store_refund_held` (`payme_reason`, `payment_id`, `amount`), `Log::critical` (faqat id'lar), Bugun → «Diqqat
  talab qiladi» (`store_refund_review`);
- qaytariladigan summa 0 bo'ladi (to'lov `refunded`), qaytarish so'rovi yaratib bo'lmaydi — qarorni menejerlar chiqaradi:
  - `POST /admin/orders/{uuid}/store-refund-review/approve {reason}` — pul haqiqatan qaytgan (ovqatxona kabinetida
    tekshirildi). **Ikki xodim** (to'rt ko'z, qaytarish so'rovlaridagidek — so'ragan xodim qaror qilmaydi): birinchi
    xodimning tasdig'i faqat **taklif** — tekshiruv kutishda qoladi (`status: pending`, `proposed_by`, `proposed_at`,
    `proposal_note`), hech narsa yozilmaydi, xabar «Qaytarish taklif qilindi: uni boshqa xodim tasdiqlashi kerak.».
    **Boshqa** xodimning tasdig'i buyurtmani RIZQIM'ning o'z qaytarish yo'li bilan `delivered → refunded` qiladi
    (`OrderStatusService::refund`, `refunded_by_provider`: komissiya va yetkazishda yozilgan hamma narsa bir marta
    qaytariladi, qo'lda qaytarish belgilanmaydi). Taklif qilgan xodim yana tasdiqlasa — 403 `four_eyes` (superadmin ham);
  - `POST /admin/orders/{uuid}/store-refund-review/dismiss {reason}` — komissiya saqlanadi (ovqatxona o'zi yuborgan
    so'rov yoki o'z hisobidan qilgan qaytarish), ledger o'zgarmaydi, buyurtma `delivered`, to'lov `refunded`. Bitta
    xodim yetadi (platforma puli joyida qoladi); kutayotgan taklif ham shu bilan yopiladi.
  Ikkalasi `admin.orders.refund_approve`, step-up (`admin.recent`), `Idempotency-Key` qabul qiladi, jurnalga yoziladi
  (`admin.orders.store_refund_review.approved|dismissed`, `payload: {short_code, decision: proposed|approved|dismissed,
  payment_ids, amount}`), buyurtma kartasini qaytaradi; qaror kutilmayotgan bo'lsa (allaqachon qaror qilingan) — 409
  `no_store_refund_review`. Kartada `store_refund_review {status, provider, payment_uuid, amount, reason_code,
  reported_at, proposed_by, proposed_at, proposal_note, decided_at, decided_by, note}` (oxirgisi; yo'q bo'lsa `null`),
  `store_refund_reviews` (shu buyurtmaning hamma tekshiruvlari, oxirgisi birinchi — avvalgi qaror yashirilmaydi),
  `actions.can_decide_store_refund` (tasdiqlash/rad etish huquqi, tekshiruv kutmoqda) va `actions.can_approve_store_refund`
  (taklif qilgan xodimga `false`).
- Qaytgan pul bilan yetkazilgan buyurtma (`delivered`, `payment_status: refunded`) **qayta to'lanmaydi**: Payme
  `CheckPerformTransaction`/`CreateTransaction` — `-31051` («Order is not payable»), Click Prepare/Complete — `-9`.
  Paylov `transaction.check`/`transaction.perform` — `+1 order_not_payable` (perform baribir yoziladi va Paylov `payed`
  desa pul to'liq qaytariladi). Shunday qilib ovqatxona rad etilgan tekshiruvni o'z kaliti bilan qayta to'lab-bekor qilib yana ko'tara olmaydi. Hali
  hech narsa to'lanmagan yetkazilgan buyurtma (`pending`) kechikkan to'lovni avvalgidek qabul qiladi.
- Payme `CancelTransaction` `reason` faqat butun son 1–10 (Payme: 1–5, 10); boshqasi (satr, kasr, massiv, yo'q) — `-32600`,
  hech narsa o'zgarmaydi. Bekor qilingan/rad etilgan buyurtmaning to'langan tranzaksiyasi Payme orqali qaytsa,
  buyurtmaning `payment_status` — `refunded` (avval xato ravishda `pending` bo'lardi; Paylov'dagidek).
- **Tranzaksiya id'si merchant hisobiga tegishli** (security review F3–F6). Provayder tranzaksiyasining kaliti —
  `(provider, merchant_scope, provider_transaction_id)`: `payments.merchant_scope` — `platform` (platforma Click/Payme/Paylov
  hisobi, top-up'lar) yoki `store:<id>` (`payment_owner` PLATFORM bo'lmagan buyurtma — ovqatxonaning o'z hisobi); buyurtmadan
  baza triggeri bilan olinadi (migratsiya `2026_12_09_100100`). Payme so'rovidagi kalit qaysi kassaniki ekani (`platform`
  yoki shu kalitni saqlagan ovqatxonalar — tarmoqda bir nechta) `stores.payme_key_digest` indeksi orqali topiladi
  (`PaymeCashbox`; har so'rovda hamma ovqatxona sozlamasi ochilmaydi). Dayjest faqat indeks yordamchisi: eskirgan bo'lsa
  ham (masalan kod orqaga qaytarilgan paytda kalit o'zgargan) hisob usullari buyurtma kaliti bilan, id usullari shu id'ni
  saqlagan ovqatxonalar kaliti bilan (ko'pi bilan 8 ta) topadi va dayjestni tuzatadi; faqat `GetStatement` tuzatilguncha
  `-32504` oladi (OPERATIONS.md, 29-bo'lim). Platforma kaliti bilan kelgan so'rov hech qachon POS QR'ga id bo'yicha
  yo'naltirilmaydi (platforma kassasida QR yo'q), ovqatxona platforma kalitini o'ziniki deb saqlagan bo'lsa ham. Shundan:
  - `PerformTransaction`, `CancelTransaction`, `CheckTransaction`, `SetFiscalData` id'ni **faqat shu kassa hisoblarida**
    qidiradi: boshqa kassaning tranzaksiyasi — `account` bilan ham, usiz ham — noma'lum (`-31003`, SetFiscalData'da
    `-32001`); hech bir kassaga tegishli bo'lmagan kalit — `-32504`; tranzaksiya o'zgarmaydi. `GetStatement` — shu kassa
    hisoblaridagi tranzaksiyalar.
  - `CheckPerformTransaction` va `CreateTransaction` — `account` dagi buyurtma (top-up, noma'lum buyurtma: platforma)
    kaliti bilan tasdiqlanadi; so'rovdagi `id` qaysi kalit tekshirilishini o'zgartirmaydi (boshqa ovqatxona buyurtmasi
    yoki top-up o'z tranzaksiya id'si bilan so'ralsa ham — `-32504`, `detail` yo'q).
  - `CreateTransaction`: boshqa kassada bor id — noma'lum id kabi (yangi tranzaksiya, `state 1`, shu hisobda); **shu kassaning**
    boshqa buyurtmasiga (yoki shu kassaning POS QR'iga) tegishli id — avvalgidek `-31050` «Transaction belongs to another
    order».
  - Click: `click_trans_id` buyurtma hisobi ichida qidiriladi. Ovqatxona o'z buyurtmasida kelajakdagi id'ni (N) oldindan
    «to'lab» qo'ysa ham, boshqa hisob buyurtmasining haqiqiy Complete'i (N) o'sha buyurtmani to'laydi (avval `-9` olardi va
    Click pulni mijozga qaytarardi); bir hisob ichida id bitta buyurtmaniki (`-9`), takror Complete — `Already confirmed`.
  - Paylov: `transaction_id` so'rovni tasdiqlagan hisob ichida (perform — buyurtma hisobi; cancel — login/paroli mos
    kelgan to'lov).
- RIZQIM o'zi avval qaytargan buyurtma (`refunded`: admin qaytarishi, tasdiqlangan so'rov) ushlanmaydi: keyingi Payme
  bekor qilishi faqat shu pulni qaytaradi. Hali yetkazilmagan buyurtma (komissiya yozilmagan) avvalgidek yana
  «to'lanmagan» bo'ladi. Platforma kassasi (`PLATFORM`) qoidasi o'zgarmagan: pul ovqatxonaga o'tkazilgan bo'lsa `-31007`.
- Click: SHOP API'da faqat Prepare/Complete bor, qaytarish (`payment/reversal`) — RIZQIM'ning o'zi yuboradigan chaqiruv;
  `error < 0` bilan kelgan Complete — `-9`, to'langan buyurtma o'zgarmaydi. Kassadagi QR (Payme/Click) — bajarilgan
  tranzaksiyani faqat RIZQIM qaytarishi so'raganda bekor qiladi (`-31007` aks holda), platforma puli yo'q.

**Ovqatxona kassasiga «to'landi» (soxta «paid»).** O'z hisobli ovqatxona (`payment_owner: STORE`) Click Complete va Payme
`PerformTransaction` ni tasdiqlaydigan kalitni biladi, Click SHOP API va Payme Merchant API'da esa buyurtma to'lovini
qayta o'qish yo'q, shuning uchun ovqatxona **o'z** buyurtmasini kalit bilan «to'landi» qila oladi (Paylov'da bunday emas:
perform `getTransactions` `payed` desagina to'lov bo'ladi). Kalit faqat shu: buyurtmaning o'z hisobi kaliti tekshiriladi
(`OrderMerchantAccount`, `payment_owner` checkout'da qotadi) — boshqa ovqatxonaning buyurtmasi ham, shu ovqatxonaning
platforma yig'adigan (`PLATFORM`) buyurtmasi ham, top-up ham bu kalit bilan to'lanmaydi; summa tiyinigacha teng bo'lishi
shart. Bunday «to'landi» platforma pulini qo'zg'atmaydi: hamyonga o'tkazma yo'q (`settlePlatformOrder` faqat `PLATFORM`),
keshbek balansi o'zgarmaydi; yetkazilganda komissiya to'lanmagan buyurtmadagidek ovqatxona qarziga yoziladi. Payme
`SetFiscalData`: `PERFORM` faqat bajarilgan (to'langan yoki keyin qaytarilgan), `CANCEL` faqat bajarilib bekor qilingan
tranzaksiyaga yoziladi, boshqasi — `-32001`, hech narsa yozilmaydi. Testlar: `tests/Feature/PaymentForgedPaidCallbackTest.php`.

**Paylov (wave P) — faqat to'liq qaytarish.** Paylov `payment/cancel` faqat `transactionId` oladi, summa yo'q. Shuning
uchun Paylov buyurtmasiga so'rov faqat **butun qaytariladigan summaga**: qismi — 422 `paylov_partial_refund_not_supported`
(«Paylov faqat to'liq qaytarishni qo'llaydi: ...», `data.refundable`); Paylov orqali qaytarish hali tugamagan bo'lsa — 422
`paylov_refund_in_progress`. Tasdiqlangan to'liq qaytarish (va to'langan Paylov buyurtmasini bekor qilish yoki
`OrderStatusService::refund`) "qo'lda qaytarish" belgisi o'rniga commit'dan keyin `RefundPaylovPayment` ni navbatga
qo'yadi: `POST BASE_URL/merchant/payment/cancel/ {transactionId}` → `result.status = cancelled` bo'lsa to'lov `refunded`.
Paylov javob bermasa — qayta uriniladi (navbat, keyin har 5 daqiqada `payments:paylov-reconcile`, 12 marta); butunlay
rad etsa (`transaction_not_available_for_cancel` va tranzaksiya Paylov'da bekor qilinmagan, `permission_denied`...) yoki
12 urinish tugasa — avval `getTransactions` o'qiladi: `cancel`/`refunded` — to'lov `refunded` (oldingi so'rov o'tgan,
javobi yo'qolgan); holatni o'qib bo'lmasa — belgi qo'yilmaydi, `retrying` qoladi va yana so'raladi (12-urinishdan keyin
bir marta `critical`); faqat Paylov `payed` (pul hali unda) desa — to'lovga `manual_refund_required`
(`manual_refund_reason: paylov_cancel_failed`), Paylov biznes panelidan qaytariladi. Pul ikki marta qaytarilmaydi.
Belgi qo'yilganda bir marta xabar boradi (`RefundNotices::paylovFailed`): mijozga (endi kim qaytaradi), pul ovqatxonaning o'z
Paylov hisobida bo'lsa ovqatxonaga ham; buyurtma «Bugun»da `refund_owed` ga tushadi. Paylov o'zi qaytarayotganda ovqatxona
va mijozga pul kimning hisobidan qaytishi aytiladi.

**Qaytariladigan summa** (`RefundRequestService::balanceOf`): to'langan = `paid`/`refunded` to'lovlar yig'indisi;
qaytarilgan = har bir `refunded` to'lovning **to'liq** summasi (bekor qilishda keshbek, Payme bekor qilishi — oldin uning
bir qismi tasdiqlangan bo'lsa ham) + hali `paid` to'lovlarga tushgan tasdiqlangan ulushlar. Shuning uchun qisman
tasdiqdan keyin Payme butun tranzaksiyani bekor qilsa, qaytariladigan 0 bo'ladi (ikki marta qaytarilmaydi); kutilayotgan
so'rov tasdiqlanayotganda ham qayta tekshiriladi (422 `amount_exceeds_refundable`). Bir nechta to'lovli buyurtmada har bir
to'lov alohida hisoblanadi. Xabarlar va kartadagi summalar tiyin bo'lsa uni ham ko'rsatadi ("50 000,50 so'm").

**Qismlarga bo'lib qaytarish va ledger (P4-23):** yetkazilgan buyurtmaning bir qismi tasdiqlanganda ovqatxona
komissiyasi, o'tkazilgan pul va qarz yopilgani ham qaytariladi (`LedgerService::reverseDeliveredOrderShare`, tiyingacha
half-up): pul — quyidagi ulushda, komissiya — `kind` bo'yicha (BILLING.md "Komissiya asosi": taomniki taom ulushida, haqniki 0;
`kind` = null eski so'rovda ikkalasi ham shu ulushda), `execution.ledger_reversal {commission, settlement, added_to_debt}`. Security review F1: ulush =
yetkazilgandan keyin tasdiqlangan so'rovlar jami (shu so'rov bilan) / yetkazishda to'langan summa
(`RefundRequestService::deliveryShareOf`: hali `paid` to'lovlar + yetkazilgandan keyin qaytarilganlar). Buyurtma
yetkazilmasdan oldin to'lanib bekor qilingan to'lov (Payme/Paylov bekor qilishi, `payload.refunded_before_delivery`; bu
belgidan oldingilari — bekor qilish vaqti birinchi `delivered` dan oldin) ulushda qatnashmaydi: avval u ham to'langan,
ham qaytarilgan hisoblanardi va k marta to'lab-bekor qilingan buyurtmada 1 so'm qaytarish komissiyaning k/(k+1) qismini
qaytarardi. Ovqatxona kassasidan qaytgan, tekshiruvda turgan pul (`store_refund_review`) ulushga kirmaydi — uning
komissiyasini tekshiruv qarori hal qiladi. Yetkazishda to'langanning hammasi qaytarilsa (oldin yetkazilgandan keyin
hech narsa qaytmagan) — `order_refunded` yo'li, yetkazilmasdan oldin bekor qilingan to'lovlar bo'lsa ham. Jami hech qachon
yozilgan komissiyadan oshmaydi. Har so'rov bir marta (`order_ledger_reversals`, so'rov bo'yicha yagona); qismlar jami to'langanga yetsa,
to'liq qaytarishdagi summalarning aynan o'zi qaytgan bo'ladi, keyin buyurtmaning o'z qaytarish yo'li hech narsa qaytarmaydi;
qismdan keyingi to'liq qaytarish faqat qolganini qaytaradi. Buyurtma `delivered` qoladi. Naqd buyurtmada to'lov "to'langan"
deb belgilanmagan bo'lsa qaytarib bo'lmaydi (qaytariladigan 0).

**Buyurtmani qaytarish yo'li va oldingi qismlar:** `OrderStatusService::refund` (Payme qaytarishi va boshqa har qanday
chaqiruvchi; P4-33 gacha eski panelning "Qaytarish" tugmasi ham) keshbekni `refundKeshbek` orqali qaytaradi: har
bir to'langan keshbek to'lovning summasidan tasdiqlangan so'rovlar orqali balansga allaqachon qaytgan ulushlarini
(`RefundRequestService::balanceOf` — bitta ta'rif) ayirib, **faqat qolganini** balansga qo'shadi; hech narsa qolmagan
bo'lsa hech narsa qilmaydi. To'lovda `payload.refunded_to_balance` — shu safar qaytgani,
`refunded_to_balance_by_requests` — oldin so'rovlar orqali qaytgani. Qayta chaqirish hech narsa o'zgartirmaydi.

### `GET /admin/orders/store-quality?store_id=` — ovqatxona sifati (30 kun)

`{period: {from, to, days: 30}, stores: [{store, orders, accepted, acceptance_rate, avg_accept_minutes, avg_prep_minutes,
canceled, cancel_rate, rating, review_count, ratings_in_period, rating_in_period}]}`. `orders` — ovqatxonaga yetib borgan
buyurtmalar (to'lanmagan onlayn va mijoz o'zi yangi holatda bekor qilganlar kirmaydi); `acceptance_rate` — qabul
qilingan ulush (0–1); `avg_accept_minutes` — naqd va keshbek buyurtmalar, kelgandan xodim qabul qilguncha;
`avg_prep_minutes` — qabul qilingandan tayyorgacha; `cancel_rate` — bekor qilingan va rad etilganlar ulushi. `store_id`
siz — buyurtmasi bor 50 ta ovqatxona, eng zaifi birinchi. 5 daqiqa keshlanadi.

### "Diqqat talab qiladi" manbalari (`orders.view`)

| `kind` | Nima | `severity` |
|---|---|---|
| `order_unaccepted` | qabul qilish chegarasidan o'tgan yangi buyurtma | `critical` |
| `order_late` | tayyorlash yoki yetkazish kechikkan | `warning`, chegaradan yana bir chegara ko'p kechiksa `critical` |
| `order_no_courier` | tayyor, kuryeri yo'q yetkazib berish buyurtmasi | `warning`, 10 daqiqadan keyin `critical` |
| `fleet_blocked_food` | ovqat RIZQIM bloklagan kuryerning qo'lida, topshirilguncha yoki qaytarilguncha (`App\Domain\Fleet\BlockedCourierFoodSource`) | `critical` |

Har qator `href: /orders/{uuid}`.

### Real vaqt (`platform.ops`)

| Hodisa | Qachon | Tana |
|---|---|---|
| `ops.order.created` | yangi marketpleys buyurtma (checkout tranzaksiyasidan keyin) | `{order: {uuid, short_code, status, channel, type, store_id, branch_id, updated_at}}` |
| `ops.order.updated` | har bir holat o'zgarishi va kuryer biriktirish (`change: "status"`), SLA o'tishi (`change: "sla"`, `sla: {stage, state, late_by_minutes}`) | `{order: {...}, change, sla}` |

Shaxsiy ma'lumot va summa yo'q: ilova `GET /admin/orders` yoki kartani qayta so'raydi. Kassa buyurtmalari e'lon
qilinmaydi.

**Web klient** (`platform/admin/src/lib/realtime`): laravel-echo 2.6.1 + pusher-js 8.6.0, obuna ilovaning proksisi orqali
imzolanadi (`POST /api/backend/broadcasting/auth`, JSON). Sozlama Next serverining muhitidan: `REVERB_APP_KEY`,
`REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (`GET /api/realtime`); kalit yoki host bo'lmasa real vaqt o'chiq.
`usePlatformOps(event, handler, {pollMs})` hook'i: hodisada `handler(payload)`, qayta ulanganda va real vaqt ishlamayotgan
paytda har `pollMs` da `handler(null)` — Reverb o'chsa ham sahifa so'rov bilan yangilanadi.

### Migratsiyalar va testlar

Migratsiyalar: `2026_11_02_200100` (`order_refund_requests`, bir buyurtmada bitta `pending` — qisman yagona indeks),
`2026_11_02_200200` (`order_sla_events`), `2026_11_02_200300` (`orders(status, created_at)`, CONCURRENTLY).

Testlar: `tests/Feature/AdminOrders/AdminOrderListTest.php`, `AdminOrderSlaTest.php`, `AdminOrderInterventionTest.php`,
`AdminRefundRequestTest.php`.

## Monitoring (P4-15)

Boshqaruv markazining **Monitoring** bo'limi: tizim holati, yiqilgan fon vazifalari, ogohlantirish qoidalari va ogohlantirishlar.
Hammasi `/api/v1/admin/monitoring` ostida, OpenAPI'da **Admin** guruhi. Kod: `routes/api_admin_monitoring.php`,
`app/Http/Controllers/Api/V1/Admin/AdminMonitoring*Controller.php`, `app/Services/Admin/Monitoring`.

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET /admin/monitoring/health` | `monitoring.view` | Tizim holati (pastda) |
| `GET /admin/monitoring/failed-jobs` | `monitoring.view` | Yiqilgan vazifalar, kursor bilan |
| `GET /admin/monitoring/failed-jobs/{uuid}` | `monitoring.view` | Bitta vazifa: to'liq xato va ma'lumotlar (yashirilgan) |
| `POST /admin/monitoring/failed-jobs/{uuid}/retry` | `monitoring.manage` | Navbatga qaytarish |
| `DELETE /admin/monitoring/failed-jobs/{uuid}` | `monitoring.manage` + step-up | O'chirish, `reason` majburiy |
| `GET /admin/monitoring/alerts`, `GET .../alerts/{id}` | `monitoring.view` | Ogohlantirishlar |
| `POST /admin/monitoring/alerts/{id}/acknowledge` | `monitoring.manage` | "Men shug'ullanyapman", ixtiyoriy `note` |
| `POST /admin/monitoring/alerts/{id}/resolve` | `monitoring.manage` | Hal qilindi, ixtiyoriy `note` |
| `GET /admin/monitoring/rules` | `monitoring.view` | Qoidalar |
| `PUT /admin/monitoring/rules/{kind}` | `monitoring.manage` + step-up | Qoidani o'zgartirish, `reason` majburiy |
| `GET /admin/monitoring/client-errors`, `GET .../client-errors/{id}` | `monitoring.view` | Ilova xatolari: guruhlar va namunalar ("Ilova xatolari" bo'limi) |
| `POST /admin/monitoring/client-errors/{id}/resolve`, `/mute`, `/reopen` | `monitoring.manage` | Guruh holati: hal qilindi, jim, qayta ochish |

Rollar: Operator va Superadmin ko'radi va o'zgartiradi; "Faqat ko'rish" hammasini ko'radi, hech narsani o'zgartirmaydi;
Yordam, Moliya va Savdo monitoringni umuman ko'rmaydi (403 `forbidden`). Har o'zgartirish jurnalga `admin.monitoring.*`
nomi bilan yoziladi (`failed_job_retried`, `failed_job_deleted`, `alert_acknowledged`, `alert_resolved`, `rule_updated`).

### Tizim holati (`GET /health`)

Ma'lumotlar bazasi, Redis, navbat va scheduler hukmi `GET /health` bilan **bir xil hisobotdan** (`App\Support\HealthReport`)
olinadi, shuning uchun ikkita alohida tekshiruv yo'q. Qo'shimcha: har navbat bo'yicha o'lcham va eng eski vazifaning kutish vaqti,
yiqilgan vazifalar soni, Reverb, oxirgi zaxira, versiya va Sentry.

```json
{"status":"degraded","checked_at":"...",
 "database":{"status":"ok","latency_ms":1.4}, "redis":{"status":"not_used"},
 "queue":{"status":"ok","queues":[{"name":"default","size":0,"oldest_age_seconds":null}],
          "failed_jobs":{"total":3,"last_24h":2,"latest_failed_at":"..."}},
 "scheduler":{"status":"ok","last_heartbeat_age_seconds":20,"max_age_seconds":180},
 "reverb":{"status":"ok","latency_ms":4.2},
 "backup":{"status":"stale","last_backup_at":"...","age_hours":30,"max_age_hours":26},
 "app":{"version":"1.4.0","commit":"a1b2c3d","environment":"production"},
 "sentry":{"configured":true,"environment":"production","project_url":"https://sentry.io/..."},
 "alerts":{"open":2,"acknowledged":1,"critical_unresolved":1}}
```

- `status`: `ok`, `degraded` (ilova ishlaydi, lekin scheduler yoki navbat, Reverb yoki zaxira muammoli) yoki `fail` (baza yoki Redis).
- `reverb`: `ok`, `fail` yoki `not_configured` (`BROADCAST_CONNECTION` reverb emas). Reverb serverining `/up` manziliga
  oddiy so'rov (2 soniya, natija 15 soniya eslab qolinadi); Reverb o'chiq bo'lsa ham javob 200.
- `backup`: `ok`, `stale` (`backup_stale` qoidasidagi soatdan eski) yoki `missing` (zaxira xizmati hali vaqt yozmagan).
  Vaqtni `scripts/backup.sh` har tekshirilgan dump'dan keyin `monitoring_markers` jadvaliga yozadi (kalit `backup`), lekin
  sozlangan tashqi nusxa (`BACKUP_OFFSITE_CMD`, S3) ham muvaffaqiyatli bajarilgandan **keyin**: tashqi nusxa xato bersa belgi
  yozilmaydi (skript `2` kodi bilan tugaydi), belgi eskiradi va `backup_stale` ogohlantirishi chiqadi. `meta.offsite`: `ok`
  yoki `none` (tashqi nusxa sozlanmagan).
- `app.version` va `app.commit`: `APP_VERSION`, `APP_COMMIT` (yo'q bo'lsa `SENTRY_RELEASE`). `sentry.project_url`:
  `SENTRY_PROJECT_URL`; Sentry API'ga so'rov yuborilmaydi.

### Yiqilgan vazifalar

`GET /failed-jobs?cursor=&per_page=&queue=&q=&from=&to=` — eng yangisi birinchi, kursor bilan (`per_page` 1–100,
standart 25). Har qatorda: `uuid`, `job` (sinf nomi), `job_class`, `queue`, `connection`, `exception_line` (xatoning birinchi
qatori) va `failed_at`. `q` — vazifa sinfi nomining bo'lagi. `total` — hamma yiqilgan vazifalar.

`GET /failed-jobs/{uuid}` — qo'shimcha `exception` (stack trace bilan to'liq matn), `attempts`, `max_tries`, `payload` va
`details_hidden`. To'liq xato matni va `payload` (vazifa ma'lumotlari: Telegram matni, mijoz ismi, manzil...) faqat
`monitoring.manage` yoki `pii.view` ruxsati borlarga beriladi (`details_hidden: false`). Faqat `monitoring.view` borlar
(masalan "Faqat ko'rish") `details_hidden: true` oladi: vazifa sinfi, navbat, urinishlar, vaqt, xatoning **birinchi qatori**
(`exception` shu qatorning o'zi) va `payload` da faqat `displayName` va qayta urinish sozlamalari; `command` yo'q.

**Maxfiy qiymatlar hech qachon chiqmaydi.** Vazifaning ma'lumotlari ketma-ketlashtirilgan obyekt; u **hech bir sinfni
yaratmasdan** (`unserialize(..., allowed_classes: false)`) oddiy ma'lumotga aylantiriladi, so'ng `AuditRedactor` kalit nomi
bo'yicha (token, parol, kod, kalit, karta...) `[redacted]` qiladi va telefon raqamlarini yashiradi; matn ichidagi Bearer
tokenlar, Telegram bot manzillari (`/bot<token>`), telefon va karta raqamlari `SentryScrubber` bilan yashiriladi. Shifrlangan
yoki buzilgan vazifa `[o'qib bo'lmadi]` deb ko'rinadi. Jurnalga faqat vazifa nomi, navbat, uuid va xatoning birinchi qatori
(yashirilgan) yoziladi, ma'lumotlar emas.

`POST .../retry` — vazifa qayta navbatga qo'yiladi (urinishlar nolga qaytadi), ro'yxatdan chiqadi (`php artisan queue:retry`).
Qator avval atomik "egallanadi" (uuid vaqtincha almashtiriladi, o'zgargan qatorlar soni tekshiriladi) va faqat egallagan so'rov
navbatga qo'yadi: bir vaqtda ikki marta bosilsa ham vazifa bir marta qo'yiladi, ikkinchisi 404. Navbatga qo'yib bo'lmasa qator
joyida qoladi. `DELETE ...` — butunlay o'chiradi. Vazifa yo'q bo'lsa (allaqachon qayta urinilgan yoki o'chirilgan) — 404 `not_found`.

### Qoidalar va ogohlantirishlar

Yetti ichki qoida (`kind`), har biri `alert_rules` jadvalida bitta qator (yo'q bo'lsa standart qiymat bilan yaratiladi):

| `kind` | Qachon ogohlantirish ochiladi | Standart | Daraja |
|---|---|---|---|
| `failed_jobs_spike` | `window_minutes` ichida `threshold` va undan ko'p vazifa yiqildi | 10 ta, 15 daqiqa | diqqat |
| `queue_backlog` | Navbatda `threshold` dan ko'p vazifa, yoki eng eskisi `threshold_secondary` daqiqadan beri kutmoqda (har navbat alohida) | 500 ta, 10 daqiqa | diqqat |
| `pos_device_offline` | Faol ovqatxonaning kassasi yoki oshxona ekrani **ish vaqti ichida** `threshold` daqiqadan beri aloqada emas (har qurilma alohida) | 15 daqiqa | diqqat |
| `fiscal_failures` | `window_minutes` ichida `threshold` va undan ko'p fiskal chek `failed` bo'ldi. `FISCAL_REFUSED_WAYS_OUT` yoqilganda alohida topilma (subject `never_asked`, 1 tadan, kritik): bir kundan beri cheki umuman yozilmagan to'langan schyotlar va qaytarishlar (`details`: `bills`, `refunds`, `stores[{store_id, name, count}]` — ko'pi bilan 5) | 1 ta, 60 daqiqa | kritik |
| `settlement_failures` | Hisobga yozilmagan (`settlement_failed_at`) buyurtmalar `threshold` va undan ko'p; review H1: alohida topilma (subject `unmarked`) — to'langan, platforma yig'gan, yetkazilgan, hisob-kitobi ham belgisi ham yo'q buyurtmalar (to'lovi 15 daqiqadan oldin, 30 kundan keyin tushgan; `details.oldest_paid_at`) shuncha va undan ko'p | 1 ta | kritik |
| `backup_stale` | Oxirgi zaxira `threshold` soatdan eski (yoki hech qachon yozilmagan) | 26 soat | kritik |
| `scheduler_stale` | Scheduler yurak urishi yo'q yoki `threshold` soniyadan eski | 180 soniya | kritik |
| `pos_sync_signature` (M5 S3) | Kassa `window_minutes` ichida `threshold` va undan ko'p imzosi noto'g'ri (`bad`) yoki navbatdan yo'qolgan amaldan keyingi (`chain_gap`) oflayn amal yubordi; yoki shu oynada kaliti bittadan ko'p almashtirildi; yoki imzolab turgan kassa imzosiz amal yubordi (har kassa alohida; "Imzolangan navbat") | 1 ta, 1440 daqiqa | diqqat |
| `sms_failures` (review 17) | `window_minutes` ichida SMS yuborilmadi: `config` (API kalit yo'q yoki rad etilgan 401/403, https bo'lmagan manzil, noma'lum `sms_driver`; 1 tadan, kritik), `disabled` (production'da `sms_driver = log`; 1 tadan, kritik), `delivery` (gateway 429/422/5xx/javobsiz, jami `threshold` dan; diqqat). Faqat sonlar (OPERATIONS.md §28) | 3 ta, 15 daqiqa | kritik |
| `client_errors` (P to'lqini, 6-qadam) | Bitta ilovadan (`partner_web`, `platform_admin`, `miniapp`, `pos_*`; har ilova alohida) `window_minutes` ichida `threshold` va undan ko'p xato xabari keldi, yoki shu oynada `threshold_secondary` va undan ko'p **yangi** xato (guruh) paydo bo'ldi. "Jim" guruhlar sanalmaydi. Topilmada faqat sonlar va ilova nomi | 20 ta xabar, 5 ta yangi xato, 15 daqiqa | diqqat |
| `alerts_expired_spike` (8-bosqich) | `window_minutes` ichida `threshold` va undan ko'p yangi buyurtma signali javobsiz tugadi (`expired`). Ular `threshold_secondary` va undan ko'p ovqatxonada bo'lsa kritik. Bitta subject (`expired`); `details`: `count`, `store_count`, `stores[{store_id, name, alerts}]` (ko'pi 5 ta). Buyurtma, mijoz va summa yo'q | 3 ta, 3 ta ovqatxona, 60 daqiqa | diqqat / kritik |
| `alerts_queue_age` (8-bosqich) | Signal navbatidagi (`PARTNER_ALERTS_QUEUE`) eng eski vaqti kelgan vazifa `threshold` (diqqat) yoki `threshold_secondary` (kritik) daqiqadan ko'p kutmoqda; birorta do'konda `partner_app` yoqilmagan bo'lsa tekshirilmaydi | 2 / 5 daqiqa | diqqat / kritik |
| `photos_queue_age` | O'qilishi kerak bo'lgan rasmlar (`photos` navbati) kutmoqda, lekin platformada `threshold` daqiqadan beri birorta rasm boshlanmadi (kritik); yoki navbat yuryapti, lekin eng eski rasm `threshold_secondary` daqiqadan ko'p kutmoqda (diqqat) | 10 / 40 daqiqa | diqqat / kritik |

**"Hozir ochiq" — bitta qoida** (`App\Services\Admin\Monitoring\TerminalBusinessHours`), uni `pos_device_offline` ham,
"Bugun → Ish vaqtida aloqasi yo'q kassalar" ham ishlatadi, shuning uchun ikkalasi hech qachon ixtilof qilmaydi: ovqatxona faol va
`is_open` (egasi "yopiq" qilmagan) bo'lishi shart; qurilmaning filiali bo'lsa — filial faol va o'z ish vaqti (`ZoneResolver::isBranchOpen`)
ichida; filialning ish vaqti belgilanmagan bo'lsa yoki filial yo'q bo'lsa — ovqatxonaning `open_time`/`close_time`. Vaqt ovqatxonaning
o'z vaqt mintaqasida (ochilish vaqti kiradi, yopilish vaqti kirmaydi; tundan oshadigan ish vaqti ham to'g'ri; vaqt belgilanmagan yoki
ochilish = yopilish bo'lsa — kun bo'yi ochiq). Kassa ish vaqti boshlanganidan beri aloqasiz turgan vaqt hisoblanadi: kechqurun
o'chirilgan kassa ertalab ochilish soatida darhol "oflayn" bo'lmaydi. **Kun bo'yi ochiq** ovqatxona/filialda hisob kassaning o'z
`last_seen_at` idan boshlanadi (mahalliy yarim tun hech narsani nolga tushirmaydi: ogohlantirish o'zi yopilib, 15 daqiqadan keyin
qayta ochilmaydi). Bir haftadan beri ko'rinmagan qurilma yopilgan deb hisoblanadi.

Katta uzilishda (masalan 150 kassa) **hamma** jim qurilmalar baholanadi (nomzodlar ish vaqti qo'llanmasdan oldin kesilmaydi).
Ogohlantirishlar soni `MAX_FINDINGS` (100) bilan cheklanadi, lekin cheklov faqat **yangi** ogohlantirishlarga tegishli: allaqachon
ogohlantirishi bor qurilma muammosi davom etsa har doim yangilanadi (hech qachon "baholanmagan" deb avtomatik yopilmaydi),
ortiqchasi esa bitta umumiy ogohlantirishga (`subject_key = many`, "N ta kassa yoki oshxona ekrani aloqada emas",
`details.offline_total`, `individual_alerts`, `withheld`) yig'iladi; uzilish tugagach u ham yopiladi.

`GET /rules` → `{rules: [...], telegram_configured}`. Qoidada: `kind`, `label`, `description`, `severity`, `enabled`, `telegram`,
`threshold`, `threshold_secondary`, `window_minutes` (qoida ishlatmaydigani `null`), `fields` (har chegara nimani anglatishi:
`label`, `unit`, `min`, `max`), `defaults`, `unresolved_alerts`, `updated_at`, `updated_by`.

`PUT /rules/{kind}` — `enabled`, `telegram`, `threshold`, `threshold_secondary`, `window_minutes` dan ixtiyoriylari va
majburiy `reason` (3–500 belgi). Qiymat qoidaning chegarasida bo'lishi shart; qoida ishlatmaydigan chegarani yuborish — 422.
Javob — hamma qoidalar. **Qoida o'chirilsa, uning ochiq ogohlantirishlari yopiladi** (`resolution: rule_disabled`, Telegram'ga
yuborilmaydi).

**Baholovchi (evaluator).** `EvaluateAlertsJob` har daqiqada ishlaydi (`withoutOverlapping`); u navbatga qo'yilmaydi, scheduler jarayonining o'zida bajariladi, shuning uchun navbat to'lib qolsa yoki ishchi bo'lmasa ham tekshiruv kechikmaydi. Yoqilgan har qoida uchun muammolar
ro'yxatini oladi:

- muammo bor, ochiq ogohlantirish yo'q — yangisi ochiladi (`open`), `ops.alert.opened` yuboriladi, Telegram'ga xabar ketadi;
- muammo bor, ogohlantirish allaqachon bor — u yangilanadi (`last_seen_at`, `count`, `details`), qayta ochilmaydi
  (bir qoida va obyekt uchun bitta tugallanmagan ogohlantirish: qisman yagona indeks `alerts_one_unresolved_per_subject`);
- muammo yo'q, ogohlantirish ochiq — o'zi yopiladi (`resolution: auto`), `ops.alert.resolved`, Telegram'ga "hal qilindi";
- muammo qaytsa — yangi ogohlantirish (yangi `first_seen_at`);
- tekshiruv xato bersa yoki manbani o'qiy olmasa — ogohlantirishlar o'zgarmaydi (buzuq o'lchov "tuzatib" qo'ymaydi).

**Poyga (race).** Qabul qilish, qo'lda hal qilish, avtomatik yopish va yangilash ma'lumotlar bazasidagi **shartli** `UPDATE`
(`WHERE id = ? AND state = 'open'` yoki `state <> 'resolved'`) bilan bajariladi va o'zgargan qatorlar soni tekshiriladi, xotiradagi
nusxaga ishonilmaydi. Yutgan tomon yagona: yopilgan ogohlantirish qayta "qabul qilinmaydi" (qisman yagona indeks bo'yicha 500
bo'lmaydi), ikki marta yopilmaydi, Telegram'ga "Hal qilindi" bir marta boradi, `ops.alert.*` bir marta yuboriladi.

> Eslatma: evaluator ham scheduler bilan ishga tushadi, shuning uchun scheduler butunlay to'xtasa `scheduler_stale` ogohlantirishi
> ochilmaydi (Holat sahifasi va `GET /health` baribir `stale`/`missing` ko'rsatadi). Tashqi uptime monitor (`docs/OPERATIONS.md`, 5-bo'lim) shu
> holatni ushlaydi.

`GET /alerts?state=&kind=&severity=&store_id=&cursor=&per_page=` — `state`: `active` (standart: ochiq va qabul qilingan),
`open`, `acknowledged`, `resolved`, `all`. Tugallanmaganlari hammasi birdan (200 tagacha): ochiqlari avval, kritiklari
avval, yangilari avval. `resolved` va `all` tarix: kursor bilan, eng yangisi birinchi. `counts`: ochiq, qabul qilingan,
oxirgi 7 kunda hal bo'lgan. Ogohlantirishda: `kind`, `kind_label`, `severity`, `state`, `title`, `details` (faqat sonlar va
nomlar), `store`, `first_seen_at`, `last_seen_at`, `count`, `acknowledged {by, at, note}`, `resolved {by, at, note,
resolution}` (`manual`, `auto`, `rule_disabled`). Hal bo'lganlari 90 kundan keyin `model:prune` bilan o'chadi.

`acknowledge` faqat `open` ogohlantirishga (aks holda 409 `alert_not_open`, so'rov o'qilgandan keyin evaluator yopib qo'ygan bo'lsa ham);
`resolve` — tugallanmaganiga (aks holda 409 `alert_resolved`, poygada yutqazsa ham). Qabul qilingan ogohlantirish "Bugun → Diqqat talab qiladi" ro'yxatidan tushadi.

### Telegram

Ogohlantirish ochilganda va hal bo'lganda ops guruhiga oddiy matnli xabar boradi: `TELEGRAM_OPS_CHAT_ID` (bo'sh bo'lsa
`TELEGRAM_SUPERADMIN_CHAT_ID`), mavjud navbatli yo'l (`TelegramMessenger` → `SendTelegramRequest`). Chat yoki bot tokeni
bo'lmasa hech narsa yuborilmaydi. Xabarda faqat sarlavha, qoida nomi, vaqt va havola bor (shaxsiy ma'lumot yo'q).

Cheklovlar (guruh to'lib ketmasin): bir qoida va obyekt uchun `MONITORING_TELEGRAM_COOLDOWN` (standart 15) daqiqada bittadan
ko'p "ochildi" xabari yuborilmaydi; jami soatiga `MONITORING_TELEGRAM_HOURLY_LIMIT` (standart 20) tagacha, undan keyin soatiga
bitta "ogohlantirishlar ko'p" xabari. "Hal qilindi" xabari faqat "ochildi" xabari ketgan ogohlantirish uchun yuboriladi. Qoidada
`telegram: false` bo'lsa ikkalasi ham yuborilmaydi.

### Real vaqt va "Bugun"

`platform.ops` kanalida: `ops.alert.opened`, `ops.alert.acknowledged`, `ops.alert.resolved` — `{id, kind, severity, state}`
(shaxsiy ma'lumotsiz; ilova ro'yxatni API'dan qayta so'raydi). Ochiq (hech kim olmagan) ogohlantirishlar `AttentionSource`
orqali "Bugun → Diqqat talab qiladi"ga tushadi (`kind: alert`, havola `/monitoring?tab=alerts&alert=<id>`,
`monitoring.view` ruxsati bilan).

### Migratsiyalar va testlar

`2026_11_02_300100` (`alert_rules`), `300200` (`alerts`, qisman yagona indeks), `300300` (`monitoring_markers`), `300400`
(`failed_jobs(failed_at)`, CONCURRENTLY). Testlar: `tests/Feature/AdminMonitoringApiTest.php`,
`AdminMonitoringEvaluatorTest.php`, `AdminMonitoringReviewFixesTest.php` (1-to'lqin tekshiruv tuzatishlari), `AdminMonitoringBackupScriptTest.php`.

## Ovqatxonalar (P4-22)

Boshqaruv markazining **Restoranlar** bo'limi: B2B mijozlar ro'yxati, 360° karta, sog'liq bahosi, ulash jarayoni (arizadan
faol ovqatxonagacha), CRM-lite, ovqatxonaga amallar va egalarga ommaviy e'lon. Kod: `routes/api_admin_stores.php`,
`routes/api_store_applications.php` (ommaviy forma), `App\Http\Controllers\Api\V1\Admin\AdminStore*`,
`App\Http\Controllers\Api\V1\Onboarding\StoreApplicationController`, `App\Services\Admin\Stores`,
`App\Providers\AdminStoresServiceProvider`. **Egasi nomidan kirish yo'q** (egasi qarori, 28.10.2026): yordam xodimi
ma'lumotni kartadan ko'radi, sozlashni egasi o'zi qiladi. `admin.stores.impersonate` ruxsati faqat egasining Telegram havolasini
ko'rish uchun (pastda, `telegram-link`); u `PRIVILEGED` ro'yxatida: standart rollarda yo'q, faqat superadmin beradi.

### Ruxsatlar

| Endpoint | Ruxsat | Step-up | `reason` |
|---|---|---|---|
| `GET /admin/stores`, `/stores/{id}`, `/store-applications`, `/store-applications/{uuid}`, `/store-tasks`, `/store-broadcasts` | `stores.view` | — | — |
| `GET /admin/stores/lookup` | `stores.view` yoki `orders.view` | — | — |
| `POST /admin/store-applications`, `PATCH .../{uuid}`, `POST .../{uuid}/stage`, `/checklist`, `/notes` | `stores.manage` | `faol` ga o'tish uchun ha | `faol` ga o'tish uchun ha |
| `POST /admin/stores/{id}/notes`, `PUT .../next-contact`, `POST /admin/store-tasks`, `PATCH .../{id}`, `POST /admin/store-broadcasts/preview` | `stores.manage` | — | — |
| `POST .../{uuid}/convert`, `/reject`; `POST /admin/stores/{id}/suspend`, `/activate`, `/telegram-link`, `/message`; `PUT .../credit-limit`, `/display`; `POST /admin/store-broadcasts` | `stores.manage` | ha | ha |
| `GET /admin/stores/{id}/reviews` | `stores.view` | — | — |
| `POST /admin/store-reviews/{id}/hide`, `/unhide` | `reviews.moderate` | ha | ha |

Har bir yozish amali jurnalga yoziladi (amal nomi — route nomi): `admin.stores.suspended`, `admin.stores.activated`,
`admin.stores.credit_limit_changed`, `admin.stores.display_changed`, `admin.stores.telegram_link_regenerated` (havolaning
o'zi jurnalga yozilmaydi — u kalit), `admin.stores.owner_messaged`, `admin.stores.broadcast_sent`,
`admin.stores.applications.created|updated|stage_changed|checklist_updated|converted|rejected|note_added`,
`admin.stores.note_added`, `admin.stores.next_contact_set`, `admin.stores.tasks.created|updated`. Holat o'zgarishi
qo'shimcha `store_status_logs` ga (kim, qachon, sabab) yoziladi — kartaning "Holat tarixi". Yozuvni `Store` modelining
`updated` hook'i bitta joyda yozadi: LedgerService, AdjustmentService, NettingService, PlanMigration kabi tizim o'zgartirishlari
ham jurnalga tushadi (`admin_id` bo'sh, izoh `system`); xodim amalida (`StoreActions::setStatus`) xodim va sabab ko'rsatiladi. Komissiyani alohida
o'zgartirish — P4-21 endpointi `PUT /admin/billing/stores/{id}/commission` (`subscriptions.manage`); kartada "POS va
obunalar" havolasi.

### Ommaviy ariza formasi (sayt va bot uchun)

`POST /api/v1/store-applications` — **token kerak emas**, captcha yo'q, lekin cheklangan:

```
{ name, format, region_id?, city?, owner_name, phone, tin?, comment?, source?: "website" | "telegram", website: "", utm_source?, utm_medium?, utm_campaign? }
→ 201 {success: true, message: "Arizangiz qabul qilindi...", data: {received: true}}
```

- `format`: `restaurant`, `cafe`, `fast_food`, `canteen`, `coffee_shop`, `bakery`, `teahouse`, `catering`, `other`;
  `region_id` — faol viloyat (`GET /api/v1/locations`); `phone` — `+998 90 123 45 67` (bo'shliq, chiziqcha, qavs, +998
  siz 9 raqam ham bo'ladi), `+998XXXXXXXXX` bo'lib saqlanadi; `tin` — 9 raqam.
- `website` — **yashirin maydon (honeypot)**: saytda ko'rinmaydigan input. To'ldirilgan bo'lsa, javob xuddi shunday 201,
  lekin hech narsa saqlanmaydi.
- Bir telefon 24 soat ichida bir marta qabul qilinadi (takroriy yuborish o'sha arizani qoldiradi). Cheklov: bitta IP dan
  soatiga 5 ta va kuniga 20 ta — keyin 429 (`Retry-After`). Telefon bo'yicha so'rov cheklovi yo'q: telefon
  so'rovda aytilgan raqam xolos, shuning uchun begona odam boshqaning telefonini "band" qila olmasligi kerak; telefon faqat
  qabul qilingan ariza bilan cheklanadi (24 soatda bitta).
- Javobda ariza haqida ma'lumot yo'q (telefonni bilgan odam ariza borligini bilib olmasin).
- `utm_source`, `utm_medium`, `utm_campaign` (ixtiyoriy; har biri ≤ 32 belgi, `a-z 0-9 _ . -`; server kichik harfga o'tkazadi va
  boshqa belgilarni olib tashlaydi, shuning uchun manzildagi tasodifiy belgi arizani rad ettirmaydi): saytdagi tashrifning
  kampaniyasi, `store_applications.utm_*` ga yoziladi. `ANALYTICS_LANDING_ENABLED` (standart: `ANALYTICS_ENABLED`) o'chiq bo'lsa
  server ularni tashlab yuboradi (javob o'zgarmaydi). Massiv yuborilsa 422.
- Telegram bot buyrug'i hozircha yo'q: bot suhbat holatini saqlamaydi, ko'p qadamli forma uchun alohida ish kerak.
  Bot uchun eng oddiy yo'l — Mini App yoki sayt formasi shu endpointga `source: "telegram"` bilan yuboradi.

### Ulash jarayoni (`/admin/store-applications`)

Bosqichlar (`App\Enums\StoreApplicationStage`): `application` (Ariza) → `review` (Tekshiruv) → `menu` (Menyu) →
`devices` (Qurilmalar) → `training` (O'qitish) → `trial` (Sinov) → `active` (Faol); alohida `rejected` (Rad etildi).

| Bosqich | Ro'yxat (majburiy — *) | Standart muddat |
|---|---|---|
| Ariza | egasi bilan bog'lanildi* | 1 kun |
| Tekshiruv | STIR*, yuridik nom*, bank hisobi*, hujjatlar | 2 kun |
| Menyu | menyu kiritildi* (aniqlanadi: taom bor), rasmlar, narxlar* | 2 kun |
| Qurilmalar | kassa ulandi* (aniqlanadi), oshxona ekrani (aniqlanadi), printer, fiskal (aniqlanadi) | 2 kun |
| O'qitish | xodimlar o'qitildi*, egasi hamkor paneliga kirdi* (aniqlanadi: egasi/menejer tokeni bor) | 1 kun |
| Sinov | birinchi buyurtma* (aniqlanadi: bekor qilinmagan istalgan kanal buyurtmasi), egasi tasdiqladi* | 3 kun |

- Band **belgilanadi** (`POST .../checklist {item, done}`) yoki ovqatxonadan **aniqlanadi** (`detected: true`).
- `POST .../stage {stage, note?, due_on?, reason?}`: oldinga — o'tilayotgan har bosqichning majburiy bandlari bajarilgan
  bo'lsin (422 `checklist_incomplete`, `data.stage`, `data.missing`); `menu` va keyingilar uchun ovqatxona yaratilgan
  bo'lsin (422 `store_required`); `active` — step-up (403 `reauth_required`) va `reason`, ovqatxona `active` va
  marketpleysda ko'rinadigan bo'ladi. Orqaga — erkin (`active` dan emas: 422 `already_active`; agentning joyi
  bo'lsa ham emas: 422 `use_return`, uni ofis **Agentlar** bo'limida qaytaradi). Rad etilgan ariza faqat
  `application` yoki `review` da qayta ochiladi (422 `reopen_only`). `rejected` ga — faqat `reject` orqali (`use_reject`).
- Bosqichga kirganda muddat = bugun (Toshkent) + standart kun (yoki `due_on`). Ochiq, muddati o'tgan ariza — `overdue`.
- `POST .../convert` (step-up, `reason`): ovqatxona yagona yaratish yo'lidan yaratiladi
  (`App\Services\Admin\Stores\StoreProvisioner`; eski superadmin ustasi ham shuni chaqirardi): do'kon, egasi (SMS bilan kirish
  telefoni tasdiqlangan, bir martalik Telegram taklif tokeni), "Asosiy Filial". Maydonlar: `branch_district_id`,
  `branch_address`, `branch_lat`, `branch_lng`, `branch_open_time`/`branch_close_time` (HH:MM; kechayu kunduz — ikkalasi bir xil vaqt) (majburiy), `branch_region_id` (standart — arizaniki), `branch_radius` (5),
  `branch_phone`, `name`, `owner_name`, `owner_phone` (standart — arizaniki), `phone`,
  `tin`, `legal_name`, `commission_rate` (berilmasa `null` yoziladi — Billing v2 kanal stavkalari 15/10/10/0%; qiymat —
  barcha onlayn kanallar uchun yagona foiz), `payment_account_type`. Ovqatxona
  `pending` va **marketpleysda ko'rinmaydi** (`is_active = false`), ariza `faol` bo'lguncha; kassa ishlayveradi.
  Javobda `invite_link` (faqat shu yerda). 409 `already_converted`, 409 `owner_phone_taken`, 422 `owner_phone_invalid`.
- `POST .../reject {reason}` (step-up): ariza yopiladi; yaratilgan ovqatxona `rejected` va yashirin bo'ladi.
- `GET /admin/store-applications?stage=open|overdue|<bosqich>&assignee_id=me|<id>&source=&q=` → `{data, stage_counts,
  stages, formats}`; muddati o'tganlar birinchi. Karta: maydonlar, `phone` (`pii.view` siz niqoblangan), `checklist`,
  `crm`, `audit`, `actions`.
- Mas'ul (`assignee_id`) — `stores.manage` li faol jamoa a'zosi.

### Ro'yxat va 360° karta

`GET /admin/stores?q=&status=&region_id=&health=good|attention|churn_risk|none&plan=<kod>|none&debt=has_debt|over_limit&next_contact=due&sort=newest|name|debt|health&page=&per_page=`
→ `{data, current_page, last_page, per_page, total, health_counts, statuses}`. Qatorda telefon yo'q. `q` — nom, STIR,
do'kon yoki egasining **to'liq** telefoni, uuid boshi. Qatorda `debt_balance`, `subscription_debt`, `commission_debt`,
`credit_limit` (ruxsat etilgan qarz, musbat), `over_limit` — komissiya qarzi limitdan oshgan (P4-21: obuna qarzi kirmaydi;
`debt=over_limit` filtri ham shu qoida). Ro'yxatdagi tarif — joriy obuna qatoridan (sahifa uchun bitta so'rov);
`Entitlements` faqat kartada ishlaydi.

`GET /admin/stores/{id}`: `profile`, `application`, `contacts` (ega, menejerlar, ariza qoldirgan — telefonlar
`AdminPii` orqali), `branches`, `status_history`, `plan` (`source: "billing_v2"` — P4-21 ning do'kon billingi, `GET /admin/billing/stores/{id}`
bilan bir xil: `subscription`, `entitlements` (`Entitlements`: tarif, davr, jonli holat — `locked` ham, funksiyalar,
qurilma limitlari), `debt`, `commission` (kanal bo'yicha stavkalar), `history`, `invoices`; hammasi
`App\Services\Admin\Stores\StorePlanReader` orqali), `devices` (oxirgi 10 daqiqada aloqa — onlayn), `fiscal`, `finance`
(`debt_balance`, `subscription_debt` — to'lanmagan obuna hisob-fakturalari, `commission_debt` = qarz − obuna qarzi,
`credit_limit`, `over_limit` — faqat komissiya qarzi limitdan oshganmi; hamyon, payoutlar — karta niqoblangan, oxirgi
ledger yozuvlari), `orders` (30 kunlik sifat — P4-14
`StoreQualityService`, kanallar, oxirgilari), `complaints`, `health` (shu so'rovda qayta hisoblanadi), `crm`, `audit`
(oxirgi 50), `actions`, `links`.

`GET /admin/stores/lookup?q=&ids[]=&districts_of=` → `{stores (≤20), regions, districts}` — Buyurtmalar filtrlari va
e'lon uchun tanlash ro'yxati.

### Sog'liq bahosi

`App\Services\Admin\Stores\StoreHealthCalculator`, `store_health_scores` jadvali (har soat `RefreshStoreHealthJob`,
qo'lda `php artisan admin:store-health [--store=ID]`; karta ochilganda ham yangilanadi). 100 balldan sabablar ayriladi:

| Sabab (`key`) | E'tibor kerak | Ketish xavfi |
|---|---|---|
| `orders_dropped` — 14 kun oldingi 14 kunga nisbatan (oldin 10+ buyurtma) | 25% kam (−15) | 50% kam (−30) |
| `no_orders` — 14 kundan beri buyurtma yo'q (14 kundan eski, oldin buyurtmasi bo'lgan) | | −35 |
| `no_first_order` — hali birorta buyurtma yo'q (14 kundan eski) | −10 | |
| `devices_silent` — kassa/KDS 3+ kun aloqasiz | bir qismi (−10) | hammasi (−25) |
| `fiscal_failed` — 7 kunda yiqilgan fiskal chek | 1+ (−10), 10+ (−20) | |
| `debt_over_limit` — komissiya qarzi (qarz − obuna qarzi) kredit limitidan oshgan | | −25 |
| `invoice_overdue` — muddati o'tgan to'lanmagan hisob-faktura | 1+ kun (−10) | 7+ kun (−20) |
| `complaints` — 30 kundagi shikoyatlar | 3+ (−10) | 6+ (−20) |
| `owner_inactive` — ega va menejerlarning oxirgi kirishi (token) | 14+ kun (−10) | 30+ kun (−20) |
| `status` — to'xtatilgan, qarz limiti, moliyaviy tekshiruv | −10 | |

Daraja: ketish xavfi sababi yoki < 50 ball — `churn_risk`; boshqa sabab yoki < 80 — `attention`; aks holda `good`.
Buyurtma trendi va faollik faqat ulash jarayonidan o'tgan ovqatxonaga (`active`, `payment_required`, `finance_hold`,
`suspended`) qo'llanadi.

### Amallar (`stores.manage`, step-up, `reason`)

- `POST .../suspend` — `suspended`, marketpleysdan yashiriladi (yangi Mini App buyurtmasi yo'q). **Kassa to'xtamaydi.**
  409 `already_suspended`.
- `POST .../activate` — `active` va ko'rinadi (suspended, pending, under_review, rejected dan). `payment_required` /
  `finance_hold` — 422 `finance_status` (qarz qoidalari hal qiladi); ulash jarayonidagi ovqatxona — 422 `use_pipeline`, agenti
  ochishidan oldin to'xtatilgani esa `pending` ga qaytadi va yashirin turadi;
  409 `already_active`.
- `PUT .../credit-limit {credit_limit}` — 0–100 000 000 so'm; ledger qoidasi darhol qo'llanadi (limitdan oshsa `active` →
  `payment_required`, limit ichiga qaytsa aksincha), holat tarixiga yoziladi.
- `PUT .../display {is_premium?, is_featured?}` — premium va "tavsiya etilgan".
- `POST .../telegram-link` — Telegramga hali ulanmagan egasi uchun yangi bir martalik bot havolasi (eskisi ishlamaydi).
  Havolani ochgan Telegram hisobi egasi hisobiga bog'lanadi, shuning uchun u **parol kabi** sir: xodimga ko'rsatilmaydi,
  egasining tasdiqlangan telefoniga SMS bilan yuboriladi (`delivered_via: "sms"`, `invite_link: null`). SMS ketmasa
  (telefon yo'q/tasdiqlanmagan yoki SMS xizmati javob bermasa) havola `invite_link` da faqat `admin.stores.impersonate`
  ruxsati bor xodimga qaytadi; boshqalarga 422 `link_not_deliverable` va eski havola o'zgarmaydi. Egasi Telegramga
  allaqachon ulangan bo'lsa — 409 `owner_already_linked` (hisobni boshqa Telegramga o'tkazib bo'lmaydi; egasiga
  `message` bilan yozing). Auditda havola yo'q (`delivered_via`, `link_shown_to_member` bor). Karta:
  `actions.telegram_link` ulangan egada `false`. 422 `no_owner`.
- `POST .../message {text}` — egasining Telegramiga (navbat orqali, oddiy matn). 422 `no_recipient`, 503
  `telegram_not_configured`.
- P4-32: `PUT .../payment-account {payment_account_type?, min_payout_reserve?}` — onlayn to'lov qayerga tushadi
  (`platform_account`: RIZQIM yig'adi va hamyonga o'tkazadi; `own_account`: ovqatxonaning o'z Click/Payme kassasi, kalitlarni
  egasi hamkor panelida kiritadi, kiritilmaguncha RIZQIM yig'adi) va payoutdan keyin hamyonda qoladigan zaxira (0–100 000 000
  so'm). Kamida bittasi. Pul yo'nalishini o'zgartiradi, shuning uchun `admin.stores.manage` bilan birga
  **`admin.finance.manage`** ham kerak (review S#8; standart: faqat superadmin), aks holda 403 `forbidden`. Bekor
  qilingan, rad etilgan yoki qaytarilganidan boshqa (istalgan bosqichdagi) to'lanmagan onlayn buyurtma bo'lsa hisob turi
  o'zgarmaydi: 409 `payments_in_flight`. Buyurtmaning callbacklari va to'langan buyurtmaning qaytarilishi (Payme
  `CancelTransaction`) har doim buyurtma yaratilganda belgilangan hisob (`payment_owner`: `STORE` — ovqatxonaning o'z
  kalitlari, `PLATFORM` — platforma kalitlari) bilan tekshiriladi, hozirgi `payment_account_type` bilan emas (review C#2).
  Karta: `actions.payment_account` (ikkala ruxsat bo'lsa `true`).
- P4-32: `PUT .../owner-login-phone {phone}` — raqamini yo'qotgan ega uchun yangi kirish raqami (+998XXXXXXXXX). Platforma
  kafolatlaydi (`vouched`): shu raqamga kelgan SMS kod bilan hamkor paneli va ilovalarga ega sifatida kiriladi, eski raqamdagi
  barcha ilova sessiyalari yopiladi, ovqatxona jurnaliga `staff.login_phone_changed` yoziladi (raqam yashirilgan). Raqam
  do'konni egallashga teng, shuning uchun qo'shimcha `admin.stores.impersonate` kerak (standart: faqat superadmin). 409
  `owner_phone_taken` (boshqa xodim hisobida bor), 422 `owner_phone_invalid`, `no_owner`. Karta: `profile.owner_login_phone
  {set, via}`, `actions.owner_login_phone`.

### CRM-lite

Izohlar (`POST /admin/stores/{id}/notes`, `POST /admin/store-applications/{uuid}/notes`, `body` ≤ 2000), vazifalar
(`POST /admin/store-tasks {title, due_on ≥ bugun, assignee_id?, store_id | application_uuid}`, `PATCH /admin/store-tasks/{id}
{done?, title?, due_on?, assignee_id?}`; `GET /admin/store-tasks?assignee_id=me&due=today&done=1` → `{tasks, counts}`),
keyingi aloqa sanasi (`PUT /admin/stores/{id}/next-contact {next_contact_on | null}`). Arizaning izoh va vazifalari
ovqatxona yaratilgach uning kartasida ham ko'rinadi.

### Ommaviy e'lon

1. `POST /admin/store-broadcasts/preview {audience: "all" | "selected", store_ids?, statuses?, region_id?}` →
   `{stores, recipients, without_telegram, sample}` (jurnalga yozilmaydi). `recipients` — botga ulangan egalar, har biri bir
   marta.
2. `POST /admin/store-broadcasts {...auditoriya, text (≤ 2000), recipients, reason}` (step-up): `recipients` ko'rib
   chiqishdagi son bilan bir xil bo'lsin — o'zgargan bo'lsa 409 `count_changed` va yangi `data.preview`. Har bir egaga
   navbat orqali "📣 RIZQIM e'loni" (`SendStoreBroadcastJob`). Cheklov: a'zoga soatiga 5 urinish
   (`throttle:admin-store-broadcast`), platformaga kuniga 10 ta e'lon (429 `daily_limit`). 422 `no_recipient`.
3. `GET /admin/store-broadcasts` → oxirgi 50 ta, `limit_per_day`, `sent_today`.

### Sharhlarni moderatsiya qilish (Q1 to'lqini, O'RQ-1173 13-modda)

Sharh tahrirlanmaydi va o'chirilmaydi. Faqat qonunda nazarda tutilgan holatda yashiriladi:
- `GET /admin/stores/{id}/reviews?hidden=1|0&page&per_page` (`stores.view`; o'chirilgan do'kon ham) →
  `{data: [{id, store_id, order_id, rating, comment, created_at, author: {id, name, phone}|null, hidden, hidden_at,
  hidden_by: {id, name}|null, hidden_reason}], current_page, last_page, per_page, total, counts: {total, hidden},
  store: {id, name, rating, review_count}}`. `author.phone` `pii.view` bo'lmasa niqoblanadi; hisobi o'chgan muallif — `null`.
- `POST /admin/store-reviews/{id}/hide {reason}` va `/unhide {reason}` (`reviews.moderate`, step-up) →
  `{review, store}`. 409 `already_hidden` / `not_hidden`, 404 `not_found`. Yashirilganda faqat `hidden_at`, `hidden_by`,
  `hidden_reason` yoziladi; baho va matn o'zgarmaydi. Do'konning `rating` va `review_count` ko'rinadigan sharhlardan
  qayta hisoblanadi. Jurnal: `admin.stores.review_hidden`, `admin.stores.review_unhidden` (sabab, `review_id`, oldin/keyin).

### "Diqqat talab qiladi" manbalari (`stores.view`)

| `kind` | Nima | `severity` | `href` |
|---|---|---|---|
| `store_application_new` | "Ariza" bosqichidagi, mas'uli yo'q arizalar | `info` | `/stores/applications/{uuid}` |
| `store_application_overdue` | muddati o'tgan ochiq arizalar | `warning` | `/stores/applications/{uuid}` |
| `store_churn_risk` | ketish xavfidagi faol ovqatxonalar (asosiy sabab bilan) | `warning` | `/stores/{id}` |
| `store_task_due` | bugun yoki oldin muddati kelgan ochiq vazifalar (kechikkani `warning`) va aloqa kuni kelgan ovqatxonalar | `info` | `/stores/{id}?tab=crm` |

### Migratsiyalar va testlar

`2026_11_04_200100` (`store_applications`), `200200` (`store_notes`, `store_tasks`, `store_crm_profiles`), `200300`
(`store_broadcasts`), `200400` (`store_health_scores`). Testlar: `tests/Feature/AdminStores/*`.

## Billing v2 (P4-21)

Tariflar, funksiya cheklovlari, kanal komissiyasi va obunalar. Qoidalarning to'liq tavsifi: [BILLING.md](BILLING.md)
("Billing v2" bo'limi). Bu bo'limdagi barcha pul summalari — ikki xonali satr (`"149000.00"`).

### Ega va terminallar: `GET /owner/billing/entitlements`

Do'konning istalgan xodimi (ega, menejer, kassir, ofitsiant, oshpaz) va terminal PIN sessiyasi o'qiydi (`auth:sanctum`,
`staff.store`). Xuddi shu ma'lumot `GET /pos/bootstrap` javobida `entitlements` kaliti ostida keladi.

```json
{
  "plan": {"code": "start", "name": "Start", "tier": "start", "version": 2},
  "legacy": false,
  "period": "monthly",
  "status": "trialing",
  "trial_ends_at": "2026-11-08T05:00:00+00:00",
  "current_period": {"start": "2026-10-25T05:00:00+00:00", "end": "2026-10-31T19:00:00+00:00"},
  "term_ends_at": null,
  "locked_since": null,
  "lock_at": null,
  "settings_locked": false,
  "features": {"hall": true, "room_fee": true, "guest_items": true, "shifts": true, "rizqim_orders": true,
               "bookings": false, "deposits": false, "customer_accounts": false, "kds": false, "service_charge": false,
               "multi_branch_reports": false, "aggregator_orders": false, "banquet": false},
  "required_plans": {"bookings": "asosiy", "deposits": "asosiy", "customer_accounts": "asosiy", "kds": "asosiy",
                     "service_charge": "asosiy", "multi_branch_reports": "pro", "aggregator_orders": "pro", "banquet": "pro"},
  "devices": {
    "pos": {"included": 1, "active": 2, "extra": 1, "extra_price": "59000.00", "can_add": true},
    "kds": {"included": 0, "active": 0, "extra": 0, "extra_price": "29000.00", "can_add": false},
    "waiter": {"included": null, "unlimited": true, "extra_price": "0.00", "can_add": true}
  },
  "notice": null
}
```

- `status`: `none` (obuna yo'q), `trialing`, `active`, `past_due` (muddati o'tgan hisob-faktura), `locked` (muddatdan 7
  kundan ko'p o'tgan). `legacy: true` — do'kon hali v2 tarifda emas (yoki eski P1-23 tarifda): hamma funksiya ochiq,
  `devices.*.included` `null`.
- `devices.pos.active` — kassalar: ofitsiant ilovasi (`app = waiter`) terminali kirmaydi, toki unda kassa ishi (smena,
  to'lov, qaytarish, kassa kirim-chiqimi) qilinmaguncha ([BILLING.md](BILLING.md), "Ofitsiant telefoni").
- `required_plans` — har bir yopiq funksiya qaysi eng arzon tarifda bor: ekranda "Asosiy tarifda bor" deb ko'rsatish uchun.
- `notice` — muddati o'tgan hisob-faktura bo'lsa banner uchun: `{level: reminder|locked, message, days_overdue, lock_at,
  invoice: {uuid, number, amount, outstanding, due_date} | null}`. `invoice` (raqam va summalar) faqat o'z kirishidagi
  `finance.view` li a'zoga (odatda ega); boshqa xodimlar, terminaldagi PIN sessiya (ega ham) va `GET /pos/bootstrap` da
  `invoice: null`, `message` da ham raqam va summa yo'q (faqat daraja, kunlar va cheklov sanasi).
- `lock_at` — to'lanmasa qachondan cheklanadi; `locked_since` — cheklangan bo'lsa, qachondan. Faqat v2 tarif bo'yicha
  chiqqan hisob-faktura cheklaydi: eski P1-23 hisob-faktura (migratsiyadan oldingi) do'kon v2 tarifda bo'lsa ham faqat
  `past_due` beradi, `lock_at: null`.

### Rad javoblari (403)

```json
{"success": false, "message": "Bu imkoniyat (Bron) Asosiy tarifida bor.", "code": "plan_feature_missing",
 "feature": "bookings", "required_plan": "asosiy",
 "data": {"reason": "plan_feature_missing", "feature": "bookings", "feature_label": "Bron", "required_plan": "asosiy", "required_plan_name": "Asosiy"}}
```

| `code` | Qachon |
|---|---|
| `plan_feature_missing` | `POST /pos/bookings` (bookings), `POST /pos/bookings/{uuid}/deposits` (deposits), `POST /pos/customer-accounts` (customer_accounts), `PUT /owner/service-fees` xizmat haqi > 0 bilan (service_charge), `POST /owner/devices/pairing-codes` `type: kds` (kds) |
| `subscription_locked` | obuna cheklangan (`data.locked_since`): `PUT /owner/service-fees`, zal va stollar (`/owner/halls`, `/owner/dining-tables` o'zgartirish), `/owner/room-tariffs`, `/owner/auto-guest-items`, `DELETE /owner/service-fees/halls/{id}`, sexlar (`/owner/kitchen-stations`, `/owner/kitchen-station-routes`) yozuvlari |
| `device_limit` | obuna cheklangan va tarifdagi terminallar soni band: yangi terminal ulash kodi (`data.device_type`, `included`, `active`). Eskisini o'chirib, o'rniga ulash mumkin |

**Hech qachon cheklanmaydi:** to'lov qabul qilish, schyot yaratish va yopish, chek chop etish va fiskal chek, smena (ochish,
X/Z, yopish, kassa harakati), qaytarish, avansni qaytarish, nasiyani to'lash, oflayn sinxron, printerlar, menyu va
stop-list. Mavjud bron va avanslar ham (tasdiqlash, kelish, bekor qilish) ishlayveradi.

### Boshqaruv markazi: `/admin/billing` (`routes/api_admin_billing.php`)

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /admin/billing/plans?all=` | `subscriptions.manage` yoki `finance.view` | Tariflar katalogi (`all=1` — eski P1-23 tariflar ham) va `feature_catalog` |
| `PUT /admin/billing/plans/{code}` | `system.manage` + step-up + `reason` | v2 tarifni o'zgartirish: `name`, `description`, `is_active`, `monthly_fee`, `yearly_fee`, `included_pos`, `included_kds`, `extra_pos_fee`, `extra_kds_fee`, `trial_days`, `sort_order`, `features` (yopiq funksiyalar ro'yxati) |
| `GET /admin/billing/subscriptions?status=&plan=&period=&trial_ends_within=&store_id=&cursor=&per_page=` | `subscriptions.manage` yoki `finance.view` | Obunalar ro'yxati (cursor), `counts` holatlar bo'yicha |
| `GET /admin/billing/stores/{id}` | `subscriptions.manage` yoki `finance.view` | Do'kon billing kartasi: `subscription`, `entitlements`, `debt` (`debt_balance`, `subscription_debt`, `commission_debt`, `credit_limit`, `over_credit_limit`), `commission`, `history`, `invoices` (eslatmalar tarixi `dunning` bilan) |
| `POST /admin/billing/stores/{id}/subscription` | `subscriptions.manage` + step-up + `reason` | `plan`, `period` (monthly/yearly), `immediately`: tarif biriktirish yoki almashtirish |
| `POST /admin/billing/stores/{id}/subscription/period` | shu | `period`: oylik ↔ yillik |
| `POST /admin/billing/stores/{id}/subscription/cancel` | shu | `immediately`: bekor qilish (darhol yoki davr oxirida) |
| `POST /admin/billing/stores/{id}/subscription/trial` | shu | `trial_ends_at` yoki `days`: sinov davrini uzaytirish (ko'pi bilan 90 kun) |
| `PUT /admin/billing/stores/{id}/commission` | shu | `overrides` (`{kanal: foiz|null}`), `flat_rate` (null — kanal stavkalari), `delivery_courier` (own/fleet) |

Har bir o'zgarish harakatlar jurnaliga yoziladi (amal = route nomi: `admin.billing.plan_updated`,
`admin.billing.subscription_assigned`, `admin.billing.period_changed`, `admin.billing.subscription_cancelled`,
`admin.billing.trial_extended`, `admin.billing.commission_updated`; holat oldin va keyin, `reason`). Xizmat ham o'z
yozuvlarini qo'shadi (`subscription.started`, `subscription.plan_changed`, `subscription.trial_extended`,
`subscription.locked`, `subscription.unlocked`, ...). Qoida buzilsa 422 `billing_rule` (masalan, eski tarifga yillik davr),
do'kon yo'q — 404 `not_found`, obuna yo'q — 422 `no_subscription`.

Obuna (`subscription`) shakli: `id`, `store_id`, `status`, `status_label`, `plan {code, name, version}`, `billing_period`,
`next_billing_period`, `next_plan`, `cancel_at_period_end`, `started_at`, `trial_ends_at`, `current_period {start, end}`,
`term_ends_at`, `changes_at` (rejalashtirilgan o'zgarish qachon amal qiladi), `price_locked_until`, `locked_at`,
`cancelled_at`. Hisob-faktura: `uuid`, `number`, `kind` (monthly/yearly/upgrade), `period`, `lines` (`type`: base, discount,
proration, extra_pos, extra_kds, price_lock, yearly, upgrade; P1-23: terminals), `amount`, `paid_amount`, `outstanding`,
`status`, `due_date`, `dunning`.

Ega endpointlariga qo'shilganlar: `GET /owner/subscription` → `subscription.billing_period`, `next_billing_period`,
`term_ends_at`; `GET /owner/invoices` → har bir hisob-fakturada `kind` va `paid_amount` (satr).

### Migratsiyalar, buyruqlar, testlar

`2026_11_04_100100` (tarif v2 ustunlari va Start/Asosiy/Pro), `100200` (obuna: davr, yillik muddat, proratsiya, narx
qulfi, `locked_at`), `100300` (hisob-faktura: `kind`, `sequence`, `paid_amount`), `100400` (do'kon: `subscription_debt`,
`commission_overrides`, `delivery_courier`, `commission_rate` bo'sh bo'lishi mumkin), `100500` (buyurtma:
`commission_channel`, `commission_rate`), `100600` (`subscription_dunning_events`). Buyruq: `billing:migrate-plans
[--dry-run] [--store=]`. Har kuni 10:05 (Toshkent) `SendBillingRemindersJob`. Testlar: `tests/Feature/BillingV2/*`.

## Buyurtma raqami va chaqiruv (P6-13)

Tez kassa formatlari uchun navbat raqami, talon va chaqiruv ([POS_SPEC.md](POS_SPEC.md) 2.14). Format modullari
(P6-11, `pos.module`): `queue_numbers` — bloklar (o'chiq bo'lsa 403 `module_disabled`), `queue_calling` — taxta,
qayta chaqirish va navbatga yangi kirish (`ready`/`handed` navbatdagi raqamni modul keyin o'chirilgan bo'lsa ham
yakunlaydi; navbatda bo'lmagan buyurtmaga modulsiz 403 `module_disabled`). POS kassa buyurtmasining `pickup_status`i
har qanday formatda yuritiladi (avval to'langan buyurtma KDS'da qoladi); modulsiz filialda `queue.*` hodisalari
yuborilmaydi va yopilgan buyurtma oshxonasi tugashi bilan `handed` bo'ladi. Xodim sessiyasi yoki terminaldagi PIN sessiyasi; boshqa do'kon yoki filial buyurtmasi — 404. Har
o'zgartiruvchi so'rovda `Idempotency-Key` majburiy (428). Hech biri to'lov, schyot, chek, smena yoki qaytarishni
to'smaydi.

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /pos/queue` | `orders.view` | bugungi (biznes kun) taxta: `preparing` (eskisi birinchi) va `ready` (eng uzoq kutgan birinchi), har biri ko'pi bilan 200 |
| `POST /pos/queue/blocks` | `orders.manage`, terminal PIN sessiyasi (`terminal_required` 422) | kassada 20 tadan kam raqam qolsa keyingi blok; yetarli bo'lsa o'zgarmaydi; javob — bootstrap'dagi `queue` |
| `POST /pos/orders/{uuid}/ready` | `orders.manage` yoki `kitchen.manage` | raqam tayyor (KDS'siz kassa): olib ketish buyurtmasi `ready`, onlayn mijozga "Buyurtmangiz tayyor, raqam N"; modulsiz filialda yopilgan buyurtma `handed`; 403 `module_disabled` (navbatda emas, modul o'chiq), 422 `not_in_queue`, `already_handed`; audit `pos.queue_ready` |
| `POST /pos/orders/{uuid}/call` | xuddi shu | tayyor raqamni qayta chaqirish: `call_count` + 1, `queue.ready` `called: true`, onlayn mijozga xabar qayta (faqat dastlabki 3 chaqiruvda); `queue_calling` kerak; 422 `call_too_soon` (oxirgi chaqiruvdan 15 soniya o'tmagan, `data.retry_in` soniya), `not_ready` |
| `POST /pos/orders/{uuid}/handed` | xuddi shu | mijoz oldi: `handed`, POS taomlari `served` (schyot va to'lovga tegmaydi), onlayn buyurtma `delivered`; audit `pos.queue_handed` |

Javob (taxta qatori va harakatlar): `{order_uuid, number, business_date, status: preparing|ready|handed|null, channel,
order_status, ready_at, called_at, call_count, handed_at, opened_at}`.

**Raqam bloklari.** `GET /pos/bootstrap` da `queue`: `{numbers, calling, business_date, block_size: 100, low_water: 20,
blocks: [{start, end, next}], next_number}`. Kassa (`pos` qurilma) bloki bo'lmasa yoki 20 tadan kam raqam qolsa,
bootstrap o'zi keyingi blokni beradi. Kassa raqamni o'z blokidan oladi (`pos_sync` `SyncStore.takeQueueNumber`, kun
ichida takrorlanmaydi) va yuboradi:

- onlayn: `POST /pos/orders` da `queue_number` (ixtiyoriy); javobdagi `queue.number` — chop etiladigan raqam;
- internetsiz: `order.open` amalida `queue_number`; natija `refs.queue_number`. Raqam kassaning bugungi blokida
  bo'lmasa yoki band bo'lsa — keyingi raqam beriladi va amal `conflict` `queue_number_taken` bo'ladi
  (`sync_flags`: `queue_number`, `assigned`).

Modul o'chiq filialda (choyxona) raqamlar avvalgidek: kun ichida keyingi raqam, blok yo'q, bootstrap'da
`numbers: false`, `blocks: []`; kassa yuborgan `queue_number` e'tiborga olinmaydi (flag ham yo'q). Internetsiz
`order.open` buyurtmasi `occurred_at` bo'yicha biznes kunini oladi (kun boshlanishidan oldin sotilib keyin
sinxronlangani ham o'sha kunda, o'sha kunning bloklari bilan).

**Buyurtmadagi maydonlar.** POS buyurtma (`GET /pos/orders/{uuid}` va ro'yxat qatorlari) — `queue: {number,
business_date, status, ready_at, called_at, call_count, handed_at}` yoki `null`. Schyot (`bill`) va schyot
endpointlaridagi `order` — `ticket: {number, business_date, order_label: "Olib ketish"|"Zalda", message}` yoki `null`
(talon; faqat `queue_numbers` yoqilgan filialdagi kassa buyurtmasida). Mijozning `GET /orders` javobida
`queue_number` va `pickup_status` (Mini App kartasida "Raqamingiz: N"). Onlayn olib ketish buyurtmasi raqamni
qabul qilinganda (`accepted`) filialning o'z blokidan oladi.

**Oshxona.** To'lov bilan yopilgan (avval to'lov) olib ketish buyurtmasi raqami `preparing` bo'lsa
`GET /staff/kitchen/tickets` da qoladi (`include_ready=1` bilan `ready` ham); KDS'da oxirgi taom "tayyor" bosilganda
raqam `ready` bo'ladi, qaytarilsa (`recall`) — yana `preparing`. Oshxona hali pishirishi kerak bo'lgan qatori bor chipta
(yuborilgan yoki qaytarilgan, "tayyor" bosilmagan qator; vaqti kelmagan yoki o'tgan `due_at` li ushlab turilgan qator;
keyinga olib ketishda keyin oshxonaga tushgan qator) hech qachon tushib qolmaydi. Hamma qatori tayyor bo'lib, raqami
berilmay qolgan chipta esa yopilgan, oshxonaga tushgan yoki oxirgi qatori tayyor bo'lgan vaqtning eng kechidan
`ORDERS_KDS_CLOSED_COUNTER_MINUTES` (standart 240 daqiqa; M1 gacha bir kun) o'tgach ro'yxatdan tushadi. Hali yopilmagan
(to'lanmagan) buyurtmaga bu muddat ta'sir qilmaydi.

## Mijoz ekrani (P6-14)

Kassaning ikkinchi ekrani va "Tayyorlanmoqda / Tayyor" raqamlar taxtasi ([POS_SPEC.md](POS_SPEC.md) 2.14a). Ekran —
alohida qurilma turi **`display`**: boshqa terminal kabi bir martalik kod bilan ulanadi (`POST /owner/devices/pairing-codes`
`type: display`, `POST /devices/pair`) va **o'z terminal tokeni** (`auth:device`) bilan ishlaydi; xodim, PIN va PIN
sessiyasi yo'q (`GET /terminal/staff` va `POST /devices/{uuid}/staff-session` — 403 `display_has_no_staff`). Mijoz ekrani
**bepul**: tarifdagi qurilmalar soniga kirmaydi, hisob-faktura va MRR'ga qo'shilmaydi, to'lanmagan hisob-faktura uni
ulashni to'smaydi (`GET /owner/billing/entitlements` `devices.display`: `{included: null, unlimited: true, extra_price:
"0.00", can_add: true}`); oflayn-monitoring (`PosDeviceOfflineCheck`) uni kuzatmaydi (televizor tunda o'chadi).

**Ulash kodi.** `POST /owner/devices/pairing-codes {type: "display", branch_id, name?, till_uuid?}` (`devices.manage`):
`branch_id` **majburiy** (ekran shu filial raqamlarini ko'rsatadi; yo'q — 422 `branch_required`), filialda `customer_display`
yoki `queue_calling` moduli yoqilgan bo'lishi kerak (aks holda 403 `module_disabled`). `till_uuid` — ekran faqat shu
kassaning chekini ko'rsatadi (filialning ulangan `pos` terminali; topilmasa 422 `till_not_found`); bo'lmasa — filialning
oxirgi cheki (bitta kassa uchun odatiy). Migratsiya `2026_11_10_500100`: `devices.display_for_device_id`,
`device_pairing_codes.display_for_device_id`.

Hamma endpoint terminal tokeni bilan (`Authorization: Bearer <terminal token>`), filial — terminalniki (filialsiz ulangan
terminal — 422 `branch_required`: filialni tanlab qayta ulang).

| Endpoint | Kim | Nima qiladi |
|---|---|---|
| `GET /pos/display/state` | istalgan filial terminali (ekran) | ekran holati: `{branch, store, device, till_uuid, modules: {customer_display, queue_calling}, server_time, cart}`. `cart` — kuzatiladigan kassaning (yoki filialning oxirgi) cheki, `customer_display` o'chiq bo'lsa yoki chek yo'q/eskirgan bo'lsa `null` |
| `GET /pos/display/queue` | xuddi shu; `queue_calling` kerak | `GET /pos/queue` bilan bir xil taxta (`{business_date, preparing, ready}`), xodim sessiyasi o'rniga terminal tokeni |
| `POST /pos/display/cart` | faqat `pos` terminali (boshqasi 403 `till_required`); `customer_display` kerak | kassa chekni ikkinchi ekranga yuboradi (pastda); `Idempotency-Key` ixtiyoriy |

**Chek (`POST /pos/display/cart`).** `{state: idle|cart|payment|paid, seq, session?, lines: [{name, qty, unit?, price,
total, modifiers?: [string], note?}], subtotal, discount?, total, queue_number?, payment?: {method?, tendered?, change?,
qr?: {payload, label?, provider?}}}`. Pul — o'nlik satr (`"36000.00"`, manfiy emas), `qty` — `"2"` yoki `"0.750"`;
`lines` ko'pi bilan 100, `qr.payload` ko'pi bilan 1024 belgi (ekran uni QR qilib chizadi: 271 baytgacha; uzunroq bo'lsa
"QR kodni ko'rsatib bo'lmadi"). `state`: `idle` — chek yo'q ("Keyingi mijoz"), `cart` — taomlar qo'shilmoqda, `payment` —
to'lov summasi va (kassa ko'rsatsa) QR, `paid` — "Rahmat" (+ `payment.change`). `seq` har yuborishda o'sadi: serverda
kutilganidan kichik `seq` (xuddi shu `session` ichida) tashlanadi — javob 200 `{stored: false}`; `session` — kassa
ilovasining ishga tushishi (qayta ochilganda `seq` 1 dan boshlanadi). Server chekni keshda 6 soat saqlaydi (tarixiy yozuv emas)
va `pos-branch.{id}` kanaliga **`display.cart`** hodisasini yuboradi: `{terminal: <kassa uuid>, seq, state, branch_id,
store_id}` — **faqat ishora**, taom nomi va narx yo'q (xodimlar kanalida chek ko'rinmaydi): ekran `GET /pos/display/state` ni
qayta o'qiydi. Hodisa navbatsiz (`ShouldBroadcastNow`) ketadi; Reverb ishlamasa so'rov yiqilmaydi, ekran so'rov bilan
(har 5 soniya) oladi. Kassa kutib o'tirmaydi (`pos_data` `DisplayFeed.publish`).

**Real-time.** Ekran `private-pos-branch.{id}` kanaliga terminal tokeni bilan obuna bo'ladi (mavjud qoida: filialning
ulangan terminali). Ekran tinglaydigan hodisalar: `display.cart` (chek), `queue.preparing|ready|handed|canceled`
(taxta; `queue.ready` `called: true` — qayta chaqirish). Hodisa kelishi bilan ekran darhol qayta o'qiydi (kutmasdan),
tayyor raqam ovozi va yirik raqam hodisaning o'zidan; aloqa uzilsa har 5 soniyada so'raydi, jonli bo'lsa ham 30 soniyada
(ehtiyot).

**Oshxona ekrani.** `GET /staff/kitchen/tickets` chiptasiga `queue_number` (int|null) va `pickup_status`
(`preparing|ready|handed|null`) qo'shildi. Avval to'langan (yopilgan, `delivered`) kassa buyurtmasi raqami `preparing`
bo'lsa oddiy chipta bo'lib qoladi va `waiting_seconds` raqam tayyor bo'lguncha o'sadi (to'lov paytida to'xtamaydi);
tayyor bo'lgach (`include_ready=1`) soat tayyor bo'lgan paytda to'xtaydi. KDS "Raqam N tayyor" (yig'ish) tugmasi
`POST /pos/orders/{uuid}/ready` ni chaqiradi (`kitchen.manage` yetarli; yopilgan buyurtmada `POST /staff/orders/{uuid}/status`
ishlamaydi).

## POS va obunalar (P4-24)

Boshqaruv markazining «POS va obunalar» bo'limi (`platform/admin`, `/pos`). Obunalar ro'yxati, tariflar katalogi va
ovqatxonaning obunasi P4-21'ning `/admin/billing` endpointlariga tayanadi (yuqorida). Bu bo'lim faqat yetishmaganini
qo'shadi: `routes/api_admin_pos.php` (`/admin/pos`, nomlar `admin.pos.*`, controllerlar `Admin/AdminPos*`, xizmatlar
`app/Services/Admin/Pos/*`). Hamma o'zgarish step-up (`admin.recent`) va `reason` (3–500 belgi) talab qiladi va
harakatlar jurnaliga yoziladi (amal = route nomi; holat oldin va keyin). Takroriy bosish hech narsani o'zgartirmaydi va
jurnalga ikkinchi yozuv qo'shmaydi. Ro'yxatlar sahifalanadi: `page`, `per_page` 1–100 (30), javobda `current_page`,
`last_page`, `per_page`, `total` va filtrlarga qaramaydigan `counts`. Pul — o'nlik satr (`"249000.00"`), vaqt — ISO 8601,
sana (`business_date`, `due_date`) — `Y-m-d`.

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /admin/pos/overview` | `subscriptions.manage`, `finance.view` yoki `devices.view` | Tablardagi raqamlar: `subscriptions` (holat bo'yicha, `trial_ending` — 3 kunda tugaydigan sinovlar), `invoices`, `devices`, `shifts` (oxirgi 30 kun), `fiscal` (`by_driver`), `sync_errors`. Ruxsat bo'lmagan guruh `null` |
| `GET /admin/pos/invoices?status=&store_id=&period=&dunning=&q=` | `subscriptions.manage` yoki `finance.view` | Hamma restoranlarning hisob-fakturalari. `status`: `issued`, `paid`, `void` yoki `overdue` (to'lov muddatidan keyin to'lanmagan, Toshkent sanasi bilan). Qatorda `overdue_days`, oxirgi eslatma (`dunning_stage`). `counts`: `issued`, `overdue`, `paid`, `void`, `outstanding` |
| `GET /admin/pos/invoices/{uuid}` | shu | Hisob-faktura (qatorlar, to'langan va qolgan qism, eslatmalar tarixi) va ovqatxona qarzi (`subscription_debt` va `commission_debt` alohida) |
| `POST /admin/pos/invoices/{uuid}/paid` | `finance.manage` + step-up + `reason` | «To'langan» deb belgilash (`SubscriptionService::markPaid`). Balans o'zgarmaydi: pulning o'zi balansni to'ldirish sifatida yoziladi va eng eski hisob-fakturalarni yopadi. Bekor qilinganga 422 `invoice_void` |
| `POST /admin/pos/invoices/{uuid}/void` | shu | Bekor qilish (`SubscriptionService::voidInvoice`): summasi qarzdan ayriladi (ledger'da teskari yozuv). Faqat to'lanmagan: `paid` yoki qisman to'langan hisob-fakturaga 422 `invoice_paid` (pul Moliya → Qo'lda tuzatish bilan qaytariladi). 1 000 000 so'm (`finance.four_eyes_threshold`) va undan kattasini ikki xil xodim: birinchi chaqiruv — so'rov (hisob-faktura `issued` qoladi, ledger o'zgarmaydi, `invoice.void_request {by, at, reason}`, jurnalda `admin.pos.invoice_void_requested`), o'sha xodim takrorlasa — o'sha javob, boshqa xodimning chaqiruvi bekor qiladi (`voided_by`). Kartada `void_needs_second_approval` |
| `GET /admin/pos/devices?state=&type=&terminal=&store_id=&outdated=&q=` | `devices.view` | Do'konga tegishli hamma qurilmalar. `state`: `online` (oxirgi 10 daqiqada aloqa), `offline`, `never`, `revoked`, `all`; bo'sh bo'lsa o'chirilmaganlar. Eng uzoq aloqasizlar birinchi. `outdated=1` — shu turdagi faol qurilmalardagi eng yangi versiyadan eskilar (versiyalar reyestri yo'q, «eng yangi» — ko'rilgan eng katta versiya; `latest_versions`). Qatorda kassaning oflayn navbati (`sync`); M5 S3: `sync.signatures: {days: 7, ok, missing, bad, chain_gap, key_id, enforce}` — oxirgi 7 kunda kelgan oflayn amallarning imzo holati bo'yicha soni, kassaning imzo kaliti raqami (`null` — kalit yo'q; kalitning o'zi hech qachon ko'rsatilmaydi) va do'kon qat'iy rejimdami (eksportda bu maydon yo'q) |
| `GET /admin/pos/devices/{uuid}` | shu | Qurilma (Bugun'dagi `/pos?device=` havolasi) |
| `POST /admin/pos/devices/{uuid}/revoke` | `stores.manage` + step-up + `reason` | Qurilmani o'chirish (`DeviceService::revoke`): tokenlar va sessiyalar darhol to'xtaydi. Kassada yuborilmagan oflayn amallar bo'lsa 409 `pending_ops` (`data.pending_ops`); `confirm_pending: true` bilan tasdiqlanadi (M5 S1) |
| `GET /admin/pos/shifts?kind=&store_id=&from=&to=` | `devices.view` | Smenalar (faqat o'qish). `kind`: `difference` (yopilgan va kassa farqi bor; farq = sanalgan − hisobdagi, manfiy — pul yetishmaydi), `force_closed`, `open` |
| `GET /admin/pos/shifts/{uuid}` | shu | Smena: Z-hisobot (`summary`), sanalgan pullar, kim majburan yopgani, kassaga qo'lda kirim-chiqim |
| `GET /admin/pos/fiscal-receipts?status=&driver=&store_id=&from=&to=&q=` | `devices.view` | Fiskal cheklar. `status`: `open` (yiqilgan va kutilayotgan, odatda; eskilari ham), `failed`, `pending`, `issued`, `withdrawn` (ways-out yoqilganda), `all`. Qatorlarda chek kartasining yangi maydonlari («Fiskal cheklar»). `driver` — so'ralgan fiskal provayder. `summary.by_driver` — provayder bo'yicha xatolar va oxirgi xato. `retryable=false`: Payme/Click o'zi ro'yxatdan o'tkazgan chek (`driver=external`) |
| `GET /admin/pos/fiscal-receipts/{uuid}` | shu | Chek: to'liq xato, qatorlar va to'lovlar. Provayderning xom javobi ko'rsatilmaydi |
| `POST /admin/pos/fiscal-receipts/{uuid}/retry` | `stores.manage` + step-up + `reason` | Hoziroq qayta yuborish (`FiscalService::retryNow`, egasining «Qayta yuborish»i bilan bir xil). Javob — chek; provayder yana rad etsa `status` o'zgarmaydi va `message` sababni aytadi. Ro'yxatdan o'tgan yoki `external` chekka 422 `already_issued` |
| `POST /admin/pos/fiscal-receipts/{uuid}/manual`, `GET .../manual/photo` | `stores.manage` (POST: + step-up + `reason`, `Idempotency-Key`) | `FISCAL_REFUSED_WAYS_OUT`: chek boshqa kassada chiqarilgani ("Fiskal cheklar"). Yuqoridagi qayta yuborish shunda tuzatilgan ma'lumot bilan ketadi va `accept_regime_change?` oladi |
| `GET /admin/pos/sync-errors?state=&status=&type=&store_id=&device=&from=&to=` | `devices.view` | Oflayn sinxron xatolari: qabul qilinmagan (`rejected`) va farq bilan qabul qilingan (`conflict`) amallar. `state`: `open` (hal qilinmagan, odatda), `resolved`, `all` |
| `GET /admin/pos/sync-errors/{opId}` | shu | Xato kartasi: kassa yuborgan `payload` (kaliti telefon, karta, PIN, token, parol yoki maxfiy bo'lsa `***`) va serverdagi natija (`refs`) |
| `POST /admin/pos/sync-errors/{opId}/resolve` | `stores.manage` + step-up + `reason` | `resolution`: `resolved` (qo'lda hal qilindi) yoki `dismissed` (hech narsa qilish kerak emas). `reason` hal qilish izohiga yoziladi. Hal qilingan qabul qilinmagan amal kassaning smenasi yopilishiga endi to'sqinlik qilmaydi |
| `POST /admin/pos/sync-import` | `stores.manage` + step-up + `reason` | M5 S4: kassaning navbat fayli (`file`, `.rzq`, 8 MB gacha) istalgan do'kon uchun — egasining `POST /owner/pos/sync/import` bilan bir xil import va javob ("Navbat faylidan tiklash"). Rad etish: 404 `device_not_found`, 422 `not_export_file`, `version_unsupported`, `file_too_large`, `not_a_till`, `key_unavailable`, `file_mac_invalid` (`code` va `data.reason`). Audit: do'kon jurnaliga `pos.sync_imported`, boshqaruv markaziga `admin.pos.sync_imported` |

Bugun'ning diqqat havolalari ochiladigan joy: `/pos?invoice=<uuid>`, `/pos?device=<uuid>`, `/pos?fiscal=<uuid>` mos
tabni va qatorni ochadi; `/pos?store=<id>` (ovqatxona kartasidagi «Obuna») shu ovqatxonaning obunasini ochadi;
qo'shimcha `?tab=` (`subscriptions`, `plans`, `invoices`, `devices`, `shifts`, `fiscal`, `ofd`, `sync`), `?shift=`, `?sync=`.

Ruxsatlar: Savdo/ulash roli (`stores.manage`, `subscriptions.manage`, `devices.view`) hamma tabni ko'radi, obunalarni
boshqaradi, qurilmani o'chiradi, chekni qayta yuboradi, lekin hisob-fakturani belgilay yoki bekor qila olmaydi
(`finance.manage` kerak); Operator (`devices.view`)
qurilma, smena, fiskal chek va sinxron xatolarini faqat ko'radi; Moliya hisob-fakturalarni belgilaydi/bekor qiladi;
Faqat ko'rish hammasini ko'radi, hech narsani o'zgartirmaydi.

### OFD marketpleys (F to'lqini, D qadami)

Boshqaruv markazi → POS va obunalar → **OFD marketpleys** tabi: RIZQIM o'zi OFDga yuboradigan onlayn buyurtma cheklari
(qo'llanma: `docs/OPERATIONS.md`, 43-bo'lim). O'qish — `devices.view`; har o'zgartirish — `stores.manage` + step-up +
`reason`, auditga yoziladi (`admin.pos.ofd_*`; **rad etilgan** qayta yuborish/qayta tuzish/qaytarish cheki urinishi ham —
`meta.refused` da rad kodi bilan). Hech bir javobda imzolangan hujjat (`request_json`) ham, mijoz telefoni ham, kalit
papkasining serverdagi yo'li ham yo'q; OFD javobi matnidagi 9–12 xonali raqamlar `•••` bilan yopilgan. Pul — satr, vaqt — ISO 8601.

| Endpoint | Ruxsat | Nima qiladi |
|---|---|---|
| `GET /admin/pos/ofd/overview` | `devices.view` | `enabled` (bosh kalit), `environment` (`emulator`, `test`, `production`), `ready`, `problems[{code,text}]` (chek yuborishga nima xalaqit beradi), `commissioner_tin`, `terminals[]` (har VFM: `status` `active`/`standby`/`retired`, `current`, `not_before`, `not_after`, `days_left`, `valid`, `last_receipt_seq`, `key_name`, `fingerprint`, `open_receipts`, `signature_rejected_at`), `receipts {pending, failed, uncertain, blocked, manual_refunds, last_accepted_at}` (`uncertain` — OFD'da bo'lishi mumkin bo'lgan raqamlar: javobsiz qolgan yoki javobsiz urinishdan keyin rad etilgan; `manual_refunds` — qaytarish cheki kutilayotgan qo'lda qaytarishlar, 60 kun), `stores {enabled, komitent_missing}`, `daily_report` (oxirgisi) |
| `GET /admin/pos/ofd/stores?scope=&q=&store_id=` | shu | Ovqatxonalar tayyorgarligi. `scope`: `rollout` (OFD holati yozilganlar, odatda), `enabled`, `all`. Qator: `enabled`, `ready`, `fiscal_enabled`, `komitent_id_kind` (`tin`/`pinfl`), `komitent_id` (JShShIR oxirgi 4 raqamigacha yashirilgan), `komitent {status, checked_at, detail}` |
| `GET /admin/pos/ofd/stores/{id}` | shu | Restoran kartasi: `can_enable`, `komitent`, `local` (API'siz tekshiruv: MXIK yoki qadoq kodi yo'q taomlar soni va namunasi, kodi yo'q xizmat qatorlari), `last_check` (oxirgi jonli tekshiruv: QQS holati va MXIK kamchiliklari; 30 kun saqlanadi) |
| `POST /admin/pos/ofd/stores/{id}/check` | `stores.manage` + step-up (`reason` shart emas) | Hoziroq jonli tekshiruv (`OfdReadiness::report`: komitent, QQS, MXIK/qadoq kodlari) — `ofd:komitent-check --store=` bilan bir xil. Javob — yangilangan karta |
| `POST /admin/pos/ofd/stores/{id}/switch` | `stores.manage` + step-up + `reason` | `{enabled}`: do'kon kaliti. STIR/JShShIR yo'q ovqatxonani yoqishga 422 `komitent_id_missing`. O'chirish har doim mumkin |
| `POST /admin/pos/ofd/stores/{id}/komitent` | shu | `{registered, detail?}`: komitentni qo'lda tasdiqlash (`manual`) yoki yo'q deb belgilash (`missing`) — soliq xizmatiga kirish bo'lmagan payt uchun; keyingi avtomatik tekshiruv almashtiradi |
| `GET /admin/pos/ofd/receipts?store_id=&status=&uncertain=&may_be_registered=&q=` | `devices.view` | Yuborish jurnali (`ofd_marketplace_receipts`), yangisi birinchi. `status`: `allocated`, `accepted`, `rejected`, `replaced`; `uncertain=1` — oxirgi urinishi javobsiz qolganlar; `may_be_registered=1` — OFD raqamni ushlab turgan bo'lishi mumkin bo'lganlar (javobsiz qolgan **yoki** javobsiz urinishdan keyin rad etilgan), `0` — qolganlari; `q` — VFM, chek raqami yoki chek UUID. Qator: `store`, `order {id, short_code}`, `terminal_id`, `receipt_seq`, `kind`, `is_refund`, `amount`, `vat`, `status`, `uncertain`, `may_be_registered` (bir marta javobsiz qolgan raqamda faqat qabul qilinganda o'chadi; bunday sotuv qayta tuzilmaydi), `sends`, `receipt_status`, `error`, `ofd_code`, `ofd_message`, `last_sent_at`, `accepted_at`, `fiscal_sign`, `qr_url`, `non_fiscal`, `retryable`, `superseded`, `payment_id`, `rebuildable`, `rebuild_refusal` |
| `POST /admin/pos/ofd/receipts/{uuid}/retry` | `stores.manage` + step-up + `reason` | «Qayta yuborish» (`FiscalService::retryNow`). Javobsiz qolgan (`uncertain`/`may_be_registered`) raqam uchun avvalgi hujjat bayt-bayt qayta yuboriladi (yangi chek chiqmaydi). 404 `not_found` (OFD cheki emas), 422 `already_issued`, 422 `superseded` (o'rniga qayta tuzilgan chek bor). Javob: `{receipt_uuid, status, error, rows[]}` |
| `GET /admin/pos/ofd/sales?status=&store_id=&days=` | `devices.view` | Cheki to'xtab qolgan to'langan sotuvlar (oxirgi `days` kun, odatda 30): `status` `blocked` (chek tuzilmagan: `problems[{code,text}]`) yoki `failed` (OFD rad etgan), `open` — ikkalasi. `rebuildable`, `rebuild_refusal`. `status=manual_refund` — boshqa ro'yxat: bekor qilingan, puli qo'lda qaytariladigan (Click/Payme, `manual_refund_required`) va qaytarish cheki hali chiqmagan to'lovlar (qator `status: manual_refund`; `open` ga kirmaydi) |
| `POST /admin/pos/ofd/sales/{paymentId}/rebuild` | `stores.manage` + step-up + `reason` | «Qayta tuzib yuborish»: chek buyurtmadan qaytadan tuziladi va yangi chek sifatida yuboriladi. Faqat chek umuman tuzilmagan yoki avvalgi cheklarining hamma jurnal qatorlari uzil-kesil rad etilgan (`rejected`/`replaced`, `uncertain` ham, `may_be_registered` ham emas) bo'lsa. 422: `already_issued`, `in_progress` (chek kutilmoqda yoki ayni paytda yuborilmoqda — qator qulfi; keyinroq qayta urining), `may_be_registered` (OFD qabul qilgan bo'lishi mumkin: javobsiz urinishdan keyingi rad ham), `number_open`, `still_blocked` (`data.problems`), `not_ofd_order`, `not_paid`, `not_written`; 404 `not_found`. Eski chek shundan keyin qayta yuborilmaydi |
| `POST /admin/pos/ofd/sales/{paymentId}/manual-refund` | `stores.manage` + step-up + `reason` | «Qaytarish chekini chiqarish»: bekor qilingan buyurtmaning puli provayder kabinetida qo'lda qaytarilgach, to'liq summaga qaytarish cheki. Takror bosilsa yangi chek chiqmaydi (bir sotuv va summaga bitta). 422: `not_ofd_order`, `not_manual_refund` (buyurtma yopilmagan, to'lovda qo'lda qaytarish belgisi yo'q yoki allaqachon qaytarilgan), `sale_not_issued` (sotuv cheki hali ro'yxatdan o'tmagan), `not_written`; 404 `not_found`. Javob: `{receipt_uuid, status, error, amount, rows[]}`. Audit: `admin.pos.ofd_manual_refund_receipted` |
| `GET /admin/pos/ofd/daily-reports?status=` | `devices.view` | Kunlik hisobotlar: `terminal_id`, `report_date`, `status` (`pending`, `accepted`, `failed`), `attempts`, `sent_at`, `receipts`, `sales`, `refunds`, `vat`, `ofd_code`, `ofd_message` |

**Ega uchun** (partner web → Fiskal → Fiskal tayyorlik): `GET /owner/fiscal/ofd-marketplace` (`menu.view` yoki
`settings.manage`; faqat o'qish, parametrsiz — har doim tokendagi o'z do'koni). Javob `{available, card}`: bosh kalit o'chiq
bo'lsa `available=false`, `card=null` (karta ko'rsatilmaydi). `card`: `enabled`, `ready`, `commissioner_tin`,
`komitent {status, checked_at, detail}`, `local` (yuqoridagidek) va `last_check`. Bu so'rov soliq xizmatiga murojaat
qilmaydi: jonli tekshiruvni jamoa o'tkazadi, natijasi shu yerda ko'rinadi. Yoqish va komitentni tasdiqlash egada yo'q.

### Do'kon to'xtatilganda buyurtma (P4-24, topilgan xato)

To'xtatilgan (`suspended`), rad etilgan (`rejected`) yoki o'chirilgan (`is_active=false`) ovqatxona Mini App
buyurtmasini qabul qilmaydi: `POST /orders` 400 «Restoran hozircha buyurtma qabul qilmayapti.» (avval to'xtatish faqat
katalogdan yashirar edi, eskirgan savat yoki to'g'ridan-to'g'ri so'rov o'tib ketardi). Kassa (POS) buyurtmalari, to'lov
olish va chek chiqarish bunga bog'liq emas.

### Migratsiyalar va testlar (P4-24)

Migratsiya yo'q. Testlar: `tests/Feature/AdminPos/*` (hisob-fakturalar, qurilmalar, smenalar, fiskal cheklar, sinxron
xatolari, tab raqamlari va ruxsatlar), `tests/Feature/OrderStoreStatusTest.php`.

## Moliya (P4-23)

Boshqaruv markazining **Moliya** bo'limi (`platform/admin`, `/finance`): payout navbati va ikki kishilik tasdiq, qarzni
ushlab qolish (netting), balans to'ldirishlar, hisob-kitob xatolari, ovqatxonalar balansi va qarzi, qo'lda tuzatish, oylik
hisobot va Excel. Kod: `routes/api_admin_finance.php` (`/admin/finance`, nomlar `admin.finance.*`),
`Admin/AdminFinance*Controller`, `app/Services/Finance/{Netting,Payouts,Adjustments,Reports}`, `config/finance.php`.
Pul — o'nlik satr (`"400000.00"`), vaqt — ISO 8601. Har amal step-up (`admin.recent`), `reason` (3–500 belgi) talab qiladi
va jurnalga yoziladi (amal = route nomi, obyekt, oldin/keyin, sabab); pul amallari `Idempotency-Key` oladi — takroriy so'rov
o'sha javobni qaytaradi, hech narsa ikki marta bajarilmaydi va jurnal ikki marta yozilmaydi.

### Ruxsatlar

| Endpoint | Ruxsat | Step-up + `reason` |
|---|---|---|
| `GET /admin/finance/summary`, `/payouts`, `/payouts/{id}`, `/topups`, `/settlement-failures`, `/balances`, `/stores/{id}/ledger`, `/adjustments`, `/adjustments/{id}`, `/adjustments/{id}/document`, `/reports/monthly`, `/reports/keshbek`, `/reports/keshbek/daily` | `finance.view` | — |
| `GET /admin/finance/reports/monthly/export` | `finance.view` + `export` | — (jurnalga `admin.finance.report_exported`) |
| `GET /admin/finance/reports/keshbek/export` | `finance.view` + `export` | — (jurnalga `admin.finance.keshbek_report_exported`) |
| `POST /admin/finance/payouts/{id}/approve`, `/reject` | `payouts.approve` | ha |
| `POST /admin/finance/settlement-failures/{uuid}/retry` | `finance.manage` | ha |
| `POST /admin/finance/adjustments`, `/adjustments/{id}/approve`, `/reject` | `finance.manage` | ha |

**Ikki kishilik tasdiq (egasi qarori, 28.10.2026):** `config('finance.four_eyes_threshold')` = **1 000 000 so'm** va undan
katta payout yoki qo'lda tuzatishni ikki xil xodim tasdiqlaydi: payoutda birinchi tasdiqlovchi, tuzatishda uni yaratgan
xodim yakunlay olmaydi (403 `four_eyes`, superadmin ham). 999 999,99 — bitta tasdiq yetadi. Tuzatishni bo'lib yuborib
chetlab bo'lmaydi: oxirgi `config('finance.four_eyes_window_hours')` (24) soatda **bitta xodim tasdig'i bilan** qo'llangan
tuzatishlar — shu xodimniki (istalgan do'kon) va shu do'konniki (istalgan xodim) — yangisi bilan qo'shiladi; ikkalasidan biri chegaraga yetsa yangi tuzatish `pending`. Ikki kishi tasdiqlagan, kutilayotgan
va rad etilganlar sanalmaydi. Hisob-fakturani bekor qilish ham shu chegarada ikki xodim (POS va obunalar, `.../void`).

### Netting: payoutdan va RIZQIM yig'gan puldan avval qarz

`App\Services\Finance\Netting\NettingService` (do'kon qatorini qulflagan holda): pul ovqatxonaga yetishidan oldin uning
qarzi yopiladi — **avval eng eski obuna hisob-fakturalari** (to'lov muddati, keyin oy; `SubscriptionDebt::pay`), **keyin
komissiya qarzi**. Har yopilgan narsa qarz ledger'ida **alohida yozuv** (`store_transactions`, tur `topup`, manfiy):
hisob-faktura yozuvida `subscription_invoice_id` va izohda raqami, komissiya qismi alohida.

- **Payout** tasdiqlanganda: hamyon so'rov summasiga kamayadi (ikki `payout` yozuvi, `payout_request_id` bilan: qarzga
  ushlangan va kartaga o'tgan), qarz yozuvlari `payout_request_id` bilan. Payout kartasi: **Hisoblangan** (so'ralgan) —
  **Ushlangan qarz** (har hisob-faktura va komissiya qatori) — **O'tkaziladi**. Qarz payoutdan katta bo'lsa hammasi
  ushlanadi, kartaga 0.
- **Click, Payme, keshbek** (RIZQIM yig'gan buyurtma puli, `LedgerService::settlePlatformOrder`): avvalgidek faqat keshbek
  emas — har qanday provayder puli avval qarzni yopadi (buyurtmaning o'z komissiyasi qarzga yozilgan bo'lsa, uni ham),
  qolgani hamyonga (`settlement`). Qarz bo'lmasa — hammasi hamyonga, avvalgidek.
- **Qaytarilganda** (`reverseDeliveredOrder`): qarzni yopgan pul qaytib qarzga yoziladi va u yopgan **hisob-faktura qayta
  ochiladi** (`SubscriptionDebt::reopen`: `paid_amount` kamayadi, `paid` → `issued`, obuna holati qayta hisoblanadi —
  muddati o'tgan bo'lsa `past_due` / `locked`). Bekor qilingan hisob-faktura ochilmaydi (ulushi komissiya qarziga). P4-23
  dan oldingi keshbek yozuvlarida hisob-faktura belgisi yo'q: ular komissiya qarzi sifatida qaytadi.

### Payoutlar

- `GET /admin/finance/payouts?status=open|pending|awaiting_second|completed|rejected|all&store_id=&cursor=&per_page=` —
  `open` (odatda) — kutilayotganlar, eng eskisi birinchi; `counts {pending, awaiting_second, open_amount}`, `threshold`.
  Qator: `id, store, amount, card` (doim niqoblangan), `status` (`pending` — tasdiq yo'q, `awaiting_second` — bitta tasdiq
  bor, `completed`, `rejected`), `status_label, needs_second_approval, first_approval {by, at, note}, netted_amount,
  transferred_amount, created_at, processed_at`.
- `GET /admin/finance/payouts/{id}` — qator + `breakdown {accrued, netted, transfer, preview, lines[]}` (ochiq payoutda
  hozir tasdiqlansa nima bo'lishi, `preview: true`; `lines[]`: `kind` invoice|commission, `label`, `amount`, `invoice
  {id, uuid, number, period}`, `transaction_id`), `balances {wallet, debt, subscription_debt, commission_debt,
  credit_limit}`, `notes`, `resolution_notes`, `processed_by`, `actions {can_approve, can_reject, approve_completes}`. Karta
  raqami `pii.view` bilan to'liq (`admin.pii.revealed` yoziladi), aks holda niqoblangan.
- `POST .../approve {reason}` — 1 mln dan kam: darhol o'tkaziladi. 1 mln dan: birinchi tasdiq yoziladi (`awaiting_second`,
  pul harakatlanmaydi), boshqa xodimning tasdig'i o'tkazadi. Hamyon yetmasa 422 `insufficient_wallet` (hech narsa
  yozilmaydi). Ko'rib chiqilgan payout — 409 `payout_decided`; o'sha xodim o'sha qarorni takrorlasa — o'sha javob.
- `POST .../reject {reason}` — ochiq payout (birinchi tasdiqdan keyin ham); sabab egasiga `resolution_notes` bo'lib boradi.
- Jurnal: `admin.finance.payouts.approved` / `.rejected`, `before/after.status`, `meta`: `amount`, `netted`, `transferred`,
  `netting` (qatorlar), `first_approved_by`.
- Egasining so'rovi (`POST /owner/payouts`) va javob shakli o'zgarmagan: `awaiting_second` egaga `pending` bo'lib ko'rinadi.

### To'ldirishlar, hisob-kitob xatolari, balans va qarzlar

- `GET /admin/finance/topups?status=pending|paid|cancelled|all&provider=click|payme&store_id=&stuck=1` — egalarning
  Click/Payme to'ldirishlari; `stuck` — 3 kun ichida 30 daqiqadan beri to'lanmagan; `transaction_id` — to'langanining qarz
  yozuvi; `counts {pending, stuck}`.
- `GET /admin/finance/settlement-failures` — hisob-kitobi yozilmagan yetkazilgan buyurtmalar (`attempts`, `max_attempts`,
  `gave_up`, `error`); `POST .../{uuid}/retry {reason}` — `SettlementRecoveryService::retry` (har 10 daqiqadagi ish bilan bir
  yo'l, urinishlar tugagan bo'lsa ham): `{booked, order}` (`order: null` — yozildi yoki endi yetkazilgan emas). Belgisiz
  buyurtma («Bugun»dagi `settlement_unbooked`) uchun 404: uni bu tugma ataylab yozmaydi (moliya pulini qo'lda yozgan
  bo'lishi mumkin) — faqat tekshiruvdan keyin serverda `orders:retry-settlements <id> --confirm-unbooked` (docs/OPERATIONS.md).
  Hisob-kitob yozilmagan paytda tasdiqlangan qisman qaytarishlar (`execution.ledger_reversal_deferred: true`) shu yozuv
  bilan bir tranzaksiyada qaytariladi (jamlanib, har so'rov bir marta; so'rovning `execution.ledger_reversal` i yangilanadi —
  so'rov jami qaytargani —, `ledger_reversal_caught_up_at`, `ledger_reversal_catch_up_reason:
  retry|late_payment|replay|manual` — `manual`: belgisiz buyurtmani `orders:retry-settlements --confirm-unbooked` yozdi;
  eski so'rovlarda `ledger_reversal_on_retry: true` qolishi mumkin); hisob-kitob qisman turgan paytda tasdiqlangan qism keyin
  yozilgan qismdan ham faqat qolgan ulushini qaytaradi.
- `GET /admin/finance/balances?filter=all|debt|over_limit|subscription_debt|wallet&q=&page=&per_page=` — `wallet_balance,
  debt_balance, subscription_debt, commission_debt, credit_limit, over_limit` (faqat **komissiya qarzi** limitdan oshsa),
  `is_order_locked, pending_payouts`; `totals` — hamma do'konlar bo'yicha.
- `GET /admin/finance/stores/{id}/ledger?ledger=debt|wallet&cursor=` — do'kon ledger'i (eng yangisi birinchi), har yozuvda
  `order`, `subscription_invoice` (nima yopilgan yoki qayta ochilgan), `payout_request_id`; izohdagi karta raqamlari niqoblangan.
  Platforma to'lagan `referral_bonus` yozuvlari bu yerda yo'q (ular oylik hisobotda — platforma xarajati).
- `GET /admin/finance/stores/{id}/statement?from&to` (T2, `finance.view`) — ovqatxonaning **davr akti**: ovqatxona
  `GET /owner/finance/statement` da ko'radigan o'sha raqamlar (bitta servis), qo'shimcha `store.status`,
  `platform.referral_bonus {amount, count}` (davrda shu ovqatxona buyurtmalari uchun platforma to'lagan bonuslar —
  platforma xarajati) va `rows_count` da shu yozuvlar ham. O'chirilgan ovqatxona ham o'qiladi; 404 `not_found`.
  409 `statement_unbalanced` — `data.diagnostics[{invariant, account, row_id, detail}]`: qaysi tekshiruv
  (`balance, partition, chain, amount, netting_mirror, live_balance, pre_ledger_balance, chronology, net`) qaysi
  yozuvda buzilgan (summasiz). 422 — davr noto'g'ri (ega endpoint'i bilan bir xil qoidalar).
- `GET /admin/finance/stores/{id}/statement/export?from&to&format=csv|xlsx` — `finance.view` + `export` (yo'q bo'lsa
  403); yozuvlar varaqlarida "Kim bajardi" ustuni ham. 404 `not_found`, 409 `statement_unbalanced` (`diagnostics`
  bilan), 422 `too_many_rows` (CSV — 200 000, XLSX — 100 000) yoki noto'g'ri davr/`format`. Audit:
  `admin.finance.statement_exported` (`store_id, from, to, format, rows`) — yozuvning subyekti va `store_id` si shu
  ovqatxona, ya'ni audit jurnalining `store_id` filtri uni topadi. Marshrut nomi: `admin.finance.stores.statement_export`.
- `GET /admin/finance/summary` — tablar va "Bugun" uchun sonlar.

### Qo'lda tuzatish

- `POST /admin/finance/adjustments` (JSON yoki multipart) `{store_id, kind, amount, reason, document?}`. `kind`:
  `debt_charge` (qarz oshadi — komissiya qismi, kredit limitiga kiradi, limitdan oshsa do'kon bloklanadi), `debt_credit`
  (komissiya qarzi kamayadi), `debt_payment` (hisob raqami yoki naqd to'lov — eng eski hisob-fakturalarni yopadi, har biri
  alohida yozuv), `wallet_credit`, `wallet_debit` (hamyon manfiy bo'lmaydi: 422 `insufficient_wallet`). `amount` — so'm,
  0 dan katta, ko'pi bilan 2 kasr. `document` — pdf/jpg/png/webp, 10 MB gacha, yopiq diskda (`config('finance.adjustments')`),
  `GET .../{id}/document` bilan yuklab olinadi. 1 mln dan kam — darhol `applied`; 1 mln dan — `pending`, ledger o'zgarmaydi.
- `POST .../{id}/approve {reason}` — yaratgan xodim emas (403 `four_eyes`); ledger yozuvi (`adjustment` turi, `reference_id`
  = tuzatish uuid) shu paytda. `POST .../{id}/reject {reason}` — kutilayotganini (yaratgan ham qaytarib olishi mumkin).
  Qaror qilingan — 409 `adjustment_decided`.
- Javob: `id, uuid, store, kind, kind_label, ledger, amount, signed_amount, reason, status` (`pending|applied|rejected`),
  `needs_second_approval, requested_by, approved_by, rejected_by` (vaqtlari bilan), `document {name, mime, size}`,
  `transactions[]` (yozilgan ledger qatorlari), `mine, can_approve, can_reject`.
- Jurnal: `admin.finance.adjustments.created` / `.approved` / `.rejected`.

### Oylik hisobot

`GET /admin/finance/reports/monthly?period=YYYY-MM` (Toshkent oyi, odatda joriy) — `totals {orders, gmv, commission,
commission_refunded, subscription, total, referral_count, referral_bonuses, net}` (egasining 3-qarori: `referral_bonuses` —
oyda RIZQIM o'z daromadidan to'lagan do'st taklifi bonuslari, `store_transactions.type = referral_bonus`, `referral_count`
ta — sof son: to'liq qaytarishda qaytarib olingan bonus (−5 000 yozuv) shu oyda −1 va summadan ayiriladi; `net` = `total` − `referral_bonuses`; Excel'da «Do'st taklifi bonuslari (RIZQIM to'lagan)», «Bonuslar soni»,
«Bonuslardan keyingi daromad»), `channels[]` (`rizqim_courier`, `own_delivery`, `pickup`, `pos`, `aggregator`,
`unknown` — kanal yozilmagan eski buyurtmalar), `subscriptions {invoices, invoiced, paid, outstanding}`, `stores[]` (eng
kattasi birinchi, `commission_by_channel`). Komissiya: shu oyda yetkazilgan (birinchi `delivered` yozuvi) va hali yetkazilgan
holatdagi buyurtmalarning `commission_amount` i, **qisman qaytarishlar ayirilgan** (`order_ledger_reversals`); to'liq
qaytarilgan buyurtma kirmaydi. Obuna: oyning bekor qilinmagan hisob-fakturalari. RIZQIM kuryerlari yoqilgan yoki
yozuvi bor bo'lsa `delivery {deliveries, failed_trips, fees, courier_pay, platform_part, refunded, commission_kept, net}` va `totals.delivery` (BILLING.md). `.../export` — xuddi shu `.xlsx`
("Umumiy", "Restoranlar"; summalar son, matnlar — restoran nomi ham — doim matn katakchasi: `=` bilan boshlangan nom
formula bo'lib qolmaydi).

### Yetkazish: RIZQIM kuryerlari (`/admin/delivery/*`)

`FLEET_ENABLED` o'chiq bo'lsa 404; `payouts*` esa `fleet_entries` da yozuv bor ekan ochiq. Har yozish step-up so'raydi va jurnalga tushadi.
Mijoz haqida hech narsa chiqmaydi. Telefonlar `pii.view` siz yashirin.

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET today` | `delivery.view` | `couriers[]` (smenadagilar, `state`), `deliveries[]` (yo'ldagilar), `counts {orders, courier, restaurant, searching}` (bugun), `reasons[]` (restoranga o'tganlar sababi) |
| `GET couriers?q&state&cursor`, `GET couriers/{id}?from&to` | `delivery.view` | ro'yxat va `counts` (`q` kamida 2 belgi); karta: `earnings {from, to, total, paid, unpaid, deliveries}`, `unpaid` (hammasi). Summalar `finance.view` **yoki** `payouts.approve` siz `null`. `account_blocked`: Mijozlar bo'limida bloklangan (`state` ham `blocked` bo'ladi) |
| `POST couriers {name, phone, zone_id?}`, `PUT couriers/{id} {name, phone?}`, `POST couriers/{id}/approve`, `POST couriers/{id}/block {reason}`, `PUT couriers/{id}/zone {zone_id}` | `couriers.manage` | javob — karta; 409 `courier_exists`. `PUT`: `phone` yuborilmasa o'zgarmaydi; yangi telefon hamma sessiyani tugatadi, eskisi bo'shaydi. Bloklangan, lekin qo'lida ovqat bor kuryer uni topshirguncha (yoki yana ruxsat berilguncha) chiqarilmaydi |
| `GET zones` | `delivery.view` | `zones[]`, har birida `tariffs[]` (yangisi birinchi) |
| `POST zones`, `PUT zones/{id}`, `PUT zones/{id}/open {is_open}`, `POST zones/{id}/tariff` | `couriers.manage` | javob — hamma hududlar; `POST zones` va `PUT zones/{id}` da `overlaps[]`: ustma-ust tushgan hududlar nomi (saqlash to'xtamaydi) |
| `GET payouts`, `GET payouts/{id}` | `finance.view` **yoki** `payouts.approve` | `next` (o'tgan hafta: necha kuryer, qancha, `made`) va ro'yxatlar; bittasida `payouts[]`, `can_approve` |
| `POST payouts`, `POST payouts/{id}/approve`, `/reject {reason}`, `/paid {courier_id, way: card\|bank, ref}` | `payouts.approve` | `Idempotency-Key`. 409 `list_exists`, `list_decided`, `not_approved`, `already_paid`; 422 `nothing_to_pay`; 403 `four_eyes` (tuzgan odam tasdiqlay olmaydi) |
| `GET /admin/exports/delivery/payouts?list_id=` | `export` + ro'yxatni ko'rish | `.xlsx` |

### Keshbek hisoboti

`GET /admin/finance/reports/keshbek?period=YYYY-MM` (Toshkent oyi, odatda joriy; oylik hisobot bilan bir xil ruxsat va
chegaralar, `MonthlyRevenueReport::monthBounds`) — `App\Services\Finance\Reports\KeshbekLiabilityReport`. Keshbek
(`users.balance`) uchun alohida jadval yo'q: harakatlar ular yozilgan joydan o'qiladi. Oy harakatlari, har biri
`{count, amount}`:

- `issued` — RIZQIM to'lagan do'st taklifi bonuslari: `store_transactions.type = referral_bonus`, `amount > 0`
  (`LedgerService::grantReferralReward`), `created_at` bo'yicha;
- `clawed_back` — qaytarib olingan bonuslar: shu tur, `amount < 0` (`clawBackReferralReward`), summa musbat ko'rsatiladi;
- `legacy_store_paid` — egasining 3-qaroriga qo'shimchadan oldin ovqatxona to'lagan bonuslar (`commission` turi, izohi
  `Referral cashback reward cost…`). Ular ham balansga yozilgan, shuning uchun harakat, lekin RIZQIM xarajati emas —
  `issued` ga kirmaydi;
- `spent` — keshbek to'lovlari: `payments.provider = keshbek`, `created_at` bo'yicha (`CreateOrderAction` yozuvni balans
  yechilgan tranzaksiyada `paid` holatda yaratadi; `paid_at` yozilmaydi). Hozirgi holati qanday bo'lmasin sanaladi:
  keyingi qaytarish yechishni bekor qilmaydi, u `returned` da;
- `returned` — qaytarishda balansga qaytgan: keshbek to'lovi `payload` idagi `refunded_to_balance_parts[].amount`
  (qaytarish so'rovining qismlari, har biri o'z `refunded_at` i bilan) va `refunded_to_balance` (bekor qilish yoki to'liq
  qaytarish, `refunded_at`; `KeshbekHistory` qoidasi: `refunded_to_balance_by_requests` bo'lsa yoki qism yo'q bo'lsa — oxirgi qism
  yozadigan to'liq summa belgisi ikki marta sanalmaydi). Boshqa yozuv yo'q. `refunded_at` bo'lmasa yoki o'qib bo'lmasa —
  to'lovning `created_at` i olinadi;
- egasining B qarori: keshbek to'lovi yozuvi umuman yo'q (hech qanday holatda) eski keshbek buyurtmasi bekor qilinsa yoki qaytarilsa,
  `OrderStatusService::refundKeshbek` to'liq summani qaytaradi va yo'q yozuvni shu tranzaksiyada yaratadi: keshbek
  to'lovi, `refunded`, summa = buyurtma jami, `payload`: `refunded_to_balance`, `refunded_at` (offset bilan),
  `backfilled_without_debit_record: true`, `debited_at` (buyurtma berilgan vaqt). Bunday to'lov `spent` da
  `debited_at` bo'yicha (o'qib bo'lmasa — `created_at`, `invalid_payload_values` da sanaladi), `returned` da
  `refunded_at` bo'yicha sanaladi: yechish ham, qaytarish ham yozilgan bo'ladi;
- `erased` (9-bosqich, hisobni o'chirish) — o'chirilgan hisoblar bilan balanslardan chiqib ketgan va qarshi tomoni
  yo'q summa: kuygan keshbek, undan hisobdan chiqarilgan qarzlar ayirilgan (`keshbek_transfers`, `reason`: `forfeit`
  va `debt_written_off`, `created_at` bo'yicha; `count` — yozuvlar soni; qarzlar ko'p bo'lsa manfiy). Bu harakat:
  `movement` = `issued` − `clawed_back` + `legacy_store_paid` − `spent` + `returned` − `erased`. Kunlik qatorda
  (`/reports/keshbek/daily`) ham `erased` bor va `unexplained` uni hisobga oladi; Excel'da o'z qatori va ustuni.
  Boshqaruv markazi sahifasida qator: «Hisob o'chirilganda kuygan (qarzlar hisobdan chiqarilgani ayirilgan)»;
- `transferred` — egasining A qarori: bir `users` qatoridan boshqasiga o'tkazilgan balans (`keshbek_transfers`,
  `created_at` bo'yicha; qarz manfiy): qabul qilinmagan taklif qatori uni qabul qilgan hisobga birlashtirilganda
  (`User::mergeInviteInto`). Bir qatordan chiqib boshqasiga kiradi — platforma bo'yicha 0, shuning uchun `movement` ga
  kirmaydi, alohida ko'rsatiladi.

Payload qiymatlari tekshiriladi, hech biri hisobotni yiqitmaydi (500 emas): summa faqat oddiy o'nlik son
(`^-?[0-9]+(\.[0-9]+)?$`; `''`, `NaN`, `abc`, eksponenta — yo'q), vaqt faqat aniq offset yoki `Z` bilan ISO 8601
(`2026-11-01T00:05:00+05:00`; offsetsiz vaqt, epoch soni, 30-fevral — o'qilmaydi: qaysi zonada yozilgani noma'lum).
O'qib bo'lmagan summa sanalmaydi, o'qib bo'lmagan vaqt o'rniga `created_at` olinadi; har bir rad etilgan qiymat
`unrecorded.invalid_payload_values` da sanaladi (ekranda farq yonida).

Boshqa manba yo'q: `app/` da `users.balance` ni faqat shu yo'llar o'zgartiradi, admin balansni tahrirlamaydi. Balans
`users` qatori bilan ham yo'qolmaydi: akkaunt birlashtirish faqat balans 0 va taklif qilingan do'st yo'q bo'lsa;
keshbegi bor qator (balans 0 emas yoki kimdir uni `referred_by` deb ko'rsatgan — taklif qiluvchi har qanday foydalanuvchi,
xodim ham; qabul qilinmagan taklif qatori (`temp_…`) endi taklif qiluvchi bo'lmaydi, lekin eski ma'lumotda bo'lishi
mumkin, `User::holdsKeshbek`) o'chirilmaydi: ega xodimni
o'chirsa, u ovqatxonadan chiqariladi (`DELETE /owner/employees/{id}`, boshqa tarix bilan bir xil javob;
`User::retireFromStore`: PIN va barcha sessiyalar bekor qilinadi, balans qoladi). Birlashtirilgan taklif qatori
(`User::mergeInviteInto`, egasining A qarori) avval balansini (qarzini ham) `keshbek_transfers` yozuvi bilan uni qabul
qilgan hisobga o'tkazadi, uni taklif qiluvchi deb ko'rsatgan do'stlar endi shu hisobni ko'rsatadi (do'stning o'zi shu
hisob bo'lsa yoki hisobni o'zi taklif qilgan bo'lsa — hech kimni: o'zini o'zi taklif qilish ham, ikki kishilik aylana
ham yo'q). Hisobni shu qatorning o'zi taklif qilgan va hisobning o'z buyurtmasi unga bonus bergan bo'lsa, bu bonus avval
odatdagi qaytarib olish bilan qaytariladi (`clawed_back`). Shundan keyin qator o'chiriladi, tarixi (o'z buyurtmasi va
h.k., `User::hasHistory`) bo'lsa — nofaol qilinadi.
Mijoz kartasida (`keshbek.entries`) bu `kind: transfer`, «Taklif hisobidan ko'chirildi»; ko'chgan do'stlarning
o'tkazmadan oldingi bonuslari taklif qatoriga tushgan va o'tkazma ichida, shuning uchun alohida ko'rsatilmaydi.

Butun hisobot bitta bazaviy suratdan o'qiladi (`REPEATABLE READ READ ONLY` tranzaksiya): o'qish paytida boshqa ulanishda
yozilgan o'zgarish (bonus va uning +5 000 i) hisobotga yo butunlay kiradi, yo butunlay kirmaydi — soxta farq bo'lmaydi.

`reconciliation {opening, movement, closing, after_period, expected_now, live, difference}`: `opening` — oydan oldingi
barcha harakatlar (0 dan), `movement` = `issued` − `clawed_back` + `legacy_store_paid` − `spent` + `returned`,
`closing` = `opening` + `movement` (oy oxiridagi jami, harakatlardan), `expected_now` = `closing` + `after_period` (oydan
keyingi harakatlar), `live` = hozirgi `SUM(users.balance)`, `difference` = `live` − `expected_now` — har bir balans
o'zgarishi yozilgan bo'lsa 0; 0 bo'lmasa — yozuvsiz o'zgarish bor (bazada qo'lda tahrir yoki keshbek to'lovi yozuvi yo'q
eski keshbek buyurtmasi: uning yechilishi yozilmagan, shuning uchun buyurtma turganda farq −summa; bekor qilinsa yoki
qaytarilsa, `OrderStatusService::refundKeshbek` to'liq summani qaytaradi va yo'q to'lov yozuvini yaratadi (yuqorida, B
qarori) — yechish o'tgan oyga tushsa, o'sha oyning `spent` i ham ortadi —, farq 0 ga qaytadi;
`unrecorded.keshbek_orders_without_payment` — keshbek to'lovi yozuvi hali yo'q buyurtmalar soni: turganlari farqni
tushuntiradi, qaytarilgani yozuv olib sanalmay qoladi; bu o'zgarishdan oldin qaytarilganlari (hech narsa yozilmagan,
farqi 0) sanalishda qoladi). `outstanding {positive, negative, net, holders,
debtors}` — **hozirgi** holat (`as_of`), oy oxiri emas: musbat balanslar — RIZQIM majburiyati, manfiy — bonus qaytarib
olingandan keyingi qarzlar. `.../export` — xuddi shu `.xlsx` ("Keshbek" varag'i, `rizqim-keshbek-YYYY-MM.xlsx`).

#### T4, 18-qadam: `paid_to_stores`, `reversed` va kunlik qator (agent B6)

`GET /admin/finance/reports/keshbek` javobiga `paid_to_stores {count, amount}` va `reversed {count, amount}`
qo'shildi (ikkalasi ham ma'lumot uchun: mijoz balansini o'zgartirmaydi, `reconciliation` ga kirmaydi; oyning boshqa
raqamlari o'zgarmagan).

- `paid_to_stores` — **"Restoranlarga to'langan"**: keshbek bilan to'langan buyurtmalar uchun RIZQIM oyda restoranlarga
  haqiqiy pul bilan yozgan summa. Manba — `LedgerService::hasSettlement` qaraydigan yozuvlar: keshbek buyurtmalarining
  hamyon `settlement` qatorlari va buyurtmaga bog'langan qarz `topup` qatorlari (netting qarzni yopgani; ledgerda manfiy,
  bu yerda musbat), ledger qatorining `created_at` i bo'yicha; `count` — buyurtmalar soni.
  - **Keshbek buyurtmasi** — `orders.payment_method = 'keshbek'` (buyurtmaning o'z ustuni), keshbek to'lovi yozuvi
    (`payments.provider = 'keshbek'`) borligi **emas**. Shuning uchun to'lov yozuvi yo'q eski keshbek buyurtmalari
    (`unrecorded.keshbek_orders_without_payment`) ham **boshidan** sanaladi. (Avval to'lov yozuvi orqali o'qilardi:
    eski buyurtma qaytarilganda yozuv paydo bo'lib, uning hisob-kitobi allaqachon yopilgan oyning raqamiga keyin qo'shilib
    qolardi. Endi yopilgan oyning `paid_to_stores` i keyin o'zgarmaydi.)
  - **Yalpi**: shu yetkazib berishda ushlangan **komissiya ayirilmagan**, keyingi **qaytarishlar ham ayirilmagan**
    (ular — `reversed`). Tarkibi — **hamyon + qarzni yopish**: hamyonga yozilgan summa va restoran qarzini yopgan qism
    birga; bu restoran kartasiga o'tkazilgan pul emas. Ekrandagi izoh shuni aytsin ("yalpi: komissiya va qaytarishlar
    ayirilmagan; hamyon + qarzni yopish").
- `reversed` — **"Shundan qaytarib olingan"**: keshbek buyurtmalari qaytarilganda restoranlardan oyda qaytarib olingan
  summa — o'sha buyurtmalarning `refund` qatorlarining hisob-kitob tomoni (`LedgerService::reverseDelivery`): hamyondan
  qaytarib olingan (hamyon `refund`, manfiy) va qarzga qaytarilgan (qarz `refund`, musbat: qarz yopilishi bekor
  qilingani, hamyon yetmagan qism). Shu buyurtmalarning komissiyani qaytaruvchi `refund` qatorlari (hamyon musbat, qarz
  manfiy) kirmaydi — `paid_to_stores` da komissiya ayirilmagani kabi. To'liq qaytarilgan buyurtmada `reversed` =
  o'sha buyurtmaning `paid_to_stores` i. `refund` qatorining `created_at` i bo'yicha; `count` — buyurtmalar soni.
  **Ayirib ko'rsatilmaydi**: oktyabrda to'langan, noyabrda qaytarilgan buyurtma oktyabrning `paid_to_stores` ida va
  noyabrning `reversed` ida turadi — bir oyning ikki raqami ayirmasi "shu oy buyurtmalarining sofi" emas.

Excel'da ikkala qator "Keshbek" varag'ida ("Restoranlarga to'langan (keshbek buyurtmalari, yalpi; harakatga
kirmaydi)" va "Shundan qaytarib olingan (qaytarilgan buyurtmalar)"), oyning kunlari esa ikkinchi varaq — "Kunlik"
(ko'pi 31 qator); jurnal yozuvida `days` (yozilgan kunlar soni).

`GET /admin/finance/reports/keshbek/daily?from=YYYY-MM-DD&to=YYYY-MM-DD` (`finance.view`; Toshkent kunlari, ko'pi 366
kun; berilmasa — oxirgi 30 yopilgan kun; ikkala sana ham aniq `YYYY-MM-DD`, `2020-01-01` dan `2100-12-31` gacha; 422 —
noto'g'ri davr yoki shu chegaradan tashqaridagi sana) — `App\Services\Finance\Reports\KeshbekDailySeries`,
`keshbek_daily_snapshots` jadvalidan (so'rov ledgerni o'qimaydi):

```
{ period: {from, to, days, timezone, basis: "created_at"}, backfilled_from: string|null, computed_at: string|null,
  days: [{date, liability, holders: int|null, issued, clawed_back, legacy_store_paid, redeemed, returned,
          unexplained: string|null, backfilled: bool}] }
```

- `days` — davrdagi **saqlangan** kunlar, eskisidan yangisiga (qatori yo'q kun ro'yxatda bo'lmaydi; eng yangi kun —
  kecha: surat 00:07 da olinadi, 06:07 da ish yana bir marta ishlaydi).
- `liability` — kun oxiridagi `SUM(users.balance)`: **hamma** balans, bonus qaytarib olingandan keyingi manfiy
  balanslar ham (oylik hisobotning `reconciliation.live` / `closing` i bilan bir xil o'lcham; faqat musbat qism bilan
  kunlik tekshiruv yopilmaydi). **Ekrandagi nomi — "Balanslar jami"** ("majburiyat" emas: sof majburiyat — faqat
  musbat balanslar, u oylik hisobotning `outstanding.positive` i; bu ustunda qarzlar ayirilgan jami turadi).
- `holders` — balansi musbat mijozlar soni, surat olingan paytda. `null` — son noma'lum: hisoblab chiqilgan kunda
  (o'tgan kunda kimda qancha bo'lgani yozilmagan) va **kun tugaganidan 1 soatdan keyin o'lchangan** kunda (tungi ish
  yiqilib, kunni 06:07 dagi ish yoki qo'lda backfill o'lchaganda: `liability` baribir aniq — jonli yig'indidan yarim
  tundan keyingi harakatlar ayiriladi —, lekin ertalabki mijozlar soni o'sha kunniki emas). Ekranda `null` — "—".
- Harakatlar — oylik hisobotning o'z qatorlari va SQL'i, Toshkent kuni bo'yicha guruhlangan; `redeemed` — oylik
  hisobotdagi `spent`. Shuning uchun **oyning saqlangan kunlari yig'indisi = o'sha oyning hisoboti** (oxirgi tungi
  ishga tushish holatiga, `computed_at`; test: `KeshbekDailySeriesTest`). Har tungi ishga tushish saqlangan **hamma**
  kunlarning harakatlarini ledgerdan qayta o'qiydi: orqaga sanalgan harakat (B qarori: eski buyurtma qaytarilganda
  yozilgan to'lov buyurtma berilgan kunga `spent` bo'lib tushadi) o'z kuniga ham tushadi. Hisoblar orasidagi
  o'tkazma (`transferred`) harakat emas — ustuni yo'q.
- `unexplained` = `liability` − (oldingi kun `liability` + `issued` − `clawed_back` + `legacy_store_paid` − `redeemed`
  + `returned`): har bir balans o'zgarishi yozilgan bo'lsa `0.00` (ekranda 0 bo'lmasa qizil); oldingi kunning qatori
  bo'lmasa `null`.
- `backfilled: false` — **o'lchangan** kun: kecha uchun birinchi ishga tushishda jonli balanslar yig'indisidan kun
  tugaganidan keyingi harakatlar ayirib olinadi (bitta `REPEATABLE READ READ ONLY` surat ichida); keyin hech qachon qayta
  yozilmaydi. `backfilled: true` — **hisoblab chiqilgan** kun (backfill yoki ish o'tkazib yuborgan tun): keyingi
  kundan orqaga, `liability(d) = liability(d+1) − (d+1) kun harakati`. Bunday kunda `unexplained` yozuvsiz o'zgarishni
  ko'rsata olmaydi (hisoblab chiqilgan kundan keyingi kun doim 0).
- `backfilled_from` — hisoblab chiqilgan kunlardan keyingi birinchi o'lchangan kun (tekshiruv shu kundan ma'noli);
  `null` — hisoblab chiqilgan kun yo'q yoki ulardan keyin o'lchangan kun hali yo'q.
- **Yozuvsiz o'zgarishning sanasi aniq emas.** `unexplained` o'zgarish **qilingan** kunni emas, **o'lchangan** kunni
  ko'rsatadi: yarim tundan keyin, lekin tungi ish ishlashidan oldin (00:00–00:07; ish kech ishlasa — o'sha vaqtgacha)
  qo'lda o'zgartirilgan balans endigina yopilgan kunga tushadi; o'lchangan kundan keyin hisoblab chiqilgan kunlar
  kelsa — ularning birinchisiga; birinchi o'lchangan kundan oldingi o'zgarish hech qayerda ko'rinmaydi. Farq chiqqan
  kunni "shu kun yoki uning atrofi" deb o'qing va oylik `reconciliation.difference` bilan solishtiring.
- Qator boshlanishi: platformaning birinchi kunidan (birinchi foydalanuvchi yoki buyurtma yaratilgan kun) oldin qator
  bo'lmaydi — to'lov `payload` idagi noto'g'ri (masalan 1900-yilgi) sana bilan yozilgan harakat hech bir kunga
  tushmaydi (oylik hisobotda o'z oyida turaveradi).
- Summalar — o'nlik satr. Shaxsiy ma'lumot yo'q (yig'indi va sonlar). Kalit yo'q (`ANALYTICS_*` ga bog'liq emas).

### "Diqqat talab qiladi" manbalari

| `kind` | Nima | Ruxsat | `href` |
|---|---|---|---|
| `payout_second_approval` | birinchi tasdig'i bor, ikkinchisini kutayotgan payoutlar | `payouts.approve` | `/finance?tab=payouts&payout={id}` |
| `adjustment_second_approval` | tasdiq kutayotgan qo'lda tuzatishlar | `finance.manage` | `/finance?tab=adjustments&adjustment={id}` |

Bugun'ning `payout_pending` manbasi endi faqat hali tasdiqlanmaganlarni sanaydi.

### Boshqaruv markazi proksisi: fayllar

`platform/admin` proksisi (`lib/server/proxy.ts`) JSON'dan tashqari faqat ikki narsani o'tkazadi: `POST
/admin/finance/adjustments` ga multipart (11 MB gacha, boshqa yo'lga 415) va `GET .../reports/monthly/export`,
`.../reports/keshbek/export`, `.../adjustments/{id}/document` javobidagi fayl (faqat xlsx, pdf, jpeg, png, webp turlari; boshqa javob JSON bo'lmasa —
`bad_gateway`).

Proksi yozuvlarda (POST/PUT/PATCH/DELETE) tanani **o'qishdan oldin** tekshiradi: sessiya cookie'si bo'lmasa — 401
`unauthenticated` (faqat kirish bosqichlari cookie'siz: `auth/login`, `auth/invite/accept`, `auth/2fa/setup|verify|confirm`);
e'lon qilingan `Content-Length` limitdan oshsa — 413; tana oqim bilan o'qiladi va limitga yetganda to'xtatiladi
(`Content-Length` yo'q yoki yolg'on bo'lsa ham): JSON 256 KB, multipart 11 MB.

### Migratsiyalar va testlar

`2026_11_05_100100` (`payout_requests`: `first_approved_by/at/note`, `netted_amount`, `transferred_amount`, `netting`),
`100200` (`store_transactions.subscription_invoice_id`, `payout_request_id`; `store_wallet_transactions.payout_request_id`),
`100300` (`order_ledger_reversals`), `100400` (`finance_adjustments`), `100500` (ledger'larda `(order_id, type)` indekslari,
CONCURRENTLY), `100600` (`subscription_invoices.void_requested_by/at`, `void_request_reason` — ikki kishilik bekor qilish). Testlar: `tests/Feature/AdminFinance/*` (netting, payoutlar, qisman qaytarish, tuzatishlar, ro'yxatlar,
hisobot, hisob-fakturani bekor qilish).

## Mijozlar va yordam (P4-31)

Boshqaruv markazining **Mijozlar va yordam** bo'limi: foydalanuvchilar (mijozlar, kuryerlar, ovqatxona xodimlari) va
foydalanuvchi kartasi, bloklash va sessiyalarni yopish, shikoyatlar qutisi va tayyor javoblar, shubhali holatlar. Kod:
`routes/api_admin_customers.php`, `App\Http\Controllers\Api\V1\Admin\AdminCustomer*`, `AdminComplaintController`,
`AdminSupport*`, `App\Services\Admin\Customers`, `App\Providers\AdminCustomersServiceProvider`, sozlamalar
`config/support.php`. **RIZQIM jamoasi a'zolari bu yerda yo'q**: ro'yxatga kirmaydi, kartasi 404, amal 403
`platform_account` (ularni Tizim → Jamoa boshqaradi). Eski paneldagi "Foydalanuvchilar" va "E'tirozlar" shu yerga ko'chdi.

### Ruxsatlar

| Endpoint | Ruxsat | Step-up | `reason` |
|---|---|---|---|
| `GET /admin/users`, `GET /admin/users/{id}` | `users.view` | — | — |
| `POST /admin/users/{id}/block`, `/unblock`, `/close-sessions` | `support.manage` | ha | ha |
| `POST /admin/users/{id}/forget-analytics` (Idempotency-Key bilan) | `support.manage` | ha | ha |
| `GET /admin/complaints`, `/complaints/{uuid}`, `/support/canned-replies`, `/support/suspicious` | `support.view` | — | — |
| `PATCH /admin/complaints/{uuid}`, `POST .../reply`, `POST .../resolve`; `POST/PATCH/DELETE /admin/support/canned-replies` | `support.manage` | — | — |

Standart rollarda: **Yordam** — hammasi; **Faqat ko'rish** — o'qiydi, o'zgartira olmaydi; Moliya, Savdo, Operator — yo'q.
Har bir yozish jurnalga yoziladi (amal nomi — route nomi): `admin.users.blocked`, `admin.users.unblocked`,
`admin.users.sessions_closed` (yopilgan tokenlar soni bilan), `admin.users.analytics_forgotten` (o'chirilgan statistika
yozuvlari soni `analytics_events_deleted` va sabab bilan), `admin.support.complaint_updated`,
`admin.support.complaint_replied` (matn bilan), `admin.support.complaint_resolved`,
`admin.support.canned_reply_created|updated|deleted`. Telefonlar `AdminPii` orqali: `pii.view` siz niqoblangan
(`+998 90 *** ** 67`), `pii.view` bilan to'liq va har bir ko'rsatish `admin.pii.revealed` bo'lib yoziladi.

### Foydalanuvchilar

`GET /admin/users?role=&status=active|blocked&store_id=&q=&cursor=&per_page=` → `{data, next_cursor, per_page, roles}`,
yangilari birinchi, kursor bilan. `role`: `customer`, `courier`, `staff` (kuryerdan boshqa barcha ovqatxona rollari),
`owner`, `manager`, `cashier`, `waiter`, `cook`. `q` — ismning bir qismi yoki telefon: **`pii.view` siz faqat to'liq raqam**
(`+998901234567`, `90 123 45 67`...) topiladi — niqoblangan raqamni raqamma-raqam o'qib bo'lmasin (umumiy qidiruvdagi
qoida); `pii.view` bilan istalgan 4+ raqam. Qator: `id`, `name`, `role`, `role_label`, `phone`, `telegram_linked`,
`store`, `branch`, `orders_count`, `blocked`, `blocked_at`, `created_at`.

`GET /admin/users/{id}` — karta:

- `profile` (telefon, SMS bilan tasdiqlanganmi, Telegram, kuryer turi, kim taklif qilgan, nechta odamni taklif qilgan,
  egasining 3-qarori: `referral_bonus` — taklif bilan kelgan mijozda `{status: granted|pending, reason, label, order:
  {uuid, short_code}|null, unverified_deliveries}`, boshqalarda `null`. `pending` sabablari (`reason`):
  `no_qualifying_order` (platforma to'lovini tasdiqlagan, 50 000 dan kam bo'lmagan yetkazilgan buyurtma hali yo'q; naqd,
  keshbek va ovqatxonaning o'z Click/Payme/Uzum/Paynet hisobiga to'langanlar hisobga olinmaydi — `unverified_deliveries`
  shunday yetkazilganlar soni), `below_minimum`, `commission_below_bonus` (buyurtma komissiyasi bonusdan kam; komissiya yetkazish haqisiz
  hisoblanadi, ya'ni 10% da taomning o'zi 50 000 dan kam),
  `referrer_cap` (taklif qiluvchining oylik chegarasi — 10 ta — to'lgan), `taken_back` (bonus hammasi yoki taomning hammasi qaytarilganda qaytarib
  olingan, keyingi mos buyurtmada beriladi), `booking_pending` (hisob-kitobi qayta urinishda), `not_granted`; `label` —
  kartadagi o'zbekcha izoh. `referral_month` — kimnidir taklif qilgan foydalanuvchida `{count, cap, label: "Bu oy: N/10"}`
  (shu Toshkent oyidagi sof bonuslar), boshqalarda `null`),
  `block` (`blocked`, `at`, `reason`, `by`);
- `stats`: buyurtmalar soni, yetkazilgan, bekor qilingan, yetkazilganlar summasi, o'rtacha chek, oxirgi buyurtma, toifa
  (`segment`: 10+ buyurtma — doimiy mijoz (VIP), 2+ — qaytgan, 1 — yangi, 0 — buyurtma bermagan; eski paneldagi
  "Mood");
- `orders` (oxirgi 20, `href: /orders/{uuid}`) va `refunds` (uning buyurtmalariga pul qaytarish so'rovlari) —
  `orders.view` bo'lmasa `null`;
- `keshbek`: `balance` (users.balance — asosiy qiymat) va `entries`. Keshbek uchun alohida ledger jadvali yo'q, harakatlar
  yozilgan joyidan tiklanadi: keshbek bilan to'lov (minus), qisman qaytarishlar va bekor qilishda qaytgani (plus), do'st
  taklifi bonusi 5 000 (plus; egasining 3-qaroridan beri faqat do'stning mos — platforma tasdiqlagan to'lov, kamida
  50 000, komissiyasi bonusdan kam emas — yetkazilgan buyurtmasi uchun, oyiga 10 tagacha, va uni RIZQIM to'laydi —
  `referral_bonus` yozuvi; eski, ovqatxona to'lagan `commission` + izohli yozuvlar ham o'qiladi), buyurtma to'liq
  qaytarilganda qaytarib olingani (minus, «… qaytarib olindi»). `balance` manfiy bo'lishi mumkin (bonusni ishlatgandan
  keyin qaytarib olinsa: qarz, keyingi bonusdan yopiladi);
- `complaints` (oxirgi 20) — `support.view` bo'lmasa `null`;
- `sessions`: faol tokenlar (Mini App / Telegram, ilova, kassa PIN sessiyasi; admin sessiyasi hech qachon), ilova
  sessiyalari (refresh), oxirgi foydalanish, shaxsiy qurilmalari;
- `membership` — xodim hisobining ovqatxonasi, filiali, roli, SMS bilan kirish (sms / ega kiritgan), kassa PIN (mijozda
  `null`); `linked_accounts` — shu telefon yoki shu Telegramdagi boshqa hisoblar (bir odam mijoz va xodim, yoki ikki
  ovqatxonada);
- `analytics: {events}` — hisobning saqlangan Mini App statistika yozuvlari soni (`analytics_events`, maxfiylik so'rovi
  uchun; bitta indeks o'qishi);
- `audit` — shu hisob haqidagi jurnal yozuvlari (`audit.view` bo'lmasa `null`), `actions` (`block`, `unblock`,
  `close_sessions`, `forget_analytics`), `links.audit`.

### Bloklash va sessiyalarni yopish (`support.manage`, step-up, `reason`)

- `POST .../block` — `users.blocked_at`, `blocked_by`, `blocked_reason` yoziladi va **barcha sessiyalar darhol yopiladi**.
  Bloklangan hisob hech qayerga kira olmaydi: Telegram (Mini App, bot), SMS kod, refresh — hammasi 403
  `account_blocked` ("Hisobingiz bloklangan..."); oldin berilgan token ham ishlamaydi (Sanctum tekshiruvi), shuning uchun
  buyurtma bera olmaydi. Bloklangan xodim Telegram'dagi buyurtma tugmalari bilan ham ishlay olmaydi, eski `/admin`
  paneliga ham kirmaydi. **Ovqatxona egasi bloklansa, ovqatxona ishlashda davom etadi** — to'xtatish Ovqatxonalar
  bo'limida. 409 `already_blocked`.
- Bloklangan ega, menejer yoki xodim (review W3):
  - **kassada**: PIN'i hech narsa qilmaydi — kirish (`staff-session`) ham, menejer tasdig'i (`POST /pos/approvals`)
    ham noto'g'ri PIN kabi 422 `pin_invalid` (terminal bloklangan odamni noma'lum odamdan ajrata olmaydi), terminaldagi
    xodimlar ro'yxatida (`GET /terminal/staff`) yo'q. Bloklashda uning PIN sessiyalari yopiladi va bergan, hali
    ishlatilmagan tasdiqlari (60 soniyalik) muddati tugagan bo'ladi (`approval_expired`);
  - **Telegram botida**: ovqatxona chatini bog'lay olmaydi (`/start store_<uuid>` → `store_link_forbidden`), bloklangan
    xodim yozuvining taklifi ishlamaydi, shu ovqatxonada bloklangan odam yangi taklif bilan yangi hisob yoki yangi rol
    ololmaydi (bot: `employee_link_blocked`, Mini App: 403 `account_blocked`; taklif kim uchun bo'lsa o'shanga qoladi);
  - **bildirishnomalar**: hech qanday kanal orqali hech narsa olmaydi (`NotificationRouter`: buyurtma kartasi — mijoz
    ismi, telefoni, manzili —, "yo'lda" kartasi, kuryer topshiriqlari, kechikish ogohlantirishi, kassa ogohlantirishlari,
    push). Bloklangan kuryerga biriktirilgan buyurtmaning "yo'lda" kartasi menejerlarga (ular bo'lmasa egalarga) boradi.
    Ovqatxonaning Telegram chati (`telegram_admin_chat_id`) odamniki emas, ovqatxonaniki: ega bloklangan bo'lsa ham
    karta chatga boradi.
- `POST .../unblock` — blok olib tashlanadi, odam qaytadan kira oladi. 409 `not_blocked`.
- `POST .../close-sessions` — Mini App va ilova tokenlari, refresh tokenlar, terminaldagi PIN sessiyalari o'chiriladi,
  qurilmalarga push ketmaydi. Kassaning o'z ulanishi (terminal tokeni) saqlanadi, admin sessiyalariga tegilmaydi;
  `sanctum:prune-expired` ishlatilmaydi. Odam qaytadan kira oladi (bloklanmagan bo'lsa).
- Javob — yangilangan karta.

### Statistikani o'chirish (maxfiylik so'rovi; `support.manage`, step-up, `reason`, Idempotency-Key)

`POST /admin/users/{id}/forget-analytics` `{reason}` — hisobning **barcha** Mini App statistika yozuvlarini
(`analytics_events`, har oy bo'lagi va DEFAULT) o'chiradi: `App\Domain\Analytics\AnalyticsErasure::forget`, ota jadvalga
bitta `DELETE ... WHERE user_id = ?` (oy bo'yicha qisqartirilmaydi, har bo'lak `analytics_events_user_id_index` bilan
o'qiladi). Boshqa hech narsaga tegmaydi: buyurtmalar, to'lovlar, jurnal va shaxssiz kunlik raqamlar qoladi; ETag
o'zgarmaydi. `analytics_events` da RLS yo'q (ovqatxona jadvali emas). Hodisalar hech qachon anonim emas (faqat token
egasiniki yoziladi), shuning uchun bu odamning hamma yozuvi. Javob — karta (`analytics.events: 0`), `message`:
"Statistika yozuvlari o'chirildi: N ta.". Jurnal: `admin.users.analytics_forgotten` (a'zo, hisob, `analytics_events_deleted`,
`reason`). `Idempotency-Key` bilan takror so'rov birinchi javobni qaytaradi va jurnalga qayta yozilmaydi; yangi kalit
bilan qayta yuborilsa 0 ta o'chiriladi va bu ham yoziladi. RIZQIM jamoasi hisobi: 403 `platform_account`; yo'q
hisob: 404. Statistika yig'ishni o'chirmaydi (keyingi hodisalar yana yoziladi). Zaxiralar haqida: OPERATIONS.md
32-bo'lim. Operator uchun xuddi shu: `php artisan analytics:forget-user {user} [--reason=]`.

### Shikoyatlar qutisi

Shikoyatning ikki tomoni bor: **mijoz ↔ ovqatxona** (`complaints.status`: `pending` → ovqatxona javob berdi
`owner_replied` → mijoz RIZQIMga yubordi `in_review` → `closed`; Mini App va hamkor paneli shuni ishlatadi) va **RIZQIM
yordam xizmati** (`support_status`): `new` (Yangi) → `in_progress` (Ko'rib chiqilmoqda) → `answered` (Javob berildi) →
`resolved` (Hal qilindi), mas'ul xodim (`assigned_to`).

- `GET /admin/complaints?status=open|new|in_progress|answered|resolved|all&assigned=me|none|<id>&type=&waiting=1&q=&cursor=`
  → `{data, next_cursor, counts, waiting_hours, assignees, types, statuses}`. `open` (standart) — yangi va ko'rib
  chiqilayotganlar, eng eskisi birinchi; boshqalari yangilari birinchi. `q` — buyurtma kodi yoki matndagi so'z.
- **Kutayotgan** (`waiting`): yordam tomonida ochiq, ovqatxona javob bermagan (yoki mijoz baribir RIZQIMga yuborgan) va
  `support.complaint_waiting_hours` (standart 4, `SUPPORT_COMPLAINT_WAITING_HOURS`) soatdan eski. Restoran javob bergan
  va mijoz yubormagan shikoyat kutayotganlarga kirmaydi.
- `GET /admin/complaints/{uuid}` — qator + to'liq matn, `customer` (telefon `AdminPii` orqali, `telegram_linked`,
  `href: /users/{id}`), `order`, `store_reply` (ovqatxona javobi), `replies` (RIZQIM javoblari), `resolution`, `history`
  (jurnaldan), `actions` (`reply`, `resolve`, `reopen`).
- `PATCH .../{uuid} {support_status?, assigned_to?}` — holat (`resolved` emas: 422 `use_resolve`) va mas'ul (`support.view`
  li faol jamoa a'zosi yoki `null`; 422 `assignee_invalid`). Mas'ulsiz `in_progress` ga o'tkazgan xodimga biriktiriladi;
  hal qilinganini qaytarish — qayta ochish (ovqatxona tomoni `in_review` ga qaytadi).
- Restoran javobi (`POST /complaints/{id}/reply`, `orders.manage`) faqat `pending` (birinchi javob) yoki
  `owner_replied` (javobni tuzatish) holatida, qator qulfi ostida saqlanadi. Mijoz RIZQIMga yuborgan (`in_review`) yoki
  yopilgan shikoyatda javob o'zgartirilmaydi va holat orqaga qaytmaydi: 409, `data.reason = complaint_not_open`,
  `data.status` (audit S4). Do'kon ro'yxati (`GET /complaints`) ega/menejer uchun `orders.view` talab qiladi (audit S5).
- **Kim nimani eshitadi** (`App\Services\Notifications\ComplaintNotices`). Yangi shikoyat: ovqatxonaning buyurtmalar chati va
  `orders.view` huquqi bor menejerlari (menejer yetib bo'lmasa — ega): Telegram, hamkor ilovasining push'i va xabarlar
  ro'yxati (`staff_new_order` sozlamasi bo'yicha). Restoran javobi, RIZQIM javobi va hal qilinishi: mijozga Telegram yoki
  push (`order_updates` sozlamasi) va xabarlar ro'yxatida qator (`complaint_reply`, `admin_complaint_reply`,
  `complaint_resolved`). O'zi bosgan narsa (yuborish, RIZQIMga o'tkazish) haqida hech kimga xabar kelmaydi. Xabar
  yetmasa ham shikoyat va javob saqlanadi.
- `GET /complaints?status=pending` — faqat shu holatdagilar (hamkor panelining belgisi shuni sanaydi).
- Mijoz ovqatxona javobidan keyin shikoyatni RIZQIMga yuborsa (`POST /complaints/{id}/escalate`, `in_review`) va yordam
  tomonida u `answered` yoki `resolved` bo'lsa, u yana ochiladi: mas'ul bo'lsa `in_progress`, bo'lmasa `new`
  (`support_status_changed_at` yangilanadi, `resolved_at` tozalanadi). Allaqachon ochiq bo'lsa, o'zgarmaydi.
- Yordam tomoni (`support_status`, `support_status_changed_at`, `answered_at`, `resolved_at`, `assigned_to`) mijoz va
  ovqatxonaning shikoyat API'larida (`GET /complaints`, `POST /complaints`, `.../reply`, `.../escalate`) ko'rinmaydi.
- `POST .../reply {text, canned_reply_id?}` — 1–1000 belgi oddiy matn mijozning Telegramiga RIZQIM boti orqali, navbat
  bilan (buyurtma aralashuvlaridagi yo'l): "📣 RIZQIM yordami / Shikoyatingiz bo'yicha (buyurtma #KOD): ...".
  Ilovasi bor mijozga push ham boradi. Javob saqlanadi (`complaint_replies`), holat `answered`; mijoz uni o'z ro'yxatida
  o'qiydi (`GET /complaints` → `replies[]`: `id`, `body`, `created_at`; kim yozgani ko'rsatilmaydi, ovqatxonaga umuman
  berilmaydi). Telegrami yo'q mijozga ham javob beriladi: `channel` `app`, push va ilovadagi ro'yxat. Telegrami bor
  mijozda bot sozlanmagan bo'lsa — 503 `telegram_not_configured`, mijoz akkaunti o'chirilgan bo'lsa — 422
  `no_recipient` (ikkalasida hech narsa saqlanmaydi), hal qilingan — 409 `already_resolved`. Bir xodim
  daqiqasiga ko'pi bilan 20 ta javob yuboradi (`admin-complaint-reply`, `support.complaint_replies_per_minute`), keyin
  429.
- `POST .../resolve {note}` — 3–1000 belgi. `resolved`, ovqatxona tomoni `closed`, izoh `resolution_comment` ga
  (mijoz Mini App'dagi shikoyatlar ro'yxatida ko'radi), `resolved_by` — xodim (eski paneldagi "Hal qilish" bilan bir
  xil). 409 `already_resolved`.

### Tayyor javoblar

`GET /admin/support/canned-replies` → `[{id, title, body, sort_order, updated_by, updated_at}]`; `POST {title ≤ 120, body
≤ 1000, sort_order?}` (ko'pi bilan 200 ta, 422 `limit_reached`), `PATCH /{id}`, `DELETE /{id}`. Javob matnning o'z
nusxasini saqlaydi: tayyor javobni o'zgartirish yoki o'chirish yuborilgan javoblarga ta'sir qilmaydi.

### Shubhali holatlar (faqat ko'rish)

`GET /admin/support/suspicious` → `{generated_at, groups: [{kind, label, description, rows}]}`. Hech narsa avtomatik hal
qilinmaydi; har qator nima uchun shu yerda ekanini so'z bilan aytadi (`reason`) va foydalanuvchi kartasiga olib boradi
(`href`). Har signal — bitta indeksli vaqt oralig'i, ko'pi bilan 50 qator; chegaralar `config/support.php` da:

| `kind` | Qoida | Misol |
|---|---|---|
| `cancellations` | 7 kunda kamida 3 ta buyurtmasi mijoz tufayli bekor qilingan (o'zi bekor qilgan, uning so'rovi bilan, olib ketmagan) | "7 kunda 4 ta buyurtma bekor qilindi: 3 tasini o'zi bekor qildi, 1 tasini olib ketmadi." |
| `promo_sharing` | 30 kunda bitta promo-kod bir xil telefon raqami yoki bitta Telegram akkauntiga ega 2+ hisobdan ishlatilgan (`accounts` — hammasi) | "BIRINCHI kodi 30 kunda bir xil telefon raqamli 2 ta hisobdan 3 marta ishlatildi." |
| `refunds` | 30 kunda qaytarish so'rovlari (kutilayotgan va tasdiqlangan) jami o'rtacha so'rovdan kamida 3 baravar ko'p va 100 000 so'mdan ortiq | "30 kunda 2 ta qaytarish, jami 300 000 so'm — o'rtacha qaytarishdan (48 889 so'm) 6.1 baravar ko'p." |

Qurilma bo'yicha signal hozircha yo'q: ilova qurilmasi bitta hisobga bog'lanadi (`devices.uuid` noyob, push token oxirgi
kirgan hisobga o'tadi), shuning uchun "bir qurilmadan ko'p hisob"ni o'qib bo'lmaydi.

### "Diqqat talab qiladi" manbasi (`support.view`)

| `kind` | Nima | `severity` | `href` |
|---|---|---|---|
| `complaint_waiting` | kutayotgan shikoyatlar (yuqoridagi qoida), eng eskisi birinchi; mijoz RIZQIMga yuborgani `warning` | `warning` | `/customers?tab=complaints&complaint={uuid}` |

### Eski paneldan

Eski superadmin panelidagi **Foydalanuvchilar** (GlobalUsers): ro'yxat, rol filtri, qidiruv, ko'rish (profil, analitika,
oxirgi buyurtmalar) — shu yerda. O'chirish o'rniga **bloklash** (buyurtmalar, ledger va jurnal tarixi saqlanadi).
Yaratish va tahrirlash ko'chirilmadi: mijozlar o'zi ro'yxatdan o'tadi (Telegram, SMS), ovqatxona xodimlarini egasi hamkor
panelida qo'shadi va tahrirlaydi (rol, filial, telefon, PIN), ega ovqatxona yaratilganda paydo bo'ladi (Ovqatxonalar →
ulash jarayoni), jamoa a'zolari — Tizim → Jamoa. Xodimning Telegram taklif havolasi — hamkor panelidagi xodimlar ro'yxatida,
egasiniki — Ovqatxonalar kartasida (`telegram-link`). "SMS bilan kirishni yoqish" (eski xodim telefonini tasdiqlash) —
ega yoki menejer hamkor panelida qiladi (`StaffAccountService`), egasiniki ovqatxona yaratishda (`StoreProvisioner`);
jonli ovqatxonalar hali yo'q, eski ma'lumot ham yo'q. Kuryer turini (`fleet`) o'zgartirish — RIZQIM kuryerlari tarmog'i
bilan (keyingi bosqich). **E'tirozlar** (Complaints): ro'yxat, ko'rish, holat va hal qilish izohi — Shikoyatlar qutisida.

### Migratsiyalar va testlar

`2026_11_06_100100` (`users.blocked_at`, `blocked_reason`, `blocked_by`), `100200` (`complaints.support_status`,
`assigned_to`, `support_status_changed_at`, `answered_at`, `resolved_at`, indekslar; yopilganlar `resolved` bo'ladi),
`100300` (`support_canned_replies`), `100400` (`complaint_replies`). Testlar: `tests/Feature/AdminCustomers/*`.

## Marketing (P4-31)

Boshqaruv markazining **Marketing** bo'limi (`platform/admin`, `/marketing`): Mini App bosh sahifasidagi bannerlar va
aksiyalar, promo-kodlar (ishlatilish statistikasi bilan) va kategoriyalar tartibi. Eski superadmin panelidagi
«Aksiyalar», «Promo-kodlar» va «Kategoriyalar» o'rnini bosadi. Kod: `routes/api_admin_marketing.php`
(`/admin/marketing`, nomlar `admin.marketing.*`), `Admin/AdminMarketing*Controller`, `app/Services/Admin/Marketing/*`
(`PromoBanners`, `PromoCodes`, `MarketingCategories`). Pul — o'nlik satr (`"5000.00"`), vaqt — ISO 8601 (Asia/Tashkent,
bazada UTC). Har o'zgarish `reason` (3–500 belgi) talab qiladi va jurnalga yoziladi (amal = route nomi, obyekt, oldin/keyin,
sabab); **step-up faqat o'chirishda** (egasi qarori: marketing tuzatishlari pul ushlamaydi, qaytarib bo'ladi).

### Ruxsatlar

| Endpoint | Ruxsat | Step-up |
|---|---|---|
| `GET /admin/marketing/promos`, `/promos/preview`, `/promos/{id}/image`, `/promo-codes`, `/promo-codes/{id}`, `/categories`, `/categories/{id}/image`, `/lookup` | `marketing.view` | — |
| `POST /admin/marketing/promos`, `/promos/{id}`; `PUT /promos/order` | `marketing.manage` + `reason` | — |
| `POST /admin/marketing/promo-codes`; `PATCH /promo-codes/{id}`; `POST /promo-codes/{id}/activate`, `/deactivate` | `marketing.manage` + `reason` | — |
| `POST /admin/marketing/categories`, `/categories/{id}`; `PUT /categories/order` | `marketing.manage` + `reason` | — |
| `DELETE /admin/marketing/promos/{id}`, `/promo-codes/{id}`, `/categories/{id}` | `marketing.manage` + `reason` | **ha** (`admin.recent`) |

Standart rollarda `marketing.manage` faqat superadminda; «Faqat ko'rish» roli o'qiydi; boshqa rollarga superadmin Rollar
sahifasida beradi. Rasm yuklanadigan so'rovlar `multipart/form-data` (PHP multipart `PATCH`ni o'qimaydi, shuning uchun
o'zgartirish ham `POST`); mantiqiy qiymatlar `1`/`0`. Rasm: JPG, PNG yoki WebP, **4 MB gacha** (SVG yo'q).

### Bannerlar va aksiyalar (`promos`)

Banner — Mini App bosh sahifasi (`GET /catalog`, `store_id`siz) ro'yxatidagi qator: sarlavha, rasm, bosilganda ochiladigan
ovqatxona (`store_id`) yoki taom (`product_id`; ikkalasi berilsa taom shu ovqatxonaniki bo'lishi shart —
`product_store_mismatch`), tartib (`sort_order`), yoqilgan/o'chiq va **jadval** (`starts_at`, `ends_at`; ikkalasi ham bo'sh —
yoqilgan paytda doim ko'rinadi, mavjud bannerlar shunday ishlashda qoladi). Rasm eski panel kabi `public` diskning `promos/`
papkasiga tushadi (`Promo::image_url` shu yerdan quradi).

- `GET /admin/marketing/promos?status=&q=` — hamma banner `sort_order` bo'yicha (ko'pi bilan 200). `status` hozir
  hisoblanadi: `inactive` (o'chiq) → `scheduled` (`starts_at` oldinda) → `ended` (`ends_at` o'tgan) → `live`. Qatorda
  `image_url` (jamoat URL) va `image_preview` (admin yo'li, `GET`, shu sessiya bilan; veb-ilova rasmni shu orqali ko'rsatadi).
- `GET /admin/marketing/promos/preview` — Mini App **hozir** ko'rsatadigan bannerlar, tartibi bilan: `GET /catalog`
  bilan bir xil so'rov (`Promo::live()` va `toCatalogEntry()`), shuning uchun «Mini App'da ko'rinishi» ko'rgazmasi aniq.
- `POST /admin/marketing/promos` — `title` (2–255), `image` (majburiy), `store_id`, `product_id`, `is_active`,
  `starts_at`, `ends_at` (`ends_at` > `starts_at`, aks holda 422 `invalid_schedule`), `reason`. Oxiriga qo'shiladi. 201.
- `POST /admin/marketing/promos/{id}` — shu maydonlardan istalgani (`store_id`, `product_id`, jadval bo'sh yuborilsa
  tozalanadi; yangi `image` eskisini almashtiradi va eski fayl o'chadi). O'zgarmasa jurnalga yozilmaydi.
- `PUT /admin/marketing/promos/order` — `ids`: **hamma** banner, har biri bir marta, yangi tartibda; ro'yxat eskirgan
  bo'lsa (yangi banner qo'shilgan/o'chirilgan) 409 `order_stale` — hamkasbning tartibi bosib ketilmaydi.
- `DELETE /admin/marketing/promos/{id}` — step-up + `reason`; banner va rasmi o'chadi, jurnalda maydonlari qoladi.

### Promo-kodlar (`promo-codes`)

Qoidalar **buyurtma berishdagi bilan bir xil** (`PromoCodeService`, `CreateOrderAction`): kod bosh harfda, kesilgan
holda saqlanadi (harf, raqam, `-`, `_`; 3–50 belgi; katta-kichik farqsiz yagona); `percentage` — 0 dan katta va 100 gacha
(2 kasr), ixtiyoriy `max_discount_amount` (so'm) chegarasi; `fixed` — 0 dan katta **butun so'm** (buyurtma oqimi uni butun
so'mga yaxlitlaydi va chegarani e'tiborsiz qoldiradi, shuning uchun `fixed`da chegara saqlanmaydi). Minimal summa
(`min_order_amount`), umumiy va mijoz uchun limitlar (`usage_limit`, `per_user_limit`, bo'sh — cheklanmagan), muddat
(`expires_at`, yaratishda kelajakda bo'lishi shart) va ovqatxona (`store_id`, bo'sh — hamma) buyurtma paytida tekshiriladi.

- `GET /admin/marketing/promo-codes?q=&status=&store_id=&sort=&page=&per_page=` — sahifalab (30; ko'pi 100). `status`:
  `active`, `inactive` (o'chirilgan), `expired` (muddati o'tgan), `exhausted` (limit tugagan). `sort`: `newest`, `code`, `expiry`.
- Har qatorda `stats` — **limitga sanaladigan** buyurtmalar bo'yicha (bekor qilingan, rad etilgan va qaytarilgan emas;
  `PromoCode::RELEASED_ORDER_STATUSES`):

  | Maydon | Ma'nosi |
  |---|---|
  | `uses` | kodni ishlatgan buyurtmalar soni (limit shuni sanaydi) |
  | `unique_customers` | shu buyurtmalardagi turli mijozlar |
  | `discount_total` | berilgan chegirma yig'indisi (`orders.discount`) |
  | `gmv` | shu buyurtmalarning jami summasi (`orders.total_price`, chegirmadan keyin) |

  Statistika bir so'rovda, sahifadagi kodlar uchun, `(promo_code_id, user_id)` indeksi ustida hisoblanadi.

  T4, 18-qadam (agent B6; egasining 9-javobi) — kod **nima olib keldi** (`stats` ichida, eski maydonlar o'zgarmagan):

  | Maydon | Ma'nosi |
  |---|---|
  | `new_customers` | RIZQIM'dagi **birinchi yetkazilgan buyurtmasi** shu kod bilan berilgan mijozlar soni |
  | `returned_30d` | ulardan o'sha birinchi buyurtmadan keyin 30 kun ichida (30 kun to'lmasdan) **kodsiz** yana yetkazilgan buyurtma berganlar |

  Mijoz buyurtmasi — mijozlar hisobotidagidek (`StoreCustomerRollup::CHANNELS`): `telegram` va `mobile` kanali (kassa
  buyurtmasida `user_id` — kassir; kassa va agregator buyurtmalari sanalmaydi), hozir `delivered`, o'chirilmagan;
  birinchisi — istalgan restoranda `created_at` (keyin `id`) bo'yicha eng ertasi.

  **"Buyurtmalarning hozirgi holati bo'yicha"** — bu sonlar o'tmishning yozuvi emas, har safar buyurtmalardan qayta
  o'qiladi, shuning uchun **kamayishi ham mumkin**:
  - birinchi buyurtma qaytarilsa, bekor qilinsa yoki o'chirilsa — mijoz kodning `new_customers` idan chiqadi va uning
    **keyingi** yetkazilgan buyurtmasi "birinchi" bo'ladi: mijoz endi boshqa kod uchun "yangi" sanalishi (yoki hech
    qaysi kod uchun sanalmasligi) mumkin. Har lahzada bir mijoz ko'pi bitta kod uchun "yangi";
  - hali yo'ldagi birinchi buyurtma yetkazilmaguncha hech kimga sanalmaydi; oldin berilgan, lekin keyin yetkazilgan
    buyurtma "birinchi" o'rnini egallaydi;
  - `returned_30d` o'sha birinchi buyurtmadan o'lchanadi — u almashsa, bu son ham o'zgaradi;
  - `uses` / `unique_customers` bilan qo'shilmaydi: ular hamma kanaldagi turgan buyurtmalarni sanaydi (yetkazilmaganini
    ham), bu ikkisi — faqat mijoz o'zi bergan va yetkazilgan buyurtmalarni.

  Buyurtmalardan jonli hisoblanadi (`ANALYTICS_*` kalitlariga bog'liq emas), kod bo'yicha 120 soniya keshlanadi
  (`PromoCodes::EFFECT_TTL`; sahifadagi kodlar bitta kesh o'qishida). Hisoblash **mijoz bo'yicha**: kodning mijozlari
  `(promo_code_id, user_id)` indeksidan, har birining birinchi yetkazilgan buyurtmasi `(user_id, created_at, id)`
  indeksidan bitta qidiruv bilan (`LATERAL ... LIMIT 1`) — `orders` jadvali to'liq o'qilmaydi, narxi kodning mijozlari
  soniga bog'liq (600 000 buyurtmali bazada: 60 000 buyurtmali kod ≈ 0,2 s, 180 000 buyurtmali kod ≈ 0,4 s; kichik kod
  — millisekundlar). Bir vaqtda kelgan so'rovlar bitta hisobni kutadi (kesh qulfi, 5 s gacha), har biri o'zi
  hisoblamaydi. Faqat sonlar. Chegirmani restoran ko'taradi (RIZQIM xarajati emas).
- `GET /admin/marketing/promo-codes/{id}` — qator va `recent_orders` (oxirgi 10 buyurtma: `uuid`, `status`, `discount`, `total`).
- `POST /admin/marketing/promo-codes` — maydonlar yuqoridagidek (`code`, `type`, `value` majburiy), `reason`. 201.
  Qiymat turiga mos kelmasa 422 `invalid_value`.
- `PATCH /admin/marketing/promo-codes/{id}` — istalgan maydon. **Bu koddan bitta bo'lsa ham buyurtma berilgan bo'lsa**
  (`locked: true`; bekor qilingani ham sanaladi — hisobotlar va buyurtmalar eski chegirmaga tayanadi) `code`, `type`, `value`,
  `max_discount_amount` va `store_id` o'zgarmaydi: 422 `promo_code_used`, `data.fields` — qaysi maydonlar. **Yangi promo-kod
  yaratib, eskisini o'chirib qo'ying.** Limitlar, `min_order_amount`, `expires_at` va yoqish/o'chirish erkin; o'sha qiymatni
  qayta yuborish o'zgarish emas. Tekshiruv va saqlash promo-kod qatorini qulflab bajariladi (checkout ham shu qatorni
  qulflaydi), shuning uchun shu orada berilgan buyurtma ko'rinadi yoki tahrir tugashini kutadi (review C#5; o'chirish ham shunday).
- `POST /admin/marketing/promo-codes/{id}/activate`, `/deactivate` — yoqish/o'chirib qo'yish (buyurtma oqimi har buyurtmada
  tekshiradi, shuning uchun darhol ta'sir qiladi; berilgan buyurtmalar o'z chegirmasini saqlaydi).
- `DELETE /admin/marketing/promo-codes/{id}` — faqat hech bir buyurtmada **ishlatilmagan** kod (aks holda 409
  `promo_code_used`: o'chirib qo'ying). Eski paneldagi «o'chirish» ishlatilgan kodlarda buyurtmadagi havolani bo'shatardi;
  endi bunday kod faqat faolsizlantiriladi.

Jurnalda kod `promo` kaliti bilan yoziladi (umumiy tozalagich `code` kalitini maxfiy deb yashirar edi, promo-kod esa maxfiy emas).

### Kategoriyalar (`categories`)

Kategoriyalar butun marketplace uchun umumiy, **ikki daraja**: asosiy va uning ichki kategoriyalari (`parent_id` asosiy
kategoriya bo'lishi shart; ichki kategoriyasi borini boshqasining ichiga qo'yib bo'lmaydi — 422 `invalid_parent`). Ikonka —
kategoriyaning `image`i: `MenuImageService` orqali (menyu rasmlari diski, WebP, kichik rasmlarni navbatdagi vazifa yasaydi).
«Yashirish» — `is_active: false`: kategoriya katalogdan yo'qoladi, taomlari qoladi.

- `GET /admin/marketing/categories` — hamma kategoriya `sort_order` bo'yicha; `products_count`, `children_count`, `parent`.
- `POST /admin/marketing/categories` — `name` (2–255), `parent_id`, `image` (ixtiyoriy), `is_active`, `reason`; oxiriga
  qo'shiladi (slug nomdan). 201.
- `POST /admin/marketing/categories/{id}` — `name` (slug ham yangilanadi), `parent_id` (bo'sh — asosiy), `is_active`,
  `image`, `remove_image`, `reason`.
- `PUT /admin/marketing/categories/order` — `ids`: **hamma** kategoriya, har biri bir marta, yangi tartibda (bir
  so'rovda butun ro'yxat; bitta kategoriya modelidagi «qo'shnilarni siljitish» qoidasi ketma-ket ko'chirishga mos emas, shuning
  uchun tartib to'g'ridan-to'g'ri yoziladi). `updated_at` o'zgaradi — POS menyu versiyasi ham yangilanadi. Ro'yxat eskirgan
  bo'lsa 409 `order_stale`.
- `DELETE /admin/marketing/categories/{id}` — step-up; faqat taomsiz va ichki kategoriyasiz (aks holda 409
  `category_in_use`: yashiring); yumshoq o'chirish (eski panel kabi).

### Tanlagich

`GET /admin/marketing/lookup?q=&store_id=&ids[]=&product_ids[]=` (`marketing.view`): `q` bo'yicha 20 tagacha ovqatxona;
`store_id` + `q` — shu ovqatxonaning 20 tagacha taomi; `ids[]` / `product_ids[]` — tanlangan qiymat nomi uchun. Marketing
xodimi uchun alohida `stores.view` kerak emas.

### Kampaniyalar (`campaigns`) (T3, 4-qadam)

Kampaniya — biror joyda ko'rsatiladigan havola; kim shu havola bilan ro'yxatdan o'tgani sanaladi. Havola kodi `c_<kod>`
(Mini App `startapp`, bot `start`) yoki saytda `utm_campaign=<kod>`. Kod: `AdminMarketingCampaignController`,
`app/Services/Admin/Marketing/{Campaigns,CampaignLinks,CampaignQr}.php`. Jadval `campaigns` (RLS ostida emas: `store_id`
NULL — RIZQIM kampaniyasi). **Kampaniya o'chirilmaydi** (DELETE yo'q): o'chirib qo'yiladi yoki tugash vaqti beriladi.
`code` va `store_id` yaratilgandan keyin **o'zgarmaydi** (chop etilgan QR kodda turadi).

| Endpoint | Ruxsat | Izoh |
|---|---|---|
| `GET /admin/marketing/campaigns` | `marketing.view` | `status` (`active`, `inactive`, `all`), `channel`, `store_id`, `search`, `page`, `per_page`. Javob: `data[]`, sahifalash, `collecting`, `statuses`, `channels` |
| `GET /admin/marketing/campaigns/{id}` | `marketing.view` | kartochka: qator + `counts {signups, with_phone, pending}` + `collecting` |
| `GET /admin/marketing/campaigns/{id}/qr` | `marketing.view` | rasm: `target` (`miniapp` standart, `bot`, `landing`), `format` (`svg` standart, `png`). 422 `link_unavailable` — bot nomi sozlanmagan |
| `POST /admin/marketing/campaigns` | `marketing.manage` + `reason` | `name`, `channel`, `code?` (bo'lmasa server yaratadi: `k_<8 belgi>`; do'konniki `r<do'kon id 36 lik>_<5 belgi>`), `store_id?`, `starts_at?` (standart hozir), `ends_at?`, `cost?`, `notes?`. 422 `code_taken`, `invalid_schedule`, `code_reserved` (qo'lda yozilgan kod `r<harf-raqamlar>_...` shaklida — bu restoranlar kodlari maydoni: `store_id` bo'lmasa har doim rad etiladi, `store_id` bilan faqat o'sha restoranning o'z prefiksi `r<id 36 lik>_` qabul qilinadi) |
| `PATCH /admin/marketing/campaigns/{id}` | `marketing.manage` + `reason` | `name`, `channel`, `starts_at`, `ends_at`, `cost`, `notes`. `code` yoki `store_id` yuborilsa 422 |
| `POST /admin/marketing/campaigns/{id}/activate`, `/deactivate` | `marketing.manage` + `reason` | o'chirilgan kampaniya havolasi darhol sanashni to'xtatadi (ilovani ochaveradi) |

Qator: `{id, uuid, code, name, channel, channel_label, store {id, name}|null, starts_at, ends_at, is_active, status,
status_label, cost, notes, links {miniapp, bot, landing}, signups, created_at, updated_at}`. `channel`: `telegram_ads`,
`instagram`, `flyer`, `influencer`, `store_qr`, `landing`, `other`. `status`: `active` (yoqiq, boshlangan, tugamagan),
`scheduled`, `ended`, `inactive`. `cost` — o'nlik satr. Jurnal amallari: `admin.marketing.campaigns.created`, `.updated`,
`.activated`, `.deactivated` (kod jurnalda `campaign` kaliti ostida). `campaigns.id` — 4 baytli butun son:
`{id}` 2147483647 dan katta bo'lsa har bir yo'l oddiy 404 `not_found` qaytaradi (bazaga so'rov ketmaydi).

<!-- T4, 17-qadam (agent B5) -->
#### T4, 17-qadam: kampaniya, do'st taklifi va sayt hisobotlari (agent B5)

Hammasi `marketing.view`, faqat o'qish. Davr — `from`, `to` (`YYYY-MM-DD`, Toshkent kuni, ikkalasi ham kiradi, ko'pi
bilan 366 kun; ikkalasi majburiy, aks holda 422). Pul — o'nlik satr. `period`: `{from, to, days, timezone, basis}`.

| Yo'l | Nima |
| --- | --- |
| `GET /admin/marketing/campaigns/report?from&to&store_id=&channel=` | hamma kampaniyalar bir qatordan: ko'pi bilan 500 ta, davrda eng ko'p ro'yxatdan o'tkazgani birinchi. `{period, collecting, computed_at, money_computed_at, rows[]}`; qator: `{id, code, name, channel, channel_label, store {id, name}\|null}` + JAMI |
| `GET /admin/marketing/campaigns/{id}/report?from&to` | bitta kampaniya: `{campaign {id, code, name, channel, channel_label, cost}, period, collecting, computed_at, money_computed_at, window_days (30), totals: JAMI, series[]}`; kun: `{date, visits, landing_visits, signups, first_orders, orders, gmv, commission}`. 404 `not_found` |
| `GET /admin/marketing/referrals?from&to` | "Do'st taklifi": `{period, referrers, referred_signups, referred_first_orders, first_orders_computed_at, referred_gmv, rewards {count, amount, platform_paid {count, amount}, legacy_store_paid {…}, clawed_back {…}}, top[]}`; `top`: `{user_id, name, phone, invited, rewarded, reward_amount}` (20 ta) |
| `GET /admin/marketing/landing?from&to` | "Sayt": `{period, collecting, total, series[{date, visits}], by_path[], by_source[{utm_source, utm_medium, visits}], by_campaign[{utm_campaign, campaign {id, name}\|null, visits}], by_referrer[{host, visits}], by_lang[]}` (har bo'lim — eng katta 50 ta guruh) |
| `GET /admin/exports/campaigns?from&to&store_id=&channel=` | o'sha hisobot `.xlsx` da (`export` + `marketing.view`; "Excel eksport" bo'limi) |

JAMI: `{visits, landing_visits, signups, phone_verified, first_orders, orders, gmv_30d, gmv_all, commission_30d,
commission_all, cost_per_first_order}`. Ikki xil raqam bor:

- **davrda ro'yxatdan o'tgan mijozlar** (birinchi tegishi shu kampaniya; `user_attributions` dan jonli o'qiladi):
  `signups`, `phone_verified` (hozir telefoni tasdiqlanganlari), ularning puli — `gmv_30d` / `commission_30d`
  (ro'yxatdan o'tgandan keyingi 30 kun ichida berilgan yetkazilgan buyurtmalari) va `gmv_all` / `commission_all`
  (muddatsiz). Pul tungi mijoz jamlanmasidan (`platform_customer_stats`, 13-qadam), shuning uchun bugungi buyurtmalar
  puli ertaga ko'rinadi; `money_computed_at` — jamlanma oxirgi marta qachon ishlagani (`null` — hech qachon).
  **Jamlanma o'chiq (`ANALYTICS_CUSTOMERS_ENABLED`) yoki hali bir marta ham ishlamagan bo'lsa, `gmv_30d`, `gmv_all`,
  `commission_30d`, `commission_all` — `null`** (`"0.00"` emas: "hisoblanmagan" degani, ekranda chiziqcha; eksportda
  bo'sh katak va "Ma'lumot" varag'ida izoh). Kunlik `gmv` / `commission` va hamma sonlar bunga bog'liq emas.
  **Komissiya — ledgerdan**
  (`OrderCommission`: `CommissionStats` qoidasi buyurtma bo'yicha — hamyon va qarz komissiyasi, eski "referral" izohli
  qatorlar komissiya emas, qisman va to'liq qaytarish ayirilgan, qayta urinilgan hisob-kitob ikki marta yozilmaydi);
- **davrda bo'lgan hodisalar** (`campaign_daily_stats`; bugungi kun har soatda qayta sanaladi, `computed_at`): `visits`
  (kampaniya havolasi bilan ochilgan Mini App sessiyalari), `first_orders` (kampaniya mijozlarining platformadagi
  birinchi yetkazilgan buyurtmasi), `orders` (ularning hamma yetkazilgan buyurtmalari), kunlik `gmv` va `commission`
  (shu kunning buyurtmalari). `landing_visits` — saytdagi `utm_campaign` = kod bo'lgan sahifa ochilishlari.

"Buyurtma" — mijozning o'zi bergan (kanal `telegram` yoki `mobile`), hozir `delivered`, o'chirilmagan buyurtma.
`cost_per_first_order` = kampaniya xarajati / `first_orders` (xarajat yoki birinchi buyurtma bo'lmasa `null`); xarajat —
jamoa yozgan eslatma, ledger puli emas. `collecting: false` (`ANALYTICS_ATTRIBUTION_ENABLED` / `ANALYTICS_ENABLED`
o'chiq): shakl o'sha, ro'yxat bo'sh, raqamlar 0, statistikaga so'rov ketmaydi. Hech bir javobda mijoz yo'q (`user_id`,
ism, telefon) — faqat sonlar va summalar.

**Kunlik qatorlar qanday yangilanadi.** Bugungi kun — har soatda; oxirgi 35 kun — har kecha; **hamma kunlar** (kampaniya
orqali birinchi ro'yxatdan o'tishdan boshlab) — har yakshanba 03:23 da. Sabab: 35 kundan kech qaytarilgan buyurtma
mijozning "birinchi buyurtmasi"ni boshqa kunga ko'chiradi, buni faqat ikkala kunni qayta sanash to'g'rilaydi —
yakshanbagacha `first_orders` bittaga ko'p ko'rinishi mumkin. `visits`: Mini App hodisalari taxminan 3 oy saqlanadi,
undan eski kunlarning `visits` soni qayta sanalmaydi — saqlangan son turadi (hech qachon 0 ga tushmaydi).

**Kampaniya va "Do'st taklifi" hisobotlari qo'shilmaydi.** Do'sti taklif qilgan mijoz kampaniya havolasini ham ochgan
bo'lishi mumkin: u ikkala hisobotda ham bor. Ikki hisobot raqamlarini bir-biriga qo'shmang.

**Do'st taklifi.** Kalitga bog'liq emas (hisoblar va ledgerdan). Sonlar davr bo'yicha **2 daqiqa** eslab qolinadi
(ism va telefon keshga tushmaydi: `top` odamlari har so'rovda id bo'yicha o'qiladi, niqob va jurnal yozuvi —
so'rovchiniki). `referred_signups` — davrda taklif bilan yaratilgan hisoblar, `referrers` — ularni taklif qilgan
odamlar soni; **o'chirilgan hisob ikkala tomonda ham sanalmaydi** (o'chirilgan taklif qilingan hisob ham, o'chirilgan
hisob taklif qilganlar ham — `top` bilan bir xil qoida, shuning uchun `top` yig'indisi jamidan oshmaydi).
`referred_first_orders` — platformadagi **birinchi** yetkazilgan buyurtmasini davrda bergan taklif qilinganlar soni:
mijoz jamlanmasi yoqiq va ishlagan bo'lsa `platform_customer_stats` dan (`first_order_at`), `first_orders_computed_at` —
jamlanma qachon ishlagani (tunda ishlaydi: bugungi birinchi buyurtma ertaga sanaladi); `first_orders_computed_at: null`
— jonli, buyurtmalardan sanalgan. `referred_gmv` — taklif qilinganlarning **davrda berilgan** yetkazilgan
buyurtmalari summasi (jonli). `rewards` — davrda yozilgan bonus qatorlari, Moliya → Keshbek bilan **bir xil qatorlar** (bir oy uchun raqamlar
teng): `platform_paid` (`referral_bonus`, RIZQIM to'lagan), `legacy_store_paid` (eski, restoran to'lagan),
`clawed_back` (qaytarib olingan; alohida, ayirilmagan); `count` / `amount` = `platform_paid` + `legacy_store_paid`.
`top` — davrda eng ko'p hisob taklif qilgan 20 kishi: `invited`, `rewarded` (davrdagi bonus qatorlaridan ularniki),
`reward_amount` (yig'indisi, qaytarib olingani ayirilgan); o'chirilgan hisoblar chiqmaydi. Bonus qatori mijozning
**hozirgi** taklif qiluvchisiga yoziladi (ikki hisob birlashtirilganda do'stlar hisob bilan ko'chadi — qatorlari ham).
`phone` — `AdminPii` orqali: `pii.view` bo'lmasa niqoblangan, bo'lsa to'liq va ko'rsatilgani jurnalga yoziladi
(`admin.pii.revealed`, `revealed[].type = "user"`, `id` — o'sha foydalanuvchi).

**Sayt.** `landing_daily_visits` hisoblagichidan (cookie, identifikator, manzil saqlanmaydi: bu sahifa ochilishi, odam
emas; `period.basis` = `received_at`). `other` — hisoblagichning kunlik chegaradan oshgan qiymatlar uchun o'z guruhi;
u hech qachon kampaniya emas (`by_campaign[].campaign` doim `null`), va `other` kodli kampaniya yaratib bo'lmaydi
(`POST /admin/marketing/campaigns`: 422 `code_reserved`).
`collecting` — hisoblagich hozir yoqiqmi (`ANALYTICS_LANDING_ENABLED`); avval sanalgani baribir ko'rinadi.
<!-- /T4, 17-qadam -->

**Havolalar** (`links`): `miniapp` — `https://t.me/<bot>[/<qisqa nom>]?startapp=c_<kod>` (qisqa nom —
`TELEGRAM_MINIAPP_SHORT_NAME`; bo'sh bo'lsa botning Main Mini App'i BotFather'da o'rnatilgan bo'lishi kerak:
OPERATIONS.md 38-bo'lim); `bot` — `https://t.me/<bot>?start=c_<kod>` (har doim ishlaydi); `landing` —
`<SITE_URL>/?utm_source=<channel>&utm_medium=campaign&utm_campaign=<kod>`. `TELEGRAM_BOT_USERNAME` bo'lmasa Telegram
havolalari `null`.

**Sanash** (`collecting`): atributsiya `ANALYTICS_ATTRIBUTION_ENABLED` (yozilmasa `ANALYTICS_ENABLED`) yoqilganda
ishlaydi. O'chiq bo'lsa `collecting: false`, havolalar va QR ishlaydi, `signups` 0 bo'lib turadi (ekranda "statistika hali
yoqilmagan"). Hech bir javobda mijoz ko'rsatilmaydi: faqat sonlar. `with_phone` — shu kampaniya orqali kelgan
hisoblardan hozir telefoni borlari; `pending` — botda havolani ochib, hali ro'yxatdan o'tmagan Telegram hisoblari
(30 kun). Kunlik hisobot, GMV va komissiya (`/report`) — 17-qadam.

**Atributsiya qoidalari** (`App\Domain\Analytics\Attribution\AttributionRecorder`): faqat Telegram **imzolagan**
`initData` ichidagi `start_param` (kirishda) yoki botning `/start` yuki ishonchli; so'rov tanasidagi `start_param`
atributsiya uchun **o'qilmaydi**. Birinchi tegish: `user_attributions` ga hisob yaratilganda bir marta yoziladi va hech
qachon yangilanmaydi. Xodim taklifi (`invite_`) hech narsa yozmaydi; do'st taklifi (`rizqim_<id>`) kampaniya emas
(`referrer_user_id`, `start_kind = 2`); do'konning o'z boti orqali kirish hech narsa yozmaydi. Noma'lum, o'chirilgan,
boshlanmagan yoki tugagan kod hech narsa yozmaydi va javob bir xil.

- **Restoran faol bo'lmasa** (o'chirilgan, to'xtatilgan yoki o'chirib tashlangan): uning `s_<uuid>` havolasi ham,
  **uning kampaniyalari ham** hech narsa yozmaydi (ikkala yo'lda: imzolangan `start_param` va bot). Restoran
  o'chirilganda yoki qayta yoqilganda kampaniyalarining 60 soniyalik keshi darhol tozalanadi.
- **Botda saqlangan havola (`pending_attributions`) ishlatilayotganda qayta tekshiriladi** (hisob yaratilganda, bitta
  indeksli o'qish): kampaniya hozir yoqiq, boshlangan va tugamagan, restorani (bo'lsa) faol bo'lishi kerak; aks holda
  hech narsa yozilmaydi — imzolangan yo'ldagi qoida bilan bir xil. Qator har holda o'chiriladi (bir marta ishlatiladi:
  bir vaqtda kelgan ikki so'rovdan faqat qatorni o'chirgani undan foydalanadi).
- **Guruh yoki kanalda** yuborilgan `/start c_<kod>` / `/start s_<uuid>` e'tiborga olinmaydi (hech narsa saqlanmaydi,
  javob yuborilmaydi): havola faqat shaxsiy chatda ishlaydi.
- **Yozuv hisob yaratilgandan keyin yoziladi**, foydalanuvchi qatori bilan bitta tranzaksiyada emas (ataylab: kirish
  statistikani kutmaydi va u bilan birga bekor bo'lmaydi). Kam hollarda (yozuv xatosi) hisob bor, atributsiya yo'q.
- **Eski `store_<uuid>` bilan ochilgan Mini App**: `data.start.kind = store`, `store_uuid = null`, atributsiya yo'q
  va kirish belgisi qo'yilmaydi. Mini App bunday sessiyada `app_open.props.start_kind = store` yuboradi, lekin belgi
  bo'lmagani uchun server uni `unknown` qilib saqlaydi: `store_` bilan ochilgan sessiyalarning `start_kind` qiymati
  hozircha **noma'lum** (`unknown`), `store` deb sanalmaydi. Ilova tomoni S3 bosqichida tuzatiladi.

### Restoran havolasi, QR va o'z kampaniyalari (T3, 21-qadam; hamkor paneli)

Guruh `auth:sanctum` + `staff.store` + `tenant`; o'qish `reports.view`, o'zgartirish `settings.manage` (xodim PIN
sessiyasidan emas). **Butun do'kon uchun**: filialga biriktirilgan chaqiruvchi o'qishda (`GET .../link`, `.../link/qr`,
`.../campaigns`) 403 `store_wide_report` oladi (davr akti — `StatementController` bilan bir xil sabab), o'zgartirishda
(`POST`, `PATCH`, `/deactivate`) 403 `store_wide_only`. Har o'zgarish jurnalga yoziladi (`marketing.campaign.created`,
`.updated`, `.deactivated`). Boshqa do'kon (yoki RIZQIM) kampaniyasi — 404; `{id}` 2147483647 dan katta bo'lsa ham 404.
Kod: `Management/OwnerMarketingController`, `app/Services/Store/StoreCampaigns.php`.

| Endpoint | Ruxsat | Izoh |
|---|---|---|
| `GET /owner/marketing/link` | `reports.view` | `links {miniapp, bot}` — restoranning o'z havolasi `s_<uuid>`; `counts` (faqat shu havola), `totals` (havola + hamma kampaniyalari), `collecting` |
| `GET /owner/marketing/link/qr` | `reports.view` | Mini App havolasining QR rasmi; `campaign_id?` (o'z kampaniyasi; 1…2147483647, kattasi 422), `format` (`svg`, `png`). 422 `link_unavailable` |
| `GET /owner/marketing/campaigns` | `reports.view` | `data[]` (har biri `links`, `counts`), `limit` (20), `total_limit` (200), `collecting` |
| `POST /owner/marketing/campaigns` | `settings.manage` | `name`, `channel` (`store_qr`, `instagram`, `flyer`, `influencer`, `other`), `ends_at?`. Kodni server yaratadi. 422 `campaign_limit` — 20 ta yoqiq kampaniya bor; 422 `campaign_total_limit` — restoranda jami 200 ta kampaniya bor (kampaniya o'chirilmaydi: mavjudidan foydalaniladi) |
| `PATCH /owner/marketing/campaigns/{id}` | `settings.manage` | `name`, `ends_at`. Tugagan kampaniyani qayta jonlantiradigan `ends_at` (kelajak yoki `null`) yangi kampaniya kabi sanaladi: 20 ta boshqa yoqiq kampaniya bo'lsa 422 `campaign_limit` |
| `POST /owner/marketing/campaigns/{id}/deactivate` | `settings.manage` | o'chirib qo'yadi (o'chirilmaydi) |
| `GET /owner/marketing/campaigns/{id}/report?from&to` (T4, 17-qadam, agent B5) | `reports.view` | bitta kampaniya kunma-kun: `{campaign {id, code, name}, period, collecting, totals {visits, signups, customers_ordered, orders, revenue}, series[{date, visits, signups, orders, revenue}]}`. Davr restoran kalendarida (`period.timezone`), ko'pi bilan 366 kun. `visits` — havola bilan ochilgan Mini App sessiyalari, **restoran vaqt mintaqasidan qat'i nazar Toshkent (Asia/Tashkent) kuni bo'yicha** sanaladi va har soatda yangilanadi: boshqa mintaqadagi restoran uchun kunning `visits` soni — o'sha sanali Toshkent kuniniki (`signups`, `orders`, `revenue` esa restoran kalendari bo'yicha); `signups` — shu kuni yaratilgan hisoblar; `orders`, `revenue`, `customers_ordered` — **faqat shu restoranning** davrda berilgan yetkazilgan buyurtmalari (mijoz o'zi bergan: `telegram`, `mobile`). Komissiya, kampaniya xarajati va boshqa restoranlar hech qachon yo'q (egasining 7-javobi). Filialga biriktirilgan xodim: 403 `store_wide_report`; **terminaldagi xodim PIN sessiyasi: 403 `staff_session_not_allowed`** (pul ko'rinishi, `/owner/reports/day` kabi; ro'yxat yo'llari o'zgarmagan); boshqa restoran kampaniyasi: 404; `collecting: false` — hammasi 0 |

`counts` / `totals`: `{signups, customers_ordered, orders, revenue}`. `signups` — birinchi tegishi shu restoran havolasi
yoki kampaniyasi bo'lgan yangi hisoblar; `customers_ordered`, `orders`, `revenue` — **faqat shu restoranning yetkazilgan
buyurtmalari** (o'sha mijozlarning boshqa restoranlardagi buyurtmalari hech qachon sanalmaydi va ko'rsatilmaydi).
`revenue` — o'nlik satr. Mijozning ismi, telefoni, Telegram id'si yoki `user_id` hech bir javobda yo'q. Kichik sonlar
o'z holicha ko'rsatiladi (egasi qarori Q9: restoran bu buyurtmalarni baribir ko'radi). `s_<uuid>` havolasi mijozni
Mini App'da shu restoran sahifasiga olib boradi (kirish javobidagi `data.start.store_uuid`); eski `store_<uuid>` —
restoran guruhini bog'lash havolasi, o'zgarmagan.

<!-- T4, 17-qadam (agent B5) -->
**T4, 17-qadamdan boshlab (xulq o'zgardi):** `GET /owner/marketing/link` va `GET /owner/marketing/campaigns` dagi
`customers_ordered`, `orders`, `revenue` faqat **mijozning o'zi bergan** buyurtmalarni sanaydi (kanal `telegram` yoki
`mobile`). Kassada ochilgan buyurtmalar (`pos_hall`, `pos_takeaway`) va agregator buyurtmalari endi kirmaydi: ularda
`orders.user_id` — buyurtmani ochgan kassir yoki ofitsiant, mijoz emas; avval xodimning o'z hisobi havola orqali
yaratilgan bo'lsa, u ochgan hamma kassa cheklari havola "olib kelgan" savdo bo'lib ko'rinardi. Shu sababli T3 dagi
raqamlar kamayishi mumkin; kampaniya hisoboti (`/report`) ham shu qoidada.
<!-- /T4, 17-qadam -->

### Migratsiya va testlar (P4-31)

`2026_11_06_200000_add_schedule_to_promos_table` — `promos.starts_at`, `promos.ends_at` (NULL = doim). `GET /catalog`
endi faqat jadval ichidagi yoqilgan bannerlarni beradi. Testlar: `tests/Feature/AdminMarketing/*` (ruxsat har endpoint va
rolda, step-up, `reason`, jurnal, rasm cheklovlari, jadval, buyurtma oqimi bilan moslik, statistika, qulf).

## Tizim (P4-31)

Boshqaruv markazining **Tizim** sahifasi (`platform/admin`, `/system`, menyuda «Tizim sozlamalari»): platforma
sozlamalari, to'lov tizimlari, viloyatlar va tumanlar, funksiyalar (feature flag'lar). Eski superadmin panelidagi «Tizim
Sozlamalari», «To'lov Tizimlari», «Regions», «Districts» va «Feature flaglar» shu yerga ko'chdi. Kod:
`routes/api_admin_system.php` (`/admin/system`, nomlar `admin.system.*`), `Admin/AdminSystem*Controller`,
`app/Services/Admin/System/*`. Hammasi **`system.manage`** (faqat Superadmin, rol sozlamasi o'zgarmagan bo'lsa); har
o'zgarish step-up (`admin.recent`) va `reason` (3–500 belgi) talab qiladi va harakatlar jurnaliga route nomi bilan
yoziladi. Hech narsani o'zgartirmagan takroriy so'rov jurnalga yozilmaydi. SLA chegaralari (`PUT /admin/orders/sla`) va
tariflar katalogi (`/admin/billing/plans`) o'z bo'limlarida qoladi; Tizim sahifasi ularga havola beradi.

**Maxfiy kalitlar hech qachon to'liq qaytmaydi:** javobda faqat `configured` (kiritilganmi) va `last4` (oxirgi 4 belgi;
16 belgidan qisqa qiymatda `null`). Maxfiy kalit oddiy forma bilan o'zgartirilmaydi — alohida «almashtirish» amali bor.
Jurnal yozuvida qiymatning o'zi yo'q: faqat qaysi kalit, avval kiritilganmi va o'chirildimi.

| Endpoint | Nima |
|---|---|
| `GET /admin/system/settings` | Guruhlar: `sms`, `telegram`, `general`. Har qatorda `key`, `label`, `description`, `type` (`select`, `email`, `text`, `secret`), `editable`, `secret`, `value` (maxfiyda `null`), `configured`, `last4`, `source`, `default`, `options`, `updated_at` |
| `PATCH /admin/system/settings` | `values: {key: qiymat}` + `reason`. Faqat oddiy SMS sozlamalari: `sms_driver` (`log` / `eskiz` / `onlinegroup`), `eskiz_email`, `eskiz_from`. Bo'sh qiymat saqlanganini o'chiradi (`.env` yoki standart ishlaydi). Maxfiy kalit yuborilsa 422 `secret_separate`, noma'lum kalit 422 `unknown_setting`, Eskiz email yoki paroli yo'q bo'lib Eskizga o'tish (yoki Eskiz ishlab turganda emailni bo'shatish) 422 `eskiz_not_configured`, API kaliti yo'q bo'lib Onlinegroup'ga o'tish 422 `onlinegroup_not_configured`. Javob — hamma guruhlar |
| `PUT /admin/system/settings/secrets/{key}` | `value` (1–500) + `reason`. `eskiz_password` yoki `onlinegroup_api_key`; boshqasi 404 `not_found` |
| `DELETE /admin/system/settings/secrets/{key}` | `reason`. Saqlangan qiymat o'chadi (`.env` dagisi ishlaydi). SMS Eskiz (Onlinegroup) orqali ketayotganda parolni (API kalitini) o'chirish 422 `in_use` |
| `POST /admin/system/settings/sms-test` | Sinov SMS. `phone` (O'zbekiston mobil raqami, istalgan yozilishda: `+998 90 123 45 67`, `901234567`; boshqasi 422 `errors.phone`), ixtiyoriy `reason`. Matn qat'iy: «RIZQIM: sinov xabari. SMS sozlamalari ishlayapti.» (o'z matnini yuborib bo'lmaydi). Saqlangan sozlama bilan yuboriladi: tanlangan haqiqiy usul (Onlinegroup — API kaliti bilan, Eskiz — email va parol bilan) yoki SMS o'chiq (`log`) bo'lsa saqlangan Onlinegroup kaliti. Javob `data: {driver, phone}` (raqam yashirilgan). Xatolar (422, `data.driver` bilan): `sms_not_configured`, `sms_key_refused` (401/403), `sms_provider_rate_limited` (xizmatning 429), `sms_provider_refused` (422), `sms_provider_unavailable` (javob yo'q / 5xx), `sms_send_failed`. Har a'zoga soatiga 5 ta, butun platformaga 30 ta: 429 `sms_test_rate_limited` (`Retry-After`); faqat xizmatga yetgan urinishlar sanaladi (noto'g'ri raqam yoki sozlanmagan SMS sanalmaydi). Onlinegroup manzili https bo'lmasa ham `sms_not_configured`. SMS o'chiq (`log`) paytidagi kalit tekshiruvi `sms_failures` ogohlantirishiga sanalmaydi. Xizmatga yetgan har urinish jurnalga yoziladi (`admin.system.sms_test_sent`: `driver`, `outcome`, yashirilgan raqam); kalit hech qayerga chiqmaydi |
| `GET /admin/system/payment-providers` | Payme, Click, Uzum Bank, Paynet: `is_active`, `mode` (`test` / `production`), `wired` (to'lov havolasi va webhooklar ishlatadimi: Payme, Click), `credentials` — har kalit uchun `label`, `known`, `configured`, `last4`, `source` |
| `PATCH /admin/system/payment-providers/{slug}` | `is_active` va/yoki `mode` + `reason`. `APP_ENV=production` da `test` ga o'tkazish 422 `test_mode_not_allowed` (serverda `PAYMENTS_ALLOW_TEST_MODE=true` bo'lmasa; allaqachon `test` dagi qatorni saqlash yoki `production` ga qaytarish mumkin) |
| `PUT /admin/system/payment-providers/{slug}/credentials/{key}` | `value` + `reason`. Kalit tizim kodi biladiganlardan (Payme: `merchant_id`, `secret_key`; Click: `service_id`, `merchant_id`, `secret_key`, `merchant_user_id`; Uzum: `terminal_id`, `secret_key`; Paynet: `merchant_id`, `secret_key`) yoki allaqachon saqlangan bo'lishi kerak, aks holda 422 `unknown_key` |
| `DELETE /admin/system/payment-providers/{slug}/credentials/{key}` | `reason`. Saqlangan kalit o'chadi, `config/services.php` (`.env`) qiymati ishlaydi |
| `GET /admin/system/regions` | Hamma viloyatlar (`sort_order`, keyin nom bo'yicha) va ichida tumanlari. `usage`: viloyatda `branches`, `addresses` (mijoz manzillari), `applications` (ovqatxona arizalari); tumanda `branches`, `addresses`. `deletable` |
| `POST /admin/system/regions` | `name` (2–120, takrorlanmas), `is_active` (standart `false`), `reason`. Ro'yxat oxiriga qo'shiladi. 201 |
| `PATCH /admin/system/regions/{id}` | `name` va/yoki `is_active` + `reason` |
| `DELETE /admin/system/regions/{id}` | `reason`. Tumanlari bor viloyat 422 `has_districts`; filial, manzil yoki ariza ishlatayotgani 422 `in_use` (`data.usage`) |
| `PUT /admin/system/regions/order` | `ids` — **hamma** viloyatlar yangi tartibda, har biri bir marta, + `reason`; aks holda 422 `order_mismatch`. Javob — ro'yxat |
| `POST /admin/system/regions/{id}/districts` | Tuman qo'shish: `name` (viloyat ichida takrorlanmas), `is_active`, `reason`. 201 |
| `PUT /admin/system/regions/{id}/districts/order` | Viloyat tumanlarining to'liq tartibi (`ids`) + `reason` |
| `PATCH /admin/system/districts/{id}` | `name`, `is_active`, `region_id` (boshqa viloyatga ko'chirish — faqat hech narsa ishlatmayotgan tuman, aks holda 422 `in_use`) + `reason` |
| `DELETE /admin/system/districts/{id}` | `reason`. Filial yoki manzil ishlatayotgan tuman 422 `in_use` |
| `GET /admin/system/feature-flags` | Kodda e'lon qilingan funksiyalar (`App\Features\Features`): `name`, `label`, `description`, `default`, `stores_on`, `stores_off`, `stores_total` |
| `GET /admin/system/feature-flags/stores?q=&page=&per_page=` | Ovqatxonalar (nom bo'yicha) va har funksiya uchun `active` hamda `stored` (o'z qiymati bormi; `false` — standartga amal qiladi). O'qish hech narsa saqlamaydi. `warning` (ixtiyoriy, matn; yoqish va qaytarish javobida ham): signal umumiy navbatda ishlayapti; yoki do'kon km bo'yicha narx tanlagan, `delivery_by_distance` esa o'chiq — hozir qaysi narx amal qilishi (hududlar, umumiy narx yoki bepul). Ikkalasi bo'lsa ketma-ket |
| `PUT /admin/system/feature-flags/{flag}/stores/{storeId}` | `active` (true / false) + `reason`. Pennant orqali (eski sahifadagi kabi). `courier_app` ni o'chirishda kuryerlar bilan hisob yopilmagan bo'lsa 409 `courier_cash_outstanding` (`couriers[{courier_id, name, balance, held}]`); `force: true` bilan baribir o'chadi: summalar auditga va do'kon egasiga boradi, balanslar o'zgarmaydi |
| `DELETE /admin/system/feature-flags/stores/{storeId}` | `reason`. Ovqatxonaning o'z qiymatlari unutiladi (eski «Standartga qaytarish»). `courier_app` shu bilan o'chadigan bo'lsa yuqoridagi 409 va `force` |

Qoidalar va izohlar:
- Sozlama qiymati `setting()` yordamchisi bilan bir xil tartibda aniqlanadi: `settings` jadvalidagi (bo'sh satr ham)
  qiymat, keyin `config/settings.php` (`.env`), keyin kodning standarti. `source`: `settings`, `env`, `default` yoki
  `null`. Saqlangandan keyin `setting()` keshi tozalanadi. Telegram (bot tokeni, bot nomi, Mini App manzili, webhook kaliti,
  superadmin chati, navbatchi guruhi) va Umumiy (ilova nomi, manzili, muhit, vaqt mintaqasi) qatorlari `.env` dan olinadi
  va faqat ko'rsatiladi (`editable: false`).
- To'lov kaliti `PaymentProvider::platformCredential()` kabi aniqlanadi: shu yerda saqlangani, bo'lmasa
  `config/services.php`. Yangi `payment_providers.mode` ustuni hamma qatorda `production`, `is_active` hamma qatorda
  `true` bo'lib boshlanadi (review C#1: eski seeder Payme kalitlariga `test_mode: 'true'` yozgan, eski paneldagi rejim va
  yoqish/o'chirish hech narsaga ta'sir qilmasdi — ularni olsak ishchi Payme to'lovlari sinov sahifasiga ketardi; `test_mode`
  bo'lgan qatorlar faqat logga yoziladi). Migratsiyadan keyin Tizim → To'lov tizimlari'ni ko'rib chiqing
  (docs/DEPLOY.md); `app:check-production` productionda test rejimidagi yoki o'chirilgan tizim haqida ogohlantiradi. P4-32 dan
  `is_active` va `mode` buyurtma oqimida ishlaydi — pastdagi «To'lov tizimini o'chirish va sinov rejimi» bo'limiga qarang. «Ulanishni tekshirish» yo'q: hech bir provayderda kalitni yon ta'sirsiz tekshiradigan so'rov yo'q.
- Viloyatlar va tumanlar tartibi Mini App'ning `GET /locations` javobiga ham ta'sir qiladi (`sort_order`, keyin nom).
- Eski paneldagi to'lov tizimi yaratish/o'chirish va ikonka yuklash ko'chirilmadi: yangi provayder kodsiz ishlamaydi,
  ikonka hech qayerda ko'rsatilmaydi.

### To'lov tizimini o'chirish va sinov rejimi (P4-32, egasi qarori)

`payment_providers.is_active` va `mode` endi buyurtma oqimida ishlaydi (`App\Services\Payment\PaymentProviderSwitch`,
qatorlar keshda, saqlanganda kesh tozalanadi):

- **O'chirilgan** tizim barcha ovqatxonalar uchun o'chadi (o'z hisobiga yig'adiganlar ham). Mini App uni taklif qilmaydi:
  do'kon ma'lumotida `payment_settings.<tizim> = {enabled: false, available: false}`; hamkor panelida
  `unavailable_reason: "switched_off"` (Uzum/Paynet uchun `not_integrated`) va «RIZQIM vaqtincha o'chirgan» belgisi. Yangi
  to'lov rad etiladi: `POST /orders` va `POST /owner/finance/top-up` — 422, `code` va `data.reason`
  `payment_provider_inactive` (`errors.payment_method` / `errors.provider` da o'zbekcha matn). Ovqatxonalar saqlagan
  sozlama saqlanib qoladi: tizim qayta yoqilsa hamma narsa avvalgidek. Yangi ovqatxona o'chirilgan tizimni yoqilgan holda
  boshlaydi.
- **Boshlangan to'lovlar** hech qachon rad etilmaydi: Payme va Click webhooklari kalitni tekshiradi, kalitni emas —
  `is_active`ni hech qachon so'ramaydi (mavjud buyurtma yoki to'ldirish yakunlanadi, bekor qilinadi, qaytariladi).
- **Sinov rejimi** (`mode: test`) platforma hisobi orqali Payme to'lovini Payme sinov sahifasiga (`checkout.test.paycom.uz`)
  yo'naltiradi; ishchi rejim — `checkout.paycom.uz`. Click'da alohida sinov manzili yo'q (`my.click.uz`). Kalitlar rejimdan
  qat'i nazar shu yerda saqlangani (yoki `.env`) — eski `test_mode` belgisi ham kalitlar yonida turgan edi: sinov paytida
  sinov kalitlarini kiriting. O'z hisobiga yig'adigan ovqatxona har doim ishchi manzilda. Production serverda sinov
  rejimiga faqat `PAYMENTS_ALLOW_TEST_MODE=true` bilan o'tiladi (review S#7).
- Satr yo'q (kalitlar faqat `.env`da) — tizim yoqilgan va ishchi rejimda.
- To'lovdan qaytish manzili endi eski `/admin` panel emas: buyurtma — Mini App (`TELEGRAM_WEBAPP_URL`), balans to'ldirish —
  hamkor panelining `/finance` sahifasi (`PARTNER_WEB_URL`; bo'sh bo'lsa `APP_URL`).

### Migratsiyalar va testlar (Tizim)

`2026_11_06_300100` (`regions.sort_order`, `districts.sort_order`), `2026_11_06_300200` (`payment_providers.mode`).
Testlar: `tests/Feature/AdminSystem/*`.

## Integratsiyalar (P4-31)

Boshqaruv markazining **Integratsiyalar** sahifasi (`/integrations`) va 5-bosqich ulagichlari uchun ma'lumot modeli
(`docs/PHASE5_PLAN.md` 4.3). Ulagichlar, fon vazifalari va «qayta yuborish» hali yo'q: hamma ro'yxat bo'sh turadi va buni
tinch matn bilan aytadi. Kod: `routes/api_admin_integrations.php` (`/admin/integrations`, nomlar `admin.integrations.*`),
`Admin/AdminIntegration*Controller`, `app/Services/Admin/Integrations/*`, modellar `app/Domain/Integrations`.

**Ma'lumot modeli:**

| Jadval / maydon | Nima |
|---|---|
| `integration_connections` | Ovqatxona (va ixtiyoriy filial) ↔ tashqi tizim: `provider` (`iiko`, `alipos`, `r_keeper`, `clopos`, `poster`, `mison`, `regos`, `yandex_eats`, `uzum_tezkor`, `partner_api`, `fake`), `direction` (`rizqim_to_pos` — A, `aggregator_to_rizqim` — B), `mode` (`sandbox` / `production`), `status` (`configuring`, `active`, `paused`, `disconnected`), `credentials` (Laravel shifrlangan JSON, modelda `hidden`, hech qachon serializatsiya qilinmaydi), `settings` (JSON), sog'liq: `last_success_at`, `last_webhook_at`, `last_error_at`, `last_error`, `errors_today`, `health_score` (0–100), `health_checked_at`; pauza: `paused_at`, `paused_by`, `pause_reason`, `status_before_pause` |
| `integration_events` | Jurnal: ulanish (topilmagan kiruvchi so'rov uchun `null`), `direction` (`inbound` / `outbound`), `type` (`order.push`, `menu.sync`, `webhook.status`...), `idempotency_key` (ulanish + yo'nalish ichida yagona), `subject_type` + `subject_id`, `request_body`, `response_body`, `http_status`, `signature_valid`, `attempts`, `last_attempt_at`, `next_attempt_at`, `status` (`pending`, `sent`, `acknowledged`, `failed`, `dead`), `error`, `duration_ms` |
| `external_refs` | Ulanish ichida RIZQIM obyekti (`branch`, `category`, `product`, `variant`, `modifier`, `order`) ↔ tashqi ID, ikki tomonga yagona |
| `orders.fiscalized_by` | `venue_pos`, `payment_provider`, `aggregator`, `rizqim_marketplace` (zaxira); bo'sh — «fiskal ko'rib chiqish kerak». Hamma mavjud buyurtma bo'sh, 5-bosqichgacha hech narsa o'qimaydi |

Modellar: `IntegrationConnection`, `IntegrationEvent`, `ExternalRef` va enumlar (`IntegrationProvider`,
`IntegrationDirection`, `IntegrationMode`, `IntegrationConnectionStatus`, `IntegrationEventDirection`,
`IntegrationEventStatus`, `ExternalRefEntity`, `FiscalizedBy`); factory'lar `database/factories/Integrations`.
Jurnalga yozuvchilar (5-bosqich) tanaga token va secret qo'ymaydi; o'qishda baribir `AuditRedactor` ishlaydi: sarlavha nomlari
(`Authorization`, `Cookie`, `X-Auth`, `X-XSRF-TOKEN`, `sign`, `sign_string`, `session`) qiymati yashiriladi, matn ichidagi `Bearer ...`,
Sanctum/JWT/`sk_live_` kabi tokenlar va URL'dagi `token=`, `signature=`, `key=` qiymatlari ham.

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET /admin/integrations/connections?status=&provider=&direction=&mode=&health=&store_id=&q=` | `integrations.view` | Sahifalangan (`page`, `per_page` 1–100, 30), eng kasal birinchi. `health`: `good` (80+), `attention` (50–79), `disconnected` (50 dan past), `unknown` (baho yo'q). Qatorda `health.verdict`, xato matnida telefon yashirilgan. `counts` (filtrsiz) va `stuck_orders` |
| `GET /admin/integrations/connections/{uuid}` | shu | Karta: qator + `credentials` (faqat kalit nomi, `configured`, `last4` — 16+ belgili kalitning oxirgi 4 belgisi, faqat `integrations.manage` bor xodimga; boshqalarga `null`), `settings` (maxfiy ko'rinadigan kalitlar `[redacted]`, telefonlar yashirilgan), oxirgi 10 hodisa, `menu_map` (`external_refs` turlari bo'yicha), `stuck_orders` |
| `POST /admin/integrations/connections/{uuid}/pause` | `integrations.manage` + step-up + `reason` | To'xtatish (`status_before_pause` eslab qolinadi). To'xtatilganni qayta to'xtatish hech narsa qilmaydi |
| `POST /admin/integrations/connections/{uuid}/resume` | shu | Pauzadan oldingi holatga qaytarish (noma'lum bo'lsa `configuring`) |
| `GET /admin/integrations/events?connection=&store_id=&status=&type=&direction=&from=&to=` | `integrations.view` | Jurnal, eng yangisi birinchi, kursor bilan (`cursor`, `per_page` 1–100, 25; `from`/`to` — Toshkent sanasi). Qatorlarda tana yo'q |
| `GET /admin/integrations/events/{uuid}` | shu | Hodisa: `idempotency_key`, `signature_valid`, `request_body`, `response_body` — `AuditRedactor` orqali (pii.view bo'lsa ham) |
| `GET /admin/integrations/stuck-orders` | shu | Qotib qolganlar: `order.push` (chiquvchi) 2 daqiqada (`stuck_after_minutes`) tasdiqlanmagan va buyurtma hali ochiq (yetkazilgan, bekor, rad etilgan, qaytarilgan emas); shu buyurtmaning keyingi urinishi bo'lsa hisoblanmaydi. Eng eskisi birinchi, 100 tagacha, `count` — hammasi |

Rollar: Operator (`integrations.view`) va «Faqat ko'rish» ko'radi, o'zgartira olmaydi; to'xtatish/yoqish
`integrations.manage` (standartda Superadmin). Yordam, Moliya va Savdo bo'limni ko'rmaydi.

«Bugun → Diqqat talab qiladi»: yangi manba `integration_order_stuck` («Tashqi POS qabul qilmagan buyurtmalar», `critical`,
`integrations.view`), havola `/integrations?tab=stuck`. 5-bosqichgacha bo'sh.

### Migratsiyalar va testlar (Integratsiyalar)

`2026_11_06_300300` (`integration_connections`), `2026_11_06_300400` (`integration_events`), `2026_11_06_300500`
(`external_refs`), `2026_11_06_300600` (`orders.fiscalized_by`); hammasi orqaga qaytadi. Testlar:
`tests/Feature/AdminIntegrations/*` (model va migratsiyalar, ulanishlar, jurnal, qotib qolganlar).

## Ko'rsatkichlar va Excel eksport (P4-31)

Boshqaruv markazining "Ko'rsatkichlar" sahifasi (`/metrics`) va ro'yxatlarning Excel eksporti. Hammasi `/api/v1/admin` ostida,
`routes/api_admin_metrics.php`. Oylar — **Toshkent oylari** (`Asia/Tashkent`); pul — o'nlik satr (`"831166.67"`), foiz — bir
kasrli satr (`"4.2"`).

### Ruxsatlar

| Endpoint | Ruxsat |
|---|---|
| `GET /admin/metrics`, `GET /admin/metrics/funnel` | `finance.view` **yoki** `stores.view` (faqat o'qish) |
| `GET /admin/metrics/mini-app-funnel` (T4, 16-qadam) | `finance.view` **yoki** `stores.view` (faqat o'qish) |
| `GET /admin/metrics/customers`, `GET /admin/metrics/cohorts` (T4, 15-qadam) | `finance.view` **yoki** `stores.view` (faqat o'qish) |
| `GET /admin/exports/*` | `export` **va** ro'yxatning o'z ko'rish ruxsati (pastdagi jadval) |

### Ta'riflar (oddiy so'zlar bilan)

- **MRR** — oylik takrorlanuvchi daromad: hozir pul to'layotgan obunalarning oylik narxi yig'indisi. Obunaning narxi: tarifning
  oylik narxi (yillik obuna — yillik narx ÷ 12), shuningdek tarifga kirgan kassa va oshxona ekranlaridan ortiq har bir qurilma
  uchun qo'shimcha to'lov (qurilmalar shu paytda ulangan va bekor qilinmagan bo'lishi kerak). Eski (P1-23) tarif: oylik narx +
  kiritilgan terminallardan ortiq terminallar × terminal narxi. **Sinov davridagi** obuna hisobga olinmaydi; to'lovi
  kechikkan (`past_due`, `locked`) obuna hisobga olinadi — ovqatxona hali mijoz. Narxlar ro'yxat bo'yicha: 50% chegirma,
  "narx qulfi" va tarif oshirilgan oydagi proratsiya bir martalik hisob-faktura qatorlari, takrorlanuvchi daromad emas. O'tgan
  oylar uchun tarifning **hozirgi** narxi olinadi (narx o'zgarishi oylar bo'yicha saqlanmaydi).
- **ARR** — MRR × 12. **ARPA** — MRR ÷ pul to'layotgan ovqatxonalar soni.
- **MRR harakati** (har oy uchun, oy boshi va oxiridagi MRR ovqatxona bo'yicha solishtiriladi):
  **yangi** — oldin 0, endi bor (to'lay boshlagan, sinovi tugagan yoki qaytgan ovqatxona); **o'sish** — ikkalasida ham bor, oxirida
  ko'p (yuqori tarif, qo'shimcha qurilma); **kamayish** — ikkalasida ham bor, oxirida kam; **ketgan** — oldin bor, endi 0.
  `boshida + yangi + o'sish − kamayish − ketgan = oxirida` (tiyingacha).
- **Faol restoranlar** — holati `active` bo'lganlar; o'tgan oylar uchun holatlar tarixidan (`store_status_logs`) tiklanadi. Tarixni `Store` modelining hook'i yuritadi (har bir holat
  o'zgarishi, kim qilishidan qat'i nazar); `2026_11_07_100100_backfill_store_status_baseline_logs` migratsiyasi tarixi yo'q har bir
  ovqatxonaga joriy holatni yaratilgan vaqtida bitta boshlang'ich yozuv qilib yozadi.
- **Ketish (churn)** — oy boshida faol bo'lgan ovqatxonalardan nechtasi oy davomida (1) faol holatdan chiqdi (to'xtatildi, yopildi,
  o'chirildi) yoki (2) oy boshida pul to'lagan bo'lib, oy oxirida to'lamaydi (obunasi tugadi). Foiz = ketganlar ÷ oy boshidagi faollar
  (`rate`; oy boshida faol ovqatxona bo'lmasa `null`). `revenue_rate` — obunasi tugaganlarning MRR'i ÷ oy boshidagi MRR.
  Tugamagan oy (`partial: true`) uchun — o'tgan kunlar bo'yicha.
- **Konversiya (arizadan faolgacha)** — oxirgi N oyda tushgan arizalar: har bosqichga yetganlar soni (oldinga o'tish orada turgan
  bosqichlarni ham o'tadi), ularning hammasiga ulushi, har bosqichda **median necha kun** turgani (bosqichdan chiqqanlar uchun) va
  "ariza → faol" medianasi. Bosqich o'tishlari harakatlar jurnalidan (`admin.stores.applications.*`), birinchi bosqich — ariza vaqtidan
  o'qiladi; jurnali yo'q ariza joriy bosqichi va `stage_changed_at` bo'yicha hisoblanadi. `conversion` = faol ÷ barcha ariza.
- **GMV va komissiya** — Bugun yig'ma jadvalidan (`platform_daily_stats`, P4-13): faqat marketpleys kanallari (Telegram, mobil),
  Bugun hisoblaydigan buyurtmalar; buyurtmalar skanerlanmaydi. Jadvalda hisoblanmagan kun bo'lsa, oy `complete: false` va
  `missing_days` bilan keladi (eski kunlar uchun `php artisan admin:stats-backfill`).

### `GET /admin/metrics?months=12&refresh=1`

`months` 3–24 (standart 12; oxirgisi — tugamagan joriy oy). Javob (5 daqiqa keshlanadi, `generated_at`; `refresh=1` keshni tashlaydi —
bir xodim uchun daqiqasiga ko'pi bilan bir marta, undan tez-tez so'ralsa keshdagi javob qaytadi):

- `cards`: `mrr`, `mrr_change` (`direction`, `amount`, `percent` — oy boshiga nisbatan), `arr`, `paying_stores`, `trialing_stores`,
  `arpa`, `active_stores`, `churn_rate` va `churn_month` (oxirgi **tugagan** oy), `gmv_month`, `commission_month`, `revenue_complete`;
- `series[]`: `month`, `partial`, `mrr` (oy oxirida), `paying_stores`, `trialing_stores`, `active_stores`;
- `movement[]`: `opening`, `new` / `expansion` / `contraction` / `churned` (`mrr`, `stores`), `net_new`, `closing`;
- `churn[]`: `active_at_start`, `active_at_end`, `churned`, `went_inactive`, `subscription_ended`, `rate`, `revenue_rate`;
- `revenue[]`: `orders`, `gmv`, `commission`, `subscription_revenue`, `missing_days`, `complete`.

### `GET /admin/metrics/funnel?months=12`

`applications`, `active`, `rejected`, `open`, `conversion`, `median_days_to_active` va `stages[]` (`stage`, `label`, `reached`, `share`,
`median_days`, `samples`).

### `GET /admin/metrics/mini-app-funnel?from&to&platform=&campaign_id=` (T4, 16-qadam)

Mini App voronkasi (`/admin/metrics/funnel` — arizalar voronkasi, u o'zgarmagan). `from`..`to` — Toshkent kunlari, ko'pi bilan
93 kun; sessiya hodisasi **qabul qilingan** kunda sanaladi (`period.basis: "received_at"`; yarim tundan o'tgan sessiya ikkala
kunda bor). `platform`: 1 iOS, 2 Android, 3 Telegram Desktop, 4 macOS, 5 Web, 6 Web A; `campaign_id`: kampaniya (0 —
kampaniyasiz kelganlar). Javob: `period`, `collecting`, `data_since` (jamlanmaning birinchi kuni), `computed_at` (bugungi
qator soatiga 4 marta yangilanadi; ikki kundan eski kun yakuniy, qayta hisoblanmaydi), `users_daily_sum` (kunlarning
alohida mijozlari yig'indisi — davrning alohida mijozlari emas), `orders_without_session` (hodisasi kelmagan Mini App va
mobil ilova mijoz buyurtmalari — kanal `telegram` / `mobile`, xodim hisoblarisiz; filtr toraytirmaydi), `steps[]` (`app_open` →
`store_view` → `add_to_cart` → `checkout_start` → `order_placed` → `confirmed` → `delivered`; `sessions`, `of_previous`,
`of_first`; qadamlar jamlanuvchi — keyingi qadam oldingilarini bildiradi, hech biri oldingisidan katta emas; `confirmed`:
onlayn to'lovda — to'langan, boshqa usulda — restoran qabul qilgan), `series[]` (`date`, `sessions`, `order_sessions`, `delivered_sessions`; kun yo'q bo'lsa nol),
`by_platform[]` (`platform`, `label`, `sessions`, `order_sessions`; `campaign_id` ga ergashadi; Telegram nomini bermagan
klient faqat jamida). "Hamma platforma" va "hamma kampaniya" — ishning o'zi yozgan alohida qator (`platform` 0,
`campaign_id` −1): o'quvchi qatorlarni platforma yoki kampaniya bo'yicha qo'shmaydi. Restoranlardagi `min_group` cheklovi
bu yerda yo'q (faqat sonlar, shaxs yo'q). `collecting: false` — hammasi nol.

<!-- T4, 15-qadam (agent B3) -->
### `GET /admin/metrics/customers?months=12` (T4, 15-qadam)

"Mijozlar" tabi: RIZQIM mijozlari oylar bo'yicha, tungi mijoz jamlanmasidan (`platform_cohort_stats`, `platform_customer_stats`;
`computed_at`). **Faqat sonlar va yig'indilar**: hech bir endpoint mijoz qatorini yoki `user_id` ni qaytarmaydi, so'rov
buyurtmalarni skanerlamaydi. `months` 3…24 (standart 12; oxirgisi — davom etayotgan oy). Oy — Toshkent oyi.

- `months[]`: `month` (`YYYY-MM`), `new` (birinchi yetkazilgan buyurtmasi shu oyda), `returning` (shu oyda buyurtma berdi, birinchisi
  oldin), `active` = ikkalasi, `repeat_rate` (`returning ÷ active`, foiz), `returned_30d` (oyning yangi mijozlaridan birinchi
  buyurtmadan keyin **30 kundan kamda** yana buyurtma berganlar ulushi; oy oxiri + 30 kun o'tmaguncha `null`), `orders`, `frequency`
  (`orders ÷ active`), `gmv`.
- `totals`: `customers` (hisobdagi barcha mijoz), `repeat_customers` (ikki va undan ko'p buyurtma), `gmv`, `commission` (RIZQIM
  komissiyasi), `ltv_gmv` / `ltv_commission` (o'rtacha mijozniki; mijoz yo'q bo'lsa `null`).
- `histogram[]` (`bucket`: `1`, `2`, `3-4`, `5-9`, `10+` — yetkazilgan buyurtmalar soni), `stores_per_customer[]` (`1`, `2`, `3+`),
  `first_channel[]` (`channel`, `label`, `customers`; ko'p mijozdan kamga), `acquisition[]` (`kind`: `organic`, `referral`,
  `campaign`, `store_link`; `customers`, `gmv`; to'rttasi ham doim bor).
- `collecting: false` (`analytics.customers.enabled` o'chiq) — o'sha shakl, hammasi nol, so'rov jamlanmani o'qimaydi.

### `GET /admin/metrics/cohorts?months=12&segment=all&campaign_id=` (T4, 15-qadam)

Kogorta jadvali: mijozlar birinchi yetkazilgan buyurtmasining Toshkent oyi bo'yicha guruhlanadi, so'nggi `months` kogorta
(3…24). `segment`: `all` (standart), `organic`, `referral`, `store_link`, `campaign` (bunda `campaign_id` majburiy, javobdagi
`campaign` = `{id, name}`; boshqa segmentda `null`). Dizaynning `CohortSegmentKind` ro'yxatiga `store_link` ham kiritilgan
(jamlanma shu segmentni yozadi). `cohorts[]` (eskisi birinchi; segmentda mijozi yo'q oylar tushirib qoldiriladi): `cohort`
(`YYYY-MM`), `customers` (kogorta hajmi), va uzunligi `months` bo'lgan ro'yxatlar — indeks k = k oydan keyin: `retention[k]`
(kogortaning k-oyda buyurtma berganlar ulushi, foiz; 0-oy `"100.0"`), `ltv_gmv[k]`, `ltv_commission[k]` (kogortaning k-oygacha
yig'ilgan GMV / komissiyasi ÷ hajmi). Hali boshlanmagan oy — `null`. `collecting: false` — `cohorts: []`.

`GET /admin/exports/cohorts?months&segment&campaign_id` — o'sha jadval `.xlsx` da (varaq "Kogorta": kogorta oyi, oy raqami,
mijozlar, buyurtmalar, GMV, qaytish %, komissiya; har bir kogorta × oy bitta qator). Shaxsiy ma'lumot yo'q; `export` va
`finance.view` yoki `stores.view` kerak; jurnalga `admin.exports.cohorts` yoziladi. Qaytish % = oy raqami 0 dagi mijozlar
soniga nisbatan (0-oy katagi yo'q kogorta tushirib qoldiriladi); `segment=campaign` bo'lsa ma'lumot varag'ida kampaniya nomi
ham bor; `campaign_id` 2147483647 dan oshsa — 422. `GET /admin/metrics/customers` javobi 120 soniya keshlanadi;
`computed_at` — kogorta jamlanmasining (`platform_cohort_stats`) oxirgi hisoblangan vaqti.
<!-- /T4, 15-qadam -->

### Excel eksport (`GET /admin/exports/...`)

Har bir endpoint ro'yxatning **o'sha filtrlarini** oladi (sahifalashsiz) va `.xlsx` fayl qaytaradi (`Content-Disposition`:
`rizqim-<ro'yxat>-YYYYMMDD-HHMM.xlsx`). `X-Export-Rows` — qatorlar soni, `X-Export-Truncated: 1` — ro'yxat chegarada kesilgan.

| Endpoint | Filtrlar (ro'yxatniki) | Ko'rish ruxsati |
|---|---|---|
| `/exports/orders` | `status`, `channel`, `region_id`, `store_id`, `sla`, `from`, `to`, `q` | `orders.view` |
| `/exports/stores` | `q`, `status`, `region_id`, `health`, `plan`, `debt`, `next_contact` | `stores.view` |
| `/exports/store-applications` | `stage`, `assignee_id`, `source`, `q` | `stores.view` |
| `/exports/finance/payouts` | `status`, `store_id` | `finance.view` |
| `/exports/finance/topups` | `status`, `provider`, `store_id`, `stuck` | `finance.view` |
| `/exports/finance/balances` | `filter`, `q` | `finance.view` |
| `/exports/pos/invoices` | `status`, `store_id`, `period`, `dunning`, `q` | `subscriptions.manage` yoki `finance.view` |
| `/exports/pos/devices` | `state`, `type`, `terminal`, `store_id`, `outdated`, `q` | `devices.view` |
| `/exports/audit-logs` | `actor_id`, `action`, `store_id`, `subject_type`, `subject_id`, `from`, `to`, `q` | `audit.view` |
| `/exports/cohorts` (T4, 15-qadam) | `months`, `segment`, `campaign_id` (kogorta ekranining filtrlari) | `finance.view` yoki `stores.view` |
| `/exports/campaigns` (T4, 17-qadam) | `from`, `to` (majburiy, ko'pi bilan 366 kun), `store_id`, `channel` — kampaniyalar hisobotining filtrlari; varaq "Kampaniyalar": har kampaniya bir qator (yangisi birinchi), hisobotning JAMI ustunlari. Mijoz jamlanmasi o'chiq yoki ishlamagan bo'lsa GMV / komissiya (30 kun, hammasi) kataklari bo'sh va "Ma'lumot" varag'ida `pul` izohi bor. Jurnal yozuvidagi `filters`: `from`, `to` (`YYYY-MM-DD`, o'z holicha — sana telefon kabi niqoblanmaydi; bu hamma eksportlarga tegishli), `timezone`. Shaxsiy ma'lumot yo'q | `marketing.view` |

(Oylik daromad hisoboti eksporti avvalgidek: `GET /admin/finance/reports/monthly/export`.)

Qoidalar (hammasi uchun bitta yordamchi, `App\Services\Admin\Export\XlsxExporter`):

- **Oqim bilan yoziladi** (ro'yxat 1000 qatordan sahifalab o'qiladi, xotira o'smaydi) va **eng ko'pi 50 000 qator**
  (`admin.export.max_rows`). Ro'yxat uzun bo'lsa fayl buni aytadi: ma'lumotlar tagida va "Ma'lumot" varag'ida
  "Ro'yxat 50 000 qatordan keyin kesildi: filtrni toraytiring".
- **Formula in'ektsiyasi yo'q:** har bir matn katagi satr katagi (`=HYPERLINK(...)` kabi matn formulaga aylanmaydi); summalar va sonlar —
  son (Excel yig'a oladi). Vaqt — Toshkent vaqti (`YYYY-MM-DD HH:MM:SS`).
- **Telefon raqamlari** `AdminPii` qoidasi bilan: `pii.view`siz — yashirin (`+998 90 *** ** 67`); `pii.view` bilan — to'liq, va butun fayl
  uchun **bitta** `admin.pii.revealed` yozuvi. Karta raqami eksportda **hamisha** yashirin.
- **Jurnalga yoziladi:** `admin.exports.<ro'yxat>` (`orders`, `stores`, `store_applications`, `finance_payouts`, `finance_topups`,
  `finance_balances`, `pos_invoices`, `pos_devices`, `audit_logs`) — kim, qaysi ro'yxat, filtrlar (qidiruvdagi telefon yashiriladi),
  qatorlar soni, `truncated`, `phones_shown`, IP.
- Bir xodim daqiqasiga 10 tagacha eksport boshlay oladi (`admin.export.per_minute`, 429).
- Boshqaruv markazi proksisi (`platform/admin/src/lib/server/proxy.ts`) fayl yuklash yo'llari (`exports/*`, oylik hisobot, hujjat/rasm) uchun
  backend javobini 300 s gacha kutadi (boshqa so'rovlar 20 s); tashqi TLS proksining `proxy_read_timeout` i ham shuncha bo'lishi kerak.
- Fayl 2 varaqdan iborat: ma'lumot (sarlavhalar qalin) va "Ma'lumot" (ro'yxat nomi, vaqt, kim, qatorlar, filtrlar).

### Migratsiya va testlar

`2026_11_06_400100_add_metrics_indexes` — `store_status_logs (store_id, id)` va `audit_logs (model_type, model_id)` indekslari.
Testlar: `tests/Feature/AdminMetrics` (MRR, harakat, churn, GMV, konversiya, ruxsatlar; eksport: har ro'yxat, filtrlar, yashirish,
formula, kesish, jurnal, throttle). Veb: `components/metrics`, `components/ExportButton.tsx`, `e2e/metrics.spec.ts`.


## Bugungi menyu, kompleks va partiya hisobi (P6-15)

To'liq tavsif: [MENU.md](MENU.md) §12. Hammasi `/api/v1` ostida, `Authorization: Bearer`; modulga bog'liq yo'llar filialning formatida
modul yoqilmagan bo'lsa 403 `{code: "module_disabled", data: {module}}` beradi.

| Yo'l | Modul | Ruxsat | Qisqacha |
|---|---|---|---|
| `GET /owner/daily-menu` | `daily_menu` | `menu.view` yoki `menu.manage` | `branch_id`, `date` → `{date, business_date, enforced, set, product_ids, previous_date, products[]}` |
| `PUT /owner/daily-menu` | `daily_menu` | `menu.manage` yoki `stoplist.manage` | `{branch_id, date?, product_ids[]}` — kunning menyusi |
| `POST /owner/daily-menu/copy` | `daily_menu` | shu | `{branch_id, date?, from_date?}` — kechagisini nusxalash |
| `PUT /owner/daily-menu/rotation` | `daily_menu` | `menu.manage` (istalgan filial) yoki `stoplist.manage` (faqat o'z filiali; boshqa filial 403) | `{branch_id, product_ids[]}` — shu filialda qaysi taomlar kunlik (filial bo'yicha, boshqa filialga tegmaydi; javob `{branch_id, product_ids}`) |
| `GET/POST /owner/meal-sets`, `PUT/DELETE /owner/meal-sets/{id}` | `combo_meal` | o'qish `menu.view`, yozish `menu.manage` | kompleks: `{product_id, parts[{variant_id, quantity?, label?}], is_active?}` |
| `GET/POST /owner/batch-plans`, `DELETE /owner/batch-plans/{id}` | `batches` | `batches.manage` | keyingi partiya: `{branch_id?, product_id, product_variant_id?, time (HH:MM) \| planned_at, quantity?, label?}`; GET javobida `modules` |
| `POST /owner/batches/{id}/write-off` | `batch_writeoff` | `batches.manage`; P6-19: terminalda kassir menejerning `approval_token` i bilan (tasdiqsiz — 403 `approval_required`, `data.permission: batches.manage`; bir marta, 60 soniya, shu terminal va uning filiali; 422 bilan rad etilgan chiqarish tokenni sarflamaydi) | `{quantity, reason, note?, close?, approval_token?}`, `Idempotency-Key`; javobda `write_off.approved_by` (tasdiqlagan menejer yoki `null`) |
| `GET /owner/batch-writeoffs` | `batch_writeoff` | `batches.manage` yoki `reports.view` | `branch_id`, `from`, `to` |
| `GET /owner/batch-yield` | `batches` | `reports.view` yoki `batches.manage` | `branch_id`, `from`, `to` (93 kungacha) |

Boshqa o'zgarishlar (hammasi qo'shimcha maydonlar):
- `GET /pos/bootstrap`: `daily_menu` (`{business_date, enforced, set, product_ids}` yoki modul yo'q bo'lsa `null`), `next_batches[]`,
  `meal_sets[{product_id, parts[]}]`.
- `GET /pos/catalog` va `GET /catalog/availability`: `availability.next_batches[]` (`{id, uuid, product_id, product_variant_id,
  planned_at, time, quantity, label}`); POS katalogida mahsulot va variantda `next_batch`, mahsulotda `set_parts`.
  Menyuda bo'lmagan kunlik taomlar `stopped.products` va `stop_list` da ("Bugungi menyuda yo'q").
- `GET /owner/batches`: har partiyada `written_off_quantity`; ochiqlari eng eskisi birinchi (bir taomda bir nechta bo'lishi
  mumkin). Ro'yxat yonida `last_yields[{product_id, product_variant_id, unit, quantity_produced, actual, started_at}]` — har
  taomning oxirgi bo'shab tugagan qozonidan haqiqatda chiqqani.
- `POST /owner/batches`: birinchi qozon ochiq bo'lsa ham 201 (avval 422 edi); shu taomning bo'sh va avvalgi kungi (ochilganiga
  12 soatdan oshgan) qozonlarini yopadi. `Idempotency-Key` ixtiyoriy, lekin yuboring: takror bosish ikkinchi qozon ochmasin.
  Shu xodimning xuddi shunday qozoni 60 soniya ichida takrorlansa va undan hali sotilmagan bo'lsa, javob — birinchisi (201).
- `POST /owner/batches/{id}/close {empty?: bool}`: `true` — "Tugadi": qoldiq 0 bo'lib yopiladi. Bo'lmasa avvalgidek.
- `POST /owner/batches/{id}/reopen` (`batches.manage`, `Idempotency-Key` ixtiyoriy): xato yopilgan qozonni o'z soni bilan qaytaradi;
  javob — ro'yxatdagi qator. Avvalgi biznes kun qozoni (ochilganiga 12 soatdan oshgan) — 422 `errors.batch`; ochiq qozon — o'zgarishsiz 200.
- `POST /owner/batches/{id}/adjust {quantity_left}`: endi `quantity_produced` ni oshirmaydi; `add` avvalgidek ikkalasini.
- `availability.batches[]` — taomga bitta qator (yig'indi, hali taomi bor eng eski qozonning `id` si).
- Buyurtma qatori (`/pos/orders`, `/staff/kitchen/tickets`): kompleks qatorida `set_parts[]`.
- X/Z hisobot (`shift.summary`, `/pos/shifts/{uuid}/x-report`): `batch_writeoffs {count, items[]}`.
- `menu.availability_changed` sababi: `daily_menu`, `batch_plan` (`items` bo'sh: qayta so'rang).
- Harakatlar jurnali: `menu.daily_menu_saved`, `menu.daily_rotation_saved`, `menu.meal_set_saved`, `menu.meal_set_deleted`,
  `menu.batch_planned`, `menu.batch_plan_canceled`, `menu.batch_written_off`.

## Kurslar, og'irlik, stolga olib kelish (P6-21, P6-25)

Qoidalar: [POS_SPEC.md](POS_SPEC.md) §16. Hammasi `/api/v1` ostida, POS o'zgarishlari `Idempotency-Key` (majburiy) va
buyurtma `version` i bilan, ofitsiant qoidasi (boshqa ofitsiantning buyurtmasi — menejer `approval_token`), audit va
`order.items_changed` hodisasi bilan. Modul o'chirilgan bo'lsa 403 `{code: "module_disabled", data: {module}}`.

| Yo'l | Modul | Ruxsat | Qisqacha |
|---|---|---|---|
| `POST /pos/orders/{uuid}/courses/{n}/send {version, approval_token?}` | — (kursli buyurtma doim yuboradi) | `orders.manage` | "N-kursni yuborish" (n 1–9): ushlab turilgan qatorlar sexlarga; yuboriladigan yo'q — 422 `nothing_to_send` (`data.course_no`); kurs raqami noto'g'ri — 422 `course_invalid`. Audit `pos.course_sent`, hodisa `change: sent` |
| `POST /pos/orders/{uuid}/items/{item}/weight {version, quantity, approval_token?}` | — (kutayotgan qator doim tortiladi) | `orders.manage`; qayta tortish — `orders.void_item` yoki menejer tasdig'i (403 `approval_required`) | haqiqiy og'irlik (kg/l, 3 kasrgacha, ≤ 999): narx va qoldiq shunga; `weight_status: weighed`, `weighed_by`, `weighed_at`. Oddiy qator — 422 `not_weighed_line`. Audit `pos.item_weighed` (avval/keyin `quantity`, `total_price`), hodisa `change: weighed` |
| `POST /pos/orders/{uuid}/table-label {version, table_label\|null, approval_token?}` | `table_service` | `orders.manage` | kassa buyurtmasining stol tablichkasi raqami (20 belgigacha; `null`/bo'sh — olib tashlash). Summalar qayta hisoblanadi (tablichka bilan buyurtma xizmat haqi qoidalarida `table_service`, tablichkasiz `takeaway`). Audit `pos.table_label_set`, hodisa `change: table_label` |
| `PATCH /owner/products/{id}/pos-service {quick_multipliers?, wait_minutes?, weight_mode?}` | `skewer_buttons` (×N va vaqt), `weight_later` (`weight_mode`) — do'konning kamida bitta filialida; tozalash (`null`) doim | `menu.manage` | ×N tugmalari (2–10, har biri bir marta, 9 tagacha, tartiblanadi), mangal vaqti (0–240 daq), `weight_mode` `raw`\|`cooked` (faqat kg/l, qozonsiz taom — aks holda 422). Faqat yuborilgan maydon o'zgaradi. Javob `{product_id, quick_multipliers, wait_minutes, weight_mode}`. Audit `menu.product_pos_service_updated` |

Mavjud endpointlarga qo'shimchalar:
- `POST /pos/orders` va `POST /pos/orders/{uuid}/rounds`: qatorda `course_no` (1–9, modul `courses`; keyingi kurs avtomatik
  `fire_mode: hold`) va `awaiting_weight` (`true|false`; berilmasa mahsulotning `weight_mode` i hal qiladi; modul
  `weight_later`; dona yoki qozon taomiga aniq `true` — 422 `items.N.awaiting_weight`); ochishda `table_label` (modul
  `table_service`).
- Buyurtma (`GET /pos/orders/{uuid}` va har o'zgarish javobi): `table_label`, `courses[{course_no, status: held|sent|ready|served,
  items, sent, ready, served}]`, `weight_pending` (og'irligi kutilayotgan qatorlar soni); qatorda `course_no`,
  `weight_status` (`awaiting|weighed|null`), `weight_basis` (`raw|cooked|null`), `weighed_by {id, name}`, `weighed_at`.
  Ochiq buyurtmalar ro'yxati (`GET /pos/orders`): `table_label`.
- Schyot: `POST /pos/orders/{uuid}/bills` va `POST /pos/bills/{uuid}/print` og'irligi kutilayotgan qator bor ekan —
  409 `weight_pending` (`data.items[{id, name}]`). To'langan schyotning nusxasi bunga qaramaydi.
- `GET /staff/kitchen/tickets`: chiptada `table_label`; POS qatorida `course_no`, `weight_status`, `wait_minutes`.
- POS katalogi (`GET /pos/catalog`, `GET /catalog?channel=pos_*`): mahsulotda `quick_multipliers` (`list<int>|null`),
  `wait_minutes`, `weight_mode` (faqat filialning `weight_later` moduli yoqiq bo'lsa, aks holda `null`; internetsiz kassa
  ham qatorni faqat bootstrap modullarida `weight_later` bo'lsa "tortiladi" qiladi).
- Kursning hali pishayotgan oxirgi qatori o'chirilsa (`POST /pos/orders/{uuid}/items/{item}/void`) va qolgan qatorlar
  tayyor bo'lsa, `order.course_ready` bir marta keladi.
- `POST /pos/sync`: `order.open` / `order.round` qatorlarida `course_no`, `awaiting_weight`; `order.open` da `table_label`;
  yangi amallar `order.course_send`, `order.weight` (yuqoridagi "Internetsiz rejim" jadvali). Kurs moduli o'chiq bo'lsa
  oflayn qatorning kursi tashlab yuboriladi (sotuv rad etilmaydi).
- Real-time: `order.course_ready` (8-bo'lim).
- `PosModule` kalitlari (2-to'lqin, `GET /owner/pos/format` `module_rows`): `courses`, `tips`, `staff_pay`, `guest_split`,
  `waiter_transfer`, `hostess`, `table_booking`, `skewer_buttons`, `weight_later`, `table_service`, `service_charge_rules`.

## Xizmat haqi qoidalari va choy puli (P6-22)

Qoidalar, hisob va yaxlitlash: [POS_SPEC.md](POS_SPEC.md) §18. Hammasi `/api/v1` ostida. Egasining yo'llari PIN sessiyasidan
emas; filialga biriktirilgan xodim faqat o'z filialida. Modullar faqat sozlashni yopadi (`pos.module:service_charge_rules`,
`pos.module:tips` → 403 `module_disabled`): o'qish, hisobot, tuzatish va umumiy pulni bo'lish so'ramaydi. Pul — o'nlik satr, sanalar —
biznes kun `YYYY-MM-DD`.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /owner/pos/service-charge-rules?branch_id` | `settings.manage` | `{branch_id, enabled, locked, order_types[{key, label}], rows[{branch_id, hall_id, hall_name, service_charge_percent, service_charge_channels, place_fee_amount, place_fee_mode, rules{by_order_type{hall, table_service, takeaway}, large_group_min_guests, large_group_percent, cover_amount}, notice, notice_preview}]}` — do'kon, filial va zallar qatorlari |
| `PUT /owner/pos/service-charge-rules {branch_id, hall_id?, by_order_type?, large_group_min_guests?, large_group_percent?, cover_amount?, notice?}` | `settings.manage` + modul `service_charge_rules` | butun to'plam yuboriladi; foiz 0–30, guruh 2–500 (ikkalasi birga), kuver ≥ 0, e'lon ≤ 300. Qatori yo'q filial/zal uchun amaldagisidan yangi qator. Stolovaya — 422 `service_charge_locked`. Audit `settings.service_charge_rules_changed` |
| `GET /owner/pos/tips/settings?branch_id` | `settings.manage` | `{settings{branch_id, enabled, mode, pool_rule, pool_period, roles[], role_weights{}, updated_at}, options{modes, pool_rules, pool_periods, roles}}` |
| `PUT /owner/pos/tips/settings {branch_id, mode?, pool_rule?, pool_period?, roles?, role_weights?}` | `settings.manage` + modul `tips` | `mode`: personal\|pool; `pool_rule`: equal\|hours\|sales\|role_weights; `pool_period`: day\|shift; `roles` ≥ 1 (ega emas); vazn 0,01–100. Yuborilgani o'zgaradi. Audit `settings.tips_changed` |
| `GET /owner/pos/tips?branch_id&from&to` | `reports.view` | hisobot (≤ 92 kun, standart bugun): `{totals, by_day[{business_date, amount, personal, pool, cash, card, qr, distributions[], undistributed}], by_staff[{staff_id, name, role, personal, pool_share, pool_share_closed, total}], undistributed, staff[]}` |
| `GET /owner/pos/tips/entries?branch_id&from&to&staff_id` | `reports.view` | choy pullari (yangisi birinchi, 500 tagacha, `truncated`): har biri `{uuid, method, source, amount, original_amount, mode, staff, holders[], business_date, order_uuid, bill_uuid, payment_uuid, shift_uuid, recorded_by, closed, corrections[], created_at}` |
| `POST /owner/pos/tips/{uuid}/corrections {amount?, mode, staff_id?, reason}` | `tips.manage` | tuzatish (sabab majburiy). 409 `tips_period_closed`; 422 `nothing_to_correct`, `staff_not_found`. Audit `pos.tip_corrected` |
| `GET /owner/pos/tips/distributions?branch_id&from&to` | `reports.view` | `{pool_period: day\|shift` (filialning hozirgi davri)`, distributions[]}` — umumiy pul bo'linishlari: `{uuid, business_date, shift_uuid, rule, roles, role_weights, pool_amount, tips_count, distributed, status: open\|closed, computed_at, closed_at, closed_by, manual_participants, lines[{staff_id, name, role, basis, amount}]}` |
| `POST /owner/pos/tips/distributions {branch_id, business_date, shift_uuid?, participants?[{staff_id, minutes?}]}` | `tips.manage` | hisoblash/qayta hisoblash (saqlanadi). `pool_period` majburiy: `day` — `shift_uuid` berilmaydi (422 `tips_pool_period_day`), `shift` — berilishi shart (422 `tips_pool_period_shift`); bir sanada kunlik va smena bo'linishi birga bo'lmaydi (409 `tips_pool_period_conflict`). `participants`: filial xodimlari, roli sozlamadagi `roles` dan (422 `staff_not_found`, `staff_not_in_pool` + `data.staff_ids`); chaqiruvchi o'zini qo'sha olmaydi, egadan boshqa (403 `tips_pool_self`). 409 `tips_distribution_closed`, `tips_distribution_busy` (bir vaqtda ikki birinchi hisob: qayta urining); 422 smena boshqa kunniki. Audit `pos.tips_distribution_computed` (`participants`, `shares`) |
| `POST /owner/pos/tips/distributions/{uuid}/close` | `tips.manage` | muzlatish. 409 `tips_distribution_stale` (`data.pool_amount`), `tips_distribution_unassigned` (umumiy pul musbat, oladigan xodim yo'q: `data.pool_amount`, `data.distributed`), `tips_distribution_closed`. Ish haqi umumiy puldan ulushni faqat yopilgan bo'linishdan oladi. Audit `pos.tips_distribution_closed` |
| `GET /pos/tips?shift_uuid` | `orders.view` | smena (standart — terminalning ochiq smenasi, yo'q bo'lsa bugungi biznes kun) choy pullari: `{shift_uuid, business_date, own_only, summary, tips[]}`; `tips.manage`/`pos.close_shift`/`reports.view` yo'q xodim (ofitsiant) — faqat o'ziniki va o'z ulushi (`amount`/`original_amount` — ulushi, `staff` — o'zi, `holders`/`corrections` faqat o'ziniki, `by`/`approved_by`/`recorded_by` — `null`) |
| `POST /pos/tips/{uuid}/corrections {amount?, mode, staff_id?, reason, approval_token?}` | `tips.manage` yoki menejer tasdig'i (`tips.manage` endi tasdiqlanadigan ruxsat) | `Idempotency-Key` majburiy. Xatolar egasinikidek, 403 `approval_required`. `amount` olingan summadan oshmaydi (422 `tip_correction_too_high`, `data.original_amount`; egasining yo'lida ham); kutilgan naqdni o'zgartirmaydi |

Mavjud endpointlarga qo'shimchalar:
- `POST /pos/bills/{uuid}/payments`: `tenders[].tip_amount` (naqd, karta, QR; naqdda `tendered_amount` to'lov + choy pulini
  qoplashi kerak, aks holda 422 `tendered_too_small`), `tenders[].tip_from_change` (naqd, `tendered_amount` bilan), `tip_staff_id`.
  422 `tip_tender_invalid`, `tip_invalid`, `tip_from_change_invalid`, `tip_staff_not_found`; modul yo'q — 403 `module_disabled`.
  Buyurtma ofitsiantidan boshqa `tip_staff_id` (shaxsiy rejim): filialning choy puli rollaridan (422 `tip_staff_not_eligible`)
  va `tips.manage` yoki `tip_approval_token` (menejer tasdig'i, `tips.manage`; nasiya bo'lmasa `approval_token` ham o'tadi) —
  aks holda 403 `approval_required` (`data.permission: tips.manage`), pul olinmasdan.
- Schyot (`BillPresenter::BILL`): `tips_amount`, `tips[]`, `service_charge_notice`; to'lov: `tip_amount` (`amount` ga kirmaydi).
- Buyurtma `charges`: `service_charge_rule` (base\|order_type\|large_group\|none), `place_fee_kind` (place_fee\|cover),
  `service_charge_notice`. E'lon: egasining o'z matni, bo'lmasa qoidalardan avtomatik matn — faqat
  `service_charge_rules` moduli yoqiq bo'lsa; modulsiz filialda (choyxona) o'z matni yo'q bo'lsa `null` (schyot va
  bootstrap `offline.fees[].service_charge_notice` ham).
- X/Z (`ShiftReport`): `tips {count, amount, by_method[], personal, pool, unassigned, by_staff[], corrections}`,
  `cash.tips`, `cash.tip_payouts` (`cash.wages` endi choy puli chiqimisiz).
- `POST /pos/shifts/{uuid}/cash-movements`: `wage` kategoriyalariga `tips` (choy pulini xodimga berish): `tips.manage` yoki
  menejer tasdig'i `approval_token` (`tips.manage` uchun; bir marta, `pos.cash_in_out` o'rniga ham o'tadi; yo'q bo'lsa 403
  `approval_required`, `data.permission: tips.manage`). 409 `tip_payout_exceeds_tips` (`data.available`: smenaning naqd choy
  puli − shu smenadan berilgan), `tip_payout_exceeds_owed` (`data.owed`: xodimning shu biznes kundagi shaxsiy naqd choy puli +
  yopilgan umumiy puldan ulush − berilgani).
- Bank terminali (`rizqim_breakdown`): `tips`; karta tranzaksiyasi summasi to'lov + choy puli.
- `GET /owner/service-fees`: har qatorda `service_charge_rules`, `service_charge_notice`.
- `GET /pos/bootstrap`: `tips {enabled, mode, pool_rule, pool_period, roles[]}` (`roles` — choy puli beriladigan rollar).
- `POST /pos/sync` `bill.pay`: `tenders[].tip_amount`, `tip_staff_id` (har doim yoziladi; `tendered_amount` choy pulini
  qoplamasa faqat qaytim yozilmaydi; noma'lum, roli mos bo'lmagan yoki tasdiqsiz boshqa xodim — buyurtma ofitsiantiga),
  `waiter_id` (ixtiyoriy: kassa ko'rgan buyurtma ofitsianti — schyot `waiter_id` va standart shaxsiy choy puli unga; yo'q yoki
  filial xodimi bo'lmasa — hozirgi ofitsiant).
- Ruxsat: `tips.manage` (menejer, ega). Migratsiyalar: `2026_11_12_200100` (`service_fee_settings.service_charge_rules`,
  `service_charge_notice`), `200200` (`pos_tip_settings`), `200300` (`pos_tips`), `200400` (`pos_tip_distributions`,
  `pos_tip_distribution_lines`).

## Ish haqi qoidalari (P6-23)

Qoidalar va hisoblash: [POS_SPEC.md](POS_SPEC.md) §17. Hammasi `/api/v1` ostida; modul `staff_pay` (yo'q bo'lsa 403
`module_disabled`; yozuv uuid bilan so'ralsa — yozuvning o'z filiali tekshiriladi). Egasining yo'llari PIN sessiyasidan emas;
filialga biriktirilgan xodim faqat o'z filialida. Pul — o'nlik satr, sanalar — biznes kun `YYYY-MM-DD`, vaqtlar — ISO 8601.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /owner/staff-pay/rules?branch_id` | `staff_pay.view` yoki `.manage` | `{branch, period, period_label, periods[], sales_attribution, sales_attribution_label, sales_attributions[], component_types[], guarantee_modes[], guarantee_per[], percent_bases[], event_types[], roles[], staff[{id, name, role, role_label, branch_id}], rules[]}` |
| `PUT /owner/staff-pay/settings {branch_id, period?, sales_attribution?}` | `staff_pay.manage` | o'zgaradiganini yuboring (kamida bittasi, aks holda 422). Davr: `day` \| `week` \| `half_month` \| `month`. `sales_attribution` (stol boshqa ofitsiantga o'tganda sotuv kimniki, POS_SPEC §17.3): `at_payment` (standart — to'lov paytidagi ofitsiant, `order_bills.waiter_id`) \| `current_waiter` (stolning oxirgi ofitsianti). Javob `{period, period_label, sales_attribution, sales_attribution_label}`. Audit `staff_pay.settings_changed` |
| `POST /owner/staff-pay/rules {branch_id, user_id \| role, effective_from, components[], note?}` | `staff_pay.manage` | qoida versiyasi; shu sanadan versiya bor — 422 `effective_from`. Qism: `{type, ...}` — `shift_rate {amount}`, `hourly_rate {amount}`, `sales_percent {percent}`, `service_charge_percent {percent}`, `guarantee {amount, per: shift\|period, mode: max\|plus, percent, base: sales\|service_charge}`, `event_rate {amount, event_types[]}`, `tips {}`; summa 0–100 000 000, foiz 0–100 (2 xona), tur bir marta, 10 tagacha. Audit `staff_pay.rule_created` |
| `PUT /owner/staff-pay/rules/{uuid} {effective_from?, components?, note?}`, `DELETE /owner/staff-pay/rules/{uuid}` | `staff_pay.manage` | Audit `staff_pay.rule_changed`, `staff_pay.rule_deleted` |
| `GET /owner/staff-pay/work-sessions?branch_id&from&to&user_id` | `staff_pay.view` yoki `.manage` | ish vaqtlari (standart oxirgi 7 kun, 500 tagacha): `{uuid, user_id, user_name, business_date, clock_in_at, clock_out_at, abandoned, open, minutes, source: pin\|manual, note}` |
| `POST /owner/staff-pay/work-sessions {branch_id, user_id, clock_in_at, clock_out_at?, reason}`, `PUT …/{uuid} {clock_in_at, clock_out_at?, reason}`, `DELETE …/{uuid} {reason}` | `staff_pay.manage` | ≤ 24 soat, ustma-ust emas, kelajakda emas (422). Audit `staff_pay.session_added/_corrected/_removed` |
| `GET /owner/staff-pay/statements?branch_id&from&to&status&limit` | `staff_pay.view` yoki `.manage` | hisob-kitoblar (yangi davr birinchi): `{uuid, period, period_from, period_to, status, gross_total, payable_total, paid_total, lines_count, warnings[], …}` |
| `POST /owner/staff-pay/statements {branch_id, date?}` | `staff_pay.manage` | `date` tushgan davr uchun qoralama (standart — bugungi biznes kun); 409 `statement_exists` / `statement_overlaps` (`data.statement_uuid`). `Idempotency-Key` ixtiyoriy |
| `GET /owner/staff-pay/statements/{uuid}` | `staff_pay.view` yoki `.manage` | `lines[{uuid, user_id, user_name, role, metrics{shifts, minutes, bills, sales, service_charge, events, tips, uncounted_sessions, rules[], own_rule}, components[{type, label, rule_uuid, days, quantity, rate, base, amount, detail}], gross, advances, tips_paid, adjustment, adjustment_reason, payable, paid, paid_at, paid_method, paid_note, cash_movement_id}]`, `open_shifts[{uuid, device_name, business_date, opened_at, expected_cash}]` |
| `POST /owner/staff-pay/statements/{uuid}/recompute`, `…/close`, `…/reopen {reason}`, `DELETE …/{uuid}` | `staff_pay.manage` | qoralamani qayta hisoblash, yopish (oxirgi hisob + muzlatish); qayta ochish — yopilgan va to'lovsiz; o'chirish — faqat qoralama. 409 `statement_not_draft`, `statement_not_closed`, `statement_has_payments` |
| `PUT /owner/staff-pay/statements/{uuid}/lines/{line} {adjustment, reason?}` | `staff_pay.manage` | qoralama qatoriga ± tuzatish (0 dan farqli bo'lsa sabab majburiy, 422 `adjustment_reason_required`) |
| `POST /owner/staff-pay/statements/{uuid}/lines/{line}/pay {method: cash_drawer\|other, shift_uuid?, note?}` | `staff_pay.manage` (+ kassa uchun `pos.cash_in_out`) | yopilgan qatorni bir marta to'lash; `cash_drawer` — filialning ochiq smenasida `wage`/`payroll` chiqimi (409 `not_enough_cash`), `other` — faqat belgi. `Idempotency-Key` **majburiy** (428). 409 `statement_not_closed`, `line_already_paid`; 422 `nothing_to_pay`, `shift_not_found`. Audit `staff_pay.line_paid` |
| `GET /pos/clock` | har terminal roli | `{session \| null, today_minutes, business_date}` — o'z ish vaqti |
| `POST /pos/clock/in`, `POST /pos/clock/out` | har terminal roli, PIN sessiyasi (aks holda 403 `terminal_required`) | `Idempotency-Key` majburiy. 409 `already_clocked_in`, `not_clocked_in`. Audit `staff_pay.clock_in/_out` (`staff_pay.session_abandoned`) |

Mavjud endpointlarga qo'shimchalar:
- `GET /pos/bootstrap`: `staff_pay` — `{clock: true, session: {uuid, business_date, clock_in_at} | null}`; modul yo'q — `null`.
- `POST /pos/shifts/{uuid}/cash-movements`: `wage` kategoriyasi `payroll` (hisob-kitob to'lovi) faqat qatorni to'lash bilan
  yoziladi; qo'lda — 422 `movement_category_reserved`. Hech bir qatorga bog'lanmagan eski `payroll` chiqimi avans.
- Hisob-kitob qatori: `tips_paid` — davrda kassadan berilgan choy puli (`wage`/`tips`), qoidada `tips` qismi bo'lsa
  ayriladi: `payable = gross − advances − tips_paid + adjustment` (qism yo'q bo'lsa 0). Migratsiya `2026_11_13_110100`.
- Ishdan ketgan xodim: davrda ishlagan bo'lsa qatori bor (`user_name`, `role` — o'sha paytdagi, `staff_departures`, migratsiya
  `2027_01_15_171000`), `…/pay` kassadan ham ishlaydi; umumiy choy puli bo'linishi va `wage`/`tips` chiqimi ham shunday.
- Davrda roli o'zgargan xodim: bitta qator, `components` da har rolning qismlari, `detail` "Ofitsiant, 01.11–09.11: 5% × …" ko'rinishida;
  `role` — oxirgisi. Rollaridan birining qoidasi bo'lmasa, qatori bo'lsa ham `warnings` da `no_rule`. Migratsiya `2027_01_15_195100`
  (`staff_departures.changed_to`). Maydonlar o'zgarmagan.
- Ruxsatlar: `staff_pay.view` (ega, menejer), `staff_pay.manage` (ega; boshqa rolga berilishi mumkin).
- Migratsiyalar: `2026_11_12_300100` (`staff_pay_settings`, `staff_pay_rules`), `300200` (`staff_work_sessions`, bitta ochiq
  ish vaqti uchun qisman unikal indeks), `300300` (`staff_pay_statements`, `staff_pay_statement_lines`).
- Egasining qarori (30.10.2026): `order_bills.waiter_id` — schyot to'lovlar uni qoplagan paytdagi buyurtma ofitsianti (to'lovsiz
  yopilgan schyotda — fiskal chek chiqqan paytdagisi). Migratsiyalar `2026_11_13_100100` (ustun; eski to'langan schyotlarga
  buyurtmaning ofitsianti yoziladi), `100200` (`staff_pay_settings.sales_attribution`, standart `at_payment`). Choy puli
  qozonining `sales` qoidasi ham shu sozlamaga amal qiladi.

## Hostes, ofitsiantni almashtirish va stol broni (P6-24, P6-26)

Qoidalar: [POS_SPEC.md](POS_SPEC.md) §19. Hammasi `/api/v1` ostida. POS o'zgarishlari `Idempotency-Key` bilan (majburiy, 428),
yozuvning yoki buyurtmaning `version` i bilan (eskirgan — 409), audit va real-time hodisa bilan. Modul o'chiq bo'lsa 403
`{data: {reason: "module_disabled", module}}` (tarifda yo'q — `plan_feature_missing`). Terminal PIN sessiyasi yoki oddiy
kirish; boshqa filial yoki do'konning yozuvi — 404.

| Yo'l | Modul | Ruxsat | Qisqacha |
|---|---|---|---|
| `POST /pos/orders/{uuid}/transfer {version, waiter_id, reason?, approval_token?}` | `waiter_transfer` | `orders.transfer` (yolg'iz o'zi yetadi) yoki `orders.manage` + menejerning `orders.transfer` uchun `approval_token` i | ochiq stolni boshqa ofitsiantga berish. Javob — buyurtma. 404 `waiter_not_found` (filialning faol ofitsianti emas), 422 `same_waiter`, `not_hall_order`, `order_closed`, 403 `approval_required` (`data.permission: orders.transfer`). Audit `pos.order_transferred`, hodisalar `order.transferred`, `order.items_changed` (`waiter_changed`) |
| `POST /pos/orders/{uuid}/items/{item}/seat {version, seat_no, approval_token?}` | `guest_split` | `orders.manage`; ofitsiant qoidasi (`approval_token`) | qatorga mehmon raqami (1–500) yoki `null` (umumiy). Audit `pos.line_seat_changed`, hodisa `order.items_changed` (`seat_changed`) |
| `POST /pos/orders/{uuid}/bills {version, mode: "by_guest"}` | `guest_split` | `pos.take_payment` | mehmon bo'yicha schyotlar (har mehmonga bittadan, `seat_no`); 422 `no_seat_lines`. Boshqa turlar (`single`, `equal`, `items`) o'zgarishsiz |
| `GET /pos/waitlist?branch_id&date&status` | `hostess` | `hostess.manage` | filialning biznes kuni (standart bugun) yozuvlari kelish tartibida: `{branch_id, date, entries[], summary}` |
| `POST /pos/waitlist {guest_name, party_size, guest_phone?, quoted_wait_minutes?, note?, branch_id?}` | `hostess` | `hostess.manage` | mehmonni yozish (1–200 kishi; kutish 0–600 daq). 422 `phone_invalid` |
| `PATCH /pos/waitlist/{uuid} {guest_name?, guest_phone?, party_size?, quoted_wait_minutes?, note?, version?}` | `hostess` | `hostess.manage` | faqat kutayotgan yozuv (409 `entry_closed`); 409 `stale_version` (`data.version`) |
| `POST /pos/waitlist/{uuid}/notify {version?}` | `hostess` | `hostess.manage` | mehmon chaqirildi (`notified_at`); mehmonga hech narsa yuborilmaydi |
| `POST /pos/waitlist/{uuid}/seat {dining_table_id, open_order?, waiter_id?, version?}` | `hostess` | `hostess.manage` (+ `open_order` uchun `orders.manage`) | joylashtirish; `open_order: true` — stolda zal buyurtmasi ochiladi (`party_size` mehmon) va yozuvga bog'lanadi (`order_uuid`). 422 `table_not_found`; `open_order` bilan band xonaga 422 `table_occupied`, yopiq zonaga 422 `table_inactive`: yozuv navbatda qoladi |
| `POST /pos/waitlist/{uuid}/cancel {reason?, version?}`, `POST …/no-show {version?}` | `hostess` | `hostess.manage` | `canceled`, `no_show` |
| `PUT /pos/tables/{id}/state {state: cleaning\|free}` | `hostess` | `hostess.manage` yoki `tables.manage` | stolni "tozalanmoqda" deb belgilash / olib tashlash. Javob `{id, name, service_state, service_state_at}`. Audit `table.service_state_changed`, hodisa `table.state_changed` |
| `GET /owner/waitlist?branch_id&from&to&status` | `hostess` | `reports.view` | egaga ko'rinish (faqat o'qish): 31 kungacha, yangi birinchi, 500 tagacha; `guest_phone` doim `null`, `guest_phone_masked` bor |
| `GET /owner/branches/{id}/booking-rules`, `PUT …` | `table_booking` | `settings.manage` | stol broni qoidalari (POS_SPEC §19.4); PUT — faqat yuborilgan kalitlar, `null` bo'sh qilinadigan kalitni tozalaydi. Audit `settings.booking_rules_changed` |

`WaitlistEntry`: `{uuid, branch_id, business_date, guest_name, guest_phone, guest_phone_masked, party_size,
quoted_wait_minutes, note, status: waiting|seated|canceled|no_show, status_label, position (kutayotganda, 1 dan), waited_minutes,
dining_table_id, table_name, order_uuid, notified_at, seated_at, closed_at, version, created_at}`. `summary`: `{total,
waiting, seated, canceled, no_show, party_size_total, avg_quoted_wait_minutes, avg_seated_wait_minutes,
longest_waiting_minutes}`.

`booking-rules` javobi: `{branch_id, configured, table_slot_minutes, room_slot_minutes, tapchan_slot_minutes,
table_min_advance_minutes, room_min_advance_minutes, tapchan_min_advance_minutes, max_advance_days, deposit_mode: off|flat|per_guest,
deposit_mode_label, deposit_amount, deposit_from_guests, deposit_required_to_confirm, updated_at}`. Tekshiruv: slot 30–480
(xona/tapchan 30–1440), oldindan vaqt 0–1440 daq, kun 1–365, bo'nak summasi 0–99 999 999,99, mehmon 1–1000.

Mavjud endpointlarga qo'shimchalar:
- `POST /pos/bookings` va `PATCH /pos/bookings/{uuid}`: `skip_lead_time` (faqat ega/menejer uchun amal qiladi); qoidalar yoqilgan
  bo'lsa 422 `booking_too_soon` (`data.min_advance_minutes`, `earliest_at`), `booking_too_far`; tugash vaqtisiz bron joy turiga
  qarab muddat oladi; `confirm: true` yoki `POST …/confirm` — 409 `deposit_required` (`data.deposit_required`,
  `deposit_missing`). `POST …/deposits`: qoida bo'nak talab qilsa, bo'naklar yig'indisi yetguncha bron tasdiqlanmaydi.
- `GET /pos/bookings/{uuid}`: `deposit_required`, `deposit_missing` (o'nlik satr; qoida yo'q — `"0.00"`).
- Schyot (`GET /pos/orders/{uuid}/bills`, har o'zgarish javobi): `seat_no` (`by_guest` schyotida), `split_mode: "by_guest"`.
- Zal xaritasi (`GET /pos/floor`): stolda `service_state` (`cleaning` yoki `null`); `status` o'zgarmagan.
- `GET /pos/bootstrap`: `booking_rules` (yuqoridagi shakl; `table_booking` moduli yo'q — `null`); `user.permissions` da
  `orders.transfer`, `hostess.manage`.
- Xodim rollari: `hostess` (`POST /owner/staff`, `PUT /owner/staff/{id}/role`, `POST /owner/employees/invite`,
  `GET /owner/permissions` jadvali, admin `GET /admin/customers?role=hostess`).
- Menejer tasdig'i (`POST /pos/approvals`) bera oladigan ruxsatlarga `orders.transfer` qo'shildi.
- Real-time (`private-pos-branch.{id}`): `order.transferred` (`{order, version, table_ref, from_waiter_id, to_waiter_id}`; shu
  ma'lumot ikkala ofitsiantning `private-user.{id}` kanaliga ham ketadi), `waitlist.changed` (`{entry: {uuid, status,
  branch_id, version}}`), `table.state_changed` (`{table: {id, branch_id, service_state}}`). Hammasi faqat id va holat: ilova
  tegishli ro'yxatni qayta so'raydi.
- Migratsiyalar: `2026_11_12_400100` (`order_bills.seat_no`), `400200` (`dining_tables.service_state*`), `400300`
  (`pos_waitlist_entries`), `400400` (`branch_booking_rules`).

## KDS v2: sexlar, vaqt maqsadi, yig'ish ekrani, tayyorlash vaqti (P6-33)

Fast food va qahvaxona oshxonasi uchun ([POS_SPEC.md](POS_SPEC.md), "KDS v2"). Modullar: `kds_expo` — yig'ish ekrani va vaqt
maqsadlarini sozlash; `kds` — tayyorlash vaqti hisoboti. Choyxona sexlari va oshxona ekrani o'zgarmaydi.

**Sex turlari.** `kitchen_stations.kind` ga `grill`, `fryer` (fritur), `drinks` (ichimliklar), `barista`, `expo` (yig'ish)
qo'shildi; eskilari (`osh`, `mangal`, `salad_bar`, `tea`, `kitchen`, `other`) qoladi. `GET /owner/kitchen-stations` ning `kinds`
ro'yxati hammasini beradi. `expo` sexiga taom biriktirilmaydi: `PUT /owner/kitchen-station-routes` 422 (`station_id`); taomi bor
sexni `expo` ga aylantirish — 422 `station_has_routes`. Format shabloni (`POST /owner/pos/format/template`) fast food uchun
Grill (`grill`), Fritur (`fryer`), Ichimliklar (`drinks`), Yig'ish (`expo`), qahvaxona uchun Barista (`barista`) sexlarini
qo'shadi; filialda `kds_expo` bo'lsa ular tavsiya vaqti bilan keladi (grill 300, fryer 240, drinks 90, barista 180, expo 120
soniya).

**Vaqt maqsadi.** Sexning `target_seconds` (10–7200 soniya, `null` — yo'q; `expo` sexida — yig'ish vaqti) sex shaklida
(`POST`/`PATCH /owner/kitchen-stations`, `GET /pos/bootstrap` ning `stations`) keladi. Taomning o'z maqsadi sexnikidan ustun:
`products.kds_target_seconds`, do'kon bo'yicha (hamma filialda bir).
- **`GET /owner/kds/targets?branch_id=`** (`settings.manage`, PIN sessiyasidan emas) — `{branch_id, enabled, expo_scope,
  limits: {min, max}, stations: [{id, name, kind, kind_label, is_active, target_seconds, default_target_seconds}], products:
  [{product_id, name, category_id, target_seconds}]}` (`products` — o'z vaqti bor taomlar; `enabled` — filialda `kds_expo` bor;
  `expo_scope` — pastda, "Yig'ish").
- **`PUT /owner/kds/targets/products`** `{branch_id?, items: [{product_id, target_seconds|null}]}` (≤ 200) — taomning o'z vaqti;
  `null` uni olib tashlaydi (sex vaqti qaytadi). Javob — yuqoridagi sahifa. Jurnalda `kds.product_targets_updated`. Maqsad
  butun do'kon uchun bo'lgani sababli bitta filialga bog'langan foydalanuvchiga — 403 `data.reason = store_wide_only`
  (qo'yish ham, olib tashlash ham); `GET` ga ta'sir qilmaydi.

Maqsad qo'yish `kds_expo` siz — 403 `module_disabled` (stansiya `PATCH` ida ham); olib tashlash doim mumkin. Sex o'zgarishi
jurnalda avvalgidek (`pos.station_created`, `pos.station_updated`).

**Oshxona chiptasi** (`GET /staff/kitchen/tickets`, bump va recall javoblari). Har qatorda `target_seconds` (taomniki ?? sexniki ??
`null`) va `late`: qator pishayotgan bo'lsa `hozir − boshlangan > maqsad`, tayyor bo'lsa `ready_at − boshlangan > maqsad`;
maqsadsiz qator hech qachon kechikmaydi. Boshlangan — `sent_at` (POS), onlayn qatorda — buyurtma qabul qilingan vaqt. Onlayn
qatorning sexi — taomining hozirgi yo'naltirishi; onlayn qator bu maydonlarni faqat maqsadi bo'lsa oladi (aks holda P2-11 shakli
o'zgarmaydi). Chiptada yangi `assembly` (yig'ish ekrani; yig'ishdan o'tmaydigan buyurtmada `null`):
`{station_id, required: true, waiting, assembled_at, stations: [{station_id|null, name, kind|null, items_total, items_ready,
done}]}` — qaysi sex tayyor (qisman ko'rinish), `waiting` — hamma sex tayyor va hali yig'ilmagan.

**Yig'ish (expo).** Filialda `kds_expo` moduli va faol `expo` sexi bo'lsa, mijoz yoki kuryer kutadigan buyurtma (olib ketish,
yetkazish, onlayn olib ketish, zalda stolsiz kassa buyurtmasi; stoldagi zal buyurtmasi emas) oxirgi bump bilan `ready`
bo'lmaydi: u yig'ish ekranida kutadi (`preparing`, navbat raqami `preparing`). Qaysi buyurtma — filial sozlamasi `expo_scope`
(egasi qarori 03.11.2026; `branches.pos_settings.expo_scope`, ExpoScope): **`all`** (standart) — oshxona qatori bor har bir
buyurtma, bitta sexli ham; `multi_station` — faqat qatorlari ikki va undan ko'p sexda (sexsiz qator — yana bitta "sex": umumiy
printer) tayyorlangani (avvalgi qoida).
- **`PUT /owner/kds/expo-scope`** `{branch_id?, expo_scope: all|multi_station}` (`settings.manage`, PIN sessiyasidan emas,
  `billing.unlocked`; bitta filialga bog'langan foydalanuvchi — o'z filiali) — javob `GET /owner/kds/targets` sahifasi. Modulsiz
  ham saqlanadi (modul va expo sexi bo'lganda ishlaydi). O'zgarsa jurnalda `kds.expo_scope_changed` (`released_orders`).
  `multi_station` ga o'tganda yig'ishni kutayotgan bitta sexli buyurtma darhol `ready` bo'ladi (oxirgi bumpdagidek: raqam
  chaqiriladi, mijozga xabar) — expo ekranida qolib ketmaydi; `all` ga o'tganda pishayotgan buyurtmalar oxirgi bumpdan keyin
  yig'ishni kutadi. Noma'lum qiymat — 422 `expo_scope`. `PUT /owner/branches/{id}/pos-settings` va `PUT /owner/pos/format` uni
  o'zgarishsiz saqlaydi (ko'rsatmaydi ham).
- **`POST /staff/orders/{uuid}/assembled`** (`kitchen.manage`, `pos.module:kds_expo`; `Idempotency-Key` ixtiyoriy) — yig'ildi:
  `orders.assembled_at`/`assembled_by`; olib ketish, yetkazish va onlayn buyurtma `ready` bo'ladi (mijozga xabar, yetkazishda
  kuryerlar), raqam `ready` (`queue.ready` → raqamlar ekrani va mijoz ekrani). Avval to'langan (yopilgan) kassa buyurtmasining
  holati `delivered` qoladi, faqat raqami chaqiriladi. Javob — chipta; `kitchen.order_assembled` hodisasi (`{order, assembled:
  true, assembled_at, queue_number}`) xodim kanallariga. Qayta — 200, o'zgarishsiz. 422: `assembly_not_required` (`multi_station`
  da bitta sexli buyurtma, expo sexi yo'q — u oxirgi bump bilan tayyor bo'lgan), `stations_not_ready` (qator hali pishyapti yoki yuborilmagan),
  `kitchen_status` (buyurtma oshxonadan chiqqan). Modul o'chiq — 403 `module_disabled`.
- Qator qaytarilsa (recall) yoki yig'ilgandan keyin yangi qator tayyor bo'lsa yig'ish bekor bo'ladi (`assembled_at = null`,
  `kitchen.order_assembled` `assembled: false`): expo uni qayta yig'adi. Kassirning "Tayyor"i (`POST /pos/orders/{uuid}/ready`)
  avvalgidek oshxonani (expo bilan) chetlab o'tadi. To'lov, schyot, yopish, chek hech qachon kutmaydi.
- Modulsiz, expo sexisiz yoki `multi_station` da bitta sexli buyurtmada — avvalgi yo'l: hamma qator tayyor → `ready`.

**Tayyorlash vaqti hisoboti** — **`GET /owner/reports/kitchen-times?branch_id=&from=&to=&station_id=`** (`reports.view`,
`pos.module:kds`). Filialning biznes kunlari (`from`..`to`, `YYYY-MM-DD`, standart bugun, ko'pi bilan 31 kun; do'kon vaqt
mintaqasi, filial kun boshi — vaqtlar UTC da solishtiriladi). Davrda oshxonaga kelgan va `ready_at` bilan tayyor bo'lgan qatorlar
(o'chirilganlar hech qachon): vaqt = `ready_at − boshlangan` (POS: `sent_at`; onlayn: qabul qilingan). Har guruhda `count`,
`median_seconds`, `p90_seconds` (yaqin ikki rang orasida chiziqli — PostgreSQL `percentile_cont` kabi, butun soniyaga
yaxlitlangan; qatorsiz — `null`), `with_target`, `over_target` (vaqt > maqsad), `over_target_share` (foiz, bitta kasr, satr;
maqsadli qator yo'q — `null`). Javob: `summary`; `stations` (filial sexlari tartibida, sexsiz qatorlar oxirida `station_id: null`,
`name: "Sexsiz"`); `products` (eng ko'pi oldin); `hours` (mahalliy soat 0–23, hammasi 24 ta); `orders` — har buyurtma birinchi
qator kelgandan oshxona tugaguncha (yig'ilgan bo'lsa `assembled_at`, aks holda oxirgi `ready_at`); `expo` — davrda yig'ilgan
buyurtmalar, oxirgi qator tayyor bo'lgandan yig'ilguncha, expo sexi maqsadiga nisbatan (expo sexi yo'q yoki boshqa sex filtrida —
`null`). `station_id` qatorlarni toraytiradi (`orders` ni emas); boshqa filial sexi — 422. Maqsadlar hozirgisi bilan
hisoblanadi.

Migratsiya: `2026_11_14_200100` (`kitchen_stations.target_seconds`, `products.kds_target_seconds`, `orders.assembled_at`,
`orders.assembled_by`, `order_items.sent_at` indeksi).

**P6-39 tuzatishlari (fast food e2e topgan).** Oshxona chiptasida (`GET /staff/kitchen/tickets`, bump javoblari):
onlayn qator (Telegram, Mini App) ham `station_id` ni beradi — o'zining (kombo qismi) yoki taomining yo'naltirishi bo'yicha;
sex topilmasa P2-11 shakli o'zgarmaydi — shunda sex ekrani Telegram buyurtmalarining taomlarini ham ko'rsatadi. Chiptada yangi
`pickup` (`ScheduledPickup::present`: `{pickup_at, kitchen_fire_at, kitchen_fired_at, waiting, local_time}` yoki `null`).
Keyinroq vaqtga olingan onlayn buyurtmaning oshxona vaqti (`late`, `waiting_seconds`, tayyorlash vaqti hisoboti) qabul
qilingandan emas, oshxona vaqtidan (`kitchen_fire_at`, qabul undan keyin bo'lsa — qabuldan) sanaladi
(`KitchenTargets::orderStart`). Daqiqalik ish (`pos:fire-scheduled-pickups`) undan oldin pishib, berib bo'lingan onlayn
buyurtmaning raqamini `preparing` ga qaytarmaydi (faqat `kitchen_fired_at` yoziladi). `printers.port` endi butun son
(1–65535; avval PostgreSQL `smallint` 32767 dan kattasida 500 berardi), migratsiya `2026_11_14_500100`.

3-to'lqin tekshiruvi: `POST /user/profile` ismdagi boshqaruv belgilarini (CR, LF, TAB, ESC...) bitta bo'shliqqa almashtiradi
(ism yorliq va chekda chop etiladi); faqat boshqaruv belgilaridan iborat ism — 422 `name`. KDS ilovasi `waiting_seconds` ni
chiptadagi `pickup.kitchen_fire_at` (qabuldan kechroq bo'lsa) yoki qabul vaqtidan sanalgan deb oladi — serverning
`KitchenTargets::orderStart` qoidasi.

## Qadoq, 24/7 va olib ketish vaqti (P6-34)

docs/POS_SPEC.md "Qadoq, 24/7 va olib ketish vaqti". Modullar: `packaging`, `scheduled_pickup`, `round_the_clock` (yopiq —
403 `module_disabled`). Pul — o'nlik satr. Egasining endpointlari terminal PIN sessiyasidan emas; har o'zgarish auditda.

**Ega (partner web).**
- `GET /owner/branches/{branch}/packaging-rules` (settings.manage, `packaging`) — qoidalar tartibi bilan: `id, name, basis`
  (`order`|`item`, PackagingBasis), `basis_label, category_id, product_id, quantity, unit_price, mxik, package_code, unit,
  order_types` (PackagingOrderType: `takeaway`, `pickup`, `delivery`), `is_active, sort_order`.
- `POST .../packaging-rules` (201), `PUT .../packaging-rules/{rule}` (faqat o'zgargani), `DELETE .../packaging-rules/{rule}`.
  `item` qoidasi bitta `category_id` yoki bitta `product_id` (do'konniki) nomlaydi; `mxik` 17 raqam yoki null (fiskal
  sozlamadagi `charges.packaging` kodi); filialda ko'pi bilan 50 qoida. Audit: `settings.packaging_rule_created|changed|deleted`.
  Kombo (egasi qarori 03.11.2026): `item` qoidasi kombo qatorini o'z taomi (kombo mahsuloti, uning kategoriyasi) sifatida va
  har tarkibini (`combo_parts[].product_id`, uning kategoriyasi) o'z taomi sifatida sanaydi: tarkib porsiyasi = bitta komboda
  dona (`combo_parts[].quantity`) × kombo qatori soni, tortiladigan tarkib — 1; tarkibning oshxona qatorlari sanalmaydi (ikki
  marta emas). Masalan "stakan — ichimliklar kategoriyasi": 2 × Lavash kombo (Pepsi bilan) + 1 Pepsi = 3 stakan.
- `GET|PUT /owner/branches/{branch}/pickup-settings` (settings.manage, `scheduled_pickup`): `pickup_min_lead_minutes` (0–720,
  20), `pickup_slot_minutes` (5–120, 15), `pickup_max_days_ahead` (0–7, 1), `pickup_prep_minutes` (0–240, 15); javobda
  `configured`, `round_the_clock`, `opening_hours {open, close}`. Audit: `settings.pickup_rules_changed`.
- `GET /owner/branches/{branch}/business-days?from&to` (reports.view, `round_the_clock`; ko'pi bilan 31 kun, standart oxirgi
  7 kun): `business_day {business_date, starts_at, started_at, next_starts_at, round_the_clock}` va har biznes kun uchun
  `orders, pos_orders, online_orders, revenue, packaging_amount, after_midnight_orders, first_order_at, last_order_at,
  shifts [{uuid, business_date, z_number, opened_at, closed_at, status}]`. POS buyurtmasi `business_date` bo'yicha (keyingi
  kunga olib ketish — o'sha kunda), onlayn — berilgan vaqti bo'yicha; bekor qilingan va rad etilganlar kirmaydi.
- Fiskal sozlamalar: `fiscal_settings.charges.packaging` (`name`, `mxik`, `package_code`, `unit`) — qoidasining o'z kodi
  bo'lmagan qadoq qatori shu kod bilan chiqadi.

**Kassa.** Hammasi Idempotency-Key va buyurtma `version` i bilan.
- `POST /pos/orders/{uuid}/packaging/{rule}/remove` `{version, reason, approval_token?}` (orders.manage, `packaging`): qator
  `removed: true`, 0 so'm qoladi. Schyot chop etilgandan keyin (`bill_locked`) — orders.discount yoki menejer tasdig'i
  (`POST /pos/approvals` `orders.discount`; 403 `approval_required`, `data.permission`), egaga xabar, auditda `approved_by`.
  Ofitsiant — faqat o'z buyurtmasi (boshqasiniki: `orders.manage` tasdig'i). 422 `packaging_not_found`, `already_removed`;
  409 `paid_bill_affected`. `.../restore` `{version, approval_token?}` — 422 `not_removed`. Javob — buyurtma. Biror schyot
  to'lana boshlagach qadoq qatorlari kamaymaydi (POS_SPEC P6-34).
- `POST /pos/orders` — `pickup_at` (ISO, faqat `pos_takeaway`, `scheduled_pickup`); `PUT /pos/orders/{uuid}/pickup-time`
  `{version, pickup_at|null, approval_token?}`: 422 `pickup_too_soon` (`data.earliest_at`, `min_lead_minutes`),
  `pickup_too_far` (`latest_at`), `pickup_closed`; 409 `already_in_kitchen`; null — vaqt olib tashlanadi, buyurtma darhol
  oshxonaga. Ofitsiant — faqat o'z buyurtmasi. Keyingi biznes kunga olingan buyurtma o'sha kunning `business_date` va
  navbat raqamini oladi (`queue`); vaqt boshqa kunga o'zgarsa raqam ham o'sha kunniki bo'ladi.
- `GET /pos/pickup-slots` — `slots [{at (UTC), time ("HH:MM"), business_date}]`.
- Kassa ro'yxatlari (`GET /pos/orders`, shu jumladan `?scope=incoming`) qatorida ham `pickup` (yuqoridagidek yoki `null`): kassa
  "Vaqtga" buyurtmalarni vaqti bilan ko'rsatadi.
- Buyurtma javobida: `packaging_amount`, `pickup {pickup_at, kitchen_fire_at, kitchen_fired_at, waiting, local_time}|null`,
  `charges.packaging_amount`, `charges.packaging_lines [{rule_id, name, basis, quantity, unit, unit_price, amount, mxik,
  package_code, removed, removed_reason}]`. Schyotda: `packaging_amount`, `packaging_lines [{rule_id, name, quantity, unit,
  amount}]` (schyotning ulushi). Fiskal chekda har qadoq — alohida qator.
- `GET /pos/bootstrap` → `takeaway`: `packaging` (faol qoidalar, modul yoqilgan bo'lsa; internetsiz narx uchun), `pickup
  {min_lead_minutes, slot_minutes, max_days_ahead, prep_minutes}|null`, `business_day` (yuqoridagidek).
- Internetsiz `order.open` / `order.round` qatorida `product_id` va `category_id` bo'lishi mumkin (kassa qadoqni hisoblashi
  uchun; server o'qimaydi).

**Mijoz (Mini App, Telegram).**
- `GET /stores/{store}/branches/{branch}/pickup-slots` (ochiq, `throttle:pickup-slots` — manzil bo'yicha daqiqasiga 30):
  `enabled, min_lead_minutes, slot_minutes, slots [{at, time, business_date}]`; boshqa do'kon, faol bo'lmagan filial yoki
  faol bo'lmagan do'kon (moliyaviy blok, to'lov kerak, to'xtatilgan) — 404 `branch_not_found`. Javob filial bo'yicha shu
  daqiqaga keshlanadi. Onlayn olib ketish keyingi biznes kunga bo'lsa, raqami o'sha kunniki.
- `POST /orders` — `pickup_at` (faqat `type = pickup`): yuqoridagi qoidalar bilan 422 `errors.pickup_at`. Buyurtmada
  `pickup_at`, `kitchen_fire_at`, `packaging_amount`, `packaging_lines`; jami qadoq bilan.

**Ishlar va testlar.** `pos:fire-scheduled-pickups` (har daqiqa, `PosTakeawayServiceProvider`). Migratsiyalar
`2026_11_14_300100`–`300500`: `branch_packaging_rules`, `orders.packaging_amount|packaging_lines`,
`order_bills.packaging_amount`, `order_packaging_removals`, `branch_takeaway_settings`,
`orders.pickup_at|kitchen_fire_at|kitchen_fired_at`. Testlar: `tests/Feature/PosTakeaway/*`,
`tests/Feature/PosFastFood/ComboPackagingTest.php` (kombo ichidagi ichimlik), `pos_data` `offline_packaging_test.dart`
(backend bilan bir xil holatlar, kombo tarkibi ham), `takeaway_models_test.dart`.

## Kombo (P6-31)

To'liq tavsif: [MENU.md](MENU.md) §13. Hammasi `/api/v1` ostida. Konstruktor `pos.module:combo` (403 `module_disabled`); sotuv va
chek modulga qaramaydi.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /owner/combos` | `menu.view` yoki `menu.manage` | `{combos[{id, uuid, product_id, product_name, prices[], is_active, slots[...]}], fiscal_mode}` |
| `POST /owner/combos` | `menu.manage` | `{product_id, is_active?, slots[{uuid?, name, min_picks?, max_picks?, allow_modifiers?, options[{variant_id, quantity?, price_delta?, modifiers?[{modifier_id, quantity?}], is_default?, label?}]}]}` → 201; mahsulot allaqachon kombo bo'lsa slotlari yuborilganicha saqlanadi: slot `uuid`, nomi yoki o'rni bo'yicha, tanlov shu slotdagi taomi bo'yicha topilib joyida yangilanadi (id/`uuid` o'zgarmaydi), yuborilmagani yumshoq o'chiriladi |
| `PUT /owner/combos/{id}` | `menu.manage` | `{slots?, is_active?}` (slotlar to'liq yuboriladi, POST kabi saqlanadi); faqat `is_active` — faqat bayroq (slotlar tekshirilmaydi) |
| `DELETE /owner/combos/{id}` | `menu.manage` | mahsulot oddiy taom bo'lib qoladi |
| `POST /owner/combos/{id}/preview` | `menu.view` yoki `menu.manage` | `{picks?[{option_id, quantity?, modifiers?}], channel?}` → `{name, quantity, base_price, delta, price, parts[{slot_name, name, variant_name, quantity, label}], fiscal_mode, fiscal: {single[], split[]}}` (`fiscal.*[]`: `{name, mxik_code, quantity, amount}`) |

Qo'shimcha maydonlar va qoidalar:
- Buyurtma qatori (`POST /orders`, `POST /pos/orders`, `POST /pos/orders/{uuid}/rounds`, oflayn `order.open`/`order.round`):
  `items.*.combo[{option_id (uuid), quantity? 1–10, modifiers?}]`; oflayn qatorda `combo_delta` (kassaning farqi). Oflayn:
  shu komboning olib tashlangan (yumshoq o'chirilgan) tanlovi va o'chirilgan kombo (tanlovlar bilan) qabul qilinadi, serverning
  hozirgi narxi bilan; boshqa komboning tanlovi rad etiladi. Rad: 422
  `code`/`data.reason` — `combo_option_invalid`, `combo_option_unavailable`, `combo_slot_required`, `combo_slot_limit`
  (`errors["items.{i}.combo"]`).
- Katalog (`GET /catalog`, POS katalogi): mahsulotda `combo` (kombo emas — `null`); POS katalogida tanlovlarda `is_available`.
  Majburiy sloti bo'sh kombo `availability.stopped.products` da.
- POS buyurtma qatori: `combo_parts` (sotuv nusxasi, faqat kombo qatorida; har tarkibda `station_id` — uni pishiradigan sex:
  kombo qatorining o'zida sex yo'q, marka tarkib sexlaridan chiqadi); qatorning `kitchen_status` — tarkibniki. Mijoz
  buyurtmasi (`GET /orders`) qatorida ham `combo_parts`.
- KDS chiptasi (`GET /staff/kitchen/tickets`): kombo qatori o'rniga tarkib qatorlari, har birida `combo {item_id, name, quantity}`;
  "tayyor"/"qaytarish" — `POST /staff/orders/{uuid}/items/{item}/ready|recall` tarkib qatori id'si bilan. Taxtada
  (`GET /staff/orders`) kombo qatori `combo_parts` bilan (narxsiz).
- Schyot (`items[]`): `combo_parts[{slot_name, name, variant_name, quantity, label}]` yoki `null` (tanlovsiz sotilgan kombo ham
  `null` — oddiy qator).
- `kitchen.item_status_changed`: `items_total`/`items_ready` — oshxona qatorlari (kombo o'rniga tarkiblari), tiket kabi.
- Kombo, slot yoki tanlov o'zgarsa (yaratish, tahrir, o'chirish/yoqish, o'chirish) `menu_version` o'zgaradi.
- Fiskal sozlama: `fiscal_settings.combo_fiscal_mode` — `single` (standart) | `split` (`ComboFiscalMode`).
- `GET /owner/reports/top-products`: `combo_parts[{name, in_combos, alone, total}]`.

## Sertifikat va vaucher, promo-kod kassada (P6-43)

Qoidalar va fiskal: [POS_SPEC.md](POS_SPEC.md) §2.9 "Sovg'a sertifikati". Hammasi `/api/v1` ostida. Sotish va promo-kod —
yangi oqim (`pos.module:vouchers`, Asosiy+; `vouchers` moduli tarifda `deposits` bilan); sertifikat bilan to'lash va kod bo'yicha
qidirish modul so'ramaydi (to'lov hech qachon to'xtamaydi). Faqat onlayn: internetsiz kassa sertifikatni sota ham, ishlata ham
olmaydi (qoldiq serverda) — oddiy xabar, naqd/karta qoladi. Boshqa do'konning kodi — 404. Pul — o'nlik satr; kod `XXXX-XXXX-XXXX`
(QR — shu matn; bo'shliq, chiziqcha, kichik harf normalizatsiya qilinadi). Xaridor telefoni ro'yxatlarda niqoblangan.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `POST /pos/vouchers/sell {face_value, tender: cash\|card\|qr, card_type?, transaction_id?, reference?, buyer_name?, buyer_phone?, valid_until?, note?, shift_uuid?, branch_id?}` | `pos.take_payment` + modul `vouchers` | `Idempotency-Key` majburiy (o'sha kalit — o'sha sertifikat). Qiymat 1 000–100 000 000 butun so'm; karta — `card_type` va `transaction_id` majburiy; `valid_until` — oxirgi biznes kun (standart 1 yil). Pul terminalning ochiq smenasiga (409 `shift_not_open`, `shift_closed`), keyin **ADVANCE** (bo'nak) cheki (`deposit` MXIK, qator nomi "Sovg'a sertifikati (avans)"). 201: `VOUCHER` + `print{store, code, qr, value, valid_from, valid_until}`. 422 `face_value_invalid`, `tender_invalid`, `card_type_required`, `transaction_id_required`, `buyer_phone_invalid`, `valid_until_invalid`, `mxik_missing`. Audit `voucher.sold` |
| `GET /pos/vouchers/{code}` | `pos.take_payment` | `{voucher, entries[]}` (oxirgi 10). `status`: active\|used\|blocked\|expired (biznes kun `valid_until` dan o'tsa — expired). 404 `voucher_not_found` |
| `POST /pos/orders/{uuid}/promo {version, code}` | `orders.manage` + modul `vouchers` | do'konning o'z promo-kodi buyurtma chegirmasi bo'ladi (`discount_reason: promo:<KOD>`): cheklovsiz foiz — foiz bo'lib qoladi, qat'iy summa yoki chegarali foiz — hozirgi summa; har qator o'zgarishida chegirma koddan qayta hisoblanadi (min(qat'iy qiymat yoki taomlar foizi, kod chegarasi, taomlar)); taomlar kod minimumidan tushsa kod olib tashlanadi (chegirma 0, `promo_code_id` bo'shaydi, audit `pos.order.promo_dropped`, buyurtmada `promo_note` — kassa va ofitsiantga oddiy izoh; kod qo'yilsa, olinsa yoki qo'lda chegirma berilsa — null). Bo'lingan schyotlar uni boshqa chegirmadek bo'lishadi. Kod kiritish — xodim va terminal bo'yicha daqiqasiga 10 marta (429 `promo_rate_limited`, oddiy xabar). Kassir chegirma limiti ishlamaydi, ofitsiant qoidasi ishlaydi. Bitta buyurtmaga bitta kod (409 `promo_already_applied`); qo'lda berilgan chegirma kodni almashtiradi. Ishlatish onlayndek sanaladi (`orders.promo_code_id`; bekor qilingan buyurtma qaytaradi; mijoz bo'yicha limit kassada tekshirilmaydi). 404 `promo_not_found` (noma'lum, boshqa do'konniki yoki platforma kodi), 422 `promo_inactive`, `promo_min_order` (`data.min_order_amount`), `promo_limit_reached`, `promo_no_discount`; 409 `paid_bill_affected`, `version_conflict`. Audit `pos.order.promo` |
| `DELETE /pos/orders/{uuid}/promo?version=` | `orders.manage` | kod va chegirma olib tashlanadi (modul so'ralmaydi). 422 `promo_not_applied` |
| `GET /owner/pos/vouchers?status&q&branch_id&from&to&per_page` | `vouchers.manage` yoki `reports.view` | ro'yxat (yangisi birinchi, 100 tagacha sahifa): `{vouchers[], meta}`; `q` — kod, xaridor ismi yoki telefon raqamlari; `from/to` — sotilgan sana. `vouchers.manage` siz kod niqoblangan (`K7QM-****-9HTR`, kod — pulning o'zi), `print` — null, `q` kodni faqat to'liq yozilganda topadi |
| `GET /owner/pos/vouchers/report?branch_id&from&to` | `vouchers.manage` yoki `reports.view` | biznes kunlar (≤ 366, standart bugun): `{sold{count, amount, by_tender[]}, redeemed, refunded, net_change, outstanding, blocked, expired, as_of}` — `outstanding` bugungi majburiyat (to'lay oladigan qoldiq); "bugun" — sertifikat sotilgan filialning biznes kuni (00:00–05:00 hali kechagi kun), `as_of` — filialniki, butun do'kon uchun filiallarning eng ertasi |
| `GET /owner/pos/vouchers/export?…` | `vouchers.manage` yoki `reports.view` | `.xlsx`: "Sertifikatlar" (Kod, Holat, Qiymat, Qoldiq, Sotilgan, Filial, To'lov turi, Amal qiladi, Xaridor, Telefon — niqoblangan, Izoh; 5 000 qatorgacha; Kod `vouchers.manage` siz niqoblangan) va "Hisobot". Audit `voucher.exported` (`codes_masked`) |
| `GET /owner/pos/vouchers/{uuid}` | `vouchers.manage` yoki `reports.view` | `{voucher, entries[]}` (200 tagacha: sale, redemption, refund, block, unblock — `balance_after`, `bill_uuid`, `business_date`, `note`); telefon, to'liq kod va `print` faqat `vouchers.manage` ga |
| `POST /owner/pos/vouchers/{uuid}/block {reason}` / `.../unblock {reason?}` | `vouchers.manage` | 409 `voucher_blocked` / `voucher_not_blocked`. Audit `voucher.blocked` / `voucher.unblocked` |

Mavjud endpointlarga qo'shimchalar:
- `POST /pos/bills/{uuid}/payments`: yangi tender `voucher` (`tenders[].voucher_code`): ko'pi bilan qoldiq va schyot qarzi, bitta
  sertifikat bitta schyotda bir marta; qulf ostida (ikki kassa birdan — biri o'tadi, ikkinchisiga 409 `voucher_insufficient`,
  `data.balance`). 422 `voucher_code_required`; 404 `voucher_not_found`; 409 `voucher_blocked`, `voucher_expired`
  (`data.valid_until`), `voucher_used`, `voucher_already_on_bill`. To'lov `payload {voucher_uuid, voucher_code, form,
  balance_after}`. Sotuv cheki schyotning to'liq summasiga; sertifikat qismi `prepayment: true` sotilgandagi shaklda (bo'nak →
  sotuv). `POST /pos/sync` dan kelmaydi (oflayn faqat naqd va karta).
- `POST /pos/refunds`: `voucher` to'lovini qaytarish pulni sertifikatga qaytaradi (`refund` yozuvi, naqd emas; qaytarish chekida
  `prepayment`); 409 `reverse_exceeds_applied`. Muddati o'tgan sertifikatga qaytarish uni qaytarish biznes kuni + 30 kungacha
  uzaytiradi (yozuv `note`); bloklangan sertifikatga — summa unda yoziladi, sertifikat bloklangan qoladi (menejer hal qiladi).
- Sertifikat sotuvining ADVANCE cheki chiqmasa (`fiscal.status` `error` yoki provayder rad etgan `failed`), soatlik
  `pos:vouchers-retry-receipts` uni 3 kun davomida o'sha chek kaliti bilan qayta yuboradi (ikkinchi chek hech qachon); keyin
  fiskal navbat (`fiscal:retry-pending`) davom ettiradi.
- X/Z (`ShiftReport`): `by_tender[]` da `voucher`; `vouchers {sold{count, amount, cash, card, qr}, redeemed{count, amount}}` —
  sotilgan sertifikat sotuvga kirmaydi (bo'nak); `cash.vouchers` (naqd sotilgan sertifikatlar, kutilgan naqdga qo'shiladi).
- Ruxsat: `vouchers.manage` (menejer va ega standart; berib bo'ladigan). Modul `vouchers` (kafe, restoran, qahvaxona profillarida
  yoqiq). Migratsiya: `2026_11_19_200100` (`vouchers`, `voucher_entries`), `2026_11_20_200000` (`orders.promo_note`).

## QR to'lov kassada: Click, Payme, UzQR (P6-41, P6-42)

docs/POS_SPEC.md 2.9 "QR", 2.10. Modul `qr_payments` (har tarifda; kafe, restoran, qahvaxona, fast food profillarida yoqiq)
faqat QR yaratish va sozlamani o'zgartirishni to'sadi: o'qish, bekor qilish, provayder tasdig'i va qaytarish hech qachon
so'ramaydi. POS QR doim **do'konniki** (STORE): pul do'konning o'z Click/Payme merchant hisobiga tushadi
(`payment_settings.click` — `service_id`, `merchant_id`, `merchant_user_id`, `secret_key`; `payment_settings.payme` —
`merchant_id`, `secret_key`; `payment_account_type = own_account`), webhook do'kon kaliti bilan tekshiriladi, platforma
kaliti hech qachon. UzQR — `UzQrGateway` drayveri (`fiscal_settings.uzqr.driver`: `uzqr_operator` — UzQR operatori API'si
har kassaning o'z kaliti bilan, quyida "UzQR kassada"; `sandbox` — sinov stendida). Pul — o'nlik satr. Ichki tuzilma:
`App\Domain\Pos\QrPayments`.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `POST /pos/bills/{uuid}/qr {provider?: click\|payme\|uzqr, amount?, shift_uuid?}` | `pos.take_payment` + modul | `Idempotency-Key` majburiy. Schyot qarziga (yoki `amount` — aralash to'lovning QR qismi) QR; `provider` bo'lmasa — filialning asosiysi. Bitta schyotga bitta `pending`: yangisi eskisini bekor qiladi (`replaced`). 201 `{qr}`: `payload` (Click/Payme to'lov havolasi `pos_qr_<uuid>` hisobi bilan yoki UzQR EMV qatori) — schyotga chop etiladi, `display {payload, label, provider}` — mijoz ekraniga (`PosDisplayPayment.qr`). 422 `qr_provider_disabled`, `overpayment` (`data.due`), `mxik_missing`; 409 `provider_not_configured` (`data.provider`), `uzqr_till_not_configured` (Wave P: bu kassada UzQR kaliti yo'q, do'kon STIRi yo'q yoki operator manzili sozlanmagan — oddiy o'zbekcha xabar; kassa boshqa usulni taklif qiladi), `provider_unavailable` (UzQR operatori QR bermadi: hech narsa saqlanmaydi), `shift_not_open`, `bill_paid`, `bill_void`, `bill_awaiting_fiscal`, `order_changed`, `bill_changed`. Audit `pos.qr_created` |
| `GET /pos/bills/{uuid}/qr` | `orders.view` | `{qrs[]}` (yangisi birinchi, 20 tagacha) |
| `GET /pos/qr/{uuid}` | `orders.view` | `{qr}` — realtime yo'q kassa uchun so'rab turish; vaqti o'tgan QR shu yerda ham `expired` bo'ladi; kutilayotgan UzQR **avval** shlyuzdan so'raladi (review P6W4 C5: muddat tugashi oldidan to'langani qabul qilinadi), yopilgan, lekin operator hal qilmagan UzQR ham har o'qishda so'raladi (review 11: `expired` va shlyuz "to'langan" desa — vaqt chegarasisiz qabul qilinadi; schyot endi ololmasa yoki QR bekor qilingan bo'lsa `cancel_reason` `paid_unmatched`, audit `pos.qr_paid_unmatched`, egasiga xabar, menejer pulni shlyuz kabinetidan qaytaradi) |
| `DELETE /pos/qr/{uuid}?reason=` | `pos.take_payment` | kassir QR'ni qaytarib oladi (`cancelled`, `cashier`); keyingi callback rad etiladi. Tugagan — o'zicha; to'langan — 409 `qr_already_paid` (qaytarish qiling). Audit `pos.qr_cancelled` |
| `POST /pos/qr/{uuid}/simulate-paid` | `pos.take_payment` | faqat sinov drayveri QR'i (`simulated: true`; demo va e2e): webhook bilan bir xil tasdiq. Haqiqiy provayder (yoki sinovi ruxsat etilmagan provayder) — 409 `qr_not_simulated`; `QR_PAYMENTS_SIMULATE` o'chiq yoki `QR_PAYMENTS_SANDBOX` ham, `QR_PAYMENTS_SIMULATE_DRIVERS` ham yo'q — 404 (review P6W4 S3: `APP_ENV` ning o'zi yoqmaydi) |
| `GET /owner/pos/qr-payments/unmatched?branch_id` | `finance.view` (PIN sessiyasidan emas) | Review 11 M4: provayder olgan, lekin hech bir schyot olmagan QR pullari (`paid_unmatched`), yangisi birinchi, ko'pi 200: `{items[{uuid, bill_uuid, order_uuid, branch_id, provider, provider_label, amount, transaction_id, reason, status, created_at, unmatched_at}], total}`. Har biri paydo bo'lganda egasiga xabar (`PosOwnerAlerts`) ham boradi. Pul provayder kabinetidan qaytariladi |
| `GET /owner/pos/qr-payments?branch_id` | `settings.manage` (PIN sessiyasidan emas) | `{settings{branch_id, enabled, providers[], default_provider, expiry_minutes, updated_at}, merchants[{provider, label, configured, driver}], options}` — kalitlar ko'rsatilmaydi |
| `PUT /owner/pos/qr-payments {branch_id?, providers?, default_provider?, expiry_minutes?}` | `settings.manage` + modul | faqat o'zgargani; `default_provider` yoqilganlar orasida (422); `expiry_minutes` 1–30 (standart 5). Audit `settings.qr_payments_changed` |

`QR` (`qr`): `uuid, bill_uuid, order_uuid, provider, provider_label, amount, status` (`pending` \| `paid` \| `cancelled` \|
`expired` \| `refunded`), `payload, display, expires_at, held` (provayder to'lashni boshlagan: muddat yana
`qr_payments.hold_minutes` = 10 daqiqa kutadi; Payme — o'z kutish oynasi `qr_payments.payme.hold_minutes` = 12 soat,
review P6W4 C9: kech kelgan `PerformTransaction` qabul qilinadi, kassa shu vaqtda "Mijoz to'lamoqda"; ushlab turilganda
schyot o'zgarsa yoki kassir bekor qilsa QR baribir bekor, keyingi `PerformTransaction` — `-31008`, `CancelTransaction`
— `state -1`), `paid_at, cancelled_at, cancel_reason` (`cashier`, `replaced`,
`bill_changed`, `shift_closed`, `payment_refused:<kod>`, `provider_cancelled`, `payme_cancel:<n>`, `expired`,
`paid_unmatched`),
`payment_uuid, refunded_amount, simulated, receipt_link` (Wave P, UzQR: chek havolasi UzQR'ga — `pending` \| `sent` \|
`failed`; chekdan oldin `null`), `created_at`.

**Tasdiq (webhooklar).** Mavjud `POST /payments/click/webhook` va `/payments/payme/webhook` hisob `pos_qr_<uuid>` bo'lsa
(Click `merchant_trans_id`, Payme `account.order_id`; Payme'da `account` siz so'rov — `PerformTransaction`,
`CancelTransaction`, `CheckTransaction`, `SetFiscalData` — uchun: id'ni so'rovni imzolagan kassaning QR'i ushlab turgan va
shu kassaning hech bir to'lovida yo'q bo'lsa) so'rovni buyurtma mantig'idan oldin POS QR'ga beradi. Security review F2: QR
hech qachon boshqa to'lovning id'sini egallamaydi — platforma kassasida QR yo'q, boshqa kassaning QR'lari ko'rilmaydi; bitta
kassa ichida id yo yo to'lovniki, yo bitta QR'niki: QR `CreateTransaction` shu kassa to'lovi yoki boshqa QR'i ushlagan
id'ni, buyurtma `CreateTransaction` shu kassa QR'i ushlagan id'ni rad etadi (`-31050` «Transaction belongs to another
order»). Ikkalasi bir vaqtda kelsa, ikkala `CreateTransaction` id bo'yicha bitta qulf (`pg_advisory_xact_lock`) ostida
ishlaydi: birinchi commit qilgan egalik qiladi, ikkinchisi `-31050` oladi. Qoidadan oldin ikkalasida yozilgan id —
to'lovniki. Click QR faqat `merchant_trans_id` bo'yicha yo'naltiriladi (`click_trans_id` bo'yicha emas):
- Click Prepare (`action 0`): QR `pending`, vaqtida, schyot qarzi summasidan kam emas, `amount` tiyinigacha teng; javob
  `merchant_prepare_id` = QR `id`. Xatolar: imzo (do'kon kaliti) — `-1`, summa — `-2`, to'langan — `-4`, topilmadi — `-5`,
  bekor/eskirgan/schyot o'zgargan — `-9`. Complete (`action 1`): schyot `qr` to'lovini oladi (`reference` = `click_trans_id`,
  `payload {qr_payment_uuid, qr_provider}`), sotuv chekini Rizqim chiqaradi; takror — o'sha muvaffaqiyat (`Already
  confirmed`); boshqa tranzaksiya — `-4`; qabul qilib bo'lmasa — `-9` (Click pulni qaytaradi). `error` < 0 bilan kelgan
  Complete (Click to'lovdan voz kechdi) — `-9` va QR ushlanmaydi (review P6W4 C10): vaqti bo'lsa yana `pending`
  (`qr.pending` hodisasi), aks holda `expired`. `SubmitClickFiscalData` hech qachon navbatga qo'yilmaydi.
- Payme: `CheckPerformTransaction` — `{allow: true}` **`detail` siz** (Payme chek ro'yxatdan o'tkazmaydi); `-31050`
  topilmadi, `-31001` summa (tiyin), `-31051` to'langan/eskirgan/bekor/schyot o'zgargan, `-31099` boshqa tranzaksiya
  kutilmoqda. `CreateTransaction` QR'ni ushlaydi (`create_time` = Payme `time`; `transaction` = QR `id`, takror — o'sha
  javob, qabul qilib bo'lmasa `-31008`). `PerformTransaction` — schyot to'lovi (bir marta; rad — `-31008`, Payme o'z vaqti
  tugagach bekor qiladi). `CancelTransaction`: kutilayotgan — `state -1`; bajarilgan — faqat Rizqim qaytarishi so'raganda
  (`receipts.cancel`) `state -2`, aks holda `-31007`. `CheckTransaction` — holat; `SetFiscalData` — javob `success`, lekin
  **yozilmaydi** (chek Rizqimniki). Avtorizatsiya: `Paycom:<do'konning Payme kaliti>` (`-32504`).
- Tasdiq QR yaratilgan smenaga tushadi; u yopilgan bo'lsa — kassaning hozirgi ochiq smenasiga; yo'q bo'lsa QR bekor
  (`shift_closed`) va callback rad etiladi.

**Qaytarish.** `POST /pos/refunds` provayder tasdiqlagan QR to'lovi uchun avval provayderdan qaytarishni so'raydi: Click
`DELETE {CLICK_MERCHANT_API_URL}/payment/reversal/{service_id}/{payment_id}` (`Auth: merchant_user_id:sha1(timestamp +
secret_key):timestamp`), Payme Subscribe API `receipts.cancel {id: <Merchant API tranzaksiya id>}` (`X-Auth:
merchant_id:key`; taxmin: Merchant API tranzaksiya id si — Payme chek id si, birinchi do'kon ulanganda Payme bilan
tasdiqlanadi), UzQR — shlyuz `refund` (qisman ham; urinish uuid si operatorga `external_id`). Click va Payme — faqat to'liq (422 `qr_partial_refund_unsupported`, `data.left`).
Review P6W4 C2 — ikki bosqich, provayder so'ralayotganda smena qulfi **ushlanmaydi**: (1) qisqa tranzaksiya tekshiradi va
urinishni yozadi (`pos_qr_refund_attempts`, `requested`); (2) provayder har qanday tranzaksiyadan tashqarida so'raladi;
(3) qisqa tranzaksiya qaytarishni yozadi (`PosRefund.uuid` = urinish uuid si, chek, smena) — yoki rad: 409
`qr_refund_failed` (`data.provider`), qaytarish yozilmaydi; javob yo'q (timeout, aloqa, 5xx): 409 `qr_refund_unknown`
("To'lov tizimi javob bermadi — holat tekshirilmoqda", `data.state`: `qr_refund_unknown`, hali so'ralayotgan bo'lsa
`qr_refund_in_progress`, boshqa summadagi ochiq urinish bo'lsa `qr_refund_pending`). Shu qaytarishni qayta yuborish (o'sha
summa; o'sha `Idempotency-Key` yoki yangisi) ochiq urinishni davom ettiradi: `unknown` — avval provayder holati (Click
`GET /payment/status/{service_id}/{payment_id}`, `payment_status` < 0 — qaytarilgan, 2 — yo'q; Payme `receipts.check`,
`state` 50 — bekor, 4 — to'langan; taxmin, ulanganda tasdiqlanadi): "allaqachon qaytarilgan" — muvaffaqiyat, "yo'q" —
qaytarish qayta yuboriladi; `failed` (10 daqiqa ichida, o'sha kassir) — qayta yuboriladi, menejer tasdig'i qayta
so'ralmaydi (boshqa xodim — so'raladi). `pos:expire-qr-payments` (har daqiqa) `unknown` urinishlarni provayderdan so'raydi:
qaytarilgan — yoziladi, qaytarilmagan — `failed` (o'zi hech qachon qaytarish yubormaydi). Payme `CancelTransaction`
callback'i ochiq (yoki bir soat ichida rad etilgan) urinish bo'lsa qabul qilinadi va bekor qilishni yozsa — urinish
`receipts.cancel` javobidan qat'i nazar `refunded` bilan tugaydi. Smena urinish paytida yopilgan bo'lsa ham qaytarish
o'sha smenaga yoziladi (pul qaytgan). To'liq qaytarilgan QR `refunded`. Doimiy QR (qo'lda) — avvalgidek.

**Real-time.** `pos-branch.{id}`: `qr.paid`, `qr.cancelled`, `qr.expired`, `qr.pending` (ushlanish bo'shadi, C10) — `{qr {uuid, bill_uuid, order_uuid, provider,
status}, changed_at}` (faqat id va holat); `order.bill_changed` ham avvalgidek.

**Bootstrap, X/Z.** `GET /pos/bootstrap` → `qr_payments {enabled, providers[] (yoqilgan va ulangan, asosiysi birinchi),
default_provider, expiry_minutes}`. X/Z: `qr_providers [{provider: click|payme|uzqr|manual, count, amount}]` (`manual` —
qo'lda tasdiqlangan statik QR; komissiya hisoblanmaydi). `fiscal_settings.uzqr {driver}` — `PUT /owner/fiscal/settings`.
`qr_payments.providers` da UzQR faqat shu kassa uchun tayyor bo'lsa (Wave P: o'z kaliti va do'kon STIRi).

**UzQR kassada (Wave P, `uzqr_operator`).** Rizqim serveri UzQR operatorining API'sini **QR'ni yaratgan kassaning o'z
API kaliti** (`devices.uzqr_api_key`, shifrlangan; review 11 M2: QR yaratilganda kalit QR'ning o'ziga ham shifrlangan
holda yoziladi — `pos_qr_payments.uzqr_api_key`, hech qachon qaytmaydi — va shu QR'ning keyingi barcha so'rovlari
kassaning kaliti o'chirilgan yoki almashtirilgan bo'lsa ham shu kalit bilan boradi) va do'kon STIRi (`stores.tin`) bilan
chaqiradi: QR yaratish (summa
tiyinda, bizning `external_id` = QR uuid, muddat), holat (kassaning `GET /pos/qr/{uuid}` so'rovi va har daqiqalik ish;
`paid` — `pay_id`, RRN, karta turi va oxirgi 4 raqami `provider_payload.confirm` ga; boshqa summa — olinmaydi,
`paid_unmatched` `amount_mismatch`), bekor qilish, to'liq va qisman qaytarish (to'langanidan oldingi qaytarishlar
ayirmasidan ko'p emas; operator "bajarilmoqda" desa — 409 `qr_refund_unknown`, har daqiqalik ish holatini so'rab,
bajarilgach yozadi), chek havolasi. Shakllar — `UzQrOperatorProtocol` (operator hujjati kelguncha taxmin: yo'llar,
`X-Api-Key` sarlavhasi, javob konverti, holat so'zlari; SetRetail10 va operator qo'llanmasidagi maydonlar: `invoice_id`,
`pay_id`, `external_id`, `card_type`, `card_no`, INN). Manzil: `UZQR_OPERATOR_URL` (production) yoki
`UZQR_OPERATOR_TEST_URL` + `UZQR_OPERATOR_TEST=true` (faqat sinov to'lovlari ruxsat etilgan joyda; productionda sinov
manzili bilan drayver sozlanmagan hisoblanadi), faqat `https`; redirect'ga ergashilmaydi (review 12: 3xx — rad,
`provider_unavailable`). Holat, bekor qilish va qaytarish holati so'rovlari qisqa kutadi (2 s / 5 s), yaratish va
qaytarish — 3 s / 20 s. Kalit javoblarda, loglarda, auditda va `Device` ko'rinishlarida (oxirgi 4 belgisi ham) hech
qachon yo'q.
- **Chekda** UzQR to'lovi — bank **kartasi** (`FiscalPaymentForm::CARD`, tranzaksiya raqami — RRN, aks holda `pay_id`;
  karta turi, oxirgi 4 raqam); qaytarish cheki ham. Smenada u `qr` tender bo'lib qoladi (bank terminalidan o'tmagan).
  Review 11 M3: saqlangan chek qatorida ichki belgi `channel: uzqr` (provayderga yuborilmaydi, API'da ko'rsatilmaydi);
  smart-kassa bank terminali solishtiruvi (`source: provider`) shu qismlarni provayder summasi, soni va
  tranzaksiyalaridan ayiradi — ikki tomon faqat bank terminali pulini solishtiradi.
- **Chek havolasi**: schyotning sotuv cheki `issued` bo'lib `qr_url` i bilan e'lon qilinganda (`fiscal.receipt_updated`)
  shu schyotni to'lagan har UzQR uchun navbatdagi ish (`SendUzQrReceiptLink`, commitdan keyin, qayta urinishlar bilan)
  havolani yuboradi; yuborilgani qayta yuborilmaydi; xato — log va `receipt_link: failed` (sotuvni to'xtatmaydi).
  Review 12: faqat `https` va `qr_payments.uzqr.receipt_hosts` (`UZQR_RECEIPT_HOSTS`, standart `ofd.soliq.uz`) xostidagi
  havola, login/parolsiz va portsiz; boshqasi so'rovsiz `failed`. Sinxron navbatda so'rov ichida ish javobdan keyin
  bajariladi (kassir operatorni kutmaydi).
- **To'lov yo'qolmaydi** (review 11): bizda yopilgan (`expired`, `cancelled`: kassir, yangi QR, schyot o'zgardi, yaratilib
  saqlanmay qolgan — `bill_changed`) UzQR operator hal qilmaguncha so'raladi (`pos_qr_payments.next_check_at`,
  eng kechikkani birinchi): operator bekor qilishni tasdiqlamaguncha (har so'rovda qayta yuboriladi,
  `operator_cancelled_at`) va QR muddati + `grace_minutes` o'tmaguncha har daqiqa; javob bo'lmasa 1, 1, 1, 2, 4, 8, 16,
  so'ng har 30 daqiqa, hech qachon to'xtamaydi; 60 daqiqadan keyin ham hal bo'lmasa egasiga bir marta xabar. "To'langan":
  faqat vaqti o'tgani (`expired`, sabab `expired`) schyotga yoziladi — vaqt chegarasisiz; bekor qilingani, schyot
  ololmagani, smena yopilgani — `paid_unmatched` (audit `pos.qr_paid_unmatched`, egasiga xabar, `GET
  /owner/pos/qr-payments/unmatched`); hech qachon ikki marta hisoblanmaydi va jimgina tashlanmaydi. Bir yurish: ko'pi 50
  QR va 40 soniya (`qr_payments.uzqr.recheck`). To'lanmay hal bo'lgan QR'ning kalit nusxasi o'chiriladi.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /owner/fiscal/uzqr?branch_id` | `settings.manage` (PIN sessiyasidan emas) | `{driver, tin, tin_set, tills[{uuid, name, branch_id, has_api_key, api_key_last4, api_key_set_at, ready, message}]}` — faol POS kassalar; `ready: false` bo'lsa `message` nima uchunligini aytadi. Kalit hech qachon qaytmaydi |
| `PUT /owner/fiscal/uzqr/tills/{uuid} {api_key?, remove_api_key?}` | `settings.manage` (kassa filialida) | `api_key` 8–512 bo'sh joysiz belgi; yo'q, `null`, bo'sh yoki maskalangan (`••••1234`, `****`) — saqlangani qoladi; `remove_api_key: true` — o'chiradi (birga — 422), bekor qilingan (revoked) kassada ham; ochiq QR'lar o'z kalit nusxasi bilan tugaydi. Boshqa do'kon kassasi yoki bekor qilingan kassaga kalit yozish — 404. Javob — kassa ko'rinishi (kalitsiz). Audit `devices.uzqr_key_changed` (`has_api_key`, `api_key_last4`) |

**Internetsiz.** Dinamik QR server bilan: kassa oddiy xabar ko'rsatadi va statik QR'ni qo'lda tasdiqlashni taklif qiladi.

**Sozlama (config/qr_payments.php).** `QR_PAYMENTS_SANDBOX` (demo/e2e: hamma provayder sinov drayverida, merchant
kerak emas), `QR_PAYMENTS_SIMULATE_DRIVERS` (sandbox o'chiq stend uchun sinovi ruxsat etilgan provayderlar, vergul bilan;
e2e: `uzqr` — UzQR sandbox shlyuzi faqat `QR_PAYMENTS_SANDBOX` yoki shu ro'yxatda `uzqr` bo'lsa tanlanadi va taklif
qilinadi, aks holda `fiscal_settings.uzqr.driver: sandbox` — 422; review P6W4 S3), `QR_PAYMENTS_SIMULATE` (production'da
o'chiq), `QR_PAYMENTS_RETURN_URL`, `CLICK_MERCHANT_API_URL`, `PAYME_API_URL`, `UZQR_OPERATOR_URL`,
`UZQR_OPERATOR_TEST_URL`, `UZQR_OPERATOR_TEST`, `UZQR_RECEIPT_HOSTS`. Ish: `pos:expire-qr-payments` (har daqiqa,
`withoutOverlapping(5)`, bir yurish `uzqr.recheck.run_seconds` bilan chegaralangan: muddati o'tgan QR — UzQR avval
shlyuzdan so'raladi —, javobsiz QR qaytarishlari, operator hal qilmagan yopilgan UzQR'larni qayta so'rash). Migratsiyalar
`2026_11_19_100100` (`pos_qr_payments`), `2026_11_19_100200` (`pos_qr_settings`), `2026_11_20_100100`
(`pos_qr_refund_attempts`), `2026_12_02_100000` (`devices.uzqr_api_key`, `uzqr_api_key_last4`, `uzqr_api_key_set_at`),
`2026_12_03_100000` (`pos_qr_payments.uzqr_api_key`, `next_check_at`, `last_checked_at`, `check_failures`,
`operator_cancelled_at`, `alerted_at`; mavjud UzQR'larga kassaning joriy kaliti ko'chiriladi).

## Tadbirlar: taqvim, tadbir, paket va narx (P6-51, P6-52)

To'yxona va banket (modul `banquet`, Pro; `toyxona` profilida sukut bo'yicha). Hammasi `/api/v1` ostida. Kassa (PIN sessiyasi)
va panel (oddiy kirish) tadbirlarni `/pos/banquets/**` orqali o'qiydi: `banquets.manage` yoki `pos.take_payment`; har bir
o'zgartirish `banquets.manage`. Restoran sozlamalari (`/owner/pos/banquets/**`) faqat panel (PIN sessiyasi — 403),
`banquets.manage`, har bir o'zgarish auditda. Boshqa do'kon yoki filial tadbiri — 404. Yangi tadbir va sozlash yozuvlari
`pos.module:banquet` (403 `module_disabled` / `plan_feature_missing`); mavjud tadbir modul o'chsa ham ishlayveradi.
Sozlamalar, to'lov qoidalari, ishlab chiqarish sozlamalari (`ops-settings`), paketlar va qo'shimchalar butun do'kon uchun
(har filial tadbiri ulardan foydalanadi): bitta filialga bog'langan foydalanuvchi ularni o'qiydi, lekin har bir yozuvi
(PUT/POST/PATCH/DELETE) — 403 `data.reason = store_wide_only` (KDS taom maqsadi kabi); egasi va butun do'kon menejeri
uchun avvalgidek. Zal ijarasi (`halls/{id}/rates`) — zal filialiniki, filial menejeri o'z zallarinikini o'zgartiradi.

| So'rov | Nima qiladi |
|---|---|
| `GET /pos/banquets/calendar?branch_id&from&to&include_cancelled` | Filial zallari (`halls[]`) va har birining kunlardagi tadbirlari (birlashtirilgan tadbir har zal ostida), do'kon vaqtlari `slots`. Ko'pi bilan 62 kun, sukut — joriy oy |
| `GET /pos/banquets?branch_id&from&to&status&phone` | Ro'yxat yoki telefon (kamida 4 raqam) bo'yicha qidirish, ko'pi bilan 200. Telefon bo'yicha qidiruv — xodim va terminal uchun daqiqasiga 20 tadan (429 `search_rate_limited`); sana bo'yicha ro'yxat cheklanmaydi. Taqvim va ro'yxatdagi har tadbirda `overdue` (bool): to'lanmagan jadval qatori filialning biznes kunidan oldin muddati o'tgan (kassa va panel nishoni) |
| `GET /pos/banquets/catalog?branch_id` | Faol paketlar, qo'shimchalar, filial zallari va slot ijarasi, sozlamalar, tadbir turlari |
| `POST /pos/banquets` | Zalni vaqtincha band qilish (`hold`): `event_date`, `slot` (morning/day/evening yoki `custom` + `start_time`/`end_time` "HH:MM", tugash boshlanishdan oldin — ertasi kun), `hall_ids[]` (bir nechta — birlashtiriladi), `customer_name`, `customer_phone`, `event_type` (toy, osh, birthday, corporate, other), `guests_guaranteed`, `guests_minimum` (sukut — paket minimumi), `banquet_package_id`, `extras[]` (`extra_id` yoki erkin `name`+`unit_price`+`per_person`; `quantity`), `quote_currency`+`quote_rate` (faqat ko'rsatish), `note`. `hold_expires_at` = hozir + `hold_hours`. 409 `slot_taken` (`data.conflicts`), 409 `hall_has_bookings` (zaldagi xona bron qilingan), 422 `event_in_past`, `hall_not_found`, `package_not_found` |
| `GET /pos/banquets/{uuid}` | Tadbir: qatorlar (`lines`: package, hall_rent, extra, order), summalar, jadval qatorlari (qisqa), `warnings` (mehmonlar chegaradan ko'p, vaqt oynadan tashqarida — rad etish emas), `quote` |
| `PATCH /pos/banquets/{uuid}` | O'zgartirish yoki ko'chirish (sana, slot, vaqt, zallar): to'lovlar saqlanadi, to'qnashuv qayta tekshiriladi. `extras` — to'liq ro'yxat (`line_uuid` yoki `extra_id` bo'yicha mos qator saqlanadi). Muzlatilgan tadbirda paket o'zgarmaydi (409 `event_frozen`). `version` (409 `stale_version`); 409 `event_not_editable` |
| `POST /pos/banquets/{uuid}/freeze` | Shartnoma kuni: narxlar qatorlarga muhrlanadi, paket surati olinadi; keyin katalog o'zgarsa ham tadbir o'zgarmaydi. 409 `already_frozen` |
| `POST /pos/banquets/{uuid}/unfreeze` | `reason` bilan (audit `banquet.unfrozen`): narxlar yana katalogdan. 409 `not_frozen` |
| `GET/PUT /owner/pos/banquets/settings` | `slots` {morning, day, evening: {start, end}}, `hold_hours` (0 — o'zi bo'shamaydi), `guest_warning_thresholds` [200, 250, 300], `window_start`/`window_end` (06:00–23:00), `advance_mxik`, `cancellation_mxik` (+ paket kodlari; buxgalter tasdiqlaydi), `quote_currency` |
| `GET/POST /owner/pos/banquets/packages`, `PATCH/DELETE …/{id}` | Paket: `name`, `per_person_price`, `minimum_guests`, `included[]` (erkin matn), `items[]` (`product_variant_id`/`product_id` yoki `name`, `quantity_per_person`, `unit` portion/piece/kg/l — P6-54 ishlab chiqarish varag'i). Tadbirda ishlatilgan paket o'chirilmaydi — arxivlanadi (`deleted: false`) |
| `GET/POST /owner/pos/banquets/extras`, `PATCH/DELETE …/{id}` | Qo'shimcha: `name`, `price`, `pricing` per_event/per_person; ishlatilgani arxivlanadi |
| `GET /owner/pos/banquets/halls?branch_id`, `PUT …/halls/{id}/rates` | Zal ijarasi slot bo'yicha (`rates` {morning, day, evening, custom: narx yoki null}) |

**Formula.** jami = paket narxi × max(`guests_guaranteed`, `guests_minimum`) + har zal ijarasi (slot narxi) + qo'shimchalar
(tadbirga: narx × miqdor; har mehmonga: narx × miqdor × hisoblangan mehmonlar) + tadbir kuni buyurtma (P6-54). Muzlatilgan
qatorning narxi qoladi, miqdori mehmonlarga ergashadi; muzlatilgan tadbirga qo'shilgan yangi zal yoki qo'shimcha bugungi
narxda va darhol muzlatiladi; slot o'zgarsa zal ijarasi yangi slot narxida. Hammasi so'mda; `quote` faqat ko'rsatish.

**Ikki marta band qilmaslik.** Har bir yozuv filial qatorini qulflaydi (xona bronlari ham shu qulfni oladi), keyin shu
zallarda `hold`/`confirmed`/`in_progress` tadbir bilan [starts_at, ends_at) kesishishini (409 `slot_taken`) va zal ichidagi
xonaning faol broni bilan kesishishini (409 `hall_has_bookings`) tekshiradi. Teskari tomoni: banket zalidagi xonani shu
vaqtga bron qilish — 409 `banquet_conflict` (BookingService). Holatlar: hold → confirmed (zaklad to'langanda, P6-53) →
in_progress → settled; hold/confirmed → cancelled. `pos:banquet-release-holds` (har daqiqa): muddati o'tgan, to'langan
qatori yo'q `hold` bekor qilinadi (`released_at`, audit `banquet.hold_expired`). Bootstrap: `banquet` bo'limi (slotlar,
`hold_hours`, chegaralar; modul o'chiq — null). Migratsiya `2026_11_21_100100` (`banquet_settings`, `banquet_packages`,
`banquet_package_items`, `banquet_extras`, `banquet_hall_rates`, `banquet_events`, `banquet_event_halls`,
`banquet_event_lines`, `banquet_payments`).

## Tadbirlar: to'lov jadvali, bekor qilish, hisobot (P6-53)

Qoidalar va fiskal: [POS_SPEC.md](POS_SPEC.md) §4.4 "Tadbir to'lov jadvali". Hammasi `/api/v1` ostida. Kassa (PIN sessiyasi)
va web panel (oddiy kirish) — tadbirlarning o'zidek. Mavjud tadbirning puli (`pay`, bank o'tkazmasi, bekor qilish, hisobot)
`banquet` modulini so'ramaydi; jadvalni tahrirlash va qoidalarni saqlash — so'raydi (`pos.module:banquet`). Boshqa do'kon yoki
filial tadbiri/qatori — 404 (`event_not_found`, `payment_not_found`). Pul — o'nlik satr, so'mda.

Jadval (`banquet_payments`): tadbir yaratilganda yoki summasi o'zgarganda (`BanquetEventChanged`) do'kon shablonidan tuziladi
(standart: 30 % zaklad band qilishda, 40 % 14 kun oldin, qolgani tadbir kuni; butun so'm, oxirgi qator qolganini oladi; o'tgan
sana — bugun). Summa o'zgarsa farq to'lanmagan qatorlarga: oshsa — oxirgisiga (qolmagan bo'lsa tadbir kuniga yangi yakuniy
qator), kamaysa — oxiridan; to'langan qator hech qachon o'zgarmaydi; to'langandan kam bo'lsa to'lanmagan qatorlar o'chadi
(farq yakuniy hisobda qaytariladi, P6-54).

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /pos/banquets/{uuid}/payments` | `banquets.manage` yoki `pos.take_payment` | `{event{uuid, status, event_date, total, paid_total, version, billed}, summary{total, paid, outstanding, overdue, overdue_amount, overdue_count, next_due}, rows[], entries[], cancellation\|null}`; qator: `kind` deposit\|interim\|final, `due_date`, `amount`, `status` due\|paid\|refunded\|retained, `overdue`, `tender`, `reference`, `shift_id`, `fiscal{receipt_uuid, status}`, `refunded_amount`, `retained_amount`; yozuv (`entries`): `type` payment\|transfer\|refund\|retain\|transfer_void (bekor qilingan o'tkazma: iz qoladi, pul hisoblanmaydi; `reason` — sabab), `reference`, `transfer_pending`, `shift_id`, `shift_uuid` (puli qaysi smena kassasidan; kassa "boshqa kassada qaytarilgan"ni shundan biladi); `event.billed` — yakuniy hisob mavjud (jadval yopiq) |
| `PUT /pos/banquets/{uuid}/payments {rows[{uuid?, kind, due_date, amount}], version?}` | `banquets.manage` + modul | to'lanmagan qatorlar (mavjudi `uuid` bilan saqlanadi); yig'indisi qolgan summaga teng (422 `schedule_sum_mismatch`, `data.expected`); summa butun so'm (422 `amount_not_whole`; tiyinli eski qator o'zgarmasa qoladi, qismga to'lash, bank o'tkazmasi va `retained` da ham shunday); 422 `payment_not_editable`, `due_date_past`, `amount_invalid`, bir `uuid` ikki marta (`rows.N.uuid`); 409 `version_conflict`, `event_not_editable`, `event_billed`. Audit `banquet.schedule_updated` |
| `POST /pos/banquets/{uuid}/payments/{row}/pay {tender: cash\|card\|qr, amount?, card_type?, transaction_id?, reference?, shift_uuid?}` | `pos.take_payment` | `Idempotency-Key` majburiy (400 `idempotency_key_required`; o'sha kalit — o'sha to'lov). Qator yoki uning qismi (`amount`; qolgani o'sha sanali yangi qator). Pul terminalning ochiq smenasiga (409 `shift_not_open`, `shift_closed`), keyin darhol **ADVANCE** cheki. Zaklad qatori to'liq to'langanda tadbir `confirmed` (hold muddati o'chadi). Dinamik Click/Payme QR schyotga bog'langan — jadval qatori uchun hozircha statik QR. 201 `{schedule, entry, fiscal}`. 409 `payment_not_due`, `event_not_payable`, `event_billed`; 422 `amount_exceeds_row`, `tender_invalid`, `card_type_required`, `transaction_id_required`, `mxik_missing`. Audit `banquet.payment_taken` |
| `POST /pos/banquets/{uuid}/payments/{row}/bank-transfer {reference, paid_on?, amount?}` | `banquets.manage`, faqat web panel | `Idempotency-Key` majburiy. Terminal PIN sessiyasi — 403 `panel_only`. Smenasiz, cheksiz (ESF tizimdan tashqarida — egasi qarori); to'langan summaga kiradi, yakuniy chekda `prepayment`. Har biri egasiga Telegram (summa, to'lov topshirig'i, sana, kim yozdi). Shu tadbirda shu `reference` (katta-kichik harfsiz) yozilgan — 409 `transfer_duplicate` (`data.reference`). Faqat yakuniy hisobdan oldin: 409 `event_billed`. 422 `paid_on_future`. Audit `banquet.transfer_recorded` |
| `DELETE /pos/banquets/{uuid}/payments/transfers/{entry}?reason=` | `banquets.manage`, faqat web panel | Xato yozilgan bank o'tkazmasini bekor qilish (`reason` 3–500, majburiy; `Idempotency-Key` ixtiyoriy). Faqat tadbir hisobga tushmasdan oldin (409 `event_billed`) va tirik tadbirda (409 `event_not_payable`); qator qaytarilgan/ushlab qolingan — 409 `transfer_not_voidable`; o'tkazma emas — 404 `transfer_not_found`; PIN sessiyasi — 403 `panel_only`. Yozuv `transfer_void` bo'ladi (izi qoladi), qator yana `due`, `paid_total` kamayadi. Qoida: `confirmed` tadbirda boshqa hech narsa to'lanmagan bo'lsa — yana `hold` (yangi hold muddati — do'kon `hold_hours`), boshqa to'lov bo'lsa `confirmed` qoladi; `in_progress` o'zgarmaydi. Qayta bekor qilish — hech narsa o'zgarmaydi (200). Audit `banquet.transfer_voided`; egasiga Telegram. 200 — jadval |
| `GET /pos/banquets/{uuid}/cancellation?retained=` | `banquets.manage` | hisob: `{days_before, rule_percent, paid, computed_retained, retained, refund, overridden, cash_refund, transfer_refund, rows[{payment_uuid, kind, tender, amount, retain, refund, refund_path: cash_drawer\|card\|qr\|bank_transfer}]}`; `retained` — menejer summasini ko'rish |
| `POST /pos/banquets/{uuid}/cancellation {reason, retained?, override_reason?, approval_token?, cash_short_ok?}` | `banquets.manage` | `Idempotency-Key` majburiy. Ushlab qolinadigan qism eng eski to'lovlardan (zaklad birinchi), qolgani qaytariladi: naqd — shu terminalning ochiq smenasidan (409 `refund_needs_shift`; `pos.refund` yoki menejer `approval_token`), karta/QR — to'langan yo'li bilan (har biriga asl bo'nak chekiga bog'langan **REFUND** cheki), bank o'tkazmasi — `transfer_pending`. Ushlab qolingan qism — "Bekor qilish haqi" **SALE** cheki, to'lovi `prepayment`. To'lanmagan qatorlar o'chadi, tadbir `cancelled` (zal bo'shaydi). Hech narsa to'lanmagan — shunchaki bekor. 422 `override_reason_required`, `retained_invalid`; 409 `event_not_cancellable`. `cash_short_ok: false` yuborilsa va kassa hisobida naqd qaytariladigan naqddan kam bo'lsa — 409 `not_enough_cash` (`expected_cash`), hech narsa yozilmaydi; `true` bilan qayta yuborilsa bekor qilinadi (audit `cash_short`, `expected_cash`); maydonsiz (eski kassa, panel) so'ralmaydi. Audit `banquet.cancelled`; egasiga Telegram (override bo'lsa alohida qator) |
| `GET /owner/pos/banquets/payment-settings` | `banquets.manage` | `{schedule_template[{kind, percent\|null, days_before\|null}], cancellation_rules[{min_days, retained_percent}], reminder_days[], overdue_reminders, version}` (`version` 0 — standart qiymatlar) |
| `PUT /owner/pos/banquets/payment-settings {…, version?}` | `banquets.manage` + modul | shablon: 1–8 qator, oxirgisi `final` (`percent` null), ko'pi bilan bitta zaklad, foizlar jami ≤ 100; bekor qilish: 1–10 qator, `min_days` takrorlanmaydi, 0 bo'lishi shart (standart ≥ 30 kun 0 %, 14–29 kun 30 %, < 14 kun 100 %); `reminder_days` 0–60. Filialga bog'langan foydalanuvchi — 403 `store_wide_only`. Audit `banquet.payment_settings_updated` |
| `GET /owner/pos/banquets/report?branch_id&from&to` | `banquets.manage` yoki `reports.view` | tadbir sanasi bo'yicha (standart joriy oy, ≤ 366 kun): `{events, cancelled, by_status[], guests, total, received, paid, outstanding, overdue{count, amount}, retained, refunded, transfer_pending, rows[]}` (qatorda ham `received`); bekor qilinganlar `total`/`outstanding` ga kirmaydi. Review C7: `received` — kelib tushgan pul (jadval to'lovlari, bank o'tkazmalari, tadbir buyurtmasi schyotlariga kassada to'langani; avansni ayirish — `prepayment` — ikkinchi marta sanalmaydi), `paid` = `received` − `refunded` (bekor qilish va ortiqcha zaklad qaytarilgani ayirilgan), `outstanding` = `total` − `paid` (0 dan kam emas; `settled`/`cancelled` — 0); `overdue` — muddati o'tgan to'lanmagan jadval qatorlari, yakuniy schyoti tuzilgan tadbirda esa tadbir sanasidan keyin schyotda qolgani; `banquets.manage` siz telefon niqoblangan |
| `GET /owner/pos/banquets/export?…` | `banquets.manage` yoki `reports.view` | `.xlsx`: "Tadbirlar" va "Jami" ("Kelib tushgan" ustuni `received`, "To'langan" — `paid`). Audit `banquet.report_exported` |

Qo'shimchalar: X/Z (`ShiftReport`) — `banquets {taken{count, amount, cash, card, qr}, refunded{count, amount, cash}}`,
`cash.banquets` (kutilgan naqdga qo'shiladi), `cash.banquet_refunds` (ayiriladi); Z Telegram xulosasida "Tadbir avanslari"
qatori. Eslatmalar: `pos:banquet-payment-reminders` har kuni 09:05 (Toshkent) — to'lanmagan qator sanasidan `reminder_days`
oldin (standart 3 va 1) va muddati o'tgach 1-kun, keyin har 7 kunda; bir qatorga bir kunda bitta (`banquet_payment_reminders`).
Migratsiya `2026_11_21_200100` (`banquet_payment_settings`, `banquet_payment_entries`, `banquet_cancellations`,
`banquet_payment_reminders`).

**Yakuniy hisobdan keyin jadval yopiq (egasi qarori, review C2).** Tadbirning yakuniy hisobi (`POST …/settle`) boshlangan
zahoti (`banquet_settlements` qatori bor; `settled` tadbir ham) jadval o'zgarmaydi: `PUT …/payments`, qator to'lovi
(`…/pay`), bank o'tkazmasi va uni bekor qilish — 409 `event_billed`; jadval qayta tuzilmaydi. Qoldiq faqat yakuniy schyotda
kassada naqd, karta yoki QR bilan to'lanadi; **bank o'tkazmasi faqat yakuniy hisobdan oldin yoziladi** (keyin qoldiqni bank
o'tkazmasi bilan to'lab bo'lmaydi). Bekor qilingan tadbir — avvalgidek `event_not_payable` / `event_not_editable`.

Cheklar qayta yuboriladi (review C5): `pos:banquet-retry-receipts` har soatda — so'nggi 3 kundagi `error`/`failed` holatdagi
bo'nak (**ADVANCE**), qaytarish (**REFUND**: bekor qilish va ortiqcha zaklad) va ushlab qolingan (**SALE**) cheklari o'sha
kalit bilan qayta so'raladi (ikkinchi chek hech qachon chiqmaydi); `pending` — fiskal navbatniki (`fiscal:retry-pending`).
Qulflash tartibi (review C9): smena → tadbir (kassa to'lovi va bekor qilishda bir xil).

## Tadbirlar: ishlab chiqarish varag'i, shartnoma, tadbir kuni va yakuniy hisob (P6-54)

Hammasi `/api/v1` ostida; kassa (PIN sessiyasi) va web panel — tadbirlarning o'zidek, boshqa do'kon/filial tadbiri — 404.
Varaqlar, shartnoma va tadbir kunini boshlash — yangi oqim (`pos.module:banquet`); yakuniy hisob — to'lov, modul so'ramaydi.
Oshxona qog'ozlarida (varaq, bozorlik) mijoz ma'lumoti yo'q; shartnoma (ism, telefon) — faqat `banquets.manage`.
Tadbir kuni buyurtmasining izohi (`notes`; oshxona cheki va KDS ko'rsatadi) ham mijoz ma'lumotisiz:
`"Tadbir: <tadbir turi>, <zallar>, <sana>"` (masalan `Tadbir: To'y, Oq zal, 20.01.2027`) — hech qachon mijoz ismi yoki
tadbir nomi emas (nomda ko'pincha ism bo'ladi); kassadagi buyurtma sarlavhasi tadbirning o'zidan olinadi.

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /pos/banquets/{uuid}/production-sheet` (+ `/export` `.xlsx`) | `banquets.manage`, `pos.take_payment`, `reports.view` yoki `kitchen.manage` | `{event{uuid, title, event_type, event_date, local_time, halls[]…}, guests{guaranteed, minimum, actual, base, reserve_percent, planned}, stations[{station_id, name, dishes[{product_id, name, unit, quantity_per_person, quantity, kg}]}], osh\|null, warnings[]}`. base = max(kelgan, kafolatlangan, minimal); planned = base × (1 + zaxira %), yuqoriga; taom = paket (muzlatilgan snapshot) qatori × planned; kg — kg/l da o'zi, porsiyada porsiya grammi sozlangan bo'lsa; sex — taomning `kitchen_station_routes` yo'nalishi (yo'q — "Umumiy") |
| `GET /pos/banquets/shopping-list?branch_id&from&to` (+ `/export`) | o'shalar | ≤ 62 kun, standart bugun; hold/confirmed/in_progress tadbirlar: `{events[{uuid, title, event_type, event_date, slot, status, planned_guests}], dishes[] (product+birlik bo'yicha jami, quantity_per_person null), osh{persons, osh_kg, ingredients[]}}` |
| `GET /pos/banquets/osh-calculator?persons=` | o'shalar | 1–5000 kishi: `{persons, persons_per_kg, osh_kg, ingredients[{key, name, unit, per_kg, quantity}], kazans[{size_kg, count}], kazan_capacity_kg}`; osh kg = persons / persons_per_kg, keyingi 0,5 kg ga yuqoriga; qozonlar — eng kattasi qoldiq undan kichik bo'lguncha, keyin qoldiqni sig'diradigan eng kichigi |
| `GET /pos/banquets/{uuid}/warnings` | `banquets.manage`, `pos.take_payment`, `reports.view` | `{warnings[{code: guests_over_threshold\|outside_time_window, message}]}` (tadbir kartasidagi qoida; hech qachon rad etish emas) |
| `GET /pos/banquets/{uuid}/contract` | `banquets.manage` + modul | `{contract_no\|null, text, lines[], fields{}, warnings[]}`: do'kon shabloni `{{placeholder}}` lari to'ldirilgan (mijoz, sana/vaqt, zal, mehmonlar, paket, jamilar, to'lov jadvali, bekor qilish qoidalari, kotirovka valyutasi — faqat ma'lumot uchun) |
| `POST /pos/banquets/{uuid}/contract/number` | `banquets.manage` + modul | raqam bir marta: `"<yil>-<0001>"` do'kon va yil bo'yicha (qo'lda yozilgan band raqam o'tkazib yuboriladi). Audit `banquet.contract_numbered` |
| `POST /pos/banquets/{uuid}/start {version?, waiter_id?}` | `banquets.manage` yoki `pos.take_payment` + modul | `confirmed` tadbir tadbir kuni buyurtmasini ochadi (stolsiz zal buyurtmasi, `banquet_events.order_id`; joy narxi waive; ichimlik va qo'shimcha taomlar — uning oddiy raundlari) va `in_progress`. Qayta — o'sha buyurtma. 409 `invalid_transition`, `stale_version`. Audit `banquet.started` |
| `PATCH /pos/banquets/{uuid}/guests {guests_actual, version?}` | `banquets.manage` | kelgan mehmonlar (confirmed/in_progress). `{event, settlement}`. Audit `banquet.guests_actual` |
| `GET`/`PUT /pos/banquets/{uuid}/staff {user_ids[]}` | o'qish: `banquets.manage`/`pos.take_payment`; yozish: `banquets.manage` | tadbirga biriktirilgan xodimlar (ish haqi `event_rate`, turi `banquet`). Audit `banquet.staff_assigned` |
| `GET /pos/banquets/{uuid}/settlement` | `banquets.manage` yoki `pos.take_payment` | `{event, guests{…, billed}, lines[{kind, name, unit_price, quantity, persons, amount}], package_total, hall_total, extras_total, orders{lines, discount, service_charge, other_charges, total}, total, advances{total, applied, rows[]}, due, excess, settlement{status: open\|settled, bill_uuid, applied_amount, excess_amount, excess_status: none\|pending\|refunded, extra_bills[{uuid, status, total, paid_amount}], extra_bills_notice\|null}\|null, warnings[]}`; `extra_bills` — tadbir buyurtmasining yakuniy hisobdan tashqari schyotlari (har biri o'z cheki bilan), `extra_bills_notice` — ular bor bo'lsa kassaga tushuntirish matni |
| `POST /pos/banquets/{uuid}/settle {shift_uuid?, version?, approval_token?, cash_short_ok?}` | `pos.take_payment` | `Idempotency-Key` majburiy (428). Paket × max(kelgan, kafolatlangan, minimal) + zal + qo'shimchalar buyurtmaning `banquet` charge'i bo'ladi, jadvalning to'lanmagan qatorlari o'chadi, buyurtma bitta schyot qilinadi va to'langan zakladlar (kassa + bank o'tkazmasi) `prepayment` bilan ayiriladi. Qoldiq — `POST /pos/bills/{uuid}/payments` istalgan usulda; schyot yopilganda BITTA **SALE** cheki (to'liq summa, zakladlar — to'lovning `prepayment` qismi, o'z shakllarida), buyurtma yopiladi, tadbir `settled`, zal bo'sh. Zaklad summadan ko'p — schyot zakladdan to'liq, ortig'i eng yangi zakladdan **REFUND** chekida (naqd — ochiq smena, `pos.refund` yoki menejer tasdig'i; yo'q bo'lsa `excess_status: pending`). `cash_short_ok: false` yuborilsa va kassa hisobida naqd qaytariladigan ortiqchadan kam bo'lsa, yakuniy hisob baribir yopiladi, qaytarish `pending` qoladi va javobda `excess_short: {expected_cash}` keladi (aks holda `null`): kassir rozi bo'lsa — `settlement/refund-excess` `cash_short_ok: true` bilan; maydonsiz (eski kassa) so'ralmaydi. Pul qo'yilmagan schyotni qayta `settle` qayta hisoblaydi; faqat zaklad ayirilgan (chek chiqmagan) schyotga keyin qator qo'shilsa — ayirish qaytadi, schyot bekor bo'lib bitta yangi yakuniy schyot tuziladi; boshqa pul tushgan bo'lsa — o'sha schyot qaytadi. Yakuniy schyot to'langandan (chek chiqqandan) keyin qo'shilgan qatorlar — qayta `settle` ularni alohida schyot qiladi (`bill` — shu schyot, alohida chek). `{settlement, bill, excess_short, refund_entries}`: `refund_entries` — ortiqcha zaklad uchun aynan shu so'rov yozgan pul yozuvlari (yo'q bo'lsa bo'sh). 409 `invalid_transition`, `order_closed`, `shift_not_open`, `stale_version`; 422 `mxik_missing` |
| `POST /pos/banquets/{uuid}/settlement/refund-excess {approval_token?, cash_short_ok?}` | `pos.take_payment` | `Idempotency-Key` majburiy. Ortiqcha zakladni qaytarish (yuqoridagidek). Yakunlangan tadbir schyotining `prepayment` to'lovi keyin qaytarilsa (`POST /pos/refunds`, to'liq yoki qisman), summa zakladga bo'shaydi: `excess` — mijozga beriladigan summa, `excess_status: pending`, `due` 0; shu yo'l bilan bir marta beriladi. `cash_short_ok: false` yuborilsa va kassa hisobida naqd shu summadan kam bo'lsa — 409 `not_enough_cash` (`expected_cash`), hech narsa yozilmaydi; `true` bilan qayta yuborilsa beriladi (audit `cash_short`, `expected_cash`); maydonsiz (eski kassa) so'ralmaydi. 403 `approval_required`, 409 `refund_needs_shift`. Audit `banquet.excess_refunded`. Javobda `refund_entries` — aynan shu so'rov yozgan pul yozuvlari: kassa chekni va qutini faqat shular uchun ochadi; bo'sh ro'yxat — bu so'rov hech narsa bermadi (pulni shu orada boshqa kassa qaytargan). O'sha kalit bilan takror — o'sha ro'yxat |
| `GET`/`PUT /owner/pos/banquets/ops-settings` | `banquets.manage` (PIN sessiyasi emas; yozish + modul) | `{reserve_percent (0–50), osh{persons_per_kg, ingredients[{key, name, unit kg\|l\|dona, per_kg}], kazans[], product_ids[]}, portion_weights[{product_id, grams}], mxik{package, hall, extra: {mxik, package_code}}, contract_template, contract_template_is_default, contract_placeholders[], version}`; 409 `version_conflict`; filialga bog'langan foydalanuvchi yozsa — 403 `store_wide_only`. Audit `banquet.ops_settings_updated`: paket kodlari ochiq, osh ingredienti kaliti `slug` nomi bilan, shartnoma shabloni — farq xulosasi `{length, lines, sha1}` (+ yangi tomonda `changed_lines` — o'zgargan dastlabki 20 qator raqami, 1 dan) |

Schyotda (`BillPresenter`): `banquet_amount`, `banquet_lines[{kind, name, quantity, unit, amount}]`. Chek qatorlari: "Banket
paketi: <nomi>" (kishi), har zal ijarasi, har qo'shimcha — MXIK `ops-settings` dan (buxgalter tasdiqlaydi). Xizmat haqi faqat
tadbir kuni buyurtma qatorlariga (filial qoidasi bilan); paket, zal va qo'shimchalarga yo'q. Ish haqi: `settled` tadbir
biriktirilgan har xodimga (yo'q bo'lsa buyurtma ofitsiantiga) `event_rate` ning `banquet` turida bitta tadbir; schyotning o'zi —
oddiy sotuv (paket charge — sotuv emas). Migratsiya `2026_11_21_300100` (`banquet_ops_settings`, `banquet_event_staff`,
`banquet_settlements`, `orders.banquet_amount/banquet_lines`, `order_bills.banquet_amount`).

**Tadbir kuni buyurtmasi faqat yakuniy hisob orqali (review P6 wave 5, C1, C8, C10).** `in_progress` tadbirning buyurtmasida
schyot tuzish (`POST /pos/orders/{uuid}/bills`, bo'lish ham), ofitsiantning schyot so'rovi (`print-request`, yangi schyot kerak
bo'lsa) va to'lov (`POST /pos/bills/{uuid}/payments`) — 409 `banquet_settle_first` (`data.event_uuid` — tadbir uuid'i, kassa
"Yakuniy hisob"ga o'tkazadi), faqat yakuniy hisob schyoti (`banquet_settlements.bill_id`) to'lanadi; u to'langach (chek
chiqqach) keyingi schyotlar oddiy. Boshqa buyurtmalar o'zgarmaydi; oflayn olingan to'lov sinxronda rad etilmaydi. Bu qoidadan
oldin buyurtmasi to'g'ridan-to'g'ri to'lanib yopilgan ("qotib qolgan") tadbirda `settle` buyurtmani qayta ochadi (holat
`ready`, audit `banquet.order_reopened`) va faqat banket summasi (paket, zal, qo'shimchalar) schyotini tuzadi, zakladlar
`prepayment` bilan ayiriladi — bu eski holatda ikki sotuv cheki bo'ladi (ichimliklar va yakuniy hisob). Bir vaqtda ikki
kassa `settle` qilsa — buyurtma, tadbir va yakuniy hisob qatorlari qulf ostida (to'lovdagidek: buyurtma → tadbir), schyot
shu tranzaksiyada: bitta schyot. Bitta yakuniy
hisob — bitta chek; chekdan keyin qo'shilgan buyurtma — o'z schyoti va cheki (audit `banquet.settlement_extra_bill`; tadbir
yopilganda `orders_total`/`total` shu bilan yangilanadi). Chek chiqmagan, faqat zaklad ayirilgan schyotni qayta tuzish —
audit `banquet.settlement_rebilled`.

**Tadbir summalari (review C4, C12).** Tadbir (`GET /pos/banquets`, `/calendar`, `/{uuid}`) qo'shimcha maydonlar: `paid`
(o'nlik satr: kelib tushgan − qaytarilgan, hisobotdagidek — yakuniy schyotga kassada to'langani ham) va `refunded`;
`outstanding` = `total` − `paid` (0 dan kam emas; `settled`/`cancelled` — `0.00`). `paid_total` — ustunning o'zi: jadval
bo'yicha kelib tushgan pul (qaytarishda kamaymaydi). `guests_billed` = max(kelgan, kafolatlangan, minimal) — yakuniy
hisobdagidek.

## Ko'p brend, ingredient stop-list, kanal tushumi (P6-55)

Dark kitchen (E6, B9). Hammasi `/api/v1` ostida; boshqa do'konning brendi yoki ingredienti — 404; har o'zgarish auditda. Brendsiz va
ingredientsiz do'konda hech narsa o'zgarmaydi (katalog, kanal narxi, stop-list va KDS shakllari avvalgidek). Modullar: `multi_brand`
(Pro, `aggregator_orders` bilan; `dark_kitchen` profilida yoqiq), `ingredient_stoplist` (Pro, `aggregator_orders` bilan; faqat `dark_kitchen`
profilida yoqiq). Modul faqat sozlash va yangi oqimni yopadi: brend qoidalari, filial o'chirgichi va ingredient to'xtatilishi
modul o'chsa ham amalda qoladi, ingredientni qayta ochish modul so'ramaydi. Mini App / Telegram'da brend bo'yicha alohida vitrina —
bu bosqichda yo'q (katalogda faqat `brand` filtri).

| Yo'l | Ruxsat | Qisqacha |
|---|---|---|
| `GET /owner/brands` | `menu.view`/`menu.manage` + `multi_brand` | `{brands[{id, uuid, name, short_code, color, logo_url, is_active, sort_order, products_count, channels[{channel, is_hidden, price_percent}], off_branch_ids[]}], channels_available[]}` |
| `POST /owner/brands {name, short_code, color?, logo_url?, is_active?, sort_order?}` / `PATCH /owner/brands/{id}` / `DELETE /owner/brands/{id}` | `menu.manage` (PIN sessiyasi emas) | `short_code` 1–8 harf/raqam, do'konda yagona (katta harf); `color` `#RRGGBB`. Nofaol brend taomlari hamma kanalda yashirin. O'chirilsa taomlari asosiy brendga o'tadi, sotilgan qatorlar o'z nusxasini saqlaydi. Audit `brand.created/updated/deleted` |
| `PUT /owner/brands/{id}/channels {channels[{channel, is_hidden, price_percent}]}` | `menu.manage` | brend × kanal: `is_hidden` — o'sha kanalda sotilmaydi; `price_percent` (−90…+300) — taomlari o'sha kanalda shuncha foiz qimmat/arzon, butun so'mga half-up; taomning o'z kanal narxi (`channel_prices`) bo'lsa o'sha ustun. `ChannelMenu` (katalog, checkout, kassa) va `PriceHistory` (oflayn narx) shuni o'qiydi; `menu_version` o'zgaradi. Audit `brand.channels_changed` |
| `PUT /owner/brands/{id}/branches {branches[{branch_id, is_active}]}` | `menu.manage` | filial × brend: o'chiq filialda brend taomlari stop-listdagidek yopiq (`MenuAvailability`, checkout 422, sabab "<brend> bu filialda o'chirilgan"); `menu.availability_changed` (`reason: brand`). Har yuborilgan filialda `menu.manage` kerak: filialga bog'langan foydalanuvchi faqat o'z filialini (boshqasi — 403). Audit `brand.branches_changed` |
| `PUT /owner/product-brands {brand_id\|null, product_ids[]}` | `menu.manage` | taomlarni brendga (null — asosiy brend) o'tkazadi (500 tagacha); `{changed, brand_id}`. Audit `brand.products_assigned` |
| `GET /owner/ingredients?branch_id` | `menu.view`/`menu.manage`/`stoplist.manage` + `ingredient_stoplist` | `{branch_id, ingredients[{id, uuid, name, unit, links[{product_id, name, is_critical}], stopped[{branch_id, entry_id, reason, until}], stopped_here}]}` (terminal PIN sessiyasi ham — 2-bosqich kassa/KDS). Filialga bog'langan foydalanuvchi (yoki filial terminali) `stopped[]` da faqat o'z filialini ko'radi |
| `POST /owner/ingredients {name, unit?}` / `PATCH /owner/ingredients/{id}` / `DELETE /owner/ingredients/{id}` | `menu.manage` | nom do'konda yagona (katta-kichik harf farqsiz). O'chirilsa bog'lanishlar ketadi, to'xtatilgan filiallarda taomlar qayta ochiladi. Audit `ingredient.*` |
| `PUT /owner/ingredients/{id}/products {links[{product_id, is_critical}]}` | `menu.manage` | bog'lanishlarni almashtiradi (1 000 tagacha). `is_critical` (standart true) — ingredient to'xtasa taom yopiladi; false — sotuvda qoladi, mavjudlikda `limited_products` |
| `POST /owner/ingredients/{id}/link-categories {category_ids[], is_critical?}` | `menu.manage` | kategoriya (va pastki kategoriyalari) taomlarini qo'shadi; `added` |
| `POST /owner/ingredients/{id}/stop {branch_id?, reason?, until?}` | `stoplist.manage` (o'z filiali) + `ingredient_stoplist` | "Tovuq tugadi": oddiy stop-list yozuvi (`subject_type: ingredient`; `GET /owner/stop-list` da ham ko'rinadi, `POST /owner/stop-list {type: ingredient}` ham shu — modul tekshiriladi). Muhim bog'langan hamma taom shu filialda bir vaqtda, barcha brend va kanalda yopiladi; `until` — o'zi ochiladi (`menu:expire-stop-list`). 201 `{entry_id, branch_id, ingredient_id, reason, until, closed_product_ids[]}`. `Idempotency-Key` ixtiyoriy. Broadcast `menu.availability_changed` (`items`: yopilgan taomlar `type: product` + `type: ingredient`) |
| `DELETE /owner/ingredients/{id}/stop?branch_id` | `stoplist.manage` | qayta ochadi (modul so'ramaydi); o'z yozuvi bilan to'xtatilgan taom yopiq qoladi. 404 — filialda to'xtatilmagan |
| `GET /owner/reports/channel-revenue?from&to&branch_id` | `reports.view` + `multi_brand` | davr (≤ 366 kun, do'kon vaqt zonasi, UTC'da solishtiriladi; standart bugun) × kanal × brend: `rows[{channel, channel_label, commission_percent, commission_source: owner\|billing, brand_id (null — asosiy brend), brand_name, brand_code, brand_color, orders, gross, discounts, refunds, commission, net}]`, `by_channel[]`, `by_brand[]`, `totals`. Qoidalar pastda |
| `GET /owner/reports/channel-revenue/export?…` | `reports.view` + `multi_brand` | `.xlsx`: "Qayerdan va qaysi brend", "Qayerdan kelgan", "Brendlar" (har birida "Jami"). Audit `report.channel_revenue_exported` |
| `GET /owner/channel-commissions` / `PUT {rates[{channel, percent 0–100, note?}]}` | o'qish `settings.manage`/`reports.view`; yozish `settings.manage` | egasining kanal komissiyasi (agregator — Yandex, Uzum o'zinikini oladi). Kanal yo'q bo'lsa buyurtmaning RIZQIM komissiyasi. Audit `settings.channel_commissions_changed` |

Kanal tushumi qoidalari: buyurtmalar — `delivered` yoki keyin `refunded`, joylashtirilgan kuni bo'yicha; `gross = total_price +
discount` (yetkazish, xizmat, qadoq qatorlari bilan), `discounts = discount`, `refunds` — POS qaytarishlari
(`pos_refunds`) pul qaytarilgan smenaning biznes kunida: sotuv kunida qaytarilgani o'z buyurtmasi bilan, keyingi kundagisi o'sha kunda
(`orders` va `gross` 0 bo'lgan qator), sotuv kuni o'zgarmaydi; qaytarishsiz `refunded` buyurtmada to'liq summa; `commission` — egasining kanal foizi × `total_price`, bo'lmasa
buyurtmaning `commission_amount` (docs/BILLING.md); RIZQIM'ning o'z kanallarida (`telegram`, `mobile`) egasi foiz qo'ygan bo'lsa ham haqiqatda
olingan `commission_amount`; foiz × (`total_price` − `delivery_price`) faqat snapshot'i yo'q buyurtmaga (`commission_rate` NULL va summa 0); `net = gross − discounts − refunds − commission`. RIZQIM kuryeri yetkazgan buyurtmada yetkazish haqi `gross` ga, RIZQIM ko'targan qaytarish `refunds` ga kirmaydi (BILLING.md). Bir nechta brendli buyurtma
brendlarning qator summasi ulushida bo'linadi (oxirgi brend yaxlitlash qoldig'ini oladi, brend qatorlari buyurtmaga aynan teng);
`orders` buyurtmani har brendda bir marta, kanal va jami qatorlarida bir marta sanaydi.

Mavjud endpointlarga qo'shimchalar (additive):
- Katalog (`GET /catalog?store_id=…`): mahsulotda `brand_id`; `brand=<uuid|id>` — faqat shu brend taomlari (nofaol yoki noma'lum
  brend — 404); brendli do'konda `brands[{id, uuid, name, code, color, logo_url}]` (shu kanalda sotiladiganlari). POS katalogi
  (`GET /pos/catalog`) — har doim `brands[]` (brendsiz do'konda bo'sh).
- Mavjudlik (`availability`, `GET /catalog/availability`): ingredient yoki o'chiq brend yopgan taomlar `stopped.products` va
  `stop_list` da (`type: product`, `id: null`, sabab "Tovuq tugadi" yoki yozuvdagi sabab); yangi `stopped_ingredients[{id,
  ingredient_id, name, reason, until}]` va `limited_products[{product_id, ingredient_ids[]}]` (bo'sh ro'yxatlar). Checkout
  (`OrderLineBuilder::stopList`) xuddi shuni rad etadi.
- Buyurtma qatori brendni sotilgan paytdagi nusxa sifatida saqlaydi (`order_items.brand_id`, `brand {id, name, code, color}`;
  kombo qismi kombo brendida): oshxona chiptasi (`GET /staff/kitchen/tickets`) va POS buyurtmasi qatorida `brand` (faqat brendli
  qatorda), chiptada `brands[]` (faqat brendli chiptada) — yorliq va KDS belgisi (2-bosqich) shundan.
- Migratsiyalar: `2026_11_21_400100` (`brands`, `branch_brands`, `brand_channels`, `products.brand_id`, `order_items.brand_id`,
  `order_items.brand`), `2026_11_21_400200` (`ingredients`, `product_ingredients`, `channel_commissions`).

## Market o'qish modeli (M2)

Mijozning ko'rish so'rovlari (`GET /stores`, `GET /catalog`, `GET /catalog/availability` filialsiz) M2 dan boshlab
jadvallardan emas, Redis'dagi tayyor hujjatlardan javob beradi (`backend/app/Domain/Marketplace`). JSON avvalgidek;
qo'shimchalar quyida. Buyurtma (`POST /orders`) **hech qachon** keshni o'qimaydi: narx, mavjudlik, do'konning
ochiq/pauza/qarz holati jonli jadvallardan tekshiriladi (`MarketplaceCheckoutTest`).

**Qo'shimcha maydonlar (additive).**
- Do'kon kartasi (`/stores` har elementi, `/catalog?store_id=` dagi `store`): `accepting_orders` (bool) = hozir ochiq
  (`is_open`, ish soati) va `is_order_locked` emas va (yoqilgan bo'lsa) terminal bilan aloqa bor.
- H2-F: `is_open` = do'kon qo'lda yopilmagan va kamida bitta filiali hozir buyurtma oladi (filialning o'z ish vaqti, bo'lmasa
  do'konniki). `opens_at` (`"09:00"` yoki `null`): yopiq do'konning eng yaqin ochilishi, do'kon vaqt mintaqasida. `branches[].is_open` va
  `/catalog/availability` (`branch_id` siz) dagi `branches[].is_open`: shu filial hozir oladimi. Olib ketish ro'yxatida
  `pickup_branch_id` — eng yaqin **ochiq** filial.
- `branches[]`, masofa (`min_distance`) va joylashuv filtri faol emas yoki o'chirilgan (`is_active = false`) filialni
  hisobga olmaydi; hamma filiali shunday do'kon `GET /stores` va lentada yo'q. Pauzadagi yoki yopiqlari bor (`is_open: false`).
  Hududlar bilan yetkazadigan do'konda bu faqat `branches[]` ga tegishli: ro'yxat va masofa hamma filiali bo'yicha.
- `lat` va `lng` haqiqiy nuqta bo'lmasa (−90…90, −180…180), koordinata yuborilmagandek javob beriladi.
- `GET /stores?page=1&per_page=20`: `page` yoki `per_page` yuborilsa bitta sahifa (standart 20, ko'pi bilan 50, eng
  yaqini birinchi) va `meta: {page, per_page, total, last_page}`. Ularsiz — avvalgidek hamma do'kon, `meta` siz.
  `for=checkout` (savat) avvalgidek jonli bazadan; savat manzil nuqtasi bo'lsa `lat` va `lng` ni ham yuboradi.
- `GET /catalog?lat&lng&view=cards&limit=20`: to'liq mahsulot o'rniga kichik kartalar (standart 20, ko'pi bilan 50):
  `{id, uuid, store_id, category_id, name, description, image_url, image_thumb_urls, batch_tracked, price, unit,
  needs_options, variant, store: {id, uuid, name, address, logo_url, accepting_orders}}`. `price` — eng arzon variant narxi (kanal
  narxi, decimal satr); `unit` — shu narx qaysi birlikda (`piece`, `kg`, `l`; o'sha variantniki, `price` null bo'lsa null):
  `needs_options=true` (variant null) kartada ham "/ kg" ko'rsatish uchun. `store.accepting_orders` — do'kon ro'yxatidagi
  bilan bir xil qoida va yangilik (har so'rovda hisoblanadi, keshlangan lentaga yozilmaydi): ikkinchi so'rovsiz "buyurtma
  qabul qilmayapti" ko'rsatish mumkin. `needs_options=true`: variant tanlash, modifikator, og'irlik yoki kombo kerak — to'liq
  mahsulotni `GET /catalog?store_id={store.uuid}` dan oling. `false` bo'lsa `variant` = `{id, uuid, name, price, unit,
  stock}`, savatga to'g'ridan qo'shsa bo'ladi. `categories`, `promos` avvalgidek; `highlight_product` ham karta.
  `view` siz eski javob (50 ta to'liq mahsulot) bir reliz davomida ishlaydi.

**ETag.** Uchala so'rov `ETag` va `Cache-Control: private, no-cache` beradi (M2-2 `ConditionalGet`, 7.1-bo'lim): mos
`If-None-Match` bilan `304`. Muddati: `/catalog` 30 s, `/stores` 60 s, `/catalog/availability` 15 s (soat bilan
o'zgaradigan narsalar: ish soati, stop-list `until`, bugungi menyu). Do'kon tokeni o'zgarsa (menyu, stop-list, do'kon,
filial, sharh, kategoriya, to'lov tizimi) darhol `200`. 60 tadan ko'p do'kon ko'rsatgan javob (`/stores` sahifasiz
katta hudud) `ETag` siz.

**Eskirish (eng ko'pi).** "Darhol" = commit'dan keyingi birinchi so'rovda (do'kon tokeni o'zgaradi, eski `ETag` `200`
oladi); qolgan vaqt klientning so'rash oralig'i.
- Do'kon menyusi (`/catalog?store_id`): narx, variant, kanal narxi, taom holati, do'kon kartasi, filiallar — darhol;
  hech qanday token o'zgartirmagan yozuv bo'lsa 1 soat (`ttl.menu`).
- Lenta kartasi (`/catalog` `view=cards` va eski lenta): narx, kanal narxi, variant, o'chirilgan/yashirilgan taom — darhol
  (pul har o'qishda undagi do'konlarning tokenlari bilan solishtiriladi, birortasi o'zgargan bo'lsa qayta quriladi).
  Pulga yangi taom tushishi (tasodifiy tanlov) va token o'zgartirmagan yozuv — ko'pi bilan 120 s (`ttl.feed`).
- Hudud ro'yxati (`/stores`) va lentadagi `store.accepting_orders`: do'kon kartasi, `is_order_locked` (qarz chegarasidan
  o'tishi do'kon tokenini o'zgartiradi) — darhol; kartadagi xom `debt_balance`/`subscription_debt` raqamlari (har
  buyurtmada o'zgaradi, token o'zgartirmaydi) — ko'pi bilan 120 s (`ttl.area`). Hududga yangi do'kon/filial: darhol
  hujjatda; eski `ETag` bilan `304` ko'pi bilan 60 s (`/stores` muddati).
- Mavjudlik (stop-list, tugadi, partiya): darhol, soat bilan o'zgarganlari 15 s.
- Kategoriyalar, bannerlar: darhol (yozuvda), token o'zgartirmagan yozuv 600 s; banner jadvali har so'rovda tekshiriladi.
- `ETag` dagi do'kon tokenlari hujjat o'qilgan tokenlar (ma'lumotdan OLDIN o'qilgan): yangi token eski tanaga hech qachon
  yopishmaydi.

## Ilova xatolari (P to'lqini, 6-qadam)

Ilovalar (hamkor paneli, boshqaruv markazi, Mini App, kassa ilovalari) o'z xatolarini **o'z serverimizga** yuboradi;
yangi kutubxona (Sentry SDK) yo'q. Reja: [ANALYTICS_PLAN.md](ANALYTICS_PLAN.md) (4.7, A.3, A.4). Kod:
`App\Domain\ClientErrors\{ClientErrorIngestor, ClientErrorScrubber, ClientErrorCaller, ClientErrorLimits, ClientErrorCounters}`,
`App\Http\Controllers\Api\V1\ClientErrors\ClientErrorController`, `AdminMonitoringClientErrorController`; jadvallar
`client_error_groups` (bir xil xatolar guruhi) va `client_error_reports` (saqlangan namunalar, oylik bo'laklar).
Sozlamalar: `config/client_errors.php`; `CLIENT_ERRORS_ENABLED=0` bo'lsa endpointlar `202` qaytaradi va hech narsa yozmaydi.

### `POST /client-errors` va `POST /pos/client-errors`

| Endpoint | Kim | `app` qiymatlari | Limit |
|---|---|---|---|
| `POST /client-errors` | token **shart emas** (kirish sahifasidagi xato ham yuboriladi); `Bearer` token bo'lsa xabar shu foydalanuvchi va uning ovqatxonasiga bog'lanadi. `platform_admin` faqat amaldagi boshqaruv markazi sessiyasi tokeni bilan qabul qilinadi (admin guard tekshiruvlari: muddat, faol xodim, 2FA yoqilgan), aks holda tashlanadi | `partner_web`, `platform_admin`, `miniapp` | kirgan foydalanuvchi: 30/daq va 300/kun (foydalanuvchi bo'yicha); tokensiz: 10/daq va 300/kun (IP bo'yicha; IPv6 manzil /64 tarmog'i bo'yicha) |
| `POST /pos/client-errors` | kassa qurilmasi tokeni (`auth:device`); xabar qurilma va uning ovqatxonasiga bog'lanadi | `pos_cashier`, `pos_waiter`, `pos_kds`, `pos_display` | qurilma bo'yicha 60/daq |

Ikkalasi ham tenant yo'nalishi emas va umumiy `api` limitiga kirmaydi (o'z limitlari: `client-errors`,
`pos-client-errors`), shuning uchun tinimsiz xato berayotgan ekran buyurtma yoki to'lov so'rovlarining limitini yemaydi.
`POST /pos/client-errors` boshqa POS o'zgarishlari kabi ixtiyoriy `Idempotency-Key` oladi: ilova fayldagi navbatdan
qayta yuborgan paket (birinchi javob yo'qolgan bo'lsa) bir marta sanaladi.

Serverda ikkala yo'l nginx'da o'z `location`iga ega (tana ≤ 128 KB, `413` nginx'ning o'zidan) va statistika bilan bir
xil kichik php-fpm pulida (`analytics`, [OPERATIONS.md](OPERATIONS.md) 14-bo'lim) ishlaydi: kassaning xato xabarlari ham
endi `critical` pulga **tushmaydi**. Pul limitlari statistika bilan umumiy (bir mijozga `NGINX_ANALYTICS_RATE`, standart
30/daq + burst); yuklama paytida xabar `503`/`429` bilan yo'qolishi mumkin — ilovalar navbatdan qayta yuboradi.

**Saqlash chegaralari** (`config/client_errors.php` → `limits`; chegaradan oshgani tashlanadi, javob baribir `202`):

| Nima | Kirgan foydalanuvchi | Kassa qurilmasi | Tokensiz |
|---|---|---|---|
| Yangi guruh (yangi xato), soatiga, bitta yuboruvchi | 30 (foydalanuvchi) | 30 (qurilma) | 10 (IP; IPv6 — /64) |
| Yangi guruh, soatiga, butun toifa, har ilova | 300 | 300 | 50 |
| Namuna, bir guruhdan soatiga | 20 (umumiy, tokenli) | 20 (umumiy, tokenli) | 3 (alohida hisob) |
| Namuna, bir ilovadan soatiga | 500 (tokenli) | 500 (tokenli) | 100 (alohida hisob) |
| Xabar, kuniga | ovqatxona bo'yicha 10 000 | qurilma bo'yicha 2000, ovqatxona bo'yicha 10 000 | — (so'rov limitlari) |

Har toifaning hisoblagichi alohida: tokensiz yuborilgan uydirma xabarlar kirgan foydalanuvchilar va kassalarning
byudjetini yemaydi.

**Tokensiz xabar** (kirish sahifasi, yaroqsiz token) faqat guruhning `total`ini oshiradi: ogohlantirish hisoblagichlariga
(`threshold`, `threshold_secondary`) **kirmaydi**, "hal qilindi" guruhni qayta **ochmaydi**, `last_release`ni
**o'zgartirmaydi**. Faqat tokensiz xabarlar ko'rgan guruh `anonymous_only: true` bo'ladi; unga birinchi tokenli xabar
kelganda guruhning `type` va `message`i o'sha xabarnikiga almashtiriladi (`confirmed_at`).

So'rov tanasi (ko'pi bilan 128 KB, 1–10 ta xabar):

```json
{
  "reports": [
    {
      "app": "partner_web",
      "type": "TypeError",
      "message": "Cannot read properties of undefined (reading 'total')",
      "stack": "TypeError: ...\n    at OrderCard (https://.../page-3f2a.js:1:1234)",
      "release": "1.4.2",
      "platform": "web",
      "path": "/orders/15234?tab=pay",
      "context": { "screen": "orders", "online": true }
    }
  ]
}
```

| Maydon | Qoida |
|---|---|
| `app` | majburiy, yuqoridagi ro'yxatdan (boshqa endpointning ilovasi tashlab yuboriladi) |
| `type`, `message` | kamida bittasi bo'lishi shart; `type` — 120 bayt, bir qator, oddiy belgilar; `message` — 500 bayt |
| `stack` | ixtiyoriy, 8 KB gacha saqlanadi (ortig'i kesiladi) |
| `release` | ixtiyoriy; faqat versiya (`1.4.2`, `1.4.2+57`, `2.3.1-beta.2`, `web-1.4.2`, `v1.4`; jami ko'pi bilan 6 ta raqam; old qo'shimcha: `v`, `web`, `app`, `pos`, `miniapp`, `partner`, `admin`, `cashier`, `waiter`, `kds`, `display`, `android`, `ios`, `release`, `build`; `+`/`-` dan keyin: ixtiyoriy `alpha`/`beta`/`rc`/`dev`/`pre`/`build`/`hotfix`/`staging`/`prod`/`debug`/`release` va 5 tagacha raqam) yoki git commit (7–12 yoki to'liq 40 ta hex belgi, ichida harf bo'lishi shart). Boshqasi (sana ko'rinishidagi `2026.12.21`, 32 belgilik hex, ism, telefon) **saqlanmaydi** (`null`) |
| `platform` | ixtiyoriy; faqat ro'yxatdan (kichik harfga o'tkaziladi): `web`, `android`, `ios`, `windows`, `linux`, `macos`, `sunmi`, `unknown`, Telegram nomlari `tdesktop`, `weba`, `webk`, `webz`, `unigram`; ixtiyoriy qisqa versiya bilan (`android 14`, `ios 17.2`). Boshqasi saqlanmaydi |
| `path` | ixtiyoriy; server yo'nalishga aylantiradi: sxema va host (`//host` ham), `?...` va `#...` olib tashlanadi; bo'lak faqat qisqa lotin harflari (`_`, `-`, `~`) bo'lsa qoladi; raqam → `:id`, UUID → `:uuid`, `%`-kodlangan yoki lotin bo'lmagan bo'lak → `:enc`; ichida raqam, nuqta, `@` bor yoki 16 va undan uzun bo'lak (ism, login, taklif/tiklash tokeni) → `:token`. `v1`, `v2` va ekran klassi nomi (`OrderDetailsScreen`, oxiri `Screen`/`Page`/`View`/`Dialog`/`Sheet`/`Tab`) qoladi. `/orders/15234?tab=pay` → `/orders/:id`, `/users/ali.valiyev/orders` → `/users/:token/orders`; 200 bayt |
| `context` | ixtiyoriy tekis lug'at, **faqat ruxsat etilgan kalitlar** (pastdagi ro'yxat); boshqa har qanday kalit, ichma-ich qiymat va `null` tashlanadi; jami 1 KB (PostgreSQL `jsonb` matni bo'yicha o'lchanadi, sig'magan kalitlar oxiridan tashlanadi) |

**`context` kalitlari (ruxsat ro'yxati; frontend va POS ilovalari faqat shularni yuboradi).** Ilova va qurilma haqidagi
faktlar, odam haqida emas:

| Kalitlar | Qiymat |
|---|---|
| `screen`, `route`, `component`, `action`, `online`, `locale`, `build`, `status`, `status_code`, `method`, `endpoint`, `connection`, `retry`, `count`, `device_model`, `os`, `os_version`, `orientation`, `memory_mb`, `offline_queue`, `paired` | mantiqiy; butun son (7 raqamdan kam, ya'ni ±999 999 gacha); kasr son (chekli, ±999 999 gacha, 3 xonagacha yaxlitlanadi); yoki 120 baytgacha matn (erkin matn kabi tozalanadi). Kattaroq son (telefon yoki Telegram ID bo'lishi mumkin), `1e300` kabi sonlar, massiv va obyekt **tashlanadi** |
| `branch_id`, `order_id` | faqat butun son, 1 … 99 999 999 (raqamli satr `"12"` songa aylantiriladi); boshqasi tashlanadi |

Kalit nomi aynan shunday (kichik harf, `_`) yozilishi shart. Ro'yxatda yo'q narsa (`note`, `customer_name`, `phone`,
`user_id`, `telegram_id` ...) qiymatidan qat'i nazar saqlanmaydi. Yangi kalit kerak bo'lsa —
`ClientErrorScrubber::CONTEXT_KEYS` ga qo'shiladi (shaxsiy ma'lumot emasligi ko'rib chiqilgach).

Javob har doim `202 {accepted, dropped}` (qaysi xabar tashlangani aytilmaydi). Tashlanadi: obyekt bo'lmagan xabar,
noma'lum yoki boshqa endpointga tegishli `app`, sessiyasiz `platform_admin`, `type` ham `message` ham yo'q xabar,
yuqoridagi saqlash chegaralaridan oshgan xabarlar, va baza qabul qilmagan namuna (qolgan xabarlar saqlanadi; butun paket
saqlanmasa ham javob `202`, `500` emas). `422` — faqat konvert buzuq bo'lsa (`reports` yo'q, 10 tadan ko'p, noma'lum
yuqori darajali maydon); `413` — tana 128 KB dan katta; `429`/`503` — limit.

**Kim yuborgani faqat tokendan olinadi**, tanadagi `user_id`/`store_id` e'tiborga olinmaydi. Boshqaruv markazi sessiyasi
tokeni tanib olinadi, lekin xabar sessiyaning "faolligi" hisoblanmaydi (ishlatilmayotgan admin sessiyasini uzaytirmaydi).

**Tozalash (PII).** Hech narsa saqlanmasidan va guruhlanmasidan oldin har matn `ClientErrorScrubber` dan o'tadi
(avval tozalanadi, **keyin** kesiladi; 32 KB dan uzun kirish kesilsa, oxirgi so'zlari ham tashlanadi — yarim kesilgan
sir qolmaydi). Tartib:

1. **Bir xil yozuvga keltirish:** UTF-8, NFKC (to'liq enli `９９８` raqamlar oddiy raqamga), har qanday Unicode bo'shlig'i
   (NBSP, U+202F, U+3000 ...) oddiy bo'shliqqa, ko'rinmas belgilar olib tashlanadi, `%20` va ustma-ust `%25` ochiladi.
2. **So'rov parametrlari:** URL'ga o'xshagan har so'zdan keyingi `?...` va `#...` (sxema shart emas:
   `api/v1/customers?...`, `rizqim.uz/orders?...`); ichida `kalit=qiymat` bo'lsa — **qator oxirigacha** (qiymatda
   bo'shliq bo'lishi mumkin: `?name=Ali Valiyev&addr=...`). Stack qatoridagi `:qator:ustun` qoladi.
3. **Telegram va shaxs:** initData'ning `user=...` qiymati (necha marta `%`-kodlangan bo'lsa ham), `"first_name":"..."`,
   `name: ...`, `address=...`, `phone`, `email` kabi juftliklar, `@username` va `t.me/...` havolalar.
4. **`SentryScrubber` qoidalari:** Bearer/Basic qiymatlari, Sanctum tokenlari, Telegram bot tokeni va initData, bir
   martalik kodlar, `parol=...` kabi juftliklar, +998 va xalqaro telefonlar, karta raqamlari.
5. E-mail manzillar, JWT, uzun hex va tasodifiy tokenlar.
6. **Raqamlar:** bo'shliq, nuqta, chiziqcha, `/` yoki qavs bilan ulangan raqam guruhlari jami **7 va undan ko'p raqam**
   bo'lsa yashiriladi: har qanday yozuvdagi telefon (`90.123.45.67`, `998/90/123/45/67`, `(90)123-45-67`, `123-45-67`),
   karta raqami (Luhn tekshiruvisiz, yonidagi muddat/summa bilan), Telegram ID, hisob raqami, sana. Faqat stack
   qatoridagi `:qator:ustun` qoladi.

IP manzil va User-Agent **hech qayerda saqlanmaydi** (limit kaliti — IP ning, IPv6 da /64 ning, `APP_KEY` bilan HMAC'i).
Server gap ichidagi odam ismi yoki ko'cha nomini taniy olmaydi: **ilovalar xato matniga mijoz ismi, telefoni yoki
manzilini qo'shmasligi shart.** Har qoida kirish uzunligiga chiziqli ishlaydi (32 KB li har qanday matn bir necha
millisekund).

**Guruhlash.** `fingerprint = sha1(app | type | birinchi 5 ta stack qatori)`; qatorlardan host, `:qator:ustun`, build
hashlari va raqamlar olib tashlanadi, shuning uchun yangi versiyadagi o'sha xato o'sha guruhga tushadi. Stack bo'lmasa —
xabar matni (raqamlar va qo'shtirnoq ichidagi qiymatlar almashtirilgan holda). Guruhning `type` va `message` i birinchi
xabarniki (guruh tokensiz ochilgan bo'lsa — birinchi tokenli xabarniki); `total` har xabarni sanaydi. Har guruhdan
soatiga ko'pi bilan **20 ta namuna** (tokensiz xabarlardan alohida 3 ta) saqlanadi, qolgani faqat sanaladi. "Hal qilindi"
guruhga yangi **tokenli** xabar kelsa u yana `open` bo'ladi; "jim" (`muted`) guruh jim qoladi. Guruhlar va namunalar
bitta qisqa tranzaksiyada yoziladi.

### Monitoring → Ilova xatolari (admin API)

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET /admin/monitoring/client-errors?status=&app=&q=&per_page=&cursor=` | `monitoring.view` | Guruhlar, oxirgi xabar bo'yicha yangisi birinchi. `status`: `open` (standart), `resolved`, `muted`, `all`; `q` — `type` yoki `message` bo'lagi, faqat bitta holat ichida (`status=all` bilan `422`). Har qatorda: `id`, `app`, `app_label`, `type`, `message`, `first_seen_at`, `last_seen_at`, `last_release`, `total`, `last_24h`, `status`, `anonymous_only` (hali faqat tokensiz xabarlar kelgan), `resolved {by, at}`; `counts {open, resolved, muted}` (30 soniya keshlanadi; holat o'zgarsa darhol yangilanadi) |
| `GET /admin/monitoring/client-errors/{id}` | `monitoring.view` | Guruh va oxirgi 20 ta namuna: `release`, `platform`, `path`, `stack`, `context`, `user_id`, `device_id`, `store {id, name}` (odam faqat id bilan, ism va telefon yo'q) |
| `POST /admin/monitoring/client-errors/{id}/resolve` | `monitoring.manage` | Hal qilindi (409 `client_error_resolved`) |
| `POST /admin/monitoring/client-errors/{id}/mute` | `monitoring.manage` | Jim: sanaladi, lekin ogohlantirmaydi (409 `client_error_muted`) |
| `POST /admin/monitoring/client-errors/{id}/reopen` | `monitoring.manage` | Qayta ochish (409 `client_error_open`) |

`last_24h` — guruhning oxirgi 24 soatdagi **hamma** xabarlari (keshdagi soatlik hisoblagich; kesh tozalansa noldan
boshlanadi), `total` — bazadagi umumiy son. Har holat o'zgarishi jurnalga yoziladi: `admin.monitoring.client_error_resolved`,
`client_error_muted`, `client_error_reopened` (faqat id, ilova va holat; xato matni emas; "oldingi holat" o'zgartirgan
so'rovning o'zida o'qiladi).

**UI uchun qoida:** `type`, `message`, `stack`, `path`, `context` — ilova yuborgan matn (tozalangan, lekin ishonchsiz;
`anonymous_only` guruhni istalgan kishi yuborgan bo'lishi mumkin). Ularni **faqat oddiy matn sifatida** ko'rsating:
HTML sifatida emas (`dangerouslySetInnerHTML`/`innerHTML` yo'q), havolaga aylantirmang, Markdown'dan o'tkazmang. Ogohlantirish qoidasi
`client_errors` — "Qoidalar va ogohlantirishlar" jadvalida; saqlash muddatlari — OPERATIONS.md 20- va 34-bo'limlar.

## Analitika hodisalari (P to'lqini, 2-qadam)

Mini App'dagi harakatlar (voronka: ochildi → restoran → savat → buyurtmaga o'tish → buyurtma) **o'z serverimizga**
yoziladi, uchinchi tomon analitika yo'q. Reja va ta'riflar: [ANALYTICS_PLAN.md](ANALYTICS_PLAN.md) (4.1, A.3, A.4).
Kod: `App\Domain\Analytics\{AnalyticsEvent, EventIngestor, StartParam, AnalyticsLimits, AnalyticsErasure}`,
`App\Http\Controllers\Api\V1\Analytics\EventController`, jadval `analytics_events`.

**Yoqish.** Standart **o'chiq** (`ANALYTICS_ENABLED`, `config('analytics.enabled')`): o'chiq bo'lsa endpoint `202`
qaytaradi (`accepted: 0`), jadvalga hech narsa yozilmaydi va o'qilmaydi, kunlik hisoblagichlar (hodisa byudjeti, sessiyalar
soni) o'zgarmaydi. So'rov limitlari (foydalanuvchi, sessiya, IP bo'yicha daqiqalik hisoblagichlar, kesh/Redis'da) esa
kontrollerdan oldin ishlaydi va o'chiq holatda ham har so'rovni sanaydi. Maxfiylik siyosatining yangi matni (reja,
9-bo'lim) e'lon qilingandan keyingina yoqiladi.

### `POST /analytics/events`

Faqat kirgan foydalanuvchi tokeni bilan (`auth:sanctum`, Telegram imzosi tekshirilgan mijoz). Tenant yo'nalishi emas va
umumiy `api` limitiga **kirmaydi**: o'zining `analytics-events` limiti bor, shuning uchun statistika hech qachon
buyurtma yoki to'lov so'rovlarining limitini yemaydi. Serverda o'z nginx `location`i va o'z kichik php-fpm puli bor
(`analytics`, [OPERATIONS.md](OPERATIONS.md) 14-bo'lim): statistika oqimi buyurtma beradigan ishchilarni hech qachon
egallamaydi; yuklama paytida paket `503` bilan yo'qolishi mumkin. Javob hech qanday ETag'ni o'zgartirmaydi (RevisionMap
`NONE`), navbat ishlatmaydi, keshga faqat limit hisoblagichlarini yozadi, bitta `INSERT`.

So'rov tanasi (≤ 32 KB, JSON):

```json
{
  "session_id": "7d2f8a3c-1b4e-4c6a-9f0d-2e5b8c7a1f30",
  "platform": "ios",
  "app_version": "1.4.2",
  "start_param": "c_tg_ads_1",
  "events": [
    {"uid": "0b6f1c9e-…", "name": "app_open", "at": 1764000000000},
    {"uid": "5a1d2e7f-…", "name": "add_to_cart", "at": 1764000004210, "store_id": 12, "product_id": 345, "props": {"qty": 2}}
  ]
}
```

| Maydon | Qoida |
|---|---|
| `session_id` | majburiy, UUID (nol UUID `00000000-0000-0000-0000-000000000000` emas). Mini App ishga tushganda yaratadi (`sessionStorage`), 30 daqiqa hodisasiz o'tsa yangisi. Sessiya foydalanuvchiniki: boshqa foydalanuvchi o'sha `session_id` ni yuborsa, bu uning o'z sessiyasi bo'ladi |
| `platform` | majburiy, `Telegram.WebApp.platform`: `ios`, `android` (`android_x`), `tdesktop` (`unigram`), `macos`, `web` (`webk`, `webz`), `weba`; boshqasi (har qanday tur va uzunlikda) `unknown` bo'lib saqlanadi |
| `app_version` | ixtiyoriy. Faqat versiya shaklida saqlanadi: `1.4.2`, `2.10`, `1.4.2+57` (`^\d{1,3}(\.\d{1,4}){1,3}(\+\d{1,8})?$`) yoki 7–12 xonali kichik harfli git hash (kamida bitta harf bilan; Mini App build'ining `VITE_SENTRY_RELEASE` i — commit'ning 12 belgisi), ≤ 16 belgi. Boshqa har qanday qiymat (masalan telefon raqami, matn, son) saqlanmaydi; so'rov rad etilmaydi |
| `start_param` | ixtiyoriy, ≤ 512. **Qabul qilinadi va e'tiborga olinmaydi** (T3, 4-qadam): ishga tushirish turi kirishdagi imzolangan `initData` dan olinadi. Mini App uni **yubormaydi** (pastda "Mini App klienti"): server `app_open.props.start_kind` ni oladi va `campaign` / `store` da'vosini kirish belgisi bilan tekshiradi |
| `events` | majburiy, 1–50 ta. Har biri: `uid` (UUID, qayta yuborilganda o'sha), `name`, `at` (mijoz vaqti, epoch **millisekund**, butun son), kerak bo'lsa `store_id` / `product_id` / `category_id` (butun son) va `props` |

Boshqa yuqori darajadagi maydon (masalan `user_id`, `search_text`) — `422`.

**Javoblar.**

| Kod | Qachon | Tana |
|---|---|---|
| `202` | tana to'g'ri tuzilgan (har doim, hodisalarning bir qismi tashlangan bo'lsa ham) | `{success: true, message: "", data: {accepted, dropped}}` — qaysi hodisa tashlangani aytilmaydi |
| `401` | token yo'q yoki ishlamaydi (bloklangan hisob ham) | standart |
| `413` | tana 32 KB dan katta. Serverda nginx uni PHP'ga yetkazmasdan rad etadi (`Content-Length` bo'yicha tana o'qilmaydi; `chunked` tana 32 KB ga yetganda to'xtatiladi). nginx'siz (lokal `artisan serve`) kontroller ham `413` beradi, lekin Laravel tanani o'qib, JSON'ni ochib bo'lgandan keyin | `data.reason = "payload_too_large"` |
| `422` | konvert noto'g'ri: `session_id` yo'q, UUID emas yoki nol UUID, `platform` yo'q, `events` ro'yxat emas / bo'sh / 50 tadan ko'p, `start_param` satr emas yoki 512 dan uzun, noma'lum maydon | `data.reason = "validation"` |
| `503` | nginx: statistika puli band (`error: "server_busy"`, `Retry-After`) | — |
| `429` | limit (pastda; nginx'niki `error: "too_many_requests"`) | `Retry-After` |

**Jim tashlanadi** (`dropped` ga qo'shiladi, `202`):
- noma'lum `name`, ro'yxatda yo'q hodisa maydoni yoki `props` kaliti, qoidaga mos kelmagan qiymat (son o'rniga satr,
  ro'yxatda yo'q `payment_method` va h.k.), majburiy id yoki prop yo'q;
- `at` 24 soatdan eski (kelajakdagisi `qabul vaqti + 5 daqiqa` ga qisqartiriladi);
- `order_placed` — buyurtma topilmasa, u shu foydalanuvchining mijoz buyurtmasi bo'lmasa (`orders.user_id` = token
  egasi, kanal `telegram`/`mobile`, o'chirilmagan), paket kelishidan 24 soatdan oldin yaratilgan bo'lsa yoki shu buyurtmaning
  `order_placed` i allaqachon saqlangan bo'lsa (paket ichida yoki oldingi paketda, boshqa sessiyada ham): har buyurtmaga
  ko'pi bilan bitta yozuv;
- **xodim va jamoa hisoblari**: roli `customer` bo'lmagan, do'konga biriktirilgan yoki RIZQIM jamoasi hisobi — butun
  paket (`accepted: 0`), ega o'z menyusini ko'rib raqamni shishirmaydi (reja, 7-bo'lim 9-savol);
- kunlik limitdan oshgan qism;
- foydalanuvchining sutkadagi yangi sessiyalari limitdan (50) oshgandan keyingi sessiyalarning hamma paketlari.

**Takrorlash (idempotentlik).** Hodisa = token egasi + `(session_id, uid)`. Paket ichidagi takror va qayta yuborilgan paket
(javob yetib kelmay `keepalive` bilan qayta yuborilgan) **bir marta** saqlanadi va javobda `accepted` sifatida sanaladi:
klient bir xil javob oladi. Qidiruvda vaqt oynasi yo'q: mijoz soati oldinda bo'lsa ham, qayta yuborilgan paket (bazada
saqlanish muddati ichida) qachon kelmasin taniladi. Boshqa foydalanuvchi o'sha `(session_id, uid)` ni yuborsa, bu uning o'z
hodisasi (o'z sessiyasida saqlanadi), birinchi foydalanuvchining yozuviga tegmaydi. Tekshiruv va yozish (foydalanuvchi,
sessiya) bo'yicha advisory lock ostidagi qisqa tranzaksiyada, shuning uchun bir vaqtda kelgan ikki nusxa ham bitta yozuv
beradi.

**Kirishdan oldingi hodisalar.** Endpoint tokensiz hech narsa qabul qilmaydi (`401`). Mini App kirish tugaguncha
hodisalarni xotirada ushlab turadi va keyin o'sha `session_id` bilan yuboradi: ular token egasining `user_id` si bilan,
o'z `at` vaqti bilan yoziladi. `user_id` hech qachon tanadan olinmaydi.

**Limitlar** (`config/analytics.php`):

| Nima | Chegara |
|---|---|
| foydalanuvchi bo'yicha | 20 so'rov/daq |
| sessiya bo'yicha | 20 so'rov/daq |
| IP bo'yicha | 600 so'rov/daq (mobil operator NAT'i ortida ko'p mijoz bitta IP'da) — kalit IP'ning ilova kaliti bilan HMAC'i, IP o'zi hech qayerda saqlanmaydi |
| foydalanuvchiga sutkasiga | 3 000 hodisa (saqlangan hodisalar sanaladi; to'lsa paketning sig'gani olinadi, keyingisi `429`). Avval butun paket hisobga yoziladi, sig'magani qaytariladi: bir foydalanuvchining ikki sessiyasidan bir vaqtda kelgan paketlar ham limitdan oshmaydi |
| foydalanuvchiga sutkasiga | 50 ta yangi `session_id` (`sessions_per_day`); undan keyingi sessiyalar jim tashlanadi (`202`, `dropped`) — bitta hisob minglab bir hodisali sessiya bilan restoran voronkasini buzmasin. Faqat keshda, SQL yo'q |

Limitlar shu tartibda tekshiriladi va o'tgan har biri sanaladi (rad etilgan so'rov ham oldingi limitlarni sarflaydi).
Ulardan oldin serverdagi nginx'ning o'z, qo'polroq limitlari bor: bir mijoz (IP + token raqami) daqiqasiga 30 + 10, bir IP
600 + 100 (`429`), bir vaqtda ishlayotganlar soni (`503`); [OPERATIONS.md](OPERATIONS.md) 14-bo'lim.

### Hodisalar ro'yxati

`name` → `analytics_events.event` (raqam o'zgarmaydi). "id" ustuni — hodisa yuqori darajasidagi maydonlar (`*` —
majburiy); "props" — ruxsat etilgan kalitlar, boshqasi hodisani tashlaydi.

| # | `name` | Qachon (Mini App) | id | `props` |
|---|---|---|---|---|
| 1 | `app_open` | sessiya boshida bir marta: ilova har ishga tushirilganda (sahifani qayta yuklash emas), 30 daqiqa harakatsizlikdan va boshqa hisob kirganidan keyin | — | `start_kind` (`campaign`, `referral`, `store`, `invite`, `none`, `unknown`), `campaign_code` (`^[a-z0-9_]{3,32}$`). `campaign_code` saqlanmaydi. T3 (4-qadam): `campaign` yoki `store` faqat shu foydalanuvchining oxirgi kirishi (`POST /auth/telegram`, imzolangan `start_param`) shunday ishga tushirish bo'lgan bo'lsa saqlanadi (keshdagi belgi, 12 soat) va `campaign_id` o'sha kirishdan olinadi, tanadan hech qachon; aks holda `unknown`. Belgi **bir martalik**: mos kelgan birinchi `app_open` uni oladi (o'sha zahoti o'chadi), shu ishga tushirish uchun ikkinchi da'vo (shu to'plamda yoki keyin) `unknown`; havolali, lekin hech narsaga mos kelmagan kirish (o'chirilgan kampaniya, noma'lum restoran) oldingi belgini o'chiradi. `referral`, `invite`, `none` yuborilgandek saqlanadi |
| 2 | `store_view` | restoran sahifasi ochildi | `store_id*` | — |
| 3 | `category_view` | restoran ichida bo'lim tanlandi | `store_id*`, `category_id*` | — (`category_id` `props` ga yoziladi) |
| 4 | `product_view` | taom kartasi ochildi | `store_id*`, `product_id*` | — |
| 5 | `add_to_cart` | savatga qo'shildi | `store_id*`, `product_id*` | `qty` (og'irlik uchun kasr; avval 3 xonagacha yaxlitlanadi, keyin 0 < son ≤ 10 000: `0.0001` tashlanadi) |
| 6 | `cart_view` | savat ochildi | `store_id*` | `items` (0–100 000 butun), `value` (savat summasi, so'm, 0–10¹⁰) |
| 7 | `checkout_start` | savatda "Buyurtma berish": bosish ilovaning o'z tekshiruvlaridan o'tib, `POST /orders` yuborilganda (ilova o'zi rad etgan bosish — faqat `checkout_error`) | `store_id*` | `items`, `value`, `payment_method` (`cash`, `click`, `payme`, `uzum`, `paynet`, `paylov`, `keshbek`), `order_type` (`delivery`, `pickup`, `dine_in`) |
| 8 | `checkout_error` | buyurtma berishda xato: ilova (tekshiruvlar) yoki server rad etdi. Yetkazib berish narxi hali hisoblanayotgani xato emas | `store_id*` | `code*` (`out_of_zone`, `min_order`, `store_closed`, `item_unavailable`, `validation`, `payment`, `network`) |
| 9 | `order_placed` | `POST /orders` 2xx dan keyin | — | `order_uuid*` (UUID). Server `order_id` va `store_id` ni buyurtmadan oladi; uuid saqlanmaydi |
| 10 | `payment_redirect` | to'lov sahifasiga o'tishdan oldin (`tg.openLink`) | `store_id*` | — |
| 11 | `search` | qidiruv natijasi ko'rsatildi | `store_id` | `results` (natijalar soni), `length` (so'z uzunligi, 0–256). **Qidiruv matni yuborilmaydi va saqlanmaydi** |
| 12 | `promo_banner_click` | bosh sahifa banneri bosildi | `store_id` | `promo_id` (butun, ≥ 1) |

`props` JSON'i ≤ 512 bayt. Barcha raqamli id'lar JSON butun soni bo'lishi kerak (`"12"` satri — tashlanadi).

### Saqlanadigan va saqlanmaydigan

`analytics_events` ustunlari: `id`, `received_at` (server vaqti, bo'lak kaliti), `occurred_at` (mijoz vaqti, qisqartirilgan),
`session_id`, `event_uid`, `user_id` (faqat tokendan), `event`, `source` (1 = Mini App), `platform`, `app_version`,
`store_id`, `product_id`, `order_id`, `campaign_id` (faqat kirish tasdiqlagan kampaniyali `app_open` da; qolganlarida bo'sh), `props`.

**Hech qachon saqlanmaydi:** IP manzil, User-Agent (brauzer satri), Telegram ID, telefon, joylashuv, xom `start_param`,
qidiruv yoki boshqa erkin matn, buyurtma uuid'i.

**Muddat.** Jadval `received_at` oyi bo'yicha bo'lingan (DEFAULT bo'lak bor: ulanmagan oy yozuvi ham yiqilmaydi, so'rov
hech qachon DDL qilmaydi). Bazada **joriy oy va undan oldingi ikki oy** (`ANALYTICS_EVENTS_MONTHS`, 3); oy shu oynadan
chiqqan kunning kechasi bo'lak arxivsiz o'chiriladi (`db:partitions:archive`, [OPERATIONS.md](OPERATIONS.md) 20-bo'lim). Kunlik yig'indilar (16-qadam) shaxssiz va muddatsiz.
RLS: `store_id` bo'sh bo'lishi mumkin va jadvalni hech bir restoran o'qimaydi (`TenantRlsInventoryTest::NOT_UNDER_RLS`,
`MIXED`); restoran o'z voronkasini 16-qadamdagi RLS ostidagi kunlik jadvallardan ko'radi.

### Mini App klienti (3-qadam)

`customer/miniapp/src/lib/analytics.ts` (kirish bundle'idagi kichik qism), `src/lib/analyticsClient.ts` (klient,
qaramliksiz) va `src/hooks/useAnalytics.ts`; tafsilot va yangi hodisa qo'shish tartibi:
[customer/miniapp/README.md](../customer/miniapp/README.md) "Hisobot". Build'da `VITE_ANALYTICS_ENABLED=true`
bo'lmasa (standart o'chiq) hech narsa yuklanmaydi, yuborilmaydi va qurilmaga yozilmaydi.

- Build'da yoqilmagan bo'lsa klient (`lib/analyticsClient.ts`) yuklanmaydi ham; yoqilgan bo'lsa birinchi chaqiruvda
  alohida chunk sifatida yuklanadi, ungacha chaqiruvlar o'z vaqti bilan buferda turadi. Serverdagi Mini App obrazida
  yoqish: repozitoriy Variable `PROD_VITE_ANALYTICS_ENABLED=true` (staging: `STAGING_VITE_ANALYTICS_ENABLED`) va qayta
  deploy; ishlayotgan o'chirgich — serverning `ANALYTICS_ENABLED` i.
- Paket ~10 soniyada bir; `order_placed` va `payment_redirect` darhol, `fetch keepalive` bilan; sahifa yashirilganda
  `keepalive`. Bir vaqtda bitta so'rov; sahifa yashirilganda yo'ldagi so'rov yonida yana bitta, yo'lda bo'lmagan
  hodisalar bilan (nginx: mijozga bir vaqtda 2 ta; ikkala `keepalive` tana birga brauzerning 64 KB chegarasida);
  daqiqasiga ko'pi bilan 10 ta; ≤ 50 hodisa va ≤ 32 KB. `202` — tayyor; `429`/`5xx`/tarmoq — o'sha `uid` lar bilan,
  kutib (`Retry-After` hisobga olinadi, sahifa yashirilganda ham; kutish ko'pi bilan 5 daqiqa); 3 urinishga faqat HTTP
  xatolari sanaladi (uzilgan aloqa va sahifa yashirilishidagi oxirgi urinish sanalmaydi: navbat 200 hodisa bilan, server
  esa 24 soatdan eski hodisani tashlashi bilan cheklaydi); `413`/`422` — paket tashlanadi; `401` — o'sha hisobning
  yangi tokeni kelguncha kutadi (tokenni ilovaning boshqa so'rovi yangilaydi).
- Hisob: har hodisa qaysi hisob ostida yozilgani bilan navbatda turadi va faqat o'sha hisob tokeni bilan yuboriladi.
  Kirishdan oldingi (yoki chiqishdan keyingi) hodisalar shu sahifada keyin kirgan hisobniki; boshqa hisob kirsa
  oldingisining yuborilmagan hodisalari tashlanadi va yangi sessiya (o'z `app_open` i bilan) boshlanadi.
- `session_id` — tasodifiy UUID. `sessionStorage` dagi `rz_session` ga (`{id, last, open, launch, user}`; `launch` va
  `user` — ishga tushirish `initData` si va hisob id'sining qisqa bir tomonlama hash'i, xom qiymat emas) faqat mijoz
  ekani ma'lum bo'lgandan keyin yoziladi; xodim uchun hech narsa qolmaydi. Yangi sessiya va uning `app_open` i: 30
  daqiqa hodisasiz (`start_kind: none`), boshqa hisob kirganda (`none`) va har yangi ishga tushirishda (`initData`
  boshqa: Telegram Web bir tabda qayta ochganda `sessionStorage` saqlanadi), shu ishga tushirishning `start_param` turi
  bilan. O'sha ishga tushirishni sahifani qayta yuklash sessiyani davom ettiradi (ikki marta sanalmaydi).
- Xom `start_param` **yuborilmaydi** (unda xodim taklif tokeni yoki boshqa foydalanuvchining referral id'si bo'lishi
  mumkin, qayta urinishda yana ketardi): klient `props.start_kind` (va kampaniya bo'lsa `campaign_code`) ni `StartParam`
  qoidasi bilan o'zi hisoblaydi, server konvertda `start_param` bo'lmaganda shuni oladi. Kampaniya atributsiyasi
  (4-qadam) kirishdagi imzolangan `initData` dan olinadi, bu hodisadan emas.
- `app_version` = `VITE_SENTRY_RELEASE` (shaklga mos kelmasa yuborilmaydi), `platform` = `Telegram.WebApp.platform`
  (bo'sh bo'lsa `unknown`).
- Kim: roli `customer` va `store_id` bo'sh hisob (serverdagi `EventIngestor::excluded` bilan bir xil), shu ishga
  tushirishdagi Telegram foydalanuvchisining o'zi (saqlangan hisobning `telegram_id` si mos kelmasa — kirish xato
  bergan, qurilmada boshqa odamning sessiyasi qolgan — hech narsa yuborilmaydi). Xodim uchun navbat tozalanadi va hech
  narsa yuborilmaydi. Kirish muvaffaqiyatsiz bo'lgan sessiya hech qachon yuborilmaydi (token yo'q).

## Sayt sahifa ko'rishlari (P to'lqini, 5-qadam)

`App\Http\Controllers\Api\V1\Landing\LandingVisitController`, `App\Domain\Landing\{LandingVisits, LandingLimits}`; jadval
`landing_daily_visits` (kunlik sanoq, shaxsiy ma'lumotsiz). Sozlama: `config/analytics.php` → `landing`
(`ANALYTICS_LANDING_ENABLED`, standart `ANALYTICS_ENABLED`).

### `POST /landing/visits`

Token yo'q, tenant route emas. `rizqim.uz` sahifasi ochilganda brauzer bitta `navigator.sendBeacon` yuboradi:

```
{ path, utm_source?, utm_medium?, utm_campaign?, ref?, lang? }  →  204 (tanasiz)
```

- **Har doim `204`**: bayroq o'chiq bo'lsa, bot User-Agent, ruxsat etilmagan `path`, noto'g'ri JSON yoki 2 KB dan katta
  tana bo'lsa ham — sahifa hisoblangan-hisoblanmaganini bilmaydi. Faqat 120/daq/IP dan oshsa `429`. nginx tana > 2 KB ni
  o'zi `413`, pul band bo'lsa `503` (yoki o'z zonasi limiti — `429`) bilan qaytaradi (tanasiz javob; sahifa e'tibor bermaydi).
- `path`: `/`, `/hamkor`, `/maxfiylik`, `/shartlar` (so'rov qismi, oxirgi `/` va `.html` olib tashlanadi). `utm_*`: kichik
  harf, ≤ 32 belgi, faqat `a-z 0-9 _ . -`. `ref`: faqat host (`www.` siz, ≤ 64); saytning o'z hosti — referrer emas.
  `lang`: `uz` yoki `ru`, aks holda bo'sh.
- Bot User-Agent (`bot|crawl|spider|headless|preview`) hech qayerda sanalmaydi. User-Agent, IP, cookie, identifikator
  saqlanmaydi: faqat `landing_daily_visits(date, path, utm_source, utm_medium, utm_campaign, referrer_host, lang, visits)`,
  `date` — Asia/Tashkent kuni, yo'q qiymat `''`; `visits = visits + 1` (upsert).
- **Kardinallik chegarasi**: kuniga ko'pi bilan 2 000 ta yangi (utm yoki referrer'li) qator; undan keyin `utm_*` va
  `referrer_host` `other` ga yig'iladi (tasodifiy qiymatlar yuborib jadvalni shishirib bo'lmaydi). Bitta IP kuniga ko'pi bilan 20 ta yangi qator ochadi (`max_new_dimension_rows_per_day_per_ip`; kalit `landing-new:<sana>:<IP'ning HMAC'i>`), undan keyin ham `other`: bitta mijoz kunlik chegarani yeb qo'ya olmaydi.
- Sayt tomoni (`infra/landing/site/js/app.js`): `site.config.js` da `visits: true` bo'lsagina yuboradi; `utm_campaign`
  `^[a-z0-9_]{3,32}$` bo'lsa botga olib boradigan tugmalar `?start=c_<kod>` bilan ochiladi (bayroqqa bog'liq emas); `utm_*`
  saytning boshqa sahifalariga havolalarda saqlanadi; ariza formasi `utm_*` ni yuboradi. Cookie va brauzer xotirasi ishlatilmaydi.

## Tannarx kartasi (A1)

Hammasi `/api/v1` ostida, faqat panel (Sanctum foydalanuvchi tokeni; kassa PIN sessiyasi — 403). O'qish: `costs.view` yoki
`costs.manage`; yozish: `costs.manage`. Ega ikkalasiga ega, menejer faqat ega bergach, boshqa rollar — 403. Modul, tarif va
to'lov qulfi yo'q. Pul, narx va miqdorlar — o'nlik satr; hisob faqat serverda. Qo'llanma: [guides/tannarx.md](guides/tannarx.md).

| Endpoint | Ruxsat | Vazifasi |
|---|---|---|
| `GET /owner/costing/ingredients?archived=&kind=` | o'qish | Masalliqlar va joriy narxi |
| `POST /owner/costing/ingredients`, `PATCH .../{id}` | yozish | Qo'shish, tahrirlash (narx yoki retseptda ishlatilgach `base_unit` va `kind` qulflanadi) |
| `DELETE .../ingredients/{id}`, `POST .../{id}/restore` | yozish | O'chirish (ishlatilgan bo'lsa arxiv), qaytarish |
| `PUT .../ingredients/{id}/price {price, note?}` | yozish | Yangi narx; o'sha narx — hech narsa yozilmaydi |
| `POST /owner/costing/ingredients/prices {prices[]}` | yozish | 1–200 narx, hammasi yoki hech biri |
| `GET .../ingredients/{id}/prices?limit=` | o'qish | Narxlar tarixi (yozuvlar o'zgarmaydi va o'chmaydi) |
| `GET /owner/costing/targets?type=&search=&limit=` | o'qish | Retsept yoziladigan taom, variant, qo'shimcha, yarim tayyor (menyu ruxsati shart emas) |
| `GET /owner/costing/recipes/{target}/{id}?versions=` | o'qish | Joriy retsept, qatorlar narxi va versiyalar; `target`: `product`, `variant`, `modifier`, `ingredient` |
| `PUT /owner/costing/recipes/{target}/{id}` | yozish | Yangi versiya; `expected_version` mos kelmasa 409 `version_conflict` |
| `DELETE /owner/costing/recipes/{target}/{id}?expected_version=` | yozish | Retseptni yopish (versiyalar qoladi) |
| `POST /owner/costing/recipes/copy` | yozish | Bitta retseptni 1–50 ta nishonga nusxalash (`replace`) |
| `POST /owner/costing/recipes/import-osh/preview`, `POST .../import-osh` | o'qish / yozish | Osh kalkulyatori me'yorlaridan retsept |
| `GET /owner/costing/menu?category_id=&status=&sort=&direction=` | o'qish | Taomlar tannarxi va foydasi; `summary` doim butun do'kon bo'yicha; 60 s kesh, narx yoki retsept o'zgarsa darhol yangilanadi |
| `POST /owner/costing/menu/what-if {prices[]}` | o'qish | 1–20 xom masalliq narxi bilan hisob; hech narsa saqlanmaydi |
| `GET /owner/reports/profit?from=&to=&branch_id=&group_by=&basis=` | o'qish | Davr foydasi (≤ 93 kun), `basis=recorded\|current`, qamrov; menejer faqat o'z filiali |

`GET /owner/reports/accounting-export` ("Sotuv" varag'i) so'rovchida tannarx ruxsati va do'konda retsept bo'lsa `Tannarx`,
`Foyda`, `Tannarx ulushi (%)` ustunlarini qo'shadi (ruxsati `reports.view`, avvalgidek).

Sotilgan qatorlar tannarxini `costing:sweep` (har 5 daqiqada, `reports` navbati) yozadi; sotuv, to'lov va smena yo'lida
hisob yo'q. Yozilgan qator keyingi retsept, narx yoki qaytarishdan o'zgarmaydi. Qo'lda tiklash:
`php artisan costing:sweep --store=<id> --from=YYYY-MM-DD [--sync]`.

## Ombor daftari (A2)

Filial omboridagi masalliqlar: qoldiq, harakatlar va kirim. Texnik tavsif: [STOCK.md](STOCK.md); so'rov va javob
shakllari OpenAPI spetsifikatsiyasida ("Owner: stock").

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET /owner/stock/balances` | `stock.view` yoki `stock.manage` | qoldiq (`only=negative\|moved`, `search`) |
| `GET /owner/stock/movements` | shu | harakatlar (`ingredient_id`, `kind`, `from`, `to`, kursor) |
| `GET /owner/stock/receipts`, `GET /owner/stock/receipts/{uuid}` | shu | kirimlar (`from`, `to`, `voided`, kursor) |
| `POST /owner/stock/receipts` | `stock.manage` | kirim qilish |
| `POST /owner/stock/receipts/{uuid}/void` | `stock.manage` | kirimni bekor qilish (`reason` majburiy) |
| `POST /owner/stock/imports`, `GET .../open`, `GET/DELETE .../{id}`, `GET/POST/DELETE .../{id}/photos/{n}`, `POST .../{id}/apply` | `stock.manage` | kirimni qog'oz rasmidan kiritish: rasmlar, ro'yxat, omborga kiritish. 409 `price_jump`: ko'rilmagan narx farqi (`data.lines[].key`), keyingi so'rovda `seen_jumps` ga yoziladi ([STOCK_PHOTO.md](STOCK_PHOTO.md)) |
| `GET /owner/stock/purchases` | `stock.manage` | smenalardagi bozorlik chiqimlari (standart: oxirgi 7 kun) |

- Faqat veb panel yoki Mini App tokeni; kassaning PIN sessiyasi va terminal tokeni rad etiladi. Tarif va modul
  cheklovi yo'q.
- Har so'rov bitta filial uchun: `branch_id` (filialga biriktirilgan xodim bermasa ham bo'ladi). Boshqa filial — 403,
  boshqa do'kon — 404.
- So'mdagi maydonlar faqat ega yoki `costs.view` / `costs.manage` bor menejerga keladi; boshqalarda kalit umuman yo'q.
  `data.sees_money` shuni bildiradi.
- Miqdorlar asosiy birlikda (`kg`, `l`, `piece`), 6 xona kasrli matn; `from`/`to` — do'kon kunlari, ko'pi bilan 93 kun.
- Kirim: `Idempotency-Key` sarlavhasi yoki `idempotency_key` maydoni majburiy (yo'q bo'lsa 428; takrorda 200
  `replayed: true`). 422 `price_jump` — foydalanuvchi tasdiqlasa, o'sha tana va o'sha kalit `confirm: true` bilan qayta
  yuboriladi. 409 `stock_busy` — birozdan keyin qayta urinish; 409 `idempotency_key_reused`.
- Bekor qilishni takrorlash xavfsiz (`already: true`).
- `GET /owner/reports/profit` (`FISCAL_REFUSED_WAYS_OUT`): puli olingan, cheki kutilayotgan sotuv X va kun hisobotidagidek tushumga
  kiradi, qaytarishlari ham u bilan birga. Tannarxi chek chiqqanda yoki smena yopilgach yoziladi, ungacha `uncosted.pending`.
- `GET /owner/reports/profit` javobida `totals.cost_sources` qo'shildi (`ledger_average`, `mixed`, `recipe_price`).
- `GET /owner/reports/profit` javobida `refunds.taken_again` (o'nlik satr): davrdan oldin qaytarilib, shu davrda yana olingan pul. Taom
  ikkinchi marta sotilgan hisoblanmaydi (sotuv va tannarx birinchi to'langan kunida), shuning uchun kunlar bo'yicha
  `revenue − refunds.amount + refunds.taken_again` yig'indisi davr hisobotiga teng. `refunds.amount` va `earlier` dagi summa — davr oxirida
  hali qaytarilgan qismi (bo'lingan schyotning yarmi qayta to'lansa, qolgan yarmi).

## Ombor nazorati (A3)

Sanoq, hisobdan chiqarish, "kam qoldi" va retseptsiz taomlar. Texnik tavsif: [STOCK.md](STOCK.md) §7–§12. Kirish shartlari
A2 dagidek (faqat veb panel yoki Mini App tokeni, bitta filial, boshqa filial 403, boshqa do'kon 404).

| Endpoint | Ruxsat | Nima |
|---|---|---|
| `GET /owner/stock/balances` | `stock.view` yoki `stock.manage` | A3: qatorlarda `min_quantity`, `low`, `days_left`; `low=1` filtri; `meta.low_count` |
| `PUT /owner/stock/thresholds` | `stock.manage` | chegaralar (`items[]`; `min_quantity: null` — o'chirish) |
| `GET /owner/stock/writeoffs` | `stock.view` yoki `stock.manage` | hisobdan chiqarishlar (`from`, `to`, `voided`, kursor); so'm ko'radiganlarga `total_amount` yonida `total_amount_partial` (ba'zi qator narxsiz yozilgan: summa to'liq emas). Yaratish va bekor qilish javobidagi `writeoff` da ham shu |
| `POST /owner/stock/writeoffs` | `stock.manage` | hisobdan chiqarish (`reason`, `note`, `lines[]`, `confirm`) |
| `POST /owner/stock/writeoffs/{uuid}/void` | `stock.adjust` + ega yoki menejer | bekor qilish (`reason`) |
| `GET /owner/stock/waste` | `stock.view` yoki `stock.manage` | chiqit hisoboti: `ingredients[]` va `dishes[]`; so'm ko'radiganlarga `ingredients[].amount_partial` va `ingredients_amount_partial` (summa to'liq emas: bir qismi narxsiz yozilgan); qozon qismida ham: `dishes[].amount_partial`, `dishes_amount_partial`, `unsold_amount_partial` (retsepti yoki narxi yo'q qozon chiqiti summaga kirmagan) |
| `GET /owner/stock/no-recipe` | `stock.view`, `stock.manage`, yoki ega/menejerda `costs.*` | retseptsiz sotilgan taomlar va qozonlar |
| `GET /owner/stock/counts` | `stock.count` yoki `stock.adjust` | sanoqlar (`status`, kursor) |
| `POST /owner/stock/counts` | shu | sanoq ochish (`note`) |
| `GET /owner/stock/counts/{uuid}` | shu | sarlavha, yozilgan qatorlar, masalliqlar ro'yxati |
| `PUT /owner/stock/counts/{uuid}/lines` | shu | qatorlarni yozish (`quantity: null` — o'chirish) |
| `POST /owner/stock/counts/{uuid}/submit` | shu | tasdiqqa yuborish. Qoralamani faqat **uni ochgan odam yoki ega** yuboradi: boshqa tasdiqlovchiga 403 `not_own_draft` (ochmagan sanovchiga 404). Yuborilgan sanoq o'zgarishsiz qaytadi |
| `POST /owner/stock/counts/{uuid}/cancel` | shu (faqat sanovchi: o'z qoralamasi) | bekor qilish (`reason`) |
| `POST /owner/stock/counts/{uuid}/reopen` | `stock.adjust` + ega yoki menejer | qaytarish (`reason`) |
| `GET /owner/stock/counts/{uuid}/review` | shu | sanaldi, daftarda, farq, sanoqdan keyin kiritilganlar; avval oxirgi sotuvlar ombordan ayriladi |
| `POST /owner/stock/counts/{uuid}/post` | shu | tasdiqlash; avval oxirgi sotuvlar ombordan ayriladi |
| `GET /owner/stock/counts/{uuid}/variance` | shu | farq hisoboti (tasdiqlangan sanoq); so'm ko'radiganlarga `totals` ichida `shortage_amount_partial`, `surplus_amount_partial` (narxi yo'q qatorning farqi jamiga kirmagan) |

- Faqat `stock.count` bor chaqiruvchi **faqat o'zi ochgan** sanoqlarni ko'radi (boshqanikiga 404; boshqa odam ochgan
  sanoq uchun `count_open` javobida `uuid` va holat yo'q); javoblarda kutilgan qoldiq, farq,
  `differing_lines` va so'm yo'q.
- `POST /counts` va `POST /writeoffs`: `Idempotency-Key` sarlavhasi yoki `idempotency_key` maydoni majburiy (428;
  takrorda 200 `replayed: true`; 409 `idempotency_key_reused`). Tasdiqlash va bekor qilishni takrorlash xavfsiz
  (`already: true`).
- Kodlar (`data.reason`): 409 `count_open` (`data.uuid`, faqat tasdiqlovchiga yoki sanoqni ochgan odamga), 409 `count_changed`, 403 `own_count` (menejer o'zi yuborgan
  sanoqni tasdiqlay olmaydi), 403 `not_own_draft` (qoralama qatorlarini yozish, **qoralamani yuborish** va o'ziniki bo'lmagan sanoqni bekor qilish: faqat ochgan odam yoki ega), 422 `large_writeoff` (`data.lines[] {index, name}`; `confirm: true`),
  409 `stock_busy`.
- So'mdagi maydonlar (`amount`, `total_amount`, `ingredients_amount`, `dishes_amount`, `unsold_amount`, `revenue`,
  `variance_amount`, `totals`) faqat tannarx ruxsati bor ega yoki menejerga keladi; ularning yonidagi `*_partial`
  belgilari ham (bool; `true` — summa faqat narxi ma'lum qismi, ekranda «qisman» deb ko'rsating).
- Audit: bir chaqiruvda 200 tadan ko'p sanoq qatori o'zgarsa, `stock.count_lines_changed` bir nechta yozuvga bo'linadi
  (har birida ko'pi bilan 200 ta qator, `part` / `parts`; `changed` — chaqiruvdagi jami son).
- `GET /owner/stock/movements`: `kind` ga `adjust` va `waste`, `source_type` ga `count` va `writeoff` qo'shildi.
- Kassa (Flutter) va Mini App o'zgarmaydi.

## Checkout: jami summa, to'lov havolasi, xonadon va qavat (au4)

Mini App savati jami summani **o'zi hisoblamaydi**: uni server beradi, buyurtmani joylaydigan kod bilan
(`CreateOrderAction`: narxlar, promo-kod va uning chegarasi, yetkazib berish haqi, qadoq qoidalari).

### `POST /orders/preview` — savat jami (hech narsa yozilmaydi)

- Kim: tizimga kirgan mijoz (`auth:sanctum`), `throttle:order-preview` (60/daq).
- Promo-kod chegarasi: `promo_code` mijozning oldingi previewdagi kodidan **boshqa** bo'lsa, so'rov
  `POST /promo/validate` ning chegarasidan (20/daq, o'sha hisoblagich) bitta sanaladi. Savat bitta qo'llangan kod bilan
  har o'zgarishda qayta so'raydi — bu bitta tekshiruv. Chegara tugagach kodli preview 422 `errors.promo_code` bilan rad
  etiladi (kod to'g'ri bo'lsa ham bir xil javob); savat kodni olib tashlaydi va kodsiz preview ishlayveradi
  (`App\Http\Middleware\CountPromoPreview`).
- So'rov: `POST /orders` dagi maydonlar, **`payment_method` siz**: `store_id`, `items[]` (`variant_id`, `quantity`,
  `modifiers`, `combo`), `type` (`delivery` | `pickup`; `dine_in` — 422), `branch_id`, `latitude`, `longitude`,
  `promo_code`, `pickup_at`.
- Javob `data`: `subtotal`, `discount`, `delivery_price`, `packaging_amount`, `total` (o'nlik satrlar),
  `packaging_lines[] {name, quantity, unit, unit_price, amount}`, `branch_id` (buyurtma tushadigan filial),
  `min_order_amount`, `meets_min_order` (bool; eng kam summaga yetmagan savat ham narxlanadi, buyurtmaning o'zi rad etiladi).
- Rad etishlar `POST /orders` niki bilan bir xil shaklda (422 `errors.*`, 422 `data.reason` — hudud sabablari, 400 —
  do'kon yopiq va h.k.): savat buyurtma berilmasidan oldin sababini ko'rsatadi. Zaxira band qilinmaydi, promo-kod
  sarflanmaydi, to'lov usuli tekshirilmaydi.
- `keshbek_held_until` (ISO 8601): faqat mijoz ilovasida va faqat keshbek shu yangi qurilmada hali to'lov uchun ochilmagan
  bo'lsa keladi (qachongacha); boshqa paytda maydonning o'zi yo'q. Shu vaqtgacha `POST /orders` keshbek bilan 400
  `data.reason = new_device_hold` beradi. Hisob shu qurilmada ochilgan yoki kirishni egasi Telegram'da tasdiqlagan bo'lsa
  kutish yo'q. Eski ilovalar maydonni e'tiborsiz qoldiradi.
- Mini App: javob kelmaguncha yoki xato bo'lsa «Buyurtma berish» o'chiq, «Qayta urinish» bor. Keshbek balansi shu
  `total` bilan solishtiriladi.

### `POST /orders` — yangi maydonlar

- `apartment`, `floor` (ixtiyoriy, satr, ko'pi bilan 20 belgi; faqat `delivery`): manzil satriga qo'shiladi
  (`"Chilonzor 12, 45-xonadon, 3-qavat"` — xodim va kuryer manzil ko'rinadigan hamma joyda ko'radi) va
  `shipping_address.apartment` / `.floor` da alohida saqlanadi. Migratsiya yo'q.
- `expected_total` (ixtiyoriy, o'nlik): mijoz tasdiqlagan jami. Server hisoblagan summa boshqa bo'lsa — 422,
  `code: "total_changed"`, `data: {reason: "total_changed", total: "<yangi jami>"}`; buyurtma yaratilmaydi, ilova
  jami summani qayta so'raydi. To'lov summasi har doim serverniki.
- Javobga `payment_expires_at` qo'shildi (ISO 8601 yoki `null`): onlayn to'lov shu vaqtgacha kutiladi, keyin buyurtma
  o'zi bekor bo'ladi (`orders.unpaid_online_ttl_minutes`, `CancelUnpaidOnlineOrdersJob`). Bu 30 daqiqa, filial undan oldin
  yopilsa — yopilish vaqti (keyinroqqa olib ketishda — olib ketish vaqti; `orders.payment_due_at`, `PaymentWindow`). Mijozning
  `GET /orders` ro'yxatida ham shu maydon bor.
- Yopilishdan keyin havola berilmaydi (`payment_expired`), lekin to'lov sahifasi ochiq qolgan bo'lishi mumkin: buyurtma yana
  10 daqiqa saqlanadi (30 daqiqadan oshmaydi). Shu orada yoki do'kon yopiq payt kelgan to'lov qabul qilinadi, buyurtma esa
  o'zi `accepted` bo'lmaydi: `new` + `paid` holida do'konga boradi va do'kon hal qiladi. Mijozga "To'lovingiz keldi. Do'kon hozir
  yopiq..." deyiladi; do'kon ochiq, faqat olib ketish vaqti o'tib ketgan bo'lsa — "Olib ketish vaqti (12:20) o'tib ketdi...". SLA `accept` shunda do'kon ochilgan vaqtdan sanaladi (`orders.store_decides_from`);
  o'sha vaqtda do'konga yana bir marta eslatiladi va signal chaladi (`AskStoreAtOpeningJob`), kechasi esa faqat karta va push.
  Do'kon yoki filial shu orada qo'lda yopilgan yoki o'chirilgan bo'lsa ham shunday, keyinroqqa olib ketish uchun ham; ish
  soati esa keyinroqqa olib ketishda so'ralmaydi, uning o'z vaqti hali kelmagan bo'lsa bas.
- Do'kon hal qilguncha mijoz bunday buyurtmani o'zi bekor qila oladi (`POST /orders/{uuid}/cancel`; mijoz buyurtmasida `can_cancel:
  true`). Pul boshqa bekor qilingan to'langan buyurtmadagidek qaytishga belgilanadi, signal to'xtaydi, do'konga karta va push boradi
  (pulni kim qaytarishi bilan). Do'kon bir lahza oldin qabul qilgan bo'lsa — mijozga 422, pul o'z joyida qoladi.
- Do'kon hal qilmasidan Payme yoki Paylov pulni qaytarsa, buyurtma bir daqiqa ichida o'zi `canceled` bo'ladi: `payment_status:
  refunded`, `cancel_reason: other`, `cancel_note` "To'lovni Payme qaytardi, shuning uchun buyurtma bekor bo'ldi." (`payment_timeout`
  emas: mijoz to'lagan edi). Do'konga "pulni mijozga qaytardi, tayyorlamang" deyiladi; do'kon sifati hisobiga kirmaydi.

### `POST /orders/{uuid}/payment-link` — to'lanmagan onlayn buyurtma uchun yangi havola

- Kim: faqat buyurtmaning mijozi (boshqanikiga 404), `throttle:order-payment-link` (20/daq). Tana yo'q.
- Javob `data`: `payment_url`, `payment_method` (`click` | `payme` | `paylov`), `expires_at`. Hech narsa yozilmaydi,
  qayta chaqirish xavfsiz (havola `POST /orders` dagi kod bilan tuziladi: `PaymentLinkService`).
- 422, `code` va `data.reason`: `not_online_payment`, `already_paid`, `order_closed` (bekor qilingan, rad etilgan,
  tugagan), `payment_expired` (kutish muddati o'tgan), `payment_in_progress` (Paylov to'lovi tasdiqlanmoqda),
  `payment_unavailable` (do'kon bu usulni o'chirgan).
- Mini App: «Buyurtmalarim» kartasida va buyurtma berilgandan keyingi ekranda «To'lash» tugmasi; to'lanmagan onlayn
  buyurtmada «Buyurtma yuborildi!» o'rniga «To'lov kutilmoqda» chiqadi. Buyurtma bekor bo'lgach tugma yo'qoladi.

## Yetkazilmaydigan manzil (X7)

Mijoz tanlagan nuqtaga hech bir do'kon yetkazmasa (`GET /stores?lat=&lng=` bo'sh), Mini App uch narsa ko'rsatadi:
xabar va "Manzilni o'zgartirish" tugmasi, olib ketish mumkin bo'lgan eng yaqin do'konlar, va "Do'kon ochilsa xabar
bering" tugmasi (`customer/miniapp/src/features/address/OutOfAreaState.tsx`).

### `GET /stores?fulfilment=pickup&lat=&lng=` — olib ketish uchun eng yaqin do'konlar

Yetkazish hududi filtri yo'q. Ro'yxatga faqat shular tushadi: do'kon ro'yxatda ko'rinadigan (`is_active`, holati
`payment_required` emas), hozir buyurtma qabul qilayotgan (`accepting_orders`: ochiq, qarz bloki yo'q, aloqada),
olib ketishni yoqqan (`payment_settings.pickup_enabled`, kalit yo'q bo'lsa yoqilgan — `CreateOrderAction` qoidasi)
va radius ichida ishlab turgan filiali (`is_active`, `status = active`, koordinatasi bor) bo'lgan do'kon.

| Parametr | Izoh |
|---|---|
| `fulfilment=pickup` | shu rejimni yoqadi; `lat`, `lng` majburiy (bo'lmasa 422) |
| `radius_km` | qancha uzoqqacha qidirish; standart 50, ko'pi bilan 100 (`marketplace.pickup`) |
| `limit` | nechta do'kon; standart 5, ko'pi bilan 20 |

Javob oddiy do'kon ro'yxati bilan bir xil (`{success, data: [karta, ...]}`), eng yaqini birinchi. Har kartada
qo'shimcha: `min_distance` (km, eng yaqin ishlab turgan filialgacha, 2 xona) va `pickup_branch_id` (o'sha filial).
`meta`, sahifalash va ETag yo'q. Nomzodlar nuqta atrofidagi ~1 km katak bo'yicha keshlanadi (do'kon yoki filial
o'zgarsa keyingi so'rovda yangilanadi, aks holda `ttl.area`): bir katakka bitta hujjat, u eng katta radius va
`limit` bilan bir marta quriladi, so'ralgan `radius_km` va `limit` unga har so'rovda qo'llanadi (kesh kaliti bu ikki
parametrga bog'liq emas). "Hozir ochiq" va masofa har so'rovda hisoblanadi (`App\Domain\Marketplace\PickupDirectory`).

### `/area-demand` — "Restoran ochilsa xabar bering"

`auth:sanctum`, faqat mijoz (`role = customer`, boshqalarga 403); tenant emas; daqiqasiga 30 so'rov.

| So'rov | Izoh |
|---|---|
| `GET /area-demand?lat=&lng=` | shu nuqta uchun mijozning ochiq so'rovi bormi |
| `POST /area-demand` `{lat, lng, region?, district?}` | so'rov yaratadi; takrori o'sha so'rovni qaytaradi (birinchi marta 201, keyin 200) |
| `DELETE /area-demand?lat=&lng=` | so'rovni bekor qiladi; bekor qiladigan narsa bo'lmasa ham 200 |

Uchala javob bir xil: `{success, message, data: {available, requested, lat, lng, created_at}}`. `available=false` —
yangi so'rov qabul qilinmaydi (`AREA_DEMAND_ENABLED=false`), tugma ko'rsatilmaydi. `lat`/`lng` — saqlanadigan nuqta:
0,001 gradusgacha yaxlitlangan (taxminan 100 m), satr ko'rinishida; Mini App nuqtani yuborishdan oldin o'zi shu
aniqlikka yaxlitlaydi (aniq nuqta `/area-demand` ga umuman ketmaydi). `region`, `district` — faqat ishora: har biri
`GET /locations` ro'yxatidagi (viloyatlar / tumanlar ma'lumotnomasi, yoqilgan yoki yo'q) **bitta** qatorni anglatsa,
o'sha qatorning o'z nomi saqlanadi (lotin yoki kirill, har xil apostrof, "Tumani" / "tuman" — farqi yo'q;
"Andijon tumani" va "Andijon shahri" — boshqa-boshqa joy); boshqa har qanday matn (ko'cha, uy, qo'lda yozilgan manzil)
tashlab yuboriladi (`App\Domain\AreaDemand\PlaceNames`). Mini App ham manzil matnini yubormaydi: manzil teglarini
(`region_name`, `district_name`), ular bo'lmasa manzil matnida aytilgan va `GET /locations` da topilgan nomlarni yuboradi.

Xatolar: 409 `area_covered` (bu nuqtaga yetkazadigan do'kon bor), 503 `area_demand_disabled`, 422 (koordinata xato).
Bir mijozda ko'pi bilan 5 ta ochiq so'rov: oltinchisi eng eskisini yopadi.

**Xabar.** Do'konning yetkazish hududi so'rov nuqtasini qoplay boshlasa (filial yaratildi, ko'chdi, radiusi
kengaydi, qayta yoqildi; hudud chizildi yoki o'zgardi; do'kon faollashdi), `NotifyAreaDemand` navbat ishi mijozga
Telegram orqali bir marta yozadi: "Hududingizda yangi do'kon ochildi: {do'kon}. Buyurtma berish uchun bosing."
(do'kon sahifasini ochadigan Mini App tugmasi bilan) va so'rovni `fulfilled` qiladi. "Qoplaydi" — do'konlar
ro'yxatining o'z qoidasi (ro'yxatdagi do'kon, filial radiusi nuqtaga yetadi), hududlari (zonalari) bor do'kon uchun
esa nuqta faol hudud ichida ham bo'lishi kerak. Faol emas yoki o'chirilgan filial hisobga olinmaydi (hududlari bor do'konda olinadi). Xabar `NotificationRouter` orqali "Buyurtma holati" turi bilan
ketadi: bloklangan, Telegram'i yo'q yoki shu xabarlarni o'chirgan mijozga yozilmaydi (so'rov baribir yopiladi). Bot
sozlanmagan bo'lsa so'rov kutadi. Har kecha 03:40 da (`area-demand:sweep`) barcha ochiq so'rovlar qayta tekshiriladi.
Bir ishga tushishda bir mijozga **bitta** xabar ketadi: uning shu safar qoplangan boshqa so'rovlari xabarsiz yopiladi.
Bitta do'kon bir kunda (Toshkent kuni) ko'pi bilan `AREA_DEMAND_STORE_DAILY_CAP` (200) ta so'rovni yopadi: filial
radiusini 100 km ga cho'zib butun viloyatdagi kutayotganlarga yozib chiqishning oldi olinadi. Ortiqchasi ochiq
qoladi va keyingi ishga tushishda (eng kechi tungi tekshiruvda) ko'riladi; chegaraga yetilgani do'kon bo'yicha kuniga
bir marta `Log::critical` bilan yoziladi (`store_id`, `cap`).

**Maxfiylik.** Faqat yaxlitlangan nuqta, ma'lumotnomadagi viloyat / tuman nomi, mijoz va vaqt saqlanadi (`area_demand_requests`, platforma
jadvali, `store_id` yo'q). Yopilgan (bajarilgan yoki bekor qilingan) so'rov 90 kundan keyin kundalik `model:prune`
bilan o'chadi; hisob o'chsa so'rovlari ham o'chadi. Bu analitika emas, mijozning o'z iltimosi: `ANALYTICS_ENABLED`
ga bog'liq emas, o'z kaliti bor (`AREA_DEMAND_ENABLED`, standart yoqilgan).

### Viloyat va tuman nomlari: `name_ru` va xaritadagi nomni tanish

`GET /locations`: `{regions: [{id, name, name_ru, is_active}], districts: [{id, region_id, name, name_ru, is_active}]}`.
`name` — o'zbekcha nom (ekranda shu ko'rsatiladi). `name_ru` (`string | null`) — ruscha nom, faqat tanish uchun,
ko'rsatilmaydi: OpenStreetMap'da o'zbekcha nom bo'lmagan joyni geokoder ruscha aytadi ("Асакинский район").
Qiymatlar `backend/database/data/reference_names_ru.php` dan (migratsiya va `LocationSeeder`). `null` — tasdiqlangan
ruscha nom yo'q yoki qator panelda qo'shilgan; qator boshqa joy nomiga o'zgartirilsa `name_ru` tozalanadi (o'sha
nomning boshqacha yozilishi uni saqlaydi).

**Manzil matni.** Javobdagi `address` da viloyat va tuman nomi ruscha kelsa, server uni ro'yxatdagi o'zbekcha nomga almashtiradi
("Алтынкульский район" → "Oltinko'l tumani"); ko'cha va ro'yxatda yo'q nomlar o'zgarmaydi. `district` va `region` provayder
aytganicha qoladi: ilova ularni `/locations` bilan solishtiradi.

**Xaritadan kelgan nom.** `GET /geocode/reverse` va `/geocode/search` tuman nomini Nominatim manzilining `county`,
`city_district`, `district`, `city` maydonlaridan birinchi bo'sh bo'lmaganidan, viloyatni `state` dan oladi (so'ralgan
til: standart `uz,ru`; `NominatimGeocoder`). Bu nom ro'yxat qatoriga quyidagi qoida bilan solishtiriladi (serverda
`App\Domain\AreaDemand\PlaceNames`, Mini App'da `features/address/placeNames.ts`; ikkalasi ham
`backend/tests/Fixtures/place_name_cases.json` jadvalidan o'tadi):

- qatorning `name` va `name_ru` ikkalasi ham tekshiriladi; katta-kichik harf va apostrof turi farq qilmaydi, kirill
  lotinga o'giriladi;
- tur so'zi nomdan ajratiladi: "tumani" / "tuman" / "rayon" — tuman, "shahri" / "shahar" / "gorod" — shahar,
  "viloyati" / "viloyat" / "oblast" / "respublikasi" — viloyat. Turi aytilmagan nom shahar deb olinadi ("Toshkent" =
  "Toshkent shahri"), "Andijon tumani" va "Andijon shahri" — boshqa-boshqa joy;
- "hokimiyati" / "hokimligi" kabi idora so'zlari tashlanadi ("Nukus shahri hokimiyati" = "Nukus shahri");
- nom butunligicha solishtiriladi, o'zak yoki o'xshashlik bo'yicha emas. Serverda nom aynan bitta qatorni anglatsagina
  olinadi (80 belgidan uzun matn ko'rilmaydi).
- Angren shahrining eski yozuvi "Angiren" ham shu shaharni anglatadi.

### `GET /admin/store-demand` — talab ro'yxati (Boshqaruv markazi)

`admin.stores.view`. Ochiq so'rovlar viloyat va tuman bo'yicha, kattasi birinchi (200 qatorgacha):
`{total, last_30_days, rows: [{region, district, open, last_30_days}]}`. Nomi yo'q nuqtalar `null` ostida sanaladi.
Faqat sonlar: mijoz ham, nuqta ham javobda yo'q. Sahifa: Ovqatxonalar → Talab (`platform/admin`, `/stores/demand`).

## Hisobni o'chirish (9-bosqich, C0-S3 / C0-I1)

Mijozning o'z hisobi (Mini App ham, mijoz ilovasi ham; `auth:sanctum`). Yo'llar `customer_app.enabled` ga bog'liq
emas; **so'rash** o'z kalitida: `ACCOUNT_DELETION_ENABLED` (standart `false`). Kod: `app/Domain/Account/Deletion`,
javob namunalari: `packages/api-spec/fixtures/customer/deletion.*.json`, `write.*.json`.

| Yo'l | Javob | Rad etish |
|---|---|---|
| `GET /me/deletion` | `{state: "none"}`; `{state: "pending", execute_after, keshbek_at_stake}`; `{state: "held", held_reason, keshbek_at_stake}` | 401 |
| `POST /me/deletion/code` | 200 (tasdiqlangan raqamga SMS kod; so'rov allaqachon kutayotgan bo'lsa ham 200, SMS ketmaydi) | 403 `account_deletion_off`; 409 `active_orders`, `staff_account`; 422 `phone_not_verified`; 503 `sms_failed` |
| `POST /me/deletion` `{code?, forfeit_keshbek?}` | `{state: "pending", execute_after}` (takror so'rov ham shu, kodsiz va buyurtmasi bo'lsa ham; to'xtab turgan bo'lsa `held` shakli) | 403 `account_deletion_off`, `reauth_required` (raqamsiz hisob: 5 daqiqadan yangi kirish kerak); 409 `active_orders`, `staff_account`; 422 `code_invalid`, `keshbek_confirmation_required` (+`keshbek_at_stake`) |
| `POST /me/deletion/cancel` | `{state: "none"}` | 409 `not_requested` |

- **Kalit o'chiq** (`account_deletion.enabled = false`): faqat `POST /me/deletion` va `POST /me/deletion/code` 403
  `account_deletion_off` qaytaradi (SMS ketmaydi, hech narsa yozilmaydi; qo'llab-quvvatlash buyrug'i
  `account-deletion:request` ishlayveradi). `GET /me/deletion` va `…/cancel` har doim
  ishlaydi (so'rov yo'q bo'lsa `none` / 409 `not_requested`), kunlik ish va yozishni rad etish ham kalitga qaramaydi:
  kalit o'chirilsa ham kutayotgan hisob o'z holatini ko'radi va bekor qila oladi. Lekin `customer_app.enabled`
  o'chirilsa Telegram'siz hisob kira olmaydi, demak bekor ham qila olmaydi (OPERATIONS.md, 47.6).
- **`held`**: muddat o'tgan, lekin o'chirish to'xtab turibdi. `execute_after` yo'q (o'tib ketgan sana ko'rsatilmaydi),
  `held_reason` umumiy sababni aytadi (K2-S7 dan sobiq kuryer uchun yana ikkitasi: `courier_credit` — do'kon unga qarz, to'languncha;
  `courier_debt` — u do'konga qarz: o'sha do'kon egasiga xabar borgan kundan 30 kun, faqat shunda `execute_after` ham kelishi mumkin): `refund_due` (mijozga qaytarilishi kerak pul bor), `open_order` (tugamagan
  buyurtma), `open_complaint` (yopilmagan shikoyat), `new_date_pending` (to'siq qolmadi: yangi kun tungi ishda
  belgilanadi, 2 kun keyinga, Telegram'da xabar bilan; shundan keyin yana `pending`). Buyurtma raqami yoki shikoyat
  matni aytilmaydi. Muddat kuni tungi ishgacha (04:10) holat hali `pending` va sana bir necha soat o'tgan bo'lishi
  mumkin.
- **Kirish javoblarida `deletion`**: mijoz ilovasining kirish javobi (`POST /auth/phone/verify`, `…/select-account`,
  `…/approval`, `…/claim`, `POST /me/phone-change/finish`) har doim `deletion: null | {state, execute_after |
  held_reason}` beradi. Mavjud mijozlar (Mini App: `POST /auth/telegram`, `GET /user`) javobida kalit **faqat so'rov
  kutayotgan hisobda** keladi; boshqa hech bir javob shakli o'zgarmagan (`SignInAnswersUnchangedTest`, d06c3a17 dagi
  javoblar yozuvi bilan solishtiradi).
- **Kutish paytida yozish rad etiladi**: 409 `deletion_pending` + `execute_after` (to'xtab turgan bo'lsa
  `held_reason`, sanasiz): `POST /orders`, `POST|PUT|DELETE /addresses`, `POST /user/profile`, `POST /promo/validate`,
  `POST /phone/send-code`, `POST /phone/verify-code`, `POST /me/phone-change*`. O'qish va faol buyurtmani kuzatish
  ishlaydi.
- O'chirilgan hisobning tokeni hech narsani ochmaydi: 401 (token tekshiruvi, `AccessServiceProvider`).
- Foydalanuvchi JSON'ida `deletion_requested_at` va `erased_at` ustunlari ko'rinmaydi (`User::$hidden`).
- 409 `active_orders`: tugamagan buyurtma yoki mijozga qaytarilishi kerak pul bor (buyurtma holati va kim qaytarishidan
  qat'i nazar); `message` qaysi biri ekanini aytadi.
- Diqqat ro'yxati (`GET /admin/attention`): `account_deletion_held` — pul sababli (qaytarilmagan, qaytarish so'rovi hal
  qilinmagan, to'langan buyurtma yakunlanmagan) 30 kundan ortiq
  to'xtab turgan o'chirish (yorlig'i serverdan keladi, havola buyurtmaga; do'kon sobiq kuryerga qarz bo'lsa do'kon sahifasiga).

## Mijoz ilovasi (9-bosqich)

Ilova Mini App'ning o'zi (bitta kod, ikki yig'ilish), shuning uchun menyu, savat, buyurtma, manzil va shikoyat yo'llari
o'sha. Faqat ilovaga kerak yo'llar pastda; to'liq shakl `packages/api-spec/openapi.json` da, namunalar
`packages/api-spec/fixtures/customer/*.json` (javoblar) va `packages/api-spec/fixtures/customer-requests.json` (ilova
yuboradigan tanalar; `CustomerContractTest` ularni haqiqiy yo'llarda, ilova testlari esa telefon kodida tekshiradi).

| Yo'l | Nima uchun |
|---|---|
| `GET /app/config` | ilova ochiqmi, versiya darvozasi (`X-Rizqim-App-Version`), havolalar; tokensiz, kalit o'chiq bo'lsa ham javob beradi |
| `POST /auth/phone/send-code`, `/auth/phone/verify`, `/auth/phone/select-account` | telefon bilan kirish; `verify` da `device {type: customer_mobile, uuid}` majburiy; 200, 202 (keyingi qadam) yoki 409 (hisob tanlash). `send-code` da `client: customer_mobile` bilan `channel: auto` (avval Telegram bot) yoki `sms`; javobda `channel: telegram` (`bot_url` bilan) yoki `sms`. Bot kodi `verify` ga `channel: telegram` bilan boradi va darhol 200 beradi. Bitta raqamga daqiqasiga bitta SMS va bitta bot kodi (AUTH.md, «Kod Telegram bot orqali») |
| `POST /auth/phone/approval`, `…/approval/decline`, `/auth/phone/claim` | bot tasdig'i va "bu hisob meniki / meniki emas" |
| `GET /me/sign-in-notice`, `POST /me/sign-in-notice/{id}/answer` | "boshqa qurilmadan kirildi" xabari |
| `POST /me/phone-change`, `…/prove`, `…/finish` | raqamni almashtirish |
| `GET /checkout/attempts/{key}` | javobi yo'qolgan `POST /orders` nima bo'ldi: `placed`, `in_progress` yoki 404 `not_found`. Mini App ham so'raydi, `CUSTOMER_APP_ENABLED` ga bog'liq emas |
| `POST /auth/refresh`, `POST /auth/logout`, `PUT /devices/{uuid}/push-token` | sessiya va push tokeni ([AUTH.md](AUTH.md), [PUSH.md](PUSH.md)); aloqasiz chiqilgan bo'lsa `logout` keyin `refresh_token` bilan yuboriladi |

- `/app/config` va `/checkout/attempts` dan boshqa yangi yo'llar `CUSTOMER_APP_ENABLED=false` da 403 `customer_app_off`.
- Ilovadan kelgan `POST /orders` (`mobile` kanali): `Idempotency-Key` (UUID) va `expected_total` majburiy; menyu va narx Mini App'niki.
- Ilova sahifasining origin'i `https://localhost`: CORS va Reverb ro'yxati, yoqish va o'chirish tartibi — OPERATIONS.md, 48.

## Kuryer ilovasi (7-bosqich, K1)

Faqat `courier_app` bayrog'i yoqiq do'kon (aks holda 403 `courier_app_off`). To'liq shakl `packages/api-spec/openapi.json` da,
namunalar va har rad javobi `packages/api-spec/fixtures/courier/*.json` da (shartnoma: README o'sha yerda).

| Yo'l | Nima uchun |
|---|---|
| `GET /courier/me` | kuryer, do'kon sozlamalari, smena, versiya darvozasi (426 `app_outdated`); ETag |
| `POST /courier/shift/start`, `/shift/end` | smena shu qurilmada; `takeover: true` boshqa telefondan ko'chiradi |
| `GET /courier/deliveries`, `/deliveries/{uuid}` | faqat o'ziniki (boshqaniki 404); ETag |
| `POST /courier/deliveries/{uuid}/accept`, `/decline` | taklifga javob |
| `POST /courier/sync` | telefonda yozilgan amallar to'plami (`picked_up`, `arrived`, `delivered`, `failed`, `returned`); har amalga alohida natija, `op_id` bo'yicha bir marta |
| `GET /dispatch/couriers/live`, `POST /dispatch/couriers/{id}/shift/end` | xodim: kim smenada |
| `GET /dispatch/deliveries` (`state`, `held=1`, `order_uuid`), `POST …/{uuid}/reassign`, `/pickup`, `/release`, `/override-confirm`, `/returned`, `/resolve-failure` | xodim: yetkazishlar; `version` eskirgan bo'lsa 409 `version_conflict` |
| `GET /dispatch/issues`, `POST …/{uuid}/resolve` | server qabul qilmagan oflayn amallar |
| `GET`, `PUT /dispatch/settings` | do'kon sozlamalari (`staff.manage`); `courier_gps: true` kaliti faqat kuryerlari hozir kuzatiladigan do'konda (`tracking_required` va `track_idle` shunda ma'noli) |

- `Idempotency-Key` `/courier/sync` va `/courier/locations` dan boshqa har yozuvda majburiy. Rad javobida `data` doim obyekt, sabab `data.reason` da.
- Mijoz: `GET /orders` da `delivery_code` (4 raqam) faqat buyurtma yo'lda va topshirish kod bilan bo'lsa, aks holda `null`.
  Mini App kuryeri `POST /orders/{uuid}/complete` ga shu kodni `code` da yuboradi.
- Kanal `private-courier.{userId}`: `delivery.offered`, `delivery.updated`, `delivery.released`, `courier.shift_changed`, `courier.cash_changed` (K2); faqat id va
  versiya, shaxsiy ma'lumotsiz.
- Yoqish va o'chirish — OPERATIONS.md, 49; umumiy qoidalar — [COURIER.md](COURIER.md).

### Joylashuv (K3)

Qoidalar: [PHASE7_PLAN.md](PHASE7_PLAN.md), «K3-S0 da aniqlangan». Server (`COURIER_GPS_ENABLED`, `COURIER_INGEST_KEY`) va do'kon (`courier_gps` bayrog'i) yoqmaguncha
`ingest` va `gps` `null`.

| Yo'l | Kim | Nima uchun |
|---|---|---|
| `POST /courier/locations` | telefon, `Authorization: Bearer <ingest.token>` (sessiya emas) | nuqtalar (≤ 50, tana ≤ 16 KB, gzip mumkin) va signal; 401 `ingest_invalid` = to'xta; 413, 422 = to'plamni tashla; 429, 503 = keyinroq |
| `GET /orders/{uuid}/tracking` | mijoz, faqat o'z buyurtmasi (aks holda 404) | `state`, kuryer ismi, nuqta, filialning joyi (`pickup`), taxminiy vaqt, `next_poll_s`; nuqta yoshi `position.visible_s` dan oshsa sahifa uni yashiradi, boshqa mijozning eshigi yaqinida nuqta `null` (holat rost qoladi); ETag (bosim ham ichida); 20/daqiqa |

### Kuryer puli va daromadi (K2)

Reja: [PHASE7_K2_PLAN.md](PHASE7_K2_PLAN.md). Hamma yo'l `courier_app` bayrog'i ortida (403 `courier_app_off`), kassadagilar ham.
Balans: musbat — kuryer restoranga qarz, manfiy — restoran kuryerga qarz.

| Yo'l | Ruxsat | Nima uchun |
|---|---|---|
| `GET /courier/cash?cursor` | kuryer | balans, qo'lidagi mahsulot, limit, tarix (50 tadan) |
| `GET /courier/earnings?from&to` | kuryer | daromad, kunlar bo'yicha (90 kungacha) |
| `GET /dispatch/cash`, `/dispatch/cash/{courier_id}/entries` | `courier_cash.manage` | kuryerlar hisobi, bittasining tarixi |
| `POST /dispatch/cash/{courier_id}/receive`, `/payout`, `/non-cash`, `/shortage`, `/charge` | `courier_cash.manage` | kassasiz qabul, qaytarish, "mijoz o'tkazma qilgan", kamomadni yopish, qo'lda qarz yozish (`{amount, reason, order_uuid?}`) |
| `GET /dispatch/earnings?from&to` | `courier_cash.manage` | kuryerlar haqi: `total` (kuryer ko'radigan son) = `in_cash_account` + `paid` + `unpaid`; `unpaid_all` — barcha kunlar bo'yicha; ketgan kuryer ham. `payments[]`: shu kunlarga tegishli "to'landi" belgilari (`paid_at, paid_by, amount, deliveries, from, to`). Do'konning barcha kuryerlari, haqi 0 bo'lgani ham: `without_pay` — `deliveries`dan nechtasiga haq yozilmagan, `app_off` — `courier_app` o'chiq paytda yana nechta buyurtma yetkazilgan (ularga haq yozilmaydi). `pay_mode` — hozirgi haq qoidasi |
| `POST /dispatch/earnings/{courier_id}/paid` `{from, to, amount}` | `courier_cash.manage` | haq to'landi degan belgi (`Idempotency-Key`); kassaga hech narsa yozilmaydi. 409 `already_paid`, `earnings_changed` (`unpaid`), 422 `self_pay` |
| `POST /dispatch/earnings/{courier_id}/unpaid` `{paid_at, amount, reason}` | `courier_cash.manage` | adashib qo'yilgan bitta belgini bekor qilish (`Idempotency-Key`, audit `courier_earnings.paid_undone`): haq yana to'lanmagan. Hech bir smena o'zgarmaydi. 409 `not_paid`, `earnings_changed` (`paid`), 422 `self_pay` |
| `PUT /dispatch/cash/{courier_id}/limit` | `staff.manage` | kuryerning o'z limiti (`null` — do'konniki); hisob band bo'lsa 409 `busy` |
| `GET /pos/courier-cash` | `pos.cash_in_out`, `pos.open_shift` yoki `pos.close_shift` | kassadagi ro'yxat |
| `POST /pos/courier-cash/{courier_id}/receive`, `/payout` | `pos.cash_in_out` yoki menejer tasdig'i (`approval_token`) | kassada: ochiq smenaga `courier` toifali kirim yoki chiqim |
| `GET /pos/shifts/{uuid}/courier-cash` | `pos.close_shift` yoki `reports.view` | smena hisoboti yonidagi blok; X/Z uni kutmaydi |

- Summa o'nlik satr. Ko'p bo'lsa 422 `exceeds_due`, `exceeds_credit`, `exceeds_balance` (`data.max`); hisob band bo'lsa 409 `busy` (o'sha kalit bilan qayta).
- `charge` buyurtma bilan bir marta. 409 `already_charged`: bu pul uning hisobida bor (qarz, naqd yoki yo'qolgan ovqat) yoki `non-cash` qilingan.
  Xato qarz `shortage` bilan yopiladi.
- Yetkazishning naqdi (`collected`) bir marta yoziladi, uni mijozdan olgan kuryerga; yo'qolgan ovqat (`goods_lost`) har yo'qotishga alohida, yo'qotgan kuryerga.
- Limitdan oshgan olib ketish: 409 `cash_limit` (`due`, `delivery_uuid`, `courier_id`, `assign_first`), umumiy holat yo'lida ham. Yetkazish shu so'rovning
  o'zida yaratilgan bo'lsa u qaytarilgan va `delivery_uuid` `null`: buyurtma va `courier_id` bo'yicha davom eting. Oshirib berish faqat
  `POST /dispatch/deliveries/{uuid}/pickup {override_limit: true}` da, `courier_cash.manage` bilan.
- Kassada: smena yopiq bo'lsa 409 `shift_closed`, kassada naqd yetmasa 409 `not_enough_cash` (`expected_cash`); ruxsatsiz kassirga 403
  `approval_required` (menejer PIN tasdig'i). O'z pulini o'zi qabul qilish 422 `self_receive`, hech narsa qarz bo'lmasa 422 `nothing_to_hand_over`.
- `Idempotency-Key` kassa va panelda bitta: takror birinchi javobni qaytaradi, o'sha kalit bilan boshqa pul 409.
- K1 yo'llarining K2 qismi:
  - `PUT /dispatch/settings`: `cash_limit`, `pay_mode` (`none`, `per_delivery`, `delivery_fee`), `pay_amount`, `end_shift_with_cash` (`warn`, `block`);
  - `POST /dispatch/deliveries/{uuid}/returned {result: lost, note}`: `courier_cash.manage`, izoh majburiy; naqd buyurtma puli kuryer qarziga yoziladi, onlayn
    to'langaniniki yozilmaydi;
  - `POST /dispatch/issues/{uuid}/resolve`: `cash_kept` (pul kuryerda: qarziga yoziladi), `cash_returned` (mijozga qaytarilgan: hech kimning hisobida qolmaydi),
    `cash_settled` (yozuvsiz yopiladi). Oxirgi qaror amal qiladi: boshqa hisobdagi yozuv `adjustment` bilan qaytariladi. Mumkin bo'lmagan qaror 422
    `decision_not_allowed` (`decisions`). Qarorlarni doim muammoning `decisions` ro'yxatidan oling;
  - `lost_then_delivered` da `dismiss` = yo'qolgan ovqat topilgan, `cash_kept` yoki `cash_returned` = boshqa ovqat, yo'qolgani yana qarzga yoziladi;
  - `POST /dispatch/deliveries/{uuid}/reassign`: ovqati yo'qolgan yoki qaytgan buyurtma **o'sha kuryerga** ham beriladi, limit yana so'raladi. Yo'qolganida bu yangi ovqat,
    qaytganida o'sha ovqatning o'zi (ombor o'zgarmaydi);
  - har bir yetkazishda (kuryer va xodim javobida) `food_lost_at`: ovqat yo'qolgan deb belgilangan vaqt, qaytgan yoki hali kuryerda bo'lsa `null`. `times.returned_at` ikkalasida ham
    yoziladi, shuning uchun «ovqat do'konda» deyishdan oldin `food_lost_at` ga qarang; ovqat yana jo'natilsa ikkalasi `null` bo'ladi;
  - yonida `food_lost_charged`: yo'qolgan ovqat puli o'qiyotgan **kuryerning o'z hisobida** tursa (`goods_lost`) shu summa. Onlayn to'langan buyurtmada, boshqa kuryer
    yo'qotganda, yozuv qaytarib olinganda va xodim javobida `null`. Ikkala maydonni bilmaydigan eski ilova ishlayveradi;
  - `GET /dispatch/deliveries?held=1` da `delivered` ham bo'lishi mumkin: boshqa kuryerda shu buyurtmaning ikkinchi ovqati qolgan, `handover` uning ismi;
    `returned` bilan yopiladi;
  - `POST /courier/shift/end`: `block` da qarzi bor kuryerga 409 `cash_in_hand`;
  - `GET /courier/me` da `cash {balance, held, limit}`, yetkazishda `payment.due_at_pickup` va `earning`.
- Hisobi yopilmagan kuryerni xodimlardan chiqarish 409 `courier_has_cash`; bunday do'konda bayroqni o'chirish 409 `courier_cash_outstanding`
  (`data.couriers[]`), `force: true` va `reason` bilan majburan.
- `courier_cash.manage` standart rollarda ega va menejerda; kuryerga berib bo'lmaydi.

## RIZQIM agentlari

`AGENTS_ENABLED` o'chiq bo'lsa pastdagi hamma yo'l 404 `not_found`. Shakllar OpenAPI'da va `packages/api-spec/fixtures/agents/*.json`;
rad sababi `data.reason` da. Qoidalar: [AGENTS.md](AGENTS.md).

Agent ilovasi (`/api/v1/agents/...`, `session` dan boshqasi agent tokeni bilan):

| Yo'l | Nima uchun |
|---|---|
| `POST /agents/session` | `{init_data, accept?}`: kirish; birinchi marta `needs_consent` |
| `GET /agents/me`, `/today`, `/places` (`step`, `q`, `page`) | men, bugungi ishlar, joylarim |
| `GET /agents/places/{uuid}`, `PUT …` | bitta joy; qoralamani saqlash (`version`) |
| `GET /agents/similar` (`name`, `lat`, `lng`), `/geocode/reverse` | o'xshash joylar, nuqtaning manzili |
| `POST …/{uuid}/photo`, `GET …/photo/{outside\|stand}` | surat |
| `POST …/{uuid}/consent/send`, `…/consent` | restoran egasiga kod (`channel`), kodni kiritish (`code`, `Idempotency-Key`) |
| `POST …/{uuid}/submit`, `…/give-up`, `…/contacted`, `…/pos-wanted` | tekshirishga yuborish (`Idempotency-Key`), voz kechish (`reason`), qo'ng'iroq qilindi, kassa so'rashdi |
| `POST …/{uuid}/checks`, `…/test-order`, `…/open` | `staff_trained`, sinov buyurtma, ochish (oxirgi ikkisida `Idempotency-Key`) |
| `GET /agents/pay` (`month=YYYY-MM`) | oyning haqi: jami, joylar haqi, foiz, kafolat, tuzatishlar, keyingi to'lov, to'langanlar, joylar, e'tirozlar |
| `POST /agents/pay/disputes` | e'tiroz (`uuid`, `month`, `place_uuid?`, `kind`: `orders`\|`opening`\|`other`, `text?`); ochig'i bor bo'lsa 409 `dispute_open` |
| `POST /telegram/agents/webhook` | faqat Telegram (`X-Telegram-Bot-Api-Secret-Token`) |

Ochilgan joyda `GET /agents/places/{uuid}` javobida `pay` kaliti bor (shu oydagi buyurtmalar, summa va ochilgan joy haqining holati), qolganida `null`.

Boshqaruv markazi (`/api/v1/admin/...`; o'qish `admin.agents.view`, o'zgartirish `admin.agents.manage`):

| Yo'l | Nima uchun | Qayta tasdiq |
|---|---|---|
| `GET /admin/agents` | agentlar, jami sonlar, hududlar | |
| `POST /admin/agents` | taklif (`name`, `phone`, `region_id`, `district_id?`); javobda havola bir marta | ha |
| `POST /admin/agents/{id}/invite`, `/block`, `/unblock` | yangi havola; bloklash va blokdan chiqarish (`reason`) | ha |
| `POST /admin/agents/{id}/move-places` | joylarni ko'chirish (`to_agent_id`, `all` yoki `place_uuids`) | ha |
| `GET /admin/agent-places` (`queue=check\|unassigned`), `/{uuid}`, `/{uuid}/photo/{kind}` | tekshirish ro'yxati, bitta joy, surat | |
| `POST /admin/agent-places/{uuid}/approve` | tasdiqlash (`version`, `called`, `tin`, `legal_name`, `owner_is_employee?`); yana `admin.stores.manage` | ha |
| `POST /admin/agent-places/{uuid}/return` | qaytarish (`reason`) | |
| `POST /admin/store-applications/{uuid}/agent` | saytdan kelgan arizani agentga berish (`agent_id`) | |

Haq (o'qish `admin.finance.view` yoki `admin.payouts.approve`; pul qadamlari `admin.payouts.approve`, qayta tasdiq va
`Idempotency-Key` bilan). Qoidalar: [AGENTS.md](AGENTS.md), "Pay".

| Yo'l | Nima uchun | Qayta tasdiq |
|---|---|---|
| `GET /admin/agent-pay` (`cursor`) | keyingi ro'yxat, nega tuzib bo'lmasligi, ro'yxatlar, shartnomasi yo'q agentlar (`starts_on`: kelgusisi qachon boshlanadi), qarzdorlar (`debts`; `old`: shartnomasi tugagan), to'langandan keyin buyurtmasi qaytarilgan ochilgan joylar (`openings_given_back`), ochiq e'tirozlar soni | |
| `GET /admin/agent-pay/lists/{id}` | bitta ro'yxat tafsilotlari, `approve_why_not`; ochilgan joyda `counted_now`: sanalgan mijozlardan nechtasining buyurtmasi hali qaytarilmagan | |
| `POST /admin/agent-pay/lists` | ro'yxat tuzish (280 soniyagacha); 409 `list_exists`, `list_being_made`, 422 `payday_unset`, `period_open`, `nothing_to_pay`, `tax_unset` | ha |
| `POST /admin/agent-pay/lists/{id}/approve` | tasdiqlash (superadmin); 403 `superadmin_only`, `four_eyes`, `own_correction`, `own_pay` | ha |
| `POST /admin/agent-pay/lists/{id}/reject` | rad etish (`reason`) | ha |
| `POST /admin/agent-pay/lists/{id}/paid` | bitta to'lovni belgilash (`payout_id`, `way`: `card`\|`bank`, `ref`) | ha |
| `POST /admin/agents/{id}/pay/corrections` | tuzatish (`amount`, manfiy ham; `reason`, `place_uuid?`, `dispute_uuid?`); 403 `only_superadmin`, 409 `no_contract` | ha |
| `GET /admin/agents/{id}/pay` (`month`) | agentning oyi, shartnomalari va yozuvlari (`admin.agents.view` ham yetadi) | |
| `POST /admin/agents/{id}/contracts`, `PUT …/{contract}` | shartnoma (`kind`: `gpx`\|`yatt`, `number`, `starts_on`, `ends_on?`, `cancel?`); `admin.agents.manage`; 409 `contract_overlap`, `contract_earned`, `blocked` | ha |
| `GET /admin/agent-disputes` (`state`, `cursor`) | e'tirozlar (`admin.agents.view`) | |
| `POST /admin/agent-disputes/{uuid}/answer` | javob (`answer`), bir marta: 409 `dispute_answered` (`admin.agents.manage`) | |
| `GET /admin/exports/agent-pay` (`list_id` yoki `month`) | Excel; yana `admin.export` | |

Yoqilganda `GET /admin/auth/me` da `agents: true`, ariza kartasida `agent` maydoni chiqadi.
