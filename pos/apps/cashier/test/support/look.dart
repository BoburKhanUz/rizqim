import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/shell/routes.dart';

import 'counter.dart';
import 'p22.dart';

/// A till with [lookMenu]; [counter] adds the quick counter.
Future<P22> till({bool counter = false, bool shift = true}) async {
  final P22 p = P22(offlineStore: await SyncStore.open(MemorySyncStorage()));
  lookMenu(p.state);
  if (counter) {
    p.state.format = formatBlock(
      mode: 'hybrid',
      modules: const <String>[
        'quick_counter',
        'queue_numbers',
        'queue_calling',
        'table_service',
        'bookings',
        'customer_accounts',
      ],
    );
    FakeQueueBackend(p);
  }
  if (shift) p.state.openShift();
  return p;
}

Future<void> section(WidgetTester tester, String label) async {
  final Finder nav = find.byType(NavigationRail).evaluate().isNotEmpty
      ? find.byType(NavigationRail)
      : find.byType(NavigationBar);
  await tester.tap(find.descendant(of: nav, matching: find.text(label)).last);
  await tester.pumpAndSettle();
}

BuildContext shell(WidgetTester tester) => tester.element(
  (find.byType(NavigationRail).evaluate().isNotEmpty
          ? find.byType(NavigationRail)
          : find.byType(NavigationBar))
      .first,
);

Future<void> openOrder(WidgetTester tester, String uuid) async {
  CashierRoutes.openOrder<void>(shell(tester), orderUuid: uuid).ignore();
  await tester.pumpAndSettle();
}

Future<void> openBill(WidgetTester tester, String uuid) async {
  CashierRoutes.openBilling<void>(shell(tester), orderUuid: uuid).ignore();
  await tester.pumpAndSettle();
}

/// Scrolls the last list of the screen until [f] can be tapped, and taps it.
Future<void> reach(WidgetTester tester, Finder f) async {
  for (var i = 0; i < 40 && f.evaluate().isEmpty; i++) {
    await tester.drag(find.byType(Scrollable).last, const Offset(0, -120));
    await tester.pumpAndSettle();
  }
  await tester.ensureVisible(f.last);
  await tester.pumpAndSettle();
  await tester.tap(f.last);
  await tester.pumpAndSettle();
}

const List<(int, String)> big = <(int, String)>[
  (3, '7.500'),
  (103, '24'),
  (104, '6'),
  (105, '12'),
  (1, '10'),
  (2, '20'),
];

/// A hall in the middle of the evening.
void busyHall(P22 p) {
  p.state.seedOrder(tableId: 1, guests: 25, lines: big);
  p.state.seedOrder(tableId: 2, guests: 6, age: const Duration(minutes: 20));
  final String printed = p.state.seedOrder(tableId: 11, guests: 4);
  p.state.billPrinted.add(printed);
  p.state.seedOrder(
    guests: 1,
    lines: const <(int, String)>[(104, '2'), (102, '3')],
    age: const Duration(minutes: 7),
  );
  p.state.reservations[3] = <String, Object?>{
    'booking_uuid': 'b1',
    'starts_at': '2026-10-22T13:40:00Z',
    'guests': 12,
    'contact_name': 'Abdurahmon Xolmatov',
    'contact_phone': '+998901234567',
  };
}

/// A menu as a real choyxona has it: many dishes, long names, a sold-out one.
void lookMenu(FakePosState s) {
  s.categories
    ..add(_category(11, "Go'shtli taomlar va kaboblar", 3))
    ..add(_category(12, "Sho'rvalar", 4))
    ..add(_category(13, 'Salatlar', 5))
    ..add(_category(14, 'Salqin ichimliklar', 6));
  void add(int id, int category, String name, String price) =>
      s.products.add(s.sampleProduct(id, category, name, price));
  add(101, 12, "Mastava", '28000.00');
  add(102, 12, "Qo'y go'shtidan sho'rva", '38000.00');
  add(103, 11, "Qo'y go'shtidan qozon kabob (katta porsiya)", '95000.00');
  add(104, 11, "Mol go'shtidan jaz, piyoz bilan", '62000.00');
  add(105, 13, 'Achchiq-chuchuk', '15000.00');
  add(106, 13, 'Bodring va pomidorli bahor salati', '22000.00');
  add(107, 14, 'Coca-Cola 1.5 l', '18000.00');
  add(108, 14, 'Suv gazsiz 0.5 l', '4000.00');
  add(109, 11, 'Tandir kabob 1 kg', '260000.00');
  add(110, 12, "Lag'mon", '34000.00');
  add(111, 12, 'Norin (katta)', '42000.00');
  add(112, 14, 'Uy limonadi 1 l', '30000.00');
  (s.availability['sold_out']! as Map<String, Object?>)['variants'] = <int>[
    111,
  ];
}

Map<String, Object?> _category(int id, String name, int order) =>
    <String, Object?>{
      'id': id,
      'name': name,
      'parent_id': null,
      'sort_order': order,
      'image_url': null,
    };
