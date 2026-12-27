import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'shift_page.dart';

/// The shift: the shell's second tab (`openTab(context, shiftRoute)`). The shell gives it the frame, so the page has
/// no `Scaffold`.
const String shiftRoute = '/shift';

/// Routes of the `shift` feature (wave K1-A3 (location: K3-A6)). Names start with `/shift`.
const List<CourierRoute> shiftRoutes = <CourierRoute>[
  CourierRoute(shiftRoute, _shift),
];

Widget _shift(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const ShiftPage();
