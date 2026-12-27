import 'dart:async';

import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import '../cancel/routes.dart';
import '../courier/routes.dart';
import 'order_detail_page.dart';

const String orderDetailRoute = '/order_detail';

/// Opens an order over whatever is shown (the list, the search, a tapped notification).
void openOrder(BuildContext context, String uuid) => unawaited(
  Navigator.of(context).pushNamed<Object?>(orderDetailRoute, arguments: uuid),
);

/// Routes of the `order_detail` feature. `/order_detail` takes the order's uuid (a `String`).
const List<PartnerRoute> orderDetailRoutes = <PartnerRoute>[
  PartnerRoute(orderDetailRoute, _detail),
];

Widget _detail(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
) => OrderDetailPage(
  data: services.data,
  uuid: arguments is String ? arguments : '',
  open: services.openLink,
  onCancel: (BuildContext context, String uuid) =>
      Navigator.of(context).pushNamed<Object?>(cancelRoute, arguments: uuid),
  onCourier: (BuildContext context, String uuid) =>
      Navigator.of(context).pushNamed<Object?>(courierRoute, arguments: uuid),
);
