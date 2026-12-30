import 'package:rizqim_core/rizqim_core.dart' show OrderStatus, OrderType;

import 'enums.dart';
import 'json.dart';

/// A member of staff in an answer.
class PersonRef {
  const PersonRef(this.id, this.name);

  static PersonRef? tryParse(Object? v) {
    final Json? j = jsonOf(v);
    final int? id = intOf(j?['id']);
    return id == null ? null : PersonRef(id, stringOf(j!['name']) ?? '');
  }

  final int id;
  final String name;
}

/// The customer of an order: shown and called, never written to the disk or a log.
class OrderCustomer {
  const OrderCustomer({this.name, this.phone});
  final String? name;
  final String? phone;
}

class OrderDelivery {
  const OrderDelivery({
    this.address,
    this.latitude,
    this.longitude,
    this.zoneName,
    this.distanceKm,
  });
  final String? address;
  final double? latitude;
  final double? longitude;
  final String? zoneName;

  /// The km the delivery price was counted from; `null` where the store does not price by the kilometre.
  final double? distanceKm;
}

/// A pickup for later: when the customer comes, and when the kitchen starts.
class OrderPickup {
  const OrderPickup({
    required this.at,
    this.kitchenAt,
    this.started = false,
    this.localTime = '',
  });

  static OrderPickup? tryParse(Object? v) {
    final Json? j = jsonOf(v);
    final DateTime? at = timeOf(j?['pickup_at']);
    if (j == null || at == null) return null;
    return OrderPickup(
      at: at,
      kitchenAt: timeOf(j['kitchen_fire_at']),
      started: j['kitchen_fired_at'] != null,
      localTime: stringOf(j['local_time']) ?? '',
    );
  }

  final DateTime at;
  final DateTime? kitchenAt;

  /// The kitchen has it already.
  final bool started;

  /// [at] on the store's clock, as the server wrote it (`29.12 17:00`).
  final String localTime;
}

class OrderCourier {
  const OrderCourier({required this.id, required this.name, this.phone});
  final int id;
  final String name;
  final String? phone;
}

/// Whose turn it is to bring the order, in a store that chose "RIZQIM yetkazadi" (docs/FLEET_API.md).
class OrderFleet {
  const OrderFleet({
    required this.state,
    this.text = '',
    this.name,
    this.phone,
  });

  static OrderFleet? tryParse(Object? v) {
    final Json? j = jsonOf(v);
    final String? state = stringOf(j?['state']);
    if (j == null || state == null || state.isEmpty) return null;
    return OrderFleet(
      state: state,
      text: stringOf(j['text']) ?? '',
      name: stringOf(j['name']),
      phone: stringOf(j['phone']),
    );
  }

  /// `searching`, `found`, or `yours`: nobody was found, the store brings it itself.
  final String state;

  /// The same in Uzbek, for a state this build does not know.
  final String text;
  final String? name;
  final String? phone;
}

class OrderModifier {
  const OrderModifier({
    required this.name,
    this.groupName,
    this.quantity = 1,
    this.priceDelta,
  });
  final String name;
  final String? groupName;
  final int quantity;
  final String? priceDelta;
}

class OrderLine {
  const OrderLine({
    required this.id,
    required this.productName,
    required this.variantName,
    required this.quantityLabel,
    required this.modifiers,
    required this.kitchenStatus,
    required this.unitPrice,
    required this.totalPrice,
    required this.voided,
  });

  factory OrderLine.fromJson(Json j) => OrderLine(
    id: intOf(j['id']) ?? 0,
    productName: stringOf(j['product_name']) ?? '',
    variantName: stringOf(j['variant_name']),
    quantityLabel:
        stringOf(j['quantity_label']) ?? stringOf(j['quantity']) ?? '',
    modifiers: List<OrderModifier>.unmodifiable(<OrderModifier>[
      for (final Json m in jsonListOf(j['modifiers']))
        OrderModifier(
          name: stringOf(m['name']) ?? '',
          groupName: stringOf(m['group_name']),
          quantity: intOf(m['quantity']) ?? 1,
          priceDelta: moneyOf(m['price_delta']),
        ),
    ]),
    kitchenStatus: stringOf(j['kitchen_status']) ?? '',
    unitPrice: moneyOf(j['unit_price']),
    totalPrice: moneyOf(j['total_price']),
    voided: j['voided_at'] != null,
  );

