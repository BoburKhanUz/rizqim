import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';

import 'shell_harness.dart';
import 'shell_scenes.dart' show SceneLook, SceneOpener;

Future<void> _open(WidgetTester t, ShellWorld w, SceneLook l, {int as = 31}) =>
    openApp(
      t,
      w,
      signedIn: as,
      size: l.size,
      textScale: l.textScale,
      themeMode: l.themeMode,
    );

void _pause(ShellWorld w, int branch, Duration left) =>
    w.server.branches[branch]!
      ..status = 'temporarily_closed'
      ..pausedUntil = w.server.now.add(left);

/// The rows of the stop-list are built as they come into sight.
Future<void> _tapRow(WidgetTester t, String key) async {
  await t.scrollUntilVisible(
    find.byKey(Key(key)),
    120,
    scrollable: find
        .descendant(
          of: find.byType(CustomScrollView),
          matching: find.byType(Scrollable),
        )
        .first,
  );
  await tapKey(t, key);
}

/// With [causes]: also dishes not on sale because of another entry of the stop-list.
void _menu(ShellWorld w, {bool causes = false}) {
  final FakePartnerServer s = w.server;
  final FakeDish pizza = s.addDish(
    'Pitsa Margarita, katta oilaviy, pishlog\'i ikki hissa',
    variants: <String>['Kichik (25 sm)', "O'rta (30 sm)", 'Katta (40 sm)'],
  );
  final FakeDish lagman = s.addDish("Lag'mon");
  s
    ..addDish('Osh', batchTracked: true)
    ..addDish('Choy');
  if (causes) {
    s
      ..addDish('Lazanya').needs.add(900)
      ..addDish('Kompleks 1').parts.add(lagman.id);
  }
  pizza.variants.last
    ..isActive = false
    ..hiddenReason = 'mavsumiy';
  s
    ..stop(
      StopSubject.product,
      lagman.id,
      by: 32,
      reason: "go'sht tugadi, ertalab keladi",
      until: s.now.add(const Duration(hours: 3)),
    )
    ..stop(StopSubject.variant, pizza.variants.first.id, by: 31)
    ..stop(StopSubject.ingredient, 900, name: 'Mozzarella', by: 32);
}

/// Every screen and state of the pause, the working hours and the stop-list, by name.
final Map<String, SceneOpener> branchScenes = <String, SceneOpener>{
  'orders_with_button': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.addOrder();
    await _open(t, w, l);
    await muteAll(t);
  },
  'orders_paused': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    w.server.addOrder(status: OrderStatus.preparing);
    await _open(t, w, l);
    await muteAll(t);
  },
  'orders_two_paused': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    _pause(w, 13, const Duration(hours: 1, minutes: 59));
    await _open(t, w, l, as: 30);
  },
  'pause_sheet': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await tapKey(t, 'pause-button');
  },
  'pause_sheet_paused': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    await _open(t, w, l);
    await tapKey(t, 'pause-button');
  },
  'pause_sheet_which': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 13, const Duration(minutes: 24, seconds: 10));
    await _open(t, w, l, as: 30);
    await tapKey(t, 'pause-button');
  },
  'pause_no_answer': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l);
    await tapKey(t, 'pause-button');
    w.server.offline = true;
    await tapKey(t, 'pause-30');
    await t.drag(find.byType(Scrollable).last, const Offset(0, 2000));
    await settle(t);
  },
  'pause_by_hand': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.branches[12]!.status = 'temporarily_closed';
    await _open(t, w, l);
    await tapKey(t, 'pause-button');
  },
  'pause_not_changed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    await _open(t, w, l);
    await tapKey(t, 'pause-button');
    w.server.offline = true;
    await tapKey(t, 'pause-120');
    w.server.offline = false;
    await read(t, w);
  },
  'pause_opened_still_closed':
      (WidgetTester t, ShellWorld w, SceneLook l) async {
        _pause(w, 12, const Duration(minutes: 24, seconds: 10));
        await _open(t, w, l);
        w.server.branches[12]!
          ..status = 'inactive'
          ..pausedUntil = null;
        await tapKey(t, 'pause-open');
      },
  'pause_unsure': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    await _open(t, w, l);
    w.server.offline = true;
    await tapKey(t, 'pause-open');
  },
  'hours': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _pause(w, 12, const Duration(minutes: 24, seconds: 10));
    w.server.branches[12]!
      ..open = '10:00'
      ..close = '03:00';
    await _open(t, w, l);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-hours');
  },
  'hours_all_day': (WidgetTester t, ShellWorld w, SceneLook l) async {
    w.server.branches[12]!
      ..open = null
      ..close = null;
    await _open(t, w, l);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-hours');
  },
  'hours_which': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _open(t, w, l, as: 30);
    await tapKey(t, 'shell-settings');
    await tapKey(t, 'settings-hours');
  },
  'stoplist_menu': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _menu(w, causes: true);
    await _open(t, w, l);
    await tapKey(t, 'nav-/stoplist');
  },
  'stoplist_stopped': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _menu(w);
    await _open(t, w, l);
    await tapKey(t, 'nav-/stoplist');
    await tapKey(t, 'stoplist-tab-stopped');
  },
  'stoplist_until': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _menu(w);
    await _open(t, w, l);
    await tapKey(t, 'nav-/stoplist');
    await tapKey(t, 'stoplist-tab-stopped');
    await _tapRow(
      t,
      'stop-${w.server.stops.values.firstWhere((FakeStop s) => s.type == StopSubject.product).id}',
    );
  },
  'stoplist_failed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _menu(w);
    await _open(t, w, l);
    await tapKey(t, 'nav-/stoplist');
    w.server.offline = true;
    await _tapRow(
      t,
      'dish-${w.server.dishes.values.firstWhere((FakeDish d) => d.name == 'Choy').id}',
    );
    await tapKey(t, 'until-manual');
  },
  'stoplist_which': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _menu(w);
    await _open(t, w, l, as: 30);
    await tapKey(t, 'nav-/stoplist');
  },
};
