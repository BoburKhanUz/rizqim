import 'package:pos_core/pos_core.dart';

import '../catalog/combo_models.dart';
import '../fiscal/fiscal_receipt_models.dart';
import '../json.dart';

/// Schyot endpointlaridagi buyurtma hisob holati.
class PosBillingOrder {
  const PosBillingOrder({
    required this.uuid,
    required this.status,
    required this.version,
    this.paymentStatus,
    this.queueNumber,
    this.businessDate,
    this.billLockedAt,
    this.closedAt,
    this.totalPrice = PosMoney.zero,
    this.billedAmount = PosMoney.zero,
    this.paidAmount = PosMoney.zero,
    this.unbilledAmount = PosMoney.zero,
    this.fiscalPending = false,
    this.billsOutOfDate = false,
    this.bookingUuid,
    this.depositAvailable = PosMoney.zero,
    this.cancelAfterRefund = true,
  });

  factory PosBillingOrder.fromJson(PosJson j) => PosBillingOrder(
    uuid: j.str('uuid'),
    status: j.str('status'),
    paymentStatus: j.strOrNull('payment_status'),
    version: j.intOrNull('version') ?? 0,
    queueNumber: j.intOrNull('queue_number'),
    businessDate: j.strOrNull('business_date'),
    billLockedAt: j.dateOrNull('bill_locked_at'),
    closedAt: j.dateOrNull('closed_at'),
    totalPrice: j.money('total_price'),
    billedAmount: j.money('billed_amount'),
    paidAmount: j.money('paid_amount'),
    unbilledAmount: j.money('unbilled_amount'),
    fiscalPending: j.boolean('fiscal_pending'),
    billsOutOfDate: j.boolean('bills_out_of_date'),
    bookingUuid: j.strOrNull('booking_uuid'),
    depositAvailable: j.money('deposit_available'),
    cancelAfterRefund: j.boolean('cancel_after_refund', fallback: true),
  );

  final String uuid;
  final String status;
  final String? paymentStatus;
  final int version;
  final int? queueNumber;
  final String? businessDate;
  final DateTime? billLockedAt;
  final DateTime? closedAt;
  final PosMoney totalPrice;
  final PosMoney billedAmount;
  final PosMoney paidAmount;
  final PosMoney unbilledAmount;

  /// Schyot to'langan, sotuv cheki kutilmoqda.
  final bool fiscalPending;

  /// Ochiq schyotdan keyin buyurtma o'zgargan: schyotni qayta tuzing.
  final bool billsOutOfDate;

  /// Buyurtma ochilgan bron (P3-26), bo'lmasa `null`.
  final String? bookingUuid;

  /// Bron avanslaridan schyotlarga qolgan summa (`prepayment` to'lovi uchun).
  final PosMoney depositAvailable;

  /// `false`: hamma pul qaytarilgan, lekin sotuv smenasi yopilgan — buyurtma o'sha kunning sotuvi bo'lib qoladi, bekor
  /// qilinmaydi (eski server aytmaydi: `true`).
  final bool cancelAfterRefund;

  bool get isClosed => closedAt != null;
}

/// Schyot (pre-check) va uning to'lovlari.
class PosBill {
  const PosBill({
    required this.uuid,
    required this.orderUuid,
    required this.number,
    required this.status,
    this.splitMode,
    this.subtotal = PosMoney.zero,
    this.discount = PosMoney.zero,
    this.roomFeeAmount = PosMoney.zero,
    this.minSpendTopupAmount = PosMoney.zero,
    this.serviceChargeAmount = PosMoney.zero,
    this.placeFeeAmount = PosMoney.zero,
    this.total = PosMoney.zero,
    this.paidAmount = PosMoney.zero,
    this.dueAmount = PosMoney.zero,
    this.waysOut,
    this.guestsShare,
    this.seatNo,
    this.perGuestAmount,
    this.printedCount = 0,
    this.printedAt,
    this.paidAt,
    this.fiscal = const PosFiscalState(),
    this.items = const <PosBillItem>[],
    this.payments = const <PosPayment>[],
    this.createdAt,
    this.raw = const <String, Object?>{},
  });

