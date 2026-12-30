import 'dart:async';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import '../features/billing/payment_page.dart' show lostChange;
import '../features/order/frequent_items.dart';
import '../features/order/kitchen_tickets.dart';
import '../features/order/order_controller.dart'
    show ApprovalRunner, OrderNotice;
import '../features/order/order_draft.dart';
import '../features/order/order_format.dart';
import '../features/order/takeaway_widgets.dart' show pickupTimeLabel;
import '../shell/lost_request_memory.dart' show CashGiven;
import 'counter_format.dart';
import 'counter_queue.dart';

/// Tez kassaning bosqichi.
enum CounterStage {
  /// Mijozning savati yig'ilmoqda.
  cart,

  /// Buyurtma ochildi (taomlar oshxonaga ketdi), to'lov kutilmoqda: to'lovni davom ettirish yoki bekor qilish.
  awaitingPayment,

  /// To'landi: talon va "Keyingi mijoz".
  done,
}

/// To'langan sotuv (talon va ekrandagi chek uchun).
class CounterReceipt {
  const CounterReceipt({
    required this.order,
    required this.bill,
    required this.lines,
    required this.paidAt,
    this.number,
    this.ticket,
    this.change = PosMoney.zero,
    this.bills = const <PosBill>[],
  });

  /// All the order's bills when another till split it ([bill] is the one paid here); empty: [bill] alone.
  final List<PosBill> bills;

  List<PosBill> get _all => bills.isEmpty ? <PosBill>[bill] : bills;

  /// The change to hand over: on the screen until the next customer.
  final PosMoney change;

  final PosOrder order;
  final PosBill bill;

  /// Talondagi qisqa ro'yxat ("2 x Osh").
  final List<String> lines;
  final DateTime paidAt;

  /// Navbat raqami: serverning talonidagi, bo'lmasa kassa olgani.
  final int? number;
  final PosQueueTicket? ticket;

  PosMoney get total =>
      PosMoney.sum(<PosMoney>[for (final PosBill b in _all) b.total]);

  /// The money is taken, the fiscal receipt is still on its way: the server keeps the order open ("Fiskal chek kutilmoqda" in
  /// "Navbat") and closes it itself when the receipt comes.
  bool get fiscalPending =>
      _all.any((PosBill b) => b.awaitingReceipt && b.fiscal.isPending);

  /// The provider refused it: it does not come by itself, "Qayta urinish" in "Navbat" asks again.
  bool get fiscalFailed =>
      _all.any((PosBill b) => b.awaitingReceipt && b.fiscal.status == 'failed');

  /// The first of the sale's receipts the provider said no to (a server that tells it).
  PosFiscalState? get refused => _all
      .where((PosBill b) => b.awaitingReceipt && b.fiscal.isRefused)
      .firstOrNull
      ?.fiscal;

  CounterReceipt withBills(PosBill next, List<PosBill> all) => CounterReceipt(
    order: order,
    bill: next,
    bills: all,
    lines: lines,
    paidAt: paidAt,
    number: number,
    ticket: ticket,
    change: change,
  );
}

/// Tez kassa holati (P6-12, A1, A4): menyudan savat (bosish = +1, tez miqdor ×2…×10), "To'lash" — navbat raqami
/// olinadi, buyurtma taomlar bilan **darhol oshxonaga** yuborib ochiladi ("avval to'lov, keyin oshxona": to'langan
/// buyurtma yopiladi, lekin raqami KDS'da qoladi), bitta schyot tuziladi va to'lov sahifasi ochiladi; to'langach talon
/// va "Keyingi mijoz" (bir bosish — yangi savat).
///
/// Ochish so'rovi bitta `Idempotency-Key` va `external_id` bilan: aloqa uzilib qayta bosilsa server ikkinchi buyurtma
/// ochmaydi; aloqa yo'q bo'lsa (P3-31) buyurtma internetsiz navbat orqali ochiladi, raqam o'sha blokdan.
class CounterController extends ChangeNotifier {
  CounterController({
    required this.data,
    required this.tickets,
    required this.frequent,
    required this.queue,
    required this.now,
    Random? random,
  }) : _random = random ?? Random();

  final PosData data;
  final KitchenTickets tickets;
  final FrequentItems frequent;
  final CounterQueueNumbers queue;
  final DateTime Function() now;
  final Random _random;

  /// P6-34: qadoq va olib ketish vaqti (faqat aloqa borida).
  late final PosTakeawayRepository takeaway = PosTakeawayRepository(data.http);

