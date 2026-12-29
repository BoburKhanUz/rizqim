import 'package:pos_core/pos_core.dart';

import '../catalog/brand_models.dart';
import '../catalog/catalog_models.dart';
import '../catalog/combo_models.dart';
import '../json.dart';
import '../menu_day/menu_day_models.dart';
import '../queue/online_order_models.dart';
import 'course_models.dart';

/// POS qatorining oshxona holati: `pending` (faqat buyurtmada) → `sent` → `ready` → `served`; `void` — o'chirilgan.
enum PosKitchenStatus {
  pending('pending', 'Yuborilmagan'),
  sent('sent', 'Oshxonada'),
  ready('ready', 'Tayyor'),
  served('served', 'Berildi'),
  voided('void', "O'chirildi"),
  unknown('', "Noma'lum");

  const PosKitchenStatus(this.wire, this.label);

  final String wire;
  final String label;

  static PosKitchenStatus fromWire(String? value) {
    for (final PosKitchenStatus s in values) {
      if (s.wire == value && s != unknown) return s;
    }
    return unknown;
  }
}

/// Qator qachon oshxonaga ketadi: `now` — keyingi yuborishda, `hold` — faqat id bilan yuborilganda.
enum PosFireMode {
  now('now', 'Hozir'),
  hold('hold', 'Ushlab turish');

  const PosFireMode(this.wire, this.label);

  final String wire;
  final String label;

  static PosFireMode? fromWire(String? value) {
    for (final PosFireMode m in values) {
      if (m.wire == value) return m;
    }
    return null;
  }
}

/// Olib tashlanadigan xizmat qatorlari (`/charges/{charge}/waive|restore`).
enum PosChargeKind {
  serviceCharge('service_charge', 'Xizmat haqi'),
  placeFee('place_fee', 'Joy narxi'),
  roomFee('room_fee', 'Xona puli'),
  minSpendTopup('min_spend_topup', "Minimal summaga qo'shimcha");

  const PosChargeKind(this.wire, this.label);

  final String wire;
  final String label;

  static PosChargeKind? fromWire(String? value) {
    for (final PosChargeKind k in values) {
      if (k.wire == value) return k;
    }
    return null;
  }
}

/// Buyurtma chegirmasi turi (`discount_kind`): foiz (qatorlar o'zgarsa qayta hisoblanadi) yoki summa.
enum PosDiscountKind {
  percent('percent', 'Foiz'),
  amount('amount', "So'm");

  const PosDiscountKind(this.wire, this.label);

  final String wire;
  final String label;

  static PosDiscountKind? fromWire(String? value) {
    for (final PosDiscountKind k in values) {
      if (k.wire == value) return k;
    }
    return null;
  }
}

/// `{id, name, kind}` — buyurtmadagi joy.
class PosTableRef {
  const PosTableRef({
    required this.id,
    required this.name,
    this.kind = FloorTableKind.table,
  });

  factory PosTableRef.fromJson(PosJson j) => PosTableRef(
    id: j.integer('id'),
    name: j.strOrNull('name') ?? '',
    kind: FloorTableKind.fromWire(j.strOrNull('kind')),
  );

  static PosTableRef? maybe(PosJson j, String key) {
    final PosJson? o = j.objOrNull(key);
    return o == null ? null : PosTableRef.fromJson(o);
  }

  final int id;
  final String name;
  final FloorTableKind kind;
}

/// Bitta POS buyurtma — har o'zgartiruvchi endpoint shu to'liq ko'rinishni qaytaradi. Narx, xizmat haqi va xona
/// pulini **faqat server** hisoblaydi: ilova shu summalarni ko'rsatadi.
class PosOrder {
  const PosOrder({
    required this.uuid,
    required this.status,
    required this.channel,
    required this.type,
    required this.version,
    required this.items,
    required this.charges,
    this.shortCode,
    this.storeId,
    this.branchId,
    this.hall,
    this.table,
    this.hallRef,
    this.tableRef,
    this.guestsCount,
    this.waiter,
    this.openedBy,
    this.deviceId,
    this.bookingId,
    this.bookingUuid,
    this.depositAvailable = PosMoney.zero,
    this.billLocked = false,
    this.billRequestedAt,
    this.notes,
    this.openedAt,
    this.updatedAt,
    this.subtotal = PosMoney.zero,
    this.discount = PosMoney.zero,
    this.discountKind,
    this.discountValue,
    this.discountReason,
    this.discountBy,
    this.promoNote,
    this.serviceChargeAmount = PosMoney.zero,
    this.placeFeeAmount = PosMoney.zero,
    this.roomFeeAmount = PosMoney.zero,
    this.minSpendTopupAmount = PosMoney.zero,
    this.totalPrice = PosMoney.zero,
    this.rounds = 0,
    this.tableLabel,
    this.courses = const <PosCourse>[],
    this.weightPending = 0,
    this.raw = const <String, Object?>{},
  });

