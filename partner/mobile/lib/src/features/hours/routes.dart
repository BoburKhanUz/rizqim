import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'hours_page.dart';

const String hoursRoute = '/hours';

/// Routes of the `hours` feature. Names start with `/hours`. The argument is the id of the branch; none: the person's
/// only one, or the choice.
const List<PartnerRoute> hoursRoutes = <PartnerRoute>[
  PartnerRoute(hoursRoute, _hours),
];

Widget _hours(BuildContext context, PartnerServices services, Object? branch) =>
    HoursPage(branchId: branch is int ? branch : null);
