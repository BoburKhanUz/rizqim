import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;
import 'package:rizqim_partner/src/app.dart';
import 'package:rizqim_partner/src/features/stock/photos/paper_photos.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/platform/fake_alert_platform.dart';
import 'package:rizqim_partner/src/services.dart';

import 'fake_photos.dart';
import 'harness.dart';

/// The whole app on a phone against [FakePartnerServer]: the sign-in, the shell and every screen above it.
class ShellWorld {
  ShellWorld({
    AppLanguage language = AppLanguage.uz,
    FakePartnerServer? server,
    MemoryKeyValueStore? disk,
    this.appVersion = '1.0.0+15',
    bool push = true,
    PartnerLive? live,
    MemoryPhotoTray? tray,
  }) : tray = tray ?? MemoryPhotoTray(),
       server = server ?? FakePartnerServer(),
       disk = disk ?? MemoryKeyValueStore(),
       push = push ? FakePush() : null {
    data = this.server.data(
      store: this.disk,
      live: live,
      appVersion: appVersion,
      deviceName: 'Redmi Note 11',
    );
    services = PartnerServices(
      data: data,
      server: HttpPartnerServer(data.client),
      alerts: alerts,
      push: this.push ?? FakePush(value: null),
      language: LanguageController(initial: language),
      clock: () => this.server.now,
      buildName: appVersion,
      photos: PaperPhotos(source: photos, tray: this.tray),
      openLink: (Uri link) async {
        opened.add(link);
        return linkOpens;
      },
    );
  }

  final FakePartnerServer server;
  final MemoryKeyValueStore disk;
  final String appVersion;
  final FakePush? push;

  /// The camera and the gallery, and what the phone keeps of their photos.
  final FakePhotoSource photos = FakePhotoSource();
  final MemoryPhotoTray tray;
  final FakeAlertPlatform alerts = FakeAlertPlatform(status: healthyPhone);
  late final PartnerData data;
  late final PartnerServices services;
  final List<Uri> opened = <Uri>[];
  bool linkOpens = true;

  SessionRepository get session => data.session;

  /// The most alarms that were ever open at once on this phone.
  int loudest = 0;

  FakeDevice device(int user) =>
      server.devices.values.singleWhere((FakeDevice d) => d.userId == user);

  /// The app opened again on the same phone.
  ShellWorld again() => ShellWorld(
    server: server,
    disk: disk,
    language: services.language.language,
    appVersion: appVersion,
    tray: tray,
  );
}

const Size smallPhone = Size(360, 640);
const Size bigPhone = Size(412, 860);

Future<void> openApp(
  WidgetTester tester,
  ShellWorld w, {
  int? signedIn,
  Size size = bigPhone,
  double textScale = 1,
  ThemeMode themeMode = ThemeMode.light,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  w.data.alarms.changes.listen((void _) {
    final int n = w.data.alarms.open.length;
    if (n > w.loudest) w.loudest = n;
  });
  if (signedIn != null) {
    // Signed in earlier: the app opens with the kept session
    final PartnerData before = w.server.data(
      store: w.disk,
      // Not one of the server's: it is closed before the test sends an event
      live: FakePartnerLive(),
      deviceName: 'Redmi Note 11',
    );
    unawaited(
      w.server.signIn(before, staffId: signedIn, pushToken: w.push?.value),
    );
    await _pump(tester);
    unawaited(before.dispose());
    w.server.requests.clear();
  }
  await tester.pumpWidget(
    PartnerApp(services: w.services, themeMode: themeMode),
  );
  await settle(tester);
}

Future<void> _pump(WidgetTester tester) async {
  for (int i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 60));
  }
}

/// Requests and documents of the fakes, then the animations. Not `pumpAndSettle`: a spinner never settles.
Future<void> settle(WidgetTester tester) => _pump(tester);

/// A read that is not asked for by the screen (the timer of the real app).
Future<void> read(WidgetTester tester, ShellWorld w) async {
  unawaited(w.data.refresh());
  await settle(tester);
}

Future<void> tapKey(WidgetTester tester, String key) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pump(const Duration(milliseconds: 300));
  await tester.tap(find.byKey(Key(key)));
  await settle(tester);
}

/// Back from the screen on top.
Future<void> goBack(WidgetTester tester) async {
  tester.state<NavigatorState>(find.byType(Navigator).first).pop();
  await settle(tester);
}

Future<void> typeIn(WidgetTester tester, String key, String text) async {
  await tester.enterText(find.byKey(Key(key)), text);
  await settle(tester);
}

/// Key by key at the end, as the keyboard of a phone sends them: after what the field made of those before.
Future<void> typeKeys(WidgetTester tester, String key, String keys) async {
  final Finder field = find.byKey(Key(key));
  await tester.showKeyboard(field);
  final TextEditingController shown = tester
      .widget<EditableText>(
        find.descendant(of: field, matching: find.byType(EditableText)),
      )
      .controller;
  for (final String one in keys.split('')) {
    final String text = '${shown.text}$one';
    tester.testTextInput.updateEditingValue(
      TextEditingValue(
        text: text,
        selection: TextSelection.collapsed(offset: text.length),
      ),
    );
    await tester.pump();
  }
  await settle(tester);
}

/// The number and the code, as a person does it.
Future<void> signInByHand(
  WidgetTester tester,
  ShellWorld w, {
  int staffId = 31,
}) async {
  await typeIn(
    tester,
    'login-phone',
    w.server.staff[staffId]!.phone.substring(4),
  );
  await tapKey(tester, 'login-send');
  await typeIn(tester, 'login-code', w.server.code);
}

/// After a sign-in by hand on a phone whose alarm was never heard the checks of the alarm are open, over the shell.
Future<void> leaveChecks(WidgetTester tester) async {
  expect(find.byKey(const Key('check-test')), findsOneWidget);
  await goBack(tester);
}

/// The alarm window is over every screen: it is muted to see what is under it.
Future<void> muteAll(WidgetTester tester) async {
  while (find.byKey(const Key('alarm-mute')).evaluate().isNotEmpty) {
    await tapKey(tester, 'alarm-mute');
  }
}

/// The app leaves the screen. Not awaited: cancelling a subscription ends outside the fake time of a widget test.
Future<void> closeApp(WidgetTester tester, ShellWorld w) async {
  await tester.pumpWidget(const SizedBox());
  unawaited(w.data.dispose());
  await tester.pump();
}

void setAppState(WidgetTester tester, List<AppLifecycleState> states) {
  for (final AppLifecycleState s in states) {
    tester.binding.handleAppLifecycleStateChanged(s);
  }
}

const List<AppLifecycleState> toBackground = <AppLifecycleState>[
  AppLifecycleState.inactive,
  AppLifecycleState.hidden,
  AppLifecycleState.paused,
];
const List<AppLifecycleState> toFront = <AppLifecycleState>[
  AppLifecycleState.hidden,
  AppLifecycleState.inactive,
  AppLifecycleState.resumed,
];
