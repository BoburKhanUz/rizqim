import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';

import '../../counter/counter_format.dart';
import '../../shell/pos_scope.dart';
import '../order/kitchen_tickets.dart';
import '../order/order_format.dart' show comboPartLines;
import '../settings/cashier_prefs.dart';
import 'cashier_ui.dart';

/// Kassa hujjatlari (`pos_core`) va ularni chek printeriga yuborish: schyot (pre-check), sotuv, qaytarish, bo'nak va
/// kredit cheklari, X/Z hisoboti. Chop etishni terminal o'zi bajaradi (POS_SPEC 2.11): printer — bootstrap'dagi
/// `receipt` printeri, qog'oz eni, harflar va ko'rinish qurilmadagi sozlama bilan ([CashierPrefs]).
class ReceiptPrinter {
  ReceiptPrinter(this.scope);

  factory ReceiptPrinter.of(BuildContext context) =>
      ReceiptPrinter(PosScope.of(context));

  final PosScope scope;

  /// Chek printeri (qurilma sozlamalari bilan); yo'q — `null`.
  PrinterConfig? get config {
    final PrinterConfig? c = scope.printing.receiptPrinter;
    return c == null ? null : CashierPrefs.instance.apply(c);
  }

  /// Do'kon sarlavhasi (bootstrap).
  ReceiptHeader get header {
    final PosBootstrap? b = scope.session.bootstrap;
    return ReceiptHeader(
      storeName: b?.store.name ?? scope.session.storeName ?? 'Kassa',
      address: b?.branch.address,
      phone: b?.branch.phone,
      legalName: b?.receipt?.legalName,
      tin: b?.receipt?.tin,
    );
  }

  String? get cashier => scope.session.staffName;

  /// Restoran hozir fiskal chek beradimi: serverning so'zi (bootstrap `receipt`), eski serverda — shu kassa oxirgi
  /// chekda bilgani.
  bool get fiscalMode {
    final PosBootstrap? b = scope.session.bootstrap;
    return b?.receipt?.fiscal ??
        (b == null || CashierPrefs.instance.fiscalModeOf('${b.store.id}'));
  }

  /// Shu chek fiskalmi:
  ///
  /// * chiqarilgan chek o'zi aytadi (`non_fiscal` — fiskal rejim o'chiq yoki sinov), boshqa kassada chiqarilgani ham;
  /// * chek hali chiqmagan — [fiscalMode]; eski serverda kutilayotgani va rad etilgani fiskal;
  /// * chek yozilmagan, lekin xato aytilgan ([status] `failed`) — fiskal rejim uni rad etgan;
  /// * chek yo'q (internetsiz sotuv, o'qib bo'lmadi, to'lovsiz schyot) — [fiscalMode].
  ///
  /// [copy] — eski chekning nusxasi: bugungi rejimni bildirmaydi.
  Future<bool> fiscalModeOf(
    PosFiscalReceiptDetail? detail, {
    String? status,
    bool copy = false,
  }) async {
    final CashierPrefs prefs = CashierPrefs.instance;
    await prefs.load();
    if (detail == null) return status == 'failed' || fiscalMode;
    final PosBootstrap? b = scope.session.bootstrap;
    final bool on =
        !detail.nonFiscal && (detail.isIssued || (b?.receipt?.fiscal ?? true));
    if (b != null && !copy && !madeElsewhere(detail)) {
      unawaited(prefs.setFiscalMode('${b.store.id}', on));
    }
    return on;
  }

  /// Sotuv, qaytarish, bo'nak yoki kredit chekini tanlangan ko'rinishda chop etadi ([submit]).
  Future<PrintJob?> submitReceipt(
    BuildContext context,
    FiscalReceipt receipt, {
    bool openDrawer = false,
  }) => submit(
    context,
    (PaperWidth paper) => layoutFiscalReceipt(
      receipt,
      paper,
      look: CashierPrefs.instance.receiptLook,
    ),
    openDrawer: openDrawer,
  );