  factory PosOrder.fromJson(PosJson j) => PosOrder(
    uuid: j.str('uuid'),
    shortCode: j.strOrNull('short_code'),
    status: j.str('status'),
    channel: j.str('channel'),
    type: j.strOrNull('type') ?? '',
    storeId: j.intOrNull('store_id'),
    branchId: j.intOrNull('branch_id'),
    version: j.integer('version'),
    hall: PosRef.maybe(j, 'hall'),
    table: PosTableRef.maybe(j, 'table'),
    hallRef: j.strOrNull('hall_ref'),
    tableRef: j.strOrNull('table_ref'),
    guestsCount: j.intOrNull('guests_count'),
    waiter: PosRef.maybe(j, 'waiter'),
    openedBy: j.intOrNull('opened_by'),
    deviceId: j.intOrNull('device_id'),
    bookingId: j.intOrNull('booking_id'),
    bookingUuid: j.strOrNull('booking_uuid'),
    depositAvailable: j.money('deposit_available'),
    billLocked: j.boolean('bill_locked'),
    billRequestedAt: j.dateOrNull('bill_requested_at'),
    notes: j.strOrNull('notes'),
    openedAt: j.dateOrNull('opened_at'),
    updatedAt: j.dateOrNull('updated_at'),
    subtotal: j.money('subtotal'),
    discount: j.money('discount'),
    discountKind: PosDiscountKind.fromWire(j.strOrNull('discount_kind')),
    discountValue: j.strOrNull('discount_value'),
    discountReason: j.strOrNull('discount_reason'),
    discountBy: j.intOrNull('discount_by'),
    promoNote: j.strOrNull('promo_note'),
    serviceChargeAmount: j.money('service_charge_amount'),
    placeFeeAmount: j.money('place_fee_amount'),
    roomFeeAmount: j.money('room_fee_amount'),
    minSpendTopupAmount: j.money('min_spend_topup_amount'),
    totalPrice: j.money('total_price'),
    charges: j.has('charges')
        ? PosOrderCharges.fromJson(j.obj('charges'))
        : const PosOrderCharges(),
    rounds: j.intOrNull('rounds') ?? 0,
    tableLabel: j.strOrNull('table_label'),
    courses: j.objects('courses', PosCourse.fromJson),
    weightPending: j.intOrNull('weight_pending') ?? 0,
    items: j.objects('items', PosOrderItem.fromJson),
    raw: j.map,
  );

  final String uuid;
  final String? shortCode;

  /// `accepted`, `preparing`, `ready`, `delivered` (yopildi), `canceled`.
  final String status;

  /// `pos_hall`, `pos_takeaway` (navbatda onlayn kanallar ham).
  final String channel;

  /// `dine_in`, `pickup`.
  final String type;
  final int? storeId;
  final int? branchId;

  /// Har o'zgarishda oshadi: o'zgartiruvchi so'rovga shu qiymat yuboriladi (eskisi — 409 [PosVersionConflict]).
  final int version;

  /// Zal (`{id, name}`).
  final PosRef? hall;
  final PosTableRef? table;
  final String? hallRef;
  final String? tableRef;
  final int? guestsCount;
  final PosRef? waiter;
  final int? openedBy;
  final int? deviceId;
  final int? bookingId;

  /// Buyurtma ochilgan bron (P3-26).
  final String? bookingUuid;

  /// Bron avanslaridan qolgan summa (schyotni `prepayment` bilan to'lash uchun).
  final PosMoney depositAvailable;

  /// Schyot chiqarilgan: o'chirish va chegirma menejer tasdig'i bilan.
  final bool billLocked;

  /// Ofitsiant schyot so'ragan payt ("Schyot so'raldi", P3-26).
  final DateTime? billRequestedAt;
  final String? notes;
  final DateTime? openedAt;
  final DateTime? updatedAt;
  final PosMoney subtotal;

  /// Chegirma summasi (butun so'm; foizli chegirmada server har qayta hisoblashda yangilaydi).
  final PosMoney discount;

  /// Chegirma turi (P3-37); chegirma yo'q — `null`.
  final PosDiscountKind? discountKind;

  /// Kassir kiritgan qiymat: foiz (`"10.00"`) yoki summa (`"50000.00"`).
  final String? discountValue;

  /// Chegirma sababi.
  final String? discountReason;

  /// Chegirmani bergan xodim id'si.
  final int? discountBy;

