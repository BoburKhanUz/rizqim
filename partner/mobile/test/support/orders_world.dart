import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/feature.dart';
import 'package:rizqim_partner/src/features/order_detail/routes.dart';
import 'package:rizqim_partner/src/features/orders/routes.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/platform/fake_alert_platform.dart';
import 'package:rizqim_partner/src/platform/push.dart';
import 'package:rizqim_partner/src/registry.dart';
import 'package:rizqim_partner/src/services.dart';
import 'package:rizqim_partner/src/theme.dart';

export 'package:partner_data/partner_data.dart';
export 'package:partner_data/testing.dart';

/// The order screens on a phone of a store's staff: the real data layer against the server in memory, the real routes,
/// and instead of the shell only a title bar over the list.
class OrdersWorld {
  OrdersWorld({
    FakePartnerServer? server,
    this.language = AppLanguage.uz,
    this.staffId = 31,
  }) : server = server ?? FakePartnerServer() {
    data = this.server.data();
    services = PartnerServices(
      data: data,
      server: DemoPartnerServer(),
      alerts: FakeAlertPlatform(),
      push: const DisabledPush(),
      language: LanguageController(initial: language),
      openLink: (Uri link) async {
        links.add(link);
        return opens;
      },
    );
  }

  final FakePartnerServer server;
  final AppLanguage language;
  final int staffId;
  late final PartnerData data;
  late final PartnerServices services;

  /// What was handed to the phone, and whether something opens it.
  final List<Uri> links = <Uri>[];
  bool opens = true;

  AppL10n get tr => AppL10n(language, mergedTexts());

  /// The changes the phone asked of an order, as the server got them.
  List<Json> statusCalls(String uuid) => <Json>[
    for (final Object? body
        in server
            .requestsTo('/orders/$uuid/status', method: 'POST')
            .map((dynamic o) => o.data as Object?))
      Map<String, Object?>.from(body! as Map<Object?, Object?>),
  ];
}

typedef Json = Map<String, Object?>;

Finder byKey(String key) => find.byKey(Key(key));

/// Lets answers and routes arrive.
Future<void> settle(WidgetTester tester) async {
  for (int i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 1));
  }
  await tester.pump(const Duration(milliseconds: 400));
  await tester.pump(const Duration(milliseconds: 400));
}

/// Like [settle], for answers of more than 50 KB: they are decoded in another isolate, outside the test's fake time.
Future<void> settleLarge(WidgetTester tester) async {
  for (int i = 0; i < 8; i++) {
    await tester.runAsync<void>(
      () => Future<void>.delayed(const Duration(milliseconds: 60)),
    );
    await tester.pump(const Duration(milliseconds: 1));
  }
  await settle(tester);
}

/// The phone reads again (a live event, the timer of the data layer).
Future<void> reread(WidgetTester tester, OrdersWorld w) async {
  unawaited(w.data.refresh());
  await settle(tester);
}

/// Time goes by for the server and for the phone.
Future<void> later(WidgetTester tester, OrdersWorld w, Duration d) async {
  w.server.advance(d);
  await tester.pump(d);
  await settle(tester);
}

Future<void> tapKey(WidgetTester tester, String key) async {
  await tester.ensureVisible(byKey(key));
  await tester.pump();
  await tester.tap(byKey(key));
  await settle(tester);
}

/// Shows the screens to the signed-in person. [read]: false leaves the first read to the test.
Future<void> open(
  WidgetTester tester,
  OrdersWorld w, {
  Size size = const Size(412, 860),
  double textScale = 1,
  ThemeMode themeMode = ThemeMode.light,
  bool signIn = true,
}) async {
  tester.view.devicePixelRatio = 1;
  tester.view.physicalSize = size;
  addTearDown(tester.view.reset);
  addTearDown(w.data.dispose);
  if (signIn) {
    unawaited(w.server.signIn(w.data, staffId: w.staffId));
    await settle(tester);
  }
  await tester.pumpWidget(
    MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: partnerLightTheme(),
      darkTheme: partnerDarkTheme(),
      themeMode: themeMode,
      builder: (BuildContext context, Widget? child) => MediaQuery(
        data: MediaQuery.of(context)
            .copyWith(textScaler: TextScaler.linear(textScale)),
        child: L10nScope(l10n: w.tr, child: child!),
      ),
      onGenerateRoute: (RouteSettings settings) {
        final PartnerRoute route = findRoute(settings.name)!;
        return MaterialPageRoute<Object?>(
          settings: settings,
          builder: (BuildContext context) =>
              route.builder(context, w.services, settings.arguments),
        );
      },
      home: Builder(
        builder: (BuildContext context) => Scaffold(
          appBar: AppBar(title: Text(w.tr.t('common.tab.orders'))),
          body: findRoute(ordersRoute)!.builder(context, w.services, null),
        ),
      ),
    ),
  );
  await settle(tester);
}

/// Opens the order over the list.
Future<void> openDetail(WidgetTester tester, String uuid) async {
  final NavigatorState nav = tester.state<NavigatorState>(
    find.byType(Navigator).first,
  );
  unawaited(nav.pushNamed<Object?>(orderDetailRoute, arguments: uuid));
  await settle(tester);
}

Future<void> back(WidgetTester tester) async {
  tester.state<NavigatorState>(find.byType(Navigator).first).pop();
  await settle(tester);
}

/// The text of the widget with [key], everything in it.
String textIn(WidgetTester tester, String key) => tester
    .widgetList<Text>(
      find.descendant(
        of: byKey(key),
        matching: find.byType(Text),
        matchRoot: true,
      ),
    )
    .map((Text t) => t.data ?? t.textSpan?.toPlainText() ?? '')
    .join(' | ');

/// Holds the button for [d].
Future<void> hold(WidgetTester tester, String key, Duration d) async {
  final TestGesture finger = await tester.startGesture(
    tester.getCenter(byKey(key)),
  );
  await tester.pump();
  for (int ms = 0; ms < d.inMilliseconds; ms += 50) {
    await tester.pump(const Duration(milliseconds: 50));
  }
  await finger.up();
  await settle(tester);
}