  /// Hujjatni chop etish navbatiga qo'yadi (navbatga tushdi — `true`). Printer yo'q yoki chizib bo'lmadi —
  /// [context] da xabar, `false`. Chiqmasa (qog'oz tugadi, printer javob bermadi) ish ekranlarida banner
  /// ([KitchenPrintIssues.receiptsOf]) "Qayta urinish" bilan.
  Future<bool> print(
    BuildContext context,
    PrintLayout Function(PaperWidth paper) layout, {
    bool openDrawer = false,
  }) async => await submit(context, layout, openDrawer: openDrawer) != null;

  /// [print] kabi, navbatdagi ishni qaytaradi (chiqqanini kutish uchun: `job.done`).
  Future<PrintJob?> submit(
    BuildContext context,
    PrintLayout Function(PaperWidth paper) layout, {
    bool openDrawer = false,
  }) async {
    await CashierPrefs.instance.load();
    final PrinterConfig? printer = config;
    if (printer == null) {
      // P6-12 phone mode: the printer is optional (the receipt and the number are on the screen)
      if (scope.session.phoneMode) return null;
      if (context.mounted) {
        showPrinterProblem(
          context,
          "Chek printeri sozlanmagan: hamkor panelida Printerlar bo'limidan qo'shing.",
        );
      }
      return null;
    }
    try {
      final PrintJob job = await scope.printing.printers.print(
        printer,
        layout(printer.paper),
        openDrawer: openDrawer,
      );
      KitchenPrintIssues.receiptsOf(scope.printing)
          .watch(scope.printing.printers.queue, job);
      return job;
    } on Object catch (e) {
      if (context.mounted) showPrinterProblem(context, 'Chop etilmadi: $e');
      return null;
    }
  }

  /// Kassa qutisini ochadi (naqd to'lov, kirim/chiqim).
  void openDrawer() {
    final PrinterConfig? printer = config;
    if (printer != null) scope.printing.printers.openDrawer(printer);
  }
}

// --- schyot ----------------------------------------------------------------------------------------------------------

/// Joy nomi: "3-xona", "Tapchan 2" yoki "Olib ketish".
String? placeLabel(PosOrder? order) => order == null
    ? null
    : _placeName(
        order.table,
        order.tableRef,
        order.tableLabel,
        takeaway: order.posChannel == PosChannel.takeaway,
      );

/// The same words from the order's row in a list (the queue page holds no full order).
String? listedPlaceLabel(PosOpenOrder? o) => o == null || !o.isPos
    ? null
    : _placeName(
        o.table,
        o.tableRef,
        o.tableLabel,
        takeaway: o.channel == PosChannel.takeaway.wire,
      );

String _placeName(
  PosTableRef? table,
  String? tableRef,
  String? tableLabel, {
  required bool takeaway,
}) {
  if (table != null) return table.name;
  if (tableRef != null) return tableRef;
  // P6-25: a counter order carried to the guest's table plate
  final String? plate = tableLabel?.trim();
  if (plate != null && plate.isNotEmpty) return 'Stol $plate';
  return takeaway ? 'Olib ketish' : 'Zal';
}

/// Qator birlik narxi (summa ÷ miqdor).
PosMoney unitPriceOf(PosMoney amount, PosQuantity quantity) => quantity.isZero
    ? amount
    : PosMoney(
        (amount.tiyin * PosQuantity.scaleFactor / quantity.milli).round(),
      );

