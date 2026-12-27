import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/features/onboarding/routes.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';

import 'harness.dart';
import 'shell_harness.dart';
import 'shell_scenes.dart';

Future<void> _open(WidgetTester t, ShellWorld w, SceneLook l) => openApp(
  t,
  w,
  signedIn: 30,
  size: l.size,
  textScale: l.textScale,
  themeMode: l.themeMode,
);

Future<void> _go(WidgetTester t, String route) async {
  t
      .state<NavigatorState>(find.byType(Navigator).first)
      .pushNamed<Object?>(route);
  await settle(t);
}

Future<void> _test(
  WidgetTester t,
  ShellWorld w,
  SceneLook l,
  String? outcome,
) async {
  await _open(t, w, l);
  await _go(t, alarmTestRoute);
  await tapKey(t, 'test-start');
  if (outcome == null) return;
  w.server.advance(const Duration(seconds: 16));
  w.alerts.journal =
      '${receiptLine(event: 'test', id: 'test', outcome: outcome)}'
      'N;1800000001000;3601000;7;test_locked;test;1;.\n';
  await t.pump(const Duration(seconds: 2));
  await settle(t);
}

SceneOpener _checks(String maker, {AlertStatus? status, bool end = false}) =>
    (WidgetTester t, ShellWorld w, SceneLook l) async {
      w.alerts.current = (status ?? healthyPhone).copyWith(manufacturer: maker);
      await _open(t, w, l);
      await _go(t, onboardingRoute);
      if (!end) return;
      for (int i = 0; i < 6; i++) {
        await t.drag(find.byType(ListView).last, const Offset(0, -900));
        await settle(t);
      }
    };

/// Every state of the alarm window, the blocking page and the checks, by name.
final Map<String, SceneOpener> alarmScenes = <String, SceneOpener>{
  'window_accept': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.addOrder(total: '1285000.00');
    w.server.advance(const Duration(minutes: 4));
    await read(t, w);
  },
  'window_not_ready': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.addOrder(total: '1285000.00');
    unawaited(w.data.refresh());
    final Finder window = find.byKey(const Key('alarm'));
    for (int i = 0; i < 100 && window.evaluate().isEmpty; i++) {
      await t.pump(const Duration(milliseconds: 5));
    }
    await t.pump(const Duration(milliseconds: 250));
  },
  'window_three_silent': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.alerts.current = healthyPhone.copyWith(dnd: true);
    await _open(t, w, l);
    w.server
      ..addOrder(branchId: 13)
      ..addOrder()
      ..addOrder(paymentMethod: 'click');
    await read(t, w);
  },
  'window_seen': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.addOrder(paymentMethod: 'click');
    await read(t, w);
  },
  'window_accept_failed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    // Over the settings: the row of the order list has a layout test of its own
    await tapKey(t, 'shell-settings');
    w.server.addOrder();
    await read(t, w);
    w.server.fault('/status', kind: FaultKind.noAnswer, times: -1);
    await tapKey(t, 'alarm-accept');
    await t.pump(const Duration(seconds: 61));
    await settle(t);
  },
  'window_other_store': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.alerts.push(
      const RingingAlert(
        alertId: '9001',
        orderUuid: 'x',
        storeId: '9',
        title: 'Yangi buyurtma ORD-000777',
        body: 'Osh Markazi · Sergeli',
      ),
    );
    await settle(t);
  },
  'window_no_answer': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.offline = true;
    w.alerts.push(
      const RingingAlert(
        alertId: '9001',
        orderUuid: 'x',
        storeId: '7',
        title: 'Yangi buyurtma ORD-000777',
      ),
    );
    await settle(t);
  },
  'bar': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.addOrder();
    await read(t, w);
    await tapKey(t, 'alarm-open');
  },
  'blocked': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.alerts.current = healthyPhone.copyWith(notificationsEnabled: false);
    return _open(t, w, l);
  },
  'notices_silent': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.alerts.current = healthyPhone.copyWith(dnd: true, alarmVolume: 0);
    return _open(t, w, l);
  },
  'notice_alarm_off': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.alerts.current = healthyPhone.copyWith(notificationsEnabled: false);
    await _open(t, w, l);
    await tapKey(t, 'alarm-blocked-go-on');
  },
  'checks': _checks('Xiaomi'),
  'checks_bad': _checks(
    'samsung',
    status: healthyPhone.copyWith(alarmVolume: 0, dnd: true, inCall: true),
  ),
  for (final String maker in <String>[
    'Xiaomi',
    'samsung',
    'OPPO',
    'vivo',
    'HUAWEI',
    'TECNO',
    'Google',
  ])
    'guide_${maker.toLowerCase()}': _checks(maker, end: true),
  'test_start': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await _go(t, alarmTestRoute);
  },
  'test_wait': (WidgetTester t, ShellWorld w, SceneLook l) =>
      _test(t, w, l, null),
  'test_rang': (WidgetTester t, ShellWorld w, SceneLook l) =>
      _test(t, w, l, 'rang'),
  'test_inaudible': (WidgetTester t, ShellWorld w, SceneLook l) =>
      _test(t, w, l, 'inaudible'),
  'test_done': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _test(t, w, l, 'rang');
    await tapKey(t, 'test-heard');
  },
};
