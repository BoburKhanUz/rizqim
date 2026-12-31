# 9-bosqich rejasi: mijoz mobil ilovasi

Holat: **loyiha, 27.12.2026; egasi qarorlari va ikki mustaqil tekshiruvdan keyin (20-bo'lim).** C0-S3, C0-L, C1-E, C1-W1 boshlangan; C0-F va C0-S1 shu matndan boshlanadi.

Egasi qarorlari (27.12.2026):
- "Mini App ni mobil ilova qilinyabdi, boshqa narsa kashf etilmaydi"; "1 xil narsa bo'ladi": o'sha imkoniyatlar, o'sha
  qoidalar, o'sha menyu va narx, o'sha hisob.
- **"Ha, Capacitor bilan qil"**: ilova Flutter'da ikkinchi marta yozilmaydi; mavjud Mini App (`customer/miniapp`)
  o'sha manbadan o'rnatiladigan ilova qilib yig'iladi. Bu avvalgi "Flutter" qarorini faqat mijoz ilovasi uchun
  almashtiradi; kuryer va hamkor ilovalari Flutter'da qoladi.
- "Moslab qil mobil ilovanikini, avvaliga chuqur plan qil": imkoniyatlar o'sha, lekin u **o'rnatilgan ilovadek** sezilishi
  kerak, ramkadagi saytdek emas (3.9, 3.10).
- Hisobni o'chirish: keshbek kuyadi, qarz va naqd taqiqi qoladi.
- Xarita savoliga javob berilmadi: Mini App bugun qanday bo'lsa shunday, savol ochiq (16-bo'lim).

Qo'shiladigan narsa faqat o'rnatilgan ilova ularsiz ishlay olmaydigan narsalar: Telegram'dan tashqarida kirish, push,
to'lovdan qaytish, yangilanish darvozasi, hisobni o'chirish, va mobil ilovaga moslash (navigatsiya, klaviatura, ruxsatlar,
holat saqlash, tezlik).

Tasdiqlangan qoralama: [NEXT_STAGES_PLAN.md](NEXT_STAGES_PLAN.md) 3.6; namuna: [PHASE7_PLAN.md](PHASE7_PLAN.md).
Tayangan hujjatlar: [AUTH.md](AUTH.md), [PUSH.md](PUSH.md), [MENU.md](MENU.md), [legal/README.md](legal/README.md),
[LAUNCH_PLAN.md](LAUNCH_PLAN.md).

Belgilar: **[T]** kodda yoki rasmiy manbada tekshirilgan (27.12.2026, `9da49bf6` + ishchi daraxt), **[F]** faraz,
o'lchov yoki tajriba bilan tasdiqlanadi, **[TEL]** faqat haqiqiy telefonda tekshiriladi, **[Y]** yurist hal qiladi.
Ustun "Qayerda": **I** — faqat ilova yig'ilishida; **I+T** — ikkala yig'ilishda (Telegram'ni ham yaxshilaydi, Telegram
xatti-harakati testlar bilan qo'riqlanadi).

## 1. Doira

| Qism | Nima | Qachon |
|---|---|---|
| **1-to'lqin** | Tajriba qobig'i (C1-E): kirish, to'lovdan qaytish, push, klaviatura, "orqaga", tezlik telefonda isbotlanadi. Platforma adapteri (C1-W1). Server: shartnoma, "bir odam — bir hisob", hisobni o'chirish, `links.rizqim.uz` (C0-F, S1, S3, L, I1) | **Hozir**, K0 ni kutmaydi; hisob qismi mustaqil tekshiruvdan o'tgach |
| **2-to'lqin** | Ilovada kirish va sessiya; ekranlarni mobil ilovaga moslash; native ko'priklar (push, havolalar, to'lov, ulashish); qobiq va CI; server: buyurtma urinishini tiklash, qaytish manzili, bir xil menyu, `app/config` | 1-to'lqin va tajriba natijasidan keyin |
| **3-to'lqin** | e2e, telefon ro'yxati, tuzatish; Play Console, yopiq sinov, do'konlarga chiqarish | Mini App pilotida barqaror buyurtma oqimi bo'lgach |
| Keyin | iPhone; Mini App'dan ilovaga uzatish; hisoblarni birlashtirish; manzillarni serverda saqlash; saqlangan karta | Alohida qaror bilan (15-bo'lim) |

O'zgarmaydi: bitta Laravel API; bitta `Order`, kanal `mobile` **[T]** (`OrderChannel.php:12`, kanalni server kirishdan
aniqlaydi: `OrderController.php:63-70`); narx, promo, keshbek, jami serverdan (`POST /orders/preview`,
`expected_total`); komissiya 10%; Mini App va Telegram xabarlari avvalgidek; avval Android; analitika o'chiq.

**Eng yomon xato**: ikki marta ochilgan yoki noto'g'ri narxlangan buyurtma. Ilova Mini App bilan **bitta kod** bo'lgani
uchun narx va savat qoidalari ta'rifi bo'yicha bir xil; ikki marta buyurtmaga qarshi serverdagi tuzatish (3.3) Mini
App'ga ham foyda beradi. **Ikkinchi xavf**: Telegram yig'ilishining tasodifan o'zgarishi — har "I+T" o'zgarish mavjud
testlar o'zgarishsiz yashil qolishi sharti bilan.

Kirmaydi: 15-bo'lim. Uch ilova uchun birlashgan tartib: 19-bo'lim.

## 2. Bugun bor narsa

### 2.1. Server (mijoz yo'llari)

| Mavzu | Bor **[T]** | Qayerda |
|---|---|---|
| Telefon bilan kirish, qurilma, refresh token | `POST /auth/phone/send-code`, `/verify` (`device.type = customer_mobile`), `/auth/refresh`, `/auth/logout(-all)`; access 15 daqiqa, refresh 30 kun, qayta ishlatishni aniqlash, yo'qolgan javob uchun 30 s imtiyoz | `routes/api_access.php:21-25,31-37`; `PhoneLoginController.php:51-150`; AUTH.md 1–2 |
| Notanish raqamga SMS | Standart **o'chiq** (`PHONE_LOGIN_SMS_TO_UNKNOWN_PHONES=false`): hisobi yo'q raqamga SMS ketmaydi. Yoqilsa hamma raqam bitta byudjetdan (40/daqiqa, 1 000/kun) | `PhoneLoginController.php:57-87`; `config/auth.php:158-159` |
| Hisoblarni telefon bo'yicha bog'lash | Faqat SMS bilan tasdiqlangan raqam. Ilovada kirish: bitta mos mijoz → o'sha hisob; yo'q → yangi; ko'p → 409. Mini App'da tasdiqlash: faqat **bo'sh** Telegram hisobi ko'chadi, aks holda 409 | `AccountLinkingService.php:38-60,78-124,141-154` |
| Telegram kontakti | `request_contact` (faqat o'z kontakti) `users.phone` ni yozadi, **`phone_verified_at` ni yozmaydi** | `TelegramMessageHandler.php:50-70` |
| Katalog, do'konlar | `GET /stores`, `GET /catalog` (ETag, `channel=mobile` qo'llanadi), `GET /catalog/availability`, `POST /stores/{id}/rate` | `routes/api.php:75-77`; `routes/api_menu.php:29`; `CatalogController.php:263` |
| Kanal narxi | `channel_prices` har kanal uchun alohida qator; `mobile` ning o'z qatori bo'lmasa variantning asosiy narxi | MENU.md 7-bo'lim (`:136-139`) |
| Yetkazish narxi, hudud | `GET /delivery/quote`, `GET /stores/{store}/zones`, olib ketish vaqtlari | `routes/api.php:199-200`; `routes/api_pos_takeaway.php:22` |
| Checkout | `POST /orders/preview` (jami, chegirma, yetkazish, qadoq, `meets_min_order`); `POST /orders` (`expected_total` ixtiyoriy, boshqa jami → 422 `total_changed`); `Idempotency-Key` **ixtiyoriy** (kalitsiz so'rov himoyasiz o'tadi) | `OrderController.php:413-476,296-382,324`; `routes/api.php:82-88`; `IdempotencyService.php:46-49` |
| Takrorlanmaslik | Kalit + bir xil tana 24 soat: birinchi javob qaytadi; boshqa tana 409; muvaffaqiyatsiz so'rov kalitni bo'shatadi; kalit buyurtma tranzaksiyasi ichida belgilanadi | `IdempotencyService.php:16-30`; `OrderController.php:344-350` |
| To'lov havolasi | Click `my.click.uz/services/pay`, Payme `checkout.paycom.uz/<base64>`, Paylov `my.paylov.uz/checkout/create/<base64>`; qaytish manzili **bitta, Mini App manzili**; `POST /orders/{uuid}/payment-link` havolani qayta beradi; to'lanmagan onlayn buyurtma 30 daqiqada bekor | `PaymentProviderSwitch.php:76-118,134-139`; `PaymentLinkService.php:103-153,159-208`; `config/orders.php:16` |
| Buyurtmalar | `GET /orders?scope=active\|history` (ETag, 304 da kontroller ishlamaydi), `POST /orders/{uuid}/cancel`, `/complete`. **Bitta buyurtmani o'qish (`GET /orders/{uuid}`) mijoz uchun yo'q** | `routes/api.php:78,89-91`; `ConditionalGet.php:21-33` |
| Manzillar | `GET/POST/PUT/DELETE /addresses` bor, lekin Mini App ularni **chaqirmaydi** (manzillar qurilmada, 3.4) | `routes/api.php:65-69`; `AddressController.php` |
| "Bu manzilda do'kon yo'q" | `GET /stores?for=checkout`, `GET/POST/DELETE /area-demand`; xabar faqat Telegram orqali | `routes/api_area_demand.php`; `AreaDemandNotifier.php:39-40,163` |
| Promo, shikoyat, bildirishnoma | `POST /promo/validate`, `/complaints*`, `GET /notifications`, `POST /notifications/read`, `GET/PUT /me/notification-preferences` | `routes/api.php:79-81,97,102-107`; `routes/api_access.php:40-41` |
| Push | FCM v1, `order_updates` mijozning hamma shaxsiy qurilmasiga; matn faqat o'zbekcha; Telegram va push **ikkalasi ham** ketadi | PUSH.md 1, 5, 7; `NotificationRouter.php:42-60`; `NotificationType.php:94` |
| Jonli kanal | `private-user.{id}`: mijozning o'z buyurtmalari | `routes/channels.php:62-64` |
| Kuryerni kuzatish | `GET /orders/{uuid}/tracking` — **hali yo'q**, K3 da quriladi | PHASE7_PLAN 7.3, K3-S5 |
| Hisobni o'chirish | **Yo'l yo'q**: faqat qo'lda so'rov. `users` qatorini o'chirib bo'lmaydi: buyurtmalarga FK `NO ACTION` | legal/README "Noaniq joylar"; `User.php:323-339,358-381` |
| Statistikani o'chirish | `AnalyticsErasure`, `ClientErrorErasure` bor (boshqaruv markazi tugmasi) | `AdminCustomerActionController.php:105` |
| php-fpm hovuzlari | Mijoz o'qishlari `market`, yozishlar `default`; yangi prefiks `FpmPoolRoutingTest` da belgilanmaguncha test yiqiladi | `backend/docker/nginx.conf:13-16,52-56` |

### 2.2. Mini App'ning Telegram'ga bog'liqligi (hammasi) **[T]**

Telegram chaqiruvlari asosan ikki faylda yig'ilgan: `src/lib/telegram.ts` (45 satr) va `src/lib/twa.ts` (290 satr); har
chaqiruv himoyalangan va **Telegram'dan tashqarida hech narsa qilmaydi**, o'rniga ilova ichidagi zaxira ishlaydi
(`twa.ts:4-8`). To'g'ridan-to'g'ri `tg.` yoki `window.Telegram` ishlatadigan fayllar: 18 ta. Bundan tashqari `lib/telegram.ts:6` xom `tg` obyektini eksport qiladi va uni boshqa fayllar import qiladi (`MapPicker.tsx`, `Feedback.tsx`, `useRealtimeOrders.ts`, `App.tsx`, `services/api.ts`, `geolocation.ts`, `languageStore.ts`, `analyticsClient.ts`, `openMap.ts`, `Cart.tsx`, `OwnerPayments.tsx`): faqat `window.Telegram` ni qidiradigan tekshiruv ularni o'tkazib yuborardi — chegara tekshiruvi buni ham ushlashi kerak (3.2).

| Bog'liqlik | Qayerda | Telegram'dan tashqarida bugun | Ilovada nima bo'ladi |
|---|---|---|---|
| Kirish `initData` bilan | `hooks/useTelegramAuth.ts:54-97`, `lib/telegramSignIn.ts`, `services/api.ts:41-43` (401 da qayta kirish), `lib/launch.ts` | **Yo'l yo'q**: production'da `OnlyTelegramBlocker` (`App.tsx:325-330`); faqat dev rejimida soxta hisob | Yangi: telefon → kod → (Telegram tasdig'i) ekranlari; access + refresh token (`/auth/refresh`) |
| Sessiya va saqlash Telegram id'si bo'yicha | `lib/session.ts:23-45` (begona sessiya tekshiruvi), `lib/userStorage.ts:47-60` (`cart-storage:<telegram id>`) | Production'da Telegram id yo'q → saqlash faqat xotirada | Ilova nom maydoni: bitta odam, chiqishda tozalanadi; saqlash adapteri almashtiriladi (zustand `StateStorage` allaqachon ajratilgan) |
| Skript `telegram-web-app.js` (tashqi) | `index.html:9`; paketdagi nusxa `@twa-dev/sdk` (`userStorage.ts:5`) | yuklanadi | Ilova yig'ilishida teg olib tashlanadi (tashqi skript, oflayn ishga tushishga to'siq) |
| BackButton | `hooks/useTelegramBackButton.ts`, `twa.ts:185-208` | sahifaning o'z "orqaga" tugmasi | Android "orqaga" tugmasi (Capacitor App `backButton` hodisasi) |
| MainButton | `hooks/useMainButton.ts`, `twa.ts:210-250` | **zaxira bor**: `components/ui/MainButtonHost.tsx` | zaxira (o'zgarishsiz) |
| Oynalar `showPopup`/`showAlert`/`showConfirm` | `twa.ts:252-290`, `lib/dialogs.ts` | **zaxira bor**: `components/ui/DialogHost.tsx` | zaxira |
| Mavzu, sarlavha rangi | `twa.ts:66-116` | CSS `prefers-color-scheme` | tizim mavzusi (o'zgarishsiz); holat paneli rangi qobiqda |
| Xavfsiz maydonlar, to'liq ekran | `twa.ts:118-160` | `env(safe-area-inset-*)` | o'zgarishsiz |
| Vertikal surish, `expand`, `ready` | `twa.ts:163-170`, `telegram.ts:8-17` | hech narsa | kerak emas |
| Tebranish (haptics) | `telegram.ts:33-45`, `twa.ts:52-64`; 40 ga yaqin fayl `hapticFeedback` ni chaqiradi | hech narsa | hech narsa (qisqartirildi) |
| `openLink` (to'lov, xarita, hujjat) | `Cart.tsx:711-712`, `lib/openMap.ts:5-6`, `components/map/MapPicker.tsx:72-73`, `OwnerPayments.tsx:54` | `window.open` | to'lov: Capacitor Browser (Custom Tab); qolgani tashqi brauzer |
| `openTelegramLink` (do'stga ulashish) | `CustomerProfile.tsx:544-545`, `OwnerEmployees.tsx:340` | `window.open` | o'sha `t.me` havolasi tashqarida ochiladi |
| `requestContact` | Mini App'da **ishlatilmaydi**; raqam botdagi tugma (`TelegramMessageHandler.php:50-70`) yoki SMS oynasi (`PhoneVerificationModal.tsx`) bilan | — | SMS bilan kirishning o'zi raqamni isbotlaydi |
| `openInvoice`, CloudStorage, `sendData`, `switchInlineQuery` | **ishlatilmaydi** (qidiruv natijasi yo'q) | — | — |
| Boshlash parametri (`start_param`) | `lib/launchStart.ts:98`, `App.tsx:201`, `useTelegramAuth.ts:60` | yo'q | `links.rizqim.uz` havolalari (`appUrlOpen`), 3.6 |
| Joylashuv `LocationManager` | `features/address/geolocation.ts:38-70` | **zaxira bor**: brauzer `navigator.geolocation` | zaxira + qobiqda ruxsat |
| Til `language_code` | `store/languageStore.ts:974` | saqlangan til yoki standart | tizim tili, keyin saqlangan |
| `tg.close()` | `components/Feedback.tsx:22` | hech narsa | "Qayta kirish" |
| Jonli kanal, analitika | `hooks/useRealtimeOrders.ts:9`, `lib/analyticsClient.ts:2`, `hooks/useAnalytics.ts:35` | ishlaydi | o'zgarishsiz (analitika o'chiq) |
| Bot havolalari (`t.me/<bot>`) | `VITE_BOT_USERNAME`; `lib/legalLinks.ts`, taklif havolasi | — | taklif havolasi 1-versiyada `t.me` bo'lib qoladi |
| Xodim ekranlari o'sha to'plamda | `App.tsx:48-61` (dangasa yuklanadi), `@rizqim/staff` | — | **ilova yig'ilishidan chiqariladi** (pastda) |

Xulosa: Telegram'dan tashqarida ishlash uchun zaxiralar **allaqachon bor** (Playwright e2e Mini App'ni oddiy brauzerda
yuritadi: `customer/miniapp/e2e/*.spec.ts`, 20 ta). Yo'q narsa bitta: **Telegram'siz kirish va shunga bog'langan sessiya
modeli**.

**Xodim ekranlari.** Ilova yig'ilishidan chiqariladi (`vite build --mode app`: xodim yo'llari ro'yxatga olinmaydi, shuning
uchun ularning bo'laklari to'plamga tushmaydi). Sabablar: mijoz ilovasiga faqat mijoz hisobi kiradi (3.1), demak xodim
ekranlari o'lik kod bo'lardi; Play tekshiruvida ko'rinmaydigan funksiya bo'lmasin; hajm. Xodimlar uchun hamkor va kuryer
ilovalari bor.

**Ikkinchi tekshiruv qo'shgan bog'liqliklar [T]** (hammasi adapter ortiga yoki ilova yig'ilishida almashtiriladi):

| Narsa | Qayerda | Ilovada |
|---|---|---|
| "Har ishga tushishda bir marta" belgilari `sessionStorage` da | `lib/launchStart.ts:64-73`, `lib/pickupBranch.ts`, `lib/analyticsClient.ts` | Ilova jarayoni kunlab yashaydi: belgi "ishga tushish" emas, **fondan qaytish** bo'yicha yangilanadi (`platform.lifecycle()`) |
| `tg.platform`, `isVersionAtLeast` | `lib/twa.ts:33-35`, `features/address/geolocation.ts:27,42` | adapter: `platform.kind`, `platform.features` |
| Butun sahifani qayta yuklaydigan tugmalar (`window.location.reload()`) | `App.tsx:297`, `Feedback.tsx:23,46,74`, `components/map/MapErrorBoundary.tsx:36` | "sayt" belgisi: ilovada so'rovlarni qayta yuborish va xato chegarasini tiklash (`platform.reload()`), sahifa qayta yuklanmaydi |
| Foydalanuvchiga ko'rinadigan "Telegram" so'zli matnlar | `store/languageStore.ts:74,76,273,275` va ru, en nusxalari | ilova uchun alohida matn (`src/i18n/extra/*`), Telegram matni o'zgarmaydi |
| Raqamni kodsiz saqlash yo'li | `App.tsx:141-149` (`PhonePromptModal`) | ilovada bu oyna yo'q; H1b ni tasdiqlaydi |
| Soket (Echo) avtorizatsiya sarlavhasi | `hooks/useRealtimeOrders.ts` | 15 daqiqalik token bilan: har qayta ulanishda joriy token olinadi (`platform.accessToken()`), eskisi bilan 401 da bir marta yangilab qayta urinadi |

### 2.3. Ilova tomoni

`customer/mobile` da faqat `README.md` **[T]**. Mini App: 118 birlik-test fayli, 20 Playwright stsenariysi (ishlab
chiqarish yig'ilishini soxta Telegram obyekti va soxta API bilan oddiy brauzerda yuritadi: `e2e/fixtures.ts`,
`e2e/fakeApi.ts`, `playwright.config.ts:38-39`). Shu usul ilova yig'ilishi uchun ham ishlatiladi (soxta native ko'prik).
Kuryer va hamkor ilovalari Flutter'da; ular bilan umumiy narsa faqat server (3.8).

## 3. Hal qilingan savollar (dalil bilan)

### 3.1. Bir odam — bir hisob

**Topilma [T].**
1. Mini App mijozi raqamini odatda **Telegram kontakti** bilan beradi; bu raqam `phone_verified_at` siz yoziladi
   (`TelegramMessageHandler.php:64-68`). Ilovada shu raqam bilan SMS orqali kirgan odamga isbotli mos hisob topilmaydi
   va **yangi bo'sh hisob** ochiladi (`AccountLinkingService.php:54-58`).
2. Teskari yo'l ham yopiq: Mini App'da raqamni keyin tasdiqlasa, Telegram hisobida bitta buyurtma bo'lsa ham 409
   (`canMergeInto`, `:141-154`).
3. Ilova `initData` bera olmaydi: `POST /auth/telegram` ilovadan ishlamaydi.
4. Telegram hisobi SIM yo'qolgandan keyin ham o'sha raqamda qoladi: kontakt **raqam hozir kimda ekanini isbotlamaydi**.
   SMS kod raqam hozir kimda ekanini isbotlaydi, lekin **hisob kimniki ekanini emas** (qayta sotilgan raqam).
5. Xodim va do'kon egasi Mini App'ga **xodim qatori** bilan kiradi (`AuthenticateTelegramUserAction.php:73-80`).
6. **Bugungi teshik**: `POST /auth/phone/verify` mijoz tarmog'i `device` siz ham ishlaydi va SMS bilan isbotlangan har
   qanday mijoz hisobiga 30 kunlik token beradi (`PhoneLoginController.php:118-129,241-247`). Pastdagi qoidalar faqat
   `customer_mobile` qurilmasiga qo'yilsa, ularni `device` yubormasdan aylanib o'tish mumkin. Shuning uchun **mijoz
   sifatida telefon bilan kirish faqat `device.type = customer_mobile` va `device.uuid` bilan** (aks holda 422
   `device_required`); `customer_app.enabled` o'chiq bo'lsa 403 `customer_app_off`. Bugun bu yo'lni ishlatadigan mijoz
   dasturi yo'q (Mini App Telegram bilan kiradi; kuryer va hamkor `account: staff` bilan).

**Atamalar.** *Isbot*: `phone_verified_at` + `phone_verified_via` (`sms` yoki `telegram`). *Tanish qurilma*: shu hisob
uchun `device_account_links` da yopilmagan qator. Kalit — **ilovaning o'zi yuborgan** `device.uuid` ning xeshi; bu qiymat
hech bir javobda, `devices` qatorida yoki boshqaruv markazida ko'rinmaydi (`devices.uuid` — serverning boshqa qiymati,
u hech narsaga kalit emas, va yuborilgan uuid hech qachon `devices.uuid` lar orasidan qidirilmaydi). Bog'lanish **ataylab
tugatilgan har bir sessiya** bilan yopiladi: chiqish, hamma qurilmadan chiqish, qurilmani o'chirish, bloklash,
qo'llab-quvvatlash sessiyalarni yopishi yoki raqamni almashtirishi, "Bu men emas", boshqa qurilmadan raqam almashtirish.
Qo'shimcha to'r: qurilma qatori o'chirilgan yoki oxirgi yangilash tokeni muddatidan oldin bekor qilingan bo'lsa (kim
qilgan bo'lmasin) qurilma tanish emas. Demak "tanish"ning yagona ma'nosi: **o'sha telefonda muddati tugagan sessiya**. *Telegram'li hisob*: `telegram_id` bor
(vaqtinchalik `temp_…` emas).

**Qoidalar.** (Ikkinchi mustaqil tekshiruvdan keyin: qulf olib tashlandi, isbot faqat SMS va kontakt bilan yangilanadi,
"oldin ochilgan hisob" ekrani qo'shildi.)

| # | Qoida | Sabab |
|---|---|---|
| H1 | Telegram kontakti **faqat o'z qatorini** isbotlaydi: `phone_verified_via = telegram`, faqat mijoz rolidagi qator, va faqat **shu raqamning isboti boshqa hech bir qatorda bo'lmasa**. Kontakt hech qachon boshqa hisobga bog'lamaydi, Telegram'ni ko'chirmaydi, birlashtirmaydi. Isbot boshqada bo'lsa: bugungidek faqat aloqa raqami yoziladi (isbotsiz). O'z isbotli raqamini qayta ulashsa `phone_verified_at` yangilanadi | B1 |
| H1a | Kontakt `sms` bilan isbotlangan raqamni **ustiga yozmaydi** (bugun yozadi va isbotni o'chiradi: `User.php:140-143`). **Qaror (7/n5)**: bu faqat `customer_app.enabled` yoqiq bo'lganda; o'chiq bo'lsa bot bugungidek ishlaydi (raqamni almashtiradi, SMS isboti ketadi). `telegram` isboti sozlama o'chiq bo'lganda ham yoziladi (uni faqat mijoz ilovasi o'qiydi). Mijozning ilovadan tashqari SMS bilan kirishi sozlama yoqiq bo'lsa 422 `device_required`, o'chiq bo'lsa 403 `customer_app_off` bo'lib qoladi | SMS isboti kuchliroq |
| H1b | Eski Mini App mijozlari uchun ommaviy to'ldirish **yo'q** (kodsiz saqlash yo'li ham bor edi: `App.tsx:141-149`). Yo'li: kontaktni bir marta qayta ulashish yoki Mini App'da SMS bilan tasdiqlash | Eski yozuvlar isbot emas |
| H2 | Ilovada SMS kod to'g'ri. **Nomzodlar**: shu raqamning isbotiga ega **mijoz** qatorlari; Telegram'siz qator faqat isboti **180 kundan yangi** bo'lsa (H5). Xodim, platforma, o'chirilgan qator nomzod emas | Mavjud qoida + H1 |
| H2a | Nomzod yo'q → yangi mijoz (200, `is_new_user: true`) | — |
| H2b | Bitta nomzod, qurilma **tanish** (sessiyasi o'zi tugagan) → kiradi (200), isbot `sms`, hozir; **H4 xabari har doim ketadi** (Telegram va boshqa qurilmalar). Sessiyasi ataylab tugatilgan qurilma tanish emas: H2c/H2d | Har kirishda so'ralmasin; tekshiruv 6/B1: chiqilgan yoki o'chirilgan qurilma bitta SMS kod bilan jimgina kirmasin |
| H2c | Bitta nomzod, **Telegram'li**, qurilma **yangi** → 202 `approval_required`: sessiya yo'q, hisob haqida hech narsa yo'q. Botda to'g'ri son tanlangach (H3) → H2d ekrani | B2 |
| H2d | Qurilma yangi va hisob oldin mavjud (Telegram'siz nomzod — darhol; Telegram'li — bot tasdig'idan keyin) → 202 `existing_account`: **faqat** hisob ochilgan oy va yil. Ekran: "Bu raqamda <oy yil> da ochilgan hisob bor. **Bu mening hisobim** / **Meniki emas**". "Meniki" → sessiya (200), qurilma tanish bo'ladi, H4 xabari ketadi. "Meniki emas" → yangi bo'sh hisob (pastda). Javob va ekran holati boshqa hech narsa bermaydi (ism, tarix, balans, Telegram borligi yo'q) | Tekshiruv 2/1, 2/2: boshqa odam ekib qo'ygan yoki oldingi egadan qolgan hisobga bilmasdan kirib qolmaslik |
| H2e | Bir nechta nomzod → 409 `account_selection_required`: ro'yxatda har hisob uchun faqat ochilgan oy va yil; tanlangani H2b–H2d dan o'tadi | Bugungi doimiy 409 o'rniga |
| H3 | **Telegram orqali tasdiq**: pastda | — |
| H3a | **Kirish kodi avval botdan, SMS — zaxira** (egasi qarori, 31.12.2026): pastda. H2c va H3 SMS kod bilan kirganda o'z kuchida | SMS puli; Telegram'li odam bitta kod bilan kiradi |
| H4 | Yangi qurilma "Meniki" bilan kirgach: hisobning Telegram'iga (bo'lsa) va boshqa ilova qurilmalariga xabar: "Hisobingizga yangi qurilmadan kirildi" va **"Bu men emas"**. "Bu men emas": hisobning **hamma ilova sessiyalari yopiladi va hamma qurilma "tanish" ro'yxatidan chiqadi** — hamma (egasi ham) qayta SMS bilan kiradi va H2c/H2d dan o'tadi. **Qulf yo'q**. Ilovada xabarni faqat **o'zi shu xabardan oldin kirgan** qurilma ko'radi va javob beradi (xabar bilan yoki undan keyin kirgan qurilma — 404); o'z kirishi haqidagi xabar hali javobsiz qurilma boshqasi uchun **"Bu men"** deya olmaydi (404), "Bu men emas" deya oladi; egasi botda tasdiqlagan kirish (H3) shu qurilma uchun tasdiqlangan hisoblanadi (faqat o'sha qurilma, faqat o'sha kirish), faqat SMS bilan kirgan qurilma esa yo'q; Telegram tugmasi va Mini App sessiyasi har doim. Botdagi **"Bu men emas" ilovadagi "Bu men" dan keyin ham ishlaydi** (bir marta); teskarisi yo'q: "Bu men emas" hech qachon "Bu men" ga aylanmaydi | Tekshiruv 2/2: qulf Telegram'siz hisobda egani ham chiqarib qo'yardi |
| H5 | **Isbot faqat raqamga egalik isbotlanganda yangilanadi**: muvaffaqiyatli SMS kod (kirish yoki ilova ichida qayta tasdiqlash) yoki o'z kontaktini ulashish. Token yangilanishi isbotni **yangilamaydi**. Telegram'siz hisobning isboti **180 kundan** eski bo'lsa: u nomzod emas, isbot undan olinadi, kirgan odam yangi bo'sh hisob oladi; eski hisob o'chmaydi (qo'llab-quvvatlash). Shuning uchun ilova isbot 150 kunlik bo'lganda "Raqamingizni tasdiqlang" ni taklif qiladi va 180-kuni majburiy qiladi (mavjud `POST /phone/send-code`, `/phone/verify-code`, o'sha raqam). Qo'shimcha: yangi qurilmada **birinchi 24 soat keshbek bilan to'lab bo'lmaydi** (`new_device_hold`, C0-S2). Istisno (C0-S2 tekshiruvi, m4): hisob shu qurilmada ochilgan yoki egasi shu kirishni Telegram'da tasdiqlagan bo'lsa kutish yo'q (`device_account_links.vouched`); faqat SMS kod bilan kirgan (o'g'irlangan raqam ham) kutadi. Kutish doim tugaydi; `POST /orders/preview` muddatini aytadi (`keshbek_held_until`) | Tekshiruv 2/2: isbot faollikni emas, raqamga egalikni o'lchasin |
| H6 | Mini App'dan ilovaga uzatish: **1-versiyaga kirmaydi** (15-bo'lim) | — |
| H9 | **"Meniki emas" / "Telegram'ga kira olmayman" qaytariladigan**: isbot kimdan kimga o'tgani yoziladi (`phone_proof_handovers`). **30 kun** ichida isbotini yo'qotgan hisob **o'z sessiyasidan** (Telegram'li — Mini App; Telegram'siz — saqlanib qolgan ilova sessiyasi) shu raqamni SMS bilan tasdiqlasa isbotini qaytarib oladi — yangi hisobda nima bo'lishidan qat'i nazar, **birlashtirishsiz**. Yangi hisob ma'lumoti, sessiyasi va o'z isbotini saqlaydi, unga push boradi (`data.type = phone_proof_shared`); keyingi kirishda ikkala hisob H2e ro'yxatida chiqadi. Boshqa hech bir hisob bu yo'ldan foydalana olmaydi. **Chegara**: bitta oldingi hisob (va undan isbot olgan hisoblar zanjiri) uchun 30 kunda ko'pi bilan **3 ta** yangi hisob (`new_account.per_30_days`); undan keyin 429 `new_account_limit`, matnda necha kundan keyin mumkinligi aytiladi — "Bu mening hisobim" javobi va qo'llab-quvvatlash ochiq qoladi, H5 ning 180 kunlik qoidasi o'zgarmaydi (eskirgan isbot savolsiz olinadi), ya'ni raqamning haqiqiy yangi egasi butunlay to'silmaydi. Yangi hisob ochilganda zanjirdagi oldingi **bo'sh** (buyurtma, manzil, balans yo'q) va Telegram'siz hisoblarning isboti olinadi: bo'sh hisoblar to'planmaydi | Tekshiruv 6/M2, 7/n4: bitta SMS kod, sessiyasiz, hisobni raqamidan butunlay uzib qo'ymasin |
| H8, M | Hisoblarni birlashtirish: 1-versiyada yo'q; ikkala hisobda ma'lumot bo'lsa 409 va qo'llab-quvvatlash | Alohida xavfsizlik tekshiruvi bilan, keyin |

**H3: Telegram orqali tasdiq.**

- `202 {reason: "approval_required", approval_token, match_code, expires_in: 600}`. `approval_token` — 256 bit, serverda
  faqat xeshi; so'rov **shu raqam, shu `device.uuid`, shu hisob**ga bog'langan. `match_code` — ikki xonali son (10–99).
- Hisob egasining Telegram'iga: "RIZQIM ilovasiga kirish so'rovi.\nQurilma: <nomi>, <platforma>\nVaqt: <HH:MM>\n\nIlova
  ekranidagi sonni tanlang. So'rovni siz yubormagan bo'lsangiz — «Bu men emas»." Tugmalar: **uchta son** (bittasi
  to'g'ri, tasodifiy tartibda) va **"Bu men emas"**. To'g'ri son = tasdiq; noto'g'ri son yoki "Bu men emas" = rad.
  Server tugmani faqat `from.id` shu hisobning `telegram_id` siga teng bo'lsa qabul qiladi; so'rov bir marta hal bo'ladi.
- Ilova: "Telegram'ga xabar yubordik. U yerda **47** sonini tanlang." va darhol tugma **"Telegram'ga kira olmayman"**.
  Ilova `POST /auth/phone/approval` ni har 3 s da so'raydi.
- Tasdiq: xabar "Tasdiqlandi" ga tahrirlanadi; ilova H2d ekranini oladi. Rad: xabar "Rad etildi. Hisobingiz xavfsiz." ga
  tahrirlanadi; shu qurilma shu hisob uchun 24 soat davomida yangi xabar yubortira olmaydi (ilova farqini ko'rmaydi).
- Chegaralar: bir hisobga bir vaqtda **bitta** ochiq so'rov (yangisi eskisini bekor qiladi, eski xabar "Eskirdi" ga
  tahrirlanadi); bir hisobga soatiga 3, kuniga 5 xabar. Oshgan so'rovga xabar **yuborilmaydi**, ilova esa farqini
  ko'rmaydi (muddat tugaguncha `pending`).
- Bot xabari yetmasa (bot bloklangan): ilova farqini ko'rmaydi; chiqish yo'li — "Telegram'ga kira olmayman". Istisno H3a da:
  kod so'ralganda Telegram egasiga yozib bo'lmasligini aytgan bo'lsa, tasdiq so'ralmaydi.

**H3a: kirish kodi bot orqali, SMS — zaxira (31.12.2026).** Shartnoma va qabul qilingan farqlar: AUTH.md, «Kod Telegram bot orqali».

- `send-code` `channel: "auto"`: bitta Telegram'li nomzod bo'lsa kod botdan; aks holda va har qanday xatoda SMS. `verify`
  `channel: "telegram"` → 200 darhol. Asos: kod hisob egasining Telegram'iga borgan, bu H3 dagi tasdiq bilan bir xil egalik.
- **H3 dan farqi**: kodni aldab so'rab olish mumkin (H3 da egasi qurilma nomini ko'radi). Shuning uchun qurilma tasdiqlangan
  hisoblanmaydi (24 soat keshbek kutadi, H5), H4 xabari javobsiz turadi, raqam isboti yangilanmaydi.
