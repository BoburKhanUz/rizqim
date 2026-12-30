import 'enums.dart';
import 'json.dart';

/// `Delivery` (docs/PHASE7_PLAN.md 7.1, fixture `courier.delivery`). The same shape on every courier route.
///
/// Parsed in one place ([Delivery.fromJson]); [raw] keeps the server's object, so a field a newer server adds survives
/// the local copy, and the optimistic overlay works on that object and parses it again.
class Delivery {
  Delivery._({
    required this.raw,
    required this.uuid,
    required this.orderUuid,
    required this.orderCode,
    required this.state,
    required this.stateCode,
    required this.version,
    required this.sequence,
    required this.offerExpiresAt,
    required this.pickup,
    required this.dropoff,
    required this.customer,
    required this.items,
    required this.payment,
    required this.confirmation,
    required this.codeAttemptsLeft,
    required this.earning,
    required this.flags,
    required this.fail,
    required this.handover,
    required this.times,
    required this.foodLostAt,
    required this.foodLostCharged,
    required this.storeName,
  });

  factory Delivery.fromJson(Json j) => Delivery._(
    raw: j,
    uuid: stringOf(j['uuid']) ?? '',
    orderUuid: stringOf(j['order_uuid']) ?? '',
    orderCode: stringOf(j['order_code']) ?? '',
    state: DeliveryState.parse(j['state']),
    stateCode: stringOf(j['state']) ?? '',
    version: intOf(j['version']) ?? 0,
    sequence: intOf(j['sequence']) ?? 0,
    offerExpiresAt: timeOf(j['offer_expires_at']),
    pickup: DeliveryPickup.fromJson(
      jsonOf(j['pickup']) ?? const <String, Object?>{},
    ),
    dropoff: switch (jsonOf(j['dropoff'])) {
      final Json d => DeliveryDropoff.fromJson(d),
      null => null,
    },
    customer: switch (jsonOf(j['customer'])) {
      final Json c => DeliveryCustomer.fromJson(c),
      null => null,
    },
    items: <DeliveryItem>[
      for (final Json i in jsonListOf(j['items'])) DeliveryItem.fromJson(i),
    ],
    payment: DeliveryPayment.fromJson(
      jsonOf(j['payment']) ?? const <String, Object?>{},
    ),
    confirmation: ConfirmationMode.parse(j['confirmation']),
    codeAttemptsLeft: intOf(j['code_attempts_left']),
    earning: moneyOf(j['earning']),
    flags: DeliveryFlags.fromJson(
      jsonOf(j['flags']) ?? const <String, Object?>{},
    ),
    fail: switch (jsonOf(j['fail'])) {
      final Json f => DeliveryFail.fromJson(f),
      null => null,
    },
    handover: switch (jsonOf(j['handover'])) {
      final Json h => DeliveryHandover.fromJson(h),
      null => null,
    },
    times: DeliveryTimes.fromJson(
      jsonOf(j['times']) ?? const <String, Object?>{},
    ),
    foodLostAt: timeOf(j['food_lost_at']),
    foodLostCharged: moneyOf(j['food_lost_charged']),
    storeName: stringOf(jsonOf(j['store'])?['name']),
  );

  /// The server's object (what [toJson] gives back).
  final Json raw;
  final String uuid;
  final String orderUuid;
  final String orderCode;
  final DeliveryState state;

  /// The state as the server wrote it (also when [state] is `unknown`).
  final String stateCode;

  /// Never goes back for one assignment (the store ignores an older one).
  final int version;

  /// The order of acceptance; for display only.
  final int sequence;
  final DateTime? offerExpiresAt;
  final DeliveryPickup pickup;

  /// `null` in history, on a cancelled delivery and two hours after the end.
  final DeliveryDropoff? dropoff;

  /// `null` like [dropoff], and while the delivery is only offered.
  final DeliveryCustomer? customer;
  final List<DeliveryItem> items;
  final DeliveryPayment payment;
  final ConfirmationMode confirmation;
  final int? codeAttemptsLeft;
  final String? earning;
  final DeliveryFlags flags;
  final DeliveryFail? fail;

  /// The other courier of a hand-over on the way, while it is not confirmed.
  final DeliveryHandover? handover;
  final DeliveryTimes times;

  /// The store wrote the food off as lost ([DeliveryTimes.returnedAt] is there too then). `null` also from a server that does not say it yet.
  final DateTime? foodLostAt;

  /// The sum of that food where it is on this courier's own account; `null` where nothing was charged to them.
  final String? foodLostCharged;

  /// Whose food it is: only a RIZQIM courier's deliveries say it (`store.name`), they are of many stores.
  final String? storeName;