  final int id;
  final String productName;
  final String? variantName;

  /// Quantity with its unit as the server words it (`2`, `1.5 kg`).
  final String quantityLabel;
  final List<OrderModifier> modifiers;
  final String kitchenStatus;
  final String? unitPrice;
  final String? totalPrice;
  final bool voided;
}

class OrderMove {
  const OrderMove({this.from, required this.status, this.at});
  final String? from;
  final String status;
  final DateTime? at;
}

/// What only the detail answer has.
class OrderDetail {
  const OrderDetail({
    required this.history,
    this.acceptedBy,
    this.refundBy,
    this.refundReturned,
    this.tillRefundDue,
    this.nextStatuses,
    this.statusCode = '',
  });

  final List<OrderMove> history;

  /// `null`: nobody yet, or not one of the store's staff (the system, RIZQIM).
  final PersonRef? acceptedBy;

  /// `store_own_account`: the store gives the money back itself; `store_cash`: the cash of its till.
  final String? refundBy;
  final bool? refundReturned;

  /// Review LR, E1: money a till took for the order and gives back on its bill: what is left of it, `0.00` once all of it
  /// went back; `null`: no such money, or an older server.
  final String? tillRefundDue;

  /// The statuses the person who asked may set now, as the server names them; `null`: an older server, which does not
  /// say. Read it through [PartnerOrder.offered].
  final List<String>? nextStatuses;

  /// The status the order had in this answer: [nextStatuses] are about that one.
  final String statusCode;
}

/// An order of the staff list (`GET /staff/orders`) and of the detail (`GET /staff/orders/{uuid}`, then with
/// [detail]). Money is a decimal string in so'm, as the server wrote it: the app never works out a sum.
class PartnerOrder {
  const PartnerOrder({
    required this.uuid,
    required this.shortCode,
    required this.statusCode,
    required this.statusLabel,
    required this.typeCode,
    required this.channel,
    required this.storeId,
    required this.branchId,
    required this.branchName,
    required this.paymentMethod,
    required this.paymentStatus,
    this.unpaidOnline = false,
    this.pickup,
    required this.subtotal,
    required this.discount,
    required this.deliveryPrice,
    required this.serviceCharge,
    required this.placeFee,
    this.packaging,
    required this.total,
    required this.notes,
    required this.cancelReason,
    required this.cancelNote,
    required this.customer,
    required this.delivery,
    required this.courier,
    this.fleet,
    required this.itemsTotal,
    required this.itemsReady,
    required this.lines,
    required this.createdAt,
    required this.updatedAt,
    required this.acceptedAt,
    required this.preparingAt,
    required this.readyAt,
    required this.closedAt,
    this.tillUnpaid = false,
    this.detail,
  });