- **Bot bloklangan**: Telegram'ning o'z so'zi bilan (403 yoki `chat not found`) to'g'ri SMS koddan keyin H2c o'rniga H2d. Narxi: botni bloklagan
  odamning raqamini olgan kishi H3 siz H2d ga yetadi (Telegram'siz hisobdagi kabi); H4 xabari boshqa qurilmalarga boradi. Egasi oxirgi
  24 soatda kirishni rad etgan bo'lsa istisno ishlamaydi.
- Bitta raqamga daqiqasiga bitta SMS va bitta bot kodi; hisobga soatiga 5, kuniga 10, platformaga kuniga 1000 bot kodi. O'chirish: `CUSTOMER_BOT_CODE_ENABLED=false`.

**"Meniki emas" va "Telegram'ga kira olmayman"** (bir xil oqibat; `claim` da `not_mine` yoki `approval/decline`):
ogohlantirish "Yangi bo'sh hisob ochiladi. Eski buyurtmalar va keshbek unda bo'lmaydi."
- yangi bo'sh mijoz hisobi ochiladi, raqam isboti (`sms`) unga o'tadi, qurilma unga tanish;
- eski hisob **o'chmaydi va o'zgarmaydi**, faqat isbot undan olinadi (raqam aloqa raqami bo'lib qoladi); Telegram'i
  bo'lsa xabar: "Raqamingiz (…12 34) ilovada boshqa hisobga ulandi. Raqam sizniki bo'lsa, 30 kun ichida Mini App
  profilida SMS bilan qayta tasdiqlang.";
- **yangi hisob bo'sh, lekin toza emas** (uchinchi tekshiruv, M1): eski hisobning **amaldagi naqd taqiqi** (o'z muddati
  bilan) va **mijozga cheklangan promokodlarni ishlatgani** raqamning kalitli xeshi ostida belgi bo'lib qoladi va shu
  zahoti yangi hisobga bog'lanadi, aks holda bitta tugma ikkalasini ham nolga tushirardi. **Qarz o'tmaydi, bu qaror**:
  u eski, tirik hisobda qoladi. Operator raqamni boshqa odamga bergan bo'lishi mumkin va "meniki emas" degan yangi egasi
  begonaning qarzini olmasligi kerak (taqiq yoki promokod noto'g'ri tushsa: `account-deletion:clear-marker`);
- eski hisob **o'chirilishini kutayotgan** bo'lsa, raqam egasi rad etilmaydi. So'rov raqamning xeshini saqlaydi
  (`account_deletion_requests.phone_hmac`), shunda o'chirish kunidagi belgi kalitini topadi: qarz, taqiq va promokodlar
  yo'qolmaydi, bitta ishlatish ikki marta sanalmaydi. Bu qarz raqam keyingi safar isbotlanganda o'tadi (o'chirilgan
  hisobning mavjud qoidasi);
- belgi kaliti (`ACCOUNT_DELETION_MARKER_KEY`) yo'q bo'lsa yuqoridagi ikki band ishlamaydi, qolgani o'zgarmaydi (yangi
  hisob toza bo'ladi). Qabul qilingan qoldiqlar: Telegram'siz va isboti 180 kundan eski hisob (H5) haqida savol
  berilmaydi va belgi ham qolmaydi; eski hisobdagi buyurtma keyin bekor bo'lib promokod qaytsa, yangi hisobdagi belgi
  muddati tugaguncha qoladi;
- **30 kun ichida** eski egasi o'z sessiyasidan SMS bilan qayta tasdiqlasa: isbot unga qaytadi, yangi hisob o'zgarmaydi
  (H9). 30 kundan keyin: yangi hisob **bo'sh va Telegram'siz** bo'lsa isbot qaytib oladi (yangi hisob isbotsiz qoladi,
  uning ilova sessiyalari yopiladi, qurilmalari unutiladi), aks holda 409 (mavjud);
- bitta hisob uchun ochilgan ikki so'rovning ikkalasi "Meniki emas" desa: birinchisi yangi hisob oladi, ikkinchisi 410
  (`claim_expired` / `approval_expired`) — isbotning bitta yangi egasi bo'ladi; bloklangan hisobning raqamiga yangi hisob
  ochilmaydi (403 `account_blocked`);
- eski tarixni qaytarish: qo'llab-quvvatlash (17-bo'lim).