  /// Promo-kod olib tashlangani haqida oddiy izoh (taomlar summasi kod
  /// minimumidan tushib ketdi); bo'lmasa null.
  final String? promoNote;
  final PosMoney serviceChargeAmount;
  final PosMoney placeFeeAmount;
  final PosMoney roomFeeAmount;
  final PosMoney minSpendTopupAmount;
  final PosMoney totalPrice;
  final PosOrderCharges charges;

  /// Nechta bosqich bor.
  final int rounds;

  /// P6-25 (kafe "stolga olib kelish"): kassada to'langan buyurtmaning stol tablichkasi raqami.
  final String? tableLabel;

  /// P6-21: buyurtma kurslari (kurssiz buyurtmada bo'sh).
  final List<PosCourse> courses;

  /// P6-25: og'irligi hali kiritilmagan qatorlar soni (0 bo'lmasa schyot chiqmaydi).
  final int weightPending;
  final List<PosOrderItem> items;
  final Map<String, Object?> raw;

  PosChannel? get posChannel => PosChannel.fromWire(channel);

  /// P6-21: [courseNo] kursi (yo'q bo'lsa `null`).
  PosCourse? course(int courseNo) {
    for (final PosCourse c in courses) {
      if (c.courseNo == courseNo) return c;
    }
    return null;
  }

  bool get isOpen => status != 'delivered' && status != 'canceled';

  /// Review L: an order of the Mini App or the customer app (a pickup paid at the till), not the till's own.
  bool get isOnline => posChannel == null;

  /// Buyurtmada chegirma bor.
  bool get hasDiscount => discountKind != null || !discount.isZero;

  /// Foizli chegirmaning foizi (`"10.00"`); summa bo'lsa yoki yo'q bo'lsa `null`.
  String? get discountPercent =>
      discountKind == PosDiscountKind.percent ? discountValue : null;

  /// O'chirilmagan qatorlar.
  Iterable<PosOrderItem> get activeItems =>
      items.where((PosOrderItem i) => !i.isVoid);

  /// Oshxonaga hali yuborilmagan qatorlar (`hold` ham).
  Iterable<PosOrderItem> get unsentItems => items.where(
    (PosOrderItem i) => i.kitchenStatus == PosKitchenStatus.pending,
  );

  /// Bosqich bo'yicha (1, 2, ...).
  Map<int, List<PosOrderItem>> get itemsByRound {
    final Map<int, List<PosOrderItem>> out = <int, List<PosOrderItem>>{};
    for (final PosOrderItem i in items) {
      (out[i.roundNo ?? 0] ??= <PosOrderItem>[]).add(i);
    }
    return out;
  }

  PosOrderItem? item(int id) {
    for (final PosOrderItem i in items) {
      if (i.id == id) return i;
    }
    return null;
  }
}

/// Xizmat qatorlari va ularning hisobi (`charges`).
class PosOrderCharges {
  const PosOrderCharges({
    this.itemsSubtotal = PosMoney.zero,
    this.discount = PosMoney.zero,
    this.serviceChargePercent = '0',
    this.serviceChargeAmount = PosMoney.zero,
    this.placeFeeAmount = PosMoney.zero,
    this.roomFeeAmount = PosMoney.zero,
    this.roomTariffId,
    this.businessDate,
    this.dayType,
    this.minSpend = PosMoney.zero,
    this.minSpendTopupAmount = PosMoney.zero,
    this.waived = const <PosChargeKind>{},
    this.total = PosMoney.zero,
    this.waivers = const <PosChargeWaiver>[],
  });

  factory PosOrderCharges.fromJson(PosJson j) => PosOrderCharges(
    itemsSubtotal: j.money('items_subtotal'),
    discount: j.money('discount'),
    serviceChargePercent: j.strOrNull('service_charge_percent') ?? '0',
    serviceChargeAmount: j.money('service_charge_amount'),
    placeFeeAmount: j.money('place_fee_amount'),
    roomFeeAmount: j.money('room_fee_amount'),
    roomTariffId: j.intOrNull('room_tariff_id'),
    businessDate: j.strOrNull('business_date'),
    dayType: j.strOrNull('day_type'),
    minSpend: j.money('min_spend'),
    minSpendTopupAmount: j.money('min_spend_topup_amount'),
    waived: <PosChargeKind>{
      for (final String w in j.strings('waived')) ?PosChargeKind.fromWire(w),
    },
    total: j.money('total'),
    waivers: j.objects('waivers', PosChargeWaiver.fromJson),
  );

  final PosMoney itemsSubtotal;
  final PosMoney discount;

  /// Masalan `"10.00"`.
  final String serviceChargePercent;
  final PosMoney serviceChargeAmount;
  final PosMoney placeFeeAmount;
  final PosMoney roomFeeAmount;
  final int? roomTariffId;
  final String? businessDate;