/// Schyot (pre-check) hujjati.
PreCheck preCheckOf({
  required PosBill bill,
  required ReceiptHeader header,
  required DateTime now,
  PosOrder? order,
  int billsCount = 1,
  PosMoney prepaid = PosMoney.zero,
  bool copy = false,
  String? paymentQr,
  String? paymentQrLabel,
}) => PreCheck(
  header: header,
  printedAt: now.toStoreTime(),
  tableLabel: placeLabel(order),
  waiter: order?.waiter?.name,
  guests: order?.guestsCount,
  orderCode: order?.shortCode == null ? null : '#${order!.shortCode}',
  orderNumber: order?.dailyNumber,
  billLabel: billsCount > 1 ? '${bill.number}/$billsCount' : null,
  items: <PreCheckItem>[
    for (final PosBillItem i in bill.items)
      PreCheckItem(
        name: i.variantName == null || i.variantName!.isEmpty
            ? i.productName
            : '${i.productName} (${i.variantName})',
        quantity: ItemQuantity(i.quantity, unit: i.unit),
        unitPrice: unitPriceOf(i.amount, i.quantity),
        amount: i.amount,
        // P6-31: a combo's parts, without prices
        parts: comboPartLines(i.comboParts),
      ),
  ],
  charges: <BillCharge>[
    if (!bill.roomFeeAmount.isZero)
      BillCharge(BillChargeKind.roomFee, bill.roomFeeAmount),
    if (!bill.placeFeeAmount.isZero)
      BillCharge(
        BillChargeKind.placeFee,
        bill.placeFeeAmount,
        // P6-22: the restaurant cover per guest
        label: (order?.placeFeeIsCover ?? false)
            ? 'Joy puli (hamma mehmon)'
            : null,
        note: bill.serviceChargeAmount.isZero ? bill.serviceChargeNotice : null,
      ),
    if (!bill.minSpendTopupAmount.isZero)
      BillCharge(BillChargeKind.minSpendTopUp, bill.minSpendTopupAmount),
    // P6-34: each packaging line on its own (a bag, a cup)
    for (final PosPackagingLine l in bill.packagingLines)
      if (!l.amount.isZero)
        BillCharge(
          BillChargeKind.packaging,
          l.amount,
          label: l.quantity > 1 ? '${l.name} × ${l.quantity}' : l.name,
        ),
    if (!bill.serviceChargeAmount.isZero)
      BillCharge(
        BillChargeKind.serviceCharge,
        bill.serviceChargeAmount,
        percent: _percent(order?.charges.serviceChargePercent),
        // P6-22: the public notice under the service charge line
        note: bill.serviceChargeNotice,
      ),
    // P3-37: a percent discount shows its percent ("Chegirma 10%")
    if (!bill.discount.isZero)
      BillCharge(
        BillChargeKind.discount,
        -bill.discount.abs(),
        percent: _percent(order?.discountPercent),
      ),
  ],
  prepaid: prepaid,
  splitCount: bill.guestsShare,
  isCopy: copy,
  // P6-41: the dynamic payment QR under the bill
  paymentQr: paymentQr,
  paymentQrLabel: paymentQrLabel,
);

String? _percent(String? raw) {
  if (raw == null) return null;
  try {
    return percentHundredths(raw) == 0 ? null : raw;
  } on FormatException {
    return null;
  }
}

// --- cheklar ---------------------------------------------------------------------------------------------------------

ReceiptPayment _payment(
  String tender,
  PosMoney amount, {
  String? cardType,
  String? reference,
  String? cardLast4,
}) => ReceiptPayment(
  PosTender.fromWire(tender) ?? PosTender.cash,
  amount,
  cardType: cardType == null ? null : (cardTypes[cardType] ?? cardType),
  // P6-16: the RRN of the bank terminal's slip and (optional) the card's last four digits
  reference: cardLast4 == null || cardLast4.isEmpty
      ? reference
      : '${reference == null ? '' : '$reference '}**** $cardLast4',
);

