import 'dart:async';

import 'package:flutter/widgets.dart';

import '../features/order_detail/routes.dart';
import '../features/orders/routes.dart';
import '../features/shift/routes.dart';
import '../platform/push_payload.dart';
import '../registry.dart';
import '../services.dart';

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
      // The cash screen comes with K2-A5; until it is registered the shift is the nearest place
      const String cash = '/cash';
      openTab(context, shiftRoute);
      if (findRoute(cash) != null) {
        unawaited(Navigator.of(context).pushNamed<Object?>(cash));
      }
    case PushOpens.signIn:
      // The server decides whether the session is over: the lists are read again, a 401 leads to the sign-in
      break;
  }
}
