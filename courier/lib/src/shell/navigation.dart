import 'dart:async';

import 'package:flutter/widgets.dart';

import '../features/cash/routes.dart';
import '../features/order_detail/routes.dart';
import '../features/orders/routes.dart';
import '../features/shift/routes.dart';
import '../platform/push_payload.dart';
import '../services.dart';
import 'tabs.dart';

/// Shows the shell's section [route] (`shellTabs`), closing whatever is above it.
void openTab(BuildContext context, String route) {
  CourierScope.of(context).tab.value = route;
  Navigator.of(context).popUntil((Route<Object?> r) => r.isFirst);
}

/// Opens one delivery above the current screen.
Future<void> openDelivery(BuildContext context, String deliveryUuid) =>
    Navigator.of(context).pushNamed<Object?>(
      orderDetailRoute,
      arguments: OrderDetailArgs(deliveryUuid: deliveryUuid),
    );

/// Where a tapped push leads. From the shell itself, not on top of whatever was open: "back" is then the list.
void openPush(BuildContext context, TaskPush push) {
  switch (push.opens) {
    case PushOpens.delivery:
      openTab(context, ordersRoute);
      unawaited(openDelivery(context, push.deliveryUuid!));
    case PushOpens.list:
      openTab(context, ordersRoute);
    case PushOpens.shift:
      openTab(context, shiftRoute);
    case PushOpens.cash:
      // No cash is kept (any more): the shift is the nearest place
      final bool kept = keepsCash(CourierScope.of(context).session.store);
      openTab(context, kept ? cashRoute : shiftRoute);
    case PushOpens.signIn:
      // The server decides whether the session is over: the lists are read again, a 401 leads to the sign-in
      break;
  }
}
