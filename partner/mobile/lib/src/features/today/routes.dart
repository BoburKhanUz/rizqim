import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'today_page.dart';
import 'yesterday_page.dart';

const String todayRoute = '/today';

/// "Kechagi kun", above the shell.
const String yesterdayRoute = '/today/yesterday';

/// Routes of the `today` feature. Names start with `/today`.
const List<PartnerRoute> todayRoutes = <PartnerRoute>[
  PartnerRoute(todayRoute, _page),
  PartnerRoute(yesterdayRoute, _yesterday),
];

Widget _page(BuildContext context, PartnerServices services, Object? _) =>
    const TodayPage();

Widget _yesterday(BuildContext context, PartnerServices services, Object? _) =>
    const YesterdayPage();