  Json toJson() => raw;

  /// "On the way" (5.2): what blocks the end of the shift and a manual sign-out.
  bool get isOnTheWay =>
      state == DeliveryState.pickedUp ||
      state == DeliveryState.atCustomer ||
      (state == DeliveryState.failed && times.returnedAt == null);

  /// Cancelled while the food is with the courier: "bring the food back".
  bool get mustReturnFood =>
      state == DeliveryState.canceled && flags.returnPending;

  /// Nothing more for the courier to do with it: it leaves the phone.
  bool get isOver =>
      (state.isFinal && !mustReturnFood) || state == DeliveryState.released;

  /// Reassigned on the way and the food is still here: hand it to [handover]; the delivery's actions are the other
  /// courier's now.
  bool get isHandingOver => handover?.role == HandoverRole.to;

  /// On its way, but the food of before was lost or is back in the store: the courier takes the next one there, and says so.
  bool get startsAgain =>
      state.isPickedUp && flags.handoverPending && handover == null;

  bool get hasPersonalData => customer != null || dropoff != null;

  /// The same delivery without the customer and the address (the 2-hour rule, a cancelled order).
  Delivery withoutPersonalData() {
    if (!hasPersonalData) return this;
    final Json copy = jsonCopy(raw)! as Json;
    copy['customer'] = null;
    copy['dropoff'] = null;
    return Delivery.fromJson(copy);
  }

  @override
  String toString() => 'Delivery($orderCode, $stateCode, v$version)';
}

class DeliveryPickup {
  const DeliveryPickup({
    required this.branchName,
    required this.address,
    required this.phone,
    required this.lat,
    required this.lng,
  });

  factory DeliveryPickup.fromJson(Json j) => DeliveryPickup(
    branchName: stringOf(j['branch_name']) ?? '',
    address: stringOf(j['address']),
    phone: stringOf(j['phone']),
    lat: doubleOf(j['lat']),
    lng: doubleOf(j['lng']),
  );

  final String branchName;
  final String? address;
  final String? phone;
  final double? lat;
  final double? lng;
}

class DeliveryDropoff {
  const DeliveryDropoff({
    required this.address,
    required this.entrance,
    required this.floor,
    required this.apartment,
    required this.note,
    required this.lat,
    required this.lng,
  });

  factory DeliveryDropoff.fromJson(Json j) => DeliveryDropoff(
    address: stringOf(j['address']) ?? '',
    entrance: stringOf(j['entrance']),
    floor: stringOf(j['floor']),
    apartment: stringOf(j['apartment']),
    note: stringOf(j['note']),
    lat: doubleOf(j['lat']),
    lng: doubleOf(j['lng']),
  );

  final String address;
  final String? entrance;
  final String? floor;
  final String? apartment;
  final String? note;
  final double? lat;
  final double? lng;
}

class DeliveryCustomer {
  const DeliveryCustomer({required this.firstName, required this.phone});

  factory DeliveryCustomer.fromJson(Json j) => DeliveryCustomer(
    firstName: stringOf(j['first_name']),
    phone: stringOf(j['phone']),
  );

  final String? firstName;
  final String? phone;
}

/// The other side of a hand-over on the way.
class DeliveryHandover {
  const DeliveryHandover({
    required this.role,
    required this.name,
    required this.phone,
  });

  factory DeliveryHandover.fromJson(Json j) => DeliveryHandover(
    role: HandoverRole.parse(j['role']),
    name: stringOf(j['name']),
    phone: stringOf(j['phone']),
  );

  final HandoverRole role;
  final String? name;
  final String? phone;
}

class DeliveryItem {
  const DeliveryItem({
    required this.name,
    required this.quantity,
    required this.note,
  });

  factory DeliveryItem.fromJson(Json j) => DeliveryItem(
    name: stringOf(j['name']) ?? '',
    quantity: intOf(j['quantity']) ?? 1,
    note: stringOf(j['note']),
  );

  final String name;
  final int quantity;
  final String? note;
}

class DeliveryPayment {
  const DeliveryPayment({
    required this.method,
    required this.paid,
    required this.cashToCollect,
    required this.total,
    required this.deliveryFee,
    required this.dueAtPickup,
  });

  factory DeliveryPayment.fromJson(Json j) => DeliveryPayment(
    method: stringOf(j['method']) ?? '',
    paid: boolOf(j['paid']),
    cashToCollect: moneyOf(j['cash_to_collect']) ?? '0.00',
    total: moneyOf(j['total']) ?? '0.00',
    deliveryFee: moneyOf(j['delivery_fee']) ?? '0.00',
    dueAtPickup: moneyOf(j['due_at_pickup']) ?? '0.00',
  );

