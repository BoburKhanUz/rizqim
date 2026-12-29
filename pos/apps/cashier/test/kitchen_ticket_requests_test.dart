import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:rizqim_cashier/src/features/queue/kitchen_output_texts.dart';
import 'package:rizqim_cashier/src/printing/kitchen_ticket_service.dart';

import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// L sharh 2 #1: qog'ozda ishlaydigan oshxona hech bir kassa o'zi chiqarmagan markalarni (ofitsiant telefoni, onlayn
/// buyurtma, vaqti kelgan buyurtma, boshqa joydan o'chirilgan taom, ko'chirilgan stol) shu kassadan bir marta oladi:
/// `kitchen.ticket_requested`, o'tkazib yuborilgani `GET /pos/kitchen-tickets` dan.
void main() {
  List<String> kitchen(P22 p) => <String>[
    for (final EscPosDocument d in p.h.printerFor('server-2').documents) d.text,
  ];

  Future<void> wait(WidgetTester tester) async {
    for (var i = 0; i < 20; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  List<int> itemsOf(P22 p, String order) => <int>[
    for (final Object? i in p.state.orders[order]!['items']! as List<Object?>)
      if (i is Map && i['station_id'] == 1) i['id']! as int,
  ];

  testWidgets(
    "a waiter's order prints on the kitchen printer once, also with the screen locked",
    (WidgetTester tester) async {
      final P22 p = P22(
        offlineStore: await SyncStore.open(MemorySyncStorage()),
      );
      final String order = p.state.seedOrder(tableId: 1, waiterId: 4);
      await pumpHome(tester, p.h);
      await settle(tester, p.h.data.session.lock(reason: 'idle'));
      await tester.pump(const Duration(seconds: 1));

      p.backend.announceTicket(order, itemIds: itemsOf(p, order), stationId: 1);
      await wait(tester);
      expect(kitchen(p), hasLength(1));
      expect(kitchen(p).single, contains('OSH'));
      expect(kitchen(p).single, contains('1-xona'));
      expect(p.backend.kitchenTicketRows.single['printed'], isTrue);

      p.h.hub.dropAll();
      await wait(tester);
      expect(kitchen(p), hasLength(1));
    },
  );

  testWidgets(
    'the confirmation was lost and the till restarted: the same ticket never prints twice',
    (WidgetTester tester) async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final P22 p = P22(offlineStore: await SyncStore.open(disk));
      final String order = p.state.seedOrder(tableId: 1);
      await pumpHome(tester, p.h);
      p.backend.announceTicket(order, itemIds: itemsOf(p, order), stationId: 1);
      await wait(tester);
      expect(kitchen(p), hasLength(1));

      // The server never heard of it: the request is still on its list
      p.backend.kitchenTicketRows.single['printed'] = false;
      final KitchenTicketService restarted = KitchenTicketService(
        data: p.h.data,
        tickets: p.h.services.kitchenTickets.tickets,
      );
      addTearDown(restarted.dispose);
      await settle(tester, restarted.catchUp());
      await wait(tester);
      expect(kitchen(p), hasLength(1));
      expect(p.backend.kitchenTicketRows.single['printed'], isTrue);
    },
  );

  testWidgets(
    'what the hub printed over the LAN in an outage is only confirmed; another station of it prints',
    (WidgetTester tester) async {
      final P22 p = P22();
      final String order = p.state.seedOrder(tableId: 1);
      p.backend
        ..announceTicket(
          order,
          itemIds: itemsOf(p, order),
          stationId: 1,
          sourceKey: 'op-1',
          broadcast: false,
        )
        ..announceTicket(
          order,
          itemIds: itemsOf(p, order),
          stationId: 1,
          sourceKey: 'op-2',
          broadcast: false,
        );
      await pumpHome(tester, p.h);
      await wait(tester);
      final int before = kitchen(p).length;
      for (final Map<String, Object?> row in p.backend.kitchenTicketRows) {
        row['request_id'] = 'again-${row['request_id']}';
        row['printed'] = false;
        row['taken'] = null;
      }
      final KitchenTicketService service = KitchenTicketService(
        data: p.h.data,
        tickets: p.h.services.kitchenTickets.tickets,
        printedOnLan: (String op, int? station) => op == 'op-1' && station == 1,
      );
      addTearDown(service.dispose);
      await settle(tester, service.catchUp());
      await wait(tester);
      expect(kitchen(p), hasLength(before + 1));
      expect(
        p.backend.kitchenTicketRows.map(
          (Map<String, Object?> r) => r['printed'],
        ),
        everyElement(isTrue),
      );
    },
  );

  testWidgets(
    "merging two tables prints nothing again: the other table's food is at the kitchen already",
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state
        ..seedOrder(tableId: 1)
        ..seedOrder(tableId: 12, lines: const <(int, String)>[(3, '1.500')]);
      await pumpHome(tester, p.h);
      await openPlace(tester, '1-xona');
      await tester.tap(find.byTooltip('Birlashtirish'));
      await tester.pumpAndSettle();
      await tester.tap(find.textContaining('Tapchan 2'));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled('Birlashtirish'));
      await wait(tester);
      expect(find.text('Buyurtmalar birlashtirildi'), findsOneWidget);
      expect(kitchen(p), isEmpty);
    },
  );

  testWidgets(
    'one the till missed prints after it reconnects; an online order says whose it is and its note',
    (WidgetTester tester) async {
      final P22 p = P22();
      final String order = p.state.seedOrder();
      await pumpHome(tester, p.h);
      p.backend.announceTicket(
        order,
        itemIds: itemsOf(p, order),
        stationId: 1,
        orderLabel: 'Onlayn, olib ketish',
        orderNote: 'Piyozsiz',
        broadcast: false,
      );
      await wait(tester);
      expect(kitchen(p), isEmpty);

      p.h.hub.dropAll();
      await wait(tester);
      expect(kitchen(p), hasLength(1));
      expect(kitchen(p).single, contains('Onlayn, olib'));
      expect(kitchen(p).single, contains('Izoh: Piyozsiz'));
    },
  );

  testWidgets("a void and a moved table say so on paper", (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    final String order = p.state.seedOrder(tableId: 2);
    await pumpHome(tester, p.h);
    p.backend
      ..announceTicket(
        order,
        kind: 'void',
        itemIds: itemsOf(p, order),
        stationId: 1,
        note: 'Buyurtma bekor qilindi',
      )
      ..announceTicket(
        order,
        kind: 'moved',
        itemIds: itemsOf(p, order),
        stationId: 1,
        note: '1-xona',
      );
    await wait(tester);
    expect(kitchen(p), hasLength(2));
    expect(kitchen(p).first, contains("O'CHIRILDI"));
    expect(kitchen(p).first, contains('Sabab: Buyurtma bekor qilindi'));
    expect(kitchen(p).last, contains("STOL O'ZGARDI"));
    expect(kitchen(p).last, contains('Oldin: 1-xona'));
    expect(kitchen(p).last, contains('Endi: 2-xona'));
  });

  testWidgets('out of paper: the banner and its retry, confirmed only when it is on paper; cancelled meanwhile: it does '
      'not come out', (WidgetTester tester) async {
    final P22 p = P22();
    final String order = p.state.seedOrder(tableId: 1);
    await pumpHome(tester, p.h);
    p.h
        .printerFor('server-2')
        .failNext(
          2,
          const PrinterException(PrinterErrorKind.paperOut, "Qog'oz tugadi"),
        );
    p.backend.announceTicket(order, itemIds: itemsOf(p, order), stationId: 1);
    await wait(tester);
    expect(kitchen(p), isEmpty);
    expect(find.textContaining('Marka chop etilmadi'), findsOneWidget);
    expect(p.backend.kitchenTicketRows.single['printed'], isFalse);

    // Read again meanwhile (the poll): no second copy waits for the paper
    p.h.hub.dropAll();
    await wait(tester);
    await tapButton(tester, 'Qayta urinish');
    await wait(tester);
    await tapButton(tester, 'Qayta urinish');
    await wait(tester);
    expect(kitchen(p), hasLength(1));
    expect(p.backend.kitchenTicketRows.single['printed'], isTrue);
    expect(find.textContaining('Marka chop etilmadi'), findsNothing);

    // The next one waits for paper too, and its order is cancelled: the server no longer lists it
    p.h
        .printerFor('server-2')
        .failNext(
          1,
          const PrinterException(PrinterErrorKind.paperOut, "Qog'oz tugadi"),
        );
    p.backend.announceTicket(order, itemIds: itemsOf(p, order), stationId: 1);
    await wait(tester);
    p.backend.kitchenTicketRows.last['dismissed'] = true;
    p.h.hub.dropAll();
    await wait(tester);
    expect(find.textContaining('Marka chop etilmadi'), findsNothing);
    expect(kitchen(p), hasLength(1));
  });

  testWidgets(
    'what did not come out by itself is listed; the cashier prints it or closes it',
    (WidgetTester tester) async {
      final P22 p = P22();
      final String order = p.state.seedOrder(tableId: 1);
      final String other = p.state.seedOrder(tableId: 2);
      p.backend
        ..announceTicket(
          order,
          itemIds: itemsOf(p, order),
          stationId: 1,
          list: 'missed',
          targetDevice: 'another-till',
          targetName: 'Kassa 2',
          broadcast: false,
        )
        ..announceTicket(
          other,
          itemIds: itemsOf(p, other),
          stationId: 1,
          list: 'missed',
          broadcast: false,
        );
      await pumpHome(tester, p.h);
      await wait(tester);
      expect(kitchen(p), isEmpty);
      expect(
        find.textContaining('Oshxona markasi chiqmadi (2)'),
        findsOneWidget,
      );
      expect(find.textContaining('«Kassa 2» chiqarmadi'), findsOneWidget);

      await tapKey(tester, 'missed-print-ticket-1');
      await wait(tester);
      expect(kitchen(p), hasLength(1));
      expect(kitchen(p).single, contains('1-xona'));

      await tapKey(tester, 'missed-close-ticket-2');
      await wait(tester);
      expect(kitchen(p), hasLength(1));
      expect(p.backend.kitchenTicketRows.last['dismissed'], isTrue);
      expect(find.textContaining('Oshxona markasi chiqmadi'), findsNothing);
    },
  );

  testWidgets(
    'an older server without the list: nothing prints, nothing is said',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state
        ..kitchenInbox = null
        ..seedOrder(tableId: 1);
      p.state.seedOrder(tableId: 1);
      await pumpHome(tester, p.h);
      await wait(tester);
      expect(kitchen(p), isEmpty);
      expect(find.textContaining('Oshxona markasi chiqmadi'), findsNothing);
    },
  );

  group('the accepted order says what the kitchen gets', () {
    const PosStationOutput here = PosStationOutput(
      stationId: 1,
      name: 'Osh',
      printer: 'Osh sexi',
      tillUuid: 'a',
      tillName: 'Kassa 1',
    );
    const PosStationOutput there = PosStationOutput(
      stationId: 2,
      name: 'Mangal',
      printer: 'Mangal',
      tillUuid: 'b',
      tillName: 'Kassa 2',
    );
    const PosStationOutput screen = PosStationOutput(
      stationId: 3,
      name: 'Bar',
      screen: true,
    );
    const PosStationOutput none = PosStationOutput(stationId: 4, name: 'Choy');

    test('paper here, on another till, a screen, nothing', () {
      String text(List<PosStationOutput> o) =>
          acceptedOutputText(o, thisDevice: 'a');
      expect(text(<PosStationOutput>[]), '');
      expect(text(<PosStationOutput>[here]), 'Marka shu kassadan chiqadi.');
      expect(
        text(<PosStationOutput>[there]),
        contains('«Kassa 2» kassasidan chiqadi'),
      );
      expect(text(<PosStationOutput>[screen]), "Oshxona ekranida ko'rinadi.");
      expect(text(<PosStationOutput>[none]), contains("o'zingiz ayting"));
      expect(text(<PosStationOutput>[none]), isNot(contains('chiqadi')));
      expect(
        text(<PosStationOutput>[here, none]),
        allOf(contains('shu kassadan'), contains('«Choy»')),
      );
      expect(silentStations(<PosStationOutput>[none]), isEmpty);
      expect(silentStations(<PosStationOutput>[here, none]).single, none);
    });

    testWidgets('in the queue', (WidgetTester tester) async {
      final P22 p = P22();
      p.state.bootstrapExtras['kitchen_output'] = <String, Object?>{
        'stations': <Object?>[
          <String, Object?>{
            'station_id': 1,
            'name': 'Osh',
            'screen': false,
            'printer': null,
            'till': null,
          },
        ],
      };
      p.backend.seedOnlineOrder(emit: false);
      await pumpHome(tester, p.h);
      await openSection(tester, 'Navbat');
      await tapButton(tester, 'Qabul qilish');
      expect(find.textContaining("oshxonaga o'zingiz ayting"), findsOneWidget);
      expect(find.textContaining('Marka oshxonaga chiqadi'), findsNothing);
    });
  });
}
