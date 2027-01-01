import 'dart:convert';

import 'package:pos_core/pos_core.dart';
import 'package:pos_sync/pos_sync.dart';

import '../catalog/catalog_models.dart';
import '../json.dart';
import '../takeaway/takeaway_models.dart';
import 'offline_packaging.dart';
import 'offline_pricing.dart';
import 'offline_settings.dart';

/// Internetsiz rejimdagi buyurtmalarning lokal ko'rinishi: serverdan olingan oxirgi nusxa (buyurtma, schyot, zal,
/// navbat) ustiga navbatdagi (va hali qayta yuklanmagan) amallar qo'yiladi. Natija — serverning o'z JSON shakli, shuning
/// uchun ilova uni oddiy modellar bilan (`PosOrder.fromJson` ...) o'qiydi va ekranlar o'zgarmaydi.
///
/// Narxlar amalning o'zida (menyu nusxasidan, oflayn olingan payt): bu yerda faqat `pos_core` hisobi ([OfflinePricing]).
/// Rad etilgan amal ko'rinishga qo'shilmaydi (serverda u bo'lmagan).
class OfflineOrderBook {
  OfflineOrderBook({required this.store, required this.settings});

  final SyncStore store;
  PosOfflineSettings Function() settings;

  static String orderKey(String uuid) => 'order:$uuid';
  static String billingKey(String uuid) => 'billing:$uuid';
  static const String floorKey = 'floor';
  static const String openOrdersKey = 'open_orders';
  static const String closedOrdersKey = 'closed_orders';

  /// Hamma lokal buyurtmalar (kalit — qurilma bilgan id: oflayn ochilganniki qurilma uuid'si).
  Map<String, OfflineOrderState> build() {
    final Map<String, OfflineOrderState> states = <String, OfflineOrderState>{};
    for (final SyncOperation op in store.operationsAfter(0)) {
      if (op.status == SyncOpStatus.rejected) continue;
      final String? ref = op.orderRef;
      if (ref == null) continue;
      final SyncDoc? base = store.doc(orderKey(store.resolve(ref)));
      if (base != null && base.seq >= op.seq) continue;
      final OfflineOrderState? state = states[ref] ?? _initial(ref, base, op);
      if (state == null) continue;
      states[ref] = state;
      _apply(state, op);
    }
    return states;
  }

  /// Schyot qaysi buyurtmaniki: navbatdagi amallar ko'rinishida yoki serverdan olingan schyot nusxalarida (onlayn
  /// tuzilib, uzilishdan keyin to'lanadigan schyot). Topilmasa `null`.
  (String, OfflineOrderState)? stateOfBill(String billUuid) {
    for (final MapEntry<String, OfflineOrderState> e in build().entries) {
      if (e.value.bill(billUuid) != null) return (e.key, e.value);
    }
    for (final String key in store.docKeys(prefix: 'billing:')) {
      final Map<String, Object?>? billing = _copy(store.doc(key)?.map);
      final bool has = _list(billing?['bills'])
          .any((Map<String, Object?> b) => b['uuid'] == billUuid);
      if (!has) continue;
      final String ref = key.substring('billing:'.length);
      final Map<String, Object?>? order = _copy(store.doc(orderKey(ref))?.map);
      if (order == null) return null;
      return (ref, OfflineOrderState.existing(ref, order, billing, settings()));
    }
    return null;
  }

  /// Buyurtmaning lokal holati (navbatdagi amallar bilan yoki serverdan olingan nusxasi); ko'rilmagan bo'lsa `null`.
  OfflineOrderState? state(String ref) {
    final OfflineOrderState? built = build()[ref];
    if (built != null) return built;
    final Map<String, Object?>? order = _copy(
      store.doc(orderKey(store.resolve(ref)))?.map,
    );
    if (order == null) return null;
    return OfflineOrderState.existing(
      ref,
      order,
      _copy(store.doc(billingKey(store.resolve(ref)))?.map),
      settings(),
    );
  }

  /// Bitta buyurtma (lokal o'zgarishlar bilan); hech qachon ko'rilmagan bo'lsa `null`.
  Map<String, Object?>? order(String ref) {
    final OfflineOrderState? state = build()[ref];
    if (state != null) return state.order;
    return _copy(store.doc(orderKey(store.resolve(ref)))?.map);
  }

  /// Buyurtmaning schyotlari (lokal o'zgarishlar bilan).
  Map<String, Object?>? billing(String ref) {
    final OfflineOrderState? state = build()[ref];
    if (state != null) return state.billingJson();
    final Map<String, Object?>? doc = _copy(
      store.doc(billingKey(store.resolve(ref)))?.map,
    );
    if (doc != null) return doc;
    final Map<String, Object?>? o = order(ref);
    return o == null ? null : OfflineOrderState._emptyBilling(o);
  }

  /// Zal xaritasi: oxirgi nusxa + oflayn ochilgan, o'zgargan va to'langan buyurtmalar.
  Map<String, Object?>? floor() {
    final Map<String, Object?>? base = _copy(store.doc(floorKey)?.map);
    if (base == null) return null;
    final Map<String, OfflineOrderState> states = build();
    final List<Map<String, Object?>> halls = _list(base['halls']);
    final List<Map<String, Object?>> untabled = _list(base['untabled_orders']);

    bool isState(Map<String, Object?> o) => states.values.any(
      (OfflineOrderState s) =>
          s.matches(o['uuid'] as String?) || store.resolve(s.ref) == o['uuid'],
    );
    for (final Map<String, Object?> hall in halls) {
      for (final Map<String, Object?> table in _list(hall['tables'])) {
        final List<Map<String, Object?>> orders = _list(table['orders'])
          ..removeWhere(isState);
        table['orders'] = orders;
      }
    }
    untabled.removeWhere(isState);

    for (final OfflineOrderState s in states.values) {
      if (!s.isOpen) continue;
      final Map<String, Object?> entry = s.floorEntry();
      final int? tableId = (s.order['table'] as Map?)?['id'] as int?;
      Map<String, Object?>? table;
      for (final Map<String, Object?> hall in halls) {
        for (final Map<String, Object?> t in _list(hall['tables'])) {
          if (t['id'] == tableId) table = t;
        }
      }
      if (table != null) {
        (table['orders']! as List<Object?>).add(entry);
      } else {
        untabled.add(entry);
      }
    }

    for (final Map<String, Object?> hall in halls) {
      for (final Map<String, Object?> table in _list(hall['tables'])) {
        final List<Object?> orders = table['orders']! as List<Object?>;
        if (orders.isEmpty && table['status'] != 'reserved_soon') {
          table['status'] = 'free';
        } else if (orders.isNotEmpty &&
            (table['status'] == null || table['status'] == 'free')) {
          table['status'] = 'occupied';
        }
      }
    }
    base['halls'] = halls;
    base['untabled_orders'] = untabled;
    return base;
  }

