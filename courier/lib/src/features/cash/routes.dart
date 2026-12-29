import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'cash_page.dart';

/// The courier's account with the store: a tab of the shell (`openTab(context, cashRoute)`), there only while the
/// server keeps the cash (`CourierStore.cash`). The shell gives it the frame, so the page has no `Scaffold`.
const String cashRoute = '/cash';

/// Routes of the `cash` feature (wave K2-A5). Names start with `/cash`. Money: every one is
/// `private: true` (test/registry_test.dart).
const List<CourierRoute> cashRoutes = <CourierRoute>[
  CourierRoute(cashRoute, _cash, private: true),
];

Widget _cash(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => const CashPage();
