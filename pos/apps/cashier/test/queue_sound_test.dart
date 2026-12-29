import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/settings/cashier_prefs.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// The queue's sound (docs/guides/kassa.md, 17): one for every order that comes from outside the till. One paid online
/// is accepted by its payment and never waits in "new", so its place in the open orders is what rings.
void main() {
  late P22 p;
  late List<MethodCall> sounds;

  Future<void> openQueue(WidgetTester tester) async {
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
  }

  // In the test's own zone (its clock), not in setUp
  void start(WidgetTester tester) {
    p = P22();
    sounds = recordSystemSounds(tester);
  }

  /// An order from the Mini App the store already works on: paid online unless said otherwise.
  String accepted({
    String method = 'click',
    String payment = 'paid',
    String status = 'accepted',
  }) {
    final String uuid = p.backend.seedOnlineOrder(emit: false);
    p.backend.onlineOrders.last.addAll(<String, Object?>{
      'status': status,
      'payment_method': method,
      'payment_status': payment,
    });
    return uuid;
  }

  Map<String, Object?> row(String uuid) => p.backend.onlineOrders.firstWhere(
    (Map<String, Object?> o) => o['uuid'] == uuid,
  );

  /// The queue is read again: some order changed, as the real-time channel says.
  Future<void> reread(WidgetTester tester) async {
    p.state.emit('order.status_changed', <String, Object?>{
      'order': <String, Object?>{
        'uuid': 'any',
        'status': 'accepted',
        'store_id': FakePosState.storeId,
        'branch_id': FakePosState.branchId,
        'courier_id': null,
        'updated_at': p.state.now().toUtc().toIso8601String(),
      },
    });
    // Longer than the scheduler spreads such reads out, and than the polling
    await tester.pump(const Duration(seconds: 20));
    await tester.pumpAndSettle();
  }

  testWidgets('an order paid online is heard once, however often it is read', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    final String uuid = accepted();
    await reread(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    expect(sounds, hasLength(1));

    await reread(tester);
    row(uuid)['status'] = 'preparing';
    await reread(tester);
    expect(sounds, hasLength(1));

    // The next one is news again
    accepted(method: 'payme');
    await reread(tester);
    expect(sounds, hasLength(2));
  });

  testWidgets('the kitchen was quicker than the till: heard all the same', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    accepted(status: 'preparing');
    await reread(tester);
    expect(sounds, hasLength(1));
  });

  testWidgets('what is there when the till starts is not news', (
    WidgetTester tester,
  ) async {
    start(tester);
    accepted();
    p.backend.seedOnlineOrder(emit: false);
    await openQueue(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    await reread(tester);
    expect(sounds, isEmpty);
  });

  testWidgets('came while the connection was lost: heard once it is back', (
    WidgetTester tester,
  ) async {
    start(tester);
    accepted();
    await openQueue(tester);
    p.h.adapter.offline = true;
    accepted();
    await reread(tester);
    expect(sounds, isEmpty);
    p.h.adapter.offline = false;
    await reread(tester);
    expect(find.text('Ochiq buyurtmalar (2)'), findsOneWidget);
    expect(sounds, hasLength(1));
    await reread(tester);
    expect(sounds, hasLength(1));
  });

  testWidgets('new first, accepted later: one sound, not two', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    // Paid after closing: it waits for the store, and somebody accepts it in the panel
    final String uuid = p.backend.seedOnlineOrder(emit: false);
    row(uuid).addAll(<String, Object?>{
      'payment_method': 'click',
      'payment_status': 'paid',
    });
    await reread(tester);
    expect(sounds, hasLength(1));
    row(uuid)['status'] = 'accepted';
    await reread(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    expect(sounds, hasLength(1));
  });

  testWidgets('orders taken at a till are never heard', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    p.state.orders[uuid]!['payment_status'] = 'paid';
    await reread(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    expect(sounds, isEmpty);
  });

  testWidgets('not paid online, accepted elsewhere: somebody has seen it', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    final String uuid = accepted(method: 'cash', payment: 'pending');
    await reread(tester);
    row(uuid)['payment_status'] = 'paid';
    await reread(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    expect(sounds, isEmpty);
  });

  testWidgets('the sound is off in the settings: silent', (
    WidgetTester tester,
  ) async {
    start(tester);
    await openQueue(tester);
    await CashierPrefs.instance.setSound(false);
    addTearDown(() => CashierPrefs.instance.setSound(true));
    accepted();
    await reread(tester);
    expect(sounds, isEmpty);
  });
}
