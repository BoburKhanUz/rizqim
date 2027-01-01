import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/settings/cashier_prefs.dart';
import 'package:rizqim_cashier/src/shell/approval_dialog.dart';

import 'support/harness.dart';
import 'support/p22.dart';

Finder key(String k) => find.byKey(ValueKey<String>(k));

/// The button stands under the drawer's figures, down the page: X and Z stay where they were.
Future<void> toDrawer(WidgetTester tester) => tester.scrollUntilVisible(
  key('shift-drawer'),
  300,
  scrollable: find.byType(Scrollable).last,
);

/// Wave L (finding 9): opening a shift tells the last count of the drawer; a difference is asked about and never refused; a
/// mistyped sum is corrected with the manager's approval; without the server the till says what it remembers.
void main() {
  final Map<String, Object?> close = <String, Object?>{
    'shift_uuid': 'x',
    'z_number': 12,
    'counted_cash': '200000.00',
    'closed_at': '2026-11-14T18:40:00+00:00',
    'closed_by': <String, Object?>{'id': 3, 'name': 'Kamola Karimova'},
  };

  String banner(WidgetTester tester) => tester
      .widgetList<Text>(
        find.descendant(of: key('last-count'), matching: find.byType(Text)),
      )
      .map((Text t) => t.data)
      .join();

  void offline(P22 p) => p.h.adapter.respond = (RequestOptions o) =>
      o.uri.path.contains('/shifts/')
      ? throw DioException.connectionError(requestOptions: o, reason: 'lost')
      : null;

  testWidgets(
    'the last count is shown; the same sum opens without a question',
    (WidgetTester tester) async {
      final P22 p = P22()..state.lastClose = close;
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      expect(banner(tester), contains('sanalgan: ${uzs(200000)}'));
      expect(banner(tester), contains('Z-12'));
      expect(banner(tester), isNot(contains('eslab qolgan')));
      await enter(tester, 'opening-cash', '200000');
      expect(key('opening-difference'), findsNothing);
      await tapKey(tester, 'shift-open');
      expect(p.state.shift, isNotNull);
      expect(key('opening-check'), findsNothing);
    },
  );

  testWidgets('a difference: the reason is chosen and goes with the opening', (
    WidgetTester tester,
  ) async {
    final P22 p = P22()..state.lastClose = close;
    await pumpHome(tester, p.h);
    await openSection(tester, 'Smena');
    await enter(tester, 'opening-cash', '150000');
    expect(key('opening-difference'), findsOneWidget);
    await tapText(tester, 'Restoran egasiga berildi');
    await tapKey(tester, 'shift-open');
    expect(p.state.shift!['opening_check'], <String, Object?>{
      'previous_close': '200000.00',
      'difference': '-50000.00',
      'reason': 'owner',
      'note': null,
    });
    expect(
      find.descendant(
        of: key('opening-check'),
        matching: find.textContaining('restoran egasiga berildi'),
      ),
      findsOneWidget,
    );
  });

  testWidgets('without a reason it asks once and then opens: never refused', (
    WidgetTester tester,
  ) async {
    final P22 p = P22()..state.lastClose = close;
    await pumpHome(tester, p.h);
    await openSection(tester, 'Smena');
    // Nothing typed is a drawer with nothing in it
    await tapKey(tester, 'shift-open');
    expect(p.state.shift, isNull);
    expect(key('opening-reason-asked'), findsOneWidget);
    await tapKey(tester, 'shift-open');
    expect(p.state.shift!['opening_cash'], '0.00');
    expect(
      (p.state.shift!['opening_check']! as Map<String, Object?>)['reason'],
      isNull,
    );
    expect(find.textContaining("ko'rsatilmagan"), findsOneWidget);
  });

  testWidgets('"Boshqa" asks for a text', (WidgetTester tester) async {
    final P22 p = P22()..state.lastClose = close;
    await pumpHome(tester, p.h);
    await openSection(tester, 'Smena');
    await enter(tester, 'opening-cash', '260000');
    await tapText(tester, 'Boshqa');
    await tapKey(tester, 'shift-open');
    expect(p.state.shift, isNull);
    await enter(tester, 'opening-note', "Kechagi qarz qo'shildi");
    await tapKey(tester, 'shift-open');
    final Map<String, Object?> check =
        p.state.shift!['opening_check']! as Map<String, Object?>;
    expect(check['reason'], 'other');
    expect(check['note'], "Kechagi qarz qo'shildi");
  });

  testWidgets(
    'no internet: the till tells the last count it remembers, and says so; it survives a restart',
    (WidgetTester tester) async {
      final P22 p = P22();
      await CashierPrefs.instance.setLastCount(
        '${FakePosState.deviceUuid}.${FakePosState.branchId}',
        PosLastClose.fromJson(PosJson(close)),
      );
      // As after a restart: read back from the till's own disk
      CashierPrefs.instance.reset();
      offline(p);
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      expect(find.textContaining("smenani yuklab bo'lmadi"), findsOneWidget);
      expect(banner(tester), contains('sanalgan: ${uzs(200000)}'));
      expect(banner(tester), contains('eslab qolgan oxirgi sanoq'));
    },
  );

  testWidgets(
    'an older server: the till compares with its own close, and nothing offers a correction',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state
        ..tellsLastClose = false
        ..openShift();
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await toDrawer(tester);
      expect(key('opening-fix'), findsNothing);
      await tester.drag(find.byType(ListView).last, const Offset(0, 4000));
      await tester.pumpAndSettle();
      await tapKey(tester, 'z-open');
      await enter(tester, 'denom-50000', '2');
      await tapKey(tester, 'z-close');
      expect(banner(tester), contains('sanalgan: ${uzs(100000)}'));
      expect(banner(tester), contains('eslab qolgan'));
      await enter(tester, 'opening-cash', '100000');
      await tapKey(tester, 'shift-open');
      expect(p.state.shift, isNotNull);
      expect(key('opening-check'), findsNothing);
    },
  );

  testWidgets('a mistyped opening sum is corrected with the manager', (
    WidgetTester tester,
  ) async {
    final P22 p = P22()..state.lastClose = close;
    p.state.openShift(openingCash: '2000000.00');
    await pumpHome(tester, p.h);
    await openSection(tester, 'Smena');
    expect(key('opening-check'), findsOneWidget);
    await toDrawer(tester);
    await tapKey(tester, 'opening-fix');
    await enter(tester, 'opening-fix-amount', '200000');
    await tapKey(tester, 'opening-fix-submit');
    expect(find.text("Menejer tasdig'i"), findsOneWidget);
    // The manager reads what they approve, not the name of the permission behind it
    final Finder asked = find.byType(ManagerApprovalDialog);
    expect(
      find.descendant(
        of: asked,
        matching: find.text("Boshlang'ich naqdni tuzatish"),
      ),
      findsOneWidget,
    );
    expect(find.text('Buyurtmani bekor qilish'), findsNothing);
    expect(p.state.shift!['opening_cash'], '2000000.00');
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
    expect(p.state.shift!['opening_cash'], '200000.00');
    final Object? approval = p.h.adapter.requests
        .lastWhere((RequestOptions o) => o.path.endsWith('/pos/approvals'))
        .data;
    expect(approval, containsPair('permission', 'orders.cancel'));
    expect(approval, containsPair('action', 'pos.shift_opening_corrected'));
    expect(key('opening-check'), findsNothing);
    expect(find.text(uzs(200000)), findsWidgets);
  });

  testWidgets('fits 390×844', (WidgetTester tester) async {
    final P22 p = P22()..state.lastClose = close;
    await pumpHome(tester, p.h, size: const Size(390, 844));
    await tester.tap(
      find.descendant(
        of: find.byType(NavigationBar),
        matching: find.text('Smena'),
      ),
    );
    await tester.pumpAndSettle();
    await tapKey(tester, 'shift-open');
    expect(key('opening-reason-asked'), findsOneWidget);
    await tapKey(tester, 'shift-open');
    await toDrawer(tester);
    await tapKey(tester, 'opening-fix');
    await enter(tester, 'opening-fix-amount', '150000');
    expect(tester.takeException(), isNull);
  });
}
