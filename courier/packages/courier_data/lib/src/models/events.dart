import 'enums.dart';
import 'json.dart';

/// An event of `private-courier.{userId}` (docs/PHASE7_PLAN.md 7.4, fixtures `event.*`). Ids and state only: the app
/// reads the list again on every one, so a repeated or late event can never write an old state into the store.
sealed class CourierLiveEvent {
  const CourierLiveEvent(this.name);

  /// The event's name on the wire.
  final String name;

  /// The one place live events are read. Never throws; an event this build does not know is [UnknownLiveEvent]
  /// (still a reason to read again).
  static CourierLiveEvent parse(String name, Object? data) {
    final Json j = jsonOf(data) ?? const <String, Object?>{};
    switch (name) {
      case 'delivery.offered':
        return DeliveryOfferedEvent(
          deliveryUuid: stringOf(j['delivery_uuid']) ?? '',
          orderUuid: stringOf(j['order_uuid']),
          expiresAt: timeOf(j['expires_at']),
        );
      case 'delivery.updated':
      case 'delivery.released':
        return DeliveryChangedEvent(
          name,
          deliveryUuid: stringOf(j['delivery_uuid']) ?? '',
          state: DeliveryState.parse(j['state']),
          version: intOf(j['version']),
          released: name == 'delivery.released',
        );
      case 'courier.shift_changed':
        return ShiftChangedEvent(
          courierId: intOf(j['courier_id']),
          state: ShiftState.parse(j['state']),
        );
      case 'courier.cash_changed':
        return CashChangedEvent(courierId: intOf(j['courier_id']));
      default:
        return UnknownLiveEvent(name);
    }
  }
}

class DeliveryOfferedEvent extends CourierLiveEvent {
  const DeliveryOfferedEvent({
    required this.deliveryUuid,
    required this.orderUuid,
    required this.expiresAt,
  }) : super('delivery.offered');

  final String deliveryUuid;
  final String? orderUuid;
  final DateTime? expiresAt;
}

class DeliveryChangedEvent extends CourierLiveEvent {
  const DeliveryChangedEvent(
    super.name, {
    required this.deliveryUuid,
    required this.state,
    required this.version,
    required this.released,
  });

  final String deliveryUuid;
  final DeliveryState state;
  final int? version;

  /// `delivery.released`: taken from this courier.
  final bool released;
}

class ShiftChangedEvent extends CourierLiveEvent {
  const ShiftChangedEvent({required this.courierId, required this.state})
    : super('courier.shift_changed');

  final int? courierId;
  final ShiftState state;
}

class CashChangedEvent extends CourierLiveEvent {
  const CashChangedEvent({required this.courierId})
    : super('courier.cash_changed');

  final int? courierId;
}

class UnknownLiveEvent extends CourierLiveEvent {
  const UnknownLiveEvent(super.name);
}