ReceiptLine _lineOf(PosFiscalLine l) => ReceiptLine(
  name: l.name,
  quantity: ItemQuantity(
    l.quantity,
    unit: l.unit == 'kg' ? PosUnit.kg : PosUnit.piece,
    unitLabel: l.unit,
  ),
  unitPrice: l.unitPrice,
  amount: l.amount,
  vatRate: l.noVat ? null : l.vatRate,
  vatAmount: l.noVat ? null : l.vatAmount,
  mxikCode: l.mxikCode,
  packageCode: l.packageCode,
);

/// Ro'yxatdan o'tgan chekdagi fiskal ma'lumot (P3-26: to'lov javobi chekni olib keladi). Sotuv va qaytarishda fiskal
/// belgi bo'lmasa — chekda "kutilmoqda"; bo'nak va kreditda belgi yo'q, lekin kassa (fiskal modul) va raqam bor.
FiscalInfo? _fiscalOf(PosFiscalReceiptDetail? d) =>
    d == null ||
        (d.fiscalSign == null &&
            d.terminalId == null &&
            d.receiptNumber == null)
    ? null
    : FiscalInfo(
        fiscalSign: d.fiscalSign,
        fiscalNumber: d.receiptNumber,
        qrUrl: d.qrUrl,
        terminalId: d.terminalId,
        madeElsewhere: madeElsewhere(d),
      );

/// Chekning fiskal raqami; fiskal rejim o'chiq bo'lsa `null` (sinov drayveri bergan raqam hech narsani bildirmaydi).
String? _numberOf(PosFiscalReceiptDetail? d, bool fiscalMode) =>
    fiscalMode ? d?.receiptNumber : null;

/// The receipt was made on another device and marked by hand. The till's answer does not always name the provider: a real
/// one, issued, with no sign and no link, is only ever such a mark (its fiscal sign is optional).
bool madeElsewhere(PosFiscalReceiptDetail d) =>
    d.isManual ||
    (d.knowsWaysOut &&
        d.isIssued &&
        d.type == 'sale' &&
        !d.nonFiscal &&
        d.fiscalSign == null &&
        d.qrUrl == null &&
        d.terminalId != null &&
        d.receiptNumber != null);

/// Chek qatorlari serverdagi chekdan (bo'sh bo'lsa `null`).
List<ReceiptLine>? _linesOf(PosFiscalReceiptDetail? d) =>
    d == null || d.lines.isEmpty
    ? null
    : <ReceiptLine>[for (final PosFiscalLine l in d.lines) _lineOf(l)];

/// Chekdagi to'lovlar serverdagi chekdan (avans va nasiya qismi o'z belgisi bilan); bo'sh bo'lsa `null`.
List<ReceiptPayment>? _paymentsOf(PosFiscalReceiptDetail? d) =>
    d == null || d.payments.isEmpty
    ? null
    : <ReceiptPayment>[
        for (final PosFiscalPaymentPart p in d.payments)
          _payment(
            p.prepayment ? 'prepayment' : (p.credit ? 'account' : p.form),
            p.amount,
            cardType: p.cardType,
            reference: p.transactionId,
            cardLast4: p.cardLast4,
          ),
      ];

/// To'lov, qaytarish, avans yoki qarz to'lovi javobidagi chek; bo'lmasa (eski server) — chekni o'qib ko'radi.
Future<PosFiscalReceiptDetail?> receiptOf(
  PosData data,
  PosFiscalState fiscal,
) async {
  if (fiscal.receipt != null) return fiscal.receipt;
  final String? uuid = fiscal.receiptUuid;
  if (uuid == null) return null;
  try {
    return await FiscalReceiptRepository(data.http).get(uuid);
  } on PosException {
    // O'qib bo'lmadi: chek kassa ma'lumotidan tuziladi, fiskal belgi o'rniga "kutilmoqda"
    return null;
  }
}