  /// Ochiq buyurtmalar navbati (`GET /pos/orders?scope=open` shakli).
  List<Map<String, Object?>> openOrders() {
    final List<Map<String, Object?>> base = _list(
      store.doc(openOrdersKey)?.value,
    );
    final Map<String, OfflineOrderState> states = build();
    base.removeWhere(
      (Map<String, Object?> o) => states.values.any(
        (OfflineOrderState s) =>
            s.matches(o['uuid'] as String?) ||
            store.resolve(s.ref) == o['uuid'],
      ),
    );
    // Review L: paid here after the list was read - its kept bills know it
    base.removeWhere((Map<String, Object?> o) {
      final Object? paid = store.doc(billingKey('${o['uuid']}'))?.map?['order'];
      if (paid is! Map || paid['closed_at'] == null) return false;
      if (PosChannel.fromWire('${o['channel']}') != null) return true;
      // Review LR, E7: `closed_at` of an online order says only that its money is taken: it stays here until it is
      // handed over, and nobody is asked for the money again
      o
        ..['closed_at'] = paid['closed_at']
        ..['payment_status'] = paid['payment_status'] ?? o['payment_status']
        ..remove('till_payable');
      return false;
    });
    for (final OfflineOrderState s in states.values) {
      if (s.isOpen) base.add(s.queueRow());
    }
    return base;
  }

  /// Review L, finding 8: orders closed within a day of [now], newest first (`GET /pos/orders?scope=closed` rows): the
  /// server's list as last read, those whose paid bills are kept here, and those closed without internet.
  List<Map<String, Object?>> closedOrders(DateTime now) {
    final Map<String, Map<String, Object?>> rows =
        <String, Map<String, Object?>>{};
    final SyncDoc? list = store.doc(closedOrdersKey);
    bool lately(DateTime? at) =>
        at != null && now.difference(at) < const Duration(hours: 24);
    DateTime? closedAt(Map<String, Object?> r) =>
        DateTime.tryParse('${r['closed_at']}');
    for (final Map<String, Object?> r in _list(list?.value)) {
      // Handed over without the money (no `closed_at`): as old as the list
      if (lately(closedAt(r) ?? list?.takenAt)) rows['${r['uuid']}'] = r;
    }
    for (final String key in store.docKeys(prefix: 'billing:')) {
      final Object? bill = store.doc(key)?.map?['order'];
      if (bill is! Map || bill['closed_at'] == null) continue;
      final String uuid = key.substring('billing:'.length);
      final Map<String, Object?>? order = store.doc(orderKey(uuid))?.map;
      if (order == null || rows.containsKey(uuid)) continue;
      final Map<String, Object?> row = OfflineOrderState.closedRow(
        order,
        bill.cast<String, Object?>(),
      );
      if (lately(closedAt(row))) rows[uuid] = row;
    }
    for (final OfflineOrderState s in build().values) {
      final Object? bill = s.billingJson()['order'];
      if (s.isOpen || bill is! Map || bill['closed_at'] == null) continue;
      rows[store.resolve(s.ref)] = OfflineOrderState.closedRow(
        s.order,
        bill.cast<String, Object?>(),
      );
    }
    return rows.values.toList()..sort(
      (Map<String, Object?> a, Map<String, Object?> b) =>
          (closedAt(b) ?? now).compareTo(closedAt(a) ?? now),
    );
  }

  OfflineOrderState? _initial(String ref, SyncDoc? base, SyncOperation op) {
    if (op.type == SyncOpType.orderOpen) {
      return OfflineOrderState.created(ref, op, settings());
    }
    final Map<String, Object?>? order = _copy(base?.map);
    if (order == null) return null;
    final Map<String, Object?>? billing = _copy(
      store.doc(billingKey(store.resolve(ref)))?.map,
    );
    return OfflineOrderState.existing(ref, order, billing, settings());
  }

  void _apply(OfflineOrderState s, SyncOperation op) {
    switch (op.type) {
      case SyncOpType.orderOpen:
        s.addRound(op, 1);
      case SyncOpType.orderRound:
        s.addRound(op, s.rounds + 1);
      case SyncOpType.orderSend:
        s.send(op);
      case SyncOpType.orderVoid:
        s.voidLine(op);
      case SyncOpType.orderServed:
        s.served(op);
      case SyncOpType.billCreate:
        s.createBill(op);
      case SyncOpType.billPay:
        s.pay(op);
      case SyncOpType.orderClose:
        s.closeIfSettled(op.occurredAt);
      case SyncOpType.orderCourseSend:
        s.sendCourse(op);
      case SyncOpType.orderWeight:
        s.weigh(op);
      // P6 local bridge
      case SyncOpType.kitchenBump:
        s.kitchenStatus(op, ready: true);
      case SyncOpType.kitchenRecall:
        s.kitchenStatus(op, ready: false);
      case SyncOpType.kitchenAssembled:
        s.order['assembled_at'] ??= op.occurredAt.toUtc().toIso8601String();
      case SyncOpType.billRequest:
        s.order['bill_requested_at'] ??= op.occurredAt
            .toUtc()
            .toIso8601String();
      // M5 S2: a discount given offline (its amount is worked out in recalculate, with every line change)
      case SyncOpType.orderDiscount:
        s.discount(op);
    }
    s.recalculate();
    s.touch(op);
  }

  static Map<String, Object?>? _copy(Map<String, Object?>? m) => m == null
      ? null
      : (jsonDecode(jsonEncode(m)) as Map).cast<String, Object?>();

  static List<Map<String, Object?>> _list(Object? v) => <Map<String, Object?>>[
    for (final Object? e in (v as List<Object?>?) ?? const <Object?>[])
      if (e is Map) e.cast<String, Object?>(),
  ];
}

/// M5 S2 (docs/scale/M5_DESIGN.md 3-bo'lim): buyurtma chegirmasining hisobi — serverdagi bilan tiyingacha bir xil
/// (`PosChargesCalculator::discountOf`, `PosOrderService::cashierMayDiscount`). Ikkala tomon bitta fayl bilan
/// tekshiriladi: `backend/tests/Fixtures/offline_discount_vectors.json`.
abstract final class OfflineDiscount {
  /// Buyurtma JSON'idagi server maydoni (`discount_promo`): chegirma promo-kodniki. Uni faqat server hisoblaydi
  /// (kodning minimal summasi va chegarasi kassada yo'q) — kassa buni hech qachon sabab matnidan (`promo:...`)
  /// aniqlamaydi: sababni xodim o'zi yozadi.
  static const String promoKey = 'discount_promo';

  /// Qiymat yuzdan birlarda: foiz `"12.5"` → 1250, summa `"25000.50"` → 2 500 050 (tiyin). Manfiy, ikkidan ortiq
  /// kasr raqamli yoki o'qib bo'lmaydigan qiymat — `null`.
  static int? hundredths(Object? value) {
    if (value == null) return null;
    try {
      final int h = percentHundredths(value is num ? value : '$value');
      return h < 0 ? null : h;
    } on FormatException {
      return null;
    }
  }

