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

## Hozirgi holat (H1-A2)

- **Kirish** (`features/login`): telefon, SMS kod, do'kon tanlovi. **Qobiq** (`shell/`): `ShellGate` sessiya bosqichiga
  qarab kirish, "ilova siz uchun emas", "aloqa yo'q" yoki `ShellPage` ni ko'rsatadi. Sessiyali qobiq faqat
  `RIZQIM_API_URL` berilganda ochiladi (`services.hasData`); aks holda bosh sahifa va dala sinovi.
- **Bo'lim qo'shish**: `shell/tabs.dart` ga bitta qator va `features/<x>/routes.dart` da shu marshrut. Bo'lim sahifasi
  `Scaffold` ochmaydi, uni qobiq beradi. Bo'lim bitta bo'lsa pastki panel ko'rinmaydi.
- **Marshrutlar** `RouteGate` orqali ochiladi: sessiya tugasa ekran yopiladi, eskirgan ilovada `keptWhenOutdated` dan
  boshqa hamma ekran o'rniga "yangilang" chiqadi. Yangi ekran u yerga yozilmaguncha eskirgan ilovada yopiq.
- **Push token** (`shell/session_link.dart`) server hisobni ega yoki menejer deb qabul qilgandan keyingina yuboriladi:
  kassirga signal bir lahza ham chalmaydi. Token serverdan chiqishda va `role_not_supported` da olinadi; ilova do'konda
  o'chirilgan bo'lsa (`partner_app_off`) qoladi: bunday do'konga server signal ochmaydi, ilova qayta yoqilsa telefon
  darhol chaladi. Yuklab bo'lmagan token serverning keyingi yaxshi javoblaridan so'ng, oralig'i 15 soniyadan 5 daqiqagacha
  o'sib, yetguncha qayta yuboriladi (`TokenSync.answered`); ungacha "ilova yopiq bo'lsa, bu telefon chalmaydi" deb turadi.
