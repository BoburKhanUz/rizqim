import 'dart:math' show max;

import '../models/delivery.dart';
import '../models/enums.dart';
import '../models/me.dart';
import 'amount.dart';

/// The food is not this courier's yet: before the pick-up, or on the way from another courier who has not handed it
/// over.
bool awaitsPickup(Delivery d) =>
    !d.isHandingOver &&
    (d.state == DeliveryState.offered ||
        d.state == DeliveryState.accepted ||
        (d.state.isPickedUp && d.flags.handoverPending));

/// What the food of [d] counts for in the courier's hands, in tiyin (S of docs/PHASE7_PLAN.md 5.4): the cash the store
/// will want for it. 0: nothing is collected at the door.
int cashWorth(Delivery d, PayMode payMode) => max(
  0,
  tiyinOf(d.payment.cashToCollect) -
      (payMode == PayMode.deliveryFee ? tiyinOf(d.payment.deliveryFee) : 0),
);

/// What the courier pays at the till before [d] is theirs, in tiyin, as far as the phone knows.
///
/// The server's own figure (`payment.due_at_pickup`) is the base. It does not know yet of the food that was picked up
/// without a connection: [waiting] is what that counts for, and it uses up the limit first. The server has the last
/// word at the pick-up.
int dueAtPickup(
  Delivery d, {
  required CashSummary cash,
  required PayMode payMode,
  int waiting = 0,
}) {
  final int worth = cashWorth(d, payMode);
  if (worth == 0 || !awaitsPickup(d)) return 0;
  final int told = tiyinOf(d.payment.dueAtPickup);
  if (told > 0) return told + waiting;
  final int over =
      tiyinOf(cash.balance) + tiyinOf(cash.held) + worth - tiyinOf(cash.limit);
  // Over the limit and yet nothing due: the server does not ask this courier. Otherwise that much is still free
  return over > 0 ? 0 : max(0, over + waiting);
}
