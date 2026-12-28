import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'location_page.dart';
import 'onboarding_page.dart';
import 'phone_page.dart';

/// The permission explanation screens. The shell opens them before the first shift and when a permission was taken
/// back (`PlatformScope.of(context).permissions.shouldShow`); Settings may open them at any time.
const String onboardingRoute = '/onboarding';

/// What the location is read for, before the system asks (stores that follow their couriers).
const String locationRoute = '/onboarding/location';

/// How to keep the phone from stopping the app, by maker.
const String phoneRoute = '/onboarding/phone';

/// Routes of the `onboarding` feature (wave K1-A4; location: K3-A6, consent: K4-3). Names start with `/onboarding`.
const List<CourierRoute> onboardingRoutes = <CourierRoute>[
  CourierRoute(onboardingRoute, _onboarding),
  CourierRoute(locationRoute, _location),
  CourierRoute(phoneRoute, _phone),
];

Widget _onboarding(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const OnboardingPage();

Widget _location(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const LocationPage();

Widget _phone(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const PhonePage();