  factory PosBill.fromJson(PosJson j) => PosBill(
    uuid: j.str('uuid'),
    orderUuid: j.strOrNull('order_uuid') ?? '',
    number: j.intOrNull('number') ?? 1,
    status: j.str('status'),
    splitMode: j.strOrNull('split_mode'),
    subtotal: j.money('subtotal'),
    discount: j.money('discount'),
    roomFeeAmount: j.money('room_fee_amount'),
    minSpendTopupAmount: j.money('min_spend_topup_amount'),
    serviceChargeAmount: j.money('service_charge_amount'),
    placeFeeAmount: j.money('place_fee_amount'),
    total: j.money('total'),
    paidAmount: j.money('paid_amount'),
    dueAmount: j.money('due_amount'),
    waysOut: switch (j.objOrNull('ways_out')) {
      final PosJson w => PosWaysOut(
        mark: w.boolean('mark'),
        refund: w.boolean('refund'),
      ),
      null => null,
    },
    guestsShare: j.intOrNull('guests_share'),
    seatNo: j.intOrNull('seat_no'),
    perGuestAmount: j.moneyOrNull('per_guest_amount'),
    printedCount: j.intOrNull('printed_count') ?? 0,
    printedAt: j.dateOrNull('printed_at'),
    paidAt: j.dateOrNull('paid_at'),
    fiscal: j.has('fiscal')
        ? PosFiscalState.fromJson(j.obj('fiscal'))
        : const PosFiscalState(),
    items: j.objects('items', PosBillItem.fromJson),
    payments: j.objects('payments', PosPayment.fromJson),
    createdAt: j.dateOrNull('created_at'),
    raw: j.map,
  );

  final String uuid;
  final String orderUuid;
  final int number;

  /// `open`, `printed`, `paid`, `void` (to'lanayotgani — [isTaken], [awaitingReceipt]).
  final String status;

  /// `single`, `equal`, `items`.
  final String? splitMode;
  final PosMoney subtotal;
  final PosMoney discount;
  final PosMoney roomFeeAmount;
  final PosMoney minSpendTopupAmount;
  final PosMoney serviceChargeAmount;
  final PosMoney placeFeeAmount;
  final PosMoney total;
  final PosMoney paidAmount;
  final PosMoney dueAmount;

  /// Only on a bill that waits for its receipt, from a server with `fiscal.refused_ways_out`; `null`: not told.
  final PosWaysOut? waysOut;
  final int? guestsShare;

  /// P6-24: `by_guest` schyoti shu mehmonniki (qatorlardagi `seat_no`); boshqa schyotlarda `null`.
  final int? seatNo;

  /// "Kishi boshiga" (butun so'mga yuqoriga yaxlitlangan).
  final PosMoney? perGuestAmount;
  final int printedCount;
  final DateTime? printedAt;
  final DateTime? paidAt;
  final PosFiscalState fiscal;
  final List<PosBillItem> items;
  final List<PosPayment> payments;
  final DateTime? createdAt;
  final Map<String, Object?> raw;

  bool get isPaid => status == 'paid';

  /// Banketning yakuniy schyoti (`banquet_amount`): undagi avans — tadbir zakladi, bronniki emas.
  bool get isBanquet =>
      PosMoney.tryParse(raw['banquet_amount'])?.isPositive ?? false;

  /// Pul olingan (server hisobi bilan, BillableOrder): `paid` yoki unda to'lov bor. Serverda `paying` holati yo'q: to'lanayotgan
  /// schyot sotuv cheki chiqquncha `open`/`printed` bo'lib qoladi.
  bool get isTaken =>
      status == 'paid' ||
      (status != 'void' && (payments.isNotEmpty || paidAmount.isPositive));

  /// To'liq to'langan, sotuv cheki hali chiqmagan ("Fiskal chek kutilmoqda").
  bool get awaitingReceipt => !isPaid && isTaken && !dueAmount.isPositive;
}

/// What can be done now about a covered bill whose receipt never came (`ways_out`, R5): [mark] it as made on another
/// device, [refund] what is left of its money.
class PosWaysOut {
  const PosWaysOut({this.mark = false, this.refund = false});

  final bool mark;
  final bool refund;
}

