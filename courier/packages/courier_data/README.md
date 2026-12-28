# courier_data

Kuryer ilovasining ma'lumot qatlami (Flutter'ga bog'liq emas, `dart test`). Reja: docs/PHASE7_PLAN.md, 7-bo'lim.

Ekranlar faqat `CourierStore` bilan ishlaydi:

```dart
final store = await CourierStore.open(
  api: CourierApi(client),            // RizqimClient
  storage: FileSyncStorage(directory), // jurnal va nusxa shu papkada
  deviceUuid: () => deviceUuid,
  live: PusherCourierLive(pusher),
  onProblem: report,                   // client-errors
);
if (!await store.restore()) { /* kirish ekrani, keyin: */ await store.signIn(); }
store.addListener(rebuild);
```

- **Yetkazish amallari** (`pickedUp`, `arrived`, `delivered`, `failed`, `returned`) avval diskdagi jurnalga yoziladi
  (`fsync`), keyin `POST /courier/sync` ga ketadi. Metod qaytdi = amal saqlandi; xato otdi = amal yo'q, qayta bosiladi.
  Kod ekrani server javobini `settled(action)` bilan kutadi (`null` = javob yo'q, amal navbatda). Rad etilganlar
  `issues` da, ko'rilgach `acknowledgeIssue`.
- **Boshqa mazmun bilan qayta bosish** (masalan, boshqa kod): amal hali so'rovga qo'yilmagan bo'lsa mazmuni almashadi,
  aks holda `ActionAlreadySentException`: birinchi bosishning javobi kutiladi. Joylashuv va qo'ng'iroqlar soni farqi
  boshqa mazmun emas.
- **`offline` belgisi**: birinchi urinishi yakuniy javobsiz tugagan amal (aloqa yo'q, 5xx, 429, hech kim yubormayapti)
  jurnalda belgilanadi va shundan keyin `offline: true` bilan ketadi. Urinishlar orasida faqat shu belgi o'zgaradi
  (`false` → `true`). Server birinchi urinishni saqlagan bo'lsa saqlangan javobi qabul qilinadi; faqat onlayn beriladigan
  rad (`code_invalid`, `code_locked`, `confirmation_required`, `cash_limit`) offline amal sifatida bir marta qayta hal
  qilinadi (reja 7.2). 5xx, 429 va "bu
  jarayonda hali muvaffaqiyatli so'rov yo'q" ham aloqa yo'q hisoblanadi (`store.online == false`). Sababi
  `store.unanswered` da: `network` = aloqa yo'q, boshqasi = server javob bermayapti.
- **422**: amalni faqat hamma xato kaliti `ops.` bilan boshlansa yopadi (kuryer ko'rguncha kiritgani saqlanadi). Boshqa
  422 da yuboruvchi to'xtaydi (`SenderHalt.refused`), jurnal butun qoladi, o'zi va keyingi ochilishda qayta urinadi.
- **`restore()` dan keyin** (`SenderHalt.unconfirmed`) amallar qabul qilinadi va ko'rinadi, lekin birinchi
  `GET /courier/me` jurnal egasini aytmaguncha yuborilmaydi. 426 javobida `data.courier: {id, store_id}` bo'lsa, u ham
  egani aytadi.
- **Jurnal bitta ochuvchiniki**: ikkinchi `CourierStore.open` `JournalInUseException` otadi va hech narsani
  o'zgartirmaydi. `dispose()` bo'shatadi; o'ldirilgan jarayon to'sib qolmaydi.
- **`accept`, `decline`, `startShift`, `endShift`** faqat onlayn, `CourierApiException` otadi (`reason`, `message`).
- **Chiqish**: avval `signOutCheck`, keyin `store.signOut()`, keyin `client.auth.signOutUser()`. Jurnal qoladi va o'sha
  kuryer qaytganda ketadi; mijoz ma'lumoti o'chadi. Jurnalda ism, telefon, manzil yo'q; kod va izoh faqat amal
  kutayotganda turadi (chiqishdan keyin ham). 403 `courier_app_off` / `not_courier` da va ro'yxatdan chiqqan yetkazishda
  ham mijoz ma'lumoti o'chadi, jurnal qoladi. `session == expired` bo'lsa kirish ekrani ochiladi.
- **Push** (`data.event`) `onPush` ga, ilova holati `setForeground` ga beriladi. Fonda jonli kanal yopiq va
  faqat push o'qiydi; navbat yuborilaveradi.

`package:courier_data/testing.dart` da `FakeCourierServer` (kontrakt fiksturalaridan javob beradi, xatolarni
ssenariy bilan chiqaradi): ekran testlari ham shu bilan yoziladi. Uning qoidalari haqiqiy serverniki bilan bir xilligini
`courier/tool/server-check.sh` tekshiradi (`test_server/`, `test/support/server_scenarios.dart`).

`test/random_test.dart`: tasodifiy kunlar, urug'lar ro'yxati qat'iy; xato urug' va qadamni aytadi.