  PosChannel _channel = PosChannel.takeaway;
  PosCatalog? _catalog;
  PosException? _loadError;
  bool _loading = false;
  bool _busy = false;
  bool _disposed = false;
  int _multiplier = 1;
  final List<DraftLine> _lines = <DraftLine>[];
  var _keySeq = 0;
  int _revision = 0;

  // The sale being paid: one key and external id for the whole checkout, so a retry never opens a second order
  String? _externalId;

  // The open request went out and its answer never came (no reply, 5xx): the order may exist on the server with THIS
  // cart. The cart is locked until the same request is repeated (same key and external id) and answered.
  bool _openUnknown = false;
  int? _number;
  bool _numberTaken = false;
  PosOrder? _order;
  PosBill? _bill;
  CounterReceipt? _receipt;

  /// The branch gives numbers, as it was when the payment began: a till that locks itself on the payment page has no
  /// bootstrap any more when the sale is finished.
  bool _numbered = false;

  /// A part of the order is paid and no bill of the rest is known: what is still owed.
  PosMoney? _rest;
  StreamSubscription<PosCatalog>? _catalogSub;
  final StreamController<OrderNotice> _notices =
      StreamController<OrderNotice>.broadcast();

  PosChannel get channel => _channel;

  /// P6-25 (`table_service`): mijozning stol tablichkasi raqami (taom stolga olib boriladi); `null` — yo'q.
  String? get tableLabel => _order?.tableLabel ?? _tableLabel;
  String? _tableLabel;

  /// Stol raqamini yozadi (buyurtma ochilguncha; bo'sh — olib tashlash, 20 belgigacha).
  void setTableLabel(String? label) {
    if (_order != null || _receipt != null) return;
    final String? next = label == null || label.trim().isEmpty
        ? null
        : label.trim();
    if (next == _tableLabel) return;
    _tableLabel = next;
    _touch();
  }

  PosCatalog? get catalog => _catalog;
  PosException? get loadError => _loadError;
  bool get loading => _loading;
  bool get busy => _busy;
  int get multiplier => _multiplier;
  List<DraftLine> get lines => List<DraftLine>.unmodifiable(_lines);
  bool get isEmpty => _lines.isEmpty;
  Stream<OrderNotice> get notices => _notices.stream;

  /// Ochilgan, hali to'lanmagan buyurtma.
  PosOrder? get order => _order;
  PosBill? get bill => _bill;
  CounterReceipt? get receipt => _receipt;

  /// Shu mijozga olingan navbat raqami (ochilgandan keyin — serverniki). `queue_numbers` moduli yo'q filialda —
  /// `null` (talon yo'q; ichki kunlik raqam ekranda ko'rsatilmaydi).
  int? get number =>
      data.session.queueNumbers ? (_order?.queue?.number ?? _number) : null;

  CounterStage get stage => _receipt != null
      ? CounterStage.done
      : (_order != null ? CounterStage.awaitingPayment : CounterStage.cart);

  /// Savatni o'zgartirish mumkin (buyurtma hali ochilmagan va ochish so'rovining natijasi noma'lum emas).
  bool get editable =>
      _order == null && _receipt == null && !_busy && !_openUnknown;

  /// Ochish so'rovi yuborildi-yu, javobi kelmadi: buyurtma serverda shu savat bilan ochilgan bo'lishi mumkin, shuning
  /// uchun savat qulflangan; «To'lash» o'sha so'rovni takrorlaydi. [clear] qulfni oladi (eski buyurtma ochiq
  /// buyurtmalarda qolishi mumkin).
  bool get openUnknown => _openUnknown && _order == null;

  /// Savatdagi taomlar soni (dona bo'yicha; kg qator — bitta).
  int get count => _lines.fold(
    0,
    (int s, DraftLine l) =>
        s + (l.variant.unit.isMeasured ? 1 : l.quantity.wholePart),
  );

  /// Taxminiy jami (aniq narxni server hisoblaydi): taomlar va (olib ketishda) qadoq.
  PosMoney get estimate =>
      PosMoney.sum(_lines.map((DraftLine l) => l.estimate)) +
      (_order == null ? OfflinePackaging.total(packagingLines) : PosMoney.zero);

  // --- qadoq (P6-34) --------------------------------------------------------------------------------------------------

  /// Savatda kassir olib tashlagan qadoq (qoida id → sabab): buyurtma ochilganda serverda ham olib tashlanadi.
  final Map<int, String> _packagingRemoved = <int, String>{};

  List<PosPackagingRule> get _packagingRules =>
      data.session.hasModule(PosModule.packaging)
      ? PosTakeaway.of(data.session.bootstrap?.raw ?? const <String, Object?>{})
            .packaging
      : const <PosPackagingRule>[];

