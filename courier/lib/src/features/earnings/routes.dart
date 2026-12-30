import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'earnings_page.dart';

/// What the courier earned. Opened from the money page, with its own `Scaffold`; for a RIZQIM courier, who has no money
/// page, a section of the shell.
const String earningsRoute = '/earnings';

/// Routes of the `earnings` feature (wave K2-A5). Names start with `/earnings`. Money: every one is
/// `private: true` (test/registry_test.dart).
const List<CourierRoute> earningsRoutes = <CourierRoute>[
  CourierRoute(earningsRoute, _earnings, private: true),
];

Widget _earnings(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => EarningsPage(section: services.session.store?.isFleet ?? false);
