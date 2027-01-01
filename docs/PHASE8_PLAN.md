# 8-bosqich rejasi: hamkor mobil ilovasi (ega va menejer)

Holat: **loyiha, 27.12.2026, 2-tahrir: mustaqil tekshiruv (`REVIEW8.md`) va rejalararo kelishuv (`REVIEW9.md`, 7-band)
kiritilgan; kod yozilmagan.** Asos: `APPS_BRIEF.md` (majburiy), [NEXT_STAGES_PLAN.md](NEXT_STAGES_PLAN.md) 3.4 va 5,
[PHASE7_PLAN.md](PHASE7_PLAN.md) (shakl va umumiy qismlar), [ROADMAP.md](ROADMAP.md),
[ARCHITECTURE.md](ARCHITECTURE.md), [AUTH.md](AUTH.md), [PUSH.md](PUSH.md). Tekshiruvdan keyin nima o'zgargani: 15-bo'lim.

Belgilar: **[T]** kodda yoki rasmiy manbada tekshirilgan (27.12.2026, `a41edf26` + commit qilinmagan ishchi daraxt),
**[S]** faqat ikkilamchi manba, **[F]** faraz: o'lchov yoki sinov bilan tasdiqlanadi, **[TEL]** faqat haqiqiy telefonda
tekshiriladi, **[YURIST]** yurist hal qiladi.

## 1. Doira

