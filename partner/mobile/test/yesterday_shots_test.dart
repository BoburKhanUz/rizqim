import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus;

import 'support/shell_harness.dart';
import 'support/shots.dart';

typedef _Json = Map<String, Object?>;

/// The approved drawing of "Kechagi kun": 31 December, and the Friday after; `PARTNER_SHOTS=<folder>` writes pictures.
void main() {
  setUpAll(loadShotFonts);

  final _Json drawn =
      ((jsonDecode(
                    File('test/fixtures/day_story_words.json')
                        .readAsStringSync(),
                  ) as _Json)['stories']!
                  as List<Object?>)
              .cast<_Json>()
              .first['story']!
          as _Json;
  final _Json reason = (drawn['reasons']! as List<Object?>).first! as _Json;

  Future<ShellWorld> open(
    WidgetTester tester,
    DateTime now,
    _Json story,
  ) async {
    final ShellWorld w = ShellWorld(server: FakePartnerServer(now: now));
    w.server
      ..stores[7]!.name = 'Rohat choyxonasi'
      ..addBranch(id: 13)
      ..dayStory.tell(story);
    for (final MapEntry<OrderStatus, int> e in <OrderStatus, int>{
      OrderStatus.accepted: 6,
      OrderStatus.preparing: 1,
      OrderStatus.delivered: 5,
    }.entries) {
      for (int i = 0; i < e.value; i++) {
        w.server.addOrder(status: e.key, total: '107000.00');
      }
    }
    await openApp(tester, w, signedIn: 30, size: const Size(390, 844));
    // A store whose phones all ring
    for (final FakeDevice d in w.server.devices.values) {
      d.readyAt = now;
    }
    await read(tester, w);
    await tapKey(tester, 'nav-/today');
    return w;
  }

  Future<void> shot(WidgetTester tester, String name) async {
    expect(tester.takeException(), isNull);
    if (shotsFolder != null) await shoot(tester, name);
  }

  final DateTime thursday = DateTime.utc(2026, 12, 31, 8, 5);

  testWidgets('a worse day', (WidgetTester tester) async {
    final ShellWorld w = await open(tester, thursday, drawn);
    await shot(tester, '1_bugun');
    await tapKey(tester, 'yesterday-card');
    expect(find.text('30-dekabr, chorshanba'), findsOneWidget);
    await shot(tester, '2_kamaydi');
    await closeApp(tester, w);
  });

  testWidgets('a better day', (WidgetTester tester) async {
    final ShellWorld w = await open(
      tester,
      thursday.add(const Duration(days: 2)),
      <String, Object?>{
        ...drawn,
        'date': '2027-01-01',
        'base_date': '2026-12-25',
        'value': '5340000.00',
        'difference': '620000.00',
        'direction': 'up',
        'reasons': <_Json>[
          <String, Object?>{
            ...reason,
            'kind': 'dish_quantity',
            'name': 'Osh',
            'amount': '410000.00',
            'quantity': '148',
            'base_quantity': '121',
          },
          <String, Object?>{
            ...reason,
            'kind': 'channel_orders',
            'channel': 'takeaway',
            'amount': '190000.00',
            'count': 44,
            'base_count': 33,
          },
          <String, Object?>{
            ...reason,
            'kind': 'ingredient_price',
            'name': 'Kartoshka',
            'unit': 'kg',
            'amount': '45000.00',
            'quantity': '30',
            'price': '5000.00',
            'base_price': '6500.00',
          },
        ],
        'other': '-25000.00',
      },
    );
    await tapKey(tester, 'yesterday-card');
    expect(find.text('1-yanvar, juma'), findsOneWidget);
    await shot(tester, '3_kopaydi');
    await closeApp(tester, w);
  });

  testWidgets('a shift still open', (WidgetTester tester) async {
    final ShellWorld w = await open(tester, thursday, <String, Object?>{
      ...drawn,
      'state': 'open',
      'value': null,
    });
    await shot(tester, '4_bugun_smena_ochiq');
    await tapKey(tester, 'yesterday-card');
    expect(find.text('Smena hali yopilmagan'), findsOneWidget);
    await shot(tester, '5_smena_ochiq');
    await closeApp(tester, w);
  });
}
