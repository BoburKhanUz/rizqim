import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'offline_test.dart' show OfflineHarness, TestClock;

/// Audit F9: a till with a wrong or jumping device clock. The server's clock (the fake's) is right; the device's is
/// hours ahead, hours behind, or set in the middle of the shift. The till learns the server's time from the answers
/// (`Date`), keeps it, and dates what it does offline by it; the cashier is warned and nothing is refused.
void main() {
  final DateTime real = DateTime.utc(2026, 10, 22, 13);
  late TestClock server;
  late TestClock device;
  late OfflineHarness h;
  late FakeSyncBackend sync;

  Future<void> start(Duration deviceAhead) async {
    server = TestClock(real);
    device = TestClock(real.add(deviceAhead));
    h = await OfflineHarness.create(
      clock: device,
      adapter: FakePosAdapter(clock: () => server.now),
    );
    FakeCashierBackend(h.state);
    sync = FakeSyncBackend(h.state);
    h.state.openShift();
    await h.signIn();
    await h.warmUp();
  }

  void pass(Duration d) {
    server.now = server.now.add(d);
    device.now = device.now.add(d);
  }

  tearDown(() => h.pos.dispose());

  PosLineInput line(int variantId, String qty) => PosLineInput(
    variantUuid: FakePosState.variantUuid(variantId),
    quantity: PosQuantity.parse(qty),
  );

  Future<void> settle() => Future<void>.delayed(Duration.zero);

  for (final (String name, Duration ahead) in <(String, Duration)>[
    ('5 hours ahead', const Duration(hours: 5)),
    ('7 hours behind', const Duration(hours: -7)),
  ]) {
    test(
      'a device clock $name: offline operations carry the server time, the cashier is warned, '
      'the sale and the payment go through',
      () async {
        await start(ahead);
        expect(h.offline.store.clock.offset, -ahead);
        expect(h.offline.status.clockWarning, isTrue);
        expect(h.offline.status.clockIssue, TillClockIssue.skew);

        await h.goOffline();
        pass(const Duration(minutes: 30));
        final PosOrder order = await h.pos.orders.open(
          channel: PosChannel.takeaway,
          items: <PosLineInput>[line(1, '1')],
        );
        final PosBilling billing = await h.pos.billing.createBills(
          order.uuid,
          version: order.version,
        );
        final PosBill bill = billing.bills.single;
        await h.pos.billing.pay(
          bill.uuid,
          shiftUuid: h.state.shift!['uuid']! as String,
          tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
        );

        final List<SyncOperation> queued = h.offline.store.pending;
        expect(queued, isNotEmpty);
        for (final SyncOperation o in queued) {
          expect(
            o.occurredAt,
            real.add(const Duration(minutes: 30)),
            reason: o.type,
          );
        }
        // The age of the outage is counted on the same clock
        expect(h.offline.status.offlineSince, real);
        expect(h.offline.status.canOpenOrders, isTrue);

        h.adapter.offline = false;
        await h.offline.syncNow();
        await settle();
        expect(h.offline.store.pending, isEmpty);
        // Dated by the server's time and sent with a sent_at on it: nothing for the server to correct
        expect(sync.lastClockSkewSeconds, 0);
        // The server still learns how wrong the tablet's clock is (the panel shows it)
        expect(sync.lastDeviceClockSkewSeconds, -ahead.inSeconds);
      },
    );

    test(
      'a device clock $name: the 24 hour limit counts real hours (contact and menu copy)',
      () async {
        await start(ahead);
        await h.goOffline();
        pass(const Duration(hours: 23, minutes: 50));
        expect(h.offline.status.canOpenOrders, isTrue);
        pass(const Duration(minutes: 20));
        expect(h.offline.status.canOpenOrders, isFalse);
      },
    );

    test(
      'a device clock $name: "Davom etish" after a restart during the outage is still offered '
      '(the bill and the payment of an open order)',
      () async {
        server = TestClock(real);
        device = TestClock(real.add(ahead));
        h = await OfflineHarness.create(
          clock: device,
          adapter: FakePosAdapter(clock: () => server.now),
        );
        FakeCashierBackend(h.state);
        sync = FakeSyncBackend(h.state);
        h.state.offlineStaffResume = true;
        h.state.openShift();
        await h.signIn();
        await h.warmUp();
        await h.goOffline();
        pass(const Duration(hours: 1));

        h.adapter.offline = true;
        await h.client.auth.resumeWritten;
        await h.pos.dispose();
        h = await OfflineHarness.create(
          disk: h.disk,
          adapter: h.adapter,
          clock: device,
          keys: h.keys,
          seed: 12,
          restore: true,
        );
        await settle();
        try {
          await h.client.auth.loadStaff();
          fail('the staff list came without a network');
        } on ApiException catch (e) {
          h.pos.connectivity.reportFailure(e);
        }
        expect(h.pos.session.resumeOffer, isNotNull);
        expect(h.pos.session.resumeStaff(), isTrue);
      },
    );
  }

  test('the device clock is set 3 hours back in the middle of an outage: the operations stay in order, '
      'the 24 hour limit still counts real time', () async {
    await start(Duration.zero);
    expect(h.offline.status.clockWarning, isFalse);
    await h.goOffline();
    pass(const Duration(minutes: 10));
    final PosOrder order = await h.pos.orders.open(
      channel: PosChannel.takeaway,
      items: <PosLineInput>[line(1, '1')],
    );

    // (the monotonic clock of the test process keeps running: the wall clock alone goes back)
    device.now = device.now.subtract(const Duration(hours: 3));
    await h.pos.billing.createBills(order.uuid, version: order.version);

    final List<SyncOperation> queued = h.offline.store.pending;
    expect(queued.last.occurredAt.isBefore(queued.first.occurredAt), isFalse);
    expect(h.offline.status.clockIssue, TillClockIssue.setBack);
    expect(h.offline.status.clockWarning, isTrue);
    expect(h.offline.status.canOpenOrders, isTrue);

    // 24 more hours on the (wrong) device clock: 24 h 10 min without the server, whatever the device says
    device.now = device.now.add(const Duration(hours: 24));
    expect(h.offline.status.canOpenOrders, isFalse);
  });

  test('an answer kept from before (304) does not set the clock', () async {
    await start(Duration.zero);
    await h.pos.floor.load();
    await settle();
    final int before = h.client.etags.notModified;
    h.adapter.respond = (RequestOptions o) {
      final Object? tag = o.headers['If-None-Match'];
      return o.uri.path.endsWith('/pos/floor') && tag != null
          ? FakeResponse(304, null, headers: <String, String>{'ETag': '$tag'})
          : null;
    };
    pass(const Duration(seconds: 110));
    await h.pos.floor.load();
    await settle();
    expect(h.client.etags.notModified, greaterThan(before));
    expect(h.offline.store.clock.offset, Duration.zero);
  });

  test('an answer that took over 10 seconds does not set the clock', () async {
    await start(Duration.zero);
    expect(h.offline.store.clock.offset, Duration.zero);
    // The line crawls: the answer written at 13:00 arrives 40 seconds later (the device clock moved on)
    var up = Duration.zero;
    h.pos.http.uptime = () => up;
    h.adapter.respond = (RequestOptions _) {
      up += const Duration(seconds: 40);
      device.now = device.now.add(const Duration(seconds: 40));
      return null;
    };
    h.client.etags.clear(); // a full answer, not a 304
    await h.pos.floor.load();
    await settle();
    expect(h.offline.store.clock.offset, Duration.zero);
    expect(h.offline.status.clockWarning, isFalse);

    // A quick answer is believed (the server is 40 seconds behind the device now: under a minute, a real difference)
    h.adapter.respond = null;
    h.client.etags.clear(); // a full answer, not a 304
    await h.pos.floor.load();
    await settle();
    expect(h.offline.store.clock.offset, const Duration(seconds: -40));
  });

  test('the HTTP date parser', () {
    expect(
      parseHttpDate('Thu, 22 Oct 2026 13:00:05 GMT'),
      DateTime.utc(2026, 10, 22, 13, 0, 5),
    );
    expect(parseHttpDate(FakePosAdapter.httpDate(real)), real);
    expect(parseHttpDate('yesterday'), isNull);
    expect(parseHttpDate(null), isNull);
  });
}