| Qism | Nima | Qachon |
|---|---|---|
| **P** | (koordinator qadami, shu rejaga kirmaydi) ish maydoniga yangi a'zolar, ikkala ilovaning CI ishi | K0 merge bo'lgach, bitta agent |
| **H0** | Poydevor: serverda "buyurtma signali" (ochilish, takror, eskalatsiya, o'lchov), ilova karkasi, Kotlin signal moduli, **signalni haqiqiy telefonlarda sinash** | P dan keyin; K1–K4 ni kutmaydi |
| **U** | Kuryer ilovasidan umumiy paket `rizqim_mobile` ni ajratish (7-bo'lim) | K1 merge bo'lgan zahoti, bitta agent |
| **H1** | Kirish, signal ekrani, buyurtmalar: qabul, rad, holat, bekor qilish, kuryer biriktirish | H0 va U dan keyin |
| **H2** | Stop-list, ish vaqti va "band" tugmasi, "Bugun", SMS uchun qo'shimcha raqamlar; kassada "Ko'rdim" | H1 dan keyin; kassa qismi K2-P dan keyin |
| **H3** | iPhone, to'liq sinov, reliz, qo'llanma, pilot | Apple hisobi va Mac bo'lganda; Android pilot H2 dan keyin |
| **H4** | Masofadan tasdiqlash (kassa so'raydi, menejer telefonda javob beradi): **1-versiyaga kirmaydi**, alohida qadam va alohida tekshiruv (8-bo'lim, H4) | pilotdan keyin |

O'zgarmaydi (brif): Flutter, `partner/mobile`, ildiz Dart ish maydoni; bitta Laravel API, biznes qoidasi faqat
serverda; Mini App, hamkor paneli va Telegram xabarlari ilovasiz ham ishlayveradi; Android birinchi; analitika o'chiq.

**Ilova kim uchun:** ega va menejer (`owner`, `manager`). Kassir, ofitsiant, oshpaz, kuryer kirsa: "Bu ilova ega va
menejer uchun" ekrani (server ham `/staff/app/bootstrap` da 403 `role_not_supported` beradi).

**Eng yomon nosozlik:** yangi buyurtma hech kim eshitmay o'tib ketishi. Reja shu atrofida qurilgan: signal haqiqati
**serverda** (`order_alerts`), telefon faqat chaladi; telefon chalmasa, server boshqa odamga va boshqa kanalga o'tadi.
Shu sababli ikki qoida hamma joyda ustun: **telefon hech qachon o'z soatiga qarab signalni tashlamaydi** (4.2) va
**"tayyor emas" belgisi hech kimni qabul qiluvchilar ro'yxatidan chiqarmaydi** (4.5).

### 1.1. 1-versiyaga kiradi va vebda qoladi

Mezon: (a) smena paytida, do'kondan tashqarida yoki kassa yonida bir qo'l bilan qilinadigan ishmi; (b) xato bosish pul
yoki menyuni buzmaydimi; (c) kichik ekranda 1–2 bosishda bitadimi.

| Hamkor paneli bo'limi (`partner/web/src/lib/permissions.ts:119-193`) | Ilova v1 | Izoh |
|---|---|---|
| Buyurtmalar doskasi (`orders`) | **H1**: yangi, faol, bugungi tarix; qabul, rad, tayyorlanmoqda, tayyor, topshirildi; bekor qilish; kuryer biriktirish | `/staff/orders*` bor **[T]** |
| Bosh sahifa (`dashboard`) | **H2**: "Bugun" (buyurtmalar, tushum, o'rtacha qabul vaqti, o'tkazib yuborilgan signal) | faqat o'qish |
| Stop-list (`stoplist`) | **H2**: taomni yoqish/o'chirish, muddatli stop | `/owner/stop-list`, `/owner/branch-variants` bor **[T]** |
| Filial: ish vaqti, holat (`branches`) | **H2**: bitta filialning ish vaqti va "band" (muddatli pauza) | yaratish, o'chirish, manzil: vebda |
| Xabar sozlamalari, o'z qurilmalari, "ishda emasman" | **H1** | `/me/notification-preferences`, `/devices` bor **[T]** |
| Kassa ogohlantirishlari (`pos_alerts`) | oddiy push sifatida keladi (bugungidek, `NotificationType.php:96`); **ro'yxat ekrani v1 da yo'q** | tekshiruv: qisqartirildi |
| Menejer tasdig'i (masofadan) | **v1 da yo'q** (H4) | bugun faqat terminalda PIN **[T]**; sababi 5.6 |
| Moliya (`finance`), balans | **vebda** (v1 da ilovada yo'q) | tekshiruv: qisqartirildi; pul yechish va to'ldirish ham vebda |
| Signal hisoboti (panelda sahifa) | **v1 da yo'q**; pilotda tayyor SQL so'rovlari (4.7) | 5 do'konli pilotga sahifa shart emas |
| Hisobotlar (`reports`, eksport, kogorta, voronka, kanal tushumi) | **vebda** | jadval va eksport; ilovada faqat "Bugun" va "Kechagi kun" |
| Menyu, narx, rasm, modifikator, kombo, kunlik menyu, brendlar | **vebda** | forma va rasm; xato narx hamma kanalga tarqaladi |
| Xodimlar, rollar, huquqlar, PIN, qurilma ulash | **vebda** | xavfsizlik amali; ilovada faqat o'z qurilmalari |
| Zonalar, sozlamalar, to'lov kalitlari, kassa sozlamasi, fiskal | **vebda** | xarita chizish, sirlar, soliq |
| Tannarx, ombor, inventarizatsiya | **vebda** | jadval ishi |
| Zal, bron, banket, nasiya, choy puli, ish haqi, sertifikat, smena X/Z | **vebda / kassada** | kassa ishi |
| Marketing, audit, tarif va hisob-faktura | **vebda** | |
| Shikoyatga javob (`/complaints`) | **v1 da yo'q**, Mini App va vebda | H2 dan keyin ko'riladi |
| Kuryerdan pul qabul qilish (PHASE7 K2) | **v1 da yo'q**, kassa va Mini App'da | pul amali (5.6) |

## 2. Serverda va boshqa ilovalarda nima bor

### 2.1. Ekranma-ekran

| Ilova ekrani | Mavjud API va kod | Mini App / veb muqobili | Yetishmaydi |
|---|---|---|---|
| Kirish (telefon + SMS) | `POST /auth/phone/send-code`, `/verify`, `/select-account` (`routes/api_access.php:22-25`); `account: staff`, `device.type: partner_mobile` qabul qilinadi **[T]** (`PhoneLoginController.php:161`); Dart: `AuthRemote.sendPhoneCode/verifyPhoneCode/selectPhoneAccount` (`packages/dart/rizqim_api/lib/src/auth/auth_remote.dart`, K0-A, hali commit qilinmagan) | veb `LoginForm.tsx` | ilova boshlanish ma'lumoti (`bootstrap`) |
| Bir nechta do'kon | 409 `account_selection_required`, ro'yxatda do'kon nomi, rol, filial (AUTH.md 1) **[T]**; bitta raqam bir nechta xodim hisobini ushlaydi (`StaffPhoneLoginService.php`, `accountsFor`) | veb | bir telefonda ikki hisobga push (5.3 da yechim) |
| Filial tanlash | `GET /owner/branches` (`api_management.php:84`); filialli menejer faqat o'z filiali (`channels.php:41-52`, `StaffOrderScope`) | veb `BranchScope.tsx` | — |
| Buyurtmalar ro'yxati | `GET /staff/orders` (`scope`, `status`, `branch_id`, kursor; `api_staff_orders.php:15`), ETag | Mini App `ManagerDashboard.tsx:137`, veb `OrdersBoard.tsx` | — |
| Tafsilot | `GET /staff/orders/{uuid}` (`:16`); aloqa va manzil faqat `orders.manage` ga **[T]** | `StaffOrderDetail.tsx` | bekor qilish oqibati (pul) oldindan ko'rinmaydi |
| Qabul, rad, holat | `POST /staff/orders/{uuid}/status` (`:18`); qulf ostida, bir xil holat takrori = o'zgarishsiz 200 **[T]** (`app/Services/Order/OrderStatusService.php:76,101-107`); rad va bekor uchun sabab majburiy (`StaffOrderController.php:239`) | Mini App, veb, Telegram tugmalari (`TelegramCallbackHandler.php:81,106`), kassa (`PosOnlineOrders.php:41-59`) | eskirgan ekrandan rad etishga qarshi `expect_status` |
| Kuryer biriktirish | `GET /couriers`, `POST /orders/{uuid}/assign-courier` (`routes/api.php:93-95`) | Mini App, veb | K1 dan keyin `/dispatch/*` (PHASE7 7.3) |
| Jonli yangilanish | `private-store.{id}`, `private-branch.{id}`, `private-pos-branch.{id}` (`channels.php:31,41,74`); `order.created`, `order.status_changed`; `realtime.heartbeat`, `rev`; `GET /api/v1/realtime` (`routes/health.php:16`); Dart: `packages/dart/rizqim_api/lib/src/realtime/*`, `sync/*` | veb `LiveOrders.tsx:38-60` (15 s / 60 s so'rov) | — |
| Yangi buyurtma ovozi | veb: bitta qo'ng'iroq, faqat sahifa ochiq va bosilgandan keyin (`LiveOrders.tsx:59-60`, `partner/web/src/lib/sound.ts:2`); Mini App: `useNewOrderChime` (`ManagerDashboard.tsx:153`); kassa: bitta tizim tovushi, faqat navbat sahifasi ochiq bo'lsa (`pos/apps/cashier/lib/src/features/queue/queue_page.dart:117-118`) | — | **yopiq ilovada baland va takror signal: hech qayerda yo'q** |
| Push | FCM HTTP v1, `android.priority = HIGH`, bitta kanal, `notification` + `data` (`FcmClient.php:67-101`); `staff_new_order` turi `partner_mobile`, `courier`, `web` qurilmaga boradi (`NotificationType.php:95`) | — | kanal, TTL, faqat-`data` xabar, takror, to'xtatish |
| Stop-list | `GET/POST/DELETE /owner/stop-list` (`api_menu.php:83-85`, `until` bilan), `GET/POST /owner/branch-variants` (`routes/api.php:131-132`); muddat tugashi har daqiqa (`routes/console.php:84`) | Mini App `OwnerMenuManagement.tsx`, `StopListBatches.tsx`; veb `stoplist` | — |
| Ish vaqti | `PATCH /owner/branches/{id}`: `open_time`, `close_time`, `status` (`active`, `inactive`, `temporarily_closed`) (`BranchController.php:107-118`), `branches.manage`: menejer o'z filialini | Mini App `OwnerBranches.tsx`, veb | **muddatli pauza yo'q**; do'kon `is_open` faqat katta `POST /owner/settings` formasida, faqat ega (`OwnerSettingsController.php:239`) |
| Kunlik raqamlar | `GET /owner/reports/day` (`api_management.php:52`), `GET /owner/analytics` (`routes/api.php:136`), ikkalasi `reports.view` | Mini App `AdminAnalytics.tsx`, veb `Dashboard.tsx` | telefon uchun bitta yengil javob |
| Xato yig'gich | `POST /client-errors` (`routes/api.php:184`), `ClientErrorApp` (kuryer qo'shilgan) | — | `partner_mobile` qiymati |

### 2.2. Signal bo'yicha bugungi holat (tekshirilgan kamchiliklar)

| # | Fakt | Manba |
|---|---|---|
| F1 | Yangi buyurtma pushi **bir marta** ketadi; takror ham, eskalatsiya ham yo'q. Do'konga "qabul qilinmadi" eslatmasi yo'q; faqat RIZQIM markazida SLA belgisi (qabul chegarasi standart 5 daqiqa) | `SendStaffNewOrderPush.php:30-56`, `OrderSlaSettings.php:33-37`, `UnacceptedOrdersSource.php:19` |
| F2 | Push faqat menejerlarga; **menejer bo'lsa egaga umuman bormaydi** | `SendStaffNewOrderPush.php:38-46` |
| F3 | Telegram shaxsiy eslatmasi faqat aynan shu filialga bog'langan menejerga | `OrderAlertService.php:40-43` |
| F4 | Onlayn to'langan buyurtma to'lov kelishi bilan **o'zi qabul qilinadi** (`new → accepted`, tizim nomidan, `user = null`). Bunday buyurtmada "qabul qilish" bosilmaydi; keyingi SLA: tayyorlash, 30 daqiqa | `MarkOrderAsPaid.php:68-72`; `OrderSla.php:50-59` |
| F5 | Push `OrderCreated` da ketadi, ya'ni hali to'lanmagan onlayn buyurtmaga ham. **Xodim to'lanmagan onlayn buyurtmani bugun qabul qila oladi**: kassaning kiruvchi ro'yxati har `new` buyurtmani ko'rsatadi, Telegram kartasida ham "Qabul qilish" bor; keyin to'lov kelsa hech qanday hodisa chiqmaydi (o'tish "o'zgarmadi" bo'ladi) | `CreateOrderAction.php:620-621`, `PosOrderController.php:512-514`, `TelegramNotificationService.php:440`, `MarkOrderAsPaid.php:74-78` |
| F6 | SMS yo'li bor, lekin faqat `User` ning o'z telefoniga va faqat Telegram ham, push ham topshirilmagan bo'lsa; hech bir xabar ishlatmaydi. To'g'ridan-to'g'ri yuborish: `SmsServiceInterface::send($phone, $message, $ttlSeconds)` | `NotificationRouter.php:62-70`, `app/Services/Sms/SmsServiceInterface.php:15` |
| F7 | Bitta push token faqat bitta qurilma qatorida turadi: shu telefonda boshqa hisob kirsa, oldingisidan olinadi | `DeviceService.php:119-132` |
| F8 | Kassaning onlayn navbati faqat `new` holatdagi buyurtmani ko'rsatadi; kassa terminali `last_seen_at` ni har daqiqada yangilaydi; eski ulangan terminalda `app` ustuni bo'sh bo'lishi mumkin (u holda tur bo'yicha `cashier` deb olinadi) | `PosOrderController.php:512-514`, `DeviceTokenGuard.php:59-60`, `DevicePairingService.php:119`, `PosAppReleases.php:49` |
| F9 | Do'kon xodimi yetkazilgan buyurtma pulini qaytara olmaydi; bekor qilishda to'langan pul Paylov orqali avtomatik qaytadi yoki "qo'lda qaytarish" belgisi qo'yiladi. Bu qaror `protected` va **yozadigan** metodlar ichida | `OrderPolicy.php:88-92`, `OrderStatusService.php:809-895` |
| F10 | Push yuborish ishi 4 marta urinadi, oraliq 15/60/300 s: kechikkan takror "yangi" bo'lib yetib kelishi mumkin | `SendPushNotification.php:28,41-44` |
| F11 | Holat tarixida kanal ustuni yo'q (`user_id`, `notes`); kassa qabuli faqat izoh matnidan taniladi | `OrderStatusHistory.php:20-22`, `PosOnlineOrders.php:50` |
| F12 | Asosiy navbat ishchisi `default,broadcasts` ni o'qiydi: Telegram va push ham shu yerda. Hisobotlar signalni kuttirgani uchun allaqachon alohida navbatga chiqarilgan | `docker-compose.yml:303`, `config/orders.php:41-42` |
| F13 | `GET /catalog/availability` faqat `active` filiallarni qaytaradi; kassa shu javobdan o'z filialini topmasa **hech narsani o'zgartirmaydi** (oxirgi ma'lum stop-list bilan qoladi, yangilanish kelmaydi) | `MenuAvailability.php:38`, `pos_data/lib/src/catalog/catalog_repository.dart:118-139` |
| F14 | Terminaldagi menejer tasdig'i faqat ruxsat + terminal + 60 s ga bog'langan, **amalga bog'lanmagan**; PIN tekshiruvi `Device` talab qiladi (blok kaliti qurilma bo'yicha) | `ManagerApprovalService.php:108-128`, `StaffPinService.php:208-232` |

### 2.3. Farazlar

- **F-A [F]** Xiaomi, Tecno va Samsung'da "so'nggi ilovalar"dan surib tashlangan ilovaga yuqori ustuvor FCM yetib keladi
  (yo'riqnoma bajarilgandan keyin). H0-T o'lchaydi.
- **F-B [F]** `FLAG_INSISTENT` va budilnik ovoz yo'li ishlab chiqaruvchi qobiqlarida ishlaydi. H0-T o'lchaydi.
- **F-C [F]** Eskiz SMS narxi va yetib borish vaqti eskalatsiya uchun yaroqli (egasi tarifni aytadi).
- **F-D [F]** P qadami `partner/mobile` uchun bo'sh `flutter create` karkasini ham yaratadi (a'zo katalogi bo'lmasa
  ish maydoni yig'ilmaydi); aks holda karkasni H0-A yaratadi va P faqat satr qo'shadi. Koordinator aniqlaydi.

## 3. Standartlar (egasi qarorisiz)

| Mavzu | Standart |
|---|---|
| Yoqish | Pennant bayrog'i `partner_app`, do'kon bo'yicha, standart **o'chiq**. O'chiq: yangi yo'llar 403 `partner_app_off`, `order_alerts` yozilmaydi, bugungi `staff_new_order` pushi bayt-bayt o'zgarishsiz. Yoqiq: **shu buyurtma bo'yicha telefoni haqiqatan chalinadigan odamning** (rejimi `ring`, "ishda emasman" emas, filialda `orders.manage` bor, tokenli va tayyor `partner_mobile` qurilmasi bor, buyurtmaga signal ochilgan) `partner_mobile` va `courier` qurilmalariga `staff_new_order` **yuborilmaydi** (bir telefonda ikki signal bo'lmasin); uning `web` qurilmasi, Telegram va qolgan hamma odam (eskalatsiyadagi, o'chirgan, tayyor telefoni yo'q) bugungidek. Tegadigan fayllar: `SendStaffNewOrderPush.php`, `NotificationMessage.php` (ixtiyoriy "faqat shu qurilma turlari" maydoni), `NotificationRouter.php` (shu maydonni hisobga oladi): H0-S0 |
| Android | `minSdk 26`, `targetSdk 36`, `arm64-v8a` + `armeabi-v7a`, reliz APK ≤ 25 MB (CI o'lchaydi): kuryer ilovasi bilan bir xil |
| Paketlar | Kuryer ilovasi e'lon qilgan to'plamning o'zi (`courier/pubspec.yaml`): `firebase_core`, `firebase_messaging`, `flutter_local_notifications`, `flutter_secure_storage`, `path_provider`, `permission_handler`, `shared_preferences`, `url_launcher`, `audioplayers`. **Hamkor ilovasi yangi tashqi paket qo'shmaydi** (test: `partner/mobile` va `partner_data` bog'liqliklari shu to'plam ichida; `pubspec.lock` ni P qadami yuritadi). Keyin qo'shilgan yagona istisno «Ombor» rasmlari uchun: `image_picker_android`, `image_picker_platform_interface`, `image` ([STOCK_PHOTO.md](STOCK_PHOTO.md), 7-bo'lim). Biometrika paketi qo'shilmaydi |
| Holat, tarjima | `ChangeNotifier` + servislar; uz/ru/en Dart jadvallari; har xususiyat o'z kalitlarini `features/<x>/l10n.dart` da saqlaydi va H0-A yaratgan reyestrga ulaydi (kuryer K0-A naqshi), shuning uchun parallel agentlar bitta faylda to'qnashmaydi; server xatolari `data.reason` bilan |
| Telefondagi ma'lumot | Mijoz ismi, telefoni, manzili **faqat xotirada**, diskka yozilmaydi; chiqishda hammasi o'chadi. `allowBackup=false`; tafsilot ekranida skrinshot yopiq. Diskda: til, sozlama belgilari, refresh token (Keystore), signal qabul jurnali va "to'xtatilgan signallar" ro'yxati (faqat id, tartib raqami, vaqt) |
| Push matni | Faqat buyurtma raqami, filial nomi (boshqa do'kon signali bo'lsa do'kon nomi ham, 5.3), tur ("yetkazish" / "olib ketish"). Summa, ism, manzil yo'q (test) |
| Ruxsatlar | Faqat bildirishnoma (`POST_NOTIFICATIONS`). Joylashuv, kamera, kontaktlar so'ralmaydi («Ombor» rasmini telefonning o'z kamera ilovasi oladi). `USE_FULL_SCREEN_INTENT` H1 da **e'lon qilinmaydi** (4.2); `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS` e'lon qilinmaydi, tizim sozlamasi ochiladi; "Bezovta qilmang" siyosatiga kirish ruxsati so'ralmaydi |
| Internetsiz | Qabul, rad, bekor, stop-list, pauza: faqat onlayn. Qabul bosilganda aloqa bo'lmasa ilova o'sha so'rovni 60 s davomida qayta yuboradi (takror zararsiz) va natijani aniq ko'rsatadi; rad va bekor hech qachon navbatga tushmaydi |
| Majburiy yangilanish | `bootstrap` dagi `min_build` dan eski ilova: signal va qabul **ishlayveradi**, qolgan ekranlar "yangilang" bilan yopiladi. 426 hech qachon `/staff/alerts*` va `/staff/orders*` da qaytmaydi. Uch belgi (426, `min_build`, `release.state`) bitta umumiy vidjet orqasida (`rizqim_mobile/update`) |
| Vaqt | Hamma muddat **server tomonda** hisoblanadi va tekshiriladi. Telefon push xabaridagi hech bir vaqtni o'z soati bilan **solishtirmaydi**; eskirganlikni server (yuborishdan oldin qayta tekshiruv), FCM TTL va `setTimeoutAfter` ta'minlaydi (4.2). Telefon soati noto'g'ri bo'lsa ham signal chaladi |
| Navbat | Signal ishlari `config('partner.alerts.queue')` navbatida. Standart qiymat `default` (bugungi ishchi o'qiydi); ishlab chiqarishda `alerts` va ishchi buyrug'i `--queue=alerts,default,broadcasts` (`docker-compose.yml:303`, bitta satr): **joylash o'zgarishi**, H0-S0 da belgilanadi, ikkalasi birga yoqiladi |
| Sozlanadigan sonlar | Takror oralig'i, pog'ona vaqtlari, chalish muddati, kassa kechikishi, SMS chegaralari: **faqat `config/partner.php`** (platforma), do'kon o'zgartira olmaydi (v1). Do'kon faqat SMS ni o'chira oladi va qo'shimcha raqam qo'sha oladi (H2) |
| Saqlash muddati | `order_alert_deliveries` 30 kun; `order_alerts` 180 kun; `branch_pauses` 180 kun; `model:prune` (mavjud, `routes/console.php:87`). Muddatlarning o'zi: **[YURIST]** (xodim qurilmasi va javob vaqti ham shaxsga bog'liq ma'lumot) |

## 4. Signal: qanday chaladi, qachon chalmaydi, kim to'xtatadi

### 4.1. Platforma cheklovlari (rasmiy sahifalar, 27.12.2026 da o'qilgan)

| # | Cheklov | Manba | Reja uchun xulosa |
|---|---|---|---|
| P1 | Yuqori ustuvor FCM Doze'dagi telefonni uyg'otadi ("High priority: No execution limits"); **oddiy ustuvor xabar Doze'da "maintenance window" gacha kechiktiriladi**. Yuqori ustuvor xabarlar foydalanuvchi ko'radigan bildirishnomaga aylanmasa, FCM 7 kunlik xulq bo'yicha ustuvorlikni tushiradi (`getPriority()` va `getOriginalPriority()` farqi) | https://firebase.google.com/docs/cloud-messaging/android/message-priority , https://developer.android.com/topic/performance/power/power-details **[T]** | Har yuqori ustuvor xabar (chalish ham, **to'xtatish ham**) ko'rinadigan bildirishnoma chiqaradi. "To'xtat" ham yuqori ustuvorlikda (4.3) |
| P1a | "Starting in Android 13, the app's standby bucket no longer determines how many high priority FCMs an app can use": ya'ni **Android 9–12 da** yuqori ustuvor FCM soni ilovaning "bucket"iga bog'liq (kam ochiladigan ilovada kunlik kvota bor; aniq son bugungi sahifada yo'q) | https://developer.android.com/topic/performance/power/power-details **[T]** | `minSdk 26` bilan bu telefonlar bizda bor. Kam ochadigan odam (odatda `escalation` dagi ega) eng xavfli: H0-T ga Android ≤ 12 telefon, ilova `rare` holatiga majburlab (4.8); X12 |
| P1b | Bitta Android qurilmaga "240 messages per minute and 5,000 messages per hour"; **yig'iladigan** xabarlar: 20 ta portlash, har 3 daqiqada 1 ta to'ldirish | https://firebase.google.com/docs/cloud-messaging/throttling-and-quotas **[T]** | 30 s oraliq chegaradan ancha past. `ring` va `stop` **yig'ilmaydigan** (`collapse_key` siz) bo'lishi shart: test |
| P1c | FCM yangi yuborish shakli (`AndroidConfigV2`: `RemoteNotification` / `BackgroundSync`) "preview" holatida; `RemoteNotification` zaxira bildirishnoma matnini talab qiladi; v1 uchun o'chirish sanasi aytilmagan | tekshiruvchi o'qigan (FCM va App Standby sahifalari); men qayta ochmadim **[S]** | Har `ring` da `title` va `body` bor (6.3), keyin ko'chish oson; X12 |
| P2 | Fondan foreground servis ochish taqiqlangan; istisnolar ichida: yuqori ustuvor FCM, bildirishnomani bosish. Ustuvorlik tushirilgan bo'lsa servis ochilmaydi | https://developer.android.com/develop/background-work/services/fgs/restrictions-bg-start **[T]** | Servisga tayangan yo'l faqat zaxira (V2), asosiy yo'l servissiz |
| P3 | Servis turlari: `shortService` taxminan 3 daqiqa, alohida ruxsat yo'q; `mediaPlayback`, `dataSync`, `remoteMessaging`, `specialUse` Play Console'da e'lon va video talab qiladi; `dataSync` va `mediaPlayback` `BOOT_COMPLETED` dan ochilmaydi (Android 15+). Play sahifasi `shortService` ni ro'yxatda aytmaydi, lekin "any foreground service types that you use" e'lon qilinsin va "all foreground service types are subject to review" deydi | https://developer.android.com/develop/background-work/services/fgs/service-types , https://support.google.com/googleplay/android-developer/answer/13392821 **[T]** | **Doimiy fon servisi qilinmaydi**. `shortService` **e'londan ozod deb hisoblanmaydi**: V2 ishlatilsa, Play e'loni va izohi H3-3 ga kiradi; isbotlanmagan (14) |
| P4 | To'liq ekranli intent: Android 14+ da standart ruxsat faqat asosiy vazifasi budilnik yoki qo'ng'iroq bo'lgan ilovaga; Play Console e'loni majburiy | https://support.google.com/googleplay/android-developer/answer/13392821 **[T]** | H1 da e'lon qilinmaydi. Qulf ekranida ko'rinadigan baland bildirishnoma + ovoz yetarlimi, H0-T ko'rsatadi; yetmasa H3 da e'lon bilan |
| P5 | `FLAG_INSISTENT`: "ovoz bildirishnoma bekor qilinguncha yoki bildirishnoma oynasi ochilguncha takrorlanadi" | https://developer.android.com/reference/android/app/Notification#FLAG_INSISTENT **[T]** | Asosiy variant (V1): ovozni **tizim** takrorlaydi, ilova jarayoni o'lsa ham |
| P6 | Kanal ovozi va muhimligi kanal yaratilgandan keyin koddan o'zgarmaydi | Android kanallar qoidasi **[T]** (PHASE7 7.4) | Kanal id versiyali: `partner_order_alert_v1`; Q5 javobi o'zgarsa yangi id |
| P7 | "Notification cooldown": qisqa vaqtda ko'p bildirishnoma kelsa, qurilma ovoz va qalqib chiqishni kamaytiradi; istisnolar: "calls, alarms, priority conversations, and emergency alerts" | https://support.google.com/android/answer/9079661 **[T]** | Bizning bildirishnoma "alarm" deb sanaladimi: **[TEL]** (4.8). Ilova oldinda bo'lsa ovozni o'zi chaladi |
| P8 | Majburan to'xtatilgan (force-stop) ilovaga FCM yetmaydi, ilova qayta ochilguncha | https://firebase.blog/posts/2024/07/understand-fcm-delivery-rates/ **[T]**; ayrim qobiqlarda surib tashlash shunga teng **[S]** | Telefonga ishonib bo'lmaydi: server vaqt bo'yicha eskalatsiya qiladi (4.4) |
| P9 | Xiaomi: Autostart, batareya "Cheklovsiz", so'nggi ilovalarda qulf; **ilova bo'yicha "ovoz" va "qulf ekranida ko'rsatish" kalitlari API'ga ko'rinmaydi**. Samsung: "uxlaydigan" ilovalar. Tecno: batareya rejimi ilovani "muzlatadi" | https://dontkillmyapp.com/xiaomi , /samsung , /tecno **[S]** | Ilova ichida ishlab chiqaruvchi yo'riqnomasi (Xiaomi kalitlari alohida qadam); sinov signali **ekran qulflangan holda** (4.5); eskalatsiya |
| P10 | Play: ilovada hisob yaratilsa, hisobni o'chirish yo'li majburiy | https://support.google.com/googleplay/android-developer/answer/13327111 **[T]** (tekshiruvchi qayta ochmagan) | Bizda hisob ilovada yaratilmaydi; baribir "hisobni o'chirishni so'rash" havolasi. Talab bizga tegishliligi: **[YURIST]** / Play ko'rigi |

### 4.2. Qaror: uch mustaqil qatlam

**Q1. Server takrorlaydi (asosiy kafolat).** Signal ochiq turganda server har 30 s da (`config/partner.php`) har
qabul qiluvchi telefonga yuqori ustuvor, **faqat `data`** li, yig'ilmaydigan FCM yuboradi (`android.ttl = 30s`).
Eskirgan chalish telefonga yetmasligi **serverning ishi**:
- Har qurilmaga yuborish alohida ish: `SendAlertRing` (`tries = 1`, qayta urinish va kechikish **yo'q**; F10 dagi
  umumiy `SendPushNotification` ishlatilmaydi). Ish yuborishdan oldin signal qatorini qayta o'qiydi va **tashlaydi**,
  agar: holat `ringing` emas; ishdagi `seq` qatordagi joriy `rings_sent` dan kichik; yoki `next_ring_at` o'tib ketgan
  (navbatda turib qolgan: shu ishning o'zi navbatdagi qadamni bajaradi va shu telefonni joriy `seq` bilan **darhol**
  chaldiradi, keyingi takrorni kutmaydi).
- FCM o'zi kechiktirsa: TTL 30 s dan keyin xabar o'ladi. Telefonda bildirishnoma `setTimeoutAfter(45 s)` bilan o'zi
  yo'qoladi. Demak server to'xtagach eng yomon holatda 30 + 45 s.

**Q2. Telefon o'zi chaladi (Kotlin, Dart'siz).** `AlertMessagingService` `type = order_alert` xabarini Flutter
dvigatelini kutmay ushlaydi va bildirishnoma chiqaradi: kanal `partner_order_alert_v1` (`IMPORTANCE_HIGH`, ilova
ichidagi 25–30 soniyalik qo'ng'iroq, `USAGE_ALARM`, tebranish, qulf ekranida ochiq ko'rinadi), `FLAG_INSISTENT`,
`CATEGORY_ALARM`, `setTimeoutAfter(45 s)`, bosilganda buyurtma ochiladi. Tugmalar yo'q (fonda foydalanuvchi tokeni
bilan so'rov yubormaymiz: PHASE7 Z1). Telefonning qoidalari, hammasi **soatsiz**:
- **Takrorni tanish:** `alert_id` + `seq` oxirgi ko'rilganidan katta bo'lmasa, xabar tashlanadi.
- **To'xtatilganni eslash:** `stop` kelgan `alert_id` lar ro'yxati (oxirgi 100 ta, faylda); shu signalga keyin kelgan
  har qanday `ring` tashlanadi. "Ovozni o'chirish" bosilgan signal ham shu ro'yxatga tushadi.
- **Hech bir vaqt maydoni telefon soati bilan solishtirilmaydi.** Xabardagi `sent_at` faqat o'lchov uchun yoziladi.
- **"Bezovta qilmang":** servis `getCurrentInterruptionFilter()` ni o'qiydi (ruxsat kerak emas); `ALL` bo'lmasa
  bildirishnoma **ovozsiz** chiqadi va qabul jurnaliga `dnd = true` yoziladi. Maqsad: jim rejimda chaladi, "Bezovta
  qilmang" da chalmaydi (Q5-savol tavsiyasi); tizimning o'zi nima qilishi: **[TEL]**.
- **Plagin bilan birga yashash:** bizning servis `FlutterFirebaseMessagingService` vorisi; manifestda plaginning servisi
  `tools:node="remove"` bilan almashtiriladi; plaginning qabul qiluvchisi (`FlutterFirebaseMessagingReceiver`) ishlab
  turaveradi, lekin fon Dart ishlovchisi ro'yxatga olinmaydi. "Flutter dvigateli ishga tushmaydi" degan da'vo H0-A da
  **dala sinovidan oldin** isbotlanadi (sovuq jarayonda dvigatel soni 0: qurilma testi yoki jurnal).
- **V1 (asosiy):** yuqoridagi bildirishnoma, ovozni tizim takrorlaydi.
- **V2 (zaxira, faqat H0-T V1 ni o'tkazmagan telefon modellarida):** o'sha xabarda `shortService` ochiladi va qo'ng'iroq
  `MediaPlayer` + `USAGE_ALARM` bilan ko'pi bilan 40 s chalinadi. `getPriority() != HIGH` bo'lsa ochilmaydi (P2), V1
  qoladi. Play e'loni: P3.

Nega `notification` bloki emas: uni tizim o'zi chiqaradi, `FLAG_INSISTENT` qo'yib bo'lmaydi.

**Q3. Ilova ochiq bo'lsa.** Reverb kanali + so'rov (jonli 60 s, jonli emas 15 s: veb doskasi sonlari,
`LiveOrders.tsx:65-66`) `GET /staff/alerts` ni o'qiydi; ochiq signal bo'lsa to'liq ekranli "Yangi buyurtma" oynasi va
aylanuvchi ovoz (`audioplayers`, budilnik yo'li). Push kelmasa ham ishlaydi. Shu paytda Kotlin bildirishnomasi ovozsiz
(ilova oldinda ekanini `ProcessLifecycle` biladi), ikki ovoz bo'lmaydi.

**Qilinmaydigani va sababi:** doimiy foreground servis (P3); fonda soket (batareya, PHASE7 Z11); bildirishnomada
"Qabul" tugmasi (Z1); `SYSTEM_ALERT_WINDOW`; aniq budilnik ruxsati; "Bezovta qilmang"ni yorib o'tish ruxsati.

### 4.3. Signal qachon ochiladi va kim yopadi (server holat mashinasi)

`order_alerts`: har buyurtmaga ko'pi bilan bitta qator. Faqat marketpleys buyurtmalari (`OrderCreated` faqat
marketpleys chekautidan chiqadi, `CreateOrderAction.php:620-621`), POS buyurtmalari emas. Buyurtma kodiga tegilmaydi:
hammasi mavjud hodisalar tinglovchisida (`OrderCreated`, `OrderStatusUpdated`, `OrderCancelled`). **Tinglovchilar
sinxron** (navbatga qo'yilmaydi), xatosi yutiladi va buyurtmaga ta'sir qilmaydi; yutilgan xatoni keyingi takror
tuzatadi (4.4).

| O'tish | Qachon | Izoh |
|---|---|---|
| yo'q → `ringing` (`kind = accept`) | `OrderCreated`, to'lov usuli onlayn **emas** (naqd, keshbek) | `OrderSla::awaitsStore` bilan bir xil qoida (`OrderSla.php:50-54`) |
| yo'q → `ringing` (`kind = accept`), do'kon ochilganda | onlayn buyurtma do'kon ish soatidan keyin to'langan: `new` va to'langan, `orders.store_decides_from` = ochilish vaqti | kechasi signal yo'q (faqat karta va oddiy push); `AskStoreAtOpeningJob` har daqiqada vaqti kelganini topadi, kartani eslatadi va signalni bir marta ochadi (`orders.store_asked_at`). Do'kon qo'lda yopilgan bo'lsa kutilmaydi, signal darhol |
| yo'q → `ringing` (`kind = seen`) | `OrderStatusUpdated`: yangi holat `accepted`, **tarix qatorida `user_id` bo'sh va buyurtma to'langan** (F4) | to'lanmagan onlayn buyurtma **chalmaydi** (F5 tuzatiladi, faqat bayroq yoqiq do'konda) |
| — (signal ochilmaydi) | xodim to'lanmagan onlayn buyurtmani o'zi qabul qilgan (F5), keyin to'lov kelgan | **qoida:** odam qabul qilgan = ko'rgan; signal kerak emas (test shu holatni qotiradi) |
| `ringing` → `acked` (`accepted` / `rejected`) | buyurtma `new` dan **odam** tomonidan chiqdi: ilova, kassa, veb, Mini App yoki Telegram tugmasi | `ack_via` sinxron tinglovchida **so'rovning o'zidan** olinadi (F11): himoya turi, qurilma turi, yo'l nomi → `partner_app`, `pos`, `web`, `miniapp`, `telegram`, `system`, `unknown` |
| `ringing` → `acked` (`seen`) | `kind = seen`: `POST /staff/alerts/{id}/ack` (ilova, panel, Mini App), `POST /pos/order-alerts/{order_uuid}/ack` (kassa va oshxona ekrani, 6.2), yoki odam buyurtmani keyingi holatga o'tkazdi | tizimning o'zi qabul qilgani **yopmaydi**; "oshxona ekranida bosish" uchun alohida hodisa yo'q, faqat shu yo'l |
| `ringing` → `void` | mijoz bekor qildi, to'lov muddati o'tdi, markaz aralashdi | hammaga "to'xtat" |
| `ringing` → `expired` | 600 s o'tdi, hech kim javob bermadi | chalish to'xtaydi, buyurtma ro'yxatda qizil turadi; "o'tkazib yuborilgan" deb sanaladi; markaz ro'yxatida qoladi (4.4, 4-pog'ona). `expired` dan keyin ham `ack` qabul qilinadi (kech javob yoziladi) |

Bir vaqtda bir necha kishi: qaror serverda qulf ostida (`OrderStatusService.php:76`). Birinchi bosgan yutadi; ikkinchisi
200 "allaqachon shu holatda" oladi va ekranda "Ali qabul qildi" chiqadi. Eskirgan ekrandan "Rad etish" qabul qilingan
buyurtmani bekor qilib yubormasligi uchun ilova `expect_status: "new"` yuboradi (6.2), mos kelmasa 409 `stale`
(mavjud `from` opsiyasi va `OrderTransitionException::stale`, `OrderStatusService.php:123-125` **[T]**).

**Ovozni kim to'xtatadi:**
- Hamma telefonda: faqat **qaror** (`acked`, `void`). Server shu zahoti chalingan har qurilmaga `event = stop` ni
  **yuqori ustuvorlikda** yuboradi (oddiy ustuvorlik Doze'da kechiktiriladi, P1) va Reverb hodisasi chiqaradi. Telefonda
  `stop` budilnik bildirishnomasini **ovozsiz, ko'rinadigan** bildirishnomaga almashtiradi (kanal
  `partner_order_info_v1`, past muhimlik: "#A12: Ali qabul qildi", 10 daqiqada o'zi yo'qoladi): shu bilan "yuqori
  ustuvor xabar ko'rinadigan bildirishnoma beradi" qoidasi ham bajariladi. `stop` yetmasa: 30 + 45 s zaxira (4.2).
- Bitta telefonda: "Ovozni o'chirish" (`POST /staff/alerts/{id}/mute`): shu qurilmaga takror to'xtaydi, boshqalar
  chalaveradi, eskalatsiya davom etadi. Bildirishnomani surib tashlash ham faqat shu telefonni tinchitadi; keyingi takror
  yana chaladi.
- Buyurtmani ochib ko'rish hech narsani to'xtatmaydi (`kind = accept`); `kind = seen` da "Ko'rdim" tugmasi yopadi.

### 4.4. Eskalatsiya (faqat vaqt bo'yicha, telefon javobiga bog'liq emas)

Bitta `RingOrderAlert` ishi (signal bo'yicha) o'zini 30 s kechikish bilan qayta navbatga qo'yadi (avval keyingi qadam,
keyin yuborishlar; 5 s gacha erta ishga tushgani o'z vaqtiga qaytariladi). Har ishga tushganda:
1. signal qatorini qulflaydi (ikki ishchi bir pog'onani ikki marta yubormaydi: `tier`, `rings_sent` qatorda);
2. **buyurtmaning o'zini o'qiydi** (`orders.status`, to'lov holati) va buyurtma allaqachon ko'chgan bo'lsa (masalan
   yopuvchi tinglovchi xato bergan) **signalni o'zi yopadi** va `stop` yuboradi;
3. pog'onani hisoblaydi va qabul qiluvchilarga `SendAlertRing` ishlarini chiqaradi;
4. SMS yuborishdan **bevosita oldin** 2-qadamni yana bir marta bajaradi.

Zaxira: har daqiqalik `alerts:sweep` buyrug'i `next_ring_at` o'tib ketgan qatorlarni topadi (navbat yo'qolsa ham signal
o'lmaydi). Navbat: 3-bo'lim, "Navbat" qatori.

| Pog'ona | Qachon (`config/partner.php`) | Kimga, qanday |
|---|---|---|
| 0 "kassa birinchi" | 0 – 15 s | Faqat **kassasi ishlab turgan** filialda va faqat `kind = accept` da (4.6): telefonlar jim, ilova ochiq bo'lsa karta ovozsiz ko'rinadi |
| 1 | kechikishdan keyin, har 30 s | Filial bo'yicha `orders.manage` egalari ichida obunasi `ring` bo'lganlarning **hamma faol tokenli** `partner_mobile` qurilmalari (tayyorlik belgisidan qat'i nazar, 4.5; bog'langan hisoblar bilan, 5.3). Telegram kartasi bugungidek darhol ketadi |
| 2 | 90 s | + obunasi `escalation` bo'lganlar (standart: ega, agar menejerlar bo'lsa) va do'konning Telegram guruhiga eslatma: "⚠️ #A12 90 soniyadan beri javobsiz" |
| 3 | 180 s | SMS, `SmsServiceInterface::send` **to'g'ridan-to'g'ri** (router emas, F6), TTL 120 s: "RIZQIM: #A12 buyurtma 3 daqiqadan beri javobsiz". **Standart qabul qiluvchilar (sozlamasiz ishlaydi):** egasining tasdiqlangan kirish telefoni + shu filial menejerlarining tasdiqlangan kirish telefonlari (`phone_verified_at` bor), ko'pi bilan 3 ta; qo'shimcha raqam faqat SMS kod bilan tasdiqlangach (H2). Chegaralar platformada: do'kon bo'yicha kuniga 20 ta, **butun platforma bo'yicha soatiga 200 ta: oshsa SMS pog'onasi o'chadi va navbatchiga ogohlantirish ketadi** (keyingi soatda o'zi yoqiladi). Do'kon SMS ni faqat o'chira oladi |
| 4 | 300 s | Markaz: `kind = accept` uchun mavjud `UnacceptedOrdersSource` o'zgarishsiz; **`kind = seen` uchun yangi `UnseenPaidOrdersSource`** (300 s dan beri javobsiz yoki `expired`, hali `ack` yo'q va buyurtma hali `accepted` da): to'langan buyurtma 30 daqiqa nazoratsiz qolmasin (F4). Operator do'konga qo'ng'iroq qiladi |
| — | 600 s | `expired` |

**Tayyor telefoni yo'q filial** (4.5 ta'rifi bo'yicha `ring` yoki `escalation` dagi hech kimda tayyor qurilma yo'q, yoki
umuman qurilma yo'q): 1-pog'ona baribir hamma tokenlarga yuboradi; **2-pog'ona darhol**, **3-pog'ona 30 s da** ishlaydi
(Telegramga 30 s imkon, keyin SMS). Signal faqat **bog'langan** telefonda (5.3) chalinadigan filial: 2-pog'ona ham, SMS
ham **90 s da** (`escalate_after_s`), chunki kimdir eshityapti, lekin avval hisob almashtirishi kerak. Bunday filial ilovada (ega va menejerga) va panel buyurtmalar doskasida qizil
ogohlantirish bilan ko'rinadi (H1-A2, H1-W); Mini App'da ogohlantirish **qilinmaydi**. Avtomatik telefon qo'ng'irog'i
yo'q (provayder yo'q).

### 4.5. Push yo'q, internet yo'q, ilova o'ldirilgan

| Holat | Nima bo'ladi | Kim qutqaradi |
|---|---|---|
| Ilova ochiq, push kelmadi (FCM kechikdi, token o'lik, Google xizmatlarisiz telefon) | Q3: soket yoki 15–60 s so'rov signalni topadi va chaladi | telefonning o'zi |
| Ilova fonda yoki surib tashlangan, push keladi | Q2: Kotlin bildirishnomasi, Dart kerak emas | telefonning o'zi |
| Ilova majburan to'xtatilgan yoki qobiq FCM ni to'sgan (P8, P9) | Telefon jim | 2–3-pog'ona: boshqa odam, Telegram, SMS; ilova ochilganda "signal kelmagan" ogohlantirishi |
| Telefonda internet yo'q | Telefon jim; ilova ochiq bo'lsa qizil banner "Internet yo'q: signal kelmaydi" | SMS (internetsiz yetadi), boshqa odam |
| Bildirishnoma ruxsati yoki kanal o'chirilgan | Ilova ochilganda to'siq ekrani; serverga `channel_blocked` yuboriladi → qurilma "tayyor emas" (**baribir yuboriladi**) | ogohlantirish, tezlashgan eskalatsiya |
| "Bezovta qilmang" yoqiq | Bildirishnoma ovozsiz chiqadi (4.2); ilova ochilganda eslatma. Qurilma "tayyor emas" ga **tushmaydi** (vaqtinchalik holat) | eskalatsiya, SMS |
| FCM ustuvorlikni tushirgan (P1) yoki Android ≤ 12 kvotasi tugagan (P1a) | Kechikib keladi; ilova `priority` farqini qabul jurnaliga yozadi | o'lchov (4.7), eskalatsiya |
| Server navbati to'xtagan | `alerts:sweep` (har daqiqa); navbat sog'lig'i monitoringda (H1-I qoidasi) | navbatchi |
| Firebase kaliti yo'q | Push o'chiq (mavjud xulq, PUSH.md 1); Telegram va SMS pog'onalari ishlaydi | — |

**"Tayyor" ta'rifi (faqat ogohlantirish va vaqt uchun, hech qachon filtr emas):** qurilmada token bor **va**
`alert_ready_at` to'ldirilgan **va** `alert_blocked_at` bo'sh. O'z-o'zidan eskirish **yo'q**. Tayyorlik faqat shunday
yo'qoladi: FCM `UNREGISTERED` qaytardi (token o'chadi, mavjud `PushSender` xulqi), qurilma uzildi, yoki ilova ochilganda
ruxsat/kanal o'chiqligini aytdi. Kunlik `ping` **yo'q** (qisqartirildi).

**Filial "tayyor"mi (4.4 dagi tezlashgan eskalatsiya va `bootstrap` dagi `alert_ready`, bitta qoida:
`AlertAudience::isReady`):** faqat shu do'konning **o'z hisobida** turgan tayyor telefon hisoblanadi. Bog'langan telefon
(5.3) 1-pog'onadan chalaveradi, sinov signali unda eshitilgan bo'lsa ham filialni "tayyor" qilmaydi: undan buyurtmani
qabul qilib bo'lmaydi (hisob almashtirish 30–60 s), chalishi esa boshqa do'kondagi sozlama va sessiyaga bog'liq. Savol
"kimdir eshitdimi" emas, "do'konga yetdimi". Natija: faqat bog'langan telefoni bor filialda (unda sinov eshitilgan bo'lsa)
2-pog'ona va SMS 90 s da va qizil ogohlantirish; kimdir shu do'kon hisobiga kirib sinovni o'tkazsa yo'qoladi. (Avval SMS
30 s da ketardi: deyarli har buyurtmaga bitta, do'kon va platforma chegaralarini yeb qo'yardi.) Faqat ilova xizmat
qiladigan rollar (ega, menejer) sanaladi: kassirning telefoni filialni "tayyor" qilmaydi.

**"Signal sog'lig'i" (ilova ichida, kirgandan keyin majburiy ro'yxat):**
1. Bildirishnoma ruxsati va kanal yoqiq (shart).
2. "Signalni sinash" (shart): server haqiqiy `event = test` ni **15 s kechikish bilan** yuboradi; ekranda "Hozir
   telefonni qulflang va kuting" deyiladi; signal **ekran qulflangan holda** eshitilgach foydalanuvchi ochib
   "Eshitdim" ni bosadi → `alert_ready_at`.
3. Batareya cheklovi va avtostart: ishlab chiqaruvchi bo'yicha 2–3 qadamli yo'riqnoma, "Bajardim" (tavsiya). Xiaomi'da
   alohida qadam: ilova bildirishnomalarida "Ovoz" va "Qulf ekranida ko'rsatish" kalitlari (API ko'rmaydi, P9).
4. Budilnik ovozi past bo'lsa ogohlantirish.

### 4.6. Kassali va kassasiz do'kon

| | Kassasiz do'kon | RIZQIM kassasi bor do'kon |
|---|---|---|
| Kim birinchi eshitadi | Telefon darhol | Kassa: **15 s** (`partner.alerts.pos_first_delay_s`, platforma sozlamasi; do'kon sozlamasi emas, v1), keyin telefonlar |
| Qanday aniqlanadi | Filialda oxirgi 3 daqiqada ko'ringan kassa terminali yo'q | `devices`: `type = pos` (`app` ustuni bo'sh bo'lsa ham: eski ulangan terminal `cashier` deb olinadi, F8), bekor qilinmagan, `last_seen_at` ≥ hozir − 3 daqiqa. Kassa o'chsa yoki internetdan uzilsa, filial o'zi "kassasiz" qoidaga o'tadi |
| Ikki marta qabul | Mumkin emas: bitta qulf, takror = o'zgarishsiz (4.3) | Kassa `POST /pos/orders/{uuid}/accept` (`PosOnlineOrders.php:41-59`) va ilova bitta `transition` ga keladi; kech qolgani "allaqachon qabul qilingan" ko'radi |
| Ikki signal | Yo'q | Kassa 15 s ichida qabul qilsa telefon umuman chalmaydi; kech qolsa yuqori ustuvor "to'xtat" hamma telefonni tinchitadi |
| To'langan onlayn buyurtma (`kind = seen`) | Telefon chaladi, "Ko'rdim" yopadi | Kassa navbatida `new` emas, ko'rinmaydi (F8): telefon **kechikishsiz** chaladi. Kassada "Ko'rdim" tugmasi H2-P da (yo'li H0 dan tayyor); ungacha telefon, panel yoki Mini App'dagi "Ko'rdim" (H1-W) yoki holat o'zgarishi yopadi. **H1 davrida kassali do'konda har to'langan buyurtma telefonlarda chaladi**: bu ataylab, chunki kassa bunday buyurtmani ko'rsatmaydi |

Nega 30 s emas, 15 s: kassaning bugungi ovozi zaif (bitta tizim tovushi, faqat navbat sahifasi ochiq bo'lsa,
`queue_page.dart:117-118`) va `last_seen_at` faqat terminal yoqiqligini bildiradi, kassir eshitganini emas. Uzun
kechikish ko'pincha sof sukunat bo'ladi. Kassa haqiqiy signalga ega bo'lgach (kassa to'lqinining ishi) qiymat ko'tariladi.
Kassa kodi H0–H1 da o'zgarmaydi.

### 4.7. Qanday o'lchanadi

Hammasi serverda, tahlil xizmatisiz (`ANALYTICS_ENABLED=0` ga tegmaydi), do'kon ma'lumoti RLS ostida.

| Ko'rsatkich | Qayerdan | Maqsad **[F]** |
|---|---|---|
| Signaldan javobgacha vaqt (mediana, p90), filial va kun bo'yicha | `order_alerts.started_at → acked_at` | mediana ≤ 45 s, p90 ≤ 120 s |
| O'tkazib yuborilgan ulush: `expired` + 300 s dan kech javob | `order_alerts`; asos: pilot do'konlarning ilovadan oldingi `order_sla_events` (`accept`, `late`) | pilotdagidan kamida 2 baravar kam va < 2% |
| Kim va qayerdan javob berdi | `ack_via` (`unknown` ham qiymat) | ma'lumot |
| Qaysi pog'onagacha bordi, SMS soni | `tier`, `order_alert_deliveries` | SMS ≤ signallarning 3% |
| Qurilma voronkasi: yuborildi → FCM qabul qildi → telefon oldi → ko'rsatdi; ustuvorlik tushirilgani; "Bezovta qilmang" | `order_alert_deliveries` (server) + qabul jurnali (`POST /staff/alerts/receipts`, ilova keyingi ochilishda yuboradi) | telefon oldi ≥ 95% (yo'riqnomadan keyin), tushirilgan < 1% |
| Tayyor telefoni yo'q filiallar | `devices.alert_ready_at`, `alert_blocked_at` | 0 (pilotda) |

Ko'rinadi: pilotda **tayyor SQL so'rovlari** (`docs/PARTNER_APP.md`, H1-I; panel sahifasi v1 da yo'q), do'konning
o'ziga "Bugun" javobida mediana va o'tkazib yuborilganlar (H2), markazda bitta monitoring qoidasi
(`alerts_expired_spike` va "signal navbati kechikmoqda", H1-I).

### 4.8. Dala sinovi H0-T **[TEL]**

Telefonlar: Xiaomi (HyperOS), Samsung, Tecno yoki Infinix (kuryer K0-T bilan bir xil to'plam, bir xil kun) **va bitta
Android 12 yoki undan eski telefon**. Sinov APK'si hisobni o'zi yuritadi va natijani ulashadi; server tomonda
`php artisan alerts:field-test {device_uuid}` har 2–7 daqiqada tasodifiy signal yuboradi. Har qator **ikki marta**: zavod
sozlamalarida va yo'riqnomadan keyin; V1 va V2 alohida. Sinov APK'sida ikki kanal bor (budilnik yo'li va oddiy
bildirishnoma yo'li): Q5 javobi qanday bo'lmasin, o'lchov tayyor.

| O'lchov | O'tish chegarasi |
|---|---|
| Ekran o'chiq, ilova fonda, 2 soat, 30 signal | ≥ 29 tasi 10 s ichida chaladi |
| Ilova so'nggi ilovalardan surib tashlangan, 2 soat, 30 signal | ≥ 28 tasi 15 s ichida chaladi |
| Telefon 8 soat qimirlamay (tun), keyin 5 signal | 5 tasi 30 s ichida |
| Jim rejim va tebranish rejimi | budilnik kanali: ovoz chaladi (maqsad); oddiy kanal: natija yoziladi |
| "Bezovta qilmang" yoqiq | **maqsad: ovoz chiqmaydi** (ilovaning o'z tekshiruvi), bildirishnoma ko'rinadi; tekshiruv o'chirilganda tizim nima qilishi ham yoziladi |
| Takror: javobsiz 3 daqiqa | ovoz uzilmaydi yoki har 30 s da qayta boshlanadi; ketma-ket chalishda ovoz pasaymaydi (P7: "alarm" istisnosi bizga tegishlimi) |
| "To'xtat": boshqa telefondan qabul, **telefon Doze'da** | 5 s ichida jim va "… qabul qildi" bildirishnomasi; `stop` yetmasa ≤ 75 s |
| Kechikkan `ring` `stop` dan keyin keladi (sun'iy) | chalmaydi |
| Telefon soati 1 soat oldinga va orqaga surilgan | natija o'zgarmaydi |
| **Android ≤ 12, `adb shell am set-standby-bucket <paket> rare`**, javobsiz 10 daqiqalik signal (20 takror), kuniga 3 marta | nechta yetib kelgani va `priority` yoziladi; ≥ 80% bo'lmasa `escalation` rejimi uchun takror siyraklashtiriladi (X12) |
| Batareya tejash rejimi | ≥ 27/30 |
| Telefon qayta yoqilgandan keyin, ilova ochilmagan | natija yoziladi |
| Qulf ekranida ko'rinishi, to'liq ekranli intentsiz; Xiaomi'da ilova kalitlari zavod holatida | bildirishnoma ko'rinadi va bosilganda buyurtma ochiladi; ko'rinmasa yo'riqnoma qadami majburiy qilinadi |
| Sovuq jarayonda Flutter dvigateli | ishga tushmagan (4.2) |

Qaror ikkinchi yugurish bo'yicha: V1 o'tgan model V1 da qoladi; o'tmagani V2 ga (ilova ichida model ro'yxati);
ikkalasi o'tmagan model qo'llanmada aytiladi va Q1-savol qayta ochiladi ("ishonchsiz model" ro'yxati va unga bog'liq
avtomatik qoida **qilinmaydi**). Sinov H1 ni to'xtatmaydi; natija H1-A4 ga kerak.

## 5. Xavfsizlik, ijara chegarasi, rollar, pul amallari

### 5.1. Kim nima qila oladi

Yangi ruxsat qo'shilmaydi. Hammasi mavjud ruxsatlar bilan, server tekshiradi; ilova faqat tugmani yashiradi.

| Amal | Ruxsat (standart egasi) |
|---|---|
| Signalni ko'rish, "Ko'rdim" | `orders.manage` (ega, menejer) shu filial doirasida |
| Qabul, holat | `orders.manage`; rad va bekor: `orders.cancel` (`OrderPolicy.php:126-127`) |
| Kuryer biriktirish | `orders.assign_courier` |
| Stop-list | `stoplist.manage`; pauza va ish vaqti: `branches.manage` (filialli menejer faqat o'z filialini) |
| SMS ni o'chirish, qo'shimcha raqam | `settings.manage` (ega); o'z obunasi va "ishda emasman": har kim o'ziga |
| "Bugun" | `reports.view` |

### 5.2. Ijara chegarasi

- Yangi jadvallarning hammasida `store_id` va RLS siyosati (`TenantRls.php`); "yopiq dunyo" tekshiruvlari (jadval soni,
  `ci.yml:389-392`) S0 qadamida yangilanadi. A do'kon B ning signalini o'qiy olmasligi: har yo'l uchun test.
- Filial doirasi: `StaffOrderScope` (mavjud). Filialli menejer boshqa filial signalini ko'rmaydi (404).
- Push manzili: qabul qiluvchi ro'yxati serverda, buyurtmaning `store_id` va `branch_id` sidan; bloklangan xodim
  hech qachon. Yagona ataylab qilingan kesishma: 5.3 dagi "bog'langan hisoblar", faqat **bir xil tasdiqlangan kirish
  telefoni** bo'yicha (test: boshqa raqamli hisobga hech qachon).
- Jonli kanallar: mavjud `private-store`, `private-branch` (yangi kanal yo'q), hodisalarda faqat id va holat.
- `/staff/alerts/receipts` faqat chaqiruvchining o'z qurilmasi va o'z do'koni qatorlarini yangilaydi.
- Markazdagi yangi ro'yxat (`UnseenPaidOrdersSource`) mavjud markaz manbalari kabi do'konlararo o'qiydi; `order_alerts`
  ni markaz roli o'qiy olishi H0-S0 testida tekshiriladi **[F]**.

### 5.3. Bir nechta filial, bir nechta do'kon, "ishda emasman"

- Ega va filialsiz menejer: yuqorida filial tanlagich ("Hamma filiallar" standart); signal hamma filialdan keladi,
  matnda filial nomi. Obuna filial bo'yicha: `ring`, `escalation`, `off`.
- **"Ishda emasman" (har kim o'ziga, muddat bilan: 2 soat, ertalabgacha, sana):** muddat ichida shu odamning telefonlari
  **chalmaydi** (1 va 2-pog'onada ham); u standart SMS qabul qiluvchi bo'lsa SMS kelaveradi (SMS telefonning o'z ovoz
  rejimiga bo'ysunadi). Muddat tugagach o'zi qaytadi. Server rad etadi (409 `last_listener`), agar shu filialda
  boshqa eshituvchi qolmasa: bunday paytda do'konni yopish yoki "band" qilish kerak. **Eshituvchi:** bloklanmagan,
  filialda `orders.manage` bor, rejimi `ring` yoki `escalation`, "ishda emasman" emas, push tokeni bor kamida bitta faol
  hamkor telefoni bor. Obunani saqlash (`PUT`) ham xuddi shu tekshiruvdan o'tadi. Faqat faol filial tekshiriladi va
  faqat o'zgarishdan oldin chaqiruvchi eshitib turgan bo'lsa. Tekshiruv va yozuv do'kon bo'yicha bitta qulf ostida. Bu
  o'zgartirish paytidagi himoya: keyin telefon o'chsa yoki odam bloklansa, tezlashgan eskalatsiya (4.5) ishlaydi.
- **Bir odam ikki do'konda (ikki hisob, bitta raqam).** Hisobni almashtirish = chiqish va qayta kirish (SMS kod bilan;
  tanlov chiptasi bir martalik, `StaffPhoneLoginService.php`). Token faqat bitta qurilma qatorida turadi (F7), shu
  sababli oddiy yo'lda ikkinchi do'kon signali shu telefonga kelmas edi. **Arzon yechim, v1 ga kiradi:** qabul
  qiluvchilar **odam bo'yicha** hisoblanadi: signal oluvchi xodimning tasdiqlangan kirish telefoni bilan bir xil
  raqamli boshqa xodim hisoblari (`accountsFor`) ning tokenli `partner_mobile` qurilmalari ham ro'yxatga qo'shiladi
  (token bo'yicha takrorsiz). **Isbot: sessiyaning o'zi** (`LinkedPhones`, `SmsSessionProof`): telefonning joriy
  sessiyasi P raqamiga kelgan SMS kod bilan ochilgan bo'lsa, u faqat `accountsFor(P)` beradigan hisoblar uchun chaladi:
  kodni bilgan odam ularga baribir kira oladi, yangi huquq yo'q. **Do'kon tomonida ham shart bor:** buyurtmasi
  chalinadigan do'kondagi hisobda raqam SMS bilan tasdiqlangan (`sms`) yoki egasi shu hisobga kamida bir marta kod bilan
  kirgan bo'lishi kerak (`users.phone_sms_proof`: hisob va raqamning kalitli xeshi). Aks holda istalgan do'kon begona
  raqamni o'z xodimiga yozib (`vouched`), o'sha odamning telefonini o'z buyurtmalari bilan chaldirardi. `POST /devices`, PIN yoki Telegram orqali kirish isbot emas. Isbot `devices.sms_proof` da turadi (sessiya
  oilasi va raqamning kalitli xeshi, raqamning o'zi emas) va sessiya yangilanib tursa eskirmaydi (refresh token bir oyda,
  audit jurnali 7 oyda ketadi). Tanlov chiptasi bilan boshqa hisobga o'tilganda ham yoziladi. Hisoblardan birining raqami
  almashsa, olinsa, hisob bloklansa yoki do'kondan chiqsa, bog'lanish shu zahoti tugaydi; hisobda raqam qayta
  tasdiqlansa, keyingi kirishgacha to'xtaydi. **Bu o'zgarishdan oldin ochilgan sessiyalarda isbot yo'q: ular keyingi
  SMS kirishgacha bog'lanmaydi**; qaysi do'konlar bog'langani ilovada ko'rinadi (`bootstrap`, `linked_stores`). Hisobning
  o'z rejimi `off` bo'lmasligi va roli ega yoki menejer bo'lishi ham shart. Isbotlar `APP_KEY` bilan xeshlangan: kalit
  almashsa hamma bog'lanish keyingi SMS kirishgacha tugaydi (OPERATIONS.md 51). Shunda 1-do'kon hisobida turgan telefon
  2-do'kon buyurtmasiga ham chaladi; matnda do'kon nomi bor.
  **Narxi va cheklovi (ochiq aytiladi, ilovada ham):**
  - chalinadi, lekin shu ekrandan **qabul qilib bo'lmaydi**: bosilganda "Bu buyurtma «X» do'konida. Hisobni
    almashtiring yoki Telegram'dan qabul qiling" ekrani; almashtirish SMS kod bilan, 30–60 s;
  - "Ovozni o'chirish" bunday signalda faqat telefonning o'zida ishlaydi (serverga aytilmaydi); qabul jurnali
    yuborilmaydi (o'lchovda faqat "yuborildi");
  - filialni "tayyor" qilmaydi (4.5): do'konda boshqa tayyor telefon bo'lmasa 2-pog'ona va SMS 90 s da;
  - serverda: so'rovlar soni telefonlar soniga bog'liq emas (ikkinchi hisobi yo'q odamlarga bitta; har umumiy raqamga
    ko'pi bilan uchta va yana uchta; `users(phone, phone_verified_at)` indeksi bor), bitta ataylab qilingan
    do'konlararo o'qish va uning testlari; `order_alert_deliveries` da boshqa do'kon qurilmasining id si turadi;
  - maxfiylik: boshqa do'konning buyurtma raqami va nomi shu raqam uchun SMS kodni o'tgan telefonga boradi; o'sha raqam
    ikkala hisobga baribir kira oladi, yangi kirish huquqi paydo bo'lmaydi; siyosat matnida aytilishi: **[YURIST]**;
  - o'chirish: `partner.alerts.ring_linked_accounts` (standart yoqiq).
  SMS kodsiz tez almashtirish va bitta ekranda ikki do'kon: keyingi ish (12).

### 5.4. Sessiya va qurilma

Kuryer bilan bir xil: qisqa access token + refresh (bitta oqimda yangilash), refresh Keystore'da. Ega panelda
"Qurilmalar"da telefonni ko'radi va uzadi (mavjud). Uzilgan, bloklangan yoki raqami o'zgargan xodim keyingi so'rovda 401
oladi, ilova hamma ma'lumotni o'chiradi; server uning push tokenini allaqachon tozalagan (AUTH.md 1).

### 5.5. Shaxsiy ma'lumot

Mijoz ismi, telefoni va manzili faqat `orders.manage` egasiga va faqat tafsilot ekranida (server shunday beradi).
Yakunlangan buyurtmada telefon va manzilni yashirish muddati: bugun xodim javobida cheklov yo'q; qoida kerakmi va qancha
muddat: **[YURIST]** (kuryerda 2 soat, PHASE7 4). Jurnalga (`client-errors`, server loglari) telefon, ism, manzil, token
tushmaydi (mavjud tozalagich + test); SMS qabul qiluvchi raqamlari jurnalda niqoblanadi. FCM orqali Google'ga faqat
buyurtma raqami, filial va do'kon nomi ketadi; chegara orqali uzatish bandi: **[YURIST]**. Saqlash muddatlari (3-bo'lim):
**[YURIST]**.

### 5.6. Telefondan pul va bekor qilish amallari

Qoida: telefon hech qachon summa hisoblamaydi va kiritmaydi; oqibatni server aytadi; har amal takrorga chidamli.

| Amal | v1 | Tasdiqlash |
|---|---|---|
| Qabul qilish | ha | bitta bosish (takror zararsiz) |
| Yangi buyurtmani rad etish | ha | sabab majburiy (mavjud ro'yxat, `CancelReason::staffCases`), bitta tasdiq oynasi; `expect_status: new` |
| Qabul qilingan, **to'lanmagan** buyurtmani bekor qilish | ha | sabab + izoh, tasdiq oynasi |
| **To'langan** buyurtmani bekor qilish (pul qaytadi) | ha | `GET /staff/orders/{uuid}/cancel-preview` server matnini ko'rsatadi: "85 000 so'm uchun Paylov'ga qaytarish so'rovi yuboriladi. Paylov rad etsa, pulni qo'lda qaytarish kerak bo'ladi." / "qo'lda qaytarish kerak" / "pulni ovqatxona o'z hisobidan qaytaradi"; sabab + izoh; tugmani **2 soniya bosib turish**; so'rovda `expect_status`, `refund`, `paid_amount` (oldindan ko'rishdagi qiymatlar) |
| Yetkazilgan buyurtma pulini qaytarish | **yo'q** | do'kon xodimiga server ham ruxsat bermaydi (F9); ilovada "RIZQIM yordamiga murojaat" havolasi |
| Narx, chegirma, summa o'zgartirish | **yo'q** | onlayn buyurtmada bunday amal yo'q |
| Pul yechish so'rovi, hisobni to'ldirish, balans | **yo'q** (veb, Mini App) | `role:owner` yo'llari (`routes/api.php:148-149`); telefon yo'qolsa pul chiqmasin |
| Kassa amallariga **masofadan tasdiq** (qaytarim, o'chirish, chegirma, naqd chiqim; pulsizlari ham) | **yo'q (v1)**, H4 | Bugungi tasdiq tokeni amalga bog'lanmagan (F14): terminalda menejer ekranni o'zi ko'radi, masofadan esa kassir "5 000 so'mlik qaytarim" deb so'rab, tokenni shu terminaldagi boshqa qaytarimga sarflashi mumkin. Shuning uchun masofadan tasdiq faqat **server tuzgan mavzuga bog'langan** shartnoma bilan (8-bo'lim, H4) va alohida tekshiruvdan keyin |
| Kuryerdan pul qabul qilish, kuryerga qaytarish (PHASE7 K2) | **yo'q** | kassa va Mini App'da qoladi |
| "Band" pauzasi, stop-list | ha | pauza: muddat tanlanadi, o'zi tugaydi; pul amali emas, lekin savdoni to'xtatadi: jurnalga yoziladi (mavjud `AvailabilityJournal`) |

`cancel-preview` qarorni qayerdan oladi (H1-S2 da hal qilindi): qaror **bitta** va nusxasi yo'q. U `OrderStatusService`
ning yozadigan metodlaridan `App\Services\Payment\RefundPlan` ga chiqarildi (faqat o'qiydi): bekor qilish uni qulflangan
qatorlarda bajaradi (`locked`), `CancelPreview` qulfsiz aytadi (`read`). `CancelPreviewEqualityTest` avval
`cancel-preview` ni, keyin haqiqiy bekor qilishni chaqiradi va javobni bekor qilish qoldirgan **izlar** bilan
solishtiradi (balans, Paylov ishi, to'lov belgilari, tarix izohi): har holat, ikkala maqsad, 41 pul holati, yetkazish,
olib ketish, zal va kassa buyurtmasi, do'kon va RIZQIM hisobi. Qo'lda qaytariladigan summa `RefundPlan` dan emas,
belgi qo'yilgan to'lovlar yig'indisidan olinadi. `OrderStatusService.php` ga tegildi (8-bo'limdagi navbat
qoidasidan istisno, koordinator topshirig'i): kuryer to'lqini bilan birlashtirishda shu metodlarga qarang.

## 6. Ma'lumot modeli va API shartnomasi (muzlatilgan)

### 6.1. Migratsiyalar (faqat qo'shadi)

| Jadval | Ustunlar | To'lqin |
|---|---|---|
| `order_alerts` | `id`, `store_id`, `branch_id`, `order_id` (unique), `kind` (`accept`,`seen`), `state` (`ringing`,`acked`,`void`,`expired`), `started_at`, `phone_ring_at`, `ring_until`, `next_ring_at`, `tier` smallint, `rings_sent`, `acked_at`, `acked_by` (null = tizim), `ack_via`, `ack_reason`, `closed_at` (har yopilgan holatda to'ladi), `version`, vaqtlar. `id` qayta ishlatilmaydi (push `alert_id`). Indeks: `next_ring_at` (faqat `ringing`), (`store_id`, `branch_id`, `state`), javobsiz `seen` (markaz ro'yxati) | H0 |
| `order_alert_deliveries` | `id`, `store_id`, `alert_id`, `user_id`, `device_id` null, `channel` (`push`,`telegram`,`sms`), `tier`, `seq` (faqat pushda), `extra_phone_no`, `sent_at`, `provider_status`, `received_at` (ikkalasi millisekund bilan), `received_clock` (`corrected`,`phone`), `shown` bool, `priority_delivered`, `dnd` bool, `muted_at`, `created_at`. `provider_status`: `PushStatus` qiymatlari va `dropped` (yuborishdan oldin tashlangan: javob berilgan, kechikkan yoki SMS chegarasi; `sent_at` bo'sh). SMS sanog'i uchun qisman indeks (`created_at`, `store_id`) `channel = 'sms'` da. Unique (`alert_id`, `device_id`, `seq`); Telegram va SMS uchun (signal, kanal, pog'ona, qabul qiluvchi). "Ovozni o'chirish" belgisi: `seq = 0` qatori (birinchi takrordan oldin ham bo'ladi). SMS qatorida raqam saqlanmaydi (faqat `user_id` yoki "qo'shimcha raqam №") | H0 |
| `order_alert_subscriptions` | `id`, `store_id`, `user_id`, `branch_id` null (= hamma), `mode` null (`ring`,`escalation`,`off`; null = standart), `away_until` null (faqat `branch_id` bo'sh qatorda; baza ham shuni talab qiladi); unique (`user_id`, `branch_id`) va bo'sh `branch_id` uchun alohida (`store_id`, `user_id`). Standart: menejer `ring`; ega: doirasida hamkor ilovali menejer bo'lsa `escalation`, bo'lmasa `ring` | H0 |
| `devices` + 2 ustun | `alert_ready_at`, `alert_blocked_at` (nullable) | H0 |
| `partner_alert_settings` | `store_id`, `branch_id` (unique), `sms_enabled` bool (standart true), `sms_extra_phones` json (≤ 2: `{n, phone, verified_at}`, bazaning o'zi tekshiradi) | H2 |
| `branch_pauses` | `store_id`, `branch_id`, `started_at`, `until`, `reason` (`minutes`,`until_close`), `created_by`, `ended_at`, `ended_by`, `end_reason` (`expired`,`resumed`,`status_changed`), `previous_status` (doim `active`); ochiq pauza filialda bitta (qisman unikal indeks) | H2 |
| `phone_verifications` + 1 ustun | `purpose` (nullable): kod nima uchun; null = kirish va raqamni tasdiqlash (6.8) | H2 |

Enum va ro'yxatlar: `Features::PARTNER_APP`; `NotificationType::ORDER_ALERT` (kanal: push; qurilma: faqat
`partner_mobile`; foydalanuvchi o'chira olmaydi, obuna `order_alert_subscriptions` da); `DeviceApp::PARTNER`,
`ClientErrorApp::PARTNER_MOBILE`. `config/partner.php`: 3 va 4-bo'limdagi hamma son (takror 30 s, TTL 30 s, pog'onalar
90/180/300/600 s, kassa kechikishi 15 s, SMS: do'kon bo'yicha kuniga 20, platforma bo'yicha soatiga 200, navbat nomi,
`ring_linked_accounts`).

**`PushContent` (rejalararo kelishuv):** to'rt maydon (`channelId`, `ttl`, `dataOnly`, `priority`) **bir marta**
qo'shiladi: K1-S2 yoki undan keyingi birinchi shartnoma qadami, `devices.locale` bilan birga. Imzo:
`PushContent(title, body, data = [], collapseKey = null, ?string $channelId = null, ?int $ttl = null, bool $dataOnly = false, string $priority = 'high')`.
H0 buni **kutmaydi**: H0-S1 o'z yuboruvchisini `App\Domain\Partner\Alerts\Push\AlertFcmClient extends FcmClient` qilib
yozadi (`payload()` ochiq, `post()` himoyalangan, sinf `final` emas: `FcmClient.php:19,67,195` **[T]**) va faqat-`data`,
TTL li, yig'ilmaydigan xabarni o'zi tuzadi; umumiy fayllarga tegmaydi. To'rt maydon kelgach, shu sinf H1-S0 da
olib tashlanadi (test: ikkala yo'l bir xil xabar beradi).

### 6.2. Yo'llar

Hammasi `/api/v1`, javob `{success, message, data}`, xato `data.reason` bilan. Bitta fayl: `routes/api_partner.php`
(ilova boshiga bitta fayl; `require` satrini integrator qo'shadi). Guruh: `partner.envelope, auth:sanctum,
not-staff-session, staff.store, tenant, feature:partner_app, throttle:api` (`/pos/*` yo'li `not-staff-session` siz). Signal va buyurtma yo'llari `/staff/*` da: nginx'da kassalar
bilan bir hovuzda (`backend/docker/nginx.conf:39`), bu ataylab. **Hisobot turidagi yo'llar `/partner/*` da** (oddiy
hovuz), nginx o'zgarmaydi. `feature` middleware bor (`EnsureFeature.php`, commit qilingan).

| Yo'l | Ruxsat | Nima | To'lqin |
|---|---|---|---|
| `GET /staff/alerts?branch_id=` | `orders.manage` | ochiq signallar: `{alerts: [{id, order_uuid, short_code, store_id, branch_id, kind, state, started_at, phone_ring_at, ring_until, tier, type, paid: bool, version}], server_time}` (ochiq ilova `phone_ring_at` da, `server_time` bo'yicha chaladi); ETag (`branch`); begona yoki o'ziniki bo'lmagan `branch_id`: 404 `not_found` | H0 |
| `POST /staff/alerts/{id}/ack` | `orders.manage` | faqat `kind = seen`; `kind = accept` da 422 `decision_required`; takror 200 (`acked_by` bilan, o'zgarishsiz); `expired` dan keyin ham qabul (holat `expired` qoladi). Javob: `{id, order_uuid, state, acked_at, acked_by: {id, name}\|null, ack_via, ack_reason, version}` | H0 |
| `POST /pos/order-alerts/{order_uuid}/ack` | terminal qurilma tokeni + xodim PIN sessiyasi, `orders.manage` yoki `kitchen.manage` | kassa va oshxona ekrani uchun o'sha "Ko'rdim" (`ack_via = pos`); `/staff/alerts*` terminal sessiyasiga yopiq bo'lgani uchun alohida. Server H0 da, tugma H2-P da | H0 |
| `POST /staff/alerts/{id}/mute` `{device_uuid}` | o'z qurilmasi | shu qurilmaga takrorni to'xtatadi; begona qurilma: 403 `device_mismatch` (`confirm` va `receipts` da ham) | H0 |
| `POST /staff/alerts/test` | o'zi | 15 s dan keyin o'z qurilmalariga `event = test`; javob `{send_at, devices}`; odamiga soatiga 6 (429) | H0 |
| `POST /staff/alerts/test/confirm` `{device_uuid}` | o'zi | `alert_ready_at = now`, `alert_blocked_at = null`; javob `{alert_ready_at}` | H0 |
| `POST /staff/alerts/receipts` `{device_uuid, channel_enabled, items[≤50]: {alert_id, seq, received_at, clock, shown, priority, dnd}}` | o'z qurilmasi | o'lchov; `items` bo'sh bo'lishi mumkin; `clock`: `corrected` yoki `phone`; `channel_enabled = false` → `alert_blocked_at`; takror zararsiz (o'sha qator: birinchi qabul qoladi); noma'lum signal yoki takror o'tkazib yuboriladi, so'rov yiqilmaydi. Javob: **`{server_time}`** (ilova soat farqini shundan oladi) | H0 |
| `GET/PUT /me/order-alert-subscriptions` | o'zi | `{subscriptions: [{branch_id: int\|null, mode}]}`; PUT butun ro'yxatni almashtiradi; takror yoki begona filial 422; chaqiruvchi filialning oxirgi eshituvchisi bo'lib, bu ro'yxat bilan eshitmay qolsa 409 `last_listener` (5.3, `away` dagidek). Javob: `{subscriptions, away_until}` | H0 |
| `PUT /me/order-alert-away` `{until \| null}` yoki `{minutes}` (server soati bo'yicha; ikkalasidan aniq bittasi) | o'zi | "ishda emasman"; javob `{away_until}`; 409 `last_listener` (`data.branches: [{id, name}]`, 5.3); eng uzoq muddat 7 kun | H0 |
| `GET /staff/app/bootstrap` | ega, menejer | `user`, `store`, `branches[]` (doiradagi, har birida `alert_ready: bool`), `linked_stores[]` (5.3: `{id, name}`, signali **shu telefonda** chaladigan boshqa do'konlar; u yerda `off` yoki "ishda emasman" bo'lsa yo'q), `permissions[]`, `features: {courier_app}`, `alert: {ready, away_until}` (`ready`: shu kirish turgan telefon), `app: {min_build, latest_build, update_url}` (reliz reyestridan; yo'q bo'lsa `null`; `min_build`: kuchga kirgan minimumlarning eng yuqorisi), `server_time`. Boshqa rol: 403 `role_not_supported` | H1 |
| `POST /staff/orders/{uuid}/status` + `expect_status` (ixtiyoriy) | mavjud | mos kelmasa 409 `stale` (`status`, `status_label`: hozirgi holat); buyurtma so'ralgan holatda bo'lsa 200, o'zgarishsiz; maydonsiz so'rov bugungidek | H1 |
| `POST /staff/orders/{uuid}/status` + `refund`, `paid_amount` (ixtiyoriy, faqat bekor qilish va rad etishda) | mavjud | `cancel-preview` dagi shu nomli qiymatlar. Pul endi boshqacha bo'lsa 409 `stale`: `status` va `preview` (yangi `cancel-preview`), hech narsa o'zgarmaydi: yangisini ko'rsatib qayta so'raladi; maydonsiz bugungidek | H1 |
| `GET /staff/orders/{uuid}` va `.../status` javobi | mavjud | faqat `partner_app` yoqiq do'konda: `accepted_by: {id, name} \| null` va `next_statuses: []`: shu odam hozir qo'ya oladigan holatlar (`courier_assigned`: `assign-courier` orqali, qolgani `status` orqali). Ko'rsatma, huquq emas: yozishda hammasi qayta tekshiriladi | H1 |
| `GET /staff/orders?q=` | mavjud | raqam odam ko'rgandek: `ORD-AB12CD`, `ordab12cd`, `ab12`, `#ORD-AB12CD` | H1 |
| `POST /orders/{uuid}/assign-courier` + `expect_status` (ixtiyoriy) | mavjud | `status` yo'lidagidek 409 `stale`; shu kuryer allaqachon biriktirilgan bo'lsa 200; javob shakli o'zgarmagan | H1 |
| `GET /staff/orders/{uuid}/cancel-preview?status=canceled\|rejected` | `orders.cancel` | `{status, allowed, reasons[{value, label}], paid_amount, refund: none\|balance\|provider_auto\|manual\|store_own, refunds[{kind, amount}], text, hold_required}`; hech narsa yozmaydi | H1 |
| `POST /owner/branches/{id}/pause` `{minutes: 15\|30\|60\|120}` yoki `{until_close: true}`, `DELETE …/pause` | `branches.manage` | `status = temporarily_closed` + `branch_pauses`; muddat tugaganda `branches:end-pauses` (har daqiqa) oldingi holatga qaytaradi; filial javobiga `pause: {until}` (pastdagi izoh) | H2 |
| `GET /partner/today?branch_id=` | `reports.view` | buyurtmalar soni holat bo'yicha, yetkazilgan tushum, bekorlar, signal medianasi, o'tkazib yuborilgan; 60 s kesh | H2 |
| `GET /partner/alert-settings?branch_id=`, `PUT …` `{sms_enabled}`, `POST …/sms-phones` `{phone}` (SMS kod yuboradi), `POST …/sms-phones/confirm` `{phone, code}`, `DELETE …/sms-phones/{n}` | o'qish: `orders.manage`; yozish: `settings.manage` | qo'shimcha raqam faqat kod bilan tasdiqlangach ishlaydi; mavjud OTP xizmati va uning chegaralari | H2 |

**Pauza va kassa (M9, kuzatildi).** `temporarily_closed` marketpleysni to'g'ri yopadi: chekaut rad etadi
(`CreateOrderAction.php:201,215`), yetkazish zonasi va olib ketish ro'yxati filialni chiqaradi (`ZoneResolver.php:89`,
`PickupDirectory.php:121`, `PickupSlotsController.php:48`). **Kassaga ta'siri:** `GET /catalog/availability` filialni
javobdan tushirib qoldiradi (`MenuAvailability.php:38`), kassa esa o'z filialini topmasa **hech narsani o'zgartirmaydi**
(`catalog_repository.dart:118-136`): stop-list bo'shab qolmaydi, lekin **pauza davomida muzlaydi** (pauza paytida
qo'yilgan stop yoki tugagan qozon kassaga yetmaydi, zal esa sotaveradi). Bu bugun qo'lda `temporarily_closed`
qilinganda ham shunday. **Qaror:** pauza `temporarily_closed` da qoladi (marketpleys darvozalari tayyor), va H2-S3
`MenuAvailability::forStore` ni bitta shart bilan tuzatadi: **`branch_id` aniq berilganda** `temporarily_closed` filial
ham qaytariladi (kassa doim `branch_id` bilan so'raydi). Avval yiqiladigan testlar: "pauza kassaning availability
javobini o'zgartirmaydi" va "`branch_id` siz javob bugungidek (pauzadagi filial yo'q)". Yon ta'sir: pauza paytida veb
panelda shu filialga zona bog'lab bo'lmaydi (`DeliveryZoneManageController.php:167`): qabul qilinadi, qo'llanmada aytiladi.

### 6.3. Push va hodisalar

| `data.type` | `event` | Maydonlar | Android |
|---|---|---|---|
| `order_alert` | `ring` | `alert_id`, `seq`, `order_uuid`, `short_code`, `store_id`, `branch_id`, `kind`, `title`, `body`, `sent_at` (faqat o'lchov) | `HIGH`, `ttl 30s`, faqat `data`, `collapse_key` yo'q |
| `order_alert` | `stop` | `alert_id`, `reason`, `title`, `body` ("#A12: Ali qabul qildi": xodimning ismi, mijoz ma'lumoti yo'q) | **`HIGH`**, `ttl 60s`, faqat `data`, `collapse_key` yo'q; telefonda ovozsiz ko'rinadigan bildirishnoma |
| `order_alert` | `test` | `seq` (yuborilgan payt, epoch millisekund), `title`, `body`, `sent_at`; `alert_id` yo'q | `HIGH`, `ttl 30s` |
| `pos_alerts`, `order_updates` | mavjud | o'zgarmaydi | kanal `orders` |

`seq` signal bo'yicha qat'iy o'sadi va hamma qurilmada bir xil (telefon eski yoki takror raqamni tashlaydi). Hech bir xabarda telefon solishtiradigan vaqt yo'q (4.2). Reverb (mavjud `private-store.{id}`, `private-branch.{id}`):
`alert.opened`, `alert.closed` `{alert_id, order_uuid, state, version}`; `alert.opened` telefonlar navbati kelganda (`tier` 0 → 1) **yana bir marta** keladi, 2-pog'ona boshlanganda **yana** (`escalation` dagilarning ochiq ilovasi ham chalsin). Hech qaysi push matnida summa, mijoz ismi yoki manzil yo'q. iPhone (H3): APNs `alert` + 30 soniyalik ovoz
fayli, `interruption-level: time-sensitive`; "critical alert" ruxsati Apple'dan so'ralmaydi **[F]**.

### 6.4. H0-S0 da aniqlangan (kod va reja farqi)

Tayyor Android moduli (`partner/mobile/ALERT_NOTES.md`, "Server contract") va kod rejadan farq qilgan joylar; yuqoridagi
jadvallar shunga moslandi. Aniq shakllar: `packages/api-spec/fixtures/partner/` (README bilan).

- Vaqtlar: UTC, millisekund bilan (`2027-01-15T08:00:15.250Z`). Rad javoblarida bo'sh `data` doim obyekt (`{}`).
- Ilova yo'llarida `Idempotency-Key` yo'q: har birini takrorlash zararsiz, javob hech qayerda saqlanmaydi. Faqat
  `/pos/order-alerts/{order_uuid}/ack` uni ixtiyoriy qabul qiladi (hamma `/pos` o'zgarishlari shunday hujjatlangan).
- `ClientErrorApp` `backend/app/Domain/ClientErrors/` da (`Enums` da emas). Enumlar `OrderAlert*` deb nomlangan:
  `AlertKind`, `AlertState` monitoringda band. `Contracts/` papkasi kerak bo'lmadi.
- Filial o'chirilganda uning obuna qatorlari birga o'chadi (sozlama, tarix emas). Signal qatori buyurtma bilan birga
  filialni ushlab turadi (mavjud rad javobi).
- `order_alerts.next_ring_at` va `rings_sent` `RevisionMap::QUIET_COLUMNS` da: 30 soniyalik takror panel va kassaning
  ETag larini o'zgartirmaydi. Shuning uchun `version` ham takrorda **oshmaydi** (faqat pog'ona va holat o'zgarganda).
- H0-S1: yetkazish qatori **pushdan oldin** yoziladi (qabul xabari yuborish javobidan oldin kelishi mumkin).
- `PUT /me/order-alert-subscriptions` ham 409 `last_listener` beradi (hal qilindi, 5.3).
- `alerts` navbati alohida bo'lganda (`PARTNER_ALERTS_QUEUE=alerts`) `/health` va monitoring navbat ro'yxatida ko'rinadi:
  eng kechikkan ishi 2 daqiqadan oshsa `backlog` (`HEALTH_ALERTS_AGE_WARN_MINUTES`). Umumiy navbatda (`default`) ham shu
  chegara ishlaydi, lekin kamida bitta do'konda bayroq yoqilgach; bayroq `default` da yoqilsa admin javobida `warning` bor.

### 6.5. H0-S1 da aniqlangan (signal dvigateli)

- **Bazani zaxiradan tiklagandan keyin** `order_alerts` raqamlagichini oldinga suring: telefonlar eski `alert_id` va
  `seq` ni eslaydi, takror raqamli signal **chalmaydi**. Yozish yo'li yopiq paytda, sxema egasi sifatida:
  `SELECT setval('order_alerts_id_seq', nextval('order_alerts_id_seq') + 100000);`
- **Kim yopganini tarix aytadi**, hodisa emas: tinglovchi ham, keyingi takror ham `order_status_history` ni o'qib bir xil
  xulosaga keladi. Takror yopgan bo'lsa `ack_via = unknown`.
- `ready`, kuryer va `delivered` ga o'tishlarda tinglovchi hech narsa o'qimaydi (bayroqni ham): signalni undan oldingi o'tish
  yopgan, yopilmay qolgani keyingi takrorda yopiladi.
- Tinglovchi signal qatorini ko'pi bilan 250 ms kutadi, keyin voz kechadi va ishchiga topshiradi.
- `alerts:sweep` bayrog'i yoqiq do'konlarning oxirgi 10 daqiqadagi, signalsiz qolgan buyurtmalariga signal ochadi; faqat
  bayroq o'chgani uchun tugagan signalni bayroq qaytgach **yangi `alert_id`** bilan davom ettiradi (telefon to'xtatilgan
  raqamni eslab qoladi), birinchi 10 daqiqasi tugaguncha.
- Signal ishlari Redis'ga alohida ulanish bilan qo'yiladi (`AlertQueue`: ulanish 1 s, javob 2 s) va birinchi rad
  javobidan keyin to'xtaydi: Redis o'chganda buyurtmani qabul qilish har telefon uchun alohida kutmaydi.
- `ring` rejimida telefoni bor hech kim bo'lmasa (yagona odam "ishda emasman") 2-pog'ona **darhol**; hech kimda **tayyor**
  telefon bo'lmasa u ham, SMS 30 s da; faqat bog'langan telefon bo'lsa ikkalasi 90 s da (4.5).
- Faqat ega va menejer chalinadi va "eshituvchi" sanaladi. Kassir yoki ofitsiant uchun `ring` yoki `escalation` ni
  saqlash 403 `role_not_supported`; eski qatori hisobga olinmaydi (ilova ularni kiritmaydi, javob bera olmaydi).
- SMS: yuborilganlar sanaladi (shlyuz rad etgani ham); do'kon kuni o'z vaqt mintaqasida, platforma soati soat boshidan.
- Bayroq signal chalayotganda o'chirilsa: keyingi takrorda `void` va hamma telefonga `stop` ("Signal to'xtatildi").
- Naqd buyurtma 10 daqiqa javobsiz: markaz ro'yxatida (`order_unaccepted`), qabul muddati uzunroq sozlangan bo'lsa ham.

### 6.6. H1-S0 va H1-S2 da aniqlangan

- **Keshbek** bilan to'langan buyurtma puli balansga qaytadi: `refund` ga `balance` qo'shildi. Pul bir necha yo'l bilan
  qaytishi mumkin (Paylov va Click): `refund` eng og'iri, `refunds` hammasi, `paid_amount` ularning yig'indisi.
- `expect_status` qulf ostida solishtiriladi, "shu holat takrori" dan keyin, qolgan hamma tekshiruvdan oldin. Mavjud `from`
  opsiyasi (422) to'g'ri kelmaydi: unda hozirgi holat aytilmaydi. Oldindan ko'rish bilan bekor qilish orasida holat
  o'zgarmay tushgan to'lovni `expect_status` ushlamaydi: buning uchun `refund` va `paid_amount` (qulf ostida `RefundPlan`
  bilan solishtiriladi, hamma raddan keyin: bekor qila olmaydigan odam pul haqida hech narsa bilmaydi).
- "Ali qabul qildi": `GET /staff/orders/{uuid}` va `POST .../status` javobida `accepted_by: {id, name} | null`, faqat
  `partner_app` yoqiq do'konda. Tizim qabul qilgan (onlayn to'langan) buyurtmada `null`.
- `linked_stores` ni signalning o'zi aytadi (`LinkedPhones::of` va `hearing`): isbotlanmagan raqam boshqa do'kon nomini
  ham ko'rsatmaydi, u yerda `off` yoki "ishda emasman" bo'lgan do'kon ham chiqmaydi. Buning uchun boshqa do'kondagi obuna
  qatorlari ataylab ijara chegarasidan tashqarida o'qiladi (`TenantRls::asApp`): faqat shu odamning o'z hisoblari,
  tashqariga faqat "chaladi / chalmaydi" chiqadi.
- `bootstrap` so'rovlari soni filial va xodimlar soniga bog'liq emas (test ushlab turadi).
- Versiya siyosati mavjud reliz reyestrida (`pos_app_releases`, `app = partner`): `min_build` `minimum_from` dan keyin
  kuchga kiradi. Keyinga e'lon qilingan yangi minimum kuchdagisini bekor qilmaydi; kassalarda ham shu xato bor edi va
  tuzatildi (`GET /terminal`, ulash, egaga xabar). Reyestrda `ios` yo'q (H3).
- `GET /staff/alerts` hamkor ilovasidan kassir yoki ofitsiant so'rasa 403 `role_not_supported` (1-bo'lim: ilova ega va
  menejerniki; bo'sh ro'yxat "signal yo'q" degan noto'g'ri javob bo'lar edi). Panel va Mini App'da ular ro'yxatni
  `orders.manage` bilan avvalgidek o'qiydi.
- `PushContent` da to'rt maydon hali yo'q: `AlertFcmClient` qoldi, tozalash maydonlar kelgandan keyingi shartnoma qadamida.
- H1-A uchun bor: ro'yxat (`scope`, `status`, `date`, ETag), tafsilot, holat, `GET /couriers`,
  `POST /orders/{uuid}/assign-courier`, mijoz telefoni (`orders.manage`), jonli ulanish sozlamasi (`GET /realtime`).
  `assign-courier` javobi boshqa shaklda (`Order`; panel va Mini App shuni o'qiydi, o'zgartirilmadi): undan keyin
  tafsilot qayta o'qiladi. Taklif (qilinmagan): ilovaga alohida `POST /staff/orders/{uuid}/courier`, javobi tafsilot
  shaklida. Keyingi mumkin holatlar: `next_statuses` (`NextStatuses`; test har holatni haqiqiy yo'ldan so'rab
  solishtiradi). Kuryer ilovasi (`DeliveryTracker`) ulansa, uning radlari bu ro'yxatda hali hisobga olinmaydi.

### 6.7. H1-I da aniqlangan

- **Ochiq ilova va push bitta qoidada** (`AlertReach`): `GET /staff/alerts` ning har signalida `ring`. `false`: shu odam
  shu telefonda hozir chalmaydi (`off`, "ishda emasman", 2-pog'onagacha `escalation`, shu telefonda o'chirilgan).
  Signalning o'zi ro'yxatda qoladi, karta ko'rinadi. Boshqa hech kimning telefoni chala olmasa, `off` va "ishda emasman"
  ga qaralmaydi: `true`. Rejim yoki hamkasb telefoni o'zgarsa ETag ham o'zgaradi; vaqt o'zi o'zgartiradigan paytda ham
  (2-pog'ona, "ishda emasman" tugashi) eski ETag 304 bermaydi.
- **Buyurtma raqami bo'yicha qidiruv** (`q`): to'liq raqam yozilsa o'sha buyurtma birinchi, undan keyin shu harflar bilan
  boshlanadigan uzunroq raqamlar (avval ular ko'rinmasdi).
- `scripts/partner-e2e.sh` va `e2e/partner`: haqiqiy server, navbat ishchilari va Reverb; ilova tomoni `partner_data`.
  FCM va SMS shlyuzi o'rnida yozib oluvchi o'rinbosar, tashqariga bitta ham chaqiruv yo'q (bo'lsa, test qizil).

### 6.8. H2-S0 da aniqlangan

H2 yo'llarining shakli va hamma rad: `packages/api-spec/fixtures/partner/` (`pause.*`, `today*`, `alert_settings.*`,
`sms_phones.*`, `branches.list`). Matnlar `PartnerAnswer` da (`branchNotOpen()`, `phoneLimit()`...), test ikkalasini solishtiradi.
Qurilmagan yo'l 501 `not_implemented`: `ContractRoutesTest::NOT_BUILT` va `Tenancy/routes.php` dagi `uncovered` H2-S3 bilan bo'shaydi.

**Pauza**

- **Qo'lda yopilgan filial** (`status` `active` emas yoki `is_active` false, ochiq pauza yo'q): 409 `branch_not_open`, hech narsa
  yozilmaydi. Shuning uchun `previous_status` doim `active` (bazada ham shart): pauza tugashi yopiq filialni ocholmaydi.
- **Pauza paytida qo'lda o'zgartirish** (`PATCH /owner/branches/{id}`): yuborilgan `status` ni odam tanlagan: shu
  tranzaksiyada pauza tugaydi (`status_changed`, `ended_by` shu odam) va tanlangan holat qoladi, `temporarily_closed` ham (u pauza tufayli
  allaqachon yozilgan bo'lsa ham). Shuning uchun panel va Mini App shakli **faqat odam o'zgartirgan maydonni** yuboradi (H2-F; ish vaqtini ham)
  va pauzadagi filialda holatni "Pauzada" deb ko'rsatadi: undan "Vaqtincha yopiq" ga o'tish ham tanlov. Holat filial qulfi ostida o'qilgan
  qator bilan solishtiriladi. `is_active` pauzaga tegmaydi: ochilish uchun ikkalasi ham kerak.
- `branches:end-pauses` qatorni filial qulfi ostida qayta o'qiydi: qator ochiq, muddati o'tgan **va** filial hali
  `temporarily_closed` bo'lsagina `active` qaytaradi; holat boshqa bo'lsa faqat qator yopiladi (`status_changed`). Bayroqqa bog'liq emas.
- **Ikki pauza bir vaqtda = bitta**: filial qatori qulflanadi; ikkinchi `POST` ochiq qatorning `until` va `reason` ini almashtiradi
  (uzaytirish ham, qisqartirish ham), `started_at`, `created_by`, `previous_status` qoladi. Qisman unikal indeks oxirgi to'siq.
  `minutes` server soati bilan so'rov paytidan sanaladi: takror so'rov muddatni bir necha soniya suradi, zararsiz.
- **`until_close`**: filial hozir ichida turgan ish vaqtining oxiri, do'kon vaqt mintaqasida (`working_hours`, `BranchHours` qoidasi; o'z vaqti
  yo'q filialda do'konniki). Pauza **yopilishda** tugaydi, keyingi ochilishda emas: ilovadagi "23:00 gacha" so'zi rost qoladi, undan keyin
  mijozga filialni ish vaqtining o'zi yopib turadi.
  Tungi filialda (18:00–03:00) soat 20:00 da ertangi 03:00, 01:00 da shu kunning 03:00 i. Kecha-yu kunduz ishlasa 422
  `no_closing_time`, ish vaqtidan tashqarida 422 `outside_hours`. `minutes` istalgan paytda, ish vaqti oxiridan o'tsa ham.
  Ish vaqti pauza paytida o'zgarsa `until` qayta hisoblanmaydi.
- **Ish vaqti** (H2-F, egasining qarori): mijoz buyurtmasini filial **o'z ish vaqtida** oladi, do'konniki undan qisqa yoki uzun bo'lsa ham;
  o'z vaqti yo'q filial do'kon vaqtida ishlaydi. Bitta qoida, `App\Domain\Marketplace\BranchHours`: ikkala vaqt bor va har xil bo'lsa
  ochilish kiradi, yopilish kirmaydi, yopilish oldin bo'lsa tungi; teng bo'lsa sutka bo'yi; do'kon vaqt mintaqasida.
  - Uni so'raydi: checkout va oldindan hisob (olib ketish, radius, hududlar), `/delivery/quote`, do'kon kartasi, menyu, lenta, do'konlar va
    olib ketish ro'yxati (eng yaqin **hozir ochiq** filial), `GET /catalog/availability`, `working_hours` va `is_open_now`, `until_close`.
  - Undan ustun: do'konning qo'lda yopilishi (`stores.is_open`), blok, qarz limiti, kassa jimligi (o'zgarmadi). Kassa, zal, agregator va POS
    buyurtmasi filial soatini so'ramaydi (o'zgarmadi).
  - Karta: birorta filial hozir ola olsa ochiq; yopiq bo'lsa `opens_at` eng yaqin ochilish ("09:00"), qo'lda yopilgan yoki ishlaydigan filialsiz
    do'konda `null`. `branches[].is_open` har filialda. Hujjatda javob emas, filiallar soatining o'zi turadi (`WorkingBranches`, `StoreSchedule`):
    keshlangan karta daqiqasida yozuvsiz almashadi. Sxema `m2.6`, qo'shimcha so'rov yo'q.
  - `pickup_at` li buyurtma o'z vaqti bilan baholanadi. Hozirgi payt bugungidan ortiq ahamiyat olmaydi: do'kon soati **yoki** filial soati hozirni
    qamrasa yetadi.
  - Rad matni soat bilan: "Uzr, filial hozir yopiq. Filial 09:00–18:00 ishlaydi."; hududda `branch_closed` va `data.hours`. Pauza yoki qo'lda
    yopilgan filialda soat aytilmaydi.
  - Shakllarda "24 soat" endi `00:00`–`00:00` yuboradi: bo'sh vaqt "do'kon bo'yicha" degani. Deploydan oldingi tekshiruv: OPERATIONS 52.1.
- **`DELETE`**: ochiq pauza bo'lmasa 200, `pause: null`, hech narsa o'zgarmaydi. Muddati o'tgan, lekin buyruq hali yopmagan pauzani ham
  tugatadi. `until` dan keyin bir daqiqagacha `pause` ko'rinib turishi mumkin: ilova "hozir ochiladi" deydi.
- **Filial o'chirilsa** pauza va SMS sozlamasi u bilan o'chadi, o'chirishga to'sqinlik qilmaydi.
- **Kassa**: `GET /catalog/availability?branch_id=` javobi pauza bilan o'zgarmaydi (6.2 izohi, H2-S3 ning bitta sharti); `branch_id`
  siz bugungidek. Zal, kassa, ochiq smena va qabul qilingan buyurtmalar davom etadi; pauzagacha tushgan buyurtma signali chaladi.
- **Mijoz**: bugungi `temporarily_closed` dagidek: olib ketish ro'yxatida, hududda va checkout'da filial yo'q. **Birorta ishlayotgan
  filiali yo'q do'kon** (`status` `active` va `is_active`) kartada, menyuda, lentada va olib ketish ro'yxatida yopiq, pauza bo'lsa ham,
  filial qo'lda yopilgan bo'lsa ham (H2-F; avval faqat pauzada). Sabab: checkout bunday do'konni baribir rad etadi, "ochiq" karta mijozni
  savat to'lguncha aldar edi. Belgi hujjatning o'zida (`WorkingBranches`, qo'shimcha so'rov yo'q), filial holati, `is_active` yoki ish vaqti
  o'zgarsa hujjat yangilanadi; `Store::is_open`, kassa va panel o'zgarmaydi. Mijozga sabab va vaqt aytilmaydi.
- **Kimga aytiladi**: push, SMS, Telegram yo'q. Kim qachon qo'ygani: jurnal (`branch.paused`, `branch.pause_ended`),
  `AvailabilityJournal` (Eloquent orqali yozilsin: u `Branch` ning `updated` hodisasida) va filial javobidagi `pause`.
- `pause` kaliti filial javoblarida (ro'yxat, bitta, yaratish, o'zgartirish) **faqat `partner_app` yoqiq do'konda** (tayyor);
  `bootstrap` ga qo'shilmadi. `branch_pauses` do'kon reviziyasini suradi (`RevisionMap`).
- **Oxirgi eshituvchi** (`AlertPreferences::guarded`) faqat `active` filialni sanaydi: pauzadagi filialning oxirgi eshituvchisi "ishda
  emasman" deya oladi va filial eshituvchisiz ochiladi. H2-S3: ochiq pauzasi bor filial u yerda `active` deb olinadi (test bilan).

**Stop-list** (H2-F)

- `GET` va `POST /owner/stop-list` yozuvida `closes: {products, variants}`: shu yozuv sababli sotib bo'lmaydigan taomlarning `id` lari,
  faqat `partner_app` yoqiq do'konda. Avval to'xtatilgan masalliqning taomi "Menyu" da yoqiq tugma bilan turardi, kassa va checkout esa rad etardi.
- Qoida kassa va checkout'niki (`StopCloses`): masalliq unga majburiy bog'langan taomni yopadi (`IngredientStops`); qo'shimcha majburiy
  tanlovi bor taomni, guruhda qolgani yetmasa (`OrderLineBuilder::resolveModifiers`; to'xtatilganlarning hammasi aytiladi); shular va to'xtatilgan
  taomning o'zi uni ichiga olgan kompleksni (`MealSets`) va majburiy tanlovi qolmagan komboni (`Combos`) yopadi. Yozuv o'z taomini aytmaydi.
  Qo'shimcha tufayli yopilgan taom kompleksni yopmaydi: kassa ham shunday. Bugungi menyuda yo'qlik va qozon qoldig'i bu yerda emas.
- Taom hamma o'lchami bilan yopiladi, `variants` bugun doim bo'sh. So'rovlar soni yozuvlar soniga bog'liq emas (test bilan).
- Ilova, panel va Mini App bunday taomni "sotilmaydi" deb, sababining nomi bilan ko'rsatadi va yoqadigan tugma bermaydi.

**"Bugun"**

- Kalendar kuni, do'kon vaqt mintaqasida. Raqamlar **`GET /owner/reports/sales?from=bugun&to=bugun` ning `summary` si**
  (`OwnerAnalyticsService::ordersBetween` + `groupTotals` + `average`), nomlari ham o'sha: panel bosh sahifasi bilan tiyingacha mos.
  Rejaning avvalgi matnidagi `OrderReportService` emas: u kunni `updated_at` bo'yicha oladi. `GET /owner/reports/day` (kassa kuni) ham boshqa raqam.
  Buyurtma qo'yilgan kuni bo'yicha; `revenue` = yetkazilganlar jami, qaytarilgani kirmaydi; `canceled_count` rad etilganlar bilan.
- Signal: PARTNER_APP.md pilot so'rovi (5.1) qoidasi, shu kuni boshlangan signallar (`started_at`). `answered_count` = `acked`; `missed_count` =
  `expired` yoki 300 soniyadan kech javob (kech javob ikkalasida ham sanaladi); `void` hisobga kirmaydi; `median_seconds` = `acked_at` − `started_at` medianasi, butun soniya.
- `branch_id` siz butun do'kon; filialga bog'langan xodim `branch_id` siz so'rasa o'z filiali (javobda nomi bor). Kesh 60 s, kalitida do'kon, filial
  va kun; `computed_at` keshlangan payt, `server_time` hozir.

**SMS va qo'shimcha raqam**

- Sozlama har filialniki, `branch_id` doim yoziladi. Qator yo'q = SMS yoqiq, raqam yo'q. `sms_enabled: false`: shu filial signalida hech kimga SMS yo'q (egaga ham).
- **Kimga**: ega(lar), keyin qo'shimcha 1 va 2, keyin menejerlar; bir raqam bir marta, jami ko'pi bilan 3 ta (`max_recipients`).
- **Oluvchi = raqam** (H2-F): signal davomida almashtirilgan qo'shimcha raqam yangi oluvchi, unga ham SMS boradi; ega yoki menejerning raqami
  qo'shimcha qilib yozilsa yoki o'chirilsa u o'sha odam bo'lib qoladi, ikkinchi SMS bormaydi. Raqamning o'zi `order_alert_deliveries` ga
  yozilmaydi: qaysi raqam ekani tasdiqlangan vaqtidan bilinadi, shuning uchun signal ketayotganda o'chirilib qayta tasdiqlangan **o'sha** raqamga yana bir SMS boradi.
- **Tasdiqlash**: `POST …/sms-phones` kod yuboradi va **hech narsa saqlamaydi**; `confirm` raqam va kodni birga oladi, raqam shundan keyin birinchi
  bo'sh `n` ga yoziladi. Allaqachon bor raqamning `confirm` i kodsiz ham 200 (yo'qolgan javob); `phone_limit` bo'lsa kod sarflanmaydi.
  Ro'yxat to'la va raqam shu ro'yxatda bo'lsa `POST …/sms-phones` avval **`phone_exists`** deydi (`phone_limit` emas): raqam allaqachon SMS oladi, hech narsani o'chirish
  shart emas. Beshinchi xato kodning o'zi `code_expired` (urinishlar tugadi, yangi kod kerak); undan oldingilari `code_invalid`.
- **Kod boshqa hech narsani ochmaydi**: `phone_verifications.purpose = partner_sms_phone`. Aks holda do'kon begona odamdan "SMS sozlamasi kodi" ni
  so'rab olib, uning hisobiga kirar edi. H2-S3: `PhoneOtpService` ga `purpose` parametri; kirish yo'llari faqat `purpose IS NULL` ni, bu yo'l faqat
  o'zinikini ko'radi, qidirishda ham, sarflashda ham, eski kodlarni tozalashda ham (avval yiqiladigan test: bu kod bilan kirib bo'lmaydi, kirish kodi bilan raqam qo'shib
  bo'lmaydi). SMS matni: "RIZQIM: raqamingizga buyurtma haqida SMS kelishi uchun kod: 123456. O'zingiz so'ramagan bo'lsangiz, hech kimga aytmang."
  (do'kon nomi yozilmaydi: do'kon uni o'zi o'zgartiradi, birovga xohlagan matnni yuborish yo'li bo'lib qolardi).
- **Chegaralar**: `otp-send` (odam va raqam bo'yicha 1/daqiqa, 5/soat), `otp-verify` (10/daqiqa), kod 5 daqiqa va 5 urinish, platforma SMS byudjeti: bor. Ustiga do'konga kuniga 10 ta
  (`partner.sms_phones.codes_per_store_daily`): H2-S3 uni kod **shlyuzga berilayotganda** sanaydi va 429 (`Retry-After` bilan) beradi. `throttle:` bo'lmadi: Laravel uni ruxsatdan oldin ishlatadi, ruxsatsiz xodim do'kon
  chegarasini tugatib qo'yardi.
- **O'chirish**: `n` bo'yicha, ikkinchi raqamning `n` i o'zgarmaydi; yo'q raqamni o'chirish 200.
- **Yashirish**: javobda, jurnalda, logda faqat `+99890*****67` (`AuditRedactor::maskPhone`), egaga ham. To'liq raqam faqat so'rov tanasida va
  `partner_alert_settings` da; `order_alert_deliveries` da faqat `extra_phone_no`. Raqam egasi hisobini o'chirsa, raqami hamma do'kon sozlamasidan ketadi (tayyor).

**Kassa "Ko'rdim" ni qachon ko'rsatadi**

- `GET /pos/orders?scope=open` qatorida `awaits_seen: true`: buyurtma signali `kind = seen`, holati `ringing` yoki `expired`, `acked_at` bo'sh. Boshqa payt kalit yo'q. Shu ro'yxatning o'z so'rovi ichida, qo'shimcha so'rov ham, flag o'qish ham yo'q; `ETag` filial reviziyasi bilan yangilanadi (`order_alerts` uni siljitadi).

## 7. Umumiy qismlar: `packages/dart/rizqim_mobile`

Rejalararo kelishuv (`REVIEW9.md`, 7-band): nomi **`rizqim_mobile`**, **bir marta** ajratiladi (U qadami: kuryer
integratori, K1 merge bo'lgan zahoti, sof ko'chirish, nusxa yo'q); hamkor va mijoz ilovalari ikkalasi shundan
foydalanadi (9-bosqichning `rizqim_app` nomi va "nusxadan boshlash" yo'li bekor).

**Paket tarkibi (aniq ro'yxat, ikkala reja shunga tayansin):**

| Katalog | Nima | Parametr (ilova beradi) | Hozir qayerda |
|---|---|---|---|
| `config/` | `AppConfig` asosi (`--dart-define`: API manzili, Firebase qiymatlari, build raqami) | ilova nomi | `courier/lib` (K0-A) |
| `session/` | Xavfsiz token ombori (Keystore), qurilma uuid'i, sessiya boshqaruvchisi: bitta oqimda refresh, 401 da "hammasini o'chir" chaqiruvi | `deviceType`; o'chirish chaqiruvi | `courier/lib/src/shell` (K1-A2) |
| `login/` | Telefon + kod ekranlari va oqimi, 429 va xato matnlari, hisob tanlash (409 `account_selection_required`) | `account` (`staff` / `customer`), `deviceType`, kirgandan keyingi yo'l; mijozga xos tasdiqlar mijoz ilovasida qoladi | `courier/lib/src/features/login` (K1-A2) |
| `push/` | Firebase'ni ishga tushirish, ruxsat so'rash yordamchisi (qachon so'rashni ilova hal qiladi), token ro'yxatga olish va aylanishi (`/devices`), chiqishda tokenni olib tashlash, kanallarni yaratish, bosilganda yo'naltirish | kanallar ro'yxati, yo'naltirish chaqiruvi | `courier/lib/src/platform` (K1-A4) |
| `update/` | Yangilanish darvozasi: uch belgi (426, `min_build`, `release.state`) uchun bitta vidjet | qaysi yo'llar yopilmasligi | K1-A2 |
| `errors/` | Xato yig'gich: navbat, tozalagich, yuborish (`POST /client-errors`) | `ClientErrorApp` qiymati | `courier/packages/courier_data/lib/src/errors/*` |
| `l10n/` | Tarjima reyestri (xususiyatlar o'z jadvalini ulaydi) va "uch tilda bo'sh kalit yo'q" test yordamchisi | — | K1-A2 |
| `links/` | Havola ochuvchi (`tel:`, xarita, https) | — | K1-A4 |
| `vendor_guides/` | Ishlab chiqaruvchi yo'riqnomalari: matn va rasmlar (kuryer va hamkor; mijoz ishlatmaydi) | — | K3-A6 yoki H1-A4, qaysi biri oldin |

**Kirmaydi:** har ilovaning ma'lumot paketi (`courier_data`, `partner_data`, `customer_data`), pul turi (mijoz),
smena, joylashuv va amallar jurnali (kuryer), signalning Kotlin moduli va to'liq ekranli signal oynasi (hamkor).
`rizqim_api` (kirish API'si, jonli kanal, `rev`) va `rizqim_ui` (mavzu, tugmalar, oflayn banner) o'z joyida qoladi.

**U qadami.** Egasi: kuryer integratori, bitta agent, K1 merge bo'lgan zahoti, K2 ilova ishlari boshlanishidan oldin.
Fayl maydoni: `packages/dart/rizqim_mobile/**`, `courier/lib/src/**` (faqat importlar), `courier_data/lib/src/errors/**`
(ko'chadi). Ish maydoni a'zosi satri P qadamida qo'shilgan. Avval yiqiladigan test: `rizqim_mobile` `courier`
importisiz yig'iladi; kirish oqimi `deviceType = partner_mobile` va `account = customer` bilan o'tadi; kuryerning hamma
testi yashil. Qaytarish: PR revert.

**PHASE7 ga yozilishi kerak (men repozitoriyni tahrir qilmayman; koordinator vazifasi):**
1. "U qadami: K1 merge bo'lgach kuryer integratori kirish, sessiya, push, yangilanish, xato yig'gich, tarjima reyestri va
   havola ochuvchini `packages/dart/rizqim_mobile` ga sof ko'chiradi (PHASE8 7-bo'lim)."
2. "K1-A2 va K1-A4: shu sinflar ichida `courier` nomli doimiy saqlanmaydi; `account`, `deviceType`, kanallar ro'yxati,
   `ClientErrorApp` parametr sifatida olinadi."
3. "P qadami: K0 dan keyin bitta agent yangi ish maydoni a'zolarini (hamkor, mijoz), mijoz ilovasi paketlarini va ikkala
   CI ishini qo'shadi."

**Zaxira (K1 yoki U kechiksa):** H1-A2 kirish va sessiyani `rizqim_api` ning `AuthRemote` i ustida to'g'ridan-to'g'ri,
`partner/mobile/lib/src/tmp_shared/` ichida yozadi; U o'tgach shu katalog o'chiriladi va importlar almashtiriladi (bitta
kichik PR). H0, H1 ning server qismi va H1-A1 U ni umuman kutmaydi.

Ilovaning o'z paketi: `partner/mobile/packages/partner_data` (modellar, repozitoriylar, `FakePartnerServer`
fiksturalardan), kuryerdagi `courier_data` kabi. Reliz ishi: K4-3 `release-courier.yml` naqshi bo'yicha qayta
ishlatiladigan ish fayli + ilova bo'yicha chaqiruvchi (H3-3).

## 8. To'lqinlar

Har to'lqin = bitta PR, `partner_app` o'chiq. Har to'lqin **S0 shartnoma qadami** (yolg'iz agent) bilan boshlanadi.
**Umumiy fayllar faqat S0 va integratorda**, va boshqa yo'nalishning (kuryer, mijoz) S0 qadami bilan **hech qachon bir
vaqtda emas** (koordinator navbat beradi): `routes/api.php` (bitta `require`), `routes/console.php`, `TenantRls.php`,
`RevisionMap.php`, OpenAPI va yaratiladigan klientlar, `docs/API.md`, `Features.php`, `NotificationType.php`,
`DeviceApp.php`, `ClientErrorApp.php`, `NotificationMessage.php`, `NotificationRouter.php`,
`SendStaffNewOrderPush.php`, `AdminOrdersServiceProvider.php`, `docker-compose.yml`, `ci.yml` (faqat RLS jadval soni).
**Hamkor to'lqinlari tegmaydi:** `pubspec.yaml`, `pubspec.lock`, `ci.yml` dagi ilova ishlari,
`scripts/check-app-versions.sh` (P qadami); `PushContent.php`, `FcmClient.php` (K1-S2 yoki keyingi shartnoma qadami);
`OrderStatusService.php`, `CreateOrderAction.php` (K4 gacha faqat kuryer to'lqinlari). Yagona tegish buyurtma
nazoratchisiga: `StaffOrderController::updateStatus` ga `expect_status` (H1-S2); bu faylda hozir kuryer to'lqinining
commit qilinmagan o'zgarishi bor **[T]**, shuning uchun faqat koordinator bergan oynada.

```
P   (koordinator) ish maydoni a'zolari, CI ishlari
H0  Poydevor          S0 shartnoma → S1 signal dvigateli ‖ A ilova karkasi + Kotlin + sinov APK → [TEL] H0-T
U   Umumiy paket      (kuryer integratori, K1 dan keyin)
H1  Signal+buyurtma   S0 → S2 ‖ A1 ‖ A2 → A3 ‖ A4 ‖ W → I
H2  Boshqaruv         S0 → S3 ‖ A5 ‖ A6 ‖ P ‖ W → I
H3  iPhone, sinov, reliz, pilot
H4  Masofadan tasdiq  (v1 dan tashqari; alohida tekshiruv)
```

### H0 — Poydevor

Bog'liqlik: K0 merge (bayroq middleware va `Features.php` commit qilingan **[T]**; `courier/**` va telefon bilan kirish
Dart'da hali commit qilinmagan) va **P qadami** (ish maydoni a'zosi `partner/mobile`, CI ishi `partner-app`, APK hajmi
tekshiruvi, `check-app-versions.sh`). K1–K4 kerak emas. `PushContent` o'zgarishini kutmaydi (6.1).

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| H0-S0 | **Shartnoma** (yolg'iz): 6.1 ning H0 migratsiyalari (`order_alerts`, `order_alert_deliveries`, `order_alert_subscriptions`, `devices` + 2 ustun), modellar, enumlar, `config/partner.php`; `routes/api_partner.php` (6.2 ning H0 yo'llari: FormRequest, resurs, 501); `Features::PARTNER_APP`, `NotificationType::ORDER_ALERT`, `DeviceApp::PARTNER`, `ClientErrorApp::PARTNER_MOBILE`; `NotificationMessage` ga ixtiyoriy qurilma turlari maydoni va `NotificationRouter` da hisobga olish; `UnseenPaidOrdersSource` (bo'sh javobli) va uni ro'yxatga qo'shish; navbat nomi sozlamasi va `docker-compose.yml` satri (joylash o'zgarishi deb belgilanadi); `routes/console.php` ga ikki jadval satri (`alerts:sweep`, tozalash); fiksturalar, OpenAPI, TS va Dart klient; RLS va `RevisionMap` | `backend/database/migrations/**`; `backend/app/Domain/Partner/{Models,Enums,Http,Contracts}/**`; `backend/routes/api_partner.php`, `backend/routes/api.php` (bitta `require`), `backend/routes/console.php` (2 satr); `backend/config/partner.php`; `backend/app/Support/Tenancy/TenantRls.php`; `backend/app/Domain/Realtime/RevisionMap.php`; `backend/app/Enums/{NotificationType,DeviceApp}.php`; `backend/app/Domain/ClientErrors/ClientErrorApp.php`; `backend/app/Features/Features.php`; `backend/app/Services/Notifications/{NotificationMessage,NotificationRouter}.php`; `backend/app/Services/Admin/Orders/Attention/UnseenPaidOrdersSource.php`, `backend/app/Providers/AdminOrdersServiceProvider.php` (1 satr); `docker-compose.yml` (1 satr); `packages/api-spec/**` va yaratiladigan klientlar; `.github/workflows/ci.yml` (faqat RLS jadval soni); `backend/tests/Feature/Partner/Contract*` | yopiq dunyo tekshiruvlari; har yo'l 501 va fikstura shakliga mos; bayroq o'chiq: 403 va `SendStaffNewOrderPush` xabari bayt-bayt bugungidek; qurilma turlari maydoni bo'sh bo'lsa router bugungidek; A do'kon B qatorini ko'rmaydi; markaz roli `order_alerts` ni o'qiy oladi; navbat sozlamasi bo'sh bo'lsa ishlar `default` ga tushadi |
| H0-S1 | **Signal dvigateli**: tinglovchilar (ochish, yopish; sinxron; 4.3), `ack_via` ni so'rovdan aniqlash, `OrderAlerts` servisi; qabul qiluvchilar (obuna standarti, "ishda emasman", bog'langan hisoblar 5.3; tayyorlik filtr **emas**); "kassa birinchi" qoidasi; `RingOrderAlert` (buyurtmani qayta o'qiydi, o'zi yopadi) va `SendAlertRing` (`tries = 1`, eskirgan bo'lsa tashlaydi); `AlertFcmClient` (6.1); `alerts:sweep`; pog'onalar: Telegram eslatmasi, SMS (`SmsServiceInterface` to'g'ridan-to'g'ri, standart qabul qiluvchilar, do'kon va platforma chegarasi, navbatchi ogohlantirishi), tayyor telefonsiz tezlashish; `stop` (yuqori ustuvor), `mute`, `test` (15 s kechikish), qabul jurnali; `staff_new_order` ni ikkilanmaslik qoidasi (3-bo'lim) `SendStaffNewOrderPush` da; `UnseenPaidOrdersSource` so'rovi; yo'llar (shu jumladan `/pos/order-alerts/{uuid}/ack`, obuna, `away`); `alerts:field-test`; tozalash | `backend/app/Domain/Partner/Alerts/**`; `backend/app/Listeners/Partner*`; `backend/app/Listeners/SendStaffNewOrderPush.php`; `backend/app/Console/Commands/Alerts*`; `backend/app/Services/Admin/Orders/Attention/UnseenPaidOrdersSource.php`; `backend/tests/Feature/Partner/Alerts*` | naqd buyurtma: darhol `ringing`; to'lanmagan onlayn: signal yo'q; to'lov keldi (tarixda `user_id` bo'sh, to'langan): `kind = seen`, tizim qabuli yopmaydi; xodim to'lanmagan onlayn buyurtmani qabul qilgan, keyin to'lov: signal yo'q; ikki parallel tinglovchi = bitta qator; qabul (ilova, kassa yo'li, Telegram tugmasi) → `acked`, `ack_via` to'g'ri, har chalingan qurilmaga bitta yuqori ustuvor `stop`; **yopuvchi tinglovchi xato bersa, keyingi takror signalni o'zi yopadi va SMS ketmaydi**; **`SendAlertRing` qayta urinmaydi; holat `ringing` bo'lmasa, `seq` eski bo'lsa yoki `next_ring_at` o'tgan bo'lsa yubormaydi**; `ring` va `stop` da `collapse_key` va `notification` bloki yo'q, `ttl` to'g'ri, telefon solishtiradigan vaqt maydoni yo'q; ikki parallel `RingOrderAlert` bir pog'onani bir marta yuboradi; navbat yo'qolsa `sweep` davom ettiradi; menejer bor do'konda ega 90 s da oladi; **`alert_ready_at` bo'sh qurilmaga ham yuboriladi**; tayyor telefoni yo'q filialda 2-pog'ona darhol, SMS 30 s da; **sozlamasiz do'konda SMS egasi va menejerlarning tasdiqlangan raqamiga ketadi**; do'kon chegarasi (20) va platforma chegarasi (soatiga 200) dan oshmaydi, oshganda navbatchi ogohlantirishi; SMS matnida va jurnalda shaxsiy ma'lumot yo'q; kassa 3 daqiqa ichida ko'ringan filialda (`app` bo'sh terminal ham) 15 s gacha push yo'q, kassa ko'rinmasa darhol; `kind = seen` da kassa kechikishi yo'q; `mute` faqat o'sha qurilmani to'xtatadi; "ishda emasman": chalmaydi, oxirgi tinglovchi 409; bog'langan hisob: bir xil tasdiqlangan raqamli boshqa do'kon qurilmasi oladi, boshqa raqamli hech qachon, sozlama o'chiq bo'lsa olmaydi; **`order_alert` oladigan odamning `partner_mobile` va `courier` qurilmasiga `staff_new_order` ketmaydi, `web` ga ketadi; hamkor ilovasi yo'q odamga bugungidek**; 300 s javobsiz `seen` markaz ro'yxatida, `ack` dan keyin yo'q; 600 s → `expired`, keyin `ack` qabul qilinadi; bloklangan xodimga hech narsa; mavjud `OrderLifecycle*`, `PushNotification*`, Mini App e2e yashil |
| H0-A | Ilova karkasi (`uz.rizqim.partner`; P bo'sh karkasni yaratgan bo'lsa uning ustida): `AppConfig`, mavzu, servislar, xususiyat ro'yxatga olish nuqtalari (`features/<x>/l10n.dart`, `routes.dart`, reyestr); Kotlin `alert/`: `AlertMessagingService` (manifestda plagin servisini almashtirish), `AlertNotifier` (ikki kanal: budilnik va oddiy; `stop` uchun ma'lumot kanali), `SeenStore` (oxirgi `seq` va to'xtatilgan signallar, fayl), `RingService` (V2, `shortService`), `ReceiptLog` (fayl), "ilova oldinda" belgisi, "Bezovta qilmang" tekshiruvi; qo'ng'iroq fayli; **sinov ekrani** (4.8: token, kirish, hisoblagichlar, ulashish); `partner_data` karkasi | **faqat** `partner/mobile/**` (shu jumladan `partner/mobile/android/**`, `partner/mobile/packages/partner_data/**`) | JVM: bir xil yoki eski `alert_id` + `seq` chalmaydi; `stop` dan keyin kelgan `ring` chalmaydi; **telefon soati ±1 soat surilganda natija o'zgarmaydi (kodda soat bilan solishtirish yo'q)**; `stop` budilnikni ovozsiz bildirishnomaga almashtiradi; ustuvorlik `NORMAL` bo'lsa V2 servisi ochilmaydi; ilova oldinda bo'lsa bildirishnoma ovozsiz; "Bezovta qilmang" da ovozsiz va `dnd` yoziladi; bog'liqliklar kuryer to'plami ichida (yangi tashqi paket yo'q); reliz APK > 25 MB qizil; **qurilmada: sovuq jarayonda Flutter dvigateli ishga tushmaydi** (H0-T dan oldin) |
| H0-T | Dala sinovi (4.8), natija shu hujjatga | — | **[TEL]** |

Tartib: H0-S0 yolg'iz → H0-S1 va H0-A parallel (fayl maydonlari kesishmaydi) → H0-T. Qaytarish: PR revert; bayroq
o'chiq turganda tinglovchilar hech narsa yozmaydi.

### U — Umumiy paket

7-bo'lim.

### H1 — Signal va buyurtma

Bog'liqlik: H0 merge, U merge (yoki 7-bo'limdagi zaxira). Kuryer biriktirishning yangi yo'llari (`/dispatch/*`) faqat K1
merge bo'lgan bo'lsa. Ichki tartib: A3 va A4 `partner_data` va `FakePartnerServer` ga muhtoj, shuning uchun **A1 va A2
birinchi**, keyin A3, A4, W parallel. Tarjima: har agent faqat o'z `features/<x>/l10n.dart` fayliga yozadi.

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| H1-S0 | Shartnoma: `bootstrap`, `cancel-preview`, `expect_status`; fiksturalar, OpenAPI, klientlar; `PushContent` to'rt maydoni kelgan bo'lsa `AlertFcmClient` ni olib tashlash | H0-S0 dagidek | 501 va shakl; maydonsiz `status` so'rovi bugungidek; ikkala push yo'li bir xil xabar beradi |
| H1-S2 | `bootstrap` (rol tekshiruvi, versiya siyosati, `alert_ready`, `linked_stores`), `cancel-preview` (`CancelPreview`: ko'chirilgan qaror + tenglik testi, 5.6), `expect_status` | `backend/app/Domain/Partner/{App,Orders}/**`, `StaffOrderController::updateStatus` (bitta maydon, koordinator oynasida) | kassir 403 `role_not_supported`; `expect_status: new` + buyurtma `accepted` → 409, holat o'zgarmaydi; **tenglik testi: har pul holatida `cancel-preview` javobi haqiqiy bekor qilish natijasiga mos**; filialli menejer boshqa filialga 404 |
| H1-A1 | Ma'lumot qatlami: modellar, repozitoriylar, jonli kanal, so'rov rejasi, signal ombori (`rev`, `version`), `FakePartnerServer` | `partner/mobile/packages/partner_data/lib/src/**` | hodisa yo'qolsa so'rov signalni topadi; eski `version` yangisini bosmaydi; 401 → hamma ma'lumot o'chadi |
| H1-A2 | Kirish, hisob va filial tanlash, qobiq, sozlamalar (til, o'z obunasi, "ishda emasman", qurilmalar), yangilanish darvozasi, chiqish; "tayyor telefon yo'q" ogohlantirishi | `partner/mobile/lib/src/{features/login,features/settings,shell,l10n}` (hammasi `rizqim_mobile` ustida) | 429; xodim emas; kassir ekrani; ikki do'kon tanlovi va "ikkinchi do'kon signali chaladi, qabul uchun hisob almashtiriladi" matni; uch tilda bo'sh kalit yo'q; eskirgan ilovada signal va qabul ishlaydi; oxirgi tinglovchi "ishda emasman" qila olmaydi |
| H1-A3 | Buyurtmalar: ro'yxat (yangi, faol, bugungi tarix), tafsilot, qabul, rad, holatlar, bekor qilish (5.6: oldindan ko'rish, bosib turish), kuryer biriktirish, mijozga qo'ng'iroq | `partner/mobile/lib/src/features/{orders,order_detail,cancel,courier}` | qabul aloqasiz: 60 s qayta urinish, bitta so'rov natijasi; "Ali qabul qildi"; to'langan buyurtmani bekor qilish bosib turmasdan ketmaydi; rad `expect_status` yuboradi; 360×640 va 412×860 suratlar, bittasi rus tilida |
| H1-A4 | Signal: to'liq ekranli oyna va aylanuvchi ovoz (Q3), "Ko'rdim", "Ovozni o'chirish", boshqa do'kon signali ekrani (5.3), "signal sog'lig'i" ro'yxati (qulflangan ekranda sinov), ishlab chiqaruvchi yo'riqnomalari, qabul jurnalini yuborish, Kotlin modulini yakunlash (H0-T natijasi bo'yicha V1/V2 model ro'yxati; Q5 javobi bo'yicha kanal) | `partner/mobile/android/**`, `partner/mobile/lib/src/{platform,features/alert,features/onboarding}` | soxta platforma bilan har ruxsat holati; kanal o'chiq → to'siq ekrani va `channel_enabled = false`; ilova oldinda: bitta ovoz; boshqa do'kon signalida "Qabul" tugmasi yo'q; **[TEL]** 4.8 jadvali haqiqiy server bilan |
| H1-W | Panel va Mini App buyurtma kartasida "Ko'rdim" (`kind = seen`); panel buyurtmalar doskasida "tayyor telefon yo'q" banneri. (Panel "Signal" sahifasi: v1 da yo'q) | `partner/web/src/**` (`OrderCard`, doska), `customer/miniapp/src/pages/{ManagerDashboard,StaffOrderDetail}*`, `packages/ts/staff` | bayroqsiz do'konda tugma va banner yo'q, mavjud testlar o'zgarishsiz; "Ko'rdim" ikki marta = bitta yozuv |
| H1-I | `docs/API.md`, `docs/PARTNER_APP.md` (pilot SQL so'rovlari bilan), `scripts/partner-e2e.sh`, `e2e/partner`, CI ishi `partner-stack-e2e`, monitoring qoidalari (`alerts_expired_spike`, "signal navbati kechikmoqda"); 501 qolmaganini tekshirish | generatsiya, `e2e/partner/**`, `ci.yml` (integrator) | e2e: naqd buyurtma → ikki menejerda signal → biri qabul → ikkinchisida yopiladi; javobsiz → ega → SMS (soxta shlyuz, sozlamasiz) → `expired`; kassa qabul qiladi → telefonlarga push yo'q; onlayn to'lov → `seen` → "Ko'rdim"; javobsiz `seen` markaz ro'yxatida; B do'kon A signalini ko'rmaydi; Mini App va Telegram qabuli signalni yopadi |

Qaytarish: bayroq. Bayroq o'chsa `partner_mobile` qurilmaga yana `staff_new_order` ketadi.

### H2 — Boshqaruv

Bog'liqlik: H1. H2-P kassa ilovasiga tegadi: **K2-P merge bo'lgandan keyin**, to'lqinda `pos/apps/cashier` va `pos_data`
ning yagona agenti.

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| H2-S0 | Shartnoma: `branch_pauses`, `partner_alert_settings`, yo'llar (501), fiksturalar, klientlar, RLS | H0-S0 dagidek | yopiq dunyo; 501 va shakl |
| H2-S3 | Pauza: `pause`, `DELETE`, `branches:end-pauses`, filial javobida `pause`; `MenuAvailability` tuzatishi (6.2 izohi); "Bugun"; SMS ni o'chirish va qo'shimcha raqam (kod bilan) | `backend/app/Domain/Partner/{Pause,Today,Settings}/**`, `backend/app/Services/Catalog/MenuAvailability.php` (bitta shart), `backend/routes/console.php` (bitta satr, S0 orqali) | **pauza kassaning `GET /catalog/availability?branch_id=` javobini o'zgartirmaydi; `branch_id` siz javob bugungidek**; pauza marketpleysda filialni yopadi va muddatida oldingi holatga qaytaradi; qo'lda yopilgan filialni pauza tugashi ochib yubormaydi; ikki parallel pauza = bitta; `AvailabilityJournal` yozuvi bor; "Bugun" tushumi `GET /owner/reports/sales` bilan tiyingacha mos (6.8); tasdiqlanmagan raqamga SMS ketmaydi; do'kon chegarani o'zgartira olmaydi |
| H2-A5 | Stop-list (qidiruv, yoqish/o'chirish, muddat), ish vaqti, "Band" tugmasi va qolgan vaqt | `partner/mobile/lib/src/features/{stoplist,hours}`, `partner_data` | muddatli stop serverda tugagach ro'yxatdan o'zi ketadi; pauza qoldig'i server vaqtidan |
| H2-A6 | "Bugun"; SMS sozlamasi (o'chirish, qo'shimcha raqam) | `partner/mobile/lib/src/features/{today,alert_settings}` | `reports.view` siz "Bugun" yo'q; kodsiz raqam qo'shilmaydi |
| H2-P | Kassa: to'langan onlayn buyurtmaga "Ko'rdim" (`POST /pos/order-alerts/{uuid}/ack`) | `pos/apps/cashier/lib/src/features/queue/**`, `pos/packages/pos_data/lib/src/queue/**` | bayroqsiz kassa bugungidek; oflaynda tugma yo'q; kassa e2e yashil |
| H2-W | Panel: pauza holati va tugmasi filial sahifasida | `partner/web/src/**` | bayroqsiz o'zgarishsiz |
| H2-I | Hujjat, e2e kengaytmasi | — | e2e: pauza → Mini App'da do'kon yopiq, kassa stop-listi yangilanib turadi → muddatda ochiladi; kassa "Ko'rdim" telefonlarni to'xtatadi |

Qaytarish: bayroq; pauzalar `branches:end-pauses` bilan tugaydi (bayroqqa bog'liq emas, filial yopiq qolib ketmasin).

### H3 — iPhone, sinov, tarqatish, pilot

| Kod | Ish | Tekshiruv |
|---|---|---|
| H3-1 | To'liq e2e "Juma oqshomi": ikki do'kon (kassali va kassasiz), uch kanal (ilova, Mini App, Telegram), eskalatsiya, pauza, ikki do'konli ega | CI |
| H3-2 | `docs/PARTNER_DEVICE_TEST.md` (hamma [TEL] qatorlari) va uni o'tkazish, tuzatish davri | **[TEL]** |
| H3-3 | `release-partner.yml` (teg `partner-v*`, imzo, APK, AAB); Play Console: ma'lumot xavfsizligi shakli; V2 ishlatilsa `shortService` e'loni va izohi; to'liq ekranli intent e'loni (faqat H0-T talab qilsa); maxfiylik matni; hisobni o'chirish havolasi | reliz ishi Firebase sozlamalarisiz yiqiladi |
| H3-4 | iPhone: `flutter create --platforms ios`, APNs kaliti, ovoz fayli, `time-sensitive`, TestFlight | **[TEL]**; Apple hisobi va Mac bo'lmasa boshlanmaydi |
| H3-5 | Ega va menejer qo'llanmasi (signal sozlamasi, telefon almashishi, ikki do'kon, SMS, "ishda emasman") | — |
| H3-6 | **Pilot**: bayroq pilot do'konda, 2 hafta, 4.7 ko'rsatkichlari bilan | 10-bo'lim |

Android piloti H3-4 ni kutmaydi.

### H4 — Masofadan tasdiq (1-versiyadan tashqari)

Bu qadam **shu rejada boshlanmaydi**: pilotdan keyin, o'z shartnomasi va o'z mustaqil tekshiruvi bilan. Hozir faqat
shartnoma qoidalari qotiriladi, chunki ularsiz PIN bergan himoya bo'sh (F14):
1. **So'rov mavzuni nomlaydi:** terminal `permission` bilan birga `subject` yuboradi (buyurtma uuid, chek yoki qator id,
   summa). Erkin matnli `summary` **yo'q**.
2. **Matnni server tuzadi** o'z qatorlaridan ("Qaytarim: chek №12, 5 000 so'm, kassir Vali"); menejer telefonda faqat
   shuni ko'radi.
3. **Berilgan tasdiq mavzuni saqlaydi** (`pos_approvals` ga `subject` ustunlari), va **tokenni sarflaydigan har joy**
   mavzu mosligini tekshiradi (`consume($token, $permission, $deviceId, $subject)`); mos kelmasa 403
   `approval_wrong_subject`. Bu `ManagerApprovalService` va uni chaqiradigan hamma kassa amallariga tegadi: "bitta yangi
   kirish nuqtasi" emas, shuning uchun alohida qadam.
4. **PIN qaysi qurilmaga sanaladi:** `StaffPinService::verify` `Device` talab qiladi (F14); telefondan kelgan PIN
   **so'ragan terminal** hisobiga tekshiriladi (o'sha blok hisobi, o'sha `eligibleStaff`). `StaffPinService` shu
   qadamning fayl maydoniga kiradi.
5. `POST /pos/approval-requests` `Idempotency-Key` bilan (mavjud `EnsureIdempotency`); push matni qulf ekranida yopiq
   (`VISIBILITY_PRIVATE`), summa faqat ilova ichida; so'rov 120 s yashaydi; ikkala odam auditda.
6. Qamrov (Q4-savol): birinchi nashrda faqat pulsiz ruxsatlar (`pos.reprint_bill`, `orders.transfer`, `tables.manage`,
   `bookings.manage`); pul ruxsatlari faqat 1–4 bandlar tekshiruvdan o'tgach.

## 9. Xavflar

| # | Xavf | Ehtimol | Chora |
|---|---|---|---|
| X1 | Arzon telefon qobig'i FCM ni to'sadi (P8, P9) | yuqori | eskalatsiya (4.4), "signal sog'lig'i" (qulflangan ekranda sinov), yo'riqnoma; tayyorlik hech kimni ro'yxatdan chiqarmaydi |
| X2 | `FLAG_INSISTENT` yoki budilnik yo'li qobiqda ishlamaydi; "cooldown" ovozni pasaytiradi (P7) | o'rta | H0-T; V2; server takrori har 30 s |
| X3 | FCM ustuvorlikni tushiradi (P1) | past | har yuqori ustuvor xabar (`ring`, `stop`, `test`) ko'rinadigan bildirishnoma beradi; o'lchov |
| X4 | Play ko'rigi: `shortService` da ovoz chalish yoki budilnik toifasi savol tug'diradi (P3) | o'rta | V1 servissiz; V2 faqat kerakli modellarda va e'lon bilan; to'liq ekranli intent e'lon qilinmaydi |
| X5 | Signal charchatadi: odamlar ovozni o'chirib qo'yadi | o'rta | "kassa birinchi" 15 s, yuqori ustuvor `stop` (qabuldan keyin boshqa telefonlar darhol jim), obuna rejimlari, "ishda emasman", `mute` faqat bitta signalga; kanalni o'chirgan qurilma egaga ko'rinadi |
| X6 | Yangi signal bugungi oqimni buzadi | past | bayroq; buyurtma kodi o'zgarmaydi; tinglovchi xatosi buyurtmaga ta'sir qilmaydi, signalni esa keyingi takror tuzatadi |
| X7 | Kuryer va mijoz to'lqinlari bilan umumiy fayllarda to'qnashuv | o'rta | S0 navbati (8); P qadami; `PushContent` ga hamkor to'lqini tegmaydi |
| X8 | SMS xarajati va suiiste'mol; FCM uzilishida hamma signal SMS ga ketadi | o'rta | standart qabul qiluvchilar faqat tasdiqlangan raqamlar; chegaralar platformada; soatlik umumiy uzgich + navbatchi ogohlantirishi |
| X9 | Ikki do'konli ega ikkinchi do'kon buyurtmasini shu ekrandan qabul qila olmaydi | aniq | signal baribir chaladi (5.3); Telegram tugmasi yoki hisob almashtirish; ilovada ochiq aytiladi |
| X10 | To'langan buyurtmani hech kim ko'rmaydi | o'rta | `kind = seen` signali, kassa uchun "Ko'rdim" yo'li, markazda `UnseenPaidOrdersSource` |
| X11 | U qadami kechiksa H1 ilova qismi turib qoladi | o'rta | 7-bo'limdagi zaxira; H0 va server ishlari U ni kutmaydi |
| X12 | Android ≤ 12 da kam ochiladigan ilovaning yuqori ustuvor FCM kvotasi bitta javobsiz signalda tugaydi (P1a); FCM yangi yuborish shakliga ko'chish (P1c) | o'rta | H0-T da o'lchov; kerak bo'lsa `escalation` rejimidagi qurilmaga takror siyrakroq (60 s); har `ring` da `title`/`body` bor; SMS va Telegram pog'onalari kvotaga bog'liq emas |
| X13 | Signal ishlari umumiy navbatda Telegram va push ortida kutadi (F12) | o'rta | `alerts` navbati ishchi buyrug'ida birinchi (joylash o'zgarishi); `sweep`; "signal navbati kechikmoqda" qoidasi |
| X14 | "Jim rejimni yorib o'tish" xodimlarga yoqmaydi (shaxsiy telefon) | o'rta | Q5-savol; "ishda emasman"; "Bezovta qilmang" hurmat qilinadi |

## 10. Tugadi mezoni

| # | Mezon | Qanday tekshiriladi |
|---|---|---|
| D1 | Yopiq (surib tashlangan) ilovada yangi buyurtma signali keladi va javobgacha chaladi; telefon soati noto'g'ri bo'lsa ham | H0-T, H3-2 **[TEL]** |
| D2 | Hech bir buyurtma ikki marta qabul qilinmaydi; kassali do'konda kassa 15 s ichida qabul qilgan buyurtmaga telefon chalmaydi; qabuldan keyin boshqa telefonlar 5 s ichida jim | H0-S1, e2e, H0-T |
| D3 | Javobsiz signal 90 s da egaga, 180 s da SMS ga o'tadi: **hech qanday sozlamasiz**, telefon o'chiq bo'lsa ham; tayyor telefoni yo'q filialda darhol | e2e (soxta shlyuz), pilotda haqiqiy SMS |
| D4 | Bayroq o'chiq do'konda hech narsa o'zgarmagan: mavjud backend, Mini App, panel, kassa testlari va e2e tahrirsiz yashil | CI |
| D5 | Boshqa do'kon va boshqa filial ma'lumoti ko'rinmaydi (yagona istisno: bir xil tasdiqlangan raqam, faqat signal) | ijara testlari |
| D6 | Push va jurnalda mijoz ma'lumoti yo'q; telefonda diskka yozilmaydi | testlar |
| D7 | Reliz APK ≤ 25 MB; hamkor ilovasi yangi tashqi paket qo'shmagan | CI |
| D8 | To'langan buyurtmani bekor qilish oqibati oldindan ko'rsatilgan (haqiqiy natijaga teng) va bosib turish bilan tasdiqlangan | tenglik testi, H3-2 |
| D9 | To'langan, hech kim ko'rmagan buyurtma 5 daqiqada markaz ro'yxatida | H0-S1, e2e |
| D10 | **Pilot (NEXT_STAGES_PLAN 3.4):** 2 hafta, o'tkazib yuborilgan ulush pilotdagi asosdan kamida 2 baravar kam; mediana ≤ 45 s | 4.7 so'rovlari |

## 11. Sinov rejasi

- **CI:** backend Feature testlari (`tests/Feature/Partner/**`, ijara, hovuz xaritasi o'zgarmagani); Kotlin JVM testlari;
  `flutter test` (`partner/mobile`, `partner_data`, `rizqim_mobile`); suratlar (2 o'lcham, 1 tasi ruscha); APK hajmi;
  `check-app-versions.sh`; kassa va kuryer ishlari yashil.
- **e2e:** `scripts/partner-e2e.sh` haqiqiy Laravel + Reverb + soxta FCM va SMS shlyuzi bilan (`e2e/pos` naqshi);
  `partner_data` orqali, ekransiz.
- **Haqiqiy telefonlar:** H0-T (4.8), H3-2: Xiaomi, Samsung, Tecno yoki Infinix, bitta Android ≤ 12; har biri zavod
  holatida va yo'riqnomadan keyin.
- **Yuk:** tushlik to'lqini: 1 000 do'kon, daqiqasiga 300 yangi buyurtma, har birida 3 qurilma va o'rtacha 2 takror ≈ 30
  push/s (FCM chegaralaridan ancha past, P1b). Signal ishlari o'z navbatida (X13); L bosqichidagi yuk sinoviga bitta
  ssenariy qo'shiladi (sinov serveri bo'lganda); ungacha pilot hajmi (≤ 5 do'kon) uchun shart emas **[F]**.

## 12. Bu bosqichga kirmaydi

Menyu va narx tahriri, xodim va rol boshqaruvi, hisobot eksporti, pul yechish va balans, kuryerdan pul qabul qilish,
shikoyatga javob, **masofadan tasdiq (H4)**, kassa ogohlantirishlari ro'yxati, panelda signal hisoboti sahifasi,
do'kon o'zgartiradigan signal vaqtlari, kunlik `ping`, "ishonchsiz model" ro'yxati, bitta ekranda ikki do'kon va SMS
kodsiz hisob almashtirish, tinch soatlar jadvali (faqat "ishda emasman" tugmasi bor), avtomatik telefon qo'ng'irog'i,
javobsiz buyurtmani avtomatik bekor qilish, kassa ilovasi ovozini kuchaytirish, Huawei (HMS) pushi, planshet tartibi.

## 13. Egasi savollari

**Egasining javoblari (27.12.2026):** Q1 (a): SMS ha, xarajati RIZQIM'dan; Q2 (a): kassali do'konda telefonlar 15 soniyadan keyin;
Q3 (a): buyurtma turadi, operator qo'ng'iroq qiladi; Q5 (a): ovozsiz rejimda ham jiringlaydi, "Bezovta qilinmasin"da yo'q,
"Ishda emasman" tugmasi bor. Q4 birinchi versiyaga kirmaydi, H4 dan oldin so'raladi.

| # | Savol | Variantlar | Tavsiya |
|---|---|---|---|
| Q1 | Javobsiz signalda SMS yuborilsinmi va kimga? | (a) Ha: 3 daqiqadan keyin, egasi va filial menejerlarining tasdiqlangan raqamiga (ko'pi bilan 3 ta; qo'shimcha raqam faqat kod bilan), do'konga kuniga 20 tagacha, butun platformaga soatlik chegara, xarajat RIZQIM hisobidan. (b) SMS yo'q: faqat Telegram va boshqa xodim telefoni. (c) (a) kabi, lekin xarajat do'kon hisobidan | **(a)**. Sabab: internetsiz yetadigan yagona kanal; chegaralar platformada bo'lgani uchun xarajat cheklangan |
| Q2 | Kassasi bor do'konda telefon qachon chalsin? | (a) Kassa birinchi, 15 soniyadan keyin telefonlar. (b) Har doim birga (0 s). (c) Kassa birinchi, 30 soniya | **(a) 15 s**, platforma sozlamasi. Sabab: kassaning bugungi ovozi zaif, uzun kutish ko'pincha sukunat; kassa haqiqiy signal olgach ko'tariladi |
| Q3 | 10 daqiqa hech kim javob bermagan naqd buyurtma nima bo'ladi? | (a) Bugungidek turadi, RIZQIM operatori qo'ng'iroq qiladi. (b) Avtomatik rad etiladi va mijozga aytiladi | **(a)**. Sabab: (b) buyurtma oqimini o'zgartiradi va ofertaga yozilishi kerak; pilot sonlarini ko'rib alohida hal qilinadi |
| Q4 | Masofadan tasdiq (kassa so'raydi, menejer telefonda javob beradi) 1-versiyada **yo'q**. Keyingi alohida qadamda (H4) qanday doirada bo'lsin? | (a) Avval faqat pulsiz amallar (chek nusxasi, stolni o'tkazish, bron); pul amallari keyin, tasdiq aniq amalga bog'langach va PIN bilan. (b) Birdan pul amallari ham. (c) Umuman kerak emas, faqat terminalda | **(a)**. Sabab: bugungi tasdiq amalga bog'lanmagan, masofadan bu kassirga bo'sh chek beradi; bog'lash kassa pul kodiga tegadi va alohida tekshiruv talab qiladi |
| Q5 | Signal xodimning **shaxsiy telefonida jim rejimni yorib o'tsinmi**? | (a) Jim va tebranish rejimida ham chaladi (budilnik ovozi), "Bezovta qilmang" da chalmaydi; har kimda "ishda emasman" tugmasi. (b) Telefonning ovoz rejimiga to'liq bo'ysunadi (jim telefonda faqat tebranish). (c) "Bezovta qilmang"ni ham yorib o'tadi (maxsus ruxsat kerak) | **(a)**. Sabab: jim telefon buyurtma o'tkazib yuborishning eng oddiy sababi; "Bezovta qilmang" esa ongli tanlov, uni SMS va boshqa odam qoplaydi; (c) Play ko'rigida xavfli ruxsat |

Qaror qilingan, ma'lumot uchun (savol emas): ikki do'konli eganing telefoni ikkinchi do'kon buyurtmasiga ham **chaladi**,
lekin qabul qilish uchun hisob almashtiriladi yoki Telegram ishlatiladi (5.3); bir ekranda ikki do'kon keyingi ish.

Egasidan kerak narsalar (qaror emas):
- Firebase loyihasiga ikkinchi Android ilovasi (`uz.rizqim.partner`) va Play Console'da ikkinchi ilova (kuryer bilan
  bitta hisob); H0-T gacha.
- 3 ta sinov telefoni (kuryer K0-T dagilar yetadi) **va bitta Android 12 yoki eskiroq telefon**; bir kunlik sinov.
- Eskiz (yoki boshqa shlyuz) da xabar shabloni tasdig'i va tarif; Q1 ga javobdan keyin.
- Ishlab chiqarishda navbat ishchisi buyrug'iga `alerts` navbatini qo'shish (bitta satr, joylash paytida).
- Pilot do'kon: kassali bitta va kassasiz bitta; har birida ega va kamida bitta menejer telefoni.
- Yurist: maxfiylik siyosatiga hamkor ilovasi bandi (qurilma identifikatori, push, chegara orqali uzatish, bir raqamli
  ikki hisobga signal), xodim javobida mijoz telefoni qancha saqlanishi, signal jurnallarining saqlash muddati (30 va
  180 kun), hisobni o'chirish tartibi.
- H3-4 uchun Apple hisobi va Mac yig'ish mashinasi.

## 14. Tekshirib bo'lmagan narsalar

- Bizning bildirishnoma "cooldown" istisnosidagi "alarm" deb sanalishi; HyperOS, HiOS va One UI ning joriy
  versiyalarida FCM, `FLAG_INSISTENT` va budilnik ovoz yo'li; Xiaomi'ning ilova bo'yicha ovoz va qulf ekrani kalitlari:
  hammasi H0-T da.
- "Bezovta qilmang" da tizimning o'z xulqi (budilnik toifasi standart holatda o'tib ketadi degan ma'lumot tekshiruvchining
  xotirasidan, rasmiy sahifa ochilmagan); ilovaning o'z tekshiruvi yetarliligi: H0-T.
- Yuqori ustuvor `stop` ning Doze'da yetib kelish vaqti; Android ≤ 12 da `rare` holatidagi kunlik kvota soni (rasmiy
  sahifada son yo'q): H0-T.
- Kanalda `USAGE_ALARM` va `CATEGORY_ALARM` ishlatishga Play ko'rigining munosabati; `shortService` da ovoz chalish va uni
  e'lon qilish tartibi (ozod emas deb olindi).
- FCM yangi yuborish shakli (`AndroidConfigV2`) va uning talablari: tekshiruvchi o'qigan, men qayta ochmadim.
- `FLAG_INSISTENT` matni, `setTimeoutAfter` va Play hisobni o'chirish sahifasi 2-tahrirda qayta ochilmadi (1-tahrirda
  o'qilgan).
- Play ma'lumot xavfsizligi shakli va hisobni o'chirish talabi bizning holatga qanday qo'llanishi.
- Eskiz tarifi, yetkazish vaqti va shablon talabi; iOS "time-sensitive" va 30 soniyalik ovoz chegarasi.
- Mini App `GET /catalog/availability` ni `branch_id` bilan chaqiradimi (6.2 dagi tuzatishning yon ta'siri uchun):
  kuzatilmadi; chekaut pauzadagi filialni baribir rad etadi, test ikkala holatni qotiradi.
- Markaz roli `order_alerts` (RLS ostidagi jadval) ni mavjud manbalar kabi o'qiy olishi: kod bo'yicha kuzatilmadi,
  H0-S0 testi.
- P qadamining aniq tarkibi (`partner/mobile` karkasini kim yaratadi): F-D.
- Commit qilinmagan fayllar (`courier/**`, `auth_remote.dart`, `pubspec.yaml`, `pubspec.lock`,
  `StaffOrderController.php`) merge'gacha o'zgarishi mumkin.
- Hech bir test yoki server ishga tushirilmadi (brif qoidasi); hamma **[T]** belgilari kodni va sahifalarni o'qish bilan.

## 15. Tekshiruvdan keyingi o'zgarishlar (REVIEW8, 2-tahrir)

Har topilma avval kodda tekshirildi; hammasi tasdiqlandi, rad etilgani yo'q. Ikki joyda taklifdan biroz chetlanildi (*).

| Topilma | Kodda tasdiq | Rejada nima o'zgardi |
|---|---|---|
| B1 telefon soati | `SendPushNotification.php:28,41-44` | 3 "Vaqt", 4.2, 6.3: telefon soat bilan solishtirmaydi; `SendAlertRing` qayta urinmaydi va yuborishdan oldin tekshiradi; TTL 30 s; `seq` va to'xtatilganlar ro'yxati; `expires_at` olib tashlandi; H0-A va H0-T testlari |
| B2 tayyorlik filtri | reja matni | 4.4, 4.5: tayyorlik hech qachon filtr emas; eskirish va `ping` yo'q; tayyor telefonsiz filialda 2-pog'ona darhol, SMS 30 s da (*: SMS "darhol" emas, Telegramga 30 s) |
| B3 tasdiq amalga bog'lanmagan | `ManagerApprovalService.php:108-128`, `StaffPinService.php:208-232` | masofadan tasdiq v1 dan butunlay chiqarildi → H4, shartnoma qoidalari bilan; Q4 qayta yozildi |
| M1 SMS | `NotificationRouter.php:62-70`, `SmsServiceInterface.php:15` | 4.4: to'g'ridan-to'g'ri SMS, standart qabul qiluvchilar, kod bilan qo'shimcha raqam (H2), platforma chegarasi va umumiy uzgich |
| M2 to'langan buyurtma | `UnacceptedOrdersSource.php:19`, `MarkOrderAsPaid.php:68-72` | `UnseenPaidOrdersSource`; `/pos/order-alerts/{uuid}/ack` H0 shartnomasida; "oshxona ekranida bosish" da'vosi olib tashlandi; H1 davridagi xulq ochiq yozildi |
| M3 qabul va eskalatsiya | reja matni | 4.3, 4.4: sinxron tinglovchi; takror ishi buyurtmani o'qiydi va o'zi yopadi; SMS oldidan qayta tekshiruv; test |
| M4 `stop` | power-details jadvali (bugun o'qildi) | `stop` yuqori ustuvor, ovozsiz ko'rinadigan bildirishnoma; H0-T qatori |
| M5 jim rejim | reja matni | Q5-savol; "ishda emasman"; "Bezovta qilmang" maqsadi va ilovaning o'z tekshiruvi; H0-T qatorlari |
| M6 ikkilangan push | `NotificationType.php:95`, `SendStaffNewOrderPush.php` | 3 "Yoqish": qoida va fayllar nomlandi; H0-S0 va H0-S1 fayl maydonida |
| M7 Android 9–12, yangi API | power-details (bugun o'qildi) | P1a, P1c, X12, H0-T qatori, egasidan Android ≤ 12 telefon |
| M8 navbat | `docker-compose.yml:303` | 3 "Navbat", X13, H0-S0, monitoring qoidasi |
| M9 pauza va kassa | `MenuAvailability.php:38`, `catalog_repository.dart:118-136` | **kuzatildi**: kassa stop-listi bo'shamaydi, muzlaydi; 6.2 izohi: holat qoladi, `MenuAvailability` bitta shart, ikki test (*: "o'z tekshiruvi" o'rniga kichik tuzatish, chunki marketpleys darvozalari tayyor) |
| M10 `cancel-preview` | `OrderStatusService.php:809-895` | 5.6: ko'chirilgan qaror + tenglik testi; "nusxa ko'chirilmaydi" da'vosi olib tashlandi |
| M11 `ack_via` | `OrderStatusHistory.php:20-22` | 4.3: so'rovdan olinadi, `unknown` bor |
| M12 rejalararo | `docs/PHASE7_PLAN.md` da yo'q | 7: PHASE7 uchun matn (koordinator), zaxira yo'l; 8: umumiy fayllar ro'yxati, H0-A faqat `partner/mobile/**`; P qadami |
| Kichiklar | har biri | kassa kechikishi 15 s va `app` bo'sh terminal (4.6); to'lanmagan buyurtmani qabul qilish qoidasi (4.3, F5); `seen` sharti (4.3); `/partner/*` (6.2); H4 da Idempotency-Key va yopiq push; Mini App ogohlantirishi yo'q; qulflangan ekranda sinov va Xiaomi kalitlari (4.5); plagin servisi va dvigatel isboti (4.2); FCM chegaralari (P1b); "cooldown" sahifasi (P7); `shortService` (P3); H1 ichki tartibi va tarjima (8); qisqartirishlar (1.1, 12); saqlash muddatlari **[YURIST]** |
| Ikki do'konli ega | `DeviceService.php:119-132`, `StaffPhoneLoginService.php` | 5.3: qabul qiluvchi odam bo'yicha; narxi yozildi |
| Rejalararo kelishuv | `REVIEW9.md` 7-band | `rizqim_mobile` tarkibi (7); P qadami; "yangi tashqi paket yo'q" testi; `PushContent` ga tegilmaydi, H0 uchun `AlertFcmClient`; `OrderStatusService` ga tegilmaydi; bitta yo'l fayli |