/// P6-31 (egasining qarori, 30.10.2026): fiskal chekda kombo bitta qator (o'z MXIK'i bilan), mijoz chekida uning tagida
/// tarkib narxsiz. Server qatorida tarkib yo'q: schyot qatoridan (nomi bo'yicha, tartib bilan) olinadi. `split` rejimida
/// tarkib o'zi fiskal qatorlar — ularga nom mos kelmaydi va hech narsa qo'shilmaydi.
List<ReceiptLine> withComboParts(
  List<ReceiptLine> lines,
  List<PosBillItem> items,
) {
  final List<PosBillItem> combos = <PosBillItem>[
    for (final PosBillItem i in items)
      if ((i.comboParts ?? const <PosComboPart>[]).isNotEmpty) i,
  ];
  if (combos.isEmpty) return lines;
  String nameOf(PosBillItem i) =>
      i.variantName == null || i.variantName!.isEmpty
      ? i.productName
      : '${i.productName} (${i.variantName})';
  return <ReceiptLine>[
    for (final ReceiptLine l in lines)
      if (combos.indexWhere((PosBillItem i) => nameOf(i) == l.name)
          case final int at when at >= 0)
        ReceiptLine(
          name: l.name,
          quantity: l.quantity,
          unitPrice: l.unitPrice,
          amount: l.amount,
          vatRate: l.vatRate,
          vatAmount: l.vatAmount,
          mxikCode: l.mxikCode,
          packageCode: l.packageCode,
          discount: l.discount,
          parts: comboPartLines(combos.removeAt(at).comboParts),
        )
      else
        l,
  ];
}

/// The payments the bill was sold with. A part given back while the bill was still open (a reversal) is `refunded` like
/// one refunded from the closed sale, but only the latter belongs on the sale's receipt. While what is `paid` covers the
/// bill, that is the whole sale; once some of the sale is refunded, [refunds] (`GET /pos/orders/{uuid}/bills`) tell a
/// reversal: it got no refund receipt (`fiscal.status` = `not_required`).
List<PosPayment> salePayments(
  PosBill bill, [
  List<PosRefund> refunds = const <PosRefund>[],
]) {
  final List<PosPayment> paid = <PosPayment>[
    for (final PosPayment p in bill.payments)
      if (p.status != 'refunded') p,
  ];
  if (PosMoney.sum(paid.map((PosPayment p) => p.amount)) >= bill.total) {
    return paid;
  }
  final Set<String?> reversed = <String?>{
    for (final PosRefund r in refunds)
      if (r.fiscal.status == 'not_required') r.paymentUuid,
  };
  return <PosPayment>[
    for (final PosPayment p in bill.payments)
      if (!reversed.contains(p.uuid)) p,
  ];
}

