import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart'
    show PartnerData, PartnerPermission;

/// A section of the shell's bottom bar. Its page is the builder of [route] in the registry
/// (`features/<x>/routes.dart`); the shell gives it the frame (title bar, notices, bottom bar), so the page itself has
/// **no `Scaffold` and no `AppBar`**. A section is shown with `openTab`, never pushed.
@immutable
class ShellTab {
  const ShellTab({
    required this.route,
    required this.icon,
    required this.titleKey,
    this.labelKey,
    this.permission,
    this.shown,
  });

  final String route;
  final IconData icon;

  final String titleKey;

  /// Shorter than [titleKey], for the bottom bar.
  final String? labelKey;

  /// Who has not got it has no such section; `null`: everybody has.
  final PartnerPermission? permission;

  /// What else has to be true for it (a feature the store may not have); asked again with every change of the session.
  final bool Function(PartnerData data)? shown;
}

/// The sections, in order; the first one is the home. The bottom bar appears with the second one the person has.
const List<ShellTab> shellTabs = <ShellTab>[
  // features/orders registers `/orders` (H1-A3)
  ShellTab(
    route: '/orders',
    icon: Icons.receipt_long_outlined,
    titleKey: 'common.tab.orders',
  ),
  // features/stoplist (H2-A5)
  ShellTab(
    route: '/stoplist',
    icon: Icons.block,
    titleKey: 'stoplist.title',
    permission: PartnerPermission.stoplistManage,
  ),
  ShellTab(
    route: '/stock',
    icon: Icons.inventory_2_outlined,
    titleKey: 'stock.title',
    labelKey: 'stock.tab',
    shown: _hasStockPhotos,
  ),
  ShellTab(
    route: '/today',
    icon: Icons.insights_outlined,
    titleKey: 'today.title',
    permission: PartnerPermission.reportsView,
  ),
];

bool _hasStockPhotos(PartnerData data) => data.stockPhotos.on;
