import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/orders/order_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/orders_world.dart';

// The courier's cash limit (docs/PHASE7_K2_PLAN.md, row K2-M): the app takes no money, it only says what is in the way
// of "on its way". The refusals are those of packages/api-spec/fixtures/courier.

void main() {
  final PartnerFixtures fixtures = PartnerFixtures.courier();
  const String limit = 'order.status.409.cash_limit';
  const String busy = 'pos.courier_cash_receive.409.busy';
  final String fixtureDue = fixtures.data(limit)['due']! as String;

  FakeResponse answer(String fixture, [Json data = const <String, Object?>{}]) {
    final Json body = fixtures.response(fixture);
    return FakeResponse(fixtures.status(fixture), <String, Object?>{
      ...body,
      'data': <String, Object?>{...fixtures.data(fixture), ...data},
    });
  }

  /// The order with its courier on the screen, and what the server answers to "on its way"; `null`: it does it.
  Future<(FakeOrder, void Function(FakeResponse?))> given(
    WidgetTester tester,
    OrdersWorld w,
  ) async {
    final FakeStaff sardor = w.server.addStaff(
      name: 'Sardor',
      role: 'courier',
      branchId: 12,
    );
    final FakeOrder o = w.server.addOrder(status: OrderStatus.courierAssigned)
      ..courier = sardor;
    FakeResponse? refusal;
    w.server.override = (dynamic r) =>
        (r.uri.path as String).endsWith('/status') ? refusal : null;
    await open(tester, w);
    await openDetail(tester, o.uuid);
    return (o, (FakeResponse? r) => refusal = r);
  }

  int reads(OrdersWorld w, FakeOrder o) =>
      w.server.requestsTo('/orders/${o.uuid}', method: 'GET').length;

  for (final AppLanguage language in AppLanguage.values) {
    testWidgets(
      '${language.code}: who pays in how much and where; read again, sent once; after the money it goes',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld(language: language);
        final (FakeOrder o, void Function(FakeResponse?) answers) = await given(
          tester,
          w,
        );
        answers(
          answer(limit, <String, Object?>{
            'assign_first': false,
            'courier_id': o.courier!.id,
            'delivery_uuid': null,
          }),
        );
        final int before = reads(w, o);
        await tapKey(tester, 'detail-step-on_the_way');
        final String said = textIn(tester, 'detail-notice');
        expect(said, contains('Sardor'));
        expect(said, contains(moneyWord(w.tr, fixtureDue)));
        expect(said, contains('Telegram'));
        expect(said, contains('Mini App'));
        expect(o.status, OrderStatus.courierAssigned);
        expect(reads(w, o), greaterThan(before));
        // Not by itself again, however long it stands there
        await later(tester, w, const Duration(minutes: 3));
        expect(w.statusCalls(o.uuid), hasLength(1));
        expect(textIn(tester, 'detail-notice'), said);
        // Every button is there and works; no button takes money
        for (final String key in <String>[
          'detail-step-on_the_way',
          'detail-courier',
          'detail-cancel',
        ]) {
          expect(
            tester
                .widget<ButtonStyleButton>(
                  find.descendant(
                    of: byKey(key),
                    matching: find.bySubtype<ButtonStyleButton>(),
                  ),
                )
                .enabled,
            isTrue,
            reason: key,
          );
        }
        answers(null);
        await tapKey(tester, 'detail-step-on_the_way');
        expect(o.status, OrderStatus.onTheWay);
        expect(byKey('detail-notice'), findsNothing);
        expect(w.statusCalls(o.uuid), hasLength(2));
      },
    );
  }

  testWidgets('no courier is named yet: name one first, nobody owes anything', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final (FakeOrder o, void Function(FakeResponse?) answers) = await given(
      tester,
      w,
    );
    // Taken away from the courier meanwhile, on another screen
    o
      ..courier = null
      ..status = OrderStatus.ready
      ..updatedAt = w.server.now.add(const Duration(seconds: 1));
    w.server.markChanged();
    answers(answer(limit, <String, Object?>{'assign_first': true}));
    await tapKey(tester, 'detail-step-on_the_way');
    final String said = textIn(tester, 'detail-notice');
    expect(said, contains('Avval kuryer biriktiring'));
    expect(said, isNot(contains(moneyWord(w.tr, fixtureDue))));
    expect(said, isNot(contains('Sardor')));
    // Read again: naming one is the next step
    expect(textIn(tester, 'detail-courier'), contains('Kuryer biriktirish'));
    await tapKey(tester, 'detail-courier');
    expect(byKey('courier-send'), findsOneWidget);
  });

  testWidgets('another courier than the one on the screen is not named', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final (FakeOrder o, void Function(FakeResponse?) answers) = await given(
      tester,
      w,
    );
    answers(
      answer(limit, <String, Object?>{
        'assign_first': false,
        'courier_id': o.courier!.id + 1000,
      }),
    );
    await tapKey(tester, 'detail-step-on_the_way');
    expect(textIn(tester, 'detail-notice'), isNot(contains('Sardor')));
    expect(
      textIn(tester, 'detail-notice'),
      contains(moneyWord(w.tr, fixtureDue)),
    );
  });

  testWidgets('what was said goes with the courier it was about', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final (FakeOrder o, void Function(FakeResponse?) answers) = await given(
      tester,
      w,
    );
    answers(
      answer(limit, <String, Object?>{
        'assign_first': false,
        'courier_id': o.courier!.id,
      }),
    );
    await tapKey(tester, 'detail-step-on_the_way');
    expect(byKey('detail-notice'), findsOneWidget);
    o
      ..courier = w.server.addStaff(
        name: 'Botir',
        role: 'courier',
        branchId: 12,
      )
      ..updatedAt = w.server.now.add(const Duration(seconds: 1));
    w.server.markChanged();
    await reread(tester, w);
    expect(find.text('Kuryer: Botir'), findsOneWidget);
    expect(byKey('detail-notice'), findsNothing);
  });

  testWidgets(
    'the account is busy: in a moment again, and it is the same request',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final (FakeOrder o, void Function(FakeResponse?) answers) = await given(
        tester,
        w,
      );
      answers(answer(busy));
      await tapKey(tester, 'detail-step-on_the_way');
      expect(textIn(tester, 'detail-notice'), contains('Birozdan keyin'));
      answers(null);
      await tapKey(tester, 'detail-step-on_the_way');
      expect(o.status, OrderStatus.onTheWay);
      expect(<Object?>{
        for (final dynamic r in w.server.requestsTo('/status', method: 'POST'))
          r.headers['Idempotency-Key'],
      }, hasLength(1));
    },
  );

  testWidgets("a refusal this build does not know: the server's own words", (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld(language: AppLanguage.ru);
    final (FakeOrder _, void Function(FakeResponse?) answers) = await given(
      tester,
      w,
    );
    answers(answer(limit, <String, Object?>{'reason': 'from_the_future'}));
    await tapKey(tester, 'detail-step-on_the_way');
    final String message = fixtures.response(limit)['message']! as String;
    expect(textIn(tester, 'detail-notice'), message);
    // A limit without a sum: nobody makes one up
    answers(
      answer(limit, <String, Object?>{'assign_first': false, 'due': null}),
    );
    await tapKey(tester, 'detail-step-on_the_way');
    expect(textIn(tester, 'detail-notice'), message);
  });
}
