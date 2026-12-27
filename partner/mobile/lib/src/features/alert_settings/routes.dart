import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'alert_settings_page.dart';

const String alertSettingsRoute = '/alert_settings';

/// Routes of the `alert_settings` feature. Names start with `/alert_settings`.
const List<PartnerRoute> alertSettingsRoutes = <PartnerRoute>[
  PartnerRoute(alertSettingsRoute, _page),
];

Widget _page(BuildContext context, PartnerServices services, Object? _) =>
    const AlertSettingsPage();
