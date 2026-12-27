import 'dart:convert';

import 'package:pos_sync/pos_sync.dart';
import 'package:test/test.dart';

/// Audit F9 (device clock): a till whose clock is hours ahead, hours behind, or jumps during the shift.
///
/// The device's wall clock and the monotonic clock of the process, both driven by the test.
class Device {
  Device(this.wall);

  DateTime wall;
  Duration up = Duration.zero;

  DateTime now() => wall;
  Duration elapsed() => up;

  /// Real time passes: both clocks move.
  void pass(Duration d) {
    wall = wall.add(d);
    up += d;
  }

  /// Somebody (or the OS) sets the wall clock: only it moves.
  void set(Duration by) => wall = wall.add(by);
}

class _Server implements SyncTransport {
  final List<SyncBatchRequest> requests = <SyncBatchRequest>[];

  @override
  Future<SyncBatchResponse> send(SyncBatchRequest request) async {
    requests.add(request);
    return SyncBatchResponse(
      results: <SyncResult>[
        for (final SyncOperation o in request.operations)
          SyncResult(opId: o.opId, seq: o.seq, status: SyncOpStatus.applied),
      ],
    );
  }
}

class _CountingStorage extends MemorySyncStorage {
  int clockWrites = 0;

  @override
  Future<void> writeDoc(String key, String text) {
    if (key == '_clock') clockWrites++;
    return super.writeDoc(key, text);
  }
}