  /// `weekday`, `weekend`, `holiday`.
  final String? dayType;
  final PosMoney minSpend;
  final PosMoney minSpendTopupAmount;
  final Set<PosChargeKind> waived;
  final PosMoney total;
  final List<PosChargeWaiver> waivers;
}

class PosChargeWaiver {
  const PosChargeWaiver({
    required this.charge,
    required this.reason,
    this.waivedBy,
    this.approvedBy,
    this.waivedAt,
  });

  factory PosChargeWaiver.fromJson(PosJson j) => PosChargeWaiver(
    charge: j.str('charge'),
    reason: j.strOrNull('reason') ?? '',
    waivedBy: j.intOrNull('waived_by'),
    approvedBy: j.intOrNull('approved_by'),
    waivedAt: j.dateOrNull('waived_at'),
  );

  final String charge;
  final String reason;
  final int? waivedBy;
  final int? approvedBy;
  final DateTime? waivedAt;
}

class PosOrderItem {
  const PosOrderItem({
    required this.id,
    required this.productName,
    required this.quantity,
    required this.kitchenStatus,
    this.roundNo,
    this.productVariantId,
    this.variantName,
    this.unit = PosUnit.piece,
    this.quantityLabel,
    this.unitPrice = PosMoney.zero,
    this.modifiers = const <PosOrderItemModifier>[],
    this.modifiersTotal = PosMoney.zero,
    this.totalPrice = PosMoney.zero,
    this.note,
    this.seatNo,
    this.fireMode,
    this.dueAt,
    this.stationId,
    this.sentAt,
    this.readyAt,
    this.addedBy,
    this.addedAt,
    this.voidedAt,
    this.voidedBy,
    this.voidReason,
    this.unavailableReason,
    this.setParts,
    this.courseNo,
    this.weightStatus,
    this.weightBasis,
    this.weighedBy,
    this.weighedAt,
    this.comboParts,
    this.brand,
    this.movedFrom,
  });

  factory PosOrderItem.fromJson(PosJson j) => PosOrderItem(
    id: j.integer('id'),
    roundNo: j.intOrNull('round_no'),
    productVariantId: j.intOrNull('product_variant_id'),
    productName: j.str('product_name'),
    variantName: j.strOrNull('variant_name'),
    quantity: j.quantity('quantity'),
    unit: PosUnit.fromWire(j.strOrNull('unit')),
    quantityLabel: j.strOrNull('quantity_label'),
    unitPrice: j.money('unit_price'),
    modifiers: j.objects('modifiers', PosOrderItemModifier.fromJson),
    modifiersTotal: j.money('modifiers_total'),
    totalPrice: j.money('total_price'),
    note: j.strOrNull('note'),
    seatNo: j.intOrNull('seat_no'),
    fireMode: PosFireMode.fromWire(j.strOrNull('fire_mode')),
    dueAt: j.dateOrNull('due_at'),
    kitchenStatus: PosKitchenStatus.fromWire(j.strOrNull('kitchen_status')),
    stationId: j.intOrNull('station_id'),
    sentAt: j.dateOrNull('sent_at'),
    readyAt: j.dateOrNull('ready_at'),
    addedBy: PosRef.maybe(j, 'added_by'),
    addedAt: j.dateOrNull('added_at'),
    voidedAt: j.dateOrNull('voided_at'),
    voidedBy: PosRef.maybe(j, 'voided_by'),
    voidReason: j.strOrNull('void_reason'),
    unavailableReason: j.strOrNull('unavailable_reason'),
    setParts: PosSetPart.listOf(j['set_parts']),
    courseNo: j.intOrNull('course_no'),
    weightStatus: PosWeightStatus.fromWire(j.strOrNull('weight_status')),
    weightBasis: PosWeightBasis.fromWire(j.strOrNull('weight_basis')),
    weighedBy: PosRef.maybe(j, 'weighed_by'),
    weighedAt: j.dateOrNull('weighed_at'),
    comboParts: PosComboPart.listOf(j['combo_parts']),
    brand: PosBrand.maybe(j['brand']),
    movedFrom: j.strOrNull('moved_from'),
  );

  final int id;
  final int? roundNo;
  final int? productVariantId;
  final String productName;
  final String? variantName;
  final PosQuantity quantity;
  final PosUnit unit;