/// Sotuv cheki: schyot qatorlari, xizmatlar va to'lovlar. [detail] — serverdagi chek (MXIK, QQS, fiskal belgi, QR,
/// raqam, kassa; P3-26: to'lov javobidagi `fiscal.receipt`); bo'lmasa chek schyotdan tuziladi va fiskal belgi o'rniga
/// "kutilmoqda" yoziladi. [fiscalMode] ([ReceiptPrinter.fiscalModeOf]) o'chiq bo'lsa qog'ozda fiskal ma'lumot ham, u
/// haqda so'z ham bo'lmaydi (sinov drayverining raqami va QR'i ham). [refunds]: [salePayments].
FiscalReceipt saleReceiptOf({
  required PosBill bill,
  required ReceiptHeader header,
  required DateTime now,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  PosOrder? order,
  PosOpenOrder? listed,
  String? cashier,
  bool copy = false,
  List<PosRefund> refunds = const <PosRefund>[],
}) {
  final String? code = order?.shortCode ?? listed?.shortCode;
  final List<PosPayment> payments = salePayments(bill, refunds);
  final List<ReceiptLine> lines = detail != null && detail.lines.isNotEmpty
      ? withComboParts(<ReceiptLine>[
          for (final PosFiscalLine l in detail.lines) _lineOf(l),
        ], bill.items)
      : <ReceiptLine>[
          for (final PosBillItem i in bill.items)
            ReceiptLine(
              name: i.variantName == null || i.variantName!.isEmpty
                  ? i.productName
                  : '${i.productName} (${i.variantName})',
              quantity: ItemQuantity(i.quantity, unit: i.unit),
              unitPrice: unitPriceOf(i.amount, i.quantity),
              amount: i.amount - i.discountAmount,
              discount: i.discountAmount,
              parts: comboPartLines(i.comboParts),
            ),
          // P6-34: each packaging line is its own receipt line
          for (final PosPackagingLine l in bill.packagingLines)
            if (!l.amount.isZero)
              ReceiptLine(
                name: l.name,
                quantity: ItemQuantity(PosQuantity.whole(l.quantity)),
                unitPrice: unitPriceOf(l.amount, PosQuantity.whole(l.quantity)),
                amount: l.amount,
              ),
          for (final (PosMoney amount, String name) in <(PosMoney, String)>[
            (bill.roomFeeAmount, 'Xona puli'),
            (bill.placeFeeAmount, 'Joy puli'),
            (bill.minSpendTopupAmount, "Minimal summaga qo'shimcha"),
            (bill.serviceChargeAmount, 'Xizmat haqi'),
          ])
            if (!amount.isZero)
              ReceiptLine(
                name: name,
                quantity: const ItemQuantity(PosQuantity.one),
                unitPrice: amount,
                amount: amount,
              ),
        ];
  // Review L (LH 3): the payment's type was put right after the receipt was registered: the paper says how the guest
  // paid, and what the registered receipt holds
  final List<PosPayment> corrected = <PosPayment>[
    for (final PosPayment p in payments)
      if (p.registeredTender != null) p,
  ];
  return FiscalReceipt(
    type: FiscalReceiptType.sale,
    header: header,
    number:
        _numberOf(detail, fiscalMode) ??
        (code == null ? bill.uuid.substring(0, 8) : '$code-${bill.number}'),
    issuedAt: (detail?.issuedAt ?? bill.paidAt ?? now).toStoreTime(),
    lines: lines,
    payments:
        (corrected.isEmpty ? _paymentsOf(detail) : null) ??
        <ReceiptPayment>[
          for (final PosPayment p in payments)
            _payment(
              p.tender,
              p.amount,
              cardType: p.cardType,
              reference: p.transactionId,
              cardLast4: p.cardLast4,
            ),
        ],
    cashier: cashier,
    tableLabel: placeLabel(order) ?? listedPlaceLabel(listed),
    orderCode: code == null ? null : '#$code',
    orderNumber: order?.dailyNumber ?? listed?.queueNumber,
    guests: order?.guestsCount ?? listed?.guestsCount,
    change: PosMoney.sum(
      payments.map((PosPayment p) => p.changeAmount ?? PosMoney.zero),
    ),
    fiscal: fiscalMode ? _fiscalOf(detail) : null,
    fiscalMode: fiscalMode,
    note: corrected.isEmpty || !fiscalMode
        ? null
        : <String>[
            for (final PosPayment p in corrected)
              "To'lov turi o'zgartirilgan: fiskal chekda ${paperAmount(p.amount)} so'm: "
                  "${PosTender.fromWire(p.registeredTender!)?.label ?? p.registeredTender}.",
          ].join(' '),
    isCopy: copy,
    // P3-37: the server's lines are after the discount — the receipt tells it once at the end
    discount: bill.discount.abs(),
    discountPercent: _percent(order?.discountPercent),
    // Wave X: a bill closed with no payment (100% discount) has no fiscal receipt and none is awaited
    noFiscalReceipt: bill.fiscal.status == 'not_required',
  );
}

