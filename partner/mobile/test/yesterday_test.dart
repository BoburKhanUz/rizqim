import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus, nbsp;
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/shell_harness.dart';
import 'support/shots.dart';

typedef _Day = Map<String, Object?>;

const String _route = '/day-story';

Finder _key(String k) => find.byKey(Key(k));

/// Every text under [key], in one string, with plain spaces.
String _textIn(WidgetTester tester, String key) => tester
    .widgetList<Text>(
      find.descendant(of: _key(key), matching: find.byType(Text)),
    )
    .map((Text t) => t.data ?? '')
    .join(' | ')
    .replaceAll(nbsp, ' ');

/// With nothing in it it is not "on stage".
double _cardHeight(WidgetTester tester) => tester
    .getSize(find.byKey(const Key('today-yesterday'), skipOffstage: false))
    .height;

Color? _colour(WidgetTester tester) =>
    tester.widget<Text>(_key('yesterday-difference')).style?.color;

int _asked(ShellWorld w) => w.server.requestsTo(_route).length;

/// The shop's day of the contract, with [over] in it.
_Day _day(ShellWorld w, [_Day over = const <String, Object?>{}]) =>
    <String, Object?>{...w.server.fixtures.data('day_story'), ...over};

/// [hour] in the store, the night of the 15th to the 16th; the 14th and the 15th had their sales.
ShellWorld _at(int hour, [int minute = 0]) {
  final ShellWorld w = ShellWorld(
    server: FakePartnerServer(
      now: DateTime.utc(2027, 1, hour < 12 ? 16 : 15, hour - 5, minute),
    ),
  );
  w.server
    ..dayStory.tell(_day(w))
    ..dayStory.tell(
      _day(w, const <String, Object?>{
        'date': '2027-01-15',
        'base_date': '2027-01-08',
        'value': '3000000.00',
      }),
    );
  return w;
}

/// The app stays open on the same screen.
Future<void> _later(WidgetTester tester, ShellWorld w, Duration time) async {
  w.server.advance(time);
  await tester.pump(const Duration(seconds: 1));
  await settle(tester);
}

/// The owner's phone with "Bugun" open.
Future<void> _open(WidgetTester tester, ShellWorld w, {int as = 30}) async {
  await openApp(tester, w, signedIn: as, size: const Size(412, 1400));
  await tapKey(tester, 'nav-/today');
}

Future<void> _away(WidgetTester tester, ShellWorld w, Duration time) async {
  setAppState(tester, toBackground);
  w.server.advance(time);
  setAppState(tester, toFront);
  await settle(tester);
}

Future<void> _pull(WidgetTester tester, String from) async {
  await tester.fling(_key(from), const Offset(0, 400), 1000);
  await settle(tester);
  await settle(tester);
}

