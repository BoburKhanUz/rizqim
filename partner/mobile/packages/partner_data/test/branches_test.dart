import 'dart:async';

import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

import 'support/wait.dart';

Matcher refusedWith(PartnerRefusal reason) => throwsA(
  isA<PartnerException>().having(
    (PartnerException e) => e.reason,
    'reason',
    reason,
  ),
);

final Matcher failsWithNetwork = throwsA(
  isA<PartnerException>().having(
    (PartnerException e) => e.failure,
    'failure',
    ApiFailure.network,
  ),
);

void main() {
  late FakePartnerServer server;
  late PartnerData data;

  StoreBranch chilonzor() => data.branches.find(12)!;

  setUp(() async {
    server = FakePartnerServer();
    data = server.data();
    addTearDown(data.dispose);
    await server.signIn(data);
    await settled(server);
  });

  group('reading', () {
    test('comes with the sign-in; a manager of one branch gets their own', () {
      expect(data.branches.loaded, isTrue);
      expect(data.branches.all.map((StoreBranch b) => b.id), <int>[12]);
      expect(chilonzor().state, BranchState.open);
      expect(chilonzor().hours.toString(), '09:00-23:00');
    });

    test('a branch closed by hand is not a paused one', () async {
      server
        ..branches[12]!.status = 'temporarily_closed'
        ..markChanged();
      await data.refresh();
      expect(chilonzor().state, BranchState.closedByHand);
      expect(chilonzor().isPaused, isFalse);
    });

    test('never holds the alarm up: it has a lane of its own', () async {
      final Completer<void> gate = Completer<void>();
      server.fault('/owner/branches', kind: FaultKind.slow, gate: gate);
      final Future<void> pulled = data.refresh();
      await settled(server);
      server.addOrder();
      await data.onPush(<String, Object?>{'type': 'order_alert'});
      expect(data.alarms.open, hasLength(1));
      gate.complete();
      await pulled;
    });

    test('failing, it is told by itself and keeps what was known', () async {
      server.fault(
        '/owner/branches',
        kind: FaultKind.status,
        status: 500,
        times: -1,
      );
      await data.refresh();
      expect(data.branches.problem!.failure, ApiFailure.server);
      expect(data.session.problem, isNull);
      expect(chilonzor().state, BranchState.open);
      server.faults.clear();
      await data.refresh();
      expect(data.branches.problem, isNull);
    });

    test('nothing of it stays after the sign-out', () async {
      await data.session.signOut();
      expect(data.branches.all, isEmpty);
      expect(data.branches.loaded, isFalse);
    });

    test('an answer that comes after the sign-out is not let in', () async {
      final Completer<void> gate = Completer<void>();
      server.fault('/owner/branches', kind: FaultKind.stale, gate: gate);
      unawaited(data.refresh());
      await settled(server);
      await data.session.signOut();
      gate.complete();
      await settled(server);
      expect(data.branches.all, isEmpty);
    });
  });

  group('the pause', () {
    test('for minutes: until when is the server\'s to say', () async {
      server.phoneAhead = const Duration(hours: 3);
      final StoreBranch b = await data.branches.pause(12, minutes: 30);
      expect(b.state, BranchState.paused);
      expect(b.pausedUntil, server.now.add(const Duration(minutes: 30)));
      expect(chilonzor().isPaused, isTrue);
      server.advance(const Duration(minutes: 10));
      expect(
        chilonzor().pauseLeft(data.clock.now()),
        const Duration(minutes: 20),
      );
    });

    test('until closing', () async {
      final StoreBranch b = await data.branches.pause(12);
      expect(b.pausedUntil, DateTime.utc(2027, 1, 15, 18));
    });

    test('another length replaces it, "open" ends it', () async {
      await data.branches.pause(12, minutes: 120);
      final StoreBranch b = await data.branches.pause(12, minutes: 15);
      expect(b.pausedUntil, server.now.add(const Duration(minutes: 15)));
      expect((await data.branches.resume(12)).state, BranchState.open);
      expect(server.branches[12]!.status, 'active');
    });

    test('"open" on a branch closed by hand opens nothing', () async {
      server.branches[12]!.status = 'temporarily_closed';
      final StoreBranch b = await data.branches.resume(12);
      expect(b.state, BranchState.closedByHand);
    });

    test('the refusals, and what they say of the branch is read', () async {
      server.branches[12]!.status = 'temporarily_closed';
      await expectLater(
        data.branches.pause(12, minutes: 15),
        refusedWith(PartnerRefusal.branchNotOpen),
      );
      await settled(server);
      expect(chilonzor().state, BranchState.closedByHand);
      server.branches[12]!
        ..status = 'active'
        ..open = null
        ..close = null;
      await expectLater(
        data.branches.pause(12),
        refusedWith(PartnerRefusal.noClosingTime),
      );
      server.branches[12]!
        ..open = '18:00'
        ..close = '03:00';
      await expectLater(
        data.branches.pause(12),
        refusedWith(PartnerRefusal.outsideHours),
      );
      expect(data.branches.isUnsure(12), isFalse);
    });

    test('no connection: nothing is queued', () async {
      server.offline = true;
      await expectLater(data.branches.pause(12, minutes: 15), failsWithNetwork);
      await settled(server);
      expect(data.branches.isUnsure(12), isTrue);
      final int asked = server.requestsTo('/pause').length;
      server.offline = false;
      await data.refresh();
      expect(server.requestsTo('/pause'), hasLength(asked));
      expect(data.branches.isUnsure(12), isFalse);
      expect(chilonzor().isPaused, isFalse);
    });

    test('a lost answer: not known, read at once, and then known', () async {
      server.fault('/pause', kind: FaultKind.lostAnswer);
      final List<bool> told = <bool>[];
      data.branches.changes.listen((_) => told.add(data.branches.isUnsure(12)));
      await expectLater(data.branches.pause(12, minutes: 15), failsWithNetwork);
      await settled(server);
      expect(told.first, isTrue);
      expect(data.branches.isUnsure(12), isFalse);
      expect(chilonzor().isPaused, isTrue);
    });

    test('not built on the server yet (501): refused, not unknown', () async {
      server.fault('/pause', kind: FaultKind.status, status: 501);
      await expectLater(
        data.branches.pause(12, minutes: 15),
        throwsA(isA<PartnerException>()),
      );
      expect(data.branches.isUnsure(12), isFalse);
    });

    test('a list asked for before it never takes it back', () async {
      final Completer<void> gate = Completer<void>();
      server.fault('/owner/branches', kind: FaultKind.stale, gate: gate);
      final Future<void> old = data.refresh();
      await settled(server);
      await data.branches.pause(12, minutes: 15);
      final List<bool> shown = <bool>[];
      data.branches.changes.listen((_) => shown.add(chilonzor().isPaused));
      gate.complete();
      await old;
      await settled(server);
      expect(shown, isNotEmpty);
      expect(shown, isNot(contains(false)));
    });

    test('of somebody else is seen with the next heartbeat', () async {
      final FakePartnerLive live = server.live();
      final PartnerData other = server.data(live: live);
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32);
      await settled(server);
      await data.branches.pause(12, minutes: 60);
      server.heartbeat();
      await settled(server);
      expect(other.branches.find(12)!.isPaused, isTrue);
    });

    test('that ended while the app was in the background is gone when it is '
        'back', () async {
      await data.branches.pause(12, minutes: 15);
      data.setForeground(false);
      server.advance(const Duration(minutes: 40));
      data.setForeground(true);
      await settled(server);
      expect(chilonzor().state, BranchState.open);
    });

    test('at its end the branch is read, and again until the server has '
        'opened it', () {
      fakeAsync((FakeAsync time) {
        final FakePartnerServer server = FakePartnerServer();
        final PartnerData data = server.data(timers: true);
        // Both clocks go together
        void pass(int seconds) {
          for (int i = 0; i < seconds; i++) {
            server.advance(const Duration(seconds: 1));
            time.elapse(const Duration(seconds: 1));
          }
        }

        unawaited(server.signIn(data));
        pass(1);
        unawaited(data.branches.pause(12, minutes: 15));
        // Nothing else may be what reads it
        server
          ..pausesEndAfter = const Duration(seconds: 25)
          ..fault(
            '/staff/alerts',
            kind: FaultKind.slow,
            gate: Completer<void>(),
          );
        pass(14 * 60);
        expect(data.branches.find(12)!.isPaused, isTrue);
        final int before = server.requestsTo('/owner/branches').length;
        pass(70);
        expect(
          server.requestsTo('/owner/branches').length - before,
          greaterThan(1),
        );
        expect(
          data.branches.find(12)!.pauseLeft(data.clock.now()),
          Duration.zero,
        );
        pass(30);
        expect(data.branches.find(12)!.state, BranchState.open);
        unawaited(data.dispose());
        time.elapse(const Duration(seconds: 1));
      });
    });
  });

  group('the hours', () {
    test('both together, and nothing else of the branch', () async {
      server.staff[31]!.permissions = <String>{
        ...FakePartnerServer.managerPermissions,
      };
      final StoreBranch b = await data.branches.setHours(
        12,
        const BranchHours(open: '18:00', close: '03:00'),
      );
      expect(b.hours.isOvernight, isTrue);
      expect(
        server.requestsTo('/owner/branches/12', method: 'PATCH').single.data,
        <String, Object?>{'open_time': '18:00', 'close_time': '03:00'},
      );
      expect(chilonzor().hours.toString(), '18:00-03:00');
    });

    test('round the clock', () async {
      final StoreBranch b = await data.branches.setHours(
        12,
        const BranchHours.allDay(),
      );
      expect(b.hours.isAllDay, isTrue);
      expect(
        server.requestsTo('/owner/branches/12', method: 'PATCH').single.data,
        <String, Object?>{'open_time': '00:00', 'close_time': '00:00'},
      );
    });

    test('changed while paused: the pause goes on', () async {
      await data.branches.pause(12);
      final StoreBranch b = await data.branches.setHours(
        12,
        const BranchHours(open: '09:00', close: '21:00'),
      );
      expect(b.pausedUntil, DateTime.utc(2027, 1, 15, 18));
    });

    test('without the right: refused', () async {
      server.staff[31]!.permissions = <String>{'orders.view'};
      await expectLater(
        data.branches.setHours(12, const BranchHours.allDay()),
        throwsA(
          isA<PartnerException>().having(
            (PartnerException e) => e.isForbidden,
            'forbidden',
            isTrue,
          ),
        ),
      );
    });
  });

  group('a window of hours', () {
    // 08:00 UTC is 13:00 in Tashkent
    final DateTime noon = DateTime.utc(2027, 1, 15, 8);
    BranchHours h(String open, String close) =>
        BranchHours(open: open, close: close);

    test('ends today, or after midnight', () {
      expect(
        h('09:00', '23:00').closesAfter(noon),
        DateTime.utc(2027, 1, 15, 18),
      );
      expect(
        h('10:00', '03:00').closesAfter(noon),
        DateTime.utc(2027, 1, 15, 22),
      );
      expect(
        h('18:00', '03:00').closesAfter(DateTime.utc(2027, 1, 15, 20)),
        DateTime.utc(2027, 1, 15, 22),
      );
    });

    test('is over, or not begun', () {
      for (final BranchHours x in <BranchHours>[
        h('18:00', '03:00'),
        h('09:00', '13:00'),
        h('14:00', '20:00'),
      ]) {
        expect(x.closesAfter(noon), isNull, reason: '$x');
        expect(x.isOutside(noon), isTrue, reason: '$x');
      }
      expect(h('13:00', '14:00').isOutside(noon), isFalse);
    });

    test('has no end round the clock, and none that can be told in a foreign '
        'time zone', () {
      expect(const BranchHours.allDay().closesAfter(noon), isNull);
      expect(const BranchHours.allDay().isOutside(noon), isFalse);
      const BranchHours far = BranchHours(
        open: '18:00',
        close: '20:00',
        timezone: 'Asia/Almaty',
      );
      expect(far.isOutside(noon), isFalse);
    });

    test('equal times are round the clock', () {
      expect(h('09:00', '09:00').isAllDay, isTrue);
      expect(h('09:00', '09:00'), const BranchHours.allDay());
    });
  });
}