  /// Qiymat serverdagi ko'rinishda: `"10.00"`, `"25000.50"`.
  static String canonical(int hundredths) => PosMoney(hundredths).toApiString();

  /// Chegirma summasi [items] dan (bekor qilinmagan taomlar jami; qadoq, xizmat haqi, xona puli hech qachon
  /// chegirilmaydi): foiz — `items × value / 100`, bir marta butun so'mga half-up; summa — butun so'mga half-up; har
  /// ikkalasi taomlar jamidan ko'p emas (tiyingacha). Turi yoki qiymati yo'q — 0.
  static PosMoney amount(String? kind, Object? value, PosMoney items) {
    final int? h = hundredths(value);
    if (h == null || (kind != 'percent' && kind != 'amount')) {
      return PosMoney.zero;
    }
    if (!items.isPositive) return PosMoney.zero;
    final PosMoney discount = kind == 'percent'
        // tiyin × (percent × 100) / 10 000 = tiyin; / 100 more = so'm, rounded once
        ? PosMoney(divideHalfUp(items.tiyin * h, 1000000) * 100)
        : PosMoney(h).roundToSom();
    return discount > items ? items : discount;
  }

  /// Kassir (`orders.discount` siz) shu chegirmani filial chegarasi [limit] (`cashier_discount_max_percent`) ichida
  /// bera oladimi: foiz — `value ≤ limit`; summa — `value × 100 ≤ items × limit`, aniq (qiymat yozilganidek,
  /// yaxlitlashdan oldin). Chegara yo'q yoki 0 — yo'q.
  static bool withinLimit(
    String kind,
    String value,
    PosMoney items,
    String? limit,
  ) {
    final int? h = hundredths(value);
    final int max = hundredths(limit) ?? 0;
    if (h == null || max <= 0) return false;
    return kind == 'percent' ? h <= max : h * 10000 <= items.tiyin * max;
  }
}

/// Bitta buyurtmaning lokal holati (serverdagi JSON shaklida) va uning schyotlari.
class OfflineOrderState {
  OfflineOrderState._(
    this.ref,
    this.order,
    this._billing,
    this._settings, {
    required this.created,
  });

  factory OfflineOrderState.created(
    String ref,
    SyncOperation op,
    PosOfflineSettings settings,
  ) {
    final Map<String, Object?> p = op.payload;
    final Map<String, Object?>? view = (p['view'] as Map?)
        ?.cast<String, Object?>();
    final String channel = p['channel'] as String? ?? 'pos_takeaway';
    final String opened = op.occurredAt.toUtc().toIso8601String();
    final String? local = p['local_number'] as String?;
    final Map<String, Object?> order = <String, Object?>{
      'uuid': ref,
      'short_code': local,
      'status': 'accepted',
      'channel': channel,
      'type': channel == 'pos_hall' ? 'dine_in' : 'pickup',
      'store_id': view?['store_id'],
      'branch_id': view?['branch_id'],
      'version': 1,
      'hall': view?['hall'],
      'table': view?['table'],
      'hall_ref': (view?['hall'] as Map?)?['name'],
      'table_ref': (view?['table'] as Map?)?['name'],
      'guests_count': p['guests_count'],
      // P6 local bridge: a waiter's order opened through the hub is theirs
      'waiter': view?['waiter'],
      'opened_by': op.staffId,
      'device_id': null,
      'booking_id': null,
      'booking_uuid': null,
      'deposit_available': '0.00',
      'bill_locked': false,
      'bill_requested_at': null,
      'notes': p['note'],
      'table_label': p['table_label'],
      'opened_at': opened,
      'updated_at': opened,
      'subtotal': '0.00',
      'discount': '0.00',
      'service_charge_amount': '0.00',
      'place_fee_amount': '0.00',
      'room_fee_amount': '0.00',
      'min_spend_topup_amount': '0.00',
      'total_price': '0.00',
      'charges': <String, Object?>{
        'waived': <Object?>[],
        'waivers': <Object?>[],
      },
      'offline': <String, Object?>{
        'local_number': local,
        'queue_number': ?p['queue_number'],
        'created_at': opened,
        'synced_at': null,
        'flags': <Object?>[],
        'pending': true,
      },
      'rounds': 0,
      'items': <Object?>[],
    };
    return OfflineOrderState._(ref, order, null, settings, created: true);
  }

  factory OfflineOrderState.existing(
    String ref,
    Map<String, Object?> order,
    Map<String, Object?>? billing,
    PosOfflineSettings settings,
  ) => OfflineOrderState._(ref, order, billing, settings, created: false);

  /// Qurilma bilgan id (oflayn ochilganniki — qurilma uuid'si).
  final String ref;
  final Map<String, Object?> order;
  Map<String, Object?>? _billing;
  final PosOfflineSettings _settings;

  /// Oflayn ochilgan (serverda hali yo'q yoki endi yetib bordi).
  final bool created;

  bool matches(String? uuid) =>
      uuid != null && (uuid == ref || uuid == order['uuid']);

  bool get isOpen =>
      order['status'] != 'delivered' && order['status'] != 'canceled';

  int get rounds => (order['rounds'] as num?)?.toInt() ?? 0;

  List<Map<String, Object?>> get items => <Map<String, Object?>>[
    for (final Object? e in order['items']! as List<Object?>)
      if (e is Map<String, Object?>) e,
  ];

  // --- buyurtma ---------------------------------------------------------------------------------------------------

