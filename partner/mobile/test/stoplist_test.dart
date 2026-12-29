import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';

import 'support/shell_harness.dart';

void main() {
  Finder key(String k) => find.byKey(Key(k));
  late FakeDish lagman;
  late FakeDish pizza;

  ShellWorld world({FakePartnerServer? server, PartnerLive? live}) {
    final ShellWorld w = ShellWorld(server: server, live: live);
    lagman = w.server.addDish("Lag'mon");
    pizza = w.server.addDish('Pitsa', variants: <String>['Kichik', 'Katta']);
    w.server.addDish('Choy');
    return w;
  }

  Future<void> openList(WidgetTester t, ShellWorld w, {int as = 31}) async {
    await openApp(t, w, signedIn: as);
    await tapKey(t, 'nav-/stoplist');
  }

  bool on(WidgetTester t, String k) => t.widget<SwitchListTile>(key(k)).value;

  testWidgets('off until switched on by hand, and on again', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    await openList(t, w);
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await tapKey(t, 'dish-${lagman.id}');
    await tapKey(t, 'until-manual');
    final FakeStop s = w.server.stops.values.single;
    expect(
      (s.type, s.subjectId, s.until),
      (StopSubject.product, lagman.id, null),
    );
    expect(on(t, 'dish-${lagman.id}'), isFalse);
    await tapKey(t, 'dish-${lagman.id}');
    expect(w.server.stops, isEmpty);
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('for a time: counted by the server\'s clock', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    w.server.phoneAhead = const Duration(hours: -4);
    await openList(t, w);
    await tapKey(t, 'dish-${lagman.id}');
    // 13:00 now; the branch closes at 23:00
    expect(find.textContaining('14:00'), findsOneWidget);
    expect(find.textContaining('23:00'), findsOneWidget);
    await tapKey(t, 'until-1h');
    expect(
      w.server.stops.values.single.until,
      w.server.now.add(const Duration(hours: 1)),
    );
    expect(find.textContaining('14:00'), findsOneWidget);
    // The server ended it: it leaves by itself
    w.server.advance(const Duration(hours: 1, minutes: 1));
    await read(t, w);
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('until the end of the working day, also past midnight', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    w.server.branches[12]!
      ..open = '10:00'
      ..close = '03:00';
    await openList(t, w);
    await tapKey(t, 'dish-${lagman.id}');
    await tapKey(t, 'until-close');
    expect(w.server.stops.values.single.until, DateTime.utc(2027, 1, 15, 22));
    await closeApp(t, w);
  });

  testWidgets('one size alone; with the whole dish off its sizes cannot be '
      'switched', (WidgetTester t) async {
    final ShellWorld w = world();
    await openList(t, w);
    final String katta = 'size-${pizza.variants.last.id}';
    await tapKey(t, katta);
    await tapKey(t, 'until-manual');
    expect(w.server.stops.values.single.type, StopSubject.variant);
    expect(on(t, katta), isFalse);
    expect(on(t, 'dish-${pizza.id}'), isTrue);
    await tapKey(t, 'dish-${pizza.id}');
    await tapKey(t, 'until-manual');
    final SwitchListTile kichik = t.widget(
      key('size-${pizza.variants.first.id}'),
    );
    expect((kichik.value, kichik.onChanged), (false, null));
    await closeApp(t, w);
  });

  testWidgets('what the till stopped is there: its size by its dish, why, by '
      'whom; and can be switched on', (WidgetTester t) async {
    final FakePartnerServer server = FakePartnerServer();
    final ShellWorld w = world(server: server, live: server.live());
    await openList(t, w);
    await tapKey(t, 'stoplist-tab-stopped');
    final FakeStop size = server.stop(
      StopSubject.variant,
      pizza.variants.last.id,
      by: 32,
      reason: 'xamir tugadi',
    );
    server.stop(StopSubject.ingredient, 900, name: 'Pishloq', by: 32);
    await settle(t);
    final Finder row = key('stop-${size.id}');
    for (final String text in <String>[
      'Pitsa',
      'Katta',
      'Nodira',
      'xamir tugadi',
    ]) {
      expect(
        find.descendant(of: row, matching: find.textContaining(text)),
        findsWidgets,
        reason: text,
      );
    }
    expect(find.textContaining('Pishloq'), findsOneWidget);
    await tapKey(t, 'stop-on-${size.id}');
    expect(server.stops.values.single.name, 'Pishloq');
    expect(row, findsNothing);
    await closeApp(t, w);
  });

  testWidgets('a dish without its ingredient is not on sale: it says of what, '
      'and there is nothing to switch', (WidgetTester t) async {
    final FakePartnerServer server = FakePartnerServer();
    final ShellWorld w = world(server: server, live: server.live());
    pizza.needs.add(900);
    await openList(t, w);
    final FakeStop cheese = server.stop(
      StopSubject.ingredient,
      900,
      name: 'Pishloq',
      by: 32,
    );
    await settle(t);
    for (final String k in <String>[
      'dish-${pizza.id}',
      for (final FakeVariant v in pizza.variants) 'size-${v.id}',
    ]) {
      final SwitchListTile row = t.widget(key(k));
      expect((row.value, row.onChanged), (false, null), reason: k);
      expect(
        find.descendant(of: key(k), matching: find.textContaining('Pishloq')),
        findsOneWidget,
        reason: k,
      );
    }
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await tapKey(t, 'stoplist-tab-stopped');
    await tapKey(t, 'stop-on-${cheese.id}');
    await tapKey(t, 'stoplist-tab-menu');
    expect(on(t, 'dish-${pizza.id}'), isTrue);
    expect(on(t, 'size-${pizza.variants.first.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('a set without one of its dishes is off with the name of the '
      'dish; its own stop can be taken off and it stays off', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    final FakeDish set = w.server.addDish('Kompleks')..parts.add(lagman.id);
    w.server
      ..stop(StopSubject.product, set.id, by: 32)
      ..stop(StopSubject.product, lagman.id, by: 32);
    await openList(t, w);
    Finder says(String text) => find.descendant(
      of: key('dish-${set.id}'),
      matching: find.textContaining(text),
    );
    expect(on(t, 'dish-${set.id}'), isFalse);
    expect(says('Stopda'), findsOneWidget);
    expect(says("Lag'mon"), findsOneWidget);
    await tapKey(t, 'dish-${set.id}');
    expect(w.server.stops.values.single.subjectId, lagman.id);
    expect(says("Lag'mon"), findsOneWidget);
    final SwitchListTile row = t.widget(key('dish-${set.id}'));
    expect((row.value, row.onChanged), (false, null));
    // The dish itself is switched on, and the set with it
    await tapKey(t, 'dish-${lagman.id}');
    expect(on(t, 'dish-${set.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('a dish of one size that the till stopped by its size is off', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    w.server.stop(StopSubject.variant, lagman.variants.single.id, by: 32);
    await openList(t, w);
    expect(on(t, 'dish-${lagman.id}'), isFalse);
    await tapKey(t, 'dish-${lagman.id}');
    expect(w.server.stops, isEmpty);
    await closeApp(t, w);
  });

  testWidgets('the time of a stop is changed from the list of the stopped', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    final FakeStop s = w.server.stop(
      StopSubject.product,
      lagman.id,
      by: 32,
      reason: "go'sht yo'q",
    );
    await openList(t, w);
    await tapKey(t, 'stoplist-tab-stopped');
    await tapKey(t, 'stop-${s.id}');
    await tapKey(t, 'until-3h');
    expect(s.until, w.server.now.add(const Duration(hours: 3)));
    expect(s.reason, "go'sht yo'q", reason: 'what the till wrote stays');
    await closeApp(t, w);
  });

  testWidgets('a size hidden in the menu settings says so and is switched on', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    pizza.variants.last
      ..isActive = false
      ..hiddenReason = 'mavsumiy'
      ..sortOrder = 3;
    await openList(t, w);
    expect(find.textContaining('mavsumiy'), findsOneWidget);
    await tapKey(t, 'size-${pizza.variants.last.id}');
    expect(pizza.variants.last.isActive, isTrue);
    expect(pizza.variants.last.sortOrder, 3);
    await closeApp(t, w);
  });

  testWidgets('search: by a part of the name, whatever apostrophe is typed, '
      'and by a size', (WidgetTester t) async {
    final ShellWorld w = world();
    await openList(t, w);
    await typeIn(t, 'stoplist-search', 'LAGʻM');
    expect(key('dish-${lagman.id}'), findsOneWidget);
    expect(key('dish-${pizza.id}'), findsNothing);
    await typeIn(t, 'stoplist-search', 'katta');
    expect(key('dish-${pizza.id}'), findsOneWidget);
    await typeIn(t, 'stoplist-search', 'zzz');
    expect(key('stoplist-nothing'), findsOneWidget);
    await tapKey(t, 'stoplist-search-clear');
    expect(key('dish-${lagman.id}'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('no connection: nothing is stopped, it says so, and nothing is '
      'sent later', (WidgetTester t) async {
    final ShellWorld w = world();
    await openList(t, w);
    await tapKey(t, 'dish-${lagman.id}');
    w.server.offline = true;
    await tapKey(t, 'until-manual');
    expect(find.textContaining("ilova o'zi qayta yubormaydi"), findsOneWidget);
    expect(key('unsure-${lagman.id}'), findsOneWidget);
    final int asked = w.server.requestsTo('/stop-list', method: 'POST').length;
    w.server.offline = false;
    await read(t, w);
    expect(w.server.requestsTo('/stop-list', method: 'POST'), hasLength(asked));
    expect(key('unsure-${lagman.id}'), findsNothing);
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('a lost answer ends as what is true', (WidgetTester t) async {
    final ShellWorld w = world();
    await openList(t, w);
    w.server.fault('/stop-list', method: 'POST', kind: FaultKind.lostAnswer);
    await tapKey(t, 'dish-${lagman.id}');
    await tapKey(t, 'until-manual');
    expect(on(t, 'dish-${lagman.id}'), isFalse);
    await closeApp(t, w);
  });

  testWidgets('back from the background: a stop that ended is gone', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    w.server.stop(
      StopSubject.product,
      lagman.id,
      until: w.server.now.add(const Duration(minutes: 30)),
    );
    await openList(t, w);
    expect(on(t, 'dish-${lagman.id}'), isFalse);
    setAppState(t, toBackground);
    w.server.advance(const Duration(minutes: 40));
    setAppState(t, toFront);
    await settle(t);
    expect(on(t, 'dish-${lagman.id}'), isTrue);
    await closeApp(t, w);
  });

  testWidgets('nothing is read for it while another section is on the screen', (
    WidgetTester t,
  ) async {
    final ShellWorld w = world();
    await openApp(t, w, signedIn: 31);
    expect(w.server.requestsTo('/owner/stop-list'), isEmpty);
    await tapKey(t, 'nav-/stoplist');
    await tapKey(t, 'nav-/orders');
    final int asked = w.server.requestsTo('/owner/stop-list').length;
    expect(asked, 1);
    w.server.markChanged();
    w.data.setForeground(false);
    w.data.setForeground(true);
    await settle(t);
    expect(w.server.requestsTo('/owner/stop-list'), hasLength(asked));
    await closeApp(t, w);
  });

  testWidgets('without the right there is no section', (WidgetTester t) async {
    final ShellWorld w = world();
    w.server.staff[31]!.permissions = <String>{'orders.view', 'menu.view'};
    await openApp(t, w, signedIn: 31);
    expect(key('nav-/stoplist'), findsNothing);
    expect(w.server.requestsTo('/owner/stop-list'), isEmpty);
    await closeApp(t, w);
  });

  testWidgets('the owner of several branches chooses one: a stop is of one '
      'branch', (WidgetTester t) async {
    final ShellWorld w = world();
    w.server.addBranch(id: 13, name: 'Yunusobod');
    await openList(t, w, as: 30);
    expect(key('dish-${lagman.id}'), findsNothing);
    await tapKey(t, 'stoplist-branch-13');
    await tapKey(t, 'dish-${lagman.id}');
    await tapKey(t, 'until-manual');
    expect(w.server.stops.values.single.branchId, 13);
    await closeApp(t, w);
  });
}