  /// Qadoq qatorlari: ochilgan buyurtmada — serverniki, savatda — filial qoidalari bo'yicha (server bilan bir xil
  /// hisob, [OfflinePackaging]). Zalda va stolga olib boriladigan buyurtmada — yo'q.
  List<PosPackagingLine> get packagingLines {
    final PosOrder? o = _order;
    if (o != null) return o.packagingLines;
    final List<PosPackagingRule> rules = _packagingRules;
    if (rules.isEmpty || _lines.isEmpty) return const <PosPackagingLine>[];
    return OfflinePackaging.lines(
      rules,
      OfflinePackaging.orderType(_channel.wire, _tableLabel),
      <OfflineDish>[
        for (final DraftLine l in _lines)
          OfflineDish(
            productId: l.product.id,
            categoryId: l.product.categoryId,
            quantity: l.quantity,
            measured: l.variant.unit.isMeasured,
            // Kombo ichidagi ichimlik ham o'z taomi sifatida sanaladi (egasi qarori 03.11.2026)
            parts: <OfflineDish>[
              for (final PosComboPart p
                  in l.combo?.resolution.parts ?? const <PosComboPart>[])
                OfflineDish(
                  productId: p.productId,
                  categoryId: p.productId == null
                      ? null
                      : _catalog?.product(p.productId!)?.categoryId,
                  quantity: PosQuantity.whole(p.quantity),
                  measured:
                      _catalog
                          ?.variantByUuid(p.variantUuid ?? '')
                          ?.unit
                          .isMeasured ??
                      false,
                ),
            ],
          ),
      ],
      removed: _packagingRemoved,
    );
  }

  /// Internetsiz: qadoqni olib tashlab ham, qaytarib ham bo'lmaydi (server tasdig'i kerak).
  bool get packagingLocked => data.offline?.active ?? false;

  /// Mijoz o'z paketini olib keldi: savatda — eslab qolinadi, ochilgan buyurtmada — serverda (sabab bilan, auditda).
  /// Schyot chop etilgandan keyin server menejer tasdig'ini so'raydi ([approve] — PIN oynasi, keyin qayta so'rov).
  Future<bool> removePackaging(
    int ruleId,
    String reason, {
    ApprovalRunner? approve,
  }) => _changePackaging(ruleId, reason, approve);

  /// Olib tashlangan qadoqni qaytarish.
  Future<bool> restorePackaging(int ruleId, {ApprovalRunner? approve}) =>
      _changePackaging(ruleId, null, approve);

  Future<bool> _changePackaging(
    int ruleId,
    String? reason,
    ApprovalRunner? approve,
  ) async {
    if (packagingLocked) {
      _emit(
        "Internet yo'q: qadoqni olib tashlab yoki qaytarib bo'lmaydi.",
        error: true,
      );
      return false;
    }
    final PosOrder? o = _order;
    if (o == null) {
      if (!editable) return false;
      if (reason == null) {
        _packagingRemoved.remove(ruleId);
      } else {
        _packagingRemoved[ruleId] = reason;
      }
      _touch();
      return true;
    }
    if (_busy || _receipt != null) return false;
    _busy = true;
    _notify();
    try {
      // A retry with the manager's approval is a new request (its own key)
      Future<PosOrder> call(String? t) => reason == null
          ? takeaway.restorePackaging(
              o.uuid,
              ruleId,
              version: o.version,
              approvalToken: t,
              idempotencyKey: _key(
                'pack-restore:$ruleId:${o.version}:${t ?? ''}',
              ),
            )
          : takeaway.removePackaging(
              o.uuid,
              ruleId,
              version: o.version,
              reason: reason,
              approvalToken: t,
              idempotencyKey: _key(
                'pack-remove:$ruleId:${o.version}:${t ?? ''}',
              ),
            );
      _order = approve != null
          ? await approve<PosOrder>(call)
          : await call(null);
      // The unpaid bill no longer matches the order: «To'lash» makes a new one (a new request, its own key)
      _bill = null;
      _keys.remove('bill:${o.uuid}');
      return true;
    } on PosApprovalCancelled {
      return false;
    } on PosVersionConflict {
      await _reloadOrder();
      _emit("Buyurtma o'zgardi: qayta urinib ko'ring.", error: true);
      return false;
    } on PosException catch (e) {
      _emit(posErrorText(e), error: true);
      return false;
    } finally {
      _busy = false;
      _notify();
    }
  }

  // --- olib ketish vaqti (P6-34) --------------------------------------------------------------------------------------

  DateTime? _pickupAt;
  String? _pickupLabel;

  /// Mijoz keyinroq oladi: tanlangan vaqt (ochilgan buyurtmada — serverniki); `null` — hozir.
  DateTime? get pickupAt =>
      _order != null ? _order!.pickup?.pickupAt : _pickupAt;