  void addRound(SyncOperation op, int roundNo) {
    final Map<String, Object?> p = op.payload;
    final List<Object?> target = order['items']! as List<Object?>;
    final List<Map<String, Object?>> lines = _maps(p['items']);
    final String? roundMode = p['fire_mode'] as String?;
    final bool send = p['send'] == true;
    final String at = op.occurredAt.toUtc().toIso8601String();
    final Map<String, Object?> addedBy = <String, Object?>{
      'id': op.staffId,
      'name': (p['view'] as Map?)?['staff_name'],
    };
    var i = 0;
    for (final Map<String, Object?> line in <Map<String, Object?>>[
      ...lines,
      ..._maps(p['auto_items']),
    ]) {
      i++;
      final PosQuantity qty = PosQuantity.parse(line['quantity']);
      final PosUnit unit = PosUnit.fromWire(line['unit'] as String?);
      final PosMoney price = PosMoney.parse(line['unit_price']);
      final List<Map<String, Object?>> mods = _maps(line['modifiers']);
      final PosMoney perUnit = PosMoney.sum(<PosMoney>[
        for (final Map<String, Object?> m in mods)
          PosMoney.parse(m['price_delta']) *
              ((m['quantity'] as num?)?.toInt() ?? 1),
        // P6-31: a combo's picks add their deltas to the line's modifiers total (as on the server)
        if (line['combo_delta'] != null) PosMoney.parse(line['combo_delta']),
      ]);
      final int? course = (line['course_no'] as num?)?.toInt();
      // P6-21: a course after the one the kitchen has is held, as on the server
      final String fire = course != null && course > firedCourse
          ? 'hold'
          : line['fire_mode'] as String? ?? roundMode ?? 'now';
      final bool sendNow = send && fire == 'now';
      final String? weightBasis = line['weight_basis'] as String?;
      target.add(<String, Object?>{
        'id': -(op.seq * 1000 + i),
        'client_line_id': line['line_id'],
        'round_no': roundNo,
        'product_variant_id': line['product_variant_id'],
        'product_name': line['name'] ?? '',
        'variant_name': line['variant_name'],
        'quantity': qty.toApiString(),
        'unit': unit.wire,
        'quantity_label': qty.label(
          unit,
          unitLabel: line['unit_label'] as String?,
        ),
        'unit_price': price.toApiString(),
        'modifiers': <Object?>[
          for (final Map<String, Object?> m in mods)
            <String, Object?>{
              'id': m['modifier_id'] ?? 0,
              'name': m['name'] ?? "Qo'shimcha",
              'group_name': m['group_name'],
              'quantity': m['quantity'] ?? 1,
              'price_delta': PosMoney.parse(m['price_delta']).toApiString(),
            },
        ],
        'modifiers_total': perUnit.toApiString(),
        'total_price': OfflinePricing.lineTotal(
          price,
          qty,
          perUnit,
          unit,
        ).toApiString(),
        'note': line['note'],
        'seat_no': line['seat_no'],
        'fire_mode': fire,
        'due_at': null,
        'kitchen_status': sendNow ? 'sent' : 'pending',
        'station_id': line['station_id'],
        'sent_at': sendNow ? at : null,
        'ready_at': null,
        'added_by': addedBy,
        'added_at': at,
        'voided_at': null,
        'voided_by': null,
        'void_reason': null,
        'course_no': course,
        'weight_status': weightBasis == null ? null : 'awaiting',
        'weight_basis': weightBasis,
        'weighed_by': null,
        'weighed_at': null,
        'combo_parts': line['combo_parts'],
        // P6-34: for the packaging rules
        'product_id': line['product_id'],
        'category_id': line['category_id'],
        'offline': true,
        'auto': line['line_id'] == null,
      });
    }
    if (roundNo > rounds) order['rounds'] = roundNo;
    if (send) _started();
  }

  void send(SyncOperation op) {
    final List<Object?>? refs = op.payload['lines'] as List<Object?>?;
    final String at = op.occurredAt.toUtc().toIso8601String();
    var any = false;
    for (final Map<String, Object?> item in items) {
      if (item['kitchen_status'] != 'pending') continue;
      final bool pick = refs == null
          ? item['fire_mode'] != 'hold'
          : refs.any((Object? r) => _is(item, r));
      if (!pick) continue;
      item['kitchen_status'] = 'sent';
      item['sent_at'] = at;
      any = true;
    }
    if (any) _started();
  }

  /// P6-21 / P6-25: the order's courses and its lines waiting for a weight, as the server shows them.
  void _restaurantSummary() {
    final Map<int, Map<String, int>> courses = <int, Map<String, int>>{};
    var pendingWeight = 0;
    for (final Map<String, Object?> item in items) {
      if (item['kitchen_status'] == 'void') continue;
      if (item['weight_status'] == 'awaiting') pendingWeight++;
      final int? course = (item['course_no'] as num?)?.toInt();
      if (course == null) continue;
      final Map<String, int> row = courses[course] ??= <String, int>{
        'items': 0,
        'sent': 0,
        'ready': 0,
        'served': 0,
      };
      row['items'] = row['items']! + 1;
      if (item['sent_at'] != null) row['sent'] = row['sent']! + 1;
      if (item['kitchen_status'] == 'ready') row['ready'] = row['ready']! + 1;
      if (item['kitchen_status'] == 'served') {
        row['served'] = row['served']! + 1;
      }
    }
    final List<int> numbers = courses.keys.toList()..sort();
    order['courses'] = <Object?>[
      for (final int no in numbers)
        <String, Object?>{
          'course_no': no,
          'status': switch (courses[no]!) {
            final Map<String, int> r when r['served'] == r['items'] => 'served',
            final Map<String, int> r
                when r['ready']! + r['served']! == r['items'] =>
              'ready',
            final Map<String, int> r when r['sent']! > 0 => 'sent',
            _ => 'held',
          },
          ...courses[no]!,
        },
    ];
    order['weight_pending'] = pendingWeight;
  }

  /// P6-21: the last course the kitchen has (at least 1).
  int get firedCourse {
    var fired = 1;
    for (final Map<String, Object?> item in items) {
      final int? course = (item['course_no'] as num?)?.toInt();
      if (course != null &&
          item['sent_at'] != null &&
          item['kitchen_status'] != 'void' &&
          course > fired) {
        fired = course;
      }
    }
    return fired;
  }

  /// P6-21: "N-kursni yuborish".
  void sendCourse(SyncOperation op) {
    final int? course = (op.payload['course_no'] as num?)?.toInt();
    final String at = op.occurredAt.toUtc().toIso8601String();
    var any = false;
    for (final Map<String, Object?> item in items) {
      if (item['kitchen_status'] != 'pending' || item['course_no'] != course) {
        continue;
      }
      item['kitchen_status'] = 'sent';
      item['sent_at'] = at;
      any = true;
    }
    if (any) _started();
  }

  /// P6-25: the real weight of a line weighed later: its quantity and total at its own price.
  void weigh(SyncOperation op) {
    final Map<String, Object?>? item = line(op.payload['line']);
    if (item == null || item['kitchen_status'] == 'void') return;
    final PosQuantity qty = PosQuantity.parse(op.payload['quantity']);
    final PosUnit unit = PosUnit.fromWire(item['unit'] as String?);
    item['quantity'] = qty.toApiString();
    item['quantity_label'] = qty.label(unit);
    item['total_price'] = OfflinePricing.lineTotal(
      PosMoney.parse(item['unit_price']),
      qty,
      PosMoney.parse(item['modifiers_total']),
      unit,
    ).toApiString();
    item['weight_status'] = 'weighed';
    item['weighed_by'] = <String, Object?>{
      'id': op.staffId,
      'name': (op.payload['view'] as Map?)?['staff_name'],
    };
    item['weighed_at'] = op.occurredAt.toUtc().toIso8601String();
  }

  /// M5 S2: internetsiz berilgan chegirma (`order.discount`): turi va qiymati buyurtmada qoladi, summasi
  /// [recalculate] da har qator o'zgarishida qayta hisoblanadi. Qiymat 0 — chegirma olib tashlanadi.
  void discount(SyncOperation op) {
    final Map<String, Object?> p = op.payload;
    final Object? kind = p['kind'];
    final int? h = OfflineDiscount.hundredths(p['value']);
    final bool given =
        h != null && h > 0 && (kind == 'percent' || kind == 'amount');
    order
      ..['discount_kind'] = given ? kind : null
      ..['discount_value'] = given ? OfflineDiscount.canonical(h) : null
      ..['discount_reason'] = given ? p['reason'] : null
      ..['discount_by'] = given ? op.staffId : null
      // A hand discount replaces a promo code's, as on the server (the order's promo_code_id is cleared)
      ..[OfflineDiscount.promoKey] = false;
    if (!given) order['discount'] = '0.00';
  }