  /// `null`: no order in [v] (no uuid): a list with one bad row keeps its good ones.
  static PartnerOrder? tryParse(Object? v) {
    final Json? j = jsonOf(v);
    final String? uuid = stringOf(j?['uuid']);
    if (j == null || uuid == null || uuid.isEmpty) return null;
    final Json? customer = jsonOf(j['customer']);
    final Json? delivery = jsonOf(j['delivery']);
    final Json? courier = jsonOf(j['courier']);
    return PartnerOrder(
      uuid: uuid,
      shortCode: stringOf(j['short_code']) ?? '',
      statusCode: stringOf(j['status']) ?? '',
      statusLabel: stringOf(j['status_label']) ?? '',
      typeCode: stringOf(j['type']) ?? '',
      channel: stringOf(j['channel']) ?? '',
      storeId: intOf(j['store_id']) ?? 0,
      branchId: intOf(j['branch_id']),
      branchName: stringOf(j['branch_name']),
      paymentMethod: stringOf(j['payment_method']) ?? '',
      paymentStatus: stringOf(j['payment_status']) ?? '',
      unpaidOnline: j['awaits_payment'] == true,
      pickup: OrderPickup.tryParse(j['pickup']),
      subtotal: moneyOf(j['subtotal']),
      discount: moneyOf(j['discount']),
      deliveryPrice: moneyOf(j['delivery_price']),
      serviceCharge: moneyOf(j['service_charge_amount']),
      placeFee: moneyOf(j['place_fee_amount']),
      packaging: moneyOf(j['packaging_amount']),
      total: moneyOf(j['total_price']),
      notes: stringOf(j['notes']),
      cancelReason: stringOf(j['cancel_reason']),
      cancelNote: stringOf(j['cancel_note']),
      customer: customer == null
          ? null
          : OrderCustomer(
              name: stringOf(customer['name']),
              phone: stringOf(customer['phone']),
            ),
      delivery: delivery == null
          ? null
          : OrderDelivery(
              address: stringOf(delivery['address']),
              latitude: doubleOf(delivery['latitude']),
              longitude: doubleOf(delivery['longitude']),
              zoneName: stringOf(delivery['zone_name']),
              distanceKm: doubleOf(delivery['distance_km']),
            ),
      courier: intOf(courier?['id']) == null
          ? null
          : OrderCourier(
              id: intOf(courier!['id'])!,
              name: stringOf(courier['name']) ?? '',
              phone: stringOf(courier['phone']),
            ),
      fleet: OrderFleet.tryParse(j['fleet']),
      itemsTotal: intOf(j['items_total']) ?? 0,
      itemsReady: intOf(j['items_ready']) ?? 0,
      lines: List<OrderLine>.unmodifiable(<OrderLine>[
        for (final Json i in jsonListOf(j['items'])) OrderLine.fromJson(i),
      ]),
      createdAt: timeOf(j['created_at']),
      updatedAt: timeOf(j['updated_at']),
      acceptedAt: timeOf(j['accepted_at']),
      preparingAt: timeOf(j['preparing_at']),
      readyAt: timeOf(j['ready_at']),
      closedAt: timeOf(j['closed_at']),
      tillUnpaid: j['till_unpaid'] == true,
      detail: j.containsKey('status_history')
          ? OrderDetail(
              history: List<OrderMove>.unmodifiable(<OrderMove>[
                for (final Json h in jsonListOf(j['status_history']))
                  OrderMove(
                    from: stringOf(h['from_status']),
                    status: stringOf(h['status']) ?? '',
                    at: timeOf(h['created_at']),
                  ),
              ]),
              acceptedBy: PersonRef.tryParse(j['accepted_by']),
              refundBy: stringOf(j['refund_by']),
              refundReturned: j['refund_returned'] is bool
                  ? j['refund_returned']! as bool
                  : null,
              tillRefundDue: moneyOf(j['till_refund_due']),
              nextStatuses: switch (j['next_statuses']) {
                final List<Object?> l => List<String>.unmodifiable(
                  l.whereType<String>(),
                ),
                _ => null,
              },
              statusCode: stringOf(j['status']) ?? '',
            )
          : null,
    );
  }

  final String uuid;
  final String shortCode;

  /// The API's status; [status] is `null` for one this build does not know: show [statusLabel], offer no button.
  final String statusCode;
  final String statusLabel;
  final String typeCode;

  /// `app`, `telegram`, ..., `pos_hall`, `pos_takeaway`.
  final String channel;
  final int storeId;
  final int? branchId;
  final String? branchName;
  final String paymentMethod;
  final String paymentStatus;

  /// `awaits_payment`: nobody has paid this online order yet. An older server does not say it, and still lets it be
  /// accepted.
  final bool unpaidOnline;

  /// `null`: an order for now, or an older server, which does not say.
  final OrderPickup? pickup;
  final String? subtotal;
  final String? discount;
  final String? deliveryPrice;
  final String? serviceCharge;
  final String? placeFee;

  /// Bags and boxes, part of the total; `null`: an older server, which does not say.
  final String? packaging;
  final String? total;
  final String? notes;
  final String? cancelReason;
  final String? cancelNote;
  final OrderCustomer? customer;
  final OrderDelivery? delivery;
  final OrderCourier? courier;

