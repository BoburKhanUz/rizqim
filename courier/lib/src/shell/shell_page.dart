import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/settings/routes.dart';
import '../l10n/l10n.dart';
import '../registry.dart';
import '../services.dart';
import 'shell_notices.dart';
import 'tabs.dart';

/// The frame of a signed-in courier: the title bar with the way to the settings, the notices, the section on screen
/// and the bottom bar. The sections are the features' own pages (`shellTabs`).
class ShellPage extends StatelessWidget {
  const ShellPage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    return ValueListenableBuilder<String>(
      valueListenable: services.tab,
      builder: (BuildContext context, String route, Widget? _) {
        final int at = shellTabs
            .indexWhere((ShellTab t) => t.route == route)
            .clamp(0, shellTabs.length - 1);
        return Scaffold(
          appBar: AppBar(
            title: Text(tr.t(shellTabs[at].titleKey)),
            actions: <Widget>[
              IconButton(
                key: const Key('shell-settings'),
                tooltip: tr.t('settings.title'),
                icon: const Icon(Icons.settings_outlined),
                onPressed: () =>
                    Navigator.of(context).pushNamed<Object?>(settingsRoute),
              ),
            ],
          ),
          body: Column(
            children: <Widget>[
              // Few and short, but at a large text size they must never push the page off the screen
              Flexible(
                flex: 0,
                child: ConstrainedBox(
                  constraints: BoxConstraints(
                    maxHeight: MediaQuery.sizeOf(context).height * 0.4,
                  ),
                  child: const SingleChildScrollView(child: ShellNotices()),
                ),
              ),
              Expanded(
                child: IndexedStack(
                  index: at,
                  sizing: StackFit.expand,
                  children: <Widget>[
                    for (final ShellTab tab in shellTabs)
                      Builder(
                        key: Key('tab-${tab.route}'),
                        builder: (BuildContext context) =>
                            findRoute(tab.route)!
                                .builder(context, services, null),
                      ),
                  ],
                ),
              ),
            ],
          ),
          bottomNavigationBar: NavigationBar(
            indicatorColor: context.rz.brandSoft,
            selectedIndex: at,
            onDestinationSelected: (int i) =>
                services.tab.value = shellTabs[i].route,
            destinations: <Widget>[
              for (final ShellTab tab in shellTabs)
                NavigationDestination(
                  key: Key('nav-${tab.route}'),
                  icon: Icon(tab.icon),
                  label: tr.t(tab.titleKey),
                ),
            ],
          ),
        );
      },
    );
  }
}