  /// The order's discount on [itemsTotal]: by its kind and value when it has them (given at the till, online or
  /// offline); else, and for a promo code (the server's `discount_promo`, never the reason's text: a typed reason
  /// may read anything), the amount the server stored.
  PosMoney _discountOn(PosMoney itemsTotal) {
    final String? kind = order['discount_kind'] as String?;
    final Object? value = order['discount_value'];
    // Recomputed only when the server said it is NOT a promo code's (`false`), or the discount was given on this
    // till offline (discount() sets `false`). No key at all (cached from an older server): unknown, the stored amount
    // stands
    final bool promo = order[OfflineDiscount.promoKey] != false;
    if (kind == null ||
        promo ||
        OfflineDiscount.hundredths(value) == null ||
        (kind != 'percent' && kind != 'amount')) {
      return PosMoney.parse(order['discount']);
    }
    return OfflineDiscount.amount(kind, value, itemsTotal);
  }

  void voidLine(SyncOperation op) {
    final Map<String, Object?>? item = line(op.payload['line']);
    if (item == null || item['kitchen_status'] == 'void') return;
    item['kitchen_status'] = 'void';
    item['voided_at'] = op.occurredAt.toUtc().toIso8601String();
    item['voided_by'] = <String, Object?>{'id': op.staffId, 'name': null};
    item['void_reason'] = op.payload['reason'];
  }

  void served(SyncOperation op) {
    final Map<String, Object?>? item = line(op.payload['line']);
    if (item == null) return;
    item['kitchen_status'] = 'served';
    item['ready_at'] ??= op.occurredAt.toUtc().toIso8601String();
  }

  /// P6: KDS qatorni "tayyor" qildi ([ready]) yoki qaytardi (yana oshxonada).
  void kitchenStatus(SyncOperation op, {required bool ready}) {
    final Map<String, Object?>? item = line(op.payload['line']);
    if (item == null) return;
    final Object? status = item['kitchen_status'];
    if (ready && status == 'sent') {
      item['kitchen_status'] = 'ready';
      item['ready_at'] = op.occurredAt.toUtc().toIso8601String();
    } else if (!ready && status == 'ready') {
      item['kitchen_status'] = 'sent';
      item['ready_at'] = null;
    }
  }

  /// Qator: qurilma id'si (uuid), server id'si yoki lokal (manfiy) id bo'yicha.
  Map<String, Object?>? line(Object? ref) {
    for (final Map<String, Object?> item in items) {
      if (_is(item, ref)) return item;
    }
    return null;
  }

  static bool _is(Map<String, Object?> item, Object? ref) =>
      ref != null &&
      (item['client_line_id'] == ref ||
          item['id'] == ref ||
          '${item['id']}' == '$ref');

  void _started() {
    if (order['status'] == 'accepted') order['status'] = 'preparing';
  }

  void touch(SyncOperation op) {
    order['version'] = ((order['version'] as num?)?.toInt() ?? 0) + 1;
    order['updated_at'] = op.occurredAt.toUtc().toIso8601String();
    final Object? offline = order['offline'];
    if (offline is Map<String, Object?>) {
      offline['pending'] = true;
    } else {
      order['offline'] = <String, Object?>{
        'local_number': null,
        'created_at': null,
        'synced_at': null,
        'flags': <Object?>[],
        'pending': true,
      };
    }
  }

  /// A line that is part of the money, as the server counts (BillableOrder::claimed, PosOrderItem.notCounted): not
  /// voided, and not a pre-order line flagged unavailable at "Keldi" (`unavailable_reason`) that never went to the
  /// kitchen. Such a line is in no total, no discount base and on no bill.
  static bool counts(Map<String, Object?> item) =>
      item['kitchen_status'] != 'void' &&
      (item['unavailable_reason'] == null || item['sent_at'] != null);

  /// As the server when a bill is created (BillService::voidUnclaimed): the flagged lines nobody sent are voided by
  /// the system (`voided_by: null`), so the copy shows what the server will hold once the bill syncs.
  void _voidUnclaimed(SyncOperation op) {
    for (final Map<String, Object?> i in items) {
      if (i['kitchen_status'] == 'void' || counts(i)) continue;
      i
        ..['kitchen_status'] = 'void'
        ..['voided_at'] = op.occurredAt.toUtc().toIso8601String()
        ..['voided_by'] = null
        ..['void_reason'] =
            'Mavjud emas, schyotga kiritilmadi (avtomatik): ${i['unavailable_reason']}';
    }
  }

