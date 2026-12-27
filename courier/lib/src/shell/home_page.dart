import 'package:flutter/material.dart';

import '../app_config.dart';
import '../features/field_test/routes.dart';
import '../l10n/l10n.dart';
import '../services.dart';

/// The home page of wave K0-A: the app's name and version, whether push is on, the language, and the way to the
/// field test (docs/PHASE7_PLAN.md 3.1). Wave K1-A2 replaces it with the sign-in gate and the shell; the field test
/// then moves under Settings.
class HomePage extends StatelessWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('common.appName'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(vertical: 8),
          children: <Widget>[
            ListTile(
              key: const Key('home-field-test'),
              leading: const Icon(Icons.speed),
              title: Text(tr.t('fieldTest.title')),
              subtitle: Text(tr.t('fieldTest.homeHint')),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.of(context).pushNamed(fieldTestRoute),
            ),
            ListTile(
              key: const Key('home-push'),
              leading: Icon(
                services.push.enabled
                    ? Icons.notifications_active
                    : Icons.notifications_off,
              ),
              title: Text(
                tr.t(
                  services.push.enabled
                      ? 'fieldTest.pushOn'
                      : 'fieldTest.pushOff',
                ),
              ),
            ),
            const Divider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
              child: SegmentedButton<AppLanguage>(
                key: const Key('home-language'),
                showSelectedIcon: false,
                segments: <ButtonSegment<AppLanguage>>[
                  for (final AppLanguage language in AppLanguage.values)
                    ButtonSegment<AppLanguage>(
                      value: language,
                      label: Text(language.label),
                    ),
                ],
                selected: <AppLanguage>{services.language.language},
                onSelectionChanged: (Set<AppLanguage> chosen) =>
                    services.language.choose(chosen.first),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Text(
                key: const Key('home-version'),
                tr.t('common.version', <String, Object?>{
                  'version': AppConfig.buildName,
                }),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
