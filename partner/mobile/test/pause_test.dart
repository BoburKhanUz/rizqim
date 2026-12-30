import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/shell_harness.dart';

/// "Pauza": the button beside the orders, the line while it lasts, and the ways it goes wrong.
void main() {
  Finder key(String k) => find.byKey(Key(k));
  FakeBranch chilonzor(ShellWorld w) => w.server.branches[12]!;

  /// The minute of the app's own clock goes by with the server's.
  Future<void> pass(WidgetTester t, ShellWorld w, Duration d) async {
    w.server.advance(d);
    await t.pump(const Duration(seconds: 1));
    await settle(t);
  }

  testWidgets('one press from the orders, one more for how long; the line says '
      'what is left by the server\'s time, whatever the phone\'s clock says', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.phoneAhead = const Duration(hours: 5);
    await openApp(t, w, signedIn: 31);
    expect(key('pause-strip'), findsNothing);
    await tapKey(t, 'pause-button');
    for (final String k in <String>['15', '30', '60', '120', 'close']) {
      expect(key('pause-$k'), findsOneWidget, reason: k);
    }
    // 13:00 now, open until 23:00
    expect(find.textContaining('23:00'), findsOneWidget);
    await tapKey(t, 'pause-30');
    expect(chilonzor(w).status, 'temporarily_closed');
    expect(key('pause-30'), findsNothing, reason: 'the sheet is closed');
    expect(find.textContaining('30:00'), findsOneWidget);
    expect(find.textContaining('13:30'), findsOneWidget);
    await pass(t, w, const Duration(minutes: 10, seconds: 5));
    expect(find.textContaining('19:55'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('"Ochish" opens at once, without a question', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-close');
    expect(chilonzor(w).pausedUntil, DateTime.utc(2027, 1, 15, 18));
    await tapKey(t, 'pause-open');
    expect(chilonzor(w).status, 'active');
    expect(key('pause-strip'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('while it lasts the same button gives it another length', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-120');
    await tapKey(t, 'pause-button');
    expect(key('pause-sheet-open'), findsOneWidget);
    await tapKey(t, 'pause-15');
    expect(
      chilonzor(w).pausedUntil,
      w.server.now.add(const Duration(minutes: 15)),
    );
    await closeApp(t, w);
  });

  testWidgets('at zero: "opens now", until the server has opened it', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.pausesEndAfter = const Duration(seconds: 40);
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-15');
    await pass(t, w, const Duration(minutes: 15, seconds: 10));
    expect(find.textContaining('Hozir ochiladi'), findsOneWidget);
    expect(find.textContaining('0:00'), findsNothing);
    w.server.advance(const Duration(seconds: 40));
    await read(t, w);
    expect(key('pause-strip'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('back from the background: what is left is right, and one that '
      'ended meanwhile is gone', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-60');
    setAppState(t, toBackground);
    w.server.advance(const Duration(minutes: 20));
    setAppState(t, toFront);
    await settle(t);
    expect(find.textContaining('40:00'), findsOneWidget);
    setAppState(t, toBackground);
    w.server.advance(const Duration(minutes: 50));
    setAppState(t, toFront);
    await settle(t);
    expect(key('pause-strip'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('somebody else paused it: the line comes by itself; and their '
      '"open" while the sheet is open is seen in it', (WidgetTester t) async {
    final FakePartnerServer server = FakePartnerServer();
    final ShellWorld w = ShellWorld(server: server, live: server.live());
    await openApp(t, w, signedIn: 31);
    chilonzor(w)
      ..status = 'temporarily_closed'
      ..pausedUntil = server.now.add(const Duration(minutes: 25));
    server
      ..markChanged()
      ..heartbeat();
    await settle(t);
    expect(find.textContaining('25:00'), findsOneWidget);
    await tapKey(t, 'pause-button');
    chilonzor(w)
      ..status = 'active'
      ..pausedUntil = null;
    server
      ..markChanged()
      ..heartbeat();
    await settle(t);
    expect(key('pause-sheet-open'), findsNothing);
    expect(key('pause-15'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('no connection: it says so, sends nothing later, and does not '
      'claim to be paused', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    w.server.offline = true;
    await tapKey(t, 'pause-30');
    expect(find.textContaining("ilova o'zi qayta yubormaydi"), findsOneWidget);
    final int asked = w.server.requestsTo('/pause').length;
    w.server.offline = false;
    await read(t, w);
    expect(w.server.requestsTo('/pause'), hasLength(asked));
    expect(find.textContaining("pauza qo'yilmadi"), findsOneWidget);
    expect(chilonzor(w).status, 'active');
    await tapKey(t, 'pause-30');
    expect(key('pause-strip'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('a lost answer: it reads the branch and shows what is true', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    w.server
      ..fault('/pause', kind: FaultKind.lostAnswer)
      ..fault('/owner/branches', times: 1, method: 'GET');
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-30');
    // Nothing could be read yet: not known, and the way back is there
    expect(find.textContaining("ilova o'zi qayta yubormaydi"), findsOneWidget);
    await read(t, w);
    expect(key('pause-30'), findsNothing, reason: 'the sheet is closed');
    expect(find.textContaining('30:00'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('a lost answer to "Ochish": the line says that it is not known', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-30');
    w.server
      ..fault('/pause', kind: FaultKind.lostAnswer)
      ..fault('/owner/branches', times: 1, method: 'GET');
    await tapKey(t, 'pause-open');
    expect(key('pause-unsure'), findsOneWidget);
    await read(t, w);
    expect(key('pause-unsure'), findsNothing);
    expect(key('pause-strip'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('another length without an answer, and the server never got it: '
      'it says that the time is the old one', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-15');
    final DateTime before = chilonzor(w).pausedUntil!;
    await tapKey(t, 'pause-button');
    w.server.offline = true;
    await tapKey(t, 'pause-120');
    w.server.offline = false;
    await read(t, w);
    expect(chilonzor(w).pausedUntil, before, reason: 'not made');
    expect(
      find.descendant(
        of: key('pause-problem'),
        matching: find.textContaining("vaqti o'zgarmadi"),
      ),
      findsOneWidget,
    );
    expect(key('pause-120'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('another length whose answer alone was lost: the sheet closes', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-15');
    await tapKey(t, 'pause-button');
    w.server.fault('/pause', kind: FaultKind.lostAnswer);
    await tapKey(t, 'pause-120');
    await read(t, w);
    expect(key('pause-120'), findsNothing);
    expect(find.textContaining('15:00'), findsOneWidget);
    // Until closing twice is the same moment: that is what was asked for
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-close');
    await tapKey(t, 'pause-button');
    w.server.offline = true;
    await tapKey(t, 'pause-close');
    w.server.offline = false;
    await read(t, w);
    expect(key('pause-close'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('"Ochish" on a branch that somebody closed by hand a moment ago: '
      'it says that the branch is still closed', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    Future<void> closedByHand() async {
      await tapKey(t, 'pause-button');
      await tapKey(t, 'pause-15');
      chilonzor(w)
        ..status = 'inactive'
        ..pausedUntil = null;
    }

    await closedByHand();
    await tapKey(t, 'pause-open');
    expect(chilonzor(w).status, 'inactive');
    expect(key('pause-strip'), findsNothing);
    expect(find.textContaining("yopib qo'yilgan"), findsOneWidget);
    // The same from the sheet
    chilonzor(w).status = 'active';
    await read(t, w);
    await t.pump(const Duration(seconds: 7));
    await settle(t);
    expect(find.textContaining("yopib qo'yilgan"), findsNothing);
    await closedByHand();
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-sheet-open');
    expect(key('pause-sheet-open'), findsNothing);
    expect(find.textContaining("yopib qo'yilgan"), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('"Ochish" outside the working hours says so', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await tapKey(t, 'pause-15');
    chilonzor(w)
      ..open = '18:00'
      ..close = '03:00';
    await tapKey(t, 'pause-open');
    expect(chilonzor(w).status, 'active');
    expect(find.textContaining('ish vaqti emas'), findsOneWidget);
    await closeApp(t, w);
  });

  group('refused, in the person\'s language', () {
    testWidgets('closed by hand meanwhile', (WidgetTester t) async {
      final ShellWorld w = ShellWorld(language: AppLanguage.ru);
      await openApp(t, w, signedIn: 31);
      await tapKey(t, 'pause-button');
      chilonzor(w).status = 'temporarily_closed';
      await tapKey(t, 'pause-30');
      expect(find.textContaining('Филиал уже закрыт'), findsWidgets);
      expect(key('pause-strip'), findsNothing);
      expect(key('pause-30'), findsNothing);
      await closeApp(t, w);
    });

    testWidgets('no closing time any more, and outside the hours', (
      WidgetTester t,
    ) async {
      final ShellWorld w = ShellWorld(language: AppLanguage.ru);
      await openApp(t, w, signedIn: 31);
      await tapKey(t, 'pause-button');
      chilonzor(w)
        ..open = null
        ..close = null;
      await tapKey(t, 'pause-close');
      expect(find.textContaining('круглосуточно'), findsOneWidget);
      // Read again: the choice is not there any more
      expect(key('pause-close'), findsNothing);
      chilonzor(w)
        ..open = '09:00'
        ..close = '23:00';
      await read(t, w);
      chilonzor(w)
        ..open = '18:00'
        ..close = '03:00';
      await tapKey(t, 'pause-close');
      expect(find.textContaining('не в рабочих часах'), findsOneWidget);
      expect(key('pause-15'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('the branch is gone; the server has no pauses yet (501)', (
      WidgetTester t,
    ) async {
      final ShellWorld w = ShellWorld(language: AppLanguage.ru);
      await openApp(t, w, signedIn: 31);
      await tapKey(t, 'pause-button');
      w.server.fault(
        '/pause',
        kind: FaultKind.status,
        fixture: 'pause.start.404.not_found',
      );
      await tapKey(t, 'pause-15');
      expect(find.textContaining('Филиал не найден'), findsOneWidget);
      w.server.fault('/pause', kind: FaultKind.status, status: 501);
      await tapKey(t, 'pause-15');
      expect(find.textContaining('на сервере ещё нет'), findsOneWidget);
      expect(key('pause-unsure'), findsNothing);
      await closeApp(t, w);
    });
  });

  testWidgets('a branch closed by hand: said, and no way to open it here', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    chilonzor(w).status = 'temporarily_closed';
    await openApp(t, w, signedIn: 31);
    expect(key('pause-strip'), findsNothing);
    await tapKey(t, 'pause-button');
    expect(key('pause-closed'), findsOneWidget);
    expect(key('pause-15'), findsNothing);
    expect(key('pause-sheet-open'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('round the clock: "until closing" is not offered', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    chilonzor(w)
      ..open = null
      ..close = null;
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    expect(key('pause-120'), findsOneWidget);
    expect(key('pause-close'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('who may not does not see the button, only the state', (
    WidgetTester t,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.staff[31]!.permissions = <String>{'orders.view', 'orders.manage'};
    chilonzor(w)
      ..status = 'temporarily_closed'
      ..pausedUntil = w.server.now.add(const Duration(minutes: 25));
    await openApp(t, w, signedIn: 31);
    expect(key('pause-button'), findsNothing);
    expect(key('pause-strip'), findsOneWidget);
    expect(key('pause-open'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('a server that has no pauses: no button', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/owner/branches')) return null;
      return const FakeResponse(200, <String, Object?>{
        'success': true,
        'data': <Object?>[
          <String, Object?>{'id': 12, 'name': 'Chilonzor', 'status': 'active'},
        ],
      });
    };
    await openApp(t, w, signedIn: 31);
    expect(key('pause-button'), findsNothing);
    await closeApp(t, w);
  });

  testWidgets('the owner of several branches is asked which one; each paused '
      'one is named', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    w.server.addBranch(id: 13, name: 'Yunusobod');
    await openApp(t, w, signedIn: 30);
    await tapKey(t, 'pause-button');
    expect(key('pause-15'), findsNothing);
    await tapKey(t, 'pause-branch-13');
    await tapKey(t, 'pause-15');
    expect(w.server.branches[13]!.pausedUntil, isNotNull);
    expect(chilonzor(w).pausedUntil, isNull);
    expect(
      find.descendant(
        of: key('pause-strip'),
        matching: find.textContaining('Yunusobod'),
      ),
      findsOneWidget,
    );
    // With a branch chosen nobody is asked
    w.session.selectBranch(12);
    await settle(t);
    expect(key('pause-strip'), findsNothing);
    await tapKey(t, 'pause-button');
    expect(key('pause-15'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('several paused at once: one line with every name and time, and '
      'the way to each', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    w.server.addBranch(id: 13, name: 'Yunusobod');
    for (final (int id, int minutes) in <(int, int)>[(12, 30), (13, 60)]) {
      w.server.branches[id]!
        ..status = 'temporarily_closed'
        ..pausedUntil = w.server.now.add(Duration(minutes: minutes));
    }
    await openApp(t, w, signedIn: 30);
    final Finder line = find.descendant(
      of: key('pause-strip'),
      matching: key('pause-many'),
    );
    expect(line, findsOneWidget);
    for (final String part in <String>['Chilonzor (13:', 'Yunusobod (14:00)']) {
      expect(
        find.descendant(of: line, matching: find.textContaining(part)),
        findsOneWidget,
        reason: part,
      );
    }
    await tapKey(t, 'pause-choose');
    await tapKey(t, 'pause-branch-13');
    await tapKey(t, 'pause-sheet-open');
    expect(w.server.branches[13]!.pausedUntil, isNull);
    // One is left: its own line
    expect(key('pause-many'), findsNothing);
    expect(key('pause-open'), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('in very large letters what is left and "Ochish" are in sight, '
      'over the other notices', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    chilonzor(w)
      ..status = 'temporarily_closed'
      ..pausedUntil = w.server.now.add(const Duration(minutes: 30));
    await openApp(t, w, signedIn: 31, size: smallPhone, textScale: 2);
    expect(find.textContaining('30:00').hitTestable(), findsOneWidget);
    expect(key('pause-open').hitTestable(), findsOneWidget);
    await closeApp(t, w);
  });

  testWidgets('pressed twice, it is sent once', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'pause-button');
    await t.tap(key('pause-30'));
    await t.tap(key('pause-30'));
    await settle(t);
    expect(w.server.requestsTo('/pause', method: 'POST'), hasLength(1));
    await closeApp(t, w);
  });

  testWidgets('it is there beside every section', (WidgetTester t) async {
    final ShellWorld w = ShellWorld();
    await openApp(t, w, signedIn: 31);
    await tapKey(t, 'nav-/stoplist');
    expect(key('pause-button'), findsOneWidget);
    expect(w.data.session.can(PartnerPermission.branchesManage), isTrue);
    await closeApp(t, w);
  });
}