  /// Tanlangan vaqt do'kon vaqtida (`HH:mm`); `null` — hozir.
  String? get pickupLabel {
    final PosOrder? o = _order;
    if (o != null) return pickupTimeLabel(o.pickup);
    return _pickupAt == null ? null : _pickupLabel;
  }

  /// Oshxona hali olmagan (vaqtni o'zgartirish mumkin).
  bool get pickupWaiting => _order?.pickup?.waiting ?? true;

  /// Filialning qoidalari (`scheduled_pickup` moduli o'chiq — `null`).
  PosPickupRules? get pickupRules =>
      data.session.hasModule(PosModule.scheduledPickup)
      ? PosTakeaway.of(data.session.bootstrap?.raw ?? const <String, Object?>{})
            .pickup
      : null;

  /// "Vaqtga" tugmasi: olib ketishda, stol raqamisiz, aloqa borida.
  bool get canSchedule =>
      pickupRules != null &&
      _channel == PosChannel.takeaway &&
      (tableLabel ?? '').trim().isEmpty &&
      !(data.offline?.active ?? false) &&
      _receipt == null &&
      ((_order?.pickup?.waiting ?? true) || _order == null);

  /// Taklif qilinadigan vaqtlar (`GET /pos/pickup-slots`).
  Future<List<PosPickupSlot>> pickupSlots() => takeaway.slots();

  /// Vaqtni tanlash yoki olib tashlash: savatda — ochishda yuboriladi; ochilgan buyurtmada — serverda (oshxonaga
  /// chiqqunicha).
  Future<bool> setPickupAt(DateTime? at, {String? label}) async {
    final PosOrder? o = _order;
    if (o == null) {
      if (!editable) return false;
      _pickupAt = at;
      _pickupLabel = at == null ? null : label;
      _touch();
      return true;
    }
    if (_busy) return false;
    _busy = true;
    _notify();
    try {
      final PosOrder changed = await takeaway.setPickupTime(
        o.uuid,
        at,
        version: o.version,
        idempotencyKey: _key('pickup:${o.version}:${at?.toIso8601String()}'),
      );
      _order = changed;
      // LR review C4: "Hozir" (or a time whose kitchen time has come) sends the held dishes now: this till's own ticket
      unawaited(tickets.printSent(o, changed));
      return true;
    } on PosVersionConflict {
      await _reloadOrder();
      _emit("Buyurtma o'zgardi: qayta urinib ko'ring.", error: true);
      return false;
    } on PosException catch (e) {
      _emit(posErrorText(e), error: true);
      return false;
    } finally {
      _busy = false;
      _notify();
    }
  }

  /// To'lanadigan summa: schyot bo'lsa — schyotniki.
  PosMoney get total =>
      _bill?.dueAmount ?? _rest ?? _order?.totalPrice ?? estimate;

  // --- menyu ----------------------------------------------------------------------------------------------------------

  Future<void> load() async {
    _loading = true;
    _loadError = null;
    _notify();
    _catalogSub ??= data.catalog.changes.listen((PosCatalog c) {
      if (c.channel == _channel) {
        _catalog = c;
        _notify();
      }
    });
    try {
      await _loadCatalog();
    } on PosException catch (e) {
      _loadError = e;
    } finally {
      _loading = false;
      _notify();
    }
  }

  Future<void> _loadCatalog() async {
    _catalog =
        data.catalog.cached(_channel) ??
        await data.catalog.load(
          _channel,
          menuVersion: data.session.bootstrap?.menuVersion,
        );
  }

  /// Stop-list yoki qozon o'zgardi.
  Future<void> refreshAvailability() async {
    final int? storeId = data.session.bootstrap?.store.id;
    if (storeId == null) return;
    try {
      await data.catalog.refreshAvailability(storeId: storeId);
    } on PosException {
      // Keyingi hodisada
    }
  }

