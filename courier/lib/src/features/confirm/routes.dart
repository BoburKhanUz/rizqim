import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'confirm_page.dart';

/// "Did you hand it over?" Pushed with the delivery's uuid; has its own `Scaffold`.
const String confirmRoute = '/confirm';

/// Routes of the `confirm` feature (wave K1-A3). Names start with `/confirm`.
const List<CourierRoute> confirmRoutes = <CourierRoute>[
  CourierRoute(confirmRoute, _confirm, private: true),
];

Widget _confirm(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => ConfirmPage(deliveryUuid: arguments! as String);
