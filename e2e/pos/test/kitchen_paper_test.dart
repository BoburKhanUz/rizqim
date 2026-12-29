/// L review 2 #1: a kitchen that works on paper. The grill has a LAN printer (the emulator), the tea corner has none, and
/// the only machine that prints is the till. What a waiter's phone sends and what a customer orders in the Telegram bot
/// comes out of the till exactly once, although no till sent it: the server keeps the ticket, the till hears
/// `kitchen.ticket_requested`, takes it, prints it and says so. Also a dish the manager takes off at a phone, another
/// table, and what a till that was away finds. The till's own ticket is printed by the till and never asked for.
///
/// The cashier app's glue (KitchenTicketService) is a Flutter class: [Paper] below is the same few steps on pos_data, the
/// ticket's layout is pos_core's.
@Timeout(Duration(minutes: 3))
library;

import 'dart:async';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/kitchen.dart';
import 'support/lan.dart';
import 'support/menu.dart';
import 'support/stack.dart';

/// The till's side: every ticket of the list is taken, printed and confirmed.
class Paper {
  Paper(this.till, this.printer);

  final Terminal till;
  final ReceiptPrinterSim printer;
  final List<({KitchenTicketRequest request, String text})> tickets =
      <({KitchenTicketRequest request, String text})>[];
  StreamSubscription<PosEvent>? _sub;
  Future<void> _turn = Future<void>.value();

  void listen(EventLog log) => _sub = log.stream.listen((PosEvent e) {
    if (e is PosKitchenTicketRequested &&
        e.isFor(till.client.auth.terminal!.device.uuid)) {
      unawaited(catchUp());
    }
  });

  Future<void> away() async {
    await _sub?.cancel();
    _sub = null;
  }

  Future<void> catchUp() => _turn = _turn.then((_) => _read());

  Future<void> _read() async {
    final KitchenTicketInbox inbox = (await till.pos.kitchenTickets.pending())!;
    for (final KitchenTicketRequest r in inbox.requests) {
      final KitchenTicketRequest? t = await till.pos.kitchenTickets.claim(
        r.requestId,
      );
      if (t == null) continue;
      final PosPrinterInfo info = till.bootstrap.printers.firstWhere(
        (PosPrinterInfo p) => p.isKitchen && p.stationId == t.stationId,
      );
      final String text = await printer.send(
        'Marka ${t.requestId}',
        layoutStationTicket(
          StationTicket(
            stationName: till.bootstrap.station(t.stationId)!.name,
            sentAt: DateTime.now(),
            tableLabel: t.order.table?.name,
            orderLabel: t.orderLabel,
            orderNote: t.orderNote,
            isVoid: t.kind == KitchenTicketKind.voided,
            movedFrom: t.kind == KitchenTicketKind.moved ? t.note : null,
            items: <StationTicketItem>[
              for (final PosOrderItem i in t.items)
                StationTicketItem(
                  name: i.displayName,
                  quantity: ItemQuantity(i.quantity, unit: i.unit),
                ),
            ],
          ),
          PaperWidth.mm80,
        ),
        info.address!,
        info.port!,
      );
      tickets.add((request: t, text: text));
      await till.pos.kitchenTickets.printed(t.requestId);
    }
  }

  List<String> of(String order) => <String>[
    for (final ({KitchenTicketRequest request, String text}) t in tickets)
      if (t.request.order.uuid == order) t.text,
  ];
}

