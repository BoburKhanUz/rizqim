# courier

Kuryer ilovasi (Android): smena, push, fon joylashuvi, navigatsiya, topshirishni tasdiqlash, naqd pul va daromad.
Reja: [docs/PHASE7_PLAN.md](../docs/PHASE7_PLAN.md). Stek: Flutter, umumiy paketlar `packages/dart` dan, ma'lumot qatlami
`packages/courier_data` da. Paket nomi `rizqim_courier`, Android identifikatori `uz.rizqim.courier`.

Hozir (K1): kirish, smena, buyurtmalar (taklif, qabul, olib ketish, topshirish, yetkazib bo'lmagan holat), joylashuv servisi va
dala sinovi ekrani. Naqd pul va daromad K2, xaritada ko'rsatish K3. Umumiy qoidalar: [docs/COURIER.md](../docs/COURIER.md),
do'konga yoqish va o'chirish: [docs/OPERATIONS.md](../docs/OPERATIONS.md), 49.

## Tuzilishi

| Joy | Nima |
|---|---|
| `lib/main.dart`, `lib/src/app.dart` | Ishga tushish, mavzu, uch til, yo'nalishlar |
| `lib/src/app_config.dart` | `--dart-define` sozlamalari, versiya (`pubspec.yaml` bilan bir xil: `scripts/check-app-versions.sh`) |
| `lib/src/registry.dart` | Xususiyatlar reyestri: har xususiyat `features/<x>/l10n.dart` va `routes.dart` orqali qo'shiladi |
| `lib/src/l10n/` | uz/ru/en Dart jadvallari (`context.tr.t('shift.start')`), server rad kodlari `reason.<kod>` |
| `lib/src/platform/` | Joylashuv servisi kanali (`LocationTracker`), ruxsatlar, push darvozasi; har birining soxta nusxasi bor |
| `lib/src/errors/` | Xato yig'gich (POS dagining nusxasi, `POST /v1/client-errors`) |
| `lib/src/features/field_test/` | Dala sinovi ekrani (reja 3.1) |
| `android/app/src/main/kotlin/uz/rizqim/courier/` | Kotlin joylashuv servisi; `track/` paketi Android'ga bog'liq emas va JVM'da sinaladi |
| `packages/courier_data/` | Ma'lumot qatlami (Flutter'siz, `dart test`) |
| `tool/server-check.sh` | Ma'lumot qatlami haqiqiy server (Laravel) bilan: pastdagi bo'lim |
| `tool/check-apk-size.sh` | Reliz APK hajmi chegarasi (25 MB) |

Yangi xususiyat: `features/<nom>/` ichida `l10n.dart` (kalitlar `<nom>.` bilan boshlanadi) va `routes.dart`
(nomlar `/<nom>` bilan boshlanadi) to'ldiriladi. Reyestr fayliga faqat xususiyat qo'shilganda tegiladi. Yangi paket
qo'shilmaydi: 7A ning hamma paketi `pubspec.yaml` da e'lon qilingan va `pubspec.lock` muzlatilgan.

## Ishga tushirish

```bash
flutter run --dart-define=RIZQIM_API_URL=https://staging.example.uz/api
```