void main() {
  // The true time (the server's): Thursday 22.10.2026, 13:00 UTC
  final DateTime real = DateTime.utc(2026, 10, 22, 13);
  const Duration h = Duration(hours: 1);
  const Duration m = Duration(minutes: 1);

  Future<SyncStore> open(Device d, MemorySyncStorage disk) =>
      SyncStore.open(disk, clock: d.now, elapsed: d.elapsed);

  group('TillClock', () {
    test(
      'a clock hours ahead: the server time learned online is used and kept',
      () {
        final Device d = Device(real.add(h * 5));
        final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed);
        expect(clock.now(), real.add(h * 5), reason: 'nothing learned yet');
        expect(clock.warning, isFalse);

        clock.learn(real);
        expect(clock.now(), real);
        expect(clock.offset, -h * 5);
        expect(
          clock.warning,
          isTrue,
          reason: 'the device clock is 5 hours off',
        );
        expect(clock.issue, TillClockIssue.skew);

        d.pass(h * 3);
        expect(clock.now(), real.add(h * 3), reason: 'kept while offline');
      },
    );

    test('a clock hours behind is corrected the same way; a small difference is left alone', () {
      final Device d = Device(real.subtract(h * 7));
      final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed)
        ..learn(real);
      expect(clock.now(), real);

      final Device ok = Device(real.add(const Duration(seconds: 12)));
      final TillClock fine = TillClock(device: ok.now, elapsed: ok.elapsed)
        ..learn(real);
      expect(fine.offset, Duration.zero);
      expect(fine.warning, isFalse);
    });

    test('the clock is set back during the shift: time goes on, the cashier is warned', () {
      final Device d = Device(real);
      final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed)
        ..learn(real);
      d.pass(m * 30);
      expect(clock.now(), real.add(m * 30));

      // Three hours back, then ten more minutes pass
      d.set(-h * 3);
      d.pass(m * 10);
      expect(clock.now(), real.add(m * 40));
      expect(clock.issue, TillClockIssue.setBack);
      expect(clock.warning, isTrue);

      // The next contact with the server confirms the time; the device clock is still 3 hours off
      clock.learn(real.add(m * 40));
      expect(clock.now(), real.add(m * 40));
      expect(clock.issue, TillClockIssue.skew);
    });

    test('a forward jump cannot be told from a sleeping tablet: the next contact corrects it and says so', () {
      final Device d = Device(real);
      final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed)
        ..learn(real);
      d.set(h * 4);
      d.pass(m * 5);
      // Not known yet (a tablet that slept 4 hours looks the same)
      expect(clock.now(), real.add(h * 4).add(m * 5));
      expect(clock.warning, isFalse);

      clock.learn(real.add(m * 5));
      expect(clock.now(), real.add(m * 5));
      expect(clock.issue, TillClockIssue.changed);
      expect(clock.warning, isTrue);
    });

    test('stamps never go back: a time before the last known one is lifted to it', () {
      final Device d = Device(real);
      final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed);
      final DateTime first = clock.stamp();
      // A second back (an NTP step): no warning, but the stamp does not go back
      d.set(const Duration(seconds: -1));
      expect(clock.stamp(), first);
      expect(clock.warning, isFalse);
    });

    test('the state survives a restart', () {
      final Device d = Device(real.add(h * 5));
      final TillClock clock = TillClock(device: d.now, elapsed: d.elapsed)
        ..learn(real);
      final Map<String, Object?> saved = clock.toJson();

      d.pass(h);
      final Device again = Device(d.wall);
      final TillClock restored = TillClock(
        device: again.now,
        elapsed: again.elapsed,
      )..restore(saved);
      expect(restored.now(), real.add(h));
      expect(restored.warning, isTrue);
    });
  });

  group('the journal', () {
    test('operations queued after the clock was set back are not dated before the earlier ones', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      final SyncOperation a = await store.enqueue(
        'order.open',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      d.pass(m * 20);
      d.set(-h * 3);
      d.pass(m);
      final SyncOperation b = await store.enqueue('bill.pay', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);

      expect(a.occurredAt, real);
      expect(b.occurredAt, real.add(m * 21));
      expect(store.clock.issue, TillClockIssue.setBack);
    });

    test('the clock set back while the app was closed: the first operation after the restart is not in the past', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.pass(m * 30);
      await store.enqueue('order.round', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      await store.dispose();

      // The till is switched off; its clock comes back 5 hours behind (a dead battery)
      final Device next = Device(real.subtract(h * 5));
      store = await open(next, disk);
      final SyncOperation pay = await store.enqueue(
        'bill.pay',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );

      expect(pay.occurredAt.isBefore(real.add(m * 30)), isFalse);
      expect(store.clock.issue, TillClockIssue.setBack);
      expect(store.clock.warning, isTrue);
    });

    test('the learned server time is kept on disk and stamps the operations after a restart', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real.add(h * 6));
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      await store.dispose();

      d.pass(h);
      final Device next = Device(d.wall);
      store = await open(next, disk);
      final SyncOperation op = await store.enqueue(
        'order.open',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(op.occurredAt, real.add(h));
      expect(store.clock.warning, isTrue);
    });
  });

  group('the sender', () {
    test('sent_at is on the same clock as the operations it carries', () async {
      // Never online before: the operations carry the device clock (5 hours ahead)
      final Device d = Device(real.add(h * 5));
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.pass(m * 10);
      await store.enqueue('bill.pay', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);

      // The server is reached: its time is learned, then the queue goes
      await store.learnServerTime(real.add(m * 10));
      await store.enqueue('order.close', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();

      // Two batches: the operations dated by the device clock with a sent_at on that clock (the server corrects
      // them by the difference, PosSyncApplier::deviceTime), the one dated by the server's time with a true sent_at
      expect(
        <List<int>>[
          for (final SyncBatchRequest r in server.requests)
            <int>[for (final SyncOperation o in r.operations) o.seq],
        ],
        <List<int>>[
          <int>[1, 2],
          <int>[3],
        ],
      );
      expect(server.requests[0].sentAt, real.add(h * 5).add(m * 10));
      expect(server.requests[1].sentAt, real.add(m * 10));
      expect(server.requests[1].operations.single.occurredAt, real.add(m * 10));
    });
  });

  group('the frames', () {
    test('a set-back found in the middle of the queue changes nothing for the server: one batch, a true sent_at', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.pass(m * 10);
      d.set(-h * 2);
      final SyncOperation second = await store.enqueue(
        'order.round',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(second.occurredAt, real.add(m * 10));
      expect(store.clock.sameFrame(1, 2), isTrue);

      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();
      expect(
        server.requests.map((SyncBatchRequest r) => r.operations.length),
        <int>[2],
      );
      expect(server.requests.single.sentAt, real.add(m * 10));
    });

    test('answered operations free the history of the clock', () async {
      final Device d = Device(real.add(h * 5));
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      await store.learnServerTime(real);
      await store.enqueue('order.round', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.set(-h * 5);
      await store.learnServerTime(real);
      await store.enqueue('order.send', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      expect((store.clock.toJson()['epochs']! as List<Object?>).length, 1);

      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();
      // The first on the device clock as it was (5 hours ahead: the server takes the 5 hours off), the others on the
      // server's time; that the device clock was put right in between changes nothing
      expect(
        server.requests.map((SyncBatchRequest r) => r.operations.length),
        <int>[1, 2],
      );
      expect(server.requests.map((SyncBatchRequest r) => r.sentAt), <DateTime>[
        real.add(h * 5),
        real,
      ]);
      expect(store.clock.correctionAt(4), -h * 5);
      expect(
        store.clock.warning,
        isFalse,
        reason: 'the device clock is right again',
      );
    });

    test('a renumbered queue keeps its frames', () async {
      final Device d = Device(real.add(h * 5));
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      await store.learnServerTime(real);
      await store.enqueue('order.round', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      expect(await store.adoptServerSeq(40), isTrue);
      expect(store.pending.map((SyncOperation o) => o.seq), <int>[41, 42]);
      expect(store.clock.correctionAt(41), Duration.zero);
      expect(store.clock.correctionAt(42), -h * 5);
    });
  });

  group('review M3: the tablet clock is corrected while offline', () {
    Future<SyncOperation> op(SyncStore store, String order) => store.enqueue(
      'order.open',
      <String, Object?>{'order': order},
      staffId: 7,
    );

    test('a jump 25 hours forward and then its correction: the till is right again, '
        'the operations of the wrong stretch are sent apart', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      d.pass(m * 10);
      final SyncOperation before = await op(store, 'o1');

      // Somebody sets the clock a day ahead (not told from sleep), a sale is dated wrong
      d.set(h * 25);
      d.pass(m * 5);
      final SyncOperation wrong = await op(store, 'o2');
      expect(wrong.occurredAt, real.add(h * 25).add(m * 15));

      // ... and puts it back: the new reading can be the time (after the server's last answer plus the time since)
      d.set(-h * 25);
      d.pass(m * 5);
      expect(store.clock.now(), real.add(m * 20));
      final SyncOperation after = await op(store, 'o3');
      expect(before.occurredAt, real.add(m * 10));
      expect(after.occurredAt, real.add(m * 20));
      expect(store.clock.warning, isFalse);
      // The age of the outage is the real one again
      final OfflineStatus status = OfflineStatus.evaluate(
        now: store.clock.now(),
        limits: const OfflineLimits(),
        online: false,
        queueSize: 3,
        queuedOrders: 3,
        errorsCount: 0,
        lastContactAt: real,
        menuTakenAt: real,
      );
      expect(status.canOpenOrders, isTrue);

      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();
      expect(
        server.requests.map((SyncBatchRequest r) => r.operations.length),
        <int>[1, 1, 1],
      );
      // The wrong one alone on the clock it was dated by (the server takes the 25 hours off); the correct ones are
      // not dragged with it
      expect(server.requests.map((SyncBatchRequest r) => r.sentAt), <DateTime>[
        real.add(m * 20),
        real.add(h * 25).add(m * 20),
        real.add(m * 20),
      ]);
    });

    test('a jump forward corrected by the server: only the operations since the jump are on the wrong clock', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      await op(store, 'o1');
      d.set(h * 25);
      d.pass(m * 5);
      await op(store, 'o2');
      await store.learnServerTime(real.add(m * 5));
      await op(store, 'o3');
      expect(store.clock.sameFrame(1, 2), isFalse);
      expect(store.clock.sameFrame(1, 3), isTrue);
    });

    test('a clock known to be 3 hours behind is put right by hand: the till does not move', () async {
      final Device d = Device(real.subtract(h * 3));
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      d.pass(m * 10);
      final SyncOperation a = await op(store, 'o1');

      d.set(h * 3 + m);
      d.pass(m * 5);
      expect(store.clock.now(), real.add(m * 15));
      final SyncOperation b = await op(store, 'o2');
      expect(a.occurredAt, real.add(m * 10));
      expect(b.occurredAt, real.add(m * 15));
      expect(
        store.clock.warning,
        isFalse,
        reason: 'the device clock is right now',
      );
      expect(store.clock.sameFrame(1, 2), isTrue);
      // And it stays so after a restart
      d.pass(h);
      expect(store.clock.now(), real.add(h).add(m * 15));
    });

    test('a clock known to be 5 hours ahead is put right by hand: the till does not move', () async {
      final Device d = Device(real.add(h * 5));
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      d.pass(m * 10);
      d.set(-h * 5);
      d.pass(m * 5);
      expect(store.clock.now(), real.add(m * 15));
      expect(store.clock.warning, isFalse);
    });

    test('a clock set back to a time before the server\'s last answer is not believed', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      d.pass(h * 2);
      d.set(-h * 3);
      expect(store.clock.now(), real.add(h * 2));
      expect(store.clock.issue, TillClockIssue.setBack);
    });

    test('corrected while the app was closed: the wrong stretch on disk does not hold the clock up', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      d.set(h * 25);
      d.pass(m * 5);
      final SyncOperation wrong = await op(store, 'o1');
      expect(wrong.occurredAt, real.add(h * 25).add(m * 5));
      await store.dispose();

      final Device next = Device(real.add(m * 30));
      store = await open(next, disk);
      expect(store.clock.now(), real.add(m * 30));
      final SyncOperation right = await op(store, 'o2');
      expect(right.occurredAt, real.add(m * 30));
      expect(store.clock.sameFrame(1, 2), isFalse);
    });

    test('second review 1: a day ahead, a sale, the app closed, the clock put right, reopened half an hour later: '
        'the sale made before the jump keeps its time', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      d.pass(m * 10);
      final SyncOperation before = await op(store, 'o1');
      d.set(h * 25);
      d.pass(m * 5);
      final SyncOperation wrong = await op(store, 'o2');
      expect(wrong.occurredAt, real.add(h * 25).add(m * 15));
      await store.dispose();

      // 30 minutes later, the clock right again
      final Device next = Device(real.add(m * 45));
      store = await open(next, disk);
      expect(store.clock.now(), real.add(m * 45));
      expect(store.clock.warning, isFalse);
      final SyncOperation after = await op(store, 'o3');
      expect(after.occurredAt, real.add(m * 45));
      // (a payment is taken as ever)
      await store.enqueue('bill.pay', <String, Object?>{
        'order': 'o3',
      }, staffId: 7);

      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();
      expect(
        server.requests.map((SyncBatchRequest r) => r.operations.length),
        <int>[1, 1, 2],
      );
      // The frame is cut where the clock jumped, and the wrong stretch is ahead by the jump itself (25 hours), not
      // by the jump less the time the app was closed: the server puts the wrong sale at 13:15 and leaves the 13:10
      // one where it is
      expect(server.requests.map((SyncBatchRequest r) => r.sentAt), <DateTime>[
        real.add(m * 45),
        real.add(h * 25).add(m * 45),
        real.add(m * 45),
      ]);
      expect(before.occurredAt, real.add(m * 10));
    });

    test('the journal of an earlier version on a device 3 hours behind: its operations stay on the device clock, '
        'the new ones go by the server', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real.subtract(h * 3));
      SyncStore store = await open(d, disk);
      await op(store, 'o1');
      await op(store, 'o2');
      await store.dispose();
      // (no clock state on disk, as an earlier version left it)
      disk.docs.remove('_clock');

      d.pass(m * 10);
      final Device next = Device(d.wall);
      store = await open(next, disk);
      expect(store.clock.warning, isFalse);
      await store.learnServerTime(real.add(m * 10));
      final SyncOperation c = await op(store, 'o3');
      expect(c.occurredAt, real.add(m * 10));
      expect(store.clock.issue, TillClockIssue.skew);

      final _Server server = _Server();
      await SyncSender(store: store, transport: server).drain();
      expect(
        server.requests.map((SyncBatchRequest r) => r.operations.length),
        <int>[2, 1],
      );
      expect(server.requests.map((SyncBatchRequest r) => r.sentAt), <DateTime>[
        real.subtract(h * 3).add(m * 10),
        real.add(m * 10),
      ]);
    });
  });

  group('the limits', () {
    test('a clock set back does not hide the age of the outage', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      await store.markContact();
      d.pass(h * 23);
      d.set(-h * 20);
      d.pass(h * 2);

      final OfflineStatus s = OfflineStatus.evaluate(
        now: store.clock.now(),
        limits: const OfflineLimits(),
        online: false,
        queueSize: 0,
        queuedOrders: 0,
        errorsCount: 0,
        lastContactAt: store.lastContactAt,
        menuTakenAt: store.clock.now(),
        clockWarning: store.clock.warning,
      );
      expect(s.canOpenOrders, isFalse, reason: '25 hours without the server');
      expect(s.clockWarning, isTrue);
    });

    OfflineStatus status(SyncStore store) => OfflineStatus.evaluate(
      now: store.clock.now(),
      limits: const OfflineLimits(),
      online: false,
      queueSize: store.pendingCount,
      queuedOrders: 0,
      errorsCount: 0,
      lastContactAt: store.lastContactAt,
      menuTakenAt: store.clock.now(),
      clockWarning: store.clock.warning,
    );

    test('second review N1: 25 hours offline, the app closed, the clock set back 20 hours, reopened: '
        'the limit and the warning stay, time does not go back', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      await store.markContact();
      d.pass(h * 23);
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.pass(h * 2);
      final SyncOperation last = await store.enqueue(
        'bill.pay',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(status(store).canOpenOrders, isFalse);
      await store.dispose();

      final Device next = Device(real.add(h * 5));
      store = await open(next, disk);
      expect(store.clock.now().isBefore(last.occurredAt), isFalse);
      final OfflineStatus s = status(store);
      expect(s.canOpenOrders, isFalse, reason: '25 hours without the server');
      expect(s.clockWarning, isTrue);
      expect(store.clock.issue, TillClockIssue.setBack);
      // A payment is still taken, and dated after the one before it
      final SyncOperation pay = await store.enqueue(
        'bill.pay',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(pay.occurredAt.isBefore(last.occurredAt), isFalse);
      expect(store.clock.sameFrame(last.seq, pay.seq), isTrue);
    });

    test('second review N1: the same after a sleep (the monotonic clock stood still)', () async {
      final Device d = Device(real);
      final SyncStore store = await open(d, MemorySyncStorage());
      await store.learnServerTime(real);
      await store.markContact();
      d.pass(h);
      store.clock.now();
      // The tablet sleeps 23 hours: the wall clock moves, the monotonic one does not
      d.set(h * 23);
      d.pass(h);
      final SyncOperation last = await store.enqueue(
        'bill.pay',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(last.occurredAt, real.add(h * 25));
      d.set(-h * 20);
      d.pass(m);

      final OfflineStatus s = status(store);
      expect(s.canOpenOrders, isFalse, reason: '25 hours without the server');
      expect(s.clockWarning, isTrue);
      final SyncOperation pay = await store.enqueue(
        'bill.pay',
        <String, Object?>{'order': 'o1'},
        staffId: 7,
      );
      expect(pay.occurredAt, real.add(h * 25).add(m));
    });

    test('second review N1: the last time the till gave is kept with the clock state', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      // A sleep seen at 13:00 + 25 h (the clock state is written: a gap), no operation since
      d.set(h * 25);
      expect(store.clock.now(), real.add(h * 25));
      await store.dispose();
      await Future<void>.delayed(Duration.zero);

      // Set back 30 hours while closed (more than the sleep: not its correction)
      final Device next = Device(real.subtract(h * 5));
      store = await open(next, disk);
      expect(store.clock.now(), real.add(h * 25));
      expect(store.clock.issue, TillClockIssue.setBack);
    });
    test('third review R1: a wrong stretch corrected in the run and answered by the server '
        'does not come back at an offline restart', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      await store.markContact();
      d.pass(m * 10);
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.set(h * 24 * 30);
      d.pass(m * 5);
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o2',
      }, staffId: 7);
      d.set(-h * 24 * 30);
      d.pass(m * 5);
      expect(store.clock.now(), real.add(m * 20));
      await store.learnServerTime(real.add(m * 20));
      await SyncSender(store: store, transport: _Server()).drain();
      expect(store.pendingCount, 0);
      await store.dispose();

      for (var restart = 1; restart <= 2; restart++) {
        final Device next = Device(real.add(h * restart));
        store = await open(next, disk);
        expect(store.clock.now(), real.add(h * restart));
        expect(store.clock.warning, isFalse);
        expect(status(store).canOpenOrders, isTrue);
        await store.dispose();
      }
    });

    test('third review R1: the same before the server answered (the wrong operation still waits)', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      d.set(h * 24 * 30);
      d.pass(m * 5);
      await store.enqueue('order.open', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      d.set(-h * 24 * 30);
      d.pass(m * 5);
      expect(store.clock.now(), real.add(m * 10));
      await store.dispose();
      await Future<void>.delayed(Duration.zero);

      store = await open(Device(real.add(h)), disk);
      expect(store.clock.now(), real.add(h));
      expect(store.clock.warning, isFalse);
    });

    test('third review R1: a clock state of the version before (no last time in it) '
        'is still protected by the answered operations', () async {
      final MemorySyncStorage disk = MemorySyncStorage();
      final Device d = Device(real);
      SyncStore store = await open(d, disk);
      await store.learnServerTime(real);
      d.pass(h * 6);
      await store.enqueue('bill.pay', <String, Object?>{
        'order': 'o1',
      }, staffId: 7);
      await SyncSender(store: store, transport: _Server()).drain();
      await store.dispose();
      final Map<String, Object?> doc =
          (jsonDecode(disk.docs['_clock']!) as Map<String, Object?>)
            ..remove('seen_ms')
            ..remove('seen_seq');
      disk.docs['_clock'] = jsonEncode(doc);

      // Reopened with the device clock 5 hours back
      store = await open(Device(real.add(h)), disk);
      expect(store.clock.now(), real.add(h * 6));
      expect(store.clock.issue, TillClockIssue.setBack);
    });

    test(
      'third review N1 (b): awake a day with nothing written, the app closed, the clock set back: '
      'the last time is on disk (at most a quarter of an hour old)',
      () async {
        final MemorySyncStorage disk = MemorySyncStorage();
        final Device d = Device(real);
        SyncStore store = await open(d, disk);
        await store.learnServerTime(real);
        await store.markContact();
        // The app in front: the banner reads the clock now and then; no operation, no answer
        for (var i = 0; i < 25 * 6; i++) {
          d.pass(m * 10);
          store.clock.now();
        }
        await Future<void>.delayed(Duration.zero);
        await store.dispose();

        store = await open(Device(real.add(h * 5)), disk);
        expect(
          store.clock.now().isBefore(real.add(h * 25).subtract(m * 15)),
          isFalse,
        );
        final OfflineStatus s = status(store);
        expect(s.canOpenOrders, isFalse);
        expect(s.clockWarning, isTrue);
        // A payment is taken all the same
        final SyncOperation pay = await store.enqueue(
          'bill.pay',
          <String, Object?>{'order': 'o1'},
          staffId: 7,
        );
        expect(pay.occurredAt.isBefore(real.add(h * 24)), isFalse);
      },
    );

    test(
      'third review N1 (b): the last time is not written at every reading',
      () async {
        final _CountingStorage disk = _CountingStorage();
        final Device d = Device(real);
        final SyncStore store = await open(d, disk);
        await store.learnServerTime(real);
        await Future<void>.delayed(Duration.zero);
        final int before = disk.clockWrites;
        for (var i = 0; i < 120; i++) {
          d.pass(const Duration(seconds: 30));
          store.clock.now();
        }
        await Future<void>.delayed(Duration.zero);
        // One hour: four writes at most
        expect(disk.clockWrites - before, inInclusiveRange(3, 4));
      },
    );
  });

  group(
    'third review R2: an unreadable document never keeps the till shut',
    () {
      const List<String> broken = <String>[
        '{"offset_ms":0,"epochs":7}',
        '{"offset_ms":0,"epochs":null,"gaps":null}',
        '{"offset_ms":0,"epochs":"x","gaps":"y"}',
        '{"offset_ms":0,"epochs":{"a":1},"gaps":{"b":2}}',
        '{"offset_ms":0,"epochs":[7,"x",null,{"after_seq":"a"},{"after_seq":1e400,"correction_ms":1}]}',
        '{"offset_ms":0,"gaps":[7,{"after_seq":1,"by_ms":"z"},{"after_seq":1,"by_ms":9e300}]}',
        '{"offset_ms":0,"server_at_ms":99999999999999999999}',
        '{"offset_ms":0,"server_at_ms":1e400,"seen_ms":-1e400}',
        '{"offset_ms":0,"seen_ms":9e99,"seen_seq":"q"}',
        '{"offset_ms":1e300,"correction_ms":1e300,"confirmed_ms":-1e300,"first_ms":1e400}',
        '{"offset_ms":0,"event":7,"event_ms":1e400,"learned":"yes"}',
        '{"offset_ms":"5"}',
        '7',
        'null',
        '"text"',
        '[1,2]',
        '{broken',
        '',
      ];

      for (final String text in broken) {
        test('the clock state `$text`', () async {
          final MemorySyncStorage disk = MemorySyncStorage();
          final Device d = Device(real);
          SyncStore store = await open(d, disk);
          await store.enqueue('order.open', <String, Object?>{
            'order': 'o1',
          }, staffId: 7);
          await store.dispose();
          disk.docs['_clock'] = text;

          d.pass(m);
          store = await open(Device(d.wall), disk);
          expect(store.pendingCount, 1);
          expect(store.clock.now(), real.add(m));
          // Sales and payments go on, the server's time is learned again
          final SyncOperation pay = await store.enqueue(
            'bill.pay',
            <String, Object?>{'order': 'o1'},
            staffId: 7,
          );
          expect(pay.occurredAt, real.add(m));
          await store.learnServerTime(real.add(m));
          expect(store.clock.learned, isTrue);
        });
      }

      test('the other documents beside the journal', () async {
        for (final MapEntry<String, String> bad in const <String, String>{
          '_contact': '{"at":7}',
          '_chain': '{"mac":7,"kid":"x","dev":[1]}',
          'floor': '{"value":1,"seq":1e400,"taken_at":5}',
          'menu': '{"value":{"a":1},"seq":"x","taken_at":{"y":1}}',
          'x': '[1]',
          'y': '{"seq":-1e400}',
        }.entries) {
          final MemorySyncStorage disk = MemorySyncStorage();
          disk.docs[bad.key] = bad.value;
          final SyncStore store = await open(Device(real), disk);
          final SyncOperation pay = await store.enqueue(
            'bill.pay',
            <String, Object?>{'order': 'o1'},
            staffId: 7,
          );
          expect(pay.occurredAt, real, reason: bad.key);
        }
      });
    },
  );
}
