import '../models/delivery.dart';
import '../models/enums.dart';
import '../models/json.dart';
import '../queue/courier_action_queue.dart';

/// What the delivery looks like once a waiting action is applied: the screen shows this until the server answers, then
/// the server's delivery replaces it (or, when the op is rejected, the delivery falls back to the server's state and
/// the action shows up as an issue). Follows the transitions of docs/PHASE7_PLAN.md 5.2; an action that does not
/// apply to the state changes nothing here (the server decides).
Delivery applyOptimistic(
  Delivery d,
  QueuedAction a, {
  required Duration? skew,
  required int failReturnAfterS,
}) {
  // On the way to another courier: this one's actions are refused by the server
  if (d.isHandingOver) return d;
  final Json j = jsonCopy(d.raw)! as Json;
  final Json times = jsonOf(j['times']) ?? <String, Object?>{};
  final Json flags = jsonOf(j['flags']) ?? <String, Object?>{};
  j['times'] = times;
  j['flags'] = flags;
  final DateTime atTime = a.occurredAtServer(skew);
  final String at = isoUtc(atTime);
  final DeliveryState s = d.state;
  var changed = true;
  switch (a.type) {
    case CourierOpType.pickedUp:
      if (s == DeliveryState.offered || s == DeliveryState.accepted) {
        j['state'] = DeliveryState.pickedUp.code;
        j['offer_expires_at'] = null;
        times['accepted_at'] ??= at;
        times['picked_up_at'] = at;
      } else if (s.isPickedUp && d.flags.handoverPending) {
        flags['handover_pending'] = false;
        j['handover'] = null;
      } else {
        changed = false;
      }
    case CourierOpType.arrived:
      if (s == DeliveryState.pickedUp) {
        j['state'] = DeliveryState.atCustomer.code;
        times['arrived_at'] = at;
      } else {
        changed = false;
      }
    case CourierOpType.delivered:
      if (!s.isFinal && s != DeliveryState.released) {
        j['state'] = DeliveryState.delivered.code;
        j['offer_expires_at'] = null;
        times['accepted_at'] ??= at;
        times['picked_up_at'] ??= at;
        times['completed_at'] = at;
        times['ended_at'] = at;
        flags['handover_pending'] = false;
        j['handover'] = null;
      } else {
        changed = false;
      }
    case CourierOpType.failed:
      if (s == DeliveryState.atCustomer ||
          (s == DeliveryState.pickedUp &&
              a.payload['reason'] == 'wrong_address')) {
        j['state'] = DeliveryState.failed.code;
        j['fail'] = <String, Object?>{
          'reason': a.payload['reason'],
          'note': a.payload['note'],
          'failed_at': at,
          'can_return_at': isoUtc(
            atTime.add(Duration(seconds: failReturnAfterS)),
          ),
        };
      } else {
        changed = false;
      }
    case CourierOpType.returned:
      if (s == DeliveryState.failed && d.times.returnedAt == null) {
        times['returned_at'] = at;
      } else if (d.mustReturnFood) {
        times['returned_at'] = at;
        flags['return_pending'] = false;
      } else {
        changed = false;
      }
    case CourierOpType.unknown:
      changed = false;
  }
  return changed ? Delivery.fromJson(j) : d;
}