/// Schyot, qaytarish, avans yoki qarz to'lovining fiskal cheki holati: `pending`, `issued`, `failed` (`null` —
/// hali so'ralmagan) va (P3-26) ro'yxatdan o'tgan chekning o'zi ([receipt]: fiskal belgi, raqam, QR, qatorlar) —
/// kassa chekni shu bilan chop etadi.
class PosFiscalState {
  const PosFiscalState({
    this.status,
    this.receiptUuid,
    this.error,
    this.receipt,
  });

  factory PosFiscalState.fromJson(PosJson j) {
    final PosJson? receipt = j.objOrNull('receipt');
    return PosFiscalState(
      status: j.strOrNull('status'),
      receiptUuid: j.strOrNull('receipt_uuid'),
      error: j.strOrNull('error'),
      receipt: receipt == null
          ? null
          : PosFiscalReceiptDetail.fromJson(receipt),
    );
  }

  final String? status;
  final String? receiptUuid;
  final String? error;

  /// Chek (hali yo'q bo'lsa `null`).
  final PosFiscalReceiptDetail? receipt;

  bool get isPending => status == 'pending' || status == 'failed';

  /// The provider said no (R1): it does not come by itself, the owner's side has to put something right. An older server
  /// does not tell a refusal from a missing answer: `false`, today's words. `pending` after a refusal: it is being sent
  /// again.
  bool get isRefused => status == 'failed' && receipt?.failureKind == 'refused';

  /// Why, as the provider (or the server) put it.
  String? get reasonText {
    for (final String? t in <String?>[error, receipt?.error]) {
      if (t != null && t.trim().isNotEmpty) return t.trim();
    }
    return null;
  }

  /// The sale was given back whole and its receipt is never sent (R1).
  bool get isWithdrawn => status == 'withdrawn';

  /// A refund's receipt that goes by itself after the sale's one (R1).
  bool get waitsForSale => status == 'waiting_sale';
}

class PosBillItem {
  const PosBillItem({
    required this.orderItemId,
    required this.productName,
    required this.quantity,
    this.variantName,
    this.unit = PosUnit.piece,
    this.amount = PosMoney.zero,
    this.discountAmount = PosMoney.zero,
    this.comboParts,
  });

  factory PosBillItem.fromJson(PosJson j) => PosBillItem(
    orderItemId: j.integer('order_item_id'),
    productName: j.str('product_name'),
    variantName: j.strOrNull('variant_name'),
    unit: PosUnit.fromWire(j.strOrNull('unit')),
    quantity: j.quantity('quantity'),
    amount: j.money('amount'),
    discountAmount: j.money('discount_amount'),
    comboParts: PosComboPart.listOf(j['combo_parts']),
  );

  final int orderItemId;
  final String productName;
  final String? variantName;
  final PosUnit unit;
  final PosQuantity quantity;
  final PosMoney amount;
  final PosMoney discountAmount;

  /// P6-31: kombo tarkibi (chekda qator ostida narxsiz, `combo_parts[].label`); kombo emas — `null`.
  final List<PosComboPart>? comboParts;
}

class PosPayment {
  const PosPayment({
    required this.uuid,
    required this.tender,
    required this.amount,
    this.tenderedAmount,
    this.changeAmount,
    this.cardType,
    this.transactionId,
    this.cardLast4,
    this.reference,
    this.status,
    this.paidAt,
    this.registeredTender,
  });

  factory PosPayment.fromJson(PosJson j) => PosPayment(
    uuid: j.str('uuid'),
    tender: j.str('tender'),
    amount: j.money('amount'),
    tenderedAmount: j.moneyOrNull('tendered_amount'),
    changeAmount: j.moneyOrNull('change_amount'),
    cardType: j.strOrNull('card_type'),
    transactionId: j.strOrNull('transaction_id'),
    cardLast4: j.strOrNull('card_last4'),
    reference: j.strOrNull('reference'),
    status: j.strOrNull('status'),
    paidAt: j.dateOrNull('paid_at'),
    registeredTender: j.strOrNull('registered_tender'),
  );

  final String uuid;

  /// `cash`, `card`, `qr`, `prepayment`, `account`.
  final String tender;
  final PosMoney amount;
  final PosMoney? tenderedAmount;

