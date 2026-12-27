import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'phones_page.dart';
import 'settings_page.dart';

const String settingsRoute = '/settings';
const String phonesRoute = '/settings/phones';

/// Routes of the `settings` feature. Names start with `/settings`.
const List<PartnerRoute> settingsRoutes = <PartnerRoute>[
  PartnerRoute(settingsRoute, _settings),
  PartnerRoute(phonesRoute, _phones),
];

Widget _settings(BuildContext context, PartnerServices services, Object? _) =>
    const SettingsPage();

Widget _phones(BuildContext context, PartnerServices services, Object? _) =>
    const PhonesPage();
