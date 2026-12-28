# Kuryer ilovasi: qisqa yo'l-yo'riq

Dasturchi va jamoa uchun. Yoqish, kundalik ish, o'chirish — [OPERATIONS.md](OPERATIONS.md), 49. Yo'llar — [API.md](API.md),
"Kuryer ilovasi". Qarorlar va sabablari — [PHASE7_PLAN.md](PHASE7_PLAN.md). Yig'ish — [courier/README.md](../courier/README.md).
Telefon sinovi — [COURIER_FIELD_TEST.md](COURIER_FIELD_TEST.md).

## Qismlar

| Qism | Joy |
|---|---|
| Server | `backend/app/Domain/Courier`, yo'llar `routes/api_courier.php` (kuryer), `routes/api_dispatch.php` (xodim) |
| Ilova | `courier/`; ma'lumot qatlami `courier/packages/courier_data` (Flutter'siz) |
| Xodim ekranlari | `partner/web` «Kuryerlar», Mini App `StaffOrderDetail` va `CourierDashboard`; umumiy kod `packages/ts/staff` |
| Shartnoma | `packages/api-spec/fixtures/courier/*.json`: server testlari ham, ilovaning soxta serveri ham shundan o'qiydi |

## Yodda tutiladigan qoidalar

- **Buyurtma birinchi.** `deliveries` qatori `OrderStatusService` ga ergashadi, o'zi buyurtmani haydamaydi. Mini App, kassa va
  Telegram'dan qilingan o'zgarish ham shu yo'ldan o'tadi.
- **Ilova amalni avval telefonga yozadi**, keyin `POST /courier/sync` ga yuboradi. Har amal o'z `op_id` si bilan bir marta qo'llanadi.
- **Jurnal kuryerga bog'liq.** Sessiya tugasa (401) mijoz ma'lumoti o'chadi, yuborilmagan amallar qoladi va faqat o'sha kuryer
  qayta kirganda ketadi.
- **Jonli kanal faqat "qayta o'qi" deydi.** Kanal bo'lmasa ham hammasi ishlaydi, faqat 15 soniyagacha kech.
- **Kod** faqat uni ko'ra oladigan mijozdan so'raladi (`DeliveryConfirmation::modeFor`), saqlanmaydi, kuryerga yuborilmaydi.
- **Yo'qolgan yangilash javobi**: kuryer telefoni eski refresh tokenni 3 kun ichida, ko'pi bilan 10 marta takrorlay oladi, agar
  yangi juftlikning hech biri ishlatilmagan bo'lsa ([AUTH.md](AUTH.md)). Soxta server ham shu qoidada.
- **Smena telefondagi oxirgi sessiya bilan tugaydi** (chiqish, sessiyani yopish, muddat): `CourierSignOut::session()`, so'rovsiz
  tugaganini `courier:shifts-sweep` topadi. Xodimning ishisiz tugagan sessiya kuryerdan faqat javobsiz taklifni oladi: qabul
  qilingan yoki yo'ldagi buyurtma bo'lsa smena `needs_reassign` bo'lib kutadi. Xodimning ishi (blok, barcha sessiyalarni yopish,
  qurilmani bekor qilish) qabul qilinganini ham qaytaradi. Soxta server ham shunday (`FakeCourierServer._signOut`).
- **To'xtab turgan smena o'sha telefonda davom etadi**: kuryer qayta kirib «Smenani davom ettirish»ni bosadi, bu odatdagi
  `shift/start` (belgi olinadi, yangi takliflar keladi). Blokni bu chetlab o'tmaydi: bloklangan hisob kira olmaydi (403
  `account_blocked`), eski tokeni 401. Qurilmasi bekor qilingan telefon server uchun yangi: smena `takeover` bilan ko'chadi.
- **Xodim izohi `audit_logs` ga yozilmaydi**: u yerdan hech narsa o'chmaydi. Joyi: muammo qatori yoki yetkazish jurnali (`note`).
- **Hisob o'chirilganda** mijozning joyi, xabari va izohlari yetkazish qatorlaridan ketadi, navbatchilik va pul qatorlari qoladi
  (`App\Domain\Account\Deletion\ErasureInventory`). Yangi ustun shu ro'yxatga yozilmasa test yiqiladi.
- **Hisob yopilmaguncha** (balans nol emas, topshirilgan, lekin hali yozilmagan naqd ham balansda sanaladi; yoki qo'lida mahsulot bor) kuryer xodimlardan chiqarilmaydi: 409
  `courier_has_cash`, bayroq o'chiq bo'lsa ham. Qo'lida mahsulot bo'lsa avval u nima bo'lgani belgilanadi (qaytdi yoki yo'qoldi), keyin
  hisob yopiladi. Ilova o'chiq do'konda eski usulda tugagan buyurtma o'chirish paytida o'zi tenglashadi (`StoreSwitchedOff::catchUp`). Bloklash mumkin. Hisobini o'chirishni so'rasa: do'kon qarz bo'lsa to'languncha,
  kuryer qarz bo'lsa do'kon egasiga xabardan 30 kun kutiladi (`App\Domain\Courier\Staff\OpenCash`, `AccountEraser`).

- **Topshirish paytida yozilmay qolgan pul va daromadni** `courier:cash-retry` (10 daqiqada) keyin yozadi. Daromad olib ketish paytidagi
  qoida va topshirilgan kun bilan, bir marta. Smena hali ochiq bo'lsa uning yig'indisiga ham qo'shiladi; tugagan smenaning yig'indisi
  o'zgarmaydi, daromad yetkazishda va «Daromad»ning o'sha kunida ko'rinadi (`RetryCourierEarnings`).

## Tekshiruvlar

| Buyruq | Nima |
|---|---|
| `php artisan test tests/Feature/Courier` | server |
| `(cd courier && flutter test)`, `(cd courier/packages/courier_data && dart test)` | ilova va ma'lumot qatlami |
| `courier/tool/server-check.sh` | har senariy haqiqiy va soxta serverda: javoblar bir xil bo'lishi shart |
| `scripts/courier-e2e.sh` | `e2e/courier`: mijoz, do'kon, ilova, Reverb va Mini App bitta kunda |

Server javobi o'zgarsa: fikstura, `FakeCourierServer` va `server_scenarios.dart` birga o'zgaradi.

## O'chirish tartibi

Yangi biriktirishni to'xtatish → yo'ldagilarni tugatish → kuryerlar hisobini yopish → bayroqni o'chirish → `courier:reconcile` (avval ko'rish, keyin `--apply`).
To'liq: [OPERATIONS.md](OPERATIONS.md), 49.4.
