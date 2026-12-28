import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'settings_page.dart';

/// The settings of a signed-in courier; opened from the shell's title bar.
const String settingsRoute = '/settings';

/// Routes of the `settings` feature (wave K1-A2). Names start with `/settings`.
const List<CourierRoute> settingsRoutes = <CourierRoute>[
  CourierRoute(settingsRoute, _settings),
];

Widget _settings(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const SettingsPage();
