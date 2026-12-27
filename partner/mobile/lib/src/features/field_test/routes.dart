import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'field_test_page.dart';

/// The field test screen (docs/PHASE8_PLAN.md 4.8).
const String fieldTestRoute = '/field_test';

Widget _fieldTestPage(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
) => const FieldTestPage();

/// Routes of the `field_test` feature (wave H0-A).
const List<PartnerRoute> fieldTestRoutes = <PartnerRoute>[
  PartnerRoute(fieldTestRoute, _fieldTestPage),
];
