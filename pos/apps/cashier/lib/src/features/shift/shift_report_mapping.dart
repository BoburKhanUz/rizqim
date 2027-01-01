import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import '../billing/cashier_ui.dart';
import '../billing/payment_messages.dart' show qrProviderLabel;

/// X/Z hisobotining ekrandagi va chop etiladigan ko'rinishi (`report` / `summary`, docs/API.md "Smena, kassa, X va Z";
/// tiplangan [PosShiftReport] dan) va `pos_core` [ShiftReport] ga aylantirish.
class ShiftReportView {
  ShiftReportView(this.report);

  final PosShiftReport report;

  PosShiftSales get _sales => report.sales;
  PosShiftCash get _cash => report.cash;

  PosMoney get received => report.received;
  PosMoney get refunded => report.refunded;
  PosMoney get net => report.net;
  int get bills => report.bills;
  PosMoney get billsTotal => _sales.billsTotal;
  PosMoney get averageBill => _sales.averageBill;
  PosMoney get roomFee => _sales.roomFee;
  PosMoney get serviceCharge => _sales.serviceCharge;

  /// P6-34: sotuvdagi qadoq (`sales.packaging`).
  PosMoney get packaging => _sales.packaging;
  PosMoney get discount => report.discounts.amount.isZero
      ? _sales.discount
      : report.discounts.amount;
  int get voidsCount => report.voids.count;
  PosMoney get voidsAmount => report.voids.amount;
  int get refundsCount => report.refunds.count;

  /// To'lov turi → (soni, summa).
  List<({String tender, int count, PosMoney amount})> get byTender =>
      <({String tender, int count, PosMoney amount})>[
        for (final PosReportRow t in report.tenders)
          (tender: t.key, count: t.count, amount: t.amount),
      ];

  /// Karta turlari.
  List<({String type, PosMoney amount})> get cards =>
      <({String type, PosMoney amount})>[
        for (final PosReportRow t in report.cards)
          (type: t.key, amount: t.amount),
      ];

  List<({String channel, int orders, PosMoney amount})> get byChannel =>
      <({String channel, int orders, PosMoney amount})>[
        for (final PosReportRow t in report.byChannel)
          (channel: t.key, orders: t.count, amount: t.amount),
      ];

  List<({String name, PosMoney amount, PosMoney service})> get byWaiter =>
      <({String name, PosMoney amount, PosMoney service})>[
        for (final PosWaiterTotal t in report.byWaiter)
          (
            name: t.name ?? 'Ofitsiantsiz',
            amount: t.amount,
            service: t.serviceCharge,
          ),
      ];

  PosMoney get depositsTaken => report.deposits.taken.amount;
  PosMoney get depositsApplied => report.deposits.applied.amount;
  PosMoney get depositsRefunded => report.deposits.refunded.amount;

  PosMoney get creditSales => report.credit.sales.amount;
  PosMoney get creditRepayments => report.credit.repayments.amount;

  PosMoney get openingCash => _cash.opening;
  PosMoney get cashSales => _cash.sales;
  PosMoney get cashRefunds => _cash.refunds;
  PosMoney get cashIn => _cash.cashIn;
  PosMoney get cashOut => _cash.cashOut;
  PosMoney get wages => _cash.wages;
  PosMoney get purchases => _cash.purchases;
  PosMoney get cashDeposits => _cash.deposits;
  PosMoney get cashDepositRefunds => _cash.depositRefunds;
  PosMoney get cashRepayments => _cash.repayments;
  PosMoney get expectedCash => report.expectedCash;

  PosMoney _moved(String type, String category) => <PosMoney>[
    for (final PosCashMovement m in report.movements)
      if (m.type == type && m.category == category) m.amount,
  ].fold(PosMoney.zero, (PosMoney a, PosMoney b) => a + b);

  /// Wave L (finding 6): cash out that is no expense, told apart (read from the movements, so every server and every
  /// kept Z has it): handed to the owner, collected, given back to a courier.
  PosMoney get toOwner => _moved('cash_out', 'owner');
  PosMoney get collected => _moved('cash_out', 'collection');
  PosMoney get toCouriers => _moved('cash_out', 'courier');
  PosMoney get fromCouriers => _moved('cash_in', 'courier');

