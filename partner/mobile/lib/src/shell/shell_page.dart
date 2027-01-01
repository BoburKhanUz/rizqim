import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/hours/pause_bar.dart';
import '../features/orders/order_widgets.dart' show isTight;
import '../features/settings/routes.dart';
import '../l10n/l10n.dart';
import '../registry.dart';
import '../services.dart';
import 'branch_picker.dart';
import 'route_gate.dart';
import 'session_builder.dart';
import 'shell_notices.dart';
import 'tabs.dart';
import 'update_page.dart';

/// The frame of the signed-in person: the title bar with the store and the way to the settings, the choice of the
/// branch, the notices, the section on screen, and with two sections or more the bottom bar. The sections are the
/// features' own pages ([shellTabs]).
class ShellPage extends StatelessWidget {
  const ShellPage({super.key, this.tabs = shellTabs});

  final List<ShellTab> tabs;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerServices services = PartnerScope.of(context);
    return SessionBuilder(
      builder: (BuildContext context, SessionRepository session) {
        final Bootstrap? store = session.bootstrap;
        final List<ShellTab> tabs = <ShellTab>[
          for (final ShellTab t in this.tabs)
            if ((t.permission == null || session.can(t.permission!)) &&
                (t.shown?.call(services.data) ?? true))
              t,
        ];
        return ValueListenableBuilder<String>(
          valueListenable: services.tab,
          builder: (BuildContext context, String route, Widget? _) {
            final int found = tabs.indexWhere((ShellTab t) => t.route == route);
            final int at = math.max(0, found);
            if (found < 0 && store != null) {
              // The section was taken away: when it comes back nobody is pulled to it
              WidgetsBinding.instance.addPostFrameCallback((Duration _) {
                if (services.tab.value == route) {
                  services.tab.value = tabs[at].route;
                }
              });
            }
            return Scaffold(
              appBar: AppBar(
                title: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      tr.t(
                        // Large letters leave room for one word
                        (isTight(context) ? tabs[at].labelKey : null) ??
                            tabs[at].titleKey,
                      ),
                    ),
                    if (store != null)
                      Text(
                        store.storeName,
                        key: const Key('shell-store'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: RzType.caption.copyWith(
                          color: context.rz.fgMuted,
                        ),
                      ),
                  ],
                ),
                actions: <Widget>[
                  const PauseAction(),
                  IconButton(
                    key: const Key('shell-settings'),
                    tooltip: tr.t('settings.title'),
                    icon: const Icon(Icons.settings_outlined),
                    onPressed: () =>
                        Navigator.of(context).pushNamed<Object?>(settingsRoute),
                  ),
                ],
              ),
              // Between the bars: the bottom bar and the bar of a muted alarm take their part of the screen
              body: LayoutBuilder(
                builder: (BuildContext context, BoxConstraints body) => Column(
                  children: <Widget>[
                    // Few and short, but at a large text size they must never push the section off the screen
                    Flexible(
                      flex: 0,
                      child: ConstrainedBox(
                        constraints: BoxConstraints(
                          maxHeight: math.min(
                            MediaQuery.sizeOf(context).height * 0.4,
                            body.maxHeight * 0.5,
                          ),
                        ),
                        child: const SingleChildScrollView(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: <Widget>[
                              BranchPicker(),
                              // Short, and its button must be in sight
                              PauseStrip(),
                              ShellNotices(),
                            ],
                          ),
                        ),
                      ),
                    ),
                    Expanded(
                      child: IndexedStack(
                        index: at,
                        sizing: StackFit.expand,
                        children: <Widget>[
                          for (final ShellTab tab in tabs)
                            KeyedSubtree(
                              key: Key('tab-${tab.route}'),
                              child: _section(context, services, session, tab),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              bottomNavigationBar: tabs.length < 2
                  ? null
                  : MediaQuery.withClampedTextScaling(
                      // Four tabs on a narrow phone: "Buyurtmalar" (78 wide) stays in one piece
                      maxScaleFactor:
                          (MediaQuery.sizeOf(context).width / tabs.length / 78)
                              .clamp(1, 1.3),
                      child: NavigationBar(
                        indicatorColor: context.rz.brandSoft,
                        selectedIndex: at,
                        onDestinationSelected: (int i) =>
                            services.tab.value = tabs[i].route,
                        destinations: <Widget>[
                          for (final ShellTab tab in tabs)
                            NavigationDestination(
                              key: Key('nav-${tab.route}'),
                              icon: Icon(tab.icon),
                              label: tr.t(tab.labelKey ?? tab.titleKey),
                            ),
                        ],
                      ),
                    ),
            );
          },
        );
      },
    );
  }

  static Widget _section(
    BuildContext context,
    PartnerServices services,
    SessionRepository session,
    ShellTab tab,
  ) {
    if (session.update == UpdateNeed.required &&
        !keptWhenOutdated.contains(featureOf(tab.route))) {
      final String? url = session.bootstrap?.app.updateUrl;
      return EmptyState(
        icon: Icons.system_update,
        title: context.tr.t('common.update.title'),
        message: context.tr.t('common.update.closed'),
        actionLabel: context.tr.t('common.update.open'),
        onAction: () => openUpdate(context, url),
      );
    }
    final Widget? page = findRoute(tab.route)?.builder(context, services, null);
    return page ??
        EmptyState(
          icon: tab.icon,
          title: context.tr.t(tab.titleKey),
          message: context.tr.t('common.tab.soon'),
        );
  }
}
