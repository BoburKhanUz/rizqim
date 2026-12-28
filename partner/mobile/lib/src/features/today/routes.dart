import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'today_page.dart';

const String todayRoute = '/today';

/// Routes of the `today` feature. Names start with `/today`.
const List<PartnerRoute> todayRoutes = <PartnerRoute>[
  PartnerRoute(todayRoute, _page),
];

Widget _page(BuildContext context, PartnerServices services, Object? _) =>
    const TodayPage();
