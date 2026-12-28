import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'alarm_test_page.dart';
import 'checks_page.dart';

/// The checks of the alarm on this phone.
const String onboardingRoute = '/onboarding';

/// The test alarm on a locked screen.
const String alarmTestRoute = '/onboarding/test';

/// The argument of [alarmTestRoute] after a tap on the test's own notification: the page shows what came of that test.
/// Without it only a test started on the page counts.
const String testTapped = 'tapped';

/// Routes of the `onboarding` feature.
const List<PartnerRoute> onboardingRoutes = <PartnerRoute>[
  PartnerRoute(onboardingRoute, _checks),
  PartnerRoute(alarmTestRoute, _test),
];

Widget _checks(BuildContext _, PartnerServices _, Object? _) =>
    const ChecksPage();

Widget _test(BuildContext _, PartnerServices _, Object? from) =>
    AlarmTestPage(tapped: from == testTapped);
