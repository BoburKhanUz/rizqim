# 7-bosqich rejasi: kuryer ilovasi

Holat: **tekshirilgan 26.12.2026; egasi javoblari 27.12.2026 da yozildi** (13-bo'lim). Kod yozilmagan. Naqd pul tartibi
27.12.2026 da o'zgardi: ishonch limiti (5.4). Ikki mustaqil tekshiruv
(server va ilova) o'tkazildi; har topilma qanday yopilgani: ilova A.
Umumiy tartib: [NEXT_STAGES_PLAN.md](NEXT_STAGES_PLAN.md) (3.1 va 3.5), bosqichlar: [ROADMAP.md](ROADMAP.md).
Tayangan hujjatlar: [AUTH.md](AUTH.md), [PUSH.md](PUSH.md), [ZONES.md](ZONES.md), [BILLING.md](BILLING.md),
[OPERATIONS.md](OPERATIONS.md), [scale/RESULTS.md](scale/RESULTS.md).

Belgilar: **[T]** kodda yoki manbada tekshirilgan (26.12.2026, `8aa52eab`), **[F]** faraz, o'lchov yoki sinov bilan
tasdiqlanadi, **[TEL]** faqat haqiqiy telefonda tekshiriladi.

## 1. Doira

| Qism | Nima | Qachon |
|---|---|---|
| **7A** | Android, do'konning o'z kuryerlari: kirish, smena, buyurtma (taklif, qabul, rad), baland signal, navigatorga o'tish, internetsiz navbat, topshirishni tasdiqlash, yetkazib bo'lmagan holat, naqd pul, daromad, fon joylashuvi, mijozga kuryerni ko'rsatish | Hozir, 5 to'lqin (K0–K4) |
| **7B** | iPhone; RIZQIM kuryer tarmog'i: ariza, taklif tarqatish, yetkazish haqi formulasi, kuryer hisobi va to'lovlari | RIZQIM kuryer yollashga tayyor bo'lganda (9-bo'lim) |

O'zgarmaydi: Flutter, `courier/`, bitta ilova ikkala tur kuryer uchun; RIZQIM kuryeri komissiyasi 10% **[T]**
(`backend/config/billing.php:87`; 30.12.2026 dan faqat taomdan, yetkazish haqisiz); Mini App kuryer ekrani ishlashda davom etadi; kassa hech qachon kuryer kodini
kutmaydi.

**Kichik do'kon birinchi darajali**: veb-paneli ham, RIZQIM kassasi ham yo'q, Mini App va Telegram bilan ishlaydigan
do'kon hamma xodim amalini (yetkazib bo'lmagan holatni hal qilish, bo'shatish, qayta biriktirish, pulni qabul qilish)
Mini App va Telegram'dan bajara oladi. Ega yoki menejer o'zi yetkazadigan do'kon ham ishlaydi (4-bo'lim, 5.3).

## 2. Tayyorlov eslatmalari orasidagi ziddiyatlar: yechim

Reja uchta eslatmaga tayangan: **A** (server), **B** (ilova), **C** (tashqi cheklovlar). Zid kelgan joylar:

| # | Ziddiyat | Qaror | Sabab |
|---|---|---|---|
| Z1 | Joylashuv: `geolocator` (C) yoki o'z Kotlin servisi (B) | **Kotlin servisi (N).** `geolocator` (G) dala sinovidan chiqarildi: manbasi bo'yicha u ilova "so'nggi ilovalar"dan surib tashlanganda **tuzilishiga ko'ra** to'xtaydi (3.1). Server uchun alohida smena tokeni (`ingest`) quriladi; Kotlin foydalanuvchi tokeniga tegmaydi | B ning e'tirozi (ikki joyda token yangilash kuryerni chiqarib yuboradi) smena tokeni bilan yopiladi. G iPhone uchun 7B da qayta ko'riladi |
| Z2 | Ilova ichida xarita: `flutter_map` (C) yoki yo'q (B) | 7A da kuryer ilovasida xarita yo'q: manzil, to'g'ri chiziq masofa, navigatorga o'tish. Mijozga kuryer Mini App'dagi mavjud Leaflet xaritada | Kuryer navigator ilovasida yuradi; OSM ochiq plitkalarida kafolat yo'q |
| Z3 | Rad etish: ha (A) yoki yo'q (B) | Qabul va rad etish 7A da quriladi, do'kon sozlamasi `offer_mode`: `assign` (bugungidek) yoki `offer`. Standart: egasi qarori Q1 | Tasdiqlangan tartibda K1 da yozilgan (NEXT_STAGES_PLAN 3.1); 7B baribir talab qiladi |
| Z4 | Tasdiqlash standarti | 7A: `none` (standart) va `code`. `code` faqat **kodni ko'ra oladigan mijozdan** so'raladi: buyurtma Mini App yoki mijoz ilovasida, o'z hisobidan (Telegram yoki tasdiqlangan raqam; bloklanmagan) berilgan. Telefon orqali, kassada, xodim yoki agregator nomidan yozilgan buyurtmada kod so'ralmaydi (`deliveries.confirm_mode = none`; bitta joy: `DeliveryConfirmation::modeFor`) — aks holda yagona menejer o'zi yetkazsa hech kim tasdiqlay olmasdi. Yetib kelgan va topshirgan nuqta har doim yoziladi, hech qachon to'smaydi. Rasm 7B ga | Rasm: yuklash, saqlash, kamera, shaxsiy ma'lumot — alohida ish |
| Z5 | Internetsiz noto'g'ri kod | `delivered`, `confirm_result = code_mismatch`, `disputed = true`, xodimga xabar. Onlaynda `rejected: code_invalid` (qolgan urinishlar bilan) | Kuryer ketib bo'lgan, pul olingan |
| Z6 | `delivered` da naqd summa yoki belgi | Faqat `cash_collected: true`; summani server qulflangan buyurtmadan oladi (5.3) | Telefonda terilgan son pul haqiqati bo'lmasin |
| Z7 | Nima navbatga tushadi | Faqat yetkazish amallari (`picked_up`, `arrived`, `delivered`, `failed`, `returned`). Smena boshlash, qabul, rad: faqat onlayn. Smena tugatish: to'g'ridan-to'g'ri so'rov, o'sha kalit bilan qayta yuboriladi | Smena boshlash token qaytaradi; taklif muddatli |
| Z8 | Amal yo'llari | Yetkazish amallari **faqat** `POST /courier/sync` (1–50 amal), onlayn ham, oflayn ham | Bitta yo'l, bitta takrorlanmaslik qoidasi (`op_id`) |
| Z9 | Nomlar | `/courier/me`, `/courier/deliveries`; tarix = `scope=history`; `tick` va `heartbeat` yo'q: joylashuv so'rovi (bo'sh `points` bilan ham) va uning javobidagi `rev` shu ishni qiladi | `rev` mexanizmi bor **[T]** (`RevisionMap.php:112`) |
| Z10 | Eski amal | Telefon amalni hech qachon jimgina tashlamaydi, chiqishda ham (4-bo'lim). 72 soatdan eski amal `rejected: too_old` va xodim ro'yxatiga tushadi. `courier_ops` 30 kun | Pul va dalil yo'qolmasin |
| Z11 | Fonda soket | Yo'q. Fonda: push + Kotlin servisi `rev` o'zgarganini ko'rsa umumiy lokal bildirishnoma chiqaradi ("Yangi buyurtma: ilovani oching"), hech narsa o'qimaydi | Batareya; Google xizmatlarisiz telefon ham xabar oladi |
| Z12 | Namuna sonlari | 7.5: ≤ 50 nuqta, bufer 2 000, `batch_id` yo'q | Jonli nuqta "eng yangisi yutadi": takror zararsiz |
| Z13 | `arrived-store` | 7A da yo'q; `at_store` qiymati 7B uchun band | O'z kuryeri do'konda turadi |
| Z14 | Tayyor bo'lmagan buyurtmani olib ketishni to'sish | Do'kon sozlamasi `pickup_requires_ready`, standart o'chiq; faqat aniq `picked_up` amaliga tegishli | Oshxona ekranisiz do'kon "tayyor" bosmaydi: to'siq faqat "tayyor" bosqichi ishlatiladigan filialda ishlaydi (juftlangan oshxona ekrani yoki oxirgi 14 kunda xodim bosgan "tayyor"; `ReadyStep`), aks holda olib ketish to'silmaydi |
| Z15 | Smena tugashi | "Yo'lda" yetkazish bo'lsa 409 (ta'rif 5.2 da); `offered`/`accepted` bo'shatiladi; bekor qilingan buyurtma smenani hech qachon ushlamaydi | Yo'ldagi ovqat egasiz qolmasin |
| Z16 | GPS hovuzi | `POST /courier/locations` o'z nginx `location`'i va o'z php-fpm hovuzi `geo` (2 ishchi) bilan, analitika hovuzi namunasida; kassa va checkout u bilan hech qachon ishchi bo'lishmaydi | Server tekshiruvi S-M5: to'rtta hovuz allaqachon bor **[T]** (`docker/nginx.conf:17-20`) |

## 3. Eslatmalardagi xatolar (tuzatildi)

| Qayerda | Yozilgan | Aslida |
|---|---|---|
| C 1 | `geolocator` o'z fon servisi bilan yetarli | 3.1: surib tashlanganda to'xtaydi **[T]** |
| B 2.3 | Servis o'ldirilsa `START_STICKY` bilan o'zi tiklanadi | Android 14+ da "ilova ishlatilayotganda" ruxsati bilan `location` servisini fondan ochib bo'lmaydi (`SecurityException`). Tiklash faqat ilovani ochish yoki bildirishnomani bosish bilan. Servis `START_NOT_STICKY` |
| A 2.6 | Joylashuv handleri ≤ 5 ms CPU | Octane yo'q **[T]**; maqsad ≤ 15 ms, K3 da o'lchanadi; oshsa Laravel'siz `public/geo.php` |
| A 2.6 | Bekor qilish ro'yxati `redis-geo` da | LRU va diskka yozmaydigan Redis bekor qilishni unutadi. Ruxsat kaliti umumiy Redis'da (5.1) |
| A 2.4 | Pulni faqat ilova kuryeri so'rovi bilan topshirish | Mini App kuryeri, o'chgan telefon, kichik do'kon: qabul qiluvchi boshlaydi (`receive`) |
| A 2.2 | Bekor qilingan buyurtma uchun `mark_delivered` | Buyurtma `canceled` dan hech qachon chiqmaydi **[T]** (`OrderStatus` da yakuniy; ombor, keshbek, Paylov qaytarimi allaqachon bajarilgan) |
| A 1.1 | `RolePermissions.php` `app/Enums` da | `app/Services/Auth/RolePermissions.php` **[T]**; menejerda `deliveries.manage` yo'q **[T]** (`:22-33`) |
| B 2.5 | Xarita 15–40 MB qo'shadi | Bu SDK xaritalarga tegishli; `flutter_map` kichik **[F]** |
| C 4 | Bildirishnomada "Qabul / Rad" tugmalari | 7A da yo'q: fonda foydalanuvchi tokeni bilan so'rov Z1 muammosini qaytaradi |

Kodda tasdiqlangan: `/orders/{uuid}/status` va `/complete` da `Idempotency-Key` yo'q (`routes/api.php:87,90`); bir xil
holatni qayta so'rash zararsiz (`OrderStatusService.php:84-90`); `courier_id` ni bo'shatib bo'lmaydi (`:140-143`);
umumiy Redis `noeviction` (`docker-compose.yml:233-240`); `EnsureIdempotency` kalitsiz so'rovni himoyasiz o'tkazadi;
`/api/v1/(pos|staff)` kassalar hovuzida (`docker/nginx.conf:39`); RLS ostida 37 jadval (`ci.yml:389-392`); bayroqlar
Pennant'da, do'kon bo'yicha (`app/Features/Features.php`).

### 3.1. Joylashuv: `geolocator` nega chiqarildi va dala sinovi

**Manba bo'yicha xulosa [T]** (`Baseflow/flutter-geolocator`, `main`, `geolocator_android/.../GeolocatorPlugin.java`,
`GeolocatorLocationService.java`, `StreamHandlerImpl.java`): servis faqat `bindService(BIND_AUTO_CREATE)` bilan
ochiladi, `startService` chaqirilmaydi; nuqtalar faqat Dart'ning `EventChannel`'iga beriladi. Dvigatel uzilganda
`onDetachedFromEngine` → `flutterEngineDisconnected()` va `dispose()` → `stopListening()` → `disposeListeners(false)`
→ `canStopLocationService(false)` (`connectedEngines == 0`) → `stopLocationService()` + `disableBackgroundMode()`.
Ilova surib tashlanganda `FlutterActivity` dvigateli bilan birga yo'q bo'ladi, demak joylashuv ham, uni yuboradigan
Dart ham to'xtaydi. Kuryer ilovalarni surib tashlashga odatlangan: G 7A uchun yaroqsiz, sinovga kiritilmaydi.

**N servisi**: `foregroundServiceType="location"`, `START_NOT_STICKY`, faqat ko'rinib turgan smena ekranidan
boshlanadi; FusedLocation (Play xizmatlarisiz `LocationManager`); faylga bufer; `HttpURLConnection` bilan yuborish;
faqat `ingest` tokenini biladi.

**Dala sinovi (K0-T) [TEL]**. Telefonlar: Xiaomi (HyperOS), Samsung, Tecno yoki Infinix; imkon bo'lsa
Oppo/Vivo/realme. Sinov APK'si hamma sonni o'zi hisoblaydi (nuqtalar ulushi, eng uzun uzilish, so'rov
muvaffaqiyati, PSS xotira, batareya farqi), bitta ekranda har qatorni yashil yoki qizil ko'rsatadi va "Natijani
ulashish" tugmasi bor. HTTPS so'rovlari sinov serverining ochiq sog'liq manziliga boradi. Egasi faqat yuradi va
ulashadi. Har qator **ikki marta**: zavod sozlamalarida va ishlab chiqaruvchi yo'riqnomasi (avtostart, "cheklovsiz",
so'nggi ilovalarda qulflash) bajarilgandan keyin.

| O'lchov | O'tish chegarasi |
|---|---|
| 60 daqiqa yurish, ekran o'chiq: kutilgan nuqtalar ulushi | ≥ 90%, eng uzun uzilish ≤ 120 s |
| Ilova surib tashlangandan keyin 30 daqiqa | nuqtalar davom etadi |
| Yandex Navigator oldinda yo'l ko'rsatib turganda 30 daqiqa | ≥ 90%, uzilish ≤ 120 s |
| Telefon qimirlamay 90 daqiqa, ekran o'chiq, quvvatsiz | muvaffaqiyatli so'rovlar orasi ≤ 10 daqiqa |
| O'sha, batareya tejash rejimi yoqiq | ≤ 10 daqiqa |
| "Hammasini tozalash" bilan o'ldirilgach ilovani qayta ochish | 15 s ichida joylashuv tiklanadi, boshqa bosishsiz |
| Batareya, faol rejim | ≤ 6%/soat (1,5 baravar oshsa interval 15 s) |
| Fonda HTTPS (har 30 s) muvaffaqiyati | ≥ 95% (aloqa bor joyda) |
| Xotira: ilova + servis | ≤ 180 MB |

Qaror ikkinchi yugurish (yo'riqnomadan keyin) bo'yicha; birinchi yugurish ruxsat bosqichi qanchalik qattiq bo'lishini
hal qiladi (smenani to'sish yoki ogohlantirish). N bitta ishlab chiqaruvchida o'tmasa: o'sha telefonlar uchun
yo'riqnoma majburiy + serverdagi "aloqa yo'q" holati bilan chiqamiz va pullik `flutter_background_geolocation` ($399,
bir marta) egasiga taklif qilinadi (14-bo'lim). Sinov K1 va K2 ni to'xtatmaydi; natija K3 ilova qismiga kerak.

## 4. Standartlar (egasi qarorisiz)

| Mavzu | Standart |
|---|---|
| Yoqish | Pennant bayrog'i `courier_app`, do'kon bo'yicha, standart **o'chiq**. O'chiq: `/courier/*` va `/dispatch/*` 403 `courier_app_off`, `DeliveryTracker` hech narsa yozmaydi. **Pilot do'konda bayroq birinchi marta K3 merge bo'lib, K4-2 telefon ro'yxati o'tgach yoqiladi**; undan oldin faqat sinov do'konida |
| Buyurtma holatlari | `OrderStatus` o'zgarmaydi; tafsilot `deliveries` qatorida |
| Kim kuryer | `/courier/*` ga: `deliveries.manage` **yoki** `orders.assign_courier` egasi (bugun ham ega va menejer biriktiriladi **[T]**). Nomzodlar: mavjud `assignableStaff`, rolidan qat'i nazar |
| Kirish | Telefon + SMS kod (`account: staff`, `device.type: courier`). Telefon almashsa: yangi qurilmadan `shift/start` → 409 `shift_on_other_device` → tasdiq bilan ko'chiriladi. Raqam almashsa: ega xodim sozlamasida qayta qo'shadi (mavjud oqim) |
| Android | `minSdk 26`, `targetSdk 36`, `arm64-v8a` + `armeabi-v7a`; reliz APK (`--release --split-per-abi`) ≤ 25 MB, CI o'lchaydi |
| Ruxsatlar | Aniq joylashuv "ilova ishlatilayotganda" + bildirishnoma; `ACCESS_BACKGROUND_LOCATION` so'ralmaydi; ruxsat oynasidan oldin aniq tushuntirish ekrani. Batareya istisnosi: tizim sozlamasi ekrani ochiladi, `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS` e'lon qilinmaydi (sinov talab qilmasa). `offer` rejimida bildirishnoma va takliflar kanali o'chiq bo'lsa smena boshlanmaydi; `assign` rejimida ogohlantirish |
| Joylashuv majburiyligi | Do'kon sozlamasi `tracking_required`, standart **o'chiq** (K3-F; yoqiq bo'lsa joylashuvsiz smena boshlanmaydi) |
| Holat boshqaruvi, baza, tarjima | `ChangeNotifier` + servislar; `pos_sync` fayl jurnali; uz/ru/en Dart jadvallari; server xatolari `data.reason` kodi bilan |
| Paketlar | 7A ning hamma bog'liqligi (Firebase, lokal bildirishnoma, xavfsiz saqlash) K0-A da bir marta e'lon qilinadi va `pubspec.lock` muzlaydi; keyingi agentlar paket qo'shmaydi |
| Firebase | Sozlamalar `--dart-define` orqali; kalit yo'q bo'lsa push o'chiq, ilova ishlaydi |
| Telefondagi ma'lumot | Faqat faol buyurtmalar; yakuniy holatda o'chadi; tarix onlayn. `allowBackup=false`; tafsilot, tasdiqlash, pul ekranlarida skrinshot yopiq |
| Aloqasiz belgisi (`offline`) | Birinchi urinishi yakuniy javobsiz tugagan amal (aloqa yo'q, vaqt tugadi, 5xx, 429, yuboruvchi to'xtab turibdi, ilova o'chib qoldi) jurnalda belgilanadi va shundan keyin `offline: true` bilan ketadi: kuryer server javobisiz ishini davom ettirgan. Urinishlar orasida **faqat shu bitta belgi** o'zgaradi va faqat `false` → `true`; `op_id`, `seq`, vaqt va `payload` o'zgarmaydi (telefon server vaqtini hali bilmay turib bosilgan amalning vaqti keyin to'g'rilanadi). Server birinchi urinishni saqlagan bo'lsa saqlangan javobni qaytaradi (istisno 7.2 da), ilova uni qabul qiladi. Yangi amal ham `offline: true`: oxirgi so'rov javobsiz, 5xx yoki 429 bo'lsa yoki ilova ochilgandan beri muvaffaqiyatli so'rov bo'lmagan bo'lsa |
| Chiqish | Qo'lda yoki majburiy chiqish mijoz ma'lumotini (ism, telefon, manzil) o'chiradi, **amallar jurnalini saqlaydi** (unda yetkazish uuid, buyurtma qisqa kodi, tur, vaqt, koordinata; mijoz aytgan kod va kuryer izohi faqat amal kutayotganda turadi, chiqishdan keyin ham; ilovaning o'zi yopgan amalda kuryer uni ko'rguncha). Jurnal kuryer id'siga bog'liq: o'sha kuryer qayta kirsa yuboriladi; boshqa kuryer kirsa saqlanib turadi; 72 soatdan keyin `client-errors` orqali xabar. Qo'lda chiqish: navbat bo'sh bo'lmasa ikkinchi tasdiq, qo'lda yetkazish bo'lsa rad. Yangi versiya eski jurnal formatini o'qiydi (test) |
| Majburiy yangilanish | Eskirgan ilova yangi smena ochmaydi. 426 `app_outdated` hech qachon `sync`, `deliveries`, `cash`, `locations` da qaytmaydi |
| Mijoz ma'lumoti kuryerga | Ism, telefon, manzil, tarkib, olinadigan summa; yakundan 2 soat keyin telefon va manzil javobdan olib tashlanadi |
| Kuryer telefoni mijozga | Bugungidek ko'rinadi |
| Mijoz javob bermasa kutish | Do'kon sozlamasi `fail_wait_s`, standart 600 (10 daqiqa), 300–1200 |
| Yetkazib bo'lmasa | Kuryer xabar beradi, `orders.cancel` egasi hal qiladi (Mini App, Telegram tugmasi yoki panel). Ovqat omborga qaytmaydi. Haq yozilmaydi |
| Haq | Do'kon sozlamasi `pay`: `none` (standart), `per_delivery` + summa (pulni do'kon o'zi beradi) yoki `delivery_fee`: buyurtmadagi yetkazish haqi kuryerniki, naqd buyurtmada uni mijoz pulidan o'zida qoldiradi (5.4) |
| Naqd pul chegarasi | **Ishonch limiti** (5.4, egasi qarori Q8): har kuryerga, standart 0 so'm, ya'ni naqd buyurtmani olishdan oldin kassaga to'laydi |
| Maydalash uchun berilgan pul | 7A da hisobdan tashqari (qo'llanmada yoziladi) |
| Masofa va ETA | To'g'ri chiziq × 1,3; 20 km/soat; 5 daqiqagacha yaxlitlash |
| Xodimga xabar | `delivery.failed`, "hech kim olmadi", sinxron muammosi, "aloqa yo'q": mavjud `NotificationRouter` (Telegram + push) orqali `orders.assign_courier` egalariga; yetkazib bo'lmagan holatda Telegram tugmalari "Qayta urinish" / "Bekor qilish" |
| Sirlar | Tasdiqlash kodi va `ingest` uchun alohida kalitlar (`COURIER_CODE_KEY`, `COURIER_INGEST_KEY`), `APP_KEY` emas |

## 5. Holat mashinalari

### 5.1. Smena, jonlilik, `ingest` kaliti

| O'tish | Kim | Shart | Internetsiz | Takror |
|---|---|---|---|---|
| yo'q → `open` | kuryer, `shift/start` | bayroq yoqiq, bloklanmagan (blok har yo'lda 401: token o'lgan, alohida sabab yo'q), ilova eskirmagan, ruxsatlar (4) | mumkin emas | o'sha qurilmadan: ochiq smena (200). Boshqa qurilmadan: 409 `shift_on_other_device`; `takeover: true` bilan smena shu qurilmaga o'tadi, eski `ingest` o'ladi |
| `open` → `ended(manual)` | kuryer, `shift/end` | "yo'lda" yetkazish yo'q; `end_shift_with_cash = block` bo'lsa B ≤ 0 (Q5) | ilova joylashuvni darhol to'xtatadi, so'rovni o'sha kalit bilan qayta yuboradi | 200 |
| `open` → `ended(forced)` | `orders.assign_courier` | — | — | 200 |
| `open` → `ended(stale)` | `CloseStaleCourierShifts` (5 daqiqada bir) | **faqat GPS yoqiq do'konda**: 30 daqiqa signal yo'q va "yo'lda" yetkazish yo'q | — | — |
| `open` → `ended(max)` | `courier:shifts-sweep`; muddati o'tgan smenada oxirgi buyurtmaning o'zi | 16 soat (`courier.shift.max_hours`) va qabul qilingan ham, "yo'lda" ham yetkazish yo'q (GPS o'chiq bo'lsa yagona avtomatik yopilish); javobsiz taklif boshqa kuryerga o'tadi | — | — |
| `open` → `open`, `over_hours_at` (K3-F2) | `courier:shifts-sweep` | 16 soat o'tdi, qabul qilingan yoki yo'ldagi buyurtma **bor**: buyurtma kuryerdan **olinmaydi** (ovqat qo'lida, `picked_up` yuborilmagan bo'lishi mumkin), javobsiz taklif darhol o'tadi, tizim unga yangi buyurtma bermaydi (xodim qo'lda bera oladi), do'kon bir marta xabar oladi. Oxirgi buyurtma hal bo'lgan zahoti (topshirildi, qaytdi, bekor, boshqaga berildi) `ended(max)`. Joylashuv va kalit ishlayveradi; telefon almashtirish yoki qayta kirish smenani yoshartirmaydi | — | — |
| `open` → `ended(signed_out)` | tizim | blok, qurilma bekor qilindi, bayroq o'chdi yoki smena telefonidagi oxirgi jonli sessiya tugadi (kuryerning o'z chiqishi, refresh oilasi bekor bo'ldi, muddat o'tdi; so'rovsiz tugaganini o'sha 5 daqiqalik ish topadi); "yo'lda" yetkazish **yo'q**, xodimning ishisiz tugagan sessiyada qabul qilingani ham yo'q (xodimning ishida qabul qilinganlari qaytadi). Token yangilash, yo'qolgan javobni takrorlash va smenani ko'chirish tugatmaydi | — | — |
| `open` → `open`, `needs_reassign` | tizim | o'sha sabablar, "yo'lda" yetkazish **bor**, yoki sessiya xodimning ishisiz tugadi va qabul qilingani **bor** (ovqat qo'lida, `picked_up` hali yuborilmagan bo'lishi mumkin: kuryerdan olinmaydi, taklif esa darhol o'tadi): yangi taklif yo'q, `ingest` o'ladi, dispetcherga xabar; yetkazishlar hal bo'lgach `signed_out` | — | — |

**Bitta mexanizm** (server va ilova tekshiruvlari birlashtirildi):
- **Ruxsat kaliti** `courier:shift:{shiftId}` = `{courier_id, device_id, store_id}`, **umumiy Redis'da** (doimiy,
  `noeviction`; smenaga bitta kichik kalit), TTL 24 soat. Yozadi: `shift/start`, `takeover`, `/courier/me` (yo'qolgan
  bo'lsa 304 da ham; faqat ochiq smenaga, uning qatori qulfi ostida).
  O'chiradi: smena tugashi (har sabab), blok, qurilma bekor qilinishi, bayroq o'chishi. `ingest` tokeni (HMAC, smena
  tugaguncha, ko'pi bilan 24 soat) shu kalit bor va `device_id` mos bo'lsagina o'tadi; yo'q bo'lsa 401
  `ingest_invalid`. GPS yo'li umumiy Redis'dan **faqat o'qiydi** (bitta `GET`), hech narsa yozmaydi.
  Nega `redis-geo` da emas: u LRU va diskka yozmaydi; qayta ishga tushsa surib tashlangan ilovalarda kalitni
  tiklaydigan Dart yo'q, hamma kuryer jim bo'lib qolardi.
- **Signal** `courier:hb:{courierId}` (`redis-geo`, TTL 35 daqiqa): har joylashuv to'plami (bo'sh ham) va har
  kuryer so'rovi yozadi. `redis-geo` javob bermasa: "onlayn = smena ochiq", `stale` yopish va "aloqa yo'q" pushi
  o'tkazib yuboriladi (noma'lum holatda hech kim jazolanmaydi).
- **GPS o'chiq** (K1, K2, K3 qaytarilganda, `gps = null`): signal yo'q, "onlayn = smena ochiq", `stale` ishlamaydi,
  smena qo'lda, xodim tomonidan yoki 16 soatda tugaydi.
- **GPS yoqiq**: 180 s gacha "onlayn"; keyin "aloqa yo'q" (taklif navbatida oxirga). 5 daqiqa signal yo'q →
  kuryerga push `location_lost` ("Ilova to'xtab qoldi, oching"), yetkazish bor-yo'qligidan qat'i nazar, 30 daqiqada
  ko'pi bilan bir marta; bosish ilovani ochadi (servisni tiklashning yagona qonuniy yo'li). "Yo'lda" yetkazish bilan
  10 daqiqa jim → xodimga xabar. 30 daqiqa jim va "yo'lda" yetkazish yo'q → `stale`.
