# partner/mobile

Hamkor mobil ilovasi: ega va menejer uchun buyurtmalar, signallar va tezkor hisobot.
Qurilishi: 8-bosqich (docs/PHASE8_PLAN.md). Stek: Flutter + Kotlin (Android), umumiy paketlar `packages/dart` dan,
ma'lumot qatlami `packages/partner_data` da. Paket nomi `rizqim_partner`, Android identifikatori `uz.rizqim.partner`.
CI ishi: `partner-app`.

## Hozirgi holat (H0-A)

- **Karkas**: `lib/src/app_config.dart` (`--dart-define`), mavzu, uch til, `services.dart` (DI),
  `registry.dart` + `features/<x>/{l10n,routes}.dart` (har bir xususiyat o'z ikki fayliga yozadi).
- **Signal** (`android/app/src/main/kotlin/uz/rizqim/partner/alert/`): yangi buyurtma pushi Kotlin'da, Dart'siz va
  Flutter dvigatelisiz chaladi, ilova yopiq bo'lsa ham. Qoidalar (`AlertHandler`, `SeenStore`, `ReceiptLog`,
  `AlertPayload`) sof Kotlin: `./gradlew :app:testDebugUnitTest`. Asoslar va faqat telefonda isbotlanadigan narsalar:
  [ALERT_NOTES.md](ALERT_NOTES.md).
- **Signal ovozi**: `android/app/src/main/res/raw/order_alert.wav`, uni `tool/make_ring.py` yasaydi
  (`python3 tool/make_ring.py --check` fayl shu skriptniki ekanini tekshiradi).
- **Dala sinovi ekrani** (reja 4.8): token, kirish, telefon holati, hisob, ulashish. Ikki ovoz yo'li, V1/V2 va
  "Bezovta qilinmasin" tekshiruvi tugmalari hamda to'liq tokenni ulashish faqat
  `RIZQIM_BUILD_LABEL=field-test` bilan yig'ilgan ilovada bor.
- **Vaqt**: telefon soatiga ishonilmaydi; kechikishlar server vaqti bilan tuzatiladi (ALERT_NOTES.md, "Times").
- **Server**: `partner_data` dagi bitta interfeys (`PartnerServer`). `RIZQIM_API_URL` (faqat `https://`) berilmasa
  ilova telefondagi soxta server bilan ishlaydi va buni ekranda aytadi.

## Yig'ish

```
flutter build apk --release --split-per-abi --target-platform android-arm,android-arm64 \
  --dart-define=RIZQIM_API_URL=https://<server>/api \
  --dart-define=FIREBASE_APP_ID=... --dart-define=FIREBASE_API_KEY=... \
  --dart-define=FIREBASE_SENDER_ID=... --dart-define=FIREBASE_PROJECT_ID=... \
  --dart-define=RIZQIM_BUILD_LABEL=field-test --dart-define=RIZQIM_COMMIT=$(git rev-parse --short HEAD)
```

Repozitoriyda Firebase kaliti ham, `google-services.json` ham, imzo kaliti ham yo'q. To'rtta `FIREBASE_*` qiymati
berilmasa push o'chiq, ilova ishlaydi.