  /// Serverdagi yorliq ("1.5 kg (guruch)", "2").
  final String? quantityLabel;
  final PosMoney unitPrice;
  final List<PosOrderItemModifier> modifiers;
  final PosMoney modifiersTotal;
  final PosMoney totalPrice;
  final String? note;
  final int? seatNo;
  final PosFireMode? fireMode;
  final DateTime? dueAt;
  final PosKitchenStatus kitchenStatus;
  final int? stationId;
  final DateTime? sentAt;
  final DateTime? readyAt;
  final PosRef? addedBy;
  final DateTime? addedAt;
  final DateTime? voidedAt;
  final PosRef? voidedBy;
  final String? voidReason;

  /// Wave X: a pre-order line whose dish was unavailable when the guests arrived (`unavailable_reason`: the server's
  /// own Uzbek text: stop-list, the batch ran out). Nothing was taken for it; sending it checks again and answers 422
  /// `item_unavailable` (`data.item_id`) while it still is.
  final String? unavailableReason;

  bool get isUnavailable =>
      unavailableReason != null && unavailableReason!.isNotEmpty && !isVoid;

  /// Wave X: a flagged pre-order line that never went to the kitchen is not part of the money: the server counts it
  /// 0 in the order's totals and voids it when the bill is created, so it never stands in the way of a payment.
  bool get notCounted => isUnavailable && !wasSent;

  /// P6-15: kompleks qatorining tarkibi (sotuv paytidagi nusxa; kompleks emas — `null`).
  final List<PosSetPart>? setParts;

  /// P6-21: qator kursi (kurssiz — `null`).
  final int? courseNo;

  /// P6-25: "og'irlikni keyin kiritish" qatori (oddiy qatorda `null`).
  final PosWeightStatus? weightStatus;
  final PosWeightBasis? weightBasis;

  /// Og'irlikni kiritgan xodim va payt.
  final PosRef? weighedBy;
  final DateTime? weighedAt;

  /// P6-31: kombo qatorining tarkibi (sotuv paytidagi nusxa, narxsiz yorliqlari bilan; kombo emas — `null`). Qator
  /// oshxona holati — tarkibiniki (hammasi tayyor bo'lsa tayyor).
  final List<PosComboPart>? comboParts;

  /// P6-55 (`multi_brand`): qator sotilgan brend (sotuv paytidagi nusxa; asosiy brendda `null`): chipta va yorliqda kod va rang.
  final PosBrand? brand;

  /// Review L (LH 7): taom qaysi joydan ko'chirilgan ("Stol 5"); shu yerda buyurtma qilingan bo'lsa — `null`.
  final String? movedFrom;

  /// Bir qismini ajratib ko'chirish mumkin: donali taomdan birdan ko'p bo'lsa; vazndan sotilgani tortilgan va
  /// qo'shimchasiz bo'lsa (qo'shimcha butun vaznga bitta: server ham shunday).
  bool get divisible => unit.isMeasured
      ? !awaitingWeight && modifiers.isEmpty
      : quantity > PosQuantity.one;

  bool get isCombo => comboParts != null && comboParts!.isNotEmpty;

  /// Og'irligi hali kiritilmagan (miqdor taxminiy).
  bool get awaitingWeight =>
      weightStatus == PosWeightStatus.awaiting && !isVoid;

  bool get isVoid => kitchenStatus == PosKitchenStatus.voided;

  /// Yuborilgan (o'chirish uchun sabab va tasdiq kerak bo'ladi).
  bool get wasSent =>
      sentAt != null ||
      kitchenStatus == PosKitchenStatus.sent ||
      kitchenStatus == PosKitchenStatus.ready ||
      kitchenStatus == PosKitchenStatus.served;

  String get displayName => variantName == null || variantName!.isEmpty
      ? productName
      : '$productName ($variantName)';
}

class PosOrderItemModifier {
  const PosOrderItemModifier({
    required this.name,
    this.id,
    this.groupName,
    this.quantity = 1,
    this.priceDelta = PosMoney.zero,
  });

  factory PosOrderItemModifier.fromJson(PosJson j) => PosOrderItemModifier(
    id: j.intOrNull('id'),
    name: j.str('name'),
    groupName: j.strOrNull('group_name'),
    quantity: j.intOrNull('quantity') ?? 1,
    priceDelta: j.money('price_delta'),
  );

  final int? id;
  final String name;
  final String? groupName;
  final int quantity;
  final PosMoney priceDelta;
}

/// Review L, finding 8: today's closed orders as the till shows them ([PosOrderRepository.closedToday]).
class PosClosedOrders {
  const PosClosedOrders({
    this.orders = const <PosOpenOrder>[],
    this.held = false,
    this.takenAt,
  });

  /// The server gives no more in one answer; the rest is found by its number.
  static const int limit = 300;

  /// Newest first (a search: the exact numbers first).
  final List<PosOpenOrder> orders;

  /// What this till holds, not the server's answer (no internet).
  final bool held;