- **Umumiy qismlar**: `Notice`, `LoadView` (yuklanmoqda, xato, aloqa yo'q), `errorText`, `storeTime` va `momentLabel`
  (do'kon vaqti, telefonniki emas), `openTab`, `signOutByHand`.
- **Ekranlarni ko'rish**: `PARTNER_SHOTS=<papka> flutter test test/shell_shots_test.dart` har ekranni uz va ru, 360x640
  va 412x860 da rasmga oladi.

## Stop-list, ish vaqti, "Pauza" (H2-A5)

- **Stop-list** (`features/stoplist`) qobiqning ikkinchi bo'limi. `ShellTab.permission` bo'lsa, huquqi yo'q odam bo'limni ko'rmaydi
  (`stoplist.manage`). Stop bitta filialniki: "hamma filiallar" tanlangan bo'lsa, avval filial so'raladi.
- **"Pauza"** (`features/hours/pause_bar.dart`, `pause_sheet.dart`): sarlavhadagi tugma har bo'limda ko'rinadi, pauza davomida
  bo'lim ustida qolgan vaqt va "Ochish" turadi. Vaqt server soatidan, nolda "Hozir ochiladi" (server daqiqada bir marta tugatadi).
  Tugma `branches.manage` bilan; huquqsiz odam faqat holatni ko'radi. Javobda `pause` kaliti bo'lmasa tugma yo'q.
- **Ish vaqti** (`/hours`): Sozlamalar ichida, `branches.manage` bilan. Faqat `open_time` va `close_time` yuboriladi
  (kecha-yu kunduz — ikkalasi `00:00`; bo'sh yuborilsa, filial do'kon ish vaqtiga o'tadi).
- **Aloqa yo'q bo'lsa** hech narsa navbatga qo'yilmaydi: "bajarilgani noma'lum" deyiladi, holat o'qilgach haqiqati ko'rsatiladi.
- **Ekranlarni ko'rish**: `PARTNER_SHOTS=<papka> flutter test test/branch_scenes_test.dart`.

## Kuryer puli (K2-M)

- Ilovada **pul amali yo'q** (egasining qarori): pul kassada, panelda, Mini App yoki Telegramda qabul qilinadi. Ilova faqat 409
  `cash_limit` ni tushuntiradi (`orders/order_words.dart`): qaysi kuryer avval qancha topshiradi; kuryer hali biriktirilmagan bo'lsa, summa
  aytilmaydi (u boshqa odam haqida bo'lishi mumkin). 409 `busy` dan keyin o'sha amal o'sha `Idempotency-Key` bilan ketadi.
- Ro'yxat qatori balandligi oldindan hisoblanadi (`orders/order_tile_layout.dart`): sig'magan narsa yangi qatorga o'tadi, kesilmaydi.
  Buyurtma sahifasida katta matnda (`isTight`) xabar tepada, tugmalar ustma-ust turadi.

## "Bugun" va SMS (H2-A6)

- **"Bugun"** (`features/today`): qobiqning ikkinchi bo'limi. `ShellTab.permission` = `reports.view`: huquqsiz odamda bo'lim yo'q. Bo'lim
  ochilgandagina o'qiydi, bir daqiqadan keyin qaytilsa yangilaydi. Pul `exactMoney` bilan, tiyinigacha (`Money` yaxlitlaydi).
- **"Kechagi kun"** (`features/today/yesterday_*.dart`): "Bugun" tepasidagi karta va sahifasi (`/today/yesterday`), `GET /owner/reports/day-story`.
  Karta o'zi yuklanadi: xatosi ko'rsatilmaydi, "Bugun" uni kutmaydi; 403 va 404 da karta yo'q. Ilova bilmaydigan sabab puli "Boshqa sabablar" da,
  yig'indi farqqa teng qoladi. Matnlar panelniki: `day_story_l10n.dart` ni `test/fixtures/day_story_words.json` tekshiradi, uni
  `partner/web` yozadi (`npx vitest run phoneWords -u`). Rasmlar: `test/yesterday_shots_test.dart`.
- **SMS** (`features/alert_settings/sms_*.dart`): Sozlamalar, "Signal" ostida; yo'li `/alert_settings/sms`, filial bo'yicha. O'qish `orders.manage`,
  o'zgartirish `settings.manage`. Raqam qo'shish qoidalari ekransiz `SmsPhoneFlow` da: `confirm` javobi yo'qolsa sozlama qayta o'qiladi,
  o'qilmasa "noma'lum" deyiladi.
- Rasmlar: `PARTNER_SHOTS=<papka> flutter test test/today_sms_layout_test.dart`.

## "Ombor" (kirimni rasmdan kiritish)

- `features/stock`, bo'lim `stock.manage` huquqi va restoranning `stock_photo` bayrog'i bilan (`ShellTab.shown`); eski server yoki yetib
  kelmagan javobda bo'lim yo'q. Qoidalar ekransiz `partner_data` da: `stock/` (sonlar, qatorlar, tuzatishlar) va `StockDesk` (bitta filialning
  ishi: rasmlar, o'qish, tekshirish, kirim, yo'qolgan javob). Ular va so'zlar paneldagi `components/stockphoto` bilan bir xil; so'zlar
  farq qilsa `test/stock_l10n_test.dart` ushlaydi.
- Rasm `features/stock/photos` da: `PhotoSource` (kamera, galereya), kichraytirish, `PaperPhotos` (filialning kirimga
  aylanmagan bitta qog'ozi: tanlash, yuborish, kutish) va u ilova yopilganda turadigan `PhotoTray`.
- Ruxsatlar, telefonda nima qolishi va **haqiqiy telefonda tekshiriladiganlar**: [docs/STOCK_PHOTO.md](../../docs/STOCK_PHOTO.md), 7-bo'lim.
- Rasmlar: `PARTNER_SHOTS=<papka> flutter test test/stock_layout_test.dart`.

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

Reliz (imzo, teg, GitHub ishi, Play): [docs/MOBILE_RELEASE.md](../../docs/MOBILE_RELEASE.md). Ruxsat yoki fon servisi o'zgarsa,
`android/release-manifest.txt` va [docs/PLAY_CONSOLE.md](../../docs/PLAY_CONSOLE.md) ham o'zgaradi.
