import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/device_settings.dart';
import 'package:rizqim_courier/src/registry.dart';

import 'harness.dart';

// What the tests of the work screens share (shift, orders, one delivery, offers).

Finder byKey(String key) => find.byKey(Key(key));

/// The text [key] in the language of [w].
String say(PhoneWorld w, String key, [Map<String, Object?>? args]) => AppL10n(
  w.language,
  mergedTexts(),
).t(key, args ?? const <String, Object?>{});

/// The phone of [sardor], on shift unless [shift] says otherwise.
PhoneWorld phone({bool shift = true, AppLanguage language = AppLanguage.uz}) {
  final PhoneWorld w = PhoneWorld(language: language);
  if (shift) w.openShift();
  return w;
}

/// The app of [w] on the screen, [courier] signed in and read.
Future<void> work(
  WidgetTester tester,
  PhoneWorld w, {
  int courier = sardor,
  Size size = const Size(412, 860),
  double textScale = 1,
  ThemeMode themeMode = ThemeMode.light,
}) async {
  await w.giveToken(courier);
  await pumpApp(
    tester,
    w,
    size: size,
    textScale: textScale,
    themeMode: themeMode,
  );
}

/// The app with the delivery [d] opened from the list.
Future<void> openFromList(
  WidgetTester tester,
  PhoneWorld w,
  FakeDelivery d,
) async {
  await work(tester, w);
  await tapKey(tester, 'orders-tile-${d.uuid}');
}

FakeDeviceSettings device(PhoneWorld w) =>
    w.platform.ringer as FakeDeviceSettings;

/// The store hears the server again.
Future<void> reread(WidgetTester tester, PhoneWorld w) async {
  w.store.refresh().ignore();
  await settle(tester);
}

/// The connection is back and the queue goes out.
Future<void> reconnect(WidgetTester tester, PhoneWorld w) async {
  w.server.offline = false;
  await reread(tester, w);
}

/// Time passes for the server, the phone's clock and the timers.
Future<void> later(WidgetTester tester, PhoneWorld w, Duration d) async {
  w.server.advance(d);
  await tester.pump(const Duration(seconds: 1));
  await settle(tester);
}

/// The ops the server applied or refused, as `type status reason`.
List<String> done(PhoneWorld w) => <String>[
  for (final FakeAppliedOp o in w.server.applied)
    <String>[o.type, o.status, ?o.reason].join(' '),
];

bool enabled(WidgetTester tester, String key) =>
    (tester.widget(byKey(key)) as ButtonStyleButton).enabled;

Future<void> lifecycle(
  WidgetTester tester,
  List<AppLifecycleState> states,
) async {
  for (final AppLifecycleState s in states) {
    tester.binding.handleAppLifecycleStateChanged(s);
    await tester.pump();
  }
  await settle(tester);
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