- Smena biriktirishga shart emas: smenasiz (Mini App) kuryer bugungidek biriktiriladi, onlaynlardan keyin.

Xodimni olib tashlash (`DELETE /owner/employees/{id}`, mavjud): balans ≠ 0 bo'lsa 409 `courier_has_cash`, yakunlanmagan
yetkazish bo'lsa 409 `courier_has_deliveries`; aks holda do'kondan chiqarish (yozuvlar qoladi, hamma FK `NO ACTION`).

### 5.2. Yetkazish (`deliveries`)

Holatlar: `offered`, `accepted`, `picked_up`, `at_customer`, `failed`, `delivered`, `canceled`, `released`.
Belgilar: `handover_pending`, `return_pending`, `returned_at`, `disputed`, `unpaid_online`.
`delivered` va `canceled` yakuniy; `ended_at` aynan shu ikki holatda to'ldiriladi (topshirilgan yoki bekor qilingan vaqt). `released` qatori keyingi biriktirishda qayta ishlatiladi (buyurtmaga bitta qator).

| Yetkazish | Buyurtma holati |
|---|---|
| `offered`, `accepted` | `courier_assigned` |
| `picked_up`, `at_customer`, `failed` | `on_the_way` (eski `delivery` qiymati ham shunday o'qiladi) |
| `delivered` | `delivered` |
| `canceled` | `canceled` yoki `rejected` |
| `released` | `courier_assigned` dan oldingi holat (tarixdan; oshxona qatorlari tuzatadi, quyida "Bo'shatish"), kuryersiz |

**"Yo'lda"** (smena tugashini va `stale` ni to'sadigan yagona ta'rif): `picked_up`, `at_customer`, yoki `failed` va
`returned_at` bo'sh. `canceled` hech qachon to'smaydi.

| # | O'tish | Kim, qayerdan | Shart | Internetsiz | Takror, kech kelgan |
|---|---|---|---|---|---|
| 1 | yo'q/`released` → `offered` | biriktirish (panel, Mini App, Telegram, avtomatik) | `offer_mode = offer` va kuryer ochiq smenada | — | buyurtmaga bitta qator |
| 2 | yo'q/`released` → `accepted` | o'sha | `assign` rejimi yoki kuryer smenasiz | — | — |
| 3 | `offered` → `accepted` | kuryer `accept` | muddat o'tmagan | mumkin emas | 200; muddat o'tgan: 409 `offer_expired` |
| 4 | `offered`/`accepted` → keyingi kuryerga yoki `released` | kuryer `decline`; `ExpireDeliveryOffers` (har daqiqa); smena tugashi; xodim `release` | `picked_up` dan oldin | mumkin emas | 200 |
| 5 | `accepted` → `picked_up` | kuryer `picked_up`; Mini App yoki Telegram `on_the_way`; dispetcher | `pickup_requires_ready` yoqiq bo'lsa oshxona tayyor. `offered` dan kelsa: yashirin qabul (`accepted_at = picked_up_at`; jurnalda `delivery_events.source = legacy`) | navbatga | `duplicate` |
| 6 | `picked_up` → `at_customer` | kuryer `arrived` | — | navbatga | `duplicate`; yakundan keyin faqat jurnalga |
| 7 | `picked_up`/`at_customer`/`failed` → `delivered` | kuryer `delivered`; Mini App `/complete`; dispetcher | `code` rejimi: kuryerdan kod; kuryer bo'lmagan `orders.assign_courier` egasi topshirsa `confirm_result = override` + audit; Telegram kuryer tugmasi: "kodni ilova yoki Mini App'da kiriting". Tashlab ketilgan qadamlar to'ldiriladi | navbatga; kod keyin tekshiriladi (Z5) | `duplicate`; ikkinchi pul yozuvi yo'q |
| 8 | `at_customer` → `failed` | kuryer `failed` | `arrived` dan `fail_wait_s` o'tgan (`occurred_at` lar orasida); `wrong_address` sababi `picked_up` dan ham mumkin, kutishsiz | navbatga | `duplicate` |
| 9 | `failed` → `picked_up` | xodim `resolve-failure: retry` | `orders.assign_courier`; `returned_at` bo'sh. Ovqat do'konga qaytgan bo'lsa 409 `already_returned` (quyida) | — | 200 |
| 10 | `failed` + `returned` | kuryer `returned` (yoki xodim) | `failed` dan 20 daqiqa o'tgan (`fail_return_after_s`); holat `failed` qoladi, `returned_at` yoziladi: smenani endi to'smaydi, buyurtma xodim qarorini kutadi | navbatga | `duplicate` |
| 11 | har qanday yakuniy bo'lmagan → `canceled` | **buyurtmani istalgan yo'l bilan bekor qilish yoki rad etish** (panel, Telegram, boshqaruv markazi, mijoz, tizim, `resolve-failure: cancel`) | `DeliveryTracker` `transition` ichida. `return_pending = true`, agar ovqat kuryerda bo'lsa ("yo'lda" ta'rifi) | — | — |
| 12 | `canceled`: `return_pending` → o'chadi | kuryer `returned` yoki xodim `POST /dispatch/deliveries/{uuid}/returned` | — | navbatga | `duplicate` |
| 13 | qayta biriktirish | xodim `reassign` | `offered`/`accepted` dan: yangi kuryerga `offered` yoki `accepted`. `picked_up`/`at_customer`/`failed` dan: `picked_up` + `handover_pending = true`, yangi kuryer `picked_up` bilan tasdiqlaydi, buyurtma `on_the_way` qoladi. `offers_count`, `code_attempts` nolga tushadi | — | eski kuryer amali: `rejected: not_assigned` |

Qoidalar:
- Har o'zgarish `OrderStatusService::transition` ichida, buyurtma qatori qulfi ostida. `release` (4) "jim": oshxona
  qatorlariga tegmaydi (bugun `READY` ga o'tish hamma qatorni tayyor qiladi **[T]**, `:155-160`).
- **Bo'shatish qayerga qaytaradi** (K0 tekshiruvi, M1). Asos: tarixdagi `courier_assigned` dan oldingi holat. Kuryer
  kutib turganda oshxona ishlashda davom etadi (P2-33: holat o'zgarmaydi), shuning uchun bo'shatish paytida **oshxona
  qatorlari** hal qiladi, xuddi kuryer bo'lmaganda bo'lganidek:
  - `preparing` dan biriktirilgan va pishirilayotgan qator qolmagan (expo yig'ish ham kutilmayapti) → **`ready`**.
    `preparing` ga qaytsa uni `ready` ga o'tkazadigan bosish qolmas edi. Bu "tayyor" xabarini hali hech kim
    eshitmagan, shuning uchun bu bo'shatish **jim emas**: mijoz bir marta eshitadi (`OrderStatusUpdated`),
    `result->quiet = false`, chaqiruvchi xodimlarga tayyor buyurtma xabarini yuboradi (`OrderAlertService::
    statusChanged`), ya'ni oshxona kuryersiz tugatgandagidek. Buyurtma avval ham `ready` bo'lgan bo'lsa (qaytarilgan,
    keyin biriktirilgan) jim.
  - `ready` dan biriktirilgan va oshpaz qatorni qaytarib olgan → **`preparing`** (P2-30 dagi kabi; `ready` holatida
    bu qatorni "tayyor" deb bosib bo'lmaydi: 422). Jim; oxirgi bosish yana `ready` qiladi, u ham jim.
  - Boshqa hollarda tarixdagi holat. Qatorsiz buyurtma: tarix; tarix aytmasa `ready`.
  Hisobotlar: bo'shatish yozgan `preparing`/`ready` tarix qatori (`from_status = courier_assigned`) "pishirish
  boshlandi" yoki "tayyor bo'ldi" vaqti emas (xodim taxtasi, boshqaruv markazining "tayyor, kuryer yo'q" soati, ega
  hisobotidagi o'rtacha tayyorlash vaqti uni o'tkazib yuboradi), faqat u buyurtmaning yagona `ready` qatori bo'lsa
  hisobga olinadi.
- **Buyurtma holatini o'zgartirmaydigan o'tishlar** (3, 6, 8, 9, 10, 12: qabul, yetib keldi, yetkaza olmadi, qaytardi,
  qayta urinish) `transition` uchun yo'q-amal, `DeliveryTracker` ga yetib bormaydi. K1 ularni
  `OrderStatusService::locked($order, fn)` ichida bajaradi: o'sha buyurtma qatori qulfi, keyin 5.4 tartibi.
- **Kuryerni `DeliveryTracker` tanlamaydi.** `courier_id` siz so'rov (holat → `on_the_way`, xodimning Telegram "olaman"
  tugmasi, boshqaruv markazining `fixStatus`) filialning eng kam yukli kuryerini oladi: u smenani, taklifni, rad etishni
  bilmaydi. `DeliveryMove::courierAutoPicked` shuni aytadi; **K1 `guard()` da bunday o'tishni rad etadi** (409 `courier_unavailable`), agar
  tanlangan kuryer ochiq smenada bo'lmasa yoki shu buyurtmani rad etgan bo'lsa.
- **Yo'lda qayta biriktirish (13) mijozga jim**: "buyurtmangiz yo'lga chiqdi" ikkinchi marta yuborilmaydi
  (`OrderStatusUpdated::customerQuiet`, `result->quiet`); yangi kuryer Telegram kartasini (o'z "Yetkazildi" tugmasi
  bilan) va jonli hodisalarni oladi. **K1**: mijozga qisqa xabar "Kuryeringiz almashdi: ism, telefon" (Telegram va
  push), eski kuryerga `reassigned` pushi va uning Telegram kartasini tahrirlash, ikkalasi `record()` dan.
- **Bo'shatishda (4) K1 buyurtmaning ochiq Telegram "olaman" tugmalarini bekor qiladi** (`record()` da
  `telegram_actions` ni o'chiradi): aks holda kuryer o'rnida turgan menejer bo'shatilgach eski tugma bilan buyurtmani
  boshqa, avtomatik tanlangan kuryerga yo'lga chiqarib yuboradi.
- **Yetkazib bo'lmagan buyurtmani bekor qilish ombor tiklamaydi, qaysi yo'ldan kelmasin.** `delivery_failed_*`
  sabablarini faqat `resolve-failure` beradi; Mini App, Telegram yoki paneldan "boshqa" sababi bilan bekor qilinsa ham
  ovqat yo'q. K1 `guard()` da yetkazishi `failed` bo'lgan buyurtmaning bekor qilinishida `$move->withholdRestock()` ni
  chaqiradi: ombor tiklanmaydi, tarixga va jurnalga isrof yoziladi (`no_restock`, `wasted_items`), sabab o'zgarmaydi.
- **Rad etish ma'lumot bilan**: `guard()` `OrderTransitionException(message, 409, reason, data)` tashlaydi; buyurtma
  yo'llari (holat, `/assign-courier`, `/complete`) 409 ni `data: {reason, ...data}` bilan qaytaradi (`not_ready`,
  `cash_limit`: limit, balans, oldin to'lanadigan summa).
- **Mini App, Telegram va ilova bitta buyurtmada**: hammasi shu `transition` ga keladi; `DeliveryTracker` tashlab
  ketilgan qadamlarni to'ldiradi; birinchi kelgan yutadi, ikkinchisi `duplicate`.
- **Buyurtma `canceled` dan hech qachon chiqmaydi.** Navbatdagi amal bekor qilingandan keyin kelsa: `rejected:
  order_canceled` + `courier_sync_issues` yozuvi. `delivered` bo'lib naqd olingan bo'lsa (naqd usul, o'z kuryeri) pul
  yozuvi baribir yoziladi (pul kuryer qo'lida). Xodim qarori: `cash_kept` (yozuv qoladi, sotuvni do'kon o'zi qayd
  etadi; ro'yxatda "ombor tiklangan, komissiya yo'q" deb ko'rsatiladi) yoki `cash_returned` (`adjustment(−)` sabab
  bilan). Oldindan to'langan buyurtmada ikkinchi qaytarim bo'lmaydi.
- Buyurtma ochiq qolgan muammolar (`too_old`, qayta biriktirishdan keyingi `not_assigned`): qaror `mark_delivered`
  (oddiy `transition`) yoki `dismiss`. `mark_delivered` da buyurtma kimniki bo'ladi: ovqatni boshqa kuryer olgan bo'lsa
  yoki kech amal `failed` / `returned` bo'lsa hozirgi kuryerniki; aks holda muammodagi kuryerniki. Muammoga ikkinchi
  kuryerning amali qo'shilsa, u `delivered` degan birinchi kuryerga o'tadi, boshqa amal kuryerni almashtirmaydi.
- Panelda yoki Mini App'da `picked_up`/`at_customer` holatidagi buyurtmani bekor qilishda ogohlantirish chiqadi
  (kuryer bilan oxirgi aloqa vaqti bilan); to'smaydi.
- **Qaytarilgan ovqat uchun `retry` yo'q** (409 `already_returned`): buyurtma `on_the_way` da, undan faqat `delivered`
  va `canceled` ga o'tiladi (`OrderStatus::allowedTransitions`), qayta olib ketishni kutishga qaytib bo'lmaydi. Xodim
  buyurtmani bekor qiladi, mijoz hali ham istasa yangisini ochadi.
- **Rad etish** (`delivery_declines`): kuryer va yetkazishga bitta qator, qayta yozilsa yangilanadi (oxirgi sabab va
  `declined_at`, `count`; `DeliveryDecline::record`, buyurtma qulfi ostida). Javobsiz qolgan taklifni
  `ExpireDeliveryOffers` `no_answer` sababi bilan yozadi (kuryerga tanlov sifatida ko'rsatilmaydi). Qatori bor kuryerga,
  sababidan qat'i nazar, o'sha buyurtma avtomatik taklif qilinmaydi (`candidates()`).
- **Kim tanlagan**: `deliveries.assigned_by` bo'sh = avtomatik tanlangan (dispetcher taklifi yoki
  `DeliveryMove::courierAutoPicked`), to'ldirilgan = xodim qo'lda biriktirgan; har biriktirishda `DeliveryTracker` yozadi.
  Qo'lda biriktirilgan kuryer rad etsa yoki javob bermasa darhol `released` + xodimga xabar; avtomatik bo'lsa navbatdagi
  nomzod, ko'pi bilan 3 marta (`courier.offers.max_per_order`).
- **Yo'lda topshirish** (13): `cash_held_by` (summa 0 bo'lsa ham yoziladi) yangi kuryer tasdiqlaguncha **eski** kuryerda
  qoladi, shuning uchun alohida ustun yo'q. `handover_pending` paytida yetkazish ikkalasining ro'yxatida
  (`Delivery::scopeActiveFor`): yangisi `handover {role: from}` (kimdan olishi), eskisi `{role: to}` (kimga berishi) ni
  mijoz va manzilsiz ko'radi; ikkalasining `rev` i siljiydi (`RevisionMap`: `courier_id`, `cash_held_by`).
- **Bekor qilingan, ovqati qaytmagan** yetkazish (`return_pending`) kuryerning faol ro'yxatida qoladi: "ovqatni
  qaytaring"; qaytgach chiqadi. Smenani to'smaydi.
- `sequence` = qabul qilish tartibi, faqat ko'rsatish uchun; olib ketish va topshirish istalgan tartibda.
- **Vaqt**: `sync` tanasidagi `sent_at` bo'yicha bitta siljish (`server_now − sent_at`) to'plamning hamma
  `occurred_at` iga qo'llanadi; natija biriktirilgan vaqt va "hozir" oralig'iga qisiladi (alohida holat yoki belgi yo'q).
- 7B eslatmasi: 40 soniyalik takliflar uchun daqiqalik ish o'rniga har taklifga kechiktirilgan ish.

### 5.3. Naqd pul va daromad

Hisob: `courier_cash_accounts.balance` = kuryer qo'lidagi, do'konga tegishli pul. Har yozuv hisob qatori qulfi
ostida, `balance_before/after` bilan, faqat qo'shiladi.

**Olinadigan summa**: `delivered` paytida qulflangan buyurtmadan: `payment_method = cash` va hali to'lanmagan
(`payment_status != paid`) bo'lsa `total_price`, aks holda 0: do'konda naqd to'langan buyurtmadan yig'ilmaydi, `S` ham 0
va `cash_collected` so'ralmaydi. `deliveries.cash_to_collect` oxirgi ko'rsatilgan qiymat; topshirilgandan keyin ilova shuni
ko'rsatadi (buyurtma keyin `paid` bo'lsa ham). To'lanmagan onlayn buyurtma: `paid = false`,
`cash_to_collect = 0`, belgi `unpaid_online`; bunday buyurtmada `cash_collected: true` qabul qilinadi, hech narsa
yozilmaydi, muammo yozuvi ochiladi. `cash_required` faqat olinadigan summa bor buyurtmaga tegishli.

| Hodisa | Yozuv | Kim | Shart | Takror |
|---|---|---|---|---|
| Naqd buyurtma `delivered` | `collected` (+) | tizim, `transition` ichida, savepoint'da | `courier_id` bor va `courier_kind = own`; qaysi mijoz ilovasidan bo'lishidan qat'i nazar | yetkazishga bitta (qisman unikal); xato bersa yetkazish yiqilmaydi, `RetryCourierCashBookings` (10 daqiqa) |
| O'sha, kuryer `courier_cash.manage` egasi (ega, menejer o'zi yetkazgan) | `collected` (+) va darhol `handover` (−, `source = self`) bir tranzaksiyada | tizim | balans 0 qoladi, ikkala yozuv audit uchun | — |
| Kassada qabul | `handover` (−sanalgan) + `cash_movements` `cash_in`, toifa `courier` | kassir (`pos.cash_in_out`), ochiq smena; kuryerni ro'yxatdan tanlaydi | do'konning istalgan kassasi; harakat tasdiqlagan smenaga | `Idempotency-Key` majburiy |
| Kassasiz qabul | `handover` (−sanalgan), smenasiz | `courier_cash.manage` (yangi ruxsat: ega, menejer), Mini App yoki panel | — | o'sha |
| Mijoz o'tkazma bilan to'lagan | `non_cash` (−, `order_id`, izoh) | `courier_cash.manage` | kamomaddan alohida hisoblanadi | o'sha |
| Kamomadni yopish | `shortage` (−), sabab majburiy, audit | `courier_cash.manage` | Q3 | o'sha |
| Bekor qilingan buyurtma puli mijozga qaytdi | `adjustment` (−) | `orders.cancel`, muammo qarori | — | o'sha |

- Sanalgan < balans: qolgani balansda. **Sanalgan > qabul chegarasi (5.4: `B + H + A`): 422 `exceeds_due`** (pul
  o'ylab topilmaydi).
  Tekshirishdan oldin o'sha kuryerning `RetryCourierCashBookings` ni kutayotgan yozuvlari kiritiladi.
- Qabuldan keyin kuryerga push `cash_received` (sanalgan summa bilan); kuryer balans va tarixni har doim ko'radi.
- Qulf tartibi (kassa): kuryer hisobi → `PosShift::lockForMoney` oxirida, qisqa `lock_timeout` (409 `busy`).
- **Kassa hech qachon kutmaydi**: smena ochish, yopish, X va Z kuryer jadvallarini o'qimaydi; `ShiftReport.php` ga
  tegilmaydi. Ma'lumot bloki alohida endpoint (`GET /pos/shifts/{uuid}/courier-cash`), kassa uni alohida so'raydi;
  xato bersa hisobot avvalgidek. Kassa bootstrap'ida `features.courier_app`: yo'q yoki `false` bo'lsa menyu ko'rinmaydi.
- `orders.payment_status` 7A da o'zgarmaydi. Yetkazilgan naqd buyurtmaning keyingi qaytarimi (`REFUNDED`) kuryer
  puli va haqiga tegmaydi. `cash_in/courier` sotuv emas: fiskal chek chiqmaydi.

### 5.4. Ishonch limiti: oldindan to'lash va keyin topshirish

Egasi qarori (27.12.2026): bozorda kuryer odatda mahsulot pulini oldin to'laydi, mijozning naqd puli o'ziga qoladi.
Yandex Toshkentda shunday ishlaydi **[T]**: naqd buyurtma qabul qilinganda narxi kuryer balansidan yechiladi, bekor
bo'lsa qaytadi, ayrim kuryerlarga ishonch limiti beriladi (manbalar: bo'lim oxirida). Bizda ikkala tartib bitta
sozlama: **limit**. 0 so'm = oldin to'laydi; N so'm = shu summagacha to'lamasdan oladi, keyin topshiradi.

Uch son (server hisobi, kuryerning `courier_cash_accounts` qatori qulfi ostida):
- `balance` (B): kuryer qo'lidagi, do'konga tegishli pul. **Manfiy bo'lishi mumkin**: kuryer oldindan to'lagan.
- `held` (H): kuryer qo'lidagi, puli hali yozilmagan mahsulot = `SUM(deliveries.cash_held_amount)`, `cash_held_by = kuryer`.
- `limit` (L): `courier_cash_accounts.cash_limit`, bo'sh bo'lsa `courier_settings.cash_limit` (standart 0).

S = shu buyurtmada olinadigan naqd (5.3); `delivery_fee` rejimida undan `delivery_price` ayriladi. Onlayn to'langanda
S = 0. Haq rejimi olib ketishda yetkazish qatoriga nusxalanadi (`pay_mode`): S, `fee_kept`, `goods_lost` bitta qoidadan.
A = kuryerning yakunlanmagan, **mahsuloti hali unda hisoblanmagan** (`cash_held_by` u emas) yetkazishlari S yig'indisi:
`accepted`, hamda `handover_pending` bo'lgan `picked_up`/`at_customer`/`failed` (yo'lda qayta biriktirilgan kuryer ham
oldindan to'lay olsin). `offered` kirmaydi: avval qabul qiladi, keyin to'laydi.

| Qadam | Qoida |
|---|---|
| Olib ketish: ochiq, onlayn `picked_up` (ilova, Mini App/Telegram "yo'lga chiqdi", dispetcher) | `B + H' + S ≤ L` bo'lsa o'tadi (H' = shu yetkazishdan boshqalari), `cash_held_by`, `cash_held_amount = S` yoziladi. Aks holda rad `cash_limit`, `data.due = B + H' + S − L`. Tekshirilmaydi: S = 0; `cash_held_by` allaqachon shu kuryer (qayta urinish) |
| Olib ketish: oflayn yoki `delivered`/`complete` bilan to'ldirilgan qadam | Mahsulot allaqachon ketgan, **rad etilmaydi**: qo'llanadi, `cash_held_*` yoziladi; limitdan oshsa bitta `over_limit` muammosi va `courier_cash.manage` egalariga darhol xabar |
| Oldindan to'lash | Mavjud `receive`: `handover` (−). Chegara `B + H + A`; ortig'i 422 `exceeds_due`, `data.max` (pul o'ylab topilmaydi) |
| Topshirish (`delivered`) | `collected` (+to'liq naqd), so'ng `delivery_fee` rejimida `fee_kept` (−`delivery_price`). `cash_held_*` faqat `collected` yozilgach bo'shaydi (yiqilsa `RetryCourierCashBookings` hammasini birga qiladi). Oldindan to'lagan kuryerda B = 0 ga qaytadi |
| `fee_kept` | `delivery_fee` rejimi, `courier_kind = own`, `delivery_price > 0`: **naqd ham, onlayn ham**. Onlayn buyurtmada B manfiy bo'ladi va haq `payout` bilan beriladi. `courier_cash.manage` egasi o'zi yetkazsa `fee_kept` ham, daromad ham yozilmaydi |
| Mijoz olmadi, bekor bo'ldi | `cash_held_*` ni faqat **xodim** bo'shatadi: `/dispatch/deliveries/{uuid}/returned`, `result: received`. Kuryerning o'z `returned` i pulni bo'shatmaydi. `result: lost`: `goods_lost` (+S). Ikkalasi `cash_held_by` dagi kuryerga (`courier_id` ga emas) yoziladi, audit bilan |
| Bekor qilingan buyurtmaga kech `picked_up` | Amal `rejected: order_canceled`, lekin mahsulot kuryerda: `cash_held_*` va `return_pending = true` yoziladi; faqat `received`/`lost` bilan yopiladi. Shungacha to'lov qaytarilmaydi |
| Pulni kuryerga qaytarish | `payout` (+), ko'pi bilan `min(−B, L − B − H)`, ortig'i 422 `exceeds_credit`. Kassada `cash_out`, toifa `courier` (409 `not_enough_cash` mumkin); kassasiz do'konda harakatsiz |
| Yo'lda qayta biriktirish | `cash_held_*` eski kuryerda qoladi; yangi kuryer (limit tekshiruvidan o'tib) `picked_up` bilan tasdiqlaganda ko'chadi, eski kuryerga `payout` shundan keyin ochiladi |
| Limitni o'zgartirish | `staff.manage`, audit. Faqat keyingi olib ketishga ta'sir qiladi |

**Bir marta yoziladi** (bazada qisman unikal, `Idempotency-Key` yetarli emas, chunki `payout` kassadan haqiqiy pul
chiqaradi):
- yetkazishga `collected` **yoki** `goods_lost`, ikkalasi emas. `goods_lost` dan keyin kech `delivered` kelsa pul
  yozilmaydi (S allaqachon hisobda), "yo'qoldi deyilgan, aslida topshirilgan" muammosi ochiladi;
- yetkazishga `non_cash` **yoki** `adjustment`, ikkalasi emas; faqat `collected` bo'lsa va summa unga teng bo'lsa;
- `shortage` ≤ `max(B, 0)`. Kuryer o'z pulini o'zi qabul qila olmaydi (`received_by ≠ courier_id`, `source = self` dan
  tashqari).

`cash_held_amount` olib ketishda qotadi, `collected` topshirishda o'qiladi; bugun marketpleys buyurtmasi summasini
yaratilgandan keyin hech narsa o'zgartirmaydi **[T]**.

**Qulflar**: buyurtma → kuryer hisobi → smena, boshqa tartib yo'q. `deliveries` qatori buyurtmadan keyin va `FOR NO KEY
UPDATE` bilan olinadi (`DeliveryWriter::of`): `sync` amali buyurtma qulfini kutayotganda `courier_ops.delivery_id` kaliti
orqali shu qatorni ushlab turadi, `FOR UPDATE` bilan ikkalasi bir-birini kutib qolardi.
- Hisob qatori `FOR NO KEY UPDATE`. Ikki hisob kerak bo'lsa (ko'chirish) id o'sish tartibida. `cash_held_*` ning har
  yozuvi eski va yangi `cash_held_by` hisobi qulfi ostida.
- Kassa amali: hisob → `PosShift::lockForMoney` → shundan keyingina birinchi `INSERT` (choy puli to'lovi smenadan keyin
  xodim qatorini qulflaydi, `ShiftService.php:276` **[T]**). `lock_timeout ≤ 500 ms`: doim kuryer amali 409 `busy` bilan
  chekinadi, kassa emas. `transition` ichida qo'yilgan `lock_timeout` tiklanadi (`PaymeCashbox.php:284-292` namunasi).

**Do'kon tomoni**. Tugma nazorat emas, shuning uchun buyurtma kartasida (kassa, Mini App, Telegram) "Kuryer to'lagan ✔"
yoki "Kuryer to'lashi kerak: N so'm" ko'rinadi; qo'llanma: mahsulot faqat ✔ bo'lganda beriladi.
- Kuryer `cash_limit` ga urilsa yoki mahsulot qaytardim desa, `courier_cash.manage` egalariga Telegram xabari:
  "Pulni oldim: N" (aynan `due` ga bitta `receive`, tugma id'si bo'yicha takrorlanmaydi), "Mahsulotni oldim",
  "Yo'qoldi". Kassasiz do'kon shu bilan ishlaydi.
- Xodim limitdan bir marta oshirib bera oladi: `override_limit: true`, `courier_cash.manage`, audit.
- Biriktirilmagan buyurtmani to'g'ridan-to'g'ri "yo'lga chiqdi" qilish (bugun tizim kuryerni o'zi tanlaydi) limitga
  urilsa: 409 `cash_limit`, `data.assign_first: true`: avval biriktiriladi, kuryer to'laydi, keyin olib ketadi.
- H ≠ 0 yoki B ≠ 0 bo'lgan xodimni o'chirib bo'lmaydi (409).
- **Kuryer to'lagan buyurtma kassada sotuv sifatida urilmaydi**, aks holda Z da shu summaga soxta kamomad chiqadi;
  `receive` ekranida ogohlantirish turadi. Oldindan to'langan naqd buyurtmada chek qachon beriladi — yurist savoli.

Ega va menejer o'zi yetkazsa limit tekshirilmaydi (`source = self`, 5.3). Limit mahsulot berishni to'xtatadi, **kassani
hech qachon to'xtatmaydi**: to'lov, chek, smena, X va Z kuryer jadvallarini o'qimaydi; `/pos/courier-cash` yozuvlari
faqat onlayn, oflayn kassa navbati `courier` toifasini rad etadi. Kamomad (Q3) B da qoladi va limitni band qiladi.
Smena tugatish (Q5): B > 0 ogohlantirish, B < 0 "do'kon sizga qaytaradi: …". Ilova oflaynda `due` ni oxirgi ma'lum
sonlardan hisoblaydi.

**K1 va K2**: K1 da pul jadvali yo'q: `me.cash = null`, `due_at_pickup = "0"`, tekshiruv yo'q, lekin `cash_held_*` va
`pay_mode` olib ketishda yoziladi, shunda K2 yoqilganda yo'ldagi buyurtmalar H ga to'g'ri kiradi.

Komissiya o'zgarmaydi **[T]**: faqat `delivered` da, buyurtma suratidan. 10% taomdan olinadi, yetkazish haqidan emas
(egasi qarori, 30.12.2026); `delivery_fee` rejimida do'kon qo'liga summa − haq tegadi, komissiya ham aynan shundan.

Huquqiy eslatma: O'RQ-1173 (12.12.2026 dan) o'zini o'zi band qilgan kuryerdan alohida bank hisobi yoki elektron hamyonni
talab qiladi; mijoz naqdini do'konga **shu hisobdan** o'tkazgan summa doirasida o'zida qoldiradi. 7A kuryeri do'kon
xodimi; o'zini o'zi band qilgan kuryer kassaga naqd to'lashi mumkinmi — yurist savoli, pilotgacha **[F]**.
Manbalar: [Yandex Pro, naqd buyurtmalar](https://pro.yandex.com/uz-ru/tashkent/knowledge-base/courier/dohod/payment-in-cash),
[ishonch limiti](https://pro.yandex.com/uz-ru/nukus/knowledge-base/courier/dohod/dostavka-s-nalicnoi-oplatoi-doveritelnyi-limit),
[UzDaily, qonun izohi](https://www.uzdaily.uz/ru/v-uzbekistane-raziasnili-pravila-raschetov-dlia-kurerov/). Uzum Tezkor
qoidasi ochiq manbada topilmadi.

### 5.5. Daromad

Daromad (`courier_earnings`): `per_delivery` rejimida `delivered` da qoida nusxasi bilan bitta yozuv (yetkazishga
unikal); `delivery_fee` rejimida summa = `delivery_price`. Qoida o'zgarsa faqat keyingilarga ta'sir qiladi. Muvaffaqiyatsiz yetkazishga yozuv yo'q.

## 6. Sxema

Hamma jadval do'kon darajasida: `store_id NOT NULL`, RLS `tenant`, modellar `BelongsToStore`, **hamma FK `NO ACTION`**.
Migratsiyalar faqat qo'shadi va jonli bazada `lock_timeout` + qayta urinish namunasi bilan
(`2026_12_25_100000_restrict_foreign_keys_into_tenant_tables` kabi). `stores` jadvaliga ustun qo'shilmaydi.
Pul: `numeric(12,2)`.

| Jadval (to'lqin) | Ustunlar | Cheklov va indekslar | Saqlash |
|---|---|---|---|
| `courier_settings` (K1) | store_id, offer_mode, offer_timeout_s (180), decline_enabled, confirmation, pickup_requires_ready, max_active (3), fail_wait_s (600), fail_return_after_s (1200), arrival_radius_m (150), tracking_required, track_idle, end_shift_with_cash (`warn`\|`block`), pay_mode (`none`\|`per_delivery`\|`delivery_fee`), pay_amount, cash_limit (standart 0) | unikal `(store_id)` | doimiy |
| `courier_shifts` (K1) | id, uuid, store_id, branch_id?, courier_id, device_id?, started_at, ended_at?, end_reason?, needs_reassign, deliveries_count, cash_collected, earnings | unikal qisman `(courier_id) WHERE ended_at IS NULL`; `(store_id, ended_at)` | doimiy |
| `deliveries` (K1) | id, uuid, store_id, branch_id?, order_id, courier_id?, courier_kind (`own`; `fleet` 7B), state, offer_expires_at?, offers_count, assigned_by? (bo'sh: avtomatik tanlangan), sequence, assigned_at? (har biriktirishda yoziladi, bo'shatishda tozalanadi; `times.assigned_at`), accepted_at?, picked_up_at?, arrived_at?, failed_at?, completed_at?, returned_at?, ended_at? (`delivered` yoki `canceled` bo'lgan vaqt), handover_pending, return_pending, cash_to_collect, cash_booked_at?, cash_held_by? (ovqat kimda: summa 0 bo'lsa ham yoziladi), cash_held_amount?, pay_mode?, confirm_mode, confirm_result?, code_attempts, disputed, unpaid_online, arrived_lat/lng?, arrived_distance_m?, arrived_far?, done_lat/lng/accuracy_m?, dropoff_distance_m?, fail_reason?, fail_note?, earning_amount?, version | unikal `(order_id)`; `(courier_id, state)`; `(courier_id, ended_at)` (tarix); `(store_id, branch_id, state)`; qisman `(offer_expires_at) WHERE state = 'offered'`; `(cash_held_by) WHERE cash_held_by IS NOT NULL`; `(ended_at)` koordinatasi borlar; `(id)` topshirilgan, puli yozilmaganlar. CHECK: kuryer `released`/`canceled` dan boshqa hamma holatda bor, `released` da yo'q; `offered` da muddat; `delivered` da `completed_at`; `failed` da sabab va vaqt; `return_pending` faqat `canceled` da; `ended_at` aynan `delivered`/`canceled` da | qator doimiy; **`arrived_lat/lng` va `done_lat/lng` `ended_at` dan 30 kun keyin tozalanadi** (masofalar va `arrived_far` qoladi) |
| `delivery_events` (K1) | id, store_id, delivery_id, courier_id?, actor_id?, type, source, occurred_at, received_at, op_id?, payload jsonb (kod va koordinatasiz) | `(delivery_id, id)`; `(store_id)`; unikal qisman `(store_id, op_id)`: server to'ldirgan (tashlab ketilgan) qadamlar `op_id` siz, faqat amalning o'z qatori `op_id` bilan | 180 kun |
| `delivery_declines` (K1) | id, store_id, delivery_id, courier_id, reason (+ `no_answer`: faqat tizim), note?, count, declined_at, created_at (birinchi rad) | unikal `(delivery_id, courier_id)`, qayta yozish yangilaydi; `count >= 1` | 180 kun (`declined_at`) |
| `courier_ops` (K1) | id, store_id, op_id, courier_id, device_id?, seq, type, delivery_id?, status, reason?, result_data jsonb? (saqlangan natijaning `data` si; kod, koordinata, telefon, manzil hech qachon), occurred_at, received_at | unikal `(store_id, op_id)`; `(courier_id, id)` | 30 kun |
| `courier_sync_issues` (K1) | id, uuid, store_id, branch_id?, courier_id, delivery_id?, op_id?, type, reason, payload jsonb (kodsiz), resolved_by?, resolved_at?, decision? | `(store_id, resolved_at)`; unikal qisman `(delivery_id, reason) WHERE resolved_at IS NULL`: bir xil sababli kech amallar bitta ochiq muammo | doimiy |
| `telegram_order_messages` (K1) | id, store_id, order_id, user_id, chat_id, message_id, kind, created_at | unikal `(chat_id, message_id)`; `(order_id, user_id)` | 30 kun |
| `courier_cash_accounts` (K2) | id, store_id, courier_id, balance (manfiy bo'lishi mumkin), cash_limit? | unikal `(store_id, courier_id)` | doimiy |
| `courier_cash_entries` (K2) | id, uuid, store_id, branch_id?, courier_id, type (`collected`, `handover`, `payout`, `fee_kept`, `goods_lost`, `shortage`, `non_cash`, `adjustment`), amount (ishorali), balance_before, balance_after, order_id?, delivery_id?, handover_id?, performed_by?, note?, created_at | uchta unikal qisman `(delivery_id)`: `type IN ('collected', 'goods_lost')`; `type IN ('non_cash', 'adjustment')`; `type = 'fee_kept'`; `(courier_id, id)` | doimiy |
| `courier_cash_handovers` (K2) | id, uuid, store_id, branch_id?, courier_id, direction (`in`\|`out`), balance_before, counted_amount, source (`till`, `staff`, `self`), received_by, shift_id?, cash_movement_id?, note?, created_at | `(courier_id, id)` | doimiy |
| `courier_earnings` (K2) | id, uuid, store_id, branch_id?, courier_id, kind (`delivery`, `adjustment`), amount, delivery_id?, rule jsonb, business_date, created_at | unikal qisman `(delivery_id) WHERE kind = 'delivery'`; `(courier_id, business_date)` | doimiy |

**Hisobni o'chirish (shaxsiy ma'lumot ro'yxati, K1 jadvallari).** Inventar testi merge'dan keyin shu qatorlar
tasniflanmaguncha yiqiladi (shunday mo'ljallangan):

| Nima | Hisob o'chirilganda |
|---|---|
| `users` ga 11 FK: `courier_shifts.courier_id`; `deliveries.courier_id`, `.assigned_by`, `.cash_held_by`; `delivery_events.courier_id`, `.actor_id`; `delivery_declines.courier_id`; `courier_ops.courier_id`; `courier_sync_issues.courier_id`, `.resolved_by`; `telegram_order_messages.user_id` | hammasi `NO ACTION`: `users` qatori anonimlashtiriladi, o'chirilmaydi; havolalar qoladi. `actor_id` faqat xodim emas (o'z buyurtmasini bekor qilgan mijoz ham): `orders.cancelled_by` kabi |
| `telegram_order_messages` (`chat_id` = kuryerning Telegram id'si) | qatorlar `user_id` bo'yicha **o'chiriladi** |
| `deliveries.arrived_lat/lng`, `done_lat/lng` (30 kungacha mijoz eshigi), `fail_note` | mijoz o'chirilganda uning buyurtmalarida `NULL`; kuryer o'chirilganda uning yetkazishlarida `NULL` |
| `delivery_declines.note` | kuryer o'chirilganda `NULL` |
| `delivery_events.payload`, `courier_sync_issues.payload` (erkin matn: izoh) | mijoz buyurtmalarida va kuryer qatorlarida matn kalitlari (`note`: xodimning qaror va qaytgan ovqat haqidagi izohi) olib tashlanadi. `audit_logs` ga bu izohlar yozilmaydi (jurnaldan hech narsa o'chmaydi); kodsiz topshirish sababi (`delivery.override_confirmed`) faqat o'sha jurnalda va qoladi |
| `courier_ops` | shaxsiy matn yo'q (`result_data`: son va summa), 30 kunda o'chadi |
| `courier_shifts.device_id`, `courier_ops.device_id` | `NO ACTION`: qurilma qatori uzib, bo'shatiladi (o'chiruvchining mavjud zaxira yo'li) |
| `idempotency_keys` | bu to'lqin javoblarida mijoz ma'lumoti yo'q (quyida); xodim qarori javobidagi izoh 24 soatda o'chadi, qo'shimcha ish kerak emas |

`hasStaffHistory` endi `courier_shifts.courier_id` ni ham so'raydi (topshirgan buyurtmasi yo'q, lekin smenasi bor kuryer
do'kon yozuvlarida nomini yo'qotmasin); K2 da (egasi qarori, 28.12.2026): do'kon sobiq kuryerga qarz
bo'lsa hisob to'languncha o'chmaydi; kuryer do'konga qarz bo'lsa 30 kun kutiladi, do'kon egasiga xabar boradi, keyin hisob o'chadi, qarz va
ism do'kon yozuvida qoladi ([PHASE7_K2_PLAN.md](PHASE7_K2_PLAN.md), 5-bo'lim; qator K2-S7; 30 kunni yurist tasdiqlaydi).

Saqlanmaydi: marshrut (iz). Jonli nuqta faqat `redis-geo` da 180 s. Kuryer koordinatasi bazada faqat ikki nuqta:
yetib kelgan va topshirgan (yoki yetkaza olmagan) joy, 30 kun.

O'zgaradigan mavjud narsalar: `cash_movements` toifasi `courier` (`cash_in` va `cash_out`; faqat tizim yozadi: `ShiftService::addMovement` dagi `payroll` taqiqi ikkalasiga kengayadi); `CancelReason`
ga `delivery_failed_absent`, `delivery_failed_refused`, `delivery_failed_address`; `Permission::COURIER_CASH_MANAGE`;
`DeviceApp::COURIER`, `ClientErrorApp::COURIER`; `Features::COURIER_APP`; `BranchService::delete` rad matni (filialga
bog'liq kuryer qatorlari); kassa bootstrap'i `features.courier_app`.

**Yopiq dunyo tekshiruvlari** (har to'lqinda integrator nomma-nom yangilaydi): `TenantRlsInventoryTest` va
`TenantRls::TABLES`; `ci.yml:389-392` dagi son (37 → K1 dan keyin 45 → K2 dan keyin 49); `RevisionMapCoverageTest`
(`deliveries`: `[USER, courier_id]`, o'zgarganda **eski** kuryer ham, va `[USER, cash_held_by]`: topshirish tasdiqlanguncha eski kuryer ham o'qiydi; `courier_shifts`, `courier_cash_accounts`:
`[USER, courier_id]`; qolganlari `NONE`: filial kassalari kuryer bosishidan qayta o'qimasin); `TenantFkActionsTest`;
`BranchDeletionReferencesTest`; `StoreScopeInventoryTest`; `CrossTenantRouteTest` (`tests/Feature/Tenancy/routes.php`)
va `TenantMiddlewareCoverageTest`; `QueuedJobsUnboundTest` (yangi ishlar); `FpmPoolRoutingTest`.

Redis: umumiy — `courier:shift:{shiftId}`, kuzatuv egalik keshi (60 s). `redis-geo` (K3, 256 MB, `allkeys-lru`,
diskka yozmaydi) — `courier:pos:{courierId}` TTL 180 s, `courier:hb:{courierId}` TTL 35 daqiqa.
Jurnalga hech qachon tushmaydi: koordinata, mijoz telefoni, manzil, tasdiqlash kodi, tokenlar. `Idempotency-Key`
javob nusxasida shaxsiy ma'lumot bo'lmasin: `accept` faqat `{state, version}`, xodimning yetkazish ustidagi har yozuvi
faqat `{uuid, state, version}` qaytaradi (panel ro'yxatni qayta o'qiydi).

## 7. API shartnomasi (muzlatilgan)

Hammasi `/api/v1` ostida. Javob `{success, message, data}`; xato `{success: false, message, data: {reason, …}}`
**[T]**; 422 tekshiruv xatosi mavjud konvert bilan. Pul: o'nlik satr, so'm. Vaqt: ISO 8601 UTC.

| Guruh | Middleware | php-fpm hovuzi |
|---|---|---|
| `/courier/*` | `courier.envelope, auth:sanctum, not-staff-session, staff.store, tenant, feature:courier_app, courier.access, throttle:courier` (120/daqiqa) | `default`; `sync` o'z `location`'ida, tana ≤ 64 KB (413 `payload_too_large`) |
| `/courier/locations` | faqat `ingest` tokeni; o'z nginx `location`'i, tana ≤ 16 KB | `geo` (yangi, 2 ishchi) |
| `/dispatch/*` (xodim: panel va Mini App) | `courier.envelope, auth:sanctum, not-staff-session, staff.store, tenant, feature:courier_app, throttle:api` + ruxsat | `default` (ro'yxatlar ko'pi bilan har 15 s) |
| `/pos/courier-cash/*`, `/pos/shifts/{uuid}/courier-cash` | `auth:device` + PIN | `critical` |
| `/orders/{uuid}/tracking` | mijoz | `market` |

Yozuvchi so'rovlarda `Idempotency-Key` **majburiy**: yangi middleware `idempotency.required` (400
`idempotency_key_required`); pul amallari tranzaksiya ichida `markApplied()` chaqiradi. `sync` bundan mustasno
(`op_id`). Umumiy xatolar: 401, 403 `courier_app_off`, 403 `staff_session_not_allowed` (kassadagi 4 xonali PIN sessiyasi:
ikkala guruhda ham yopiq), 404 `not_found` (UUID bo'lmagan `{uuid}`, 18 raqamdan uzun `{id}` ham shu konvertda), 426
`app_outdated` (faqat kirish, `me`, `shift/start`), 429. Rad javobida `data` doim obyekt: aytadigan gap bo'lmasa `{}`,
hech qachon `[]` (`courier.envelope`; 401 konvertsiz qoladi).

**Shartnoma manbai**: K1-S0 (va K2-S0, K3-S0) hamma yo'lni FormRequest, javob resursi va 501 tanasi bilan qo'shadi,
interfeyslar va hodisa sinflarini yaratadi, `openapi.json`, `schema.d.ts` va Dart mijozni o'sha commit'da qayta
yaratadi. **Bitta fikstura papkasi** `packages/api-spec/fixtures/courier/*.json`: Dart `FakeCourierServer` shu
fayllarni beradi, PHP testlari javoblarini shu fayllarga (kalit va tur) solishtiradi. Quyida ko'rsatilmagan mayda
shakllar (`cash.entries[]`, sabab ro'yxatlari, `gps.idle`, sozlama tanasi) S0 da shu papkada muzlaydi.

### 7.1. Obyektlar

```
Delivery {uuid, order_uuid, order_code, state, version, sequence, offer_expires_at?,
  pickup {branch_name, address, phone, lat, lng},
  dropoff {address, entrance?, floor?, apartment?, note?, lat?, lng?} | null,   // kuryerga: bekor qilingach darhol, ended_at dan 2 soat keyin, tarixda, eski kuryerga null
  customer {first_name, phone} | null,          // kuryerga: taklifda null; dropoff null bo'lgan joyda ham null
  items [{name, quantity, note?}],   // note: `customer` null bo'lsa null
  payment {method, paid, cash_to_collect, total, delivery_fee, due_at_pickup},   // 5.4: hozir olib ketsa to'lanadigan summa
  confirmation "none"|"code", code_attempts_left?,
  earning?,
  flags {disputed, far_from_dropoff, handover_pending, return_pending, unpaid_online},
  fail? {reason, note?, failed_at, can_return_at},
  handover {role "from"|"to", name, phone?} | null,   // handover_pending: topshirishdagi BOSHQA kuryer; from = undan ol, to = unga ber
  times {assigned_at, accepted_at?, picked_up_at?, arrived_at?, completed_at?, returned_at?, ended_at?},
  food_lost_at?, food_lost_charged?}   // ovqat yo'qolgan deb belgilangan vaqt; o'z hisobiga yozilgan puli (faqat kuryerning o'ziga)
Shift {uuid, state "open"|"ended", started_at, ended_at?, end_reason?, needs_reassign, this_device}
Ingest {token, expires_at, url}
CashEntry {uuid, type, amount, balance_after, order_code?, order_uuid?, note?, created_at}
```

- **Taklif** filial, manzil va pulni ko'rsatadi, mijozning ismi va telefonini emas. Masofa maydoni yo'q: ilova uni
  `pickup` va `dropoff` nuqtalaridan hisoblaydi. Xodim mijoz va manzilni doim ko'radi.
- `flags.far_from_dropoff` = `arrived_far` (kuryer "shu yerdaman" ni `arrival_radius_m` dan uzoqdan tasdiqlagan) **yoki**
  `dropoff_distance_m > arrival_radius_m` (topshirgan nuqta uzoq).
- `this_device`: smena so'rovchi tokenining qurilmasida ochiq; `false` bo'lsa shu telefonda ishlash uchun `takeover`
  kerak. Xodim javobida doim `false`.

### 7.2. Kuryer

| Metod, yo'l | So'rov | Javob `data` | Xato `reason` | Takror |
|---|---|---|---|---|
| `GET /courier/me` | — | `{courier {id, name, phone, store, branch?, permissions[]}, shift?, ingest?, settings {offer_mode, offer_timeout_s, decline_enabled, decline_reasons[], confirmation, fail_reasons[], fail_wait_s, fail_return_after_s, arrival_radius_m, max_active, tracking_required, end_shift_with_cash, pay_mode}, gps {active {sample_s, min_distance_m, upload_s}, idle {…}?, paused {heartbeat_s}, max_batch, max_age_s} \| null, cash {balance, held, limit}, release {state, latest, url}, server_time, rev}` | — | ETag; 304 da `server_time` yo'q: ilova oxirgisini saqlaydi, soat farqini doim `sync` javobidan oladi |
| `POST /courier/shift/start` | `{device_uuid, takeover?, notifications_enabled?, lat?, lng?}` | `{shift, ingest?, gps?}` | 409 `shift_on_other_device` (`data.takeover: true`; ochiq smena boshqa do'konda bo'lsa `false`: ko'chirib bo'lmaydi); 422 `notifications_required`, `tracking_required` (K3 dan); 426 | ochiq smena |
| `POST /courier/shift/end` | `{}` | `{shift}` | 409 `active_deliveries` (`data.deliveries[]`), `cash_in_hand` (`data.balance`) | 200 |
| `GET /courier/deliveries?scope=active` | — | `{deliveries[], rev}` | — | ETag |
| `GET /courier/deliveries?scope=history&from&to&cursor` | kunlar `ended_at` bo'yicha; bo'sh: oxirgi 30 kun, ko'pi bilan 90 kun | `{deliveries[], next_cursor?}` (mijoz `null`, manzilsiz) | 422 | — |
| `GET /courier/deliveries/{uuid}` | — | `Delivery` | 404 | — |
| `POST /courier/deliveries/{uuid}/accept` | `{}` | `{state, version}` | 409 `offer_expired`, `not_assigned` | 200 |
| `POST /courier/deliveries/{uuid}/decline` | `{reason, note?}` (`other` da izoh majburiy) | `{}` | 403 `decline_disabled`; 409 `already_picked_up`, `not_assigned` | 200 |
| `POST /courier/sync` | `{device_uuid, sent_at, ops: [{op_id (UUIDv7), seq, type, delivery_uuid, occurred_at, offline, payload}]}` (1–50) | `{results: [{op_id, status, reason?, data?, delivery?}], rev, server_time}` | 422 (shakl), 403 `device_mismatch` (`data.takeover: true`), 403 `device_invalid`, 413 (64 KB): hech biri qo'llanmaydi | `op_id` |
| `GET /courier/cash` | — | `{balance, held, limit, entries: CashEntry[] (oxirgi 50), next_cursor?}` | — | — |
| `GET /courier/earnings?from&to` | — | `{total, deliveries, cash_collected, days [{date, deliveries, amount}]}` | — | — |
| `POST /courier/locations` (K3) | `{points: [{t, lat, lng, acc, spd?, hdg?, bat?, mock?}] (0–50), sent_at}`, gzip mumkin | `{accepted, upload_s, sample_s, rev, shift "open"\|"ended"}` | 401 `ingest_invalid`; 429; 503 `geo_unavailable` | zararsiz |

`shift/start` radlari (`ShiftStartRefusal`): `notifications_required` faqat ilova `notifications_enabled: false` deb
aniq yuborganda **va** do'kon `offer_mode = offer` bo'lganda qaytadi; maydon yuborilmasa "noma'lum" hisoblanadi va rad
etilmaydi. `tracking_required` (do'kon kuzatuvni talab qiladi, ilova kuzata olmaydi) K1-S0 da shartnomaga kiradi
(enum, fikstura), K3 gacha hech qachon qaytmaydi.

`sync` qoidalari:
- **Soat**: javobning yuqori darajasida `server_time` (ISO) bor. Ilova o'z soatining farqini shundan o'zi hisoblaydi;
  `clock_skew` degan holat ham, rad sababi ham yo'q (server amalni soat farqi uchun rad etmaydi; `too_old` 72 soat
  qoidasi `occurred_at` bo'yicha qoladi).
- **Shakl** (422, hech bir amal qo'llanmaydi): `op_id` UUIDv7, `op_id` ham `seq` ham to'plamda takrorlanmaydi, `lat` va
  `lng` birga, vaqtlar ISO 8601 mintaqa bilan (0, 3 yoki 6 kasr raqam). Telefon soati istagancha noto'g'ri bo'lishi
  mumkin (`sent_at` bo'yicha siljitiladi), shuning uchun faqat 1970–2100 dan tashqari vaqt rad etiladi.
- **Qurilma**: tanadagi `device_uuid` token qurilmasi bo'lmasa 403 `device_invalid` (qayta kirish). Smena boshqa qurilmada
  ochiq bo'lsa 403 `device_mismatch` + `takeover: true` (ilova `shift/start` ni `takeover: true` bilan taklif qiladi, keyin
  o'sha to'plamni yuboradi). Ikkalasida ham ilova navbatni **saqlaydi**. Ochiq smena shart emas: smena tugagach yoki
  smenasiz yuborilgan navbat kuryerniki bo'lgan (yoki hozir uniki) yetkazishlarga qo'llanadi.
- **Boshqa kuryer ishlatgan `op_id`**: `rejected: not_assigned`, `delivery: null`; uning saqlangan natijasi hech qachon
  ko'rsatilmaydi.
- **Kodsiz topshirish** (`code` rejimi): onlayn `confirmation_required`; `offline: true` bo'lsa ovqat allaqachon berilgan,
  shuning uchun noto'g'ri kod kabi qo'llanadi va belgilanadi (`confirm_result = code_mismatch`, `disputed`, muammo yozuvi).
- **Takror `op_id`**: saqlangan natija qaytadi, `data` bilan birga (`courier_ops.result_data`): qo'llangan amal
  `duplicate`, rad etilgani o'sha `reason` va o'sha `data` (qayta hisoblanmaydi). Fikstura:
  `courier.sync.result.repeated`. Istisno: onlayn `code_invalid`, `confirmation_required`, `code_locked` yoki
  `cash_limit` bilan rad etilgan amal `offline: true` bilan qaytsa, offline amal sifatida **bir marta** qayta hal
  qilinadi. Boshqa yetkazish yoki boshqa tur bilan kelgan eski `op_id`: `invalid_state`.
- `status`: `applied`, `duplicate` (bajarilgan deb o'qiladi), `rejected` (yakuniy), **`retry`** (vaqtinchalik xato,
  masalan qulf kutish; `courier_ops` ga yozilmaydi; ilova o'sha `op_id` bilan qayta yuboradi). Bir yetkazishda
  birinchi `retry` dan keyin o'sha `delivery_uuid` ning to'plamdagi qolgan amallari qo'llanmasdan `retry` qaytadi;
  boshqa yetkazishlar davom etadi. Bitta to'plamga 15 s: ulgurmagan amallar tegilmasdan `retry` qaytadi. Kutilmagan
  xato (qulf kutish emas) bir amalda 10 marta takrorlansa: `rejected: too_old` va muammo yozuvi.
- `seq`: qurilma bo'yicha qat'iy o'suvchi; server `(delivery_uuid, seq)` tartibida qo'llaydi. Tashlab ketilgan qadam
  to'ldiriladi (`accepted` holatida `delivered` kelsa `picked_up` `source = app` bilan yoziladi), rad etilmaydi.
- Amal avval `courier_ops` qatorini egallaydi (unikal `(store_id, op_id)`); bir vaqtdagi takror indeksda kutadi va
  saqlangan natijani oladi. Har amal o'z tranzaksiyasida.
- Keyin o'tishi mumkin bo'lgan rad (`not_ready`, `cash_limit`, `wait_required` + `data.wait_s`, onlayn `code_invalid` +
  `data.attempts_left`) `op_id` ni sarflaydi: kuryer qayta bosganda ilova **yangi** `op_id` yaratadi.
- Tarmoq xatosi, 5xx, 429: o'sha tana qayta yuboriladi (2, 4, 8 … 60 s).

| `type` | `payload` | `rejected` sabablari |
|---|---|---|
| `picked_up` | `{}` | `not_assigned`, `order_canceled`, `not_ready`, `invalid_state`, `too_old`, `cash_limit` + `data.due` (faqat `offline: false`; K1-S0 da shartnomaga kiradi, K2 da ishlaydi) |
| `arrived` | `{lat?, lng?, acc?, far?}` | `not_assigned`, `order_canceled`, `invalid_state`, `too_old` |
| `delivered` | `{code?, cash_collected, lat?, lng?, acc?}` | yuqoridagilar + `confirmation_required`, `code_invalid`, `code_locked` (uchalasi faqat `offline: false`; qulf 5 xatodan keyin; hisob `sync` va Mini App `/complete` uchun umumiy), `cash_required` |
| `failed` | `{reason, note?, call_attempts?, lat?, lng?}` | yuqoridagilar + `wait_required` |
| `returned` | `{}` | `not_assigned`, `invalid_state` (na `canceled`+`return_pending`, na `failed`), `wait_required`, `too_old` |

### 7.3. Xodim, kassa, mijoz

`/dispatch/deliveries/{uuid}/*` ning har yozuvi `Natija {uuid, state, version}` qaytaradi va ixtiyoriy `version?` oladi
(sahifa ko'rsatgan versiya): u eskirgan bo'lsa 409 `version_conflict` (`data.version`, `data.state`: hozirgilari) va hech
narsa bajarilmaydi (yuborilmasa tekshirilmaydi). Masalan, kuryer hozirgina olib ketgan buyurtmani "qayta biriktirish" yo'lda
topshirishga aylanib qolmaydi. Smena yopish, muammo qarori va sozlamalarda `version` yo'q.

| Metod, yo'l | Ruxsat | So'rov → javob | Xato |
|---|---|---|---|
| `GET /dispatch/couriers/live` | `orders.assign_courier` | → `[{courier {id, name}, on_shift, online, needs_reassign, active_deliveries, last_seen_s?, position? {lat, lng, age_s}}]`; `cash_balance` faqat `courier_cash.manage` bilan | — |
| `POST /dispatch/couriers/{id}/shift/end` | o'sha | → `{shift}` (audit) | 409 `active_deliveries` |
| `GET /dispatch/deliveries?state&branch_id&held&order_uuid&cursor` (`order_uuid`: bitta buyurtmaniki, yakunlangani ham) | o'sha | → `Delivery[]` + `courier {id, name}`, `last_contact_s?` | — |
| `POST /dispatch/deliveries/{uuid}/reassign` | o'sha | `{courier_id, version?}` → `Natija` | 422 `courier_unavailable`; 409 `final_state`, `version_conflict` |
| `POST /dispatch/deliveries/{uuid}/pickup` | o'sha; `override_limit`: `courier_cash.manage` + audit | `{override_limit?, version?}` → `Natija` (mavjud `POST /orders/{uuid}/status` ham `override_limit` oladi) | 409 `cash_limit` (`data.due`, `data.assign_first?`), `not_ready`, `version_conflict` |
| `POST /dispatch/deliveries/{uuid}/release` | o'sha | `{version?}` → `Natija` | 409 `already_picked_up`, `version_conflict` |
| `POST /dispatch/deliveries/{uuid}/resolve-failure` | `retry`: o'sha; `cancel`: `orders.cancel` | `{decision, cancel_reason?, version?}` → `Natija` | 409 `not_failed`, `already_returned` (`retry`, ovqat qaytgan), `version_conflict` |
| `POST /dispatch/deliveries/{uuid}/override-confirm` | `orders.assign_courier` | `{reason, version?}` → `Natija` (7-o'tish, `override`, audit) | 409 `final_state`, `invalid_state`, `version_conflict` |
| `POST /dispatch/deliveries/{uuid}/returned` | o'sha; `lost`: `courier_cash.manage` | `{result "received"\|"lost", note?, version?}` → `Natija` (5.4; kuryer `returned` dan keyin ham, `cash_held_by` bo'sh bo'lmasa) | 409 `invalid_state`, `version_conflict` |
| `GET /dispatch/issues`, `POST /dispatch/issues/{uuid}/resolve` | `orders.cancel` | `{decision "mark_delivered"\|"dismiss"\|"cash_kept"\|"cash_returned", note}` (5.2) | 422 `decision_not_allowed`; 409 |
| `GET /dispatch/cash` | `courier_cash.manage` | → `[{courier, balance, held, limit, max_receivable, max_payout, last_received_at?}]` | — |
| `PUT /dispatch/cash/{courier_id}/limit` | `staff.manage` | `{cash_limit \| null}` → `{limit}` (audit) | 422 |
| `POST /dispatch/cash/{courier_id}/payout` | `courier_cash.manage` | `{amount, note?}` → `{balance}` | 422 `exceeds_credit` |
| `POST /dispatch/cash/{courier_id}/receive` | o'sha | `{counted_amount, note?}` → `{handover_uuid, balance}` | 422 `exceeds_due` (`data.max`), `nothing_to_hand_over` (`B + H + A ≤ 0`) |
| `POST /dispatch/cash/{courier_id}/non-cash` | o'sha | `{order_uuid, note}` → `{balance}` | 422 `not_collected`; 409 `already_reversed` |
| `POST /dispatch/cash/{courier_id}/shortage` | o'sha | `{amount, reason}` → `{balance}` (audit) | 422 `exceeds_balance` (summa > `max(B, 0)`) |
| `POST /dispatch/cash/{courier_id}/charge` | o'sha | `{amount, reason, order_uuid?}` → `{balance}` (audit) | 404 `not_found`; 409 `already_charged` |
| `GET/PUT /dispatch/settings` | `staff.manage` | `courier_settings` (audit) | 422 |
| `GET /pos/courier-cash` | `pos.cash_in_out` | → `[{courier, balance, held, limit, max_receivable, max_payout, due_orders [{order_code, due}]}]`: balansi yoki to'lanadigan buyurtmasi bor kuryerlar | — |
| `POST /pos/courier-cash/{courier_id}/payout` | o'sha | `{amount, shift_uuid, note?, approval_token?}` → `{handover_uuid, cash_movement_uuid, balance}` | 422 `exceeds_credit`, `shift_closed`; 409 `busy`, `not_enough_cash` (`data.expected_cash`) |
| `POST /pos/courier-cash/{courier_id}/receive` | o'sha | `{counted_amount, shift_uuid, note?, approval_token?}` → `{handover_uuid, cash_movement_uuid, balance}` | 422 `exceeds_due`, `shift_closed`; 409 `busy` |
| `GET /pos/shifts/{uuid}/courier-cash` | smena hisobotini ko'ruvchi | → `{received, paid_out, prepaid_undelivered, outstanding [{courier, balance}]}` | — |
| `GET /orders/{uuid}/tracking` (K3) | mijozning o'z buyurtmasi | → `{state, courier {first_name}, position {lat, lng, age_s}?, pickup {lat, lng}?, eta_minutes?, next_poll_s}`; ETag | 404 |
| `POST /orders/{uuid}/complete` (mavjud) | o'zgarmaydi | ixtiyoriy `{code}` | 422 `confirmation_required`, `code_invalid` (`data.attempts_left`), `code_locked` (faqat `code` rejimida, buyurtmaning o'z kuryeriga) |
| `GET /orders` (mavjud, mijoz) | — | `on_the_way` va `code` rejimida `delivery_code` | — |
| `GET /orders` (mavjud, kuryer) | — | faqat Mini App o'qiydigan maydonlar (K0; bugun butun `User` va `Order` modeli qaytadi) | — |

**K1 da K2 maydonlari** (shaklda qoladi, K1-S2 shunday quradi): `returned` da `result: lost` doim 422
`decision_not_allowed` (faqat `received` ishlaydi); `pickup` da `override_limit` e'tiborga olinmaydi (limit yo'q);
`live` da `cash_balance` yo'q; `me.cash` `null`; `shift/end` ning `cash_in_hand` radi qaytmaydi. Pul maydonlari
fiksturalardagidek `null` yoki 0. K2 ularni yoqadi (`courier_cash.manage`).

Kuzatuv: `position` faqat shu yetkazish kuryerning `picked_up`/`at_customer` yetkazishlari ichida eng kichik
`sequence` bo'lsa qaytadi; aks holda `position: null`, `state: "delivering_other"`, faqat `eta_minutes` (kuryer boshqa
mijoz eshigida turgani ko'rinmasin). Olib ketishdan oldin, yakundan keyin va 120 s dan eski nuqtada `null`.
`next_poll_s` standart 15, bosim ostida 60 gacha. Javob Redis'dan, egalik 60 s keshlanadi.
Kod: `HMAC(COURIER_CODE_KEY, order uuid) mod 10^4`, saqlanmaydi, kuryer ilovasiga yuborilmaydi.

### 7.4. Hodisalar, push, signal

| Kanal | Hodisa | Tarkib (faqat id va holat) |
|---|---|---|
| `private-courier.{userId}` | `order.status_changed`, `order.assigned` (mavjud) | o'zgarmaydi |
| `private-courier.{userId}` | `delivery.offered` | `{delivery_uuid, order_uuid, expires_at}` |
| `private-courier.{userId}`, filial kanallari | `delivery.updated`, `delivery.released` | `{delivery_uuid, state, version}` |
| o'sha | `courier.shift_changed` | `{courier_id, state}` |
| `private-courier.{userId}`, `store.{id}`, `pos-branch.{id}` | `courier.cash_changed` (qabul, qaytarish, limit, `received`, `lost`) | `{courier_id}` |

Ilova har hodisada ro'yxatni qayta o'qiydi. `courier.*` kanalida yurak urishi yo'q: ilova jimlikni xato demaydi,
so'rovga tayanadi (jonli 60 s, jonli emas 15 s, har ~110 s shartsiz).

Push (FCM `notification` + `data`; `PushContent` ga `channelId`, `ttl`):

| `data.event` (`type = courier_tasks`) | Qo'shimcha | Kanal, TTL |
|---|---|---|
| `offer` | `delivery_uuid`, `order_uuid`, `expires_at` | `courier_offers_v1`, TTL = taklif muddati; taklif hali ochiq bo'lsa **muddat yarmida ikkinchi push** |
| `assigned` | `delivery_uuid`, `order_uuid` | `courier_offers_v1`, 10 daqiqa |
| `released`, `canceled`, `reassigned`, `return_food` | `delivery_uuid` | `orders`, 10 daqiqa |
| `cash_received`, `cash_paid_out` | summa | `orders`, 1 soat |
| `shift_ended`, `location_lost`, `session_revoked` | — | `orders`, 5 daqiqa |

Signal eshitilishi: `courier_offers_v1` kanali birinchi ishga tushishda yaratiladi: ilova ichidagi 25–30 soniyalik
qo'ng'iroq, budilnik ovoz yo'li, tebranish, qulf ekranida ko'rinadi (yangi ovoz = yangi kanal id). Ilova oldinda
bo'lsa: to'liq ekranli oyna, ovoz taklif ochilguncha yoki tugaguncha aylanadi. Fonda, push kelmasa: Kotlin servisi
`rev` o'zgarganda o'sha kanalda umumiy bildirishnoma chiqaradi. Bu yetmasa (D1 **[TEL]**): `FLAG_INSISTENT` bilan
mahalliy bildirishnoma K4 tuzatish davrida.
Matnda faqat buyurtma raqami va filial nomi (test). Ochiq smenadagi kuryer `courier_tasks` ni o'chira olmaydi **[F]**.
Xodimga xabarlar: 4-bo'lim.

### 7.5. Joylashuv qoidalari va yuk byudjeti

Aniq sonlar va qoidalar: oxirgi bo'lim, «K3-S0 da aniqlangan» (farq bo'lsa o'sha ustun).

| Rejim | Namuna | Yuborish |
|---|---|---|
| faol (`accepted` … `at_customer`) | 10 s, 25 m, aniqlik ≤ 100 m | har 30 s yoki 6 nuqta |
| bo'sh (smenada, buyurtmasiz) | `track_idle` yoqiq: 60 s, 150 m, har 120 s. O'chiq (Q4): nuqtasiz, har 5 daqiqada bo'sh to'plam | — |
| to'xtab turgan (> 3 daqiqa) yoki batareya < 10% va faol emas | har 5 daqiqada bitta | o'sha bilan |

To'plam ≤ 50 nuqta; telefon buferi 2 000 nuqta, to'lsa eng eski yarmi siyraklashadi. Server: aniqlik ≤ 100 m, tezlik
≤ 150 km/soat, vaqt ±5 daqiqa; faqat eng yangi nuqta saqlanadi. 429/503 da ilova buferda saqlaydi. Joylashuv yo'lida
PostgreSQL ochilmaydi.

**Byudjet**: GPS 2 vCPU ning ko'pi bilan 20% i (0,4 yadro). 15 ms da bu 27 so'rov/s ≈ 800 faol kuryer. nginx:
token bo'yicha 6/daqiqa, manzil bo'yicha, umumiy **25 so'rov/s, burst 50**; ortig'i PHP'gacha yetmay 429. Bosim
bayrog'i (`geo:pressure`) yoqilsa javobdagi `upload_s` ikki baravar oshadi (30 → 60 → 120 → 300) va kuzatuv
`next_poll_s` 60 ga chiqadi. Pilot (5 kuryer) ≈ 0,17 so'rov/s. Kuzatuv: 100 ta kuzatuvchi 15 s da ≈ 7 so'rov/s,
`market` hovuzida, mijoz bo'yicha chegara 6/daqiqa ga ruxsat berishi S0 da tekshiriladi.

## 8. 7A to'lqinlari

Har to'lqin = bitta PR, `courier_app` o'chiq turadi. Har to'lqin **shartnoma qadami S0** (yolg'iz agent) bilan
boshlanadi, undan keyingina parallel ish. Umumiy fayllar (`pubspec.yaml`/`pubspec.lock`, `ci.yml`, `routes/api.php`,
`TenantRls.php`, `RevisionMap.php`, `docker/nginx.conf`, OpenAPI, `docs/API.md`) faqat S0 va integratorda. Buyurtma va
pul kodini bir vaqtda bitta agent o'zgartiradi. PR tartibi: K0 → K1 → K2 → K3 → K4 (K3-S5 server ishi K2 bilan bir
vaqtda yozilishi mumkin, PR K2 dan keyin).

```
K0 Poydevor        S: buyurtma kancalari  ‖  A: ilova karkasi, paketlar, sinov APK (N)   →  [TEL] dala sinovi
K1 Smena+buyurtma  S0 shartnoma → S1 ‖ S2 ‖ A1 ‖ A2 ‖ A3 ‖ A4 ‖ W → I
K2 Naqd+daromad    S0 shartnoma → S3 ‖ S4 ‖ A5 ‖ P ‖ W → I
K3 Joylashuv       S0 shartnoma → S5 ‖ A6 ‖ W → L → I
K4 Sinov+tarqatish e2e, telefon ro'yxati, reliz → shundan keyin pilot
```

### K0 — Poydevor

Bog'liqlik: audit to'lqini (`CreateOrderAction`, POS fayllari) merge bo'lgan.

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| K0-S | `DeliveryTracker` shartnomasi va `transition` ichida chaqiruv (bayroq o'chiq: yo'q-amal); `courier_release` (oldingi holatga, jim, oshxona qatorlariga tegmaydi, `courier_id` tozalanadi); yo'lda qayta biriktirish; `CancelReason` 3 ta + `no_restock` va isrof yozuvi; `Features::COURIER_APP`, `feature` middleware; `idempotency.required` middleware; `DeviceApp::COURIER`, `ClientErrorApp::COURIER`; kuryerga `GET /orders` da eng kam maydon | `app/Services/Order/OrderStatusService.php`, `app/Policies/OrderPolicy.php`, `app/Enums/{CancelReason,DeviceApp}.php`, `app/Services/Order/OrderQueryService.php`, `app/Domain/Courier/Contracts/`, `app/Features/`, `app/Http/Middleware/`, `tests/Feature/Courier/Hooks*` | bo'shatish oldingi holatga qaytaradi, oshxona qatori o'zgarmaydi, `courier_id` null; yo'lda qayta biriktirishda bitta joriy yozuv; `delivery_failed_*` omborni tiklamaydi, komissiya yozmaydi; kuryer javobida `commission_amount`, mijoz balansi, Telegram id yo'q **va** `packages/ts/staff` o'qiydigan har maydon bor (ro'yxat testda); kalitsiz so'rov 400; mavjud `CourierAssignmentTest`, `OrderLifecycle*`, `KitchenCourierAssignedTest`, Mini App e2e yashil |
| K0-A | `flutter create --platforms android`, ish maydoni, imzo, `AppConfig`, `main`, servislar, mavzu, xato yig'gich nusxasi; **7A ning hamma paketi va `pubspec.lock`**; xususiyat ro'yxatga olish nuqtalari (`features/<x>/l10n.dart`, `routes.dart`, A2 egalik qiladigan reyestr); `courier_data` karkasi; `rizqim_api` ga telefon bilan kirish; **sinov ekrani (N)** va Kotlin servisi; CI: kuryer uchun **alohida** filtr va ish (Windows POS yig'ilishini ishga tushirmaydi), reliz APK hajmi, `check-app-versions.sh` | `courier/**`, `pubspec.yaml`, `pubspec.lock`, `packages/dart/rizqim_api/lib/src/auth/auth_remote.dart` (+test), `ci.yml` | `AuthRemote` telefon oqimi; Kotlin siyraklash va bufer qoidalari JVM testi; reliz APK > 25 MB bo'lsa qizil; **POS ilovalarining `android-build` ishi yashil** (qulf fayli kassalarni buzmagan) |
| K0-T | Dala sinovi (3.1), natija shu hujjatga. Sinovchi uchun qo'llanma: `docs/COURIER_FIELD_TEST.md`; APK: CI'ning `rizqim-kuryer-field-test-apk` artefakti | — | **[TEL]** |

Qaytarish: PR revert. Kancalar bayroq o'chiqligida hech narsa yozmaydi.

### K1 — Smena va buyurtma

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| K1-S0 | **Shartnoma**: K1 migratsiyalari, modellar, enumlar, `config/courier.php`, `routes/api_courier.php` va `api_dispatch.php` (7.2–7.4 ning K1 yo'llari, FormRequest, resurs, 501), interfeyslar `DeliveryDispatcher`, `DeliveryConfirmation`, `CourierNotifier`, hodisa sinflari, `courier.access`; fiksturalar; `openapi.json`, `schema.d.ts`, Dart mijoz; yopiq dunyo tekshiruvlari (6); nginx hovuz xaritasi (`courier`, `dispatch` → `default`) | `database/migrations`, `app/Domain/Courier/{Models,Enums,Contracts,Http}`, `routes/`, `app/Support/Tenancy/TenantRls.php`, `app/Domain/Realtime/RevisionMap.php`, `backend/docker/nginx.conf`, `packages/api-spec/**`, `packages/ts/api-client`, `tests/Feature/{Tenancy,FpmPoolRoutingTest}*`, `ci.yml` | 6-bo'limdagi hamma tekshiruv yashil; har yo'l 501 va fikstura shakliga mos; boshqa do'kon qatori ko'rinmaydi |
| K1-S1 | Kuryer tomoni: `me`, smena (qurilma ko'chirish, `needs_reassign`, 16 soat), ro'yxat va tafsilot, `accept`, `decline`, `sync` qo'llovchi, kod, `DeliveryTracker` amalga oshirilishi, ruxsat kaliti. **K0 tekshiruvidan (5.2 Qoidalar)**: holatni o'zgartirmaydigan o'tishlar `OrderStatusService::locked()` ichida; `guard()` avtomatik tanlangan kuryerni (`courierAutoPicked`) smenasiz yoki rad etgan bo'lsa rad etadi; `failed` yetkazishli buyurtma bekor qilinsa `withholdRestock()`; bo'shatishda ochiq Telegram "olaman" tugmalari bekor qilinadi; yo'lda qayta biriktirishda mijozga "Kuryeringiz almashdi: ism, telefon", eski kuryerga `reassigned`; bo'shatish `result->quiet = false` qaytarsa (oshxona tugatgan) xodimlarga "tayyor" xabari | `app/Domain/Courier/{Shifts,Deliveries,Sync,Confirmation}`, testlari | ikki parallel `start` = bitta smena; ikkinchi qurilma 409, `takeover` ko'chiradi; `accept` ikki marta = bitta hodisa; bir xil to'plam ikki marta = bir xil natija; qulf kutishda `retry`, keyingi amallar qo'llanmaydi; `accepted` da `delivered` qadamni to'ldiradi; **har jonli holatda bekor qilish → `canceled`, smena tugaydi**; bekor qilingan oldindan to'langan buyurtmaga oflayn `delivered` → muammo, ikkinchi qaytarim yo'q, holat o'zgarmaydi; `failed → delivered`; `failed` + `returned` smenani bo'shatadi; soati noto'g'ri telefondan oflayn `arrived`+`failed` juftligi `wait_required` bermaydi; Mini App `on_the_way` `offered` qatorni yashirin qabul qiladi; 5 xato kod (ikkala yo'ldan) = `code_locked`; javob kalitlari surati |
| K1-S2 | Xodim tomoni: `/dispatch/*` (K1 qismi), `DeliveryDispatcher` (nomzodlar `assignableStaff`; tartib: onlayn → kam yuk → bugungi qoida; `max_active`; ko'rikdan keyin tartib quyida, "S2 ko'rigi"), `ExpireDeliveryOffers` (+ yarim muddatdagi ikkinchi push), smena yopish ishi, `CheckUnacceptedAssignmentsJob` tuzatish, xodimga xabarlar va Telegram tugmalari, push `channelId`/`ttl`, `/complete` da `code`, mijozga `delivery_code`, tozalash ishlari (`delivery_events`, `delivery_declines`, `courier_ops`, koordinatalar), xodimni olib tashlash 409 lari; **`DeviceApp::COURIER` relizlari**: `AdminPosReleaseController` endi `courier` ni qabul qiladi, shuning uchun `PosAppOutdatedNotice::due()` kuryerning shaxsiy qurilmalarini (do'kon id'si bor) terminal deb hisoblab ogohlantirish yubormasligi kerak (kuryer ilovasi o'z yangilanish darvozasiga ega); **kuryerga ketgan Telegram xabarlari yakuniy holatda tahrirlanadi** (ism, telefon, manzil olib tashlanadi): xabar id'si `telegram_order_messages` da, matn tayyor (`TelegramNotificationService::finishedCourierMessage`) | `app/Domain/Courier/{Dispatch,Staff,Notify,Prune}`, `app/Jobs/CheckUnacceptedAssignmentsJob.php`, `app/Services/Push/*`, `app/Services/Telegram*` (kuryer tugmalari), `OrderController::complete`, `OwnerEmployeeController::destroy`, `routes/channels.php` | rad etilgan buyurtma navbatdagiga o'tadi, rad etganga qaytmaydi; 3 rad = `released` + xodimga xabar; menejer nomzod bo'ladi va `/courier/me` oladi; GPS o'chiq do'konda `stale` ishlamaydi; yo'ldagi smena yopilmaydi; bloklangan kuryer yetkazishi bilan `needs_reassign`; yo'ldagi qayta biriktirish `handover_pending`; Telegram "Bekor qilish" tugmasi `canceled` + `return_pending`; push matnida mijoz ma'lumoti yo'q |
| K1-A1 | Ma'lumot qatlami: modellar, repozitoriylar, `CourierStore`, `CourierActionQueue` (kuryer id'siga bog'liq jurnal), yuboruvchi (`retry`, yangi `op_id` qoidasi), yangilash rejasi, jonli kanal, `FakeCourierServer` (fiksturalardan) | `courier/packages/courier_data/lib/src/**` (pul va daromad papkalaridan tashqari) | qayta ochish, uzilgan satr, quvvat uzilishi; `refresh_reused` + 3 kutayotgan amal → qayta kirish → serverda aynan 3; boshqa kuryer kirsa jurnal saqlanadi; eski jurnal formati o'qiladi |
| K1-A2 | Kirish, hisob tanlash, sozlamalar, qobiq, yangilanish darvozasi, tarjima reyestri, chiqish qoidalari | `courier/lib/src/{features/login,features/settings,shell,l10n}` | 429, kuryer emas; majburiy chiqish mijoz ma'lumotini o'chiradi, jurnalni emas; qo'lda yetkazish bilan chiqish rad; uch tilda bo'sh kalit yo'q |
| K1-A3 | Smena (joylashuvsiz; pul ogohlantirishi uchun kanca), ro'yxat, tafsilot, taklif oynasi (sanoq, aylanuvchi ovoz), qabul, rad, olib ketdim, yetib keldim, topshirdim (kod), yetkaza olmadim, "do'konga qaytaryapman", "ovqatni qaytaring" holati, `orders.cancel` egasi uchun hal qilish tugmalari | `courier/lib/src/features/{shift,orders,order_detail,confirm,failed,alerts}` | har amal onlayn va oflayn; `canceled` + `return_pending` ekrani; `handover_pending`; 360×640 va 412×860 suratlar, bittasi rus tilida |
| K1-A4 | Android: ruxsatlar va tushuntirish ekranlari, havola ochuvchi (`tel:`, `yandexnavi`, `yandexmaps`, `dgis`, `google.navigation`, `geo`, https), push (kanal `courier_offers_v1`, qo'ng'iroq fayli, bosish, token aylanishi), takliflar kanali yoqiqligini tekshirish | `courier/android/**` (servisdan tashqari), `courier/lib/src/{platform,features/onboarding}` | soxta platforma bilan har ruxsat holati; kanal o'chiq bo'lsa `offer` rejimida smena boshlanmaydi; **[TEL]** push, ovoz, havolalar |
| K1-W | Mini App: `StaffOrderDetail` da hal qilish, bo'shatish, qayta biriktirish, "ovqat qaytdi"; kuryer ekranida kod maydoni; mijoz buyurtmasida kod. Panel: "Kuryerlar" (smenadagilar, yetkazishlar, muammolar, sozlamalar), bekor qilishda ogohlantirish | `customer/miniapp/src/pages/{StaffOrderDetail,ManagerDashboard,CourierDashboard,Orders}*`, `packages/ts/staff`, `partner/web/src/**` (yangi sahifa) | Mini App'dan `resolve-failure` ishlaydi; `code` rejimida kodsiz 422 ko'rsatiladi; `none` rejimida mavjud testlar o'zgarishsiz |
| K1-I | `docs/API.md`, `docs/COURIER.md`, `scripts/courier-e2e.sh`, `e2e/courier`, CI ishi `courier-stack-e2e`; 501 qolmaganini tekshirish | generatsiya, `e2e/courier/**`, `ci.yml` | e2e: biriktirish → ko'rish (jonli va so'rov) → qabul → olib ketish → kod bilan topshirish; oflayn takror; oflayn paytda qayta biriktirish; yo'lda bekor qilish → qaytarish; bekor → 401 → jurnal saqlanadi; B kuryer A buyurtmasini ko'rmaydi; Mini App o'sha kuryerga ishlaydi |

**Bajarildi (K1, 27.12.2026; bayroq o'chiq).** Kuryer to'lqini mijoz ilovasi shoxiga qo'shildi va K1-I yopildi: 501 qaytaradigan
yo'l qolmagan (`ContractRoutesTest`), `e2e/courier` yettita senariy (jadvaldagi hammasi), CI ishi `courier-stack-e2e`,
`docs/COURIER.md`, API.md bo'limi, OPERATIONS.md 49. Qo'shilishda rejadan farq qilgan narsalar:
- Yo'qolgan yangilash javobi: kuryer telefoni eski tokenni 30 soniya emas, 3 kun takrorlay oladi (mijoz ilovasidagi qoida, AUTH.md).
- Kod faqat uni ko'ra oladigan mijozdan so'raladi (Z4); do'konda to'langan naqd buyurtmada eshikda pul so'ralmaydi.
- Hisob o'chirilganda yetkazish qatorlaridagi joylashuv, xodim izohi va Telegram xabar raqami ham ketadi.
Qolgan: telefon sinovlari (**[TEL]**), bayroqni faqat sinov do'konida yoqish.

Qaytarish: bayroqni o'chirish. Migratsiyalar faqat qo'shadi; PR revert ham xavfsiz.
**Jonli yetkazishlar bilan o'chirish** (K0 tekshiruvi): bayroq o'chgan zahoti `transition` kuzatuvchini chaqirmaydi,
ya'ni bekor qilish va topshirish `deliveries` qatoriga yetib bormaydi. Ochiq smenalarni o'chirishning o'zi tugatadi
(yo'lda ovqati bori `needs_reassign` bo'lib qoladi); buyurtmalar kuryerida qoladi va eski usulda tugaydi. K1 vazifasi:
(a) boshqaruv markazida bayroqni o'chirishdan oldin do'konning jonli yetkazishlari va ochiq smenalari soni
ko'rsatiladi (`courier_app {live_deliveries, open_shifts}`); (b) `courier:reconcile {store}` buyrug'i bayroq o'chiq
do'konning yakunlanmagan `deliveries` qatorlarini buyurtma holatiga moslaydi (`delivered`/`canceled`/`released` yoki
buyurtma hozir kimda bo'lsa o'shanda) va qolgan smenalarni, `needs_reassign` larini ham, tugatadi; buyurtmaga tegmaydi;
standart holatda faqat ko'rsatadi, `--apply` yozadi; bayroq yoqiq bo'lsa rad etadi; (c) tartib
`docs/COURIER.md` da: avval yangi biriktirishni to'xtatish, yo'ldagilarni tugatish, keyin o'chirish va buyruq.

**Boshqa ilovalar bilan umumiy qadamlar (PHASE8 7-bo'lim, PHASE9):**
- **P qadami:** K0 dan keyin bitta agent yangi ish maydoni a'zolarini (hamkor, mijoz), mijoz ilovasi paketlarini,
  hamkor ilovasi karkasini va ikkala CI ishini qo'shadi.
- **U qadami:** K1 merge bo'lgach kuryer integratori kirish, sessiya, push, yangilanish, xato yig'gich, tarjima reyestri
  va havola ochuvchini `packages/dart/rizqim_mobile` ga sof ko'chiradi (kuryer va hamkor ilovalari uchun).
- **K1-A2 va K1-A4 ga talab:** shu sinflar ichida `courier` nomli doimiy saqlanmaydi; `account`, `deviceType`, kanallar
  ro'yxati va `ClientErrorApp` parametr sifatida olinadi.
- `OrderStatusService` ni K4 gacha faqat kuryer to'lqinlari tahrirlaydi.

**K1-S0 dan keyingi agentlarga (shartnoma qanday ishlatiladi):**
- Radlarning shakli `openapi.json` da yo'q (hammasi umumiy `ErrorResponse`): **manba fiksturalar**
  (`packages/api-spec/fixtures/courier/`, README o'sha yerda). Fayllarni faqat S0 qatori o'zgartiradi.
- Har javob `Tests\Support\CourierContract::assertMatches('<fikstura>', $response->json())` bilan tekshiriladi.
- Yo'l qurilganda u `ContractRoutesTest::NOT_BUILT` dan olib tashlanadi; K1-I ro'yxat bo'shligini tekshiradi.
- Interfeys (`DeliveryTracker`, `DeliveryDispatcher`, `DeliveryConfirmation`, `CourierNotifier`)
  `CourierServiceProvider` da bog'lanadi (har biri bitta satr) va `ContractEventsTest` dagi o'z satri o'chiriladi.
- `tests/Feature/Tenancy/routes.php`: qurilgan yo'l uchun `TenancyWorld` da ikkala do'konga bayroq yoqiladi, yozuvga
  haqiqiy `ok` beriladi. S1 ikkalasini kuryer yo'llari uchun qildi; `/dispatch` yozuvlari qurilguncha bayroqsiz
  chaqiriladi: **S2** qurilgan yo'ldan `flag_off` ni va uni `$dispatchUncovered` dan oladi (K1-I: ro'yxat bo'sh).
- `GET /courier/me` `ConditionalGet::depends($request, 'store', $storeId)` chaqiradi: `courier_settings` do'kon
  `rev` ini siljitadi.
- **S1**: `courier_shifts_open_unique` buzilishi (23505) 500 emas, rad bo'lsin: kuryerning ochiq smenasi boshqa do'konda
  (RLS ko'rsatmaydigan qator) bo'lishi mumkin. **S2**: xodimni do'kondan chiqarish uning ochiq smenasini tugatadi
  (`signed_out`), aks holda u boshqa do'konda smena ocha olmaydi.
- **S1**: bir yetkazishning bir xil sababli kech amallari bitta ochiq muammo (`courier_sync_issues_open_unique`): yozuvchi
  ochiq qatorni yangilaydi (oxirgi amalning `type`, `op_id` si). `cash_held_by` summa 0 bo'lsa ham yoziladi.
- **S1**: server to'ldirgan jurnal qatorlari `op_id` siz yoziladi. Tarix kunlari `CourierDeliveriesRequest::days()` dan.
- **S1, S2**: `courier_id`, `assigned_by`, `cash_held_by`, `actor_id`, `resolved_by`, `user_id`, `device_id` ni trigger
  tekshirmaydi (boshqa do'kon xodimi ham o'tadi): buni kod tekshiradi (`assignableStaff`; qurilma token bo'yicha).
- **S2**: kuryer kartasining Telegram'dagi yakuniy tahriri xato bersa qayta uriniladi: 30 kundan keyin xabar id'si o'chadi
  va mijoz ma'lumoti chatda qolib ketadi.
- **S2 ko'rigi (egasi qarorlari, yakuniy)**:
  - Kech biriktirish (`CheckUnacceptedAssignmentsJob`) jadvalda bitta (`bootstrap/app.php`), barcha do'konlar uchun:
    15 daqiqadan 24 soatgacha bo'lgan biriktirishlar, `courier.late_chunk` tadan (`order_assignments_current_index`).
    Bayroq o'chiq: eski matn va eski oluvchilar (filial menejerlari). Yoqiq: `orders.assign_courier` egalari, hech kim
    bo'lmasa do'kon egasi; javob kutayotgan taklif o'tkazib yuboriladi.
  - Chiqish, blok, qurilmani bekor qilish, hamma joydan chiqish, xodimni olib tashlash, refresh oilasining tugashi: bayroq o'chiq do'konda smena
    jimgina tugaydi, buyurtmalar kuryerda qoladi (bugungidek); yoqiq bo'lsa xodimning ishida olinmaganlari, xodimsiz
    tugaganida faqat takliflar qaytariladi (5.1).
  - Mijozga (bayroq yoqiq): kuryer nomi u qabul qilganda yoki taklifsiz biriktirilganda aytiladi ("Kuryer biriktirildi"),
    yangisi bir marta ("Kuryeringiz almashdi"); taklif haqida hech narsa. Kim oxirgi aytilgani `delivery_events` dan
    (`App\Domain\Courier\Notify\CustomerCourier`). Bayroq o'chiq: bugungi xabarlar.
  - Avtomatik tanlash: smenada → buyurtma filialidagi yoki filialsiz kuryer → kam yuk → o'z filiali → id. Boshqa
    filial kuryeri faqat bu yerda hech kim ololmasa; boshqa filial menejeri hech qachon (bu buyurtmaga ruxsati yo'q).
  - Kuryer kartasini tahrirlash: 400 va 403 (bot bloklangan) yakuniy; 401, 404, 429, 5xx va aloqa xatosi qayta uriniladi.
  - Bayroqni o'chirishdagi hisob (`live_deliveries`): tugamagan yetkazishlar va bekor qilingan, lekin ovqati hali
    kuryerda bo'lganlari. O'chirilganda yo'lda ovqati bor smena faqat belgilanadi (`needs_reassign`); bayroq o'chiqda u
    o'zi tugamaydi: kuryer chiqsa yoki `courier:reconcile --apply` tugatadi.
  - Bloklangan kuryerni boshqa do'kon taklifi tugamagan yetkazishi bilan olib keta olmaydi (`Delivery::unfinishedWith`, xodimni
    o'chirishdagi 409 `courier_has_deliveries` bilan bitta qoida); do'kon butunlay yopilgan bo'lsa to'smaydi.
  - Kod urinishlarini faqat xodimning biriktirishi yangilaydi; tizim o'zi keyingi kuryerga o'tkazganda hisob davom etadi.
  - `/dispatch/issues` dagi `decisions` hal qilish qabul qiladiganlarning o'zi (bekor qilingan buyurtmada `mark_delivered` yo'q).
  - `/complete` dagi `code` ruxsatdan keyin va faqat bayroq yoqiq do'konda tekshiriladi, aks holda e'tiborsiz.
    `delivery_code` `on_the_way` va eski `delivery` holatida ko'rinadi.
- Ma'lumotsiz javob `(object) []` bilan quriladi (`{}`; `[]` emas; rad javobida buni `courier.envelope` ham kafolatlaydi). Bo'lmasligi mumkin maydon doim bor va `null`.
- Controller amaliga servis in'ektsiya qilinmaydi (`app()` bilan olinadi): Scramble qoidasi.
- Jonli hodisalarni (`DeliveryOffered`, `DeliveryUpdated`, `DeliveryReleased`, `CourierShiftChanged`) holatni
  o'zgartirgan kod o'zi yuboradi, tranzaksiyadan keyin.
- `deliveries.assigned_at` har biriktirishda yoziladi, bo'shatishda tozalanadi. `courier_ops.result_data` ga faqat
  natijaning `data` si (`wait_s`, `attempts_left`, `due`) yoziladi.
- 426 `app_outdated` faqat `me` va `shift/start` da (`PosReleaseRouteInventoryTest` va `ContractRoutesTest` qo'riqlaydi).
  Ikkalasining `data` si kirgan kuryerni ham aytadi, `courier: {id, store_id}`: eskirgan ilova navbati kimniki ekanini
  shundan biladi va egasi o'sha bo'lsa yuboradi.
- Boshqa do'kon qatori bu jadvallarda `courier_row_store_match()` triggeri bilan rad etiladi (23514), siyosatdan oldin.
- Kod bilan tasdiqlash uchun `COURIER_CODE_KEY` kerak (`backend/.env.example`).
- Ish daraxti: PHPStan uchun `vendor/larastan` va `vendor/phpstan` havola emas, nusxa bo'lsin; TS ilovalari uchun
  `node_modules/@rizqim` haqiqiy katalog bo'lsin (aks holda asosiy daraxtning mijozi o'qiladi).

### K2 — Naqd pul va daromad

**[PHASE7_K2_PLAN.md](PHASE7_K2_PLAN.md) shu bo'lim va 5.3–5.5, 7 ning K2 matnini farq qilgan joyda almashtiradi** (kod bilan solishtirilgan
shartnoma, invariantlar, qatorlar, egasining 28.12.2026 qarorlari).

Bog'liqlik: K1; boshqa agentlarning `ShiftService`/`ShiftReport` ishi merge bo'lgan (bu to'lqin `ShiftReport` ga tegmaydi,
`ShiftService` da faqat zaxiradagi toifa tekshiruvi kengayadi).

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| K2-S0 | Shartnoma: K2 migratsiyalari, yo'llar (501), fiksturalar, spetsifikatsiya, TS va Dart; tekshiruvlar (son 49); kassa bootstrap'ida `features.courier_app` | K1-S0 dagidek + `app/Domain/Pos/Setup` (bitta maydon) | 6-bo'lim tekshiruvlari; maydonsiz kassa bugungidek |
| K2-S3 | Pul: hisob, yozuvlar, `receive` (kassa va kassasiz), o'zi yetkazgan menejer, `non-cash`, kamomad, `RetryCourierCashBookings`, `/pos/shifts/{uuid}/courier-cash`, `cash_received` pushi, `end_shift_with_cash`; **ishonch limiti (5.4)**: `cash_limit` tekshiruvi, `payout`, `goods_lost`, `fee_kept`, `over_limit`. **K2 dan oldingi topshirishlar yozilmaydi**: `cash_booked_at` ular uchun ham bo'sh, qisman indeks (`delivered`, puli yozilmagan) ularni ham ushlaydi. Shart: K2-S0 `courier_settings.cash_started_at` (null: pul hisobi yo'q) qo'shadi; u K2 migratsiyasida bayrog'i yoqiq do'konlarga, keyin bayroq har yoqilganda `now()` bo'ladi; `RetryCourierCashBookings` va har "puli yozilmagan" so'rovi faqat `completed_at >= cash_started_at` qatorlarni oladi. Test: K2 dan oldin va bayroq o'chiq paytda topshirilgan naqd buyurtma ish yurganda ham balansga tushmaydi | `app/Domain/Courier/Cash`, `app/Domain/Pos/Shifts/{CashMovementType,ShiftService}.php` (bitta toifa va uning taqiqi), `routes/api_pos_billing.php` (bitta guruh) | takror va parallelda yetkazishga bitta `collected`; balans = yozuvlar yig'indisi (xossa testi); ikki marta bosish = bitta `cash_movements`; sanalgan > `B + H + A` 422; ega yetkazsa balans 0, ikki yozuv; kuryersiz yoki `unpaid_online` da yozuv yo'q; Mini App orqali topshirilgan naqd buyurtma balansga tushadi; kuryer jadvallari o'chirilgan holda smena ochish, yopish, X, Z yashil; A do'kon B ni o'qimaydi. **5.4**: limit 0: to'lamasdan olish `cash_limit`, to'lagach o'tadi, topshirgach B = 0; ikki parallel olib ketish limitdan birga o'tolmaydi; onlayn to'langan buyurtma limitsiz; oflayn olib ketish `applied` + `over_limit`; mijoz olmasa kuryerning o'z `returned` i pulni bo'shatmaydi, xodim qabul qilgach `payout`; `payout` qo'ldagi mahsulotni ochiq qoldirmaydi; Mini App va Telegram yo'li ham to'xtaydi; `delivered` bilan to'ldirilgan olib ketish bitta `over_limit` ochadi; yo'lda qayta biriktirilgan kuryer oldindan to'lay oladi, eski kuryerga `payout` faqat tasdiqdan keyin; ikkinchi `non-cash` 409, undan keyin `cash_returned` rad; `lost` dan keyin kech `delivered` pul yozmaydi; olib ketishdan oldin bekor → `payout`; `delivery_fee` oldindan to'langanda B = 0, onlayn buyurtmada B = −haq; `payout` ‖ `picked_up`; bo'sh kassadan `payout` 409; bitta kalit kassa va Mini App'dan; qo'lda yozilgan `courier` toifasi 422; kassa choy puli to'lovi ‖ `receive` deadlock bermaydi; balansi yoki H bor xodimni o'chirish 409 |
| K2-S4 | Daromad: `per_delivery`, `delivery_fee`, yozuvlar, `/courier/earnings` | `app/Domain/Courier/Earnings` | qoida o'zgarishi faqat keyingilarga; takrorda bitta; muvaffaqiyatsizga yo'q |
| K2-S6 | **Isrofni masalliq daftariga yozish** (K0 tekshiruvi): omborni tiklamaydigan bekor qilish (`no_restock`: `delivery_failed_*` yoki `withholdRestock`) bugun faqat holat tarixi va jurnalda. Retsepti va masalliq hisobi yoqiq do'konda pishirilgan ovqatning masalliqlari daftarga `waste` harakati bilan yoziladi (bugun `CostSweeper` onlayn qatorlarni faqat `delivered` buyurtmada hisoblaydi, `CookedVoids` onlayn qatorlarni o'tkazib yuboradi): masalliq qoldig'i to'g'ri, isrof hisobotida ko'rinadi | `app/Domain/Courier/Cash` yoki ombor egasi (`app/Services/Stock/**`, kelishiladi) | retseptli do'konda `delivery_failed_absent`: masalliq qoldig'i kamayadi, isrof hisobotida qator; takrorda bitta; retseptsiz do'konda harakat yo'q; variant qoldig'i va qozon porsiyasi tiklanmaydi (K0 testi) |
| K2-A5 | Ilova: "Kassaga to'lang: … so'm" (buyurtmada va olib ketish tugmasida), limit va qo'ldagi summa, balans va tarix, `cash_received` xabari, daromad, tarix; smena tugatishda pul ogohlantirishi yoki to'siq (K1 kancasi orqali) | `courier/lib/src/features/{cash,earnings}`, `courier_data/lib/src/{cash,earnings}` | qabuldan keyin balans yangilanadi; oflaynda eskirgan balans vaqti bilan; `cash_in_hand` 409 tushunarli ko'rsatiladi |
| K2-P | Kassa: "Kuryerdan pul qabul qilish" (kuryerni tanlash, to'lanadigan buyurtmalari, sanash, tasdiq), "Kuryerga qaytarish", X/Z da ma'lumot bloki; **to'lqinda `pos/apps/cashier` va `pos_data` ning yagona agenti** | `pos/apps/cashier/lib/src/features/courier_cash/**`, `features/shift/{x_report_view,z_close_page,shift_report_mapping,shift_page}.dart`, `shell/{routes,destinations}.dart`, `pos/packages/pos_data/lib/src/{pos_data.dart,courier_cash/**,testing/fake_cashier_backend.dart}` | yopiq smena; takror bosish bitta harakat; `courier.cash_changed` hodisasidan keyin smena hisoboti yangilanadi; bayroqsiz kassa bugungidek; blok endpointi xato bersa hisobot chiqadi; kassa e2e yashil |
| K2-W | Mini App kuryer ekrani va Telegram: "Avval N so'm to'lang"; menejerga Telegram tugmalari (5.4). `ManagerDashboard`: to'langan/to'lanmagan belgisi, "Kuryerdan pul oldim", "Kuryerga qaytardim", mahsulot qaytdi yoki yo'qoldi, o'tkazma, kamomad. Panel: balanslar, limit (do'kon va kuryer bo'yicha), haq sozlamasi. Mini App "bugungi daromad" serverdan | `customer/miniapp/src/pages/{ManagerDashboard,CourierDashboard}*`, `partner/web` | ikki marta bosish balansni bir marta kamaytiradi |
| K2-I | Hujjat, e2e kengaytmasi | — | e2e (limit 0): kassaga to'lash → olib ketish → topshirish → balans 0; mijoz olmadi → qaytarish → pul qaytdi; shu ikkalasi kassasiz, faqat Telegram'dan. e2e (limit bor): naqd topshirish → balans → kassada qabul → smena kutilgan naqdi oshadi → daromad mos; kassasiz do'kon: Mini App'dan qabul |

Qaytarish: bayroq. Yozilgan `cash_movements` qoladi (pul haqiqati).

### K3 — Joylashuv

Bog'liqlik: K2 merge; K0-T natijasi. K3-S0 bajarildi: qarorlar oxirgi bo'limda («K3-S0 da aniqlangan»), qolgan qatorlar shunga quradi.

| Kod | Ish | Fayl maydoni | Avval yiqiladigan test |
|---|---|---|---|
| K3-S0 | Shartnoma: `/courier/locations`, `/orders/{uuid}/tracking`, `live` ga joylashuv; fiksturalar, spetsifikatsiya, TS, Dart; hovuz xaritasi (`geo`, `market`). **Shu qatorda hal qilinadigan ochiq savollar (K0-A ko'rigidan, Kotlin servisi):** (1) to'xtab turish rejimi (`PAUSED`) hozir har 30 soniyada yuqori aniqlikda so'raydi, ya'ni GPS yoniq qoladi; 7.5-bo'lim esa 5 daqiqada bitta nuqta deydi: aniqlik darajasi (`BALANCED`) va oraliq (60 s yoki ko'proq) shu yerda belgilanadi (`LocationService.applyRegime`, `LocationSource`); (2) `TrackSettings.maxAgeS = 300` yuborishdan oldin 5 daqiqadan eski nuqtalarni o'chiradi, shuning uchun 7.5 dagi 2 000 nuqtali bufer va siyraklash amalda ishlamaydi: server eski nuqtalarni qabul qiladimi (unda `maxAgeS` olib tashlanadi yoki kattalashtiriladi) yoki yo'qmi (unda bufer kichraytiriladi), shartnoma bilan birga hal qilinadi | K1-S0 dagidek | `FpmPoolRoutingTest`; 501 va shakl |
| K3-S5 | `ingest` tokeni va ruxsat kaliti tekshiruvi, joylashuv handleri, `redis-geo`, jonli nuqta, signal, `stale` va `location_lost`, kuzatuv (ko'p buyurtma qoidasi, `next_poll_s`, ETag), bosim bayrog'i, `geo` hovuzi, nginx `location` va chegaralar, `gps.enabled` | `app/Domain/Courier/Tracking`, `docker-compose*.yml`, `backend/docker/{nginx.conf,php-fpm.conf,pools.sh}`, `infra/edge`, `.github/workflows/deploy.yml`, `config/courier.php`, `docs/OPERATIONS.md` (hovuz jadvali) | soxta token; kalit o'chgach 401 (smena tugashi, blok, bekor qilish, bayroq); boshqa qurilma tokeni 401; yomon nuqtalar tashlanadi; `redis-geo` o'chiq: 503, buyurtma endpointlari ishlaydi, `stale` o'tkazib yuboriladi; 5 daqiqa jim → bitta push, 30 daqiqada ko'pi bilan bir; kuzatuv: ikki buyurtmada ikkinchi mijoz `position: null`; olib ketishdan oldin va yakundan keyin `null`; begona buyurtma 404; javobda telefon va familiya yo'q; jurnalda koordinata yo'q |
| K3-A6 | Kotlin servisi smena bilan (boshlash, to'xtash, doimiy bildirishnoma, bufer, `rev` → umumiy bildirishnoma), `track_idle`, "joylashuv yo'qoldi" holati, Play talab qiladigan tushuntirish ekrani, **ishlab chiqaruvchi yo'riqnomalari (bir sahifa, ilova ichida)** | `courier/android/**` (servis), `courier/lib/src/{platform/location*,features/shift,features/onboarding}` | JVM: saqlash, siyraklash, to'plam; soxta platforma holatlari; **[TEL]** 3.1 jadvali haqiqiy server bilan |
| K3-W | Mini App: buyurtma sahifasida kuryer xaritada (mavjud Leaflet). Panel va Mini App ro'yxatida "oxirgi aloqa". **Oxirgi, tashlab ketsa bo'ladigan band: paneldagi kuryerlar xaritasi** | `customer/miniapp/src/{pages/Orders*,components/map}`, `partner/web` | yetkazilgandan keyin kuryer yashirinadi; 120 s dan eski nuqta: "aloqa yo'q" |
| K3-L | Sinov serverida yuk: GPS taklifi 60 so'rov/s (chegaradan 2,4 baravar) + 100 kuzatuvchi + kassa va checkout oqimi | `scripts/scale-test` | nginx 25 so'rov/s ga kesadi, ortig'i PHP'siz 429; kassa p95 va checkout p95 +10% dan oshmaydi; handler CPU ≤ 15 ms; bosim bayrog'i `upload_s` ni oshiradi. **Senariy tayyor (`k3-geo`); +10% sharti sinov serverida o'lchanadi**: oxirgi bo'lim, «K3-L natijasi» |
| K3-I | **Bajarildi.** Hujjat, e2e (joylashuv qabul qilinadi, do'kon va mijoz ko'radi) | `e2e/courier`, `courier/tool/server-check.sh`, `docs/{OPERATIONS,COURIER}.md` | `courier_location_test.dart`: token, to'plamlar, ikki mijoz, qayta biriktirish, boshqa telefon, `redis-geo` yo'q va javobsiz, bayroq, bosim, jimlik |

Sinov serveri hali bo'lmasa: K3-L pilotning birinchi do'koni (≤ 5 kuryer, 0,17 so'rov/s, nginx chegarasi yoqiq) uchun
shart emas, **ikkinchi do'kondan oldin shart**.
Qaytarish: `gps.enabled = false` (5.1 dagi "GPS o'chiq" rejimi: smena o'zi yopilmaydi); `redis-geo` ni to'xtatish
hech narsani buzmaydi.

### K4 — Sinov, tarqatish, pilot

| Kod | Ish | Fayl maydoni | Tekshiruv |
|---|---|---|---|
| K4-1 | To'liq e2e "Juma oqshomi": 7-bo'limdagi hamma yo'l, uch mijoz (ilova, Mini App, Telegram) bir buyurtmada, ikki do'kon, kassasiz do'kon, ega o'zi yetkazadi | `e2e/courier`, `scripts/courier-e2e.sh` | CI |
| K4-2 | `docs/COURIER_DEVICE_TEST.md` (11-bo'lim [TEL] qatorlari) va uni o'tkazish, tuzatish davri | `docs/` | **[TEL]** |
| K4-3 | `release-courier.yml` (teg `courier-v*`, imzo, APK, AAB), reliz reyestrida `courier`; Play Console: fon servisi e'loni (`location`, video bilan), ma'lumot xavfsizligi shakli; maxfiylik matni; rozilik ekrani (matn versiyasi va vaqti saqlanadi) | `.github/workflows/`, `courier/lib/src/features/onboarding` | reliz ishi Firebase sozlamalarisiz yiqiladi |
| K4-4 | Kuryer va xodim qo'llanmasi (maydalash puli, o'chirilgan ilova, telefon almashishi) | `docs/guides/` | — |
| K4-5 | **Pilot**: bayroq pilot do'konda yoqiladi, 2 hafta kuzatuv, nomi aytilgan aloqa odami bilan | — | D13 |
| K4-6 | **Hisobotlar** (K0 tekshiruvi): yetkazib bo'lmagan buyurtmalar (`delivery_failed_absent`, `delivery_failed_refused`, `delivery_failed_address`) do'konning **bekor qilish ulushiga kirmaydi** (mijoz yo'q, rad etdi yoki manzil xato: do'kon aybi emas); alohida "yetkazib bo'lmadi" soni sifatida ko'rsatiladi | `app/Services/Admin/Orders/StoreQualityService.php`, `app/Services/Order/OwnerQualityService.php` (+ ularning testlari) | uchala sabab bilan bekor qilingan buyurtma ulushni o'zgartirmaydi; boshqa sabablar avvalgidek |

Nega pilot K3 dan oldin emas: joylashuvsiz smena o'zi yopilmaydi va ilova yopilganda kuryer taklifni faqat push
orqali eshitadi, "ilova to'xtab qoldi" ogohlantirishi esa K3 da keladi. K1–K2 faqat sinov do'konida yoqiladi.

## 9. 7B: iPhone va RIZQIM tarmog'i (qisqa)

**iPhone**: `courier/ios`, `LocationTracker` ning iOS amalga oshirilishi (`geolocator` iOS'da boshqacha ishlaydi,
o'sha yerda baholanadi), APNs kaliti, macOS CI ishi. Server o'zgarmaydi.

**Tenantlik**. Fakt **[T]**: `orders` RLS ostida; bog'lash `users.store_id` dan; do'konsiz kuryer rad etiladi.

| Qadam | Loyiha |
|---|---|
| Shaxs | Yangi rol `fleet_courier` (`storeRoles()` da yo'q, `store_id = NULL`): mavjud har do'kon endpointi va kanali uni o'zi rad etadi. Profil `fleet_couriers` (platforma darajasi) |
| Ko'rsatkich | `fleet_assignments` (platforma darajasi, shaxsiy ma'lumotsiz): `delivery_uuid`, `courier_id`, `store_id`, holat, muddat |
| Bog'lash | `BindCourierTenant`: so'rovdagi `delivery_uuid` shu kuryerniki bo'lsa `TenantContext::runAs(store_id)`, aks holda 404; keyin oddiy do'kon so'rovi, chegarani PostgreSQL qo'riqlaydi |
| Ro'yxat, `sync` | Do'kon bo'yicha guruhlab, har guruh o'z `runAs` ichida |
| Smena, pul, daromad | Platforma darajasidagi alohida jadvallar: `fleet_shifts`, `fleet_courier_entries`, `fleet_payouts` |
| Isbot | `TENANT_RLS=1`: A do'kon kuryeri B uuid'ini so'raydi → 404; ataylab buzilgan so'rov B qatorini qaytarmaydi; `fleet_courier` tokeni bilan `/owner`, `/dispatch`, `/pos`, `/orders` 403/404 |

**Nega 7A to'smaydi**: `courier_kind` ustuni bor va naqd yozuvi boshidanoq faqat `own` uchun; `courier_ops` har doim
bitta yetkazishga, ya'ni bitta do'konga bog'liq; ruxsat kalitida `store_id` ixtiyoriy bo'la oladi; 7A pul jadvallari
"kuryer do'konga qarzdor" ni yozadi, tarmoq esa alohida daftar; taklif, qabul, rad, muddat 7A da qurilgan, tarmoqda
faqat nomzod tanlash va taklif muddati ishi almashadi; saqlanadigan marshrut va rasm 7B da qo'shiladi.

**Yetkazish haqi va komissiya asosi**: `fee = 500 ga yaxlitlash(chegaralash((asos + km_narxi × max(0, km − bepul_km)) × gavjum_vaqt))`,
`fleet_tariffs`. Buyurtmada yangi suratlar: `delivery_fee_owner` (`store` | `platform`, standart `store`),
`delivery_fee_breakdown`.

| Bugun [T] | 7B da (faqat `delivery_fee_owner = platform`) |
|---|---|
| Komissiya asosi = `total_price − delivery_price`, 10% (`CommissionPolicy::baseOf`; egasi qarori, 30.12.2026, avval haq ichida edi) | xuddi shu: asos ikkala tur kuryer uchun bir xil, 7B da o'zgarmaydi |
| Platforma olgan to'lovda do'konga butun `total_price` (`LedgerService::settlePlatformOrder`) | do'konga `total_price − delivery_price` |
| Naqd: hech narsa yozilmaydi | Yandex kabi: narx kuryerning ilova balansidan yechiladi, yetmasa ishonch limitidan (egasi yo'nalishi, 27.12.2026); do'konga `total − haq`. Balansni to'ldirish va O'RQ-1173 dagi alohida hisob: F4 da loyihalanadi |

Ikkalasi suratdan o'qiydi: `store` suratida eski va yangi hisob tiyinigacha teng (test). 7A `CreateOrderAction` va
`LedgerService` ga tegmaydi.

To'lqinlar: F1 shaxs va tenantlik (mustaqil xavfsizlik tekshiruvi) → F2 tarif va checkout → F3 tarqatish ‖ F4 kuryer
hisobi va to'lovlar → F5 iPhone (parallel).

## 10. Xavflar

| # | Xavf | Yechim |
|---|---|---|
| X1 | Arzon telefonlar servisni o'ldiradi **[TEL]** | K0 sinovi (ikki yugurish), ilova ichidagi yo'riqnoma, `location_lost` pushi, "aloqa yo'q" holati |
| X2 | Push haqiqiy qurilmada sinalmagan; Firebase egasida | Egasi K1 gacha loyiha ochadi; pushsiz: ochiq ilovada jonli kanal, fonda `rev` |
| X3 | `OrderStatusService` yagona funksiya | K0-S yolg'iz agent; bayroq o'chiq = yo'q-amal; hayot sikli va e2e yashil |
| X4 | Kuryer puli kassa daftariga kiradi | Kassa kuryer jadvallarini o'qimaydi; alohida endpoint; D4 testi |
| X5 | GPS kassalar bilan bitta serverda | O'z hovuzi, nginx chegarasi, byudjet (7.5), K3-L |
| X6 | Uch mijoz bitta buyurtmada | Yagona `transition` + `DeliveryTracker`; K4-1 |
| X7 | Oflayn `delivered`, buyurtma bekor | Buyurtma `canceled` da qoladi; muammo va pul yozuvi; `cash_kept` / `cash_returned` |
| X8 | Kotlin'ni agentlar lokal yig'a olmaydi (faqat CI) va G zaxirasi yo'q | Servis kichik (≈ 500 satr), qoidalar sof funksiya va JVM testida; K0 da boshlanadi; K4 da tuzatish davri; oxirgi chora: pullik kutubxona |
| X9 | Birinchi uch tilli Flutter ilova | `reason` kodlari, reyestr bo'yicha to'liqlik testi |
| X10 | Mijoz ma'lumoti shaxsiy telefonda | Faqat faol buyurtmalar, yakunda va chiqishda o'chirish, skrinshot yopiq |
| X11 | Telefon soati noto'g'ri | `sent_at` bo'yicha bitta siljish |
| X12 | Play: 12 sinovchi × 14 kun; 2027 da APK uchun ham tasdiqlangan ishlab chiquvchi; fon servisi e'loni rad etilishi | Hisob hozir; pilot yopiq sinov yo'li + imzolangan APK; e'lon K4-3 da |
| X13 | Yandex Maps havolasi imzosiz kuniga 5 marta | Standart Yandex Navigator; imzo kaliti uchun ariza |
| X14 | Kod oflaynda aylanib o'tiladi | `disputed` + topshirish nuqtasi xodimga |
| X15 | Bayroq buyurtma o'rtasida yoqiladi | `deliveries` qatori birinchi murojaatda (`legacy`); test |
| X16 | Umumiy `pubspec.lock` ga Firebase qo'shilishi POS versiyalarini siljitadi | K0-A da bir marta; POS `android-build` va testlari yashil bo'lishi shart |
| X17 | Yo'ldagi buyurtma bekor qilinadi, ovqat qaytmaydi | `return_pending` ro'yxatda ko'rinadi; xodim o'zi yopa oladi; smenani ushlamaydi |
| X18 | Taklif signali cho'ntakda eshitilmaydi **[TEL]** | Uzun qo'ng'iroq kanali, ikkinchi push, D1 mezoni, zaxira `FLAG_INSISTENT` |
| X19 | Kuryerda oldindan to'lashga pul yetmaydi, buyurtma turib qoladi | Limitni kuryer bo'yicha oshirish; xodim bir marta oshirib bera oladi (`override_limit`); summa qabul qilishdanoq ko'rinadi |

## 11. Tugadi mezoni (7A)

| # | Tekshiruv | O'lchov | Qayerda |
|---|---|---|---|
| D1 | Yangi buyurtma signali: ilova yopiq, telefon qulflangan, cho'ntakda, tebranish rejimida | 20 urinishdan ≥ 19 tasini kuryer 30 s ichida sezadi, 3 telefonda | **[TEL]** |
| D2 | Internetsiz birorta amal yo'qolmaydi | e2e: 50 amal oflayn, takror bilan: serverda aynan 50, takror yozuv 0; majburiy chiqishdan keyin ham | CI |
| D3 | Birorta so'm yo'qolmaydi | balans = yozuvlar yig'indisi (xossa); smena kutilgan naqdi = kassa savdosi + kuryerdan qabul − kuryerga qaytarilgan | CI |
| D3a | Do'kon limitdan ortiq xavf ko'tarmaydi | har ochiq onlayn olib ketishdan keyin `B + H ≤ L`; limitdan oshgan boshqa har yo'l aynan bitta `over_limit` yoki `override_limit` auditi beradi (xossa testi, parallel) | CI |
| D4 | Kassa hech qachon kutmaydi | kuryer jadvallari o'chirilgan holda smena ochish, yopish, X, Z yashil | CI |
| D5 | Tenantlik | `TENANT_RLS=1` bilan hamma kuryer testi; begona do'kon, filial, kuryer: 404; 6-bo'limdagi yopiq dunyo tekshiruvlari | CI |
| D6 | Mini App buzilmagan | mavjud Mini App kuryer testlari va e2e yashil. Bayroq o'chiq: kuryerning `GET /orders` javobidan (K0 da ataylab qisqartirilgan) boshqa hech bir javob o'zgarmagan; `packages/ts/staff` o'qiydigan har maydon joyida | CI |
| D7 | Fon joylashuvi | 3.1 jadvali, haqiqiy server bilan | **[TEL]** |
| D8 | GPS kassaga ta'sir qilmaydi | K3-L mezonlari | sinov serveri |
| D9 | Shaxsiy ma'lumot | jurnal va xato hisobotida telefon, manzil, koordinata, kod yo'q; yakundan 2 soat keyin javobda yo'q; nuqtalar 30 kundan keyin yo'q | CI |
| D10 | Hajm va tezlik | reliz APK ≤ 25 MB; sovuq ishga tushishdan ro'yxatgacha ≤ 4 s, 2 GB telefonda | CI; **[TEL]** |
| D11 | Uch til | to'liqlik testi; rus tilidagi suratlarda toshish yo'q | CI |
| D12 | Ruxsat oynalari, navigator va `tel:` havolalari, o'rnatish ustidan yangilash | Android 8, 10, 13, 14, 15, 16 | **[TEL]** |
| D13 | Kichik do'kon | veb-panelsiz va kassasiz do'kon: biriktirish, yetkazib bo'lmagan holatni hal qilish, pulni qabul qilish va qaytarish, limit 0 bilan to'liq aylanish faqat Mini App va Telegram'dan (e2e); ega o'zi yetkazsa qarz 0 | CI |
| D14 | Pilot | pilot do'kon kuryerlari 2 hafta ishlatadi; yo'qolgan buyurtma 0; izohsiz naqd farqi 0 | dala |

## 12. Bu bosqichga kirmaydi

Ilova ichida xarita; saqlanadigan marshrut; rasm bilan tasdiqlash; kuryer boshlaydigan kodli pul topshirish; smena
uchun belgilangan haq va kuryer hisobotlari (pul va daromad bo'yicha davriy); bildirishnomadan qabul qilish; raqamni
niqoblash; marshrutga birlashtirish; filial bo'yicha sozlama; `staff_pay` ga ulash; Huawei push; ilova qulfi;
qisman qaytarish; naqdni suiiste'mol qilgan mijozga naqdni yopish.

## 13. Egasi qarorlari (7A)

Javoblar (27.12.2026): **Q1 (a), Q2 (a), Q3 (a), Q7 (a)** — egasi tanladi. **Q8** — egasi qarori: ishonch limiti, standart
0 so'm (5.4). **Q4 (a), Q5 (a), Q6 (a)** — tavsiya aytildi, egasi e'tiroz bildirmadi, tavsiya bilan boshlaymiz. Q6 dan
boshqasi keyin sozlamadan o'zgaradi.

| # | Savol | Variantlar va oqibati |
|---|---|---|
| Q1 | Kuryer buyurtmani qabul qilishi kerakmi va rad eta oladimi? | **(a)** Ha: kuryer 3 daqiqa ichida "Qabul qildim" bosadi, sababini aytib rad eta oladi; bosmasa buyurtma boshqa kuryerga o'tadi, do'kon kim necha marta rad etganini ko'radi. Buyurtma egasiz qolmaydi. **(b)** Qabul qilish bor, rad etish yo'q: kuryer faqat do'konga qo'ng'iroq qiladi. **(c)** Bugungidek: biriktirildi, tamom. Eng sodda, lekin kuryer ko'rmagan buyurtma kutib qoladi |
| Q2 | Buyurtma topshirilganini nima tasdiqlaydi? | **(a)** Odatda tugma yetarli, topshirilgan joy jimgina yozib qo'yiladi; do'kon xohlasa mijozdan 4 xonali kod so'rashni yoqadi. **(b)** Hamma do'konda kod majburiy: bahs kam, lekin mijoz kodni topa olmasa kuryer kutadi. **(c)** Faqat tugma, kod umuman yo'q: eng tez, bahsda dalil yo'q |
| Q3 | Kuryer olganidan kam pul topshirsa, farq kimda qoladi? | **(a)** Kuryer qarzi bo'lib turadi; faqat ega yoki menejer sababini yozib o'chira oladi. **(b)** Farq darhol do'kon zarari deb yopiladi: hisob toza, lekin kuryerda javobgarlik yo'q |
| Q4 | Kuryer qayerdaligi qachon ko'rinadi? | **(a)** Faqat qo'lida buyurtma bor paytda: kuryer haqida kamroq ma'lumot yig'iladi, telefon quvvati tejaladi; bo'sh kuryer qayerdaligi ko'rinmaydi. **(b)** Butun ish vaqti davomida: do'kon kim yaqinligini ko'radi, lekin quvvat ko'proq ketadi va kuryer roziligi matnida shu yozilishi kerak |
| Q5 | Kuryer do'kon puli qo'lida turib ish kunini tugata oladimi? | **(a)** Ha, ogohlantirish bilan: pul keyingi kuni ham uning hisobida ko'rinib turadi. **(b)** Yo'q, avval pulni topshiradi: xavfsizroq, lekin do'kon yopilgan bo'lsa kuryer ish kunini yopa olmaydi |
| Q6 | Ilova kuryerlarga qanday tarqatiladi? | **(a)** Google Play (avval yopiq sinov) va zaxira uchun to'g'ridan-to'g'ri fayl: telefon o'zi yangilaydi, pilot Play tekshiruvini kutmaydi. **(b)** Faqat fayl (Telegram yoki sayt orqali): tez, lekin telefon "xavfli" deb ogohlantiradi va 2027 dan baribir Google hisobi kerak. **(c)** Faqat Google Play: toza, lekin birinchi chiqish 2–3 haftaga kechikadi |
| Q7 | Oldindan to'langan buyurtmada mijoz topilmasa yoki olmasa, pul qanday qaytadi? | **(a)** To'liq qaytariladi, bugungi bekor qilish kabi: do'kon ovqat va yo'l xarajatini ko'taradi. **(b)** Ovqat puli qaytadi, yetkazish haqi qaytmaydi: adolatliroq, lekin qo'shimcha ish (yana bir to'lqin) va ofertada yozilishi kerak |
| Q8 | Naqd buyurtmada kuryer do'konga pulni qachon beradi? | **Tanlandi**: har kuryerga ishonch limiti. Standart 0: mahsulotni olishdan oldin to'laydi, mijoz puli o'ziniki. Limit berilsa shu summagacha keyin topshiradi |

Egasidan kerak narsalar (qaror emas):
- **Pilot do'kon va aloqa odami** (ismi va telefoni): kuryerda muammo chiqsa kim javob beradi. K3 tugaguncha; busiz
  K4-5 boshlanmaydi.
- Firebase loyihasi (K1 gacha); Google Play hisobi, imkon bo'lsa tashkilot nomiga (hozir).
- 3 ta sinov telefoni: Xiaomi, Samsung, Tecno yoki Infinix (K0 uchun); sinovga rozi 2–3 kuryer.
- Maxfiylik siyosatiga kuryer joylashuvi bandi (yurist, K4 gacha); Yandex havola imzosi uchun ariza; sinov serveri
  (ikkinchi do'kondan oldin).

## 14. Keyingi qarorlar (7B, hozir javob shart emas)

- Kuryerlar bilan huquqiy munosabat, soliq, to'lov agenti: yurist va buxgalter (hozir boshlash kerak). Apple hisobi.
- Yetkazish haqi sonlari va kuryer ulushi; RIZQIM kuryeriga beriladigan ishonch limiti; to'lov davri (tavsiya haftada bir).
- Muvaffaqiyatsiz yetkazishga RIZQIM kuryeriga haq; mijozga RIZQIM kuryerining raqami ko'rinishi; do'kon bir vaqtda
  ikki tur kuryerdan foydalanishi; birinchi shahar va dispetcher.
- Kuryer marshrutini saqlash va muddati; rasm bilan tasdiqlash; ikki marta naqd buyurtmani olmagan mijozga naqdni yopish.
- Faqat K0 sinovida Kotlin servisi bitta ishlab chiqaruvchida o'tmasa: pullik joylashuv kutubxonasi ($399, bir marta).

## Ilova A. Tekshiruv topilmalari qanday yopildi

S = server tekshiruvi, A = ilova tekshiruvi. Hamma BLOCKER va MAJOR:

| Topilma | Qaror | Qayerda |
|---|---|---|
| S-B1 Bekor qilingan buyurtmada yetkazish holati yo'q; `mark_delivered` qurib bo'lmaydi | Qabul: yakuniy `canceled` + `return_pending`; buyurtma `canceled` dan chiqmaydi; qarorlar holat bo'yicha bo'lindi | 5.2 (11, 12, qoidalar), 7.3 |
| S-M1 Holat mashinasidagi teshiklar | Qabul, hammasi: qayta biriktirish maqsadi, `release` qoidasi, `failed → delivered`, kodsiz yo'llar = `override`, yashirin qabul, `delivery` qiymati, `wrong_address` | 5.2 |
| S-M2 `sync`: vaqtinchalik xato, `seq` | Qabul: `retry`, `seq` ta'rifi, qadam to'ldirish, qatorni egallash, yangi `op_id`, `device_mismatch` | 7.2 |
| S-M3 `cash_to_collect` ta'rifi, to'lanmagan onlayn | Qabul | 5.3 |
| S-M4 Kalit majburiy emas; "ortiqcha sanalgan" pul yaratadi | Qabul, qattiqroq: ortiqcha har doim 422 (izohli istisno **rad etildi**: kodli topshirish kesilgach kerak emas, pul o'ylab topilmasin) | 5.3, 7 |
| S-M5 php-fpm hovuzlari, `FpmPoolRoutingTest` | Qabul; xodim yo'llari `/owner/couriers/*` o'rniga `/dispatch/*` (menejer va Mini App ham ishlatadi), `default` hovuzda; `geo` hovuzi | Z16, 7, K1-S0, K3 |
| S-M6 Yuk sonlari | Qabul: byudjet, 25 so'rov/s, `next_poll_s`, K3-L qayta o'lchandi | 7.5, K3-L |
| S-M7 Bekor qilish ochiq holda buziladi | Qabul, boshqacha joyda: ruxsat kaliti, lekin **umumiy Redis'da** (`redis-geo` da emas: qayta ishga tushsa surib tashlangan ilovada kalitni tiklaydigan Dart yo'q, 3.1) | 5.1 |
| S-M8 Yopiq dunyo tekshiruvlari, jonli migratsiya | Qabul: ro'yxat, `courier_settings` jadvali, `lock_timeout` | 6, S0 qatorlari |
| S-M9 Balansli yoki yetkazishli kuryerni o'chirish va bloklash | Qabul: 409 lar, `needs_reassign` | 5.1 |
| S-M10 Kuzatuv boshqa mijoz eshigini ko'rsatadi; bir smena bir qurilma | Qabul | 7.3, 5.1 |
| A-M1 K1 parallel tartibi ishlamaydi | Qabul: shartnoma-birinchi S0 har to'lqinda, bitta fikstura papkasi, K2-I va K3-I | 7, 8 |
| A-M2 Ilova ichidagi umumiy fayllar | Qabul: paketlar K0-A da, reyestr, POS yig'ilishi yashil, pul ogohlantirishi kancasi | 4, K0-A, K1-A3, K2-A5 |
| A-M3 Sinov oson holatni o'lchaydi | Qabul; G manba bo'yicha chiqarildi; yangi qatorlar, ikki yugurish, APK o'zi hisoblaydi, `START_NOT_STICKY` | 3.1 |
| A-M4 Joylashuvsiz smena o'zi o'ladi | Qabul: GPS o'chiq rejimi, 16 soat; pilot K3 dan keyin | 5.1, 4, K4 |
| A-M5 Majburiy chiqish navbatni o'chiradi | Qabul | 4, K1-A1, K1-A2 |
| A-M6 Taklif signali eshitilmaydi | Qabul: kanal, uzun qo'ng'iroq, ikkinchi push, Kotlin umumiy bildirishnomasi, smena sharti, D1. Fonda ilova o'zi aylantirib chalishi o'rniga uzun kanal ovozi; `FLAG_INSISTENT` zaxirada | 7.4, D1 |
| A-M7 Ekran oldida menejeri yo'q do'kon | Qabul: xabarlar, Telegram tugmalari, Mini App amallari, kassada telefonsiz qabul, 20 daqiqadan keyin qaytarish | 1, 4, 5.2 (10), 7.3, K1-W, K2-W |
| A-M8 Ega yoki menejer kuryer sifatida | Qabul | 4, 5.3, K1-S2 |
| A-M9 Holat teshiklari | Qabul, bitta mexanizm bilan: bekor qilish S-B1 bo'yicha (`released` / `failed` o'rniga `canceled`). Kuryerning alohida `retry` amali **rad etildi**: `failed → delivered` (7-o'tish) o'sha ehtiyojni bir amalda yopadi. Kutish `occurred_at` bo'yicha; `sequence` ma'lumot uchun | 5.2 |
| A-M10 O'tkazma bilan to'langan naqd buyurtma | Qabul: `non_cash` | 5.3, 7.3 |
| A-M11 Kassa fayl maydoni va bayroq | Qabul: fayllar, yagona agent, alohida endpoint, bootstrap maydoni | 5.3, K2-S0, K2-P |
| A-M12 Bo'sh kuryer ilovasi o'lganini bilmaydi | Qabul: 5 daqiqada push | 5.1 |

MINOR (hammasi qabul, istisnolar belgilangan):

| Topilma | Qayerda |
|---|---|
| S-m1 bitta vaqt siljishi, `sent_at` | 5.2, 7.2 |
| S-m2 X/Z bloki tranzaksiyadan tashqarida | 5.3: alohida endpoint, masala yo'qoladi |
| S-m3 qulf tartibi | 5.3 |
| S-m4 koordinatalar muddati | 6: ikki nuqta, 30 kun; manzil va smena boshlanish nuqtasi saqlanmaydi |
| S-m5 koddan tozalash, kalit nusxasida shaxsiy ma'lumot | 6, 7.2 (`accept`) |
| S-m6 tozalash ishlari egasi | K1-S2 |
| S-m7 `delivery_tracks` unikal | Tegishli emas: jadval kesildi |
| S-m8 `cash_balance` ruxsati | 7.3 |
| S-m9 do'kon bo'yicha kuryer, istalgan kassa | 5.3 |
| S-m10 qaytarim va fiskal chek | 5.3 |
| S-m11 alohida kalit, umumiy urinish hisobi | 4, 7.2 |
| S-m12 signal qaysi Redis'da | 5.1: signal `redis-geo` da; umumiy Redis'dan faqat o'qiladi |
| S-m13 7B da kechiktirilgan ish | 5.2 |
| S-m14 kassa hisoboti yangilanishi | K2-P |
| A-m1 `targetSdk 36`, Android 16 | 4, D12 |
| A-m2 token smena tugaguncha | 5.1 |
| A-m3 Play e'lonlari, tushuntirish ekrani | K3-A6, K4-3 |
| A-m4 batareya istisnosi | 4 |
| A-m5 reliz APK o'lchovi | 4, K0-A |
| A-m6 alohida CI filtri | K0-A |
| A-m7 `tel:` | K1-A4 |
| A-m8 D6 matni | 11, K0-S |
| A-m9 K2 keyin K3 | 8 |
| A-m10 shartnoma bo'shliqlari | 7 (S0 da fiksturalarda) |
| A-m11 telefon va raqam almashishi | 4, 5.1 |
| A-m12 `deploy.yml`, `infra/edge` | K3-S5 |
| A-m13 W qatorlariga test | K1-W, K2-W, K3-W |
| A-m14 `tracking_required` | 4 |
| A-m15 maydalash puli | 4, K4-4 |
| A-m16 Q4 (b) | Savol olib tashlandi: haq do'kon sozlamasi (4) |
| A kesish taklifi: K3-L | Rad etildi (nazoratchi qarori): kesilmadi, byudjetga moslab qayta o'lchandi; birinchi pilot do'kon uchun shart emas |
| A yetishmagan qarorlar | Kuzatuv doirasi → Q4; pul bilan smena tugatish → Q5; kutish vaqti → do'kon sozlamasi (standart 10 daqiqa); pilot do'kon va aloqa odami → "egasidan kerak" |

### Ishonch limiti tekshiruvi (27.12.2026)

5.4 qo'shilgach alohida tekshirildi: 4 BLOCKER, 9 MAJOR, 8 MINOR; hammasi qabul qilindi va matnga kiritildi.

| Topilma | Qayerda yopildi |
|---|---|
| B1 Yo'lda qayta biriktirilgan kuryer to'lay olmaydi | 5.4, A ta'rifi |
| B2 `picked_up` ni bosmasdan limit aylanib o'tiladi | 5.4 (to'ldirilgan qadam → `over_limit`, do'kon kartasidagi belgi), D3a |
| B3 `non_cash`/`adjustment` ikki marta → kassadan ortiqcha pul | 5.4 "bir marta", 6 |
| B4 `goods_lost` va kech `collected` birga | 5.4 "bir marta", 6 |
| M1 O'z mahsuloti ikki marta sanaladi; M2 bekor buyurtmaga kech olib ketish; M3 onlayn va o'zi yetkazishda haq | 5.4 jadvali |
| M4 Kassa toifasi, `not_enough_cash`, tasdiq; M9 `payout` yozuvi | 6, 7.3, K2-S3 |
| M5 Qulf tartibi | 5.4 "Qulflar" |
| M6 `override_limit` va ilovasiz yo'llar; M7 kichik do'kon | 5.4 "Do'kon tomoni", 7.3, K2-W, D13 |
| M8 Kassa hisoboti va chek vaqti | 5.4, 7.3, D3; chek vaqti yuristga |

## K3-S0 da aniqlangan (28.12.2026; joylashuv bo'yicha yuqoridagilardan ustun)

Muzlatilgan shakl: `packages/api-spec/fixtures/courier` (`courier.locations*`, `order.tracking*`, `courier.me.tracking`, `courier.shift_start.tracking`,
`dispatch.couriers_live.tracking`, `push.location_lost`). Hamma son `backend/config/courier.php`, `gps` da; quyidagi jadvallarda faqat sababi bilan.
Ikki yangi yo'l K3-S5 da qurildi (`TrackingContractTest::NOT_BUILT` bo'sh). Hech narsa yoqilmagan: hamma do'konda bugungidek.

### Kalitlar

| Nima | Qoida |
|---|---|
| Uch kalit | Server: `COURIER_GPS_ENABLED=true` **va** `COURIER_INGEST_KEY` (kamida 32 belgi). Do'kon: `courier_gps` bayrog'i `courier_app` bilan birga (Superadmin, standart o'chiq; rejadagi `gps.enabled` shu). Yagona tekshiruv: `Tracking\Gps::enabledFor()` |
| Bittasi o'chiq | `ingest` va `gps` `null`, "onlayn = smena ochiq", `stale` va `location_lost` yo'q, kuzatuv `unavailable` |
| Bayroq o'chirilganda | Joylashuv yo'li do'kon bayrog'ini **ko'rmaydi** (PostgreSQL ochmaydi). Server kaliti o'chsa hamma telefon keyingi to'plamda 401 olib to'xtaydi; do'kon bayrog'i o'chsa ilova keyingi `/courier/me` da (`ingest: null`) to'xtaydi. S5: `courier_gps` o'chirilganda shu do'kon signal va nuqtalarini ham o'chiradi |
| Qayta yoqilganda (K3-F) | **Darhol** ishlaydi. `courier:over:{smena}` endi kim eshitilishini aytadi: `0` = hech kim (smena tugadi), aks holda bitta qurilma. Smena ochiqligi tekshirilgan joyda (`CourierShifts::keepKey`, smena qulfi ostida) belgi shu telefonga yoziladi; haqiqatan tugagan smena u yergacha yetmaydi va `ended` qoladi |

### Token va yo'l (K3-S5, K3-A6)

| Nima | Qoida |
|---|---|
| Token | `v1.{smena}.{kuryer}.{do'kon}.{qurilma}.{muddat}.{imzo}`, HMAC-SHA256, o'z kaliti (`Tracking\IngestToken`). Ilova uni o'qimaydi; nginx undan faqat smena va kuryer raqamini o'qiydi (tezlik chegarasi). Muddat 24 soat; `/courier/me` har safar yangisini beradi |
| O'tish sharti | Imzo va muddat to'g'ri, ruxsat kaliti bor va kuryer, do'kon, qurilma uchalasi mos. Aks holda bitta javob: 401 `ingest_invalid`, sababi aytilmaydi |
| Umumiy Redis javob bermasa | 503 `geo_unavailable`, hech qachon 401 emas: bizning uzilishimiz telefonni butunlay to'xtatmasin |
| Yo'l | Sessiya, `tenant`, bayroq va `throttle:` yo'q: PostgreSQL'ga so'rov 0 ta (test). `geo` ishchilari shuning uchun PgBouncer hisobiga kirmaydi; bu yo'lga bazani o'qiydigan narsa **qo'shilmaydi** |
| Tana | 16 KB: nginx'da ham, ochilgan holda PHP'da ham (gzip bomba ochilib bo'lmasdan 413). gzip ixtiyoriy. 50 nuqta to'liq maydonlari bilan ≈ 8 KB |
| Ilova javobga qarab | 200: to'plamni unutadi (`accepted` nechta bo'lsa ham). 401 yoki `shift: ended`: to'xtaydi, token va buferni o'chiradi, `/courier/me` ni so'raydi. 413, 422: to'plamni tashlaydi. 429, 503, tarmoq yo'q: nuqtalar qoladi, **odatdagi tezlikda** davom etadi. nginx'ning o'z 429/503 ida `data.reason` yo'q: faqat holat kodiga qaraladi |
| `rev` | Faqat o'qiladi (`peekUser`); noma'lum bo'lsa `null`, ilova uni "o'zgarmadi" deb biladi |

### Telefon rejimlari (K3-A6) — birinchi ochiq savol

`PAUSED` dagi 30 soniyalik `HIGH_ACCURACY` olib tashlanadi. Android hujjati: `HIGH_ACCURACY` GPS'ni yoqadi va batareyani sezilarli yeydi, `BALANCED` GPS'ni juda
kam ishlatadi (Wi-Fi va antennalar); Doze'da `setAndAllowWhileIdle` 9 daqiqada ko'pi bilan bir marta ishlaydi.

| Rejim | Aniqlik | Namuna | Yuborish |
|---|---|---|---|
| Buyurtma bor, harakatda | `HIGH_ACCURACY` | 10 s, 25 m | 30 s yoki 6 nuqta |
| Buyurtma bor, 3 daqiqadan beri joyida | `BALANCED` | 60 s | har 60 s, bo'sh to'plam va `still: true` (yangi nuqta bo'lsa nuqta bilan) |
| Buyurtma yo'q, `track_idle` yoqiq | `BALANCED` | 60 s, 150 m | 120 s |
| O'sha, joyida yoki batareya < 10% | `BALANCED` | 300 s | 300 s |
| Buyurtma yo'q, `track_idle` o'chiq (standart) | joylashuv so'ralmaydi | — | har 300 s bo'sh to'plam |

- Uyg'onish: nuqta to'xtagan joydan `max(50 m, acc)` dan uzoq bo'lsa darhol faol rejim. `BALANCED` nuqta 100 m dan qo'pol bo'lsa yuborilmaydi, lekin uyg'onishga ishlatiladi.
- `still: true` = "oxirgi yuborgan nuqtam hozir ham to'g'ri": server saqlangan nuqtaning vaqtini yangilaydi (joyini emas). Shusiz eshik oldida yoki tirbandlikda turgan
  kuryer 120 soniyada mijoz xaritasidan yo'qolardi. Saqlangan nuqta bo'lmasa (180 s o'tgan) `still` hech narsa yaratmaydi: faqat signal; ilova yangi nuqta oladi.
- `still` telefonning **oxirgi namunasini** aytadi, u 60 s gacha eski (K3-F). Shuning uchun server o'lchangan vaqtni (`m`) yangilangan vaqtdan (`at`) alohida saqlaydi: `still` dan keyingi nuqta o'lchangan
  vaqtidan yangi bo'lsa olinadi, 150 km/soat esa `at` dan bir namuna (`paused.sample_s`) oldindan hisoblanadi. Aks holda yo'lga chiqqan kuryerning birinchi nuqtalari bir daqiqagacha tashlanardi.
- `ManagerSource` (Play xizmatlari yo'q telefon): to'xtaganda `NETWORK_PROVIDER`.
- Faqat taxminiy joylashuvga ruxsat berilgan bo'lsa bu "joylashuv yoqilmagan" (`location_enabled: false`).
- `upload_s` javobda faol rejim tezligi: ilova o'z rejimi va javobdagi sonning **kattasini** oladi.

### Eski nuqtalar va bufer — ikkinchi ochiq savol

Server eski nuqtalarni **qabul qilmaydi**: iz saqlanmaydi, faqat eng yangi nuqta kerak. Shuning uchun 2 000 nuqtali bufer va siyraklash bekor.

| Nima | Qoida |
|---|---|
| Telefon buferi | 50 nuqta (= `max_batch`), to'lsa eng eskisi tushadi. `max_age_s` (300) dan eskisi yuborishdan oldin o'chiriladi |
| Server tashlaydi (rad etmaydi, `accepted` ga kirmaydi) | 300 s dan eski; `acc` > 100 m; saqlangan nuqtadan 150 km/soat dan tez; `mock`; 60 s dan ko'p "kelajakda"; saqlangandan eski |
| Soat farqi | Server har `t` ni (qabul vaqti − `sent_at`) ga suradi: telefon soati noto'g'ri bo'lsa ham yosh to'g'ri. 60 s gacha kelajak = hozir. `t` va `sent_at` bitta soatdan: ilova `t` ni `elapsedRealtimeNanos` dan hisoblaydi (Android: GPS vaqti va tizim soati bir xil bo'lishi kafolatlanmagan), `sent_at` har urinishda yangidan |
| Soxta joylashuv | Nuqta hech kimga ko'rsatilmaydi, signal hisoblanadi. Xodim ro'yxatida `mock_location: true` (kalit faqat shunda bor). Hech kim avtomatik jazolanmaydi |
| Smena boshqa telefonga o'tganda (K3-F) | Eski telefonning yo'ldagi to'plami `ended` oladi va hech narsa yozmaydi (60 s, `courier:over`): yangi telefon nuqtasi ustidan bir marta ham yozilmaydi |
| Smena tugagandan keyin | Kalit o'chgan: 401, nuqta hech qayerga yozilmaydi. Smena tugashi `pos` va `hb` ni ham o'chiradi (S5) |

### Mijoz kuryerni qachon ko'radi (K3-S5, K3-W; C1-W6 ham shu yo'l)

| `state` | Qachon | Kuryer ismi | Nuqta | Taxmin |
|---|---|---|---|---|
| `unavailable` | ilova yoki GPS o'chiq, olib ketish, yetkazish yo'q | — | — | — |
| `waiting` | olib ketilmagan; yo'lda boshqa kuryerga berilgan va u hali olmagan (`handover_pending`); eshikda topshirilmay, do'kon hal qilyapti | — | — | — |
| `delivering` | `picked_up`, kuryerning yo'ldagilari ichida `sequence` eng kichigi | bor | bor; **boshqa mijozning eshigi yaqinida yo'q** (pastda) | bor |
| `delivering_other` | yo'lda, lekin undan oldin boshqa mijoz | bor | **yo'q** (boshqaning manzili ochilardi) | bor, har oldingi mijozga +3 daqiqa |
| `no_signal` | navbat shu mijozniki, nuqta `visible_s` dan eski yoki yo'q | bor | yo'q | yo'q |
| `arrived` | `at_customer`, nuqta yangi (aks holda `no_signal`) | bor | bor; boshqa mijozning eshigi yaqinida yo'q | yo'q |
| `finished` | buyurtma yetkazilgan yoki bekor | — | — | — |

- Nuqta shu yetkazish olib ketilgandan (yoki shu kuryerga o'tgandan) **keyingi** bo'lsa ko'rsatiladi.
- **Boshqa mijozning eshigi hech qachon ko'rinmaydi** (K3-F). Kuryer buyurtmalarni istalgan tartibda topshiradi (`sequence` faqat ko'rsatish uchun), shuning uchun navbatning o'zi yetmaydi: oldingi
  mijoznikidan chiqqan yoki keyingisinikiga oldin borgan kuryerning nuqtasi o'sha odamning uyi edi. Holat rost qoladi (`delivering`, `arrived`), lekin `position` va `pickup` `null`
  (`order.tracking.*.withheld`), sahifa so'zlarni xaritasiz yozadi. Nuqta quyidagilarning birida ushlab qolinadi:
  - shu kuryerning **boshqa har bir buyurtmasi** eshigidan `courier.gps.tracking.door_radius_m` (300 m) ichida. Eshik = buyurtma manzili, `arrived` va `delivered` bosilgan joy.
    **Tugma sumkada nima borligini aytmaydi** (K3-FL): "Oldim" kech, erta yoki soatlab keyin (aloqasiz navbatdan) bosiladi. Shuning uchun hisobga kiradi: kuryerdagi tugamagan hammasi (`offered`,
    `accepted`, `picked_up`, `at_customer`), qo'lidagi ovqat (`cash_held_by`) va **shu smenada** (hamda undan oldingi 30 daqiqada) tugagan yoki undan ketgan hammasi: topshirilgan, topshirilmagan,
    qaytarilgan, bekor, boshqaga berilgan (`reassigned`), do'kon qaytarib olgan (`released`), javobsiz qolgan taklif (`offer_expired`). Undan ketganlari jurnaldan topiladi (qisman indeks
    `delivery_events_left_index`). Kuryerning o'zi rad etgani (`declined`) kirmaydi: u ovqat menda yo'q degan. Smenadan oldin tugagan yoki qaytarilgan ovqat ham kirmaydi;
  - **manzilida nuqta yo'q** buyurtmaning eshigi hamma joyda: u tugamaguncha va tugagach `door_unknown_s` (30 daqiqa) davomida nuqta ko'rsatilmaydi, keyin faqat bosilgan joylari hisoblanadi. Bosilgan
    joyi ham bo'lmasa va ovqati hali qo'lda bo'lsa yoki shu yo'l davomida tugagan bo'lsa, butun yo'l davomida;
  - o'sha buyurtma tugashidan yoki shu buyurtma olib ketilishidan **oldin o'lchangan**: `still` eski joyni yangilaydi, lekin unga yangi ma'no bermaydi.
  O'sha mijozning o'z ikkinchi buyurtmasi hisoblanmaydi. Bir uydagi ikki mijozda xarita uyga yaqinlashganda yo'qoladi: ataylab shunday. Shubha bo'lsa nuqta ko'rsatilmaydi.
  Server bila olmaydigan hol: ikki kuryer hech kimga aytmay sumkasini almashtirsa yoki manzildagi nuqta noto'g'ri bo'lsa. So'rov tarixni o'qimaydi: avval undan ketganlar, keyin har tarmoq o'z indeksidan
  (bitta `OR` ichidagi subselect do'konning hamma yetkazishini o'qitardi).
- `pickup {lat, lng}` (K3-I da qo'shildi): buyurtma chiqqan filialning joyi, **faqat nuqta bilan birga**, aks holda `null` (filialga joy kiritilmagan bo'lsa ham). Sahifa xaritadagi
  do'kon belgisini shundan oladi: bitta nuqta uchun butun menyu (`/catalog?store_id=`) o'qilmaydi. ETag ga kiradi.
- Holat va kuryer hech qachon keshlanmaydi (faqat "bu buyurtma uniki" 60 s): topshirilgan yoki boshqaga berilgan soniyada eski kuryer yo'qoladi.
- Telefon raqami va familiya yo'q. Begona buyurtma 404 `not_found` (do'kon xodimiga ham: unda dispetcher ekrani bor).
- `finished` va `unavailable` da so'rash to'xtaydi. ETag (`If-None-Match`, 304) faqat `age_s` ga bog'liq emas: 304 da yoshni sahifa o'zi sanaydi, `visible_s` dan oshsa nuqtani o'zi yashiradi.
- **Bosim darajasi ETag ichida** (K3-F): bosim kelganda va ketganda har ochiq sahifa bittadan to'liq 200 oladi va `next_poll_s` ni shundan biladi, `waiting` dagisi ham.
- **`position.visible_s`** (K3-F, `position` bilan birga): nuqta necha soniyagacha ko'rsatiladi. Server ham, sahifa ham shu songa qaraydi. Telefonga **oxirgi aytilgan** tezlikdan (`hb.pace`):
  120 + 2 × (`upload_s` − 30), ya'ni 30/60/120/300 da 120/180/300/660: ikki to'plam va sahifaning bir so'rovi. Shuncha turmasa kuryer xaritada goh ko'rinib, goh yo'qolardi. Bosim olinsa telefon buni
  keyingi to'plamida biladi, ungacha eski son turadi. Sahifa javobni `max(120 s, 3 × next_poll_s)` tasdiqlay olmasa «yangilanmadi» deydi.
- `Cache-Control: private, no-cache`. Mijozga 20/daqiqa (keragi 4; rejadagi 6 sahifa yangilanganda yetmasdi); nginx `market` chegarasi (5/s, 20 birdaniga) sig'adi.
- Taxmin: to'g'ri chiziq × 1,3, 20 km/soat, 5 daqiqagacha yuqoriga yaxlitlanadi.

### Signal yo'qolsa (K3-S5)

Rejadagi 180 s va 5 daqiqa buyurtmasiz kuryerga to'g'ri kelmaydi: u 5 daqiqada bir signal beradi, uxlagan telefonda esa 9 daqiqada bir.

| | Buyurtma bor (`accepted` … `at_customer`) | Buyurtma yo'q |
|---|---|---|
| "Onlayn" | 180 s gacha | 720 s gacha |
| Kuryerga `location_lost` pushi | 300 s | 900 s |
| Xodimga xabar (`courierSilent`) | 600 s, bir jimlikda bir marta: yo'ldagilari va hali olib ketilmaganlari (K3-F), "boshqa kuryerga berishingiz mumkin" | — |
| Buyurtma jim turgan kuryerga berilsa (K3-F) | qisqa chegaralar (180/300/600) **qabul qilingan yoki o'tkazilgan paytdan** sanaladi, lekin buyurtmasiz chegaradan (720/900) kech emas: 6 daqiqa jim turgan sog'lom telefon buyurtma berilishi bilan "yo'qolmaydi", 13 daqiqa jimi esa buyurtma bilan "onlayn" bo'lib qolmaydi. Bir nechta buyurtmada eng birinchisi | — |
| `stale` | **hech qachon** (K3-F: `accepted` ham) | 1800 s; qabul qilinmagan taklif boshqa kuryerga o'tadi |

- **Qabul qilingan buyurtma `stale` ni to'xtatadi** (K3-F). Ovqat allaqachon kuryerda, `picked_up` esa telefonda yuborilmay turgan bo'lishi mumkin: aloqasiz olib ketib, topshirib, pulini olgan kuryerning
  buyurtmasi avval boshqaga o'tar, uning uchta amali `not_assigned` bilan qaytar, 50 000 so'm hech qayerga yozilmasdi. `signOut` (`$keepAccepted`) shu sababdan avvalroq shunday qilgan. Smena ochiq
  turadi, do'kon bir marta xabar oladi va buyurtmani o'zi boshqaga beradi; shundan keyingi daqiqada smena yopiladi. Eng ko'p soat (`max_hours`) ham shunday (K3-F2, 5.1).
- **Smenani kim yopadi va qabul qilingan buyurtma nima bo'ladi** (K3-F2 da bittalab tekshirildi). Hech kim tanlamagan yopilishda buyurtma hech qachon olinmaydi:

  | Nima | Qabul qilingan buyurtma |
  |---|---|
  | `stale`, `max` | kuryerda qoladi, smena ochiq turadi |
  | Kuryer chiqdi, hamma joydan chiqdi, o'z telefonini o'chirdi; sessiya muddati o'tdi yoki nusxalangan token topildi | kuryerda qoladi, smena `needs_reassign` |
  | Xodim **kirish telefonini** almashtirdi yoki o'chirdi | K3-F2 dan kuryerda qoladi, `needs_reassign` (avval qaytardi): raqamni almashtirgan odam buyurtma haqida hech narsa demagan |
  | `courier_app` o'chdi | kuryerda qoladi (Mini App'da davom etadi) |
  | `courier_gps` o'chdi, boshqa telefonga ko'chdi | hech narsa: smena davom etadi |
  | Do'kondan chiqarish | tugallanmagan buyurtma bor bo'lsa rad etiladi |
  | Xodim: smenani tugatish, blok, barcha sessiyalarni yopish, qurilmani bekor qilish | qaytadi: odam bilib tanlagan |
  | Kuryerning o'z tugmasi | qaytadi; ilova avval yuborilmagan amallarni jo'natadi |

  Kun oxirida smena yopadigan ish yo'q.
- **Qo'lidagi begona ovqat ham `stale` ni to'xtatadi** (K3-F2, `Delivery::scopeFoodLeftWith`): buyurtma boshqaga o'tgan (yangisi ovqatini tasdiqlagan-tasdiqlamaganidan qat'i nazar), bekor
  bo'lgan yoki **boshqa kuryerning ovqati bilan topshirilgan**, bu kuryernikini esa hali qaytarmagan. «Qaytardim» bosilgach yoki xodim hal qilgach to'xtatmaydi. Yo'qolgan deb yozilgan ovqat
  (`food_gone_at`) hech kimning qo'lida emas. Chegara buyurtmasiz kuryerniki (900 s); xabarda «Ovqati unda qolgan buyurtmalar: #…» deyiladi.
- **Bizning uzilish** (K3-F, `Staff/OurOutage`, `courier.gps.outage`). Edge, tarmoq yoki backend yopiq bo'lib, `scheduler` va `redis-geo` ishlab tursa, hamma kuryer jim. Shuning uchun **hech bir do'konning
  hech bir kuryeri** `after_s` (180 s) dan beri eshitilmagan bo'lsa, avval kimda gap ekani aniqlanadi:
  - kimdir hali o'z sur'ati ichida (buyurtmasiz telefon 5 daqiqada bir gapiradi): hozircha aytib bo'lmaydi. Hech kim eshitilmagan shu daqiqalar hech kimning jimligiga qo'shilmaydi, undan oldingi
    jimlik esa sanaladi;
  - hamma kechikkan va oxirgi eshitilgani bilan **bir paytda** (6 daqiqa ichida) `couriers` (3) yoki undan ko'pi jim bo'lgan: uzilish bizda. Oldinroq o'chgan telefonlar bu hisobga kirmaydi;
  - bir-ikkitasi bo'lsa (kichik tarmoq): **boshqa mijozlar** so'raladi — kassalar `devices.last_seen_at`, sessiyalar `personal_access_tokens.last_used_at`. Kimdir 3 daqiqa ichida o'ta olgan bo'lsa jimlik
    telefonning o'ziniki. Sessiya vaqti 5 daqiqada bir yoziladi, shuncha kutiladi; hech kim o'tolmagan bo'lsa uzilish deb olinadi.
  Uzilishda push ham, xabar ham, `stale` ham yo'q, sanash birinchi telefon eshitilganda noldan boshlanadi. Abadiy emas: birgalikda jim bo'lganlar uchun 6 soat (`max_s`), bir-ikkitasi uchun 1 soat
  (`alone_max_s`), keyin odatdagi sanash.
  **Bir necha daqiqalik uzilish** (K3-FL) buni aniqlashdan oldin tugaydi. Shuning uchun har daqiqada, 2 daqiqadan beri hech kim eshitilmagan bo'lsa va buni telefonlarning o'ziga yo'yib bo'lmasa (3 yoki
  undan ko'pi birga jim, yoki boshqa mijoz ham o'tmayapti), shu oraliq yozib qo'yiladi (`geo:missed`, faqat oxirgisi) va har kimning jimligidan ayriladi: uzilish tugab, birinchi telefon eshitilganda
  qolganlari "yo'qolgan" bo'lmaydi. Rostdan jim telefon bundan bir necha daqiqa kech topiladi, lekin topiladi. **Aytib bo'lmaydigan hol**: faqat joylashuv yo'li yopiq, kassalar ishlayapti va butun tarmoqda smenada bir-ikki kuryer — bu telefonning jimligi deb olinadi.
- **Play tekshiruvchisi** (K3-FL, `Staff/ClosedReviewers`). Tekshiruv sozlamasi o'chirilsa hisob yopiladi (`StaffReview::isClosed`), lekin sessiyasi tugamaydi va smenasini hech kim yopmasdi: kalit turar,
  telefoni kuzatilaverardi. Endi daqiqalik ish (kuzatuv o'chiq bo'lsa besh daqiqalik ish) uni bloklangan hisobdek chiqaradi: smena yopiladi, to'plam 401 oladi, joyi o'chadi, xodim ro'yxatida yo'q. Yo'lda
  ovqati bo'lsa smena `needs_reassign` bo'lib turadi va xodim uni boshqaga beradi.
- `courier:hb:{kuryer}` (`redis-geo`): `{shift, loc, seen, mock, pace}`; `loc` = joylashuv to'plami, `seen` = har kuryer so'rovi, `pace` = telefonga oxirgi aytilgan `upload_s`. Jimlik = `max(loc, seen)` dan beri. TTL 35 daqiqa emas, **24 soat**:
  35 da yo'qolgan yozuv "noma'lum" bilan "30 daqiqa jim" ni farqlab bo'lmas qilardi.
- Yozuv yo'q, `redis-geo` jim yoki `loc` hech qachon bo'lmagan (eski ilova, ruxsat berilmagan) = **noma'lum**: onlayn, push yo'q, `stale` yo'q.
- Yozuv `shift/start` da `location_enabled: true` bilan boshlanadi: ilova birinchi to'plamgacha o'lsa ham jimlik ko'rinadi. Boshqa smenaning yozuvi hisoblanmaydi.
- Push 30 daqiqada ko'pi bilan bir marta. Oflayn kuryer taklif navbatida **oxirida**, chiqarib tashlanmaydi.
- **Bosim** (`geo:pressure`): `upload_s` 30 → 60 → 120 → 300, `next_poll_s` 60. Bosimda buyurtma bor ustunidagi 180/300/600 kamida 3 × `upload_s` ga ko'tariladi (hozirgisi yoki shu telefonga aytilgani, qaysi katta bo'lsa), aks holda
  server o'zi sekinlatgan kuryerlarni "yo'qoldi" derdi.

**Qo'lida do'kon puli bor kuryer:**
- `stale` faqat smenani yopadi. Balans, qarz va qo'ldagi mahsulot o'zgarmaydi, `end_shift_with_cash = block` uni **to'xtatmaydi** (to'siq faqat kuryerning o'z tugmasiga), pul uchun jazo yozilmaydi.
- Yo'lda ovqat bo'lsa smena ochiq qoladi va xodimga xabar boradi. Balansi musbat bo'lsa xabarda "unda do'kon puli bor" deyiladi (summasiz; S5 kitobdan o'qiydi). Hech narsa "yo'qolgan" deb avtomatik belgilanmaydi.
- Smenasi `stale` bilan yopilgan kuryer kassada pulini odatdagidek topshiradi.

### Smenani boshlash

`location_enabled` (ixtiyoriy) `shift/start` ga qo'shildi. Yo'q = noma'lum, **rad etilmaydi** (eski ilova). `false` + do'kon kuzatadi + `tracking_required` → 422 `tracking_required`.

**`tracking_required` standart o'chiq** (K3-F): joylashuvni rad etgan kuryer ham ishlaydi, majburiylikni ega bilib turib yoqadi. Shu paytgacha hech bir ekran uni taklif qilmagan, shuning uchun mavjud
qatorlar ham `false` ga o'tkazildi (`2027_01_14_100100`; orqaga qaytarish faqat standartni qaytaradi: qaysi qatorda `true` bo'lgani saqlanmagan). `tracking_required` va `track_idle` panelning
«Kuryerlar → Sozlamalar» ida, faqat `GET /dispatch/settings` da `courier_gps: true` bo'lsa (do'kon hozir kuzatiladi). Mini App'da kuryer sozlamalari sahifasi yo'q.

### Nima qayerda va qancha turadi

| Nima | Qayerda | Qancha |
|---|---|---|
| Oxirgi nuqta `courier:pos:{kuryer}` | `redis-geo` (diskka yozmaydi, `allkeys-lru`) | `visible_s` + 60 s (odatda 180 s), smena tugashi bilan o'chadi |
| Signal `courier:hb:{kuryer}` | `redis-geo` | 24 soat, smena tugashi bilan o'chadi |
| Ruxsat kaliti `courier:shift:{smena}` | umumiy Redis | 24 soat, smena tugashi bilan o'chadi; Redis shu payt javob bermagan bo'lsa daqiqalik ish topib o'chiradi (K3-F) |
| Yuborilmagan nuqtalar | telefon, ilova ichidagi fayl | 5 daqiqa; to'xtaganda, chiqishda va token eskirganda o'chadi |
| PostgreSQL | **joylashuv to'plamidan hech narsa**. Avvalgidek faqat "keldim" va "topshirdim" nuqtasi | 30 kun |

Koordinata URL'da, jurnalda, xato xabarida (`client-errors` ham), validatsiya javobida, Reverb hodisasida va pushda yo'q. `redis-geo` xatosi buyruqsiz yoziladi. Token faqat `Authorization` da.

### Kim nima quradi

| Qator | Qiladi |
|---|---|
| K3-S5 | Ikki yo'l (501 olinadi, `NOT_BUILT` bo'shaydi, spetsifikatsiya qayta chiqariladi); `me` va `shift/start` da `ingest`, `gps` (`IngestToken::issue`, `Gps::rules`); `tracking_required`; `hb` yozish va o'chirish; push va xabarlar (`CourierNotifier::locationLost`, `courierSilent` tayyor, chaqirilmaydi); `redis-geo` konteyneri; bosim; edge; `app:check-production` da kalit va `redis-geo` tekshiruvi. **Avval**: pastdagi "Ruxsat kaliti va deploy" |
| K3-S5, yopiq papkalarda | `Shifts/ShiftKey` (pastda), `Staff/StaffCouriers::live` (`position`, `last_seen_s`, `online`, `mock_location`), `Staff/StaffDeliveries` (`last_contact_s`), smena ishi (`stale`), `Dispatch` nomzodlar tartibi (oflayn oxirida) |
| K3-A6 | Rejimlar jadvali, bufer 50, `sent_at` har urinishda, `t` ni hisoblash, `still`, gzip, 413/422 da tashlash, `location_enabled`, `gps.paused.sample_s` (yangi maydon), 401 dan keyin `/courier/me` |
| K3-W | Mijoz xaritasi `state` bo'yicha, 304 da yosh; ro'yxatda `last_seen_s`, `mock_location` ("soxta joylashuv yoqilgan") |
| K3-L | nginx 25/s kesishi, handler ≤ 15 ms, `geo` 2 ishchi yetadimi |
| K3-I | e2e; `NOT_BUILT` bo'sh; OPERATIONS 14 va 49 |

**Ruxsat kaliti va deploy (S5 da birinchi ish).** `ShiftKey` keshda (`REDIS_CACHE_DB`) turibdi, `optimize:clear` esa o'sha bazani butunlay tozalaydi. Joylashuv yoqilgach har shunday tozalash hamma
telefonga 401 berib kuzatuvni o'chirardi. Kalit tozalanmaydigan bazaga (`REDIS_DB`, navbat turgan joy) ko'chiriladi, bir versiya ikkalasidan o'qiydi. Ilova esa 401 dan keyin `/courier/me` ni so'raydi: smena ochiq bo'lsa
yangi token bilan davom etadi (Dart tirik bo'lsa).

### Nimani telefonsiz isbotlab bo'ladi

| Telefonsiz (PHPUnit, JVM, e2e, K3-L) | Faqat dala sinovi (K0-T) |
|---|---|
| Token, kalit, 401/413/422/429/503; PostgreSQL ochilmasligi; koordinata sizmasligi | `BALANCED` 60 s da batareya sarfi (soatiga %, ekran o'chiq) |
| Soat surilishi, tashlanadigan nuqtalar, `still`, soxta nuqta | To'xtagandan keyin uyg'onish necha soniya: maqsad ≤ 90 s |
| Mijoz ko'radigan holatlar, ikki buyurtma, qayta biriktirish | Shahar ichida `BALANCED` aniqligi 100 m dan yaxshimi |
| Jimlik chegaralari, push soni, pul bilan `stale` | Doze, Xiaomi/Samsung/Tecno da servis tirikligi va bo'sh to'plamlar oralig'i (720 va 900 s yetadimi) |
| Rejim tanlash qoidalari (`TrackRules`, sof Kotlin) | Batareya tejash rejimi, Android 12 dan eski telefon, faqat taxminiy ruxsat |

Dala sinovi boshqa son ko'rsatsa faqat `config/courier.php` o'zgaradi (`gps` telefonga serverdan boradi); shartnoma emas.

### K3-L natijasi

`scripts/scale-test`, `k3-geo`: haqiqiy nginx, `pools.sh` hovuzlari, PgBouncer va ikkinchi Redis; 1 800 telefon 60 so'rov/s, 100 kuzatuvchi 15 soniyada bir, 9 kassa tinimsiz va
sekundiga 2 ta buyurtma. Yuk bitta yurishda 8 soniyalik juftliklarda yoqib-o'chiriladi, juftliklar solishtiriladi. 2026-12-29, boshqa ishlar bilan band 4 yadroli mashina, 3 yurish (12 juftlik):

| Va'da | Natija |
|---|---|
| nginx 25/s ga kesadi, ortig'i PHP'siz | **Ha.** 25,0/s o'tdi (12 juftlikning 11 tasida); 2 893 ta 429 ning birortasi php-fpm logida yo'q |
| Handler CPU ≤ 15 ms | **Ha.** 9,5–10,2 ms |
| `geo` 2 ishchi yetadimi | **Ha, chegara doirasida**: 26–57% band. Mashina to'liq band bo'lgan bitta juftlikda 93 ta 503 (o'tgani 18/s): o'rtacha vaqt 80 ms dan oshsa ikki ishchi 25/s ga ulgurmaydi |
| Bosim `upload_s` ni oshiradi | **Ha**: 30 → 60 → 300 → 30. `next_poll_s` yangi ochilgan sahifaga 60; 304 olgan sahifaga bu o'lchovda yetmagan edi, **K3-F da tuzatildi** (bosim ETag ichida) |
| Kassa va checkout p95 +10% dan oshmaydi | **Bu yerda hukm qilib bo'lmaydi.** Yuksiz juftliklarning o'zi p95 da 42–103% farq qiladi. Juftliklar medianasi: kassa p95 −3, +33, +19%; checkout p95 +32, +69, +75%, p50 +15, +49, +23%. Checkout uchala yurishda sekinlashgan: ehtimol haqiqiy, sinov serverida birinchi shuni tekshiring |

**Sinov serverida o'lchanadi** (mashina bo'sh, production bilan bir xil yadro soni; ikkinchi do'kondan oldin shart):

```bash
cd scripts/scale-test && export DB_DATABASE=scale_k3
./run.sh S base gen mint
for i in 1 2 3; do LOAD_MAX=0.5 LOAD_WAIT_S=600 ROUNDS=8 ROUND_S=15 ./m2.sh k3_$i k3-geo; done
sed -n '/^geo:/,/^  pressure/p' results/k3_[123].txt
```

1. Kassa va checkout p95: «the quiet rounds differ by» 10% dan kichik bo'lsagina hukm qilinadi; uchala yurishda juftliklar medianasi ≤ +10%. Oshsa: `NGINX_GEO_ALL_RATE` va `FPM_GEO_PRIORITY`.
2. 503 yo'qligi va `geo` ishchilari bandligi (≤ 60%).
3. `courier:signals-sweep` ning vaqti yuzlab ochiq smenada: bu senariyda faqat 100 tasi haqiqiy, o'lchanmadi.
4. Haqiqiy tashqi nginx (TLS) orqali va boshqa mashinadan yuborilganda: bu yerda yuk beruvchi ham shu protsessorda edi.

### Egasidan kerak

1. **Yoqish tartibi** (har qadam qaytariladi): (a) yangi obrazni chiqarish: `geo` puli birinchi so'rovgacha ishchi ochmaydi, hech narsa o'zgarmaydi; (b) S5 dan keyin `redis-geo`;
   (c) `COURIER_INGEST_KEY` (`openssl rand -hex 32`) va `COURIER_GPS_ENABLED=true`; (d) pilot do'konda `courier_gps` bayrog'i.
2. **K0-T dala sinovi** haqiqiy telefonlarda: yuqoridagi o'ng ustun.
3. **Maxfiylik matni**: kuryerga smenada joylashuvi olinishi, mijozga ismi va joyi ko'rinishi (Play talabi va siyosat matni; yurist).