  /// `null`: brought as ever, by the store or its couriers.
  final OrderFleet? fleet;
  final int itemsTotal;
  final int itemsReady;
  final List<OrderLine> lines;
  final DateTime? createdAt;
  final DateTime? updatedAt;
  final DateTime? acceptedAt;
  final DateTime? preparingAt;
  final DateTime? readyAt;
  final DateTime? closedAt;

  /// Review L: a pickup of the Mini App or the customer app with cash, whose money the store's open till has not taken
  /// yet (`till_unpaid`, only sent then). Said, never a reason to hold the hand-over back.
  final bool tillUnpaid;

  /// `null`: only the list's row was read so far.
  final OrderDetail? detail;

  OrderStatus? get status => OrderStatus.fromWire(statusCode);
  OrderType? get type => OrderType.fromWire(typeCode);
  bool get isPaid => paymentStatus == 'paid';
  bool get isPos => channel.startsWith('pos_');

  /// Waits for the store's decision.
  bool get isNew => status == OrderStatus.newOrder && !unpaidOnline;

  /// New, and its online payment has not come: the customer's to finish, not the store's work yet. Nobody can accept
  /// it; paid, it comes with its alarm.
  bool get awaitsPayment => status == OrderStatus.newOrder && unpaidOnline;

  /// `delivered`, `canceled`, `rejected`, `refunded`: not on the board any more.
  bool get isFinished => finished.contains(statusCode);
  static const Set<String> finished = <String>{
    'delivered',
    'canceled',
    'rejected',
    'refunded',
  };

  /// What the server lets this person do with the order now (accept, reject, cancel, `courier_assigned` with
  /// `orders.assignCourier`, the next steps), in its order; a status this build does not know is left out. `null`: not
  /// known for the status the order has now (the detail was not read since, or the server does not say): then
  /// [nextSteps] and the session's rights are all there is.
  List<OrderStatus>? get offered {
    final OrderDetail? d = detail;
    final List<String>? names = d?.nextStatuses;
    if (names == null || d!.statusCode != statusCode) return null;
    return <OrderStatus>[
      for (final String n in names) ?OrderStatus.fromWire(n),
    ];
  }

  /// The buttons `orders.setStatus` can offer now, by the app's copy of the state machine (the server has the last
  /// word: 422). Accepting, rejecting, cancelling and giving it to a courier have methods of their own.
  List<OrderStatus> get nextSteps {
    final OrderStatus? now = status;
    if (now == null || now == OrderStatus.newOrder) {
      return const <OrderStatus>[];
    }
    return <OrderStatus>[
      for (final OrderStatus s in now.allowedTransitions(type))
        if (_steps.contains(s) &&
            // Ends at the till
            !(isPos && s != OrderStatus.preparing && s != OrderStatus.ready) &&
            // The assigned courier picks it up
            !(s == OrderStatus.onTheWay && courier == null))
          s,
    ];
  }

  static const Set<OrderStatus> _steps = <OrderStatus>{
    OrderStatus.preparing,
    OrderStatus.ready,
    OrderStatus.onTheWay,
    OrderStatus.delivered,
  };

  bool get canAssignCourier =>
      type == OrderType.delivery &&
      (status == OrderStatus.courierAssigned ||
          (status?.canTransitionTo(OrderStatus.courierAssigned, type) ??
              false));

  /// The list's row does not repeat the detail: what was read of it stays until the detail is read again.
  PartnerOrder keepingDetailOf(PartnerOrder? old) =>
      detail != null || old?.detail == null
      ? this
      : PartnerOrder(
          uuid: uuid,
          shortCode: shortCode,
          statusCode: statusCode,
          statusLabel: statusLabel,
          typeCode: typeCode,
          channel: channel,
          storeId: storeId,
          branchId: branchId,
          branchName: branchName,
          paymentMethod: paymentMethod,
          paymentStatus: paymentStatus,
          unpaidOnline: unpaidOnline,
          pickup: pickup,
          subtotal: subtotal,
          discount: discount,
          deliveryPrice: deliveryPrice,
          serviceCharge: serviceCharge,
          placeFee: placeFee,
          packaging: packaging,
          total: total,
          notes: notes,
          cancelReason: cancelReason,
          cancelNote: cancelNote,
          customer: customer,
          delivery: delivery,
          courier: courier,
          itemsTotal: itemsTotal,
          itemsReady: itemsReady,
          lines: lines,
          createdAt: createdAt,
          updatedAt: updatedAt,
          acceptedAt: acceptedAt,
          preparingAt: preparingAt,
          readyAt: readyAt,
          closedAt: closedAt,
          detail: old!.detail,
        );

