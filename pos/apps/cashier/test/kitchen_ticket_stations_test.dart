import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:rizqim_cashier/src/features/order/kitchen_tickets.dart';
import 'package:rizqim_cashier/src/features/queue/kitchen_output_texts.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// LR review C1: a kitchen where every station has its own printer and there is no general one: a combo comes out at
/// every station that cooks a part of it (its own parts only), a dish without a station on the printer the server names.
void main() {
  Future<void> wait(WidgetTester tester) async {
    for (var i = 0; i < 20; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  List<String> paper(P22 p, int printer) => <String>[
    for (final EscPosDocument d in p.h.printerFor('server-$printer').documents)
      d.text,
  ];

  /// Osh (station 1, printer 2) and Bar (station 2, printer 3).
  P22 twoStations({int? stationlessPrinter}) {
    final P22 p = P22();
    p.state.printers.add(<String, Object?>{
      ...p.state.printers[1],
      'id': 3,
      'name': 'Bar',
      'address': '192.168.1.52',
      'station_id': 2,
    });
    Map<String, Object?> output(int? id, String? name, int? printer) =>
        <String, Object?>{
          'station_id': id,
          'name': name,
          'screen': false,
          'printer': printer == null ? null : 'Printer $printer',
          'printer_id': printer,
          'till': null,
        };
    p.state.bootstrapExtras['kitchen_output'] = <String, Object?>{
      'stations': <Object?>[
        output(1, 'Osh', 2),
        output(2, 'Bar', 3),
        output(null, null, stationlessPrinter),
      ],
    };
    return p;
  }

  /// The order's first line becomes a combo: a lavash (station 1) and a Pepsi (station 2).
  PosOrder combo(P22 p, String order, {bool known = true}) {
    final Map<String, Object?> json = p.state.orders[order]!;
    final Map<String, Object?> line =
        ((json['items']! as List<Object?>).first! as Map<Object?, Object?>)
            .cast<String, Object?>()
          ..['station_id'] = null
          ..['product_name'] = 'Lavash kombo'
          ..['combo_parts'] = <Object?>[
            for (final (int id, String name, int station)
                in const <(int, String, int)>[
                  (91, 'Lavash', 1),
                  (92, 'Pepsi', 2),
                ])
              <String, Object?>{
                'slot_name': name,
                'name': name,
                'label': name,
                'quantity': 1,
                'item_id': id,
                if (known) 'station_id': station,
              },
          ];
    json['items'] = <Object?>[line];
    return PosOrder.fromJson(PosJson(json));
  }

  testWidgets("the till's own combo: each station's paper has its own parts", (
    WidgetTester tester,
  ) async {
    final P22 p = twoStations();
    final String uuid = p.state.seedOrder(tableId: 1);
    await pumpHome(tester, p.h);
    final PosOrder order = combo(p, uuid);
    final KitchenTickets tickets = p.h.services.kitchenTickets.tickets;

    expect(await settle(tester, tickets.printSent(null, order)), 2);
    await wait(tester);
    expect(paper(p, 2).single, contains('- Lavash'));
    expect(paper(p, 2).single, isNot(contains('- Pepsi')));
    expect(paper(p, 3).single, contains('Pepsi'));

    // Taken off: both are told
    expect(
      await settle(tester, tickets.printVoid(order, order.items.single)),
      2,
    );
    await wait(tester);
    expect(paper(p, 3).last, contains("O'CHIRILDI"));

    // What the hub prints for a waiter names both stations
    expect(await settle(tester, tickets.printLines(order, order.items)), <int?>{
      1,
      2,
    });
  });

  testWidgets("a request for one station prints that station's parts", (
    WidgetTester tester,
  ) async {
    final P22 p = twoStations();
    final String uuid = p.state.seedOrder(tableId: 1);
    await pumpHome(tester, p.h);
    final PosOrder order = combo(p, uuid);
    p.backend.announceTicket(
      uuid,
      itemIds: <int>[order.items.single.id],
      stationId: 2,
    );
    await wait(tester);
    expect(paper(p, 2), isEmpty);
    expect(paper(p, 3).single, contains('Pepsi'));
    expect(paper(p, 3).single, isNot(contains('- Lavash')));

    // An older server does not say where the parts cook: the whole combo rather than nothing
    combo(p, uuid, known: false);
    p.backend.announceTicket(
      uuid,
      itemIds: <int>[order.items.single.id],
      stationId: 1,
    );
    await wait(tester);
    expect(paper(p, 2).single, contains('Pepsi'));
  });

  testWidgets(
    'a dish without a station comes out of the printer the server names, asked for or its own',
    (WidgetTester tester) async {
      final P22 p = twoStations(stationlessPrinter: 3);
      final String uuid = p.state.seedOrder(tableId: 1);
      await pumpHome(tester, p.h);
      final Map<String, Object?> json = p.state.orders[uuid]!;
      for (final Object? i in json['items']! as List<Object?>) {
        (i! as Map<Object?, Object?>)['station_id'] = null;
      }
      final PosOrder order = PosOrder.fromJson(PosJson(json));
      expect(
        await settle(
          tester,
          p.h.services.kitchenTickets.tickets.printSent(null, order),
        ),
        1,
      );
      p.backend.announceTicket(
        uuid,
        itemIds: <int>[for (final PosOrderItem i in order.items) i.id],
      );
      await wait(tester);
      expect(paper(p, 2), isEmpty);
      expect(paper(p, 3), hasLength(2));
    },
  );

  test('dishes without a station that come out nowhere are said', () {
    const PosStationOutput grill = PosStationOutput(
      stationId: 1,
      name: 'Mangal',
      printer: 'Mangal',
      tillUuid: 'a',
    );
    const PosStationOutput bar = PosStationOutput(stationId: 2, name: 'Bar');
    const PosStationOutput without = PosStationOutput();
    expect(
      silentStationsText(<PosStationOutput>[without]),
      "Sexi ko'rsatilmagan taomlar oshxonada hech qayerda chiqmaydi: ularni o'zingiz ayting.",
    );
    expect(
      silentStationsText(<PosStationOutput>[bar, without]),
      allOf(contains('«Bar»: ekran ham'), contains("Sexi ko'rsatilmagan")),
    );
    expect(silentStations(<PosStationOutput>[grill, without]), hasLength(1));
  });
}