  /// The drawer line by line (screen, and the Z and X in print): opening + [drawerIn] − [drawerOut] = expected cash,
  /// added up by a person with a pencil. Zero lines are left out.
  List<ReportAmount> get drawerIn => _lines(<(String, PosMoney)>[
    ('Naqd sotuv', cashSales),
    ("Naqd qarz to'lovi", cashRepayments),
    ('Naqd bron zakladi', cashDeposits),
    ('Sertifikat sotuvi (naqd)', cashVouchers),
    ('Tadbir zakladi (naqd)', cashBanquets),
    ('Choy puli (naqd)', cashTips),
    ('Kuryer puli olindi', fromCouriers),
    ('Kirim', cashIn - fromCouriers),
  ]);

  List<ReportAmount> get drawerOut => _lines(<(String, PosMoney)>[
    ('Naqd qaytarish', cashRefunds),
    ('Bron zakladi qaytarildi', cashDepositRefunds),
    ('Tadbir qaytarish (naqd)', cashBanquetRefunds),
    ('Bozorlik', purchases),
    ('Ish haqi', wages),
    ('Choy puli berildi', tipPayouts),
    ('Boshqa chiqim', cashOut - toOwner - collected - toCouriers),
    ('Kuryer puli qaytarildi, xarajat emas', toCouriers),
    ('Restoran egasiga berildi, xarajat emas', toOwner),
    ('Inkassatsiya, xarajat emas', collected),
  ]);

  static List<ReportAmount> _lines(List<(String, PosMoney)> rows) =>
      <ReportAmount>[
        for (final (String label, PosMoney amount) in rows)
          if (!amount.isZero) ReportAmount(label, amount),
      ];

  /// P6-22: smenaning choy puli (tushum emas: savdodan alohida).
  PosTipsSummary get tips => report.tips;

  /// Kassadagi naqd choy puli (kutilgan naqdga qo'shiladi).
  PosMoney get cashTips => report.cashTips;

  /// Xodimga berilgan choy puli (`wage` / `tips` chiqimi; `wages` ga kirmaydi).
  PosMoney get tipPayouts => report.tipPayouts;

  /// Kassada xodimlarga berilmagan naqd choy puli (ko'pi bilan kassadagi naqd).
  PosMoney get cashTipsLeft {
    final PosMoney left = cashTips - tipPayouts;
    if (!left.isPositive) return PosMoney.zero;
    return left > expectedCash ? expectedCash : left;
  }

  /// P6-41: QR to'lovlar provayder bo'yicha (Click, Payme, UzQR, qo'lda — statik QR).
  List<ReportAmount> get qrProviderLines => <ReportAmount>[
    for (final PosQrProviderTotal p in report.qrProviders)
      if (p.count > 0 || p.amount.isPositive)
        ReportAmount(qrProviderLabel(p.provider), p.amount, count: p.count),
  ];

  /// S6: PIN'siz davom etilgan xodim olgan to'lovlar; 0 bo'lsa yoki kalit yo'q (eski Z) — ko'rsatilmaydi.
  PosReportTotal get continued => report.continued;

  /// Review L: "Onlayn buyurtma puli": of the takings above, not on top of them. No key (an older server or Z) or no
  /// such order: no line.
  List<ReportAmount> get onlineOrderLines {
    final PosReportTotal o = report.onlineOrders;
    return <ReportAmount>[
      if (o.count > 0) ...<ReportAmount>[
        ReportAmount('Onlayn buyurtma puli', o.amount, count: o.count),
        if (o.cash.isPositive) ReportAmount('  shundan naqd', o.cash),
      ],
    ];
  }

