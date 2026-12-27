import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/feature.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/registry.dart';

String _camel(String name) => name.replaceAllMapped(
  RegExp('_([a-z])'),
  (Match m) => m.group(1)!.toUpperCase(),
);

void main() {
  test(
    'every feature folder is registered, with its l10n.dart and routes.dart',
    () {
      final List<String> folders = <String>[
        for (final FileSystemEntity entry in Directory(
          'lib/src/features',
        ).listSync())
          if (entry is Directory)
            entry.uri.pathSegments.lastWhere((String s) => s.isNotEmpty),
      ]..sort();
      final List<String> registered = <String>[
        for (final PartnerFeature feature in partnerFeatures)
          if (feature.name != 'common' && feature.name != 'reason')
            feature.name,
      ]..sort();
      expect(registered, folders);
      for (final String folder in folders) {
        expect(
          File('lib/src/features/$folder/l10n.dart').existsSync(),
          isTrue,
          reason: folder,
        );
        expect(
          File('lib/src/features/$folder/routes.dart').existsSync(),
          isTrue,
          reason: folder,
        );
      }
    },
  );

  test('the features of waves H1 and H2 all have their registration point', () {
    expect(
      partnerFeatures.map((PartnerFeature f) => f.name),
      containsAll(<String>[
        'login',
        'settings',
        'orders',
        'order_detail',
        'cancel',
        'courier',
        'alert',
        'onboarding',
        'stoplist',
        'hours',
        'today',
        'alert_settings',
        'field_test',
      ]),
    );
  });

  test(
    'text keys carry their feature\'s prefix and appear once in the app',
    () {
      final Map<String, String> owner = <String, String>{};
      for (final PartnerFeature feature in partnerFeatures) {
        for (final String key in feature.l10n.keys) {
          expect(
            key.startsWith('${_camel(feature.name)}.') ||
                key.startsWith('reason.'),
            isTrue,
            reason: '$key is in ${feature.name}',
          );
          expect(
            owner.containsKey(key),
            isFalse,
            reason: '$key: ${owner[key]} and ${feature.name}',
          );
          owner[key] = feature.name;
        }
      }
      expect(mergedTexts().length, owner.length);
    },
  );

  test(
    'route names carry their feature\'s prefix and appear once in the app',
    () {
      final Set<String> seen = <String>{};
      for (final PartnerFeature feature in partnerFeatures) {
        for (final PartnerRoute route in feature.routes) {
          expect(
            route.name == '/${feature.name}' ||
                route.name.startsWith('/${feature.name}/'),
            isTrue,
            reason: '${route.name} is in ${feature.name}',
          );
          expect(seen.add(route.name), isTrue, reason: route.name);
        }
      }
      expect(findRoute('/field_test'), isNotNull);
      expect(findRoute('/nowhere'), isNull);
      expect(findRoute(null), isNull);
    },
  );

  test(
    'a duplicate key keeps the first owner (and the test above is what fails)',
    () {
      const L10nText a = L10nText(uz: 'a', ru: 'a', en: 'a');
      const L10nText b = L10nText(uz: 'b', ru: 'b', en: 'b');
      final Map<String, L10nText> merged = mergedTexts(const <PartnerFeature>[
        PartnerFeature(name: 'one', l10n: <String, L10nText>{'one.x': a}),
        PartnerFeature(name: 'two', l10n: <String, L10nText>{'one.x': b}),
      ]);
      expect(merged['one.x'], same(a));
    },
  );

  test('a feature\'s route is found by name', () {
    Widget page(BuildContext c, Object s, Object? a) => const SizedBox();
    final List<PartnerFeature> features = <PartnerFeature>[
      PartnerFeature(
        name: 'orders',
        routes: <PartnerRoute>[PartnerRoute('/orders/detail', page)],
      ),
    ];
    expect(findRoute('/orders/detail', features)?.name, '/orders/detail');
  });
}