  /// [held]: when the server's list was last read ([held] with none: only this till's own orders are known).
  final DateTime? takenAt;

  /// There may be more than these today.
  bool get cut => !held && orders.length >= limit;

  /// The orders with this number, the exact ones first; an empty [typed] is all of them.
  List<PosOpenOrder> byNumber(String typed) {
    if (PosOpenOrder.numberKey(typed).isEmpty) return orders;
    return <PosOpenOrder>[
      for (final int want in const <int>[2, 1])
        for (final PosOpenOrder o in orders)
          if (o.matchesNumber(typed) == want) o,
    ];
  }
}

/// `GET /pos/orders?scope=open`: navbatdagi buyurtma (POS va qabul qilingan onlayn buyurtmalar).
class PosOpenOrder {
  const PosOpenOrder({
    required this.uuid,
    required this.status,
    required this.channel,
    required this.version,
    this.shortCode,
    this.type = '',
    this.branchId,
    this.hall,
    this.table,
    this.hallRef,
    this.tableRef,
    this.guestsCount,
    this.waiter,
    this.itemsCount = 0,
    this.subtotal = PosMoney.zero,
    this.totalPrice = PosMoney.zero,
    this.paymentStatus,
    this.billLocked = false,
    this.billRequested = false,
    this.fiscalPending = false,
    this.bookingId,
    this.businessDate,
    this.openedAt,
    this.closedAt,
    this.updatedAt,
    this.online,
    this.tableLabel,
    this.raw = const <String, Object?>{},
  });

  factory PosOpenOrder.fromJson(PosJson j) => PosOpenOrder(
    uuid: j.str('uuid'),
    shortCode: j.strOrNull('short_code'),
    status: j.str('status'),
    channel: j.str('channel'),
    type: j.strOrNull('type') ?? '',
    branchId: j.intOrNull('branch_id'),
    version: j.intOrNull('version') ?? 0,
    hall: PosRef.maybe(j, 'hall'),
    table: PosTableRef.maybe(j, 'table'),
    hallRef: j.strOrNull('hall_ref'),
    tableRef: j.strOrNull('table_ref'),
    guestsCount: j.intOrNull('guests_count'),
    waiter: PosRef.maybe(j, 'waiter'),
    itemsCount: j.intOrNull('items_count') ?? 0,
    subtotal: j.money('subtotal'),
    totalPrice: j.money('total_price'),
    paymentStatus: j.strOrNull('payment_status'),
    billLocked: j.boolean('bill_locked'),
    billRequested: j.boolean('bill_requested'),
    fiscalPending: j.boolean('fiscal_pending'),
    bookingId: j.intOrNull('booking_id'),
    businessDate: j.strOrNull('business_date'),
    openedAt: j.dateOrNull('opened_at'),
    closedAt: j.dateOrNull('closed_at'),
    updatedAt: j.dateOrNull('updated_at'),
    online: j.objOrNull('online') == null
        ? null
        : PosOnlineOrder.fromJson(j.obj('online')),
    tableLabel: j.strOrNull('table_label'),
    raw: j.map,
  );

  final String uuid;
  final String? shortCode;
  final String status;

  /// `pos_hall`, `pos_takeaway`, `telegram`, `mobile`, ...
  final String channel;
  final String type;
  final int? branchId;
  final int version;
  final PosRef? hall;
  final PosTableRef? table;
  final String? hallRef;
  final String? tableRef;
  final int? guestsCount;
  final PosRef? waiter;
  final int itemsCount;
  final PosMoney subtotal;
  final PosMoney totalPrice;
  final String? paymentStatus;
  final bool billLocked;

  /// Ofitsiant schyot so'ragan (P3-26).
  final bool billRequested;

  /// To'langan, sotuv cheki kutilmoqda ("fiskal kutmoqda").
  final bool fiscalPending;
  final int? bookingId;

  /// Ish kuni (`YYYY-MM-DD`).
  final String? businessDate;
  final DateTime? openedAt;

  /// Yopilgan payt (`scope=closed`).
  final DateTime? closedAt;
  final DateTime? updatedAt;

  /// Onlayn buyurtma kartasi (mijoz, manzil, qatorlar, to'lov); POS buyurtmasida `null` (P3-26).
  final PosOnlineOrder? online;

  /// P6-25: stol tablichkasi raqami (kafe).
  final String? tableLabel;
  final Map<String, Object?> raw;

  bool get isPos => PosChannel.fromWire(channel) != null;

  /// P6-13: the number of the talon.
  int? get queueNumber => switch (raw['queue']) {
    {'number': final num n} => n.toInt(),
    _ => null,
  };

