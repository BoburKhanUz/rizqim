import 'package:flutter/material.dart';

/// A section of the shell's bottom bar. Its page is the builder of [route] in the registry
/// (`features/<x>/routes.dart`); the shell gives it the frame (title bar, notices, bottom bar), so the page itself has
/// **no `Scaffold` and no `AppBar`**. A section is shown with `openTab`, never pushed.
@immutable
class ShellTab {
  const ShellTab({
    required this.route,
    required this.icon,
    required this.titleKey,
  });

  final String route;
  final IconData icon;

  /// The text of the title bar and of the bottom bar.
  final String titleKey;
}

/// The sections, in order; the first one is the home. The bottom bar appears with the second one (wave H2: "Bugun", the
/// stop-list).
const List<ShellTab> shellTabs = <ShellTab>[
  // features/orders registers `/orders` (H1-A3)
  ShellTab(
    route: '/orders',
    icon: Icons.receipt_long_outlined,
    titleKey: 'common.tab.orders',
  ),
];