  /// Olib ketish yoki zalda (stolsiz): narxlar kanal bo'yicha, savat yangi narxlar bilan qoladi (yo'q taom tushadi).
  Future<void> setChannel(PosChannel next) async {
    if (next == _channel) return;
    // On the paid screen the choice is the next customer's
    if (_receipt != null) nextCustomer();
    if (!editable) return;
    _channel = next;
    _resetKeys();
    try {
      await _loadCatalog();
    } on PosException catch (e) {
      _emit(posErrorText(e), error: true);
    }
    final PosCatalog? cat = _catalog;
    if (cat != null) {
      final List<DraftLine> kept = <DraftLine>[];
      for (final DraftLine l in _lines) {
        final PosProduct? p = cat.product(l.product.id);
        final PosVariant? v = p?.variants
            .where((PosVariant x) => x.uuid == l.variant.uuid)
            .firstOrNull;
        if (p == null || v == null || !cat.isVariantAvailable(v)) continue;
        ComboChoice? combo;
        if (l.combo != null) {
          // P6-31: the same picks priced by this channel's menu (an option it does not sell drops the line)
          if (!p.isCombo) continue;
          try {
            combo = resolveCombo(cat, p, l.combo!.picks);
          } on PosComboRejected {
            continue;
          }
        }
        kept.add(
          DraftLine(
            key: l.key,
            product: p,
            variant: v,
            quantity: l.quantity,
            modifiers: l.modifiers,
            combo: combo,
          ),
        );
      }
      if (kept.length != _lines.length) {
        _emit(
          "Bu buyurtma turida sotilmaydigan taomlar savatdan olindi.",
          error: true,
        );
      }
      _lines
        ..clear()
        ..addAll(kept);
    }
    _touch();
  }

  /// Keyingi bosishdagi miqdor (×1…×10); bir marta qo'llanadi va ×1 ga qaytadi.
  void setMultiplier(int n) {
    _multiplier = n.clamp(1, 99);
    _notify();
  }

  // --- savat ----------------------------------------------------------------------------------------------------------

  /// Taom qo'shadi: bosish = +1 (tez miqdor tanlangan bo'lsa — shuncha); bir xili bo'lsa miqdori oshadi. To'langan
  /// sotuvdan keyin birinchi bosish yangi mijozni boshlaydi.
  void add(
    PosProduct product,
    PosVariant variant, {
    PosQuantity? quantity,
    Map<String, int> modifiers = const <String, int>{},
    ComboChoice? combo,
  }) {
    // ×N chosen on the paid screen belongs to the next customer's first dish
    final int times = _multiplier;
    if (_receipt != null) nextCustomer();
    if (!editable) return;
    final PosQuantity base = quantity ?? variant.minimum;
    final PosQuantity q = variant.unit.isMeasured || times == 1
        ? base
        : PosQuantity.milli(base.milli * times);
    _multiplier = 1;
    for (final DraftLine l in _lines) {
      if (l.canMergeWith(variant, modifiers, combo: combo)) {
        l.quantity = l.quantity + q;
        _touch();
        return;
      }
    }
    _lines.add(
      DraftLine(
        key: ++_keySeq,
        product: product,
        variant: variant,
        quantity: q,
        modifiers: Map<String, int>.of(modifiers),
        combo: combo,
      ),
    );
    _touch();
  }

  /// P6-32: qatorning tez modifikatorlari o'zgardi (hajm, "Muzsiz").
  void setModifiers(int key, Map<String, int> modifiers) {
    final DraftLine? l = _line(key);
    if (l == null || !editable) return;
    l.modifiers = Map<String, int>.of(modifiers);
    _touch();
  }

  /// P6-31: kombo qatori qayta tanlandi (kombo oynasida "Saqlash").
  void updateCombo(int key, ComboChoice combo, PosQuantity quantity) {
    final DraftLine? l = _line(key);
    if (l == null || !editable) return;
    l
      ..combo = combo
      ..quantity = quantity.isPositive ? quantity : l.quantity;
    _touch();
  }

  /// Qator miqdori: + / − (donali taomda bittadan, kg da qadam bilan).
  void step(int key, int delta) {
    final DraftLine? l = _line(key);
    if (l == null || !editable) return;
    final PosQuantity unit = l.variant.unit.isMeasured
        ? l.variant.minimum
        : PosQuantity.one;
    final PosQuantity next = PosQuantity.milli(
      l.quantity.milli + unit.milli * delta,
    );
    if (!next.isPositive) {
      remove(key);
      return;
    }
    l.quantity = next;
    _touch();
  }

  void setQuantity(int key, PosQuantity q) {
    final DraftLine? l = _line(key);
    if (l == null || !editable) return;
    if (!q.isPositive) return remove(key);
    l.quantity = q;
    _touch();
  }

  void remove(int key) {
    if (!editable) return;
    _lines.removeWhere((DraftLine l) => l.key == key);
    _touch();
  }

  void clear() {
    if (_openUnknown && _order == null && _receipt == null && !_busy) {
      // The cashier gives the cart up knowing the earlier request may have opened an order: a new sale starts clean
      _emit(
        "Oldingi buyurtma serverda ochilgan bo'lishi mumkin: ochiq buyurtmalar ro'yxatini tekshiring.",
        error: true,
      );
      _reset();
      return;
    }
    if (!editable) return;
    _lines.clear();
    _packagingRemoved.clear();
    _multiplier = 1;
    _touch();
  }

