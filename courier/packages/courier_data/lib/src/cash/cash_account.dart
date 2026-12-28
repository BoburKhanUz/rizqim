import '../models/enums.dart' show Coded;
import '../models/json.dart';
import '../models/me.dart' show CashSummary;

/// What a line of the courier's cash account is for (`courier_cash_entries.type`). The list may grow: a new type is
/// [unknown] and is shown by its sum and time.
enum CashEntryType implements Coded {
  /// Taken from a customer (+).
  collected('collected'),

  /// Given to the store, also before the pick-up (-).
  handover('handover'),

  /// Paid back to the courier (+).
  payout('payout'),

  /// The courier's own pay, kept out of the cash (-).
  feeKept('fee_kept'),

  /// Food that never came back (+).
  goodsLost('goods_lost'),

  /// Missing money the store let go (-).
  shortage('shortage'),

  /// The customer paid the store without cash (-).
  nonCash('non_cash'),
  adjustment('adjustment'),
  unknown('');

  const CashEntryType(this.code);

  @override
  final String code;

  static CashEntryType parse(Object? raw) => values.firstWhere(
    (CashEntryType t) => t.code == raw,
    orElse: () => unknown,
  );
}

/// One line of the account. It never changes and never goes: a mistake is put right by another line.
class CashEntry {
  const CashEntry({
    required this.uuid,
    required this.type,
    required this.typeCode,
    required this.amount,
    required this.balanceAfter,
    required this.orderCode,
    required this.note,
    required this.createdAt,
  });

  factory CashEntry.fromJson(Json j) => CashEntry(
    uuid: stringOf(j['uuid']) ?? '',
    type: CashEntryType.parse(j['type']),
    typeCode: stringOf(j['type']) ?? '',
    amount: moneyOf(j['amount']) ?? '0.00',
    balanceAfter: moneyOf(j['balance_after']) ?? '0.00',
    orderCode: stringOf(j['order_code']),
    note: stringOf(j['note']),
    createdAt: timeOf(j['created_at']),
  );

  final String uuid;
  final CashEntryType type;
  final String typeCode;

  /// Signed: above zero the courier owes the store more after it, below zero less.
  final String amount;
  final String balanceAfter;
  final String? orderCode;
  final String? note;
  final DateTime? createdAt;
}

/// `GET /courier/cash` (fixture `courier.cash`): the numbers of now and a page of lines, newest first.
class CashAccountPage {
  const CashAccountPage({
    required this.summary,
    required this.maxPayout,
    required this.entries,
    required this.nextCursor,
  });

  factory CashAccountPage.fromJson(Json j) => CashAccountPage(
    summary: CashSummary.fromJson(j),
    maxPayout: moneyOf(j['max_payout']) ?? '0.00',
    entries: <CashEntry>[
      for (final Json e in jsonListOf(j['entries'])) CashEntry.fromJson(e),
    ],
    nextCursor: stringOf(j['next_cursor']),
  );

  final CashSummary summary;

  /// What the store may pay back now.
  final String maxPayout;
  final List<CashEntry> entries;
  final String? nextCursor;
}
