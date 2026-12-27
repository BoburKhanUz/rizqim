import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/links.dart';

/// Phone and navigator links (docs/PHASE7_PLAN.md, K1-A4 row).
void main() {
  const NavTarget point = NavTarget(
    lat: 41.2756,
    lng: 69.2034,
    address: "Chilonzor 5-mavze, 12-uy & 3-xonadon (domofon #7)",
  );
  const NavTarget addressOnly = NavTarget(
    address: "Chilonzor 5-mavze, 12-uy & 3-xonadon (domofon #7)",
  );
  const String encoded =
      'Chilonzor%205-mavze%2C%2012-uy%20%26%203-xonadon%20%28domofon%20%237%29';

  group('addresses of every app', () {
    test('with coordinates', () {
      expect(
        navUri(NavApp.yandexNavi, point).toString(),
        'yandexnavi://build_route_on_map?lat_to=41.275600&lon_to=69.203400',
      );
      expect(
        navUri(NavApp.yandexMaps, point).toString(),
        'yandexmaps://maps.yandex.ru/?rtext=~41.275600,69.203400&rtt=auto',
      );
      // 2GIS writes longitude first
      expect(
        navUri(NavApp.dgis, point).toString(),
        'dgis://2gis.ru/routeSearch/rsType/car/to/69.203400,41.275600/go',
      );
      expect(
        navUri(NavApp.googleMaps, point).toString(),
        'google.navigation:q=41.275600,69.203400&mode=d',
      );
      expect(
        navUri(NavApp.otherMap, point).toString(),
        'geo:0,0?q=41.275600,69.203400($encoded)',
      );
      expect(
        navUri(NavApp.browser, point).toString(),
        'https://www.google.com/maps/dir/?api=1&destination=41.275600%2C69.203400',
      );
    });

    test('without coordinates the address text is searched', () {
      expect(
        navUri(NavApp.yandexNavi, addressOnly).toString(),
        'yandexnavi://map_search?text=$encoded',
      );
      expect(
        navUri(NavApp.yandexMaps, addressOnly).toString(),
        'yandexmaps://maps.yandex.ru/?text=$encoded',
      );
      expect(
        navUri(NavApp.dgis, addressOnly).toString(),
        'dgis://2gis.ru/search/$encoded',
      );
      expect(
        navUri(NavApp.googleMaps, addressOnly).toString(),
        'google.navigation:q=$encoded&mode=d',
      );
      expect(
        navUri(NavApp.otherMap, addressOnly).toString(),
        'geo:0,0?q=$encoded',
      );
      expect(
        navUri(NavApp.browser, addressOnly).toString(),
        'https://www.google.com/maps/dir/?api=1&destination=$encoded',
      );
    });

    test('coordinates that are no place fall back to the address', () {
      for (final NavTarget bad in const <NavTarget>[
        NavTarget(lat: 0, lng: 0, address: 'Amir Temur 1'),
        NavTarget(lat: 91, lng: 69, address: 'Amir Temur 1'),
        NavTarget(lat: 41, lng: 181, address: 'Amir Temur 1'),
        NavTarget(lat: double.nan, lng: 69, address: 'Amir Temur 1'),
        NavTarget(lat: 41, address: 'Amir Temur 1'),
        NavTarget(lat: double.infinity, lng: 69, address: 'Amir Temur 1'),
      ]) {
        expect(bad.hasPoint, isFalse);
        expect(
          navUri(NavApp.googleMaps, bad).toString(),
          'google.navigation:q=Amir%20Temur%201&mode=d',
        );
      }
      expect(const NavTarget(address: '  ').usable, isFalse);
      expect(const NavTarget(lat: 41.3, lng: 69.2, address: '').usable, isTrue);
    });

    test(
      'an address cannot add a parameter or leave its place in the link',
      () {
        const NavTarget evil = NavTarget(
          address: 'x&lat_to=1&lon_to=2#frag?y=1/../z\n\u0000 + %41',
        );
        for (final NavApp app in NavApp.values) {
          final String link = navUri(app, evil).toString();
          expect(link, isNot(contains('lat_to=1')), reason: '$app');
          expect(link, isNot(contains('#')), reason: '$app');
          expect(link, isNot(contains('\n')), reason: '$app');
          expect(link, isNot(contains(' ')), reason: '$app');
          expect(link, isNot(contains('/../')), reason: '$app');
          expect(
            link,
            contains('%2541'),
            reason: '$app: a literal percent stays a percent',
          );
        }
        // a very long address is cut, not sent whole
        final String long = navUri(
          NavApp.otherMap,
          NavTarget(address: 'a' * 5000),
        ).toString();
        expect(long.length, lessThan(600));
      },
    );

    test('negative and tiny coordinates are written plainly', () {
      expect(
        navUri(
          NavApp.googleMaps,
          const NavTarget(lat: -0.00001, lng: 1e-7, address: ''),
        ).toString(),
        'google.navigation:q=-0.000010,0.000000&mode=d',
      );
    });
  });

  group('phone', () {
    test('a number becomes a tel: link with digits only', () {
      expect(telUri('+998 (90) 111-22-33').toString(), 'tel:+998901112233');
      expect(telUri('901112233').toString(), 'tel:901112233');
      // an extension or a pause sequence is cut off: only the number itself is dialled
      expect(telUri('tel:+998901112233;ext=1').toString(), 'tel:+998901112233');
      expect(telUri('+998901112233,,22').toString(), 'tel:+998901112233');
    });

    test('what is not a number is not dialled', () {
      expect(telUri(''), isNull);
      expect(telUri('*#06#'), isNull, reason: 'no service codes');
      expect(telUri('abc'), isNull);
      expect(telUri('12'), isNull);
      expect(telUri('+99890111#2233'), isNull);
      expect(telUri('1' * 30), isNull);
    });

    test('the dialer is opened; without one the answer is false', () async {
      final FakeLinkLauncher launcher = FakeLinkLauncher(
        schemes: <String>{'tel'},
      );
      final LinkOpener links = LinkOpener(
        launcher: launcher,
        store: MemoryChoiceStore(),
      );
      expect(await links.call('+998 90 111 22 33'), isTrue);
      expect(launcher.opened.single.toString(), 'tel:+998901112233');
      expect(await links.call('abc'), isFalse);
      final LinkOpener none = LinkOpener(
        launcher: FakeLinkLauncher(schemes: <String>{}),
        store: MemoryChoiceStore(),
      );
      expect(await none.call('+998901112233'), isFalse);
    });
  });

  group('choice', () {
    test('only installed apps are offered, in a fixed order', () async {
      final LinkOpener links = LinkOpener(
        launcher: FakeLinkLauncher(
          schemes: <String>{'dgis', 'geo', 'https', 'yandexnavi'},
        ),
        store: MemoryChoiceStore(),
      );
      expect(await links.navApps(), <NavApp>[
        NavApp.yandexNavi,
        NavApp.dgis,
        NavApp.otherMap,
        NavApp.browser,
      ]);
    });

    test('the choice is remembered, also in a new run; an uninstalled app is forgotten', () async {
      final MemoryChoiceStore store = MemoryChoiceStore();
      final FakeLinkLauncher launcher = FakeLinkLauncher(
        schemes: <String>{'dgis', 'https', 'yandexnavi'},
      );
      final LinkOpener links = LinkOpener(launcher: launcher, store: store);
      expect(await links.remembered(), isNull);
      expect(await links.navigate(point, NavApp.dgis, remember: true), isTrue);
      expect(launcher.opened.single.scheme, 'dgis');

      final LinkOpener next = LinkOpener(launcher: launcher, store: store);
      expect(await next.remembered(), NavApp.dgis);
      launcher.schemes.remove('dgis');
      expect(await next.remembered(), isNull);
      expect(await next.navApps(), <NavApp>[NavApp.yandexNavi, NavApp.browser]);
    });

    test('an app that fails to open is not remembered; nothing usable is not opened', () async {
      final MemoryChoiceStore store = MemoryChoiceStore();
      final FakeLinkLauncher launcher = FakeLinkLauncher(
        schemes: <String>{'dgis'},
      )..failOpen = true;
      final LinkOpener links = LinkOpener(launcher: launcher, store: store);
      expect(await links.navigate(point, NavApp.dgis, remember: true), isFalse);
      expect(await store.read(), isNull);
      launcher.failOpen = false;
      expect(
        await links.navigate(const NavTarget(address: ''), NavApp.dgis),
        isFalse,
      );
      expect(launcher.opened, isEmpty);
    });

    test('a store or a launcher that throws does not throw further', () async {
      final LinkOpener links = LinkOpener(
        launcher: FakeLinkLauncher(schemes: <String>{'geo'})..throwAll = true,
        store: MemoryChoiceStore()..fail = true,
      );
      expect(await links.navApps(), isEmpty);
      expect(await links.remembered(), isNull);
      expect(
        await links.navigate(point, NavApp.otherMap, remember: true),
        isFalse,
      );
    });
  });
}