void main() {
  late StackConfig config;
  late Terminal till;
  late Terminal waiter;
  late Menu menu;
  late PosFloor floor;
  late Staff manager;
  late Dio owner;
  late Dio customer;
  late ReceiptPrinterSim printer;
  late Paper paper;
  late int printerId;
  Object? printingTillBefore;

  Map<String, Object?> asData(Response<Object?> r) =>
      ((r.data! as Map<Object?, Object?>)['data']! as Map<Object?, Object?>)
          .cast<String, Object?>();

  String settingsPath() =>
      '/v1/owner/branches/${config.seed.branchId}/pos-settings';

  Future<void> printingTill(Object? uuid) => owner.put<Object?>(
    settingsPath(),
    data: <String, Object?>{
      'pos_settings': <String, Object?>{'printing_device_id': uuid},
    },
  );

  Dio signedIn(String token) => Dio(
    BaseOptions(
      baseUrl: config.apiUrl,
      headers: <String, Object?>{
        'Authorization': 'Bearer $token',
        'Accept': 'application/json',
      },
    ),
  );

  setUpAll(() async {
    config = StackConfig.fromEnvironment();
    manager = config.seed.staff('manager');
    owner = signedIn(config.seed.ownerToken);
    customer = signedIn(config.seed.customerToken);
    till = await Terminal.open(config, 'cashier');
    waiter = await Terminal.open(config, 'waiter1');
    // What the apps say of themselves on every request
    till.client.dio.options.headers['X-Rizqim-App'] = 'cashier';
    waiter.client.dio.options.headers['X-Rizqim-App'] = 'waiter';
    await till.signIn('cashier');
    await waiter.signIn('waiter1');
    menu = Menu(
      await waiter.pos.catalog.load(
        PosChannel.hall,
        menuVersion: waiter.bootstrap.menuVersion,
      ),
    );
    floor = await waiter.pos.floor.load();

    // The owner: the grill's printer on the LAN, and the till that prints
    printer = await ReceiptPrinterSim.start();
    final int grill = till.bootstrap.stations
        .firstWhere((PosStation s) => s.name == 'Mangal')
        .id;
    final Map<String, Object?> made = asData(
      await owner.post<Object?>(
        '/v1/owner/printers',
        data: <String, Object?>{
          'branch_id': config.seed.branchId,
          'name': 'Mangal printeri (sinov)',
          'purpose': 'kitchen',
          'connection': 'lan',
          'address': '127.0.0.1',
          'port': printer.port,
          'paper_width': 80,
          'station_id': grill,
        },
      ),
    );
    printerId = (made['id']! as num).toInt();
    printingTillBefore =
        (asData(await owner.get<Object?>(settingsPath()))['pos_settings']!
            as Map<Object?, Object?>)['printing_device_id'];
    await printingTill(till.client.auth.terminal!.device.uuid);
    await till.pos.session.loadBootstrap();

    paper = Paper(till, printer)..listen(await till.listen());
  });

  tearDownAll(() async {
    await paper.away();
    await printingTill(printingTillBefore);
    await owner.delete<Object?>('/v1/owner/printers/$printerId');
    await till.close();
    await waiter.close();
    await printer.stop();
    owner.close();
    customer.close();
  });

  int tableId(String name) =>
      floor.tables.firstWhere((FloorTable t) => t.name == name).id;

  Future<T> approved<T>(Terminal who, Future<T> Function(String? token) act) =>
      runWithApproval<T>(
        act,
        approve: (String permission, PosException cause) =>
            who.pos.approvals.request(
              permission: permission,
              userId: manager.id,
              pin: manager.pin!,
            ),
      );

  Future<List<String>> printed(String order, int count) =>
      eventually<List<String>>(() async {
        final List<String> all = paper.of(order);
        return all.length >= count ? all : null;
      }, what: '$count tickets of the order on paper');

  /// Nothing more comes, however often the till asks.
  Future<void> settled(String order, int count) async {
    await paper.catchUp();
    await Future<void>.delayed(const Duration(seconds: 1));
    await paper.catchUp();
    expect(paper.of(order), hasLength(count));
  }

  test('the bootstrap says where each station hears of an order', () {
    final PosStationOutput grill = till.bootstrap.kitchenOutput.firstWhere(
      (PosStationOutput o) => o.name == 'Mangal',
    );
    expect(grill.paper, isTrue);
    expect(grill.tillUuid, till.client.auth.terminal!.device.uuid);
    expect(
      till.bootstrap.kitchenOutput
          .where((PosStationOutput o) => o.name != 'Mangal')
          .every((PosStationOutput o) => !o.paper),
      isTrue,
    );
  });

  test("a waiter's order is on the grill's paper once; so are the dish taken off and the new table", () async {
    PosOrder order = await waiter.pos.orders.open(
      channel: PosChannel.hall,
      tableId: tableId('Kabinka 8'),
      guestsCount: 2,
      items: menu.inputs(<Dish>[Dish.of('Shashlik', 4), Dish.of('Choy', 1)]),
      send: true,
    );
    final List<String> first = await printed(order.uuid, 1);
    expect(first.single, contains('Kabinka 8'));
    expect(first.single, contains('Shashlik'));
    // The tea corner has no printer: its line is on nobody's paper
    expect(first.single, isNot(contains('Choy')));
    await settled(order.uuid, 1);

    // Another table: the grill is told, nothing is cooked again
    order = await waiter.pos.orders.get(order.uuid);
    order = await approved(
      waiter,
      (String? token) => waiter.pos.orders.move(
        order.uuid,
        version: order.version,
        tableId: tableId('Kabinka 9'),
        approvalToken: token,
      ),
    );
    final String moved = (await printed(order.uuid, 2)).last;
    expect(moved, contains("STOL O'ZGARDI"));
    expect(moved, contains('Oldin: Kabinka 8'));
    expect(moved, contains('Endi: Kabinka 9'));

    // The whole order is cancelled at the phone
    order = await waiter.pos.orders.get(order.uuid);
    await approved(
      waiter,
      (String? token) => waiter.pos.orders.cancel(
        order.uuid,
        version: order.version,
        reason: 'Sinov tugadi',
        approvalToken: token,
      ),
    );
    expect((await printed(order.uuid, 3)).last, contains("O'CHIRILDI"));
    await settled(order.uuid, 3);
  });

  test('an online order accepted at the till is on paper once, also when the till was away for a moment', () async {
    final OnlineOrderRepository online = OnlineOrderRepository(till.pos.http);
    Future<String> place(String notes) async =>
        asData(
              await customer.post<Object?>(
                '/v1/orders',
                options: Options(
                  headers: <String, Object?>{
                    'Idempotency-Key': till.pos.http.newKey(),
                  },
                ),
                data: <String, Object?>{
                  'store_id': config.seed.storeId,
                  'branch_id': config.seed.branchId,
                  'type': 'pickup',
                  'payment_method': 'cash',
                  'notes': notes,
                  'items': <Map<String, Object?>>[
                    <String, Object?>{
                      'variant_id': menu.variant('Shashlik').uuid,
                      'quantity': '3',
                    },
                  ],
                },
              ),
            )['order_uuid']!
            as String;

    final String uuid = await place('Piyozsiz');
    await online.accept(uuid);
    final String text = (await printed(uuid, 1)).single;
    expect(text, contains('Onlayn, olib ketish'));
    expect(text, contains('Shashlik'));
    expect(text, contains('Izoh: Piyozsiz'));
    // Accepted twice (a double tap): still one paper
    await online.accept(uuid);
    await settled(uuid, 1);

    // The till hears nothing for a moment (restarted, offline): it finds the ticket when it is back
    await paper.away();
    final String missed = await place('Achchiq');
    await online.accept(missed);
    await Future<void>.delayed(const Duration(seconds: 1));
    expect(paper.of(missed), isEmpty);
    paper.listen(till.log!);
    await paper.catchUp();
    expect(await printed(missed, 1), hasLength(1));
    await settled(missed, 1);

    for (final String o in <String>[uuid, missed]) {
      for (final String status in <String>['preparing', 'ready', 'delivered']) {
        await till.client.dio.post<Object?>(
          '/v1/staff/orders/$o/status',
          data: <String, Object?>{'status': status},
        );
      }
    }
  });

  test('what the till sends itself is never asked for', () async {
    final PosOrder order = await till.pos.orders.open(
      channel: PosChannel.hall,
      tableId: tableId('Kabinka 10'),
      guestsCount: 1,
      items: menu.inputs(<Dish>[Dish.of('Shashlik', 1)]),
      send: true,
    );
    await settled(order.uuid, 0);
    final PosOrder now = await till.pos.orders.get(order.uuid);
    await approved(
      till,
      (String? token) => till.pos.orders.cancel(
        order.uuid,
        version: now.version,
        reason: 'Sinov tugadi',
        approvalToken: token,
      ),
    );
    await settled(order.uuid, 0);
  });
}
