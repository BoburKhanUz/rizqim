import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../features/cash/routes.dart';
import '../features/earnings/routes.dart';
import '../features/orders/routes.dart';
import '../features/shift/routes.dart';

/// A section of the shell's bottom bar. Its page is the builder of [route] in the registry; the shell gives it the
/// frame (title bar, notices, bottom bar), so the page itself has no `Scaffold`.
@immutable
class ShellTab {
  const ShellTab({
    required this.route,
    required this.icon,
    required this.titleKey,
    this.shown,
  });

  final String route;
  final IconData icon;
  final String titleKey;

  /// Whether the section is there for this courier now; `null`: always.
  final bool Function(CourierStore? store)? shown;
}

/// The sections, in order; the first one is the home.
const List<ShellTab> shellTabs = <ShellTab>[
  ShellTab(
    route: ordersRoute,
    icon: Icons.delivery_dining_outlined,
    titleKey: 'orders.title',
  ),
  ShellTab(route: shiftRoute, icon: Icons.schedule, titleKey: 'shift.title'),
  ShellTab(
    route: cashRoute,
    icon: Icons.account_balance_wallet_outlined,
    titleKey: 'cash.title',
    shown: keepsCash,
  ),
  // Own couriers open it from the cash section
  ShellTab(
    route: earningsRoute,
    icon: Icons.trending_up,
    titleKey: 'earnings.title',
    shown: _isFleet,
  ),
];

/// The server keeps the courier's cash (`me.cash`); while it does not, the app shows nothing of money kept.
bool keepsCash(CourierStore? store) => store?.cash != null;

bool _isFleet(CourierStore? store) => store?.isFleet ?? false;

/// The sections that are there now.
List<ShellTab> shownTabs(CourierStore? store) => <ShellTab>[
  for (final ShellTab t in shellTabs)
    if (t.shown?.call(store) ?? true) t,
];
