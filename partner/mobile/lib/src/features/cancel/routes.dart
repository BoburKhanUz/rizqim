import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'cancel_page.dart';

const String cancelRoute = '/cancel';

/// Routes of the `cancel` feature. `/cancel` takes the order's uuid (a `String`): a new order is rejected there, an
/// accepted one cancelled. It pops with `true` when that was done.
const List<PartnerRoute> cancelRoutes = <PartnerRoute>[
  PartnerRoute(cancelRoute, _cancel),
];

Widget _cancel(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
) =>
    CancelPage(data: services.data, uuid: arguments is String ? arguments : '');
