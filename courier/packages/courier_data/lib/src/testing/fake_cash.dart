import 'dart:math' show max, min;

import '../cash/amount.dart';
import '../models/json.dart';

/// One courier's cash account on the fake server (docs/PHASE7_PLAN.md 5.3 and 5.4), in tiyin. An account without
/// it ([FakeCourierAccount.cash] is `null`) is a store whose server keeps no cash: `me.cash` is `null`, nothing is due and
/// the pages answer 501.
class FakeCash {
  FakeCash({String limit = '0.00'}) : limit = tiyinOf(limit);

  int limit;

  /// Above zero: the courier owes the store.
  int balance = 0;

  /// The lines, oldest first, in the shape of the fixture `courier.cash`.
  final List<Json> entries = <Json>[];

  /// The orders (`uuid`) that left over the limit without a connection: an `over_limit` issue for the staff each.
  final List<String> overLimit = <String>[];

  void book(
    String type,
    int amount, {
    required String uuid,
    required DateTime at,
    String? orderCode,
    String? orderUuid,
    String? note,
  }) {
    balance += amount;
    entries.add(<String, Object?>{
      'uuid': uuid,
      'type': type,
      'amount': amountOf(amount),
      'balance_after': amountOf(balance),
      'order_code': orderCode,
      'order_uuid': orderUuid,
      'note': note,
      'created_at': isoUtc(at),
    });
  }

  /// What may be paid back now; [held]: the food in the courier's hands.
  int maxPayout(int held) => max(0, min(-balance, limit - balance - held));

  Json summary(int held) => <String, Object?>{
    'balance': amountOf(balance),
    'held': amountOf(held),
    'limit': amountOf(limit),
  };
}