  /// Review L: the number an offline till printed for it (`local_number`; an older server sends no key).
  String? get localNumber => raw['local_number'] as String?;

  /// Review L, finding 8: what a guest reads from the receipt or the talon, as it is compared.
  static String numberKey(String typed) =>
      typed.replaceAll(RegExp(r'[\s#]+'), '').toUpperCase();

  /// How well [typed] names this order: 2 - exactly its talon number, code or offline number; 1 - a part of the code or
  /// of the offline number; 0 - not at all.
  int matchesNumber(String typed) {
    final String q = numberKey(typed);
    if (q.isEmpty) return 0;
    final List<String> codes = <String>[
      ?shortCode?.toUpperCase(),
      ?localNumber?.toUpperCase(),
    ];
    if ('${queueNumber ?? ''}' == q || codes.contains(q)) return 2;
    return codes.any((String c) => c.contains(q)) ? 1 : 0;
  }

  /// Review L: an online pickup whose cash is still to be taken at the till (`till_payable`). An older server sends no
  /// key: it cannot bill such an order, so nothing is offered.
  bool get tillPayable => raw['till_payable'] == true;

  /// Review L: an online pickup the till took the money of (`closed_at` of an online order says only that).
  bool get paidAtTill => !isPos && closedAt != null;

  /// Review LR, E3: what the till still has to give back of an online order cancelled after its money was taken
  /// (`till_refund_due`). An older server sends no key: a cancelled order it calls paid is due whole.
  PosMoney? get tillRefundDue {
    final Object? due = raw['till_refund_due'];
    if (due != null) return PosMoney.parse('$due');
    return paidAtTill && status == 'canceled' && paymentStatus == 'paid'
        ? totalPrice
        : null;
  }
}

/// Bosqichdagi yangi qator (`items[]`).
class PosLineInput {
  const PosLineInput({
    required this.variantUuid,
    required this.quantity,
    this.modifiers = const <PosModifierChoice>[],
    this.note,
    this.seatNo,
    this.fireMode,
    this.dueAt,
    this.courseNo,
    this.awaitingWeight,
    this.combo,
  });

  /// Variant uuid'si (katalogdagi [PosVariant.uuid]).
  final String variantUuid;
  final PosQuantity quantity;
  final List<PosModifierChoice> modifiers;
  final String? note;
  final int? seatNo;

  /// `null` — bosqichning `fire_mode` i (standart `now`).
  final PosFireMode? fireMode;

  /// Oldindan buyurtma vaqti.
  final DateTime? dueAt;

  /// P6-21: qator kursi (1–9); keyingi kurs server tomonda ushlab turiladi.
  final int? courseNo;

  /// P6-25: og'irlik keyin kiritiladi (`null` — mahsulotning `weight_mode` i hal qiladi).
  final bool? awaitingWeight;

  /// P6-31: kombo tanlovlari (qoldirilgan majburiy slot — standart tanlov); kombo emas — `null`.
  final List<PosComboPick>? combo;

  Map<String, Object?> toJson() => <String, Object?>{
    'variant_id': variantUuid,
    // Satr: miqdor aniq ("1.500"), suzuvchi nuqtasiz
    'quantity': quantity.toApiString(),
    if (modifiers.isNotEmpty)
      'modifiers': <Map<String, Object?>>[
        for (final PosModifierChoice m in modifiers) m.toJson(),
      ],
    if (note != null && note!.trim().isNotEmpty) 'note': note!.trim(),
    'seat_no': ?seatNo,
    'fire_mode': ?fireMode?.wire,
    'due_at': ?dueAt?.toUtc().toIso8601String(),
    'course_no': ?courseNo,
    'awaiting_weight': ?awaitingWeight,
    if (combo != null)
      'combo': <Map<String, Object?>>[
        for (final PosComboPick p in combo!) p.toJson(),
      ],
  };
}

/// Tanlangan qo'shimcha: modifikator uuid'si va soni.
class PosModifierChoice {
  const PosModifierChoice(this.modifierUuid, {this.quantity = 1});

  final String modifierUuid;
  final int quantity;

  Map<String, Object?> toJson() => <String, Object?>{
    'id': modifierUuid,
    'quantity': quantity,
  };
}

/// Wave L (finding 5): birlashtirishdan oldingi savol uchun: qo'shiladigan buyurtma nimani yo'qotadi va yangi jami.
class PosMergePreview {
  const PosMergePreview({
    this.totalBefore,
    this.totalAfter,
    this.lostDiscount = PosMoney.zero,
    this.lostDiscountReason,
    this.lostWaivers = const <({String label, PosMoney? amount})>[],
    this.discountBefore = PosMoney.zero,
    this.discountAfter = PosMoney.zero,
  });