  DraftLine? _line(int key) {
    for (final DraftLine l in _lines) {
      if (l.key == key) return l;
    }
    return null;
  }

  // --- to'lov ---------------------------------------------------------------------------------------------------------

  /// "To'lash": raqam olinadi, buyurtma ochilib oshxonaga yuboriladi (birinchi marta), bitta schyot tuziladi. Qaytaradi:
  /// to'lanadigan schyot yoki `null` (xato — [notices] da).
  Future<PosBill?> checkout({required ApprovalRunner approve}) async {
    if (_busy || _receipt != null) return null;
    if (_order == null && _lines.isEmpty) return null;
    _busy = true;
    _numbered = data.session.queueNumbers;
    _notify();
    try {
      final PosOrder? order = _order ?? await _open(approve);
      if (order == null) return null;
      final PosBill? open = _bill;
      if (open != null && _owes(open)) return open;
      final PosBilling billing = await approve<PosBilling>(
        (String? token) => data.billing.createBills(
          order.uuid,
          version: order.version,
          approvalToken: token,
          idempotencyKey: token == null ? _key('bill:${order.uuid}') : null,
        ),
      );
      final PosBill? bill = billing.bills.where(_owes).firstOrNull;
      _bill = bill;
      if (bill == null) {
        _emit(
          "Schyot tuzilmadi: buyurtmada to'lanadigan taom yo'q.",
          error: true,
        );
      }
      return bill;
    } on PosApprovalCancelled {
      return null;
    } on PosVersionConflict {
      await _reloadOrder();
      _emit(
        "Buyurtma boshqa qurilmada o'zgardi: yangilandi. «To'lash» ni qayta bosing.",
        error: true,
      );
      return null;
    } on PosException catch (e) {
      _emit(posErrorText(e), error: true);
      return null;
    } finally {
      _busy = false;
      _notify();
    }
  }

  Future<PosOrder?> _open(ApprovalRunner approve) async {
    if (!_numberTaken) {
      _number = await queue.take();
      _numberTaken = true;
    }
    _externalId ??= _uuid();
    final List<PosLineInput> items = <PosLineInput>[
      for (final DraftLine l in _lines) l.toInput(),
    ];
    final PosOrder created;
    try {
      created = await approve<PosOrder>(
        (String? token) => data.orders.open(
          channel: _channel,
          guestsCount: _channel == PosChannel.hall ? 1 : null,
          externalId: _externalId,
          items: items,
          send: true,
          queueNumber: _number,
          tableLabel: _tableLabel,
          pickupAt: _channel == PosChannel.takeaway && _tableLabel == null
              ? _pickupAt
              : null,
          approvalToken: token,
          idempotencyKey: token == null ? _key('open:$_revision') : null,
        ),
      );
    } on PosApprovalCancelled {
      // The server asked for the approval and refused: nothing was opened
      _openFailed(definite: true);
      rethrow;
    } on PosException catch (e) {
      _openFailed(definite: _isDefiniteRefusal(e));
      rethrow;
    }
    _openUnknown = false;
    _order = await _applyPackagingRemovals(created);
    await queue.note(created.queue?.number);
    unawaited(tickets.printSent(null, created));
    for (final DraftLine l in _lines) {
      frequent.record(l.product.id);
    }
    return _order!;
  }

  /// P6-34: the packaging the cashier took off in the cart, taken off the opened order too (a failure is told, the sale
  /// goes on with the packaging on the bill).
  Future<PosOrder> _applyPackagingRemovals(PosOrder created) async {
    var order = created;
    if (_packagingRemoved.isEmpty || (data.offline?.active ?? false)) {
      return order;
    }
    for (final MapEntry<int, String> r in _packagingRemoved.entries) {
      final bool on = order.packagingLines.any(
        (PosPackagingLine l) => l.ruleId == r.key && !l.removed,
      );
      if (!on) continue;
      try {
        order = await takeaway.removePackaging(
          order.uuid,
          r.key,
          version: order.version,
          reason: r.value,
          idempotencyKey: _key('pack-remove:${order.uuid}:${r.key}'),
        );
      } on PosException catch (e) {
        _emit('Qadoq olib tashlanmadi: ${posErrorText(e)}', error: true);
      }
    }
    return order;
  }

  /// The server answered and said no (4xx): no order exists, so the next try is a new request with its own external id
  /// and key (a changed cart can never be answered with the earlier order). No answer, 5xx or an unreadable answer: the
  /// order may exist — keep the id and key and lock the cart so the retry is the very same request.
  static bool _isDefiniteRefusal(PosException e) {
    final int? status = e.statusCode;
    return status != null && status >= 400 && status < 500;
  }

