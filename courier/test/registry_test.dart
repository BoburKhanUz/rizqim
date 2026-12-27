import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/feature.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/registry.dart';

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
        for (final CourierFeature feature in courierFeatures)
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

  test('every screen with a customer or money is private', () {
    for (final CourierFeature f in courierFeatures) {
      if (!const <String>[
        'order_detail', 'confirm', 'failed', 'cash', 'earnings', //
      ].contains(f.name)) {
        continue;
      }
      for (final CourierRoute r in f.routes) {
        expect(r.private, isTrue, reason: r.name);
      }
    }
    expect(findRoute('/order_detail')!.private, isTrue);
  });

  test('stage 7A features all have their registration point', () {
    expect(
      courierFeatures.map((CourierFeature f) => f.name),
      containsAll(<String>[
        'login',
        'settings',
        'shift',
        'orders',
        'order_detail',
        'confirm',
        'failed',
        'alerts',
        'onboarding',
        'cash',
        'earnings',
        'field_test',
      ]),
    );
  });

  test(
    'text keys carry their feature\'s prefix and appear once in the app',
    () {
      final Map<String, String> owner = <String, String>{};
      for (final CourierFeature feature in courierFeatures) {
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
      for (final CourierFeature feature in courierFeatures) {
        for (final CourierRoute route in feature.routes) {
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
      final Map<String, L10nText> merged = mergedTexts(const <CourierFeature>[
        CourierFeature(name: 'one', l10n: <String, L10nText>{'one.x': a}),
        CourierFeature(name: 'two', l10n: <String, L10nText>{'one.x': b}),
      ]);
      expect(merged['one.x'], same(a));
    },
  );

  test('a feature\'s route is found by name', () {
    Widget page(BuildContext c, Object s, Object? a) => const SizedBox();
    final List<CourierFeature> features = <CourierFeature>[
      CourierFeature(
        name: 'orders',
        routes: <CourierRoute>[CourierRoute('/orders/detail', page)],
      ),
    ];
    expect(findRoute('/orders/detail', features)?.name, '/orders/detail');
  });
}