  /// Wave X: the lines that stand apart from the sales and the drawer, on screen and in print. Every key is optional
  /// (an older server or a Z kept before the audit fixes sends none): only what is there, with a count above 0.
  List<ReportAmount> get auditLines {
    final PosReportTotal lateRefunds = report.lateRefunds;
    final PosReportTotal pendingQr = report.pendingQrRefunds;
    final PosReportTotal free = report.complimentary;
    final PosReportTotal late = report.latePayments;
    return <ReportAmount>[
      if (lateRefunds.count > 0)
        ReportAmount(
          'Oldingi smenadan qaytarish',
          lateRefunds.amount,
          count: lateRefunds.count,
        ),
      // Review L (LH 4): which bill each one belongs to and when it was sold
      for (final PosLateRefund r in report.lateRefundItems)
        ReportAmount(
          '  ${r.number == null ? 'Schyotsiz' : '#${r.number}'}'
          '${r.saleDate == null ? '' : ' (${r.saleDate!.split('-').reversed.join('.')})'}',
          r.amount,
        ),
      if (pendingQr.count > 0)
        ReportAmount(
          'QR qaytarish kutilmoqda',
          pendingQr.amount,
          count: pendingQr.count,
        ),
      if (free.count > 0)
        ReportAmount(
          "To'lovsiz yopilgan (100%)",
          free.amount,
          count: free.count,
        ),
      if (late.count > 0) ...<ReportAmount>[
        ReportAmount("Kechikkan to'lovlar", late.amount, count: late.count),
        if (late.cash.isPositive) ReportAmount('  naqd', late.cash),
        if (late.tips.isPositive) ReportAmount('  naqd choy puli', late.tips),
      ],
      // Delivery stage 1: who carried orders themselves and was paid in cash at the door
      for (final ({String name, PosReportTotal total}) r
          in report.selfDeliveryCash)
        ReportAmount(
          'Yetkazishdan naqd: ${r.name}',
          r.total.amount,
          count: r.total.count,
        ),
    ];
  }

  /// The sales of the shift by their receipts: missing, marked by hand, given back before one was made. A key the server
  /// does not send, or one with nothing in it: no line.
  List<String> get receiptLines => _receiptLines((PosMoney m) => m.format());

  List<String> _receiptLines(String Function(PosMoney m) money) => <String>[
    for (final (String label, PosReportTotal t) in <(String, PosReportTotal)>[
      ('Cheki chiqmagan sotuvlar', report.unreceipted.sales),
      ('Cheki chiqmagan qaytarishlar', report.unreceipted.refunds),
      ("Qo'lda belgilangan", report.manualReceipts),
      ('Chek chiqmasdan qaytarilgan', report.refundedWithoutReceipt),
    ])
      if (t.count > 0)
        // No sum: an earlier shift took the money
        '$label: ${t.count} ta${t.amount.isPositive ? ', ${money(t.amount)}' : ''}',
  ];

  /// Wave X: what the cashier should know about [auditLines] (never a refusal: the Z closes all the same).
  List<String> get auditNotes {
    final PosReportTotal pendingQr = report.pendingQrRefunds;
    return <String>[
      if (pendingQr.count > 0)
        "QR qaytarish (${pendingQr.count} ta, ${pendingQr.amount.format()}) hali to'lov tizimi javobini kutmoqda: "
            "tasdiqlangach keyingi smena hisobotida ko'rinadi.",
      if (report.latePayments.count > 0)
        "Kechikkan to'lovlar: oldingi smenada internetsiz olingan pul. Savdo, to'lov turlari va kassadagi naqd "
            "hisobiga kirmaydi.",
      if (report.selfDeliveryCash.isNotEmpty)
        'Yetkazishdan naqd: yetkazgan xodimdagi pul. Kassa hisobiga kirmagan.',
    ];
  }

  /// P6-43: smenadagi sertifikatlar.
  PosShiftVouchers get vouchers => report.vouchers;

  /// Sotilgan (bo'nak — sotuvga kirmaydi; to'lov turi bo'yicha) va schyotlarda ishlatilgan sertifikatlar.
  List<ReportAmount> get voucherLines {
    final PosShiftVouchers v = vouchers;
    if (v.isEmpty) return const <ReportAmount>[];
    return <ReportAmount>[
      ReportAmount("Sotildi (tushum emas)", v.soldAmount, count: v.soldCount),
      if (v.soldCash.isPositive) ReportAmount('  naqd', v.soldCash),
      if (v.soldCard.isPositive) ReportAmount('  karta', v.soldCard),
      if (v.soldQr.isPositive) ReportAmount('  QR', v.soldQr),
      ReportAmount(
        'Schyotlarda ishlatildi',
        v.redeemedAmount,
        count: v.redeemedCount,
      ),
    ];
  }

  /// Kassadagi naqd sertifikat puli (`cash.vouchers`; kutilgan naqdga kiradi).
  PosMoney get cashVouchers =>
      vouchers.drawerCash.isPositive ? vouchers.drawerCash : vouchers.soldCash;

  /// P6-53: smenadagi tadbir avanslari (bo'nak — sotuvga kirmaydi) va bekor qilingan tadbirlar qaytarishlari.
  PosShiftBanquets get banquets => report.banquets;

