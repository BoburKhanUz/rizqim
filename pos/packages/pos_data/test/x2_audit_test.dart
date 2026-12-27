import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'offline_test.dart' show OfflineHarness;

/// A disk that "loses power" at the first write of [dieAt]: that write and every one after it never land.
class DyingDisk extends MemorySyncStorage {
  String? dieAt;
  bool dead = false;

  void _check(String? key) {
    if (key != null && key == dieAt) dead = true;
    if (dead) throw const SyncStorageCrash();
  }

  @override
  Future<void> appendLine(String line) async {
    _check(null);
    await super.appendLine(line);
  }

  @override
  Future<void> replaceLines(List<String> next) async {
    _check(null);
    await super.replaceLines(next);
  }

  @override
  Future<void> writeDoc(String key, String content) async {
    _check(key);
    await super.writeDoc(key, content);
  }

  @override
  Future<void> deleteDoc(String key) async {
    _check(key);
    await super.deleteDoc(key);
  }

  /// What a restart finds.
  MemorySyncStorage survived() => MemorySyncStorage()
    ..lines.addAll(lines)
    ..docs.addAll(docs);
}

/// Wave X (audit au5) fixes on the till side.
void main() {
  late OfflineHarness h;
  late FakeSyncBackend sync;

  setUp(() async {
    h = await OfflineHarness.create();
    FakeCashierBackend(h.state);
    sync = FakeSyncBackend(h.state);
    h.state.openShift();
    await h.signIn();
  });

  tearDown(() => h.pos.dispose());

  PosLineInput line(int variantId, String qty, {PosFireMode? fire}) =>
      PosLineInput(
        variantUuid: FakePosState.variantUuid(variantId),
        quantity: PosQuantity.parse(qty),
        fireMode: fire,
      );

  group('F1: a "hold" round added offline', () {
    test('every line carries the round fire mode, so the server (line-level only) keeps it off the '
        'kitchen', () async {
      final String room = h.state.seedOrder(tableId: 1, guests: 2);
      await h.warmUp();
      await h.goOffline();
      final PosOrder held = await h.pos.orders.addRound(
        room,
        version: (await h.pos.orders.get(room)).version,
        items: <PosLineInput>[
          line(1, '1'),
          line(4, '1', fire: PosFireMode.now),
        ],
        fireMode: PosFireMode.hold,
        send: true,
      );
      final int before = held.items.length - 2;
      expect(held.items[before].fireMode, PosFireMode.hold);
      expect(held.items[before].kitchenStatus, PosKitchenStatus.pending);

      final SyncOperation op = h.offline.store.pending.single;
      final List<Object?> lines = op.payload['items']! as List<Object?>;
      expect((lines[0]! as Map)['fire_mode'], 'hold');
      // A line's own mode wins
      expect((lines[1]! as Map)['fire_mode'], 'now');

      h.adapter.offline = false;
      await h.offline.syncNow();
      expect(sync.results[op.opId]!['status'], 'applied');
      final List<Object?> items =
          h.state.orders[room]!['items']! as List<Object?>;
      final Map<Object?, Object?> first = items[items.length - 2]! as Map;
      final Map<Object?, Object?> second = items.last! as Map;
      expect(first['fire_mode'], 'hold');
      expect(first['kitchen_status'], 'pending');
      expect(second['kitchen_status'], 'sent');
    });
  });

  Future<PosBill> sellOffline({PosMoney? part}) async {
    final PosOrder o = await h.pos.orders.open(
      channel: PosChannel.takeaway,
      items: <PosLineInput>[line(1, '1')],
    );
    final PosBill bill = (await h.pos.billing.createBills(
      o.uuid,
      version: o.version,
    )).bills.single;
    await h.pos.billing.pay(
      bill.uuid,
      tenders: <PosTenderInput>[PosTenderInput.cash(part ?? bill.total)],
      shiftUuid: h.state.shift!['uuid']! as String,
    );
    return bill;
  }

  group('F2: the app stops between the sync answers and the receipt list', () {
    test('the next start puts the sale on the print list once and reloads the server state at the first '
        'contact', () async {
      final DyingDisk disk = DyingDisk();
      await h.pos.dispose();
      h = await OfflineHarness.create(disk: disk);
      FakeCashierBackend(h.state);
      sync = FakeSyncBackend(h.state);
      h.state.openShift();
      await h.signIn();
      await h.warmUp();
      await h.goOffline();
      await sellOffline();
      h.adapter.offline = false;
      // The answers are in the journal; the power goes as the receipt list is being written
      disk.dieAt = '_sale_receipts';
      await h.offline.syncNow();
      await pumpEventQueue();
      expect(disk.dead, isTrue);
      expect(
        sync.results.values.map((Map<String, Object?> r) => r['status']),
        everyElement('applied'),
      );
      await h.pos.dispose();

      final MemorySyncStorage after = disk.survived();
      expect(after.docs.keys, isNot(contains('_sale_receipts')));
      h = await OfflineHarness.create(
        disk: after,
        adapter: h.adapter,
        clock: h.clock,
        keys: h.keys,
        seed: 12,
        restore: true,
      );
      await pumpEventQueue();
      expect(h.offline.store.hasPending, isFalse);
      expect(h.offline.salesToPrint, hasLength(1));
      // The reload of the server state is owed too: done at the first answer from the server
      expect(h.offline.store.reloadDue, isTrue);
      final List<List<SyncOperation>> emitted = <List<SyncOperation>>[];
      h.offline.synced.listen(emitted.add);
      await h.client.auth.signInStaff(userId: 3, pin: h.state.pins[3]!);
      await h.pos.floor.load();
      for (var i = 0; i < 20 && h.offline.store.reloadDue; i++) {
        await pumpEventQueue();
      }
      expect(h.offline.store.reloadDue, isFalse);
      // The shell is nudged to print (nothing is announced a second time)
      expect(emitted, <List<SyncOperation>>[<SyncOperation>[]]);

      // Printed: a later start does not queue it again
      final PosOfflineSale sale = h.offline.salesToPrint.single;
      await h.offline.salePrinted(sale.opId);
      await h.pos.dispose();
      h = await OfflineHarness.create(
        disk: after,
        adapter: h.adapter,
        clock: h.clock,
        keys: h.keys,
        seed: 13,
        restore: true,
      );
      await pumpEventQueue();
      expect(h.offline.salesToPrint, isEmpty);
    });
  });

  group('F4: a payment the server settles as a conflict', () {
    test('an offline payment of more than the bill still owes is cut to it (conflict overpaid, on its bill): the '
        'sale receipt is on the print list', () async {
      final String room = h.state.seedOrder(tableId: 1, guests: 2);
      await h.warmUp();
      final PosOrder order = await h.pos.orders.get(room);
      final PosBill bill = (await h.pos.billing.createBills(
        room,
        version: order.version,
      )).bills.single;
      await h.goOffline();
      // Another till takes a part of it meanwhile
      const PosMoney part = PosMoney.som(1000);
      expect(
        h.state.handleAsStaff(
          3,
          'POST',
          '/api/v1/pos/bills/${bill.uuid}/payments',
          <String, Object?>{
            'tenders': <Object?>[
              <String, Object?>{'tender': 'cash', 'amount': part.toApiString()},
            ],
            'shift_uuid': h.state.shift!['uuid'],
          },
        ).status,
        inInclusiveRange(200, 299),
      );
      await h.pos.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
        shiftUuid: h.state.shift!['uuid']! as String,
      );
      h.adapter.offline = false;
      await h.offline.syncNow();
      await pumpEventQueue();

      final Map<String, Object?> pay = sync.results.values.firstWhere(
        (Map<String, Object?> r) => r['type'] == SyncOpType.billPay,
      );
      expect(pay['status'], 'conflict');
      expect(pay['reason'], 'overpaid');
      final Map<String, Object?> refs = pay['refs']! as Map<String, Object?>;
      expect(refs['bill_uuid'], bill.uuid);
      expect(
        ((refs['flags']! as List<Object?>).single! as Map)['amount'],
        part.toApiString(),
      );
      expect(h.state.orders[room]!['closed_at'], isNotNull);
      final Map<String, Object?> close = sync.results.values.firstWhere(
        (Map<String, Object?> r) => r['type'] == SyncOpType.orderClose,
      );
      expect((close['refs']! as Map)['closed'], isTrue);
      expect(h.offline.salesToPrint.single.billUuid, bill.uuid);
    });

    test(
      'a payment that did not land on a bill (no bill_uuid) is not on the list',
      () async {
        final String room = h.state.seedOrder(tableId: 1, guests: 2);
        await h.warmUp();
        final PosOrder order = await h.pos.orders.get(room);
        final PosBill bill = (await h.pos.billing.createBills(
          room,
          version: order.version,
        )).bills.single;
        await h.goOffline();
        // Paid in full on another till meanwhile
        h.state.handleAsStaff(
          3,
          'POST',
          '/api/v1/pos/bills/${bill.uuid}/payments',
          <String, Object?>{
            'tenders': <Object?>[
              <String, Object?>{
                'tender': 'cash',
                'amount': bill.total.toApiString(),
              },
            ],
            'shift_uuid': h.state.shift!['uuid'],
          },
        );
        await h.pos.billing.pay(
          bill.uuid,
          tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
          shiftUuid: h.state.shift!['uuid']! as String,
        );
        h.adapter.offline = false;
        await h.offline.syncNow();
        await pumpEventQueue();
        final Map<String, Object?> pay = sync.results.values.firstWhere(
          (Map<String, Object?> r) => r['type'] == SyncOpType.billPay,
        );
        expect(pay['status'], 'conflict');
        expect(pay['reason'], 'payment_unallocated');
        expect((pay['refs']! as Map).containsKey('bill_uuid'), isFalse);
        expect(h.offline.salesToPrint, isEmpty);
      },
    );
  });

  group('F5: the print list is kept by bill', () {
    test('two partial offline payments of one bill ask for one sale receipt; printed, it is not asked for '
        'again', () async {
      final String room = h.state.seedOrder(tableId: 1, guests: 2);
      await h.warmUp();
      final PosOrder order = await h.pos.orders.get(room);
      final PosBill bill = (await h.pos.billing.createBills(
        room,
        version: order.version,
      )).bills.single;
      await h.goOffline();
      const PosMoney part = PosMoney.som(1000);
      await h.pos.billing.pay(
        bill.uuid,
        tenders: const <PosTenderInput>[PosTenderInput.cash(part)],
        shiftUuid: h.state.shift!['uuid']! as String,
      );
      await h.pos.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total - part)],
        shiftUuid: h.state.shift!['uuid']! as String,
      );
      expect(
        h.offline.store.pending.where(
          (SyncOperation o) => o.type == SyncOpType.billPay,
        ),
        hasLength(2),
      );
      h.adapter.offline = false;
      await h.offline.syncNow();
      await pumpEventQueue();
      expect(h.state.orders[room]!['closed_at'], isNotNull);
      expect(h.offline.salesToPrint, hasLength(1));
      await h.offline.salePrinted(h.offline.salesToPrint.single.opId);
      expect(h.offline.salesToPrint, isEmpty);
    });

    test('a sale whose receipt never comes leaves the list: failed after a day, any after 7 days', () async {
      await h.warmUp();
      await h.goOffline();
      await sellOffline();
      await sellOffline();
      h.adapter.offline = false;
      await h.offline.syncNow();
      await pumpEventQueue();
      expect(h.offline.salesToPrint, hasLength(2));
      final PosOfflineSale failed = h.offline.salesToPrint.first;
      // Fresh: the owner may still retry the receipt by hand, it stays
      expect(await h.offline.saleFailed(failed.opId), isFalse);
      expect(h.offline.salesToPrint, hasLength(2));
      h.clock.now = h.clock.now.add(const Duration(hours: 25));
      expect(await h.offline.saleFailed(failed.opId), isTrue);
      expect(h.offline.salesToPrint, hasLength(1));
      h.clock.now = h.clock.now.add(const Duration(days: 7));
      expect(h.offline.salesToPrint, isEmpty);
    });
  });

  group('the fake sync server follows PosSyncApplier', () {
    test('an order whose number is "ready" takes a bill, not a round (order_closed)', () async {
      final String room = h.state.seedOrder(tableId: 1, guests: 2);
      await h.warmUp();
      final PosOrder order = await h.pos.orders.get(room);
      await h.goOffline();
      h.state.orders[room]!['status'] = 'ready';
      await h.pos.orders.addRound(
        room,
        version: order.version,
        items: <PosLineInput>[line(1, '1')],
      );
      final PosOrder after = await h.pos.orders.get(room);
      await h.pos.billing.createBills(room, version: after.version);
      h.adapter.offline = false;
      await h.offline.syncNow();
      await pumpEventQueue();
      Map<String, Object?> result(String type) => sync.results.values
          .firstWhere((Map<String, Object?> r) => r['type'] == type);
      expect(result(SyncOpType.orderRound)['status'], 'rejected');
      expect(result(SyncOpType.orderRound)['reason'], 'order_closed');
      expect(result(SyncOpType.billCreate)['status'], isNot('rejected'));
    });
  });
}