  /// [tender] `pos_core` turida (noma'lum — `null`).
  PosTender? get tenderKind => PosTender.fromWire(tender);

  /// Qaytim.
  final PosMoney? changeAmount;
  final String? cardType;

  /// Terminal chekidagi tranzaksiya raqami (RRN).
  final String? transactionId;

  /// P6-16: kartaning oxirgi 4 raqami (ixtiyoriy).
  final String? cardLast4;
  final String? reference;
  final String? status;
  final DateTime? paidAt;

  /// Review L (LH 3): to'lov turi keyin o'zgartirilgan bo'lsa — fiskal chek qaysi tur bilan yuborilgan; aks holda `null`.
  final String? registeredTender;
}

/// Smena ichida qaytarilgan pul (`POST /pos/refunds` javobi, schyotlar ro'yxatidagi `refunds`).
class PosRefund {
  const PosRefund({
    required this.uuid,
    required this.amount,
    this.orderUuid,
    this.billUuid,
    this.paymentUuid,
    this.method,
    this.reason,
    this.approvedBy,
    this.fiscal = const PosFiscalState(),
    this.createdAt,
  });

  factory PosRefund.fromJson(PosJson j) => PosRefund(
    uuid: j.str('uuid'),
    orderUuid: j.strOrNull('order_uuid'),
    billUuid: j.strOrNull('bill_uuid'),
    paymentUuid: j.strOrNull('payment_uuid'),
    amount: j.money('amount'),
    method: j.strOrNull('method'),
    reason: j.strOrNull('reason'),
    approvedBy: PosRef.maybe(j, 'approved_by'),
    fiscal: j.has('fiscal')
        ? PosFiscalState.fromJson(j.obj('fiscal'))
        : const PosFiscalState(),
    createdAt: j.dateOrNull('created_at'),
  );

  final String uuid;
  final String? orderUuid;
  final String? billUuid;
  final String? paymentUuid;
  final PosMoney amount;
  final String? method;
  final String? reason;
  final PosRef? approvedBy;
  final PosFiscalState fiscal;
  final DateTime? createdAt;
}

/// `GET|POST /pos/orders/{uuid}/bills`: hisob holati, schyotlar va qaytarishlar.
class PosBilling {
  const PosBilling({
    required this.order,
    required this.bills,
    this.refunds = const <PosRefund>[],
  });

  factory PosBilling.fromJson(PosJson j) => PosBilling(
    order: PosBillingOrder.fromJson(j.obj('order')),
    bills: j.objects('bills', PosBill.fromJson),
    refunds: j.objects('refunds', PosRefund.fromJson),
  );

  final PosBillingOrder order;
  final List<PosBill> bills;
  final List<PosRefund> refunds;

  /// Every payment of the order went back. After a sale whose receipt never came (R5) the server leaves an open order
  /// unpaid, as if never sold (`pending`): its refunds tell it, also when the lost sale was found registered after all
  /// and the refund has a receipt of its own. Not a payment reversed on an unpaid bill (`not_required`).
  bool get givenBackInFull =>
      order.paymentStatus == 'refunded' ||
      (!order.isClosed &&
          !bills.any((PosBill b) => b.isTaken) &&
          refunds.any(
            (PosRefund r) =>
                r.fiscal.status != null && r.fiscal.status != 'not_required',
          ));
}

/// Bitta schyot ustidagi amal natijasi (chiqarish, to'lov, fiskal qayta urinish).
class PosBillResult {
  const PosBillResult({
    required this.bill,
    required this.order,
    this.copy = false,
  });

  factory PosBillResult.fromJson(PosJson j) => PosBillResult(
    bill: PosBill.fromJson(j.obj('bill')),
    order: PosBillingOrder.fromJson(j.obj('order')),
    copy: j.boolean('copy'),
  );

  final PosBill bill;
  final PosBillingOrder order;

  /// Qayta chiqarildi ("NUSXA").
  final bool copy;
}

/// Schyotni qanday tuzish (`mode`).
sealed class PosSplit {
  const PosSplit();

  /// Bitta schyot.
  const factory PosSplit.single() = _SingleSplit;

