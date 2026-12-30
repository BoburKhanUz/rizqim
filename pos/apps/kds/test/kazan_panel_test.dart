import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_kds.dart';
import 'support/fake_kitchen_state.dart';
import 'support/helpers.dart';

/// Oshpaz `batches.manage` bilan, bitta ochiq qozon, tugagan qozon va yopilgan qozon.
KdsHarness kazanKitchen({bool manage = true}) {
  final KdsHarness h = KdsHarness(stationValues: const <String, Object?>{});
  h.settings.update(h.settings.value.copyWith(idleTimeout: () => null));
  if (manage) h.state.permissions.add('batches.manage');
  h.state
    ..addBatch('Osh', 40, left: 12, label: '1-qozon')
    ..addBatch("Sho'rva", 30, left: 0, productId: 2)
    ..addBatch('Mastava', 20, left: 5, productId: 3, open: false)
    ..catalogProducts = <Map<String, Object?>>[
      <String, Object?>{
        'id': 5,
        'name': 'Qozon kabob',
        'batch_tracked': true,
        'variants': <Map<String, Object?>>[
          <String, Object?>{'id': 51, 'name': '1 kg'},
        ],
      },
      <String, Object?>{
        'id': 6,
        'name': 'Somsa',
        'batch_tracked': false,
        'variants': <Map<String, Object?>>[],
      },
    ];
  return h;
}

Future<void> openKazan(WidgetTester tester, KdsHarness h) async {
  await pumpBoard(tester, h);
  await tester.tap(find.text('Qozon'));
  await tester.pumpAndSettle();
}

const String guessSold =
    "Taxmindagi son sotildi. Qozon bo'shasa, Tugadi ni bosing";

Map<String, Object?> body(RequestOptions r) =>
    (r.data! as Map<Object?, Object?>).cast<String, Object?>();

/// `POST /owner/batches` ning o'zi (`/{id}/...` emas).
bool opensPot(RequestOptions o) => o.uri.path.endsWith('/owner/batches');