  /// Olingan (to'lov turi bo'yicha) va qaytarilgan tadbir pullari.
  List<ReportAmount> get banquetLines {
    final PosShiftBanquets b = banquets;
    if (b.isEmpty) return const <ReportAmount>[];
    return <ReportAmount>[
      ReportAmount("Olindi (zaklad)", b.takenAmount, count: b.takenCount),
      if (b.takenCash.isPositive) ReportAmount('  naqd', b.takenCash),
      if (b.takenCard.isPositive) ReportAmount('  karta', b.takenCard),
      if (b.takenQr.isPositive) ReportAmount('  QR', b.takenQr),
      if (b.refundedCount > 0)
        ReportAmount('Qaytarildi', b.refundedAmount, count: b.refundedCount),
      if (b.refundedCash.isPositive) ReportAmount('  naqd', b.refundedCash),
    ];
  }

  /// Kassaga tushgan naqd tadbir avansi (`cash.banquets`; kutilgan naqdga kiradi).
  PosMoney get cashBanquets =>
      banquets.drawerCash.isPositive ? banquets.drawerCash : banquets.takenCash;

  /// Kassadan qaytarilgan naqd (`cash.banquet_refunds`; kutilgan naqddan ayiriladi).
  PosMoney get cashBanquetRefunds => banquets.drawerRefunds.isPositive
      ? banquets.drawerRefunds
      : banquets.refundedCash;

