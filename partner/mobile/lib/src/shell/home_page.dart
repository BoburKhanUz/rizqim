import 'package:flutter/material.dart';

import '../features/field_test/routes.dart';
import '../l10n/l10n.dart';
import '../services.dart';

/// The home page of a build that knows no server: the app's name and build, the language, and the way to the field
/// test (docs/PHASE8_PLAN.md 4.8). With a server the app opens on `ShellGate`, and the field test is under Settings and
/// on the sign-in page.
class HomePage extends StatelessWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerServices services = PartnerScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('common.appName'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(vertical: 8),
          children: <Widget>[
            ListTile(
              key: const Key('home-field-test'),
              leading: const Icon(Icons.notifications_active_outlined),
              title: Text(tr.t('fieldTest.title')),
              subtitle: Text(tr.t('fieldTest.homeHint')),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.of(context).pushNamed(fieldTestRoute),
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
                onSelectionChanged: (Set<AppLanguage> v) =>
                    services.language.choose(v.first),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
              child: Text(
                tr.t('common.version', <String, Object?>{
                  'version': services.buildName,
                }),
                key: const Key('home-version'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
