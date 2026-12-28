import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'courier_page.dart';

const String courierRoute = '/courier';

/// Routes of the `courier` feature. `/courier` takes the order's uuid (a `String`) and pops with `true` when a courier
/// was assigned.
const List<PartnerRoute> courierRoutes = <PartnerRoute>[
  PartnerRoute(courierRoute, _courier),
];

Widget _courier(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
) => CourierPage(
  data: services.data,
  uuid: arguments is String ? arguments : '',
);
