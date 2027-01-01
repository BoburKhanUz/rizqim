# partner_data

Hamkor ilovasining ma'lumot qatlami (docs/PHASE8_PLAN.md, 7-bo'lim). Flutter'ga bog'liq emas: `dart test`.

Ekranlar bitta obyekt bilan ishlaydi: `PartnerData`. Uning qismlari: `session` (A2), `orders` (A3), `alarms` (A4),
`alertSettings` va `devices` (A2, A4), `clock`. Har qismda `changes` oqimi bor: kelganda qiymatlarni qayta o'qing.

```dart
final PartnerData data = PartnerData.connect(
  baseUrl: AppConfig.apiBaseUrl,
  store: SecureStorageStore(),
  appVersion: AppConfig.fullVersion, // "1.2.0+15": yangilanish darvozasi raqamni shundan oladi
  deviceName: 'Redmi Note 11',
);
await data.start();              // saqlangan kirishni tiklaydi va o'qishni boshlaydi
data.setForeground(true);        // AppLifecycleState bilan; false: taymer to'xtaydi
await data.onPush(message.data); // push yoki uning bosilishi: darhol o'qiydi
```

Bir telefonda bitta `PartnerData` bo'ladi. `data.client` (`RizqimClient`) H0 dagi `HttpPartnerServer` ga ham beriladi:
kirish holati bitta.

## Xatolar

