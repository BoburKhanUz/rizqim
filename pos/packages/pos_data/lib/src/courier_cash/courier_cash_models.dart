import 'package:pos_core/pos_core.dart';

import '../json.dart';

/// K2-P: one courier's money at the till (`GET /pos/courier-cash`, docs/PHASE7_K2_PLAN.md 2).
///
/// [balance] is signed: above zero the courier owes the store, below zero the store owes the courier.
class PosCourierAccount {
  const PosCourierAccount({
    required this.courierId,
    required this.name,
    this.active = true,
    this.balance = PosMoney.zero,
    this.held = PosMoney.zero,
    this.limit = PosMoney.zero,
    this.limitOwn = false,
    this.maxReceivable = PosMoney.zero,
    this.maxPayout = PosMoney.zero,
    this.dueOrders = const <PosCourierDueOrder>[],
  });

  factory PosCourierAccount.fromJson(PosJson j) {
    final PosJson courier = j.obj('courier');
    return PosCourierAccount(
      courierId: courier.integer('id'),
      name: courier.str('name'),
      active: courier.boolean('active', fallback: true),
      balance: j.money('balance'),
      held: j.money('held'),
      limit: j.money('limit'),
      limitOwn: j.boolean('limit_own'),
      maxReceivable: j.money('max_receivable'),
      maxPayout: j.money('max_payout'),
      dueOrders: j.objects('due_orders', PosCourierDueOrder.fromJson),
    );
  }

  final int courierId;
  final String name;

  /// `false`: left or blocked, still listed while there is money on the account.
  final bool active;
  final PosMoney balance;

  /// Goods in the courier's hands (not cash).
  final PosMoney held;
  final PosMoney limit;

  /// The limit is this courier's own, not the store's.
  final bool limitOwn;

  /// The most the till may take from the courier now: food they carry or are about to is part of it, so it is not what
  /// they owe ([toHandOver]).
  final PosMoney maxReceivable;

  /// The most the till may give back to the courier now.
  final PosMoney maxPayout;

  /// Orders the courier pays for before picking them up.
  final List<PosCourierDueOrder> dueOrders;

  /// What the courier owes the store; zero when the store owes them.
  PosMoney get debt => balance.isPositive ? balance : PosMoney.zero;

  /// What [order] asks for on top of the [debt]. The server counts an open debt into the `due` of every order
  /// (balance + held + goods - limit), so the two are not simply added up.
  PosMoney dueBeyondDebt(PosCourierDueOrder order) =>
      order.due > debt ? order.due - debt : PosMoney.zero;

  /// What the courier has to hand over now to take everything that waits for them. [maxReceivable] is balance + food in
  /// hand + food that waits, so what of it is over the [limit] is the server's own reckoning for all of it at once; the
  /// `due` of single orders does not add up to it, for each has the whole balance and the whole limit in it. Never less
  /// than the [debt]; with nothing to be paid for, the debt alone.
  PosMoney get toHandOver {
    final PosMoney all = maxReceivable - limit;
    return dueOrders.isEmpty || all < debt ? debt : all;
  }
}

/// An order whose money the courier hands over before the pickup.
class PosCourierDueOrder {
  const PosCourierDueOrder({
    required this.orderCode,
    required this.due,
    this.deliveryUuid,
  });

  factory PosCourierDueOrder.fromJson(PosJson j) => PosCourierDueOrder(
    orderCode: j.str('order_code'),
    due: j.money('due'),
    deliveryUuid: j.strOrNull('delivery_uuid'),
  );

  final String orderCode;
  final PosMoney due;
  final String? deliveryUuid;
}

/// The answer to a receive or a payout: what was written.
class PosCourierHandover {
  const PosCourierHandover({
    required this.uuid,
    this.cashMovementUuid,
    this.balance,
    this.held,
  });

  factory PosCourierHandover.fromJson(PosJson j) => PosCourierHandover(
    uuid: j.str('handover_uuid'),
    cashMovementUuid: j.strOrNull('cash_movement_uuid'),
    balance: j.moneyOrNull('balance'),
    held: j.moneyOrNull('held'),
  );

  final String uuid;

  /// The shift's cash movement (`cash_in` / `cash_out`, category `courier`).
  final String? cashMovementUuid;

  /// The courier's balance after it.
  final PosMoney? balance;

  /// Receive only.
  final PosMoney? held;
}

/// The couriers' block beside a shift's X or Z (`GET /pos/shifts/{uuid}/courier-cash`): information only, never part of
/// the report's own numbers.
class PosShiftCourierCash {
  const PosShiftCourierCash({
    this.received = PosMoney.zero,
    this.paidOut = PosMoney.zero,
    this.prepaidUndelivered = PosMoney.zero,
    this.outstanding = const <PosCourierOutstanding>[],
  });

  factory PosShiftCourierCash.fromJson(PosJson j) => PosShiftCourierCash(
    received: j.money('received'),
    paidOut: j.money('paid_out'),
    prepaidUndelivered: j.money('prepaid_undelivered'),
    outstanding: j.objects('outstanding', PosCourierOutstanding.fromJson),
  );

  /// Taken from couriers in this shift.
  final PosMoney received;

  /// Given back to couriers in this shift.
  final PosMoney paidOut;

  /// Paid by couriers for orders that are not delivered yet.
  final PosMoney prepaidUndelivered;

  /// Couriers whose account is not zero.
  final List<PosCourierOutstanding> outstanding;

  bool get isEmpty =>
      received.isZero &&
      paidOut.isZero &&
      prepaidUndelivered.isZero &&
      outstanding.isEmpty;
}

class PosCourierOutstanding {
  const PosCourierOutstanding({
    required this.courierId,
    required this.name,
    required this.balance,
  });

  factory PosCourierOutstanding.fromJson(PosJson j) {
    final PosJson courier = j.obj('courier');
    return PosCourierOutstanding(
      courierId: courier.integer('id'),
      name: courier.str('name'),
      balance: j.money('balance'),
    );
  }

  final int courierId;
  final String name;

  /// Signed, as [PosCourierAccount.balance].
  final PosMoney balance;
}
