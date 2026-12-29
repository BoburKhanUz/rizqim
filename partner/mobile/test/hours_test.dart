import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';

import 'support/shell_harness.dart';

void main() {
  Finder key(String k) => find.byKey(Key(k));
  FakeBranch chilonzor(ShellWorld w) => w.server.branches[12]!;

  Future<void> openHours(WidgetTester t, ShellWorld w, {int as = 31}) async {
    await openApp(t, w, signedIn: as);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-hours');
  }

  /// The time picker's fields, as a person types into them.
  Future<void> pick(
    WidgetTester t,
    String k,
    String hour,
    String minute,
  ) async {
    await tapKey(t, k);
    await t.tap(find.byIcon(Icons.keyboard_outlined));
    await settle(t);
    final Finder fields = find.descendant(
      of: find.byType(TimePickerDialog),
      matching: find.byType(TextField),
    );
    await t.enterText(fields.first, hour);
    await t.enterText(fields.last, minute);
    await t.tap(find.text('OK'));
    await settle(t);
  }

  String? sent(ShellWorld w) => w.server
      .requestsTo('/owner/branches/12', method: 'PATCH')
      .map((o) => '${o.data}')
      .lastOrNull;

  testWidgets('seen, changed, saved: only the hours are sent', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    expect(find.text('09:00'), findsOneWidget);
    expect(find.text('23:00'), findsOneWidget);
    expect(
      t.widget<FilledButton>(key('hours-save')).onPressed,
      isNull,
      reason: 'nothing was changed',
    );
    await pick(t, 'hours-close', '21', '30');
    await tapKey(t, 'hours-save');
    expect(sent(w), '{open_time: 09:00, close_time: 21:30}');
    expect(key('hours-saved'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('past midnight: it says that it closes the next day', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    expect(key('hours-overnight'), findsNothing);
    await pick(t, 'hours-close', '03', '00');
    expect(key('hours-overnight'), findsOneWidget);
    await tapKey(t, 'hours-save');
    expect(chilonzor(w).close, '03:00');
    await closeApp(t, w);
  });

  testWidgets('round the clock and back', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    await tapKey(t, 'hours-all-day');
    expect(key('hours-open'), findsNothing);
    await tapKey(t, 'hours-save');
    expect(sent(w), '{open_time: 00:00, close_time: 00:00}');
    await tapKey(t, 'hours-all-day');
    await tapKey(t, 'hours-save');
    expect(chilonzor(w).open, '09:00');
    await closeApp(t, w);
  });

  testWidgets('hours that close the branch right now: said before it is '
      'saved', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    // 13:00 now
    await pick(t, 'hours-open', '18', '00');
    expect(key('hours-closes-now'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('no connection: not saved, what was typed stays', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    await pick(t, 'hours-close', '21', '30');
    w.server.offline = true;
    await tapKey(t, 'hours-save');
    expect(find.textContaining("ilova o'zi qayta yubormaydi"), findsOneWidget);
    expect(find.text('21:30'), findsOneWidget);
    w.server.offline = false;
    await read(t, w);
    expect(chilonzor(w).close, '23:00');
    expect(find.textContaining('Saqlanmadi'), findsOneWidget);
    await tapKey(t, 'hours-save');
    expect(chilonzor(w).close, '21:30');
    await closeApp(t, w);
  });

  testWidgets('a lost answer: read, and then it is known to be saved', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    await pick(t, 'hours-close', '21', '30');
    w.server.fault('/owner/branches/12', kind: FaultKind.lostAnswer);
    await tapKey(t, 'hours-save');
    expect(key('hours-saved'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('somebody else changed them: shown; over what is being typed '
      'the person decides', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openHours(t, w);
    chilonzor(w).open = '10:00';
    await read(t, w);
    expect(find.text('10:00'), findsOneWidget);
    await pick(t, 'hours-close', '21', '30');
    chilonzor(w).close = '22:00';
    await read(t, w);
    expect(find.text('21:30'), findsOneWidget);
    expect(key('hours-changed'), findsOneWidget);
    await tapKey(t, 'hours-take');
    expect(find.text('22:00'), findsOneWidget);
    expect(key('hours-changed'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('during a pause: its end stays, and the page says so', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    chilonzor(w)
      ..status = 'temporarily_closed'
      ..pausedUntil = w.server.now.add(const Duration(minutes: 30));
    await openHours(t, w);
    expect(key('hours-paused'), findsOneWidget);
    await pick(t, 'hours-close', '21', '30');
    await tapKey(t, 'hours-save');
    expect(chilonzor(w).pausedUntil, isNotNull);
    await closeApp(t, w);
  });

  testWidgets('of several branches one is chosen first', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.addBranch(id: 13, name: 'Yunusobod')
      ..open = null
      ..close = null;
    await openHours(t, w, as: 30);
    expect(key('hours-save'), findsNothing);
    await tapKey(t, 'hours-branch-13');
    expect(find.text('Yunusobod'), findsOneWidget);
    expect(key('hours-open'), findsNothing, reason: 'round the clock');
    await closeApp(t, w);
  });

  testWidgets('without the right there is no way in', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    w.server.staff[31]!.permissions = <String>{'orders.view'};
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'shell-settings');
    expect(key('settings-hours'), findsNothing);
    await closeApp(t, w);
  });
}
