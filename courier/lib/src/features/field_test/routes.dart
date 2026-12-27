import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'field_test_page.dart';

/// The field test screen (docs/PHASE7_PLAN.md 3.1).
const String fieldTestRoute = '/field_test';

Widget _fieldTestPage(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const FieldTestPage();

/// Routes of the `field_test` feature (wave K0-A).
const List<CourierRoute> fieldTestRoutes = <CourierRoute>[
  CourierRoute(fieldTestRoute, _fieldTestPage),
];