  /// The order's payment method code (`cash`, `card`, ...); a new one is shown as it is.
  final String method;
  final bool paid;
  final String cashToCollect;
  final String total;
  final String deliveryFee;

  /// What the courier pays at the till before taking the order (5.4).
  final String dueAtPickup;

  bool get isCash => method == 'cash';

  /// The courier takes money from the customer.
  bool get collectsCash => (double.tryParse(cashToCollect) ?? 0) > 0;
}

class DeliveryFlags {
  const DeliveryFlags({
    required this.disputed,
    required this.farFromDropoff,
    required this.handoverPending,
    required this.returnPending,
    required this.unpaidOnline,
  });

  factory DeliveryFlags.fromJson(Json j) => DeliveryFlags(
    disputed: boolOf(j['disputed']),
    farFromDropoff: boolOf(j['far_from_dropoff']),
    handoverPending: boolOf(j['handover_pending']),
    returnPending: boolOf(j['return_pending']),
    unpaidOnline: boolOf(j['unpaid_online']),
  );

  final bool disputed;
  final bool farFromDropoff;

  /// Reassigned on the way: the new courier confirms with a `picked_up` op.
  final bool handoverPending;
  final bool returnPending;
  final bool unpaidOnline;
}

class DeliveryFail {
  const DeliveryFail({
    required this.reason,
    required this.note,
    required this.failedAt,
    required this.canReturnAt,
  });

  factory DeliveryFail.fromJson(Json j) => DeliveryFail(
    reason: stringOf(j['reason']) ?? '',
    note: stringOf(j['note']),
    failedAt: timeOf(j['failed_at']),
    canReturnAt: timeOf(j['can_return_at']),
  );

  /// A code of `settings.fail_reasons`; the text is the app's.
  final String reason;
  final String? note;
  final DateTime? failedAt;

  /// When the food may be brought back (`failed_at + fail_return_after_s`).
  final DateTime? canReturnAt;
}

class DeliveryTimes {
  const DeliveryTimes({
    required this.assignedAt,
    required this.acceptedAt,
    required this.pickedUpAt,
    required this.arrivedAt,
    required this.completedAt,
    required this.returnedAt,
    required this.endedAt,
  });

  factory DeliveryTimes.fromJson(Json j) => DeliveryTimes(
    assignedAt: timeOf(j['assigned_at']),
    acceptedAt: timeOf(j['accepted_at']),
    pickedUpAt: timeOf(j['picked_up_at']),
    arrivedAt: timeOf(j['arrived_at']),
    completedAt: timeOf(j['completed_at']),
    returnedAt: timeOf(j['returned_at']),
    endedAt: timeOf(j['ended_at']),
  );

  final DateTime? assignedAt;
  final DateTime? acceptedAt;
  final DateTime? pickedUpAt;
  final DateTime? arrivedAt;
  final DateTime? completedAt;
  final DateTime? returnedAt;

  /// Delivered or cancelled: the two-hour privacy window counts from here.
  final DateTime? endedAt;
}

/// `GET /courier/deliveries` (fixtures `courier.deliveries.active`, `courier.deliveries.history`).
class DeliveryPage {
  const DeliveryPage({
    required this.deliveries,
    required this.rev,
    required this.nextCursor,
  });

  factory DeliveryPage.fromJson(Json j) => DeliveryPage(
    deliveries: <Delivery>[
      for (final Json d in jsonListOf(j['deliveries'])) Delivery.fromJson(d),
    ],
    rev: stringOf(j['rev']),
    nextCursor: stringOf(j['next_cursor']),
  );

  final List<Delivery> deliveries;

  /// The change token (`null` in history).
  final String? rev;
  final String? nextCursor;
}

/// What a refusal names of a delivery (`409 active_deliveries`).
class DeliveryRef {
  const DeliveryRef({
    required this.uuid,
    required this.orderCode,
    required this.state,
  });

  factory DeliveryRef.fromJson(Json j) => DeliveryRef(
    uuid: stringOf(j['uuid']) ?? '',
    orderCode: stringOf(j['order_code']) ?? '',
    state: DeliveryState.parse(j['state']),
  );

  final String uuid;
  final String orderCode;
  final DeliveryState state;
}

/// `POST /courier/deliveries/{uuid}/accept` (fixture `courier.accept`).
class AcceptResult {
  const AcceptResult({required this.state, required this.version});

  factory AcceptResult.fromJson(Json j) => AcceptResult(
    state: DeliveryState.parse(j['state']),
    version: intOf(j['version']) ?? 0,
  );

  final DeliveryState state;
  final int version;
}