  void _openFailed({required bool definite}) {
    if (definite) {
      _openUnknown = false;
      _externalId = null;
      _keys.removeWhere((String k, _) => k.startsWith('open:'));
      return;
    }
    _openUnknown = true;
    _emit(
      "Buyurtma ochildimi, noma'lum: savat qulflandi. «To'lash» ni qayta bosing (bir xil so'rov takrorlanadi).",
      error: true,
    );
  }

  static bool _owes(PosBill b) =>
      !b.isPaid && !b.awaitingReceipt && b.status != 'void';

  /// Dishes on no bill. The server cannot count them ([PosBillingOrder.unbilledAmount] is zero then) when a paid bill
  /// no longer fits the order: the order's own sum tells.
  static bool _unbilled(PosBillingOrder o) =>
      o.unbilledAmount.isPositive ||
      (o.billsOutOfDate && o.totalPrice > o.billedAmount);

  /// To'lov sahifasi qaytdi: [paid] to'landi. Buyurtmaning puli to'liq olingan bo'lsa sotuv mijoz uchun yakunlandi
  /// ([receipt]) — fiskal chek hali kutilayotgan bo'lsa ham: keyingi mijoz kutmaydi, pul qayta so'ralmaydi, chek
  /// "Navbat"da kuzatiladi. Boshqa kassa bo'lgan buyurtmaning bir qismi bo'lsa — qolgani shu ekranda to'lanadi.
  ///
  /// [leaving]: the till locked itself and this screen goes with it. A settled sale is finished from the payment's answer
  /// alone: the other bills are read for the screen only, and the talon must not wait for them.
  Future<void> paymentFinished(
    PosBill paid, {
    required PosBillingOrder order,
    PosMoney change = PosMoney.zero,
    bool leaving = false,
  }) async {
    final bool settled =
        order.isClosed ||
        (!_owes(paid) &&
            !_unbilled(order) &&
            order.paidAmount >= order.billedAmount);
    if (settled && (leaving || order.billedAmount <= paid.total)) {
      _finish(paid, const <PosBill>[], change);
      return;
    }
    // One bill of several: the others are read
    if (await _readSale(paid.uuid, (_) => change) != null) return;
    if (settled) {
      _finish(paid, const <PosBill>[], change);
      return;
    }
    _bill = null;
    _rest = order.totalPrice - order.paidAmount;
    _keys.remove('bill:${order.uuid}');
    _notify();
  }

  /// To'lanmagan buyurtma serverdan (to'lov sahifasi to'lovsiz yopildi). Paid all the same (the answer was lost, or
  /// another till took the money): the sale is done. Returns the change of the payments this till got no answer to
  /// ([lostChange]; of a part too, when the rest is still owed).
  Future<PosMoney> refreshSale({
    required Set<String> told,
    required Iterable<CashGiven> sent,
  }) async =>
      await _readSale(
        _bill?.uuid,
        (PosBill? b) => b == null ? PosMoney.zero : lostChange(b, told, sent),
      ) ??
      PosMoney.zero;

  /// The order's bills as the server has them: all the money taken — the sale is done, else the unpaid bill is the one
  /// to pay. [billUuid] is the bill that was on the payment page, [changeOf] its change (returned). `null`: not read,
  /// nothing changed.
  Future<PosMoney?> _readSale(
    String? billUuid,
    PosMoney Function(PosBill? bill) changeOf,
  ) async {
    final PosOrder? o = _order;
    if (o == null) return PosMoney.zero;
    _busy = true;
    _notify();
    try {
      final PosBilling billing = await data.billing.bills(o.uuid);
      final List<PosBill> live = <PosBill>[
        for (final PosBill b in billing.bills)
          if (b.status != 'void') b,
      ];
      await _reloadOrder();
      final PosBill? here = live
          .where((PosBill b) => b.uuid == billUuid)
          .firstOrNull;
      final PosMoney change = changeOf(here);
      final PosBill? owed = live.where(_owes).firstOrNull;
      final bool closed = billing.order.isClosed || !(_order?.isOpen ?? true);
      if (live.isNotEmpty &&
          (closed || (owed == null && !_unbilled(billing.order)))) {
        _finish(here ?? live.last, live, change);
        return change;
      }
      _bill = owed;
      _rest = owed == null && live.isNotEmpty
          ? billing.order.totalPrice - billing.order.billedAmount
          : null;
      // The next bill is a new request
      if (owed == null) _keys.remove('bill:${o.uuid}');
      return change;
    } on PosException {
      // Keyingi bosishda
      return null;
    } finally {
      _busy = false;
      _notify();
    }
  }