/// Qaytarish cheki.
FiscalReceipt refundReceiptOf({
  required PosRefund refund,
  required ReceiptHeader header,
  required DateTime now,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  PosOrder? order,
  String? cashier,
}) => FiscalReceipt(
  type: FiscalReceiptType.refund,
  header: header,
  number: _numberOf(detail, fiscalMode) ?? refund.uuid.substring(0, 8),
  issuedAt: (detail?.issuedAt ?? refund.createdAt ?? now).toStoreTime(),
  lines: detail != null && detail.lines.isNotEmpty
      ? <ReceiptLine>[for (final PosFiscalLine l in detail.lines) _lineOf(l)]
      : <ReceiptLine>[
          ReceiptLine(
            name: 'Qaytarish',
            quantity: const ItemQuantity(PosQuantity.one),
            unitPrice: refund.amount,
            amount: refund.amount,
          ),
        ],
  payments: <ReceiptPayment>[_payment(refund.method ?? 'cash', refund.amount)],
  cashier: cashier,
  tableLabel: placeLabel(order),
  orderCode: order?.shortCode == null ? null : '#${order!.shortCode}',
  orderNumber: order?.dailyNumber,
  fiscal: fiscalMode ? _fiscalOf(detail) : null,
  fiscalMode: fiscalMode,
  note: refund.reason == null ? null : 'Sabab: ${refund.reason}',
);

/// Bo'nak cheki. [detail] — serverdagi chek (raqam, kassa, qatorlar; P3-26 avans javobi olib keladi).
FiscalReceipt advanceReceiptOf({
  required PosBooking booking,
  required PosBookingPayment payment,
  required ReceiptHeader header,
  required DateTime now,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  String? room,
  String? cashier,
}) => FiscalReceipt(
  type: FiscalReceiptType.advance,
  header: header,
  number: _numberOf(detail, fiscalMode) ?? payment.uuid.substring(0, 8),
  issuedAt: (detail?.issuedAt ?? payment.createdAt ?? now).toStoreTime(),
  lines:
      _linesOf(detail) ??
      <ReceiptLine>[
        ReceiptLine(
          name: 'Zaklad (bron)',
          quantity: const ItemQuantity(PosQuantity.one),
          unitPrice: payment.amount,
          amount: payment.amount,
        ),
      ],
  payments: <ReceiptPayment>[
    _payment(
      payment.tender,
      payment.amount,
      cardType: payment.cardType,
      reference: payment.transactionId,
    ),
  ],
  cashier: cashier,
  customerName: booking.contactName,
  fiscal: fiscalMode ? _fiscalOf(detail) : null,
  fiscalMode: fiscalMode,
  note:
      'Bron: ${dm(booking.startsAt, year: true)} ${hm(booking.startsAt)}-${hm(booking.endsAt)}'
      '${room == null ? '' : ', $room'}',
);

/// P6-43: sovg'a sertifikati sotuvining bo'nak (avans) cheki. [detail] — serverdagi chek (sotish javobidagi
/// `fiscal.receipt_uuid` bo'yicha).
FiscalReceipt voucherAdvanceReceiptOf({
  required PosVoucher voucher,
  required ReceiptHeader header,
  required DateTime now,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  String? cashier,
  String? cardType,
  String? transactionId,
}) => FiscalReceipt(
  type: FiscalReceiptType.advance,
  header: header,
  number: _numberOf(detail, fiscalMode) ?? voucher.code,
  issuedAt: (detail?.issuedAt ?? now).toStoreTime(),
  lines:
      _linesOf(detail) ??
      <ReceiptLine>[
        ReceiptLine(
          name: "Sovg'a sertifikati",
          quantity: const ItemQuantity(PosQuantity.one),
          unitPrice: voucher.faceValue,
          amount: voucher.faceValue,
        ),
      ],
  payments: <ReceiptPayment>[
    _payment(
      voucher.saleTender.wire,
      voucher.faceValue,
      cardType: cardType,
      reference: transactionId,
    ),
  ],
  cashier: cashier,
  customerName: voucher.buyerName,
  fiscal: fiscalMode ? _fiscalOf(detail) : null,
  fiscalMode: fiscalMode,
  note: 'Sertifikat: ${voucher.code}',
);