  /// [parts] (2–30) teng summali schyot; qoldiq tiyin birinchisiga.
  const factory PosSplit.equal(int parts) = _EqualSplit;

  /// Taom bo'yicha: har schyotga qatorlar va miqdori (kasr ham).
  const factory PosSplit.items(List<PosSplitBill> bills) = _ItemsSplit;

  /// P6-24: mehmon bo'yicha — har mehmonga bitta schyot (qatorlardagi `seat_no`, kichigidan boshlab); mehmonsiz
  /// qator hamma mehmonga teng bo'linadi (qoldiq birinchisiga). Hech bir qatorda mehmon raqami bo'lmasa — 422
  /// `no_seat_lines`; `guest_split` moduli kerak.
  const factory PosSplit.byGuest() = _ByGuestSplit;

  Map<String, Object?> toJson();
}

class _SingleSplit extends PosSplit {
  const _SingleSplit();

  @override
  Map<String, Object?> toJson() => <String, Object?>{'mode': 'single'};
}

class _ByGuestSplit extends PosSplit {
  const _ByGuestSplit();

  @override
  Map<String, Object?> toJson() => <String, Object?>{'mode': 'by_guest'};
}

class _EqualSplit extends PosSplit {
  const _EqualSplit(this.parts);

  final int parts;

  @override
  Map<String, Object?> toJson() => <String, Object?>{
    'mode': 'equal',
    'parts': parts,
  };
}

class _ItemsSplit extends PosSplit {
  const _ItemsSplit(this.bills);

  final List<PosSplitBill> bills;

  @override
  Map<String, Object?> toJson() => <String, Object?>{
    'mode': 'items',
    'bills': <Map<String, Object?>>[
      for (final PosSplitBill b in bills) b.toJson(),
    ],
  };
}

class PosSplitBill {
  const PosSplitBill({required this.items, this.guests});

  /// Buyurtma qatori id'si → miqdor.
  final Map<int, PosQuantity> items;
  final int? guests;

  Map<String, Object?> toJson() => <String, Object?>{
    'items': <Map<String, Object?>>[
      for (final MapEntry<int, PosQuantity> e in items.entries)
        <String, Object?>{
          'order_item_id': e.key,
          'quantity': e.value.toApiString(),
        },
    ],
    'guests': ?guests,
  };
}

/// To'lov turi bilan summa (`tenders[]`). Tur — `pos_core` [PosTender].
sealed class PosTenderInput {
  const PosTenderInput(this.tender, this.amount);

  final PosTender tender;
  final PosMoney amount;

  /// Naqdda mijoz bergan pul (bo'lsa); boshqa to'lov turlarida `null`.
  PosMoney? get tendered => null;

  /// P6-22: shu to'lov ustiga berilgan choy puli (naqd, karta, QR; `null` — yo'q). Schyotga ham, chekka ham kirmaydi.
  PosMoney? get tip => null;

  /// P6-22: naqd qaytim choy puliga qoldirildi ([tip] berilmasa — butun qaytim).
  bool get tipFromChange => false;

  /// Qaytim: mijoz bergan puldan [amount] va choy puli ayirilgani (berilmagan bo'lsa — nol).
  PosMoney get change {
    final PosMoney? given = tendered;
    if (given == null || !(given > amount)) return PosMoney.zero;
    final PosMoney left = given - amount;
    if (tipFromChange && tip == null) return PosMoney.zero;
    final PosMoney? kept = tip;
    if (kept == null) return left;
    return kept > left ? PosMoney.zero : left - kept;
  }

  /// Naqd; [tendered] — mijoz bergan pul (qaytim server hisoblaydi). P6-22: [tip] — ustiga choy puli;
  /// [tipFromChange] — qaytim (yoki uning [tip] qismi) choy puliga qoldi ([tendered] kerak).
  const factory PosTenderInput.cash(
    PosMoney amount, {
    PosMoney? tendered,
    PosMoney? tip,
    bool tipFromChange,
  }) = _Cash;

