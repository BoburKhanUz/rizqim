import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'onboarding_page.dart';

/// The permission explanation screens. The shell opens them before the first shift and when a permission was taken
/// back (`PlatformScope.of(context).permissions.shouldShow`); Settings may open them at any time.
const String onboardingRoute = '/onboarding';

/// Routes of the `onboarding` feature (wave K1-A4; location: K3-A6, consent: K4-3). Names start with `/onboarding`.
const List<CourierRoute> onboardingRoutes = <CourierRoute>[
  CourierRoute(onboardingRoute, _onboarding),
];

Widget _onboarding(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const OnboardingPage();