void main() {
  testWidgets(
    'the "Qozon" tab shows the open batches with what is left; at 0 a line says what to do',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      await openKazan(tester, h);

      expect(find.text("Qozon qoldig'i"), findsOneWidget);
      expect(find.text('12'), findsOneWidget);
      expect(find.text('/ 40 porsiya'), findsOneWidget);
      expect(find.text('1-qozon'), findsOneWidget);
      // the guess is sold, the pot itself may still hold food: not "tugadi"
      expect(find.text('TUGADI'), findsNothing);
      expect(find.text(guessSold), findsOneWidget);
      expect(find.text("Sho'rva"), findsOneWidget);
      // closed batch is listed apart, with a way to reopen it
      expect(find.text('Yaqinda yopilgan'), findsOneWidget);
      expect(find.textContaining('Mastava'), findsOneWidget);
      final RequestOptions req = h.backend.to('GET', '/owner/batches').first;
      expect(req.queryParameters['include_closed'], 1);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('without batches.manage there is no kazan tab', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = kazanKitchen(manage: false);
    await pumpBoard(tester, h);
    expect(find.text('Qozon'), findsNothing);
    expect(find.textContaining('Buyurtmalar'), findsOneWidget);
    expect(h.backend.to('GET', '/owner/batches'), isEmpty);
  });

  testWidgets('there is no "Qo\'shish" and no "Yopish" any more', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = kazanKitchen();
    await openKazan(tester, h);
    expect(buttonLabeled("Qo'shish"), findsNothing);
    expect(buttonLabeled('Yopish'), findsNothing);
    expect(buttonLabeled('Sanash'), findsNWidgets(2));
    expect(buttonLabeled('Tugadi'), findsNWidgets(2));
  });

  testWidgets(
    'two open pots of one dish: one card, the sum large, each pot with its own number and buttons',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      final int second = h.state.addBatch('Osh', 80, label: '2-qozon');
      await openKazan(tester, h);

      expect(find.text('Osh'), findsOneWidget);
      expect(find.text('92'), findsOneWidget);
      expect(find.text('/ 120 porsiya'), findsOneWidget);
      expect(find.text('12 / 40 porsiya'), findsOneWidget);
      expect(find.text('80 / 80 porsiya'), findsOneWidget);
      expect(find.textContaining('1-qozon'), findsOneWidget);
      expect(find.textContaining('2-qozon'), findsOneWidget);

      await tester.tap(find.byKey(ValueKey<String>('kazan-close-$second')));
      await tester.pumpAndSettle();
      expect(find.text('"Osh" keyingi qozondan sotiladi.'), findsOneWidget);
      await tester.tap(
        find.byKey(const ValueKey<String>('kazan-close-confirm')),
      );
      await tester.pumpAndSettle();
      expect(
        h.backend.to('POST', '/owner/batches/$second/close'),
        hasLength(1),
      );
      // one pot left: the card looks as always
      expect(find.text('/ 40 porsiya'), findsOneWidget);
    },
  );

  testWidgets('recount sets what is left', (WidgetTester tester) async {
    final KdsHarness h = kazanKitchen();
    await openKazan(tester, h);
    await tester.tap(find.byKey(const ValueKey<String>('kazan-recount-1')));
    await tester.pumpAndSettle();
    // starts from the current number
    expect(
      tester
          .widget<TextField>(find.byKey(const ValueKey<String>('kazan-number')))
          .controller!
          .text,
      '12',
    );
    await tester.enterText(
      find.byKey(const ValueKey<String>('kazan-number')),
      '7',
    );
    await tester.pump();
    await tester.tap(
      find.byKey(const ValueKey<String>('kazan-number-confirm')),
    );
    await tester.pumpAndSettle();
    final Map<String, Object?> sent = body(
      h.backend.to('POST', '/owner/batches/1/adjust').single,
    );
    expect(sent['quantity_left'], 7);
    expect(sent.containsKey('add'), isFalse);
    expect(find.text('7'), findsOneWidget);
  });

  testWidgets(
    '"Tugadi" asks shortly, then ends the pot and moves it to the closed list',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      await openKazan(tester, h);
      await tester.tap(find.byKey(const ValueKey<String>('kazan-close-1')));
      await tester.pumpAndSettle();
      expect(find.text("Qozon bo'shadimi?"), findsOneWidget);
      expect(find.text('"Osh" sotuvdan olinadi.'), findsOneWidget);
      await tester.tap(find.text('Bekor'));
      await tester.pumpAndSettle();
      expect(h.backend.to('POST', '/owner/batches/1/close'), isEmpty);

      await tester.tap(find.byKey(const ValueKey<String>('kazan-close-1')));
      await tester.pumpAndSettle();
      await tester.tap(
        find.byKey(const ValueKey<String>('kazan-close-confirm')),
      );
      await tester.pumpAndSettle();
      expect(
        body(h.backend.to('POST', '/owner/batches/1/close').single),
        <String, Object?>{'empty': true},
      );
      expect(
        find.byKey(const ValueKey<String>('kazan-recount-1')),
        findsNothing,
      );
      expect(
        find.byKey(const ValueKey<String>('kazan-reopen-1')),
        findsOneWidget,
      );
    },
  );

  testWidgets(
    'a new batch is opened for a batch-tracked dish (and only those are offered)',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      await openKazan(tester, h);
      await tester.tap(find.byKey(const ValueKey<String>('kazan-open')));
      await tester.pumpAndSettle();
      expect(h.backend.to('GET', '/v1/catalog'), isNotEmpty);

      // nothing yet: cannot open
      expect(
        tester
            .widget<FilledButton>(
              find.byKey(const ValueKey<String>('kazan-open-confirm')),
            )
            .onPressed,
        isNull,
      );
      await tester.tap(find.byKey(const ValueKey<String>('kazan-product')));
      await tester.pumpAndSettle();
      expect(find.text('Somsa'), findsNothing);
      await tester.tap(find.text('Qozon kabob').last);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byKey(const ValueKey<String>('kazan-open-qty')),
        '35',
      );
      await tester.pump();
      await tester.tap(
        find.byKey(const ValueKey<String>('kazan-open-confirm')),
      );
      await tester.pumpAndSettle();

      final Map<String, Object?> sent = body(
        h.backend.to('POST', '/owner/batches').single,
      );
      expect(sent['product_id'], 5);
      expect(sent['product_variant_id'], 51);
      expect(sent['quantity'], 35);
      expect(find.text('Qozon kabob'), findsOneWidget);
      expect(find.text('/ 35 porsiya'), findsOneWidget);
    },
  );

  testWidgets(
    'a new pot starts with what the last one gave, also while the first is open',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      h.state.catalogProducts = <Map<String, Object?>>[
        ...h.state.catalogProducts,
        <String, Object?>{
          'id': 1,
          'name': 'Osh',
          'batch_tracked': true,
          'variants': <Map<String, Object?>>[
            <String, Object?>{'id': 11, 'name': ''},
          ],
        },
      ];
      h.state.lastYields = <Map<String, Object?>>[
        <String, Object?>{
          'product_id': 1,
          'product_variant_id': null,
          'quantity_produced': 100,
          'actual': 90,
          'started_at': '2026-10-21T06:00:00Z',
        },
      ];
      final Finder qty = find.byKey(const ValueKey<String>('kazan-open-qty'));
      String typed() => tester.widget<TextField>(qty).controller!.text;
      Future<void> pick(String dish) async {
        await tester.tap(find.byKey(const ValueKey<String>('kazan-product')));
        await tester.pumpAndSettle();
        await tester.tap(find.text(dish).last);
        await tester.pumpAndSettle();
      }

      await openKazan(tester, h);
      await tester.tap(find.byKey(const ValueKey<String>('kazan-open')));
      await tester.pumpAndSettle();
      expect(find.text('Taxminan nechta porsiya chiqadi'), findsOneWidget);
      expect(typed(), '');
      await pick('Osh');
      expect(typed(), '90');
      expect(find.text('Oldingi qozondan 90 porsiya chiqqan'), findsOneWidget);

      // a dish without a pot before: empty, no line
      await pick('Qozon kabob');
      expect(typed(), '');
      expect(find.textContaining('Oldingi qozondan'), findsNothing);

      // a tap on the ready number selects it: typing replaces it
      await pick('Osh');
      await tester.tap(qty);
      await tester.pump();
      final TextSelection selection = tester
          .widget<TextField>(qty)
          .controller!
          .selection;
      expect(<int>[selection.start, selection.end], <int>[0, 2]);
      await tester.enterText(qty, '80');
      await tester.pump();
      // the number is the cook's now: another dish does not take it away
      await pick('Qozon kabob');
      expect(typed(), '80');
      await pick('Osh');
      expect(typed(), '80');
      await tester.tap(
        find.byKey(const ValueKey<String>('kazan-open-confirm')),
      );
      await tester.pumpAndSettle();
      expect(
        body(h.backend.to('POST', '/owner/batches').single)['quantity'],
        80,
      );
    },
  );

  testWidgets(
    '"Qayta ochish" brings the pot back at once, with the count it had',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      await openKazan(tester, h);
      await tester.tap(find.byKey(const ValueKey<String>('kazan-close-1')));
      await tester.pumpAndSettle();
      await tester.tap(
        find.byKey(const ValueKey<String>('kazan-close-confirm')),
      );
      await tester.pumpAndSettle();
      expect(find.text('/ 40 porsiya'), findsNothing);

      await tester.tap(find.byKey(const ValueKey<String>('kazan-reopen-1')));
      await tester.pumpAndSettle();
      expect(h.backend.to('POST', '/owner/batches/1/reopen'), hasLength(1));
      expect(find.byType(AlertDialog), findsNothing);
      expect(h.backend.to('POST', '/owner/batches').where(opensPot), isEmpty);
      expect(find.text('12'), findsOneWidget);
      expect(find.text('/ 40 porsiya'), findsOneWidget);
    },
  );

  testWidgets("an earlier day's pot: the server's sentence is shown as it is", (
    WidgetTester tester,
  ) async {
    const String sentence =
        "Avvalgi kunning qozonini qayta ochib bo'lmaydi. Yangi qozon oching.";
    final KdsHarness h = kazanKitchen();
    h.backend.respond = (RequestOptions o) =>
        o.method == 'POST' && o.uri.path.endsWith('/reopen')
        ? const FakeResponse(422, <String, Object?>{
            'success': false,
            'message': sentence,
            'errors': <String, Object?>{
              'batch': <String>[sentence],
            },
          })
        : null;
    await openKazan(tester, h);
    await tester.tap(find.byKey(const ValueKey<String>('kazan-reopen-3')));
    await tester.pumpAndSettle();
    expect(find.text(sentence), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
    expect(
      find.byKey(const ValueKey<String>('kazan-reopen-3')),
      findsOneWidget,
    );
  });

  for (final int status in <int>[404, 405]) {
    testWidgets(
      'an older server ($status on reopen): a new pot of the dish with a quantity',
      (WidgetTester tester) async {
        final KdsHarness h = kazanKitchen();
        h.backend.respond = (RequestOptions o) =>
            o.method == 'POST' && o.uri.path.endsWith('/reopen')
            ? FakeResponse(status, const <String, Object?>{
                'success': false,
                'message': 'Not Found',
              })
            : null;
        await openKazan(tester, h);
        await tester.tap(find.byKey(const ValueKey<String>('kazan-reopen-3')));
        await tester.pumpAndSettle();
        expect(find.text('Not Found'), findsNothing);
        expect(find.textContaining('Mastava'), findsWidgets);
        await tester.enterText(
          find.byKey(const ValueKey<String>('kazan-open-qty')),
          '25',
        );
        await tester.pump();
        await tester.tap(
          find.byKey(const ValueKey<String>('kazan-open-confirm')),
        );
        await tester.pumpAndSettle();
        final Map<String, Object?> sent = body(
          h.backend.to('POST', '/owner/batches').where(opensPot).single,
        );
        expect(sent['product_id'], 3);
        expect(sent['quantity'], 25);
      },
    );
  }

  /// "Yangi qozon" dan bitta taomni [quantity] bilan ochadi.
  Future<void> openNew(WidgetTester tester, String quantity) async {
    await tester.tap(find.byKey(const ValueKey<String>('kazan-open')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey<String>('kazan-product')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Qozon kabob').last);
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const ValueKey<String>('kazan-open-qty')),
      quantity,
    );
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey<String>('kazan-open-confirm')));
    await tester.pumpAndSettle();
  }

  testWidgets(
    'the same pot again after a lost answer goes with the same key; the next pot has its own',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      bool lost = true;
      h.backend.respond = (RequestOptions o) =>
          lost && o.method == 'POST' && opensPot(o)
          ? const FakeResponse(502, <String, Object?>{})
          : null;
      await openKazan(tester, h);
      await openNew(tester, '35');
      lost = false;
      await openNew(tester, '35');
      await openNew(tester, '35');
      final List<Object?> keys = h.backend
          .to('POST', '/owner/batches')
          .where(opensPot)
          .map((RequestOptions o) => o.headers['Idempotency-Key'])
          .toList();
      expect(keys, hasLength(3));
      expect(keys.first, isA<String>());
      expect(keys[1], keys[0]);
      expect(keys[2], isNot(keys[0]));
    },
  );

  testWidgets('a double tap on "Yangi qozon" opens one form', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = kazanKitchen();
    await openKazan(tester, h);
    final Finder button = find.byKey(const ValueKey<String>('kazan-open'));
    await tester.tap(button);
    await tester.tap(button);
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsOneWidget);
  });

  testWidgets('a refused action shows the server message and keeps the panel', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = kazanKitchen();
    h.backend.respond = (RequestOptions o) => o.method == 'POST' && opensPot(o)
        ? const FakeResponse(422, <String, Object?>{
            'success': false,
            'message': 'Bu taom sotuvda emas.',
          })
        : null;
    await openKazan(tester, h);
    await openNew(tester, '10');
    expect(find.text('Bu taom sotuvda emas.'), findsOneWidget);
    expect(find.text("Qozon qoldig'i"), findsOneWidget);
  });

  testWidgets(
    'the panel refreshes on menu.availability_changed and shows offline',
    (WidgetTester tester) async {
      final KdsHarness h = kazanKitchen();
      await openKazan(tester, h);
      expect(find.text('12'), findsOneWidget);
      // an order took portions elsewhere
      h.state.batches.first['quantity_left'] = 9;
      h.hub.broadcast('menu.availability_changed', <String, Object?>{});
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(find.text('9'), findsOneWidget);

      h.backend.offline = true;
      await tester.tap(find.byTooltip('Yangilash'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Server bilan aloqa yo'), findsWidgets);
      expect(find.text('9'), findsOneWidget, reason: 'keeps the last numbers');
    },
  );

  testWidgets('the panel fits a phone and a tablet in light and dark', (
    WidgetTester tester,
  ) async {
    for (final Size size in const <Size>[Size(360, 640), Size(1280, 800)]) {
      for (final bool dark in <bool>[true, false]) {
        final KdsHarness h = kazanKitchen()
          ..state.addBatch('Osh', 80, label: '2-qozon');
        h.settings.update(h.settings.value.copyWith(dark: dark));
        setScreen(tester, size);
        await pumpBoard(tester, h, size: size);
        await tester.tap(find.byIcon(Icons.rice_bowl_outlined).first);
        await tester.pumpAndSettle();
        expect(find.text(guessSold), findsOneWidget, reason: '$size $dark');
        expect(tester.takeException(), isNull, reason: '$size dark=$dark');
        for (final Finder f in <Finder>[
          buttonLabeled('Sanash'),
          buttonLabeled('Tugadi'),
        ]) {
          expect(tester.getSize(f.first).height, greaterThanOrEqualTo(44));
        }
        await tester.pumpWidget(const SizedBox());
      }
    }
  });
}
