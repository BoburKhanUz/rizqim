import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'shell_harness.dart';

typedef SceneOpener = Future<void> Function(
  WidgetTester tester,
  ShellWorld w,
  SceneLook look,
);

/// How a scene is looked at.
class SceneLook {
  const SceneLook({
    required this.size,
    this.textScale = 1,
    this.themeMode = ThemeMode.light,
  });

  final Size size;
  final double textScale;
  final ThemeMode themeMode;
}

ShellWorld sceneWorld(AppLanguage language) {
  final ShellWorld w = ShellWorld(language: language, appVersion: '1.0.0+15');
  w.server
    ..addBranch(id: 13, name: 'Yunusobod 4-mavze, Amir Temur shoh ko\'chasi')
    ..addStore(id: 9, name: 'Osh Markazi')
    ..addBranch(id: 21, storeId: 9, name: 'Sergeli')
    ..addStaff(id: 40, name: 'Sardor', role: 'cashier', branchId: 12)
    ..addStaff(
      id: 51,
      name: 'Vali',
      role: 'owner',
      storeId: 9,
      phone: w.server.staff[30]!.phone,
    )
    ..updateUrl = 'https://rizqim.uz/hamkor';
  return w;
}

Future<void> _open(
  WidgetTester tester,
  ShellWorld w,
  SceneLook look, {
  int? as,
}) => openApp(
  tester,
  w,
  signedIn: as,
  size: look.size,
  textScale: look.textScale,
  themeMode: look.themeMode,
);

/// Every screen and state of the sign-in, the shell and the settings, by name.
final Map<String, SceneOpener> shellScenes = <String, SceneOpener>{
  'login_phone': (WidgetTester t, ShellWorld w, SceneLook l) => _open(t, w, l),
  'login_wait': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.fault(
      'send-code',
      kind: FaultKind.status,
      status: 429,
      headers: const <String, String>{'retry-after': '95'},
    );
    await typeIn(t, 'login-phone', '901000031');
    await tapKey(t, 'login-send');
  },
  'login_not_staff': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await typeIn(t, 'login-phone', '901112233');
    await tapKey(t, 'login-send');
    await typeIn(t, 'login-code', w.server.code);
  },
  'login_code_wrong': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await typeIn(t, 'login-phone', '901000031');
    await tapKey(t, 'login-send');
    await typeIn(t, 'login-code', '222222');
  },
  'login_two_stores': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await signInByHand(t, w, staffId: 30);
  },
  'login_ended': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 31);
    w.server.revoke(31);
    await read(t, w);
  },
  'cashier': (WidgetTester t, ShellWorld w, SceneLook l) =>
      _open(t, w, l, as: 40),
  'app_off': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.stores[7]!.appOn = false;
    return _open(t, w, l, as: 31);
  },
  'no_connection_at_start': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.fault('/bootstrap', times: -1);
    return _open(t, w, l, as: 31);
  },
  'starting': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.fault('/bootstrap', kind: FaultKind.slow, gate: Completer<void>());
    await signInByHand(t, w);
  },
  'shell_owner': (WidgetTester t, ShellWorld w, SceneLook l) =>
      _open(t, w, l, as: 30),
  'shell_offline_away_old': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.minBuild = 16;
    w.server.staff[30]!.awayUntil = w.server.now.add(const Duration(days: 2));
    await _open(t, w, l, as: 30);
    w.server.offline = true;
    await read(t, w);
  },
  'branches': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'branch-picker');
  },
  'settings': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.latestBuild = 16;
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
  },
  'sign_out_offline': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    w.server.offline = true;
    await read(t, w);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-sign-out');
  },
  'phones': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.devices['old'] = FakeDevice('old', 30, w.server.now)
      ..name = 'Samsung Galaxy A12 (eski telefon, oshxonada)';
    w.server.devices['ok'] = FakeDevice('ok', 30, w.server.now)
      ..name = 'Redmi 9'
      ..pushToken = 'push-2';
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-phones');
  },
  'phones_failed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    w.server.offline = true;
    await tapKey(t, 'settings-phones');
  },
  'alarm': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-alarm');
  },
  'alarm_away': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.staff[30]!.awayUntil = w.server.now.add(const Duration(days: 2));
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-alarm');
  },
  'alarm_last_listener': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-alarm');
    await tapKey(t, 'away-2h');
    await t.drag(find.byType(Scrollable).last, const Offset(0, 2000));
    await settle(t);
  },
  'alarm_mode': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-alarm');
    await tapKey(t, 'alarm-branch-13');
  },
  'update_closed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.minBuild = 16;
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
  },
};
