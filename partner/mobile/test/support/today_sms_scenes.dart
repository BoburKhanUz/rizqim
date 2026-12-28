import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus;

import 'shell_harness.dart';
import 'shell_scenes.dart';

Future<void> _open(WidgetTester t, ShellWorld w, SceneLook l, {int as = 30}) =>
    openApp(
      t,
      w,
      signedIn: as,
      size: l.size,
      textScale: l.textScale,
      themeMode: l.themeMode,
    );

Future<void> _today(
  WidgetTester t,
  ShellWorld w,
  SceneLook l, {
  int as = 30,
}) async {
  await _open(t, w, l, as: as);
  await tapKey(t, 'nav-/today');
}

/// A busy day, the longest sums and one missed alarm.
void _day(ShellWorld w) {
  final FakeOrder answered = w.server.addOrder(total: '85000.00');
  w.server
    ..advance(const Duration(seconds: 95))
    ..acceptBy(answered.uuid, 30)
    ..addOrder(total: '64000.00')
    ..advance(const Duration(minutes: 11));
  // Nobody hears any alarm any more: it must not cover the page
  for (final FakeOrder o in w.server.orders.values) {
    if (o.status == OrderStatus.newOrder) {
      w.server.acceptBy(o.uuid, 30);
    }
  }
  w.server
    ..addOrder(status: OrderStatus.delivered, total: '128500000.01')
    ..addOrder(status: OrderStatus.delivered, total: '9000.00')
    ..addOrder(status: OrderStatus.courierAssigned)
    ..addOrder(status: OrderStatus.canceled)
    ..addOrder(status: OrderStatus.rejected)
    ..addOrder(status: OrderStatus.refunded);
}

Future<void> _sms(
  WidgetTester t,
  ShellWorld w,
  SceneLook l, {
  int as = 30,
}) async {
  await _open(t, w, l, as: as);
  await tapKey(t, 'shell-settings');
  await tapKey(t, 'settings-sms');
}

Future<void> _code(WidgetTester t, ShellWorld w, SceneLook l) async {
  await _sms(t, w, l);
  await tapKey(t, 'sms-add');
  await typeIn(t, 'sms-phone', '930000009');
  await tapKey(t, 'sms-send');
}

/// Every state of "Bugun" and of the SMS settings, by name.
final Map<String, SceneOpener> todaySmsScenes = <String, SceneOpener>{
  'today': (WidgetTester t, ShellWorld w, SceneLook l) {
    _day(w);
    return _today(t, w, l);
  },
  'today_end': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _day(w);
    await _today(t, w, l);
    await t.drag(
      find.byKey(const Key('today-computed')),
      const Offset(0, -4000),
    );
    await settle(t);
  },
  'today_empty': (WidgetTester t, ShellWorld w, SceneLook l) => _today(t, w, l),
  'today_failed': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.fault('/partner/today', times: -1);
    return _today(t, w, l);
  },
  'today_no_right': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    w.server.staff[30]!.permissions = <String>{'orders.view', 'orders.manage'};
    w.server.fault('/bootstrap', times: -1);
    await tapKey(t, 'nav-/today');
  },
  'settings_with_sms': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await tapKey(t, 'shell-settings');
  },
  'sms_none': (WidgetTester t, ShellWorld w, SceneLook l) => _sms(t, w, l),
  'sms_two': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.smsSettings
      ..add(12, '+998900000067')
      ..add(12, '+998911111111');
    await _sms(t, w, l);
    await t.drag(find.byKey(const Key('sms-who')), const Offset(0, -2000));
    await settle(t);
  },
  'sms_off': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.smsSettings
      ..add(12, '+998900000067')
      ..of(12).enabled = false;
    return _sms(t, w, l);
  },
  'sms_off_ask': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _sms(t, w, l);
    await tapKey(t, 'sms-switch');
  },
  'sms_reads_only': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.smsSettings.add(12, '+998900000067');
    return _sms(t, w, l, as: 31);
  },
  'sms_branches': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _sms(t, w, l);
    await tapKey(t, 'sms-branch');
  },
  'sms_unsure': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _sms(t, w, l);
    w.server.fault('alert-settings', times: -1);
    await tapKey(t, 'sms-switch');
    await tapKey(t, 'sms-ask-yes');
  },
  'sms_add': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _sms(t, w, l);
    await tapKey(t, 'sms-add');
  },
  'sms_add_limit': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.fault(
      'sms-phones',
      kind: FaultKind.status,
      status: 429,
      headers: const <String, String>{'retry-after': '3300'},
    );
    await _code(t, w, l);
  },
  'sms_add_lost': (WidgetTester t, ShellWorld w, SceneLook l) {
    w.server.fault('sms-phones', kind: FaultKind.lostAnswer);
    return _code(t, w, l);
  },
  'sms_code': _code,
  'sms_code_wrong': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _code(t, w, l);
    await typeIn(t, 'sms-code', '000000');
  },
  'sms_code_unsure': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _code(t, w, l);
    w.server.fault('alert-settings', times: -1);
    await typeIn(t, 'sms-code', w.server.code);
  },
};