  factory PosMergePreview.fromJson(PosJson j) {
    final PosJson? lost = j.objOrNull('lost');
    final PosJson? own = j.objOrNull('discount');
    return PosMergePreview(
      totalBefore: j.moneyOrNull('total_before'),
      totalAfter: j.moneyOrNull('total_after'),
      lostDiscount: lost?.money('discount') ?? PosMoney.zero,
      lostDiscountReason: lost?.strOrNull('discount_reason'),
      lostWaivers:
          lost?.objects(
            'waived',
            (PosJson w) =>
                (label: w.str('label'), amount: w.moneyOrNull('amount')),
          ) ??
          const <({String label, PosMoney? amount})>[],
      discountBefore: own?.money('before') ?? PosMoney.zero,
      discountAfter: own?.money('after') ?? PosMoney.zero,
    );
  }

  /// Eski server: faqat manbaning chegirmasi va olib tashlangan qatorlari ma'lum.
  factory PosMergePreview.ofSource(PosOrder source) => PosMergePreview(
    lostDiscount: source.charges.discount,
    lostDiscountReason: source.discountReason,
    lostWaivers: <({String label, PosMoney? amount})>[
      for (final PosChargeKind k in const <PosChargeKind>[
        PosChargeKind.serviceCharge,
        PosChargeKind.placeFee,
      ])
        if (source.charges.waived.contains(k)) (label: k.label, amount: null),
    ],
  );

  /// Ikkala buyurtma hozirgi holida; `null` — eski server.
  final PosMoney? totalBefore;

  /// Birlashtirilgan buyurtmaning jamisi; `null` — eski server.
  final PosMoney? totalAfter;
  final PosMoney lostDiscount;
  final String? lostDiscountReason;

  /// Olib tashlangan, birlashgach yana hisoblanadigan qatorlar.
  final List<({String label, PosMoney? amount})> lostWaivers;

  /// Qabul qiluvchi buyurtmaning o'z chegirmasi (foiz qo'shilgan taomlarga ham tegishli).
  final PosMoney discountBefore;
  final PosMoney discountAfter;

  bool get losesSomething => lostDiscount.isPositive || lostWaivers.isNotEmpty;
}

/// `POST /pos/orders/{uuid}/items/{id}/move` javobi (review L, LH 7): ikkala buyurtmaning hozirgi holati.
class PosItemMove {
  const PosItemMove({
    required this.source,
    required this.target,
    required this.itemId,
    this.sourceClosed = false,
    this.lostDiscount,
    this.lostWaivers = const <String>[],
  });

  factory PosItemMove.fromJson(PosJson j) => PosItemMove(
    source: PosOrder.fromJson(j.obj('source')),
    target: PosOrder.fromJson(j.obj('target')),
    itemId: j.integer('item_id'),
    sourceClosed: j.boolean('source_closed'),
    lostDiscount: j.moneyOrNull('lost_discount'),
    lostWaivers: j.has('lost_waived')
        ? j.objects('lost_waived', (PosJson w) => w.str('label'))
        : const <String>[],
  );

  /// Taom olingan buyurtma. Yagona taom bo'sh stolga o'tsa — butun buyurtma ko'chadi: [target] bilan bir xil.
  final PosOrder source;
  final PosOrder target;

  /// Taomning yangi hisobdagi qatori (butun qator ko'chsa id o'zgarmaydi).
  final int itemId;

  /// Oxirgi taom ketdi va eski hisob yopildi: bo'shagan hisob yoki ([sourcePaid]) qolgani to'langan hisob.
  final bool sourceClosed;

  /// Eski hisobda qolgan taomlarning puli olingan edi: u to'langan buyurtma bo'lib yopildi.
  bool get sourcePaid => sourceClosed && source.status == 'delivered';

  /// Yopilgan hisobdagi chegirma, foizlisi ham (yangi hisobga o'tmaydi).
  final PosMoney? lostDiscount;

  /// Eski hisobda olib tashlangan, yangi hisobda yana hisoblanadigan haqlar (eski serverda bo'sh).
  final List<String> lostWaivers;

  /// Xabarning davomi: nima yo'qoldi va eski hisob nima bo'ldi; hech narsa bo'lmasa bo'sh.
  String get aftermath => <String>[
    if (lostDiscount != null)
      ' Eski hisobdagi ${lostDiscount!.format()} chegirma u bilan yopildi.',
    if (lostWaivers.isNotEmpty)
      ' Yana hisoblanadi: ${lostWaivers.join(', ').toLowerCase()}.',
    if (sourcePaid)
      " Eski hisobda qolgani to'langan edi: u yopildi, stol bo'sh.",
  ].join();
}
