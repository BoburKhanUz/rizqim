# K2 rejasi: kuryer naqdi, ishonch limiti, qarz va daromad — kod bilan solishtirilgan

Asos: `docs/PHASE7_PLAN.md` (5.3, 5.4, 5.5, 6, 7, "K2", ilova A), `docs/PHASE8_PLAN.md` (H2), `docs/PHASE9_PLAN.md`.
**Bu hujjat `docs/PHASE7_PLAN.md` ning K2 matnini farq qilgan joyda almashtiradi.** Kod yozilgandagi farqlar: "S0 da topilgan farqlar"
bo'limi (oxirida); u 1–4-bo'limlar matnidan ustun.

Daraxt: `.claude/worktrees/courier-merge`, `fa8b8bfb` (K1, H0, H1 merge bo'lgan). Yo'llar `backend/` ga nisbatan, boshqasi
to'liq yozilgan. Faqat o'qildi; hech narsa o'zgartirilmadi.

Belgilar: **[T]** kodda o'qib tekshirildi (fayl:satr); **[F]** faraz, S0 da tekshiriladi. "o'zgarmaydi" = reja to'g'ri.

Egasining qat'iy qarorlari (muhokama qilinmaydi): limit (`cash_limit` 0 = olishdan oldin to'laydi); kamomad kuryer qarzi;
yetkazilmagan oldindan to'langan buyurtma to'liq qaytadi; komissiya 10% (RIZQIM kuryeri, o'z yetkazish, olib ketish);
pul faqat kassada yoki do'kon menejerida olinadi; kassadagi to'lov, yopish, chek, smena, qaytarim hech qachon
to'silmaydi; `courier_app` bayrog'isiz hammasi o'chiq.

---

## 1. Rejaning kodga mos kelmaydigan joylari

| # | Rejadagi joy | Kod hozir nima qiladi | Tuzatish |
|---|---|---|---|
| 1 | 5.4 "Topshirish": `cash_held_*` faqat `collected` yozilgach bo'shaydi; `collected` `cash_held_amount` dan o'qiladi | **[T]** `deliver()` `cash_held_by/amount` ni darhol `null` qiladi va `cash_to_collect` ni qayta yozadi (`Deliveries/CourierDeliveryTracker.php:313-316`) | Yozuv summasi qatordagi `cash_to_collect` va `pay_mode` dan olinadi (ikkalasi `delivered` da qotgan). `cash_held_*` ni ushlab turish kerak emas: H dan chiqish va `collected` bitta tranzaksiyada. Yozuv yiqilsa (savepoint) qatorda `cash_booking = 'due'` qoladi (2.1), H esa `due` qatorlarni ham sanaydi: `H = Σ cash_held_amount + Σ (due qatorlarning kutilayotgan summasi)` |
| 2 | K2-S3: `cash_started_at` (`courier_settings`), "puli yozilmagan" = `state = delivered AND cash_booked_at IS NULL AND completed_at >= cash_started_at` | **[T]** Indeks `deliveries_cash_unbooked_index` K1 ning hamma topshirilgan qatorini abadiy ushlaydi (`…100100_create_courier_wave_k1_tables.php:226`). **[T]** Bayroq o'chiq paytda tugagan buyurtma qatori keyin `DeliveryAdoption::close` bilan yopiladi va `completed_at = now()` (yopilgan payt, topshirilgan payt emas) oladi (`Deliveries/DeliveryAdoption.php:125`): vaqt bo'yicha filtr ularni **yozib yuboradi** | `cash_started_at` **qo'shilmaydi**. O'rniga `deliveries.cash_booking` (`due`/`booked`/`review`, null = yozilmaydi). `due` ni faqat `CourierDeliveryTracker::deliver` (bayroq yoqiq, jonli yo'l) qo'yadi; `DeliveryAdoption::close` naqd pozitsiyasi bor qatorga `review` qo'yadi va `cash_unsettled` muammosini ochadi (odam hal qiladi, avtomatik yozuv yo'q). Eski indeks o'chiriladi, yangisi `WHERE cash_booking = 'due'`. K2 dan oldingi qatorlar null: hech qachon yozilmaydi, indeksda yo'q |
| 3 | 5.4 limit tekshiruvi `guard()` da, hisob qulfi ostida | **[T]** `guard()` shartnomasi: hech narsa yozmaydi, chunki `OrderStatusService::deliveryRefuses` uni tranzaksiyasiz va qulfsiz chaqiradi (`Contracts/DeliveryTracker.php:33-38`, `Services/Order/OrderStatusService.php:466-479`); hamkor ilovasi shundan tugma chiqaradi (`Domain/Partner/Orders/NextStatuses.php:61`) | `options.staff_request` bo'lsa `guard()` `cash_limit` ni **tekshirmaydi** (aks holda hamkor ilovasida "Yo'lga chiqdi" tugmasi yo'qoladi va xodim "N so'm to'lashi kerak" ni ko'rmaydi). Haqiqiy tekshiruv faqat `transition` ichida: hisob qatori `INSERT … ON CONFLICT DO NOTHING` + `FOR NO KEY UPDATE`. `guard()` izohi shunga moslab yangilanadi (S0) |
| 4 | 5.4: har olib ketish `transition` orqali o'tadi | **[T]** Yo'lda qayta biriktirilgan kuryerning tasdig'i `transition` emas: `DeliveryMoves::takeOver` (`Deliveries/DeliveryMoves.php:154-163`), `CourierSync::pickedUp` (`Sync/CourierSync.php:421-427`) va to'ldirilgan qadam `confirmHandover` (`:521-526`). Bekor buyurtmaga kech olib ketish ham: `tookCancelledFood` (`DeliveryMoves.php:168-173`). `guard()` ularni ko'rmaydi | Limit va `cash_held_*` ko'chishi `CourierCashBook` shartnomasi orqali (2.4) **beshta** joydan chaqiriladi: `pickUp`, `takeOver`, `tookCancelledFood`, `DeliveryAdoption::away/take`, `confirmReturn`. Ro'yxat yopiq: `cash_held_by` ni yozadigan har joy testda sanaladi (I-3) |
| 5 | K2-S3 fayl maydoni: `app/Domain/Courier/Cash` + ikki kassa fayli | **[T]** `cash_held_*` ni K1 ning 6 fayli yozadi (`CourierDeliveryTracker`, `DeliveryMoves`, `DeliveryAdoption`, `DeliveryWriter::goodsWith`, `StaffDeliveries::returned` — `lost` 422 qaytaradi `:192-194`, `StaffIssues` — `cash_kept/cash_returned` faqat muammoni yopadi `:66-104`); `me.cash = null` `Http/Controllers/CourierController.php:117`; `due_at_pickup` `DeliveryPresenter.php:~101` | S0 `CourierCashBook` interfeysi, `NullCashBook` va **hamma chaqiruv nuqtasini** K1 fayllariga qo'yadi; S3 faqat `Cash/**` va bitta `bind` satri. Shunda K1 fayllariga to'lqinda bitta agent (S0) tegadi |
| 6 | 7-bo'lim: `/pos/courier-cash/*` — `auth:device` + PIN | **[T]** Kassa pul yo'llari `auth:sanctum, staff.store, tenant, throttle:api` (PIN sessiya tokeni), `auth:device` faqat chop navbatida (`routes/api_pos_billing.php:18, 60`) | Guruh: `auth:sanctum, staff.store, tenant, feature:courier_app, throttle:api` + `permission:pos.cash_in_out` + mavjud `$idempotent(...)`. Javoblar kassa konvertida (`PosActionException`), `courier.envelope` emas |
| 7 | K2-S0: kassa bootstrap'i uchun `app/Domain/Pos/Setup` (bitta maydon) | **[T]** `PosBootstrapContributor` bor: bo'lim `Setup` ga tegmasdan qo'shiladi (`Domain/Pos/Setup/PosBootstrapContributor.php`) | `features.courier_app` ni `Domain/Courier/Cash/PosFeaturesSection.php` beradi; `Domain/Pos/Setup` ga tegilmaydi |
| 8 | 6: `cash_movements` toifasi `courier`; `addMovement` dagi `payroll` taqiqi kengayadi; "oflayn kassa navbati `courier` toifasini rad etadi" | **[T]** `addMovement` toifani `categories()` ro'yxati bilan tekshiradi (`Domain/Pos/Shifts/ShiftService.php:192-197`); `movement()` xususiy (`:559`). **[T]** Oflayn navbatda kassa harakati amali umuman yo'q (`Domain/Pos/Sync/PosSyncOperationType.php:18-35`) | `courier` `categories()` ga **qo'shilmaydi**: qo'lda yozish o'zi 422 `movement_category_invalid`. Yangi ochiq metod `ShiftService::recordCourier(shift, type, amount, user, device)` (`recordSale` kabi, chaqiruvchining tranzaksiyasi va smena qulfi ichida). Oflayn band ortiqcha, olib tashlanadi |
| 9 | 5.3: `ShiftReport.php` ga tegilmaydi | **[T]** To'g'ri va yetarli: `expected` har harakatni ishorasi bilan qo'shadi (`Domain/Pos/Shifts/ShiftReport.php:187-191`), `cash.cash_in/cash_out` va `movements[]` da o'zi chiqadi (`:296-297`). Lekin belgi lug'atlari: `ShiftService::CATEGORY_LABELS` (`:54`), `Domain/Pos/Reports/AccountingExport.php:427`, kassa ilovasi `reportOnlyCategories` (`pos/apps/cashier/lib/src/features/shift/shift_report_mapping.dart:349-352`) | Uch lug'atga `courier` yorlig'i (S3: ikki PHP fayl; P: Dart). Eski kassa versiyasi noma'lum toifani "Kirim"/"Chiqim" deb ko'rsatadi, yiqilmaydi **[T]** (`:359-369`) |
| 10 | 6: `Permission::COURIER_CASH_MANAGE` ("o'zgaradigan mavjud narsalar") | **[T]** Enumda yo'q (`app/Enums/Permission.php`); faqat izohlarda | S0 qo'shadi: enum, standart rollar (ega, menejer), `partner/web/src/components/permissions/catalog.ts`, `packages/ts` |
| 11 | 6: RLS soni 45 → 49 | **[T]** Hozir 48 (`.github/workflows/ci.yml:550-553`) | K2 dan keyin **52**. H2-S0 ham shu songa +2 qo'shadi: qaysi biri keyin merge bo'lsa, o'sha qayta hisoblaydi |
| 12 | 7.3: `POST /orders/{uuid}/status` ham `override_limit` oladi | **[T]** Yo'l `/staff/orders/{uuid}/status` (`routes/api_staff_orders.php:18`), uni hamkor ilovasi (H1) ham ishlatadi | Umumiy holat yo'liga `override_limit` **qo'shilmaydi**. Oshirib berish bitta auditli yo'lda: `/dispatch/deliveries/{uuid}/pickup`. Umumiy yo'l 409 `cash_limit` + `data {due, delivery_uuid, courier_id}` qaytaradi |
| 13 | K2-W: Telegram tugmalari front qatorida | **[T]** Telegram tugmalari server kodi: `Domain/Courier/Notify/{StaffNotices,FailureButtons}.php`, `Services/Telegram/TelegramCallbackHandler.php` | Alohida server qatori K2-S5 (4-bo'lim) |
| 14 | K2-A5: `courier_data/lib/src/{cash,earnings}` | **[T]** Paket `courier/packages/courier_data`. Ilova allaqachon tayyor: `me.cash` (`…/models/me.dart:122-136, 282`), `cash_in_hand` va ogohlantirish (`courier/lib/src/features/shift/shift_page.dart:139-166`), `cash_limit` + `due` matni (`…/orders/delivery_words.dart:103-110`), `courier.cash_changed` (`…/models/events.dart:37`), push turlari (`courier/lib/src/platform/push_payload.dart:9-10`). `dueAtPickup` o'qiladi, hech qayerda ko'rsatilmaydi (`…/models/delivery.dart:268`) | A5 fayl maydoni: `courier/lib/src/features/{cash,earnings}/**`, `courier/packages/courier_data/lib/src/{cash,earnings}/**`, va `features/{orders,order_detail}` dagi to'lov bloki (`work_widgets.dart`, `order_detail_page.dart`), `shell/tabs.dart` |
| 15 | K2-W: Mini App "bugungi daromad" serverdan | **[T]** Hozir mijozda `delivery_price` yig'indisi (`customer/miniapp/src/pages/CourierDashboard.tsx:222`) | o'zgarmaydi (W1 ishi) |
| 16 | 5.4: "H ≠ 0 yoki B ≠ 0 xodimni o'chirib bo'lmaydi" | **[T]** Bugungi to'siq `Delivery::unfinishedWith` **bayroq yoqiq bo'lsagina** ishlaydi (`Domain/Courier/Models/Delivery.php:175-183`); chaqiruvchilar: `OwnerEmployeeController.php:190`, `Services/Auth/InviteSeats.php:103` | Pul to'sig'i bayroqqa **bog'liq emas** (bayroq o'chiq, qarz bor holat). Ikkala joyga `CourierCashBook::outstanding()` (409 `courier_has_cash`, `data {balance, held}`) |
| 17 | 6: "K2 da nol bo'lmagan balans (hisobni) o'chirishni to'sadi" | **[T]** Xodim hisobi umuman o'chirilmaydi (`Domain/Account/Deletion/AccountDeletion.php:281-292`); o'chirish faqat do'kondan chiqqandan keyin. `hasStaffHistory` K1 jadvallarini biladi, K2 nikini yo'q (`AccountEraser.php:229-238`) | 16-band tufayli sobiq kuryerda nol bo'lmagan balans faqat kech yozuvdan chiqadi. `hasStaffHistory` ga K2 jadvallari (S0 qo'shdi); o'chirish to'sig'i — 5-bo'lim, 2-savol: do'kon qarz bo'lsa muddatsiz, kuryer qarz bo'lsa 30 kun |
| 18 | "Qaytarish: bayroq" | **[T]** O'chirish: `FeatureFlagAdmin::set` faqat smenalarni tugatadi (`Services/Admin/System/FeatureFlagAdmin.php:109-117`); boshqaruv markazi `live_deliveries`, `open_shifts` ni ko'rsatadi (`Domain/Courier/Staff/StoreSwitchedOff.php:40-51`). Bayroq o'chiq: `/dispatch/*`, `/courier/*` 403, `transition` kuzatuvchini chaqirmaydi | Pul qolgan do'konda o'chirish: 5-bo'lim, 1-savol. `counts()` ga `cash_outstanding` |
| 19 | 5.4/7B: `courier_kind = own` sharti | **[T]** `courier_kind` ni hech narsa yozmaydi (ustun standarti `own`, `…k1_tables.php:142`). `users.courier_type` (`own`/`fleet`) va `stores.delivery_courier` bor, lekin faqat komissiya kanalini tanlaydi (`Services/Finance/Billing/CommissionPolicy.php:34-43`) | o'zgarmaydi: K2 da har kuryer do'konniki. `CourierCashBook` `courier_kind <> 'own'` qatorga hech narsa yozmaydi (7B uchun to'siq, testi bilan) |
| 20 | Komissiya va do'kon ↔ RIZQIM hisobi | **[T]** Komissiya buyurtma yaratilganda qotadi (`Actions/Order/CreateOrderAction.php:503-506, 537`): 30.12.2026 gacha butun summadan, haq ichida; undan keyin faqat taomdan, yetkazish haqisiz (`CommissionPolicy::baseOf`), stavkalar 10/10/10 (`config/billing.php:86-92`); `delivered` da `SettlementRecoveryService::book` (savepoint) komissiyani hamyondan, yetmasa qarzga yozadi (`Services/Finance/LedgerService.php:49-120, 290-311`); platforma yig'gan pul avval do'kon qarzini yopadi, qolgani hamyonga (`:639-664`, `Netting/NettingService.php:36-44`). Kuryer puli bu daftarlarning hech birida yo'q | o'zgarmaydi. K2 `store_transactions`, `store_wallet_transactions`, `LedgerService`, `NettingService` ga **tegmaydi**: kuryer hisobi do'kon ↔ kuryer, RIZQIM ↔ do'kon alohida. RIZQIM kuryeri yig'gan naqd (7B) platforma yig'gan pul bo'ladi va `settleWithNetting` orqali o'tishi kerak — K2 da yozilmaydi |
| 21 | 5.3: keyingi `REFUNDED` kuryer puliga tegmaydi | **[T]** `record()` `REFUNDED` da darhol qaytadi (`CourierDeliveryTracker.php:96`) | o'zgarmaydi |
| 22 | X8/D2 va boshqa bo'limlar (5.5 daromad, 7.4 hodisalar, kanal nomlari, `/pos/shifts/{uuid}/courier-cash` alohida endpoint, qulf tartibi buyurtma → hisob → smena, K2-S6 isrof) | **[T]** `courier_shifts.cash_collected/earnings`, `deliveries.earning_amount` ustunlari K1 da bor (`…k1_tables.php:113-114, 193`); `deliver()` smenani `lockOpen` bilan qulflaydi (`:339-341`) | o'zgarmaydi; S3/S4 shu ustunlarni to'ldiradi. K2-S6 fayli `app/Services/Stock/**` (ombor egasi), `Courier/Cash` emas |

---

## 2. K2-S0 yakuniy shartnomasi

### 2.1. Migratsiyalar

Bitta fayl `2027_01_12_100100_create_courier_wave_k2_tables.php`, K1 namunasida: `$withinTransaction = false`, har qadam
`locked()` (qisqa `lock_timeout` + qayta urinish), takror ishga tushsa o'tkazib yuboradi. Hamma jadval: `store_id NOT
NULL`, RLS `tenant` (`TenantRls::TABLES`), **hamma FK `ON DELETE NO ACTION`**, pul `numeric(12,2)`, `courier_row_store_match()`
triggeri (filial, buyurtma, yetkazish, topshirish boshqa do'konniki bo'lsa 23514).

| Jadval | Ustunlar | Unikal, CHECK, indeks |
|---|---|---|
| `courier_cash_accounts` | id, store_id → stores, courier_id → users, balance (standart 0, manfiy bo'lishi mumkin), cash_limit (null = do'kon sozlamasi), entries_count (standart 0), timestamps | unikal `(store_id, courier_id)`; indeks `(courier_id)`; CHECK `cash_limit IS NULL OR cash_limit >= 0`, `entries_count >= 0` |
| `courier_cash_entries` | id, uuid, store_id, branch_id?, courier_id → users, seq, type, amount (ishorali), balance_before, balance_after, order_id?, delivery_id?, handover_id?, issue_id? → courier_sync_issues, performed_by? → users, note? (255), created_at | unikal `(uuid)`; unikal `(store_id, courier_id, seq)` (zanjir uzilmaydi); qisman unikal `(delivery_id)` uch marta: `type IN ('collected','goods_lost')`, `type IN ('non_cash','adjustment') AND delivery_id IS NOT NULL`, `type = 'fee_kept'`; qisman unikal `(handover_id) WHERE handover_id IS NOT NULL`; indeks `(courier_id, id)`, `(order_id)`, `(delivery_id)`, `(performed_by)`, `(branch_id)`. CHECK: `type IN ('collected','handover','payout','fee_kept','goods_lost','shortage','non_cash','adjustment')`; `amount <> 0`; `balance_after = balance_before + amount`; ishora: `collected, goods_lost, payout > 0`; `handover, fee_kept, shortage, non_cash < 0`; `(type IN ('handover','payout')) = (handover_id IS NOT NULL)`; `seq >= 1`; `type NOT IN ('non_cash','adjustment') OR order_id IS NULL OR delivery_id IS NOT NULL`. Trigger `courier_cash_entries_append_only`: `DELETE` va har `UPDATE` rad, faqat `note → NULL` mumkin (hisobni o'chirish) |
| `courier_cash_handovers` | id, uuid, store_id, branch_id?, courier_id → users, direction (`in`\|`out`), balance_before, counted_amount, source (`till`\|`staff`\|`self`), received_by → users, shift_id? → pos_shifts, cash_movement_id? → cash_movements, request_key (64), note? (255), created_at | unikal `(uuid)`; unikal `(store_id, request_key)` (kassa, Mini App va Telegram tugmasi bitta kalit bilan bitta pul); qisman unikal `(cash_movement_id) WHERE cash_movement_id IS NOT NULL`; indeks `(courier_id, id)`, `(shift_id)`, `(received_by)`, `(branch_id)`. CHECK: `counted_amount > 0`; `(source = 'till') = (shift_id IS NOT NULL AND cash_movement_id IS NOT NULL)`; `received_by <> courier_id OR source = 'self'`; `source <> 'self' OR direction = 'in'`. Trigger `courier_cash_handovers_append_only`: yozuvlardagi kabi, faqat `note → NULL` |
| `courier_earnings` | id, uuid, store_id, branch_id?, courier_id → users, courier_shift_id? → courier_shifts, kind (`delivery`\|`adjustment`), amount, delivery_id?, rule jsonb, business_date, created_at | unikal `(uuid)`; qisman unikal `(delivery_id) WHERE kind = 'delivery'`; indeks `(courier_id, business_date)`, `(delivery_id)`, `(courier_shift_id)`, `(branch_id)`; CHECK `kind` ro'yxati, `kind <> 'delivery' OR (delivery_id IS NOT NULL AND amount >= 0)` |

Mavjud jadvallarga (faqat qo'shadi):
- `deliveries.cash_booking varchar(8) NULL`, CHECK `IN ('due','booked','review')`, CHECK `cash_booking <> 'booked' OR
  cash_booked_at IS NOT NULL`. Indeks `deliveries_cash_due_index (id) WHERE cash_booking = 'due'`;
  `deliveries_cash_unbooked_index` o'chiriladi (`CONCURRENTLY`).
- `courier_sync_issues` **[T]** (`…k1_tables.php:347-368`): `reason` da CHECK yo'q — `over_limit`, `cash_unsettled`,
  `lost_then_delivered` faqat enumga qo'shiladi; `decision` CHECK `NOT VALID` + `VALIDATE` bilan almashtiriladi
  (+ `cash_settled`: kuryer pulni tizimdan tashqarida bergan yoki qaytargan); `type` NOT NULL va CHECK'li, o'zgarmaydi:
  amalsiz ochilgan muammo `over_limit` uchun `picked_up`, `cash_unsettled` uchun `delivered` turini oladi.
- `cash_movements`, `pos_shifts`, `courier_settings`, `stores`, `users`, `orders`: **ustun qo'shilmaydi**.

Yopiq dunyo (S0 nomma-nom): `TenantRls::TABLES` (+4), `ci.yml` soni 48 → 52, `RevisionMap` (`courier_cash_accounts`:
`[USER, courier_id]`; qolgan uchtasi `NONE`), `TenantFkActionsTest`, `BranchDeletionReferencesTest` (+ `BranchService::delete`
matni), `StoreScopeInventoryTest`, `CrossTenantRouteTest`, `TenantMiddlewareCoverageTest`, `QueuedJobsUnboundTest`,
`FpmPoolRoutingTest` (`/pos/courier-cash*` — `critical` **[F: kassa pul yo'llari hovuzi S0 da testdan o'qiladi]**),
`ErasureInventory` (4 jadval: `note` ustunlari "o'chirilganda NULL", FK'lar `STAFF_ACTOR`, kodlar ro'yxati).

### 2.2. Yo'llar

Hammasi `feature:courier_app` ortida. Yozuvchilar `Idempotency-Key` majburiy; pul amali kalitni `request_key` ga ham yozadi.

| Metod, yo'l | Ruxsat | So'rov → javob `data` | Rad (`reason`) |
|---|---|---|---|
| `GET /courier/cash?cursor` | `courier.access` | → `{balance, held, limit, max_payout, entries: CashEntry[] (50), next_cursor?}` | — |
| `GET /courier/earnings?from&to` | o'sha | → `{total, deliveries, cash_collected, days[{date, deliveries, amount}]}` (≤ 90 kun) | 422 |
| `GET /dispatch/cash` | `courier_cash.manage` | → `[{courier {id, name, active}, balance, held, limit, limit_own (bool), max_receivable, max_payout, due_orders[{order_code, delivery_uuid, due}], last_received_at?}]`; nol bo'lmagan sobiq va bloklangan kuryer ham (`active: false`) | — |
| `GET /dispatch/cash/{courier_id}/entries?cursor` | o'sha | → `{entries: CashEntry[], next_cursor?}` (yangi: menejer tarixni ko'radi) | 404 |
| `PUT /dispatch/cash/{courier_id}/limit` | `staff.manage` | `{cash_limit \| null}` → `{limit}` (audit) | 422 |
| `POST /dispatch/cash/{courier_id}/receive` | `courier_cash.manage` | `{counted_amount, note?}` → `{handover_uuid, balance, held}` | 422 `exceeds_due` (`max`), `nothing_to_hand_over`, `self_receive`; 409 `busy` |
| `POST /dispatch/cash/{courier_id}/payout` | o'sha | `{amount, note?}` → `{handover_uuid, balance}` | 422 `exceeds_credit` (`max`); 409 `busy` |
| `POST /dispatch/cash/{courier_id}/non-cash` | o'sha | `{order_uuid, note}` → `{balance}` | 422 `not_collected`; 409 `already_reversed` |
| `POST /dispatch/cash/{courier_id}/shortage` | o'sha | `{amount, reason}` → `{balance}` (audit) | 422 `exceeds_balance` (`max`) |
| `POST /dispatch/cash/{courier_id}/charge` | o'sha | `{amount, reason, order_uuid?}` → `{balance}` (audit): qo'lda qarz, musbat `adjustment` | 404 `not_found`; 409 `already_charged`, `busy` |
| `POST /dispatch/deliveries/{uuid}/pickup` (K1) | `orders.assign_courier`; `override_limit`: `courier_cash.manage` | `{override_limit?, version?}` → `Natija` | 409 `cash_limit` (`due`, `assign_first`, `delivery_uuid`, `courier_id`); 403 (`override_limit` ruxsatsiz) |
| `POST /dispatch/deliveries/{uuid}/returned` (K1) | `lost`: `courier_cash.manage` | `{result, note?, version?}` → `Natija` | `lost` endi ishlaydi; 409 `invalid_state` |
| `POST /dispatch/issues/{uuid}/resolve` (K1) | `cash_*` qarorlari: `courier_cash.manage` | `{decision, note}`; `cash_kept` → `collected`; `cash_returned`/`cash_settled` → H bo'shaydi, yozuvsiz | 422 `decision_not_allowed`; 409 |
| `GET /dispatch/couriers/live` (K1) | — | `cash_balance` faqat `courier_cash.manage` bilan | — |
| `GET /pos/courier-cash` | `pos.cash_in_out` | → `/dispatch/cash` shakli (`last_received_at` siz) | — |
| `POST /pos/courier-cash/{courier_id}/receive` | o'sha | `{counted_amount, shift_uuid, note?, approval_token?}` → `{handover_uuid, cash_movement_uuid, balance, held}` | 422 `exceeds_due`, `nothing_to_hand_over`, `self_receive`; 409 `shift_closed`, `busy` |
| `POST /pos/courier-cash/{courier_id}/payout` | o'sha | `{amount, shift_uuid, note?, approval_token?}` → `{handover_uuid, cash_movement_uuid, balance}` | 422 `exceeds_credit`; 409 `shift_closed`, `busy`, `not_enough_cash` (`expected_cash`) |
| `GET /pos/shifts/{uuid}/courier-cash` | `pos.close_shift` yoki `reports.view` | → `{received, paid_out, prepaid_undelivered, outstanding[{courier, balance}]}` | 404 |

`shift_closed` kassada 409 (reja 422 degan): mavjud kassa kodi shunday qaytaradi **[T]** (`ShiftService.php:218-220`).
`CashEntry {uuid, type, amount, balance_after, order_code?, order_uuid?, note?, created_at}` — ikkala ro'yxatda bitta shakl; `order_uuid` ni `non-cash` va `charge` so'raydi (S0b).

### 2.3. Sabab kodlari, hodisalar, push

- Yangi `reason`: `exceeds_due`, `exceeds_credit`, `exceeds_balance`, `nothing_to_hand_over`, `not_collected`,
  `already_reversed`, `already_charged`, `self_receive`, `busy`, `not_enough_cash`, `courier_has_cash` (xodimni o'chirish, taklif o'rnini
  bo'shatish), `courier_cash_outstanding` (admin: bayroqni o'chirish). K1 da muzlagan, endi qaytadigan: `cash_limit`,
  `cash_in_hand`.
- Muammo sabablari: `over_limit` (qarorlar: `dismiss`), `cash_unsettled` (`cash_kept`, `cash_settled`),
  `lost_then_delivered` (`dismiss`, `cash_kept`; mijozning puli qaytarilgan bo'lsa `cash_kept` o'rniga `cash_returned`).
- Hodisa `courier.cash_changed {courier_id}`: `private-courier.{userId}`, `store.{id}` va `pos-branch.{id}` (do'konning har filiali);
  sinf `Events/CourierCashChanged` (yo'q, S0 yaratadi). Har yozuvdan keyin, commit'dan so'ng.
- Push (`type = courier_tasks`): `cash_received {amount, balance}`, `cash_paid_out {amount, balance}`, kanal `orders`, 1 soat
  (`CourierPushEvent` ga ikki holat).
- Xodimga Telegram (`courier_cash.manage` egalari): `cash_limit` ga urilganda "Pulni oldim: N" (aynan `due`, tugma id'si
  `request_key`), `over_limit`, `cash_unsettled`, mahsulot qaytdi/yo'qoldi.
- Audit: `courier_cash.receive`, `.payout`, `.non_cash`, `.shortage`, `.charge`, `.goods_lost`, `.limit_changed`, `.limit_overridden`.

### 2.4. Ichki shartnoma (S0 yozadi, S3/S4 bajaradi)

```
interface CourierCashBook            // Domain/Courier/Contracts; standart bog'lanish NullCashBook
  beforePickup(Order, Delivery, int $courierId, ?DeliveryOp, bool $override): void   // hisobni qulflaydi; onlayn va S>0 va limitdan oshsa OrderTransitionException 409 cash_limit; oflayn/to'ldirilgan: over_limit muammosi
  moved(Delivery, ?int $from, ?int $to): void          // cash_held_* o'zgarganda, ikkala hisob id o'sish tartibida qulflangan
  delivered(Order, Delivery, ?User $actor): void       // savepoint'da: collected, fee_kept, self-handover; yiqilsa cash_booking = due
  lost(Delivery, User $staff, ?string $note): void
  settledIssue(CourierSyncIssue, CourierIssueDecision, User): void
  summary(int $storeId, int $courierId): ?array        // me.cash; Null: null
  dueAtPickup(Order, Delivery, int $courierId): string // Null: "0.00"
  outstanding(int $courierId, ?int $storeId = null): ?array   // {balance, held}; bayroqqa bog'liq emas
interface CourierEarningsBook { delivered(Order, Delivery): ?string }   // Null: null
```

Qoidalar: qulf tartibi buyurtma → hisob (id o'sish tartibida) → `courier_shifts` → `pos_shifts`; `transition` ichida hisob
qulfi `lock_timeout = 500 ms` bilan, oldingi qiymat tiklanadi; kutib qolsa `picked_up` 409 `busy`/sync `retry`, `delivered`
esa **yiqilmaydi** (`cash_booking = due`, ish keyin yozadi). `RetryCourierCashBookings` har 10 daqiqa, faqat `due`.
`courier_kind <> 'own'`: hech narsa. `courier_cash.manage` egasi o'zi yetkazsa: limit yo'q, `collected` + `handover(self)`.

### 2.5. K1 maydonlari: null → qiymat, va K1 versiyali ilova

| Maydon / javob | K1 | K2 | K1 versiyali kuryer ilovasi |
|---|---|---|---|
| `me.cash` | `null` | `{balance, held, limit}` (yangi kalit **qo'shilmaydi**; `max_payout` faqat `/courier/cash` da) | **[T]** o'qiydi; smena sahifasida ogohlantirish chiqadi |
| `payment.due_at_pickup` | `"0.00"` | hozir olib ketsa to'lanadigan summa | **[T]** o'qiydi, ko'rsatmaydi: kuryer summani faqat rad javobidan biladi |
| sync `picked_up` → `rejected: cash_limit` + `data.due` | qaytmaydi | onlayn amalda qaytadi | **[T]** matn bilan ko'rsatadi, qayta bosganda yangi `op_id`; "kassaga boring" yo'riqnomasi yo'q |
| `shift/end` 409 `cash_in_hand` | qaytmaydi | faqat `end_shift_with_cash = block` va B > 0 | **[T]** ko'rsatadi |
| `delivery.earning` | `null` | topshirilgach summa | **[F]** maydon o'qiladi; ko'rsatilishi tekshirilmagan |
| push `cash_received`, `cash_paid_out` | yo'q | bor | **[T]** smena sahifasini ochadi (`courier/lib/src/shell/navigation.dart:35-41`) |
| `courier.cash_changed` | yo'q | bor | **[T]** hodisa taniladi; `me` qayta o'qilishi **[F]** |
| `returned` `result: lost` | 422 | ishlaydi | — (xodim yo'li) |
| `pickup` `override_limit` | e'tiborsiz | ishlaydi | — |
| `live.cash_balance` | yo'q | bor | — |
| muammo `reason`/`decision` yangi qiymatlari | — | bor | K1 paneli noma'lum qiymatni yiqilmay ko'rsatishi **[F]**, W2 testi |

Xulosa: K1 ilovasi K2 serverda **buzilmaydi**, lekin limit 0 da noqulay (summa oldindan ko'rinmaydi, balans sahifasi
yo'q). Shuning uchun birinchi do'konga K2 yoqilishidan oldin kuryer ilovasining eng kichik versiyasi ko'tariladi (426
`app_outdated`, mavjud mexanizm); bu K2-I ning yoqish ro'yxatida, kodda emas. Hamkor mobil ilovasi (H1) 409 `cash_limit`
ni server matni bilan ko'rsatishi **[F]** — K2-M testi.

---

## 3. Pul invariantlari va ularni isbotlovchi testlar

B = `accounts.balance`, H = kuryer qo'lidagi mahsulot summasi, L = limit, S = buyurtmadan olinadigan naqd.

| # | Invariant | Test (avval yiqiladi) |
|---|---|---|
| I-1 | Har hisobda `balance = Σ entries.amount`; oxirgi yozuvning `balance_after = balance`; `seq` 1..`entries_count` uzluksiz; har yozuvda `balance_after = balance_before + amount` (CHECK) | Xossa testi: 500 tasodifiy amal (olib ketish, topshirish, qabul, qaytarish, kamomad, yo'qoldi, qayta biriktirish, bekor), 4 parallel ishchi, `TENANT_RLS=1`; oxirida uch tenglik. Alohida: `UPDATE`/`DELETE` bazada rad etiladi (trigger) |
| I-2 | Kuryer ushlab turgan har so'm izohlangan: `B + H` = (yig'ilgan naqd − topshirilgan − haq) + qo'ldagi mahsulot; `handover`/`payout` yozuvi ⇔ bitta `courier_cash_handovers` qatori ⇔ (`till` bo'lsa) bitta `cash_movements` qatori, summalar teng | Xossa testi oxirida uch jadval `JOIN`: yetim qator 0, summa farqi 0 |
| I-3 | `cash_held_by` ni yozadigan har joy `CourierCashBook` orqali va hisob qulfi ostida | Statik test: `cash_held_by` ni o'zgartiradigan fayllar ro'yxati yopiq (yangi joy qo'shilsa test yiqiladi); ish vaqti: har o'zgarishda `moved()` chaqirilgani (ayg'oqchi bog'lanish) |
| I-4 | Kassa: smena `expected` = boshlang'ich + savdo − qaytarim ± qo'lda harakat + kuryerdan qabul − kuryerga qaytarilgan; X va Z shu sonni beradi; `GET /pos/shifts/{uuid}/courier-cash`.`received − paid_out` = shu smenadagi `courier` toifali harakatlar farqi | Smena: savdo, `receive` 2 marta, `payout` 1 marta → X, yopish, Z uchalasi mos; blok endpointi 500 qaytarsa X va Z o'zgarmaydi |
| I-5 | Kassa hech qachon kutmaydi va to'silmaydi (D4) | 4 K2 jadvali `DROP` qilingan bazada: smena ochish, to'lov, chek, qaytarim, X, yopish, Z yashil. Kuryer hisobi boshqa tranzaksiyada 5 s qulflangan holda kassa to'lovi va smena yopish < 1 s. `receive` smena qulfini kutsa 409 `busy`, kassa to'lovi emas. Choy puli to'lovi ‖ `receive`: deadlock yo'q (100 marta) |
| I-6 | Takror va parallel bir marta yozadi | Bir xil `Idempotency-Key` bilan `receive` × 2 (ketma-ket va parallel): bitta `handover`, bitta harakat. Bitta kalit kassadan va Mini App'dan: ikkinchisi birinchining javobi. Turli kalit bilan ikki kassir bir vaqtda to'liq `due` ni qabul qilsa: biri o'tadi, ikkinchisi 422 `exceeds_due`. `delivered` × 2 parallel (ilova + Mini App `/complete`): bitta `collected` (qisman unikal). Telegram "Pulni oldim" × 2: bitta |
| I-7 | Limit: har onlayn olib ketishdan keyin `B + H ≤ L`; boshqa har oshish aynan bitta `over_limit` muammosi yoki bitta `limit_overridden` auditi (D3a) | Limit 0: to'lamasdan `picked_up` → `cash_limit` + `due`; to'lagach o'tadi; topshirgach B = 0. Bitta kuryerning ikki buyurtmasini parallel olib ketish limitdan birga o'tolmaydi. Hisob qatori yo'q kuryerda ham (birinchi olib ketish) |
| I-8 | Oflayn `delivered` kech keladi (72 soat ichida): pul amal vaqtida emas, kelganda yoziladi; oflayn `picked_up` rad etilmaydi | Oflayn `picked_up` + `delivered` bir to'plamda, limit 0: ikkalasi `applied`, bitta `over_limit`, `collected` bitta, B = S. O'sha to'plam qayta yuborilsa `duplicate`, yozuv qo'shilmaydi |
| I-9 | Kassa smenasi yopilgandan keyin kelgan `delivered`: kuryer hisobiga yoziladi, yopilgan smenaga hech narsa yozilmaydi; pul keyingi ochiq smenada `receive` bilan kiradi | Smena Z bilan yopiladi → oflayn `delivered` keladi → `collected` bor, yopilgan smenaning harakatlari va `expected_cash` o'zgarmagan; yopiq `shift_uuid` bilan `receive` 409 `shift_closed` |
| I-10 | `REFUNDED` dan keyin: kuryer yozuvlari o'zgarmaydi; qaytarilgan buyurtmaga kech `delivered` pul yozmaydi, muammo ochadi | Topshirildi → `collected` → `refund`: yozuvlar soni o'zgarmagan. Boshqa mijoz ilovasi topshirgan va qaytarilgan buyurtmaga kuryerning kech `delivered` i: `duplicate`, muammo bor, `collected` qo'shilmagan |
| I-11 | Bekor qilingandan keyin kelgan `delivered`: buyurtma `canceled` da qoladi, pul avtomatik yozilmaydi; H `received`/`lost`/`cash_kept`/`cash_settled` gacha turadi; oldindan to'lagan kuryerga `payout` shungacha yopiq | Limit 0, kuryer to'lagan (B = −S, H = S) → bekor → oflayn `delivered`: `rejected: order_canceled`, muammo; `payout` 422 `exceeds_credit`; `cash_kept` → `collected` (B = 0, H = 0); alohida: `received` → H = 0, `payout` S o'tadi, ikkinchi `payout` rad |
| I-12 | Bayroq o'chganda: yangi yozuv yo'q; ochiq pozitsiya yo'qolmaydi va avtomatik "tuzalmaydi" | Bayroq o'chiq paytda eski yo'l bilan topshirilgan naqd buyurtma: yozuv yo'q. Qayta yoqilgach `reconcile`: olib ketilgan va o'chiq paytda tugagan qator `cash_booking = review` + `cash_unsettled`, balans o'zgarmagan; K2 dan oldingi qatorlar null. 1-savol qarori: pul qolgan do'konda o'chirish 409 |
| I-13 | Kuryer ketadi, bloklanadi, o'chiriladi: B ≠ 0 yoki H ≠ 0 bo'lsa do'kondan chiqarib bo'lmaydi (bayroqdan qat'i nazar); bloklangan va sobiq kuryerdan pul qabul qilish mumkin; hisob o'chirilganda yozuvlar qoladi, ism qoladi (`hasStaffHistory`), izohlar tozalanadi | `destroy` va `InviteSeats` 409 `courier_has_cash` (bayroq yoqiq va o'chiq); bloklangan kuryerga `receive` o'tadi va u `/dispatch/cash` da `active: false`; `AccountEraser`: 4 jadval qatorlari bor, `note` null, `users.name` saqlangan; do'kon qarz: 60 kundan keyin ham o'chmagan; kuryer qarz: 29-kunda turibdi, 30 kundan keyin o'chgan, balans o'zgarmagan, do'kon egasiga bitta xabar; inventar testi yashil |
| I-14 | Buyurtma boshqa kuryerga o'tadi: olib ketishgacha — H hech kimda; yo'lda — H eski kuryerda yangi kuryer tasdiqlaguncha, keyin bitta tranzaksiyada ko'chadi; `collected` oxirgi egaga, bir marta | Yo'lda qayta biriktirish, limit 0: yangi kuryer `due` ni to'laydi → `picked_up` → H ko'chgan, eski kuryerga `payout` endi ochiq; tasdiqlanmasdan `delivered` (to'ldirilgan qadam): bitta `over_limit`, `collected` yangi kuryerda; ikki qayta biriktirish kesishsa deadlock yo'q |
| I-15 | Qisman qaytarim (`order_refund_requests`): kuryer hisobiga tegmaydi; `collected` buyurtmaning to'liq naqd summasi bo'lib qoladi; `non_cash`/`adjustment` yetkazishga bir marta va faqat `collected` summasiga teng | Topshirilgan naqd buyurtmaga qisman qaytarim so'rovi tasdiqlanadi: kuryer yozuvlari o'zgarmagan, komissiya ulushi `LedgerService` da qaytgan (mavjud test), `non-cash` ikkinchi marta 409 `already_reversed` |
| I-16 | Kassasiz do'kon: `receive`/`payout` `source = staff`, `shift_id` va `cash_movement_id` yo'q; qolgan hamma invariant o'sha | e2e (D13): limit 0, faqat Telegram tugmasi va Mini App: to'lash → olib ketish → topshirish → B = 0; mijoz olmadi → `received` → `payout`. `pos_shifts` bo'sh bazada hamma `/dispatch/cash` yo'llari yashil |
| I-17 | Ijara chegarasi | A do'kon xodimi B do'kon kuryeriga `receive`: 404; ikki do'konda ishlagan odamning hisoblari alohida (`(store_id, courier_id)`) |
| I-18 | RIZQIM daftarlari o'zgarmaydi | K2 e2e dan oldin va keyin `store_transactions`, `store_wallet_transactions` farqi faqat komissiya va hisob-kitob qatorlari (bayroq o'chiq yugurish bilan bir xil) |

---

## 4. Opus agentlari uchun ish qatorlari

Tartib: **S0 (yolg'iz)** → parallel: **S3 ‖ S4 ‖ S5 ‖ S6 ‖ S7 ‖ A5 ‖ P ‖ W1 ‖ W2 ‖ M** → **S3T** (S3 dan keyin) → **I**.
Mijoz qatorlari (A5, P, W1, W2, M) S0 fiksturalariga qarshi yoziladi, serverni kutmaydi. Buyurtma va pul kodiga bir
vaqtda bitta agent: S0 tugamaguncha hech kim boshlamaydi; `ShiftService.php` ga faqat S3T tegadi.

| Kod | Ish | Egalik qiladigan fayllar (kesishmaydi) | Qabul | H2 fayllari |
|---|---|---|---|---|
| K2-S0 | 2-bo'lim to'liq: migratsiya, modellar, enumlar, `Permission::COURIER_CASH_MANAGE`, yo'llar (501), FormRequest, shakllar, fiksturalar, OpenAPI + TS + Dart mijoz, yopiq dunyo testlari, `CourierCashBook`/`CourierEarningsBook` + Null + **K1 fayllaridagi chaqiruv nuqtalari**, `guard()` da `staff_request` istisnosi, `Events/CourierCashChanged`, push holatlari, `routes/console.php` satri, `PosFeaturesSection` | `database/migrations/2027_01_12_*`, `app/Domain/Courier/{Contracts,Models,Enums,Events,Http}/**`, `app/Domain/Courier/{Deliveries,Sync,Staff,Shifts}/**` (faqat chaqiruv satrlari), `app/Enums/Permission.php`, `routes/{api_courier,api_dispatch,api_pos_billing,console}.php`, `app/Support/Tenancy/TenantRls.php`, `app/Domain/Realtime/RevisionMap.php`, `app/Domain/Account/Deletion/ErasureInventory.php`, `.github/workflows/ci.yml`, `packages/api-spec/**`, `packages/ts/api-client`, `packages/dart/rizqim_api`, `docs/API.md` | Null bog'lanish bilan K1 ning hamma testi va Mini App e2e yashil (hech bir javob o'zgarmagan); 501 va shakl testlari; yopiq dunyo testlari; `NextStatusesTest` yashil | **Ha**: `ci.yml` soni, `TenantRls`, `RevisionMap`, `routes/console.php`, OpenAPI va mijozlar, `ErasureInventory` — H2-S0 bilan ketma-ket, parallel emas |
| K2-S3 | Pul yadrosi: hisob, yozuvlar, limit, `beforePickup/moved/delivered/lost/settledIssue`, `receive`/`payout` (`staff`), `non-cash`, kamomad, `over_limit`, `RetryCourierCashBookings`, `end_shift_with_cash`, `/courier/cash`, `/dispatch/cash*` | `app/Domain/Courier/Cash/**` (yangi), `CourierServiceProvider.php` (bitta satr), `tests/Feature/Courier/Cash/**` | I-1, I-2, I-3, I-6…I-11, I-14, I-15, I-17; reja K2-S3 dagi 5.4 testlari | Yo'q |
| K2-S3T | Kassa: `/pos/courier-cash*`, `/pos/shifts/{uuid}/courier-cash`, `ShiftService::recordCourier`, yorliqlar | `app/Domain/Courier/Cash/Till/**`, `app/Domain/Pos/Shifts/{ShiftService,CashMovementType}.php`, `app/Domain/Pos/Reports/AccountingExport.php` (bitta yorliq), `tests/Feature/Courier/Till/**` | I-4, I-5, I-9; qo'lda `courier` toifasi 422; bo'sh kassadan `payout` 409; mavjud kassa testlari yashil | Yo'q (server) |
| K2-S4 | Daromad: `per_delivery`, `delivery_fee`, `/courier/earnings`, `deliveries.earning_amount`, smena hisoblagichlari | `app/Domain/Courier/Earnings/**`, `tests/Feature/Courier/Earnings/**` | o'zgarmaydi (reja K2-S4) + smena `earnings`/`cash_collected` yozuvlar yig'indisiga teng | Yo'q |
| K2-S5 | Xabarlar: `cash_received`/`cash_paid_out` pushi, menejerga Telegram ("Pulni oldim: N", `over_limit`, `cash_unsettled`, qaytdi/yo'qoldi), kartadagi "Kuryer to'lagan ✔ / to'lashi kerak" | `app/Domain/Courier/Notify/Cash*.php` (yangi), `app/Services/Telegram/TelegramCallbackHandler.php` (bitta tarmoq), `tests/Feature/Courier/Notify/Cash*` | tugma ikki marta bosilsa bitta `receive`; ruxsatsiz Telegram foydalanuvchisi rad; matnda mijoz ma'lumoti yo'q | Yo'q |
| K2-S6 | Isrofni masalliq daftariga yozish | `app/Services/Stock/**` (ombor egasi bilan kelishib) | o'zgarmaydi (reja) | Yo'q |
| K2-S7 | Ketish, bloklash, o'chirish, bayroq: `courier_has_cash`, **hisob o'chirishdagi to'siq (5-bo'lim, 2-savol: muddatsiz yoki 30 kun, egaga xabar)**, `counts().cash_outstanding`, bayroqni o'chirish qoidasi (1-savol); `hasStaffHistory` va `note` tozalash S0 da bor, yoqilganda `reconcile` | `app/Http/Controllers/Api/V1/Store/OwnerEmployeeController.php`, `app/Services/Auth/InviteSeats.php`, `app/Domain/Account/Deletion/{AccountDeletion,AccountEraser}.php`, `app/Services/Admin/System/FeatureFlagAdmin.php`, `app/Domain/Courier/Staff/StoreSwitchedOff.php`, `app/Console/Commands/CourierReconcileCommand.php` | I-12, I-13; `ErasureInventory` testi yashil | Yo'q; `Account/Deletion` 9-bosqich fayli — o'sha to'lqin bilan bir vaqtda emas |
| K2-A5 | Kuryer ilovasi: "Kassaga to'lang: N" (ro'yxat, buyurtma, olib ketish tugmasi), balans/limit/tarix, daromad, push, smena ogohlantirishi | `courier/lib/src/features/{cash,earnings}/**`, `features/orders/work_widgets.dart`, `features/order_detail/order_detail_page.dart`, `shell/tabs.dart`, `courier/packages/courier_data/lib/src/{cash,earnings,testing}/**`, `…/models/` (yangi fayllar) | o'zgarmaydi (reja) + oflaynda `due` oxirgi ma'lum sonlardan; uch til to'liqlik testi | Yo'q |
| K2-P | Kassa ilovasi: qabul, qaytarish, X/Z bloki, `courier` yorlig'i; to'lqinda `pos/apps/cashier` va `pos_data` ning yagona agenti | reja ro'yxati + `pos/packages/pos_data/lib/src/bootstrap/bootstrap_models.dart` (`features`) | o'zgarmaydi (reja) + oflaynda menyu o'chiq | **Ha**: `shell/{routes,destinations}.dart`, `pos_data.dart`, `fake_cashier_backend.dart` — H2-P faqat K2-P merge'dan keyin (PHASE8 744-satr) |
| K2-W1 | Mini App: kuryer ekrani ("Avval N so'm to'lang", daromad serverdan), menejer ekrani (to'langan belgisi, qabul, qaytarish, qaytdi/yo'qoldi, o'tkazma, kamomad) | `customer/miniapp/src/pages/{ManagerDashboard,CourierDashboard,StaffOrderDetail}*`, `packages/ts/staff/**` | ikki marta bosish balansni bir marta o'zgartiradi; bayroqsiz o'zgarishsiz; mavjud e2e yashil | Yo'q |
| K2-W2 | Panel: balanslar, tarix, limit (do'kon va kuryer), haq sozlamasi, yangi muammo sabablari, ruxsat katalogi | `partner/web/src/components/couriers/**`, `components/permissions/catalog.ts`, `i18n/sections/couriers*` | noma'lum `reason` yiqitmaydi; `courier_cash.manage` siz pul bloki yo'q | **Ha**: `partner/web/src/i18n/sections/index.ts`, `AppShell` — H2-W bilan bir vaqtda bo'lsa oxirgi merge qiluvchi birlashtiradi |
| K2-M | Hamkor mobil ilovasi (eng kam): 409 `cash_limit` matni va `due` buyurtma sahifasida; pul amali yo'q (3-savol qarori) | `partner/mobile/lib/src/features/orders/l10n.dart`, `features/order_detail/order_sections.dart` | `cash_limit` da tushunarli matn, tugma yo'qolmaydi | **Ha**: `partner/mobile` — H2-A5/A6 dan oldin yoki keyin, bir vaqtda emas |
| K2-I | Hujjat, e2e, yoqish ro'yxati (eng kichik ilova versiyasi, `reconcile`, limit sozlash) | `docs/**`, `e2e/**` | o'zgarmaydi (reja e2e) + I-16, I-18 | `e2e/**` umumiy |

---

## 5. Egasi hal qilgan savollar (28.12.2026: to'rttalasi ham tavsiya bo'yicha)

1. **Kuryerlarida pul qolgan do'konda kuryer ilovasini o'chirish. HAL QILINDI:** balanslar nolga kelmaguncha o'chirib
   bo'lmaydi (409 `courier_cash_outstanding`); shoshilinch holatda RIZQIM xodimi sabab yozib majburan o'chiradi, qolgan
   summalar ro'yxati do'kon egasiga yuboriladi va hisobda muzlab turadi. Qator: K2-S7.
2. **Do'kondan ketgan kuryer hisobini o'chirishni so'raydi, lekin hisobida summa qolgan. HAL QILINDI:**
   - **do'kon kuryerga qarz**: to'lanmaguncha o'chirilmaydi, muddatsiz (mijozga qaytariladigan pul kabi);
   - **kuryer do'konga qarz**: 30 kun kutiladi, do'kon egasiga xabar boradi, keyin hisob o'chadi; **qarz va ism do'kon
     yozuvida qoladi**.

   Bu rejaning avvalgi matnini ("har qanday nol bo'lmagan summa muddatsiz to'xtatadi") almashtiradi. Qator: **K2-S7**, mavjud
   mexanizm bilan, **yangi ustunsiz**:
   - birinchi hol `AccountDeletion::owedOrder` yonida turadi: `postponed_from` yoziladi, `final_notice_at` tozalanadi, chegara yo'q;
     `held_reason: courier_credit`, sana yo'q;
   - ikkinchi hol `AccountEraser::openMatters` ga yana bir tur bo'lib qo'shiladi: chegara `postponed_from` +
     `account_deletion.postpone_days` (hozir 30), haqiqiy kun ikki kun oldin e'lon qilinadi. `held_reason: courier_debt`; `held` holatida
     sana kelishi mumkin bo'lgan yagona sabab, `execute_after` = to'xtatishning oxirgi kuni (maydon javob shaklida bor, ixtiyoriy);
   - 30 kun **umumiy 14 kunlik kutishdan keyin** boshlanadi (`postponed_from` = birinchi muddat kuni), ya'ni so'rovdan ko'pi bilan 44 kun;
   - ikkala tomonga ham qarz bo'lsa (turli do'konlar) birinchi hol ustun. Qo'lidagi mahsulot (H) ham kuryer qarzi hisoblanadi;
   - do'kon egasiga xabar bir marta, `postponed_from` null'dan to'lganda; qarzi bor har do'konning egasiga;
   - bugungi `HeldDeletionsSource` ("Diqqat talab qiladi") faqat buyurtma pulini biladi: `courier_credit` uchun o'z matni va havolasi kerak;
   - Mini App noma'lum `held_reason` ni yiqilmay ko'rsatadi (sana bo'lsa sana bilan); ikki sababning matni K2-W1 da.

   S0 qo'ygani: `AccountDeletion::HELD_COURIER_CREDIT` va `HELD_COURIER_DEBT`, javob hujjati, `ErasureInventory` da qarz va ism qolishi,
   `AccountEraser` da izohlarni tozalash va `hasStaffHistory`. **Yuristga: 30 kunlik muddat va qarzni ism bilan saqlash asosi.**
3. **Menejer telefonidagi hamkor ilovasidan kuryer pulini qabul qilish. HAL QILINDI: K2 ga kirmaydi.** K2 da faqat kassa, Telegram tugmasi,
   Mini App va panel; hamkor ilovasi faqat "kuryer N so'm to'lashi kerak" ni ko'rsatadi, pul amali H2 dan keyin.
4. **Onlayn to'langan buyurtmaning ovqatini kuryer yo'qotsa. HAL QILINDI: kuryerdan undirilmaydi.** Undiriladigan summa = olinadigan naqd,
   onlayn buyurtmada 0; mijozga pul to'liq qaytadi, zararni do'kon ko'taradi. Menejer xohlasa qo'lda tuzatish yozuvi bilan (sabab majburiy)
   undiradi.

Yuristga (reja ichida bor, qayta so'ralmaydi): sobiq kuryer qarzi bo'lganda hisob o'chirishni 30 kun kutish (2-savol); oldindan to'langan naqd buyurtmada chek vaqti; o'zini o'zi band qilgan
kuryerning kassaga naqd to'lashi.

---

## 6. Bu to'lqin buzilishining beshta eng ehtimolli yo'li

1. **`cash_held_*` ning bitta yozuvchisi qulfsiz yoki shartnomasiz qoladi** (`takeOver`, `tookCancelledFood`,
   `DeliveryAdoption`, `confirmReturn` — hech biri `transition` emas): H siljiydi, limit aylanib o'tiladi yoki kuryerga
   ortiqcha `payout` ochiladi. Himoya: I-3 yopiq ro'yxati, I-1 xossa testi.
2. **Pul yozuvi buyurtma yoki kassa yo'lini to'xtatadi**: `transition(DELIVERED)` ichida hisob qulfini kutish, tiklanmagan
   `lock_timeout`, `receive` smena qulfini ushlab turishi. Himoya: savepoint + `due`, 500 ms, I-5.
3. **Ikki marta sanalgan pul**: kuryer to'lagan buyurtma kassada sotuv bo'lib uriladi (Z da soxta kamomad); bayroq
   o'chib-yonganda yoki `adopt` bilan yopilgan qator avtomatik yoziladi; `payout` qo'ldagi mahsulotni hisobga olmaydi.
   Himoya: `cash_booking` (`review` avtomatik yozilmaydi), I-11, I-12, kassa ekranidagi ogohlantirish.
4. **Limit 0 kassasiz do'konda buyurtmani qotiradi**: K1 ilovasi summani oldindan ko'rsatmaydi, Telegram tugmasi kech
   yoki ruxsatsiz odamga boradi, `NextStatuses` tugmani yashiradi. Himoya: 1-jadval 3 va 13-bandlar, K2-S5, eng kichik
   ilova versiyasi, D13 e2e.
5. **S0 juda katta va umumiy fayllarda H2 bilan to'qnashadi** (`ci.yml` soni, `TenantRls`, OpenAPI, `pos_data.dart`,
   kassa `shell`): shartnoma va fiksturalar bir-biridan ajraladi, parallel qatorlar eskirgan shaklga yoziladi. Himoya:
   S0 yolg'iz va H2-S0 bilan ketma-ket; fikstura ↔ PHP javobi testi; K2-P → H2-P tartibi.

---

## Tekshirilgan va faraz qilingan

Kodda o'qildi **[T]**: `Domain/Courier/**` (kuzatuvchi, yozuvchi, sync, xodim amallari, qabul qilish, sozlama, K1
migratsiyasi), `OrderStatusService::transition/locked/deliveryRefuses`, `LedgerService`, `NettingService`,
`CommissionPolicy`, `CreateOrderAction` (komissiya), `ShiftService`, `ShiftReport`, `CashMovementType`, kassa yo'llari va
bootstrap kengaytmasi, oflayn amal turlari, `AccountDeletion`/`AccountEraser`/`ErasureInventory`, `FeatureFlagAdmin`,
`StoreSwitchedOff`, `NextStatuses`, kuryer ilovasi modellari va smena sahifasi, kassa ilovasi hisobot yorliqlari, `ci.yml`
soni.

Faraz **[F]** (S0 birinchi kunida tekshiriladi): `/pos/*` ning php-fpm hovuzi; kassada onlayn buyurtmani naqd to'lash yo'li borligi (S = 0 qoidasi shunga tayanadi);
POS kanalidagi yetkazish buyurtmasi K1 da `unpaid_online` deb belgilanmasligi (aks holda `DeliveryWriter::unpaidOnline`
ga `channel->isPos()` istisnosi kerak); K1 paneli va hamkor ilovasi noma'lum `reason` ni yiqilmay ko'rsatishi; Telegram
"yo'lga chiqdi" tugmasi rad matnini foydalanuvchiga yetkazishi; `Idempotency-Key` ning 64 belgidan oshmasligi.

---

## S0 da topilgan farqlar (kod bilan; 1–4-bo'limlardan ustun)

**Limit va qulflar**
- Limit `guard()` da umuman yo'q, faqat `CourierCashBook::beforePickup` da (`record()` ichida, hisob qulfi ostida). Shuning uchun `guard()` ga
  `staff_request` istisnosi kerak bo'lmadi va "Yo'lga chiqdi" tugmasi hech qayerda yo'qolmaydi.
- `beforePickup` to'rt joydan chaqiriladi: `CourierDeliveryTracker::pickUp`, `::deliver` (o'tkazib yuborilgan olib ketish), `DeliveryMoves::takeOver`,
  `::tookCancelledFood`. `DeliveryAdoption` dan **emas**: ilova o'chiq paytdagi ish rad etilmaydi va muammo ochmaydi.
- `moved()` faqat **bitta** joydan: `DeliveryWriter::save`. `cash_held_by`/`cash_held_amount` ni boshqa hech narsa yozmaydi (`CashCallSitesTest`, I-3).
- `busy` 409; `/courier/sync` da `retry`.
- Smena hisoblagichlari (`courier_shifts.cash_collected`, `earnings`) chaqiruv nuqtasida qo'shiladi: S3 va S4 smenaga tegmaydi.

**Shartnoma metodlari.** Rejadagidan ortiq uchta: `active()` (pul hisobi yuritiladimi; Null: yo'q, shunda K1 javoblari o'zgarmaydi),
`closedUnseen()` (ilova o'chiq paytda qo'ldan ketgan mahsulot: `cash_unsettled`; tugagan bo'lsa `review` ham), `balances()` (jonli ro'yxat uchun bitta so'rov). `due` va `review` ni
kitobning o'zi yozadi. Har metodning chaqiruvchilari va qoidasi interfeys izohida.

**Baza**
- `courier_sync_issues` ning qarorlar CHECK'i yangi nom bilan qo'shiladi (`courier_sync_issues_decisions_check`), eskisi shundan keyin olib tashlanadi.
- `source = 'till'` bilan `shift_id` va `cash_movement_id` CHECK'i qat'iyroq: ikkalasi birga bor yoki birga null.
- Do'kon mosligi triggeri kassa smenasi, kassa harakati va kuryer smenasini ham tekshiradi.
- `request_key` 64 belgi, `Idempotency-Key` esa 255 gacha **[T]** (`IdempotencyService`): 64 dan uzun kalit `hash('sha256', $key)` (64 belgi) bo'lib
  yoziladi. Kassa, Mini App va Telegram bitta qoidani ishlatsin (S3 yordamchisi).
- `deliveries_cash_unbooked_index` o'rnini `deliveries_cash_due_index` oldi: K1 sxema testidagi o'sha satr almashdi.

**Yo'llar**
- Uchta `/pos/courier-cash*` yo'li `permission:pos.cash_in_out,pos.open_shift,pos.close_shift` ortida (rejada faqat birinchisi): `pos.cash_in_out` siz
  kassir menejer PIN tasdig'i (`approval_token`) bilan ishlaydi, qo'lda kassa harakatidagi kabi. Tekshiruv S3T da (403 `approval_required`).
- Kalitsiz yozuv: kassada 428 `idempotency_key_required`.
- 409 `cash_limit` da `delivery_uuid` ham bor (panelda ham), `assign_first` bilan: rad butun amalni, biriktirishni ham qaytaradi. Yetkazish qatori shu
  amalning o'zida yaratilgan bo'lsa u ham qaytadi va `delivery_uuid` `null` (S0b).
- Summa hamma joyda bitta qoida (`CourierRequest::AMOUNT`): o'nlik satr, > 0, tiyingacha, eng ko'pi 9 999 999 999.
- `courier_cash.manage` ni kuryer roliga berib bo'lmaydi.
- `CourierCashChanged::of($storeId, $courierId)` do'kon filiallarini o'zi topadi: S3 va S3T commit'dan keyin shuni yuboradi.
- Kassa bootstrap'i `features` jadvalidan **bitta** o'qish qiladi (indeksli, yozmaydi); hamkor ilovasi bootstrap'i ham shunday. Boshqa hech bir
  yo'lda bayroqsiz do'kon uchun yangi so'rov yo'q.

**Hisob o'chirish.** Yopiq dunyo testi izohlar uchun bandni ro'yxatdagi va'da emas, kod deb talab qiladi: `AccountEraser` `courier_cash_entries.note` va
`courier_cash_handovers.note` ni S0 dayoq tozalaydi, `hasStaffHistory` `courier_cash_accounts.courier_id` va `courier_cash_entries.performed_by` ni so'raydi.
Shuning uchun **har topshirish yozuvida `performed_by` to'ldiriladi** (S3 sharti). S7 ga faqat to'siq qoldi.

**Mijozlar.** `packages/ts/staff` da muammo sabablari yopiq `Record`: yangi uch sabab va `cash_settled` qarorining matni S0 da qo'shildi (aks holda
`tsc` yiqiladi). Hali ham noma'lum sabab panelni yiqitadi (`issueReasonText`): zaxira matnni K2-W2 qo'yadi.

**Farazlar tekshirildi**
- `/pos/*` hovuzi `critical` **[T]** (`FpmPoolRoutingTest`).
- **Kassada onlayn yetkazish buyurtmasi hisob-kitob qilinmaydi** **[T]**: schyot `pos_hall`, `pos_takeaway` va (L ko'rigi, 2-topilma) onlayn **naqd olib ketish**
  buyurtmasiga ochiladi, boshqasi, shu jumladan yetkazish, 409 `not_pos_order`
  (`Domain/Pos/Billing/BillService.php:318`). Ya'ni naqd yetkazish buyurtmasining puli faqat kuryer hisobi orqali kiradi; "mijoz do'konda to'ladi, S = 0"
  yo'li bugun yo'q. Kassir bunday pulni sotuv deb urmasin: K2-P ekranidagi ogohlantirish shu holga.
- POS buyurtmasi `payment_method = cash` bilan yaratiladi **[T]** (`PosOrderService.php:163`): `unpaid_online` belgisini olmaydi, istisno kerak emas.
- Telegram "yo'lga chiqdi" tugmasi rad matnini ko'rsatadi **[T]** (`TelegramCallbackHandler.php:165`, `show_alert`). Telegram bu matnni 200 belgidan
  oshirmaydi: `cash_limit` matni shundan qisqa bo'lsin (S3).
- Hali tekshirilmagan: K1 kuryer ilovasida `delivery.earning` ko'rinishi va `courier.cash_changed` dan keyin `me` qayta o'qilishi (K2-A5); hamkor mobil
  ilovasida 409 `cash_limit` matni (K2-M).

### S0b: mustaqil tekshiruvdan keyingi tuzatishlar (28.12.2026; yuqoridagilardan ham ustun)

**Qarorlar**
- **Yo'lda topshirishda `override_limit` yo'q** (`DeliveryMoves::takeOver`): yangi kuryer limitdan oshsa rad oladi. Menejer pulini oladi yoki o'sha
  kuryerning **o'z** limitini oshiradi (`PUT /dispatch/cash/{courier_id}/limit`).
- **`GET /pos/courier-cash` smenani ochadigan yoki yopadigan kassirga ham** (`pos.open_shift`, `pos.close_shift`): u boshlaydi, menejer tasdiqlaydi.
  `receive` va `payout` uchun baribir `pos.cash_in_out` yoki menejer tasdig'i (`approval_token`) kerak.
- **Qo'lda qarz** (egasining 4-qarori): `POST /dispatch/cash/{courier_id}/charge {amount, reason, order_uuid?}`, musbat `adjustment`.
  - Buyurtma bilan: yozuv `order_id` va `delivery_id` ni birga oladi (CHECK; qisman unikal indeks yetkazish bo'yicha sanaydi). Bitta yetkazishga `non_cash` va
    `adjustment` dan **bittasi**: ikkinchisi 409 `already_charged`, qarzdan keyingi `non-cash` esa 409 `already_reversed`.
  - "Olib yurgan" = yetkazish hozir uniki yoki jurnalda uning `picked_up` yoki `delivered` qatori bor, shu do'konda; aks holda 404. Faqat taklif olgani yetmaydi.
  - Noto'g'ri qarz `shortage` bilan yopiladi. O'sha buyurtma uchun yana qarz kerak bo'lsa `order_uuid` siz, sababi bilan.

**Ilova o'chiq paytda qo'ldan ketgan mahsulot** (I-12). `closedUnseen()` endi `DeliveryAdoption` ning `release()` va `take()` (yo'lga chiqmagan) holatida ham
chaqiriladi: har holda `cash_unsettled` muammosi.
- Yetkazish tugagan: `cash_booking = review`, qarorlar `cash_kept` va `cash_settled`.
- Tugamagan (bo'shatilgan yoki boshqa kuryerda): `cash_booking` ga tegilmaydi, qaror faqat `cash_settled` (`StaffIssues` ro'yxatdan `cash_kept` ni oladi, 422
  `decision_not_allowed`). Aks holda yetkazishning yagona `collected` yozuvi noto'g'ri odamga tushardi. Qarz bo'lsa `charge` bilan yoziladi. Bu qaror `cash_held_*` ga
  tegmaydi: ovqat endi boshqa kuryer qo'lida.

**Kitob qoidalari** (to'lig'i interfeys izohida)
- `lost`: ovqat qog'ozda hech kimda bo'lmasa 409 `invalid_state`, kitob chaqirilmaydi.
- `outstanding()`: `balance` ga hali yozilmagan (`cash_booking = due`) yetkazishlarning sof summasi ham kiradi, `held` faqat qo'ldagi mahsulot. Smenani
  `block` bilan yopish shu balansga qaraydi.
- `dueAtPickup()` ro'yxatning har qatorida chaqiriladi: so'rov qatorga emas, bitta javobga bir marta.
- Onlayn buyurtmada ham (`delivery_fee`) `fee_kept` yoziladi.

**Baza.** `courier_cash_handovers` ham faqat qo'shiladi: kassa harakati (`cash_movements`) topshirishdan **oldin** yoziladi. `down()` yozuv yoki `cash_settled` qarori
bo'lsa birinchi qadamdan oldin rad etadi.

**Hodisa.** `courier.cash_changed` `store.{id}` ga ham: kassasiz do'kon paneli eshitadi.

**Fiksturalar.** K7M2QX bitta hikoya: naqd 85000, yetkazish haqi 10000, `pay_mode = delivery_fee`, limit 0. Olishdan oldin 75000 to'langan, `collected` +85000, `fee_kept`
-10000, balans 0 (`ContractFixturesTest::test_the_cash_fixtures_tell_one_story`).
- `charge` ning `already_charged` i kengroq (nazoratchi qarori, 28.12.2026): shu buyurtma uchun kuryerning hisobida `collected` yoki `goods_lost` bo'lsa ham rad etiladi, bir ovqat uchun ikki marta undirilmaydi.

## Ko'rikdan keyin (K2-FM, K2-FN, K2-FF, 28.12.2026; yuqoridagilardan ustun)

Ikki mustaqil ko'rik (pul mag'zi; ilovalar, panel va Telegram) topgan xatolar va ulardan keyingi qoidalar. Pul mag'zining ikkinchi ko'rigi yana
holatlar topdi: qaysi ovqat ekani endi bazada yoziladi (K2-FM2). Yo'qolgan ovqat va muammo qarorlari oxirgi bo'limda: «Ovqat va pul modeli».

**Kechikib yoziladigan pul va daromad.** Topshirish paytida yozilmay qolsa, keyin **topshirilgan paytdagi holat** bilan yoziladi: kuryer shu orada menejer
bo'lgan (yoki menejer kuryer bo'lgan) bo'lsa ham. Kim bo'lgani jurnalning `delivered` qatorida (`cash_due`, `earning_due`). Belgining o'zi ham yozilmay qolgan
bo'lsa, hozirgi lavozimiga qaraladi.

**Xabarlar olib ketilguncha kuzatiladi.** «Kuryer to'lagan» faqat uning puli kutayotgan **hamma** buyurtmasiga yetsa chiqadi. To'lov boshqa buyurtmaga ketsa, pul
qaytarilsa yoki limit tushsa, xabar yana pul so'raydi. Oxirgi so'z ovqat chiqib ketgach. Ikkinchi tugma bosilsa yozilgan summa qayerga ketgani va yana qancha
kerakligi aytiladi. Pul muammosi xabari uni hal qila oladiganlarga boradi (`courier_cash.manage` va `orders.cancel` birga). Smena ochilsa yoki yopilsa xabarlar
qayta ko'riladi (`ReviewCashNotices`): kassa ochiq bo'lsa tugma yo'q.

**Ko'riklar topgani**

| Nima edi | Tuzatildi |
|---|---|
| Yo'qolib qayta pishgan ovqatning naqdi hech kimga yozilmasdi; `cash_kept` 200 qaytarib yozmasdi | K2-FM |
| Yo'qolgan birinchi ovqatning masalliqlari ombordan chiqmasdi | K2-FM |
| Migratsiyaning `down()` i daromad, ochiq naqd va limitni so'ramasdan o'chirardi | K2-FM |
| Kuryerga qaytarilgan pul egaga boradigan hisobotda xarajat bo'lib ko'rinardi | K2-FM |
| Bir to'lov ikki buyurtmani «to'lagan» deb belgilardi; ikkinchi tugma olingan pulni yashirardi | K2-FN |
| Yozilmay qolgan daromad kuryer menejer bo'lsa yo'qolardi; pul ham boshqa qoida bilan yozilardi | K2-FN, K2-FF |
| Kassada javobi yo'qolgan qabul ilova yopilsa unutilardi, qayta bossa ikki marta yozilishi mumkin edi | K2-FT |
| O'sha xato Mini App va panelda; chalg'ituvchi qaror nomlari; qisman to'lovda «ovqatni bersangiz bo'ladi» | K2-W3 |
| Qaysi ovqat ekani jurnaldan taxmin qilinardi: pul yo'q kuryerga yozilardi, bitta ovqat ikki marta undirilardi, qaror 409 bilan yopilib qolardi | K2-FM2 |
| Bir kuryerli do'konda qayta pishgan ovqat limitni so'ramas, puli yozilmasdi; ovqati chiqib ketgan buyurtma bekor bo'lsa qoldiq qaytardi | K2-FM2 |

## Ovqat va pul modeli (K2-FM2, 28.12.2026; yuqoridagilardan ustun)

**Raqam.** Bitta buyurtmaga do'kondan bir necha ovqat ketishi mumkin. Ular 1, 2, 3... deb raqamlanadi, raqam bazada turadi, keyin taxmin qilinmaydi.

| Qayerda | Nima |
|---|---|
| `deliveries.food_no` | oxirgi chiqqan ovqat; `cash_held_by` aynan shuni ushlab turgan kuryer |
| `deliveries.food_gone_at` | u yo'qolgan deb yozilgan: endi chiqadigani keyingi raqam. Bo'sh: qaytgan ovqatning o'zi yana chiqadi |
| `delivery_events.food_no` | olib ketish, qaytish va topshirish qaysi ovqat haqida; hozirgi biriktirishdan oldin aytilgan olib ketishda `payload.said_at` = haqiqiy vaqti |
| `courier_cash_entries.food_no`, `reverses_id` | yozuv qaysi ovqat haqida; qaysi yozuvni bekor qiladi |

**Qoidalar**
1. Har ovqat bitta joyda: bitta kuryer hisobida, do'konda yoki mijoz to'lagan. Mijozning naqdi bitta hisobda, bir marta.
2. Raqam ikki holda oshadi: yo'qotishdan keyin do'kondan olib ketilganda; topshirilgani hozirgi egasidagi ovqat emasligi ma'lum bo'lganda (unikiga keyingi raqam).
3. Boshqa kuryerdagi ikkinchi ovqat buyurtma topshirilgandan keyin ham **uning qo'lida qoladi** (`held=1` ro'yxatida, `handover` da ismi), xodim «qaytdi» yoki «yo'qoldi»
   demaguncha. Uning ilovasida bu buyurtma «bekor qilindi, ovqatni qaytaring» bo'lib ko'rinadi (`canceled`, `return_pending`).
4. Kech kelgan amal **haqiqiy vaqti** bo'yicha joylanadi: o'sha paytda buyurtma kimga berilgan, u qaysi ovqatni olgan edi (`DeliveryFoods::toldBy`).
   Kech so'z rad etilgandan keyin kuryer yana «olib ketdim» bosgan bo'lsa, xodim qarori **avvalgi** ovqat haqida, yangisi kuryerning qo'lida qoladi.
5. Yo'qolgan ovqat (`goods_lost`) topshirilgani ma'lum bo'lsa, qarz `reverses_id` li `adjustment` bilan qaytariladi va `collected` odatdagidek yoziladi. Yozuvlar o'chmaydi.
6. Bilib bo'lmaydigani so'raladi: yo'qotgan kuryer topshirdi, olib ketish aytilmagan. Avval **topilgan ovqat** deb yoziladi va `lost_then_delivered` ochiladi.
   Yopish, chek, smena va kuryer ishi javobni kutmaydi.
7. Limit har yangi ovqatda so'raladi, o'sha kuryer yana olsa ham: ovqat yo'qolgan (yoki qaytgan) buyurtmani o'sha kuryerga qayta biriktirish haqiqiy biriktirish.
   Uning ilovasi «Filialdan oling» ni ko'rsatadi (`picked_up`, `handover_pending: true`, `handover: null`).
8. Chiqib ketgan ovqatning masallig'i qoldiqqa qaytmaydi, bekor qilish sababi qanday bo'lsa ham. Ombor yozuvi: `docs/STOCK.md` 10-bo'lim.

**Nima bo'ldi, kimning hisobi, qaysi qaror** (naqd buyurtma, A va B kuryer)

| Nima bo'ldi | Kimning hisobida | Xodim qarori |
|---|---|---|
| A yo'qotdi | A: ovqat puli | «Ovqat yo'qoldi» |
| A yo'qotdi, B yangisini olib topshirdi | A: yo'qolgani; B: mijoz puli | kerak emas |
| A yo'qotdi, yangisini A ning o'zi olib topshirdi | A: ikkalasi | kerak emas |
| A yo'qotdi, keyin olib ketishsiz «topshirdim» dedi | A: bitta summa (qarz qaytarildi, mijoz puli yozildi) | `dismiss` = topilgan; `cash_kept` = boshqa ovqat, yo'qolgani qarzga qaytadi |
| A yo'qotdi, B yangisi bilan yo'lda, A «topshirdim» dedi | A: mijoz puli; B: qo'lidagi ovqat | `mark_delivered`; keyin B dagisi: qaytdi yoki yo'qoldi |
| «Qaytdi» deyilgan ovqatni A topshirgan ekan | A: mijoz puli | `mark_delivered` yoki `cash_kept` |
| B ga berilgan, B hech narsa olmagan, A topshirgan | A: mijoz puli; B: hech narsa | `mark_delivered` |
| Boshqasi topshirgan, A ham «topshirdim» dedi | hozircha o'zgarmaydi | `cash_kept` = pul A da (boshqa hisobdagisi qaytariladi); `dismiss` = yo'q |
| Bekor qilingan, kuryer pulni olgan | qaror bilan | `cash_kept` = kuryerda; `cash_returned` = mijozga qaytarildi, hech kimda emas; `cash_settled` = do'konda |
| Bekor qilingan, B ovqat olmagan edi | hech kimda | kerak emas: undan ovqat so'ralmaydi |
| Topilgan ovqat do'konga olib kelindi | qarz turibdi | «Qarzdan kechish» |

**Qarorlar yozadi, rad etmaydi.** `cash_kept` va `cash_returned` buyurtmaning naqdi haqida oxirgi so'z: avvalgi yozuv boshqa hisobda bo'lsa ham qaytariladi. 409 `already_charged`
endi faqat `charge` da. `cash_kept` 422 `decision_not_allowed`: buyurtmada naqd ham, kuryerda qoladigan haq ham yo'q.

**Rad etilgan yechimlar.** Har ovqatga alohida jadval (`cash_held_*` yonida ikkinchi manba, har ilovaga yangi maydon); jurnal tartibidan keyin taxmin qilish (ikki marta
xato bergan); raqamni yo'qotishda oshirish; yangi sabab yoki qaror kodi.

**Tekshiruv.** `CashOracleTest`: kodning jadvallaridan mustaqil «ko'cha» ovqat va pul kimdaligini o'zi biladi (`CourierWorld`), tasodifiy kunlar har qadamda hisob bilan
solishtiriladi. Uzunroq: `RIZQIM_CASH_SEED`, `RIZQIM_CASH_DAYS`, `RIZQIM_CASH_STEPS`, to'liq tarix uchun `RIZQIM_CASH_DIARY`. Aniq holatlar: `WhichFoodTest`.

**Qaytarilgan yozuv qayta yozilmaydi, joyiga qo'yiladi.** Jurnalning unikal indekslari bekor qilingan yozuvni ham sanaydi, shuning uchun `collected`, `fee_kept`,
`goods_lost` (shu ovqat, shu kuryer) va `non_cash` bitta yo'ldan yoziladi: `CashOfDelivery::put()`. Yozuv yo'q: yoziladi; bekor qilingan: `adjustment` bilan qaytadi; turibdi: tegilmaydi.
Bitta raqamli ovqat bir marta va bitta kuryerda yo'qoladi: olib ketishda raqamni `DeliveryFoods::taken()` beradi (hisobdan chiqarilgan raqam yoki boshqa kuryerniki
topilgan ovqat qayta berilmaydi). Daromad sahifasidagi `cash_collected` ham hisobdagi turgan `collected` yozuvlaridan olinadi (hali yozilmagani: `due`).

**Chegaralar.** Kuryer topgan ovqati uchun «olib ketdim» bossa, bu yangi ovqat deb hisoblanadi (bekor qilingan buyurtmada: o'sha ovqat). Kuryerning oflayn bosgan eski
«yetib keldim»i buyurtma unga qaytib kelgandan keyin yetib borsa, bitta ovqat ikkita sanalishi mumkin (faqat omborda, pulda emas). Olib ketilgani hech qachon aytilmagan ovqat (oflayn olingan, keyin bekor
qilingan, muammosi `dismiss`) raqam olmaydi va omborda alohida chiqit bo'lmaydi.
