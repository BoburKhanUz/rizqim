import '../models/json.dart';

/// A day with at least one delivery.
class EarningsDay {
  const EarningsDay({
    required this.date,
    required this.deliveries,
    required this.amount,
  });

  factory EarningsDay.fromJson(Json j) => EarningsDay(
    date: stringOf(j['date']) ?? '',
    deliveries: intOf(j['deliveries']) ?? 0,
    amount: moneyOf(j['amount']) ?? '0.00',
  );

  /// `YYYY-MM-DD` in the store's zone.
  final String date;
  final int deliveries;
  final String amount;
}

/// `GET /courier/earnings` (fixture `courier.earnings`).
class Earnings {
  const Earnings({
    required this.total,
    required this.deliveries,
    required this.cashCollected,
    required this.days,
    this.paid,
    this.unpaid,
  });

  factory Earnings.fromJson(Json j) => Earnings(
    total: moneyOf(j['total']) ?? '0.00',
    deliveries: intOf(j['deliveries']) ?? 0,
    cashCollected: moneyOf(j['cash_collected']) ?? '0.00',
    days: <EarningsDay>[
      for (final Json d in jsonListOf(j['days'])) EarningsDay.fromJson(d),
    ],
    paid: moneyOf(j['paid']),
    unpaid: moneyOf(j['unpaid']),
  );

  final String total;
  final int deliveries;
  final String cashCollected;

  /// Oldest first.
  final List<EarningsDay> days;

  /// What RIZQIM has transferred to its courier for these days, and what it has not yet (fixture `fleet.earnings`).
  /// `null`: a store's own courier, or a server that does not say.
  final String? paid;
  final String? unpaid;
}

/// What the open shift has brought so far, added up from the history.
class ShiftEarnings {
  const ShiftEarnings({required this.total, required this.deliveries});

  final String total;
  final int deliveries;
}