Hamma so'rov bitta `PartnerException` tashlaydi: `failure` (`network`, `server`, `rateLimited`, `unauthorized`,
`sessionEnded`, `refused`, `unexpected`), `reason` (`PartnerRefusal`, noma'lumi `unknown`), `message` (serverning
o'zbekcha matni, javob bo'lmasa bo'sh), `retryAfter`, `errors`. `unexpected`: javobni server emas, Wi-Fi sahifasi bergan
(200 bo'lsa ham). Istisno faqat kirishda:
`AccountSelectionRequiredException` (hisob tanlash) va `InvalidPhoneException` (`rizqim_api` dan).

## A2: kirish, hisob, filial, sozlamalar

```dart
await data.session.sendCode(phone);
try {
  await data.session.verify(phone: phone, code: code, pushToken: token);
} on AccountSelectionRequiredException catch (choice) {
  // ro'yxat: choice.accounts (do'kon, rol, filial)
  await data.session.chooseAccount(choice, userId: picked.userId, pushToken: token);
  // boshqa ekrandan, faqat chipta bilan: session.chooseAccountWith(selectionToken, userId: ..., pushToken: ...)
}

switch (data.session.stage) {
  case SessionStage.signedOut: // session.ended: chiqdi yoki sessiya tugadi
  case SessionStage.starting:  // bootstrap hali kelmagan; session.problem: aloqa yo'q
  case SessionStage.refused:   // session.refusal!.reason: roleNotSupported yoki partnerAppOff
  case SessionStage.ready:     // session.bootstrap!
}

data.session.selectBranch(12);                      // null: hamma filial. Signallar baribir hammasidan
data.session.can(PartnerPermission.ordersCancel);   // tugma ko'rinishi; so'zi serverniki
data.session.update;                                // UpdateNeed.none / available / required
data.session.bootstrap!.silentBranches;             // tayyor telefoni yo'q filiallar: ogohlantirish
await data.session.signOut();                       // shaxsning hamma ma'lumoti xotiradan ketadi

final AlertPreferences p = await data.alertSettings.load();
await data.alertSettings.setMode(12, 'ring', branches: ids); // serverdagi hozirgi ro'yxatning bitta qatori; null: odatdagidek
await data.alertSettings.awayFor(const Duration(hours: 2)); // server soati bilan
await data.alertSettings.back();
// 409: e.reason == PartnerRefusal.lastListener, e.branches: filial nomlari
data.alertSettings.unsure; // o'zgarishning javobi yo'qoldi: keyingi bootstrap'gacha eski qiymatni ko'rsatmang, "noma'lum" deng

final List<PartnerPhone> phones = await data.devices.list(); // phone.isThis
await data.devices.remove(phones.last.uuid);
await data.devices.registerPushToken(token);
```

Push token kirish bilan birga emas, `stage == ready` bo'lgach `registerPushToken` bilan yuboriladi (ilova shunday
qiladi): kassir shu ilovaga kirsa, server unga signal yubormaydi. `session.answered` serverning har bir yaxshi javobidan
keyin keladi: yetib bormagan token shunda qayta yuboriladi.

`required` faqat boshqa ekranlarni yopadi: signal va buyurtmalar ishlayveradi (server hech narsani rad etmaydi).

## A3: buyurtmalar

```dart
data.orders.newOrders;                    // qaror kutayotganlar
data.orders.newElsewhere;                 // filial tanlangan: boshqa filialdagi (yoki filialsiz) yangilar, signali baribir jiringlaydi
data.orders.active;                       // hamma tugamaganlar, yangisi birinchi
data.orders.loaded;                       // false: hali o'qilmagan ("buyurtma yo'q" deb ko'rsatmang); orders.problem
final OrderPage today = await data.orders.history(day: DateTime(2027, 1, 15));
await data.orders.history(day: today.day, cursor: today.nextCursor);
await data.orders.search('ORD');          // raqam boshidan, yozilganidek: 'ORD-1B', 'ord1b', '1b' ham topadi

final OrderWatch watch = data.orders.watch(uuid); // tafsilot ekrani ochiq turganda yangilanib turadi
watch.order;                              // null: hali yo'q yoki topilmadi (watch.missing)
watch.close();

// Qabul: 60 soniya qayta urinadi, natija doim bitta. Ekran qayta ochilsa: data.orders.accepting(uuid)
final AcceptRun run = data.orders.accept(uuid);
final AcceptResult r = await run.result;
switch (r.outcome) {
  case AcceptOutcome.done:       // qabul qilindi
  case AcceptOutcome.byOther:    // r.by?.name: "Ali qabul qildi"
  case AcceptOutcome.cancelled:  // buyurtma bekor bo'lgan (r.status)
  case AcceptOutcome.unknown:    // 60 s javob yo'q: "tekshirilmoqda", keyin orders.order(uuid) aytadi
  case AcceptOutcome.refused:    // r.error!.message
  case AcceptOutcome.signedOut:  // sessiya tugadi
}

// Rad, holat, bekor qilish: bir marta yuboriladi, navbatga qo'yilmaydi
await data.orders.reject(uuid, reason: 'out_of_stock');    // to'langan buyurtmada StateError: cancelPreview + cancel
await data.orders.setStatus(uuid, OrderStatus.preparing);  // tugmalar: order.offered (serverning next_statuses i), u null bo'lsa order.nextSteps
final CancelPreview preview = await data.orders.cancelPreview(uuid);
if (preview.allowed) {
  // preview.text o'zgarishsiz; preview.holdRequired: 2 s bosib turish, keyin held: true
  await data.orders.cancel(preview, reason: preview.reasons.first.value, held: true);
}
// 409: e.reason == PartnerRefusal.stale, e.currentStatus. Ro'yxat o'zi qayta o'qiladi
// cancel preview'dagi pulni ham yuboradi (refund, paid_amount). Pul o'zgargan bo'lsa ham 409, yangi preview javobda:
// preview.renewedBy(e.data) != null: uni ko'rsating va qaytadan so'rang

final List<CourierOption> couriers = await data.orders.couriers(branchId: order.branchId);
await data.orders.assignCourier(uuid, courierId: couriers.first.id);
order.customer?.phone;                    // qo'ng'iroq; diskka va jurnalga yozilmaydi
```

## A4: signal

```dart
data.alarms.open;      // javob kutayotgan signallar, eskisi birinchi
data.alarms.sounding;  // hozir ovoz chiqarishi kerak bo'lganlari: server soati phone_ring_at ga yetgan, o'chirilmagan
data.alarms.changes.listen((_) => data.alarms.sounding.isEmpty ? sound.stop() : sound.start());
data.alarms.allowed;   // false: hisobda orders.manage yo'q, bu yerda signal eshitilmaydi
data.alarms.closed.listen((AlarmClosed c) => alerts.stop(c.alertId)); // boshqa odam javob berdi yoki bekor bo'ldi

alert.kindOf;                        // AlertKind.accept: orders.accept / reject; seen: "Ko'rdim"
await data.alarms.seen(alert);       // AlertAck.by: kim birinchi ko'rgan
await data.alarms.mute(alert);       // shu telefonda darhol jim; server keyinroq bilsa ham

final RingPush? push = RingPush.tryParse(message.data);
switch (data.session.storeOf(push!.storeId)) {
  case OwnStore():               // signal ekrani
  case LinkedStore(:final name): // "Bu buyurtma «name» do'konida": qabul tugmasi yo'q, faqat ovozni o'chirish
  case OtherStore():             // eski hisobdan qolgan push
  case StoreNotKnownYet():       // bootstrap hali kelmagan: ovoz chiqsin, matn umumiy
}

final AlarmTest test = await data.alertSettings.test();  // devices 0: hech bir telefon chalinmaydi
await data.alertSettings.confirmHeard();
await data.alertSettings.sendReceipts(channelEnabled: true, items: items);
data.clock.now();                    // server vaqti; telefon soati bilan solishtirmang
```

## H2-A5: filiallar ("Pauza", ish vaqti) va stop-list

```dart
final StoreBranch b = data.branches.find(12)!;   // data.branches.all, loaded, problem, changes
b.state;                                  // open, offHours, paused, closedByHand (bu yerdan ochib bo'lmaydi)
b.pauseLeft(data.clock.now());            // server vaqti bilan; nol: server bir daqiqa ichida ochadi
b.knowsPause;                             // false: javobda `pause` kaliti yo'q, tugma ham yo'q
await data.branches.pause(12, minutes: 30); // 15, 30, 60, 120; minutes'siz: yopilguncha
await data.branches.resume(12);
await data.branches.setHours(12, const BranchHours(open: '18:00', close: '03:00')); // yoki BranchHours.allDay()

data.stopList.show(12);                   // ekran shu filialni ko'rsatyapti; hide(): o'qish to'xtaydi
data.stopList.entries;                    // kassa qo'yganlari ham; menu: hamma taom va o'lchamlari
await data.stopList.stop(StopSubject.product, dishId, until: until); // until'siz: qo'lda yoqilguncha
await data.stopList.resume(entry);
await data.stopList.showSize(dish, size); // menyu sozlamasida o'chirilgan o'lchamni yoqish
```

Ikkalasi ham `ReadLane` da: signal o'qishidan alohida navbat, 50 soniyadan eski bo'lsa yoki jonli kanal o'zgarish aytsa o'qiladi,
pauza yoki stop vaqti tugaganda esa o'sha lahzada va server uni olib tashlaguncha har 10 soniyada. O'zgarish bir marta
yuboriladi; javobi yo'qolsa `isUnsure` keyingi o'qishgacha `true`. So'rovi o'zgarishdan oldin ketgan javob tashlanadi.

## H2-A6: "Bugun" va SMS

```dart
final TodaySummary t = await data.today.load(branchId: 12); // null: hamma filial; raqamsiz javob xato, bo'sh kun emas
t.revenue;     // "2975000.00": serverning satri, hisoblamang
t.answerTime;  // null: hali hech kim javob bermagan

final DayStory y = await data.today.yesterday(branchId: 12); // "Kechagi kun": kunni server tanlaydi
y.value;           // null: smena ochiq yoki sotuv bo'lmagan (y.state)
y.reasons;         // y.other bilan y.difference ga teng; notanish sabab shu y.other ichida (y.hasNewerReasons)

final SmsSettings s = await data.smsSettings.load(12);
await data.smsSettings.setEnabled(12, value: false);        // hech kimga SMS yo'q, egaga ham
final SmsCode code = await data.smsSettings.sendCode(12, '+998930000009');   // hali hech narsa saqlanmadi
await data.smsSettings.confirm(12, '+998930000009', '111111');
await data.smsSettings.remove(12, s.phones.first);          // o'rnida boshqa raqam bo'lsa, o'chirmaydi
```

`PartnerException.leavesUnsure`: o'zgarish bo'lgan-bo'lmagani noma'lum, qayta o'qing. `SmsSettings.gained(raqam, since: avvalgisi)` raqam
qo'shilganini aytadi. Testda: `server.today`, `server.dayStory.tell(kun, branchId: 12)`, `server.smsSettings.add(12, raqam)`.

## Testlarda

```dart
import 'package:partner_data/testing.dart';

final FakePartnerServer server = FakePartnerServer(); // 7-do'kon, 12-filial, menejer Ali (31)
final PartnerData data = server.data();               // taymersiz; vaqtni server.advance() suradi
await server.signIn(data);                            // yoki sendCode + verify, kod: server.code
final FakeOrder order = server.addOrder();            // signal ochiladi
await data.refresh();
server.offline = true;                                // aloqa yo'q
server.fault('/status', kind: FaultKind.lostAnswer);  // server bajardi, javob yo'qoldi
server.acceptBy(order.uuid, 32);                      // boshqa menejer qabul qildi
```

`FakePartnerServer` HTTP darajasida javob beradi: `rizqim_api` ning tokenlari ham ishlaydi. Uning javoblari haqiqiy
serverniki bilan bir xilligini `partner/mobile/tool/server-check.sh` tekshiradi (bir xil ssenariylar ikkalasida).
`dart test` faqat fake bilan ishlaydi; server o'zgarsa, server-check.sh ni qayta yuriting.
Fixture'larni repozitoriydan o'qiydi, shuning uchun faqat testda. Serversiz demo ilova uchun `DemoPartnerServer` (H0).

## Qoidalar

- **Signal.** Ro'yxat (`GET /staff/alerts`) haqiqat, hodisa va push faqat "o'qi" degani; `alert.closed` ovozni darhol
  to'xtatadi. Eski `version` yangisini bosmaydi, eski so'rovning kechikkan javobi tashlanadi, yopilgan signal qaytmaydi.
- **Birinchi o'qish.** `starting` da avval `bootstrap`, signallar faqat hisob qabul qilingach. `bootstrap` aloqa sababli
  kelmasa, signallar shu telefon avval qabul qilingan bo'lsagina o'qiladi (`wasAdmitted`). Keyingi o'qishlarda signal
  birinchi.
- **Chiqish** (`SignOuts`). Server eshitmagan chiqish xavfsiz xotirada (`partner.sign_outs.v1`) qoladi va ilova ochilganda,
  oldinga chiqqanda yoki yangi kirishdan oldin yetkaziladi; yangi sessiyani hech qachon tugatmaydi. Eshitildi degani
  faqat API'ning 200 javobi yoki refresh'ga "bu sessiya tugagan" (`refresh_reused`, `refresh_invalid`,
  `refresh_expired`) degani: boshqa 4xx ham, telefon soati ham kutayotgan chiqishni o'chirmaydi.
- **O'qish.** Jonli kanal bor: 60 s, yo'q: 15 s (`GET /realtime` aytgan sonlar), ETag bilan, 110 s da bir marta usiz.
  Xatoda 2, 4, 8, 15 s. `Retry-After` signal o'qishini ko'pi bilan shu 15 yoki 60 s ga suradi. Buyurtmalar ro'yxati alohida
  navbatda: u xato bersa ham, osilib qolsa ham keyingi signal o'qishi kutmaydi.
- **Orqa fonda** jonli kanal yopiq (reja 4.2: u yerda push ishlaydi); oldinga qaytganda darhol ochiladi va o'qiladi.
- **Rad javobi** faqat 403: signallarni bo'shatadi, `orders.view` olinsa buyurtmalarni ham. Boshqa 4xx (400, 404, 422, 426)
  hech narsani olib qo'ymaydi, `session.problem` da turadi va ekranda aytiladi.
- **Shaxs ma'lumoti.** Mijoz ismi, telefoni, manzili faqat xotirada. Chiqishda va 401 da hammasi ketadi; qurilmada
  faqat telefonning qurilma raqamlari (hisob raqami bo'yicha uuid) qoladi.
- **401.** Yangilash javobsiz qolsa bu aloqa xatosi, chiqish emas.

## H0 dan qolganlari

`PartnerServer`, `HttpPartnerServer`, `DemoPartnerServer` (avvalgi nomi `FakePartnerServer`), `ReceiptJournal`,
`FieldTestStats`, `TimeFix`, `PhoneClock`, `ServerTime`: dala sinovi ekrani shular bilan ishlaydi.