void main() {
  // Lines as long as on a phone
  setUpAll(loadShotFonts);

  group('the card', () {
    testWidgets('yesterday stands above the figures of today, and opens', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..dayStory.tell(_day(w))
        ..addOrder(status: OrderStatus.delivered);
      await _open(tester, w);
      expect(
        _textIn(tester, 'yesterday-card'),
        "Kechagi kun, foyda | 4 120 000 so'm | 970 000 so'm kam | "
        "o'tgan payshanbaga nisbatan",
      );
      expect(_colour(tester), RzColors.light.danger);
      expect(
        tester.getBottomLeft(_key('yesterday-card')).dy,
        lessThan(tester.getTopLeft(_key('today-scope')).dy),
      );
      await tapKey(tester, 'yesterday-card');
      expect(_key('yesterday-figure'), findsOneWidget);
      await goBack(tester);
      expect(_key('yesterday-card'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('more, almost the same, and a figure without a comparison', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(w.server.fixtures.data('day_story.revenue'));
      await _open(tester, w);
      // Today is empty, yesterday was not
      expect(_key('today-empty'), findsOneWidget);
      expect(
        _textIn(tester, 'yesterday-card'),
        "Kechagi kun, taomlar tushumi | 9 800 000 so'm | 620 000 so'm ko'p | "
        "o'tgan payshanbaga nisbatan",
      );
      expect(_colour(tester), RzColors.light.successSoftFg);

      w.server.dayStory.tell(
        _day(w, const <String, Object?>{
          'direction': 'same',
          'difference': '900.00',
          'reasons': <Object?>[],
        }),
      );
      await _pull(tester, 'today-computed');
      expect(_textIn(tester, 'yesterday-card'), contains("Deyarli o'zgarmadi"));
      expect(_colour(tester), RzColors.light.fgMuted);

      w.server.dayStory.tell(w.server.fixtures.data('day_story.base_open'));
      await _pull(tester, 'today-computed');
      expect(
        _textIn(tester, 'yesterday-card'),
        "Kechagi kun, taxminiy foyda | 4 120 000 so'm",
      );
      await closeApp(tester, w);
    });

    testWidgets('no sales: no card; a shift still open: the short one', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await _open(tester, w);
      expect(_asked(w), 1);
      expect(_key('yesterday-card'), findsNothing);
      expect(_cardHeight(tester), 0);

      w.server.dayStory.tell(w.server.fixtures.data('day_story.open'));
      await _pull(tester, 'today-computed');
      expect(
        _textIn(tester, 'yesterday-card'),
        'Kechagi kun | Smena hali yopilmagan',
      );
      await tapKey(tester, 'yesterday-card');
      expect(_key('yesterday-open'), findsOneWidget);
      expect(
        find.text("Smena yopilgach, kun natijasi shu yerda ko'rinadi."),
        findsOneWidget,
      );
      await closeApp(tester, w);
    });

    testWidgets('today waits for nothing, and does not jump when yesterday '
        'comes', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..dayStory.tell(_day(w))
        ..addOrder(status: OrderStatus.delivered);
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate);
      await _open(tester, w);
      expect(_key('today-revenue'), findsOneWidget);
      expect(_key('yesterday-card'), findsNothing);
      final double at = tester.getTopLeft(_key('today-scope')).dy;
      gate.complete();
      await settle(tester);
      expect(_key('yesterday-card'), findsOneWidget);
      expect(tester.getTopLeft(_key('today-scope')).dy, closeTo(at, 1));
      await closeApp(tester, w);
    });

    for (final (String name, FaultKind kind, int status)
        in <(String, FaultKind, int)>[
          ('no answer', FaultKind.noAnswer, 0),
          ('an error of the server', FaultKind.status, 500),
          ('too many requests', FaultKind.status, 429),
          ('a page of somebody else', FaultKind.html, 200),
        ]) {
      testWidgets('$name: today is whole, and the card stays as it was', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        w.server
          ..dayStory.tell(_day(w))
          ..addOrder(status: OrderStatus.delivered)
          ..fault(_route, kind: kind, status: status);
        await _open(tester, w);
        expect(_key('today-revenue'), findsOneWidget);
        expect(_key('load-problem'), findsNothing);
        expect(_key('yesterday-card'), findsNothing);
        expect(_cardHeight(tester), 0);
        await _away(tester, w, const Duration(minutes: 2));
        expect(_key('yesterday-card'), findsOneWidget);
        w.server.fault(_route, kind: kind, status: status);
        await _pull(tester, 'today-computed');
        expect(_asked(w), 3);
        expect(_key('yesterday-card'), findsOneWidget);
        expect(_key('load-problem'), findsNothing);
        await closeApp(tester, w);
      });
    }

    for (final int status in <int>[403, 404]) {
      testWidgets('$status (no right, an older server): no card, today stays', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        w.server
          ..dayStory.tell(_day(w))
          ..addOrder(status: OrderStatus.delivered);
        await _open(tester, w);
        expect(_key('yesterday-card'), findsOneWidget);
        w.server.fault(
          _route,
          kind: FaultKind.status,
          status: status,
          times: -1,
        );
        await _pull(tester, 'today-computed');
        expect(_key('yesterday-card'), findsNothing);
        expect(_key('today-revenue'), findsOneWidget);
        expect(_key('load-problem'), findsNothing);
        await closeApp(tester, w);
      });
    }

    testWidgets('another branch while the answer is on its way', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13)
        ..dayStory.tell(
          _day(w, const <String, Object?>{'value': '1000000.00'}),
          branchId: 12,
        )
        ..dayStory.tell(
          _day(w, const <String, Object?>{'value': '3000000.00'}),
          branchId: 13,
        );
      await _open(tester, w);
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate);
      w.session.selectBranch(12);
      await settle(tester);
      w.session.selectBranch(13);
      await settle(tester);
      expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
      gate.complete();
      await settle(tester);
      expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
      await closeApp(tester, w);
    });

    testWidgets('midnight is not the end of the business day: the card stays, '
        'asked for again, and at five it is the next one', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _at(23, 55);
      await _open(tester, w);
      await _later(tester, w, const Duration(minutes: 6));
      expect(_textIn(tester, 'yesterday-card'), contains("4 120 000 so'm"));
      expect(_asked(w), 1);
      await _later(tester, w, const Duration(minutes: 4));
      expect(_asked(w), 2);
      // Till 04:55
      for (int m = 15; m < 5 * 60; m += 10) {
        await _later(tester, w, const Duration(minutes: 10));
        expect(_textIn(tester, 'yesterday-card'), contains("4 120 000 so'm"));
      }
      await _later(tester, w, const Duration(minutes: 10));
      expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
      await closeApp(tester, w);
    });

    testWidgets('opened in the night: never the day before yesterday in the '
        'morning, answer or no answer', (WidgetTester tester) async {
      final ShellWorld w = _at(1);
      await _open(tester, w);
      expect(_textIn(tester, 'yesterday-card'), contains("4 120 000 so'm"));
      w.server.fault(_route, times: -1);
      await _later(tester, w, const Duration(minutes: 9));
      expect(_key('yesterday-card'), findsOneWidget);
      await _later(tester, w, const Duration(minutes: 3));
      expect(_key('yesterday-card'), findsNothing);
      await _away(tester, w, const Duration(hours: 9));
      expect(_key('yesterday-card'), findsNothing);
      w.server.faults.clear();
      await _later(tester, w, const Duration(minutes: 10));
      expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
      await closeApp(tester, w);
    });

    testWidgets('asked for every ten minutes while it is looked at, the old '
        'one staying until the answer', (WidgetTester tester) async {
      final ShellWorld w = _at(1);
      await _open(tester, w);
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate);
      await _later(tester, w, const Duration(minutes: 10));
      expect(_asked(w), 2);
      expect(_key('yesterday-card'), findsOneWidget);
      gate.complete();
      await settle(tester);

      // Another section, then the background: nobody looks
      await tapKey(tester, 'nav-/orders');
      await _later(tester, w, const Duration(hours: 1));
      expect(_asked(w), 2);
      await tapKey(tester, 'nav-/today');
      expect(_asked(w), 3);
      setAppState(tester, toBackground);
      await _later(tester, w, const Duration(hours: 1));
      expect(_asked(w), 3);
      // Back: today's figures and the second hand ask at one moment, once
      setAppState(tester, toFront);
      await settle(tester);
      expect(_asked(w), 4);
      await closeApp(tester, w);
    });

    for (final (String name, FaultKind kind, int status)
        in <(String, FaultKind, int)>[
          ('answer', FaultKind.stale, 200),
          ('403', FaultKind.status, 403),
          ('404', FaultKind.status, 404),
        ]) {
      testWidgets('a late $name of an earlier request changes nothing', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        w.server.dayStory.tell(_day(w));
        final Completer<void> gate = Completer<void>();
        w.server.fault(_route, kind: kind, status: status, gate: gate);
        await _open(tester, w);
        w.server.dayStory.tell(
          _day(w, const <String, Object?>{'value': '3000000.00'}),
        );
        await _away(tester, w, const Duration(minutes: 2));
        expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
        gate.complete();
        await settle(tester);
        expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
        await closeApp(tester, w);
      });
    }

    testWidgets(
      'the right to see costs is taken away: the profit goes at once',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        w.server.staff[31]!.permissions = <String>{
          ...w.server.staff[31]!.permissions,
          'costs.view',
        };
        w.server.dayStory.tell(
          _day(w),
          branchId: 12,
          withoutCosts: w.server.fixtures.data('day_story.revenue'),
        );
        await _open(tester, w, as: 31);
        expect(_textIn(tester, 'yesterday-card'), contains('foyda'));
        await tapKey(tester, 'yesterday-card');
        w.server.staff[31]!.permissions = <String>{
          ...w.server.staff[31]!.permissions,
        }..remove('costs.view');
        w.server.fault(_route, times: -1);
        await read(tester, w);
        expect(_key('yesterday-figure'), findsNothing);
        await goBack(tester);
        expect(_key('yesterday-card'), findsNothing);
        w.server.faults.clear();
        await _pull(tester, 'today-computed');
        expect(_textIn(tester, 'yesterday-card'), contains('taomlar tushumi'));
        await closeApp(tester, w);
      },
    );

    testWidgets('no place is kept for a branch that had no card before', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13)
        ..dayStory.tell(_day(w), branchId: 12);
      await _open(tester, w);
      expect(_cardHeight(tester), 0);
      Future<double> waiting(int? branch) async {
        final Completer<void> gate = Completer<void>();
        w.server.fault(_route, kind: FaultKind.slow, gate: gate);
        w.session.selectBranch(branch);
        await settle(tester);
        final double height = _cardHeight(tester);
        gate.complete();
        await settle(tester);
        return height;
      }

      expect(await waiting(12), greaterThan(0));
      expect(_key('yesterday-card'), findsOneWidget);
      expect(await waiting(null), 0);
      expect(await waiting(12), greaterThan(0));
      await closeApp(tester, w);
    });

    testWidgets('back in the morning: today\'s figures stay where they are '
        'while the new day is asked for', (WidgetTester tester) async {
      final ShellWorld w = _at(22);
      await _open(tester, w);
      final double at = tester.getTopLeft(_key('today-scope')).dy;
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate);
      await _away(tester, w, const Duration(hours: 11));
      expect(_key('yesterday-card'), findsNothing);
      expect(tester.getTopLeft(_key('today-scope')).dy, closeTo(at, 1));
      gate.complete();
      await settle(tester);
      expect(_textIn(tester, 'yesterday-card'), contains("3 000 000 so'm"));
      expect(tester.getTopLeft(_key('today-scope')).dy, closeTo(at, 1));
      // Nothing came: no empty place stays
      w.server.fault(_route);
      await _away(tester, w, const Duration(hours: 24));
      expect(_cardHeight(tester), 0);
      await closeApp(tester, w);
    });

    testWidgets('a lost request is asked again after a minute, a few times', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _at(1);
      await _open(tester, w);
      w.server.fault(_route);
      await _later(tester, w, const Duration(minutes: 10));
      expect(_asked(w), 2);
      expect(_key('yesterday-card'), findsOneWidget);
      await _later(tester, w, const Duration(minutes: 1));
      expect(_asked(w), 3);
      expect(_key('yesterday-card'), findsOneWidget);
      await _later(tester, w, const Duration(minutes: 9));
      expect(_asked(w), 3);
      w.server.fault(_route, times: -1);
      for (int i = 0; i < 9; i++) {
        await _later(tester, w, const Duration(minutes: 1));
      }
      // At once, and three times more; then every ten minutes again
      expect(_asked(w), 7);
      await closeApp(tester, w);
    });

    testWidgets('not asked for under another page, nor when today is refused', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(_day(w));
      await _open(tester, w);
      await tapKey(tester, 'yesterday-card');
      final int asked = _asked(w);
      await _later(tester, w, const Duration(minutes: 10));
      // The page alone
      expect(_asked(w), asked + 1);
      await goBack(tester);
      w.server.fault(
        '/partner/today',
        kind: FaultKind.status,
        status: 403,
        times: -1,
      );
      await _pull(tester, 'today-computed');
      expect(_key('today-refused'), findsOneWidget);
      final int before = _asked(w);
      await _later(tester, w, const Duration(minutes: 30));
      expect(_asked(w), before);
      await closeApp(tester, w);
    });

    testWidgets('a failed request does not say that a branch has no card', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13)
        ..dayStory.tell(_day(w))
        ..fault(_route);
      await _open(tester, w);
      expect(_cardHeight(tester), 0);
      w.session.selectBranch(13);
      await settle(tester);
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate);
      w.session.selectBranch(null);
      await settle(tester);
      expect(_cardHeight(tester), greaterThan(0));
      gate.complete();
      await settle(tester);
      await closeApp(tester, w);
    });

    testWidgets('a manager without costs is told of the takings', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(
        _day(w),
        branchId: 12,
        withoutCosts: w.server.fixtures.data('day_story.revenue'),
      );
      await _open(tester, w, as: 31);
      expect(_textIn(tester, 'yesterday-card'), contains('taomlar tushumi'));
      await closeApp(tester, w);
    });
  });

  group('the page', () {
    Future<void> open(WidgetTester tester, ShellWorld w) async {
      await _open(tester, w);
      await tapKey(tester, 'yesterday-card');
    }

    testWidgets('the day, its figure, the reasons and the rest', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(_day(w));
      await open(tester, w);
      expect(
        tester.widget<Text>(_key('yesterday-day')).data,
        '14-yanvar, payshanba',
      );
      expect(
        _textIn(tester, 'yesterday-figure'),
        "Foyda | 4 120 000 so'm | 970 000 so'm kam | "
        "o'tgan payshanbaga nisbatan",
      );
      expect(find.text('Nega kamaydi'), findsOneWidget);
      expect(_textIn(tester, 'yesterday-reasons').split(' | '), <String>[
        "Lag'mon (Chilonzor) erta tugadi",
        "14:10 dan keyin sotilmagan. O'tgan payshanba shu soatdan keyin "
            '22 ta sotilgan.',
        '−560 200',
        "Chegirma ko'p berildi",
        "346 800 so'm berilgan. O'tgan safar 50 000 so'm edi.",
        '−296 800',
        "Go'sht qimmatlashdi",
        "Kilosi 95 000 dan 102 000 so'mga chiqqan, 34 kg ishlatilgan.",
        '−238 000',
        "Onlayn buyurtma ko'paydi",
        "31 ta. O'tgan payshanba 25 ta edi.",
        '+150 000',
        'Boshqa sabablar',
        '−25 000',
      ]);
      await closeApp(tester, w);
    });

    testWidgets('a part of the sales, money given back, a holiday, and nothing '
        'to compare with', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(w.server.fixtures.data('day_story.base_open'));
      await open(tester, w);
      expect(_textIn(tester, 'yesterday-figure').split(' | '), <String>[
        'Taxminiy foyda',
        "4 120 000 so'm",
        "Tannarxi kiritilgan taomlar bo'yicha: sotuvning 86,5 %",
        "Qaytarilgan pul ayirilmagan: 250 000 so'm",
        "Solishtirib bo'lmaydi: 7-yanvar, payshanba kunidagi smena hali "
            'yopilmagan.',
        'Bu kuni bayram edi.',
      ]);
      expect(_key('yesterday-reasons'), findsNothing);

      w.server.dayStory.tell(
        _day(w, const <String, Object?>{
          'state': 'no_base',
          'base_date': null,
          'difference': null,
          'direction': 'none',
        }),
      );
      await _pull(tester, 'yesterday-day');
      expect(
        _textIn(tester, 'yesterday-figure'),
        contains("Solishtirib bo'lmaydi: oldingi to'rt haftaning"),
      );

      w.server.dayStory.tell(
        _day(w, const <String, Object?>{
          'compared_value': '4000000.00',
          'reasons': <Object?>[],
          'other': '-970000.00',
        }),
      );
      await _pull(tester, 'yesterday-day');
      expect(
        _textIn(tester, 'yesterday-figure'),
        endsWith("Faqat retsepti o'zgarmagan taomlar solishtirildi."),
      );
      expect(
        _textIn(tester, 'yesterday-reasons'),
        'Bitta katta sabab topilmadi.',
      );
      await closeApp(tester, w);
    });

    testWidgets('no sales and a day to come', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(_day(w));
      await open(tester, w);
      w.server.dayStory.tell(w.server.fixtures.data('day_story.no_sales'));
      await _pull(tester, 'yesterday-day');
      expect(find.text("Bu kuni sotuv bo'lmagan"), findsOneWidget);
      expect(find.text('14-yanvar, payshanba'), findsOneWidget);
      w.server.dayStory.tell(
        _day(w, const <String, Object?>{'state': 'future', 'value': null}),
      );
      await tester.fling(
        find.text('14-yanvar, payshanba'),
        const Offset(0, 400),
        1000,
      );
      await settle(tester);
      await settle(tester);
      expect(find.text('Bu kun hali kelmagan'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets("a newer server's reasons are in the rest; only such ones are "
        'no "no big reason"', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      final _Day day = _day(w);
      final List<_Day> reasons = (day['reasons']! as List<Object?>)
          .cast<_Day>();
      reasons.first['kind'] = 'rain';
      w.server.dayStory.tell(day);
      await open(tester, w);
      // −560 200 and −25 000
      expect(
        _textIn(tester, 'yesterday-reasons'),
        endsWith('| Boshqa sabablar | −585 200'),
      );
      expect(_textIn(tester, 'yesterday-reasons'), isNot(contains("Lag'mon")));
      for (final _Day r in reasons) {
        r['kind'] = 'rain';
      }
      await _pull(tester, 'yesterday-day');
      expect(
        _textIn(tester, 'yesterday-reasons'),
        'Boshqa sabablar | −970 000',
      );

      // A state no build knows: the figure, and no word of a comparison
      w.server.dayStory.tell(<String, Object?>{...day, 'state': 'forecast'});
      await _pull(tester, 'yesterday-day');
      expect(_textIn(tester, 'yesterday-figure'), "Foyda | 4 120 000 so'm");
      expect(_key('yesterday-reasons'), findsNothing);
      expect(tester.takeException(), isNull);
      await closeApp(tester, w);
    });

    testWidgets('a failed load says so and is tried again; a failed refresh '
        'keeps the figures', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(_day(w));
      await _open(tester, w);
      w.server.fault(_route);
      await tapKey(tester, 'yesterday-card');
      expect(_key('load-problem'), findsOneWidget);
      expect(_key('yesterday-figure'), findsNothing);
      await tapKey(tester, 'load-retry');
      expect(_key('load-problem'), findsNothing);
      expect(_key('yesterday-figure'), findsOneWidget);
      w.server.fault(_route);
      await _pull(tester, 'yesterday-day');
      expect(_key('load-problem'), findsOneWidget);
      expect(_key('yesterday-figure'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('another branch: its own day, never that of the one before', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13, name: 'Yunusobod')
        ..dayStory.tell(_day(w))
        ..dayStory.tell(
          _day(w, const <String, Object?>{'value': '3000000.00'}),
          branchId: 13,
        );
      await open(tester, w);
      final Completer<void> gate = Completer<void>();
      w.server.fault(_route, kind: FaultKind.slow, gate: gate, times: -1);
      w.session.selectBranch(13);
      await settle(tester);
      expect(_key('yesterday-figure'), findsNothing);
      w.session.selectBranch(null);
      await settle(tester);
      gate.complete();
      w.server.faults.clear();
      await settle(tester);
      expect(_textIn(tester, 'yesterday-figure'), contains("4 120 000 so'm"));
      // By hand, with the strip the shell has too
      await tester.tap(_key('branch-picker').last);
      await settle(tester);
      await tapKey(tester, 'branch-13');
      expect(_textIn(tester, 'yesterday-figure'), contains("3 000 000 so'm"));
      await closeApp(tester, w);
    });

    testWidgets('the next morning: a new yesterday, or a failure, never the '
        'old one', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..dayStory.tell(_day(w))
        ..dayStory.tell(
          _day(w, const <String, Object?>{
            'date': '2027-01-15',
            'base_date': '2027-01-08',
          }),
        );
      await open(tester, w);
      final int asked = _asked(w);
      await _away(tester, w, const Duration(seconds: 30));
      expect(_asked(w), asked);
      w.server.fault(_route, times: -1);
      await _away(tester, w, const Duration(hours: 19));
      expect(_key('load-problem'), findsOneWidget);
      expect(_key('yesterday-day'), findsNothing);
      w.server.faults.clear();
      await tapKey(tester, 'load-retry');
      expect(
        tester.widget<Text>(_key('yesterday-day')).data,
        '15-yanvar, juma',
      );
      await closeApp(tester, w);
    });

    testWidgets('left open over the change of the day: the new day, or a '
        'failure, never the old one for long', (WidgetTester tester) async {
      final ShellWorld w = _at(4, 51);
      await open(tester, w);
      String day() => tester.widget<Text>(_key('yesterday-day')).data!;
      expect(day(), '14-yanvar, payshanba');
      // At midnight and until five it is still the same day
      await _later(tester, w, const Duration(minutes: 8));
      expect(day(), '14-yanvar, payshanba');
      w.server.fault(_route, times: -1);
      await _later(tester, w, const Duration(minutes: 2));
      expect(_key('load-problem'), findsOneWidget);
      expect(day(), '14-yanvar, payshanba');
      await _later(tester, w, const Duration(minutes: 10));
      expect(_key('load-problem'), findsOneWidget);
      expect(_key('yesterday-day'), findsNothing);
      w.server.faults.clear();
      await _later(tester, w, const Duration(minutes: 10));
      expect(day(), '15-yanvar, juma');
      await closeApp(tester, w);
    });

    testWidgets('a lost request at night does not take the right day away', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _at(1);
      await open(tester, w);
      w.server.fault(_route);
      await _later(tester, w, const Duration(minutes: 10));
      expect(_key('load-problem'), findsOneWidget);
      await _later(tester, w, const Duration(minutes: 1));
      expect(_key('load-problem'), findsNothing);
      expect(
        tester.widget<Text>(_key('yesterday-day')).data,
        '14-yanvar, payshanba',
      );
      await closeApp(tester, w);
    });

    for (final (String name, FaultKind kind, int status)
        in <(String, FaultKind, int)>[
          ('answer', FaultKind.stale, 200),
          ('403', FaultKind.status, 403),
        ]) {
      testWidgets('a late $name of an earlier request changes nothing', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        w.server.dayStory.tell(_day(w));
        await open(tester, w);
        final Completer<void> gate = Completer<void>();
        // The card below asks too
        w.server.fault(
          _route,
          kind: kind,
          status: status,
          gate: gate,
          times: 2,
        );
        await _away(tester, w, const Duration(minutes: 2));
        w.server.dayStory.tell(
          _day(w, const <String, Object?>{'value': '3000000.00'}),
        );
        await _away(tester, w, const Duration(minutes: 2));
        expect(_textIn(tester, 'yesterday-figure'), contains("3 000 000 so'm"));
        gate.complete();
        await settle(tester);
        expect(_textIn(tester, 'yesterday-figure'), contains("3 000 000 so'm"));
        await closeApp(tester, w);
      });
    }

    testWidgets('the right is taken away: the figures go at once', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.dayStory.tell(_day(w));
      await open(tester, w);
      w.server.staff[30]!.permissions = <String>{'orders.view'};
      await _pull(tester, 'yesterday-day');
      expect(_key('yesterday-figure'), findsNothing);
      expect(_key('today-refused').hitTestable(), findsOneWidget);
      await closeApp(tester, w);
    });
  });
}
