import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/semantics.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/orders_world.dart';

const Duration _enough = Duration(milliseconds: 2100);

/// The whole sentence about the money is on the screen, over the keyboard and the button.
bool _moneyInSight(WidgetTester tester) {
  final Finder money = byKey('cancel-money');
  if (money.evaluate().isEmpty) return false;
  final Rect at = tester.getRect(money);
  final Finder button = byKey('cancel-hold');
  final double floor = button.evaluate().isEmpty
      ? tester.view.physicalSize.height - tester.view.viewInsets.bottom
      : tester.getRect(button).top;
  return at.top >= 56 && at.bottom <= floor;
}

void main() {
  /// A paid order, the page that cancels it, the reason chosen.
  Future<FakeOrder> paid(
    WidgetTester tester,
    OrdersWorld w, {
    OrderStatus status = OrderStatus.accepted,
    RefundRoute? refund,
  }) async {
    final FakeOrder o = w.server.addOrder(
      paymentMethod: 'paylov',
      status: status,
      refund: refund,
    );
    await open(tester, w);
    await openDetail(tester, o.uuid);
    await tapKey(
      tester,
      status == OrderStatus.newOrder ? 'detail-reject' : 'detail-cancel',
    );
    return o;
  }

  group('a paid order', () {
    testWidgets(
      "the server's words say where the money goes; only holding the button sends it",
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = await paid(tester, w);
        expect(
          textIn(tester, 'cancel-money'),
          "85 000 so'm uchun Paylov'ga qaytarish so'rovi yuboriladi. "
          "Paylov rad etsa, pulni qo'lda qaytarish kerak bo'ladi.",
        );
        // No reason yet: holding does nothing
        await hold(tester, 'cancel-hold', _enough);
        await tapKey(tester, 'cancel-reason-out_of_stock');
        await tester.enterText(byKey('cancel-note'), ' Non tugadi ');
        await tester.pump();
        // Taps, however many, and a hold that is too short
        await tapKey(tester, 'cancel-hold');
        await tapKey(tester, 'cancel-hold');
        await hold(tester, 'cancel-hold', const Duration(milliseconds: 1800));
        expect(w.statusCalls(o.uuid), isEmpty);
        expect(byKey('sure-yes'), findsNothing);
        await hold(tester, 'cancel-hold', _enough);
        expect(w.statusCalls(o.uuid), <Json>[
          <String, Object?>{
            'status': 'canceled',
            'expect_status': 'accepted',
            'reason': 'out_of_stock',
            'note': 'Non tugadi',
            'refund': 'provider_auto',
            'paid_amount': '85000.00',
          },
        ]);
        expect(o.status, OrderStatus.canceled);
        // Back on the order
        expect(byKey('cancel-hold'), findsNothing);
        expect(textIn(tester, 'detail-notice'), 'Buyurtma bekor qilindi');
      },
    );

    testWidgets('a finger that slips off, and two short holds, send nothing', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await paid(tester, w);
      await tapKey(tester, 'cancel-reason-out_of_stock');
      final TestGesture finger = await tester.startGesture(
        tester.getCenter(byKey('cancel-hold')),
      );
      await tester.pump(const Duration(milliseconds: 16));
      await tester.pump(const Duration(milliseconds: 1000));
      await finger.moveBy(const Offset(0, -120));
      await tester.pump(const Duration(milliseconds: 1500));
      await finger.up();
      await settle(tester);
      await hold(tester, 'cancel-hold', const Duration(milliseconds: 1200));
      await hold(tester, 'cancel-hold', const Duration(milliseconds: 1200));
      expect(w.statusCalls(o.uuid), isEmpty);
    });

    testWidgets('held on and on, and again: one request', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await paid(tester, w);
      await tapKey(tester, 'cancel-reason-out_of_stock');
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: FaultKind.slow, gate: gate);
      await hold(tester, 'cancel-hold', const Duration(seconds: 5));
      await hold(tester, 'cancel-hold', _enough);
      gate.complete();
      await settle(tester);
      expect(w.statusCalls(o.uuid), hasLength(1));
    });

    testWidgets('a new one is rejected the same way', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await paid(tester, w, status: OrderStatus.newOrder);
      expect(byKey('cancel-send'), findsNothing);
      await tapKey(tester, 'cancel-reason-store_closed');
      await hold(tester, 'cancel-hold', _enough);
      expect(w.statusCalls(o.uuid), <Json>[
        <String, Object?>{
          'status': 'rejected',
          'expect_status': 'new',
          'reason': 'store_closed',
          'refund': 'provider_auto',
          'paid_amount': '85000.00',
        },
      ]);
    });

    testWidgets('paid and nothing goes back: it is held all the same', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      await paid(tester, w, refund: RefundRoute.none);
      expect(byKey('cancel-hold'), findsOneWidget);
      expect(byKey('cancel-send'), findsNothing);
    });

    testWidgets(
      'in Russian the same from the codes and the sums of the server, with its own sentence under it',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld(language: AppLanguage.ru);
        await paid(tester, w, refund: RefundRoute.storeOwn);
        final String money = textIn(tester, 'cancel-money');
        expect(money.replaceAll('\u00a0', ' '), startsWith('85 000 сум'));
        expect(money, contains('ваше заведение'));
        expect(
          textIn(tester, 'cancel-server-text'),
          contains("ovqatxona o'z hisobidan"),
        );
      },
    );

    testWidgets(
      'a small phone, large text: the money stays in sight of the button',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld(language: AppLanguage.ru);
        final FakeOrder o = w.server.addOrder(
          paymentMethod: 'paylov',
          status: OrderStatus.accepted,
        );
        await open(tester, w, size: const Size(360, 640), textScale: 1.3);
        await openDetail(tester, o.uuid);
        await tapKey(tester, 'detail-cancel');
        await tapKey(tester, 'cancel-reason-other');
        await tester.enterText(byKey('cancel-note'), 'Xato');
        await settle(tester);
        final Rect money = tester.getRect(byKey('cancel-money'));
        expect(money.top, greaterThanOrEqualTo(56));
        expect(
          money.bottom,
          lessThan(tester.getRect(byKey('cancel-hold')).top),
        );
        expect(byKey('cancel-hold').hitTestable(), findsOneWidget);
      },
    );

    for (final AppLanguage language in AppLanguage.values) {
      testWidgets(
        'the keyboard is open (${language.code}): the hold never counts while the money is out of sight',
        (WidgetTester tester) async {
          final OrdersWorld w = OrdersWorld(language: language);
          final FakeOrder o = w.server.addOrder(
            paymentMethod: 'paylov',
            status: OrderStatus.accepted,
          );
          await open(tester, w, size: const Size(360, 640), textScale: 1.3);
          await openDetail(tester, o.uuid);
          await tapKey(tester, 'detail-cancel');
          await tapKey(tester, 'cancel-reason-other');
          tester.view.viewInsets = const FakeViewPadding(bottom: 260);
          addTearDown(tester.view.resetViewInsets);
          await tester.showKeyboard(byKey('cancel-note'));
          await tester.enterText(byKey('cancel-note'), 'Xato');
          await settle(tester);
          expect(tester.takeException(), isNull);
          // What is written is seen while it is written
          expect(byKey('cancel-note').hitTestable(), findsOneWidget);
          if (byKey('cancel-hold').hitTestable().evaluate().isNotEmpty) {
            await hold(tester, 'cancel-hold', _enough);
          }
          if (!_moneyInSight(tester)) {
            expect(w.statusCalls(o.uuid), isEmpty);
          }
          // One press puts the keyboard away, and there it is
          await tapKey(tester, 'cancel-keyboard-done');
          expect(tester.testTextInput.isVisible, isFalse);
          tester.view.resetViewInsets();
          await settle(tester);
          expect(byKey('cancel-keyboard-done'), findsNothing);
          expect(_moneyInSight(tester), isTrue);
          await hold(tester, 'cancel-hold', _enough);
          expect(o.status, OrderStatus.canceled);
          expect(o.cancelNote, 'Xato');
        },
      );
    }

    for (final (
          AppLanguage language,
          String asked,
          String byHand,
          RegExp promise,
        )
        in <(AppLanguage, String, String, RegExp)>[
          (
            AppLanguage.uz,
            "so'rovi yuboriladi",
            "qo'lda",
            RegExp('avtomatik|qaytadi|qaytariladi'),
          ),
          (
            AppLanguage.ru,
            'запрос',
            'вручную',
            RegExp('автоматически|вернётся|вернутся|будут возвращены'),
          ),
          (
            AppLanguage.en,
            'will be asked',
            'by hand',
            RegExp('automatic|goes back|will be returned|will be refunded'),
          ),
        ]) {
      testWidgets(
        'Paylov may refuse: ${language.code} does not promise that the money comes',
        (WidgetTester tester) async {
          final OrdersWorld w = OrdersWorld(language: language);
          await paid(tester, w);
          for (final String key in <String>[
            'cancel-money',
            if (language != AppLanguage.uz) 'cancel-server-text',
          ]) {
            final String text = textIn(tester, key).replaceAll('\u00a0', ' ');
            expect(text, contains(RegExp('85[ ,]000')));
            expect(text, isNot(matches(promise)));
            expect(text, isNot(contains('avtomatik')));
          }
          final String money = textIn(tester, 'cancel-money');
          expect(money, contains(asked));
          expect(money, contains(byHand));
        },
      );
    }

    testWidgets('a screen reader\'s "double-tap and hold" asks once more', (
      WidgetTester tester,
    ) async {
      final SemanticsHandle handle = tester.ensureSemantics();
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await paid(tester, w);
      await tapKey(tester, 'cancel-reason-other');
      await tester.enterText(byKey('cancel-note'), 'Xato');
      await settle(tester);
      final SemanticsNode node = tester.getSemantics(byKey('cancel-hold'));
      expect(node.hint, 'Tugmani ikki soniya bosib turing');
      expect(node.getSemanticsData().hasAction(SemanticsAction.tap), isFalse);
      tester.semantics.longPress(
        find.semantics.byLabel('Bekor qilish uchun bosib turing'),
      );
      await settle(tester);
      expect(w.statusCalls(o.uuid), isEmpty);
      await tapKey(tester, 'sure-yes');
      expect(w.statusCalls(o.uuid), hasLength(1));
      handle.dispose();
    });

    testWidgets('no answer: nobody claims it; the order says what it is', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await paid(tester, w);
      await tapKey(tester, 'cancel-reason-out_of_stock');
      w.server.fault('/status', kind: FaultKind.lostAnswer);
      await hold(tester, 'cancel-hold', _enough);
      expect(o.status, OrderStatus.canceled);
      expect(byKey('cancel-finished'), findsOneWidget);
      expect(w.statusCalls(o.uuid), hasLength(1));
    });
  });

  group('an order that is not paid', () {
    testWidgets('rejecting: a reason first, one question, the status seen', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-reject');
      expect(byKey('cancel-hold'), findsNothing);
      await tapKey(tester, 'cancel-send');
      expect(byKey('sure-yes'), findsNothing);
      await tapKey(tester, 'cancel-reason-out_of_stock');
      await tapKey(tester, 'cancel-send');
      expect(w.statusCalls(o.uuid), isEmpty);
      await tapKey(tester, 'sure-no');
      await tapKey(tester, 'cancel-send');
      await tapKey(tester, 'sure-yes');
      expect(w.statusCalls(o.uuid), <Json>[
        <String, Object?>{
          'status': 'rejected',
          'expect_status': 'new',
          'reason': 'out_of_stock',
          'refund': 'none',
          'paid_amount': '0.00',
        },
      ]);
      expect(textIn(tester, 'detail-notice'), 'Buyurtma rad etildi');
    });

    testWidgets('"another reason" has to be written', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-reject');
      await tapKey(tester, 'cancel-reason-other');
      await tapKey(tester, 'cancel-send');
      expect(byKey('sure-yes'), findsNothing);
      await tester.enterText(byKey('cancel-note'), "Elektr yo'q");
      await settle(tester);
      await tapKey(tester, 'cancel-send');
      await tapKey(tester, 'sure-yes');
      expect(o.cancelNote, "Elektr yo'q");
    });

    testWidgets('accepted by a colleague meanwhile: 409, told, asked again', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-reject');
      await tapKey(tester, 'cancel-reason-out_of_stock');
      await tapKey(tester, 'cancel-send');
      // At the very moment of the answer: this phone cannot know yet
      w.server.acceptBy(o.uuid, 32);
      await tester.tap(byKey('sure-yes'));
      await settle(tester);
      expect(w.statusCalls(o.uuid).single['expect_status'], 'new');
      expect(o.status, OrderStatus.accepted);
      expect(
        textIn(tester, 'cancel-error'),
        "Buyurtma shu orada o'zgardi. Hozir: «Qabul qilindi».",
      );
      // What it would do now: cancel an accepted order
      expect(find.text('Buyurtmani bekor qilish'), findsWidgets);
      await tapKey(tester, 'cancel-send');
      await tapKey(tester, 'sure-yes');
      expect(w.statusCalls(o.uuid).last['status'], 'canceled');
      expect(w.statusCalls(o.uuid).last['expect_status'], 'accepted');
    });

    testWidgets('accepted by a colleague, and the phone knows: not even sent', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-reject');
      await tapKey(tester, 'cancel-reason-out_of_stock');
      await tapKey(tester, 'cancel-send');
      w.server.acceptBy(o.uuid, 32);
      await reread(tester, w);
      await tapKey(tester, 'sure-yes');
      expect(w.statusCalls(o.uuid), isEmpty);
      expect(byKey('cancel-changed'), findsOneWidget);
    });

    testWidgets(
      'paid while the page was open: what was said is asked again, and it has to be held',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder(
          paymentMethod: 'paylov',
          paid: false,
          status: OrderStatus.newOrder,
        );
        await open(tester, w);
        await openDetail(tester, o.uuid);
        await tapKey(tester, 'detail-reject');
        await tapKey(tester, 'cancel-reason-out_of_stock');
        await tapKey(tester, 'cancel-send');
        o
          ..paymentStatus = 'paid'
          ..updatedAt = w.server.now;
        await reread(tester, w);
        // The question was about an order without money
        await tapKey(tester, 'sure-yes');
        expect(w.statusCalls(o.uuid), isEmpty);
        expect(byKey('cancel-changed'), findsOneWidget);
        expect(textIn(tester, 'cancel-money'), contains('85 000'));
        expect(byKey('cancel-send'), findsNothing);
        await hold(tester, 'cancel-hold', _enough);
        expect(o.status, OrderStatus.rejected);
      },
    );
  });

  testWidgets(
    'paid at the very moment of the answer: 409, the new text, and now it is held',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        paymentMethod: 'paylov',
        paid: false,
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-reject');
      expect(
        textIn(tester, 'cancel-money'),
        "Mijozga qaytariladigan pul yo'q.",
      );
      await tapKey(tester, 'cancel-reason-out_of_stock');
      await tapKey(tester, 'cancel-send');
      o
        ..paymentStatus = 'paid'
        ..updatedAt = w.server.now.add(const Duration(seconds: 1));
      w.server.markChanged();
      final int previews = w.server.requestsTo('/cancel-preview').length;
      await tapKey(tester, 'sure-yes');
      expect(o.status, OrderStatus.newOrder);
      expect(
        textIn(tester, 'cancel-error'),
        "Buyurtma to'lovi shu orada o'zgardi. Pul haqidagi yangi matnni o'qib, qaytadan tasdiqlang.",
      );
      expect(textIn(tester, 'cancel-money'), contains("85 000 so'm uchun"));
      expect(find.textContaining("To'langan"), findsOneWidget);
      // The new preview came with the refusal
      expect(w.server.requestsTo('/cancel-preview'), hasLength(previews));
      expect(byKey('cancel-send'), findsNothing);
      await hold(tester, 'cancel-hold', _enough);
      expect(o.status, OrderStatus.rejected);
      expect(w.statusCalls(o.uuid).last, <String, Object?>{
        'status': 'rejected',
        'expect_status': 'new',
        'reason': 'out_of_stock',
        'refund': 'provider_auto',
        'paid_amount': '85000.00',
      });
    },
  );

  group('left while it is being sent', () {
    Future<(FakeOrder, Completer<void>)> sending(
      WidgetTester tester,
      OrdersWorld w,
      FaultKind kind,
    ) async {
      final FakeOrder o = await paid(tester, w);
      await tapKey(tester, 'cancel-reason-out_of_stock');
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: kind, gate: gate);
      await hold(tester, 'cancel-hold', _enough);
      return (o, gate);
    }

    testWidgets('only that page closes, and the order tells the result', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final (FakeOrder o, Completer<void> gate) = await sending(
        tester,
        w,
        FaultKind.slow,
      );
      tester.state<NavigatorState>(find.byType(Navigator).first).pop();
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      // The answer comes while the page still slides away
      gate.complete();
      await settle(tester);
      expect(o.status, OrderStatus.canceled);
      expect(byKey('detail-payment'), findsOneWidget);
      expect(textIn(tester, 'detail-notice'), 'Buyurtma bekor qilindi');
      expect(tester.takeException(), isNull);
    });

    testWidgets('something lies over it: that stays, the page under it goes', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final (FakeOrder o, Completer<void> gate) = await sending(
        tester,
        w,
        FaultKind.slow,
      );
      // As the alarm of another order does
      unawaited(
        tester
            .state<NavigatorState>(find.byType(Navigator).first)
            .push<void>(
              MaterialPageRoute<void>(
                builder: (BuildContext _) =>
                    const Scaffold(key: Key('over'), body: Text('over')),
              ),
            ),
      );
      await settle(tester);
      gate.complete();
      await settle(tester);
      expect(o.status, OrderStatus.canceled);
      expect(byKey('over'), findsOneWidget);
      await back(tester);
      expect(byKey('detail-payment'), findsOneWidget);
      expect(textIn(tester, 'detail-notice'), 'Buyurtma bekor qilindi');
    });

    testWidgets('it failed: that is told too', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final (FakeOrder o, Completer<void> gate) = await sending(
        tester,
        w,
        FaultKind.slow,
      );
      await back(tester);
      w.server.move(o.uuid, OrderStatus.preparing);
      gate.complete();
      await settle(tester);
      expect(
        textIn(tester, 'detail-notice'),
        "Bekor qilish. Buyurtma shu orada o'zgardi. Hozir: «Tayyorlanmoqda».",
      );
    });

    testWidgets('the order is left as well: the list tells it, once', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final (FakeOrder o, Completer<void> gate) = await sending(
        tester,
        w,
        FaultKind.slow,
      );
      await back(tester);
      await back(tester);
      gate.complete();
      await settle(tester);
      expect(
        find.text('${o.shortCode}: Buyurtma bekor qilindi'),
        findsOneWidget,
      );
      expect(byKey('orders-tab-new'), findsOneWidget);
    });
  });

  testWidgets('the page says which order it is about', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = await paid(tester, w);
    expect(
      find.descendant(
        of: find.byType(AppBar),
        matching: find.text(o.shortCode),
      ),
      findsOneWidget,
    );
    expect(find.text('Bekor qilish'), findsWidgets);
  });

  testWidgets('what the server does not allow: its words, no button', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = w.server.addOrder(status: OrderStatus.accepted);
    await open(tester, w);
    await openDetail(tester, o.uuid);
    w.server.override = (dynamic r) =>
        (r.uri.path as String).endsWith('/cancel-preview')
        ? const FakeResponse(200, <String, Object?>{
            'success': true,
            'message': '',
            'data': <String, Object?>{
              'status': 'accepted',
              'allowed': false,
              'reasons': <Object?>[],
              'text': "Bu buyurtmani faqat RIZQIM bekor qila oladi.",
              'hold_required': false,
            },
          })
        : null;
    await tapKey(tester, 'detail-cancel');
    expect(byKey('cancel-not-allowed'), findsOneWidget);
    expect(
      find.text('Bu buyurtmani faqat RIZQIM bekor qila oladi.'),
      findsOneWidget,
    );
    expect(byKey('cancel-send'), findsNothing);
    expect(byKey('cancel-hold'), findsNothing);
  });

  testWidgets('without a connection nothing can be cancelled; again', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = w.server.addOrder();
    await open(tester, w);
    await openDetail(tester, o.uuid);
    w.server.offline = true;
    await tapKey(tester, 'detail-reject');
    expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
    expect(byKey('cancel-send'), findsNothing);
    w.server.offline = false;
    await tester.tap(find.text('Qayta urinish'));
    await settle(tester);
    expect(byKey('cancel-send'), findsOneWidget);
  });
}