| `--dart-define` | Nima |
|---|---|
| `RIZQIM_API_URL` | Backend manzili, `/api` bilan tugaydi |
| `RIZQIM_REVERB_KEY`, `RIZQIM_REVERB_URL`, `RIZQIM_REVERB_ORIGIN` | Real-time; kalit bo'sh bo'lsa ekranlar so'rov bilan yangilanadi |
| `FIREBASE_APP_ID`, `FIREBASE_API_KEY`, `FIREBASE_SENDER_ID`, `FIREBASE_PROJECT_ID` | Push. To'rttasi ham berilmasa push o'chiq, ilova ishlaydi |
| `RIZQIM_FIELD_TEST_URL` | Dala sinovi so'rov yuboradigan ochiq sog'liq manzili (bo'sh: `<API>/v1/health`) |

Firebase: repozitoriyda `google-services.json` ham, kalit ham yo'q. To'rtta qiymat Firebase konsolidagi
`google-services.json` dan olinadi (`mobilesdk_app_id`, `current_key`, `project_number`, `project_id`) va yig'ish
paytida beriladi; `android/app/build.gradle.kts` ularni Android resurslariga ham aylantiradi (ilova yopiq paytda
kelgan push uchun).

Imzo: `android/key.properties` (gitda yo'q) bo'lsa reliz shu kalit bilan imzolanadi, bo'lmasa debug kaliti bilan. Reliz (teg,
GitHub ishi, Play): [docs/MOBILE_RELEASE.md](../docs/MOBILE_RELEASE.md). Ruxsat yoki fon servisi o'zgarsa,
`android/release-manifest.txt` va [docs/PLAY_CONSOLE.md](../docs/PLAY_CONSOLE.md) ham o'zgaradi.

## Tekshirish

```bash
flutter analyze && flutter test                              # ilova
(cd packages/courier_data && dart test)                      # ma'lumot qatlami
tool/server-check.sh                                         # o'sha qatlam haqiqiy serverda (1-2 daqiqa)
bash tool/check-apk-size_test.sh                             # hajm chegarasi testi
(cd android && ./gradlew :app:testDebugUnitTest)             # Kotlin qoidalari (Android SDK kerak; CI da ishlaydi)
flutter build apk --release --split-per-abi --target-platform android-arm,android-arm64
bash tool/check-apk-size.sh build/app/outputs/flutter-apk    # 25 MB dan katta bo'lsa qizil
```

Android SDK: `compileSdk 37` (androidx.core 1.19 talabi), `targetSdk 36`, `minSdk 26`. CI ishi: `courier-android`
(`.github/workflows/ci.yml`), POS ilovalari yig'ilishidan alohida.

## Haqiqiy server bilan tekshiruv

`tool/server-check.sh` bo'sh bazada Laravel'ni ishga tushiradi, SMS'dagi kod bilan kiradi va kuryer kunini hamda undagi
nosozliklarni haydaydi: token yangilanishi, yo'qolgan javob, aloqasiz to'plam, boshqa kuryerga o'tkazish, bekor qilish,
ikkinchi telefon, o'chirilgan do'kon, eskirgan ilova. Har ssenariy (`packages/courier_data/test/support/
server_scenarios.dart`) ikki marta yuradi: haqiqiy serverda va `FakeCourierServer` da; javoblar bir xil bo'lishi shart.
Soxta server oddiy `dart test` da ham shu ssenariylardan o'tadi.

Kerak: PHP (`pdo_pgsql`), backendda `composer install`, Dart, `psql`, `curl`, Postgres. Redis va navbat kerak emas.
Sozlamalar fayl boshida (`COURIER_CHECK_*`). Baza **tozalanadi**: nomida `e2e` yoki `testing` bo'lishi shart. Kalitlar
har safar yangi yasaladi va hech qayerga yozilmaydi. Bitta ssenariy: `tool/server-check.sh -- --name takeover`; ikkala
serverning javoblarini ko'rish: `COURIER_CHECK_SHOW=1`.

Butun stek (Reverb, do'kon tomoni va Mini App bilan) bitta kuryer kunida: `scripts/courier-e2e.sh`, senariylar `e2e/courier` da.

## Skrinshot

Mijoz yoki pul ko'rinadigan ekran `routes.dart` da `private: true` bilan yoziladi: ochiq turganida (ustida boshqa ekran
bo'lsa ham) skrinshot, ekran yozuvi va oxirgi ilovalar ro'yxatidagi rasm yopiq (`FLAG_SECURE`).

## Joylashuv servisi

`LocationService`: `foregroundServiceType="location"`, `START_NOT_STICKY`, faqat ilova ko'rinib turganda boshlanadi;
ilova surib tashlansa ham ishlaydi; tizim o'ldirsa, ilova ochilganda o'zi qaytadi. Fon joylashuvi ruxsati
(`ACCESS_BACKGROUND_LOCATION`) so'ralmaydi.

Smena bilan bog'laydigan joy: `lib/src/platform/location_shift.dart` (`ShiftLocation`). Rejimlar va javob kodlari `track/TrackRules.kt` da,
vaqt bo'yicha yurishi `track/TrackMachine.kt` da, 50 nuqtali bufer `track/PointBuffer.kt` da: hammasi sof Kotlin, JVM testlari bilan. Sonlar serverdan
(`gps`) keladi, telefondagi chegaralar `track/TrackSettings.kt` da. To'liq qoidalar: `docs/COURIER.md`, «Kuryer joylashuvi».

## Dala sinovi (K0-T)

Sinovchi uchun qadam-baqadam qo'llanma: `docs/COURIER_FIELD_TEST.md`.

Bosh ekran → "Dala sinovi". Sinov va urinish (1: zavod sozlamalari, 2: sozlashdan keyin) tanlanadi, "Boshlash"
bosiladi. Servis o'lchaydi va jurnalga yozadi (koordinatasiz: faqat vaqt va aniqlik); ekran har qatorni yashil yoki
qizil ko'rsatadi; "Natijani ulashish" natijani matn qilib beradi. Chegaralar: reja 3.1 jadvali
(`features/field_test/field_test_stats.dart`, `FieldLimits`).

- **Sinov APK'si.** Sinov faqat `https://` manzil bilan boshlanadi (ochiq HTTP Android'da to'silgan). Oddiy
  yig'ilishda manzil yo'q, shuning uchun CI ikkinchi juft APK yig'adi: `--dart-define=RIZQIM_API_URL=…`,
  `RIZQIM_BUILD_LABEL=field-test`, `RIZQIM_COMMIT=<qisqa xesh>`; artefakt nomi `rizqim-kuryer-field-test-apk`.
  Yorliq va commit bosh ekranda, sinov ekranida va ulashilgan natijada ko'rinadi.
- **Jurnal o'z sinovini biladi.** `S;t;start;<sinov>;<urinish>` qatori: jadval doim shu sinov uchun hisoblanadi,
  ekranda keyin nima tanlangani ta'sir qilmaydi. Boshqa `S` qatorlari: `stop`, `refused`, `task_removed` (ilova
  surib tashlandi, servis tirik), `resume` (servis o'lgan edi, ilova ochilganda qaytdi), `alive` (ilova ochildi,
  servis tirik ekan), `expired` (6 soatdan keyin o'zi to'xtadi). `B` qatorida ekran yoniq-o'chiqligi ham bor.
  `G;t;<rejim>`: rejim almashdi; `C;t;<aniqlik>`: xaritaga yaramaydigan qo'pol o'lchov (nuqta emas). Ikkalasi natijada
  `regimes:` va `paused fixes:` qatorlari bo'lib chiqadi, baholanmaydi.
- **Faqat sinov vaqti hisoblanadi**: `[boshlanish, boshlanish + davomiylik]`; "surib tashlash" sinovida vaqt
  `task_removed` dan sanaladi. Yurish sinovlarida servis faol rejimdan chiqmaydi (`keepActive`).
