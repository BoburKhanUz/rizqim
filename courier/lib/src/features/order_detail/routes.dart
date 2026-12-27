import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'order_detail_page.dart';

/// One delivery. Pushed with [OrderDetailArgs] (`openDelivery(context, uuid)`); has its own `Scaffold`.
const String orderDetailRoute = '/order_detail';

/// What `/order_detail` is opened with. The delivery may be gone by then (a push of an offer that ended): the screen
/// reads it with `store.delivery(uuid)` / `store.fetchDelivery(uuid)` and says so.
@immutable
class OrderDetailArgs {
  const OrderDetailArgs({required this.deliveryUuid});

  final String deliveryUuid;
}

/// Routes of the `order_detail` feature (wave K1-A3). Names start with `/order_detail`.
const List<CourierRoute> orderDetailRoutes = <CourierRoute>[
  CourierRoute(orderDetailRoute, _orderDetail, private: true),
];

Widget _orderDetail(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => OrderDetailPage(args: arguments! as OrderDetailArgs);
