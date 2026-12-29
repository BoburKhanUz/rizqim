import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

/// L sharh 2 #1: `kitchen.ticket_requested`, `GET /pos/kitchen-tickets` va `kitchen_output` ni o'qish; yangiroq yoki
/// eskiroq server kassani to'xtatmaydi.
void main() {
  test(
    'the event names the tills it is for; without names every till looks',
    () {
      PosEvent event(List<Object?>? targets) =>
          PosEvent.fromWire('kitchen.ticket_requested', <String, Object?>{
            'order': <String, Object?>{
              'uuid': 'o1',
              'status': 'preparing',
              'store_id': 1,
              'branch_id': 1,
              'courier_id': null,
              'updated_at': null,
            },
            'kind': 'sent',
            'targets': ?targets,
          });
      final PosEvent e = event(<Object?>['a']);
      expect(e, isA<PosKitchenTicketRequested>());
      expect(e.orderUuid, 'o1');
      expect((e as PosKitchenTicketRequested).isFor('a'), isTrue);
      expect(e.isFor('b'), isFalse);
      expect((event(null) as PosKitchenTicketRequested).isFor('b'), isTrue);
    },
  );

  test(
    'a kind a newer server adds is left out, not printed as something else',
    () {
      final KitchenTicketInbox inbox = KitchenTicketInbox.fromJson(
        const PosJson(<String, Object?>{
          'requests': <Object?>[
            <String, Object?>{'request_id': 'x', 'kind': 'something_new'},
          ],
        }),
      );
      expect(inbox.requests, isEmpty);
      expect(inbox.missed, isEmpty);
      expect(inbox.full, isFalse);
    },
  );

  test('where a station gets its orders: paper needs a printer and a till', () {
    PosStationOutput of(Map<String, Object?> j) =>
        PosStationOutput.fromJson(PosJson(j));
    const Map<String, Object?> till = <String, Object?>{
      'uuid': 'a',
      'name': 'Kassa 1',
    };
    final PosStationOutput paper = of(<String, Object?>{
      'station_id': 1,
      'name': 'Osh',
      'screen': false,
      'printer': 'Osh sexi',
      'till': till,
    });
    expect(
      (paper.paper, paper.silent, paper.tillName),
      (true, false, 'Kassa 1'),
    );
    final PosStationOutput noTill = of(<String, Object?>{
      'station_id': 1,
      'name': 'Osh',
      'screen': false,
      'printer': 'Osh sexi',
      'till': null,
    });
    expect((noTill.paper, noTill.silent), (false, true));
    final PosStationOutput screen = of(<String, Object?>{
      'station_id': null,
      'name': null,
      'screen': true,
      'printer': null,
      'till': null,
    });
    expect((screen.silent, screen.label), (false, 'Oshxona'));
  });
}