**Xodimlar.** Mijoz ilovasi faqat mijoz hisobi bilan ishlaydi. Xodim yoki do'kon egasi ilovaga telefon bilan kirsa
**alohida mijoz hisobi** oladi; Mini App'da xodim qatori bilan bergan buyurtmalari ilovada ko'rinmaydi (4-bo'lim).

**Raqamni o'zgartirish** (tekshiruv 3: o'g'irlangan sessiya hisobni butunlay olib ketmasin).
- **Ilova sessiyasidan**: avval hisob egasi ekanini isbotlaydi — Telegram'li hisobda bot tasdig'i (H3 dagi kabi son
  tanlash), Telegram'siz hisobda **eski raqamga** SMS kod; keyin yangi raqamga SMS kod. Tugagach: boshqa ilova
  sessiyalari yopiladi, Telegram'ga xabar. Mavjud `POST /phone/verify-code` ilova sessiyasidan **boshqa raqam** bilan
  chaqirilsa 403 `use_phone_change` (o'sha raqam bilan — isbotni yangilash, ruxsat).
- **Mini App sessiyasidan**: bugungidek (sessiyaning o'zi Telegram bilan isbotlangan); tugagach ilova sessiyalari yopiladi.
- **Eski raqam ham, Telegram ham yo'q**: ilovadan o'zgartirib bo'lmaydi. Yangi raqam bilan kirsa yangi hisob oladi;
  eski hisobni qaytarish — qo'llab-quvvatlash: operator shaxsni tekshirgach (tartib egasida, 17-bo'lim)
  `php artisan customer:change-phone <user_id> <+998…> --reason="…"` ni yuritadi (audit yozuvi, hamma sessiya yopiladi,
  yangi raqam boshqa mijozda isbotli bo'lsa rad etadi).

**Play tekshiruvchilari uchun kirish.** Bitta sozlangan raqam va muhitdan olingan 6 xonali kod
(`CUSTOMER_APP_REVIEW_PHONE`, `CUSTOMER_APP_REVIEW_CODE`, `CUSTOMER_APP_REVIEW_ENABLED=false` standart). Yoqiq bo'lsa:
shu raqamga `send-code` SMS yubormaydi; shu raqam va shu kod bilan `verify` **tekshiruv hisobiga** kiradi (`users.is_app_review`),
u Telegram'siz mijoz, birinchi kirishda yaratiladi, tasdiq va "oldin ochilgan hisob" ekranisiz. Shu raqamning **isboti** `is_app_review`
bo'lmagan biror qatorda bo'lsa (har qanday rol; raqamni shunchaki profilga yozib qo'ygan, isbotsiz qator hisobga
olinmaydi — aks holda har kim tekshiruv hisobini o'chirib qo'yardi) — sozlama **ishlamaydi** (oddiy kod tekshiruvi) va ogohlantirish
jurnalga tushadi: haqiqiy mijoz hisobiga hech qachon. Tekshiruv hisobining o'z so'rovlari ham bu raqamga SMS
yubormaydi: sessiyadan `POST /phone/send-code` SMS'siz javob beradi, `POST /me/phone-change` 409 `review_account`.
Tekshiruv hisobi buyurtma bera olmaydi (C0-S2: 409
`review_account`). Tekshiruvdan keyin o'chiriladi.

**Egallab olish xavflari.**

| Xavf | Yopilishi | Qolgan chegara |
|---|---|---|
| Begona raqamni profilga yozib, uning kirishini o'ziga tushirish | Kodsiz raqam hech qachon bog'lamaydi (mavjud) | — |
| SMS'ni ushlash yoki qayta sotilgan raqam, hisob **Telegram'li** | H2c, H3: bot tasdig'isiz sessiya yo'q, hisob haqida ma'lumot yo'q | Egasi aldanib to'g'ri sonni tanlashi: uchta sondan tanlash va qurilma nomi bilan kamaytirilgan |
| O'sha, hisob **Telegram'siz** | H2d ekrani, H4 xabari boshqa qurilmalarga, H5 (180 kun, 24 soatlik keshbek to'xtami) | **Insofsiz odam "Meniki" deb javob bersa kiradi**: egasining oxirgi SMS isbotidan 180 kun ichida raqamni olgan yoki SMS'ni ushlagan kishi manzil va tarixni ko'radi, 24 soatdan keyin keshbekni ishlata oladi. Telegram'siz hisobning yagona kaliti SMS; bu chegara ochiq aytiladi. Operatorlarning raqamni qayta sotish muddati tekshirilmagan **[F]** |
| Raqamga oldindan hisob "ekib qo'yish" (oldingi egasining Telegram'i kontaktni birinchi ulashadi, keyin tasdiqlaydi) | H2d: tasdiqdan keyin ham "<oy yil> da ochilgan hisob" ekrani; "Telegram'ga kira olmayman" darhol | Odam ekranni o'qimay "Meniki" ni bossa, ekilgan hisobga kiradi; H4 xabari ekuvchiga ketadi, jabrlanuvchiga emas |
| Rad etgan tajovuzkorning sessiyasi yangi hisobda qolishi, egasi keyin o'sha hisobga kirishi | Egasi H2d ekranida "shu oyda ochilgan hisob"ni ko'radi va "Meniki emas" ni tanlaydi; "Meniki" desa — H4 "Bu men emas" hamma sessiyani yopadi | Egasi ekranni noto'g'ri tushunsa |
| O'g'irlangan sessiya bilan raqamni almashtirish | Eski raqam kodi yoki bot tasdig'i; yangilash tokeni JavaScript'ga chiqmaydi (8-bo'lim) | Eski raqam ham tajovuzkorda bo'lsa |
| Eski raqam egasining Telegram'i ilova hisobiga o'tib qolishi | H1 | `contact.user_id` ni soxtalashtirib bo'lmasligi Telegram hujjatiga tayangan **[F]** |
| SMS byudjetini tugatish | Notanish raqamlar uchun alohida chelak (300/kun, 10/daqiqa) va bir manzildan kuniga 10 ta | Chelak tugasa yangi odamlar o'sha kuni kod olmaydi (ogohlantirish 80% da) |
| "Bu raqam ro'yxatda bormi"ni bilish | Notanish raqamlarning **hamma** chegarasi jim: 200, SMS'siz; ikkala tur ham SMS'ni javobdan keyin yuboradi; 429 faqat ikkala turga bir xil ishlaydigan mavjud chegaralarda | — |
| Bir raqamga kod yog'dirish | Mavjud: 1/daqiqa, 5/soat, 30 urinish/kun (`AppServiceProvider.php:78-92`) | — |
| Chiqilgan, o'chirilgan yoki bloklangan qurilmaning bitta SMS kod bilan jim qaytishi; `GET /devices` yoki boshqaruv markazida ko'ringan `devices.uuid` ni yuborib egasining qurilma qatorini egallash (tekshiruv 6/B1, M3) | "Tanish qurilma" ta'rifi (yuqorida): faqat ilova yuborgan qiymatning xeshi, u hech qayerda ko'rinmaydi; bog'lanish ataylab tugatilgan har sessiya bilan yopiladi; yuborilgan uuid `devices.uuid` dan qidirilmaydi; tanish qurilma ham H4 xabari bilan kiradi | Sessiyasi **o'zi tugagan** telefonni (va uning SMS'ini) qo'lga olgan kishi kiradi — egasiga xabar boradi. Yangilash tokeni qatorlari tozalangandan keyin (30 kun + 1) qayta ishlatish aniqlangani yoki rol o'zgargani uchun yopilgan sessiya ham "o'zi tugagan"dek ko'rinadi: xabar bilan kiradi |
| H4 xabariga tajovuzkorning ikkinchi qurilmasi "Bu men" deb javob berishi (6/M1) | Xabarni faqat undan oldin kirgan qurilma ko'radi va javoblaydi | Egasi chiqib, tajovuzkordan **keyin** qayta kirgan bo'lsa ilovada o'sha xabarni ko'rmaydi (Telegram xabari bundan mustasno); Telegram'siz hisobda bu H2d chegarasining o'zi |
| Bitta SMS kod bilan, sessiyasiz, raqamni hisobidan uzish ("Meniki emas" yoki rad), keyin yangi hisobga manzil qo'shib egasining qaytarib olishini 409 ga tushirish (6/M2) | H9: 30 kun ichida egasi o'z sessiyasidan SMS bilan qaytarib oladi, yangi hisobda nima bo'lsa ham; raqamning haqiqiy yangi egasi hech narsa yo'qotmaydi (ikkala hisob H2e da) | Qaytarish uchun egasi o'sha raqamga SMS ola bilishi va o'z sessiyasi (Mini App yoki ilova) bo'lishi kerak; sessiyasi ham, Telegram'i ham yo'q hisob — qo'llab-quvvatlash. 30 kundan keyin eski qoida |
| Bot so'rovlari chegarasini (hisobga soatiga 3, kuniga 5 xabar) tajovuzkor SMS kodlar bilan tugatib, egasining o'z so'roviga xabar kelmasligi (6/m4) | Qabul qilingan: mavjud sessiyalarga ta'sir yo'q; har so'rov raqamga SMS kodni talab qiladi; chiqish yo'li — "Telegram'ga kira olmayman" (H9 bilan qaytariladi) | Egasi o'sha kuni yangi qurilmada Telegram tasdig'i bilan kira olmaydi |
| "Meniki emas" ni qayta-qayta bosib raqamga bo'sh hisoblar to'plash yoki egasini charchatish (7/n4) | 30 kunda 3 ta yangi hisob; yangi hisob oldingi bo'sh hisobning isbotini oladi | SMS'ni uzluksiz ushlab turgan tajovuzkor har 30 kunda yana 3 ta ocha oladi; shu payt haqiqiy yangi ega kutadi (matn aytadi) yoki qo'llab-quvvatlashga yozadi |
| Sessiyasi yopilgani aniqlangan (qayta ishlatilgan token), jamoaga qo'shilgan yoki do'kondan chiqarilgan hisobning qurilmasi tozalashdan keyin "muddati tugagan"dek ko'rinishi (7/n2) | Bu yo'llar bog'lanishni o'sha zahoti yopadi (`TokenController::refresh`, `PlatformTeamService::endSessions`, `User::retireFromStore`) | — |
| Kirish tokeni tugagan ilovaning chiqa olmasligi: qurilma "tanish" bo'lib qoladi (7/n1) | `POST /auth/logout` tanasida `refresh_token` ni qabul qiladi (pastda, C1-W2) | Yangilash tokeni ham tozalangan bo'lsa (muddatidan 24 soat keyin) server sessiyani topa olmaydi: qurilma H4 xabari bilan kiradi |
| Qurilma nomi orqali bot yoki push matniga havola, raqam yoki soxta ko'rsatma tiqish (6/m8) | Nom: faqat harf, raqam, bo'shliq va `' ( ) -`; ikki harf orasida ko'pi bilan 4 raqam; 30 belgi; platforma faqat `android` / `ios` | Oddiy so'zlar bilan aldash (masalan "Sizning telefoningiz" degan nom): H3 dagi son tanlash bilan kamaytirilgan |
| Bir manzil ortidagi (operator NAT'i) telefonlarning bir-birini to'xtatishi yoki bitta tokenni ko'p manzildan urish (6/m10) | 2–4-yo'llar **token bo'yicha** cheklanadi (so'rov: 40/daqiqa; qadam: 10/daqiqa), manzilga keng shift (600 va 120/daqiqa) Mijoz ilovasining `verify` va `select-account` i ham: raqam yoki tanlash tokeni bo'yicha 10/daqiqa, manzilga 60/daqiqa; `/auth/refresh` va token bilan `/auth/logout`: refresh token bo'yicha 10/daqiqa, manzilga 600/daqiqa; `/app/config`: manzilga 600/daqiqa. | Hal qilindi (29.12.2026): `POST /auth/phone/send-code` ham manzilga keng (10/daqiqa, 60/soat, 200/kun), raqamga 1/daqiqa va 5/soat; notanish raqamlarga manzildan 40/kun, bitta raqamga 5/kun (AUTH.md, OPERATIONS.md 28) |
| Kesh, cheklagich yoki qulf kalitlarini o'qigan kishi raqamlarni bilib olishi (6/m13, 7/n6) | Raqamli kalitlar kalitli xesh (`PhoneOtpService::phoneKey`); qadam yozuvlarida (tasdiq, da'vo, tanlov, raqam almashtirish) raqam ilova kaliti bilan shifrlangan, push tokeni yo'q | `otp-send` va raqam almashtirish cheklagichlarining kalitlari freymvorkning oddiy md5 xeshi (`AppServiceProvider`, `CustomerAppServiceProvider`): keyingi bosqichda |
| "Bu men emas", raqam almashtirish yoki chiqishdan keyin tajovuzkorning **ochiq turgan veb-soketi** shaxsiy kanalini (`private-user.{id}`) eshitishda davom etishi (7/m11) | Tokenlar va yangilash tokenlari o'sha zahoti bekor bo'ladi: yangi ulanish va yangi kanal obunasi ruxsat olmaydi (`CachedChannelAuth` ruxsatni faqat obuna paytida tekshiradi; mavjud xulq, Mini App va xodim ilovalarida ham shunday) | Ochiq ulanish yopilguncha (tarmoq uzilishi, ilova yopilishi; Reverb ulanishni o'zi uzmaydi) o'sha kanalga keladigan xabarlar (buyurtma holati, bildirishnoma matni) ko'rinadi. Yozish yoki pul amali mumkin emas. Qabul qilingan; kuchaytirish (sessiya yopilganda ulanishni serverdan uzish) alohida ish |
| Telegram'siz hisob: eski raqamning SMS'ini ushlagan o'g'ri (SIM almashtirish, qayta sotilgan raqam) yangi qurilmadan kirib, **darhol** raqamni o'zinikiga almashtirishi; yangi qurilmadan kirish va raqam almashtirish orasida kutish yo'q (7/m12) | Telegram'li hisobda ikkala qadam ham botdagi tasdiqni talab qiladi (H1, H7). Telegram'siz hisobda: yangi qurilmadan kirish egasining boshqa sessiyalariga xabar beradi (H4), almashtirish hamma sessiyani yopadi va eski raqamga SMS yuboradi; isboti 180 kundan eski hisob umuman nomzod emas (H5); qo'llab-quvvatlash `customer:change-phone` bilan qaytaradi (audit bilan) | Telegram ulanmagan va SMS'i ushlangan hisob shu yo'l bilan olinadi: SMS bunday hisobning yagona omili. Qabul qilingan (1-to'lqin); kuchaytirish: yangi qurilmadan keyin raqam almashtirishga 24 soat kutish yoki Telegram ulashni tavsiya qilish (C1 ekranida) |

**Hisobni o'chirish (Google Play talabi).** Rasmiy talab **[T]** (support.google.com/googleplay/android-developer/answer/13327111):
ilova ichida hisobni va unga bog'liq ma'lumotni o'chirish yo'li; ilovasiz ham so'rov yuborsa bo'ladigan veb-havola;
xavfsizlik, firibgarlikning oldini olish yoki qonun talabi uchun saqlanadigan ma'lumot foydalanuvchiga aniq aytilishi shart.

- **So'rov**: Profil → "Hisobni o'chirish" → nima o'chishi va nima qolishi → qayta tasdiq (SMS kod; raqami yo'q Telegram
  hisobida: 5 daqiqadan yangi `initData`). Hamma sessiya, qurilma va push tokeni darhol yopiladi.
- **Kutish holati (14 kun)**: hisob `deletion_pending`. Shu orada kirish mumkin (ilova ham, Mini App ham), lekin javobda
  `deletion {state: "pending", execute_after}` keladi va ilova bitta ekran ko'rsatadi: "Hisob <sana> da o'chiriladi.
  **Bekor qilish** / Chiqish". Bekor qilinmaguncha server buyurtma, manzil va profil yozuvlarini 409 `deletion_pending`
  bilan rad etadi; o'qish va faol buyurtmani kuzatish ishlaydi. Yangi buyurtma bera olmagani uchun kutish davrida
  keshbek ham sarflanmaydi, ham yig'ilmaydi.
- **Bajarish (14-kun)**: kunlik ish. **Keshbekdan voz kechish yozuvi aynan shu paytda** daftarga tushadi (so'rov
  paytida emas), shunda kutish davrida qaytgan odam hech narsa yo'qotmaydi.
- To'sadi: yakunlanmagan buyurtma (409 `active_orders`); xodim hisobi (409 `staff_account`).
- **Mijoz nomidan** (ilovaga ham, Mini App'ga ham kira olmasa): qo'llab-quvvatlash `account-deletion:request` bilan
  so'raydi (`via = admin`): kimning hisobi ekani niqoblangan holda ko'rsatiladi va tasdiqlanadi, muddat va to'siqlar
  o'sha, audit yozuvi bilan (OPERATIONS.md, 47.3).
- Balans > 0: "N so'm keshbek 14 kundan keyin yo'qoladi" ogohlantirishi va aniq tasdiq (`forfeit_keshbek: true`).
- **Qarz va naqd taqiqi yo'qolmaydi** (o'chirib qayta ro'yxatdan o'tish ularni nolga tushirmasin): bajarish paytida
  `erased_account_markers` ga raqamning va **Telegram id'sining kalitli xeshi** (HMAC, kalit alohida sir; ikkalasidan bori), qarz summasi, naqd taqiqi tugash
  vaqti va "bir odamga bir marta" promo kodlarning identifikatorlari yoziladi. Shu raqam yana isbotlansa (SMS yoki kontakt) **yoki shu Telegram hisobi yana kirsa** (tekshiruv 5: naqd taqiqi aynan Mini App kanaliga tegishli):
  qarz yangi hisobga o'tadi, naqd taqiqi davom etadi, o'sha promolar ishlatilgan hisoblanadi. Saqlash muddati (taklif):
  naqd taqiqi — o'z muddati (30 kun, `config/orders.php:9-12`); qarz va promo — 12 oy. **[Y]**: bunday belgini
  o'chirilgan hisobdan keyin saqlash mumkinmi va qancha; siyosat matnida aytilishi shart.
- O'chadi: ism, raqam, Telegram id va username, rasm, manzillar, qurilmalar, xabar sozlamalari, "do'kon ochilsa"
  so'rovlari, foydalanish statistikasi va xato hisobotlari (`AnalyticsErasure`, `ClientErrorErasure`), do'stlar bilan
  bog'lanish.
- Qoladi (ismsiz): buyurtmalar, to'lovlar, fiskal cheklar, keshbek daftari, harakatlar jurnali; baho va sharhlar
  "O'chirilgan foydalanuvchi" nomi bilan (bor, ONLINE_SAVDO 5-band). `users` qatori qoladi (`User.php:323-339`).
- Buyurtma ichidagi yetkazish manzili, koordinata va izoh hisob bilan **birga** o'chadi (`AccountEraser::stripOrders`; 90 kunlik
  alohida muddat kerak bo'lmadi), buyurtmada ism va raqam nusxasi yo'q (`users` qatoridan o'qiladi). **[Y]** shikoyat matni; siyosatga "nima qoladi" bandi.
- **Veb-havola**: `https://rizqim.uz/hisobni-ochirish` — statik sahifa: ilovada va Mini App'da qadamlar, ikkalasiga ham
  kira olmaydiganlar uchun qo'llab-quvvatlash manzili. Vebda shakl va yo'l **yo'q** (vebda shaxsni tekshirib
  bo'lmaydi). Play shu ko'rinishdagi sahifani qabul qilishi **[F]**; rad etilsa, SMS kodli veb-shakl C2-R da qo'shiladi.

### 3.2. Qaror: Capacitor, bitta manba, bitta platforma adapteri

**Egasi qarori (27.12.2026): "Ha, Capacitor bilan qil".** Mavjud Mini App (`customer/miniapp`: Vite 8 + React 19,
**Next.js emas** — `package.json`) o'sha manbadan ikki marta yig'iladi: Telegram uchun (bugungidek) va o'rnatiladigan
ilova uchun.

Nega Flutter emas (bir xatboshi): ikkinchi ilova 11 ta mijoz ekranini (savat 1 450 satr), uch tildagi matnlarni va
qoida fayllarini qayta yozishni, qoidalarni serverga ko'chirishni (`quote`, `CreateOrderAction` dagi 22 istisno) va har
yangi imkoniyatni ikki marta qurishni talab qilardi; bitta manbada "bir xil narsa" ta'rifi bo'yicha bajariladi va mavjud
testlar ilovani ham qamraydi. **Yo'qotiladigan narsa**: silliqroq interfeys va tezroq sovuq ishga tushish; WebView
versiyasidan mustaqillik; tayyor xavfsiz saqlash; kuryer va hamkor ilovalari bilan umumiy Dart kodi; internetsiz menyu
keshi; App Store'da xotirjamlik (4.2). Qattiq to'siq topilmadi; tezlik xavfi birinchi qatorda o'lchanadi (3.10, C1-E).

**Yig'ish.** `customer/miniapp`: `vite build` (Telegram, o'zgarmaydi) va `vite build --mode app` → `dist-app`.
`customer/mobile`: Capacitor loyihasi (`capacitor.config.ts`, `android/`), `webDir` = `../miniapp/dist-app`.

**Platforma adapteri.** `src/platform/`: bitta interfeys `Platform` (`types.ts`, C1-W1 da muzlaydi) va ikki amalga
oshirish — `telegram/` (bugungi xatti-harakat, o'sha chaqiruvlar) va `app/`. Qaysi biri ishlatilishi yig'ish paytida
tanlanadi, shuning uchun Telegram to'plamiga Capacitor kodi, ilova to'plamiga Telegram SDK va xodim ekranlari tushmaydi.
`src/platform` dan tashqarida hech bir fayl `window.Telegram`, `@twa-dev/sdk`, `@capacitor/*` ni ishlatmaydi **va
`lib/telegram` dan `tg` yoki `WebApp` ni import qilmaydi** (CI tekshiruvi; `tg` eksporti `src/platform/telegram` ichiga
ko'chadi). `lib/telegram.ts` va `lib/twa.ts` eksportlari nomini saqlaydi va adapterga uzatadi (masalan
`hapticFeedback`): chaqiruvchi fayllar C1-W1 da o'zgarmaydi. **Telegram xatti-harakati o'zgarmaganining isboti**: mavjud
testlar (`lib/twa.test.ts`, `hooks/useMainButton.test.tsx`, `hooks/useTelegramBackButton.test.tsx`,
`hooks/useTelegramAuth.test.tsx`, `lib/telegramSignIn.*.test.ts`, `lib/userStorage.test.ts`, 20 e2e) **bir satri
o'zgarmasdan yashil**, va Telegram to'plamida `@capacitor` satri yo'qligini tekshiruvchi CI qadami. Bu testlar soxta
Telegram obyekti bilan ishlaydi, shuning uchun **yetarli emas**: C1-W1 merge bo'lishidan oldin haqiqiy Telegram'da
qo'lda o'tish (Android, iPhone, kompyuter): ochilish va kirish, BackButton, MainButton (savat), mavzu (yorug' va
qorong'i), xavfsiz maydonlar (to'liq ekran), joylashuv, to'lov havolasi, do'st taklifi, ilovani yopib qayta ochishda
savat. Natija PR tavsifida (C1-W1 qatori).

| Adapter a'zosi | Telegram yig'ilishi (bugungi kod) | Ilova yig'ilishi |
|---|---|---|
| `identity()` — kim ochgan, saqlash nom maydoni | Telegram id (`lib/session.ts:23-27`, `lib/userStorage.ts:47-60`) | kirgan hisob; chiqishda nom maydoni tozalanadi |
| `signIn()`, `renew()`, `accessToken()` | `initData` (`useTelegramAuth.ts:54-97`, `services/api.ts:41-43`) | kirish ekranlari; **yangilash native plaginda**: token beradigan chaqiruvlarni (`verify`, `select-account`, `approval`, `approval/decline`, `claim`, `/auth/refresh`, `/auth/logout`) plagin o'zi yuboradi, `refresh_token` ni Keystore'ga yozadi va JavaScript'ga javobni **usiz** qaytaradi; JavaScript faqat 15 daqiqalik access tokenni ko'radi |
| `gate()` — ochilish darvozasi | `OnlyTelegramBlocker` (`App.tsx:156,325-330`) | kirish, yangilanish, o'chirish kutilayotgan hisob ekranlari |
| `routes()` | mijoz + xodim (`App.tsx:249-274`) | faqat mijoz |
| `storage(name)` | `localStorage`, Telegram id bo'yicha kalit | sessiya va ochiq urinish: native saqlash; qolgani `localStorage` |
| `back(handler)` | BackButton (`twa.ts:185-208`) | Android "orqaga" tugmasi va imo-ishorasi (3.9) |
| `mainButton()` | MainButton (`twa.ts:210-250`) | yo'q → mavjud zaxira `MainButtonHost` |
| `popup()` | `showPopup` (`twa.ts:252-290`) | yo'q → mavjud zaxira `DialogHost` |
| `theme()`, `chrome()` | `themeParams`, sarlavha rangi (`twa.ts:66-116`) | tizim mavzusi (mavjud CSS); tizim panellari rangi |
| `insets()` | `safeAreaInset` (`twa.ts:118-160`) | `env(safe-area-inset-*)` (mavjud CSS, `index.css:36-39`) |
| `keyboard()` | yo'q (Telegram WebView hajmini o'zgartiradi) | ochiq yoki yopiq holati (3.9) |
| `haptic()` | `HapticFeedback` (`telegram.ts:33-45`, `twa.ts:52-64`) | hech narsa (qisqartirildi) |
| `openExternal(url)` | `tg.openLink` (`lib/openMap.ts:5-6`, `MapPicker.tsx:72-73`) | tashqi brauzer |
| `openPayment(url)` | `tg.openLink` (`Cart.tsx:711-712`) | `@capacitor/browser` (Custom Tab) + qaytish (3.3) |
| `share(url, text)` | `openTelegramLink` (`CustomerProfile.tsx:544-545`) | o'sha `t.me/share` havolasi tashqarida ochiladi (tizim ulashish oynasi qisqartirildi) |
| `startLink()` | `start_param` (`lib/launchStart.ts:98`, `App.tsx:201`) | `appUrlOpen` (3.6) va push bosilishi |
| `location()` | `LocationManager`, keyin brauzer (`geolocation.ts`) | brauzer API + qobiq ruxsati (3.4) |
| `language()` | `language_code` (`languageStore.ts:974`) | tizim tili |
| `close()`, `reload()` | `tg.close`, `window.location.reload()` (`Feedback.tsx:22-23`) | "Qayta kirish"; so'rovlarni qayta yuborish (sahifa qayta yuklanmaydi) |
| `kind`, `features` | `tg.platform`, `isVersionAtLeast` (`twa.ts:33-35`) | `app`, imkoniyatlar ro'yxati (`features`) |
| `lifecycle()` | `visibilitychange` | `appStateChange` (faol, fon) |
| `push()` | yo'q | `@capacitor/push-notifications` (3.5) |
| `update()` | yo'q (veb darhol yangilanadi) | `GET /app/config` darvozasi |
| Fayl yuklash | mijoz ekranlarida **yo'q** (faqat xodimda: `OwnerProductForm.tsx:191`, `components/staff/FileButton.tsx`) | kerak emas; kamera va fayl ruxsati so'ralmaydi |

**Veb-kodni yangilash.** Kod APK ichida; uzoq manzildan yuklash yo'q (`server.url` rasmiy hujjatda "production uchun
emas" **[T]**, capacitorjs.com/docs/config). Play qoidasi WebView ichidagi JavaScript'ni "o'zini yangilash" taqiqidan
istisno qiladi **[T]** (answer/9888379), lekin jonli yangilash 1-versiyada **yo'q**: har o'zgarish Play orqali. Server
bilan mos kelmaydigan eski ilova `release.state = outdated` bilan to'xtatiladi (4-bo'lim).

**WebView.** Capacitor 9: Android 8+ (API 26), WebView 60+ **[T]** (capacitorjs.com/docs/android). Vite 8 standart
nishoni Chrome 111+ **[T]** (vite.dev/guide/build; loyihada alohida nishon yo'q). Bu cheklov **Mini App'da bugun ham
bor** (Telegram Android o'sha tizim WebView'ini ishlatadi). Ilovada `android.minWebViewVersion = 111`: eski WebView'da oq
ekran o'rniga "Android System WebView'ni yangilang" sahifasi — u faqat `server.errorPath` berilganda ko'rsatiladi **[T]**
(capacitorjs.com/docs/config), shuning uchun eski JavaScript'da ham ishlaydigan oddiy HTML sahifa qo'shiladi **[TEL]**.
Nishonni pasaytirib bo'lmaydi: Tailwind 4 ham shu avlod brauzerini talab qiladi **[F]**; bugungi Mini App
foydalanuvchilarining WebView versiyalari ulushi server jurnalidagi `User-Agent` dan olinadi (C1-E) va 111 chegarasi
shunga qarab tasdiqlanadi.

**Rasm va API manzillari.** Ilova API'ni boshqa kelib chiqishdan chaqiradi (`VITE_API_URL`, `services/authClient.ts:5`;
Mini App bugun o'sha kelib chiqishdan, `/api/v1`). Nisbiy manzilli rasm kelsa ilovada to'liq manzilga aylantirilishi
kerak — C1-E da tekshiriladi **[F]**.

**Umumiy ilgaklar imzosi** (C1-W1 da muzlaydi, C1-W3 to'ldiradi, C1-W4–W6 faqat chaqiradi; Telegram yig'ilishida
hammasi "hech narsa qilmaydi"):
`usePullToRefresh(refresh: () => Promise<unknown>, options?: { enabled?: boolean }): { refreshing: boolean; indicator: ReactNode }`,
`useKeyboard(): { open: boolean; height: number }`, `useOffline(): { offline: boolean }`,
`useBackLayer(open: boolean, close: () => void): void`,
`useResumeRefresh(keys: readonly QueryKey[], afterMs?: number): void`. Ekranlar faqat `src/platform/hooks.ts` dan
import qiladi; turlari `src/platform/types.ts` (`AppHooks`). Ilovadagi amalga oshirish `src/platform/app/appHooks.ts`
faylida, uning egasi **C1-W3**; `src/platform/telegram/appHooks.ts` o'zgarmaydi (hech narsa qilmaydi).

### 3.3. Ilovadan to'lov va ikki marta buyurtma bo'lmasligi

**Naqd va keshbek**: Mini App bilan bir xil kod, o'zgarishsiz.

**Click, Payme, Paylov.** Havola serverda quriladi **[T]** (`PaymentProviderSwitch.php:76-118`). Mini App uni
`tg.openLink` bilan ochadi (`Cart.tsx:707-719`) va "to'lov kutilmoqda" holatini buyurtmalar ro'yxatidan o'qiydi
(`lib/orderPayment.ts:23-58`, `components/catalog/OrderPlaced.tsx`). Ilovada:

1. Havola Capacitor Browser bilan ochiladi (Custom Tab). Provayder ilovasini to'g'ridan-to'g'ri ochish 1-versiyada yo'q.
2. Qaytish manzili **buyurtmaning kanaliga** qarab: `mobile` buyurtmada `https://links.rizqim.uz/p/<order_uuid>`,
   boshqasida bugungidek Mini App manzili (`PaymentProviderSwitch.php:134-139` — bugun hammaga bitta). Sahifa
   ilovani `intent:` havolasi bilan ochadi (ichida `rizqim://pay/<uuid>`, bizning paket nomi bilan) va "Ilovaga qaytish" tugmasini ko'rsatadi (Custom Tab ichidan tasdiqlangan https
   havola ilovani o'zi ochmasligi mumkin **[TEL]**). `rizqim://pay/…` da sir yo'q: faqat "serverdan qayta o'qi" signali.
3. **Qaytish yo'qolishi odatiy hol deb olinadi**: ilova oldinga chiqqanda (`appStateChange`), Custom Tab yopilganda
   (`browserFinished`) va `rizqim://pay` kelganda buyurtmalar qayta o'qiladi; mavjud so'rov (10 s, `lib/polling.ts:13`)
   va "qayta to'lash" tugmasi o'zgarishsiz ishlaydi; to'lov tasdig'i push va Telegram bilan ham keladi.
4. Pul haqiqati faqat provayder webhook'i.
5. O'z savdo hisobi bilan to'lov oladigan do'konlar (`PaymentLinkService.php:171-175`): qaytish manzili ruxsat ro'yxati
   bilan cheklansa, `links.rizqim.uz` ularning kabinetiga ham qo'shiladi (17-bo'lim). Qo'shilmasa qaytish ishlamaydi,
   3-band baribir ishlaydi.

**Ikki marta buyurtma.** Mini App kalitni tana barmoq izi bilan savat omborida saqlaydi va har `POST /orders` ga
qo'shadi (`lib/idempotency.ts:1-62`, `Cart.tsx:694-697`); `expected_total` ham yuboriladi (`Cart.tsx:690`). Ilova shu
kodni oladi. Serverda bitta teshik bor **[T]**:

- Kalit qatorida buyurtmaga ishora yo'q (`2026_10_22_100800_create_idempotency_keys_table.php`). So'rov commit'dan
  keyin, javob saqlanishidan oldin o'lsa (`IdempotencyService.php:192-209`), kalit 24 soat "bajarilmoqda" bo'lib qoladi
  va takror so'rov 409 oladi. Mijoz savatni yangi kalit bilan qayta yig'adi va naqd buyurtma ikki marta boradi. **Bu
  Mini App'da bugun ham bor.**
- **Tuzatish**: `idempotency_keys.resource_id`; `markApplied` buyurtma tranzaksiyasi ichida buyurtma id'sini yozadi;
  `GET /checkout/attempts/{key}` shu kalit bilan joylangan buyurtmani qaytaradi. Mijoz kodi (ikkala mezbonda): 409
  "bajarilmoqda" yoki ilova qayta ochilganda avval `attempts/{key}` ni so'raydi; `placed` → buyurtma ekrani; 404 →
  "Buyurtma yuborilmadi", savat joyida; `in_progress` → kutadi, yangi kalit bilan yubormaydi. 404 `not_found` va'da: u
  kalit shundan keyin o'lik (kech kelgan so'rov 409 `attempt_abandoned` oladi), keyingi bosish doim yangi kalit bilan ketadi.
  Va'da berib bo'lmaydigan hollar (buyurtma bor, lekin bu odamda topilmaydi; kuniga 50 tadan ortiq o'lik kalit; avvalgi
  relizning noaniq qatori) 404 olmaydi: API.md, 5-bo'lim.
- `mobile` kanalida kalit (UUID) va `expected_total` **majburiy** (mijoz kodi ularni allaqachon yuboradi; bu faqat
  himoya). Mini App so'rovi o'zgarmaydi.
- Ochiq urinish ilovada WebView `localStorage` da emas, native saqlashda turadi (3.2, token bilan birga).

**Saqlangan karta**: 1-versiyada yo'q (Mini App'da ham yo'q). Google Play to'lov tizimi kerak emas va ishlatib
bo'lmaydi: ovqat yetkazish jismoniy xizmat **[T]** (support.google.com/googleplay/android-developer/answer/9858738).

### 3.4. Xarita, joylashuv, manzillar

Egasi xarita savoliga javob bermadi, shuning uchun **Mini App bugun qilayotgan narsa qoladi va savol ochiq**: Leaflet +
rastr plitka (`VITE_MAP_TILE_URL`, standart ochiq OSM serveri), geokodlash server orqali Nominatim
(`config/services.php:103-120`). Bu ikkalasi ham production uchun yaramaydi degan ogohlantirish kuchda (ochiq OSM
plitkalari kafolatsiz va bloklanishi mumkin: operations.osmfoundation.org/policies/tiles; ochiq Nominatim butun
platformaga sekundiga 1 so'rov beradi) — bu ilovaning emas, Mini App'ning ham ochiq masalasi (16-bo'lim, Q-ochiq).

Joylashuv: mavjud zaxira (`navigator.geolocation`, `features/address/geolocation.ts`) + qobiqda `ACCESS_COARSE_LOCATION`
va `ACCESS_FINE_LOCATION` ruxsati, faqat tugma bosilganda. WebView ruxsat so'rovini qobiq qanday ko'rsatishi **[TEL]**;
ishlamasa Capacitor Geolocation plagini.

Manzillar: Mini App'dagidek **qurilmada** (`store/useAddressStore.ts`). Oqibati ochiq aytiladi: Telegram'da saqlangan
manzillar ilovada ko'rinmaydi (ular Telegram WebView'ining saqlashida); ilovada birinchi buyurtmada manzil qayta
kiritiladi. Serverda saqlash — keyin, alohida qaror va yurist javobi bilan.

### 3.5. Push va buyurtmani kuzatish

- Kuzatish Mini App'dagi kod bilan: ro'yxat so'rovi 10 s (soket ulangan bo'lsa 60 s), jonli kanal `user.N`, ko'rinmas
  paytda so'rov yo'q (`lib/polling.ts`, `hooks/useRealtimeOrders.ts`). Yangi server yo'li kerak emas. Kuryer xaritada
  — K3-W Mini App'ga qo'shganda ilovaga o'zi keladi.
- Push **qo'shiladi**: server allaqachon `order_updates` ni mijozning shaxsiy qurilmalariga yuboradi (PUSH.md,
  `NotificationType.php:94`); ilova qurilmani `device.type = customer_mobile` va push tokeni bilan ro'yxatdan o'tkazadi.
  Telegram xabari ham ketaveradi (bugungi qoida, `NotificationRouter.php:42-60`).
- Ruxsat (Android 13+) birinchi buyurtmadan keyin so'raladi. Push bosilganda buyurtmalar ekrani ochiladi. Kanal `orders`
  qobiqda yaratiladi (PUSH.md 3-bo'lim).
- Push matni bugun faqat o'zbekcha (PUSH.md 7); uch til uchun `devices.locale` va qurilma tili bo'yicha matn —
  uch ilova uchun umumiy `PushContent` qadami (19-bo'lim). U kechiksa ilova o'zbekcha push bilan chiqadi.
- Yuk: ilova Mini App bilan bir xil so'rov naqshini beradi; ommaviy chiqishdan oldin Reverb yoqiq bo'lishi kerak
  (soketsiz 2 000 ochiq ilova ≈ 200 so'rov/s **[F]**). Qayta ulanish tarqalishi mavjud Mini App kodida qanday bo'lsa
  shunday; o'lchov C2-T da.
- Arzon telefonlarda yopilgan ilovaga push kechikishi yoki kelmasligi mumkin **[TEL]**; Telegram zaxira.

### 3.6. Havolalar (`links.rizqim.uz`)

Bugun hamma havola `t.me` ga boradi **[T]** (`CampaignLinks.php:78,85`); chop etilgan QR kodlar o'zgarmaydi.

| Havola | Ilova o'rnatilgan | O'rnatilmagan (sahifa) | Versiya |
|---|---|---|---|
| `/p/<buyurtma uuid>` | to'lovdan qaytish → `rizqim://pay/<uuid>` | "To'lov tekshirilmoqda", Mini App'ga qaytish | 1 |
| `/k/#<kod>` (31.12.2026, H3a) | bot kodidan ilovaga qaytish → `rizqim://kod#<kod>`; kod faqat `#` dan keyin | "Kodni ilovaga yozing", bitta tugma | 1 |
| `/s/<do'kon uuid>`, `/o/<buyurtma uuid>` | — | — | **qisqartirildi** (keyin) |
| `/c/…`, `/r/…` | kampaniya, do'st taklifi | Telegram | keyin |

Texnik: Android App Links (`/.well-known/assetlinks.json`, barmoq izlari egasidan), qobiqda intent filtri, Capacitor App
`appUrlOpen` hodisasi → mavjud yo'naltirgich **[T]** (capacitorjs.com/docs/guides/deep-links). Sahifalar statik
(`infra/links/`). `/p` sahifasi ilovani `intent:` havolasi bilan ochadi (bizning paket nomi ko'rsatilgan): `rizqim://` sxemasini boshqa
ilova ham e'lon qila oladi, `intent:` esa faqat bizning ilovaga boradi. 1-versiyada ikkita havola: to'lovdan va bot kodidan qaytish.

### 3.7. Google Play va App Store

Rasmiy sahifalardan **[T]** (27.12.2026):

| Talab | Manba | Bizda |
|---|---|---|
| Webview: egasining ruxsatisiz saytni ko'rsatish taqiqlangan | answer/9899034 | O'z kodimiz, APK ichida; uzoq sayt ko'rsatilmaydi |
| Eng kam funksiya: statik, funksiyasiz ilova taqiqlangan | answer/9898783 | To'liq buyurtma oqimi, tizim kirishi, push, havolalar, "orqaga" tugmasi, internetsiz ekran |
| O'zini Play'dan tashqarida yangilamaslik; WebView'dagi JavaScript istisno | answer/9888379 | Veb-kod APK ichida; jonli yangilash yo'q |
| Hisobni o'chirish: ilova ichida va veb-havola | answer/13327111 | 3.1; C0-S3, C1-W5 |
| Ma'lumot xavfsizligi shakli, maxfiylik siyosati | answer/10787469 | pastda |
| Yangi ilova Android 16 (API 36) ni nishonga oladi | answer/11926878 | `targetSdk 36`, `minSdk 26`; Capacitor 9 standarti shu ekanligi **[F]**, C1-E da tekshiriladi |
| Shaxsiy hisob: yopiq sinov, 12 kishi × 14 kun | answer/14151465 | tashkilot hisobi uchun yozilmagan **[F]** |
| Jismoniy xizmatga Play to'lov tizimi ishlatilmaydi | answer/9858738 | 3.3 |
| App Store 4.2: "qayta o'ralgan sayt"dan yuqori | developer.apple.com/app-store/review/guidelines | iPhone bosqichi xavfi; 2.5.2 bo'yicha kod ilova ichida |

Ma'lumot xavfsizligi (qoralama; yakuniy javob C2-R da, siyosat bilan birga **[Y]**): ism va telefon (hisob, buyurtma);
manzil va aniq joylashuv (yetkazish; qurilma joylashuvi faqat tugma bilan); xarid tarixi; foydalanuvchi matni (sharh,
shikoyat); qurilma identifikatori (FCM tokeni); nosozlik ma'lumoti (`VITE_SENTRY_DSN` yoqilsa Sentry — ilova yig'ilishida
standart **o'chiq**, yoqilsa shaklga va yuristga qo'shiladi); karta ma'lumoti **yig'ilmaydi** (provayder sahifasida);
foydalanish statistikasi yo'q (analitika o'chiq). Uzatishda shifrlash: ha. O'chirish yo'li: ha.

Ruxsatlar: `INTERNET`, `POST_NOTIFICATIONS`, joylashuv (faqat ishlatilayotganda). So'ralmaydi: fon joylashuvi, fon
xizmati, to'liq ekranli bildirishnoma, SMS, kontaktlar, kamera, fayllar. Toifa: "Food & Drink". Yosh reytingi: IARC
so'rovnomasi; maqsadli yosh 18+ taklif qilinadi; voyaga yetmaganlar roziligi **[Y]**.

**Mini App foydalanuvchisi ilovadan nima oladi** (rostini aytganda, bir xil narsa): Telegram ovozi o'chirilgan bo'lsa ham
holat pushi; Telegram'siz ochilish; bosh ekranda belgi. Shuning uchun ilova birinchi navbatda Telegram ishlatmaydigan
yangi mijozlar uchun.

### 3.8. Kuryer va hamkor ilovalari bilan umumiy narsa

Mijoz ilovasi Flutter emas, shuning uchun Dart kodi umumiy emas:

| Narsa | Holat |
|---|---|
| `packages/dart/rizqim_mobile` (U qadami) | Mijoz ilovasi **ishlatmaydi**; kuryer va hamkor uchun qoladi |
| P qadami (`pubspec`, qulf fayli) | 9-bosqich **hech narsa qo'shmaydi**: yangi Dart a'zosi ham, tashqi paket ham yo'q. P faqat hamkor ilovasi a'zolari va uning CI ishi |
| `PushContent` va `devices.locale` | Umumiy server qadami; mijoz faqat uch tildagi matnni kutadi (3.5) |
| Telefon bilan kirish yo'llari, qurilmalar, refresh token | Umumiy **server**: `/auth/phone/*`, `/auth/refresh`, `/devices` |
| Yo'l fayli | `routes/api_customer.php`, bitta `require` |
| Yangilanish signali | `GET /app/config` → `release.state` (mijoz), 426 va `min_build` (kuryer, hamkor) |
| Mijoz TypeScript paketlari | `@rizqim/api-client`, `@rizqim/ui` (mavjud, Mini App bilan birga) |
| CI | Yangi ish `customer-app` (Node + Gradle): Mini App yig'ilishi `--mode app`, Capacitor sinxronlash, reliz APK, hajm. Flutter ishlariga tegmaydi |

### 3.9. Ekranma-ekran: mobil ilovaga moslash

Mijoz ko'radigan yo'llar **[T]** (`App.tsx:249-274`): `/`, `/stores`, `/stores/ranking`, `/category/:id`, `/store/:id`,
`/cart`, `/success`, `/orders`, `/notifications`, `/profile`, `/complaints`. Pastki panel: Katalog, Savat, Buyurtmalar,
Profil (`components/navigation/navItems.ts:26-31`).

**A. Umumiy (hamma ekranga tegadi).**

| Mavzu | Telegram'da bugun | Ilovada nima yetishmaydi | Moslash | Qayerda | Test |
|---|---|---|---|---|---|
| Birinchi ochilish | Telegram darhol `initData` bilan kiritadi; birinchi ekranda rozilik qatori (`components/ConsentNotice.tsx`), raqami yo'qqa telefon oynasi (`App.tsx` `PhonePromptModal`) | Ilova kirishsiz ochiladi; production'da `OnlyTelegramBlocker` (`App.tsx:156,325-330`) | Splash → kirish ekrani (til tugmasi bilan): raqam → kod → (Telegram tasdig'i) → ism → bosh sahifa. Mehmon rejimi yo'q: katalog yo'llari `auth:sanctum` ostida (`routes/api.php:12,75-77`), Mini App'da ham mehmon yo'q; kirishsiz ko'rish — keyin (15-bo'lim). Kirish ekrani bo'sh emas: brend, bir jumla va'da, uch tildagi tugma. Rozilik qatori kirish ekranida (Mini App matni). Telefon oynasi ilovada chiqmaydi (raqam allaqachon isbotlangan) | I | Playwright (ilova yig'ilishi): sovuq ochilish → kirish → bosh sahifa; `OnlyTelegramBlocker` ilova yig'ilishida yo'q, Telegram yig'ilishida bor |
| Splash va belgi | yo'q (Telegram yuklovchisi) | Oq ekran, keyin sahifa | Android 12+ Splash Screen API: brend rangi + belgi; veb-kod tayyor bo'lgach yashiriladi (ko'pi bilan 2 s kutadi, keyin baribir ochadi). Adaptiv belgi (old va fon qatlami), bildirishnoma uchun bir rangli belgi | I | [TEL] sovuq ishga tushishda oq chaqnash yo'q; belgi doira, kvadrat va "squircle" niqoblarida kesilmagan |
| Pastki panel va "orqaga" | Telegram BackButton ildiz bo'lmagan sahifalarda (`hooks/useTelegramBackButton.ts:7-24`); pastki panel har doim | Android "orqaga" tugmasi va chetdan surish ishlamaydi yoki ilovani yopadi | `@capacitor/app` `backButton`: (1) ochiq oyna, taom varag'i, xarita, dialog bo'lsa — uni yopadi; (2) ildiz bo'lmagan sahifada — orqaga (`navigate(-1)`, tarix bo'sh bo'lsa `/`); (3) ildiz yorlig'ida — avval Katalog yorlig'iga, Katalog'da — ilovani fonga oladi (yopmaydi). Sahifa sarlavhasida ko'rinadigan "orqaga" o'qi (`components/ui/PageHeader.tsx` allaqachon bor) | I | Birlik testi: holatlar jadvali (oyna ochiq / chuqur sahifa / yorliq / Katalog); [TEL] imo-ishora bilan |
| Holatni saqlash | Yorliq almashganda sahifa qayta quriladi, aylantirish joyi yo'qoladi (aylantirishni tiklash kodi yo'q **[T]**) | Ilovada bu "sayt" belgisi: orqaga qaytganda ro'yxat boshiga sakraydi | Aylantirish joyini yo'l bo'yicha eslab qolish va orqaga qaytganda tiklash (ro'yxat ma'lumoti React Query keshida turadi: `staleTime` 30–300 s, `lib/queryClient.ts:8-9`); yorliqlar orasida ham. Savat va shakl maydonlari allaqachon saqlanadi (`store/cartStore.ts`) | I+T | Playwright: do'konlar ro'yxatida pastga → do'kon → orqaga: o'sha joy; ikkala yig'ilishda |
| Xavfsiz maydonlar, kesik | Telegram qiymatlari + `env()` zaxirasi (`index.css:36-43`, `twa.ts:118-160`) | Qobiq chetdan-chetga chizmasa, holat paneli ostida bo'sh tasma; chizsa — kontent kesik ostiga kiradi | Qobiqda chetdan-chetga (Android 15+ da majburiy **[F]**), `viewport-fit=cover` allaqachon bor (`index.html:6`); mavjud `--rz-inset-*` o'zgaruvchilari `env()` dan to'ladi. WebView `env(safe-area-inset-*)` ni to'g'ri berishi **[TEL]**; bermasa qobiq qiymatlarni CSS o'zgaruvchisiga yozadi | I | e2e `safe-area` (mavjud, Telegram) o'zgarishsiz; ilova uchun yangi stsenariy; [TEL] kesikli telefon, landshaft |
| Holat va navigatsiya paneli rangi | Telegram sarlavhasi sahifa rangiga bo'yaladi (`twa.ts:98-116`) | Tizim panellari qora yoki oq qoladi, belgilari ko'rinmay qolishi mumkin | Shaffof panellar; belgilar rangi mavzuga qarab (yorug'da qora, qorong'ida oq); mavzu o'zgarsa darhol. Mavzu tizimdan (`prefers-color-scheme`, mavjud CSS) | I | [TEL] yorug' va qorong'i, 3 tugmali va imo-ishorali navigatsiya |
| Klaviatura | Telegram WebView hajmini o'zi o'zgartiradi | Klaviatura maydonni yoki pastki tugmani yopadi; pastki panel klaviatura ustiga chiqib qoladi | `adjustResize` (chetdan-chetga majburiy rejimda hajmni o'zgartirmasligi mumkin **[F]**: unda `@capacitor/keyboard` yoki tizim panellari plaginining CSS chekinishlari — C1-E hal qiladi); klaviatura ochiq paytda pastki panel va savat tasmasi yashiriladi; fokuslangan maydon ko'rinadigan joyga aylanadi (`scroll-padding` allaqachon bor, `index.css:66-71`); telefon va kod maydonlarida `inputmode="numeric"`, SMS kodida `autocomplete="one-time-code"`; "Tayyor" tugmasi keyingi maydonga o'tadi | I+T (maydon atributlari), I (panelni yashirish) | Playwright: kichik ko'rinish balandligida maydon va "Buyurtma berish" ko'rinadi; [TEL] Gboard va Samsung klaviaturasi |
| Bosish o'lchami | Tugmalar 44 px (`size-11`, `min-h-11`, `min-h-14` **[T]**: `QuantityStepper.tsx:24`, `BottomNav.tsx:30`) | Android tavsiyasi 48 dp; 44 px qabul qilinadigan chegara | O'zgarmaydi; 44 px dan kichik interaktiv element topilsa tuzatiladi (tekshiruv: pastda) | I+T | Playwright: mijoz sahifalaridagi har bosiladigan elementning chegara qutisi ≥ 44×44 |
| Matn masshtabi | O'lchamlar pikselda (`packages/ts/ui/src/styles.css:205-212`); Telegram matnni kattalashtirmaydi | Tizimdagi "katta shrift" WebView'da qanday qo'llanishi noma'lum **[TEL]**: yo e'tiborsiz qoladi (qulaylik kamchiligi), yo tartibni buzadi | Tajribada o'lchanadi (C1-E). Maqsad: tizim shrifti 130% gacha tartib buzilmasdan kattalashadi, undan yuqorisi 130% da to'xtaydi (qobiqda WebView `textZoom` sozlamasi; alohida plagin yo'q) | I | [TEL] 100%, 115%, 130%: savat, taom varag'i, pastki panel toshmaydi; Playwright: `html` shrift masshtabi 1.3 da gorizontal aylantirish yo'q |
| Pastga tortib yangilash | Yo'q; Telegram'da vertikal surish o'chirilgan (`twa.ts:163-170`) | Ilovada odamlar kutadi; ro'yxat eskirgan bo'lsa yangilash yo'li yo'q | Bosh sahifa, do'konlar, buyurtmalar, bildirishnomalarda: tortganda shu sahifaning so'rovlari qayta o'qiladi, indikator bilan. WebView'ning o'z "overscroll" chaqnashi o'chiriladi (`overscroll-behavior`). Telegram'da qo'shilmaydi (Telegram surishi bilan to'qnashadi) | I | Playwright (ilova yig'ilishi): tortish → tarmoq so'rovi ketadi; Telegram yig'ilishida ishlov beruvchi yo'q |
| Silliqlik | Pastki panelda `backdrop-blur` (`BottomNav.tsx:17`), banner 700 ms animatsiya (`HeroPromoSlider.tsx:78`), o'tish animatsiyasi yo'q | Arzon telefonda xiralashtirish va uzun ro'yxat kadr tushiradi **[TEL]** | Ilovada xiralashtirish o'rniga to'liq fon; uzun ro'yxatlarda `content-visibility: auto`; bosilganda darhol ko'rinadigan javob (mavjud `active:scale`). Virtual ro'yxat faqat o'lchov ko'rsatsa | I (xiralashtirish), I+T (`content-visibility`) | 3.10 chegaralari; [TEL] |
| Rasmlar sekin internetda | `loading="lazy"`, yuklanmasa belgi (`components/ui/ProductImage.tsx:14-23`); o'lcham oldindan ajratilgan (klass bilan) | Yuklanayotganda bo'sh kulrang quti; katta asl rasm kelsa sekin | `decoding="async"`; yuklanguncha yengil "skelet" fon; rasm o'lchami serverdan kichik variant kelsa undan foydalanish — server rasm variantlarini beradimi, C1-W4 da tekshiriladi **[F]** (bermasa o'zgarmaydi, 15-bo'lim) | I+T | Playwright: sekin tarmoqda (throttle) ro'yxat sakramaydi (tartib siljishi 0), belgi ko'rinadi |
| Aloqa yo'q | Butun ekranni yopadigan `OfflineScreen` va `window.location.reload()` (`App.tsx:288-321`) | Qisqa uzilishda butun ilova yopiladi, savat ko'rinmaydi | Ilovada: yuqorida ingichka "Aloqa yo'q" tasmasi, keshdagi sahifa ko'rinib turadi, yozuvchi tugmalar o'chiq; aloqa qaytganda so'rovlar o'zi qayta ketadi. To'liq ekran faqat ochilishda hech narsa keshda bo'lmasa. Telegram'da bugungidek | I | Playwright (ilova): `offline` → tasma, savat ko'rinadi, "Buyurtma berish" o'chiq; `online` → tasma yo'qoladi |
| Bir necha soatdan keyin qaytish | `refetchOnWindowFocus: false` (`lib/queryClient.ts:8`); Telegram odatda sahifani qayta ochadi | Ilova xotirada qoladi: eski menyu, eski buyurtma holati, eskirgan token | `appStateChange` (faol): token kerak bo'lsa yangilanadi; buyurtmalar va bildirishnomalar darhol; 5 daqiqadan ko'p fonda turgan bo'lsa menyu va mavjudlik ham; `app/config` tekshiriladi; yo'l va aylantirish joyi **saqlanadi**. Tizim WebView jarayonini o'ldirgan bo'lsa: oxirgi yo'l va savat tiklanadi | I | Birlik testi (soxta soat): 6 daqiqa fondan keyin qaysi so'rovlar bekor qilinadi; [TEL] ertasi kuni ochish |
| Tashqi havolalar | `tg.openLink` (`lib/openMap.ts:5-6`, `components/LegalLink.tsx`) | WebView ichida ochilsa ilova "sayt"ga aylanadi va orqaga qaytib bo'lmaydi | Hujjatlar, xarita yo'nalishi, chek (`ofd.soliq.uz`): tashqi brauzer yoki Custom Tab; `tel:` tizim terish oynasi. WebView hech qachon begona sahifaga o'tmaydi (`allowNavigation` bo'sh) | I | Birlik testi: adapter chaqiruvi; [TEL] |
| Ruxsatlar | Telegram o'zi so'raydi (joylashuv) | Ilova birinchi ochilishda hech narsa so'ramasligi kerak | **Joylashuv**: faqat "Mening joylashuvim" bosilganda; oldin bir qator sabab ("Manzilni tezroq topish uchun"); rad etilsa — xaritada qo'lda nuqta va qidiruv ishlayveradi, "doim rad" bo'lsa sozlamaga havola. **Bildirishnoma**: birinchi buyurtmadan keyin, sabab bilan ("Buyurtma holati haqida xabar beramiz"); rad etilsa — ilova ichida holat, profil ichida "Yoqish" qatori. Boshqa ruxsat yo'q | I | Birlik testi: ruxsat so'rovi faqat shu ikki nuqtada chaqiriladi; [TEL] rad etish yo'llari |
| Til | Telegram tili (`languageStore.ts:974`), profilda almashtirish | Birinchi ochilishda tizim tili ru yoki en bo'lishi mumkin | Tizim tili (uz, ru, en; boshqasi → uz), kirish ekranida til tugmasi; tanlov saqlanadi | I | Birlik testi |
| Qulaylik (TalkBack) | `aria-label` lar bor (masalan `BottomNav.tsx:16` — o'zbekcha qotirilgan matn) | Ekran o'quvchi bilan yorliqlar boshqa tilda o'qiladi; `user-select: none` (`index.css:72-76`) zararsiz | Qotirilgan `aria-label` lar tarjima kalitlariga; rasmli tugmalarda yorliq; fokus tartibi oynalarda; kontrast mavjud tokenlardan | I+T | Playwright + axe (mijoz sahifalari, jiddiy xato 0); [TEL] TalkBack bilan buyurtma berish |
| Bildirishnomadan ochish | yo'q (Telegram xabari botda) | Push bosilganda kerakli ekran ochilishi kerak, ilova yopiq bo'lsa ham | `data.order_uuid` → `/orders` (o'sha buyurtma ochiq holda); kirilmagan bo'lsa avval kirish, keyin o'sha joy; noma'lum tur → hech narsa ochilmaydi (PUSH.md 5) | I | Birlik testi: yuk → yo'l; [TEL] yopiq, fondagi, ochiq ilova |

**B. Ekranlar.**

| Ekran (fayl) | Telegram'da bugun | Ilovada nima noto'g'ri yoki yetishmaydi | Moslash | Qayerda | Test |
|---|---|---|---|---|---|
| Kirish (yangi: `src/features/signin/**`) | yo'q | — | Raqam (`+998` niqobi, raqamli klaviatura) → kod (6 xona, `one-time-code`, 60 s dan keyin qayta yuborish; kod kelmasa 60 s dan keyin "Kod kelmadimi?" va yordam havolasi — jim chegaralar uchun) → Telegram tasdig'ini kutish (son, **darhol** "Telegram'ga kira olmayman") → **"Bu raqamda <oy yil> da ochilgan hisob bor: Bu mening hisobim / Meniki emas"** (boshqa hech narsa ko'rsatilmaydi) → hisob tanlash (faqat ochilgan oy va yil) → ism. `customer_app_off` va `platform_account` uchun alohida tushunarli ekran. Har xato matni serverning `reason` kodidan. `PhoneVerificationModal.tsx` ning maydonlari va matnlari qayta ishlatiladi | I | Playwright (ilova): 200; 202 `approval_required` → tasdiq; 202 `existing_account` → "oldin ochilgan hisob" ekrani, DOM da faqat oy va yil; 410; 409 tanlov; 429; `customer_app_off`; `platform_account` |
| Bosh sahifa (`pages/Home.tsx`, `components/HeroPromoSlider.tsx`) | Bannerlar, kategoriyalar, yaqin do'konlar, taom kartalari; qo'ng'iroqcha | Tortib yangilash yo'q; qaytganda boshiga sakraydi; banner animatsiyasi og'ir | A dagi: yangilash, aylantirishni tiklash, yengil animatsiya; birinchi kadrda skelet (bo'sh joy emas) | I / I+T | mavjud `marketplace` e2e ikkala yig'ilishda |
| Do'konlar, kategoriya, tartib izohi (`pages/Stores.tsx`, `CategoryDetail.tsx`, `StoreRanking.tsx`) | Sahifalab yuklanadigan ro'yxat, filtr chiplari | Uzun ro'yxatda kadr tushishi **[TEL]**; chiplar gorizontal aylanadi — chetdan "orqaga" imo-ishorasi bilan to'qnashishi mumkin | `content-visibility`; chiplar qatoriga chetdan 16 px bo'sh joy (imo-ishora zonasi) | I+T | `marketplace` e2e; [TEL] imo-ishora |
| Do'kon va menyu (`pages/StoreDetail.tsx`), taom varag'i (`components/ProductSheet.tsx`) | Menyu bo'limlari, chiplar, varaq pastdan chiqadi | "Orqaga" tugmasi varaqni emas, sahifani yopadi; varaq pastga surib yopilmaydi; ulashish yo'q (Mini App'da ham) | "Orqaga" avval varaqni yopadi (A); varaqni pastga surib yopish — **faqat ilovada** (Telegram'ning Bot API 7.7 dan eski mijozlarida vertikal surishni o'chirib bo'lmaydi, `twa.ts:167`: surish Mini App'ni yopib yuborardi); klaviatura (izoh maydoni) varaq ichida | I | `menu`, `combo-pickup` e2e ikkala yig'ilishda; birlik testi |
| Savat va checkout (`pages/Cart.tsx`, `features/address/**`, `components/catalog/PickupTimePicker.tsx`) | MainButton yoki zaxira tugma (`MainButtonHost`), manzil maydoni, promo, to'lov usuli | Klaviatura promo va izoh maydonini yopadi; pastki tugma klaviatura ustida qolishi kerak; ikki marta bosish (himoya bor: `Cart.tsx:171-174,694-695`) | Klaviatura qoidalari (A); "Buyurtma berish" bosilgach tugma yuklanish holatida va ekran qulflangan; ilova o'ldirilsa urinish tiklanadi (3.3) | I+T (urinishni tiklash), I (klaviatura) | `customer-order`, `cartFlow` e2e ikkala yig'ilishda; yangi: commit'dan keyin uzilish → bitta buyurtma |
| Manzil va xarita (`features/address/AddressLocationField.tsx`, `components/map/MapPicker.tsx`) | Leaflet to'liq ekranli tanlagich, qidiruv, "Mening joylashuvim" | Xaritani surish chetdan "orqaga" imo-ishorasi va sahifa aylanishi bilan to'qnashishi mumkin **[TEL]**; ikki barmoqli masshtab; joylashuv ruxsati | Tanlagich ochiq paytda sahifa aylanmaydi (`touch-action`), "orqaga" tanlagichni yopadi; ruxsat A dagi tartibda; plitka va geokoder o'zgarmaydi (3.4). **K3-W shu papkaga tegadi: undan keyin** | I | `address-map` e2e ikkala yig'ilishda; [TEL] surish, masshtab, imo-ishora |
| Do'kon yo'q manzil (`features/address/OutOfAreaState.tsx`) | Olib ketish taklifi, "xabar bering" | Xabar faqat Telegram orqali keladi (`AreaDemandNotifier.php:39-40,163`) — Telegram'siz mijozga yetmaydi | 1-versiyada tugma ostida halol izoh ("Xabar Telegram orqali keladi") yoki Telegram'siz hisobda tugma yashiriladi | I | `out-of-area-pickup` e2e; birlik testi |
| Buyurtma joylandi (`pages/Success.tsx`, `components/catalog/OrderPlaced.tsx`) | Tasdiq, onlayn to'lovda "to'lash" | To'lov sahifasi tashqarida ochiladi va qaytish yo'q | 3.3: Custom Tab, qaytishda qayta o'qish; shu ekranda bildirishnoma ruxsati so'raladi (birinchi buyurtmada); "orqaga" savatga emas, buyurtmalarga | I | Playwright (ilova, soxta ko'prik): `browserFinished` → so'rov; ruxsat faqat shu yerda |
| Buyurtmalar (`pages/Orders.tsx`, `components/OrderReceipts.tsx`, `components/CancelDialogs.tsx`) | Faol va tarix, bekor qilish, qayta to'lash, baho, chek havolasi; so'rov 10 s | Tortib yangilash; push bosilganda aniq buyurtma; qaytganda eski holat | A dagi: yangilash, qaytganda darhol o'qish, push yo'naltirish. **K1-W va K3-W shu faylga tegadi: ulardan keyin** | I | `customer-history`, `customer-cancel`, `customer-receipts`, `slow-orders` e2e ikkala yig'ilishda |
| Bildirishnomalar (`pages/Notifications.tsx`) | Ro'yxat, 15 s so'rov | Tortib yangilash; profil ichida push sozlamasi yo'q | Yangilash; tizim ruxsati holati va "Yoqish" qatori (`GET/PUT /me/notification-preferences` mavjud) | I | birlik testi |
| Profil (`pages/CustomerProfile.tsx`) | Ism, raqam, keshbek, do'st taklifi (Telegram'da ulashish, `:544-545`), hujjatlar, til | Chiqish tugmasi yo'q (Telegram'da kerak emas); ulashish Telegram oynasi; hisobni o'chirish yo'q; ilova versiyasi yo'q | "Chiqish" (ilovada), do'st taklifi `t.me/share` havolasi bilan tashqarida, "Raqamni o'zgartirish" (ilovada: eski raqam kodi yoki bot tasdig'i, 3.1), "Raqamingizni tasdiqlang" (isbot 150 kundan eski, H5), **"Hisobni o'chirish"** (ikkala yig'ilishda) va kutish holati ekrani, versiya qatori, "Telefon orqali kirishni yoqish" (faqat Telegram yig'ilishida, H4a) | I / I+T | `CustomerProfile.test.tsx`; Playwright: o'chirish oqimi ikkala yig'ilishda |
| Shikoyatlar (`pages/Complaints.tsx`) | Ro'yxat, yaratish, javob | Matn maydoni klaviatura ostida | Klaviatura qoidalari (A) | I | `Complaints.reply.test.tsx`; [TEL] |
| Xato va yuklanish ekranlari (`components/Feedback.tsx`) | "Ilovani yopib qayta oching" (`tg.close`, `Feedback.tsx:22`) | Ilovada "Telegram'dan qayta oching" matni noto'g'ri | Ilovada: "Qayta urinish" va "Qayta kirish"; yangilanish darvozasi ekrani (`outdated`) | I | `Feedback.test.tsx` (Telegram) o'zgarishsiz; yangi test ilova uchun |

**C. Ikkinchi tekshiruv qo'shgan ekran va holatlar.**

| Narsa | Moslash | Qayerda | Test |
|---|---|---|---|
| Sotuvchi ma'lumoti (`components/SellerInfo.tsx`), qidiruv (`components/catalog/SearchField.tsx`), do'kon bahosi, savatni almashtirish oynasi (`ReplaceCartDialog.tsx`) | Qidiruv: klaviatura qoidalari, "Qidirish" tugmasi klaviaturani yopadi; oynalar: "orqaga" yopadi; qolgani o'zgarmaydi | I | C1-W4, C1-W5 stsenariylarida |
| Google xizmatlari yo'q telefon (push ishlamaydi) | Push ro'yxatdan o'tmasa jim: ruxsat so'ralmaydi, profildagi "Yoqish" qatori "Bu telefonda bildirishnoma ishlamaydi" | I | birlik testi (soxta ko'prik xato qaytaradi) |
| Chiqib ketilgan yoki boshqa hisobga kelgan push | Bosilganda kirish ekrani; kirgandan keyin boshqa hisob bo'lsa bosh sahifa (buyurtma ochilmaydi) | I | birlik testi |
| H4 xabari ilova ichida | Fondan qaytganda `GET /me/sign-in-notice`; xabar bo'lsa oyna: "Hisobingizga yangi qurilmadan kirildi (<nomi>, <vaqt>). **Bu men** / **Bu men emas**" | I | Playwright `app` |
| Ekran yo'nalishi | Faqat tik (manifestda) | I | `check-manifest` |
| Bosilganda ko'k chaqnash (`-webkit-tap-highlight-color`), matnni uzoq bosganda tanlash menyusi | Chaqnash o'chiriladi (ikkala yig'ilish), tanlash allaqachon o'chiq (`index.css:72-76`) | I+T | ko'z bilan, [TEL] |
| `@rizqim/ui` (`packages/ts/ui/**`, hamkor veb bilan umumiy) | **Tegilmaydi**. Bosish o'lchami yoki yorliq shu paketda tuzatilishi kerak bo'lsa: mijoz sahifasida o'rab olinadi; paketning o'zini faqat C1-I (integrator) o'zgartiradi, hamkor veb testlari bilan | — | — |

### 3.10. O'lchanadigan chegaralar va birinchi tajriba

**Sinov telefoni sinfi (eng arzon):** Android 8–10 (Go nashri darajasi), 2 GB xotira, 4 yadroli Cortex-A53 sinfidagi
protsessor (2019–2020 yilgi eng arzon Tecno, Infinix, Redmi A), WebView ≥ 111. Ikkinchi telefon: 3–4 GB, Android 13–15.

| Ko'rsatkich | Chegara | Qanday o'lchanadi | Bajarilmasa |
|---|---|---|---|
| Sovuq ishga tushish (belgidan bosh sahifa bosiladigan holatgacha, kirilgan holda) | ≤ 4 s arzon telefonda; ≤ 2,5 s ikkinchisida | Ekran yozuvi, 5 marta, mediana | (1) boshlang'ich to'plamni kichraytirish (tarjimalar bo'lagi 86 KB, `languageStore` — tilga bo'lish), (2) bosh sahifa ma'lumotini oxirgi javobdan darhol chizish, (3) splash'ni kontentgacha ushlab turish |
| Iliq ochilish (fondan) | ≤ 1 s | o'sha | qaytishdagi so'rovlarni ketma-ket emas, parallel |
| Bosishga javob | ≤ 100 ms ko'rinadigan javob | 240 kadr/s yozuv yoki Chrome DevTools (USB) | og'ir ishlovchilarni kechiktirish; `backdrop-blur` va soyalarni olib tashlash |
| Sahifa o'tishi (bo'lak keshda) | ≤ 300 ms | DevTools | bo'laklarni oldindan yuklash (`usePrefetchCustomerPages` bor) |
| Aylantirish (bosh sahifa, do'kon menyusi) | Mediana ≥ 50 kadr/s, 100 ms dan uzun kadr yo'q | DevTools Performance, 10 s aylantirish | `content-visibility`, rasm o'lchami, keyin virtual ro'yxat |
| Reliz APK (bitta ABI kerak emas: native kod deyarli yo'q) | ≤ 25 MB qat'iy; kutilgan ≤ 10 MB **[F]** | CI | — |
| Boshlang'ich JS (gzip) | Telegram yig'ilishinikidan katta emas | CI: ikki to'plamni solishtirish | Capacitor JS'ni dangasa yuklash |
| Xotira (5 daqiqa ko'rish + xarita ochilgan) | PSS ≤ 300 MB arzon telefonda; tizim ilovani o'ldirmaydi | `adb shell dumpsys meminfo` | xaritani yopilganda to'liq bo'shatish; rasm keshini cheklash |
| Barqarorlik | 30 daqiqalik qo'lda sinovda WebView qulashi 0 | qo'lda | sababiga qarab |

**Darvozaning qizil chizig'i** (C1-E natijasi): arzon choralardan (jadvalning oxirgi ustuni) keyin ham biror chegara **1,5 baravardan ko'p** oshsa (masalan sovuq ishga tushish > 6 s, aylantirish medianasi < 33 kadr/s, xotira > 450 MB) yoki E2, E3, E5, E6 dan biri rad etilsa — **qizil**: 2-to'lqin ekranlari boshlanmaydi, egasiga zinapoyaning 3–4-qadami bilan qaytiladi. 1–1,5 baravar orasida — sariq: 2-to'lqin boshlanadi, chora C1-W3 ga yoziladi.

**Zinapoya, agar chegaralar baribir bajarilmasa:** (1) yuqoridagi arzon choralar; (2) to'plamni sozlash (nishonni pasaytirib bo'lmaydi, 3.2);
(3) eng kam telefon talabini oshirish va buni Play ro'yxatida aytish; (4) egasiga qaytish: og'ir ekranlarni native
qilish yoki Flutter. (4) ga tajribadan keyin, ekranlarni moslashdan **oldin** qaror qilinadi — tajribaning ma'nosi shu.

**Tajribadan oldin faraz bo'lib turgan narsalar** (har biri C1-E da isbotlanadi yoki rad etiladi):

| # | Faraz | Tajribada nima qilinadi |
|---|---|---|
| E1 | Bugungi Mini App to'plami Capacitor WebView'ida `https://localhost` dan ochiladi va API bilan CORS orqali ishlaydi | Mavjud to'plam + sinov serveri; katalog ochiladi |
| E2 | Telefon bilan kirish, access va refresh tokenni Keystore saqlashda ushlash, ilovani o'ldirib qayta ochishda sessiya joyida | Bitta sinov ekrani: mavjud `/auth/phone/*` (dev SMS drayveri) |
| E3 | To'lov: Custom Tab ochiladi, `links` sahifasidan `rizqim://pay/x` ilovaga qaytaradi, `browserFinished` keladi | Statik sinov sahifasi (haqiqiy provayder kerak emas) |
| E4 | Push: token olinadi, yopiq ilovaga `notification` xabari tizimda chiqadi, bosilganda `data` bilan ochiladi | Firebase sinov loyihasi (egasidan); yo'q bo'lsa E4 "bloklangan" deb yoziladi |
| E5 | Klaviatura: `adjustResize` bilan maydon va pastki tugma ko'rinadi | Savat ekrani |
| E6 | "Orqaga" tugmasi va imo-ishorasi `backButton` hodisasini beradi; xarita va chiplar bilan to'qnashmaydi | Savat, xarita, kategoriya |
| E7 | Xavfsiz maydonlar: `env(safe-area-inset-*)` chetdan-chetga rejimda to'g'ri | Kesikli telefon |
| E8 | Tezlik: 3.10 chegaralari bugungi to'plam bilan qanchalik uzoq | O'lchov jadvali |
| E9 | Tizim shrift masshtabi WebView matniga qanday ta'sir qiladi | 100%, 130% |
| E10 | Joylashuv: `navigator.geolocation` qobiq ruxsati bilan ishlaydi | "Mening joylashuvim" |
| E11 | Eski WebView (< 111) da tushunarli sahifa chiqadi (`server.errorPath`) | Android 8–10 emulyator tasvirlari eski WebView bilan keladi |
| E12 | CSP meta Capacitor ko'prigi bilan birga ishlaydi | ilova yig'ilishidagi CSP bilan ochish |
| E13 | Boshqa kelib chiqishdan 304 (ETag) WebView keshi orqali to'g'ri ishlaydi | `GET /catalog` ikki marta |
| E14 | Reverb `https://localhost` kelib chiqishidan ulanadi | soket ulanishi |
| E15 | Token yangilash paytida ilova o'ldirilsa sessiya yo'qolmaydi (serverdagi 30 s imtiyoz, `TokenService.php:151-159`) | native plagin sinovi |
| E16 | `targetSdk 36` da bashoratli "orqaga" imo-ishorasi `backButton` hodisasini beradi | imo-ishorali navigatsiya |
| E17 | Yangilash tokeni JavaScript'ga chiqmaydi: token beradigan chaqiruvlar native plagin orqali | sinov sahifasi + WebView tekshiruvchisi |
| E18 | Bugungi Mini App foydalanuvchilarining WebView versiyalari: 111 dan eski ulush | server kirish jurnali (`User-Agent`), telefonsiz |

Tajriba natijasi `docs/CUSTOMER_APP_SPIKE.md` da jadval bo'lib yoziladi (har faraz: tasdiqlandi / rad etildi / bloklangan,
o'lchov bilan). Telefon kerak: agent APK va ro'yxatni tayyorlaydi, **o'lchovni telefoni bor odam bajaradi** (17-bo'lim);
telefonsiz qilinadiganlar: E1–E3, E5–E7, E11–E17 ning mantiqiy qismi emulyatorda (kam xotirali emulyator ham), yig'ilgan to'plamda DevTools protsessor sekinlashtirishi (4×, 6×) bilan dastlabki tezlik, to'plam hajmi, E18. **Kirish**: tajriba qobig'i haqiqiy serverga muhtoj bo'lmasligi uchun `spike/` ichida kichik soxta server (C0-F fiksturalari shaklida javob beradi) yoki ishlab chiquvchi muhitidagi soxta kirish ishlatiladi.

## 4. Standartlar (egasi qarorisiz)

| Mavzu | Standart |
|---|---|
| Yoqish | Platforma sozlamasi `customer_app.enabled` (`.env`, standart **o'chiq**). O'chiq: `device.type = customer_mobile` bilan kirish 403 `customer_app_off`, yangi yo'llar 403; Mini App, hamkor va kuryer kirishi o'zgarmaydi. Do'konlar alohida rozilik bermaydi: buyurtma oddiy `Order`, kanal yorlig'i "Mobil ilova" |
| Bitta manba | Ilova = `customer/miniapp` ning ikkinchi yig'ilishi. Ilovaga xos ekranlar faqat: kirish, o'chirish kutilayotgan hisob, yangilanish, ruxsat tushuntirishlari. Yangi imkoniyat avval Mini App'ga qo'shiladi va keyingi ilova relizida keladi |
| Telegram yig'ilishi | Xatti-harakati o'zgarmaydi. "I+T" deb belgilangan yaxshilanishlardan (3.9) boshqa hech narsa Telegram to'plamiga ta'sir qilmaydi; mavjud testlar o'zgarishsiz yashil qoladi |
| Android | Capacitor 9: `minSdk 26`, `targetSdk 36`, `minWebViewVersion 111` + `server.errorPath` (eski WebView sahifasi); reliz APK ≤ 25 MB, CI o'lchaydi |
| Tezlik chegaralari | 3.10 jadvali; bajarilmasa 3.10 dagi zinapoya |
| Menyu va narx | Ilova Telegram kanalining menyusini **to'liq** oladi (narx ham, ko'rinadigan taomlar ham): egasi javobi. `orders.channel` `mobile` bo'lib qoladi (hisobot uchun) |
| Narx hisobi | Mini App'dagi kod: jami serverdan (`preview`), `expected_total` bilan tekshiriladi. O'zgarmaydi |
| Buyurtma | Faqat onlayn; kalit (UUID) va `expected_total` `mobile` da majburiy |
| Saqlash | Sessiya (access va refresh token), `device.uuid` va ochiq checkout urinishi native saqlashda (refresh token Keystore bilan). Savat, manzillar, til: Mini App'dagidek. Chiqishda hammasi tozalanadi. `allowBackup=false` |
| Til | uz, ru, en — Mini App'ning tarjimalari; birinchi ishga tushishda tizim tili |
| Holat xabarlari | **Telegram ham, push ham** (bugungi qoida, o'zgarmaydi) |
| Ruxsatlar | Faqat ikkita, kerak paytida va sabab bilan: joylashuv (tugma bosilganda), bildirishnoma (birinchi buyurtmadan keyin). Rad etilsa ilova to'liq ishlaydi (3.9) |
| Ovoz | Tizimning oddiy bildirishnoma ovozi, kanal `orders` |
| Joylashuv | Faqat tugma bilan, bir marta; saqlanmaydi, jurnalga tushmaydi |
| Majburiy yangilanish | `GET /app/config` → `release.state`: `ok` yoki `outdated` (yangi buyurtma berilmaydi; faol buyurtmani kuzatish va to'lash ishlaydi). "Yangi versiya bor" tasmasi — yo'q (qisqartirildi) |
| Mijoz sifatida telefon bilan kirish | Faqat `device.type = customer_mobile` va `device.uuid` bilan; sozlama o'chiq bo'lsa umuman yo'q (3.1, 6-topilma) |
| Isbot muddati | 180 kun, faqat Telegram'siz hisob; ilova 150-kundan qayta tasdiqlashni taklif qiladi |
| Ekran yo'nalishi | Faqat tik (portret) |
| Xodimlar | Mijoz ilovasi faqat mijoz hisobi bilan ishlaydi; xodim alohida mijoz hisobi oladi, Mini App'dagi xodim qatori tarixi ko'rinmaydi (3.1). Xodim ekranlari ilova yig'ilishida yo'q |
| Eski Mini App mijozlari | Ommaviy to'ldirish yo'q; kontaktni bir marta qayta ulashish (3.1, H1b) |
| Manzillar | Qurilmada, Mini App'dagidek; Telegram'dagi manzillar ilovaga o'tmaydi (3.4) |
| Xarita | Mini App'dagidek; plitka va geokoder manbai ochiq savol (16-bo'lim) |
| Xato hisoboti | Ilova yig'ilishida Sentry (`VITE_SENTRY_DSN`) standart **o'chiq**; yoqilsa ma'lumot xavfsizligi shakliga va yuristga qo'shiladi |
| Mijozga tarqatish | Faqat Google Play (yopiq sinov → ochiq) |
| Hisobni o'chirish | 14 kun kutish, shu orada bekor qilsa bo'ladi; keshbek 14-kuni yo'qoladi, qarz va naqd taqiqi qoladi (**egasi javobi**) |
| Notanish raqamlarga SMS | Alohida chelak: 300/kun, 10/daqiqa, bir manzildan 10/kun (sozlamada); har biri tugasa **jim javob** (200, SMS'siz). Bir manzil chegarasi umumiy NAT ortidagi yangi mijozlarni jim qoldirishi mumkin: pilotda o'lchanadi **[F]** |
| Rozilik | Mini App'dagi kabi qator (egasi qarori, legal/README); serverda vaqt bilan yozish kerakmi — **[Y]** |

## 5. Sxema

Hamma migratsiya faqat qo'shadi, jonli bazada `lock_timeout` + qayta urinish namunasi bilan (PHASE7 6-bo'lim). Yangi
jadvallar platforma darajasida (do'konsiz): `TenantRlsInventoryTest` da "tenant emas" ro'yxatiga nomma-nom kiradi.

| Nima (qator) | Ustunlar | Saqlash |
|---|---|---|
| `users` (C0-S1) | `phone_verified_via` ga yangi qiymat `telegram` (ustun `string(16)`, cheklovsiz **[T]**: migratsiya kerak emas); yangi `is_app_review` boolean, standart `false`, `$hidden` da | — |
| `device_account_links` (C0-S1) | `id`; `user_id` FK `users`; `device_id` FK `devices`, bo'sh, `nullOnDelete` (shu o'rnatishning qurilma qatori); `device_uuid_hash` char(64) (sha256, faqat ilova yuborgan qiymat); `first_seen_at` (uzilishsiz tanish bo'lgan vaqtdan); `last_seen_at`; `revoked_at` bo'sh; unikal `(user_id, device_uuid_hash)`; indeks `(device_id)` | hisob bilan; hisob o'chirilsa qatorlar o'chadi (C0-I1 `ErasureInventory` ga `ERASED` deb yozadi) |
| `sign_in_notices` (C0-S1) | `id`; `public_id` char(22) unikal; `user_id` FK `users`; `device_id` FK `devices`, bo'sh, `nullOnDelete`; `device_name` string(100) bo'sh; `platform` string(32) bo'sh; `telegram_message_id` bigint bo'sh; `created_at`; `answered_at` bo'sh; `answer` string(8) bo'sh (`me`, `not_me`); indekslar `(user_id, answered_at)`, `(device_id)` | 30 kun, kunlik tozalash (`customer-app:prune`; jadvalga C0-I1 ulaydi); hisob o'chirilsa o'chadi |
| `phone_proof_handovers` (C0-S1, H9) | `id`; `user_id` FK `users` (isbotini yo'qotgan), `taken_by_user_id` FK `users` (yangi hisob), ikkalasi `cascadeOnDelete`; `created_at`; `returned_at` bo'sh; indekslar `(user_id, created_at)`, `(taken_by_user_id)`. Raqam saqlanmaydi | 30 kun (`customer_app.proof_return_days`), `customer-app:prune`; hisob o'chirilsa o'chadi |
| `users` (C0-S3) | `deletion_requested_at`, `erased_at` (bo'sh) — bor **[T]** (ishchi daraxt) | — |
| `account_deletion_requests` (C0-S3) | bor **[T]** (ishchi daraxtdagi migratsiya); `phone_hmac` char(64) bo'sh: faqat so'rov kutayotganda, raqamning kalitli xeshi | doimiy, shaxsiy ma'lumotsiz (`phone_hmac` so'rov tugashi bilan tozalanadi) |
| `erased_account_markers` (C0-S3) | bor **[T]**: `phone_hmac` char(64) unikal, `debt`, `debt_user_id`, `cash_ban_until`, `promo_ids`, `applied_user_id`, `applied_at`, `expires_at`. **Qo'shiladi (tekshiruv 5)**: `telegram_hmac` char(64) bo'sh, unikal; `phone_hmac` bo'sh bo'lishi mumkin (kamida bittasi to'ldirilgan) | naqd taqiqi: o'z muddati; qarz va promo: 12 oy (taklif) **[Y]** |
| Keshbek daftari (C0-S3) | `forfeit`, `debt_carried` yozuv turlari | doimiy |
| `idempotency_keys` (C0-S2) | `resource_id` bigint, bo'sh (3.3) | kalit bilan (24 soat) |
| `device_account_links` (C0-S2) | `vouched` boolean, standart `false`: hisob shu qurilmada ochilgan yoki egasi tasdiqlagan (H5) | bog'lanish bilan |
| `devices` (`PushContent` qadami) | `locale` | qurilma bilan |

`phone_login_locked_at` (oldingi reja) va `addresses.client_ref` — **bekor**.

Kesh (standart kesh do'koni, mavjud tanlov chiptasi kabi: `StaffPhoneLoginService.php:68-90`), hammasi muddatli:
`auth:approval:{sha256(token)}` va `auth:approval:id:{id}` (600 s; ichida: user_id, raqam, qurilma ma'lumoti, to'g'ri
son, holat, maqsad `sign_in`\|`phone_change`, bot xabari id'si), `auth:approval:open:{user_id}`,
`auth:approval:hour:{user_id}`, `auth:approval:day:{user_id}`, `auth:approval:block:{user_id}:{device_hash}` (24 soat),
`auth:claim:{sha256(token)}` (600 s), `auth:select:{sha256(token)}` (300 s), `auth:phone-change:{sha256(token)}` (900 s),
`otp-unknown:day`, `otp-unknown:minute`, `otp-unknown:ip:{hmac}` (mavjud `ClientErrorLimits::ipKey`).
Jurnalga tushmaydi: telefon, manzil, koordinata, tokenlar, `device.uuid`, kodlar, to'lov havolasi.

Yopiq dunyo tekshiruvlari (integrator nomma-nom yangilaydi): `TenantRlsInventoryTest`, `FpmPoolRoutingTest`,
`CrossTenantRouteTest` (`tests/Feature/Tenancy/routes.php`), `TenantMiddlewareCoverageTest`, `QueuedJobsUnboundTest`,
`RevisionMapCoverageTest` (yangi jadvallar `NONE`), `AccountErasureInventoryTest` (C0-S3, bor).

## 6. API shartnomasi (muzlatilgan)

Hammasi `/api/v1`. Javob `{success, message, data}`, xato `{success: false, message, data: {reason, …}}` (HTTP 202 ham
`success: true`). Pul: o'nlik satr, so'm. Vaqt: ISO 8601 UTC. Yangi yo'llar **bitta faylda**:
`routes/api_customer.php`; `api.php` ga bitta `require` qatorini C0-F qo'shadi. Shakllar
`packages/api-spec/fixtures/customer/*.json` da muzlaydi: ilovaning Playwright soxta serveri shu fayllarni beradi, PHP
testlari javoblarini shu fayllarga solishtiradi. `customer_app.enabled` o'chiq: pastdagi **yangi** yo'llarning hammasi
(`app/config` dan tashqari) 403 `customer_app_off`.

### 6.1. Kirish va hisob

**Sozlama** (`config/customer_app.php`, C0-F yaratadi, hammasi `.env` dan):

| Kalit | `.env` | Standart |
|---|---|---|
| `enabled` | `CUSTOMER_APP_ENABLED` | `false` |
| `release.min_version`, `release.latest`, `release.url` | `CUSTOMER_APP_MIN_VERSION`, `CUSTOMER_APP_LATEST_VERSION`, `CUSTOMER_APP_STORE_URL` | `0.0.0`, `0.0.0`, `''` |
| `links.terms`, `links.privacy`, `links.delete_account`, `links.support` | sozlamada emas, hisoblanadi | `{services.site.url}/shartlar`, `/maxfiylik`, `/hisobni-ochirish` (sahifalar bor **[T]**: `infra/landing/site/`), `https://t.me/{services.telegram.bot_username}` |
| `unknown_sms.per_day`, `.per_minute`, `.per_address_per_day`, `.per_phone_per_day` | `CUSTOMER_APP_UNKNOWN_SMS_*` | 300, 10, 40, 5 |
| `bot_code.enabled` (H3a) | `CUSTOMER_BOT_CODE_ENABLED` | `true` |
| `bot_code.per_hour`, `.per_day`, `.platform_per_minute`, `.platform_per_day` (H3a; muhitdan o'qilmaydi) | — | 5, 10, 60, 1000 |
| `bot_code.timeout`, `.down_for`, `.down_at_most` (H3a; muhitdan o'qilmaydi) | — | 2.5, 45, 60 s |
| `approval.ttl`, `.per_hour`, `.per_day`, `.device_block_hours` | — | 600 s, 3, 5, 24 |
| `claim.ttl`, `selection.ttl`, `phone_change.ttl` | — | 600 s, 300 s, 900 s |
| `proof_max_age_days` | — | 180 |
| `sign_in_notice.keep_days` | — | 30 |
| `proof_return_days` (H9; muhitdan o'qilmaydi) | — | 30 |
| `new_account.per_30_days` (H9 chegarasi; muhitdan o'qilmaydi) | — | 3 |
| `review.enabled`, `review.phone`, `review.code` | `CUSTOMER_APP_REVIEW_ENABLED`, `_PHONE`, `_CODE` | `false`, `null`, `null` |

**Kirish javobi** (pastda "KJ"): `{token, token_expires_at, refresh_token, refresh_token_expires_at, user, store: null,
sms_verification_required, is_new_user, device {…}, deletion: null | {state: "pending", execute_after}}` — mavjud shakl
(`PhoneLoginController.php:232-250`) + `deletion` (C0-I1 uladi). Muddat o'tib, o'chirish to'xtab turgan bo'lsa
`deletion` = `{state: "held", held_reason: "refund_due"|"open_order"|"open_complaint"|"new_date_pending"}` (sanasiz;
`GET /me/deletion` da ham shu + `keshbek_at_stake`; 409 `deletion_pending` da `execute_after` o'rniga `held_reason`).
Mavjud mijozlar javobida (`POST /auth/telegram`, `GET /user`) `deletion` kaliti faqat so'rov kutayotgan hisobda keladi.
So'rash `ACCOUNT_DELETION_ENABLED` ortida: o'chiq bo'lsa `POST /me/deletion` va `…/code` 403 `account_deletion_off`.

**O'zgaradigan mavjud yo'llar** (`routes/api_access.php:22-25`; yo'l fayli o'zgarmaydi, kontroller o'zgaradi):

| Yo'l | So'rov | Javob | Xato |
|---|---|---|---|
| `POST /auth/phone/send-code` (tokensiz, `throttle:otp-send`) | `{phone: "+998#########", client?: "customer_mobile", channel?: "auto" \| "sms"}` (`channel`: H3a, javobda ham `channel`, `bot_url`) | 200 `{code: null}` har doim (mahalliy muhitda kod ko'rinadi, mavjud). `client` yo'q yoki sozlama o'chiq: bugungi xatti-harakat. `client = customer_mobile` va sozlama yoqiq: isbotli raqam → kod, SMS javobdan keyin (`sendAfterResponse`); notanish raqam → notanish chelaklar (kun, daqiqa, manzil) dan o'tsa o'sha yo'l bilan, o'tmasa **jim** (`answerWithoutSms`); tekshiruv raqami → jim | 429 faqat `throttle:otp-send` va platforma umumiy byudjeti (ikkala turga bir xil); 422 validatsiya |
| `POST /auth/phone/verify` (tokensiz, `throttle:otp-verify`), mijoz tarmog'i (`account` yo'q yoki `customer`) | `{phone, code (6), channel?: "telegram" (H3a), device {type: "customer_mobile", uuid (majburiy), name?, platform?, app_version?, push_token?}}` | **200** KJ (H2a, H2b, tekshiruv hisobi). **202** `{reason: "approval_required", approval_token, match_code: "47", expires_in: 600}` (H2c). **202** `{reason: "existing_account", claim_token, opened_month: "2026-03", expires_in: 600}` (H2d) | tartib bilan: 422 `device_required` (qurilma yo'q yoki turi boshqa); 403 `customer_app_off`; 422 `code_invalid` yoki `code_expired` (5 daqiqa o'tgan yoki urinishlari tugagan: yangi kod so'raladi; matn bitta — `SIGN_IN_REFUSAL`; sabab faqat shu manzildan kod so'ralganiga qaraydi, raqamda hisob bor-yo'qligini aytmaydi); 403 `platform_account` (mavjud); 409 `account_selection_required` `{selection_token, selection_expires_in: 300, accounts: [{ref, opened_month}]}` (H2e) |
| `POST /auth/phone/select-account` (tokensiz, `throttle:otp-verify`), mijoz tarmog'i (`ref` bor) | `{selection_token, ref}` | `verify` dagidek 200 yoki 202 | 422 `selection_invalid` (mavjud) |
| `POST /phone/verify-code` (token bilan, mavjud) | o'zgarmaydi | o'zgarmaydi; yangi: muvaffaqiyatdan keyin hisobning **boshqa** ilova sessiyalari yopiladi (raqam o'zgargan bo'lsa); boshqa mijozda isbot bo'lib, u **bo'sh va Telegram'siz** bo'lsa isbot chaqiruvchiga o'tadi | yangi: 403 `use_phone_change` (sessiya `customer_mobile` qurilmasiniki va raqam hisobning isbotli raqamidan boshqa) |

`account: staff` tarmog'i (kuryer, hamkor) **o'zgarmaydi**.

**Yangi yo'llar** (`routes/api_customer.php`):

| # | Yo'l, himoya | So'rov | Javob | Xato |
|---|---|---|---|---|
| 1 | `GET /app/config` — tokensiz, manzil bo'yicha 600/daqiqa (`customer-app-config`); sozlama o'chiq bo'lsa ham ishlaydi | sarlavha `X-Rizqim-App-Version: 1.4.0` (ixtiyoriy) | 200 `{enabled, release {state: "ok"\|"outdated", min_version, latest, url}, links {terms, privacy, delete_account, support}}`; `outdated` — sarlavha to'g'ri semver va `min_version` dan kichik bo'lsa, aks holda `ok` | — |
| 2 | `POST /auth/phone/approval` — tokensiz, `LimitSignInSteps:poll` (token: 40/daqiqa; manzil: 600/daqiqa) | `{approval_token}` | 200 `{state: "pending"}` yoki 200 `{state: "approved", claim_token, opened_month, expires_in: 600}` (bir marta; keyingi so'rov 410) | 410 `approval_denied`; 410 `approval_expired` (muddati o'tgan, noma'lum, ishlatilgan) |
| 3 | `POST /auth/phone/approval/decline` — tokensiz, `LimitSignInSteps:step` (token: 10/daqiqa; manzil: 120/daqiqa) | `{approval_token}` | 200 KJ: yangi bo'sh hisob, `is_new_user: true` | 410 yuqoridagidek |
| 4 | `POST /auth/phone/claim` — tokensiz, `LimitSignInSteps:step` | `{claim_token, answer: "mine"\|"not_mine"}` | 200 KJ (`mine`: mavjud hisob, `is_new_user: false`; `not_mine`: yangi bo'sh hisob, `is_new_user: true`) | 410 `claim_expired` (muddati o'tgan, noma'lum, ishlatilgan) |
| 5 | `GET /me/sign-in-notice` — `auth:sanctum, not-staff-session, throttle:api` | — | 200 `{notice: null \| {id, device_name, platform, signed_in_at}}` (eng yangi javobsiz xabar, chaqiruvchining o'z kirishidan **keyingi** kirish haqida) | — |
| 6 | `POST /me/sign-in-notice/{id}/answer` — o'sha himoya | `{answer: "me"\|"not_me"}` | 200 `{}`; `not_me`: hamma ilova sessiyasi (chaqiruvchiniki ham) yopiladi, hamma qurilma unutiladi | 404 `not_found` (begona, yo'q, yoki chaqiruvchining o'z kirishidan keyingi kirish emas); 409 `already_answered` |
| 7 | `POST /me/phone-change` — `auth:sanctum, not-staff-session, throttle:otp-send` | `{new_phone}` | 200 `{change_token, method: "old_phone"\|"telegram", match_code?: "47", expires_in: 900}`; `old_phone`: eski raqamga SMS (javobdan keyin); `telegram`: botga son tanlash xabari | 403 `not_app_session` (sessiya `customer_mobile` qurilmasiniki emas); 422 `same_phone`; 409 `deletion_pending` (C0-I1 dan keyin) |
| 8 | `POST /me/phone-change/prove` — o'sha himoya, `throttle:otp-verify` | `{change_token, code?}` (`old_phone` da `code` majburiy) | 200 `{state: "pending"}` (bot kutilmoqda) yoki 200 `{state: "proved"}` — shu paytda yangi raqamga SMS ketadi | 422 `code_invalid`; 410 `change_denied`; 410 `change_expired` |
| 9 | `POST /me/phone-change/finish` — o'sha himoya, `throttle:otp-verify` | `{change_token, code}` (yangi raqam kodi) | 200 `{user}`; raqam va isbot (`sms`, hozir) yangilandi, boshqa ilova sessiyalari yopildi | 409 `not_proved`; 422 `code_invalid`; 409 `phone_taken` (yangi raqam boshqa mijozda isbotli; faqat shu bosqichda aytiladi); 410 `change_expired` |
| 10 | `GET /checkout/attempts/{key}` — `auth:sanctum, not-staff-session, throttle:checkout-attempts` (60/daqiqa, o'z hisoblagichi); sozlamaga bog'liq emas (Mini App ham so'raydi) | — | 6.2 | — |
| — | `GET/POST /me/deletion*` | — | C0-S3 ning o'z yo'l fayli (`app/Domain/Account/Deletion/Http/routes.php`, bor **[T]**); `api_customer.php` ga C0-I1 ulaydi. Shakllar: `POST /me/deletion/code` → `{}`; `POST /me/deletion {code?, forfeit_keshbek?}` → `{state: "pending", execute_after}`; `GET /me/deletion` → `{state: "none"\|"pending", execute_after?, keshbek_at_stake?}`; `POST /me/deletion/cancel` → `{state: "none"}`; xatolar 409 `active_orders`, `staff_account`, `not_requested`, 422 `code_invalid`, `keshbek_confirmation_required` | — |

**Bot tugmalari** (Telegram webhook, yo'l emas; `callback_data`, 64 baytdan qisqa):

| Ma'lumot | Ma'no | Qabul sharti |
|---|---|---|
| `apv:<id>:<nn>` | H3 yoki raqam almashtirish tasdig'i: tanlangan son (`nn` = 10–99) | `from.id` = hisobning `telegram_id`; so'rov ochiq; aks holda `answerCallbackQuery` "Bu so'rov eskirgan" va hech narsa o'zgarmaydi |
| `apv:<id>:n` | "Bu men emas" (rad) | o'sha |
| `nme:<id>` | H4 xabaridagi "Bu men emas" | `from.id` = hisobning `telegram_id`; xabar javobsiz |

`<id>` — 16 tasodifiy bayt, base64url (22 belgi), tokendan mustaqil.

**Matnlar** (o'zbekcha; `message` maydoni va bot):

| Kod yoki joy | Matn |
|---|---|
| `customer_app_off` | "Ilova orqali kirish hozircha yoqilmagan." |
| `device_required` | "Ilovani yangilang va qayta urinib ko'ring." |
| `approval_required` | "Telegram orqali tasdiqlang." |
| `existing_account` | "Bu raqamda oldin ochilgan hisob bor." |
| `approval_denied` | "Kirish rad etildi." |
| `approval_expired`, `claim_expired`, `change_expired` | "Muddat tugadi. Qaytadan kiring." |
| `account_selection_required` | mavjud matn (`PhoneLoginController.php:197`) |
| `use_phone_change` | "Raqamni o'zgartirish uchun Profil → Raqamni o'zgartirish bo'limidan foydalaning." |
| `not_app_session` | "Bu amal faqat ilovada ishlaydi." |
| `same_phone` | "Bu raqam allaqachon hisobingizda." |
| `not_proved` | "Avval hisob sizniki ekanini tasdiqlang." |
| `code_invalid`, `code_expired` | mavjud `SIGN_IN_REFUSAL` |
| `change_denied` | "O'zgartirish rad etildi." |
| `phone_taken` | "Bu raqam boshqa hisobga ulangan." |
| `already_answered` | "Bu xabarga javob berilgan." |
| Bot, H3 | "RIZQIM ilovasiga kirish so'rovi.\nQurilma: {name}, {platform}\nVaqt: {HH:MM}\n\nIlova ekranidagi sonni tanlang. So'rovni siz yubormagan bo'lsangiz — «Bu men emas»." |
| Bot, raqam almashtirish | "Hisobingiz raqamini {…12 34} ga o'zgartirish so'rovi.\nIlova ekranidagi sonni tanlang. So'rovni siz yubormagan bo'lsangiz — «Bu men emas»." |
| Bot, tahrirlar | "✅ Tasdiqlandi." / "Rad etildi. Hisobingiz xavfsiz." / "Bu so'rov eskirdi." |
| Bot, H4 | "Hisobingizga yangi qurilmadan kirildi: {name}, {platform}, {HH:MM}. Bu siz bo'lmasangiz, «Bu men emas» ni bosing — hamma qurilmalar hisobdan chiqariladi." Tugma: "Bu men emas". Bosilgach: "Hamma qurilmalar hisobdan chiqarildi. Qayta kirish uchun SMS kod kerak bo'ladi." |
| Bot, isbot ko'chdi | "Raqamingiz ({…12 34}) ilovada boshqa hisobga ulandi. Raqam sizniki bo'lsa, 30 kun ichida Mini App profilida SMS bilan qayta tasdiqlang." |
| Bot, kontakt yozilmadi (qatorning SMS bilan isbotlangan boshqa raqami bor) | "Raqamingiz o'zgartirilmadi: hisobingizdagi raqam SMS orqali tasdiqlangan." |
| 429 `new_account_limit` (H9 chegarasi) | "Bu raqam uchun yaqinda bir necha marta yangi hisob ochilgan. {N} kundan keyin qayta urinib ko'ring yoki qo'llab-quvvatlash xizmatiga murojaat qiling." Kun soni `data.retry_after_days` da ham (butun son), soniyasi `Retry-After` sarlavhasida |
| 409 `review_account` (tekshiruv hisobida raqam almashtirish) | "Tekshiruv hisobida bu amal ishlamaydi." |
| Push, H9 (`data.type = phone_proof_shared`) | sarlavha "Raqamingiz haqida", matn "Bu raqamni oldingi hisob egasi ham qayta tasdiqladi. Hisobingiz va ma'lumotlaringiz joyida." |
| Bot, raqam o'zgardi | "Hisobingiz raqami {…12 34} ga o'zgartirildi." |
| Push, H4 (`data.type = new_device_sign_in`, `data.notice_id`) | sarlavha "Yangi qurilmadan kirildi", matn "{name}. Bu siz bo'lmasangiz, ilovani oching." |

Mini App'dan ilovaga uzatish (`/auth/handoff*`), qulf (`phone_login_locked`, `/me/phone-login/unlock`) va `too_early` —
**yo'q**.

### 6.2. Buyurtma

`POST /orders/quote`, mijoz uchun `GET /orders/{uuid}`, buyurtmadagi `actions` va `X-Rizqim-Next-Poll` **bekor qilindi**:
ilova Mini App kodi bilan `POST /orders/preview` va `GET /orders` ni ishlatadi. `CreateOrderAction` dagi istisnolar
qayta ishlanmaydi.

| Metod, yo'l | So'rov | Javob `data` | Xato |
|---|---|---|---|
| `POST /orders` (mavjud) | o'zgarmaydi | o'zgarmaydi | `mobile` kanalida yangi: 400 `idempotency_key_required` (kalit yo'q yoki UUID emas); 422 `expected_total` yo'q; keshbek bilan to'lov yangi qurilmada birinchi 24 soat: mavjud rad shaklida, `data.reason = new_device_hold` (H5) |
| `GET /checkout/attempts/{key}` (`key` UUID; 60/daqiqa) | — | `{state "placed", order_uuid, order_number, status, payment_url?, payment_expires_at?}`, buyurtma endi bu odamda topilmasa `{state "placed"}` yolg'iz, yoki `{state "in_progress"}` | 404 `not_found` (shu odamning shu kaliti bilan hech narsa joylanmagan; begona kalit ham 404) |
| `POST /orders/{uuid}/payment-link` (mavjud) | — | o'zgarmaydi; qaytish manzili buyurtma kanali bo'yicha (3.3) | — |
| `GET /catalog`, `/stores`, `/catalog/availability`, `POST /orders/preview` (mavjud) | — | `mobile` kanal `telegram` menyusini to'liq oladi — narx ham, yashirilgan taomlar ham (`ChannelMenu.php:37-85`); `mobile` uchun alohida `channel_prices` va `brand_channels` qatorlari o'qilmaydi | — |

### 6.3. Hodisa va push

| Narsa | O'zgarish |
|---|---|
| `private-user.{id}` | o'zgarmaydi |
| Push `order_updates` | o'zgarmaydi (`data`: `type`, `order_uuid`, `status`); uch tilli matn `PushContent` qadamida (19-bo'lim) |
| Telegram xabarlari | o'zgarmaydi; ilova buyurtmasiga ham boradi |

### 6.4. Ilova ichidagi shartnoma (TypeScript)

`customer/miniapp/src/platform/types.ts` — C1-W1 da muzlaydi, 3.2 jadvalidagi a'zolar bilan. Keyingi qatorlar faqat o'z
papkasidagi amalga oshirishni to'ldiradi; interfeysni o'zgartirish — faqat integrator (C1-I). Soxta native ko'prik
(`e2e/app/fakeNative.ts`) shu interfeysni brauzerda beradi: Playwright `app` loyihasi ilova yig'ilishini shu bilan yuritadi.

## 7. Push, ovoz va internetsiz ishlash

- Push Telegram ustiga qo'shiladi, o'rniga emas. Firebase sozlamasi (`google-services.json`) reliz yig'ilishiga sir
  sifatida beriladi; yo'q bo'lsa push o'chiq, ilova ishlaydi.
- Yopiq ilovaga push'ni tizim ko'rsatadi (server `notification` bloki yuboradi, PUSH.md); Capacitor'ning
  `pushNotificationReceived` hodisasi yopiq ilovada chaqirilmaydi **[T]** (capacitorjs.com/docs/apis/push-notifications),
  bizga kerak ham emas: ilova kodi faqat bosilganda (`pushNotificationActionPerformed`) ishlaydi. Android 13+ da
  ruxsatsiz bildirishnoma chiqmaydi. Arzon telefonlarda kechikishi yoki kelmasligi mumkin **[TEL]**: ilova oldinga
  chiqqanda serverdan qayta o'qiydi, Telegram zaxira.
- Ovoz: tizim ovozi. To'liq ekran, uzun qo'ng'iroq, fon xizmati yo'q.
- Internetsiz: ilova ochiladi (veb-kod APK ichida); ochilishda keshda hech narsa bo'lmasa mavjud "aloqa yo'q" ekrani
  (`App.tsx:288-321`), ish paytida uzilsa ingichka tasma va keshdagi sahifa (3.9). Buyurtma berib bo'lmaydi. Menyu
  doimiy keshi yo'q (Mini App'dagidek).
- Ilova o'ldirilsa: savat joyida; ochiq checkout urinishi native saqlashdan o'qiladi va `attempts/{key}` bilan
  tekshiriladi (3.3).

## 8. Xavfsizlik va tenantlik

- Kirish va egallab olish qoidalari: 3.1 (H1–H5). Telegram'li hisobga yangi qurilma bot tasdig'isiz sessiya olmaydi va
  hisob haqida hech narsa bilmaydi; `device.uuid` native saqlashda, serverda faqat xeshi, jurnalga tushmaydi.
- Mijoz yo'llari do'konga bog'lanmaydi (mavjud qoida); mijoz faqat o'z qatorlarini ko'radi, begona `uuid` va begona
  kalit 404. O'chirish ishi ko'p do'kon qatorlariga tegadi — tenantdan tashqarida, o'z testlari bilan (C0-S3).
- Xodim hisobi mijoz ilovasiga kirmaydi (`AccountLinkingService.php:128-135`); xodim PIN sessiyasi rad etiladi.
- **Mijoz sifatida telefon bilan kirish** faqat `customer_mobile` qurilmasi bilan (3.1, 6-topilma): qoidalarni `device`
  yubormasdan aylanib o'tib bo'lmaydi.
- **Token**: access 15 daqiqa, refresh 30 kun (AUTH.md 2-bo'lim), bitta refresh bir vaqtda bir marta. Refresh token
  WebView `localStorage` da **saqlanmaydi** (Capacitor hujjati veb-saqlashni vaqtinchalik deb ataydi **[T]**,
  capacitorjs.com/docs/guides/storage; u shifrlanmagan): Keystore bilan native saqlash. **Keystore faqat tinch holatda
  himoya qiladi** — WebView'da ishlagan har skript plaginni chaqira oladi, shuning uchun yangilash **native plagin
  ichida** bajariladi va `refresh_token` JavaScript'ga hech qachon qaytmaydi (3.2); JavaScript faqat 15 daqiqalik
  access tokenni ko'radi, u faqat xotirada. O'g'irlangan access token bilan raqamni almashtirib bo'lmaydi (3.1).
  Telegram yig'ilishidagi 30 kunlik bitta token o'zgarmaydi.
- **WebView kelib chiqishi**: `https://localhost` (Capacitor standarti **[T]**, capacitorjs.com/docs/config). Faqat APK
  ichidagi kod yuklanadi: `server.url` yo'q, `allowNavigation` bo'sh; tashqi havolalar tashqi brauzerda yoki Custom
  Tab'da. Ilova yig'ilishida tashqi skript yo'q (`index.html:9` dagi `telegram-web-app.js` tegi faqat Telegram
  yig'ilishida). WebView'da nosozlik tuzatish (`webContentsDebuggingEnabled`) relizda o'chiq. `allowBackup=false` Android 12+ da
  qurilmadan qurilmaga ko'chirishni to'smaydi **[F]**: `dataExtractionRules` bilan saqlash ham, `device.uuid` ham
  ko'chirilmaydi (`check-manifest` tekshiradi).
- **CORS**: server `CORS_ALLOWED_ORIGINS` ga `https://localhost` qo'shiladi (`config/cors.php`: bugun faqat Mini App va
  `APP_URL` kelib chiqishi **[T]**), Reverb `allowed_origins` ga ham (`config/reverb.php:61`). Bu `.env` sozlamasi
  (17-bo'lim), kod emas. Xavf bahosi: API cookie bilan emas, Bearer token bilan ishlaydi, shuning uchun bu kelib chiqish
  boshqa saytga yoki ilovaga tayyor sessiya bermaydi (`supports_credentials` o'chiq, `max_age` 7200 **[T]**,
  `config/cors.php`). Har yangi manzil bitta `OPTIONS` so'rovi: uni nginx'ning o'zi javob berishi — C2-R dagi
  sozlash, kod emas.
- **Sanctum**: mijoz yo'llari token bilan; `SANCTUM_STATEFUL_DOMAINS` ga `localhost` **qo'shilmaydi** (`config/sanctum.php:21`;
  cookie sessiyasi kerak emas va ochilmasligi kerak).
- **CSP**: bugun Mini App nginx'i CSP sarlavhasini bermaydi **[T]** (`customer/miniapp/docker/nginx.conf`). Ilova
  yig'ilishining `index.html` iga `<meta http-equiv="Content-Security-Policy">`: `default-src 'self'`; `connect-src` API,
  Reverb va plitka manzili; `img-src` API, plitka, `data:`, `blob:`; `eval` yo'q. Telegram yig'ilishi o'zgarmaydi.
- Chegaralar: mavjud `otp-send`, `otp-verify`, `orders`, `order-preview`, `geocode` (`AppServiceProvider.php:78-126`).
- To'lov havolasi faqat `https` bo'lsa ochiladi (mavjud qoida, `lib/orderPayment.ts`); `rizqim://pay/…` hech qanday
  holatni o'zi o'zgartirmaydi; `links` havolasidan faqat `/p/<uuid>` qabul qilinadi, boshqasi bosh sahifa. `rizqim://`
  sxemasini boshqa ilova ham e'lon qila oladi (zararsiz ma'lumot, lekin soxta ekran ko'rsatishi mumkin): `links` sahifasi
  ilovani paket nomi ko'rsatilgan `intent:` bilan ochadi.
- **[Y]**: push va qurilma tokeni bandi; hisobni o'chirishda nima qolishi va kalitli xesh (qarz, naqd taqiqi) muddati;
  chegaradan tashqariga uzatish: Google push xizmati, plitka va geokoder provayderlari (O'RQ-547 15 va 27-1-moddalari);
  voyaga yetmaganlar; Sentry yoqilsa.

## 9. Paketlar

`customer/mobile/package.json` (Capacitor 9; aniq versiyalar C1-E da, bu rejada `npm` ishga tushirilmagan **[F]**):

| Paket | Nega |
|---|---|
| `@capacitor/core`, `@capacitor/android`, `@capacitor/cli` | qobiq |
| `@capacitor/app` | "orqaga" tugmasi, `appUrlOpen` (havolalar), `appStateChange` |
| `@capacitor/browser` | to'lov sahifasi (Custom Tab), `browserFinished` |
| `@capacitor/push-notifications` | FCM tokeni, ruxsat, bosilganda yo'naltirish, kanal |
| `@capacitor/preferences` | native kalit-qiymat saqlash (ochiq urinish, `device.uuid`) |
| `@capacitor/status-bar`, `@capacitor/splash-screen` | tizim paneli rangi, splash |
| `@capacitor/keyboard`, `@capacitor/geolocation` | **faqat tajriba (C1-E) kerak deb ko'rsatsa** |
| Sessiya plagini (o'zimizniki, `customer/mobile/android`) | Keystore saqlash + token beradigan chaqiruvlar va yangilash native tomonda (3.2, 8) |

`customer/miniapp/package.json` ga `@capacitor/core` va ishlatiladigan plaginlarning JS qismi qo'shiladi (faqat
`src/platform/app` import qiladi; Telegram to'plamiga tushmasligini CI tekshiradi). Dart ish maydoniga (`pubspec.yaml`,
`pubspec.lock`) **hech narsa qo'shilmaydi**. Kirmaydi: jonli yangilash plagini, uzoq sayt, analitika SDK, `@capacitor/share`, `@capacitor/haptics`,
`@capacitor/text-zoom` (qisqartirildi). `@capacitor/core` versiyasi ikki `package.json` da bir xil bo'lishini
`check-versions` tekshiradi. Manifestda standart bildirishnoma kanali (`orders`) e'lon qilinadi: `PushContent` qadami
kechiksa ham push shu kanalga tushadi.

## 10. To'lqinlar va qatorlar

Uch to'lqin. Har qator o'z fayl maydonida ishlaydi; umumiy fayllarga faqat nomi yozilgan qator tegadi. Hammasi
`customer_app.enabled` o'chiq holda merge bo'ladi; Telegram yig'ilishi har PR da mavjud testlar bilan qo'riqlanadi.
**Buyurtma va pul kodini bir vaqtda bitta to'lqin o'zgartiradi** (NEXT_STAGES 5-bo'lim): C0-S2 K1-S2 merge bo'lgach, yolg'iz.

```
★ 1-to'lqin (hozir; hisob qismi va reja mustaqil tekshiruvdan o'tgach; K0 ni kutmaydi)
    server:  C0-F (yolg'iz) → C0-S1;  C0-S3 va C0-L boshlangan;  → C0-I1 (yolg'iz, oxirida)
    ilova:   C1-E (tajriba, telefonda)  ‖  C1-W1 (platforma adapteri)
    darvoza: C1-E natijasi (3.10) — tezlik va xavfli qismlar isbotlanmasa 2-to'lqin ekranlari boshlanmaydi

2-to'lqin (1-to'lqin merge + darvoza)
    C1-W2 kirish va sessiya ‖ C1-W3 ilova qobig'i xulqi ‖ C1-W4 katalog ekranlari ‖ C1-W5 savat, profil, o'chirish ‖ C1-N native qobiq va ko'priklar
    C0-S2 (K1-S2 merge bo'lgach, pul kodida yolg'iz)      C1-W6 buyurtmalar va xarita (K1-W va K3-W merge bo'lgach)
    → C1-I (yolg'iz: ulash, e2e, hujjat)

3-to'lqin
    C2-T telefon ro'yxati va o'lchov → tuzatishlar → C2-R Play, yopiq sinov, do'konlarga chiqarish
Keyin: C3 iPhone
```

| To'lqin | PR | Bog'liqlik |
|---|---|---|
| 1 | 2: server (F, S1, S3, L, I1); ilova poydevori (E, W1) | hech narsa; S1 ning oxirgi commit'i K1-S2 dan keyin (pastda) |
| 2 | 2–3: ilova (W2–W5, N, I); server C0-S2; W6 alohida bo'lishi mumkin | 1-to'lqin; C1-E darvozasi; K1-S2 (C0-S2), K1-W va K3-W (W6) |
| 3 | 1 + reliz | Mini App piloti barqaror; Play hisobi; Firebase |

### 1-to'lqin ★

**Fayllar holati [T]** (`git status`, `9da49bf6` + ishchi daraxt, 27.12.2026). Bo'sh: `routes/api.php`,
`routes/api_access.php`, `bootstrap/providers.php`, `backend/docker/nginx.conf`, `tests/Feature/FpmPoolRoutingTest.php`,
`tests/Feature/Tenancy/routes.php`, kirish fayllari (`app/Services/Auth/**`, `app/Http/Controllers/Api/V1/Auth/**`,
`app/Models/User.php`), `app/Services/Telegram/**`, `app/Services/Push/**`. Boshlangan (o'z qatorida): `app/Domain/Account/**`
va uning migratsiyalari (C0-S3), `infra/links/**` (C0-L), `infra/landing/tests/check.mjs` (C0-S3). **Band (boshqa
agentlar)**: `.github/workflows/ci.yml`, `StaffOrderController.php`, `app/Domain/Pos/**`, `packages/dart/**`, `docs/POS_SPEC.md`
— 1-to'lqin bularning hech biriga tegmaydi.

Umumiy fayllar tartibi: **(1) C0-F** yolg'iz (boshqa hech bir S0 ochiq bo'lmaganda) → **(2) C0-S1** (C0-S3, C0-L, C1-E,
C1-W1 allaqachon o'z papkalarida ishlamoqda) → **(3) C0-I1** yolg'iz. Aniqliklar (C0-S1 uchun ochiq nuqta qolmasin):
`opened_month` = `users.created_at`, Toshkent vaqti bilan `YYYY-MM`; `ref` va `<id>` — 16 tasodifiy bayt base64url;
`match_code` 10–99, botdagi qolgan ikki son undan farqli tasodifiy; "bo'sh hisob" = `canMergeInto` dagi shartlar
(`AccountLinkingService.php:141-154`: buyurtma, manzil, balans, shikoyat, baho, taklif yo'q); H4 push'i hisobning boshqa,
yopilmagan, push tokeni bor `customer_mobile` qurilmalariga mavjud `PushSender::send` bilan; "ilova sessiyasi" =
access token `customer_mobile` turidagi qurilmaga bog'langan (`personal_access_tokens.device_id`).

| Kod | Ish | Fayl maydoni (aniq) | Avval yiqiladigan test |
|---|---|---|---|
| **C0-F** | **Shartnoma va fiksturalar** (yolg'iz, birinchi). (1) `config/customer_app.php` — 6.1 jadvalidagi hamma kalit. (2) `routes/api_customer.php` — 6.1 ning 1–10-yo'llari aynan yozilgan himoya bilan; `app/config` to'liq ishlaydi, qolgan to'qqiztasi FormRequest validatsiyasi + 501 `not_implemented`. (3) `EnsureCustomerAppEnabled` middleware: sozlama o'chiq → 403 `customer_app_off` (`app/config` dan tashqari hamma yangi yo'lda). (4) `CustomerAppServiceProvider` (sozlamani yuklaydi) va uni ro'yxatga olish. (5) Hovuz xaritasi: `GET /api/v1/app/config` va `GET /api/v1/checkout/attempts/*` → `market`; `auth/phone/approval*`, `auth/phone/claim`, `me/*` → `default`. (6) Fiksturalar (pastda). **Mavjud `send-code`, `verify`, `select-account`, `/phone/verify-code` kodiga tegmaydi** — ularning yangi shakllari faqat fikstura sifatida muzlaydi, kodini C0-S1 yozadi | `backend/routes/api_customer.php` (yangi), `backend/routes/api.php` (**bitta `require` qatori**, `api_access.php` dan keyin), `backend/config/customer_app.php` (yangi), `backend/app/Domain/CustomerApp/CustomerAppServiceProvider.php` (yangi), `backend/bootstrap/providers.php` (**bitta qator**), `backend/app/Domain/CustomerApp/Http/{AppConfigController,EnsureCustomerAppEnabled,NotImplemented}.php` va `Http/Requests/*.php` (yangi), `backend/docker/nginx.conf` (yangi prefikslar uchun `map` qatorlari), `backend/tests/Feature/FpmPoolRoutingTest.php` (qarorlar ro'yxatiga qatorlar), `backend/tests/Feature/Tenancy/routes.php` (`not_tenant` ga 10 yo'l, sabab bilan), `packages/api-spec/fixtures/customer/**` (yangi), `backend/tests/Feature/CustomerApp/{CustomerContractTest,AppConfigTest}.php`. **Tegmaydi**: `openapi.json`, `docs/API.md`, `schema.d.ts` (C0-I1), kirish kontrollerlari, `app/Domain/Account/**` (C0-S3) | `CustomerContractTest` (bugun: fayllar yo'q → qizil): pastdagi ro'yxatdagi **har fikstura fayli bor**, to'g'ri JSON, `{success, message, data}` qobig'ida va `data.reason` 6.1 dagi kodga teng; sozlama yoqiq: 2–10-yo'llar to'g'ri tana bilan 501, noto'g'ri tana bilan 422 (masalan `answer: "maybe"`, `new_phone: "123"`, `approval_token` yo'q); tokensiz 5–10 → 401; sozlama o'chiq: 2–10 → 403 `customer_app_off`. `AppConfigTest`: sarlavhasiz `ok`; `0.9.0` va `min_version 1.0.0` → `outdated`; `1.0.0` → `ok`; buzuq sarlavha → `ok`; sozlama o'chiq → 200 va `enabled: false`; javob fiksturaga teng; `links` to'rt manzil. `FpmPoolRoutingTest` va `CrossTenantRouteTest` yangi yo'llar bilan yashil; Mini App, kuryer, hamkor kirish testlari o'zgarishsiz |
| **C0-S1** | **Hisob va kirish** (3.1, 6.1). (1) `PHONE_VIA_TELEGRAM`; nomzodlar (H2, H5 180 kun, eskirgan isbotni olish). (2) `verify` va `select-account` mijoz tarmog'i: `device_required`, `customer_app_off`, H2a–H2e, 200/202/409; mavjud `phone_linked_to_several_accounts` mijoz tarmog'idan yo'qoladi. (3) `send-code` `client = customer_mobile`: notanish chelaklar, jim javob, ikkala tur ham `sendAfterResponse`. (4) `SignInApproval` (token, son, uchta tugma, chegaralar, 24 soatlik qurilma to'sig'i, bitta ochiq so'rov, maqsad `sign_in`\|`phone_change`). (5) `AccountClaim` (`claim_token`, `mine`\|`not_mine`, `approval/decline`): yangi hisob, isbot ko'chishi, Telegram xabari. (6) `KnownDevices` (`device_account_links`). (7) `SignInNotice` (jadval, bot xabari, push mavjud `PushSender::send` bilan, `GET`/`answer`, `not_me` = `TokenService::revokeAppSessions` + hamma qurilmani unutish), `customer-app:prune` buyrug'i. (8) `PhoneChange` (uch yo'l) va `/phone/verify-code` dagi `use_phone_change`, isbotni bo'sh Telegram'siz hisobdan qaytarib olish, raqam o'zgarganda boshqa ilova sessiyalarini yopish. (9) Tekshiruvchi hisobi (`is_app_review`). (10) `customer:change-phone` buyrug'i. (11) 501 larni to'ldirish: 6.1 ning 2–9-yo'llari. **Oxirgi, alohida commit (K1-S2 merge bo'lgach yoki koordinator ruxsati bilan)**: `linkContact` (H1, H1a, isbotni yangilash) va `apv:`, `nme:` tugmalari | `backend/app/Domain/CustomerApp/Identity/**` (yangi: `SignInApproval`, `AccountClaim`, `KnownDevices`, `SignInNotice`, `PhoneChange`, `UnknownPhoneSms`, `ReviewAccount`, `Http/*Controller.php`, `Console/{PruneCustomerApp,ChangeCustomerPhone}.php`), `backend/routes/api_customer.php` (**faqat** 2–9-yo'llarning kontroller nomi; yo'l, himoya o'zgarmaydi), `backend/app/Services/Auth/{AccountLinkingService,PhoneOtpService}.php`, `backend/app/Http/Controllers/Api/V1/Auth/{PhoneLoginController,PhoneVerificationController}.php`, `backend/app/Models/User.php` (**faqat** `PHONE_VIA_TELEGRAM` konstantasi, `is_app_review` ni `$hidden` va `casts` ga), `backend/database/migrations/*_customer_identity_*` (5-bo'lim: `device_account_links`, `sign_in_notices`, `users.is_app_review`), `backend/tests/Feature/Auth/CustomerApp/**` (yangi), mavjud testlarning mijoz tarmog'i (`backend/tests/Feature/{AuthAccountLinkingTest,AuthRefreshTokenTest,AuthSuperadminControlCenterTest}.php`, `tests/Feature/SecurityAudit/PhoneLoginEnumerationTest.php`: `device` va sozlama qo'shiladi yoki yangi kutilgan javob yoziladi; `account: staff` qismlariga tegilmaydi). **Oxirgi commit**: `backend/app/Services/Telegram/{TelegramMessageHandler,TelegramCallbackHandler}.php`. **Tegmaydi**: `TokenService`, `app/Services/Push/**`, `app/Services/Notifications/**` (faqat chaqiradi), `config/**`, `routes/api.php`, `routes/api_access.php`, `routes/console.php`, `AuthenticateTelegramUserAction`, `app/Domain/Account/**` | Hammasi bugun qizil. **Kirish**: (1) qurilmasiz yoki boshqa turdagi qurilma bilan mijoz `verify` → 422 `device_required`, token yo'q (bugun: 200 va token); (2) sozlama o'chiq → 403 `customer_app_off` va kod sarflanmagan; (3) nomzod yo'q → 200, yangi mijoz, `sms` isbot, qurilma tanish; (4) **B2**: Telegram'li hisob, yangi qurilma → 202 `approval_required`, javobda `user`, token, ism, balans, `opened_month` yo'q; (5) to'g'ri son → `approval` `approved` + `claim_token`; noto'g'ri son yoki `n` → 410 `approval_denied`; boshqa Telegram hisobidan bosilgan tugma hech narsani o'zgartirmaydi; ikkinchi `approved` o'qish 410; muddat o'tgan 410; (6) `claim mine` → 200 mavjud hisob, qurilma tanish, isbot `sms` hozir, `sign_in_notices` qatori; `claim` ikkinchi marta 410; (7) `claim not_mine` va `approval/decline` → 200 yangi bo'sh hisob, eski hisobda isbot yo'q, buyurtma va `telegram_id` joyida, eski Telegram'ga "isbot ko'chdi" xabari; `decline` darhol ishlaydi (kutish yo'q); (8) Telegram'siz hisob, yangi qurilma → 202 `existing_account`, javobda faqat `claim_token`, `opened_month`, `expires_in`; tanish qurilma → 200; (9) Telegram'siz, isbot 181 kunlik → yangi hisob va eski qatorda isbot olingan; 179 kunlik → `existing_account`; **token yangilash `phone_verified_at` ni o'zgartirmaydi**; Telegram'li hisob 400 kunlik isbot bilan ham nomzod; (10) ikki nomzod → 409 + `accounts[{ref, opened_month}]`, `ref` bilan tanlov 200/202, begona yoki eskirgan `ref` 422; (11) xodim va platforma qatori hech qachon nomzod emas; `account: staff` testlari o'zgarishsiz. **Tasdiq chegaralari**: (12) soatiga 4-so'rovda bot xabari yo'q, javob o'sha 202; kuniga 6-sida ham; (13) yangi so'rov eskisini bekor qiladi, eski token 410; (14) rad etilgan qurilma 24 soat ichida xabar yubortira olmaydi, javob o'sha 202. **SMS**: (15) `client` siz — bugungi xatti-harakat; (16) `client = customer_mobile`: notanish raqam 200 va SMS javobdan keyin navbatda; isbotli raqam ham shunday; kunlik chelak, daqiqalik chelak, manzil chegarasi tugaganda 200 va SMS yo'q, **hech qachon 429 emas**; notanish va isbotli raqam javoblari (holat, tana, sarlavhalar) bir xil; (17) tekshiruv raqami: SMS yo'q, byudjet sarflanmaydi. **Xabar va "Bu men emas"**: (18) `GET /me/sign-in-notice` yangi qurilmaning o'ziga `null`, boshqasiga xabar; `answer me` → yopiladi; `answer not_me` → hamma ilova sessiyasi 401, `device_account_links` hammasi yopilgan, Mini App tokeni ishlaydi, **qulf yo'q**: SMS bilan qayta kirsa H2c/H2d dan o'tadi; begona id 404; ikkinchi javob 409. **Raqamni almashtirish**: (19) ilova sessiyasidan `/phone/verify-code` boshqa raqam bilan → 403 `use_phone_change`, o'sha raqam bilan → isbot yangilanadi; Mini App sessiyasidan bugungidek; (20) Telegram'siz: `phone-change` → `old_phone`; eski raqam kodisiz `finish` → 409 `not_proved`; to'g'ri oqim → raqam o'zgargan, boshqa sessiyalar 401; yangi raqam boshqada isbotli → 409 `phone_taken` faqat `finish` da; (21) Telegram'li: `method telegram`, noto'g'ri son → 410 `change_denied`; (22) Mini App tokeni bilan `phone-change` → 403 `not_app_session`. **Isbot qaytishi**: (23) Mini App'da SMS tasdiqlash: boshqa egasi bo'sh va Telegram'siz → isbot ko'chadi va uning sessiyalari yopiladi; bo'sh emas → 409 (bugungidek). **Tekshiruvchi**: (24) o'chiq → oddiy kod tekshiruvi; yoqiq → shu raqam va kod 200, `is_app_review` hisob, Telegram'siz; shu raqam oddiy mijozda bo'lsa → kod ishlamaydi (422) va jurnalda ogohlantirish; boshqa raqam bilan shu kod ishlamaydi. **Buyruqlar**: (25) `customer:change-phone`: audit yozuvi, sessiyalar yopilgan, isbotli band raqam rad; `customer-app:prune` 31 kunlik xabarni o'chiradi. **Oxirgi commit**: (26) **B1**: ilovada SMS bilan ochilgan hisob raqamini boshqa Telegram hisobi kontakt qilib yuboradi → hech narsa bog'lanmaydi, ilova hisobida `telegram_id` yo'q, yuborgan qatorda isbot yo'q; (27) kontakt `sms` isbotli raqamni o'zgartirmaydi; bo'sh raqamda o'z qatoriga `telegram` isbotini qo'yadi; qayta ulashsa `phone_verified_at` yangilanadi; (28) `apv:` va `nme:` tugmalari boshqa `from.id` dan e'tiborsiz; mavjud buyurtma tugmalari va nasiya tugmasi testlari o'zgarishsiz. (29) sozlama o'chiq: Mini App, hamkor va kuryer kirish testlari o'zgarishsiz yashil |
| **C0-S3** | Hisobni o'chirish (3.1): so'rov, kutish holati va yozuvlarni rad etuvchi middleware, bekor qilish, kunlik bajaruvchi, o'chirgich va `AccountErasureInventoryTest`, keshbek `forfeit` yozuvi **bajarishda**, `erased_account_markers` (yozish, o'qish, tozalash; **tekshiruv 5: `telegram_hmac` ustuni, `leaveFor` Telegram id xeshini ham yozadi, `applyTo` raqam yoki Telegram id bo'yicha topadi**), veb-sahifa; 501 larni to'ldirish (`/me/deletion*`) | `app/Domain/Account/Deletion/**` (yangi: `AccountDeletion`, `AccountEraser`, `ErasedAccountMarkers`, `ErasePendingAccounts` ishi, `RefuseWhilePendingDeletion` middleware), `database/migrations/*_account_deletion_*`, `tests/Feature/Account/Deletion/**`, `infra/landing/site/**` (sahifa va tarjimalar), `infra/landing/tests/check.mjs` (yangi sahifa ro'yxatga). **Tegmaydi**: kirish kontrollerlari, `AccountLinkingService`, `routes/*` (ulash C0-I1 da) | faol buyurtma bilan 409; so'rovdan keyin sessiyalar yopilgan, `GET /me/deletion` `pending`; kutishda middleware ostidagi yozuv 409 `deletion_pending`, o'qish 200; bekor qilingach balans **o'zgarmagan**; 14-kuni: ism, raqam, Telegram, manzil, qurilma yo'q, buyurtma va sharh joyida, `forfeit` yozuvi aynan shu paytda va keshbek solishtiruvi farqi 0; qarzli hisob o'chirilgach belgi bor, `ErasedAccountMarkers::applyTo` yangi hisobga qarzni va naqd taqiqini qaytaradi; belgi muddatidan keyin o'chadi; belgida ochiq raqam yo'q; xodim hisobi 409; **o'chirilgan Telegram'li hisob o'sha Telegram id bilan qayta kirsa (raqam isbotlamasdan) naqd taqiqi va qarz qaytadi**; ro'yxatga kirmagan yangi ustun `AccountErasureInventoryTest` ni yiqitadi |
| **C0-L** | `links.rizqim.uz`: statik sahifa `/p` (`/s` va `/o` qisqartirildi), `assetlinks.json` shabloni (barmoq izlari muhitdan), nginx (`Referrer-Policy: no-referrer`) | `infra/links/**` (yangi). **Tegmaydi**: `infra/edge`, compose (C0-I1 da) | `infra/links/tests/check.mjs`: har yo'l 200; `assetlinks.json` to'g'ri JSON, barmoq izi bo'sh bo'lsa yig'ilish yiqiladi; sahifalarda tashqi skript yo'q; `/p/` sahifasi ilovani **`intent:` havolasi bilan, bizning paket nomi ko'rsatilgan holda** ochadi (boshqa ilova `rizqim://` ni egallab ololmasin) va "Ilovaga qaytish" tugmasini ko'rsatadi; uuid shakli tekshiriladi |
| **C0-I1** | Ulash (integrator, yolg'iz): kirish javoblariga `deletion` maydoni; `ErasedAccountMarkers::applyTo` chaqiruvlari (har biri bitta qator): SMS bilan kirish va `claim`, `AuthenticateTelegramUserAction` (Telegram id bo'yicha), `linkContact`; C0-S3 yo'l fayli va provayderini ulash; `ErasureInventory` ga `device_account_links`, `sign_in_notices`, `users.is_app_review`; `customer-app:prune` ni jadvalga, middleware'ni yo'llarga ulash, `routes/console.php` (kunlik ish), `infra/edge` va compose (bitta ulanish), yopiq dunyo ro'yxatlari, `openapi.json`, `schema.d.ts`, `docs/API.md`, `docs/AUTH.md` | yuqoridagi umumiy fayllar | kutishdagi hisob `verify` va `/auth/telegram` javobida `deletion.state = pending` ni oladi va `POST /orders` 409; o'chirib qayta ro'yxatdan o'tgan qarzli raqam qarzi bilan ochiladi; 5-bo'lim tekshiruvlari yashil |
| **C1-E** | **Tajriba (birinchi qator, tashlab yuboriladigan qobiq)**: Capacitor loyihasi bugungi Mini App to'plamini **manbasiga tegmasdan** ochadi (yig'ilgan `dist` nusxasiga `telegram-web-app.js` o'rniga soxta Telegram obyekti qo'yiladi — e2e dagi usul, `e2e/fixtures.ts`; sinov serveri: ishlab chiquvchi muhiti) va alohida sinov sahifasi (kirish, Keystore, Custom Tab qaytishi, push, joylashuv). 3.10 dagi E1–E18 ni tekshiradi (ikkinchi tekshiruv qo'shgan: CSP va ko'prik, 304 keshi, Reverb, yangilash paytida o'ldirish, bashoratli "orqaga", yangilash tokeni JavaScript'ga chiqmasligi, WebView versiyalari ulushi), tezlikni o'lchaydi va 3.10 dagi **qizil chiziq** bo'yicha hukm yozadi; paket versiyalarini tanlaydi; kirish uchun `spike/` ichida kichik soxta server | `customer/mobile/spike/**` (yangi; reliz loyihasi emas), `docs/CUSTOMER_APP_SPIKE.md`. **Tegmaydi**: `customer/miniapp/**`, `ci.yml`, server | Bu qator testi — natija jadvali: E1–E18 har biri "tasdiqlandi / rad etildi / bloklangan" va o'lchov bilan; emulyatorda avtomatik qism (`spike/check.sh`): APK yig'iladi, ochiladi, sinov sahifasi "kirish → o'ldirish → qayta ochish: sessiya joyida" va `rizqim://pay/x` qabul qilinishini ko'rsatadi. Telefon o'lchovi odam tomonidan (17-bo'lim) |
| **C1-W1** | **Platforma adapteri (xatti-harakat o'zgarmaydigan refaktor)**: `src/platform/types.ts` (3.2 a'zolari, muzlaydi), `src/platform/telegram/**` (bugungi kod ko'chiriladi), `src/platform/app/**` (hamma a'zo zaxira bilan: hech narsa qilmaydi yoki mavjud zaxirani ishlatadi; kirish darvozasi "hali yo'q" ekrani), yig'ish rejimi `--mode app` → `dist-app` (Telegram tegi va xodim yo'llari yo'q, CSP meta), tarjima qo'shimchalari uchun ulanish (`src/i18n/extra/*.ts`, har qator o'z fayli), Playwright `app` loyihasi va `e2e/app/fakeNative.ts`, CI tekshiruv skriptlari; **umumiy ilgaklar imzosi** (`src/platform/hooks.ts`, 3.2: `usePullToRefresh`, `useKeyboard`, `useOffline`, `useBackLayer`, `useResumeRefresh`; ikkala yig'ilishda bo'sh amalga oshirish bilan); `tg` eksporti `src/platform/telegram` ichiga ko'chadi | `customer/miniapp/src/platform/**` (yangi), `src/lib/{telegram,twa,session,userStorage,launch,launchStart,openMap}.ts`, `src/hooks/{useTelegramAuth,useTelegramBackButton,useMainButton}.ts`, `src/services/api.ts` (faqat 401 da `platform.renew()`), `src/App.tsx` (darvoza va yo'llar adapterdan), `src/main.tsx`, `src/i18n/**` (yangi), `index.html`, `vite.config.ts`, `package.json`, `playwright.config.ts`, `e2e/app/**` (yangi), `scripts/check-platform-boundary.mjs` (yangi), `src/platform/hooks.ts` va `src/platform/{telegram,app}/appHooks.ts` (yangi, faqat imzolar). `components/map/MapPicker.tsx:72-73`, `Cart.tsx:711-712`, `CustomerProfile.tsx:544-545`, `Feedback.tsx:22`, `languageStore.ts:974` dagi to'g'ridan-to'g'ri chaqiruvlar: **bitta qatorli almashtirish** (`platform.…`), boshqa hech narsa. **Tegmaydi**: `@rizqim/staff`, xodim sahifalari, server | (1) mavjud 118 test fayli va 20 e2e **bir satri o'zgarmasdan** yashil (Telegram xatti-harakati); (2) `check-platform-boundary`: `src/platform` dan tashqarida `window.Telegram`, `@twa-dev/sdk`, `@capacitor/`, **`tg` yoki `WebApp` importi** topilsa yiqiladi (bugun: 18 faylda bor → qizil; tekshiruvning o'z testi: `tg.openLink` chaqiradigan namuna fayl uni yiqitadi); (3) Telegram to'plamida `@capacitor` satri, ilova to'plamida `telegram-web-app.js`, `@twa-dev` va xodim sahifalari bo'laklari yo'q; (4) Playwright `app`: ilova yig'ilishi brauzerda ochiladi va `OnlyTelegramBlocker` o'rniga kirish darvozasi ko'rinadi; (5) ilova to'plamining boshlang'ich JS'i Telegram to'plaminikidan katta emas; (6) **merge'dan oldin haqiqiy Telegram'da qo'lda o'tish** (Android, iPhone, kompyuter; ro'yxat 3.2 da), natija PR tavsifida |

**C0-F fiksturalari** (`packages/api-spec/fixtures/customer/`; har fayl bitta to'liq javob tanasi):
`app-config.ok.json`, `app-config.outdated.json`; `send-code.200.json`; `verify.200.new.json`, `verify.200.known.json`,
`verify.202.approval_required.json`, `verify.202.existing_account.json`, `verify.409.account_selection_required.json`,
`verify.422.device_required.json`, `verify.403.customer_app_off.json`, `verify.422.code.json`, `verify.422.code_expired.json`,
`verify.403.platform_account.json`; `select-account.422.selection_invalid.json`; `approval.200.pending.json`,
`approval.200.approved.json`, `approval.410.denied.json`, `approval.410.expired.json`; `decline.200.json`;
`claim.200.mine.json`, `claim.200.not_mine.json`, `claim.410.expired.json`; `sign-in-notice.200.none.json`,
`sign-in-notice.200.notice.json`, `sign-in-notice-answer.200.json`, `sign-in-notice-answer.404.json`,
`sign-in-notice-answer.409.json`; `phone-change.200.old_phone.json`, `phone-change.200.telegram.json`,
`phone-change.403.not_app_session.json`, `phone-change.422.same_phone.json`; `phone-change-prove.200.pending.json`,
`phone-change-prove.200.proved.json`, `phone-change-prove.422.code_invalid.json`, `phone-change-prove.410.denied.json`,
`phone-change-prove.410.expired.json`; `phone-change-finish.200.json`, `phone-change-finish.409.not_proved.json`,
`phone-change-finish.409.phone_taken.json`; `phone-verify-code.403.use_phone_change.json`;
`deletion.get.none.json`, `deletion.get.pending.json`, `deletion.post.pending.json`, `deletion.cancel.json`,
`deletion.409.active_orders.json`, `deletion.422.keshbek_confirmation_required.json`, `write.409.deletion_pending.json`;
`attempts.200.placed.json`, `attempts.200.in_progress.json`, `attempts.404.json`; `error.501.json`, `error.401.json`.
Namuna qiymatlar: telefon `+998901234567`, tokenlar `"<token>"` ko'rinishida (haqiqiy sir yo'q), vaqtlar `2027-01-15T10:00:00Z`.

Qaytarish: sozlama o'chiq; migratsiyalar faqat qo'shadi. `telegram` isboti sozlamadan qat'i nazar yoziladi (zararsiz:
unga tayangan kirish faqat sozlama yoqiq bo'lganda ishlaydi). C1-W1 — toza refaktor, bitta commit bilan qaytariladi.
C1-E hech narsaga ulanmagan.

**C0-S3 dizaynida bitta nuqson topildi va tuzatildi (ikkinchi tekshiruv, 5)**: belgi faqat raqam bilan kalitlangan edi —
o'sha Telegram hisobi bilan qaytgan va raqam isbotlamagan Mini App mijozi toza qator olardi. Qo'shildi:
`erased_account_markers.telegram_hmac` (5-bo'lim), `leaveFor` Telegram id xeshini ham yozadi, `applyTo` ikkala kalit
bo'yicha topadi; chaqiruvlarni C0-I1 ulaydi. Qolgani o'zgarmadi.

### 2-to'lqin

C1-W1 dan keyin `src/platform/types.ts` muzlagan; har qator faqat o'z papkasida. Yangi matn kalitlari: har qator o'z
`src/i18n/extra/<qator>.ts` faylida (uz, ru, en), `store/languageStore.ts` ga hech kim tegmaydi.

| Kod | Ish | Fayl maydoni (aniq) | Avval yiqiladigan test |
|---|---|---|---|
| C1-W2 | **Kirish va sessiya (ilova)**: kirish ekranlari (raqam, kod, Telegram tasdig'ini kutish va son, "oldin ochilgan hisob: meniki / meniki emas", hisob tanlash, ism; 3.9), sessiya native plagin orqali (JavaScript'da faqat access token), bir vaqtda bitta yangilash, chiqish (**har doim tanada `refresh_token` bilan**: access token tugagan yoki yo'q bo'lsa ham `POST /auth/logout` shu sessiyani yopadi va qurilmani unutadi, javob har doim bir xil 200; 7/n1), ilova nom maydoni, `device.uuid`, kutishdagi o'chirish va `outdated` darvozalari, H4 xabari oynasi (`sign-in-notice`), isbotni qayta tasdiqlash taklifi (150 kun) va majburiy ekrani (180 kun), tizim tili | `src/platform/app/{session,signin,storage,gate}/**`, `src/features/signin/**` (yangi), `src/i18n/extra/signin.ts`, `e2e/app/signin.spec.ts` | Playwright `app` (fiksturalardan soxta server): 200 → bosh sahifa; **202 `approval_required` → tasdiq ekrani, sahifada hisob ma'lumoti yo'q**; `approved` → "oldin ochilgan hisob" ekrani (DOM da faqat oy va yil); `mine` → kiradi, `not_mine` → yangi hisob; "kira olmayman" darhol bor → yangi hisob; 410 muddati o'tgan; 409 tanlov; 429; `customer_app_off`; soxta ko'prik javobida `refresh_token` JavaScript'ga yetmaydi; xabar oynasi `not_me` → kirish ekrani; 151 kunlik isbot → taklif, 181 kunlik → majburiy ekran; ikki parallel 401 → bitta `/auth/refresh`; refresh 401 → kirish ekrani va saqlash toza; chiqishdan keyin oldingi odamning savati yo'q; `localStorage` va JavaScript xotirasida refresh token yo'q |
| C1-W3 | **Ilova qobig'i xulqi** (3.9 A): "orqaga" tartibi (oyna → sahifa → yorliq → fon), aylantirish joyini tiklash (I+T), pastga tortib yangilash, aloqa tasmasi, fondan qaytishda yangilash, klaviatura ochiqligida pastki panel, xiralashtirishsiz pastki panel, bosish chaqnashini o'chirish, bosish o'lchami tekshiruvi; `src/platform/app/appHooks.ts` dagi imzolarni to'ldirish (3.2; imzolar va `src/platform/hooks.ts` o'zgarmaydi) | `src/features/appshell/**` (yangi), `src/platform/app/appHooks.ts`, `src/components/navigation/**`, `src/components/ui/{BottomDock,PageHeader,Dialog,DialogHost,MainButtonHost}.tsx`, `src/index.css`, `src/lib/queryClient.ts`, `src/i18n/extra/appshell.ts`, `e2e/app/shell.spec.ts`, `e2e/scroll-restore.spec.ts` | "orqaga" holatlar jadvali (birlik); do'konlar ro'yxatida pastga → do'kon → orqaga: o'sha joy (**ikkala yig'ilishda**); tortish → so'rov (faqat ilova; Telegram yig'ilishida ishlovchi yo'q); `offline` → tasma, sahifa ko'rinadi, yozuvchi tugmalar o'chiq; 6 daqiqa fondan keyin buyurtmalar va menyu qayta o'qiladi (soxta soat); mijoz sahifalarida 44×44 dan kichik bosiladigan element yo'q; shrift 130% da gorizontal aylantirish yo'q; mavjud `safe-area` e2e o'zgarishsiz |
| C1-W4 | **Katalog ekranlari** (3.9 B): bosh sahifa, do'konlar, kategoriya, do'kon va menyu, taom varag'i — skelet, `content-visibility`, rasm (`decoding`, tartib siljishisiz), varaqni surib yopish (faqat ilovada), qidiruv klaviaturasi, chiplar chetida bo'sh joy, qotirilgan `aria-label` lar tarjimaga | `src/pages/{Home,Stores,CategoryDetail,StoreRanking,StoreDetail}.tsx`, `src/components/{ProductSheet,HeroPromoSlider}.tsx`, `src/components/catalog/{ProductCard,StoreCard,StoreLogo,SearchField,FavoriteButton,QuantityStepper,ModifierGroupField,ComboSlotField,SoldOutBadge,NotificationBell}.tsx`, `src/components/ui/ProductImage.tsx`, `src/i18n/extra/catalog.ts`, `e2e/app/catalog.spec.ts` | sekin tarmoqda ro'yxat sakramaydi (tartib siljishi 0); "orqaga" ochiq varaqni yopadi, sahifani emas; varaq surib yopiladi; axe: katalog sahifalarida jiddiy xato 0; mavjud `marketplace`, `menu`, `combo-pickup` e2e **ikkala yig'ilishda** yashil |
| C1-W5 | **Savat, tasdiq, profil, shikoyat, bildirishnomalar, xato ekranlari** (3.9 B): urinishni tiklash (`attempts/{key}`, ikkala yig'ilishda), to'lovni `platform.openPayment` bilan ochish va qaytishda qayta o'qish, bildirishnoma ruxsatini birinchi buyurtmadan keyin so'rash, klaviatura (promo, izoh, shikoyat), profil: chiqish, raqamni o'zgartirish (`/me/phone-change*`), do'st taklifi havolasi tashqarida, versiya, **hisobni o'chirish va kutish ekrani (ikkala yig'ilishda)**, "Telefon orqali kirishni yoqish" (Telegram), ilova uchun xato matnlari | `src/pages/{Cart,Success,CustomerProfile,Complaints,Notifications}.tsx`, `src/components/{Feedback,PhoneVerificationModal,ConsentNotice,CancelDialogs}.tsx`, `src/components/catalog/{OrderPlaced,PickupTimePicker,DeliveryQuoteNote,ReplaceCartDialog}.tsx`, `src/lib/{idempotency,orderPayment}.ts`, `src/features/account-deletion/**` (yangi), `src/i18n/extra/checkout.ts`, `e2e/app/checkout.spec.ts`, `e2e/account-deletion.spec.ts` | **commit'dan keyin uzilgan `POST /orders`**: qayta ochilganda `attempts/{key}` → `placed` → bitta buyurtma, yangi kalit yuborilmaydi (bugun: yo'l yo'q, test qizil); 404 → "yuborilmadi", savat joyida; `browserFinished` → buyurtmalar so'rovi; ruxsat so'rovi faqat birinchi buyurtmadan keyin va rad etilganda oqim davom etadi; o'chirish: keshbek bor → ogohlantirish, tasdiq → kutish ekrani, bekor qilish (ikkala yig'ilish); mavjud `customer-order`, `consent` e2e ikkala yig'ilishda |
| C1-W6 | **Buyurtmalar va xarita** (**K1-W va K3-W merge bo'lgach**: ular shu fayllarga tegadi): buyurtmalarda tortib yangilash va push'dan aniq buyurtma; xarita tanlagichida imo-ishoralar, "orqaga", joylashuv ruxsati tartibi; "do'kon yo'q" ekranidagi izoh | `src/pages/Orders.tsx`, `src/components/{OrderListParts,OrderReceipts}.tsx`, `src/components/map/**`, `src/features/address/**`, `src/i18n/extra/orders.ts`, `e2e/app/orders-map.spec.ts` | push yuki → `/orders` da o'sha buyurtma ochiq; joylashuv rad etilsa qo'lda tanlash ishlaydi va sabab matni ko'rinadi; tanlagich ochiq paytda "orqaga" uni yopadi; mavjud `address-map`, `customer-history`, `customer-cancel`, `customer-receipts`, `slow-orders`, `out-of-area-pickup` e2e ikkala yig'ilishda |
| C1-N | **Native qobiq va ko'priklar** (tajriba natijasi bo'yicha): haqiqiy Capacitor loyihasi (`appId`, belgi, splash, mavzu, `minSdk 26`, `targetSdk 36`, `minWebViewVersion` + `server.errorPath` sahifasi, `allowBackup=false` + `dataExtractionRules`, faqat tik yo'nalish, chetdan-chetga, klaviatura (C1-E hukmi bo'yicha), intent filtrlari `links.rizqim.uz/p` va `rizqim://pay`, manifestda standart bildirishnoma kanali), **sessiya plagini** (Keystore; token beradigan chaqiruvlar va yangilash native tomonda, `refresh_token` JavaScript'ga chiqmaydi), ko'priklar: push (ruxsat, token → qurilma yozuvi, kanal `orders`, bosilganda yo'l; Google xizmatlarisiz jim), Custom Tab va qaytish, havola, "orqaga" hodisasi, tizim paneli rangi, yangilanish darvozasi; yig'ish va tekshiruv skriptlari | `customer/mobile/**` (`spike/` o'chiriladi), `customer/miniapp/src/platform/app/native/**`, `customer/mobile/scripts/{build,check-size,check-manifest,check-versions}.sh`. `ci.yml` ga **tegmaydi** (C1-I) | `platform/app/native` birlik testlari (soxta Capacitor bilan): push yuki → yo'l (`order_updates` → buyurtma, `new_device_sign_in` → kirish xabari oynasi, `phone_proof_shared` → profil, notanish `type` → bosh sahifa; docs/PUSH.md, 5-bo'lim); noma'lum yoki begona havola → bosh sahifa; `rizqim://pay/<uuid>` faqat qayta o'qishni chaqiradi; token yangilansa `POST /devices` qayta; `check-manifest`: ruxsatlar ro'yxati aynan 3.7 dagidek, `allowBackup=false`, `dataExtractionRules` bor, tik yo'nalish, `server.url` yo'q, `server.errorPath` bor, `debuggable` yo'q (boshqacha bo'lsa qizil); sessiya plagini testi (Android birlik): javobdan `refresh_token` olib tashlangan; `check-size`: reliz APK > 25 MB qizil; `check-versions`: `versionCode` oldingi tegdan katta, `@capacitor/core` ikki `package.json` da bir xil |
| C0-S2 | **Buyurtma (server, K1-S2 merge bo'lgach, pul kodida yolg'iz)**: `idempotency_keys.resource_id` va `GET /checkout/attempts/{key}`; `mobile` da majburiy kalit (UUID) va `expected_total`; qaytish manzili buyurtma kanali bo'yicha; `mobile` → `telegram` menyusi; `new_device_hold`; belgi bo'yicha naqd taqiqi (`ErasedAccountMarkers`); tekshiruv hisobi buyurtma bera olmaydi (409 `review_account`) | `app/Services/Idempotency/IdempotencyService.php` (`markApplied`), migratsiya, `app/Domain/CustomerApp/Http/**` (`attempts` 501 ni to'ldirish), `app/Http/Controllers/Api/V1/Order/OrderController.php` (faqat `mobile` tekshiruvi), `app/Actions/Order/CreateOrderAction.php` (ikki shart), `app/Services/Payment/PaymentProviderSwitch.php` (`orderReturnUrl`), `app/Services/Order/PaymentLinkService.php` (bitta chaqiruv), `app/Services/Catalog/ChannelMenu.php`, testlar. **Tegmaydi**: `OrderStatusService.php` | **commit'dan keyin o'ldirilgan so'rov**: `attempts/{key}` `placed` va o'sha buyurtmani qaytaradi (bugun: 24 soat 409); joylanmagan 404, begona kalit 404; `mobile`: kalitsiz yoki UUID bo'lmagan kalit 400, `expected_total` siz 422, Mini App so'rovi o'zgarishsiz 201; qaytish manzili `mobile` va `telegram` buyurtmada har xil; `telegram` da yashirilgan taom `mobile` da ham yo'q, narx va `preview` jami bir xil; yangi qurilmada 24 soat ichida keshbek bilan to'lov rad, 25-soatda o'tadi; `is_app_review` hisob `POST /orders` → 409 `review_account`, `preview` ishlaydi; mavjud checkout va to'lov testlari o'zgarishsiz yashil |
| C1-I | **Ulash (integrator, yolg'iz)**: `ci.yml` ga `customer-app` ishi (Mini App `--mode app` yig'ilishi, `check-platform-boundary`, Playwright `app`, Capacitor sinxronlash, reliz APK, uchta `check-*`), `release-customer.yml`, to'liq e2e ikkala yig'ilishda, axe, hujjatlar (`docs/CUSTOMER_APP.md`, `customer/mobile/README.md`, `docs/API.md`, `docs/PUSH.md`), `.env.example` (CORS, Reverb kelib chiqishi) | `.github/workflows/**`, `docs/**`, `customer/mobile/README.md`, `backend/.env.example` | CI: Telegram yig'ilishi testlari o'zgarishsiz; `app` loyihasi: kirish → katalog → savat → buyurtma → to'lovdan qaytish → buyurtmalar → o'chirish, hammasi soxta server va soxta ko'prik bilan; APK yig'iladi |

### 3-to'lqin

| Kod | Ish | Fayl maydoni | Tugadi mezoni |
|---|---|---|---|
| C2-T | **Telefon ro'yxati va o'lchov [TEL]**: 3.10 chegaralari va 14-bo'lim ro'yxati 3 telefonda; topilgan nuqsonlar tegishli qator egasiga | `docs/CUSTOMER_DEVICE_TEST.md` | har chegara o'lchangan; bajarilmagani uchun 3.10 zinapoyasidan qadam tanlangan va bajarilgan |
| C2-R | **Reliz**: Play ro'yxati (matn uch tilda, skrinshotlar), ma'lumot xavfsizligi shakli (yurist javobi bilan), o'chirish havolasi, **tekshiruvchilar uchun kirish**: 3.1 dagi sozlangan raqam va kod (`CUSTOMER_APP_REVIEW_*`) faqat tekshiruv davrida yoqiladi, Play Console'ga yoziladi, tekshiruvdan keyin o'chiriladi; `OPTIONS` javobi nginx'da, imzo kaliti, yopiq sinov, bosqichma-bosqich ochish, CORS va Reverb kelib chiqishi production'da | `customer/mobile/store/**`, `docs/CUSTOMER_APP_RELEASE.md` | 13-bo'lim |
| C3 | iPhone (keyin): `@capacitor/ios`, APNs, Universal Links, App Store 4.2 xavfi | `customer/mobile/ios/**` | alohida reja |

## 11. Hozir boshlasa bo'ladigan ishlar

Ikkinchi mustaqil tekshiruvdan keyin (to'siq yo'q):

1. **C0-F** — hozir (yolg'iz; umumiy fayllar: `routes/api.php` bitta qator, `bootstrap/providers.php` bitta qator,
   `backend/docker/nginx.conf`, `FpmPoolRoutingTest`, `tests/Feature/Tenancy/routes.php` — hammasi bo'sh **[T]**).
2. **C1-E**, **C1-W1**, **C0-L**, **C0-S3** — boshlangan; shu matn va ikkinchi tekshiruv bo'yicha davom etadi (C0-S3 ga
   `telegram_hmac` qo'shiladi).
3. C0-F merge bo'lgach: **C0-S1**. C0-S1 ning Telegram ishlovchilari commit'i (`app/Services/Telegram/{TelegramMessageHandler,TelegramCallbackHandler}.php`)
   K1-S2 merge bo'lgach; bu ikki fayl hozir ishchi daraxtda ochiq emas **[T]**, K1-S2 ularga tegmasligi aniq bo'lsa
   koordinator oldinroq ruxsat berishi mumkin. **Shu commit'siz B1 tuzatilmaydi va bot tasdig'i ishlamaydi**, shuning
   uchun `customer_app.enabled` u merge bo'lmaguncha hech qayerda yoqilmaydi.
4. **C0-I1** (yolg'iz).

C1-E uchun kerak (17-bo'lim): arzon Android telefon va uni ushlaydigan odam; telefondan ko'rinadigan sinov serveri;
push qismi uchun Firebase sinov loyihasi (bo'lmasa E4 "bloklangan").

## 12. Xavflar

| # | Xavf | Ehtimol | Zarar | Chora |
|---|---|---|---|---|
| 1 | Arzon telefonda WebView sekin yoki eski: ilova "sayt"dek seziladi | o'rta | katta | C1-E birinchi qator; 3.10 chegaralari va zinapoyasi; `minWebViewVersion` xabari |
| 2 | Telegram yig'ilishi tasodifan o'zgaradi | o'rta | katta | adapter chegarasi tekshiruvi; mavjud testlar o'zgarishsiz; "I" o'zgarishlar faqat `platform/app` va `features/appshell` orqali; har PR da ikkala yig'ilish e2e |
| 3 | Begona odam hisobni egallaydi (SMS ushlash, qayta sotilgan raqam) | past | juda katta | 3.1 H1–H5; C0-S1 testlari; ikki mustaqil tekshiruv. Telegram'siz hisobda insofsiz "Meniki" javobi — qolgan, ochiq aytilgan chegara |
| 4 | Ikki marta buyurtma (uzilgan so'rov, o'ldirilgan ilova) | o'rta | katta | 3.3: `attempts/{key}`, majburiy kalit; Mini App ham foyda oladi |
| 5 | To'lovdan qaytish ishlamaydi (Custom Tab, provayder ruxsat ro'yxati) | o'rta | o'rta | qaytish yo'qolishi odatiy hol: qayta o'qish, push, Telegram; C1-E da E3 |
| 6 | Refresh token o'g'irlanadi (WebView saqlashi, zaxira nusxa) | past | katta | Keystore, `allowBackup=false`, access faqat xotirada, CSP, tashqi skript yo'q |
| 7 | Play rad etadi ("faqat WebView", o'chirish sahifasi, ma'lumot shakli) | past–o'rta | o'rta | 3.7; 3.9 moslashlari (tizim "orqaga", push, havolalar, ruxsatlar); rad sababi bo'yicha tuzatish |
| 8 | App Store 4.2 (keyin) | o'rta | o'rta | iPhone alohida bosqich; 3.9 dagi native xulq shu xavfni ham kamaytiradi |
| 9 | Push kelmaydi (arzon telefon, ruxsat rad etilgan) | yuqori | past | Telegram zaxira; ilova ichida holat; profilda "Yoqish" |
| 10 | Mini App'dagi keyingi o'zgarish ilovani buzadi (yoki aksincha) | o'rta | o'rta | bitta kod, CI da ikkala yig'ilish; `release.state` bilan eski ilovani to'xtatish |
| 11 | K1-W, K3-W bilan fayl to'qnashuvi (`Orders.tsx`, `components/map`) | o'rta | past | C1-W6 ulardan keyin |
| 12 | CORS yoki Reverb kelib chiqishi production'da qo'shilmay qoladi | o'rta | o'rta | C2-R ro'yxati; ilova birinchi so'rovda tushunarli xato ko'rsatadi |
| 13 | Notanish raqamlarga SMS xarajati yoki SMS bilan hujum | o'rta | o'rta | alohida chelak 300/kun, jim javob (3.1) |
| 14 | Ochiq OSM plitkasi va ochiq Nominatim bloklanadi | o'rta | o'rta | egasi savoli (16-bo'lim); Mini App'ning ham masalasi |

## 13. Tugadi mezoni

- Bitta manba: `customer/miniapp` dan ikki yig'ilish; `src/platform` chegarasi CI da; Telegram yig'ilishining mavjud
  testlari boshidan oxirigacha o'zgarishsiz yashil.
- Telegram'siz yangi mijoz: o'rnatish → raqam → kod → ism → buyurtma (naqd va onlayn) → holat (push va ilova ichida) →
  tarix. Telegram'li mijoz: bot tasdig'i bilan o'z hisobiga, keshbek va tarixi bilan.
- 3.1 testlari (B1, B2, hisoblagichlar, 180 kun, jim javob) va o'chirish testlari yashil; `AccountErasureInventoryTest` bor.
- Uzilgan `POST /orders` dan keyin bitta buyurtma (server va mijoz testi).
- 3.9 ning har qatori testi bilan; 3.10 chegaralari eng arzon telefonda o'lchangan va bajarilgan (yoki zinapoyadan
  qabul qilingan qaror yozilgan).
- Play: yopiq sinovdan o'tgan; ma'lumot xavfsizligi shakli yurist javobi bilan; o'chirish ilovada va vebda ishlaydi.
- `customer_app.enabled` o'chiq holatda Mini App, kuryer va hamkor kirishi o'zgarmagan.

## 14. Sinov rejasi

| Qatlam | Nima | Qayerda |
|---|---|---|
| Server | 3.1 va o'chirish (C0-S1, C0-S3), urinishni tiklash va kanal (C0-S2), shartnoma fiksturalari (C0-F) | PHPUnit |
| Mini App birlik | mavjud 118 fayl (o'zgarishsiz) + adapter, kirish, qobiq xulqi, ko'priklar | Vitest |
| e2e, Telegram yig'ilishi | mavjud 20 stsenariy + aylantirishni tiklash, o'chirish | Playwright (bugungi loyiha) |
| e2e, ilova yig'ilishi | o'sha mijoz stsenariylari + `e2e/app/**` (kirish, qobiq, checkout, havola, push yuki), soxta native ko'prik va fiksturalardan soxta server; axe | Playwright `app` loyihasi |
| Yig'ish | chegaralar tekshiruvi, to'plam tarkibi, APK, manifest, hajm, versiya | CI `customer-app` |
| Telefon **[TEL]** | pastdagi ro'yxat, 3 telefon (eng arzon sinf, o'rta, Samsung yoki Xiaomi) | C1-E (birinchi qism), C2-T (to'liq) |

Telefon ro'yxati (`docs/CUSTOMER_DEVICE_TEST.md`): sovuq va iliq ochilish vaqti; kirish (SMS kodi avtomatik taklif
qilinadimi), bot tasdig'i va Telegram'dan ilovaga qaytish; ilovani o'ldirib ochish (sessiya, savat, ochiq urinish);
klaviatura (Gboard, Samsung) savat, promo, shikoyatda; "orqaga" tugmasi va imo-ishorasi har ekranda, xarita va chiplarda;
kesik, landshaft, yorug' va qorong'i, 3 tugmali va imo-ishorali navigatsiya; shrift 100/115/130%; TalkBack bilan
buyurtma; joylashuv ruxsati: ruxsat, rad, "boshqa so'rama"; bildirishnoma: ruxsat, rad, yopiq, fondagi, ochiq ilova,
bosilganda ekran; Click, Payme, Paylov: to'lash, bekor qilish, qaytish, provayder ilovasi o'rnatilgan holda; `links`
havolasi Telegram, SMS va brauzerdan; aloqa uzilishi savatda va to'lov paytida; ertasi kuni ochish; eski WebView xabari;
30 daqiqalik ishlatishda xotira va qulash; quvvat tejash rejimi.

## 15. Bu bosqichga kirmaydi

Mini App'da yo'q har qanday imkoniyat (egasi: "boshqa narsa kashf etilmaydi"). Jumladan: kirishsiz (mehmon) ko'rish;
Mini App'dan ilovaga uzatish ("Ilovada ochish"); hisoblarni birlashtirish (`AccountMerger`); manzillarni serverda saqlash
va qurilmalar orasida ko'chirish; saqlangan karta; provayder ilovasini to'g'ridan-to'g'ri ochish; internetsiz menyu;
jonli yangilash (Play'siz); kampaniya va taklif havolalarini `links` ga ko'chirish; Telegram'siz mijozga "do'kon ochildi"
xabari; xodim ekranlari; iPhone; planshet tartibi; analitika; rasm variantlari serverda. Mijoz ilovasi uchun Flutter
kodi, `rizqim_mobile`, `quote`, `FakeCustomerServer` — bekor.

## 16. Egasi savollari

| # | Savol | Holat |
|---|---|---|
| Q1 | Ilovadagi menyu va narx | **Javob berildi**: Mini App bilan bir xil (6.2) |
| Q2 | Telegram mijozi ilovaga qanday kiradi | **Javob berildi**: yangi narsa yo'q → telefon + bot tasdig'i (3.1), uzatish yo'q |
| Q3 | O'chirishda keshbek va qarz | **Javob berildi**: keshbek kuyadi, qarz va naqd taqiqi qoladi |
| Q4 | Capacitor yoki Flutter | **Javob berildi**: Capacitor |
| Q5 | Xarita plitkasi va geokoder manbai (ochiq OSM va ochiq Nominatim production'ga yaramaydi) | **Ochiq.** Tavsiya: pullik yoki o'z plitka serveri va geokoder, ommaviy chiqishdan oldin. Ungacha Mini App'dagi holat |
| Q6 | Notanish raqamlarga SMS: kunlik 300, bir manzildan 10 | Standart bilan ketadi; pilotda o'lchanadi |
| Q7 | Tezlik chegarasi bajarilmasa (3.10 zinapoyasi 3–4-qadam): eng kam telefon talabini oshirishmi | Faqat C1-E shuni ko'rsatsa so'raladi |

## 17. Egasidan kerak narsalar (qaror emas)

- **Hozir (C1-E uchun)**: eng arzon sinfdagi Android telefon (3.10) va yana bitta o'rtacha telefon, ularda o'lchovni
  bajaradigan odam; Firebase sinov loyihasi (`google-services.json`).
- Google Play ishlab chiquvchi hisobi (tashkilot nomiga), imzo kaliti, ilova nomi va paket nomi (`appId`).
- `links.rizqim.uz` DNS va sertifikat; `assetlinks.json` uchun imzo barmoq izlari.
- Production `.env`: `CUSTOMER_APP_ENABLED`, `CORS_ALLOWED_ORIGINS` va Reverb `allowed_origins` ga `https://localhost`.
- Click, Payme, Paylov kabinetlarida qaytish manzili ruxsat ro'yxati bo'lsa: `links.rizqim.uz` (platforma va o'z hisobi
  bilan ishlaydigan do'konlar).
- Yurist: 8-bo'limdagi **[Y]** bandlar; maxfiylik siyosatiga push va ilova bandi.
- Qo'llab-quvvatlash tartibi: "eski hisobimni qaytaring" va "raqamim ham, Telegram'im ham yo'q" murojaatlarida shaxsni
  tekshirish; shundan keyin operator `customer:change-phone` ni yuritadi (3.1).
- Play tekshiruvi uchun: hech kimga tegishli bo'lmagan raqam va kod (`CUSTOMER_APP_REVIEW_*`), faqat tekshiruv davrida.
- Bugungi Mini App foydalanuvchilarining WebView versiyalari uchun server kirish jurnalidan namuna (C1-E, E18).
- Play ro'yxati uchun matn va skrinshotlarni tasdiqlash; yopiq sinov ishtirokchilari.

## 18. Tekshirib bo'lmagan narsalar

Bu reja kod va rasmiy hujjatlarni o'qish bilan yozildi; hech narsa yig'ilmadi, ishga tushirilmadi, test yuritilmadi.

- **[TEL]** WebView tezligi va xotirasi arzon telefonda (3.10 hamma chegarasi); `env(safe-area-inset-*)` chetdan-chetga
  rejimda; tizim shrift masshtabining ta'siri; klaviatura va pastki tugma; "orqaga" imo-ishorasining xarita va chiplar
  bilan to'qnashuvi; Custom Tab'dan `rizqim://pay` bilan qaytish; `navigator.geolocation` ruxsati plaginsiz; yopiq
  ilovaga push; SMS kodining avtomatik taklifi. Hammasi C1-E da.
- **[F]** `adjustResize` chetdan-chetga rejimda; `allowBackup` va qurilmadan qurilmaga ko'chirish; Tailwind 4 ning
  brauzer talabi; bir manzildan 10 ta notanish SMS chegarasining umumiy NAT ortidagi ta'siri.
- **[F]** Capacitor 9 ning standart `targetSdk` i 36 ekani va APK hajmi; Capacitor 9 + Vite 8 + TypeScript 6 birga
  yig'ilishi (yig'ilmagan); Keystore plagini tanlovi; Android 15+ da chetdan-chetga majburiyligi; WebView
  `localStorage` ining tizim tomonidan tozalanishi; soxta Telegram obyekti bilan tajriba qobig'i sinov serverida kira
  olishi (bot tokeni bilan imzolangan `initData` kerak).
- **[F]** Play bir martalik kod ortidagi ilova uchun qayta ishlatiladigan kirish ma'lumotini talab qilishi (xotiradan,
  bugun tekshirilmagan; yechim baribir tayyor: 3.1); shaklsiz o'chirish sahifasi qabul qilinishi;
  tashkilot hisobi uchun yopiq sinov talabi; "faqat WebView" deb rad etilmasligi. App Store 4.2 natijasi.
- **[F]** Rasm manzillari nisbiy keladimi; server rasm variantlarini beradimi; Sentry ilova yig'ilishida.
- **[F]** `contact.user_id` ni soxtalashtirib bo'lmasligi (Telegram hujjatiga tayangan); operatorlarning raqamni qayta
  sotish muddati (180 kun chegarasi); provayderlarning qaytish manzili ruxsat ro'yxati.
- 8-bosqich rejasi faqat 6–8-bo'limlari bo'yicha o'qilgan; K1-S2, K1-W, K3-W ning aniq fayl maydonlari ularning
  rejasidan olingan, ishchi daraxt bilan solishtirilmagan.
- Ishchi daraxtda boshqa agentlarning commit qilinmagan o'zgarishlari bor (10-bo'lim, "Band"); qatorlar boshlanishidan
  oldin `git status` qayta tekshiriladi.

## 19. Uch ilova uchun birlashgan tartib (kuryer K, hamkor H, mijoz C)

Mijoz ilovasi Flutter emas, shuning uchun umumiy qadamlar soddalashdi:

| Qadam | Oldin | Endi |
|---|---|---|
| **P** (`pubspec.yaml`, `pubspec.lock`, Dart CI ishlari) | uch ilova a'zolari | **faqat hamkor ilovasi** a'zolari va uning CI ishi; 9-bosqich hech narsa qo'shmaydi. K0 merge bo'lgach, bitta agent |
| **U** (`packages/dart/rizqim_mobile`) | kuryer, hamkor, mijoz | faqat kuryer va hamkor; mijoz ilovasi kutmaydi va ishlatmaydi |
| **`PushContent`** (`channelId`, `ttl`, `dataOnly`, `priority`, `devices.locale`, uch tilli matn) | umumiy | umumiy, o'zgarmadi (8-bosqich imzosi bilan); mijoz ilovasi faqat uch tilli matnni kutadi, kechiksa o'zbekcha push bilan chiqadi |
| Yo'l fayllari | har ilovaga bitta fayl, `api.php` ga bitta `require` | o'zgarmadi: `routes/api_customer.php` (C0-F) |
| CI | `ci.yml` ni faqat integratorlar | `customer-app` ishi (Node + Gradle) — C1-I; Flutter ishlaridan mustaqil |

Tartib:

```
Hozir:       K0 (davom etmoqda)      ‖  ★ C 1-to'lqin: C0-F → C0-S1 ‖ C0-S3 ‖ C0-L → C0-I1;  C1-E ‖ C1-W1
K0 merge:    P (hamkor) → H0 …       ‖  C 2-to'lqin: C1-W2…W5, C1-N  (K ga bog'liq emas)
K1-S2 merge: C0-S1 ning Telegram commit'i;  C0-S2 (pul kodida yolg'iz)
K1-W, K3-W merge: C1-W6
PushContent qadami: K va H jadvali bo'yicha; C kutmaydi
Keyin:       C1-I → C2-T → C2-R
```

Qolgan to'qnashuv nuqtalari (bir vaqtda bitta ega): `OrderController.php` va `CreateOrderAction.php` (K1-S2 → C0-S2);
`app/Services/Telegram/*` (K1-S2 → C0-S1 oxirgi commit); `app/Services/Push/*` (`PushContent` qadami; C0-S1 faqat
chaqiradi, o'zgartirmaydi);
Mini App `pages/Orders.tsx`, `components/map/**`, `features/address/**` (K1-W, K3-W → C1-W6); `.github/workflows/ci.yml`
va `docs/API.md` (faqat integratorlar, navbat bilan); `routes/api.php`, `backend/docker/nginx.conf`,
`tests/Feature/Tenancy/routes.php`, `FpmPoolRoutingTest` (S0 qadamlari, bir vaqtda bittasi: C0-F hozir).
Mini App'ning qolgan mijoz fayllari 2-to'lqin davomida **faqat C qatorlarida**: K to'lqinlari Mini App'ga tegadigan
bo'lsa (K1-W, K3-W), ular C1-W1 merge bo'lgandan keyin `platform` chegarasi qoidasiga bo'ysunadi.

## 20. O'zgarishlar tarixi

- 31.12.2026, egasi qarori: kirish kodi avval Telegram botdan, SMS — zaxira (H3a, 3.1; 6.1 ga `channel` va
  `CUSTOMER_BOT_CODE_ENABLED`). H2c va H3 SMS yo'lida o'zgarmadi, bot bloklangan holat bundan mustasno.
- **29.12.2026, C1-I oxiri, C2-T va C2-R (telefon va egasisiz qismi).** Butun yo'l bitta testda: soxta serverda `customer/miniapp/e2e/app/journey.spec.ts` (to'lov sahifasi va
  qaytish bilan), haqiqiy serverda `e2e/stack/tests/phone-app.spec.ts` (to'lovsiz). `OPTIONS` ga nginx javob beradi. `app:check-production` ilova yoqilib, `https://localhost`,
  `localhost` yoki rasm manzili unutilgan bo'lsa aytadi. `docs/CUSTOMER_DEVICE_TEST.md`; do'kon matnlari va rasm skripti `customer/mobile/store/`; reliz hujjati
  alohida `CUSTOMER_APP_RELEASE.md` emas, bor `docs/CUSTOMER_APP.md` ichida. Play hisobi: egasining bor hisobi (2-bo'limdagi tashkilot hisobi talabi o'rniga). Google
  Play'da o'zbekcha sahifa tili yo'q. **Ochiq**: `throttle:otp-send` kirmagan odamni IP bo'yicha ham cheklaydi (1/daqiqa, 5/soat): bitta operator NAT'i yoki Wi-Fi ortidagi
  mijozlar bir-birining SMS kodini to'xtatadi. `verify` da bu hal qilingan (6/m10), `send-code` da ham (o'sha kuni, alohida tuzatish).

- **27.12.2026, C1-I (ulash).** Ikkala yig'ilish: do'kon, menyu va olib ketish stsenariylari `app` loyihasida ham yuradi, axe
  (`axe-core`, faqat ishlab chiqish uchun) hamma tekshirilgan sahifada doim yoqiq. `Platform` ga `device.version()` va
  `account.leave()` qo'shildi: profilda ilova versiyasi, o'zi chiqqan odamga o'z xayrlashuvi. CI: `customer-app-web` (faqat
  qobiq o'zgarsa), `customer-app-server` (sessiya kodi haqiqiy Laravel bilan). Ilova yuboradigan tanalar
  (`packages/api-spec/fixtures/customer-requests.json`) serverda haqiqiy yo'llarda tekshiriladi. O'chirish matnlarida
  12 oy va buyurtmada nima qolmasligi aytiladi. Yoqish va o'chirish tartibi: OPERATIONS.md, 48. Keyin qo'shildi: `release-customer.yml`,
  `docs/CUSTOMER_APP.md`, `infra/edge/Caddyfile` da `links.<domen>`. `links` obrazini `deploy.yml` faqat
  `PROD_ANDROID_CERT_SHA256` berilganda yig'adi.
- **27.12.2026, ikkinchi mustaqil tekshiruvdan keyin (shu nusxa).** 1: "oldin ochilgan hisob" ekrani (`existing_account`,
  `claim`), "kira olmayman" darhol. 2: isbot faqat SMS va kontakt bilan yangilanadi, qulf olib tashlandi, "Bu men emas"
  hamma sessiyani yopadi. 3: raqam almashtirish eski raqam yoki bot tasdig'i bilan, yangilash native plaginda. 4: hamma
  notanish chegaralar jim. 5: belgi Telegram id bilan ham. 6: shartnoma to'ldirildi (xabar yo'llari, raqam almashtirish,
  tekshiruvchi kirishi), `TokenService` va `Push` ga tegilmaydi. 7: `tg` importi taqiqi, haqiqiy Telegram'da qo'lda
  o'tish. Qo'shimcha topilma: mijoz telefon kirishi `device` siz ishlardi — yopildi (3.1, 6). Qisqartirildi: `/s`, `/o`
  havolalari, tebranish, ulashish oynasi, sahifa o'tishi animatsiyasi, matn masshtabi plagini, "yangi versiya" tasmasi.
- 27.12.2026, egasi qarorlaridan keyin. Flutter o'rniga Capacitor: bitta manba, platforma adapteri (3.2).
  Olib tashlandi: `POST /orders/quote` va `CreateOrderAction` refaktori, `GET /orders/{uuid}`, `actions`,
  `X-Rizqim-Next-Poll`, Flutter ekranlari va paketlari, `FakeCustomerServer`, `display_price` oltin-testi,
  `rizqim_mobile` (mijoz uchun), manzillarni serverga ko'chirish (C0-W), Mini App'dan uzatish (H6) va `/in` sahifasi,
  hisoblarni birlashtirish, saqlangan karta, `flutter_map`. Qo'shildi: Telegram bog'liqliklari ro'yxati (2.2),
  ekranma-ekran moslash (3.9), o'lchanadigan chegaralar va birinchi tajriba (3.10), WebView kelib chiqishi, CORS,
  Sanctum, CSP (8). **O'zgarmadi**: 3.1 (H1–H5, o'chirish), C0-S1, C0-S3, C0-L, C0-I1 qatorlari (faqat uzatishga oid
  jumlalar chiqdi), 5-bo'limdagi ularning jadvallari.
- 27.12.2026, mustaqil tekshiruvdan keyin: B1, B2 (3.1 qayta yozildi), B3 (`quote` — endi bekor), 1–13-topilmalar.
- 27.12.2026: birinchi nusxa (Flutter).
