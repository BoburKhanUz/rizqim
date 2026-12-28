import 'dart:io';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:test/test.dart';

import 'support/crash_storage.dart';

const CourierOwner sardor = CourierOwner(storeId: 7, courierId: 41);
const CourierOwner botir = CourierOwner(storeId: 7, courierId: 42);

String delivery(int n) =>
    '0198c0de-1111-7000-8000-${n.toString().padLeft(12, '0')}';

void main() {
  late CrashStorage disk;
  late DateTime now;

  setUp(() {
    disk = CrashStorage();
    now = DateTime.utc(2027, 1, 15, 9);
  });

  Future<CourierActionQueue> open([SyncStorage? on]) =>
      CourierActionQueue.open(on ?? disk, clock: () => now);

  Future<QueuedAction> add(
    CourierActionQueue q, {
    CourierOwner owner = sardor,
    CourierOpType type = CourierOpType.pickedUp,
    int to = 1,
    Json payload = const <String, Object?>{},
  }) => q.enqueue(
    owner: owner,
    type: type,
    deliveryUuid: delivery(to),
    payload: payload,
    offline: false,
    orderCode: 'K$to',
    skewMs: 1500,
  );

  ActionOutcome outcome(String status, {String? reason, Json? data}) =>
      ActionOutcome(
        statusCode: status,
        reasonCode: reason,
        data: data,
        at: now,
      );

  List<String> ids(Iterable<QueuedAction> all) => <String>[
    for (final QueuedAction a in all) a.opId,
  ];

  group('the action is on the disk before the press is acknowledged', () {
    test('a reopened journal has every waiting action, whole', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      now = now.add(const Duration(minutes: 11));
      final QueuedAction b = await add(
        q,
        type: CourierOpType.delivered,
        payload: <String, Object?>{'code': '4821', 'cash_collected': true},
      );

      final List<QueuedAction> again = (await open()).pending(sardor);
      expect(ids(again), <String>[a.opId, b.opId]);
      expect(again[0].seq, lessThan(again[1].seq));
      expect(again[1].type, CourierOpType.delivered);
      expect(again[1].deliveryUuid, delivery(1));
      expect(again[1].orderCode, 'K1');
      expect(again[1].payload, <String, Object?>{
        'code': '4821',
        'cash_collected': true,
      });
      expect(again[1].occurredAt, now);
      expect(again[1].skewMs, 1500);
      expect(again[1].offline, isFalse);
    });

    test('op_id is a UUID v7', () async {
      final QueuedAction a = await add(await open());
      expect(
        a.opId,
        matches(
          RegExp(
            r'^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
          ),
        ),
      );
      expect(
        int.parse(a.opId.replaceAll('-', '').substring(0, 12), radix: 16),
        now.millisecondsSinceEpoch,
      );
    });

    test('the same on a real file', () async {
      final Directory dir = Directory.systemTemp.createTempSync('courier_q');
      addTearDown(() => dir.deleteSync(recursive: true));
      final CourierActionQueue q = await open(FileSyncStorage(dir));
      final QueuedAction a = await add(q);
      final QueuedAction b = await add(q, to: 2);
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('applied'),
      });
      await q.close();
      final CourierActionQueue again = await open(FileSyncStorage(dir));
      expect(ids(again.pending(sardor)), <String>[b.opId]);
      await again.close();
      // Half a line at the end of the real file
      final File f = File('${dir.path}/journal.log');
      final String whole = f.readAsStringSync();
      f.writeAsStringSync('$whole${whole.substring(0, 30)}');
      final CourierActionQueue torn = await open(FileSyncStorage(dir));
      expect(torn.tornLines, 1);
      final QueuedAction c = await add(torn, to: 3);
      await torn.close();
      final CourierActionQueue last = await open(FileSyncStorage(dir));
      expect(ids(last.pending(sardor)), <String>[b.opId, c.opId]);
      await last.close();
    });

    test('the disk refuses the write: the action does not exist', () async {
      final CourierActionQueue q = await open();
      for (final WriteFault f in <WriteFault>[
        WriteFault.before,
        WriteFault.torn,
      ]) {
        disk.failNext.add(f);
        await expectLater(add(q), throwsA(isA<SyncStorageCrash>()));
        expect(q.pending(sardor), isEmpty);
      }
      // The next one is written on a line of its own
      final QueuedAction b = await add(q);
      expect(ids((await open()).pending(sardor)), <String>[b.opId]);
    });

    test(
      'written whole although the disk reported an error: it exists',
      () async {
        final CourierActionQueue q = await open();
        disk.failNext.add(WriteFault.landed);
        final QueuedAction a = await add(q);
        expect(ids(q.pending(sardor)), <String>[a.opId]);
        expect(ids((await open()).pending(sardor)), <String>[a.opId]);
      },
    );

    test('a refused action that may be on the disk after all never shares its '
        'seq with the next one', () async {
      final CourierActionQueue q = await open();
      disk
        ..failNext.add(WriteFault.landed)
        ..unreadable = true;
      await expectLater(add(q), throwsA(isA<SyncStorageCrash>()));
      disk.unreadable = false;
      await add(q);
      final List<int> seqs = <int>[
        for (final QueuedAction a in (await open()).pending(sardor)) a.seq,
      ];
      expect(seqs.toSet(), hasLength(seqs.length));
    });
  });

  group('damage', () {
    test('a torn last line is cut off, the rest is kept', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      final String before = disk.journal;
      await add(q, to: 2);
      final String second = disk.journal.substring(before.length);
      for (var cut = 1; cut < second.length - 1; cut += 7) {
        disk.journal = before + second.substring(0, cut);
        final CourierActionQueue again = await open();
        expect(ids(again.pending(sardor)), <String>[a.opId]);
        expect(again.tornLines, 1);
        expect(again.damagedLines, 0);
        final QueuedAction c = await add(again, to: 3);
        expect(ids((await open()).pending(sardor)), <String>[a.opId, c.opId]);
      }
    });

    test(
      'half a line of a refused press is no damage, also with lines after it '
      'and a crash',
      () async {
        final CourierActionQueue q = await open();
        disk.failNext.add(WriteFault.torn);
        await expectLater(add(q), throwsA(isA<SyncStorageCrash>()));
        final QueuedAction b = await add(q, to: 2);
        final CourierActionQueue again = await open();
        expect(again.damagedLines, 0);
        expect(again.tornLines, 0, reason: 'the file was written anew');
        expect(ids(again.pending(sardor)), <String>[b.opId]);
      },
    );

    test('a last line that lacks only its line end is whole', () async {
      final QueuedAction a = await add(await open());
      disk.journal = disk.journal.substring(0, disk.journal.length - 1);
      final CourierActionQueue again = await open();
      expect(ids(again.pending(sardor)), <String>[a.opId]);
      final QueuedAction b = await add(again, to: 2);
      expect(ids((await open()).pending(sardor)), <String>[a.opId, b.opId]);
    });

    test('a damaged line in the middle is counted, the others live', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      await add(q, to: 2);
      final QueuedAction c = await add(q, to: 3);
      final List<String> lines = disk.lines;
      final int at = lines.indexWhere((String l) => l.contains(delivery(2)));
      lines[at] = lines[at].replaceFirst('picked_up', 'pickedXup');
      disk.journal = lines.map((String l) => '$l\n').join();
      final CourierActionQueue again = await open();
      expect(again.damagedLines, 1);
      expect(ids(again.pending(sardor)), <String>[a.opId, c.opId]);
    });
  });

  test('power loss at every write step loses no acknowledged action and '
      'invents none', () async {
    // The script: three presses, an answer to the first two, a press, the issue seen
    Future<void> script(
      CourierActionQueue q,
      List<String> acknowledged,
      Set<String> answered,
    ) async {
      acknowledged.add((await add(q)).opId);
      acknowledged.add((await add(q, to: 2)).opId);
      acknowledged.add((await add(q, to: 3)).opId);
      final Map<String, ActionOutcome> batch = <String, ActionOutcome>{
        acknowledged[0]: outcome('applied'),
        acknowledged[1]: outcome('rejected', reason: 'not_ready'),
      };
      answered.addAll(batch.keys); // may or may not be on the disk
      await q.recordOutcomes(batch);
      acknowledged.add((await add(q, to: 4)).opId);
      await q.acknowledge(acknowledged[1]);
      acknowledged.add((await add(q, to: 5)).opId);
    }

    var steps = 0;
    for (final WriteFault how in WriteFault.values) {
      for (var at = 0; ; at++) {
        disk = CrashStorage()
          ..powerOffAt = at
          ..powerOffAs = how;
        final List<String> acknowledged = <String>[];
        final Set<String> answered = <String>{};
        try {
          await script(await open(), acknowledged, answered);
        } on SyncStorageCrash {
          // The power went
        }
        if (!disk.dead) break; // The script ends before this step
        steps++;
        disk.powerOn();
        final CourierActionQueue again = await open();
        final Set<String> waiting = ids(again.pending(sardor)).toSet();
        final String reason = '$how at $at';
        for (final String id in acknowledged) {
          if (!answered.contains(id)) {
            expect(waiting, contains(id), reason: reason);
          }
        }
        // At most the one action whose press was never acknowledged may be there besides
        expect(
          waiting.difference(acknowledged.toSet()).length,
          lessThanOrEqualTo(1),
          reason: reason,
        );
        expect(again.damagedLines, 0, reason: reason);
        final List<int> seqs = <int>[
          for (final QueuedAction a in again.pending(sardor)) a.seq,
        ];
        expect(seqs.toSet(), hasLength(seqs.length), reason: reason);
        // And it goes on working
        final QueuedAction next = await add(again, to: 9);
        expect(
          ids((await open()).pending(sardor)),
          contains(next.opId),
          reason: reason,
        );
      }
    }
    expect(steps, greaterThan(20));
  });

  group('seq', () {
    test('grows for the whole phone and never repeats, also after a restart '
        'and an emptied journal', () async {
      final List<int> seen = <int>[];
      CourierActionQueue q = await open();
      for (var i = 0; i < 6; i++) {
        final QueuedAction a = await add(q, owner: i.isEven ? sardor : botir);
        seen.add(a.seq);
        await q.recordOutcomes(<String, ActionOutcome>{
          a.opId: outcome('applied'),
        });
        q = await open();
      }
      expect(seen.toSet(), hasLength(6));
      expect(seen, orderedEquals(<int>[...seen]..sort()));
    });

    test('goes on above the old numbers when the phone was wiped or its clock '
        'went back', () async {
      final int before = (await add(await open())).seq;
      disk = CrashStorage();
      now = now.add(const Duration(minutes: 1));
      final CourierActionQueue wiped = await open();
      final int after = (await add(wiped)).seq;
      expect(after, greaterThan(before));
      now = now.subtract(const Duration(days: 400));
      expect((await add(wiped, to: 2)).seq, greaterThan(after));
    });
  });

  test('presses keep their order in time when the clock goes back', () async {
    final CourierActionQueue q = await open();
    final QueuedAction a = await add(q);
    now = now.subtract(const Duration(hours: 3));
    // The skew was read again in between: a few milliseconds differ
    final QueuedAction b = await q.enqueue(
      owner: sardor,
      type: CourierOpType.arrived,
      deliveryUuid: delivery(1),
      payload: const <String, Object?>{},
      offline: false,
      skewMs: 1480,
    );
    expect(b.occurredAtServer(null).isAfter(a.occurredAtServer(null)), isTrue);
  });

  group('two couriers on one phone', () {
    test(
      "the other courier's actions are kept through everything the signed-in "
      'one does',
      () async {
        final CourierActionQueue q = await open();
        final QueuedAction mine = await add(q);
        final QueuedAction theirs = await add(q, owner: botir, to: 2);
        expect(ids(q.pending(sardor)), <String>[mine.opId]);
        expect(ids(q.pending(botir)), <String>[theirs.opId]);
        await q.recordOutcomes(<String, ActionOutcome>{
          mine.opId: outcome('applied'),
        });
        final CourierActionQueue again = await open();
        expect(again.pending(sardor), isEmpty);
        expect(ids(again.pending(botir)), <String>[theirs.opId]);
        expect(ids(again.pendingAll), <String>[theirs.opId]);
      },
    );

    test('the same person in another store is another owner', () async {
      final CourierActionQueue q = await open();
      await add(q);
      expect(q.pending(const CourierOwner(storeId: 8, courierId: 41)), isEmpty);
    });
  });

  group('privacy', () {
    Future<QueuedAction> withCode(CourierActionQueue q) => add(
      q,
      type: CourierOpType.delivered,
      payload: <String, Object?>{
        'code': '48215',
        'cash_collected': true,
        'lat': 41.2861,
        'lng': 69.2112,
      },
    );

    test(
      'the code leaves the disk with the final answer, applied or rejected',
      () async {
        for (final String status in <String>['applied', 'rejected']) {
          disk = CrashStorage();
          final CourierActionQueue q = await open();
          final QueuedAction a = await withCode(q);
          expect(disk.journal, contains('48215'));
          await q.recordOutcomes(<String, ActionOutcome>{
            a.opId: outcome(
              status,
              reason: status == 'applied' ? null : 'code_invalid',
              data: status == 'applied'
                  ? null
                  : <String, Object?>{'attempts_left': 4},
            ),
          });
          expect(disk.journal, isNot(contains('48215')));
          expect(disk.journal, isNot(contains('41.2861')));
          expect(a.payload, isEmpty);
        }
      },
    );

    test('when the clean-up fails the next chance removes the code', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await withCode(q);
      final int appends = disk.writes;
      // The answer is written, the rewrite of the file is not
      disk.powerOffAt = appends + 1;
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('applied'),
      });
      disk.powerOn();
      expect(disk.journal, contains('48215'));
      expect(q.compactionPending, isTrue);
      await q.tidy();
      expect(disk.journal, isNot(contains('48215')));
      expect(q.compactionPending, isFalse);
    });

    test('and so does a restart', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await withCode(q);
      disk.powerOffAt = disk.writes + 1;
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('applied'),
      });
      disk.powerOn();
      expect((await open()).pendingAll, isEmpty);
      expect(disk.journal, isNot(contains('48215')));
    });
  });

  group('rejected actions', () {
    test('stay until the courier has seen them, also over a restart', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome(
          'rejected',
          reason: 'wait_required',
          data: <String, Object?>{'wait_s': 120},
        ),
      });
      final CourierActionQueue again = await open();
      final QueuedAction issue = again.issues(sardor).single;
      expect(issue.outcome!.reason, SyncRejectReason.waitRequired);
      expect(issue.outcome!.data, <String, Object?>{'wait_s': 120});
      expect(issue.orderCode, 'K1');
      expect(again.pending(sardor), isEmpty);
      expect(again.issues(botir), isEmpty);
      await again.acknowledge(issue.opId);
      expect(again.issues(sardor), isEmpty);
      expect((await open()).issues(sardor), isEmpty);
    });

    test('an answer is final: a second one changes nothing', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('rejected', reason: 'not_ready'),
      });
      await q.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('applied'),
      });
      expect(q.issues(sardor).single.outcome!.statusCode, 'rejected');
    });
  });

  group('formats', () {
    // Written by this build and frozen: every later build must read it
    const String v1 = '''
ac38f73f {"v":1,"k":"seq","n":32799602}
aaf9a89c {"v":1,"k":"op","owner":"7:41","op_id":"0198c0de-4444-7000-8000-000000000001","seq":32799600,"type":"picked_up","delivery":"0198c0de-1111-7000-8000-000000000001","order_code":"K7M2QX","at":"2027-01-15T09:00:00.000000Z","skew_ms":null,"offline":false,"payload":{}}
079bfb7f {"v":1,"k":"res","at":"2027-01-15T09:00:01.000000Z","r":[{"op_id":"0198c0de-4444-7000-8000-000000000001","status":"rejected","reason":"not_ready","data":null}]}
29f8606a {"v":1,"k":"op","owner":"7:41","op_id":"0198c0de-4444-7000-8000-000000000002","seq":32799601,"type":"arrived","delivery":"0198c0de-1111-7000-8000-000000000001","order_code":"K7M2QX","at":"2027-01-15T09:10:00.000000Z","skew_ms":-1200,"offline":true,"stale":true,"payload":{"lat":41.2861,"lng":69.2112,"acc":12.5}}
a8c32987 {"v":1,"k":"op","owner":"7:42","op_id":"0198c0de-4444-7000-8000-000000000003","seq":32799602,"type":"delivered","delivery":"0198c0de-1111-7000-8000-000000000001","order_code":null,"at":"2027-01-15T09:20:00.000000Z","skew_ms":0,"offline":true,"payload":{"code":"4821","cash_collected":true}}
ebf601cb {"v":1,"k":"stale","ops":["0198c0de-4444-7000-8000-000000000003"]}
''';

    test('the journal of version 1 (frozen text) is read', () async {
      disk.journal = v1;
      final CourierActionQueue q = await open();
      expect(q.damagedLines + q.tornLines + q.foreignLines, 0);
      expect(q.issues(sardor).single.outcome!.reasonCode, 'not_ready');
      final QueuedAction a = q.pending(sardor).single;
      expect(a.opId, '0198c0de-4444-7000-8000-000000000002');
      expect(a.type, CourierOpType.arrived);
      expect(a.offline, isTrue);
      expect(
        a.occurredAtServer(null),
        DateTime.utc(2027, 1, 15, 9, 9, 58, 800),
      );
      expect(a.payload['acc'], 12.5);
      expect(q.pending(botir).single.payload['code'], '4821');
      now = now.add(const Duration(days: 30));
      expect(q.staleUnreported(const Duration(hours: 72)), isEmpty);
      expect((await add(q)).seq, greaterThan(32799602));
    });

    test('and written the same way today', () async {
      await add(
        await open(),
        type: CourierOpType.delivered,
        payload: <String, Object?>{'code': '4821', 'cash_collected': true},
      );
      expect(decodeLine(disk.lines.single)!.keys, <String>[
        'v', 'k', 'owner', 'op_id', 'seq', 'type', 'delivery', //
        'order_code', 'at', 'skew_ms', 'offline', 'payload',
      ]);
    });

    test('the older format 0 is read and written anew', () async {
      disk.journal =
          '{"k":"op","id":"0198c0de-4444-7000-8000-000000000001","store":7,"courier":41,"seq":5,'
          '"type":"picked_up","delivery":"${delivery(1)}","at":"2027-01-15T08:00:00.000000Z","payload":{}}\n'
          '{"k":"op","id":"0198c0de-4444-7000-8000-000000000002","store":7,"courier":41,"seq":6,'
          '"type":"arrived","delivery":"${delivery(1)}","at":"2027-01-15T08:10:00.000000Z","payload":{}}\n'
          '{"k":"done","id":"0198c0de-4444-7000-8000-000000000001","status":"applied"}\n';
      final CourierActionQueue q = await open();
      expect(q.damagedLines + q.tornLines, 0);
      final QueuedAction a = q.pending(sardor).single;
      expect(a.opId, '0198c0de-4444-7000-8000-000000000002');
      expect(a.seq, 6);
      expect(a.type, CourierOpType.arrived);
      expect(disk.lines.where((String l) => l.startsWith('{')), isEmpty);
      expect(ids((await open()).pending(sardor)), <String>[a.opId]);
    });

    test('lines of a newer format are kept as they are, never sent', () async {
      final CourierActionQueue q = await open();
      final QueuedAction a = await add(q);
      final String newer = encodeLine(<String, Object?>{
        'v': 2,
        'k': 'op',
        'op_id': 'x',
        'owner': sardor.key,
        'what': 'something new',
      });
      final String newKind = encodeLine(<String, Object?>{
        'v': 1,
        'k': 'photo',
        'x': 1,
      });
      disk.journal += '$newer\n$newKind\n';
      final CourierActionQueue again = await open();
      expect(again.foreignLines, 2);
      expect(ids(again.pending(sardor)), <String>[a.opId]);
      await again.recordOutcomes(<String, ActionOutcome>{
        a.opId: outcome('applied'),
      });
      expect(disk.lines, containsAll(<String>[newer, newKind]));
    });

    test('an action type this build does not know is kept with its code', () async {
      disk.journal =
          '${encodeLine(<String, Object?>{'v': 1, 'k': 'op', 'owner': '7:41', 'op_id': 'a', 'seq': 1, 'type': 'photographed', 'delivery': delivery(1), 'at': '2027-01-15T08:00:00.000000Z', 'payload': <String, Object?>{}, 'extra': true})}\n';
      final QueuedAction a = (await open()).pending(sardor).single;
      expect(a.type, CourierOpType.unknown);
      expect(a.typeCode, 'photographed');
    });
  });

  test('waiting actions older than 72 hours are listed once, whoever they '
      'belong to', () async {
    final CourierActionQueue q = await open();
    final QueuedAction a = await add(q, owner: botir);
    now = now.add(const Duration(hours: 71));
    final QueuedAction b = await add(q);
    expect(q.staleUnreported(const Duration(hours: 72)), isEmpty);
    now = now.add(const Duration(hours: 2));
    expect(ids(q.staleUnreported(const Duration(hours: 72))), <String>[a.opId]);
    await q.markStaleReported(<String>[a.opId]);
    final CourierActionQueue again = await open();
    expect(again.staleUnreported(const Duration(hours: 72)), isEmpty);
    expect(ids(again.pendingAll), <String>[a.opId, b.opId]);
    // Still remembered after the file was rewritten
    await again.recordOutcomes(<String, ActionOutcome>{
      b.opId: outcome('applied'),
    });
    expect((await open()).staleUnreported(const Duration(hours: 72)), isEmpty);
  });

  test('nothing is written after it was closed', () async {
    final CourierActionQueue old = await open();
    final QueuedAction a = await add(old);
    await old.close();
    final CourierActionQueue next = await open();
    final QueuedAction b = await add(next, to: 2);
    await expectLater(
      old.recordOutcomes(<String, ActionOutcome>{a.opId: outcome('applied')}),
      throwsStateError,
    );
    expect(ids((await open()).pending(sardor)), <String>[a.opId, b.opId]);
  });
}
