import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/courier_cash/courier_cash_page.dart';
import 'package:rizqim_cashier/src/features/shift/shift_report_mapping.dart';
import 'package:rizqim_cashier/src/features/shift/z_close_page.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// K2-P: the courier's money at the till: receive, payout, every refusal, the manager's PIN, a double press, a lost
/// answer, offline, and the block beside X and Z that never holds them up.
void main() {
  Finder byKey(String key) => find.byKey(ValueKey<String>(key));

  // The sums the fake seeds, from the contract's fixture, in whole so'm
  final List<Map<String, Object?>> accounts =
      (courierFixtureData('pos.courier_cash')! as List<Object?>)
          .cast<Map<String, Object?>>();
  int somOf(int courier, String field) {
    final Map<String, Object?> a = accounts.singleWhere(
      (Map<String, Object?> a) =>
          (a['courier']! as Map<String, Object?>)['id'] == courier,
    );
    final double som = double.parse(a[field]! as String);
    if (som <= 0 || som != som.roundToDouble()) {
      throw StateError('the fixture: $courier $field is $som');
    }
    return som.round();
  }

  /// What 41 has to pay before the pickup, what the store owes 42, what 43 left with.
  final int due = somOf(41, 'max_receivable');
  final int credit = somOf(42, 'max_payout');
  final int debt = somOf(43, 'balance');

  Iterable<RequestOptions> asked(P22 p) =>
      p.h.adapter.to('GET', '/courier-cash');
  Iterable<RequestOptions> writes(P22 p) =>
      p.h.adapter.to('POST', '/courier-cash');
  List<Object?> keysOf(P22 p) => <Object?>[
    for (final RequestOptions r in writes(p)) r.headers['Idempotency-Key'],
  ];
  Map<String, Object?> bodyOf(RequestOptions o) => o.data is Map
      ? (o.data! as Map<Object?, Object?>).cast<String, Object?>()
      : (jsonDecode(o.data! as String) as Map<Object?, Object?>)
            .cast<String, Object?>();

  Iterable<Map<String, Object?>> moves(P22 p) => p.backend.movements.where(
    (Map<String, Object?> m) => m['category'] == 'courier',
  );

  bool enabled(WidgetTester tester, String key) =>
      tester.widget<RzButton>(byKey(key)).onPressed != null;

  /// The till with couriers and an open shift, on the shift screen.
  Future<P22> till(
    WidgetTester tester, {
    Size size = const Size(1280, 800),
    SyncStore? offlineStore,
    String openingCash = '100000.00',
    bool realtime = true,
  }) async {
    final P22 p = P22(offlineStore: offlineStore, realtime: realtime);
    p.backend.seedCouriers();
    p.state.openShift(openingCash: openingCash);
    await pumpHome(tester, p.h, size: size);
    if (find.byType(NavigationRail).evaluate().isNotEmpty) {
      await openSection(tester, 'Smena');
    } else {
      await tester.tap(
        find.descendant(
          of: find.byType(NavigationBar),
          matching: find.text('Smena'),
        ),
      );
      await tester.pumpAndSettle();
    }
    return p;
  }

  /// Chooses the courier, counts [som] and answers the question.
  Future<void> count(WidgetTester tester, int courier, String som) async {
    await tapKey(tester, 'courier-$courier');
    await enter(tester, 'courier-amount', som);
    await tapKey(tester, 'courier-confirm');
  }

  /// The top of the shift screen again (the list builds only what is near).
  Future<void> top(WidgetTester tester) async {
    await tester.drag(find.byType(ListView).first, const Offset(0, 4000));
    await tester.pumpAndSettle();
  }

  Future<void> pumps(WidgetTester tester) async {
    for (var i = 0; i < 10; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  /// The first [times] writes reach the server, their answers do not.
  void lose(P22 p, {int times = 1, bool reaches = true, bool stays = false}) {
    var left = times;
    p.h.adapter.respond = (RequestOptions o) {
      if (left == 0 ||
          o.method != 'POST' ||
          !o.uri.path.contains('/courier-cash/')) {
        return null;
      }
      left--;
      // The connection does not come back by itself
      if (stays) p.h.adapter.offline = true;
      if (reaches) {
        p.state.handle(
          o.method,
          o.uri.path,
          o.uri.queryParameters,
          o.data,
          (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
          idempotencyKey: o.headers['Idempotency-Key'] as String?,
        );
      }
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
  }

  group('switched off', () {
    for (final (String name, Object? features) in <(String, Object?)>[
      ('an older server without `features`', null),
      ('`courier_app` false', <String, Object?>{'courier_app': false}),
    ]) {
      testWidgets('$name: the till as before, nothing new is asked', (
        WidgetTester tester,
      ) async {
        final P22 p = P22();
        if (features != null) p.state.bootstrapExtras['features'] = features;
        await pumpHome(tester, p.h);
        await openSection(tester, 'Smena');
        expect(byKey('courier-shift-closed'), findsNothing);
        await enter(tester, 'opening-cash', '100000');
        await tapKey(tester, 'shift-open');
        expect(find.text('Kuryerlar puli'), findsNothing);
        expect(byKey('courier-receive'), findsNothing);
        expect(byKey('courier-payout'), findsNothing);
        await tapKey(tester, 'x-report');
        expect(find.textContaining('Kuryer'), findsNothing);
        await tapButton(tester, 'Yopish');
        await tapKey(tester, 'z-open');
        expect(find.textContaining('Kuryer'), findsNothing);
        await enter(tester, 'denom-100000', '1');
        await tapKey(tester, 'z-close');
        expect(p.state.shift, isNull);
        expect(p.receipts.last.toLowerCase(), isNot(contains('kuryer')));
        expect(
          p.h.adapter.requests.where(
            (RequestOptions r) => r.uri.path.contains('courier'),
          ),
          isEmpty,
        );
      });
    }
  });

  testWidgets(
    'receive: the courier, what they have to pay, count, confirm; the drawer, the shift and the label',
    (WidgetTester tester) async {
      final P22 p = await till(tester);
      expect(
        find.textContaining('sotuv qilib urmang'),
        findsOneWidget,
        reason: 'the warning stands beside the entry',
      );
      await tapKey(tester, 'courier-receive');
      expect(find.text('Kuryerdan pul qabul qilish'), findsWidgets);
      expect(byKey('courier-not-a-sale'), findsOneWidget);
      expect(find.text('Sardor Aliyev'), findsOneWidget);
      expect(find.text('Buyurtma: K7M2QX'), findsOneWidget);
      // Left the store, still owes; the store owes the third one: nothing to take
      expect(find.text('Bekzod Rahimov (ishlamayapti)'), findsOneWidget);
      expect(find.text("Topshiradigan puli yo'q"), findsOneWidget);
      expect(tester.widget<ListTile>(byKey('courier-42')).enabled, isFalse);

      await tapKey(tester, 'courier-41');
      expect(
        find.text('Buyurtma K7M2QX (olib ketishdan oldin)'),
        findsOneWidget,
      );
      expect(find.text('Topshirishi kerak'), findsOneWidget);
      expect(find.text(uzs(due)), findsWidgets);
      // Nothing counted yet: nothing is filled in for the cashier
      expect(enabled(tester, 'courier-confirm'), isFalse);
      await tapKey(tester, 'courier-all');
      await enter(tester, 'courier-note', 'ertalabki');
      await tapKey(tester, 'courier-confirm');
      expect(
        find.text(
          'Sardor Aliyev: ${uzs(due)} qabul qilinadi. Pulni sanadingizmi?',
        ),
        findsOneWidget,
      );
      expect(writes(p), isEmpty);
      final int kicks = p.drawerKicks;
      await tapButton(tester, 'Ha, sanadim');

      expect(bodyOf(writes(p).single), <String, Object?>{
        'counted_amount': '$due.00',
        'note': 'ertalabki',
        'shift_uuid': p.state.shift!['uuid'],
        'approval_token': null,
      });
      expect(
        find.text('Sardor Aliyev: ${uzs(due)} qabul qilindi.'),
        findsOneWidget,
      );
      expect(p.drawerKicks, kicks + 1);
      // Back at the list, without what was paid
      expect(find.text('Kuryerni tanlang'), findsOneWidget);
      expect(tester.widget<ListTile>(byKey('courier-41')).enabled, isFalse);

      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.text('Kirim · Kuryer puli'), findsOneWidget);
      await top(tester);
      expect(find.text(uzs(100000 + due)), findsWidgets, reason: 'the drawer');
    },
  );

  /// A courier on the way with 200 000 of food, 100 000 more accepted, both within a limit of 500 000.
  FakeCourier carrying() => FakeCourier(44, 'Olim Karimov')
    ..ownLimit = 50000000
    ..held = 20000000
    ..orders.add((code: 'Q2W3E4', uuid: 'd-44', goods: 10000000));

  testWidgets(
    'food within the limit is nobody\'s debt: nothing "to hand over", the most is named and never filled in',
    (WidgetTester tester) async {
      final P22 p = await till(tester);
      p.backend.couriers.add(carrying());
      await tapKey(tester, 'courier-receive');
      expect(
        find.descendant(
          of: byKey('courier-44'),
          matching: find.textContaining("Topshiradigan puli yo'q"),
        ),
        findsOneWidget,
      );
      expect(find.text(uzs(300000)), findsNothing);
      await tapKey(tester, 'courier-44');
      expect(find.text('Topshirishi kerak'), findsNothing);
      expect(find.textContaining("Kuryerdagi restoran puli"), findsNothing);
      expect(byKey('courier-all'), findsNothing);
      expect(
        find.descendant(
          of: byKey('courier-most'),
          matching: find.text(uzs(300000)),
        ),
        findsOneWidget,
      );
      expect(
        tester.widget<TextField>(byKey('courier-amount')).controller!.text,
        isEmpty,
      );
      // He may still pay ahead
      await enter(tester, 'courier-amount', '300001');
      expect(enabled(tester, 'courier-confirm'), isFalse);
      await enter(tester, 'courier-amount', '100000');
      await tapKey(tester, 'courier-confirm');
      await tapButton(tester, 'Ha, sanadim');
      expect(moves(p), hasLength(1));
    },
  );

  testWidgets(
    'a debt and an order to be paid for: the debt is asked for once, the food in hand not at all',
    (WidgetTester tester) async {
      final P22 p = await till(tester);
      // The server's `due` of the order has the debt in it: 125 000
      p.backend.couriers.add(
        FakeCourier(44, 'Olim Karimov')
          ..balance = 5000000
          ..orders.add((code: 'Q2W3E4', uuid: 'd-44', goods: 7500000)),
      );
      await tapKey(tester, 'courier-receive');
      await tapKey(tester, 'courier-44');
      Finder due(int som) => find.descendant(
        of: byKey('courier-due'),
        matching: find.text(uzs(som)),
      );
      expect(due(125000), findsOneWidget);
      expect(find.text(uzs(50000)), findsOneWidget);
      expect(find.text(uzs(75000)), findsOneWidget);
      await tapKey(tester, 'courier-all');
      await tapKey(tester, 'courier-confirm');
      await tapButton(tester, 'Ha, sanadim');
      expect(bodyOf(writes(p).single)['counted_amount'], '125000.00');
      expect(moves(p), hasLength(1));
    },
  );

  testWidgets('payout: the courier is paid back out of the drawer', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    await tapKey(tester, 'courier-payout');
    expect(find.textContaining('chiqim qilib yozmang'), findsOneWidget);
    expect(tester.widget<ListTile>(byKey('courier-41')).enabled, isFalse);
    await count(tester, 42, '$credit');
    expect(
      find.text(
        'Jasur Tursunov: kassadan ${uzs(credit)} qaytariladi. Davom etamizmi?',
      ),
      findsOneWidget,
    );
    await tapButton(tester, 'Ha, qaytarish');
    expect(writes(p).single.uri.path, endsWith('/courier-cash/42/payout'));
    expect(bodyOf(writes(p).single)['amount'], '$credit.00');
    expect(
      find.text('Jasur Tursunov: ${uzs(credit)} qaytarildi.'),
      findsOneWidget,
    );
    // He was the only one: told so instead of an empty list
    expect(
      find.byKey(const ValueKey<String>('courier-42')).evaluate().isEmpty,
      isTrue,
    );
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Chiqim · Kuryer puli'), findsOneWidget);
    await top(tester);
    expect(find.text(uzs(100000 - credit)), findsWidgets);
  });

  testWidgets('nobody has money: said in words', (WidgetTester tester) async {
    final P22 p = await till(tester);
    p.backend.couriers.clear();
    await tapKey(tester, 'courier-receive');
    expect(
      find.text("Hozir kuryerlarda topshiradigan pul yo'q."),
      findsOneWidget,
    );
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tapKey(tester, 'courier-payout');
    expect(
      find.text("Hozir kuryerlarga qaytariladigan pul yo'q."),
      findsOneWidget,
    );
  });

  testWidgets('the list does not load: said, and read again on request', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    p.state.failPaths['/courier-cash'] = 500;
    await tapKey(tester, 'courier-receive');
    expect(find.byType(InlineError), findsOneWidget);
    p.state.failPaths.clear();
    await tester.tap(
      find
          .descendant(
            of: find.byType(InlineError),
            matching: find.byWidgetPredicate(
              (Widget w) => w is RzButton || w is TextButton,
            ),
          )
          .first,
    );
    await tester.pumpAndSettle();
    expect(find.text('Sardor Aliyev'), findsOneWidget);
  });

  testWidgets('more than due is stopped before it is sent', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    await tapKey(tester, 'courier-receive');
    await tapKey(tester, 'courier-41');
    await enter(tester, 'courier-amount', '${due + 1}');
    expect(
      find.text("Bundan ko'p qabul qilib bo'lmaydi: eng ko'pi ${uzs(due)}"),
      findsOneWidget,
    );
    expect(enabled(tester, 'courier-confirm'), isFalse);
    expect(writes(p), isEmpty);
  });

  group('the refusals are explained and leave the form', () {
    // The account changes behind the till: what the page shows is a little old (no realtime)
    Future<void> refused(
      WidgetTester tester,
      P22 p, {
      required int courier,
      required String som,
      required void Function() meanwhile,
      required Iterable<String> words,
      bool payout = false,
    }) async {
      await tapKey(tester, payout ? 'courier-payout' : 'courier-receive');
      await count(tester, courier, som);
      meanwhile();
      await tapButton(tester, payout ? 'Ha, qaytarish' : 'Ha, sanadim');
      expect(byKey('courier-refusal'), findsOneWidget);
      for (final String w in words) {
        expect(
          find.descendant(
            of: byKey('courier-refusal'),
            matching: find.textContaining(w),
          ),
          findsOneWidget,
          reason: w,
        );
      }
      expect(byKey('courier-unanswered'), findsNothing);
      expect(moves(p), isEmpty);
    }

    testWidgets('more than due, and the sum is read again', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester, realtime: false);
      await refused(
        tester,
        p,
        courier: 43,
        som: '60000',
        meanwhile: () => p.backend.couriers[2].balance = 2000000,
        words: <String>[
          "Kuryer buncha pul topshirmaydi: eng ko'pi bilan 20 000 so'm.",
        ],
      );
      expect(
        find.descendant(
          of: byKey('courier-most'),
          matching: find.text(uzs(20000)),
        ),
        findsOneWidget,
      );
    });

    testWidgets('nothing to hand over any more', (WidgetTester tester) async {
      final P22 p = await till(tester, realtime: false);
      await refused(
        tester,
        p,
        courier: 43,
        som: '60000',
        meanwhile: () => p.backend.couriers[2].balance = 0,
        words: <String>["Kuryerda topshiradigan pul yo'q."],
      );
    });

    testWidgets("one's own money", (WidgetTester tester) async {
      final P22 p = await till(tester);
      p.backend.couriers.add(
        FakeCourier(3, 'Kamola Karimova')..balance = 1000000,
      );
      await refused(
        tester,
        p,
        courier: 3,
        som: '10000',
        meanwhile: () {},
        words: <String>["O'z pulingizni o'zingiz qabul qila olmaysiz."],
      );
    });

    testWidgets('a payout: not enough cash, with what there is', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester, openingCash: '10000.00');
      await refused(
        tester,
        p,
        courier: 42,
        som: '15000',
        payout: true,
        meanwhile: () {},
        words: <String>["Kassada buncha naqd pul yo'q.", uzs(10000)],
      );
    });

    testWidgets('a payout: more than may be given back', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester, realtime: false);
      await refused(
        tester,
        p,
        courier: 42,
        som: '15000',
        payout: true,
        meanwhile: () => p.backend.couriers[1].balance = -500000,
        words: <String>[
          "Kuryerga buncha pul qaytarib bo'lmaydi: eng ko'pi bilan 5 000 so'm.",
        ],
      );
    });

    testWidgets(
      'the shift was closed meanwhile: said, and nothing can be taken any more',
      (WidgetTester tester) async {
        final P22 p = await till(tester, realtime: false);
        await refused(
          tester,
          p,
          courier: 43,
          som: '60000',
          meanwhile: () => p.state.shift = null,
          words: <String>['Smena shu orada yopildi', 'Yangi smena oching'],
        );
        expect(
          find.descendant(
            of: byKey('courier-blocked'),
            matching: find.textContaining('Smena yopiq'),
          ),
          findsOneWidget,
        );
        expect(enabled(tester, 'courier-confirm'), isFalse);
        await tester.pageBack();
        await tester.pumpAndSettle();
        expect(byKey('courier-receive'), findsNothing);
        expect(byKey('courier-shift-closed'), findsOneWidget);
      },
    );

    testWidgets('the server without the routes yet (501) or switched off', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      await refused(
        tester,
        p,
        courier: 43,
        som: '60000',
        meanwhile: () =>
            p.h.adapter.respond = (RequestOptions o) => o.method == 'POST'
            ? const FakeResponse(501, <String, Object?>{
                'success': false,
                'message': 'Bu amal hali tayyor emas.',
                'data': <String, Object?>{'reason': 'not_implemented'},
              })
            : null,
        words: <String>['Bu amal hali tayyor emas.'],
      );
    });
  });

  testWidgets(
    'busy: nothing is written, the same press goes again with the same key',
    (WidgetTester tester) async {
      final P22 p = await till(tester);
      p.backend.courierBusy = 1;
      await tapKey(tester, 'courier-receive');
      await count(tester, 43, '60000');
      await tapButton(tester, 'Ha, sanadim');
      expect(find.textContaining('Kuryer hisobi band'), findsOneWidget);
      expect(find.textContaining('Pul hali yozilmadi'), findsOneWidget);
      expect(moves(p), isEmpty);
      // The counted sum is still there
      await tapKey(tester, 'courier-confirm');
      await tapButton(tester, 'Ha, sanadim');
      expect(keysOf(p), hasLength(2));
      expect(keysOf(p).toSet(), hasLength(1));
      expect(moves(p), hasLength(1));
    },
  );

  testWidgets('two presses in a row: one question, one request', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    await tapKey(tester, 'courier-receive');
    await tapKey(tester, 'courier-43');
    await enter(tester, 'courier-amount', '60000');
    await tester.ensureVisible(byKey('courier-confirm'));
    await tester.pumpAndSettle();
    await tester.tap(byKey('courier-confirm'));
    await tester.tap(byKey('courier-confirm'));
    await tester.pumpAndSettle();
    expect(find.text('Ha, sanadim'), findsOneWidget);
    final Completer<void> slow = Completer<void>();
    p.h.adapter.hold = slow;
    await tester.tap(find.text('Ha, sanadim'));
    await tester.tap(find.text('Ha, sanadim'), warnIfMissed: false);
    await tester.pump(const Duration(milliseconds: 400));
    await tester.tap(byKey('courier-confirm'), warnIfMissed: false);
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.text('Ha, sanadim'), findsNothing);
    slow.complete();
    p.h.adapter.hold = null;
    await tester.pumpAndSettle();
    expect(writes(p), hasLength(1));
    expect(moves(p), hasLength(1));
  });

  testWidgets("the question answered with \"Yo'q\": nothing is sent", (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    await tapKey(tester, 'courier-receive');
    await count(tester, 43, '60000');
    await tapButton(tester, "Yo'q");
    expect(writes(p), isEmpty);
    expect(enabled(tester, 'courier-confirm'), isTrue);
  });

  group('a lost answer', () {
    testWidgets(
      'the server took it: only the same request can go again, the money is taken once',
      (WidgetTester tester) async {
        final P22 p = await till(tester);
        lose(p);
        await tapKey(tester, 'courier-receive');
        await count(tester, 43, '60000');
        await tapButton(tester, 'Ha, sanadim');
        expect(moves(p), hasLength(1), reason: 'the server has it');
        expect(byKey('courier-unanswered'), findsOneWidget);
        expect(
          find.textContaining('Kuryerdan pulni qaytadan olmang'),
          findsOneWidget,
        );
        // Neither another sum nor a second confirmation
        expect(byKey('courier-amount'), findsNothing);
        expect(byKey('courier-confirm'), findsNothing);
        await tapKey(tester, 'courier-resend');
        expect(
          find.text('Bekzod Rahimov: ${uzs(60000)} qabul qilindi.'),
          findsOneWidget,
        );
        expect(keysOf(p).toSet(), hasLength(1));
        expect(moves(p), hasLength(1));
        expect(p.state.replayed, 1);
        await tester.pageBack();
        await tester.pumpAndSettle();
        await top(tester);
        expect(find.text(uzs(160000)), findsWidgets);
      },
    );

    testWidgets('it never reached the server: sent again it is taken once', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      lose(p, reaches: false, times: 2);
      await tapKey(tester, 'courier-receive');
      await count(tester, 43, '60000');
      await tapButton(tester, 'Ha, sanadim');
      expect(moves(p), isEmpty);
      await tapKey(tester, 'courier-resend');
      expect(byKey('courier-unanswered'), findsOneWidget);
      await tapKey(tester, 'courier-resend');
      expect(moves(p), hasLength(1));
      expect(keysOf(p), hasLength(3));
      expect(keysOf(p).toSet(), hasLength(1));
      // The next money is a new confirmation
      p.backend.couriers[2].balance = 6000000;
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tapKey(tester, 'courier-receive');
      await count(tester, 43, '60000');
      await tapButton(tester, 'Ha, sanadim');
      expect(moves(p), hasLength(2));
      expect(keysOf(p).toSet(), hasLength(2));
    });

    testWidgets(
      'the page is left and opened again: the courier is off the list, the request is still shown',
      (WidgetTester tester) async {
        final P22 p = await till(tester);
        lose(p);
        await tapKey(tester, 'courier-receive');
        await count(tester, 43, '60000');
        await tapButton(tester, 'Ha, sanadim');
        await tester.pageBack();
        await tester.pumpAndSettle();
        await tapKey(tester, 'courier-receive');
        expect(find.text('Javobi kelmagan: ${uzs(60000)}'), findsOneWidget);
        await tapKey(tester, 'courier-43');
        expect(byKey('courier-amount'), findsNothing);
        await tapKey(tester, 'courier-resend');
        expect(moves(p), hasLength(1));
        expect(keysOf(p).toSet(), hasLength(1));
        expect(find.textContaining('Javobi kelmagan'), findsNothing);
      },
    );

    testWidgets(
      'on a till with the offline mode: "Qayta yuborish" finds the connection back by itself',
      (WidgetTester tester) async {
        final SyncStore store = await SyncStore.open(MemorySyncStorage());
        final P22 p = await till(tester, offlineStore: store);
        lose(p, stays: true);
        await tapKey(tester, 'courier-receive');
        await count(tester, 43, '60000');
        await tester.tap(find.text('Ha, sanadim'));
        await pumps(tester);
        expect(p.h.data.offline!.active, isTrue);
        // Still no connection: said, and the request is kept
        await tester.tap(byKey('courier-resend'));
        await pumps(tester);
        expect(
          find.descendant(
            of: byKey('courier-refusal'),
            matching: find.textContaining("Internet yo'q"),
          ),
          findsOneWidget,
        );
        expect(writes(p), hasLength(1));
        p.h.adapter.offline = false;
        await tapKey(tester, 'courier-resend');
        expect(moves(p), hasLength(1));
        expect(keysOf(p).toSet(), hasLength(1));
        expect(byKey('courier-unanswered'), findsNothing);
        expect(p.h.data.offline!.active, isFalse);
        expect(store.pendingCount, 0);
      },
    );
  });

  group('a cashier without the right', () {
    testWidgets("the manager's PIN: the same key, the approval goes with it", (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      p.state.rolePermissions['cashier']!.remove('pos.cash_in_out');
      await settle(tester, p.h.data.session.loadBootstrap());
      await tapKey(tester, 'courier-receive');
      await count(tester, 43, '60000');
      await tapButton(tester, 'Ha, sanadim');
      expect(find.text("Menejer tasdig'i"), findsOneWidget);
      await typePin(tester, '5926');
      expect(moves(p), hasLength(1));
      expect(keysOf(p), hasLength(2));
      expect(keysOf(p).toSet(), hasLength(1));
      expect(bodyOf(writes(p).last)['approval_token'], isNotNull);
    });

    testWidgets(
      'an approved request whose answer was lost needs no second PIN',
      (WidgetTester tester) async {
        final P22 p = await till(tester);
        p.state.rolePermissions['cashier']!.remove('pos.cash_in_out');
        await tapKey(tester, 'courier-receive');
        await count(tester, 43, '60000');
        await tapButton(tester, 'Ha, sanadim');
        lose(p);
        await typePin(tester, '5926');
        expect(byKey('courier-unanswered'), findsOneWidget);
        await tapKey(tester, 'courier-resend');
        expect(find.text("Menejer tasdig'i"), findsNothing);
        expect(moves(p), hasLength(1));
        expect(p.state.replayed, 1);
      },
    );

    testWidgets('the PIN window closed: nothing written, the form stays', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      p.state.rolePermissions['cashier']!.remove('pos.cash_in_out');
      await tapKey(tester, 'courier-receive');
      await count(tester, 43, '60000');
      await tapButton(tester, 'Ha, sanadim');
      Navigator.of(tester.element(find.text("Menejer tasdig'i"))).pop();
      await tester.pumpAndSettle();
      expect(moves(p), isEmpty);
      expect(byKey('courier-unanswered'), findsNothing);
      expect(byKey('courier-refusal'), findsNothing);
      expect(enabled(tester, 'courier-confirm'), isTrue);
    });
  });

  testWidgets('offline: the entries are off with a reason, and come back', (
    WidgetTester tester,
  ) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = await till(tester, offlineStore: store);
    expect(enabled(tester, 'courier-receive'), isTrue);
    p.h.adapter.offline = true;
    unawaited(p.h.data.floor.load().then((_) {}, onError: (Object _) {}));
    await pumps(tester);
    expect(p.h.data.offline!.active, isTrue);
    expect(enabled(tester, 'courier-receive'), isFalse);
    expect(enabled(tester, 'courier-payout'), isFalse);
    expect(
      tester.widget<Text>(byKey('courier-off-reason')).data,
      "Internet yo'q: bu amal internet tiklangach.",
    );
    p.h.adapter.offline = false;
    unawaited(p.h.data.shifts.current().then((_) {}));
    await pumps(tester);
    expect(p.h.data.offline!.active, isFalse);
    expect(enabled(tester, 'courier-receive'), isTrue);
    expect(byKey('courier-off-reason'), findsNothing);
  });

  testWidgets(
    'courier.cash_changed: the open list and the shift behind it are read again',
    (WidgetTester tester) async {
      final P22 p = await till(tester);
      await tapKey(tester, 'courier-receive');
      await tapKey(tester, 'courier-43');
      final int lists = asked(p).length;
      final int shifts = p.h.adapter.to('GET', '/shifts/current').length;
      p.backend.couriers[2].balance = 7000000;
      p.state.emit('courier.cash_changed', <String, Object?>{'courier_id': 43});
      await tester.pump(const Duration(seconds: 10));
      await tester.pumpAndSettle();
      expect(asked(p).length, greaterThan(lists));
      expect(
        p.h.adapter.to('GET', '/shifts/current').length,
        greaterThan(shifts),
      );
      expect(
        find.descendant(
          of: byKey('courier-most'),
          matching: find.text(uzs(70000)),
        ),
        findsOneWidget,
      );
    },
  );

  group('beside the X and the Z', () {
    /// [due] taken from 41 and [credit] given back to 42 in this shift.
    Future<P22> worked(WidgetTester tester, {SyncStore? store}) async {
      final P22 p = await till(tester, offlineStore: store);
      await tapKey(tester, 'courier-receive');
      await count(tester, 41, '$due');
      await tapButton(tester, 'Ha, sanadim');
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tapKey(tester, 'courier-payout');
      await count(tester, 42, '$credit');
      await tapButton(tester, 'Ha, qaytarish');
      await tester.pageBack();
      await tester.pumpAndSettle();
      return p;
    }

    testWidgets('X shows and prints the block, apart from the report', (
      WidgetTester tester,
    ) async {
      final P22 p = await worked(tester);
      await tapKey(tester, 'x-report');
      expect(find.text("Kuryerlar puli (ma'lumot uchun)"), findsOneWidget);
      expect(find.text('Kuryerlardan olindi'), findsOneWidget);
      expect(find.text('Topshirmagan: Bekzod Rahimov'), findsOneWidget);
      expect(find.text(uzs(debt)), findsOneWidget);
      // The report's own number: the opening cash, and what came and went
      expect(find.text(uzs(100000 + due - credit)), findsWidgets);
      await tapButton(tester, 'Chop etish');
      expect(p.receipts.last, contains('Kuryerlardan olindi'));
      expect(p.receipts.last, contains('Topshirmagan: Bekzod'));
    });

    testWidgets('Z: shown before the close and printed with it', (
      WidgetTester tester,
    ) async {
      final P22 p = await worked(tester);
      await tapKey(tester, 'z-open');
      expect(find.text('Kuryerlarga qaytarildi'), findsOneWidget);
      // Counted exactly, note by note
      final int cash = 100000 + due - credit;
      expect(cash % 10000, 0);
      await enter(tester, 'denom-10000', '${cash ~/ 10000}');
      await tapKey(tester, 'z-close');
      expect(p.state.shift, isNull);
      expect(p.receipts.last, contains('Kuryerlardan olindi'));
    });

    for (final (String name, void Function(P22 p) break_)
        in <(String, void Function(P22 p))>[
          (
            'hangs',
            (P22 p) =>
                p.h.adapter.holdPaths['/courier-cash'] = Completer<void>(),
          ),
          ('fails', (P22 p) => p.state.failPaths['/courier-cash'] = 500),
          (
            'gets no answer',
            (P22 p) =>
                p.h.adapter.respond = (RequestOptions o) =>
                    o.uri.path.contains('/courier-cash')
                    ? throw DioException.connectionError(
                        requestOptions: o,
                        reason: 'lost',
                      )
                    : null,
          ),
          (
            'answers something else',
            (P22 p) =>
                p.h.adapter.respond = (RequestOptions o) =>
                    o.uri.path.contains('/courier-cash')
                    ? const FakeResponse(200, <String, Object?>{
                        'success': true,
                        'message': '',
                        'data': <Object?>['?'],
                      })
                    : null,
          ),
        ]) {
      testWidgets(
        'the endpoint $name: X opens and prints, the shift closes, the till stays online',
        (WidgetTester tester) async {
          final SyncStore store = await SyncStore.open(MemorySyncStorage());
          final P22 p = await till(tester, offlineStore: store);
          break_(p);
          await tapKey(tester, 'x-report');
          expect(find.text('Savdo'), findsOneWidget);
          await tapButton(tester, 'Chop etish');
          expect(p.receipts, hasLength(1));
          expect(p.receipts.last, isNot(contains('Kuryer')));
          await tapButton(tester, 'Yopish');
          expect(p.h.data.offline!.active, isFalse);

          await tapKey(tester, 'z-open');
          expect(find.byType(ZClosePage), findsOneWidget);
          expect(byKey('courier-block-note'), findsOneWidget);
          await enter(tester, 'denom-100000', '1');
          final DateTime before = p.h.now;
          await tapKey(tester, 'z-close');
          expect(p.state.shift, isNull);
          expect(p.receipts, hasLength(2));
          expect(p.receipts.last, isNot(contains('Kuryer')));
          expect(p.h.now, before);
          expect(find.byType(ZClosePage), findsNothing);
          expect(p.h.data.offline!.active, isFalse);
          // The given up request has no effect later either
          await tester.pump(const Duration(seconds: 40));
          await tester.pumpAndSettle();
          expect(p.h.data.offline!.active, isFalse);
        },
      );
    }

    testWidgets('it is slow: the screen says so, then shows it', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      final Completer<void> slow = Completer<void>();
      p.h.adapter.holdPaths['/courier-cash'] = slow;
      await tapKey(tester, 'x-report');
      expect(find.text('Yuklanmoqda…'), findsOneWidget);
      slow.complete();
      await tester.pumpAndSettle();
      expect(find.text('Topshirmagan: Bekzod Rahimov'), findsOneWidget);
    });

    testWidgets('it never comes: given up after a while', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(tester);
      p.h.adapter.holdPaths['/courier-cash'] = Completer<void>();
      await tapKey(tester, 'x-report');
      await tester.pump(PosCourierCashRepository.blockTimeout);
      await tester.pumpAndSettle();
      expect(find.textContaining("Ma'lumot kelmadi"), findsOneWidget);
    });

    testWidgets('who may not read a report does not ask for the block', (
      WidgetTester tester,
    ) async {
      final P22 p = P22();
      p.backend.seedCouriers();
      p.state.openShift();
      p.state.rolePermissions['cashier']!
        ..remove('pos.close_shift')
        ..remove('reports.view');
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      expect(find.text('Savdo'), findsOneWidget);
      expect(find.textContaining("ma'lumot uchun"), findsNothing);
      expect(asked(p), isEmpty);
    });
  });

  for (final Size size in const <Size>[
    Size(1280, 800),
    Size(600, 900),
    Size(390, 844),
  ]) {
    testWidgets(
      'fits ${size.width.toInt()}×${size.height.toInt()}: entry, list, form, the lost answer, X and Z',
      (WidgetTester tester) async {
        final P22 p = await till(tester, size: size);
        await tapKey(tester, 'courier-receive');
        expect(find.byType(CourierCashPage), findsOneWidget);
        lose(p);
        await tapKey(tester, 'courier-43');
        await enter(tester, 'courier-amount', '90000');
        expect(find.textContaining("eng ko'pi"), findsOneWidget);
        await enter(tester, 'courier-amount', '60000');
        await tapKey(tester, 'courier-confirm');
        await tapButton(tester, 'Ha, sanadim');
        expect(byKey('courier-unanswered'), findsOneWidget);
        await tapKey(tester, 'courier-resend');
        await tester.pageBack();
        await tester.pumpAndSettle();
        await tapKey(tester, 'x-report');
        expect(find.text('Kuryerlardan olindi'), findsOneWidget);
        await tapButton(tester, 'Yopish');
        await tapKey(tester, 'z-open');
        await tester.scrollUntilVisible(
          find.text('Kuryerlardan olindi'),
          200,
          scrollable: find.byType(Scrollable).last,
        );
        expect(tester.takeException(), isNull);
      },
    );
  }

  test('the label of the movement', () {
    PosCashMovement move(String type) => PosCashMovement.fromJson(
      PosJson(<String, Object?>{
        'uuid': 'u',
        'type': type,
        'category': 'courier',
        'amount': '1000.00',
      }),
    );
    expect(movementLabel(move('cash_in')), 'Kirim · Kuryer puli');
    expect(movementLabel(move('cash_out')), 'Chiqim · Kuryer puli');
    // Never offered for a manual movement
    for (final Map<String, String> c in movementCategories.values) {
      expect(c, isNot(contains('courier')));
    }
  });
}
