import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'history_page.dart';
import 'orders_page.dart';

/// The list of deliveries: the shell's first tab (`openTab(context, ordersRoute)`). The shell gives it the frame, so
/// the page has no `Scaffold`.
const String ordersRoute = '/orders';

/// Delivered and cancelled orders. Has its own `Scaffold`.
const String ordersHistoryRoute = '/orders/history';

/// Routes of the `orders` feature (wave K1-A3). Names start with `/orders`.
const List<CourierRoute> ordersRoutes = <CourierRoute>[
  CourierRoute(ordersRoute, _orders),
  CourierRoute(ordersHistoryRoute, _history),
];

Widget _orders(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const OrdersPage();

Widget _history(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const HistoryPage();
