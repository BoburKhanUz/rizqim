import 'package:partner_data/partner_data.dart';

/// What this person may do with the order now. The server says it with the order ([PartnerOrder.offered]); without that
/// (an older server, or the status has changed since the detail was read) it comes from the app's copy of the server's
/// transition table ([PartnerOrder.nextSteps]) and of its `OrderPolicy`. The server has the last word either way.
class OrderActions {
  const OrderActions({
    this.accept = false,
    this.reject = false,
    this.step,
    this.courier = false,
    this.cancel = false,
  });

  factory OrderActions.of(
    PartnerOrder o,
    bool Function(PartnerPermission) can,
  ) {
    final bool manage = can(PartnerPermission.ordersManage);
    final bool couriers = can(PartnerPermission.ordersAssignCourier);
    // Another courier for one who has it already is no next status: the server does not name it
    final bool another =
        o.status == OrderStatus.courierAssigned &&
        o.canAssignCourier &&
        !o.isPos &&
        manage &&
        couriers;
    final List<OrderStatus>? offered = o.offered;
    if (offered != null) {
      return OrderActions(
        accept: offered.contains(OrderStatus.accepted),
        reject: offered.contains(OrderStatus.rejected),
        step: offered.where(_steps.contains).firstOrNull,
        courier: another || offered.contains(OrderStatus.courierAssigned),
        // A new order is rejected
        cancel:
            o.status != OrderStatus.newOrder &&
            offered.contains(OrderStatus.canceled),
      );
    }
    // A till's order ends at the till
    final bool end = manage && can(PartnerPermission.ordersCancel) && !o.isPos;
    if (o.status == OrderStatus.newOrder) {
      return OrderActions(accept: manage && o.isNew, reject: end);
    }
    // One next step, the nearest: jumping over one (from the kitchen straight to "handed over") is not offered
    final OrderStatus? next = o.nextSteps.firstOrNull;
    return OrderActions(
      step: switch (next) {
        null => null,
        // Whoever sends couriers marks that one has taken it
        OrderStatus.onTheWay => couriers ? next : null,
        // A delivery is handed over by its courier, or by whoever sends couriers, standing in for one
        OrderStatus.delivered when o.type == OrderType.delivery =>
          manage && couriers ? next : null,
        _ => manage ? next : null,
      },
      courier: o.canAssignCourier && !o.isPos && manage && couriers,
      cancel:
          end &&
          (o.status?.canTransitionTo(OrderStatus.canceled, o.type) ?? false),
    );
  }

  /// The nearest of them is the one button; the others have buttons of their own.
  static const Set<OrderStatus> _steps = <OrderStatus>{
    OrderStatus.preparing,
    OrderStatus.ready,
    OrderStatus.onTheWay,
    OrderStatus.delivered,
  };

  final bool accept;
  final bool reject;
  final OrderStatus? step;

  /// Give it to a courier, or to another one.
  final bool courier;
  final bool cancel;

  bool get isEmpty => !accept && !reject && step == null && !courier && !cancel;
}