  // No customer in a log
  @override
  String toString() => 'PartnerOrder($shortCode, $statusCode)';
}

/// One page of `GET /staff/orders`.
class OrderPage {
  const OrderPage(this.orders, {this.nextCursor, this.day});
  final List<PartnerOrder> orders;
  final String? nextCursor;

  /// The day it was asked for: give it back with [nextCursor].
  final DateTime? day;
}

class CancelReasonOption {
  const CancelReasonOption(this.value, this.label);
  final String value;
  final String label;
}

class RefundPart {
  const RefundPart(this.route, this.amount);
  final RefundRoute route;
  final String amount;
}

/// `GET /staff/orders/{uuid}/cancel-preview`: what cancelling would do, in the server's words.
class CancelPreview {
  const CancelPreview({
    required this.orderUuid,
    required this.rejecting,
    required this.statusCode,
    required this.allowed,
    required this.reasons,
    required this.paidAmount,
    required this.refund,
    required this.refunds,
    required this.text,
    required this.holdRequired,
  });

  factory CancelPreview.fromJson(
    Json j, {
    required String orderUuid,
    required bool rejecting,
  }) {
    final List<RefundPart> parts = <RefundPart>[
      for (final Json r in jsonListOf(j['refunds']))
        RefundPart(RefundRoute.parse(r['kind']), moneyOf(r['amount']) ?? ''),
    ];
    return CancelPreview(
      orderUuid: orderUuid,
      rejecting: rejecting,
      statusCode: stringOf(j['status']) ?? '',
      allowed: boolOf(j['allowed']),
      reasons: List<CancelReasonOption>.unmodifiable(<CancelReasonOption>[
        for (final Json r in jsonListOf(j['reasons']))
          if (stringOf(r['value']) case final String value)
            CancelReasonOption(value, stringOf(r['label']) ?? value),
      ]),
      paidAmount: moneyOf(j['paid_amount']) ?? '0.00',
      refund: RefundRoute.parse(j['refund']),
      refunds: List<RefundPart>.unmodifiable(parts),
      text: stringOf(j['text']) ?? '',
      // An answer that does not say is held: money may move
      holdRequired: boolOf(j['hold_required'], orElse: true),
    );
  }

  /// What cancelling would do by now, out of the 409 `stale` ([data]) that says the money is another one than this
  /// preview showed; `null`: the refusal was about something else.
  CancelPreview? renewedBy(Json data) {
    final Json? j = jsonOf(data['preview']);
    return j == null
        ? null
        : CancelPreview.fromJson(j, orderUuid: orderUuid, rejecting: rejecting);
  }

  final String orderUuid;

  /// Asked for `rejected` (a new order), not `canceled`.
  final bool rejecting;

  /// The status the preview is about; it goes back as `expect_status`.
  final String statusCode;

  /// `false`: no button, [text] says why.
  final bool allowed;
  final List<CancelReasonOption> reasons;
  final String paidAmount;

  /// The heaviest of [refunds].
  final RefundRoute refund;
  final List<RefundPart> refunds;

  /// Shown as it is.
  final String text;

  /// The button is held for two seconds.
  final bool holdRequired;
}

/// A person an order can be given to (`GET /couriers`).
class CourierOption {
  const CourierOption({
    required this.id,
    required this.name,
    this.phone,
    this.branchId,
    this.courierType,
  });

  factory CourierOption.fromJson(Json j) => CourierOption(
    id: intOf(j['id']) ?? 0,
    name: stringOf(j['name']) ?? '',
    phone: stringOf(j['phone']),
    branchId: intOf(j['branch_id']),
    courierType: stringOf(j['courier_type']),
  );

  final int id;

  /// With the role in brackets, as the server words it.
  final String name;
  final String? phone;
  final int? branchId;
  final String? courierType;
}