  void _finish(PosBill bill, List<PosBill> bills, PosMoney change) {
    final PosOrder? o = _order;
    if (o == null) return;
    _bill = bill;
    _rest = null;
    final PosQueueTicket? ticket = bill.ticket;
    _receipt = CounterReceipt(
      order: o,
      bill: bill,
      bills: bills,
      lines: <String>[
        for (final DraftLine l in _lines)
          '${l.quantity.label(l.variant.unit)} x ${l.name}',
      ],
      paidAt: now(),
      number: _numbered
          ? (ticket?.number ?? _order?.queue?.number ?? _number)
          : null,
      ticket: ticket,
      change: change,
    );
    _notify();
  }

  /// The paid sale on the screen waits for its fiscal receipt: has it come.
  Future<void> refreshReceipt() async {
    final CounterReceipt? r = _receipt;
    if (r == null || !r.fiscalPending) return;
    try {
      final PosBilling billing = await data.billing.bills(r.order.uuid);
      final List<PosBill> live = <PosBill>[
        for (final PosBill b in billing.bills)
          if (b.status != 'void') b,
      ];
      final PosBill? now = live
          .where((PosBill b) => b.uuid == r.bill.uuid)
          .firstOrNull;
      // The next guest may have begun meanwhile
      if (now == null || !identical(_receipt, r)) return;
      _receipt = r.withBills(now, live);
      _notify();
    } on PosException {
      // Keyingi hodisada
    }
  }

  Future<void> _reloadOrder() async {
    final PosOrder? o = _order;
    if (o == null) return;
    try {
      _order = await data.orders.get(o.uuid);
    } on PosException {
      // eski holat qoladi
    }
  }

  /// Mijoz voz kechdi: ochilgan (to'lanmagan) buyurtma bekor qilinadi (oshxonaga «O'CHIRILDI» markasi).
  Future<bool> cancelSale(
    String reason, {
    required ApprovalRunner approve,
  }) async {
    final PosOrder? before = _order;
    if (before == null || _busy) return false;
    _busy = true;
    _notify();
    try {
      final PosOrder after = await approve<PosOrder>(
        (String? token) => data.orders.cancel(
          before.uuid,
          version: before.version,
          reason: reason,
          approvalToken: token,
        ),
      );
      for (final PosOrderItem i in before.items) {
        final PosOrderItem? now = after.item(i.id);
        if (i.wasSent && !i.isVoid && now != null) {
          unawaited(tickets.printVoid(after, now));
        }
      }
      _busy = false;
      _reset();
      _emit('Buyurtma bekor qilindi.');
      return true;
    } on PosApprovalCancelled {
      return false;
    } on PosVersionConflict {
      await _reloadOrder();
      _emit("Buyurtma o'zgardi: qayta urinib ko'ring.", error: true);
      return false;
    } on PosException catch (e) {
      _emit(posErrorText(e), error: true);
      return false;
    } finally {
      _busy = false;
      _notify();
    }
  }

  /// "Keyingi mijoz": bo'sh savat (bir bosish).
  void nextCustomer() {
    if (_order != null && _receipt == null) return;
    _reset();
  }

  void _reset() {
    _lines.clear();
    _multiplier = 1;
    _order = null;
    _bill = null;
    _rest = null;
    _receipt = null;
    _number = null;
    _numberTaken = false;
    _tableLabel = null;
    _externalId = null;
    _openUnknown = false;
    _packagingRemoved.clear();
    _pickupAt = null;
    _pickupLabel = null;
    _resetKeys();
    _touch();
  }

  // --- yordamchilar ---------------------------------------------------------------------------------------------------

  final Map<String, String> _keys = <String, String>{};

  /// Bir xil amal (bir xil savat) uchun bir xil kalit: aloqa uzilib qayta bosilsa server takrorlamaydi.
  String _key(String what) => _keys[what] ??= _uuid();

  void _resetKeys() => _keys.clear();

  void _touch() {
    if (_order == null) {
      // A changed cart is a new request (its own key)
      _revision++;
      _keys.removeWhere((String k, _) => k.startsWith('open:'));
    }
    _notify();
  }

  String _uuid() {
    final StringBuffer b = StringBuffer();
    for (var i = 0; i < 32; i++) {
      b.write(_random.nextInt(16).toRadixString(16));
      if (i == 7 || i == 11 || i == 15 || i == 19) b.write('-');
    }
    return b.toString();
  }

  void _emit(String message, {bool error = false}) {
    if (!_notices.isClosed) _notices.add(OrderNotice(message, error: error));
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    unawaited(_catalogSub?.cancel());
    unawaited(_notices.close());
    super.dispose();
  }
}