  /// X/Z dagi choy puli qatorlari (chop etish va ekran uchun).
  List<ReportAmount> get tipLines {
    final PosTipsSummary t = tips;
    if (t.count == 0 && !t.amount.isPositive && !tipPayouts.isPositive) {
      return const <ReportAmount>[];
    }
    return <ReportAmount>[
      ReportAmount('Jami', t.amount, count: t.count),
      for (final MapEntry<String, PosMoney> m in t.byMethod.entries)
        if (m.value.isPositive) ReportAmount(tenderLabel(m.key), m.value),
      if (t.personal.isPositive) ReportAmount('Shaxsiy', t.personal),
      if (t.pool.isPositive) ReportAmount('Umumiy choy puli', t.pool),
      if (t.unassigned.isPositive)
        ReportAmount('Biriktirilmagan', t.unassigned),
      for (final PosTipStaffTotal s in t.byStaff)
        if (s.amount.isPositive)
          ReportAmount('  ${s.name ?? 'Xodim #${s.staffId}'}', s.amount),
      if (!t.corrections.isZero) ReportAmount('Tuzatishlar', t.corrections),
      if (tipPayouts.isPositive) ReportAmount('Xodimlarga berildi', tipPayouts),
    ];
  }

  /// `pos_core` hujjati (chop etish uchun). [counted] va [denominations] — Z uchun. K2-P: [courierLines] — the couriers'
  /// block, when it has come by the time of printing (apart from the sales and the drawer).
  ShiftReport toDocument({
    required ShiftReportKind kind,
    required ReceiptHeader header,
    required PosShift shift,
    required DateTime printedAt,
    PosMoney? counted,
    Map<int, int>? denominations,
    int fiscalPending = 0,
    int openOrders = 0,
    List<ReportAmount> courierLines = const <ReportAmount>[],
  }) {
    final DateTime? business = shift.businessDate == null
        ? null
        : DateTime.tryParse(shift.businessDate!);
    return ShiftReport(
      kind: kind,
      header: header,
      shiftNumber: shift.zNumber != null
          ? 'Z-${shift.zNumber}'
          : shift.uuid.substring(0, 8),
      printedAt: printedAt.toStoreTime(),
      openedAt: (shift.openedAt ?? printedAt).toStoreTime(),
      openedBy: shift.openedBy?.name,
      closedAt: shift.closedAt?.toStoreTime(),
      closedBy: shift.closedBy?.name,
      businessDate: business,
      receiptsCount: bills,
      sales: billsTotal,
      refunds: refunded,
      discounts: discount,
      serviceCharges: serviceCharge,
      roomFees: roomFee,
      packaging: packaging,
      tenders: <ReportAmount>[
        for (final ({String tender, int count, PosMoney amount}) t in byTender)
          if (t.count > 0 || t.amount.isPositive)
            ReportAmount(tenderLabel(t.tender), t.amount, count: t.count),
      ],
      advancesReceived: depositsTaken,
      advancesApplied: depositsApplied,
      creditSales: creditSales,
      creditRepayments: creditRepayments,
      openingCash: openingCash,
      cashSales: cashSales,
      cashRefunds: PosMoney.zero,
      // Wave L (finding 6): every other line of the drawer on its own (debts returned, advances, tips, the owner's money)
      cashIn: <ReportAmount>[
        for (final ReportAmount a in drawerIn)
          if (a.label != 'Naqd sotuv') a,
      ],
      cashOut: drawerOut,
      tips: tipLines,
      vouchers: voucherLines,
      banquets: banquetLines,
      qrProviders: qrProviderLines,
      continued: continued.count > 0
          ? ReportAmount("To'lovlar", continued.amount, count: continued.count)
          : null,
      countedCash: counted,
      denominations: <CashDenomination>[
        if (denominations != null)
          for (final MapEntry<int, int> e in denominations.entries)
            if (e.value > 0) CashDenomination(e.key, e.value),
      ],
      onlineOrders: onlineOrderLines,
      extras: <ReportAmount>[...auditLines, ...courierLines],
      warnings: <String>[..._receiptLines(paperMoney), ...auditNotes],
      voidedItems: voidsCount,
      voidedAmount: voidsAmount,
      fiscalPending: fiscalPending,
      openOrders: openOrders,
    );
  }
}

/// Kassa harakati turi va kategoriyalari (docs/API.md): ekrandagi nom.
const Map<PosCashMovementType, Map<String, String>> movementCategories =
    <PosCashMovementType, Map<String, String>>{
      PosCashMovementType.purchase: <String, String>{
        'bazaar': 'Bozorlik',
        'meat': "Go'sht",
        'bread': 'Non',
        'supplies': "Xo'jalik mollari",
        'other': 'Boshqa',
      },
      PosCashMovementType.wage: <String, String>{
        'daily_wage': 'Kunlik ish haqi',
        'advance': 'Avans (xodimga)',
        'bonus': 'Mukofot',
      },
      PosCashMovementType.cashOut: <String, String>{
        'collection': 'Inkassatsiya',
        'owner': 'Restoran egasiga berildi',
        'supplies': "Xo'jalik",
        'utilities': 'Kommunal',
        'other': 'Boshqa',
      },
      PosCashMovementType.cashIn: <String, String>{
        'change_fund': 'Maydalash puli',
        'owner': 'Restoran egasidan',
        'other': 'Boshqa',
      },
    };

/// Faqat hisobotda ko'rinadigan kategoriyalar (qo'lda chiqim ro'yxatida yo'q): P6-22 choy pulini berish (shift
/// ekranidagi "Choy pulini berish" yozadi), P6-23 ish haqi hisob-kitobi (panel yozadi).
const Map<String, String> reportOnlyCategories = <String, String>{
  'tips': 'Choy puli',
  'payroll': 'Ish haqi (hisob-kitob)',
  // K2: written by "Kuryerdan pul qabul qilish" and "Kuryerga qaytarish" only
  'courier': 'Kuryer puli',
  // L wave: written by "Mijozga qaytariladigan pul" only
  'order_refund': 'Mijozga pul qaytarildi',
};

/// Harakat nomi: "Bozorlik · Go'sht".
String movementLabel(PosCashMovement m) {
  final PosCashMovementType? type = PosCashMovementType.values
      .where((PosCashMovementType t) => t.wire == m.type)
      .firstOrNull;
  final String base = switch (m.type) {
    'opening' => "Boshlang'ich naqd",
    'sale' => 'Sotuv',
    'refund' => 'Qaytarish',
    _ => type?.label ?? m.type,
  };
  final String? cat = type == null
      ? null
      : movementCategories[type]?[m.category] ??
            reportOnlyCategories[m.category];
  return cat == null || cat == base ? base : '$base · $cat';
}

/// Pul kassaga kiradimi.
bool movementIn(PosCashMovement m) =>
    m.type == 'opening' || m.type == 'sale' || m.type == 'cash_in';

/// Kupyuralar (so'm): 200 000 dan 100 gacha.
const List<int> uzsDenominations = <int>[
  200000,
  100000,
  50000,
  20000,
  10000,
  5000,
  2000,
  1000,
  500,
  200,
  100,
];