  /// Xizmat qatorlari va jami (docs/POS_SPEC.md 2.7, oddiy qoidalar).
  void recalculate() {
    _restaurantSummary();
    final PosMoney itemsTotal = PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> i in items)
        if (counts(i)) PosMoney.parse(i['total_price']),
    ]);
    // M5 S2: a percent (or an amount) is taken again from the lines as they stand, as the server does
    final PosMoney discount = _discountOn(itemsTotal);
    final PosMoney gap = itemsTotal - discount;
    final PosMoney after = gap.isPositive ? gap : PosMoney.zero;
    final Map<String, Object?> charges =
        (order['charges'] as Map?)?.cast<String, Object?>() ??
        <String, Object?>{};
    final Set<String> waived = <String>{
      for (final Object? w
          in (charges['waived'] as List<Object?>?) ?? const <Object?>[])
        '$w',
    };
    final String channel = order['channel'] as String? ?? 'pos_hall';
    final int? hallId = (order['hall'] as Map?)?['id'] as int?;
    final int? tableId = (order['table'] as Map?)?['id'] as int?;
    final int? guests = (order['guests_count'] as num?)?.toInt();
    final PosOfflineFee? fee = _settings.feeFor(hallId, channel);
    // P6-22 (C1): the row's service charge rules for this order (type, large group, cover), as PosChargesCalculator
    final OfflineServiceCharge? resolved = fee == null
        ? null
        : OfflinePricing.serviceCharge(
            fee,
            orderType: OfflinePricing.orderType(
              channel,
              order['table_label'] as String?,
            ),
            guests: guests,
            locked: _settings.serviceChargeLocked,
          );
    final String percent =
        resolved?.percent ??
        (charges['service_charge_percent'] as String? ?? '0.00');

    final PosMoney service = waived.contains('service_charge')
        ? PosMoney.zero
        : OfflinePricing.percentSom(after, percent);
    final PosMoney place = waived.contains('place_fee')
        ? PosMoney.zero
        : resolved != null
        ? OfflinePricing.placeFee(
            resolved.placeFeeAmount,
            resolved.placeFeeMode,
            guests,
          )
        : created
        ? PosMoney.zero
        : PosMoney.parse(order['place_fee_amount']);
    final PosOfflinePlace? spot = tableId == null
        ? null
        : _settings.place(tableId);
    final PosMoney room = waived.contains('room_fee')
        ? PosMoney.zero
        : created
        ? (channel == 'pos_hall'
              ? (spot?.roomFee ?? PosMoney.zero)
              : PosMoney.zero)
        : PosMoney.parse(order['room_fee_amount']);
    final PosMoney minSpend = created
        ? (spot == null
              ? PosMoney.zero
              : (spot.minSpendMode == 'per_person'
                    ? spot.minSpend * ((guests ?? 0) < 1 ? 1 : guests!)
                    : spot.minSpend))
        : PosMoney.parse(charges['min_spend']);
    final PosMoney topup = waived.contains('min_spend_topup')
        ? PosMoney.zero
        : OfflinePricing.minSpendTopup(minSpend, 'per_table', guests, after);
    // P6-34: the packaging lines of a takeaway (never discounted), as PosChargesCalculator
    final List<PosPackagingLine> packaging = _packaging(channel, charges);
    final PosMoney packagingAmount = OfflinePackaging.total(packaging);
    final PosMoney total =
        after + service + place + room + topup + packagingAmount;

    order
      ..['subtotal'] = itemsTotal.toApiString()
      ..['discount'] = discount.toApiString()
      ..['service_charge_amount'] = service.toApiString()
      ..['place_fee_amount'] = place.toApiString()
      ..['room_fee_amount'] = room.toApiString()
      ..['min_spend_topup_amount'] = topup.toApiString()
      ..['packaging_amount'] = packagingAmount.toApiString()
      ..['total_price'] = total.toApiString();
    order['charges'] = <String, Object?>{
      ...charges,
      'items_subtotal': itemsTotal.toApiString(),
      'discount': discount.toApiString(),
      'service_charge_percent': service.isPositive ? percent : '0.00',
      'service_charge_amount': service.toApiString(),
      'place_fee_amount': place.toApiString(),
      'room_fee_amount': room.toApiString(),
      'min_spend': minSpend.toApiString(),
      'min_spend_topup_amount': topup.toApiString(),
      'packaging_amount': packagingAmount.toApiString(),
      'packaging_lines': <Object?>[
        for (final PosPackagingLine l in packaging) l.toJson(),
      ],
      'total': total.toApiString(),
      if (resolved != null) ...<String, Object?>{
        'service_charge_rule': !service.isPositive
            ? 'none'
            : (resolved.rule == 'none' ? 'base' : resolved.rule),
        'place_fee_kind': resolved.cover && place.isPositive
            ? 'cover'
            : 'place_fee',
        'service_charge_notice': fee!.serviceChargeNotice,
      },
    };
    _syncBillingOrder();
  }

  /// P6-34: the order's packaging lines by the branch's rules (OfflinePackaging); an order from the server whose
  /// packaging the till cannot work out (no rules cached, its dishes unknown) keeps the lines the server gave it.
  List<PosPackagingLine> _packaging(
    String channel,
    Map<String, Object?> charges,
  ) {
    final List<PosPackagingLine> stored = <PosPackagingLine>[
      for (final Map<String, Object?> l in _maps(charges['packaging_lines']))
        PosPackagingLine.fromJson(PosJson.of(l)),
    ];
    final List<PosPackagingRule> rules = _settings.packaging;
    final bool dishesKnown = items.every(
      (Map<String, Object?> i) =>
          i['kitchen_status'] == 'void' || i.containsKey('product_id'),
    );
    if (rules.isEmpty || (!created && !dishesKnown)) return stored;
    return OfflinePackaging.lines(
      rules,
      OfflinePackaging.orderType(channel, order['table_label'] as String?),
      <OfflineDish>[
        for (final Map<String, Object?> i in items)
          if (i['kitchen_status'] != 'void')
            OfflineDish(
              productId: (i['product_id'] as num?)?.toInt(),
              categoryId: (i['category_id'] as num?)?.toInt(),
              quantity: PosQuantity.parse(i['quantity']),
              measured: PosUnit.fromWire(i['unit'] as String?).isMeasured,
              // A combo's drink counts as its own dish (owner decision 03.11.2026)
              parts: OfflinePackaging.comboParts(i['combo_parts']),
            ),
      ],
      removed: <int, String>{
        for (final PosPackagingLine l in stored)
          if (l.removed) l.ruleId: l.removedReason ?? '',
      },
    );
  }

  // --- schyot ------------------------------------------------------------------------------------------------------

  Map<String, Object?> get _bill => _billing ??= _emptyBilling(order);

  static Map<String, Object?> _emptyBilling(Map<String, Object?> order) =>
      <String, Object?>{
        'order': <String, Object?>{
          'uuid': order['uuid'],
          'status': order['status'],
          'payment_status': 'pending',
          'version': order['version'],
          'total_price': order['total_price'] ?? '0.00',
          'billed_amount': '0.00',
          'paid_amount': '0.00',
          'unbilled_amount': order['total_price'] ?? '0.00',
          'fiscal_pending': false,
          'bills_out_of_date': false,
          'closed_at': null,
          'booking_uuid': order['booking_uuid'],
          'deposit_available': order['deposit_available'] ?? '0.00',
        },
        'bills': <Object?>[],
        'refunds': <Object?>[],
      };

  List<Map<String, Object?>> get bills => <Map<String, Object?>>[
    for (final Object? b
        in (_bill['bills'] as List<Object?>?) ?? const <Object?>[])
      if (b is Map<String, Object?>) b,
  ];

  /// Schyotdan pul olingan (server hisobi bilan, BillableOrder): `paid` yoki unda to'lov bor. Serverda `paying` holati
  /// yo'q: to'lanayotgan schyot chek chiqquncha `open`/`printed` bo'lib qoladi.
  static bool _taken(Map<String, Object?> b) =>
      b['status'] != 'void' &&
      (b['status'] == 'paid' ||
          _payments(b).isNotEmpty ||
          PosMoney.parse(b['paid_amount']).isPositive);

  /// To'liq to'langan (qarz qolmagan).
  static bool _covered(Map<String, Object?> b) =>
      b['status'] == 'paid' ||
      (_taken(b) && !PosMoney.parse(b['due_amount']).isPositive);

  /// Hali schyotga tushmagan (pul olingan schyotlardan tashqari) summa.
  PosMoney get leftToBill =>
      PosMoney.parse(order['total_price']) -
      PosMoney.sum(<PosMoney>[
        for (final Map<String, Object?> b in bills)
          if (_taken(b)) PosMoney.parse(b['total']),
      ]);

  Map<String, Object?>? bill(String uuid) {
    for (final Map<String, Object?> b in bills) {
      if (b['uuid'] == uuid) return b;
    }
    return null;
  }

  /// Bitta schyot: hali pul olinmagan schyotlar bekor bo'ladi, qolgan hamma narsa (pul olingan schyotlardagidan
  /// tashqari — qator miqdori, summasi va xizmatlar bo'yicha) yangi schyotga.
  void createBill(SyncOperation op) {
    _voidUnclaimed(op);
    final List<Map<String, Object?>> existing = bills;
    for (final Map<String, Object?> b in existing) {
      if (b['status'] != 'void' && !_taken(b)) b['status'] = 'void';
    }
    final List<Map<String, Object?>> taken = existing.where(_taken).toList();
    PosMoney takenOf(String key) => PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> b in taken) PosMoney.parse(b[key]),
    ]);
    String left(PosMoney whole, String key) {
      final PosMoney rest = whole - takenOf(key);
      return (rest.isPositive ? rest : PosMoney.zero).toApiString();
    }

    final Map<String, List<Map<String, Object?>>> shares =
        <String, List<Map<String, Object?>>>{};
    for (final Map<String, Object?> b in taken) {
      for (final Map<String, Object?> i in _maps(b['items'])) {
        (shares['${i['order_item_id']}'] ??= <Map<String, Object?>>[]).add(i);
      }
    }
    final PosMoney total =
        PosMoney.parse(order['total_price']) - takenOf('total');
    final List<Object?> lines = <Object?>[];
    var subtotal = PosMoney.zero;
    for (final Map<String, Object?> i in items) {
      if (i['kitchen_status'] == 'void') continue;
      final List<Map<String, Object?>> paid =
          shares['${i['id']}'] ?? const <Map<String, Object?>>[];
      final PosQuantity qty = paid.fold(
        PosQuantity.parse(i['quantity']),
        (PosQuantity q, Map<String, Object?> x) =>
            q - PosQuantity.parse(x['quantity']),
      );
      final PosMoney amount =
          PosMoney.parse(i['total_price']) -
          PosMoney.sum(<PosMoney>[
            for (final Map<String, Object?> x in paid)
              PosMoney.parse(x['amount']),
          ]);
      if (!amount.isPositive && !qty.isPositive) continue;
      subtotal = subtotal + amount;
      lines.add(<String, Object?>{
        'order_item_id': i['id'],
        'product_name': i['product_name'],
        'variant_name': i['variant_name'],
        'unit': i['unit'],
        'quantity': qty.toApiString(),
        'amount': amount.toApiString(),
        'discount_amount': '0.00',
      });
    }
    final int? guests = (order['guests_count'] as num?)?.toInt();
    final Map<String, Object?> charges =
        (order['charges'] as Map?)?.cast<String, Object?>() ??
        const <String, Object?>{};
    final Map<String, Object?> bill = <String, Object?>{
      'uuid': op.payload['bill'],
      'order_uuid': order['uuid'],
      'number': existing.length + 1,
      'status': 'open',
      'split_mode': 'single',
      'subtotal': subtotal.toApiString(),
      'discount': left(PosMoney.parse(order['discount']), 'discount'),
      'room_fee_amount': left(
        PosMoney.parse(order['room_fee_amount']),
        'room_fee_amount',
      ),
      'min_spend_topup_amount': left(
        PosMoney.parse(order['min_spend_topup_amount']),
        'min_spend_topup_amount',
      ),
      'service_charge_amount': left(
        PosMoney.parse(order['service_charge_amount']),
        'service_charge_amount',
      ),
      'place_fee_amount': left(
        PosMoney.parse(order['place_fee_amount']),
        'place_fee_amount',
      ),
      // P6-34: the packaging left to bill and its lines (a single offline bill carries all of it)
      'packaging_amount': left(
        PosMoney.parse(order['packaging_amount']),
        'packaging_amount',
      ),
      'packaging_lines': <Object?>[
        for (final Map<String, Object?> l in _maps(charges['packaging_lines']))
          if (l['removed'] != true)
            <String, Object?>{
              'rule_id': l['rule_id'],
              'name': l['name'],
              'quantity': l['quantity'],
              'unit': l['unit'],
              'amount': l['amount'],
            },
      ],
      'total': total.toApiString(),
      'paid_amount': '0.00',
      'due_amount': total.toApiString(),
      'guests_share': guests,
      'per_guest_amount': guests != null && guests > 0
          ? PosMoney(((total.tiyin + guests * 100 - 1) ~/ (guests * 100)) * 100)
                .toApiString()
          : null,
      'printed_count': 0,
      'printed_at': null,
      'paid_at': null,
      'fiscal': <String, Object?>{'status': null},
      // P6-22: the notice under the service charge (or cover) line, as the server's bill
      'service_charge_notice':
          PosMoney.parse(order['service_charge_amount']).isPositive ||
              (charges['place_fee_kind'] == 'cover' &&
                  PosMoney.parse(order['place_fee_amount']).isPositive)
          ? charges['service_charge_notice']
          : null,
      'tips_amount': '0.00',
      'items': lines,
      'payments': <Object?>[],
      'created_at': op.occurredAt.toUtc().toIso8601String(),
      'offline': true,
    };
    (_bill['bills']! as List<Object?>).add(bill);
    _syncBillingOrder();
  }

  /// Schyot oflayn chop etildi (pre-check): server bilmaydi, faqat ko'rinish.
  void markPrinted(String billUuid, DateTime at) {
    final Map<String, Object?>? b = bill(billUuid);
    if (b == null) return;
    b['printed_count'] = ((b['printed_count'] as num?)?.toInt() ?? 0) + 1;
    b['printed_at'] ??= at.toUtc().toIso8601String();
    if (b['status'] == 'open') b['status'] = 'printed';
    order['bill_locked'] = true;
  }

  void pay(SyncOperation op) {
    final String? ref = op.payload['bill'] as String?;
    final Map<String, Object?>? b = ref == null ? null : bill(ref);
    if (b == null) return;
    final List<Object?> payments =
        (b['payments'] as List<Object?>?) ?? <Object?>[];
    var i = 0;
    for (final Map<String, Object?> t in _maps(op.payload['tenders'])) {
      i++;
      final PosMoney amount = PosMoney.parse(t['amount']);
      final PosMoney? tendered = t['tendered_amount'] == null
          ? null
          : PosMoney.parse(t['tendered_amount']);
      // P6-22: a tip on top of the tender (never part of the bill); the change is what is left after it
      final PosMoney tip = PosMoney.parse(t['tip_amount']);
      final PosMoney change = tendered == null
          ? PosMoney.zero
          : tendered - amount - tip;
      payments.add(<String, Object?>{
        'uuid': '${op.opId}-$i',
        'tender': t['tender'],
        'amount': amount.toApiString(),
        'tip_amount': tip.toApiString(),
        'tendered_amount': tendered?.toApiString(),
        'change_amount': tendered == null
            ? null
            : (change.isNegative ? PosMoney.zero : change).toApiString(),
        'card_type': t['card_type'],
        'transaction_id': t['transaction_id'],
        'card_last4': t['card_last4'],
        'reference': null,
        'status': 'paid',
        'paid_at': op.occurredAt.toUtc().toIso8601String(),
      });
    }
    b['payments'] = payments;
    final PosMoney paid = PosMoney.sum(<PosMoney>[
      // Given back on the open bill while online (a reversal): owed again, as the server counts it
      for (final Map<String, Object?> p in _maps(payments))
        if (p['status'] != 'refunded') PosMoney.parse(p['amount']),
    ]);
    b['tips_amount'] = PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> p in _maps(payments))
        PosMoney.parse(p['tip_amount']),
    ]).toApiString();
    final PosMoney due = PosMoney.parse(b['total']) - paid;
    b['paid_amount'] = paid.toApiString();
    b['due_amount'] = (due.isPositive ? due : PosMoney.zero).toApiString();
    if (!due.isPositive) {
      // The money is taken; the sale receipt comes once the till is back online (the status stays open/printed, as
      // the server keeps it until the receipt is issued)
      b['fiscal'] = <String, Object?>{
        'status': 'offline',
        'receipt_uuid': null,
        'error': null,
      };
    }
    closeIfSettled(op.occurredAt);
    _syncBillingOrder();
  }

  /// Har bir schyot to'liq to'langan va schyotga tushmagan narsa qolmagan bo'lsa — buyurtma lokal yopiladi (stol
  /// bo'shaydi); sotuv cheki sinxronlashdan keyin chiqadi.
  void closeIfSettled(DateTime at) {
    final List<Map<String, Object?>> live = bills
        .where((Map<String, Object?> b) => b['status'] != 'void')
        .toList();
    if (live.isEmpty || live.any((Map<String, Object?> b) => !_covered(b))) {
      return;
    }
    final PosMoney billed = PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> b in live) PosMoney.parse(b['total']),
    ]);
    if (billed < PosMoney.parse(order['total_price'])) return;
    order['status'] = 'delivered';
    final Map<String, Object?> bo = _bill['order']! as Map<String, Object?>;
    bo['closed_at'] = at.toUtc().toIso8601String();
    bo['fiscal_pending'] = true;
  }

  void _syncBillingOrder() {
    final Map<String, Object?>? billing = _billing;
    if (billing == null) return;
    final Map<String, Object?> bo =
        (billing['order'] as Map?)?.cast<String, Object?>() ??
        <String, Object?>{};
    final List<Map<String, Object?>> live = bills
        .where((Map<String, Object?> b) => b['status'] != 'void')
        .toList();
    final PosMoney total = PosMoney.parse(order['total_price']);
    final PosMoney billed = PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> b in live) PosMoney.parse(b['total']),
    ]);
    final PosMoney paid = PosMoney.sum(<PosMoney>[
      for (final Map<String, Object?> b in live)
        PosMoney.parse(b['paid_amount']),
    ]);
    final PosMoney unbilled = total - billed;
    bo
      ..['uuid'] = order['uuid']
      ..['status'] = order['status']
      ..['version'] = order['version']
      ..['total_price'] = total.toApiString()
      ..['billed_amount'] = billed.toApiString()
      ..['paid_amount'] = paid.toApiString()
      ..['unbilled_amount'] = (unbilled.isPositive ? unbilled : PosMoney.zero)
          .toApiString()
      ..['bills_out_of_date'] =
          live.any((Map<String, Object?> b) => !_taken(b)) &&
          unbilled.isPositive;
    if (order['bill_locked'] == true) {
      bo['bill_locked_at'] ??= order['updated_at'];
    }
    billing['order'] = bo;
  }

  Map<String, Object?> billingJson() {
    _bill;
    _syncBillingOrder();
    return _bill;
  }

  static List<Map<String, Object?>> _payments(Map<String, Object?> b) =>
      _maps(b['payments']);

  // --- ro'yxatlar --------------------------------------------------------------------------------------------------

  /// Kunlik raqam: serverniki yoki internetsiz kassa blokidan olingani.
  int? get _number => switch (order) {
    {'queue': {'number': final num n}} => n.toInt(),
    {'offline': {'queue_number': final num n}} => n.toInt(),
    _ => null,
  };

  Map<String, Object?> floorEntry() => <String, Object?>{
    'uuid': order['uuid'],
    'short_code': order['short_code'],
    'queue_number': _number,
    'status': order['status'],
    'channel': order['channel'],
    'version': order['version'],
    'opened_at': order['opened_at'],
    'open_minutes': 0,
    'overdue': false,
    'bill_printed': order['bill_locked'] == true,
    'guests_count': order['guests_count'],
    'waiter': order['waiter'],
    'total_price': order['total_price'],
    'items_count': items
        .where((Map<String, Object?> i) => i['kitchen_status'] != 'void')
        .length,
    'unsent_count': items
        .where((Map<String, Object?> i) => i['kitchen_status'] == 'pending')
        .length,
    'ready_count': items
        .where((Map<String, Object?> i) => i['kitchen_status'] == 'ready')
        .length,
    'bill_requested': false,
    'bill_requested_at': null,
  };

  Map<String, Object?> queueRow() => <String, Object?>{
    'uuid': order['uuid'],
    'short_code': order['short_code'],
    if (_number case final int n) 'queue': <String, Object?>{'number': n},
    'status': order['status'],
    'channel': order['channel'],
    'type': order['type'],
    'branch_id': order['branch_id'],
    'version': order['version'],
    'hall': order['hall'],
    'table': order['table'],
    'hall_ref': order['hall_ref'],
    'table_ref': order['table_ref'],
    'guests_count': order['guests_count'],
    'waiter': order['waiter'],
    'items_count': items
        .where((Map<String, Object?> i) => i['kitchen_status'] != 'void')
        .length,
    'subtotal': order['subtotal'],
    'total_price': order['total_price'],
    'payment_status': 'pending',
    'bill_locked': order['bill_locked'] == true,
    'bill_requested': false,
    'fiscal_pending': false,
    'booking_id': null,
    'business_date': _settings.businessDate,
    'opened_at': order['opened_at'],
    'closed_at': null,
    'updated_at': order['updated_at'],
    'online': null,
  };

  /// Review L: a closed order's row, from the kept order and the order part of its bills.
  static Map<String, Object?> closedRow(
    Map<String, Object?> order,
    Map<String, Object?> bill,
  ) => <String, Object?>{
    for (final String k in const <String>[
      'uuid',
      'short_code',
      'channel',
      'type',
      'branch_id',
      'hall',
      'table',
      'hall_ref',
      'table_ref',
      'waiter',
      'queue',
      'opened_at',
    ])
      k: order[k],
    'status': bill['status'],
    'version': bill['version'],
    'total_price': bill['total_price'],
    'payment_status': bill['payment_status'],
    'closed_at': bill['closed_at'],
    if (order['offline'] case {'local_number': final String n})
      'local_number': n,
    if (order['offline'] case {'queue_number': final int n})
      'queue': <String, Object?>{'number': n},
  };

  static List<Map<String, Object?>> _maps(Object? v) => <Map<String, Object?>>[
    for (final Object? e in (v as List<Object?>?) ?? const <Object?>[])
      if (e is Map) e.cast<String, Object?>(),
  ];
}
