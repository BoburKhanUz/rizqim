/// The contract's code lists (backend `App\Domain\Courier\Enums`). Every list has `unknown`: a value a newer server
/// adds is read as that, never thrown on; the raw code stays in the model next to the enum (`stateCode`, ...).
library;

/// An enum with the API's code.
abstract interface class Coded {
  String get code;
}

T _parse<T extends Coded>(List<T> values, Object? raw, T unknown) {
  if (raw is String) {
    for (final T v in values) {
      if (v.code == raw) return v;
    }
  }
  return unknown;
}

enum DeliveryState implements Coded {
  offered('offered'),
  accepted('accepted'),
  pickedUp('picked_up'),
  atCustomer('at_customer'),
  failed('failed'),
  delivered('delivered'),
  canceled('canceled'),
  released('released'),
  unknown('');

  const DeliveryState(this.code);

  @override
  final String code;

  static DeliveryState parse(Object? raw) => _parse(values, raw, unknown);

  /// `delivered` and `canceled` never change again (docs/PHASE7_PLAN.md 5.2).
  bool get isFinal => this == delivered || this == canceled;

  /// The food left the store with this courier.
  bool get isPickedUp =>
      this == pickedUp || this == atCustomer || this == failed;
}

enum ShiftState implements Coded {
  open('open'),
  ended('ended'),
  unknown('');

  const ShiftState(this.code);

  @override
  final String code;

  static ShiftState parse(Object? raw) => _parse(values, raw, unknown);
}

enum OfferMode implements Coded {
  assign('assign'),
  offer('offer'),
  unknown('');

  const OfferMode(this.code);

  @override
  final String code;

  static OfferMode parse(Object? raw) => _parse(values, raw, unknown);
}

enum ConfirmationMode implements Coded {
  none('none'),
  byCode('code'),

  /// A mode this build does not know: screens treat it as "ask the store" and never as `none`.
  unknown('');

  const ConfirmationMode(this.code);

  @override
  final String code;

  static ConfirmationMode parse(Object? raw) => _parse(values, raw, unknown);
}

/// The ops of `POST /courier/sync`.
enum CourierOpType implements Coded {
  pickedUp('picked_up'),
  arrived('arrived'),
  delivered('delivered'),
  failed('failed'),
  returned('returned'),

  /// Only ever read from a journal a newer build wrote; such an op is kept and sent as it is.
  unknown('');

  const CourierOpType(this.code);

  @override
  final String code;

  static CourierOpType parse(Object? raw) => _parse(values, raw, unknown);
}

enum SyncStatus implements Coded {
  applied('applied'),
  duplicate('duplicate'),
  rejected('rejected'),
  retry('retry'),
  unknown('');

  const SyncStatus(this.code);

  @override
  final String code;

  static SyncStatus parse(Object? raw) => _parse(values, raw, unknown);

  /// `duplicate` reads as done.
  bool get isDone => this == applied || this == duplicate;
}

/// Why an op was rejected (final for that `op_id`).
enum SyncRejectReason implements Coded {
  notAssigned('not_assigned'),
  orderCanceled('order_canceled'),
  notReady('not_ready'),
  invalidState('invalid_state'),
  tooOld('too_old'),
  cashLimit('cash_limit'),
  confirmationRequired('confirmation_required'),
  codeInvalid('code_invalid'),
  codeLocked('code_locked'),
  cashRequired('cash_required'),
  waitRequired('wait_required'),

  /// The app's own: the server refused the op's shape (422) when it was sent alone.
  validation('validation'),

  /// The app's own: the server answered a status this build does not know, three times in a row.
  unknownStatus('unknown_status'),
  unknown('');

  const SyncRejectReason(this.code);

  @override
  final String code;

  static SyncRejectReason parse(Object? raw) => _parse(values, raw, unknown);

  /// The courier may press again (the app then makes a NEW `op_id`, docs/PHASE7_PLAN.md 7.2): the refusal can pass
  /// later or after the courier corrects the input.
  bool get canTryAgain => const <SyncRejectReason>{
    notReady,
    cashLimit,
    waitRequired,
    codeInvalid,
    confirmationRequired,
    cashRequired,
  }.contains(this);
}

/// `data.reason` of an HTTP refusal on a courier route.
enum RefusalReason implements Coded {
  // shift/start
  shiftOnOtherDevice('shift_on_other_device'),
  notificationsRequired('notifications_required'),
  trackingRequired('tracking_required'),
  appOutdated('app_outdated'),

  /// The same person's shift under their other account is open: a RIZQIM courier's at a store, or the other way round.
  storeShiftOpen('store_shift_open'),
  fleetShiftOpen('fleet_shift_open'),
  // shift/end
  activeDeliveries('active_deliveries'),
  cashInHand('cash_in_hand'),
  // accept, decline
  offerExpired('offer_expired'),
  notAssigned('not_assigned'),
  declineDisabled('decline_disabled'),
  alreadyPickedUp('already_picked_up'),
  // deliveries/{uuid}
  notFound('not_found'),
  // sync
  deviceMismatch('device_mismatch'),

  /// The body names another device than the token's: sign in again (the queue stays).
  deviceInvalid('device_invalid'),
  // every route
  courierAppOff('courier_app_off'),
  notCourier('not_courier'),

  /// RIZQIM has not approved its courier yet.
  fleetNotApproved('fleet_not_approved'),
  idempotencyKeyRequired('idempotency_key_required'),
  validation('validation'),
  notImplemented('not_implemented'),
  unknown('');

  const RefusalReason(this.code);

  @override
  final String code;

  static RefusalReason parse(Object? raw) => _parse(values, raw, unknown);
}

enum ShiftEndReason implements Coded {
  manual('manual'),
  forced('forced'),
  stale('stale'),
  max('max'),
  signedOut('signed_out'),
  unknown('');

  const ShiftEndReason(this.code);

  @override
  final String code;

  static ShiftEndReason parse(Object? raw) => _parse(values, raw, unknown);
}

enum EndShiftWithCash implements Coded {
  warn('warn'),
  block('block'),
  unknown('');

  const EndShiftWithCash(this.code);

  @override
  final String code;

  static EndShiftWithCash parse(Object? raw) => _parse(values, raw, unknown);
}

enum PayMode implements Coded {
  none('none'),
  perDelivery('per_delivery'),
  deliveryFee('delivery_fee'),
  unknown('');

  const PayMode(this.code);

  @override
  final String code;

  static PayMode parse(Object? raw) => _parse(values, raw, unknown);
}

/// `release.state` of `GET /courier/me`.
enum ReleaseState implements Coded {
  ok('ok'),
  updateAvailable('update_available'),
  updateRequired('update_required'),
  unknown('');

  const ReleaseState(this.code);

  @override
  final String code;

  static ReleaseState parse(Object? raw) => _parse(values, raw, unknown);
}

/// `handover.role`: the side of the OTHER courier in a hand-over on the way.
enum HandoverRole implements Coded {
  /// Take the food from them, then confirm with `picked_up`.
  from('from'),

  /// Give the food to them; nothing else is this courier's to do with the delivery.
  to('to'),
  unknown('');

  const HandoverRole(this.code);

  @override
  final String code;

  static HandoverRole parse(Object? raw) => _parse(values, raw, unknown);
}