/// P6-43: sertifikat varag'i (`print` blokidan).
GiftCertificate giftCertificateOf({
  required PosVoucher voucher,
  required ReceiptHeader header,
  required DateTime now,
  bool copy = false,
}) {
  final PosVoucherPrint p = voucher.print;
  return GiftCertificate(
    header: p.store == null
        ? header
        : ReceiptHeader(
            storeName: p.store!,
            address: header.address,
            phone: header.phone,
          ),
    code: p.code,
    qr: p.qr,
    value: p.value,
    validFrom: DateTime.tryParse(p.validFrom) ?? now,
    validUntil: p.validUntil == null ? null : DateTime.tryParse(p.validUntil!),
    buyerName: voucher.buyerName,
    printedAt: now.toStoreTime(),
    isCopy: copy,
  );
}

/// Kredit cheki (nasiya qarzi to'lovi). [detail] — serverdagi chek (P3-26: qarz to'lovi javobi olib keladi).
FiscalReceipt creditReceiptOf({
  required PosCustomerAccount account,
  required PosAccountEntry entry,
  required ReceiptHeader header,
  required DateTime now,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  String? cashier,
}) {
  final PosMoney amount = entry.amount.abs();
  return FiscalReceipt(
    type: FiscalReceiptType.credit,
    header: header,
    number: _numberOf(detail, fiscalMode) ?? entry.uuid.substring(0, 8),
    issuedAt: (detail?.issuedAt ?? entry.createdAt ?? now).toStoreTime(),
    lines:
        _linesOf(detail) ??
        <ReceiptLine>[
          ReceiptLine(
            name: "Qarz to'lovi",
            quantity: const ItemQuantity(PosQuantity.one),
            unitPrice: amount,
            amount: amount,
          ),
        ],
    payments: <ReceiptPayment>[_payment(entry.tender ?? 'cash', amount)],
    cashier: cashier,
    customerName: account.name,
    remainingDebt: account.balance,
    fiscal: fiscalMode ? _fiscalOf(detail) : null,
    fiscalMode: fiscalMode,
  );
}

/// P6-53: tadbir pulining cheki — bo'nak (zaklad, oraliq to'lov), qaytarish yoki "Bekor qilish haqi" sotuvi. Qatorlar
/// va to'lovlar serverdagi chekdan ([detail]); o'qib bo'lmasa — bitta qator ([name], [amount], [tender]).
FiscalReceipt banquetReceiptOf({
  required FiscalReceiptType type,
  required ReceiptHeader header,
  required DateTime now,
  required String uuid,
  required String name,
  required PosMoney amount,
  required String tender,
  required bool fiscalMode,
  PosFiscalReceiptDetail? detail,
  String? cashier,
  String? customerName,
  String? cardType,
  String? reference,
  String? note,
  bool copy = false,
}) => FiscalReceipt(
  type: type,
  header: header,
  number: _numberOf(detail, fiscalMode) ?? uuid.substring(0, 8),
  issuedAt: (detail?.issuedAt ?? now).toStoreTime(),
  lines:
      _linesOf(detail) ??
      <ReceiptLine>[
        ReceiptLine(
          name: name,
          quantity: const ItemQuantity(PosQuantity.one),
          unitPrice: amount,
          amount: amount,
        ),
      ],
  payments:
      _paymentsOf(detail) ??
      <ReceiptPayment>[
        _payment(tender, amount, cardType: cardType, reference: reference),
      ],
  cashier: cashier,
  customerName: customerName,
  fiscal: fiscalMode ? _fiscalOf(detail) : null,
  fiscalMode: fiscalMode,
  isCopy: copy,
  note: note,
);

/// Chop etish natijasini kutmasdan yuboradi.
void printLater(Future<bool> job) => unawaited(job);