  /// Karta (alohida bank terminali): [cardType] (`uzcard`, `humo`, `visa`, `mastercard`, `unionpay`, `mir`,
  /// `other`) va [transactionId] (terminal chekidagi RRN) majburiy. P6-16: [cardLast4] — kartaning oxirgi 4 raqami
  /// (ixtiyoriy; 4 raqam bo'lmasa server 422 `card_last4_invalid`, oflayn to'lovda tashlab yuboriladi).
  const factory PosTenderInput.card(
    PosMoney amount, {
    required String cardType,
    required String transactionId,
    String? cardLast4,
    PosMoney? tip,
  }) = _Card;

  /// P6-22: [tip] — QR bilan birga olingan choy puli.
  const factory PosTenderInput.qr(
    PosMoney amount, {
    String? reference,
    PosMoney? tip,
  }) = _Qr;

  /// Bron avansidan.
  const factory PosTenderInput.prepayment(PosMoney amount) = _Prepayment;

  /// Nasiyaga ([accountUuid] — mijoz hisobi; menejer tasdig'i kerak bo'lishi mumkin). P6-44: korxona hisobida
  /// xodim [memberCode] (talon) yoki [memberPhone] bilan; limitlar serverda tekshiriladi, faqat internet bilan.
  const factory PosTenderInput.account(
    PosMoney amount, {
    required String accountUuid,
    String? memberCode,
    String? memberPhone,
  }) = _Account;

  /// P6-43: sovg'a sertifikatidan ([code] — chop etilgandek yoki skanerdan; ko'pi bilan qoldiq). Faqat internet bilan.
  const factory PosTenderInput.voucher(
    PosMoney amount, {
    required String code,
  }) = _Voucher;

  Map<String, Object?> toJson() => <String, Object?>{
    'tender': tender.wire,
    'amount': amount.toApiString(),
    ..._extra(),
    'tip_amount': ?tip?.toApiString(),
    if (tipFromChange) 'tip_from_change': true,
  };

  Map<String, Object?> _extra();
}

class _Cash extends PosTenderInput {
  const _Cash(
    PosMoney amount, {
    this.tendered,
    this.tip,
    this.tipFromChange = false,
  }) : super(PosTender.cash, amount);

  @override
  final PosMoney? tendered;

  @override
  final PosMoney? tip;

  @override
  final bool tipFromChange;

  @override
  Map<String, Object?> _extra() => <String, Object?>{
    'tendered_amount': ?tendered?.toApiString(),
  };
}

class _Card extends PosTenderInput {
  const _Card(
    PosMoney amount, {
    required this.cardType,
    required this.transactionId,
    this.cardLast4,
    this.tip,
  }) : super(PosTender.card, amount);

  @override
  final PosMoney? tip;

  final String cardType;
  final String transactionId;
  final String? cardLast4;

  @override
  Map<String, Object?> _extra() => <String, Object?>{
    'card_type': cardType,
    'transaction_id': transactionId,
    if (cardLast4 != null && cardLast4!.isNotEmpty) 'card_last4': cardLast4,
  };
}

class _Qr extends PosTenderInput {
  const _Qr(PosMoney amount, {this.reference, this.tip})
    : super(PosTender.qr, amount);

  @override
  final PosMoney? tip;

  final String? reference;

  @override
  Map<String, Object?> _extra() => <String, Object?>{'reference': ?reference};
}

class _Prepayment extends PosTenderInput {
  const _Prepayment(PosMoney amount) : super(PosTender.prepayment, amount);

  @override
  Map<String, Object?> _extra() => const <String, Object?>{};
}

class _Account extends PosTenderInput {
  const _Account(
    PosMoney amount, {
    required this.accountUuid,
    this.memberCode,
    this.memberPhone,
  }) : super(PosTender.account, amount);

  final String accountUuid;
  final String? memberCode;
  final String? memberPhone;

  @override
  Map<String, Object?> _extra() => <String, Object?>{
    'account_uuid': accountUuid,
    'member_code': ?memberCode,
    'member_phone': ?memberPhone,
  };
}

class _Voucher extends PosTenderInput {
  const _Voucher(PosMoney amount, {required this.code})
    : super(PosTender.voucher, amount);

  final String code;

  @override
  Map<String, Object?> _extra() => <String, Object?>{'voucher_code': code};
}
