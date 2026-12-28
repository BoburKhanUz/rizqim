import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'failed_page.dart';

/// "Could not deliver". Pushed with the delivery's uuid; has its own `Scaffold`.
const String failedRoute = '/failed';

/// Routes of the `failed` feature (wave K1-A3). Names start with `/failed`.
const List<CourierRoute> failedRoutes = <CourierRoute>[
  CourierRoute(failedRoute, _failed, private: true),
];

Widget _failed(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => FailedPage(deliveryUuid: arguments! as String);
